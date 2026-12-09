<?php

namespace Tests\Feature\Finance;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class FinanceModuleTest extends TestCase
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

    public function test_manages_accounts_and_computes_dynamic_balance(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Conta Inter PJ',
            'type' => 'digital',
            'initial_balance' => 1000.00,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Conta Inter PJ')
            ->assertJsonPath('data.current_balance', 1000)
            ->json('data.id');

        // Receita liquidada (+5000)
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'paid',
            'description' => 'Implantação WhatsApp + IA',
            'amount' => 5000.00,
            'due_date' => '2026-12-05',
            'paid_at' => '2026-12-05',
            'account_id' => $accountId,
        ])->assertCreated();

        // Despesa liquidada (-1200.50)
        $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'status' => 'paid',
            'description' => 'Servidor Contabo',
            'amount' => 1200.50,
            'due_date' => '2026-12-06',
            'paid_at' => '2026-12-06',
            'account_id' => $accountId,
        ])->assertCreated();

        // Despesa pendente (-800) não altera saldo atual
        $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'status' => 'pending',
            'description' => 'API OpenAI dezembro',
            'amount' => 800.00,
            'due_date' => '2026-12-20',
            'account_id' => $accountId,
        ])->assertCreated();

        $this->getJson("/api/finance/accounts/{$accountId}")
            ->assertOk()
            ->assertJsonPath('data.current_balance', 4799.5);

        // Não permite deletar conta com lançamentos vinculados
        $this->deleteJson("/api/finance/accounts/{$accountId}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account']);
    }

    public function test_manages_categories_and_enforces_type_consistency(): void
    {
        $incomeCategoryId = $this->postJson('/api/finance/categories', [
            'name' => 'Serviços de IA',
            'type' => 'income',
            'color' => '#16a34a',
        ])->assertCreated()->json('data.id');

        // Duplicidade no mesmo tipo rejeitada
        $this->postJson('/api/finance/categories', [
            'name' => 'Serviços de IA',
            'type' => 'income',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        // Mesmo nome em tipo diferente é permitido
        $this->postJson('/api/finance/categories', [
            'name' => 'Serviços de IA',
            'type' => 'expense',
        ])->assertCreated();

        // Lançamento expense com categoria income é rejeitado
        $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'description' => 'Teste incompatível',
            'amount' => 100.00,
            'due_date' => '2026-12-10',
            'category_id' => $incomeCategoryId,
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        // Cria lançamento compatível e impede troca de tipo da categoria
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Receita compatível',
            'amount' => 1500.00,
            'due_date' => '2026-12-10',
            'category_id' => $incomeCategoryId,
        ])->assertCreated();

        $this->patchJson("/api/finance/categories/{$incomeCategoryId}", ['type' => 'expense'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_infers_client_from_project_and_pays_pending_transaction(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Caixa Principal',
            'initial_balance' => 0,
        ])->assertCreated()->json('data.id');

        // Passa apenas project_id -> client_id é derivado do projeto
        $txId = $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Parcela 1 - Projeto A',
            'amount' => 4000.00,
            'due_date' => '2026-12-15',
            'project_id' => $this->projectA->uuid,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.client.id', $this->clientA->uuid)
            ->assertJsonPath('data.project.id', $this->projectA->uuid)
            ->json('data.id');

        // Rejeita projeto que não pertence ao cliente informado
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Projeto de outro cliente',
            'amount' => 1000.00,
            'due_date' => '2026-12-15',
            'client_id' => $this->clientB->uuid,
            'project_id' => $this->projectA->uuid,
        ])->assertUnprocessable()->assertJsonValidationErrors(['project_id']);

        // Liquida o lançamento pendente
        $this->postJson("/api/finance/transactions/{$txId}/pay", [
            'account_id' => $accountId,
            'paid_at' => '2026-12-12',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.paid_at', '2026-12-12')
            ->assertJsonPath('data.account.id', $accountId);

        // Cancelar limpa paid_at e impede liquidação posterior
        $this->postJson("/api/finance/transactions/{$txId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.paid_at', null);

        $this->postJson("/api/finance/transactions/{$txId}/pay", ['account_id' => $accountId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_generates_cash_flow_and_profitability_reports(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Banco Nox',
            'initial_balance' => 500.00,
        ])->assertCreated()->json('data.id');

        $revCategory = $this->postJson('/api/finance/categories', [
            'name' => 'Projetos',
            'type' => 'income',
        ])->assertCreated()->json('data.id');

        $costCategory = $this->postJson('/api/finance/categories', [
            'name' => 'Infraestrutura',
            'type' => 'expense',
        ])->assertCreated()->json('data.id');

        // Receita paga no período vinculada ao Projeto A
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'paid',
            'description' => 'Entrega Projeto A',
            'amount' => 6000.00,
            'due_date' => '2026-12-05',
            'paid_at' => '2026-12-05',
            'account_id' => $accountId,
            'category_id' => $revCategory,
            'project_id' => $this->projectA->uuid,
        ])->assertCreated();

        // Despesa paga no período vinculada ao Projeto A
        $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'status' => 'paid',
            'description' => 'API LLM Projeto A',
            'amount' => 1500.00,
            'due_date' => '2026-12-06',
            'paid_at' => '2026-12-06',
            'account_id' => $accountId,
            'category_id' => $costCategory,
            'project_id' => $this->projectA->uuid,
        ])->assertCreated();

        // Receita pendente vencida (antes de hoje)
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'pending',
            'description' => 'Mensalidade atrasada Cliente B',
            'amount' => 2000.00,
            'due_date' => now()->subDays(5)->toDateString(),
            'client_id' => $this->clientB->uuid,
        ])->assertCreated();

        // Despesa pendente futura dentro do período
        $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'status' => 'pending',
            'description' => 'Domínio anual',
            'amount' => 200.00,
            'due_date' => '2026-12-20',
        ])->assertCreated();

        // Lançamento cancelado não entra em previsto nem realizado
        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'cancelled',
            'description' => 'Proposta cancelada',
            'amount' => 9999.00,
            'due_date' => '2026-12-10',
        ])->assertCreated();

        $this->getJson('/api/finance/reports/cash-flow?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.consolidated_balance', 5000)
            ->assertJsonPath('data.realized.income', 6000)
            ->assertJsonPath('data.realized.expense', 1500)
            ->assertJsonPath('data.realized.net', 4500)
            ->assertJsonPath('data.overdue.receivable', 2000)
            ->assertJsonPath('data.overdue.receivable_count', 1);

        // Rentabilidade paga: apenas Projeto A / Cliente A (margem 4500 = 75%)
        $this->getJson('/api/finance/reports/profitability?scope=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data.by_client')
            ->assertJsonPath('data.by_client.0.client_id', $this->clientA->uuid)
            ->assertJsonPath('data.by_client.0.revenue', 6000)
            ->assertJsonPath('data.by_client.0.cost', 1500)
            ->assertJsonPath('data.by_client.0.margin', 4500)
            ->assertJsonPath('data.by_client.0.margin_percent', 75)
            ->assertJsonCount(1, 'data.by_project')
            ->assertJsonPath('data.by_project.0.project_id', $this->projectA->uuid)
            ->assertJsonPath('data.by_project.0.margin', 4500);

        // Rentabilidade scope=all inclui Cliente B (pendente 2000)
        $this->getJson('/api/finance/reports/profitability?scope=all')
            ->assertOk()
            ->assertJsonCount(2, 'data.by_client');
    }

    public function test_enforces_tenant_isolation_and_acl_permissions(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Conta Tenant A',
        ])->assertCreated()->json('data.id');

        $txId = $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Receita Tenant A',
            'amount' => 1000.00,
            'due_date' => '2026-12-10',
            'account_id' => $accountId,
        ])->assertCreated()->json('data.id');

        // Profissional e Cliente do mesmo tenant não têm permissão financeira (403)
        Sanctum::actingAs($this->professional);
        $this->getJson('/api/finance/accounts')->assertForbidden();
        $this->getJson('/api/finance/reports/cash-flow')->assertForbidden();

        Sanctum::actingAs($this->clientUserA);
        $this->getJson('/api/finance/transactions')->assertForbidden();

        // Administrador de outro tenant não acessa recursos do Tenant A (404) nem referencia UUIDs estrangeiros (422)
        $otherTenant = $this->createTenantWithRoles(['domain' => 'outro-finance.com.br']);
        $otherAdmin = User::factory()->for($otherTenant)->create();
        $otherAdmin->assignRole($this->roleFor($otherTenant, DefaultRole::ADMINISTRATOR));

        Sanctum::actingAs($otherAdmin);

        $this->getJson('/api/finance/accounts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/finance/accounts/{$accountId}")->assertNotFound();
        $this->getJson("/api/finance/transactions/{$txId}")->assertNotFound();

        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Tentativa cross-tenant',
            'amount' => 500.00,
            'due_date' => '2026-12-10',
            'account_id' => $accountId,
        ])->assertUnprocessable()->assertJsonValidationErrors(['account_id']);

        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'description' => 'Tentativa cliente estrangeiro',
            'amount' => 500.00,
            'due_date' => '2026-12-10',
            'client_id' => $this->clientA->uuid,
        ])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);
    }

    public function test_filters_updates_and_deletes_transactions(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Conta Operacional',
            'initial_balance' => 100.00,
        ])->assertCreated()->json('data.id');

        $overdueId = $this->postJson('/api/finance/transactions', [
            'type' => 'expense',
            'status' => 'pending',
            'description' => 'Fatura vencida Contabo',
            'amount' => 300.00,
            'due_date' => now()->subDays(3)->toDateString(),
            'reference' => 'INV-001',
            'account_id' => $accountId,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'pending',
            'description' => 'Recebimento futuro Projeto B',
            'amount' => 2500.00,
            'due_date' => now()->addDays(10)->toDateString(),
            'project_id' => $this->projectB->uuid,
        ])->assertCreated();

        $this->getJson('/api/finance/transactions?overdue=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $overdueId);

        $this->getJson("/api/finance/transactions?project_id={$this->projectB->uuid}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.client.id', $this->clientB->uuid);

        $this->getJson('/api/finance/transactions?search=INV-001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $overdueId);

        $this->patchJson("/api/finance/transactions/{$overdueId}", [
            'amount' => 350.00,
            'status' => 'paid',
            'paid_at' => now()->toDateString(),
        ])
            ->assertOk()
            ->assertJsonPath('data.amount', 350)
            ->assertJsonPath('data.status', 'paid');

        // Conta passou de 100 para -250 após despesa paga de 350
        $this->getJson("/api/finance/accounts/{$accountId}")
            ->assertOk()
            ->assertJsonPath('data.current_balance', -250);

        $this->deleteJson("/api/finance/transactions/{$overdueId}")
            ->assertOk();

        // Após soft delete da despesa, saldo volta para 100
        $this->getJson("/api/finance/accounts/{$accountId}")
            ->assertOk()
            ->assertJsonPath('data.current_balance', 100);
    }

    public function test_prevents_double_payment_and_preserves_soft_deleted_relations_and_report_period(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Conta Principal',
            'initial_balance' => 0,
        ])->assertCreated()->json('data.id');

        $categoryId = $this->postJson('/api/finance/categories', [
            'name' => 'Consultoria Legada',
            'type' => 'income',
        ])->assertCreated()->json('data.id');

        $txId = $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'pending',
            'description' => 'Consultoria mensal',
            'amount' => 3000.00,
            'due_date' => '2026-11-10',
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'project_id' => $this->projectA->uuid,
        ])->assertCreated()->json('data.id');

        // Liquida uma vez e rejeita segunda liquidação
        $this->postJson("/api/finance/transactions/{$txId}/pay", [
            'paid_at' => '2026-11-12',
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $this->postJson("/api/finance/transactions/{$txId}/pay", [
            'paid_at' => '2026-11-15',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        // Soft delete da categoria não pode apagar vínculo histórico ao editar notas nem quebrar relatório
        $this->deleteJson("/api/finance/categories/{$categoryId}")->assertOk();

        $this->patchJson("/api/finance/transactions/{$txId}", [
            'notes' => 'Observação adicionada após arquivar categoria',
        ])
            ->assertOk()
            ->assertJsonPath('data.category.id', $categoryId)
            ->assertJsonPath('data.category.name', 'Consultoria Legada');

        // cash-flow com apenas end_date deriva start_date do início do mesmo mês (2026-11-01..2026-11-20)
        $this->getJson('/api/finance/reports/cash-flow?end_date=2026-11-20')
            ->assertOk()
            ->assertJsonPath('data.period.start_date', '2026-11-01')
            ->assertJsonPath('data.period.end_date', '2026-11-20')
            ->assertJsonPath('data.realized.income', 3000)
            ->assertJsonPath('data.by_category.0.category_id', $categoryId)
            ->assertJsonPath('data.by_category.0.category_name', 'Consultoria Legada');
    }
}
