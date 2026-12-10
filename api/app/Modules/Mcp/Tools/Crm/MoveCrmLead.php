<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('move_crm_lead')]
#[Description('Move um lead do CRM para outra etapa do funil, atualizando o status conforme o desfecho da etapa e registrando a mudança no histórico.')]
class MoveCrmLead extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'lead_id' => $schema->string()->format('uuid')->required(),
            'stage_id' => $schema->string()->format('uuid')->required(),
            'lost_reason' => $schema->string()->max(200)->description('Motivo da perda (opcional, útil ao mover para etapa perdida).'),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_UPDATE);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_UPDATE);

        $lead = $this->findOrFail(CrmLead::class, $request->get('lead_id'));

        $validated = $request->validate([
            'stage_id' => ['required', 'uuid'],
            'lost_reason' => ['nullable', 'string', 'max:200'],
        ]);

        $stage = CrmPipelineStage::query()->where('uuid', $validated['stage_id'])->first();
        if ($stage === null) {
            throw ValidationException::withMessages([
                'stage_id' => ['Etapa do funil não encontrada neste tenant.'],
            ]);
        }

        $previousStageId = $lead->stage_id;
        $previousStageName = $lead->stage?->name;

        $updateData = [
            'stage_id' => $stage->id,
        ];

        if ($stage->id !== $previousStageId) {
            $updateData['status'] = $stage->outcome->value;
            $updateData['stage_changed_at'] = now();
            $updateData['last_activity_at'] = now();
        }

        if (array_key_exists('lost_reason', $validated)) {
            $updateData['lost_reason'] = $validated['lost_reason'];
        }

        $lead->update($updateData);

        if ($lead->stage_id !== $previousStageId) {
            CrmLeadActivity::create([
                'lead_id' => $lead->id,
                'user_id' => $user->id,
                'type' => CrmActivityType::STAGE_CHANGED,
                'body' => sprintf('Etapa alterada de "%s" para "%s".', $previousStageName ?? 'Sem etapa', $stage->name),
                'meta' => [
                    'from_stage_id' => $previousStageId,
                    'to_stage_id' => $lead->stage_id,
                ],
            ]);
        }

        $lead->load(['stage', 'assignee', 'client', 'project', 'tags']);

        return $this->item(CrmLeadResource::class, $lead);
    }
}
