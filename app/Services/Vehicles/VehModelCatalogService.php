<?php

namespace App\Services\Vehicles;

use App\Models\Vehicles\VehModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VehModelCatalogService
{
    public function options(?int $brandId = null, ?string $connectionName = null): Collection
    {
        return ($connectionName ? VehModel::on($connectionName) : VehModel::query())
            ->where('status', true)
            ->when(
                $brandId !== null,
                fn (Builder $query) => $query->where('brand_id', $brandId),
            )
            ->orderBy('description')
            ->get([
                'id',
                'brand_id',
                'description',
                'short_description',
                'vehicle_type',
                'vehicle_class',
            ]);
    }
}
