<?php

namespace App\Services;

use App\Models\Client;
use App\Models\General\GenDocumentType;
use App\Models\General\GenPersonType;
use RuntimeException;

class ClientIdentificationClassifier
{
    /**
     * @var array{documents: array{cedula: int, ruc: int, pasaporte: int}, persons: array{natural: int, juridica: int}}|null
     */
    private ?array $catalog = null;

    /**
     * Infere tipo de documento y tipo de persona a partir de `identification`.
     *
     * @return array{identification_type: 'cedula'|'ruc'|'pasaporte', person_kind: 'natural'|'juridica'|null}|null
     */
    public function classify(?string $identification): ?array
    {
        $value = strtoupper(preg_replace('/\s+/u', '', trim((string) $identification)) ?? '');

        if ($value === '') {
            return null;
        }

        if ($this->isPassport($value)) {
            return [
                'identification_type' => 'pasaporte',
                'person_kind' => 'natural',
            ];
        }

        if (preg_match('/^[0-9]{10}$/', $value)) {
            return [
                'identification_type' => 'cedula',
                'person_kind' => 'natural',
            ];
        }

        if (preg_match('/^[0-9]{13}$/', $value) && str_ends_with($value, '001')) {
            $thirdDigit = (int) $value[2];

            $personKind = match (true) {
                $thirdDigit <= 5 => 'natural',
                in_array($thirdDigit, [6, 9], true) => 'juridica',
                default => null,
            };

            return [
                'identification_type' => 'ruc',
                'person_kind' => $personKind,
            ];
        }

        return null;
    }

    public function normalize(?string $identification): string
    {
        return strtoupper(preg_replace('/\s+/u', '', trim((string) $identification)) ?? '');
    }

    /**
     * Cédula y RUC personal (cédula + 001) apuntan a la misma persona.
     *
     * @return array<int, string>
     */
    public function lookupKeys(?string $identification): array
    {
        $id = $this->normalize($identification);
        if ($id === '') {
            return [];
        }

        $keys = [$id];

        if (preg_match('/^[0-9]{10}$/', $id)) {
            $keys[] = $id.'001';
        }

        if (preg_match('/^[0-9]{13}$/', $id) && str_ends_with($id, '001')) {
            $keys[] = substr($id, 0, 10);
        }

        return array_values(array_unique($keys));
    }

    public function canonicalKey(?string $identification): string
    {
        $id = $this->normalize($identification);
        $classified = $this->classify($id);

        if (
            $classified
            && $classified['identification_type'] === 'ruc'
            && $classified['person_kind'] === 'natural'
            && strlen($id) === 13
        ) {
            return substr($id, 0, 10);
        }

        return $id;
    }

    /**
     * @param  array{documents: array{cedula: int, ruc: int, pasaporte: int}, persons: array{natural: int, juridica: int}}  $catalog
     */
    public function useCatalog(array $catalog): static
    {
        $this->catalog = $catalog;

        return $this;
    }

    /**
     * @return array{documents: array{cedula: int, ruc: int, pasaporte: int}, persons: array{natural: int, juridica: int}}
     */
    public function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $cedula = GenDocumentType::query()->where('unidos_id', 1)->value('id');
        $pasaporte = GenDocumentType::query()->where('unidos_id', 2)->value('id');
        $ruc = GenDocumentType::query()->where('unidos_id', 5)->value('id');
        $natural = GenPersonType::naturalId();
        $juridica = GenPersonType::juridicaId();

        if (! $cedula || ! $pasaporte || ! $ruc || ! $natural || ! $juridica) {
            throw new RuntimeException('Faltan catálogos gen_document_types o gen_person_types.');
        }

        return $this->catalog = [
            'documents' => [
                'cedula' => (int) $cedula,
                'pasaporte' => (int) $pasaporte,
                'ruc' => (int) $ruc,
            ],
            'persons' => [
                'natural' => (int) $natural,
                'juridica' => (int) $juridica,
            ],
        ];
    }

    public function applyTo(Client $client): bool
    {
        $classified = $this->classify($client->identification);

        if ($classified === null) {
            return false;
        }

        $catalog = $this->catalog();
        $changed = false;

        if ($client->identification_type_id === null) {
            $client->identification_type_id = $catalog['documents'][$classified['identification_type']];
            $changed = true;
        }

        if ($client->person_type_id === null && $classified['person_kind'] !== null) {
            $client->person_type_id = $catalog['persons'][$classified['person_kind']];
            $changed = true;
        }

        return $changed;
    }

    public function personTypeId(string $kind): ?int
    {
        return $this->catalog()['persons'][$kind] ?? null;
    }

    private function isPassport(string $value): bool
    {
        return (bool) preg_match('/^(?=.*[A-Z])(?=.*[0-9])[A-Z0-9]{5,20}$/', $value);
    }
}
