<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehVehicleType;
use Illuminate\Support\Collection;

class VehVehicleTypeCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? VehVehicleType::on($connectionName) : VehVehicleType::query())
            ->where('status', true)
            ->orderBy('description')
            ->get([
                'id',
                'description',
            ]);
    }
}
