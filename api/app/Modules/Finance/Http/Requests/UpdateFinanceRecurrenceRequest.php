<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Enums\RecurrenceFrequency;
use App\Modules\Finance\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFinanceRecurrenceRequest extends FormRequest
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
            'contract_id' => ['sometimes', 'nullable', 'uuid'],
            'account_id' => ['sometimes', 'nullable', 'uuid'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'client_id' => ['sometimes', 'nullable', 'uuid'],
            'project_id' => ['sometimes', 'nullable', 'uuid'],
            'type' => ['sometimes', 'required', 'string', Rule::in(TransactionType::values())],
            'description' => ['sometimes', 'required', 'string', 'max:200'],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'frequency' => ['sometimes', 'required', 'string', Rule::in(RecurrenceFrequency::values())],
            'due_day' => ['sometimes', 'required', 'integer', 'min:1', 'max:31'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
