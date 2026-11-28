<?php

namespace App\Services\Catalogs;

use App\Models\General\GenGender;
use Illuminate\Support\Collection;

class GenGenderCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? GenGender::on($connectionName) : GenGender::query())
            ->where('status', true)
            ->orderBy('description')
            ->get(['id', 'description']);
    }
}
