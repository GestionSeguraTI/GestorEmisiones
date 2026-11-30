<?php

namespace Database\Seeders;

class GenPaymentMethodSeeder extends MultiConnectionSeeder
{
    public function run(): void
    {
        $now = now();
        $this->table('gen_payment_methods')->upsert(
            [
                [
                    'slug' => 'deposito-transferencia',
                    'unidos_id' => 1,
                    'description' => 'DEPÓSITO/TRANSFERENCIA',
                    'status' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'pago-a-cuentas',
                    'unidos_id' => 2,
                    'description' => 'PAGO A CUENTAS',
                    'status' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'debito-a-cuenta',
                    'unidos_id' => 3,
                    'description' => 'DÉBITO A CUENTA',
                    'status' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'debito-a-tarjeta',
                    'unidos_id' => 4,
                    'description' => 'DÉBITO A TARJETA',
                    'status' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            ['slug'],
            ['unidos_id', 'description', 'status', 'updated_at'],
        );
    }
}
