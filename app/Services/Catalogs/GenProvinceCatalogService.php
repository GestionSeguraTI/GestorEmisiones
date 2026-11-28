<?php

namespace App\Services\Catalogs;

use App\Models\General\GenProvince;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class GenProvinceCatalogService
{
    public function options(?int $countryId = null, ?string $connectionName = null): Collection
    {
        return ($connectionName ? GenProvince::on($connectionName) : GenProvince::query())
            ->where('status', true)
            ->when($countryId, fn ($query) => $query->where('country_id', $countryId))
            ->orderBy('description')
            ->get(['id', 'country_id', 'description']);
    }

    public function optionsByCountryCode(int $countryCode, ?string $connectionName = null): Collection
    {
        return ($connectionName ? GenProvince::on($connectionName) : GenProvince::query())
            ->where('status', true)
            ->whereHas('country', function (Builder $query) use ($countryCode): void {
                $query->where('unidos_id', $countryCode)
                    ->where('status', true);
            })
            ->orderBy('description')
            ->get(['id', 'country_id', 'description']);
    }
}
