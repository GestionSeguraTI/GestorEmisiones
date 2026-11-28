<?php

namespace App\Services\Endosos;

class TandicorpCatalog
{
    /**
     * @param  array<string, string>|null  $ramos
     */
    public function __construct(private readonly ?array $ramos = null) {}

    public function ramo(?string $name): ?string
    {
        $normalized = $this->normalize($name);
        if ($normalized === null) {
            return null;
        }

        $map = $this->ramos ?? config('tandicorp.ramos', []);
        foreach ($map as $from => $to) {
            if ($this->normalize((string) $from) === $normalized) {
                $code = trim((string) $to);

                return $code !== '' ? $code : null;
            }
        }

        return null;
    }

    /**
     * Nombre visible del ramo que no tiene código confirmado.
     * Un ramo vacío no se reporta aquí: es un dato de la revisión.
     */
    public function homologationMessage(?string $name): ?string
    {
        $visible = trim((string) $name);
        if ($visible === '' || $this->ramo($visible) !== null) {
            return null;
        }

        return 'El ramo '.$visible.' no tiene un código de homologación confirmado para Odoo/Tandicorp. Solicite su configuración antes de enviar el contrato.';
    }

    private function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $value = strtr($value, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
            'á' => 'A', 'é' => 'E', 'í' => 'I', 'ó' => 'O', 'ú' => 'U',
            'Ü' => 'U', 'ü' => 'U', 'Ñ' => 'N', 'ñ' => 'N',
        ]);

        return mb_strtoupper(preg_replace('/\s+/', ' ', $value) ?? $value);
    }
}
