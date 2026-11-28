<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // ✅ Proveedor solo requerido en PDF_MANUAL (se fuerza en withValidator)
            'supplier_ruc' => ['nullable', 'string', 'min:10', 'max:13'],
            'supplier_name' => ['nullable', 'string', 'min:3', 'max:255'],

            'load_mode' => ['required', Rule::in(['XML_INVOICES', 'XML_INVOICES_RET', 'PDF_MANUAL'])],

            // ❌ ya NO se usa (lo calcula el controller)
            'next_stage' => ['nullable', 'string'],

            // PDF_MANUAL
            'total' => ['nullable', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'min:3'],

            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'mimes:pdf,xml', 'max:20480'],
        ];
    }

    public function withValidator($validator): void
    {
        // ✅ Si es PDF_MANUAL -> proveedor obligatorio
        $validator->sometimes('supplier_ruc', ['required', 'string', 'min:10', 'max:13'], function ($input) {
            return ($input->load_mode ?? null) === 'PDF_MANUAL';
        });

        $validator->sometimes('supplier_name', ['required', 'string', 'min:3', 'max:255'], function ($input) {
            return ($input->load_mode ?? null) === 'PDF_MANUAL';
        });

        // ✅ Si es PDF_MANUAL -> total y description obligatorios
        $validator->sometimes('total', ['required', 'numeric', 'min:0.01'], function ($input) {
            return ($input->load_mode ?? null) === 'PDF_MANUAL';
        });

        $validator->sometimes('description', ['required', 'string', 'min:3'], function ($input) {
            return ($input->load_mode ?? null) === 'PDF_MANUAL';
        });
    }

    public function messages(): array
    {
        return [
            'load_mode.in' => 'Tipo de carga inválido.',
            'files.*.mimes' => 'Solo se permiten archivos PDF o XML.',
        ];
    }
}
