<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationBeneficiary;

class QuotationBeneficiaryService
{
    /**
     * @param  array<int, array<string, mixed>>  $beneficiaries
     */
    public function replace(
        Quotation $quotation,
        array $beneficiaries,
        ClientResolverService $clients,
        string $connectionName,
    ): void {
        QuotationBeneficiary::on($connectionName)
            ->where('cot_quotation_id', $quotation->getKey())
            ->delete();

        foreach ($beneficiaries as $beneficiary) {
            $client = $clients->resolve($beneficiary['client'], $connectionName);

            QuotationBeneficiary::on($connectionName)->create([
                'cot_quotation_id' => $quotation->getKey(),
                'client_id' => $client->id,
                'participation_percentage' => $beneficiary['participation_percentage'],
                'kinship' => $beneficiary['kinship'],
            ]);
        }
    }
}
