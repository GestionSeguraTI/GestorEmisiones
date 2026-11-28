<?php

namespace App\Services\Vehicles;

use App\Models\CrediVehiculos\Quotation;
use Illuminate\Database\Eloquent\Builder;

class VehVehicleService
{
    public function findActiveQuotationWithChassis(
        string $chassis,
        ?int $ignoreQuotationId = null,
        ?string $connectionName = null,
    ): ?Quotation
    {
        $normalizedChassis = mb_strtoupper(trim($chassis));

        if ($normalizedChassis === '') {
            return null;
        }

        $query = $connectionName ? Quotation::on($connectionName) : Quotation::query();

        return $query
            ->when($ignoreQuotationId, fn (Builder $query) => $query->where('id', '<>', $ignoreQuotationId))
            ->whereHas('vehicle', fn (Builder $vehicle) => $vehicle->whereRaw(
                'UPPER(TRIM(chassis)) = ?',
                [$normalizedChassis],
            ))
            ->whereHas('status', fn (Builder $status) => $status->whereNotIn(
                'slug',
                config('credivehiculos.lifecycle.duplicate_ignored_statuses', []),
            ))
            ->with('status:id,description,slug')
            ->latest('id')
            ->first();
    }

    public function hasActiveQuotationWithChassis(string $chassis, ?int $ignoreQuotationId = null): bool
    {
        return $this->findActiveQuotationWithChassis($chassis, $ignoreQuotationId) !== null;
    }

    public function chassisConflictMessage(Quotation $quotation): string
    {
        $quotation->loadMissing('status:id,description');

        return sprintf(
            'El chasis indicado ya está asociado a la venta #%d, que se encuentra en estado "%s". No es posible registrarlo en otra venta.',
            $quotation->id,
            $quotation->status?->description ?? 'Desconocido',
        );
    }
}
