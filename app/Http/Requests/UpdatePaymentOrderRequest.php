<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy se evalúa en controller
    }

    public function rules(): array
    {
        return [
            'supplier_ruc' => ['required', 'string', 'min:10', 'max:13'],
            'supplier_name' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }
}
