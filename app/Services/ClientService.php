<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class ClientService
{
    public function __construct(
        private readonly ClientLegacyHydrationService $hydrator,
        private readonly ClientIdentificationClassifier $classifier,
    ) {}

    public function sync(array $clientes, string $service, int $chunkSize = 1000): void
    {
        foreach (array_chunk($this->uniqueIncoming($clientes), $chunkSize) as $chunk) {
            DB::transaction(function () use ($chunk, $service) {
                $pivote = [];

                foreach ($chunk as $cliente) {
                    $payload = $this->prepareImportRow($cliente);
                    if ($payload === null) {
                        continue;
                    }

                    $client = $this->findExisting($payload['identification'])
                        ?? new Client(['identification' => $payload['identification']]);

                    $this->applyImportPayload($client, $payload);
                    $this->hydrator->hydrate($client);

                    if (! $client->exists) {
                        $client->status = true;
                    }

                    $client->save();

                    $pivote[] = [
                        'client_id' => $client->id,
                        'service' => $service,
                        'created_at' => now(),
                    ];
                }

                if ($pivote !== []) {
                    DB::table('client_services')->insertOrIgnore($pivote);
                }
            });
        }
    }

    /**
     * Un registro por persona: varias filas del Excel (cuotas) y cédula/RUC personal se agrupan.
     *
     * @param  array<int, array<string, mixed>>  $clientes
     * @return array<int, array<string, mixed>>
     */
    public function uniqueIncoming(array $clientes): array
    {
        $unique = [];

        foreach ($clientes as $cliente) {
            $identification = $this->classifier->normalize($cliente['identification'] ?? '');
            if ($identification === '') {
                continue;
            }

            $cliente['identification'] = $identification;
            $unique[$this->classifier->canonicalKey($identification)] = $cliente;
        }

        return array_values($unique);
    }

    /**
     * @param  array<string, mixed>  $cliente
     * @return array<string, mixed>|null
     */
    public function prepareImportRow(array $cliente): ?array
    {
        $identification = $this->classifier->normalize($cliente['identification'] ?? '');
        if ($identification === '') {
            return null;
        }

        $cliente['identification'] = $identification;
        if (array_key_exists('birth_date', $cliente)) {
            $cliente['birth_date'] = $this->normalizeBirthDate($cliente['birth_date']);
        }

        $hydrated = $this->hydrator->hydrateAttributes($cliente);
        $now = now();

        return [
            'identification' => $hydrated['identification'],
            'name' => $hydrated['name'] ?? null,
            'first_name' => $hydrated['first_name'] ?? null,
            'middle_name' => $hydrated['middle_name'] ?? null,
            'first_surname' => $hydrated['first_surname'] ?? null,
            'second_surname' => $hydrated['second_surname'] ?? null,
            'identification_type_id' => $hydrated['identification_type_id'] ?? null,
            'person_type_id' => $hydrated['person_type_id'] ?? null,
            'email' => $this->nullableString($hydrated['email'] ?? null),
            'account' => $this->nullableString($hydrated['account'] ?? null),
            'birth_date' => $hydrated['birth_date'] ?? null,
            'nationality' => $this->nullableString($hydrated['nationality'] ?? $cliente['nationality'] ?? null),
            'status' => $hydrated['status'] ?? true,
            'created_at' => $hydrated['created_at'] ?? $now,
            'updated_at' => $hydrated['updated_at'] ?? $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function applyImportPayload(Client $client, array $payload): void
    {
        $incomingName = $this->nullableString($payload['name'] ?? null);
        $nameChanged = $incomingName !== null && $incomingName !== trim((string) $client->name);

        foreach (['email', 'account', 'birth_date', 'nationality'] as $field) {
            if (! empty($payload[$field])) {
                $client->{$field} = $payload[$field];
            }
        }

        if ($incomingName !== null) {
            $client->name = $incomingName;
        }

        if ($nameChanged) {
            $client->first_name = null;
            $client->middle_name = null;
            $client->first_surname = null;
            $client->second_surname = null;
        }
    }

    public function normalizeBirthDate(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance(\DateTimeImmutable::createFromInterface($value))->toDateString();
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['Y/m/d', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->toDateString();
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function findExisting(string $identification): ?Client
    {
        $keys = $this->classifier->lookupKeys($identification);
        if ($keys === []) {
            return null;
        }

        return Client::query()
            ->whereIn('identification', $keys)
            ->orderBy('id')
            ->first();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
