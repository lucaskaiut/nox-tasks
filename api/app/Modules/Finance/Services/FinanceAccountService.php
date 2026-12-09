<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\AccountType;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class FinanceAccountService
{
    private const FIELDS = ['name', 'type', 'currency', 'initial_balance', 'is_active', 'notes'];

    /**
     * @param  array{search?: ?string, is_active?: ?bool, type?: ?string}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        $paginator = FinanceAccount::query()
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->when(filled($filters['type'] ?? null), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(filled($search), fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(min(max($perPage, 1), 100));

        $accountIds = $paginator->getCollection()->pluck('id')->all();
        $balances = $this->computeMovementsByAccount($accountIds);

        $paginator->getCollection()->each(function (FinanceAccount $account) use ($balances): void {
            $movement = $balances[$account->getKey()] ?? 0.0;
            $account->setAttribute('current_balance', round((float) $account->initial_balance + $movement, 2));
        });

        return $paginator;
    }

    public function withBalance(FinanceAccount $account): FinanceAccount
    {
        $balances = $this->computeMovementsByAccount([$account->getKey()]);
        $movement = $balances[$account->getKey()] ?? 0.0;
        $account->setAttribute('current_balance', round((float) $account->initial_balance + $movement, 2));

        return $account;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): FinanceAccount
    {
        $account = new FinanceAccount(Arr::only($data, self::FIELDS));
        $account->type ??= AccountType::CHECKING;
        $account->currency = strtoupper((string) ($account->currency ?: 'BRL'));
        $account->initial_balance ??= 0;
        $account->is_active ??= true;
        $account->save();

        return $this->withBalance($account);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FinanceAccount $account, array $data): FinanceAccount
    {
        $account->fill(Arr::only($data, self::FIELDS));
        if (isset($data['currency'])) {
            $account->currency = strtoupper((string) $data['currency']);
        }
        $account->save();

        return $this->withBalance($account->refresh());
    }

    /**
     * @throws ValidationException
     */
    public function delete(FinanceAccount $account): void
    {
        if ($account->transactions()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'account' => ['Não é possível remover uma conta com lançamentos vinculados. Inative-a.'],
            ]);
        }

        $account->delete();
    }

    /**
     * @param  list<int>  $accountIds
     * @return array<int, float>
     */
    public function computeMovementsByAccount(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        $rows = FinanceTransaction::query()
            ->selectRaw('account_id, type, SUM(amount) as total')
            ->whereIn('account_id', $accountIds)
            ->where('status', TransactionStatus::PAID->value)
            ->groupBy('account_id', 'type')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $accountId = (int) $row->account_id;
            $typeValue = $row->type instanceof TransactionType ? $row->type->value : (string) $row->type;
            $signed = $typeValue === TransactionType::INCOME->value
                ? (float) $row->total
                : -(float) $row->total;
            $totals[$accountId] = ($totals[$accountId] ?? 0.0) + $signed;
        }

        return $totals;
    }
}
