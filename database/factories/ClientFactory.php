<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\General\GenDocumentType;
use App\Models\General\GenProvince;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition(): array
    {
        return [
            'identification_type_id' => GenDocumentType::query()->value('id'),
            'identification' => fake()->unique()->numerify('##########'),
            'name' => 'Juan Perez',
            'first_name' => 'Juan',
            'middle_name' => null,
            'first_surname' => 'Perez',
            'second_surname' => null,
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('09########'),
            'birth_date' => '1990-01-01',
            'residence_address' => fake()->streetAddress(),
            'residence_province_id' => GenProvince::query()->value('id'),
            'residence_city_id' => GenProvince::query()->first()?->cities()->value('id'),
            'person_type_id' => \App\Models\General\GenPersonType::naturalId(),
            'status' => true,
        ];
    }
}
