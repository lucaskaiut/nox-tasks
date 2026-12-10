<?php

namespace Tests\Feature\Crm;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\ACL\Enums\Permission;
use App\Modules\ACL\Models\Role;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmModuleTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();

        $this->admin = User::factory()->for($this->tenant)->create();
        $this->admin->assignRole($this->roleFor($this->tenant, DefaultRole::ADMINISTRATOR));

        Sanctum::actingAs($this->admin);
    }

    public function test_pipeline_stages_crud(): void
    {
        $create = $this->postJson('/api/crm/stages', [
            'name' => 'Novo Lead',
            'color' => 'blue',
            'outcome' => 'open',
            'position' => 1,
        ])->assertCreated();

        $stageId = $create->json('data.id');
        $this->assertNotEmpty($stageId);

        $this->getJson('/api/crm/stages')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Novo Lead');

        $this->patchJson("/api/crm/stages/{$stageId}", [
            'name' => 'Contato Inicial',
            'outcome' => 'qualified',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Contato Inicial')
            ->assertJsonPath('data.outcome', 'qualified');

        $this->deleteJson("/api/crm/stages/{$stageId}")->assertOk();
        $this->assertDatabaseMissing('crm_pipeline_stages', ['uuid' => $stageId]);
    }

    public function test_tags_crud_and_attachment_to_lead(): void
    {
        $tagId = $this->postJson('/api/crm/tags', [
            'name' => 'Inbound',
            'color' => 'emerald',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/crm/tags/{$tagId}", ['name' => 'Inbound Site'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Inbound Site');

        $lead = $this->postJson('/api/crm/leads', [
            'name' => 'Maria Silva',
            'company_name' => 'Silva Ltda',
            'tag_ids' => [$tagId],
        ])->assertCreated();

        $this->assertSame('Inbound Site', $lead->json('data.tags.0.name'));

        $this->getJson("/api/crm/leads?tag_id={$tagId}")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->deleteJson("/api/crm/tags/{$tagId}")->assertOk();
    }

    public function test_lead_crud_and_stage_change_records_activity(): void
    {
        $stageOpen = $this->postJson('/api/crm/stages', [
            'name' => 'Novo',
            'outcome' => 'open',
            'position' => 1,
        ])->assertCreated()->json('data.id');

        $stageQualified = $this->postJson('/api/crm/stages', [
            'name' => 'Qualificado',
            'outcome' => 'qualified',
            'position' => 2,
        ])->assertCreated()->json('data.id');

        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'João Pereira',
            'company_name' => 'Pereira Tech',
            'email' => 'joao@pereira.test',
            'phone' => '11999990000',
            'source' => 'website',
            'stage_id' => $stageOpen,
            'estimated_value' => 12500.50,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->json('data.id');

        $this->patchJson("/api/crm/leads/{$leadId}", [
            'stage_id' => $stageQualified,
        ])->assertOk()
            ->assertJsonPath('data.status', 'qualified')
            ->assertJsonPath('data.stage.id', $stageQualified);

        $show = $this->getJson("/api/crm/leads/{$leadId}")->assertOk();
        $activityTypes = collect($show->json('data.activities'))->pluck('type')->all();
        $this->assertContains('stage_changed', $activityTypes);

        $this->deleteJson("/api/crm/leads/{$leadId}")->assertOk();
        $this->assertSoftDeleted('crm_leads', ['uuid' => $leadId]);
    }

    public function test_manual_lead_activities(): void
    {
        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'Carla Mendes',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/crm/leads/{$leadId}/activities", [
            'type' => 'call',
            'body' => 'Ligação de descoberta realizada com sucesso.',
            'meta' => ['duration_min' => 15],
        ])->assertCreated()
            ->assertJsonPath('data.type', 'call')
            ->assertJsonPath('data.meta.duration_min', 15);
    }

    public function test_follow_ups_crud_and_completion(): void
    {
        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'Roberto Alves',
        ])->assertCreated()->json('data.id');

        $followUpId = $this->postJson('/api/crm/follow-ups', [
            'lead_id' => $leadId,
            'assigned_to' => $this->admin->uuid,
            'title' => 'Enviar proposta comercial',
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated()
            ->assertJsonPath('data.is_completed', false)
            ->json('data.id');

        $this->getJson('/api/crm/follow-ups?pending=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->patchJson("/api/crm/follow-ups/{$followUpId}", [
            'completed' => true,
        ])->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->getJson('/api/crm/follow-ups?pending=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->deleteJson("/api/crm/follow-ups/{$followUpId}")->assertOk();
    }

    public function test_convert_lead_creates_client_and_project_atomically_and_blocks_double_conversion(): void
    {
        $wonStageId = $this->postJson('/api/crm/stages', [
            'name' => 'Fechado',
            'outcome' => 'won',
            'position' => 5,
        ])->assertCreated()->json('data.id');

        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'Ana Costa',
            'company_name' => 'Costa Engenharia',
            'email' => 'ana@costa.test',
            'phone' => '41988887777',
            'estimated_value' => 18000,
        ])->assertCreated()->json('data.id');

        $convert = $this->postJson("/api/crm/leads/{$leadId}/convert", [
            'project_name' => 'Portal Costa Engenharia',
        ])->assertCreated();

        $clientUuid = $convert->json('data.client.id');
        $projectUuid = $convert->json('data.project.id');

        $this->assertNotEmpty($clientUuid);
        $this->assertNotEmpty($projectUuid);
        $this->assertSame($clientUuid, $convert->json('data.lead.client_id'));
        $this->assertSame($projectUuid, $convert->json('data.lead.project_id'));
        $this->assertSame('won', $convert->json('data.lead.status'));
        $this->assertSame($wonStageId, $convert->json('data.lead.stage.id'));

        $client = Client::query()->where('uuid', $clientUuid)->firstOrFail();
        $project = Project::query()->where('uuid', $projectUuid)->firstOrFail();
        $this->assertSame($this->tenant->id, $client->tenant_id);
        $this->assertSame($this->tenant->id, $project->tenant_id);
        $this->assertSame($client->id, $project->client_id);

        // Segunda conversão deve ser bloqueada sem criar duplicatas
        $this->postJson("/api/crm/leads/{$leadId}/convert")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lead']);

        $this->assertSame(1, Client::query()->where('name', 'Costa Engenharia')->count());
        $this->assertSame(1, Project::query()->where('name', 'Portal Costa Engenharia')->count());
    }

    public function test_funnel_report_returns_stage_breakdown_and_pipeline_value(): void
    {
        $stageOpen = $this->postJson('/api/crm/stages', [
            'name' => 'Novo',
            'outcome' => 'open',
            'position' => 1,
        ])->assertCreated()->json('data.id');

        $stageWon = $this->postJson('/api/crm/stages', [
            'name' => 'Ganho',
            'outcome' => 'won',
            'position' => 2,
        ])->assertCreated()->json('data.id');

        $stageLost = $this->postJson('/api/crm/stages', [
            'name' => 'Perdido',
            'outcome' => 'lost',
            'position' => 3,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/crm/leads', [
            'name' => 'Lead Aberto 1',
            'stage_id' => $stageOpen,
            'estimated_value' => 5000,
        ])->assertCreated();

        $this->postJson('/api/crm/leads', [
            'name' => 'Lead Aberto 2',
            'stage_id' => $stageOpen,
            'estimated_value' => 3000,
        ])->assertCreated();

        $this->postJson('/api/crm/leads', [
            'name' => 'Lead Ganho',
            'stage_id' => $stageWon,
            'estimated_value' => 10000,
        ])->assertCreated();

        $this->postJson('/api/crm/leads', [
            'name' => 'Lead Perdido',
            'stage_id' => $stageLost,
            'estimated_value' => 2000,
        ])->assertCreated();

        $report = $this->getJson('/api/crm/reports/funnel')->assertOk();

        $report->assertJsonPath('data.summary.total_leads', 4)
            ->assertJsonPath('data.summary.open_leads', 2)
            ->assertJsonPath('data.summary.won_leads', 1)
            ->assertJsonPath('data.summary.lost_leads', 1)
            ->assertJsonPath('data.summary.pipeline_value', 8000)
            ->assertJsonPath('data.summary.won_value', 10000)
            ->assertJsonPath('data.summary.conversion_rate', 25)
            ->assertJsonPath('data.stages.0.leads_count', 2)
            ->assertJsonPath('data.stages.0.total_value', 8000)
            ->assertJsonPath('data.stages.1.leads_count', 1)
            ->assertJsonPath('data.stages.1.total_value', 10000);
    }

    public function test_multi_tenant_isolation(): void
    {
        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'Lead Tenant A',
            'estimated_value' => 4500,
        ])->assertCreated()->json('data.id');

        $otherTenant = Tenant::factory()->create();
        $otherRole = new Role(['name' => 'CRM Admin B']);
        $otherRole->tenant_id = $otherTenant->id;
        $otherRole->save();
        $otherRole->grantPermissions(
            Permission::CRM_READ,
            Permission::CRM_CREATE,
            Permission::CRM_UPDATE,
            Permission::CRM_DELETE,
            Permission::CRM_MANAGE,
        );
        $otherAdmin = User::factory()->for($otherTenant)->create();
        $otherAdmin->assignRole($otherRole);

        Sanctum::actingAs($otherAdmin);

        $this->getJson('/api/crm/leads')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/crm/leads/{$leadId}")->assertNotFound();
        $this->postJson("/api/crm/leads/{$leadId}/convert")->assertNotFound();
    }

    public function test_acl_enforces_crm_permissions(): void
    {
        $leadId = $this->postJson('/api/crm/leads', [
            'name' => 'Lead ACL',
        ])->assertCreated()->json('data.id');

        $readerRole = Role::create(['name' => 'CRM Reader']);
        $readerRole->grantPermissions(Permission::CRM_READ);

        $reader = User::factory()->for($this->tenant)->create();
        $reader->assignRole($readerRole);

        Sanctum::actingAs($reader);

        $this->getJson('/api/crm/leads')->assertOk();
        $this->getJson('/api/crm/reports/funnel')->assertOk();
        $this->postJson('/api/crm/leads', ['name' => 'Bloqueado'])->assertForbidden();
        $this->postJson("/api/crm/leads/{$leadId}/convert")->assertForbidden();
        $this->postJson('/api/crm/stages', ['name' => 'Bloqueada'])->assertForbidden();

        $noPermUser = User::factory()->for($this->tenant)->create();
        Sanctum::actingAs($noPermUser);

        $this->getJson('/api/crm/leads')->assertForbidden();
    }
}
