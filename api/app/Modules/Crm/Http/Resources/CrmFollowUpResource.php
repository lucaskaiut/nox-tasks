<?php

namespace App\Modules\Crm\Http\Resources;

use App\Modules\Crm\Enums\SdrFollowUpKind;
use App\Modules\Crm\Models\CrmFollowUp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrmFollowUp
 */
class CrmFollowUpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'lead_id' => $this->lead?->uuid,
            'lead' => $this->whenLoaded('lead', fn () => $this->lead ? [
                'id' => $this->lead->uuid,
                'name' => $this->lead->name,
                'company_name' => $this->lead->company_name,
                'phone' => $this->lead->phone,
                'whatsapp_number' => $this->lead->phone_key !== null ? '55'.$this->lead->phone_key : null,
                'stage' => $this->lead->stage?->name,
            ] : null),
            'title' => $this->title,
            'notes' => $this->notes,
            // O SDR envia na hora marcada, sem ninguém fazer nada.
            'sent_by_sdr' => in_array($this->kind, SdrFollowUpKind::sendable(), true),
            'due_at' => $this->due_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'is_completed' => $this->completed_at !== null,
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->uuid,
                'name' => $this->assignee->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
