<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Http\Resources\CrmFollowUpResource;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Services\CrmFollowUpService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update_crm_follow_up')]
#[Description('Atualiza um follow-up do CRM: conclui (completed: true), reabre, remarca ou edita. Só altera os campos enviados.')]
class UpdateCrmFollowUp extends WorkspaceTool
{
    public function __construct(private readonly CrmFollowUpService $followUps) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'follow_up_id' => $schema->string()->format('uuid')->required(),
            'completed' => $schema->boolean(),
            'title' => $schema->string()->max(160),
            'due_at' => $schema->string()->description('Data e hora. Sem fuso, vale o horário de Brasília (ex.: 2026-12-30 17:00).'),
            'notes' => $schema->string()->max(10000)->nullable(),
            'assigned_to' => $schema->string()->format('uuid')->nullable()->description('Responsável (list_members).'),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_UPDATE);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_UPDATE);

        $followUp = $this->findOrFail(CrmFollowUp::class, $request->get('follow_up_id'));

        $validated = $request->validate([
            'completed' => ['sometimes', 'boolean'],
            'title' => ['sometimes', 'string', 'max:160'],
            'due_at' => ['sometimes', 'date'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'assigned_to' => ['nullable', 'uuid'],
        ]);

        return $this->item(CrmFollowUpResource::class, $this->followUps->update($followUp, $validated, $user));
    }
}
