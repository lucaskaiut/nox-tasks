<?php

namespace App\Modules\Mcp\Tools\Finance;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Finance\Enums\AccountType;
use App\Modules\Finance\Http\Resources\FinanceAccountResource;
use App\Modules\Finance\Services\FinanceAccountService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_finance_accounts')]
#[Description('Lista contas financeiras do tenant com saldo atual. Filtros: search, type (checking|savings|cash|digital|credit_card), is_active. Paginado.')]
#[IsReadOnly]
class ListFinanceAccounts extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(100),
            'type' => $schema->string()->enum(AccountType::values()),
            'is_active' => $schema->boolean(),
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
            'type' => ['nullable', 'string', Rule::in(AccountType::values())],
            'is_active' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $this->usePage($filters['page'] ?? 1);

        return $this->page(
            app(FinanceAccountService::class)->paginate($filters, $this->perPage($filters['per_page'] ?? null)),
            FinanceAccountResource::class,
        );
    }
}
