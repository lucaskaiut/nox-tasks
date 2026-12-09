<?php

namespace App\Modules\Finance\Http\Resources;

use App\Modules\Finance\Models\FinanceAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinanceAccount
 */
class FinanceAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'currency' => $this->currency,
            'initial_balance' => round((float) $this->initial_balance, 2),
            'current_balance' => round((float) ($this->getAttribute('current_balance') ?? $this->initial_balance), 2),
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
