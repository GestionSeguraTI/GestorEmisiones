<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Services\Cotizador\CotizadorConnectionResolver;

class CancelQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('cancel', $quotation) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $note = trim((string) $this->input('cancellation_note', ''));

        $this->merge([
            'cancellation_note' => $note !== '' ? $note : null,
        ]);
    }

    public function rules(): array
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);

        return [
            'cancellation_reason_id' => [
                'required',
                'integer',
                Rule::exists("{$connection}.cot_quotation_cancellation_reasons", 'id')->where('status', true),
            ],
            'cancellation_note' => ['required', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'cancellation_reason_id' => 'motivo',
            'cancellation_note'      => 'nota',
        ];
    }
}
