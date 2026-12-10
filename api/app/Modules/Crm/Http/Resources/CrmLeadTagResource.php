<?php

namespace App\Modules\Crm\Http\Resources;

use App\Modules\Crm\Models\CrmLeadTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrmLeadTag
 */
class CrmLeadTagResource extends JsonResource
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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
