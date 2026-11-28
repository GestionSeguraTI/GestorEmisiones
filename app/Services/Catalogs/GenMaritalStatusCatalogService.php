<?php

namespace App\Services\Catalogs;

use App\Models\General\GenMaritalStatus;
use Illuminate\Support\Collection;

class GenMaritalStatusCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? GenMaritalStatus::on($connectionName) : GenMaritalStatus::query())
            ->where('status', true)
            ->orderBy('description')
            ->get(['id', 'description']);
    }
}
