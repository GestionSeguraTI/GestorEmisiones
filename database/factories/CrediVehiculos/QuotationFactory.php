<?php

namespace Database\Factories\CrediVehiculos;

use App\Models\Agency;
use App\Models\Client;
use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationStatus;
use App\Models\General\GenPaymentMethod;
use App\Models\Product\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    protected $model = Quotation::class;

    public function definition(): array
    {
        return [
            'pro_product_id' => fn () => Product::query()
                ->where('identifier', 'VH_9923288')
                ->firstOrFail()
                ->id,
            'owner_id'  => Client::factory(),
            'payer_id'  => Client::factory(),
            'status_id' => fn () => QuotationStatus::query()
                ->where('slug', 'registro')
                ->firstOrFail()
                ->id,
            'agency_id' => fn () => Agency::query()->firstOrCreate(
                ['bank_code' => 'TEST'],
                ['name' => 'Agencia de prueba'],
            )->id,
            'payment_method_id' => fn () => GenPaymentMethod::query()->firstOrCreate(
                ['unidos_id' => 1],
                ['description' => 'DEPÓSITO/TRANSFERENCIA', 'status' => true],
            )->id,
            'created_by'       => User::factory(),
            'last_activity_at' => now(),
        ];
    }
}
