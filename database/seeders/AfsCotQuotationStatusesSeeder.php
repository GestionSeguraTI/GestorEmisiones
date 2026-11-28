<?php

namespace Database\Seeders;

use App\Models\CrediVehiculos\QuotationStatus;

class AfsCotQuotationStatusesSeeder extends MultiConnectionSeeder
{
    protected function connectionName(): string
    {
        return 'mysql';
    }

    public function run(): void
    {
        $statuses = [
            ['description' => 'Pendiente recaudar', 'slug' => 'pendiente-recaudar', 'sort_order' => 10, 'status' => true],
            ['description' => 'Recaudado', 'slug' => 'recaudado', 'sort_order' => 11, 'status' => true],
            ['description' => 'Error en recaudación', 'slug' => 'error-en-recaudacion', 'sort_order' => 12, 'status' => true],
        ];

        foreach ($statuses as $status) {
            QuotationStatus::on($this->connectionName())->updateOrCreate(
                ['slug' => $status['slug']],
                [
                    'description' => $status['description'],
                    'sort_order' => $status['sort_order'],
                    'status' => $status['status'],
                ],
            );
        }
    }
}
