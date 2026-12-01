<?php

namespace App\Http\Requests\General;

use Illuminate\Foundation\Http\FormRequest;

class SaveAgencyProductGoalsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->canAny(['admin.admin', 'promotoria.agencies']) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'effective_year'       => ['required', 'integer', 'between:2000,2200'],
            'effective_month'      => ['required', 'integer', 'between:1,12'],
            'items'                => ['present', 'array'],
            'items.*.product_id'   => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.target_units' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.product_id.distinct' => 'No repitas el mismo producto en una vigencia.',
            'items.*.target_units.min'    => 'La meta de cada producto debe ser al menos 1 venta.',
        ];
    }
}
