<?php

namespace App\Http\Controllers;

use App\Models\DesembolsoGeneral;
use App\Models\DesgravamenCabecera;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class DesgravamenController extends Controller
{
    public function index(Request $request)
    {

        $anio = $request->integer('anio');
        $mes = $request->query('mes');

        $isValidMes = is_string($mes) && preg_match('/^(0?[1-9]|1[0-2])$/', $mes);

        if (! $anio || ! $isValidMes) {
            $prev = now()->subMonth();               // mes anterior respecto de hoy
            $anio = (int) $prev->year;
            $mes = $prev->format('m');             // "01".."12"
        } else {
            // normaliza mes a 2 dígitos
            $mes = str_pad((string) $mes, 2, '0', STR_PAD_LEFT);
        }

        // 2) Totales vía Modelo (buenas prácticas, sin DB::)
        $totals = DesgravamenCabecera::totalsForPeriod($anio, $mes);

        // 3) Enviar filtros y totales al front
        return inertia('Desgravamen/Index', [
            'filters' => ['anio' => $anio, 'mes' => $mes],
            'totals' => $totals,
        ]);
    }

    public function list(Request $request)
    {
        $anio = (int) $request->get('anio');
        $mes = $request->get('mes');

        // Rango de fechas para el mes (mejor para índice en fecha_vencimiento)
        $from = Carbon::createFromDate($anio, (int) $mes, 1)->startOfMonth();

        $base = DesembolsoGeneral::query()
            ->where('anio_vencimiento', $anio)
            ->where('mes_vencimiento', $mes);

        $totales = (clone $base)->selectRaw('
            COUNT(*)                         AS registros,
            COALESCE(SUM(capital),0)         AS capital,
            COALESCE(SUM(valor_seguro),0)    AS valor_seguro,
            COALESCE(SUM(desembolso),0)      AS desembolso,
            COALESCE(SUM(total_cuota),0)     AS total_cuota
        ')->first();

        // Top por sucursal (cumple ONLY_FULL_GROUP_BY)
        $topSucursal = (clone $base)->selectRaw("
            COALESCE(nombre_sucursal,'(Sin nombre)') AS nombre_sucursal,
            COUNT(*)                                  AS registros,
            COALESCE(SUM(capital),0)                  AS capital,
            COALESCE(SUM(valor_seguro),0)             AS prima
        ")
            ->groupBy('nombre_sucursal')
            ->orderByDesc('prima')
            ->limit(15)
            ->get();

        $seriePrimaAnual = DesembolsoGeneral::selectRaw('anio AS anio, COALESCE(SUM(valor_seguro),0) AS prima')
            ->where('anio_vencimiento', $anio)
            ->where('mes_vencimiento', $mes)
            ->groupBy('anio')
            ->orderBy('anio')
            ->get();

        return inertia('Desgravamen/List', [
            'filters' => ['anio' => $anio, 'mes' => $mes],
            'totals' => [
                'count' => (int) ($totales->registros ?? 0),
                'capital' => (float) ($totales->capital ?? 0),
                'valor_seguro' => (float) ($totales->valor_seguro ?? 0),
                'desembolso' => (float) ($totales->desembolso ?? 0),
                'total_cuota' => (float) ($totales->total_cuota ?? 0),
            ],
            'topSucursal' => $topSucursal,
            'seriePrima' => $seriePrimaAnual->toArray(),
        ]);

    }

    public function show(DesgravamenCabecera $desgravamen)
    {
        //dd('hola');
    }

    public function import(Request $request)
    {
        // --- Aumentar límites (seguro) ---
        @set_time_limit(0);                         // sin límite
        @ini_set('max_execution_time', '0');        // override si aplica
        @ini_set('memory_limit', '512M');           // ajusta si necesitas más

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        // Derivar anio/mes/sistema/tipo desde el nombre del archivo
        $uploaded = $request->file('file');
        $origName = $uploaded->getClientOriginalName();
        $base = pathinfo($origName, PATHINFO_FILENAME);

        $lower = Str::lower($base);
        $sistema = Str::contains($lower, 'gaf') ? 'GAF' : 'FITBANK';
        $tipo = Str::contains($lower, 'vida') ? 'MÁS VIDA' : 'REGULARES';

        $relDir = "desgravamen/{$sistema}";
        $safe = Str::of($base)->squish()->limit(120, '')->slug('-');
        $stored = $uploaded->storeAs($relDir, $safe.'.xlsx', 'local');
        $absPath = storage_path('app/'.$stored);

        // ---- LECTURA CHUNKED ----
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);

        // Filtro por filas
        $chunkSize = 1000; // filas por chunk
        $startRow = 1;    // empezamos desde 1 (encabezado)
        $headerMap = null; // se llenará con el primer chunk
        $totalRows = 0;
        $inserted = 0;

        // Para conocer el total, cargamos solo metadata (barato)
        $tmp = $reader->load($absPath);
        $sheet0 = $tmp->getSheet(0);
        $highestRow = $sheet0->getHighestRow();
        $tmp->disconnectWorksheets();
        unset($tmp, $sheet0);

        // Implementación del filtro
        $filter = new class implements IReadFilter
        {
            private int $start = 1;

            private int $end = 1;

            public function setRows(int $startRow, int $chunkSize): void
            {
                $this->start = $startRow;
                $this->end = $startRow + $chunkSize - 1;
            }

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $row >= $this->start && $row <= $this->end;
            }
        };

        $batch = [];
        $batchSize = 500; // filas por insert masivo

        for ($startRow = 1; $startRow <= $highestRow; $startRow += $chunkSize) {
            $filter->setRows($startRow, $chunkSize);
            $reader->setReadFilter($filter);

            $spreadsheet = $reader->load($absPath);
            $sheet = $spreadsheet->getSheet(0);
            $rows = $sheet->toArray(null, true, true, true); // mantiene formato textual

            // Primera pasada: construir header map
            if ($startRow === 1) {
                if (empty($rows)) {
                    break;
                }
                $headerRow = array_shift($rows); // quita encabezado
                $headers = array_values($headerRow);
                $headerMap = $this->buildHeaderMap($headers);
            } else {
                // En chunks siguientes, si por alguna razón volvió a traer encabezado, lo removemos
                if (! empty($rows)) {
                    $maybeHeader = array_values($rows[0] ?? []);
                    if ($headerMap && $this->looksLikeHeader($maybeHeader, $headerMap)) {
                        array_shift($rows);
                    }
                }
            }

            foreach ($rows as $row) {
                $vals = array_values($row);
                $rec = [];
                foreach ($headerMap as $i => $key) {
                    $rec[$key] = $vals[$i] ?? null;
                }

                // descarta filas vacías
                if (empty($rec['identificacion']) && empty($rec['cuenta']) && empty($rec['nombre_cliente'])) {
                    continue;
                }

                $totalRows++;

                $nombre_archivo = $rec['nombre'];
                $parts = explode('_', $nombre_archivo);

                $anio = isset($parts[0]) && preg_match('/^\d{4}$/', trim($parts[0])) ? (int) trim($parts[0]) : null;
                $mes = isset($parts[1]) && preg_match('/^\d{1,2}$/', trim($parts[1])) ? str_pad(trim($parts[1]), 2, '0', STR_PAD_LEFT) : null;

                $batch[] = [
                    'anio' => $anio,
                    'mes' => $mes,
                    'tipo' => $tipo,
                    'sistema' => $sistema,
                    'file_path' => $stored,

                    'nombre' => $rec['nombre'] ?: $base,
                    'sucursal' => $this->s($rec['sucursal'] ?? null),
                    'nombre_sucursal' => $this->s($rec['nombre_sucursal'] ?? null),
                    'oficina' => $this->s($rec['oficina'] ?? null),
                    'nombre_oficina' => $this->s($rec['nombre_oficina'] ?? null),
                    'identificacion' => $this->s($rec['identificacion'] ?? null),
                    'nombre_cliente' => $this->s($rec['nombre_cliente'] ?? null),
                    'cuenta' => $this->s($rec['cuenta'] ?? null),
                    'grupo_producto' => $this->s($rec['grupo_producto'] ?? null),
                    'producto' => $this->s($rec['producto'] ?? null),

                    'max_no_pago' => $this->toInt($rec['max_no_pago'] ?? null),
                    'sum_capital' => $this->toDec($rec['sum_capital'] ?? null),
                    'tasa_seguro' => $this->toDec($rec['tasa_seguro'] ?? null),
                    'sum_valor_seguro' => $this->toDec($rec['sum_valor_seguro'] ?? null),

                    'fecha_desembolso' => $this->toDate($rec['fecha_desembolso'] ?? null),
                    'fecha_vencimiento_final' => $this->toDate($rec['fecha_vencimiento_final'] ?? null),

                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (count($batch) >= $batchSize) {
                    DB::table('desgravamen_cabecera')->insert($batch);
                    $inserted += count($batch);
                    $batch = [];
                }
            }

            // liberar memoria en cada chunk
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet, $sheet, $rows);
        }

        // inserta el remanente
        if ($batch) {
            DB::table('desgravamen_cabecera')->insert($batch);
            $inserted += count($batch);
        }

        return back()->with([
            'status' => 'Importación OK.',
            'import_result' => [
                'inserted' => $inserted,
                'total' => $totalRows,
            ],
        ]);
    }

    // ----- helpers ya usados antes -----

    private function buildHeaderMap(array $headers): array
    {
        $map = [];
        foreach ($headers as $i => $raw) {
            $k = $this->norm($raw);
            $aliases = [
                'nombre_del_archivo' => 'nombre',
                'sucursal' => 'sucursal',
                'nombre_sucursal' => 'nombre_sucursal',
                'oficina' => 'oficina',
                'nombre_oficina' => 'nombre_oficina',
                'identificacion' => 'identificacion',
                'identificaci_n' => 'identificacion',
                'nombre_cliente' => 'nombre_cliente',
                'cuenta' => 'cuenta',
                'grupo_producto' => 'grupo_producto',
                'producto' => 'producto',
                'numero_maximo_de_no_de_pago' => 'max_no_pago',
                'suma_total_de_capital' => 'sum_capital',
                'maximo_de_tasa_seguro' => 'tasa_seguro',
                'suma_total_de_valor_seguro' => 'sum_valor_seguro',
                'fecha_minima_de_desembolso' => 'fecha_desembolso',
                'fecha_maxima_de_fecha_vencimiento' => 'fecha_vencimiento_final',
            ];
            $map[$i] = $aliases[$k] ?? $k;
        }

        return $map;
    }

    private function looksLikeHeader(array $maybeHeader, array $headerMap): bool
    {
        // heurística: normaliza y compara primeros 3 campos
        $norm = array_map(fn ($v) => $this->norm($v), $maybeHeader);
        $expected = array_map(fn ($v) => $this->norm($v), array_keys($headerMap));

        return substr(implode('|', $norm), 0, 30) === substr(implode('|', $expected), 0, 30);
    }

    private function norm($label): string
    {
        return (string) Str::of((string) $label)
            ->lower()->ascii()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_');
    }

    private function s($v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return $v === '' ? null : $v;
    }

    private function toInt($v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = trim((string) $v);
        $s = rtrim($s, '.');
        $s = preg_replace('/[^\d\-]/', '', $s);

        return $s === '' ? null : (int) $s;
    }

    private function toDec($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace([',', ' '], ['', ''], (string) $v);
        $s = preg_replace('/[^\d\.\-]/', '', $s);

        return $s === '' ? null : (float) $s;
    }

    private function toDate($v): ?string
    {
        if (! $v) {
            return null;
        }
        $s = trim((string) $v);
        foreach (['Y/m/d', 'Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'm-d-Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $s)->toDateString();
            } catch (\Throwable) {
            }
        }
        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolvePeriod(Request $request): array
    {
        $anio = $request->integer('anio');
        $mes = $request->query('mes');

        $isValidMes = is_string($mes) && preg_match('/^(0?[1-9]|1[0-2])$/', $mes);

        if (! $anio || ! $isValidMes) {
            $prev = now()->subMonth();

            return [(int) $prev->year, $prev->format('m')];
        }

        return [(int) $anio, str_pad((string) $mes, 2, '0', STR_PAD_LEFT)];
    }
}
