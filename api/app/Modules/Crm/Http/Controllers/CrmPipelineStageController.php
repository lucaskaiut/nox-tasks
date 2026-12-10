<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmPipelineStageResource;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CrmPipelineStageController extends ApiController
{
    public function index(): JsonResponse
    {
        $stages = CrmPipelineStage::query()
            ->withCount('leads')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return $this->success(CrmPipelineStageResource::collection($stages));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:20'],
            'outcome' => ['nullable', 'string', Rule::in(CrmStageOutcome::values())],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $position = $validated['position']
            ?? ((int) CrmPipelineStage::query()->max('position') + 1);

        $stage = CrmPipelineStage::create([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? 'slate',
            'outcome' => $validated['outcome'] ?? CrmStageOutcome::OPEN->value,
            'position' => $position,
        ]);

        return $this->created(CrmPipelineStageResource::make($stage), 'Etapa do funil criada.');
    }

    public function update(Request $request, CrmPipelineStage $stage): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'color' => ['sometimes', 'string', 'max:20'],
            'outcome' => ['sometimes', 'string', Rule::in(CrmStageOutcome::values())],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);

        $stage->update($validated);

        return $this->success(CrmPipelineStageResource::make($stage->fresh()), 'Etapa do funil atualizada.');
    }

    public function destroy(CrmPipelineStage $stage): JsonResponse
    {
        $stage->delete();

        return $this->success(null, 'Etapa do funil removida.');
    }
}
