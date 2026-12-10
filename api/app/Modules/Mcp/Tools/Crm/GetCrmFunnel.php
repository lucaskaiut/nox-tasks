<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Services\CrmFunnelReportService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_crm_funnel')]
#[Description('Retorna o relatório de funil do CRM com contagem de leads, valor em pipeline e taxa de conversão por etapa no tenant atual.')]
#[IsReadOnly]
class GetCrmFunnel extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_READ);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_READ);

        return app(CrmFunnelReportService::class)->generate();
    }
}
