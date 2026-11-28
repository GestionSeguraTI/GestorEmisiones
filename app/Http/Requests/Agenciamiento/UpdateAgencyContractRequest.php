<?php

namespace App\Http\Requests\Agenciamiento;

use App\Enums\AgencyContractStatus;
use App\Http\Requests\Agenciamiento\Concerns\ValidatesAgencyContractInsurerRamoUnique;
use App\Http\Requests\Agenciamiento\Concerns\ValidatesAgencyContractRamo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgencyContractRequest extends FormRequest
{
    use ValidatesAgencyContractRamo;
    use ValidatesAgencyContractInsurerRamoUnique;

    public function authorize(): bool
    {
        return $this->user()?->can('agency_contracts.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'insurer_id'                   => ['required', 'integer', 'exists:proveedores,id'],
            'ramo_id'                      => ['required', 'integer', 'exists:ramos,id'],
            'contract_date'                => ['required', 'date'],
            'new_business_pct'             => ['required', 'numeric', 'min:0', 'max:100'],
            'renewal_pct'                  => ['required', 'numeric', 'min:0', 'max:100'],
            'status'                       => ['required', Rule::in(AgencyContractStatus::values())],
            'coverages'                    => ['nullable', 'array'],
            'coverages.*.ramo_id'          => ['required', 'integer', 'exists:ramos,id', 'distinct'],
            'coverages.*.agreement_pct'    => ['required', 'numeric', 'min:0', 'max:100'],
            'coverages.*.new_business_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'coverages.*.renewal_pct'      => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function withValidator($validator): void
    {
        $this->validateAgencyContractRamo($validator);

        $contract = $this->route('agencyContract');
        $ignoreId = is_object($contract) && isset($contract->id) ? (int) $contract->id : null;
        $this->validateUniqueInsurerRamo($validator, $ignoreId);
    }

    public function attributes(): array
    {
        return [
            'insurer_id'                   => 'aseguradora',
            'ramo_id'                      => 'ramo',
            'contract_date'                => 'fecha del contrato',
            'new_business_pct'             => 'porcentaje nuevas',
            'renewal_pct'                  => 'porcentaje renovación',
            'coverages.*.ramo_id'          => 'cobertura',
            'coverages.*.agreement_pct'    => 'acuerdo porcentual',
            'coverages.*.new_business_pct' => 'porcentaje nuevas de cobertura',
            'coverages.*.renewal_pct'      => 'porcentaje renovación de cobertura',
        ];
    }
}
