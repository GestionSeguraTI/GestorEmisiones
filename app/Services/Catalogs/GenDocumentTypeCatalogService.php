<?php

namespace App\Services\Catalogs;

use App\Models\General\GenDocumentType;
use Illuminate\Support\Collection;

class GenDocumentTypeCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? GenDocumentType::on($connectionName) : GenDocumentType::query())
            ->where('status', true)
            ->orderBy('description')
            ->get(['id', 'description']);
    }
}
