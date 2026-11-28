<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class LookupAgencyCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (
            $user->can('crm.opportunities')
            || $user->can('crm.admin')
        );
    }

    public function rules(): array
    {
        return [
            'insurer_id'          => ['required', 'integer', 'exists:proveedores,id'],
            'ramo_id'             => ['required', 'integer', 'exists:ramos,id'],
            'opportunity_type_id' => ['nullable', 'integer', 'exists:crm_opportunity_types,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'insurer_id'          => 'aseguradora',
            'ramo_id'             => 'ramo',
            'opportunity_type_id' => 'tipo de oportunidad',
        ];
    }
}
