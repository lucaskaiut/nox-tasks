<?php

namespace Tests\Feature\Crm;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\ACL\Enums\Permission;
use App\Modules\ACL\Models\Role;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Mcp\Servers\WorkspaceServer;
use App\Modules\Mcp\Tools\Crm\CreateCrmFollowUp;
use App\Modules\Mcp\Tools\Crm\ListCrmFollowUps;
use App\Modules\Mcp\Tools\Crm\UpdateCrmFollowUp;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmFollowUpTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private User $admin;

    private CrmLead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        // 30/12/2026, 09:00 em Brasília.
        Carbon::setTestNow('2026-12-30 12:00:00');

        app(CurrentTenant::class)->set($this->tenant);
        $this->admin = User::factory()->for($this->tenant)->create();
        $this->admin->assignRole($this->roleFor($this->tenant, DefaultRole::ADMINISTRATOR));
        $this->lead = CrmLead::create(['name' => 'Contato', 'company_name' => 'Solar Teste', 'phone' => '(43) 99999-0000']);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function tool(string $tool, array $arguments = [], ?User $user = null): TestResponse
    {
        $user ??= $this->admin;
        app(CurrentTenant::class)->set($user->tenant);

        return WorkspaceServer::actingAs($user)->tool($tool, $arguments);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(TestResponse $response): array
    {
        return (fn () => $this->structuredContent())->call($response) ?? [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function followUp(string $dueAt, array $attributes = []): CrmFollowUp
    {
        return CrmFollowUp::create([
            'lead_id' => $this->lead->id,
            'created_by' => $this->admin->id,
            'title' => 'Cobrar resposta',
            'due_at' => Carbon::parse($dueAt),
            ...$attributes,
        ]);
    }

    public function test_mcp_reads_dates_without_offset_as_brasilia_time(): void
    {
        $local = $this->data($this->tool(CreateCrmFollowUp::class, [
            'lead_id' => $this->lead->uuid,
            'title' => 'Cobrar resposta',
            'due_at' => '2026-12-30 17:00',
        ])->assertOk());
        $offset = $this->data($this->tool(CreateCrmFollowUp::class, [
            'lead_id' => $this->lead->uuid,
            'title' => 'Outro',
            'due_at' => '2026-12-30T17:00:00-03:00',
        ])->assertOk());

        $this->assertSame('2026-12-30T20:00:00+00:00', $local['due_at']);
        $this->assertSame('2026-12-30T20:00:00+00:00', $offset['due_at']);
        $this->assertSame('Solar Teste', $local['lead']['company_name']);
        $this->assertSame('5543999990000', $local['lead']['whatsapp_number']);
        $this->assertDatabaseHas('crm_lead_activities', [
            'lead_id' => $this->lead->id,
            'body' => 'Follow-up agendado: Cobrar resposta.',
        ]);
    }

    public function test_mcp_lists_what_is_due_until_the_end_of_the_day(): void
    {
        $overdue = $this->followUp('2026-12-29 12:00');
        // 23:30 de 30/12 em Brasília já é dia 31 em UTC.
        $tonight = $this->followUp('2026-12-31 02:30');
        $this->followUp('2026-12-31 03:30');
        $this->followUp('2026-12-29 12:00', ['completed_at' => now()]);

        $list = $this->data($this->tool(ListCrmFollowUps::class, ['due_until' => '2026-12-30'])->assertOk());

        $this->assertSame([$overdue->uuid, $tonight->uuid], array_column($list['data'], 'id'));
        $this->assertSame(3, $this->data($this->tool(ListCrmFollowUps::class))['meta']['total']);
        $this->assertSame(1, $this->data($this->tool(ListCrmFollowUps::class, ['completed' => true]))['meta']['total']);
    }

    public function test_mcp_completes_once_and_reopens(): void
    {
        $followUp = $this->followUp('2026-12-30 20:00');
        $complete = fn (bool $value) => $this->data($this->tool(UpdateCrmFollowUp::class, [
            'follow_up_id' => $followUp->uuid,
            'completed' => $value,
        ])->assertOk());

        $this->assertTrue($complete(true)['is_completed']);
        $complete(true);
        $this->assertSame(1, $this->lead->activities()->where('body', 'Follow-up concluído: Cobrar resposta.')->count());
        $this->assertFalse($complete(false)['is_completed']);
    }

    public function test_mcp_tools_respect_permissions_and_tenant(): void
    {
        $followUp = $this->followUp('2026-12-30 20:00');

        $role = Role::create(['name' => 'leitor', 'description' => 'leitor']);
        $role->grantPermissions(Permission::MCP_USE, Permission::CRM_READ);
        $reader = User::factory()->for($this->tenant)->create();
        $reader->assignRole($role);
        $this->tool(ListCrmFollowUps::class, [], $reader->fresh())->assertOk();
        $this->tool(CreateCrmFollowUp::class, ['lead_id' => $this->lead->uuid, 'title' => 'x', 'due_at' => '2026-12-31'], $reader->fresh())->assertHasErrors();
        $this->tool(UpdateCrmFollowUp::class, ['follow_up_id' => $followUp->uuid, 'completed' => true], $reader->fresh())->assertHasErrors();

        $otherTenant = Tenant::factory()->create();
        $outsider = User::factory()->for($otherTenant)->create();
        app(CurrentTenant::class)->set($otherTenant);
        $otherRole = Role::create(['name' => 'gestor', 'description' => 'gestor']);
        $otherRole->grantPermissions(Permission::MCP_USE, Permission::CRM_READ, Permission::CRM_UPDATE);
        $outsider->assignRole($otherRole);
        $this->assertSame(0, $this->data($this->tool(ListCrmFollowUps::class, [], $outsider->fresh())->assertOk())['meta']['total']);
        $this->tool(UpdateCrmFollowUp::class, ['follow_up_id' => $followUp->uuid, 'completed' => true], $outsider->fresh())->assertHasErrors();
        $this->assertNull(CrmFollowUp::withoutTenancy()->find($followUp->id)->completed_at);
    }

    public function test_reminder_is_sent_once_when_due_and_again_after_rescheduling(): void
    {
        $this->followUp('2026-12-30 13:00');
        $this->followUp('2026-12-30 11:00', ['completed_at' => now()]);
        $run = function (): void {
            app(CurrentTenant::class)->forget();
            $this->artisan('crm:send-follow-up-reminders')->assertSuccessful();
        };

        $run();
        $this->assertSame(0, $this->admin->notifications()->count());

        Carbon::setTestNow('2026-12-30 13:01:00');
        $run();
        $run();
        $this->assertSame(1, $this->admin->notifications()->count());

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Follow-up: Solar Teste')
            ->assertJsonPath('data.0.lead_id', $this->lead->uuid);

        $id = CrmFollowUp::withoutTenancy()->whereNull('completed_at')->value('uuid');
        $this->patchJson("/api/crm/follow-ups/{$id}", ['due_at' => '2026-12-31T13:00:00Z'])->assertOk();
        Carbon::setTestNow('2026-12-31 13:01:00');
        $run();
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    public function test_reminder_goes_to_assignee_and_skips_removed_leads(): void
    {
        $assignee = User::factory()->for($this->tenant)->create();
        $assignee->assignRole($this->roleFor($this->tenant, DefaultRole::ADMINISTRATOR));
        $this->followUp('2026-12-30 11:00', ['assigned_to' => $assignee->id]);

        $removed = CrmLead::create(['name' => 'Removido']);
        $this->followUp('2026-12-30 11:00', ['lead_id' => $removed->id]);
        $removed->delete();

        app(CurrentTenant::class)->forget();
        $this->artisan('crm:send-follow-up-reminders')->assertSuccessful();

        $this->assertSame(1, $assignee->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
    }
}
