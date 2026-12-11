<?php

namespace Tests\Feature\Finance;

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class FinanceContractsAndRecurrencesTest extends TestCase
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

    private function createClient(Tenant $tenant, string $name): Client
    {
        $client = new Client([
            'name' => $name,
            'email' => strtolower(preg_replace('/[^a-zA-Z0-9]+/', '.', $name)).'@example.test',
            'status' => 'active',
        ]);
        $client->tenant_id = $tenant->id;
        $client->save();

        return $client;
    }

    private function createProject(Tenant $tenant, Client $client, string $name): Project
    {
        $project = new Project(['name' => $name, 'status' => 'active']);
        $project->tenant_id = $tenant->id;
        $project->client_id = $client->id;
        $project->save();

        return $project;
    }

    public function test_manages_contracts_crud_and_optional_auto_recurrence(): void
    {
        $client = $this->createClient($this->tenant, 'Desentupidora KN');
        $project = $this->createProject($this->tenant, $client, 'Sistema de gestão KN');

        $contractId = $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'project_id' => $project->uuid,
            'title' => 'Manutenção mensal KN',
            'amount' => 3000.00,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => '2026-12-01',
            'due_day' => 10,
            'auto_create_recurrence' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Manutenção mensal KN')
            ->assertJsonPath('data.monthly_value', 3000)
            ->assertJsonPath('data.client.id', $client->uuid)
            ->assertJsonPath('data.project.id', $project->uuid)
            ->json('data.id');

        $this->assertDatabaseCount('finance_recurrences', 1);

        $this->getJson('/api/finance/contracts?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->patchJson("/api/finance/contracts/{$contractId}", [
            'amount' => 3500.00,
            'due_day' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('data.amount', 3500)
            ->assertJsonPath('data.due_day', 15);

        $this->deleteJson("/api/finance/contracts/{$contractId}")
            ->assertOk();

        $this->getJson("/api/finance/contracts/{$contractId}")
            ->assertNotFound();
    }

    public function test_manages_recurrences_crud_for_income_and_expense(): void
    {
        $client = $this->createClient($this->tenant, 'Eywa Terapias');

        $incomeId = $this->postJson('/api/finance/recurrences', [
            'type' => 'income',
            'description' => 'Mensalidade Eywa',
            'amount' => 2500.00,
            'frequency' => 'monthly',
            'due_day' => 5,
            'start_date' => '2026-12-01',
            'client_id' => $client->uuid,
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'income')
            ->assertJsonPath('data.monthly_value', 2500)
            ->json('data.id');

        $expenseId = $this->postJson('/api/finance/recurrences', [
            'type' => 'expense',
            'description' => 'Servidor Contabo',
            'amount' => 600.00,
            'frequency' => 'quarterly',
            'due_day' => 10,
            'start_date' => '2026-12-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.monthly_value', 200)
            ->json('data.id');

        $this->getJson('/api/finance/recurrences?type=expense')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $expenseId);

        $this->patchJson("/api/finance/recurrences/{$incomeId}", [
            'amount' => 2800.00,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.amount', 2800)
            ->assertJsonPath('data.is_active', false);

        $this->deleteJson("/api/finance/recurrences/{$expenseId}")
            ->assertOk();
    }

    public function test_generates_recurrent_transactions_idempotently_via_command_and_api(): void
    {
        $client = $this->createClient($this->tenant, 'Nuvemax');

        $this->postJson('/api/finance/recurrences', [
            'type' => 'income',
            'description' => 'Sustentação Nuvemax',
            'amount' => 4000.00,
            'frequency' => 'monthly',
            'due_day' => 10,
            'start_date' => '2026-12-01',
            'client_id' => $client->uuid,
        ])->assertCreated();

        $this->postJson('/api/finance/recurrences', [
            'type' => 'expense',
            'description' => 'Licença Trimestral',
            'amount' => 900.00,
            'frequency' => 'quarterly',
            'due_day' => 15,
            'start_date' => '2026-12-01',
        ])->assertCreated();

        // 1ª execução para 2026-12: gera 2 lançamentos
        $this->artisan('finance:generate-recurrences', ['--competence' => '2026-12'])
            ->assertSuccessful();

        $this->assertSame(2, FinanceTransaction::query()->where('competence_key', '2026-12')->count());

        // 2ª execução seguida para 2026-12: idempotente, mantém exatamente 2 lançamentos
        $this->artisan('finance:generate-recurrences', ['--competence' => '2026-12'])
            ->assertSuccessful();

        $this->assertSame(2, FinanceTransaction::query()->where('competence_key', '2026-12')->count());

        // Via API para 2027-01: apenas a mensal gera (trimestral pula janeiro)
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2027-01'])
            ->assertOk()
            ->assertJsonPath('data.competence', '2027-01')
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.skipped', 1);

        // Reexecução via API para 2027-01: 0 criados
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2027-01'])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.skipped', 2);
    }

    public function test_cancelling_contract_deactivates_recurrences_and_stops_generation(): void
    {
        $client = $this->createClient($this->tenant, 'Cliente Cancelamento');

        $contractId = $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Contrato Mensal',
            'amount' => 1500.00,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => '2026-12-01',
            'due_day' => 10,
            'auto_create_recurrence' => true,
        ])
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/finance/contracts/{$contractId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.monthly_value', 0);

        $this->assertFalse(FinanceRecurrence::query()->firstOrFail()->is_active);

        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('data.created', 0);
    }

    public function test_computes_mrr_arr_and_billing_summary_in_reports(): void
    {
        $client = $this->createClient($this->tenant, 'Cliente MRR');

        // Mensal: 2000/mês
        $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Contrato Mensal',
            'amount' => 2000.00,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => '2026-12-01',
            'auto_create_recurrence' => true,
        ])->assertCreated();

        // Trimestral: 3000 / 3 = 1000/mês
        $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Contrato Trimestral',
            'amount' => 3000.00,
            'billing_cycle' => 'quarterly',
            'status' => 'active',
            'start_date' => '2026-12-01',
            'auto_create_recurrence' => true,
        ])->assertCreated();

        // Avulso (one_time): não entra no MRR
        $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Implantação Avulsa',
            'amount' => 5000.00,
            'billing_cycle' => 'one_time',
            'status' => 'active',
            'start_date' => '2026-12-01',
        ])->assertCreated();

        // Despesa recorrente mensal: 500/mês
        $this->postJson('/api/finance/recurrences', [
            'type' => 'expense',
            'description' => 'Infraestrutura',
            'amount' => 500.00,
            'frequency' => 'monthly',
            'due_day' => 5,
            'start_date' => '2026-12-01',
        ])->assertCreated();

        $this->getJson('/api/finance/reports/mrr')
            ->assertOk()
            ->assertJsonPath('data.mrr', 3000)
            ->assertJsonPath('data.arr', 36000)
            ->assertJsonPath('data.active_contracts_count', 3)
            ->assertJsonPath('data.recurring_income_monthly', 3000)
            ->assertJsonPath('data.recurring_expense_monthly', 500)
            ->assertJsonPath('data.recurring_net_monthly', 2500);

        $this->getJson('/api/finance/reports/cash-flow?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.recurring.mrr', 3000)
            ->assertJsonPath('data.recurring.arr', 36000);
    }

    public function test_manages_managerial_billing_status_transitions(): void
    {
        $accountId = $this->postJson('/api/finance/accounts', [
            'name' => 'Conta Principal',
            'type' => 'checking',
            'initial_balance' => 0,
        ])->assertCreated()->json('data.id');

        $txId = $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'pending',
            'description' => 'Cobrança Dezembro',
            'amount' => 1200.00,
            'due_date' => Carbon::today()->addDays(5)->toDateString(),
            'account_id' => $accountId,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/transactions/{$txId}/billing-status", [
            'billing_status' => 'sent',
        ])
            ->assertOk()
            ->assertJsonPath('data.billing_status', 'sent');

        $this->assertNotNull(FinanceTransaction::query()->where('uuid', $txId)->firstOrFail()->billing_sent_at);

        // Liquidar o lançamento sincroniza billing_status para paid
        $this->postJson("/api/finance/transactions/{$txId}/pay", [
            'account_id' => $accountId,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.billing_status', 'paid');

        // Lançamento vencido com billing_status pending aparece como overdue
        $overdueTxId = $this->postJson('/api/finance/transactions', [
            'type' => 'income',
            'status' => 'pending',
            'description' => 'Cobrança Atrasada',
            'amount' => 800.00,
            'due_date' => Carbon::today()->subDays(3)->toDateString(),
            'account_id' => $accountId,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/finance/transactions/{$overdueTxId}/billing-status", [
            'billing_status' => 'pending',
        ])
            ->assertOk()
            ->assertJsonPath('data.billing_status', 'overdue');
    }

    public function test_enforces_strict_multi_tenant_isolation_on_contracts_and_recurrences(): void
    {
        $otherTenant = $this->createTenantWithRoles(['domain' => 'outro-contracts.com.br']);
        $otherClient = $this->createClient($otherTenant, 'Cliente Outro Tenant');

        // 422 ao tentar criar contrato com client_id de outro tenant
        $this->postJson('/api/finance/contracts', [
            'client_id' => $otherClient->uuid,
            'title' => 'Contrato Indevido',
            'amount' => 1000.00,
            'billing_cycle' => 'monthly',
            'start_date' => '2026-12-01',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id']);

        // Criar contrato e recorrência no tenant atual
        $client = $this->createClient($this->tenant, 'Cliente Tenant A');

        $contractId = $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Contrato Tenant A',
            'amount' => 1000.00,
            'billing_cycle' => 'monthly',
            'start_date' => '2026-12-01',
            'auto_create_recurrence' => true,
        ])->assertCreated()->json('data.id');

        $recurrenceId = FinanceRecurrence::query()->firstOrFail()->uuid;

        // Autenticar como admin do outro tenant
        $otherAdmin = User::factory()->for($otherTenant)->create();
        $otherAdmin->assignRole($this->roleFor($otherTenant, DefaultRole::ADMINISTRATOR));
        Sanctum::actingAs($otherAdmin);

        // 404 ao tentar acessar contrato ou recorrência do tenant A
        $this->getJson("/api/finance/contracts/{$contractId}")->assertNotFound();
        $this->getJson("/api/finance/recurrences/{$recurrenceId}")->assertNotFound();

        // 422 ao tentar vincular recorrência a contract_id de outro tenant
        $this->postJson('/api/finance/recurrences', [
            'type' => 'income',
            'description' => 'Recorrência Indevida',
            'amount' => 500.00,
            'frequency' => 'monthly',
            'start_date' => '2026-12-01',
            'contract_id' => $contractId,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contract_id']);
    }

    public function test_supports_weekly_contracts_recurrences_and_mrr_calculation(): void
    {
        $client = $this->createClient($this->tenant, 'Nuvemax');

        $contractId = $this->postJson('/api/finance/contracts', [
            'client_id' => $client->uuid,
            'title' => 'Retainer semanal Nuvemax',
            'amount' => 500.00,
            'billing_cycle' => 'weekly',
            'status' => 'active',
            'start_date' => '2026-12-01',
            'auto_create_recurrence' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.billing_cycle', 'weekly')
            ->assertJsonPath('data.billing_cycle_label', 'Semanal')
            ->assertJsonPath('data.monthly_value', 2166.67)
            ->json('data.id');

        $recurrence = FinanceRecurrence::query()->firstOrFail();
        $this->assertSame('weekly', $recurrence->frequency->value);
        $this->assertSame(2166.67, $recurrence->monthlyValue());

        $this->getJson('/api/finance/reports/mrr')
            ->assertOk()
            ->assertJsonPath('data.mrr', 2166.67)
            ->assertJsonPath('data.recurring_income_monthly', 2166.67)
            ->assertJsonPath('data.by_cycle.0.billing_cycle', 'weekly')
            ->assertJsonPath('data.by_cycle.0.mrr', 2166.67);

        // PATCH contrato alterando valor e mantendo weekly
        $this->patchJson("/api/finance/contracts/{$contractId}", [
            'billing_cycle' => 'weekly',
            'amount' => 600.00,
        ])
            ->assertOk()
            ->assertJsonPath('data.billing_cycle', 'weekly')
            ->assertJsonPath('data.monthly_value', 2600);

        // Criação e edição de recorrência avulsa weekly
        $standaloneId = $this->postJson('/api/finance/recurrences', [
            'type' => 'expense',
            'description' => 'Fornecedor semanal',
            'amount' => 250.00,
            'frequency' => 'weekly',
            'start_date' => '2026-12-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.frequency', 'weekly')
            ->assertJsonPath('data.frequency_label', 'Semanal')
            ->assertJsonPath('data.monthly_value', 1083.33)
            ->json('data.id');

        $this->patchJson("/api/finance/recurrences/{$standaloneId}", [
            'frequency' => 'weekly',
            'amount' => 300.00,
        ])
            ->assertOk()
            ->assertJsonPath('data.frequency', 'weekly')
            ->assertJsonPath('data.monthly_value', 1300);
    }

    public function test_generates_weekly_transactions_idempotently_respecting_date_bounds(): void
    {
        $client = $this->createClient($this->tenant, 'Nuvemax');

        // Sem data de término, começando em 2026-12-01 (terça-feira)
        // Dezembro/2026: 01, 08, 15, 22, 29 (5 ocorrências)
        // Janeiro/2027: 05, 12, 19, 26 (4 ocorrências)
        $this->postJson('/api/finance/recurrences', [
            'type' => 'income',
            'description' => 'Mensalidade semanal Nuvemax',
            'amount' => 500.00,
            'frequency' => 'weekly',
            'start_date' => '2026-12-01',
            'client_id' => $client->uuid,
        ])->assertCreated();

        // Recorrência com start_date e end_date dentro de dezembro/2026: 10 e 17 (2 ocorrências)
        $this->postJson('/api/finance/recurrences', [
            'type' => 'expense',
            'description' => 'Consultoria pontual semanal',
            'amount' => 200.00,
            'frequency' => 'weekly',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-20',
        ])->assertCreated();

        // Competência anterior ao start_date não gera nada
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2026-11'])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.skipped', 2);

        // Dezembro/2026 gera 5 + 2 = 7 lançamentos
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('data.competence', '2026-12')
            ->assertJsonPath('data.created', 7)
            ->assertJsonPath('data.skipped', 0);

        $nuvemaxRecurrence = FinanceRecurrence::query()
            ->where('description', 'Mensalidade semanal Nuvemax')
            ->firstOrFail();
        $this->assertSame('2026-12', $nuvemaxRecurrence->last_generated_competence);

        $nuvemaxKeys = FinanceTransaction::query()
            ->where('recurrence_id', $nuvemaxRecurrence->getKey())
            ->orderBy('competence_key')
            ->pluck('competence_key')
            ->all();
        $this->assertSame(
            ['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29'],
            $nuvemaxKeys
        );

        $boundedRecurrence = FinanceRecurrence::query()
            ->where('description', 'Consultoria pontual semanal')
            ->firstOrFail();
        $boundedKeys = FinanceTransaction::query()
            ->where('recurrence_id', $boundedRecurrence->getKey())
            ->orderBy('competence_key')
            ->pluck('competence_key')
            ->all();
        $this->assertSame(['2026-12-10', '2026-12-17'], $boundedKeys);

        // Idempotência: rodar novamente para 2026-12 não duplica
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.skipped', 7);

        // Janeiro/2027: Nuvemax gera 4 ocorrências (05, 12, 19, 26); a limitada por end_date é ignorada
        $this->postJson('/api/finance/recurrences/generate', ['competence' => '2027-01'])
            ->assertOk()
            ->assertJsonPath('data.created', 4)
            ->assertJsonPath('data.skipped', 1);

        $janKeys = FinanceTransaction::query()
            ->where('recurrence_id', $nuvemaxRecurrence->getKey())
            ->where('competence_key', 'like', '2027-01-%')
            ->orderBy('competence_key')
            ->pluck('competence_key')
            ->all();
        $this->assertSame(['2027-01-05', '2027-01-12', '2027-01-19', '2027-01-26'], $janKeys);
    }
}
