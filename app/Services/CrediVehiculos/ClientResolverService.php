<?php

namespace App\Services\CrediVehiculos;

use App\Models\Client;

class ClientResolverService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function resolve(array $data, ?string $connectionName = null): Client
    {
        $payload = $this->clientPayload($data);
        $query = $connectionName ? Client::on($connectionName) : Client::query();

        $client = ! empty($data['id'])
            ? (clone $query)->find($data['id'])
            : null;

        $client ??= (clone $query)
            ->where('identification', $payload['identification'])
            ->first();

        if ($client) {
            $client->fill($payload);
            $client->save();

            return $client;
        }

        return $query->create($payload + ['status' => true]);
    }

    public function findForLookup(string $identification, ?string $connectionName = null): ?array
    {
        $client = ($connectionName ? Client::on($connectionName) : Client::query())
            ->where('identification', $identification)
            ->first();

        return $client ? $this->serialize($client) : null;
    }

    public function serialize(Client $client): array
    {
        return array_replace($client->only($this->clientFields()), [
            'id' => $client->id,
            // birth_date' => optional($client->birth_date)->format('Y-m-d'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clientPayload(array $data): array
    {
        $payload = [];

        foreach ($this->clientFields() as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        $payload['name'] = $this->fullName($payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fullName(array $data): string
    {
        return collect([
            $data['first_name'] ?? null,
            $data['middle_name'] ?? null,
            $data['first_surname'] ?? null,
            $data['second_surname'] ?? null,
        ])
            ->filter(fn ($value) => filled($value))
            ->implode(' ');
    }

    /**
     * @return array<int, string>
     */
    private function clientFields(): array
    {
        return [
            'identification_type_id',
            'identification',
            'first_name',
            'middle_name',
            'first_surname',
            'second_surname',
            'email',
            'phone',
            'birth_date',
            'gender_id',
            'marital_status_id',
            'occupation_id',
            'income',
            'residence_phone',
            'residence_address',
            'office_phone',
            'office_address',
            'residence_province_id',
            'residence_city_id',
            'nationality',
            'birth_country_id',
            'birth_province_id',
            'birth_city_id',
        ];
    }
}
