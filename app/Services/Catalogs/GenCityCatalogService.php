<?php

namespace App\Services\Catalogs;

use App\Models\General\GenCity;
use Illuminate\Support\Collection;

class GenCityCatalogService
{
    public function options(?int $provinceId = null, ?string $connectionName = null): Collection
    {
        return ($connectionName ? GenCity::on($connectionName) : GenCity::query())
            ->where('status', true)
            ->when($provinceId, fn ($query) => $query->where('province_id', $provinceId))
            ->orderBy('description')
            ->get(['id', 'province_id', 'description']);
    }
}
