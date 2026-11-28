<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehBrand;
use Illuminate\Support\Collection;

class VehBrandCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? VehBrand::on($connectionName) : VehBrand::query())
            ->where('status', true)
            ->orderBy('description')
            ->get([
                'id',
                'description',
            ]);
    }
}
