<?php

namespace App\Modules\Crm\Http\Resources;

use App\Modules\Crm\Models\CrmWhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CrmWhatsAppMessage
 */
class CrmWhatsAppMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'author' => $this->author->value,
            'type' => $this->type,
            'body' => $this->body,
            'transcription' => $this->transcription,
            'status' => $this->status?->value,
            'error' => $this->error,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
