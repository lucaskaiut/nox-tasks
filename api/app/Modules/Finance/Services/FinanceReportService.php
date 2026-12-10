<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceContract;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\Finance\Models\FinanceTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FinanceReportService
{
    public function __construct(private readonly FinanceAccountService $accounts) {}

    /**
     * Fluxo de caixa gerencial: saldos atuais, realizado (por paid_at),
     * previsto (por due_date, não cancelado), vencidos e breakdown por categoria.
     *
     * @return array<string, mixed>
     */
    public function cashFlow(string $startDate, string $endDate): array
    {
        $activeAccounts = FinanceAccount::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $movements = $this->accounts->computeMovementsByAccount($activeAccounts->pluck('id')->all());

        $accountsSummary = [];
        $consolidatedBalance = 0.0;
        foreach ($activeAccounts as $account) {
            $current = round((float) $account->initial_balance + ($movements[$account->getKey()] ?? 0.0), 2);
            $consolidatedBalance += $current;
            $accountsSummary[] = [
                'id' => $account->uuid,
                'name' => $account->name,
                'type' => $account->type->value,
                'currency' => $account->currency,
                'current_balance' => $current,
            ];
        }

        $realizedRows = FinanceTransaction::query()
            ->selectRaw('type, SUM(amount) as total')
            ->where('status', TransactionStatus::PAID->value)
            ->whereDate('paid_at', '>=', $startDate)
            ->whereDate('paid_at', '<=', $endDate)
            ->groupBy('type')
            ->get();

        $realizedIncome = 0.0;
        $realizedExpense = 0.0;
        foreach ($realizedRows as $row) {
            $typeValue = $row->type instanceof TransactionType ? $row->type->value : (string) $row->type;
            if ($typeValue === TransactionType::INCOME->value) {
                $realizedIncome = round((float) $row->total, 2);
            } else {
                $realizedExpense = round((float) $row->total, 2);
            }
        }

        $projectedRows = FinanceTransaction::query()
            ->selectRaw('type, SUM(amount) as total')
            ->whereIn('status', [TransactionStatus::PENDING->value, TransactionStatus::PAID->value])
            ->whereDate('due_date', '>=', $startDate)
            ->whereDate('due_date', '<=', $endDate)
            ->groupBy('type')
            ->get();

        $projectedIncome = 0.0;
        $projectedExpense = 0.0;
        foreach ($projectedRows as $row) {
            $typeValue = $row->type instanceof TransactionType ? $row->type->value : (string) $row->type;
            if ($typeValue === TransactionType::INCOME->value) {
                $projectedIncome = round((float) $row->total, 2);
            } else {
                $projectedExpense = round((float) $row->total, 2);
            }
        }

        $today = Carbon::today()->toDateString();
        $overdueRows = FinanceTransaction::query()
            ->selectRaw('type, COUNT(*) as qty, SUM(amount) as total')
            ->where('status', TransactionStatus::PENDING->value)
            ->whereDate('due_date', '<', $today)
            ->groupBy('type')
            ->get();

        $overdueReceivable = 0.0;
        $overduePayable = 0.0;
        $overdueReceivableCount = 0;
        $overduePayableCount = 0;
        foreach ($overdueRows as $row) {
            $typeValue = $row->type instanceof TransactionType ? $row->type->value : (string) $row->type;
            if ($typeValue === TransactionType::INCOME->value) {
                $overdueReceivable = round((float) $row->total, 2);
                $overdueReceivableCount = (int) $row->qty;
            } else {
                $overduePayable = round((float) $row->total, 2);
                $overduePayableCount = (int) $row->qty;
            }
        }

        $byCategoryRows = FinanceTransaction::query()
            ->with('category')
            ->selectRaw('category_id, type, SUM(amount) as total, COUNT(*) as qty')
            ->where('status', TransactionStatus::PAID->value)
            ->whereDate('paid_at', '>=', $startDate)
            ->whereDate('paid_at', '<=', $endDate)
            ->groupBy('category_id', 'type')
            ->get();

        $byCategory = $byCategoryRows->map(function ($row): array {
            $typeValue = $row->type instanceof TransactionType ? $row->type->value : (string) $row->type;

            return [
                'category_id' => $row->category?->uuid,
                'category_name' => $row->category?->name ?? 'Sem categoria',
                'type' => $typeValue,
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->qty,
            ];
        })->values()->all();

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'consolidated_balance' => round($consolidatedBalance, 2),
            'accounts' => $accountsSummary,
            'realized' => [
                'income' => $realizedIncome,
                'expense' => $realizedExpense,
                'net' => round($realizedIncome - $realizedExpense, 2),
            ],
            'projected' => [
                'income' => $projectedIncome,
                'expense' => $projectedExpense,
                'net' => round($projectedIncome - $projectedExpense, 2),
            ],
            'overdue' => [
                'receivable' => $overdueReceivable,
                'receivable_count' => $overdueReceivableCount,
                'payable' => $overduePayable,
                'payable_count' => $overduePayableCount,
            ],
            'by_category' => $byCategory,
            'recurring' => $this->mrr(),
        ];
    }

    /**
     * MRR, recorrência contratada (receitas e despesas mensais normalizadas) e
     * resumo gerencial de cobranças.
     *
     * @return array<string, mixed>
     */
    public function mrr(): array
    {
        $activeContracts = FinanceContract::query()
            ->where('status', ContractStatus::ACTIVE->value)
            ->get();

        $mrr = 0.0;
        $byCycle = [];

        foreach ($activeContracts as $contract) {
            $cycleKey = $contract->billing_cycle?->value ?? 'unknown';
            $monthly = $contract->monthlyValue();
            $mrr += $monthly;

            $byCycle[$cycleKey] ??= [
                'billing_cycle' => $cycleKey,
                'count' => 0,
                'total_amount' => 0.0,
                'mrr' => 0.0,
            ];
            $byCycle[$cycleKey]['count']++;
            $byCycle[$cycleKey]['total_amount'] = round($byCycle[$cycleKey]['total_amount'] + (float) $contract->amount, 2);
            $byCycle[$cycleKey]['mrr'] = round($byCycle[$cycleKey]['mrr'] + $monthly, 2);
        }

        $activeRecurrences = FinanceRecurrence::query()
            ->with('contract')
            ->where('is_active', true)
            ->get();

        $recurringIncomeMonthly = 0.0;
        $recurringExpenseMonthly = 0.0;
        foreach ($activeRecurrences as $recurrence) {
            if ($recurrence->contract !== null && $recurrence->contract->status !== ContractStatus::ACTIVE) {
                continue;
            }
            $monthly = $recurrence->monthlyValue();
            if ($recurrence->type === TransactionType::INCOME) {
                $recurringIncomeMonthly += $monthly;
            } else {
                $recurringExpenseMonthly += $monthly;
            }
        }

        $billingSummary = [
            BillingStatus::PENDING->value => ['count' => 0, 'total' => 0.0],
            BillingStatus::SENT->value => ['count' => 0, 'total' => 0.0],
            BillingStatus::PAID->value => ['count' => 0, 'total' => 0.0],
            BillingStatus::OVERDUE->value => ['count' => 0, 'total' => 0.0],
        ];

        $billedTransactions = FinanceTransaction::query()
            ->where('status', '!=', TransactionStatus::CANCELLED->value)
            ->whereNotNull('billing_status')
            ->get();

        foreach ($billedTransactions as $tx) {
            $effective = $tx->effectiveBillingStatus();
            if ($effective === null) {
                continue;
            }
            $key = $effective->value;
            $billingSummary[$key]['count']++;
            $billingSummary[$key]['total'] = round($billingSummary[$key]['total'] + (float) $tx->amount, 2);
        }

        $mrr = round($mrr, 2);
        $recurringIncomeMonthly = round($recurringIncomeMonthly, 2);
        $recurringExpenseMonthly = round($recurringExpenseMonthly, 2);

        return [
            'mrr' => $mrr,
            'arr' => round($mrr * 12, 2),
            'active_contracts_count' => $activeContracts->count(),
            'recurring_income_monthly' => $recurringIncomeMonthly,
            'recurring_expense_monthly' => $recurringExpenseMonthly,
            'recurring_net_monthly' => round($recurringIncomeMonthly - $recurringExpenseMonthly, 2),
            'by_cycle' => array_values($byCycle),
            'billing_summary' => $billingSummary,
        ];
    }

    /**
     * Rentabilidade por cliente e por projeto (receitas - despesas vinculadas).
     * Por padrão considera lançamentos liquidados (`paid`), mas aceita `all`
     * (liquidados + pendentes) para visão gerencial de carteira.
     *
     * @return array<string, mixed>
     */
    public function profitability(?string $startDate = null, ?string $endDate = null, string $scope = 'paid'): array
    {
        $statuses = $scope === 'all'
            ? [TransactionStatus::PAID->value, TransactionStatus::PENDING->value]
            : [TransactionStatus::PAID->value];

        $dateColumn = $scope === 'all' ? 'due_date' : 'paid_at';

        $transactions = FinanceTransaction::query()
            ->with(['client:id,uuid,name', 'project:id,uuid,name,client_id'])
            ->whereIn('status', $statuses)
            ->when(filled($startDate), fn (Builder $q) => $q->whereDate($dateColumn, '>=', $startDate))
            ->when(filled($endDate), fn (Builder $q) => $q->whereDate($dateColumn, '<=', $endDate))
            ->where(fn (Builder $q) => $q->whereNotNull('client_id')->orWhereNotNull('project_id'))
            ->get();

        $byClient = [];
        $byProject = [];

        foreach ($transactions as $tx) {
            $amount = (float) $tx->amount;
            $isIncome = $tx->type === TransactionType::INCOME;

            if ($tx->client !== null) {
                $key = $tx->client->uuid;
                $byClient[$key] ??= [
                    'client_id' => $key,
                    'client_name' => $tx->client->name,
                    'revenue' => 0.0,
                    'cost' => 0.0,
                    'transactions_count' => 0,
                ];
                if ($isIncome) {
                    $byClient[$key]['revenue'] += $amount;
                } else {
                    $byClient[$key]['cost'] += $amount;
                }
                $byClient[$key]['transactions_count']++;
            }

            if ($tx->project !== null) {
                $key = $tx->project->uuid;
                $byProject[$key] ??= [
                    'project_id' => $key,
                    'project_name' => $tx->project->name,
                    'client_id' => $tx->client?->uuid,
                    'client_name' => $tx->client?->name,
                    'revenue' => 0.0,
                    'cost' => 0.0,
                    'transactions_count' => 0,
                ];
                if ($isIncome) {
                    $byProject[$key]['revenue'] += $amount;
                } else {
                    $byProject[$key]['cost'] += $amount;
                }
                $byProject[$key]['transactions_count']++;
            }
        }

        $finalize = function (array $items): array {
            $list = array_map(function (array $row): array {
                $revenue = round($row['revenue'], 2);
                $cost = round($row['cost'], 2);
                $margin = round($revenue - $cost, 2);
                $marginPercent = $revenue > 0 ? round(($margin / $revenue) * 100, 2) : null;

                return [
                    ...$row,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'margin' => $margin,
                    'margin_percent' => $marginPercent,
                ];
            }, array_values($items));

            usort($list, fn (array $a, array $b) => $b['margin'] <=> $a['margin']);

            return $list;
        };

        return [
            'scope' => $scope,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'by_client' => $finalize($byClient),
            'by_project' => $finalize($byProject),
        ];
    }
}
