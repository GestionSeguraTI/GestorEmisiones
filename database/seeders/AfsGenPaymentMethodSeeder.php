<?php

namespace Database\Seeders;

use App\Models\General\GenPaymentMethod;

class AfsGenPaymentMethodSeeder extends MultiConnectionSeeder
{
    protected function connectionName(): string
    {
        return 'mysql';
    }

    public function run(): void
    {
        $methods = [
            ['slug' => 'deposito-transferencia', 'unidos_id' => 1, 'description' => 'DEPÓSITO/TRANSFERENCIA'],
            ['slug' => 'pago-a-cuentas', 'unidos_id' => 2, 'description' => 'PAGO A CUENTAS'],
        ];

        foreach ($methods as $method) {
            GenPaymentMethod::on($this->connectionName())
                ->whereNull('slug')
                ->where('description', $method['description'])
                ->update(['slug' => $method['slug']]);

            GenPaymentMethod::on($this->connectionName())->updateOrCreate(
                ['slug' => $method['slug']],
                [
                    'unidos_id' => $method['unidos_id'],
                    'description' => $method['description'],
                    'status' => true,
                ],
            );
        }
    }
}
