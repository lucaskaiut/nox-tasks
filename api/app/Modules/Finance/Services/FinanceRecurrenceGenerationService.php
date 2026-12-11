<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Finance\Enums\RecurrenceFrequency;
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
            if ($recurrence->contract !== null && $recurrence->contract->status !== ContractStatus::ACTIVE) {
                $skipped++;

                continue;
            }

            if ($recurrence->frequency === RecurrenceFrequency::WEEKLY) {
                $occurrences = $this->weeklyOccurrencesForMonth($recurrence, $targetMonth);
                if ($occurrences === []) {
                    $skipped++;

                    continue;
                }

                $createdForRecurrence = false;

                foreach ($occurrences as $occurrence) {
                    $occurrenceKey = $occurrence->toDateString();

                    $exists = FinanceTransaction::withoutGlobalScope(TenantScope::class)
                        ->withTrashed()
                        ->where('tenant_id', $recurrence->tenant_id)
                        ->where('recurrence_id', $recurrence->getKey())
                        ->where('competence_key', $occurrenceKey)
                        ->exists();

                    if ($exists) {
                        $skipped++;

                        continue;
                    }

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
                        'description' => sprintf('%s (%s)', $recurrence->description, $occurrenceKey),
                        'amount' => $recurrence->amount,
                        'due_date' => $occurrenceKey,
                        'competence_date' => $occurrenceKey,
                        'competence_key' => $occurrenceKey,
                    ]);
                    $transaction->tenant_id = $recurrence->tenant_id;
                    $transaction->save();

                    $created++;
                    $transactionIds[] = $transaction->uuid;
                    $createdForRecurrence = true;
                }

                if ($createdForRecurrence) {
                    $recurrence->last_generated_competence = $competenceKey;
                    $recurrence->save();
                }

                continue;
            }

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

    /**
     * @return list<Carbon>
     */
    private function weeklyOccurrencesForMonth(FinanceRecurrence $recurrence, Carbon $targetMonth): array
    {
        $monthStart = $targetMonth->copy()->startOfMonth()->startOfDay();
        $monthEnd = $targetMonth->copy()->endOfMonth()->startOfDay();
        $startDate = $recurrence->start_date->copy()->startOfDay();
        $endDate = $recurrence->end_date?->copy()->startOfDay();

        if ($monthEnd->lt($startDate)) {
            return [];
        }

        if ($endDate !== null && $monthStart->gt($endDate)) {
            return [];
        }

        if ($startDate->gte($monthStart)) {
            $cursor = $startDate->copy();
        } else {
            $daysDiff = (int) $startDate->diffInDays($monthStart);
            $remainder = $daysDiff % 7;
            $cursor = $remainder === 0
                ? $monthStart->copy()
                : $monthStart->copy()->addDays(7 - $remainder);
        }

        $upperBound = $endDate !== null && $endDate->lt($monthEnd) ? $endDate : $monthEnd;
        $occurrences = [];

        while ($cursor->lte($upperBound)) {
            $occurrences[] = $cursor->copy();
            $cursor->addDays(7);
        }

        return $occurrences;
    }

    private function isDueForCompetence(FinanceRecurrence $recurrence, Carbon $targetMonth): bool
    {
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

        return $interval !== null && $monthsDiff >= 0 && ($monthsDiff % $interval) === 0;
    }
}
