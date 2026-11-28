<?php

namespace App\Services\Cotizador;

use App\Models\Product\InsuranceType;
use Illuminate\Support\Collection;

class CotInsuranceTypeCatalogService
{
    public function options(int|string|null $ramoReference = null, ?string $connectionName = null): Collection
    {
        $query = InsuranceType::on('core');

        return $query
            ->where('status', true)
            ->when($ramoReference !== null, fn ($query) => $query->where(
                'ramo_id',
                $ramoReference,
            ))
            ->orderBy('name')
            ->get([
                'id',
                'name as description',
            ]);
    }
}
