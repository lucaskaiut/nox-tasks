<?php

namespace Tests\Feature\Mcp;

use App\Modules\ACL\Enums\Permission;
use App\Modules\ACL\Models\Role;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Finance\Enums\AccountType;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Mcp\Servers\WorkspaceServer;
use App\Modules\Mcp\Tools\Crm\AddCrmLeadNote;
use App\Modules\Mcp\Tools\Crm\CreateCrmLead;
use App\Modules\Mcp\Tools\Crm\GetCrmFunnel;
use App\Modules\Mcp\Tools\Crm\ListCrmLeads;
use App\Modules\Mcp\Tools\Crm\MoveCrmLead;
use App\Modules\Mcp\Tools\Finance\CreateFinanceTransaction;
use App\Modules\Mcp\Tools\Finance\GetCashFlow;
use App\Modules\Mcp\Tools\Finance\GetProfitability;
use App\Modules\Mcp\Tools\Finance\ListFinanceAccounts;
use App\Modules\Mcp\Tools\Finance\ListFinanceTransactions;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\PendingTestResponse;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class McpFinanceCrmTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
    }

    private function as(User $user): PendingTestResponse
    {
        app(CurrentTenant::class)->set($user->tenant);

        return WorkspaceServer::actingAs($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(TestResponse $response): array
    {
        return (fn () => $this->structuredContent())->call($response) ?? [];
    }

    /**
     * @param  list<Permission>  $permissions
     */
    private function makeUserWithPermissions(Tenant $tenant, array $permissions, string $slug): User
    {
        app(CurrentTenant::class)->set($tenant);

        $role = Role::create([
            'name' => $slug,
            'description' => $slug,
        ]);

        $role->grantPermissions(...$permissions);

        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($role);

        return $user->fresh('roles.permissions');
    }

    public function test_finance_tools_execute_for_authorized_user(): void
    {
        $user = $this->makeUserWithPermissions(
            $this->tenant,
            [Permission::MCP_USE, Permission::FINANCE_READ, Permission::FINANCE_CREATE],
            'finance-full',
        );

        $account = FinanceAccount::create([
            'name' => 'Conta Principal',
            'type' => AccountType::CHECKING,
            'initial_balance' => 1000,
            'is_active' => true,
        ]);

        $accountsResponse = $this->as($user)->tool(ListFinanceAccounts::class)->assertOk();
        $accounts = $this->data($accountsResponse);
        $this->assertSame(1, $accounts['meta']['total']);
        $this->assertSame($account->uuid, $accounts['data'][0]['id']);

        $createdResponse = $this->as($user)->tool(CreateFinanceTransaction::class, [
            'type' => TransactionType::INCOME->value,
            'status' => TransactionStatus::PAID->value,
            'description' => 'Mensalidade Cliente A',
            'amount' => 2500.50,
            'due_date' => '2026-12-10',
            'paid_at' => '2026-12-10',
            'account_id' => $account->uuid,
            'client_id' => $this->clientA->uuid,
            'project_id' => $this->projectA->uuid,
        ])->assertOk();

        $created = $this->data($createdResponse);
        $this->assertSame('Mensalidade Cliente A', $created['description']);
        $this->assertEquals(2500.50, $created['amount']);

        $listResponse = $this->as($user)->tool(ListFinanceTransactions::class, [
            'type' => TransactionType::INCOME->value,
        ])->assertOk();
        $this->assertSame(1, $this->data($listResponse)['meta']['total']);

        $cashFlowResponse = $this->as($user)->tool(GetCashFlow::class, [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertOk();
        $cashFlow = $this->data($cashFlowResponse);
        $this->assertEquals(2500.50, $cashFlow['realized']['income']);

        $profitabilityResponse = $this->as($user)->tool(GetProfitability::class, [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'scope' => 'paid',
        ])->assertOk();
        $profitability = $this->data($profitabilityResponse);
        $this->assertNotEmpty($profitability['by_client']);
        $this->assertEquals(2500.50, $profitability['by_client'][0]['revenue']);
    }

    public function test_finance_tools_enforce_acl_permissions(): void
    {
        $clientWithoutFinance = $this->clientUserA;

        $this->as($clientWithoutFinance)->tools()->assertNotRegistered([
            ListFinanceAccounts::class,
            ListFinanceTransactions::class,
            CreateFinanceTransaction::class,
            GetCashFlow::class,
            GetProfitability::class,
        ]);

        $readOnlyUser = $this->makeUserWithPermissions(
            $this->tenant,
            [Permission::MCP_USE, Permission::FINANCE_READ],
            'finance-reader',
        );

        $this->as($readOnlyUser)->tool(ListFinanceAccounts::class)->assertOk();
        $this->as($readOnlyUser)->tool(ListFinanceTransactions::class)->assertOk();
        $this->as($readOnlyUser)->tool(GetCashFlow::class)->assertOk();
        $this->as($readOnlyUser)->tool(GetProfitability::class)->assertOk();
        $this->as($readOnlyUser)->tool(CreateFinanceTransaction::class, [
            'type' => TransactionType::INCOME->value,
            'description' => 'Sem permissão',
            'amount' => 100,
            'due_date' => '2026-12-10',
        ])->assertNotRegistered();
    }

    public function test_finance_tools_isolate_tenants(): void
    {
        app(CurrentTenant::class)->set($this->tenant);

        $accountA = FinanceAccount::create([
            'name' => 'Conta Tenant A',
            'type' => AccountType::CHECKING,
            'initial_balance' => 5000,
            'is_active' => true,
        ]);

        FinanceTransaction::create([
            'type' => TransactionType::INCOME,
            'status' => TransactionStatus::PAID,
            'description' => 'Receita Tenant A',
            'amount' => 3000,
            'due_date' => '2026-12-10',
            'paid_at' => '2026-12-10',
            'account_id' => $accountA->id,
            'created_by' => $this->professional->id,
        ]);

        $otherTenant = Tenant::factory()->create();
        $otherUser = $this->makeUserWithPermissions(
            $otherTenant,
            [Permission::MCP_USE, Permission::FINANCE_READ, Permission::FINANCE_CREATE],
            'other-finance',
        );

        $accountsB = $this->data($this->as($otherUser)->tool(ListFinanceAccounts::class)->assertOk());
        $this->assertSame(0, $accountsB['meta']['total']);

        $transactionsB = $this->data($this->as($otherUser)->tool(ListFinanceTransactions::class)->assertOk());
        $this->assertSame(0, $transactionsB['meta']['total']);

        $cashFlowB = $this->data($this->as($otherUser)->tool(GetCashFlow::class, [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertOk());
        $this->assertEquals(0, $cashFlowB['realized']['income']);

        // Referencing Tenant A's account from Tenant B must fail validation.
        $this->as($otherUser)->tool(CreateFinanceTransaction::class, [
            'type' => TransactionType::INCOME->value,
            'description' => 'Tentativa cross-tenant',
            'amount' => 100,
            'due_date' => '2026-12-10',
            'account_id' => $accountA->uuid,
        ])->assertHasErrors();
    }

    public function test_crm_tools_execute_for_authorized_user(): void
    {
        $user = $this->makeUserWithPermissions(
            $this->tenant,
            [Permission::MCP_USE, Permission::CRM_READ, Permission::CRM_CREATE, Permission::CRM_UPDATE],
            'crm-full',
        );

        $stageNew = CrmPipelineStage::create([
            'name' => 'Novo',
            'color' => '#3b82f6',
            'position' => 0,
            'outcome' => CrmStageOutcome::OPEN,
        ]);

        $stageWon = CrmPipelineStage::create([
            'name' => 'Ganho',
            'color' => '#22c55e',
            'position' => 1,
            'outcome' => CrmStageOutcome::WON,
        ]);

        $created = $this->data($this->as($user)->tool(CreateCrmLead::class, [
            'name' => 'Lead Acme',
            'company_name' => 'Acme Corp',
            'email' => 'contato@acme.test',
            'stage_id' => $stageNew->uuid,
            'estimated_value' => 15000,
        ])->assertOk());

        $this->assertSame('Lead Acme', $created['name']);
        $this->assertSame(CrmStageOutcome::OPEN->value, $created['status']);

        $list = $this->data($this->as($user)->tool(ListCrmLeads::class, [
            'search' => 'Acme',
        ])->assertOk());
        $this->assertSame(1, $list['meta']['total']);
        $this->assertSame($created['id'], $list['data'][0]['id']);

        $note = $this->data($this->as($user)->tool(AddCrmLeadNote::class, [
            'lead_id' => $created['id'],
            'body' => 'Cliente pediu proposta comercial.',
            'type' => 'note',
        ])->assertOk());
        $this->assertSame('Cliente pediu proposta comercial.', $note['body']);

        $moved = $this->data($this->as($user)->tool(MoveCrmLead::class, [
            'lead_id' => $created['id'],
            'stage_id' => $stageWon->uuid,
        ])->assertOk());
        $this->assertSame($stageWon->uuid, $moved['stage']['id']);
        $this->assertSame(CrmStageOutcome::WON->value, $moved['status']);

        $funnel = $this->data($this->as($user)->tool(GetCrmFunnel::class)->assertOk());
        $this->assertSame(1, $funnel['summary']['total_leads']);
        $this->assertSame(1, $funnel['summary']['won_leads']);
        $this->assertEquals(15000.0, $funnel['summary']['won_value']);
    }

    public function test_create_lead_fills_whatsapp_prospect_fields(): void
    {
        $user = $this->makeUserWithPermissions(
            $this->tenant,
            [Permission::MCP_USE, Permission::CRM_READ, Permission::CRM_CREATE],
            'crm-prospector',
        );
        $fields = [
            'segment' => 'energia-solar',
            'city' => 'Curitiba',
            'website' => 'https://solar.test/',
            'source_url' => 'https://solar.test/contato',
            'whatsapp_message' => "Oi! Aqui é o Lucas.\n\nPosso te fazer uma pergunta?",
        ];

        $created = $this->data($this->as($user)->tool(CreateCrmLead::class, [
            'name' => 'Solar Teste',
            'phone' => '(41) 99876-5432',
            'source' => CrmLead::SOURCE_WHATSAPP_PROSPECTING,
            ...$fields,
        ])->assertOk());

        foreach ($fields as $field => $value) {
            $this->assertSame($value, $created[$field]);
        }

        Sanctum::actingAs($user);
        $this->getJson('/api/crm/prospects?segment=energia-solar&city=Curitiba')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $created['id'])
            ->assertJsonPath('data.0.whatsapp_message', $fields['whatsapp_message']);

        $this->as($user)->tool(CreateCrmLead::class, [
            'name' => 'Link inválido',
            'website' => 'javascript:alert(1)',
        ])->assertHasErrors();
    }

    public function test_crm_tools_enforce_acl_permissions(): void
    {
        $clientWithoutCrm = $this->clientUserA;

        $this->as($clientWithoutCrm)->tools()->assertNotRegistered([
            ListCrmLeads::class,
            CreateCrmLead::class,
            MoveCrmLead::class,
            AddCrmLeadNote::class,
            GetCrmFunnel::class,
        ]);

        $readOnlyUser = $this->makeUserWithPermissions(
            $this->tenant,
            [Permission::MCP_USE, Permission::CRM_READ],
            'crm-reader',
        );

        $this->as($readOnlyUser)->tool(ListCrmLeads::class)->assertOk();
        $this->as($readOnlyUser)->tool(GetCrmFunnel::class)->assertOk();
        $this->as($readOnlyUser)->tools()->assertNotRegistered([
            CreateCrmLead::class,
            MoveCrmLead::class,
            AddCrmLeadNote::class,
        ]);
    }

    public function test_crm_tools_isolate_tenants(): void
    {
        app(CurrentTenant::class)->set($this->tenant);

        $stageA = CrmPipelineStage::create([
            'name' => 'Qualificação A',
            'color' => '#3b82f6',
            'position' => 0,
            'outcome' => CrmStageOutcome::OPEN,
        ]);

        $leadA = CrmLead::create([
            'stage_id' => $stageA->id,
            'created_by' => $this->professional->id,
            'name' => 'Lead Secreto A',
            'status' => CrmStageOutcome::OPEN,
            'estimated_value' => 9000,
        ]);

        $otherTenant = Tenant::factory()->create();
        $otherUser = $this->makeUserWithPermissions(
            $otherTenant,
            [Permission::MCP_USE, Permission::CRM_READ, Permission::CRM_CREATE, Permission::CRM_UPDATE],
            'other-crm',
        );

        app(CurrentTenant::class)->set($otherTenant);
        $stageB = CrmPipelineStage::create([
            'name' => 'Qualificação B',
            'color' => '#10b981',
            'position' => 0,
            'outcome' => CrmStageOutcome::OPEN,
        ]);

        $leadsB = $this->data($this->as($otherUser)->tool(ListCrmLeads::class)->assertOk());
        $this->assertSame(0, $leadsB['meta']['total']);

        $funnelB = $this->data($this->as($otherUser)->tool(GetCrmFunnel::class)->assertOk());
        $this->assertSame(0, $funnelB['summary']['total_leads']);

        // Cannot move or add notes to Tenant A's lead from Tenant B.
        $this->as($otherUser)->tool(MoveCrmLead::class, [
            'lead_id' => $leadA->uuid,
            'stage_id' => $stageB->uuid,
        ])->assertHasErrors(['Recurso não encontrado.']);

        $this->as($otherUser)->tool(AddCrmLeadNote::class, [
            'lead_id' => $leadA->uuid,
            'body' => 'Tentativa cross-tenant',
        ])->assertHasErrors(['Recurso não encontrado.']);

        // Cannot create a lead referencing Tenant A's stage from Tenant B.
        $this->as($otherUser)->tool(CreateCrmLead::class, [
            'name' => 'Lead Cross-Tenant',
            'stage_id' => $stageA->uuid,
        ])->assertHasErrors();
    }
}
