<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesYearMonth;
use App\Http\Requests\NcCompaniaUploadRequest;
use App\Http\Requests\NcGestionSeguraUploadRequest;
use App\Imports\NcCompaniaImport;
use App\Imports\NcGestionSeguraImport;
use App\Models\NcCompania;
use App\Models\NcGestionSegura;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class NcController extends Controller
{
    use ResolvesYearMonth;

    public function index(Request $request)
    {
        $month_years = $this->resolveYearMonth($request);

        // ====== Período actual ======
        $query_base_gs = NcGestionSegura::query()
            ->whereBetween('fecha_req_ba_gs', [$month_years['start'], $month_years['end']]);
        $gs = $query_base_gs->get();

        $compania = NcCompania::query()
            ->whereBetween('fecha_emision', [$month_years['start'], $month_years['end']])
            ->get();

        // Totales de registros
        $totalGs = $gs->count();
        $totalCompania = $compania->count();

        // Tickets únicos (para cruces)
        $ticketsGs = $gs->pluck('ticket')->filter()->unique();
        $ticketsCompania = $compania->pluck('ticket')->filter()->unique();

        // Intersección de tickets y diferencias
        $intersectTickets = $ticketsGs->intersect($ticketsCompania);
        $onlyCompaniaTickets = $ticketsCompania->diff($ticketsGs);
        $onlyGsTickets = $ticketsGs->diff($ticketsCompania);

        $match_data = (clone $query_base_gs)
            ->whereIn('ticket', $intersectTickets)
            ->get();

        $match_rate = $match_data->sum('valor_liquidacion');
        // Sumas de valores ($) — actuales
        $sumGsAll = $gs->sum('valor_liquidacion'); // GS total $
        $sumCompaniaAll = $compania->sum('total_nc');    // Compañía total $
        $sumIntersectGs = $gs->whereIn('ticket', $intersectTickets)->sum('valor_liquidacion');
        $sumIntersectCia = $compania->whereIn('ticket', $intersectTickets)->sum('total_nc');
        $sumOnlyGs = $gs->whereIn('ticket', $onlyGsTickets)->sum('valor_liquidacion');
        $sumOnlyCia = $compania->whereIn('ticket', $onlyCompaniaTickets)->sum('total_nc');

        // ====== Período anterior (para % variación) ======
        $prevStart = $month_years['start']->subMonth()->startOfMonth();
        $prevEnd = $prevStart->endOfMonth();

        $gsPrev = NcGestionSegura::query()
            ->whereBetween('fecha_req_ba_gs', [$prevStart, $prevEnd])
            ->get();

        $companiaPrev = NcCompania::query()
            ->whereBetween('fecha_emision', [$prevStart, $prevEnd])
            ->get();

        $totalGsPrev = $gsPrev->count();
        $totalCompaniaPrev = $companiaPrev->count();

        $ticketsGsPrev = $gsPrev->pluck('ticket')->filter()->unique();
        $ticketsCompaniaPrev = $companiaPrev->pluck('ticket')->filter()->unique();
        $intersectPrev = $ticketsGsPrev->intersect($ticketsCompaniaPrev);

        $sumGsAllPrev = $gsPrev->sum('valor_liquidacion');
        $sumCompaniaAllPrev = $companiaPrev->sum('total_nc');

        // ====== Utilidades ======
        $pct = function ($curr, $prev) {
            if ($prev == 0) {
                return $curr > 0 ? 100.0 : 0.0;
            }

            return (($curr - $prev) / $prev) * 100.0;
        };

        $safePct = fn ($x) => round($x, 1);

        // KPI variaciones (%)
        $deltaTotalGsPct = $safePct($pct($totalGs, $totalGsPrev));
        $deltaTotalCompaniaPct = $safePct($pct($totalCompania, $totalCompaniaPrev));
        $deltaIntersectTicketsPct = $safePct($pct($intersectTickets->count(), $intersectPrev->count()));
        $deltaSumGsPct = $safePct($pct($sumGsAll, $sumGsAllPrev));
        $deltaSumCompaniaPct = $safePct($pct($sumCompaniaAll, $sumCompaniaAllPrev));

        // Tasas de coincidencia (sobre tickets únicos)
        $matchRateGs = $ticketsGs->count() ? round(($intersectTickets->count() / $ticketsGs->count()) * 100, 1) : 0.0;
        $matchRateCompania = $ticketsCompania->count() ? round(($intersectTickets->count() / $ticketsCompania->count()) * 100, 1) : 0.0;

        return Inertia::render('Desgravamen/NcIndex', [
            // ====== ya existentes (NO se eliminan) ======
            'filters' => ['anio' => $month_years['anio'], 'mes' => $month_years['mes']],
            'months' => $month_years['months'],
            'years' => $month_years['years'],

            'totalGs' => $totalGs,
            'totalCompania' => $totalCompania,

            'cross' => [
                'count' => $intersectTickets->count(),
                'gs_to_compania' => $intersectTickets->count(), // simétrico
                'compania_to_gs' => $intersectTickets->count(), // simétrico
                'sumIntersectGs' => $sumIntersectGs,
                'sumIntersectCia' => $sumIntersectCia,
            ],

            'onlyCompania' => $compania->whereIn('ticket', $onlyCompaniaTickets)->values(),
            'onlyGs' => $gs->whereIn('ticket', $onlyGsTickets)->values(),

            'flash' => session('flash'),

            // ====== NUEVO: datos para el tablero ======
            'resume' => [
                // Totales actuales en $ y # (para tarjetas)
                'totals' => [
                    'gs' => $totalGs,
                    'compania' => $totalCompania,
                    'sum_gs' => $sumGsAll,
                    'sum_cia' => $sumCompaniaAll,
                    'match_rate' => $match_rate,
                    'match_data' => $match_data,
                ],
                // Diferencias entre fuentes
                'only' => [
                    'gs' => [
                        'tickets' => $onlyGsTickets->count(),
                        'sum' => $sumOnlyGs,
                    ],
                    'compania' => [
                        'tickets' => $onlyCompaniaTickets->count(),
                        'sum' => $sumOnlyCia,
                    ],
                ],
                // Cruces
                'intersect' => [
                    'tickets' => $intersectTickets->count(),
                    'sum' => [
                        'gs' => $sumIntersectGs,
                        'cia' => $sumIntersectCia,
                    ],
                    'match_rate' => [
                        'gs' => $matchRateGs,        // % tickets GS que aparecen en Cía
                        'compania' => $matchRateCompania,  // % tickets Cía que aparecen en GS
                    ],
                ],
                // Variaciones vs mes anterior (para chips de %)
                'delta' => [
                    'gs' => [
                        'count_pct' => $deltaTotalGsPct,
                        'sum_pct' => $deltaSumGsPct,
                    ],
                    'compania' => [
                        'count_pct' => $deltaTotalCompaniaPct,
                        'sum_pct' => $deltaSumCompaniaPct,
                    ],
                    'intersect' => [
                        'tickets_pct' => $deltaIntersectTicketsPct,
                    ],
                ],
                // Referencias del periodo anterior (por si quieres tooltips)
                'prev' => [
                    'period' => [
                        'from' => $prevStart->toDateString(),
                        'to' => $prevEnd->toDateString(),
                    ],
                    'totals' => [
                        'gs' => $totalGsPrev,
                        'compania' => $totalCompaniaPrev,
                        'sum_gs' => $sumGsAllPrev,
                        'sum_cia' => $sumCompaniaAllPrev,
                    ],
                    'intersect' => [
                        'tickets' => $intersectPrev->count(), ],
                ],
            ],
        ]);
    }

    public function uploadCompania(NcCompaniaUploadRequest $request)
    {
        $file = $request->file('file');
        Excel::import(new NcCompaniaImport, $file);

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'NC Compañía cargado correctamente: '.$file->getClientOriginalName(),
        ]);
    }

    public function uploadGestionSegura(NcGestionSeguraUploadRequest $request)
    {
        $file = $request->file('file');
        Excel::import(new NcGestionSeguraImport, $file);

        return back()->with('flash', [
            'type' => 'success',
            'message' => 'NC GestiónSegura cargado correctamente: '.$file->getClientOriginalName(),
        ]);
    }

    // Optional: simple CSV templates
    public function template(string $type)
    {
        $headers = match ($type) {
            'compania' => [
                'Póliza', 'endoso', 'factura', 'ticket', 'contratante', 'asegurado', 'Fecha Emision',
                'Vigencia Desde', 'Vigencia Hasta', 'prima', 'TOTAL_NC', 'pje IVA', 'suma_aseg',
                'imp_comis_me', 'tipo_endoso', 'tipo_endoso 2', 'motivo_endoso', 'provincia',
                'ciudad', 'direccion', 'mail', 'si-no_vinculado', 'Nro_Aseg_CiRuc',
            ],
            'gestionsegura' => [
                'SUCURSAL', 'TICKET', 'CEDULA', 'NOMBRE CLIENTE', 'EJECUTIVO DEL BANCO SOLICITANTE',
                'N° OPERACIÓN', 'FECHA REQUERIMIENTO. B.A - G.S', 'FECHA. REQUERIMIENTO G.S - CARTERA B.A',
                'VALOR DE LIQUIDACION', 'STATUS', 'FECHA DE ENTREGA O NEGATIVA A EJECUTIVO DEL BANCO o ULTIMO REQUERIMIENTO A ASEGURADORA',
                'OBSERVACIONES G.S',
            ],
        };

        $filename = "template_{$type}.csv";
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, $headers);
        rewind($stream);

        return response(stream_get_contents($stream), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}",
        ]);
    }
}
