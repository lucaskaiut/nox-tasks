<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Http\Resources\CrmFollowUpResource;
use App\Modules\Crm\Services\CrmFollowUpService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_crm_follow_ups')]
#[Description('Lista follow-ups do CRM com o lead de cada um. Por padrão, só os pendentes, do mais antigo ao mais novo. Para ver os de hoje e os atrasados, use due_until com a data de hoje. Paginado.')]
#[IsReadOnly]
class ListCrmFollowUps extends WorkspaceTool
{
    public function __construct(private readonly CrmFollowUpService $followUps) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'lead_id' => $schema->string()->format('uuid'),
            'assigned_to' => $schema->string()->format('uuid'),
            'completed' => $schema->boolean()->description('true lista os concluídos (padrão: false).'),
            'due_from' => $schema->string()->format('date')->description('Vencimento a partir desta data (YYYY-MM-DD).'),
            'due_until' => $schema->string()->format('date')->description('Vencimento até esta data, inclusive (YYYY-MM-DD).'),
            ...$this->paginationSchema($schema),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_READ);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_READ);

        $filters = $request->validate([
            'lead_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'completed' => ['nullable', 'boolean'],
            'due_from' => ['nullable', 'date_format:Y-m-d'],
            'due_until' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $this->usePage($filters['page'] ?? 1);

        return $this->page(
            $this->followUps
                ->query([...$filters, 'pending' => ! ($filters['completed'] ?? false)])
                ->paginate($this->perPage($filters['per_page'] ?? null)),
            CrmFollowUpResource::class,
        );
    }
}
