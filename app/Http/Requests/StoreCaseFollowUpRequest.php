<?php

namespace App\Http\Requests;

use App\Models\CaseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCaseFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->id > 0;
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:5000'],
            'actions'     => ['array'],
            'actions.*'   => ['string', 'max:120'], // slugs
            'case_status_id' => ['nullable', 'integer', Rule::exists('case_statuses', 'id')],
            'value_pay'      => ['nullable', 'numeric', 'gt:0'],
            'liquidated_at'  => ['nullable', 'date'],
            'files'       => ['array'],
            'files.*'     => ['file', 'max:10240'], // 10 MB c/u
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $caseStatusId = $this->integer('case_status_id');
            $hasLiquidationData = $this->filled('value_pay') || $this->filled('liquidated_at');

            if (! $caseStatusId) {
                if ($hasLiquidationData) {
                    $validator->errors()->add('case_status_id', 'Selecciona el estado liquidado para registrar la liquidación.');
                }

                return;
            }

            $status = CaseStatus::query()->find($caseStatusId);
            $isLiquidated = $status && mb_strtolower((string) $status->slug) === 'liquidado';

            if ($isLiquidated) {
                if (! $this->filled('value_pay')) {
                    $validator->errors()->add('value_pay', 'El valor liquidado es obligatorio cuando el caso pasa a liquidado.');
                }

                if (! $this->filled('liquidated_at')) {
                    $validator->errors()->add('liquidated_at', 'La fecha de liquidación es obligatoria cuando el caso pasa a liquidado.');
                }

                return;
            }

            if ($hasLiquidationData) {
                $validator->errors()->add('case_status_id', 'Los datos de liquidación solo se pueden enviar cuando el estado es liquidado.');
            }
        });
    }
}
