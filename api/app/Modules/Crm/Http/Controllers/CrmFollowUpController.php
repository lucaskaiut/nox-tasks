<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Http\Resources\CrmFollowUpResource;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CrmFollowUpController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'lead_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'pending' => ['nullable', 'boolean'],
            'overdue' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = CrmFollowUp::query()
            ->with(['lead', 'assignee'])
            ->orderBy('due_at');

        if (! empty($filters['lead_id'])) {
            $query->whereHas('lead', fn ($q) => $q->where('uuid', $filters['lead_id']));
        }
        if (! empty($filters['assigned_to'])) {
            $query->whereHas('assignee', fn ($q) => $q->where('uuid', $filters['assigned_to']));
        }
        if (array_key_exists('pending', $filters)) {
            if ($filters['pending']) {
                $query->whereNull('completed_at');
            } else {
                $query->whereNotNull('completed_at');
            }
        }
        if (! empty($filters['overdue'])) {
            $query->whereNull('completed_at')->where('due_at', '<', now());
        }

        return $this->paginated(CrmFollowUpResource::collection(
            $query->paginate((int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lead_id' => ['required', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string'],
            'due_at' => ['required', 'date'],
        ]);

        $lead = CrmLead::query()->where('uuid', $validated['lead_id'])->first();
        if ($lead === null) {
            throw ValidationException::withMessages([
                'lead_id' => ['Lead não encontrado neste tenant.'],
            ]);
        }

        $assigneeId = null;
        if (! empty($validated['assigned_to'])) {
            $assignee = User::query()->where('uuid', $validated['assigned_to'])->first();
            if ($assignee === null) {
                throw ValidationException::withMessages([
                    'assigned_to' => ['Responsável não encontrado neste tenant.'],
                ]);
            }
            $assigneeId = $assignee->id;
        }

        $followUp = CrmFollowUp::create([
            'lead_id' => $lead->id,
            'assigned_to' => $assigneeId,
            'created_by' => $request->user()?->id,
            'title' => $validated['title'],
            'notes' => $validated['notes'] ?? null,
            'due_at' => $validated['due_at'],
        ]);

        CrmLeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $request->user()?->id,
            'type' => CrmActivityType::FOLLOW_UP,
            'body' => "Follow-up agendado: {$followUp->title}.",
        ]);
        $lead->update(['last_activity_at' => now()]);

        $followUp->load(['lead', 'assignee']);

        return $this->created(CrmFollowUpResource::make($followUp), 'Follow-up criado.');
    }

    public function update(Request $request, CrmFollowUp $followUp): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'notes' => ['nullable', 'string'],
            'due_at' => ['sometimes', 'date'],
            'assigned_to' => ['nullable', 'uuid'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        $updateData = collect($validated)->except(['assigned_to', 'completed'])->all();

        if (array_key_exists('assigned_to', $validated)) {
            if ($validated['assigned_to'] === null) {
                $updateData['assigned_to'] = null;
            } else {
                $assignee = User::query()->where('uuid', $validated['assigned_to'])->first();
                if ($assignee === null) {
                    throw ValidationException::withMessages([
                        'assigned_to' => ['Responsável não encontrado neste tenant.'],
                    ]);
                }
                $updateData['assigned_to'] = $assignee->id;
            }
        }

        if (array_key_exists('completed', $validated)) {
            $updateData['completed_at'] = $validated['completed'] ? now() : null;
        }

        $followUp->update($updateData);
        $followUp->load(['lead', 'assignee']);

        return $this->success(CrmFollowUpResource::make($followUp), 'Follow-up atualizado.');
    }

    public function destroy(CrmFollowUp $followUp): JsonResponse
    {
        $followUp->delete();

        return $this->success(null, 'Follow-up removido.');
    }
}
