<?php

namespace App\Services\Endosos;

class EndosoObjectNormalizer
{
    /**
     * Persiste solo columnas fijas. Ignora object_data, detalles y producto.
     *
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public function forPersistence(array $object): array
    {
        if (isset($object['va']) && ! isset($object['valor_asegurado'])) {
            $object['valor_asegurado'] = $object['va'];
        }

        unset($object['object_data'], $object['detalles'], $object['producto'], $object['va']);

        return $object;
    }
}
