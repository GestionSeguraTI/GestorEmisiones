<?php

namespace App\Services;

use App\Enums\PersonKind;
use App\Models\Client;
use App\Models\General\GenCity;
use App\Models\General\GenDocumentType;
use App\Models\General\GenPersonType;
use App\Services\Catalogs\GenCityCatalogService;
use App\Services\Catalogs\GenProvinceCatalogService;
use Carbon\Carbon;
use DateTimeInterface;

class ClientProfileService
{
    public function __construct(
        private readonly ClientDisplayNameService $displayNames,
        private readonly GenProvinceCatalogService $provinces,
        private readonly GenCityCatalogService $cities,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(array $data, ?Client $client = null): Client
    {
        $identification = trim((string) ($data['identification'] ?? $client?->identification ?? ''));
        $client ??= Client::query()->firstOrNew(['identification' => $identification]);

        if ($identification !== '') {
            $client->identification = $identification;
        }

        $kind = $this->resolveKind($data, $client);
        $client->person_type_id = $this->personTypeId($kind);
        $client->identification_type_id = $this->resolveIdentificationTypeId($data, $client);

        $this->fillContact($client, $data);

        if ($kind === PersonKind::Juridica) {
            $this->fillLegalEntity($client, $data);
        } else {
            $this->fillNaturalPerson($client, $data);
        }

        $this->fillResidence($client, $data);

        if (! $client->exists) {
            $client->status = true;
        }

        $client->save();

        return $client->refresh();
    }

    /**
     * Alta o actualización desde bloques ya separados: nombres y apellidos.
     * No reinterpreta el nombre concatenado del padrón.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertFromSeparatedNameBlocks(array $data): Client
    {
        $parts = $this->displayNames->splitSeparatedBlocks(
            isset($data['given_names']) ? (string) $data['given_names'] : null,
            isset($data['surnames']) ? (string) $data['surnames'] : null,
        );

        unset($data['given_names'], $data['surnames']);

        return $this->upsert([...$data, ...$parts]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertFromOpportunity(array $data, ?Client $client = null): Client
    {
        return $this->upsert($this->mapOpportunityPayload($data), $client);
    }

    public function serialize(Client $client): array
    {
        $client->loadMissing(['personType', 'identificationType']);
        $kind = $client->personKind();
        $hasSplitNames = $this->hasSplitNames($client);
        $suggestedSplit = null;

        if (! $hasSplitNames && $kind === PersonKind::Natural) {
            $suggestedSplit = $this->displayNames->splitLegacyName($client->name);
        }

        return [
            'id'                     => $client->id,
            'person_kind'            => $kind->value,
            'identification_type_id' => $client->identification_type_id,
            'identification'         => $client->identification,
            'name'                   => $this->displayNames->fullName($client),
            'legal_name'             => $kind === PersonKind::Juridica ? $client->name : null,
            'first_name'             => $client->first_name ?: ($suggestedSplit['first_name'] ?? null),
            'middle_name'            => $client->middle_name ?: ($suggestedSplit['middle_name'] ?? null),
            'first_surname'          => $client->first_surname ?: ($suggestedSplit['first_surname'] ?? null),
            'second_surname'         => $client->second_surname ?: ($suggestedSplit['second_surname'] ?? null),
            'email'                  => $client->email,
            'phone'                  => $client->phone,
            'identification_type'    => match ((int) ($client->identificationType?->unidos_id ?? 0)) {
                2       => 'pasaporte',
                5       => 'ruc',
                default => 'cedula',
            },
            'birth_date'            => $this->dateInputValue($client->birth_date),
            'birth_city_id'         => $client->birth_city_id,
            'residence_province_id' => $client->residence_province_id,
            'residence_city_id'     => $client->residence_city_id,
            'has_split_names'       => $hasSplitNames,
            'name_split_suggested'  => $suggestedSplit !== null,
        ];
    }

    /**
     * @return array{provinces: \Illuminate\Support\Collection, cities: \Illuminate\Support\Collection}
     */
    public function locationCatalogs(): array
    {
        return [
            'provinces' => $this->provinces->options(),
            'cities'    => $this->cities->options(),
        ];
    }

    public function displayName(Client $client): string
    {
        return $this->displayNames->fullName($client);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function mapOpportunityPayload(array $data): array
    {
        return [
            'person_kind'           => $data['client_person_kind'] ?? PersonKind::Natural->value,
            'identification'        => $data['client_identification'] ?? null,
            'identification_type'   => $data['client_identification_type'] ?? null,
            'name'                  => $data['client_name'] ?? null,
            'first_name'            => $data['client_first_name'] ?? null,
            'middle_name'           => $data['client_middle_name'] ?? null,
            'first_surname'         => $data['client_first_surname'] ?? null,
            'second_surname'        => $data['client_second_surname'] ?? null,
            'email'                 => $data['client_email'] ?? null,
            'phone'                 => $data['client_phone'] ?? null,
            'birth_date'            => $data['client_birth_date'] ?? null,
            'birth_city_id'         => $data['client_birth_city_id'] ?? null,
            'residence_province_id' => $data['client_residence_province_id'] ?? null,
            'residence_city_id'     => $data['client_residence_city_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveKind(array $data, Client $client): PersonKind
    {
        $raw = $data['person_kind'] ?? null;

        if (is_string($raw) && $raw !== '') {
            return PersonKind::from($raw);
        }

        return $client->exists ? $client->personKind() : PersonKind::Natural;
    }

    private function personTypeId(PersonKind $kind): ?int
    {
        return $kind === PersonKind::Juridica
            ? GenPersonType::juridicaId()
            : GenPersonType::naturalId();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveIdentificationTypeId(array $data, Client $client): ?int
    {
        if (! empty($data['identification_type_id'])) {
            return (int) $data['identification_type_id'];
        }

        $slug = $data['identification_type'] ?? null;
        $unidosId = match ($slug) {
            'cedula'    => 1,
            'pasaporte' => 2,
            'ruc'       => 5,
            default     => null,
        };

        if ($unidosId === null) {
            return $client->identification_type_id;
        }

        return GenDocumentType::query()->where('unidos_id', $unidosId)->value('id')
            ?? $client->identification_type_id;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillContact(Client $client, array $data): void
    {
        if (array_key_exists('email', $data)) {
            $client->email = $this->nullableString($data['email']);
        }

        if (array_key_exists('phone', $data)) {
            $client->phone = $this->nullableString($data['phone']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillLegalEntity(Client $client, array $data): void
    {
        $legalName = $this->nullableString($data['name'] ?? $data['legal_name'] ?? null);

        if ($legalName !== null) {
            $client->name = $legalName;
        }

        $client->birth_date = null;
        $client->birth_city_id = null;
        $client->birth_province_id = null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillNaturalPerson(Client $client, array $data): void
    {
        foreach (['first_name', 'middle_name', 'first_surname', 'second_surname'] as $field) {
            if (array_key_exists($field, $data)) {
                $client->{$field} = $this->nullableString($data[$field]);
            }
        }

        $composed = $this->displayNames->composedFromParts(
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        );

        if ($composed !== '') {
            $client->name = $composed;
        } elseif (! $client->exists) {
            $client->name = $this->nullableString($data['name'] ?? null);
        }

        if (array_key_exists('birth_date', $data)) {
            $client->birth_date = $this->nullableString($data['birth_date']);
        }

        if (array_key_exists('birth_city_id', $data)) {
            $cityId = $this->nullableId($data['birth_city_id']);
            $client->birth_city_id = $cityId;
            $client->birth_province_id = $cityId
                ? GenCity::query()->whereKey($cityId)->value('province_id')
                : null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillResidence(Client $client, array $data): void
    {
        if (array_key_exists('residence_province_id', $data)) {
            $client->residence_province_id = $this->nullableId($data['residence_province_id']);
        }

        if (array_key_exists('residence_city_id', $data)) {
            $client->residence_city_id = $this->nullableId($data['residence_city_id']);
        }

        if ($client->residence_city_id && ! $client->residence_province_id) {
            $client->residence_province_id = GenCity::query()
                ->whereKey($client->residence_city_id)
                ->value('province_id');
        }
    }

    private function hasSplitNames(Client $client): bool
    {
        return $this->displayNames->composedFromParts(
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        ) !== '';
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function dateInputValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $matches)) {
            return $matches[1];
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
