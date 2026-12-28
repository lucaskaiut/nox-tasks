<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmLeadTag;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create_crm_lead')]
#[Description('Cria um novo lead no CRM do tenant atual. Para entrar na Lista de WhatsApp, use source "prospeccao-whatsapp" com phone, segment, city, source_url e whatsapp_message (texto que abre pronto no WhatsApp).')]
class CreateCrmLead extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(160)->required(),
            'company_name' => $schema->string()->max(160),
            'email' => $schema->string()->format('email')->max(160),
            'phone' => $schema->string()->max(40),
            'source' => $schema->string()->max(60),
            'segment' => $schema->string()->max(80)->description('Segmento da empresa, usado no filtro da Lista de WhatsApp.'),
            'city' => $schema->string()->max(80),
            'website' => $schema->string()->format('uri')->max(255),
            'source_url' => $schema->string()->format('uri')->max(500)->description('Página onde o contato foi encontrado.'),
            'whatsapp_message' => $schema->string()->max(2000)->description('Primeira mensagem, revisada e enviada por uma pessoa.'),
            'stage_id' => $schema->string()->format('uuid'),
            'assigned_to' => $schema->string()->format('uuid'),
            'status' => $schema->string()->enum(CrmStageOutcome::values()),
            'estimated_value' => $schema->number()->min(0),
            'notes' => $schema->string()->max(10000),
            'tag_ids' => $schema->array()->items($schema->string()->format('uuid'))->max(20),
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
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:60'],
            'segment' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'whatsapp_message' => ['nullable', 'string', 'max:2000'],
            'stage_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(CrmStageOutcome::values())],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'tag_ids' => ['nullable', 'array', 'max:20'],
            'tag_ids.*' => ['uuid'],
        ]);

        $stage = null;
        if (! empty($validated['stage_id'])) {
            $stage = CrmPipelineStage::query()->where('uuid', $validated['stage_id'])->first();
            if ($stage === null) {
                throw ValidationException::withMessages([
                    'stage_id' => ['Etapa do funil não encontrada neste tenant.'],
                ]);
            }
        }

        $assignee = null;
        if (! empty($validated['assigned_to'])) {
            $assignee = User::query()->where('uuid', $validated['assigned_to'])->first();
            if ($assignee === null) {
                throw ValidationException::withMessages([
                    'assigned_to' => ['Responsável não encontrado neste tenant.'],
                ]);
            }
        }

        $now = now();
        $lead = CrmLead::create([
            'stage_id' => $stage?->id,
            'assigned_to' => $assignee?->id,
            'created_by' => $user->id,
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'source' => $validated['source'] ?? null,
            'segment' => $validated['segment'] ?? null,
            'city' => $validated['city'] ?? null,
            'website' => $validated['website'] ?? null,
            'source_url' => $validated['source_url'] ?? null,
            'whatsapp_message' => $validated['whatsapp_message'] ?? null,
            'status' => $stage?->outcome->value ?? ($validated['status'] ?? CrmStageOutcome::OPEN->value),
            'estimated_value' => $validated['estimated_value'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'stage_changed_at' => $stage ? $now : null,
            'last_activity_at' => $now,
        ]);

        if (! empty($validated['tag_ids'])) {
            $tagIds = CrmLeadTag::query()->whereIn('uuid', $validated['tag_ids'])->pluck('id')->all();
            $lead->tags()->sync($tagIds);
        }

        CrmLeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $user->id,
            'type' => CrmActivityType::SYSTEM,
            'body' => 'Lead criado no CRM.',
        ]);

        $lead->load(['stage', 'assignee', 'client', 'project', 'tags']);

        return $this->item(CrmLeadResource::class, $lead);
    }
}
