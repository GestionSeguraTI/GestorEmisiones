<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;

class UpdateQuotationRequest extends StoreQuotationRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('update', $quotation) ?? false);
    }
}
