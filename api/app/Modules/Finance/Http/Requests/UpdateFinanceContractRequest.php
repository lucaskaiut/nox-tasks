<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Enums\BillingCycle;
use App\Modules\Finance\Enums\ContractStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFinanceContractRequest extends FormRequest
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
            'client_id' => ['sometimes', 'required', 'uuid'],
            'project_id' => ['sometimes', 'nullable', 'uuid'],
            'account_id' => ['sometimes', 'nullable', 'uuid'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'billing_cycle' => ['sometimes', 'required', 'string', Rule::in(BillingCycle::values())],
            'status' => ['sometimes', 'required', 'string', Rule::in(ContractStatus::values())],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'due_day' => ['sometimes', 'required', 'integer', 'min:1', 'max:31'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
