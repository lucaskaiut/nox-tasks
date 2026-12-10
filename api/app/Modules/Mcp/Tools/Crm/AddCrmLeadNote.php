<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Http\Resources\CrmLeadActivityResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add_crm_lead_note')]
#[Description('Registra uma nota ou interação manual (note, call, email, meeting, whatsapp) no histórico de um lead do CRM.')]
class AddCrmLeadNote extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'lead_id' => $schema->string()->format('uuid')->required(),
            'body' => $schema->string()->max(10000)->required(),
            'type' => $schema->string()->enum(CrmActivityType::manualValues())->description('Tipo da atividade (padrão: note).'),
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
            'body' => ['required', 'string', 'max:10000'],
            'type' => ['nullable', 'string', Rule::in(CrmActivityType::manualValues())],
        ]);

        $activity = CrmLeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $user->id,
            'type' => $validated['type'] ?? CrmActivityType::NOTE->value,
            'body' => $validated['body'],
        ]);

        $lead->update(['last_activity_at' => now()]);
        $activity->load('user');

        return $this->item(CrmLeadActivityResource::class, $activity);
    }
}
