<?php

namespace App\Modules\Ai\Http\Resources;

use App\Modules\Ai\Models\AiChannel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiChannel
 */
class AiChannelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'driver' => $this->driver,
            'model' => $this->model,
            'has_credential' => filled($this->credential),
            'credential_expires_at' => $this->credential_expires_at?->toIso8601String(),
            'is_active' => $this->is_active,
            'checked_at' => $this->checked_at?->toIso8601String(),
            'check_ok' => $this->check_ok,
            'check_message' => $this->check_message,
        ];
    }
}
