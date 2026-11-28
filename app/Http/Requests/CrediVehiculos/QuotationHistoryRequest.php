<?php

namespace App\Http\Requests\CrediVehiculos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Services\Cotizador\CotizadorConnectionResolver;

class QuotationHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cotizador.view') ?? false;
    }

    public function rules(): array
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);

        return [
            'date'               => ['nullable', 'date_format:Y-m-d'],
            'search'             => ['nullable', 'string', 'max:150'],
            'id'                 => ['nullable', 'string', 'max:20'],
            'identification'     => ['nullable', 'string', 'max:30'],
            'document_type_id'   => ['nullable'],
            'names'             => ['nullable', 'string', 'max:150'],
            'surnames'          => ['nullable', 'string', 'max:150'],
            'birth_date'        => ['nullable', 'date_format:Y-m-d'],
            'email'             => ['nullable', 'string', 'max:150'],
            'phone'             => ['nullable', 'string', 'max:50'],
            'residence_address' => ['nullable', 'string', 'max:255'],
            'residence_phone'   => ['nullable', 'string', 'max:50'],
            'operation_number'   => ['nullable', 'string', 'max:100'],
            'status'             => ['nullable'],
            'seller_id'          => ['nullable'],
            'agency_id'          => ['nullable'],
            'sort_by'            => ['nullable', 'string', 'max:50'],
            'sort_direction'     => ['nullable', 'in:asc,desc'],
            'per_page'           => ['nullable', 'integer', 'min:1', 'max:100'],
            'product_identifier' => [
                'nullable',
                'string',
                Rule::exists('core.pro_products', 'identifier')->where('status', true),
            ],
        ];
    }
}
