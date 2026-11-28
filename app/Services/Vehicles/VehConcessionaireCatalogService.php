<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehConcessionaire;
use Illuminate\Support\Collection;

class VehConcessionaireCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? VehConcessionaire::on($connectionName) : VehConcessionaire::query())
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
