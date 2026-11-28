<?php

namespace App\Services\CrediVehiculos;

use App\Models\Client;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use RuntimeException;

class SiseClientPayloadMapper
{
    /**
     * @return array<string, int|string>
     */
    public function map(Client $client): array
    {
        $documentType = $client->identificationType?->unidos_id;

        if ($documentType === null) {
            throw new RuntimeException(
                "El cliente {$client->identification} no tiene un tipo de documento válido para SISE."
            );
        }

        $isLegalEntity = (int) $documentType === 5;

        $payload = [
            'i_cliIdentificacion'  => $this->text($client->identification, 20),
            'i_cliTipoDocumento'   => (int) $documentType,
            'i_ecivCodigoCore'     => $this->code($client->maritalStatus?->unidos_id),
            'i_cliTipoPersona'     => $isLegalEntity ? 2 : 1,
            'i_cliApellido1'       => $this->text($client->first_surname, 100),
            'i_cliApellido2'       => $this->text($client->second_surname, 15),
            'i_cliNombre1'         => $this->text($client->first_name, 15),
            'i_cliNombre2'         => $this->text($client->middle_name, 15),
            'i_cliNombreCompleto'  => $this->text($client->name, 30),
            'i_cliEmail'           => $this->text($client->email, 30),
            'i_paiCodigoCore'      => $this->code($client->residenceProvince?->country?->unidos_id),
            'i_proCodigoCore'      => $this->code($client->residenceProvince?->unidos_id),
            'i_ciuCodCore'         => $this->code($client->residenceCity?->unidos_id),
            'i_cliCelular'         => $this->text($client->phone, 15),
            'i_cliDireccion'       => $this->text($client->residence_address, 80),
            'i_paiCodigoOrigen'    => $this->code($client->birthCountry?->unidos_id),
            'i_cliFechaNacimiento' => $this->date($client->birth_date),
            'i_cliSexo'            => $this->text($client->gender?->unidos_id, 1),
            'i_cliTelefono'        => $this->text($client->residence_phone, 15),
            'i_cliLugarNacimiento' => $this->text($client->birthCity?->description, 40),
        ];

        if ($isLegalEntity) {
            $payload['i_cliRazonSocial'] = $this->text($client->name, 100);
        }

        return $payload;
    }

    private function text(mixed $value, int $length): string
    {
        if ($value === null) {
            return '';
        }

        return mb_substr((string) $value, 0, $length, 'UTF-8');
    }

    private function code(mixed $value): int|string
    {
        return $value === null || $value === '' ? '' : (int) $value;
    }

    private function date(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Ymd');
        }

        return CarbonImmutable::parse((string) $value)->format('Ymd');
    }
}
