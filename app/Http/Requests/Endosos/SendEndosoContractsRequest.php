<?php

namespace App\Http\Requests\Endosos;

use Illuminate\Foundation\Http\FormRequest;

class SendEndosoContractsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('endosos.send') ?? false;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:endoso_contracts,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Selecciona al menos un endoso para enviar.',
            'ids.min' => 'Selecciona al menos un endoso para enviar.',
        ];
    }
}
