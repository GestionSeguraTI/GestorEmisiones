<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use Illuminate\Foundation\Http\FormRequest;

class DeleteQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('delete', $quotation) ?? false);
    }

    public function rules(): array
    {
        return [];
    }
}
