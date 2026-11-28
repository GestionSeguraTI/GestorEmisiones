<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\QuotationCancellationReason;
use Illuminate\Support\Collection;

class QuotationCancellationReasonCatalogService
{
    public function idBySlug(string $slug, ?string $connectionName = null): int
    {
        return (int) ($connectionName ? QuotationCancellationReason::on($connectionName) : QuotationCancellationReason::query())
            ->where('slug', $slug)
            ->where('status', true)
            ->firstOrFail(['id'])
            ->id;
    }

    public function options(?string $connectionName = null): Collection
    {
        return ($connectionName ? QuotationCancellationReason::on($connectionName) : QuotationCancellationReason::query())
            ->where('status', true)
            ->orderBy('sort_order')
            ->orderBy('description')
            ->get([
                'id',
                'description',
            ]);
    }
}
