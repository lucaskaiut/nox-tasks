<?php

namespace Tests\Feature\OwnerPanel;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\ACL\Models\Role;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Finance\Enums\AccountType;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Integrations\Models\PaperclipAgent;
use App\Modules\Integrations\Models\PaperclipRun;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Enums\TaskPriority;
use App\Modules\Workspace\Enums\Visibility;
use App\Modules\Workspace\Models\Board;
use App\Modules\Workspace\Models\BoardColumn;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'paperclip-activity-test-secret-456';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.paperclip.activity_hmac_secret', $this->secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $extraHeaders
     */
    private function postActivity(array $payload, ?string $signature = null, array $extraHeaders = [])
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signature ?? hash_hmac('sha256', $raw, $this->secret);

        $headers = array_merge([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Nox-Signature' => $sig,
        ], $extraHeaders);

        return $this->call('POST', '/api/integrations/paperclip/activity', [], [], [], $this->transformHeadersToServerVars($headers), $raw);
    }

    public function test_activity_ingest_rejects_missing_secret_and_invalid_signature(): void
    {
        $payload = ['source' => 'paperclip', 'agents' => [], 'runs' => []];

        // Invalid signature
        $this->postActivity($payload, 'invalid-hex-sig')->assertStatus(401);

        // Missing signature header
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->call('POST', '/api/integrations/paperclip/activity', [], [], [], $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]), $raw)->assertStatus(401);

        // Missing configured secret
        config()->set('services.paperclip.activity_hmac_secret', '');
        $this->postActivity($payload)->assertStatus(401);
    }

    public function test_activity_ingest_upserts_idempotently_and_preserves_history_beyond_48h(): void
    {
        $tenant = Tenant::factory()->create();
        TenantContext::set($tenant);
        $atlasUser = User::factory()->create(['name' => 'Atlas · Dev Fullstack']);
        TenantContext::forget();

        // Older historical run (>48h ago)
        PaperclipRun::create([
            'id' => 'run-old-history',
            'agent_id' => 'agent-atlas',
            'status' => 'succeeded',
            'source' => 'issue_assigned',
            'created_at_source' => Carbon::now()->subDays(5),
            'input_tokens' => 1000,
            'output_tokens' => 500,
            'summary' => 'Entrega antiga preservada.',
        ]);

        $payload = [
            'generated_at' => now()->toIso8601String(),
            'source' => 'paperclip',
            'agents' => [
                [
                    'paperclip_id' => 'agent-helio',
                    'name' => 'Hélio',
                    'role' => 'cto',
                    'title' => 'CTO',
                    'status' => 'idle',
                    'reports_to' => null,
                    'current_task' => null,
                ],
                [
                    'paperclip_id' => 'agent-atlas',
                    'name' => 'Atlas',
                    'role' => 'engineer',
                    'title' => 'Dev Fullstack',
                    'status' => 'running',
                    'reports_to' => 'agent-helio',
                    'current_task' => [
                        'task_identifier' => 'NOX-136',
                        'task_title' => 'Painel do dono',
                        'since' => now()->subMinutes(10)->toIso8601String(),
                    ],
                ],
            ],
            'runs' => [
                [
                    'id' => 'run-recent-1',
                    'agent_id' => 'agent-atlas',
                    'status' => 'succeeded',
                    'source' => 'issue_assigned',
                    'created_at' => now()->subHour()->toIso8601String(),
                    'started_at' => now()->subHour()->toIso8601String(),
                    'finished_at' => now()->subMinutes(50)->toIso8601String(),
                    'task_identifier' => 'NOX-136',
                    'task_title' => 'Painel do dono',
                    'input_tokens' => 2500,
                    'output_tokens' => 800,
                    'summary' => 'Implementação inicial concluída.',
                ],
            ],
        ];

        $this->postActivity($payload)
            ->assertOk()
            ->assertJsonPath('data.agents_upserted', 2)
            ->assertJsonPath('data.runs_upserted', 1);

        // Re-send same payload with updated summary -> idempotent upsert, no duplicates
        $payload['runs'][0]['summary'] = 'Implementação atualizada com testes.';
        $this->postActivity($payload)->assertOk();

        $this->assertDatabaseCount('paperclip_agents', 2);
        $this->assertDatabaseCount('paperclip_runs', 2); // run-old-history + run-recent-1

        $this->assertDatabaseHas('paperclip_agents', [
            'paperclip_id' => 'agent-atlas',
            'user_id' => $atlasUser->id,
            'status' => 'running',
        ]);
        $this->assertDatabaseHas('paperclip_runs', [
            'id' => 'run-recent-1',
            'summary' => 'Implementação atualizada com testes.',
        ]);
        $this->assertDatabaseHas('paperclip_runs', [
            'id' => 'run-old-history',
            'summary' => 'Entrega antiga preservada.',
        ]);
    }

    public function test_owner_panel_restricts_access_to_admin_and_returns_blocks_a_b_c(): void
    {
        $tenant = Tenant::factory()->create();
        TenantContext::set($tenant);

        $adminRole = Role::create(['name' => DefaultRole::ADMINISTRATOR->value, 'description' => 'Admin']);
        $profRole = Role::create(['name' => DefaultRole::PROFESSIONAL->value, 'description' => 'Prof']);

        $founder = User::factory()->create(['name' => 'Lucas Fundador', 'tenant_id' => $tenant->id]);
        $founder->assignRole($adminRole);

        $member = User::factory()->create(['name' => 'Dev Comum', 'tenant_id' => $tenant->id]);
        $member->assignRole($profRole);

        // Non-admin receives 403
        Sanctum::actingAs($member);
        $this->withHeader('X-Tenant-Id', $tenant->uuid)
            ->getJson('/api/owner-panel')
            ->assertStatus(403);

        TenantContext::set($tenant);

        // Setup data for blocks A, B, C
        $board = Board::create(['name' => 'Principal']);
        $openCol = new BoardColumn(['name' => 'A fazer', 'kind' => ColumnKind::OPEN, 'position' => 0]);
        $openCol->board_id = $board->id;
        $openCol->save();

        $doneCol = new BoardColumn(['name' => 'Concluído', 'kind' => ColumnKind::DONE, 'position' => 1]);
        $doneCol->board_id = $board->id;
        $doneCol->save();

        $client = Client::create(['name' => 'Nox Interna', 'email' => 'interna@nox.test']);
        $project = new Project(['name' => 'NOX OS']);
        $project->client_id = $client->id;
        $project->created_by = $founder->id;
        $project->save();

        $urgentTask = new Task([
            'title' => 'Aprovar deploy do painel',
            'priority' => TaskPriority::URGENT,
            'visibility' => Visibility::INTERNAL,
            'due_at' => now()->subDay()->toDateString(),
        ]);
        $urgentTask->project_id = $project->id;
        $urgentTask->board_column_id = $openCol->id;
        $urgentTask->assignee_id = $founder->id;
        $urgentTask->created_by = $member->id;
        $urgentTask->save();

        $doneTask = new Task([
            'title' => 'Webhook assinado',
            'priority' => TaskPriority::NORMAL,
            'visibility' => Visibility::INTERNAL,
        ]);
        $doneTask->project_id = $project->id;
        $doneTask->board_column_id = $doneCol->id;
        $doneTask->assignee_id = $member->id;
        $doneTask->created_by = $founder->id;
        $doneTask->completed_at = now()->subHours(3);
        $doneTask->save();

        $account = FinanceAccount::create([
            'name' => 'Conta Principal',
            'type' => AccountType::CHECKING,
            'currency' => 'BRL',
            'initial_balance' => 10000,
            'is_active' => true,
        ]);

        FinanceTransaction::create([
            'account_id' => $account->id,
            'type' => TransactionType::INCOME,
            'status' => TransactionStatus::PAID,
            'description' => 'Mensalidade Cliente A',
            'amount' => 3500,
            'due_date' => now()->toDateString(),
            'paid_at' => now()->toDateString(),
        ]);

        $stage = CrmPipelineStage::create([
            'name' => 'Qualificação',
            'color' => 'blue',
            'outcome' => CrmStageOutcome::OPEN,
            'position' => 0,
        ]);

        CrmLead::create([
            'stage_id' => $stage->id,
            'name' => 'Lead Teste',
            'status' => CrmStageOutcome::OPEN,
            'estimated_value' => 5000,
        ]);

        PaperclipAgent::create([
            'paperclip_id' => 'agent-selene',
            'name' => 'Selene',
            'role' => 'ceo',
            'title' => 'CEO',
            'status' => 'idle',
            'reports_to' => null,
            'last_seen_at' => now(),
        ]);

        PaperclipAgent::create([
            'paperclip_id' => 'agent-atlas',
            'name' => 'Atlas',
            'role' => 'engineer',
            'title' => 'Dev Fullstack',
            'status' => 'running',
            'reports_to' => 'agent-selene',
            'user_id' => $member->id,
            'last_seen_at' => now(),
        ]);

        PaperclipRun::create([
            'id' => 'run-panel-1',
            'agent_id' => 'agent-atlas',
            'status' => 'succeeded',
            'source' => 'issue_assigned',
            'created_at_source' => now()->subHours(2),
            'task_identifier' => 'NOX-136',
            'task_title' => 'Painel do dono',
            'input_tokens' => 1200,
            'output_tokens' => 400,
            'summary' => 'Backend pronto.',
        ]);

        // Admin receives 200 with blocks A, B, C
        Sanctum::actingAs($founder);
        $response = $this->withHeader('X-Tenant-Id', $tenant->uuid)
            ->getJson('/api/owner-panel?period=7d')
            ->assertOk();

        $response
            ->assertJsonPath('data.period', '7d')
            ->assertJsonPath('data.company.needs_attention.0.title', 'Aprovar deploy do painel')
            ->assertJsonPath('data.company.needs_attention.0.is_overdue', true)
            ->assertJsonPath('data.company.cash.consolidated_balance', 13500)
            ->assertJsonPath('data.company.cash.received_this_month', 3500)
            ->assertJsonPath('data.company.commercial.summary.total_leads', 1)
            ->assertJsonPath('data.company.clients.0.name', 'NOX OS')
            ->assertJsonPath('data.company.deliveries.0.count', 1)
            ->assertJsonPath('data.team.0.name', 'Selene')
            ->assertJsonPath('data.team.0.level', 0)
            ->assertJsonPath('data.team.1.name', 'Atlas')
            ->assertJsonPath('data.team.1.level', 1)
            ->assertJsonPath('data.team.1.runs.0.summary', 'Backend pronto.')
            ->assertJsonPath('data.team.1.usage.today.total_tokens', 1600);

        $this->assertNotEmpty($response->json('data.recent_activity'));
    }
}
