<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Enums\BillingCycle;
use App\Modules\Finance\Enums\ContractStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFinanceContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'billing_cycle' => ['nullable', 'string', Rule::in(BillingCycle::values())],
            'status' => ['nullable', 'string', Rule::in(ContractStatus::values())],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'auto_create_recurrence' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
