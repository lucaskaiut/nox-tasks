<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Resources\CrmFollowUpResource;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Services\CrmFollowUpService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CrmFollowUpController extends ApiController
{
    public function __construct(private readonly CrmFollowUpService $followUps) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'lead_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'pending' => ['nullable', 'boolean'],
            'overdue' => ['nullable', 'boolean'],
            'due_from' => ['nullable', 'date'],
            'due_until' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(CrmFollowUpResource::collection(
            $this->followUps->query($filters)->paginate((int) ($filters['per_page'] ?? 15)),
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

        $followUp = $this->followUps->create($lead, $validated, $request->user());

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

        $followUp = $this->followUps->update($followUp, $validated, $request->user());

        return $this->success(CrmFollowUpResource::make($followUp), 'Follow-up atualizado.');
    }

    public function destroy(CrmFollowUp $followUp): JsonResponse
    {
        $followUp->delete();

        return $this->success(null, 'Follow-up removido.');
    }
}
