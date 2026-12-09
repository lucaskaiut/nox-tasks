<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFinanceTransactionRequest extends FormRequest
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
            'type' => ['sometimes', 'required', 'string', Rule::in(TransactionType::values())],
            'status' => ['sometimes', 'required', 'string', Rule::in(TransactionStatus::values())],
            'description' => ['sometimes', 'required', 'string', 'max:200'],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'due_date' => ['sometimes', 'required', 'date'],
            'paid_at' => ['nullable', 'date'],
            'competence_date' => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
