<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\QuotationStatus;

class QuotationStatusCatalogService
{
    public function idBySlug(string $slug, ?string $connectionName = null): int
    {
        return (int) ($connectionName ? QuotationStatus::on($connectionName) : QuotationStatus::query())
            ->where('slug', $slug)
            ->firstOrFail(['id'])
            ->id;
    }
}
