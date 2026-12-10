<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Carbon;

class FinanceRecurrenceGenerationService
{
    /**
     * Gera lançamentos financeiros para a competência informada (YYYY-MM) de forma
     * idempotente: executar múltiplas vezes gera no máximo 1 lançamento por
     * (tenant_id, recurrence_id, competence_key).
     *
     * @return array{competence: string, created: int, skipped: int, transaction_ids: list<string>}
     */
    public function generateForCompetence(?string $competence = null, ?int $tenantId = null): array
    {
        $targetMonth = $competence !== null
            ? Carbon::createFromFormat('Y-m', $competence)->startOfMonth()
            : Carbon::today()->startOfMonth();

        $competenceKey = $targetMonth->format('Y-m');

        $query = FinanceRecurrence::withoutGlobalScope(TenantScope::class)
            ->with('contract')
            ->where('is_active', true);

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $recurrences = $query->get();

        $created = 0;
        $skipped = 0;
        $transactionIds = [];

        foreach ($recurrences as $recurrence) {
            if (! $this->isDueForCompetence($recurrence, $targetMonth)) {
                $skipped++;

                continue;
            }

            $exists = FinanceTransaction::withoutGlobalScope(TenantScope::class)
                ->withTrashed()
                ->where('tenant_id', $recurrence->tenant_id)
                ->where('recurrence_id', $recurrence->getKey())
                ->where('competence_key', $competenceKey)
                ->exists();

            if ($exists) {
                $skipped++;

                continue;
            }

            $day = min(max((int) $recurrence->due_day, 1), $targetMonth->daysInMonth);
            $dueDate = $targetMonth->copy()->day($day)->toDateString();

            $transaction = new FinanceTransaction([
                'account_id' => $recurrence->account_id,
                'category_id' => $recurrence->category_id,
                'client_id' => $recurrence->client_id,
                'project_id' => $recurrence->project_id,
                'contract_id' => $recurrence->contract_id,
                'recurrence_id' => $recurrence->getKey(),
                'created_by' => $recurrence->created_by,
                'type' => $recurrence->type->value,
                'status' => TransactionStatus::PENDING->value,
                'billing_status' => BillingStatus::PENDING->value,
                'description' => sprintf('%s (%s)', $recurrence->description, $competenceKey),
                'amount' => $recurrence->amount,
                'due_date' => $dueDate,
                'competence_date' => $targetMonth->toDateString(),
                'competence_key' => $competenceKey,
            ]);
            $transaction->tenant_id = $recurrence->tenant_id;
            $transaction->save();

            $recurrence->last_generated_competence = $competenceKey;
            $recurrence->save();

            $created++;
            $transactionIds[] = $transaction->uuid;
        }

        return [
            'competence' => $competenceKey,
            'created' => $created,
            'skipped' => $skipped,
            'transaction_ids' => $transactionIds,
        ];
    }

    private function isDueForCompetence(FinanceRecurrence $recurrence, Carbon $targetMonth): bool
    {
        if ($recurrence->contract !== null && $recurrence->contract->status !== ContractStatus::ACTIVE) {
            return false;
        }

        $startMonth = $recurrence->start_date->copy()->startOfMonth();
        if ($targetMonth->lt($startMonth)) {
            return false;
        }

        if ($recurrence->end_date !== null) {
            $endMonth = $recurrence->end_date->copy()->startOfMonth();
            if ($targetMonth->gt($endMonth)) {
                return false;
            }
        }

        $monthsDiff = ($targetMonth->year - $startMonth->year) * 12 + ($targetMonth->month - $startMonth->month);
        $interval = $recurrence->frequency->intervalMonths();

        return $monthsDiff >= 0 && ($monthsDiff % $interval) === 0;
    }
}
