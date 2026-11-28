<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehColor;
use Illuminate\Support\Collection;

class VehColorCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? VehColor::on($connectionName) : VehColor::query())
            ->where('status', true)
            ->orderBy('description')
            ->get([
                'id',
                'description',
            ]);
    }
}
