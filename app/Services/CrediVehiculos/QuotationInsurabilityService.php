<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;

class QuotationInsurabilityService
{
    /**
     * @param  array<int, array<string, mixed>>  $details
     */
    public function replace(Quotation $quotation, bool $hasConditions, array $details): void
    {
        $quotation->update(['has_insurability_conditions' => $hasConditions]);
        $quotation->insurabilityDetails()->delete();

        if ($hasConditions) {
            $quotation->insurabilityDetails()->createMany($details);
        }
    }
}
