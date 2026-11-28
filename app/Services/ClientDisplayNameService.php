<?php

namespace App\Services;

use App\Models\Client;

class ClientDisplayNameService
{
    public function names(Client $client): string
    {
        return $this->join([
            $client->first_name,
            $client->middle_name,
        ]);
    }

    public function surnames(Client $client): string
    {
        return $this->join([
            $client->first_surname,
            $client->second_surname,
        ]);
    }

    public function fullName(Client $client): string
    {
        $fullName = $this->composedFromParts(
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        );

        return $fullName !== '' ? $fullName : trim((string) $client->name);
    }

    public function composedFromParts(
        ?string $firstName,
        ?string $middleName,
        ?string $firstSurname,
        ?string $secondSurname,
    ): string {
        return $this->join([
            $firstSurname,
            $secondSurname,
            $firstName,
            $middleName,
        ]);
    }

    /**
     * Parte el `name` histórico (padrón: apellidos + nombres), llena los 4 campos
     * y deja `name` en ese mismo orden. No parte empresas detectadas por razón social.
     *
     * Si los 4 campos ya existen, solo reescribe `name` con apellidos primero.
     * Las personas jurídicas las filtra el comando que recorre la tabla.
     */
    public function hydrateFromLegacyName(Client $client): bool
    {
        $hadParts = $this->composedFromParts(
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        ) !== '';

        if ($hadParts) {
            if (! filled($client->first_surname) && ! filled($client->second_surname)) {
                return false;
            }

            $composed = $this->composedFromParts(
                $client->first_name,
                $client->middle_name,
                $client->first_surname,
                $client->second_surname,
            );

            if ($composed === '' || $composed === trim((string) $client->name)) {
                return false;
            }

            $client->name = $composed;

            return true;
        }

        $split = $this->splitLegacyName($client->name);

        if ($split === null) {
            return false;
        }

        $client->first_name = $split['first_name'];
        $client->middle_name = $split['middle_name'];
        $client->first_surname = $split['first_surname'];
        $client->second_surname = $split['second_surname'];

        $composed = $this->composedFromParts(
            $client->first_name,
            $client->middle_name,
            $client->first_surname,
            $client->second_surname,
        );

        if ($composed === '') {
            return false;
        }

        if ($composed !== trim((string) $client->name)) {
            $client->name = $composed;
        }

        return true;
    }

