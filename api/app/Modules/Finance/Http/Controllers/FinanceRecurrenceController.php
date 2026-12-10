<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\RecurrenceFrequency;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Http\Requests\StoreFinanceRecurrenceRequest;
use App\Modules\Finance\Http\Requests\UpdateFinanceRecurrenceRequest;
use App\Modules\Finance\Http\Resources\FinanceRecurrenceResource;
use App\Modules\Finance\Models\FinanceRecurrence;
use App\Modules\Finance\Services\FinanceRecurrenceGenerationService;
use App\Modules\Finance\Services\FinanceRecurrenceService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceRecurrenceController extends ApiController
{
    public function __construct(
        private readonly FinanceRecurrenceService $service,
        private readonly FinanceRecurrenceGenerationService $generator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(TransactionType::values())],
            'frequency' => ['nullable', 'string', Rule::in(RecurrenceFrequency::values())],
            'is_active' => ['nullable', 'boolean'],
            'contract_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(FinanceRecurrenceResource::collection(
            $this->service->paginate($filters, (int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function show(FinanceRecurrence $recurrence): JsonResponse
    {
        return $this->success(FinanceRecurrenceResource::make($this->service->load($recurrence)));
    }

    public function store(StoreFinanceRecurrenceRequest $request): JsonResponse
    {
        return $this->created(
            FinanceRecurrenceResource::make($this->service->create($request->validated(), $request->user())),
            'Recorrência financeira criada.',
        );
    }

    public function update(UpdateFinanceRecurrenceRequest $request, FinanceRecurrence $recurrence): JsonResponse
    {
        return $this->success(
            FinanceRecurrenceResource::make($this->service->update($recurrence, $request->validated())),
            'Recorrência financeira atualizada.',
        );
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'competence' => ['nullable', 'date_format:Y-m'],
        ]);

        $tenantId = $request->user()?->tenant_id;

        return $this->success(
            $this->generator->generateForCompetence($validated['competence'] ?? null, $tenantId),
            'Geração de lançamentos recorrentes concluída.',
        );
    }

    public function destroy(FinanceRecurrence $recurrence): JsonResponse
    {
        $this->service->delete($recurrence);

        return $this->success(null, 'Recorrência financeira removida.');
    }
}
