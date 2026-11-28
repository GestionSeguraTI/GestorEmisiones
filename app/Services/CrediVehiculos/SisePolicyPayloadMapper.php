<?php

namespace App\Services\CrediVehiculos;

use App\Models\Client;
use App\Models\CrediVehiculos\Quotation;
use App\Models\Vehicles\VehVehicle;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use RuntimeException;

class SisePolicyPayloadMapper
{
    /**
     * @return array<string, mixed>
     */
    public function map(Quotation $quotation, string $ownerRemoteId, string $payerRemoteId): array
    {
        $quotation->loadMissing([
            'owner.identificationType',
            'payer.identificationType',
            'vehicle.brand',
            'vehicle.model',
            'vehicle.color',
            'vehicle.vehicleUse',
            'vehicle.accessories',
            'productType',
        ]);

        $owner = $quotation->owner;
        $payer = $quotation->payer;
        $vehicle = $quotation->vehicle;

        if (! $owner || ! $payer || ! $vehicle) {
            throw new RuntimeException('La cotización debe tener propietario, pagador y vehículo antes de enviarse a SISE.');
        }

        $configuration = (array) config('credivehiculos.sise.policy', []);
        $fields = (array) ($configuration['fields'] ?? []);
        $insuredCoverage = (array) ($configuration['insured_coverage'] ?? []);
        $billing = (array) ($configuration['billing'] ?? []);
        $payerDefaults = (array) ($configuration['payer'] ?? []);

        return array_replace($fields, [
            'fec_nac'  => $this->date($owner->birth_date),
            'txt_uso'  => (string) ($vehicle->vehicleUse?->description ?? ''),
            'aseg_cob' => [array_replace($insuredCoverage, [
                'cod_aseg' => $ownerRemoteId,
            ])],
            'cod_aseg'  => $this->numericCode($ownerRemoteId),
            'aseg_fact' => [array_replace($billing, [
                'imp_suma_aseg' => $this->insuredValue($vehicle),
            ])],
            'cod_color'       => (int) $vehicle->color?->unidos_id,
            'cod_marca'       => (int) $vehicle->brand?->unidos_id,
            'txt_motor'       => (string) $vehicle->engine,
            'txt_placa'       => (string) ($vehicle->plate ?? ''),
            'cod_modelo'      => (int) $vehicle->model?->unidos_id,
            'deprec_pol'      => (array) ($configuration['depreciations'] ?? []),
            'txt_chasis'      => (string) $vehicle->chassis,
            'cod_producto'    => (int) ($fields['cod_producto'] ?? 0),
            'pagadores_pol'   => [$this->payerPayload($payer, $payerRemoteId, $payerDefaults)],
            'plan_pago_pol'   => (array) ($configuration['payment_plan'] ?? []),
            'txt_conductor'   => $this->fullName($owner),
            'txt_direccion'   => (string) ($owner->residence_address ?? ''),
            'coberturas_pol'  => (array) ($configuration['coverages'] ?? []),
            'txt_anio_modelo' => (string) ($vehicle->year ?? ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function payerPayload(Client $payer, string $remoteId, array $defaults): array
    {
        return array_replace($defaults, [
            'nro_doc'           => (string) $payer->identification,
            'cod_aseg'          => $remoteId,
            'cod_tipo_doc'      => (string) ($payer->identificationType?->unidos_id ?? ''),
            'txt_nom_apellidos' => $this->fullName($payer),
        ]);
    }

    private function fullName(Client $client): string
    {
        if (filled($client->name)) {
            return (string) $client->name;
        }

        return collect([
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        ])->filter()->implode(' ');
    }

    private function insuredValue(VehVehicle $vehicle): float
    {
        return round(
            (float) $vehicle->commercial_value
            + $vehicle->accessories->sum(fn ($accessory) => (float) $accessory->value),
            2,
        );
    }

    private function numericCode(string $value): int|string
    {
        return ctype_digit($value) ? (int) $value : $value;
    }

    private function date(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        return CarbonImmutable::parse((string) $value)->format('d/m/Y');
    }
}
