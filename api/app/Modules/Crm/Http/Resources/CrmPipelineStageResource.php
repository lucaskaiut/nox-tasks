<?php

namespace App\Modules\Crm\Http\Resources;

use App\Modules\Crm\Models\CrmPipelineStage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrmPipelineStage
 */
class CrmPipelineStageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'color' => $this->color,
            'outcome' => $this->outcome->value,
            'position' => $this->position,
            'leads_count' => $this->whenCounted('leads'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
