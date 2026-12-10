<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\RecurrenceFrequency;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceCategory;
use App\Modules\Finance\Models\FinanceContract;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class FinanceRecurrenceService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return FinanceRecurrence::query()
            ->with(['contract', 'account', 'category', 'client', 'project'])
            ->when(filled($filters['type'] ?? null), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(filled($filters['frequency'] ?? null), fn (Builder $q) => $q->where('frequency', $filters['frequency']))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->when(filled($filters['contract_id'] ?? null), fn (Builder $q) => $q->whereHas('contract', fn (Builder $c) => $c->where('uuid', $filters['contract_id'])))
            ->when(filled($filters['client_id'] ?? null), fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->where('uuid', $filters['client_id'])))
            ->when(filled($filters['project_id'] ?? null), fn (Builder $q) => $q->whereHas('project', fn (Builder $p) => $p->where('uuid', $filters['project_id'])))
            ->when(filled($search), fn (Builder $q) => $q->where('description', 'like', "%{$search}%"))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function load(FinanceRecurrence $recurrence): FinanceRecurrence
    {
        return $recurrence->load(['contract', 'account', 'category', 'client', 'project']);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null): FinanceRecurrence
    {
        $resolved = $this->resolveRelations($data, (string) $data['type']);

        $recurrence = new FinanceRecurrence([
            'contract_id' => $resolved['contract_id'],
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'created_by' => $actor?->getKey(),
            'type' => $data['type'],
            'description' => $data['description'],
            'amount' => $data['amount'],
            'frequency' => $data['frequency'] ?? RecurrenceFrequency::MONTHLY->value,
            'due_day' => $data['due_day'] ?? 10,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'notes' => $data['notes'] ?? null,
        ]);
        $recurrence->save();

        return $this->load($recurrence);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(FinanceRecurrence $recurrence, array $data): FinanceRecurrence
    {
        $type = (string) ($data['type'] ?? $recurrence->type->value);
        $resolved = $this->resolveRelationsForUpdate($recurrence, $data, $type);

        $recurrence->fill([
            'contract_id' => $resolved['contract_id'],
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'type' => $type,
            'description' => $data['description'] ?? $recurrence->description,
            'amount' => $data['amount'] ?? $recurrence->amount,
            'frequency' => $data['frequency'] ?? $recurrence->frequency->value,
            'due_day' => $data['due_day'] ?? $recurrence->due_day,
            'start_date' => $data['start_date'] ?? $recurrence->start_date,
            'end_date' => array_key_exists('end_date', $data) ? $data['end_date'] : $recurrence->end_date,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $recurrence->is_active,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $recurrence->notes,
        ]);
        $recurrence->save();

        return $this->load($recurrence->refresh());
    }

    public function delete(FinanceRecurrence $recurrence): void
    {
        $recurrence->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{contract_id: ?int, account_id: ?int, category_id: ?int, client_id: ?int, project_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelations(array $data, string $type): array
    {
        $contract = null;
        if (filled($data['contract_id'] ?? null)) {
            $contract = FinanceContract::query()->where('uuid', $data['contract_id'])->first();
            if (! $contract) {
                throw ValidationException::withMessages([
                    'contract_id' => ['Contrato financeiro não encontrado neste tenant.'],
                ]);
            }
        }

        $accountId = $contract?->account_id;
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

        $categoryId = $contract?->category_id;
        if (array_key_exists('category_id', $data)) {
            $categoryId = null;
            if (filled($data['category_id'])) {
                $category = FinanceCategory::query()->where('uuid', $data['category_id'])->first();
                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Categoria financeira não encontrada neste tenant.'],
                    ]);
                }
                if ($category->type->value !== $type) {
                    throw ValidationException::withMessages([
                        'category_id' => ['A categoria informada não é compatível com o tipo da recorrência.'],
                    ]);
                }
                $categoryId = $category->getKey();
            }
        } elseif ($categoryId !== null) {
            $cat = $contract?->category;
            if ($cat !== null && $cat->type->value !== $type) {
                $categoryId = null;
            }
        }

        $client = $contract?->client;
        if (array_key_exists('client_id', $data)) {
            $client = null;
            if (filled($data['client_id'])) {
                $client = Client::query()->where('uuid', $data['client_id'])->first();
                if (! $client) {
                    throw ValidationException::withMessages([
                        'client_id' => ['Cliente não encontrado neste tenant.'],
                    ]);
                }
            }
        }

        $project = $contract?->project;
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

        if ($project !== null) {
            if ($client !== null && (int) $project->client_id !== (int) $client->getKey()) {
                throw ValidationException::withMessages([
                    'project_id' => ['O projeto selecionado não pertence ao cliente informado.'],
                ]);
            }
            if ($client === null) {
                $client = $project->client;
            }
        }

        return [
            'contract_id' => $contract?->getKey(),
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'client_id' => $client?->getKey(),
            'project_id' => $project?->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{contract_id: ?int, account_id: ?int, category_id: ?int, client_id: ?int, project_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelationsForUpdate(FinanceRecurrence $recurrence, array $data, string $type): array
    {
        $contractId = $recurrence->contract_id;
        if (array_key_exists('contract_id', $data)) {
            $contractId = null;
            if (filled($data['contract_id'])) {
                $contract = FinanceContract::query()->where('uuid', $data['contract_id'])->first();
                if (! $contract) {
                    throw ValidationException::withMessages([
                        'contract_id' => ['Contrato financeiro não encontrado neste tenant.'],
                    ]);
                }
                $contractId = $contract->getKey();
            }
        }

        $accountId = $recurrence->account_id;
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

        $categoryId = $recurrence->category_id;
        if (array_key_exists('category_id', $data)) {
            $categoryId = null;
            if (filled($data['category_id'])) {
                $category = FinanceCategory::query()->where('uuid', $data['category_id'])->first();
                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Categoria financeira não encontrada neste tenant.'],
                    ]);
                }
                if ($category->type->value !== $type) {
                    throw ValidationException::withMessages([
                        'category_id' => ['A categoria informada não é compatível com o tipo da recorrência.'],
                    ]);
                }
                $categoryId = $category->getKey();
            }
        } elseif ($categoryId !== null) {
            $existingCategory = $recurrence->category;
            if ($existingCategory !== null && $existingCategory->type->value !== $type) {
                throw ValidationException::withMessages([
                    'category_id' => ['A categoria vinculada não é compatível com o novo tipo da recorrência.'],
                ]);
            }
        }

        $client = $recurrence->client;
        if (array_key_exists('client_id', $data)) {
            $client = null;
            if (filled($data['client_id'])) {
                $client = Client::query()->where('uuid', $data['client_id'])->first();
                if (! $client) {
                    throw ValidationException::withMessages([
                        'client_id' => ['Cliente não encontrado neste tenant.'],
                    ]);
                }
            }
        }

        $project = $recurrence->project;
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

        if ($project !== null) {
            if ($client !== null && (int) $project->client_id !== (int) $client->getKey()) {
                throw ValidationException::withMessages([
                    'project_id' => ['O projeto selecionado não pertence ao cliente informado.'],
                ]);
            }
            if ($client === null) {
                $client = $project->client;
            }
        }

        return [
            'contract_id' => $contractId,
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'client_id' => $client?->getKey(),
            'project_id' => $project?->getKey(),
        ];
    }
}
