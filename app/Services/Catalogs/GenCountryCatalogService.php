<?php

namespace App\Services\Catalogs;

use App\Models\General\GenCountry;
use Illuminate\Support\Collection;

class GenCountryCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? GenCountry::on($connectionName) : GenCountry::query())
            ->where('status', true)
            ->orderBy('description')
            ->get(['id', 'description']);
    }
}
