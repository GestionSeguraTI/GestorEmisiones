<?php

namespace App\Http\Controllers;

use App\Models\Marcacion;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\MarcacionesExport;
use App\Services\MarcacionService;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use DB;

class MarcacionesController extends Controller
{
    public function lista(Request $request) {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date'
        ]);

        // Obtener parámetros de filtro con valores por defecto
        $startDate = $request->input('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', now()->format('Y-m-d'));

        // Consulta base con filtros
        $marcaciones =  MarcacionService::obtenerConUsuarioYRegional($startDate, $endDate);
            
        $totalRegionales = $marcaciones
            ->whereNotNull('regional')
            ->map(fn($m) => ['regional' => (string) $m['regional']])
            ->unique('regional')
            ->count();

        return inertia('Marcaciones/Lista', [
            'marcaciones' => $marcaciones,
            'stats' => [
                'totalRegistros' => $marcaciones->count(),
                'diasUnicos' => $marcaciones->unique('fecha')->count(),
                'totalUsuarios' => $marcaciones->unique('name')->count(),
                'totalRegionales' => $totalRegionales,
            ],
            'filterOptions' => [
                'startDate' => $startDate,
                'endDate' => $endDate
            ]
        ]);
    }

    public function export(Request $request)
    {
        $from = $request->query('from');
        $to = $request->query('to');

                
        $mesActual = Carbon::now()->format('YM');
        $nombreArchivo = 'MARCACIONES_REGIONALES_' . strtoupper($mesActual) . '.xlsx';

        return Excel::download(new MarcacionesExport($from, $to), $nombreArchivo);
    }
}
