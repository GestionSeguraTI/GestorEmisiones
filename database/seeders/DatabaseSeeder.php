<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AfsCotQuotationStatusesSeeder::class);
        $this->call(AfsGenPaymentMethodSeeder::class);
        $this->call(OrganizationSeeder::class);
    }
}
