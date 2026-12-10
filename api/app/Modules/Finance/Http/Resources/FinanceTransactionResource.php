<?php

namespace App\Modules\Finance\Http\Resources;

use App\Modules\Finance\Models\FinanceTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinanceTransaction
 */
class FinanceTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'billing_status' => $this->effectiveBillingStatus()?->value,
            'billing_status_label' => $this->effectiveBillingStatus()?->label(),
            'billing_sent_at' => $this->billing_sent_at?->toIso8601String(),
            'description' => $this->description,
            'amount' => round((float) $this->amount, 2),
            'due_date' => $this->due_date?->toDateString(),
            'paid_at' => $this->paid_at?->toDateString(),
            'competence_date' => $this->competence_date?->toDateString(),
            'competence_key' => $this->competence_key,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'account' => $this->whenLoaded('account', fn () => $this->account ? [
                'id' => $this->account->uuid,
                'name' => $this->account->name,
                'type' => $this->account->type?->value,
            ] : null),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->uuid,
                'name' => $this->category->name,
                'type' => $this->category->type?->value,
                'color' => $this->category->color,
            ] : null),
            'client' => $this->whenLoaded('client', fn () => $this->client ? [
                'id' => $this->client->uuid,
                'name' => $this->client->name,
            ] : null),
            'project' => $this->whenLoaded('project', fn () => $this->project ? [
                'id' => $this->project->uuid,
                'name' => $this->project->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
