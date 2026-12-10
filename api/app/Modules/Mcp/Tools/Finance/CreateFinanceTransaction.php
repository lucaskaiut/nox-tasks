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

#[Name('create_finance_transaction')]
#[Description('Cria um lançamento financeiro (receita ou despesa) no tenant atual.')]
class CreateFinanceTransaction extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(TransactionType::values())->required(),
            'status' => $schema->string()->enum(TransactionStatus::values()),
            'description' => $schema->string()->max(200)->required(),
            'amount' => $schema->number()->min(0.01)->required(),
            'due_date' => $schema->string()->format('date')->required(),
            'paid_at' => $schema->string()->format('date'),
            'competence_date' => $schema->string()->format('date'),
            'account_id' => $schema->string()->format('uuid'),
            'category_id' => $schema->string()->format('uuid'),
            'client_id' => $schema->string()->format('uuid'),
            'project_id' => $schema->string()->format('uuid'),
            'reference' => $schema->string()->max(100),
            'notes' => $schema->string()->max(4000),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::FINANCE_CREATE);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::FINANCE_CREATE);

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(TransactionType::values())],
            'status' => ['nullable', 'string', Rule::in(TransactionStatus::values())],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'due_date' => ['required', 'date'],
            'paid_at' => ['nullable', 'date'],
            'competence_date' => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        return $this->item(
            FinanceTransactionResource::class,
            app(FinanceTransactionService::class)->create($data, $user),
        );
    }
}
