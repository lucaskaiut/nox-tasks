<?php

namespace App\Modules\Crm\Http\Resources;

use App\Modules\Crm\Models\CrmLead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrmLead
 */
class CrmLeadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'company_name' => $this->company_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'source' => $this->source,
            'external_ref' => $this->external_ref,
            'status' => $this->status->value,
            'estimated_value' => $this->estimated_value !== null ? (float) $this->estimated_value : null,
            'notes' => $this->notes,
            'attribution' => $this->attribution,
            'lost_reason' => $this->lost_reason,
            'stage' => $this->whenLoaded('stage', fn () => $this->stage ? [
                'id' => $this->stage->uuid,
                'name' => $this->stage->name,
                'color' => $this->stage->color,
                'outcome' => $this->stage->outcome->value,
            ] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->uuid,
                'name' => $this->assignee->name,
            ] : null),
            'client_id' => $this->client?->uuid,
            'project_id' => $this->project?->uuid,
            'tags' => CrmLeadTagResource::collection($this->whenLoaded('tags')),
            'activities' => CrmLeadActivityResource::collection($this->whenLoaded('activities')),
            'follow_ups' => CrmFollowUpResource::collection($this->whenLoaded('followUps')),
            'stage_changed_at' => $this->stage_changed_at?->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'converted_at' => $this->converted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
