<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Resposta do aparelho; o conteúdo criptográfico é validado no PasskeyService. */
class PasskeyRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:60'],
            'credential' => ['required', 'array'],
            'credential.id' => ['required', 'string', 'max:255'],
            'credential.rawId' => ['required', 'string', 'max:255'],
            'credential.type' => ['required', 'string', 'in:public-key'],
            'credential.response' => ['required', 'array'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function credential(): array
    {
        return (array) $this->input('credential');
    }
}
