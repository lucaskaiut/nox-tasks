<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayFinanceTransactionRequest extends FormRequest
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
            'account_id' => ['nullable', 'uuid'],
            'paid_at' => ['nullable', 'date'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99'],
        ];
    }
}
