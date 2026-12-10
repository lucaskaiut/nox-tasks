<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Resources\CrmLeadTagResource;
use App\Modules\Crm\Models\CrmLeadTag;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CrmLeadTagController extends ApiController
{
    public function index(): JsonResponse
    {
        $tags = CrmLeadTag::query()->orderBy('name')->get();

        return $this->success(CrmLeadTagResource::collection($tags));
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->user()?->tenant_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('crm_lead_tags', 'name')->where('tenant_id', $tenantId),
            ],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $tag = CrmLeadTag::create([
            'name' => $validated['name'],
            'color' => $validated['color'] ?? 'slate',
        ]);

        return $this->created(CrmLeadTagResource::make($tag), 'Tag de CRM criada.');
    }

    public function update(Request $request, CrmLeadTag $tag): JsonResponse
    {
        $tenantId = $request->user()?->tenant_id;

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'string',
                'max:60',
                Rule::unique('crm_lead_tags', 'name')
                    ->where('tenant_id', $tenantId)
                    ->ignore($tag->id),
            ],
            'color' => ['sometimes', 'string', 'max:20'],
        ]);

        $tag->update($validated);

        return $this->success(CrmLeadTagResource::make($tag->fresh()), 'Tag de CRM atualizada.');
    }

    public function destroy(CrmLeadTag $tag): JsonResponse
    {
        $tag->delete();

        return $this->success(null, 'Tag de CRM removida.');
    }
}
