<?php

// app/Http/Controllers/Concerns/ResolvesYearMonth.php

namespace App\Http\Controllers\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ResolvesYearMonth
{
    /**
     * Resuelve año/mes desde la query (?anio=YYYY&mes=MM) con fallback al mes actual.
     * Retorna: anio, mes, start, end, months (opciones), years (opciones).
     */
    protected function resolveYearMonth(Request $request, int $yearsBack = 5): array
    {
        $anio = (int) $request->integer('anio');
        $mes = $request->query('mes');
        $isValidMes = is_string($mes) && preg_match('/^(0?[1-9]|1[0-2])$/', $mes);

        if (! $anio || ! $isValidMes) {
            $now = CarbonImmutable::now();
            $anio = (int) $now->year;
            $mes = $now->format('m'); // "01".."12"
        } else {
            $mes = str_pad((string) $mes, 2, '0', STR_PAD_LEFT);
        }

        $start = CarbonImmutable::create($anio, (int) $mes, 1)->startOfMonth();
        $end = $start->endOfMonth();

        $months = [
            ['value' => '01', 'label' => 'Enero'],     ['value' => '02', 'label' => 'Febrero'],
            ['value' => '03', 'label' => 'Marzo'],     ['value' => '04', 'label' => 'Abril'],
            ['value' => '05', 'label' => 'Mayo'],      ['value' => '06', 'label' => 'Junio'],
            ['value' => '07', 'label' => 'Julio'],     ['value' => '08', 'label' => 'Agosto'],
            ['value' => '09', 'label' => 'Septiembre'], ['value' => '10', 'label' => 'Octubre'],
            ['value' => '11', 'label' => 'Noviembre'], ['value' => '12', 'label' => 'Diciembre'],
        ];

        $years = [];
        $y = (int) CarbonImmutable::now()->year;
        for ($i = 0; $i <= $yearsBack; $i++) {
            $years[] = $y - $i;
        }

        return compact('anio', 'mes', 'start', 'end', 'months', 'years');
    }
}
