<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DesgravamenCabecera extends Model
{
    protected $table = 'desgravamen_cabecera';

    protected $casts = [
        'sum_capital' => 'decimal:2',
        'sum_valor_seguro' => 'decimal:2',
        'tasa_seguro' => 'decimal:4',
        'fecha_desembolso' => 'date',
        'fecha_vencimiento_final' => 'date',
    ];

    /** Scope por período (YYYY y MM) */
    public function scopeForPeriod(Builder $q, int $anio, string $mes): Builder
    {
        return $q->where('anio', $anio)->where('mes', $mes);
    }

    /** Totales del período (una sola consulta) */
    public static function totalsForPeriod(int $anio, string $mes): array
    {
        $row = static::query()
            ->forPeriod($anio, $mes)
            ->selectRaw('COALESCE(SUM(sum_capital),0) as capital, COALESCE(SUM(sum_valor_seguro),0) as valor_seguro')
            ->first();

        return [
            'capital' => (float) ($row->capital ?? 0),
            'valor_seguro' => (float) ($row->valor_seguro ?? 0),
        ];
    }
}
