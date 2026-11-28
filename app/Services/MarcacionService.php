<?php

namespace App\Services;

use App\Models\Marcacion;

class MarcacionService
{
    /**
     * Retorna las marcaciones con usuario y regional en un rango de fechas
     */
    public static function obtenerConUsuarioYRegional($desde, $hasta)
    { 
        $roleIds = auth()->user()->roles->pluck('id');
        $hidePromotersRoles = config('marcaciones.hide_promoters_role');

        return Marcacion::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->with('usuario.regional')
            ->when( $roleIds->intersect($hidePromotersRoles)->isNotEmpty(),
                fn ($q) => $q->whereRelation('usuario', 'is_promoter', 0)
            )
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'fecha' => $item->fecha,
                    'identificacion' => $item->usuario->identificacion,
                    'name' => $item->usuario->name,
                    'regional' => optional($item->usuario->regional)->nombre ?? 'Sin regional',
                    'ubicacion' => $item->latitudMarca . ', ' . $item->longitudMarca,
                    'hora_entrada1' => $item->hora_entrada1,
                ];
            });
    }
}
