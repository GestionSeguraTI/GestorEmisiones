<?php

namespace App\Services;

use App\Models\General\Agency;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AgencyStatsService
{
    public function forAgency(Agency $agency, User $user): array
    {
        $period = now()->startOfMonth();
        $monthStart = $period->toDateString();
        $today = now()->toDateString();
        $monthLabel = mb_convert_case(
            $period->locale('es')->translatedFormat('F Y'),
            MB_CASE_TITLE,
            'UTF-8'
        );

        $categoryExpression = "
            CASE
                WHEN LOWER(producto) LIKE '%exequia%' THEN 'ASISTENCIA EXEQUIAL'
                WHEN LOWER(producto) LIKE 'su%' THEN 'ASISTENCIAS'
                WHEN LOWER(producto) LIKE '%plan a%' THEN 'SEGUROS'
                ELSE 'Otros'
            END
        ";

        $categories = [
            'ASISTENCIAS' => [
                'products' => ['Bienestar Salud', 'Blindaje 360', 'Su Blindaje 360', 'SU Bienestar Salud'],
                'weight' => 63,
            ],
            'SEGUROS' => [
                'products' => ['Vida Protegida', 'Respaldo tranquilidad','SU Vida Protegida'],
                'weight' => 27,
            ],
            'ASISTENCIA EXEQUIAL' => [
                'products' => ['Exequial'],
                'weight' => 10,
            ],
        ];

        $complianceByCategory = DB::table('masivo_cotizador_seguro')
            ->selectRaw("{$categoryExpression} AS categoria")
            ->selectRaw('COUNT(*) AS total')
            ->whereRaw('DATE(FROM_UNIXTIME(fecha_venta)) >= ?', [$monthStart])
            ->whereRaw('DATE(FROM_UNIXTIME(fecha_venta)) < ?', [$today])
            ->where('agencia_codigo', (string) $agency->bank_code)
            ->where('origen', 'Hall Bancario')
            ->where('estado', 'Finalizado')
            ->groupByRaw($categoryExpression)
            ->pluck('total', 'categoria');

        $totalMeta = (float) DB::table('masivo_agencia_metas')
            ->where('cod_sucursal', (string) $agency->bank_code)
            ->where('anio', (int) $period->year)
            ->where('mes', (int) $period->month)
            ->value('meta');

        if (in_array((int) $user->proveedor_id, [2, 3], true)) {
            unset($categories['ASISTENCIA EXEQUIAL']);
        }

        $rows = collect($categories)
            ->map(function (array $config, string $category) use ($complianceByCategory, $totalMeta) {
                $weight = (float) $config['weight'];
                $meta = ($totalMeta * $weight) / 100;
                $compliance = (int) ($complianceByCategory[$category] ?? 0);
                $compliancePercent = $totalMeta > 0 ? ($compliance / $totalMeta) * 100 : 0;
                $placementPercent = $meta > 0 ? ($compliance / $meta) * 100 : 0;
                $bscWeight = ($placementPercent * $weight) / 1000;

                return [
                    'category' => $category,
                    'products' => $config['products'],
                    'meta' => round($meta, 2),
                    'compliance' => $compliance,
                    'product_weight' => $weight,
                    'compliance_percent' => round($compliancePercent, 2),
                    'placement_percent' => round($placementPercent, 2),
                    'bsc_weight' => round($bscWeight, 2),
                ];
            })
            ->values();

        $totalCompliance = $rows->sum('compliance');

        return [
            'agency_id' => $agency->id,
            'agency_code' => (string) $agency->bank_code,
            'agency_name' => $agency->name,
            'month_start' => $monthStart,
            'month_label' => $monthLabel,
            'rows' => $rows,
            'totals' => [
                'meta' => $totalMeta,
                'compliance' => $totalCompliance,
                'product_weight' => 100,
                'compliance_percent' => $totalMeta > 0
                    ? round(($totalCompliance / $totalMeta) * 100, 2)
                    : 0,
                'bsc_weight' => round($rows->sum('bsc_weight'), 2),
            ],
        ];
    }
}
