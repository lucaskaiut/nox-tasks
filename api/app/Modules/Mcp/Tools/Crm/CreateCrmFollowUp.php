<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Http\Resources\CrmFollowUpResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Services\CrmFollowUpService;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_crm_follow_up')]
#[Description('Agenda um follow-up em um lead do CRM. Na hora marcada, o responsável recebe um aviso (sem responsável, quem criou).')]
class CreateCrmFollowUp extends WorkspaceTool
{
    public function __construct(private readonly CrmFollowUpService $followUps) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'lead_id' => $schema->string()->format('uuid')->required(),
            'title' => $schema->string()->max(160)->description('O que fazer.')->required(),
            'due_at' => $schema->string()->description('Data e hora. Sem fuso, vale o horário de Brasília (ex.: 2026-12-30 17:00).')->required(),
            'notes' => $schema->string()->max(10000)->description('Contexto ou texto da mensagem a enviar.'),
            'assigned_to' => $schema->string()->format('uuid')->description('Responsável (list_members).'),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_CREATE);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_CREATE);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'due_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'assigned_to' => ['nullable', 'uuid'],
        ]);

        $lead = $this->findOrFail(CrmLead::class, $request->get('lead_id'));

        return $this->item(CrmFollowUpResource::class, $this->followUps->create($lead, $validated, $user));
    }
}