    /**
     * Parte apellidos y nombres cuando el Excel los trae en columnas distintas.
     *
     * @return array{first_name: ?string, middle_name: ?string, first_surname: ?string, second_surname: ?string}|null
     */
    public function splitFromSurnameAndGivenName(?string $surnames, ?string $givenNames): ?array
    {
        $surnames = trim((string) $surnames);
        $givenNames = trim((string) $givenNames);

        if ($surnames === '' && $givenNames === '') {
            return null;
        }

        $surnameParts = $this->mergeNameParticles(
            preg_split('/\s+/u', $surnames, -1, PREG_SPLIT_NO_EMPTY) ?: []
        );
        $nameParts = $this->mergeNameParticles(
            preg_split('/\s+/u', $givenNames, -1, PREG_SPLIT_NO_EMPTY) ?: []
        );

        return [
            'first_name' => $nameParts[0] ?? null,
            'middle_name' => count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 1)) : null,
            'first_surname' => $surnameParts[0] ?? null,
            'second_surname' => count($surnameParts) > 1 ? implode(' ', array_slice($surnameParts, 1)) : null,
        ];
    }

    /**
     * Interpreta el nombre histórico del padrón ecuatoriano (apellidos + nombres).
     *
     * @return array{first_name: ?string, middle_name: ?string, first_surname: ?string, second_surname: ?string}|null
     */
    public function splitLegacyName(?string $fullName): ?array
    {
        $fullName = trim((string) $fullName);

        if ($fullName === '' || $this->looksLikeCompanyName($fullName)) {
            return null;
        }

        $parts = $this->mergeNameParticles(
            preg_split('/\s+/u', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: []
        );

        $count = count($parts);

        if ($count === 0) {
            return null;
        }

        return match (true) {
            $count === 1 => [
                'first_name' => $parts[0],
                'middle_name' => null,
                'first_surname' => null,
                'second_surname' => null,
            ],
            $count === 2 => [
                'first_name' => $parts[1],
                'middle_name' => null,
                'first_surname' => $parts[0],
                'second_surname' => null,
            ],
            $count === 3 => [
                'first_name' => $parts[2],
                'middle_name' => null,
                'first_surname' => $parts[0],
                'second_surname' => $parts[1],
            ],
            default => [
                'first_name' => $parts[2],
                'middle_name' => implode(' ', array_slice($parts, 3)),
                'first_surname' => $parts[0],
                'second_surname' => $parts[1],
            ],
        };
    }

    /**
     * Parte un bloque que ya es solo nombres o solo apellidos.
     *
     * El primer token queda en el campo principal. El resto se conserva
     * junto en el campo secundario para no descartar un tercer nombre o apellido.
     * Las partículas (DE, DEL, LA, SAN…) se mantienen unidas al token siguiente.
     *
     * @return array{primary: ?string, secondary: ?string}
     */
    public function splitNameBlock(?string $block): array
    {
        $block = trim((string) $block);

        if ($block === '') {
            return ['primary' => null, 'secondary' => null];
        }

        $parts = $this->mergeNameParticles(
            preg_split('/\s+/u', $block, -1, PREG_SPLIT_NO_EMPTY) ?: []
        );

        if ($parts === []) {
            return ['primary' => null, 'secondary' => null];
        }

        return [
            'primary' => $parts[0],
            'secondary' => count($parts) > 1
                ? implode(' ', array_slice($parts, 1))
                : null,
        ];
    }

    /**
     * Arma los cuatro campos de `clients` desde los bloques separados del formulario.
     * Omite las claves vacías para no borrar un perfil que ya estaba estructurado.
     *
     * @return array<string, string>
     */
    public function splitSeparatedBlocks(?string $givenNames, ?string $surnames): array
    {
        $names = $this->splitNameBlock($givenNames);
        $surnames = $this->splitNameBlock($surnames);
        $parts = [];

        if ($names['primary'] !== null) {
            $parts['first_name'] = $names['primary'];
        }

        if ($names['secondary'] !== null) {
            $parts['middle_name'] = $names['secondary'];
        }

        if ($surnames['primary'] !== null) {
            $parts['first_surname'] = $surnames['primary'];
        }

        if ($surnames['secondary'] !== null) {
            $parts['second_surname'] = $surnames['secondary'];
        }

        return $parts;
    }

    private function looksLikeCompanyName(string $name): bool
    {
        return (bool) preg_match(
            '/\b(S\.?\s*A\.?|C\.?\s*A\.?|S\.?\s*A\.?\s*S\.?|LTDA|C[IÍ]A|COMPA[NÑ][IÍ]A)\b/iu',
            $name
        );
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function mergeNameParticles(array $tokens): array
    {
        $particles = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'SAN', 'SANTA', 'VAN', 'DA', 'DOS', 'MC', 'MAC'];
        $merged = [];
        $total = count($tokens);
        $index = 0;

        while ($index < $total) {
            $current = mb_strtoupper($tokens[$index]);
            $next = isset($tokens[$index + 1]) ? mb_strtoupper($tokens[$index + 1]) : null;
            $afterNext = isset($tokens[$index + 2]) ? mb_strtoupper($tokens[$index + 2]) : null;

            if ($current === 'DE' && in_array($next, ['LA', 'LAS', 'LOS'], true) && $afterNext !== null) {
                $merged[] = trim($tokens[$index].' '.$tokens[$index + 1].' '.$tokens[$index + 2]);
                $index += 3;
                continue;
            }

            if (in_array($current, $particles, true) && $next !== null && ! in_array($next, $particles, true)) {
                $merged[] = trim($tokens[$index].' '.$tokens[$index + 1]);
                $index += 2;
                continue;
            }

            $merged[] = $tokens[$index];
            $index++;
        }

        return $merged;
    }

    private function join(array $parts): string
    {
        return collect($parts)
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(' ');
    }
}
