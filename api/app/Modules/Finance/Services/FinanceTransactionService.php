<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Models\FinanceCategory;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class FinanceTransactionService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return FinanceTransaction::query()
            ->with(['account', 'category', 'client', 'project'])
            ->when(filled($filters['type'] ?? null), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(filled($filters['status'] ?? null), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['overdue']), function (Builder $q): void {
                $q->where('status', TransactionStatus::PENDING->value)
                    ->whereDate('due_date', '<', Carbon::today()->toDateString());
            })
            ->when(filled($filters['account_id'] ?? null), fn (Builder $q) => $q->whereHas('account', fn (Builder $a) => $a->where('uuid', $filters['account_id'])))
            ->when(filled($filters['category_id'] ?? null), fn (Builder $q) => $q->whereHas('category', fn (Builder $c) => $c->where('uuid', $filters['category_id'])))
            ->when(filled($filters['client_id'] ?? null), fn (Builder $q) => $q->whereHas('client', fn (Builder $c) => $c->where('uuid', $filters['client_id'])))
            ->when(filled($filters['project_id'] ?? null), fn (Builder $q) => $q->whereHas('project', fn (Builder $p) => $p->where('uuid', $filters['project_id'])))
            ->when(filled($filters['due_from'] ?? null), fn (Builder $q) => $q->whereDate('due_date', '>=', $filters['due_from']))
            ->when(filled($filters['due_to'] ?? null), fn (Builder $q) => $q->whereDate('due_date', '<=', $filters['due_to']))
            ->when(filled($filters['paid_from'] ?? null), fn (Builder $q) => $q->whereDate('paid_at', '>=', $filters['paid_from']))
            ->when(filled($filters['paid_to'] ?? null), fn (Builder $q) => $q->whereDate('paid_at', '<=', $filters['paid_to']))
            ->when(filled($search), function (Builder $q) use ($search): void {
                $q->where(fn (Builder $inner) => $inner
                    ->where('description', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%"));
            })
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function load(FinanceTransaction $transaction): FinanceTransaction
    {
        return $transaction->load(['account', 'category', 'client', 'project']);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, ?User $actor = null): FinanceTransaction
    {
        $resolved = $this->resolveRelations($data, (string) $data['type']);
        $status = (string) ($data['status'] ?? TransactionStatus::PENDING->value);
        $paidAt = $data['paid_at'] ?? null;

        if ($status === TransactionStatus::PAID->value) {
            if ($resolved['account_id'] === null) {
                throw ValidationException::withMessages([
                    'account_id' => ['Lançamento liquidado exige uma conta financeira informada.'],
                ]);
            }
            $paidAt ??= Carbon::today()->toDateString();
        } else {
            $paidAt = null;
        }

        $transaction = new FinanceTransaction([
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'created_by' => $actor?->getKey(),
            'type' => $data['type'],
            'status' => $status,
            'description' => $data['description'],
            'amount' => $data['amount'],
            'due_date' => $data['due_date'],
            'paid_at' => $paidAt,
            'competence_date' => $data['competence_date'] ?? $data['due_date'],
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        $transaction->save();

        return $this->load($transaction);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(FinanceTransaction $transaction, array $data): FinanceTransaction
    {
        $type = (string) ($data['type'] ?? $transaction->type->value);
        $resolved = $this->resolveRelationsForUpdate($transaction, $data, $type);

        $status = (string) ($data['status'] ?? $transaction->status->value);
        $paidAt = array_key_exists('paid_at', $data) ? $data['paid_at'] : $transaction->paid_at?->toDateString();

        if ($status === TransactionStatus::PAID->value) {
            if ($resolved['account_id'] === null) {
                throw ValidationException::withMessages([
                    'account_id' => ['Lançamento liquidado exige uma conta financeira informada.'],
                ]);
            }
            $paidAt ??= Carbon::today()->toDateString();
        } else {
            $paidAt = null;
        }

        $transaction->fill([
            'account_id' => $resolved['account_id'],
            'category_id' => $resolved['category_id'],
            'client_id' => $resolved['client_id'],
            'project_id' => $resolved['project_id'],
            'type' => $type,
            'status' => $status,
            'description' => $data['description'] ?? $transaction->description,
            'amount' => $data['amount'] ?? $transaction->amount,
            'due_date' => $data['due_date'] ?? $transaction->due_date,
            'paid_at' => $paidAt,
            'competence_date' => array_key_exists('competence_date', $data) ? $data['competence_date'] : $transaction->competence_date,
            'reference' => array_key_exists('reference', $data) ? $data['reference'] : $transaction->reference,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $transaction->notes,
        ]);
        $transaction->save();

        return $this->load($transaction->refresh());
    }

    /**
     * Liquida (baixa) um lançamento pendente.
     *
     * @param  array{account_id?: ?string, paid_at?: ?string, amount?: mixed}  $data
     *
     * @throws ValidationException
     */
    public function pay(FinanceTransaction $transaction, array $data = []): FinanceTransaction
    {
        if ($transaction->status === TransactionStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'status' => ['Não é possível liquidar um lançamento cancelado.'],
            ]);
        }

        if ($transaction->status === TransactionStatus::PAID) {
            throw ValidationException::withMessages([
                'status' => ['Este lançamento já está liquidado.'],
            ]);
        }

        $accountId = $transaction->account_id;
        if (array_key_exists('account_id', $data) && filled($data['account_id'])) {
            $account = FinanceAccount::query()->where('uuid', $data['account_id'])->first();
            if (! $account) {
                throw ValidationException::withMessages([
                    'account_id' => ['Conta financeira não encontrada neste tenant.'],
                ]);
            }
            $accountId = $account->getKey();
        }

        if ($accountId === null) {
            throw ValidationException::withMessages([
                'account_id' => ['Informe a conta financeira para liquidar o lançamento.'],
            ]);
        }

        $transaction->account_id = $accountId;
        $transaction->status = TransactionStatus::PAID;
        $transaction->billing_status = BillingStatus::PAID;
        $transaction->paid_at = $data['paid_at'] ?? Carbon::today()->toDateString();
        if (array_key_exists('amount', $data) && $data['amount'] !== null) {
            $transaction->amount = $data['amount'];
        }
        $transaction->save();

        return $this->load($transaction->refresh());
    }

    /**
     * Atualiza o status de cobrança gerencial (pendente, enviada, paga, vencida).
     *
     * @throws ValidationException
     */
    public function updateBillingStatus(FinanceTransaction $transaction, string $billingStatus): FinanceTransaction
    {
        if ($transaction->status === TransactionStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'billing_status' => ['Não é possível alterar cobrança de um lançamento cancelado.'],
            ]);
        }

        $statusEnum = BillingStatus::from($billingStatus);
        $transaction->billing_status = $statusEnum;
        if ($statusEnum === BillingStatus::SENT && $transaction->billing_sent_at === null) {
            $transaction->billing_sent_at = Carbon::now();
        }
        $transaction->save();

        return $this->load($transaction->refresh());
    }

    public function cancel(FinanceTransaction $transaction): FinanceTransaction
    {
        $transaction->status = TransactionStatus::CANCELLED;
        $transaction->paid_at = null;
        $transaction->save();

        return $this->load($transaction->refresh());
    }

    public function delete(FinanceTransaction $transaction): void
    {
        $transaction->delete();
    }

    /**
     * Resolve relacionamentos em atualização preservando vínculos históricos
     * (inclusive soft-deleted) quando o campo não é enviado no payload.
     *
     * @param  array<string, mixed>  $data
     * @return array{account_id: ?int, category_id: ?int, client_id: ?int, project_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelationsForUpdate(
        FinanceTransaction $transaction,
        array $data,
        string $transactionType,
    ): array {
        $accountId = $transaction->account_id;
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

        $categoryId = $transaction->category_id;
        if (array_key_exists('category_id', $data)) {
            $categoryId = null;
            if (filled($data['category_id'])) {
                $category = FinanceCategory::query()->where('uuid', $data['category_id'])->first();
                if (! $category) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Categoria financeira não encontrada neste tenant.'],
                    ]);
                }
                if ($category->type->value !== $transactionType) {
                    throw ValidationException::withMessages([
                        'category_id' => ['A categoria informada não é compatível com o tipo do lançamento.'],
                    ]);
                }
                $categoryId = $category->getKey();
            }
        } elseif ($categoryId !== null) {
            $existingCategory = $transaction->category;
            if ($existingCategory !== null && $existingCategory->type->value !== $transactionType) {
                throw ValidationException::withMessages([
                    'category_id' => ['A categoria vinculada não é compatível com o novo tipo do lançamento.'],
                ]);
            }
        }

        $clientId = $transaction->client_id;
        $projectId = $transaction->project_id;
        if (array_key_exists('client_id', $data) || array_key_exists('project_id', $data)) {
            $client = $transaction->client;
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

            $project = $transaction->project;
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

            $clientId = $client?->getKey();
            $projectId = $project?->getKey();
        }

        return [
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'client_id' => $clientId,
            'project_id' => $projectId,
        ];
    }

    /**
     * Resolve UUIDs para IDs internos garantindo isolamento por tenant e consistência
     * entre categoria/tipo e projeto/cliente.
     *
     * @param  array<string, mixed>  $data
     * @return array{account_id: ?int, category_id: ?int, client_id: ?int, project_id: ?int}
     *
     * @throws ValidationException
     */
    private function resolveRelations(array $data, string $transactionType): array
    {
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
            if ($category->type->value !== $transactionType) {
                throw ValidationException::withMessages([
                    'category_id' => ['A categoria informada não é compatível com o tipo do lançamento.'],
                ]);
            }
            $categoryId = $category->getKey();
        }

        $client = null;
        if (filled($data['client_id'] ?? null)) {
            $client = Client::query()->where('uuid', $data['client_id'])->first();
            if (! $client) {
                throw ValidationException::withMessages([
                    'client_id' => ['Cliente não encontrado neste tenant.'],
                ]);
            }
        }

        $project = null;
        if (filled($data['project_id'] ?? null)) {
            $project = Project::query()->where('uuid', $data['project_id'])->first();
            if (! $project) {
                throw ValidationException::withMessages([
                    'project_id' => ['Projeto não encontrado neste tenant.'],
                ]);
            }
            if ($client !== null && (int) $project->client_id !== (int) $client->getKey()) {
                throw ValidationException::withMessages([
                    'project_id' => ['O projeto selecionado não pertence ao cliente informado.'],
                ]);
            }
            // Deriva automaticamente o cliente a partir do projeto quando não informado.
            if ($client === null) {
                $client = $project->client;
            }
        }

        return [
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'client_id' => $client?->getKey(),
            'project_id' => $project?->getKey(),
        ];
    }
}
