<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehVehicleUse;
use Illuminate\Support\Collection;

class VehVehicleUseCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? VehVehicleUse::on($connectionName) : VehVehicleUse::query())
            ->where('status', true)
            ->orderBy('description')
            ->get([
                'id',
                'description',
            ]);
    }
}
