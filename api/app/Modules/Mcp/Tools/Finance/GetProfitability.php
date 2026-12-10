<?php

namespace App\Modules\Mcp\Tools\Finance;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_profitability')]
#[Description('Retorna a rentabilidade por cliente e por projeto no tenant atual. scope: paid (padrão) ou all.')]
#[IsReadOnly]
class GetProfitability extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->format('date'),
            'end_date' => $schema->string()->format('date'),
            'scope' => $schema->string()->enum(['paid', 'all']),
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
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'scope' => ['nullable', 'in:paid,all'],
        ]);

        return app(FinanceReportService::class)->profitability(
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
            $filters['scope'] ?? 'paid',
        );
    }
}
