<?php

namespace App\Modules\Mcp\Tools\Finance;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Http\Resources\FinanceTransactionResource;
use App\Modules\Finance\Services\FinanceTransactionService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_finance_transactions')]
#[Description('Lista lançamentos financeiros do tenant. Filtros: search, type (income|expense), status (pending|paid|cancelled), overdue, account_id, category_id, client_id, project_id, due_from, due_to, paid_from, paid_to. Paginado.')]
#[IsReadOnly]
class ListFinanceTransactions extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(100),
            'type' => $schema->string()->enum(TransactionType::values()),
            'status' => $schema->string()->enum(TransactionStatus::values()),
            'overdue' => $schema->boolean(),
            'account_id' => $schema->string()->format('uuid'),
            'category_id' => $schema->string()->format('uuid'),
            'client_id' => $schema->string()->format('uuid'),
            'project_id' => $schema->string()->format('uuid'),
            'due_from' => $schema->string()->format('date'),
            'due_to' => $schema->string()->format('date'),
            'paid_from' => $schema->string()->format('date'),
            'paid_to' => $schema->string()->format('date'),
            ...$this->paginationSchema($schema),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::FINANCE_READ);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::FINANCE_READ);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(TransactionType::values())],
            'status' => ['nullable', 'string', Rule::in(TransactionStatus::values())],
            'overdue' => ['nullable', 'boolean'],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date'],
            'paid_from' => ['nullable', 'date'],
            'paid_to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $this->usePage($filters['page'] ?? 1);

        return $this->page(
            app(FinanceTransactionService::class)->paginate($filters, $this->perPage($filters['per_page'] ?? null)),
            FinanceTransactionResource::class,
        );
    }
}
