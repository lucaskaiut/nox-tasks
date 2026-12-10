<?php

namespace App\Modules\Mcp\Tools\Finance;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_cash_flow')]
#[Description('Retorna o relatório de fluxo de caixa (realizado e projetado) para o período informado. Sem datas, usa o mês corrente.')]
#[IsReadOnly]
class GetCashFlow extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->format('date'),
            'end_date' => $schema->string()->format('date'),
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
        ]);

        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        if ($startDate === null && $endDate === null) {
            $startDate = Carbon::today()->startOfMonth()->toDateString();
            $endDate = Carbon::today()->endOfMonth()->toDateString();
        } elseif ($startDate !== null && $endDate === null) {
            $endDate = Carbon::parse($startDate)->endOfMonth()->toDateString();
        } elseif ($startDate === null && $endDate !== null) {
            $startDate = Carbon::parse($endDate)->startOfMonth()->toDateString();
        }

        return app(FinanceReportService::class)->cashFlow($startDate, $endDate);
    }
}
