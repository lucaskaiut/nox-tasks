<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\BillingCycle;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceCategory;
use App\Modules\Finance\Models\FinanceContract;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class FinanceContractService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return FinanceContract::query()
            ->with(['client', 'project', 'account', 'category'])
            ->when(filled($filters['status'] ?? null), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(filled($filters['billing_cycle'] ?? null), fn (Builder $q) => $q->where('billing_cycle', $filters['billing_cycle']))
            ->when(filled($filters['client_id'] ?? null), fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->where('uuid', $filters['client_id'])))
            ->when(filled($filters['project_id'] ?? null), fn (Builder $q) => $q->whereHas('project', fn (Builder $p) => $p->where('uuid', $filters['project_id'])))
            ->when(filled($search), fn (Builder $q) => $q->where('title', 'like', "%{$search}%"))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function load(FinanceContract $contract): FinanceContract
    {
        return $contract->load(['client', 'project', 'account', 'category']);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null): FinanceContract
    {
        $resolved = $this->resolveRelations($data);
        $status = (string) ($data['status'] ?? ContractStatus::ACTIVE->value);

        $contract = new FinanceContract([
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'created_by' => $actor?->getKey(),
            'title' => $data['title'],
            'amount' => $data['amount'],
            'billing_cycle' => $data['billing_cycle'] ?? BillingCycle::MONTHLY->value,
            'status' => $status,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'due_day' => $data['due_day'] ?? 10,
            'cancelled_at' => $status === ContractStatus::CANCELLED->value ? Carbon::now() : null,
            'notes' => $data['notes'] ?? null,
        ]);
        $contract->save();

        if (! empty($data['auto_create_recurrence'])) {
            $frequency = $contract->billing_cycle?->toRecurrenceFrequency();
            if ($frequency !== null) {
                $recurrence = new FinanceRecurrence([
                    'contract_id' => $contract->getKey(),
                    'account_id' => $contract->account_id,
                    'category_id' => $contract->category_id,
                    'client_id' => $contract->client_id,
                    'project_id' => $contract->project_id,
                    'created_by' => $actor?->getKey(),
                    'type' => TransactionType::INCOME->value,
                    'description' => $contract->title,
                    'amount' => $contract->amount,
                    'frequency' => $frequency->value,
                    'due_day' => $contract->due_day,
                    'start_date' => $contract->start_date,
                    'end_date' => $contract->end_date,
                    'is_active' => $contract->status === ContractStatus::ACTIVE,
                ]);
                $recurrence->save();
            }
        }

        return $this->load($contract);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(FinanceContract $contract, array $data): FinanceContract
    {
        $resolved = $this->resolveRelationsForUpdate($contract, $data);
        $status = (string) ($data['status'] ?? $contract->status->value);

        $cancelledAt = $contract->cancelled_at;
        if ($status === ContractStatus::CANCELLED->value && $cancelledAt === null) {
            $cancelledAt = Carbon::now();
        } elseif ($status !== ContractStatus::CANCELLED->value) {
            $cancelledAt = null;
        }

        $contract->fill([
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'title' => $data['title'] ?? $contract->title,
            'amount' => $data['amount'] ?? $contract->amount,
            'billing_cycle' => $data['billing_cycle'] ?? $contract->billing_cycle->value,
            'status' => $status,
            'start_date' => $data['start_date'] ?? $contract->start_date,
            'end_date' => array_key_exists('end_date', $data) ? $data['end_date'] : $contract->end_date,
            'due_day' => $data['due_day'] ?? $contract->due_day,
            'cancelled_at' => $cancelledAt,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $contract->notes,
        ]);
        $contract->save();

        if ($status === ContractStatus::CANCELLED->value) {
            $contract->recurrences()->update(['is_active' => false]);
        }

        return $this->load($contract->refresh());
    }

    public function cancel(FinanceContract $contract): FinanceContract
    {
        $contract->status = ContractStatus::CANCELLED;
        $contract->cancelled_at ??= Carbon::now();
        $contract->save();

        $contract->recurrences()->update(['is_active' => false]);

        return $this->load($contract->refresh());
    }

    public function delete(FinanceContract $contract): void
    {
        $contract->recurrences()->update(['is_active' => false]);
        $contract->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{client_id: int, project_id: ?int, account_id: ?int, category_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelations(array $data): array
    {
        $client = Client::query()->where('uuid', $data['client_id'])->first();
        if (! $client) {
            throw ValidationException::withMessages([
                'client_id' => ['Cliente não encontrado neste tenant.'],
            ]);
        }

        $projectId = null;
        if (filled($data['project_id'] ?? null)) {
            $project = Project::query()->where('uuid', $data['project_id'])->first();
            if (! $project) {
                throw ValidationException::withMessages([
                    'project_id' => ['Projeto não encontrado neste tenant.'],
                ]);
            }
            if ((int) $project->client_id !== (int) $client->getKey()) {
                throw ValidationException::withMessages([
                    'project_id' => ['O projeto selecionado não pertence ao cliente informado.'],
                ]);
            }
            $projectId = $project->getKey();
        }

        $accountId = null;
        if (filled($data['account_id'] ?? null)) {
            $account = FinanceAccount::query()->where('uuid', $data['account_id'])->first();
            if (! $account) {
                throw ValidationException::withMessages([
                    'account_id' => ['Conta financeira não encontrada neste tenant.'],
                ]);
            }
            $accountId = $account->getKey();
        }

        $categoryId = null;
        if (filled($data['category_id'] ?? null)) {
            $category = FinanceCategory::query()->where('uuid', $data['category_id'])->first();
            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => ['Categoria financeira não encontrada neste tenant.'],
                ]);
            }
            if ($category->type !== TransactionType::INCOME) {
                throw ValidationException::withMessages([
                    'category_id' => ['Contratos exigem uma categoria do tipo receita.'],
                ]);
            }
            $categoryId = $category->getKey();
        }

        return [
            'client_id' => $client->getKey(),
            'project_id' => $projectId,
            'account_id' => $accountId,
            'category_id' => $categoryId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{client_id: int, project_id: ?int, account_id: ?int, category_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelationsForUpdate(FinanceContract $contract, array $data): array
    {
        $client = $contract->client;
        if (array_key_exists('client_id', $data)) {
            $client = Client::query()->where('uuid', $data['client_id'])->first();
            if (! $client) {
                throw ValidationException::withMessages([
                    'client_id' => ['Cliente não encontrado neste tenant.'],
                ]);
            }
        }

        $project = $contract->project;
        if (array_key_exists('project_id', $data)) {
            $project = null;
            if (filled($data['project_id'])) {
                $project = Project::query()->where('uuid', $data['project_id'])->first();
                if (! $project) {
                    throw ValidationException::withMessages([
                        'project_id' => ['Projeto não encontrado neste tenant.'],
                    ]);
                }
            }
        }

        if ($project !== null && $client !== null && (int) $project->client_id !== (int) $client->getKey()) {
            throw ValidationException::withMessages([
                'project_id' => ['O projeto selecionado não pertence ao cliente informado.'],
            ]);
        }

        $accountId = $contract->account_id;
        if (array_key_exists('account_id', $data)) {
            $accountId = null;
            if (filled($data['account_id'])) {
                $account = FinanceAccount::query()->where('uuid', $data['account_id'])->first();
                if (! $account) {
                    throw ValidationException::withMessages([
                        'account_id' => ['Conta financeira não encontrada neste tenant.'],
                    ]);
                }
                $accountId = $account->getKey();
            }
        }

        $categoryId = $contract->category_id;
        if (array_key_exists('category_id', $data)) {
            $categoryId = null;
            if (filled($data['category_id'])) {
                $category = FinanceCategory::query()->where('uuid', $data['category_id'])->first();
                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Categoria financeira não encontrada neste tenant.'],
                    ]);
                }
                if ($category->type !== TransactionType::INCOME) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Contratos exigem uma categoria do tipo receita.'],
                    ]);
                }
                $categoryId = $category->getKey();
            }
        }

        return [
            'client_id' => $client->getKey(),
            'project_id' => $project?->getKey(),
            'account_id' => $accountId,
            'category_id' => $categoryId,
        ];
    }
}
