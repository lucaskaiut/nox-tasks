<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmLeadActivityResource;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmLeadTag;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Services\CrmLeadConversionService;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmLeadController extends ApiController
{
    public function __construct(
        private readonly CrmLeadConversionService $conversionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'stage_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(CrmStageOutcome::values())],
            'assigned_to' => ['nullable', 'uuid'],
            'tag_id' => ['nullable', 'uuid'],
            'converted' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = CrmLead::query()
            ->with(['stage', 'assignee', 'client', 'project', 'tags'])
            ->latest('created_at');

        if (! empty($filters['stage_id'])) {
            $query->whereHas('stage', fn ($q) => $q->where('uuid', $filters['stage_id']));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['assigned_to'])) {
            $query->whereHas('assignee', fn ($q) => $q->where('uuid', $filters['assigned_to']));
        }
        if (! empty($filters['tag_id'])) {
            $query->whereHas('tags', fn ($q) => $q->where('uuid', $filters['tag_id']));
        }
        if (array_key_exists('converted', $filters)) {
            if ($filters['converted']) {
                $query->whereNotNull('client_id');
            } else {
                $query->whereNull('client_id');
            }
        }
        if (! empty($filters['search'])) {
            $term = '%'.trim($filters['search']).'%';
            // Acha pelo número em qualquer formato (com ou sem +55, traço e nono dígito).
            $phoneKey = BrazilianPhone::key($filters['search']);
            $query->where(function ($q) use ($term, $phoneKey): void {
                $q->where('name', 'like', $term)
                    ->orWhere('company_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->when($phoneKey, fn ($q) => $q->orWhere('phone_key', $phoneKey));
            });
        }

        return $this->paginated(CrmLeadResource::collection(
            $query->paginate((int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function show(CrmLead $lead): JsonResponse
    {
        $lead->load(['stage', 'assignee', 'client', 'project', 'tags', 'activities.user', 'followUps.assignee']);

        return $this->success(CrmLeadResource::make($lead));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:60'],
            'stage_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(CrmStageOutcome::values())],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['uuid'],
        ]);

        $stage = $this->resolveStage($validated['stage_id'] ?? null);
        $assignee = $this->resolveAssignee($validated['assigned_to'] ?? null);

        $now = now();
        $lead = CrmLead::create([
            'stage_id' => $stage?->id,
            'assigned_to' => $assignee?->id,
            'created_by' => $request->user()?->id,
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'source' => $validated['source'] ?? null,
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
            'user_id' => $request->user()?->id,
            'type' => CrmActivityType::SYSTEM,
            'body' => 'Lead criado no CRM.',
        ]);

        $lead->load(['stage', 'assignee', 'client', 'project', 'tags']);

        return $this->created(CrmLeadResource::make($lead), 'Lead criado.');
    }

    public function update(Request $request, CrmLead $lead): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:60'],
            'stage_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'status' => ['sometimes', 'string', Rule::in(CrmStageOutcome::values())],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'whatsapp_message' => ['nullable', 'string', 'max:2000'],
            'lost_reason' => ['nullable', 'string', 'max:200'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['uuid'],
        ]);

        $previousStageId = $lead->stage_id;
        $previousStageName = $lead->stage?->name;

        $updateData = collect($validated)->except(['stage_id', 'assigned_to', 'tag_ids'])->all();

        if (array_key_exists('stage_id', $validated)) {
            $stage = $this->resolveStage($validated['stage_id']);
            $updateData['stage_id'] = $stage?->id;
            if ($stage !== null && $stage->id !== $previousStageId) {
                $updateData['status'] = $stage->outcome->value;
                $updateData['stage_changed_at'] = now();
                $updateData['last_activity_at'] = now();
            }
        }

        if (array_key_exists('assigned_to', $validated)) {
            $assignee = $this->resolveAssignee($validated['assigned_to']);
            $updateData['assigned_to'] = $assignee?->id;
        }

        $lead->update($updateData);

        if (array_key_exists('tag_ids', $validated)) {
            $tagIds = CrmLeadTag::query()->whereIn('uuid', $validated['tag_ids'] ?? [])->pluck('id')->all();
            $lead->tags()->sync($tagIds);
        }

        if (array_key_exists('stage_id', $validated) && $lead->stage_id !== $previousStageId) {
            $newStage = $lead->stage()->first();
            CrmLeadActivity::create([
                'lead_id' => $lead->id,
                'user_id' => $request->user()?->id,
                'type' => CrmActivityType::STAGE_CHANGED,
                'body' => sprintf('Etapa alterada de "%s" para "%s".', $previousStageName ?? 'Sem etapa', $newStage?->name ?? 'Sem etapa'),
                'meta' => [
                    'from_stage_id' => $previousStageId,
                    'to_stage_id' => $lead->stage_id,
                ],
            ]);
        }

        $lead->load(['stage', 'assignee', 'client', 'project', 'tags']);

        return $this->success(CrmLeadResource::make($lead), 'Lead atualizado.');
    }

    public function destroy(CrmLead $lead): JsonResponse
    {
        $lead->delete();

        return $this->success(null, 'Lead removido.');
    }

    public function storeActivity(Request $request, CrmLead $lead): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(CrmActivityType::manualValues())],
            'body' => ['required', 'string'],
            'meta' => ['nullable', 'array'],
        ]);

        $activity = CrmLeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $request->user()?->id,
            'type' => $validated['type'],
            'body' => $validated['body'],
            'meta' => $validated['meta'] ?? null,
        ]);

        $lead->update(['last_activity_at' => now()]);
        $activity->load('user');

        return $this->created(CrmLeadActivityResource::make($activity), 'Atividade registrada.');
    }

    public function convert(Request $request, CrmLead $lead): JsonResponse
    {
        $validated = $request->validate([
            'client_name' => ['nullable', 'string', 'max:160'],
            'client_email' => ['nullable', 'email', 'max:160'],
            'client_phone' => ['nullable', 'string', 'max:40'],
            'client_notes' => ['nullable', 'string'],
            'project_name' => ['nullable', 'string', 'max:160'],
            'project_description' => ['nullable', 'string'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->conversionService->convert($lead, $actor, $validated);

        return $this->created([
            'lead' => CrmLeadResource::make($result['lead']),
            'client' => [
                'id' => $result['client']->uuid,
                'name' => $result['client']->name,
            ],
            'project' => [
                'id' => $result['project']->uuid,
                'name' => $result['project']->name,
            ],
        ], 'Lead convertido em cliente e projeto.');
    }

    private function resolveStage(?string $stageUuid): ?CrmPipelineStage
    {
        if ($stageUuid === null) {
            return null;
        }

        $stage = CrmPipelineStage::query()->where('uuid', $stageUuid)->first();
        if ($stage === null) {
            throw ValidationException::withMessages([
                'stage_id' => ['Etapa do funil não encontrada neste tenant.'],
            ]);
        }

        return $stage;
    }

    private function resolveAssignee(?string $userUuid): ?User
    {
        if ($userUuid === null) {
            return null;
        }

        $user = User::query()->where('uuid', $userUuid)->first();
        if ($user === null) {
            throw ValidationException::withMessages([
                'assigned_to' => ['Responsável não encontrado neste tenant.'],
            ]);
        }

        return $user;
    }
}
