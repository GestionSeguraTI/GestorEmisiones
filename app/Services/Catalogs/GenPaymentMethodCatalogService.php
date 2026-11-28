<?php

namespace App\Services\Catalogs;

use App\Models\General\GenPaymentMethod;
use Illuminate\Support\Collection;

class GenPaymentMethodCatalogService
{
    public function options(?string $connectionName = null): Collection
    {
        $columns = ['id', 'unidos_id', 'description'];
        if ($connectionName === 'mysql') {
            $columns[] = 'slug';
        }

        return ($connectionName ? GenPaymentMethod::on($connectionName) : GenPaymentMethod::query())
            ->where('status', true)
            ->orderBy('description')
            ->get($columns);
    }
}
