<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

class ImportProduccionExcel extends Command
{
    protected $signature = 'app:import-produccion-excel
                            {path : Ruta del archivo .csv o .xlsx}
                            {--chunk=500 : Cantidad de filas a procesar por lote}
                            {--sheet=1 : Hoja a procesar en archivos .xlsx, empezando en 1}
                            {--delimiter=; : Delimitador para archivos .csv}
                            {--encoding=UTF-8 : Codificacion para archivos .csv}
                            {--dry-run : Lee y valida sin insertar}';

    protected $description = 'Importa cabeceras y detalles de produccion desde un archivo ordenado por cabecera y detalles.';

    private ?int $currentProduccionId = null;

    private bool $currentHeaderSeen = false;

    public function handle(): int
    {
        @set_time_limit(0);

        $path = $this->resolvePath((string) $this->argument('path'));
        $chunkSize = max((int) $this->option('chunk'), 1);
        $sheetNumber = max((int) $this->option('sheet'), 1);
        $dryRun = (bool) $this->option('dry-run');
        $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));

        if (! is_file($path)) {
            $this->error("No existe el archivo: {$path}");

            return self::FAILURE;
        }

        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            $this->error('Este comando acepta solo archivos .csv o .xlsx.');

            return self::FAILURE;
        }

        $reader = $this->makeReader($extension);
        $stats = [
            'read'             => 0,
            'skipped'          => 0,
            'clients_created'  => 0,
            'headers_inserted' => 0,
            'details_inserted' => 0,
            'errors'           => 0,
        ];

        try {
            $reader->open($path);

            $sheetIndex = 0;
            $selectedSheet = null;
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheetIndex++;
                if ($sheetIndex === $sheetNumber) {
                    $selectedSheet = $sheet;
                    break;
                }
            }

            if (! $selectedSheet) {
                $this->error($extension === 'xlsx' ? "No existe la hoja {$sheetNumber}." : 'No se pudo leer el CSV.');

                return self::FAILURE;
            }

            $headers = null;
            $buffer = [];
            $rowNumber = 0;

            foreach ($selectedSheet->getRowIterator() as $row) {
                $rowNumber++;
                $cells = $row->toArray();

                if ($rowNumber === 1) {
                    $headers = $this->buildHeaderMap($cells);
                    $missing = array_diff(['cliruc', 'vehiculo_key'], array_values($headers));

                    if ($missing !== []) {
                        $this->error('Faltan columnas requeridas: '.implode(', ', $missing));

                        return self::FAILURE;
                    }

                    continue;
                }

                if ($this->isEmptyRow($cells)) {
                    $stats['skipped']++;

                    continue;
                }

                $buffer[] = [
                    'row_number' => $rowNumber,
                    'data'       => $this->mapRow($cells, $headers ?? []),
                ];

                if (count($buffer) >= $chunkSize) {
                    $this->processChunk($buffer, $dryRun, $stats);
                    $buffer = [];
                    $this->info("Procesadas: {$stats['read']} filas");
                }
            }

            if ($buffer !== []) {
                $this->processChunk($buffer, $dryRun, $stats);
            }

            $reader->close();

            $this->newLine();
            $this->info($dryRun ? 'Validacion finalizada sin insertar.' : 'Importacion finalizada.');
            $this->table(
                ['Metrica', 'Total'],
                [
                    ['Filas leidas', $stats['read']],
                    ['Filas omitidas', $stats['skipped']],
                    ['Clientes creados', $stats['clients_created']],
                    ['Cabeceras insertadas', $stats['headers_inserted']],
                    ['Detalles insertados', $stats['details_inserted']],
                    ['Errores', $stats['errors']],
                ]
            );

            return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (Throwable $e) {
            try {
                $reader->close();
            } catch (Throwable) {
            }

            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function processChunk(array $rows, bool $dryRun, array &$stats): void
    {
        $clientsByIdentification = $dryRun ? [] : $this->resolveClients($rows, $stats);
        $details = [];
        $now = now();

        $processRows = function () use ($rows, $dryRun, $clientsByIdentification, &$details, &$stats, $now) {
            foreach ($rows as $row) {
                $stats['read']++;

                $data = $row['data'];
                $isDetail = $this->s($data['vehiculo_key'] ?? null) !== null;

                if ($isDetail) {
                    if (! $this->currentHeaderSeen || (! $dryRun && ! $this->currentProduccionId)) {
                        $stats['errors']++;
                        $this->error("Fila {$row['row_number']}: detalle sin cabecera previa.");

                        continue;
                    }

                    $stats['details_inserted']++;

                    if (! $dryRun) {
                        $details[] = array_merge(
                            $this->mapDetail($data),
                            [
                                'produccion_id' => $this->currentProduccionId,
                                'created_at'    => $now,
                                'updated_at'    => $now,
                            ]
                        );
                    }

                    continue;
                }

                $cliruc = $this->s($data['cliruc'] ?? null);
                if (! $cliruc) {
                    $stats['errors']++;
                    $this->error("Fila {$row['row_number']}: cabecera sin cliruc.");

                    continue;
                }

                $stats['headers_inserted']++;
                $this->currentHeaderSeen = true;

                if ($dryRun) {
                    continue;
                }

                $this->currentProduccionId = DB::table('produccion')->insertGetId(array_merge(
                    $this->mapHeader($data, $clientsByIdentification[$cliruc] ?? null),
                    [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                ));
            }

            foreach (array_chunk($details, 500) as $chunk) {
                DB::table('produccion_detalle')->insert($chunk);
            }
        };

        if ($dryRun) {
            $processRows();

            return;
        }

        DB::transaction($processRows);
    }

    private function resolveClients(array $rows, array &$stats): array
    {
        $now = now();
        $clirucs = collect($rows)
            ->map(fn (array $row) => $this->s($row['data']['cliruc'] ?? null))
            ->filter()
            ->unique()
            ->values();

        if ($clirucs->isEmpty()) {
            return [];
        }

        $existing = DB::table('clients')
            ->whereIn('identification', $clirucs)
            ->pluck('id', 'identification')
            ->all();

        $missing = $clirucs
            ->reject(fn (string $cliruc) => isset($existing[$cliruc]))
            ->map(function (string $cliruc) use ($rows, $now) {
                $firstRow = collect($rows)->first(fn (array $row) => $this->s($row['data']['cliruc'] ?? null) === $cliruc);

                return [
                    'identification' => $cliruc,
                    'name'           => $this->s($firstRow['data']['cliente'] ?? null),
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            })
            ->values()
            ->all();

        if ($missing !== []) {
            DB::table('clients')->insertOrIgnore($missing);
            $stats['clients_created'] += count($missing);

            $existing = DB::table('clients')
                ->whereIn('identification', $clirucs)
                ->pluck('id', 'identification')
                ->all();
        }

        return $existing;
    }

    private function mapHeader(array $row, ?int $clientId): array
    {
        return [
            'client_id'            => $clientId,
            'cliente_codigo'       => $this->s($row['cliente_codigo'] ?? null),
            'cliente'              => $this->s($row['cliente'] ?? null),
            'numero_poliza_origen' => $this->s($row['numero_poliza_origen'] ?? null),
            'numero_factura'       => $this->s($row['numero_factura'] ?? null),
            'numero_anexo'         => $this->s($row['numero_anexo'] ?? null),
            'poliza'               => $this->s($row['poliza'] ?? null),
            'mov_unib'             => $this->s($row['mov_unib'] ?? null),
            'tipo_movimiento'      => $this->s($row['tipo_movimiento'] ?? null),
            'fecha_emision'        => $this->toDate($row['fecha_emision'] ?? null),
            'fecha_vigencia_desde' => $this->toDate($row['fecha_vigencia_desde'] ?? null),
            'fecha_vigencia_hasta' => $this->toDate($row['fecha_vigencia_hasta'] ?? null),
            'prima'                => $this->toDecimal($row['prima'] ?? null) ?? 0,
            'valor_comision'       => $this->toDecimal($row['valor_comision'] ?? null) ?? 0,
            'valor_monto'          => $this->toDecimal($row['valor_monto'] ?? null) ?? 0,
            'porcentaje_comision'  => $this->toDecimal($row['porcentaje_comision'] ?? null) ?? 0,
            'unidad'               => $this->toInt($row['unidad'] ?? null),
            'area_codigo'          => $this->s($row['area_codigo'] ?? null),
            'area'                 => $this->s($row['area'] ?? null),
            'vendedor_codigo'      => $this->s($row['vendedor_codigo'] ?? null),
            'vendedor_nombre'      => $this->s($row['vendedor_nombre'] ?? null),
        ];
    }

    private function mapDetail(array $row): array
    {
        return [
            'poliza_interna' => $this->s($row['poliza_interna'] ?? null),
            'renovacion'     => $this->s($row['renovacion'] ?? null),
            'anexo_interno'  => $this->s($row['anexo_interno'] ?? null),
            'item_vehiculo'  => $this->toInt($row['item_vehiculo'] ?? $row['vehiculo_key'] ?? null),
            'marca'          => $this->s($row['marca'] ?? null),
            'modelo'         => $this->s($row['modelo'] ?? null),
            'anio_vehiculo'  => $this->toInt($row['anio_vehiculo'] ?? $row['anio'] ?? null),
            'placa'          => $this->s($row['placa'] ?? null),
            'color'          => $this->s($row['color'] ?? null),
            'chasis'         => $this->s($row['chasis'] ?? null),
            'motor'          => $this->s($row['motor'] ?? null),
        ];
    }

    private function buildHeaderMap(array $headers): array
    {
        $aliases = [
            'cli_ruc'               => 'cliruc',
            'cliruc'                => 'cliruc',
            'ruc'                   => 'cliruc',
            'identificacion'        => 'cliruc',
            'cedula'                => 'cliruc',
            'cliente_cod'           => 'cliente_codigo',
            'codigo_cliente'        => 'cliente_codigo',
            'cod_cliente'           => 'cliente_codigo',
            'nombre_cliente'        => 'cliente',
            'cliente_nombre'        => 'cliente',
            'nro_poliza_origen'     => 'numero_poliza_origen',
            'num_poliza_origen'     => 'numero_poliza_origen',
            'no_poliza_origen'      => 'numero_poliza_origen',
            'nro_factura'           => 'numero_factura',
            'num_factura'           => 'numero_factura',
            'no_factura'            => 'numero_factura',
            'nro_anexo'             => 'numero_anexo',
            'num_anexo'             => 'numero_anexo',
            'no_anexo'              => 'numero_anexo',
            'tipo_mov'              => 'tipo_movimiento',
            'fecha_vig_desde'       => 'fecha_vigencia_desde',
            'fecha_vigencia_inicio' => 'fecha_vigencia_desde',
            'fecha_vig_hasta'       => 'fecha_vigencia_hasta',
            'fecha_vigencia_fin'    => 'fecha_vigencia_hasta',
            'comision'              => 'valor_comision',
            'monto'                 => 'valor_monto',
            'porc_comision'         => 'porcentaje_comision',
            'porcentaje'            => 'porcentaje_comision',
            'cod_area'              => 'area_codigo',
            'codigo_area'           => 'area_codigo',
            'cod_vendedor'          => 'vendedor_codigo',
            'codigo_vendedor'       => 'vendedor_codigo',
            'vendedor'              => 'vendedor_nombre',
            'vehiculo'              => 'vehiculo_key',
            'vehiculo_key'          => 'vehiculo_key',
            'item'                  => 'item_vehiculo',
            'item_vehiculo'         => 'item_vehiculo',
            'ano_vehiculo'          => 'anio_vehiculo',
            'anio'                  => 'anio_vehiculo',
        ];

        $map = [];
        foreach ($headers as $index => $header) {
            $key = $this->norm($header);
            $map[$index] = $aliases[$key] ?? $key;
        }

        return $map;
    }

    private function mapRow(array $cells, array $headers): array
    {
        $row = [];

        foreach ($headers as $index => $key) {
            $row[$key] = $cells[$index] ?? null;
        }

        return $row;
    }

    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($this->s($cell) !== null) {
                return false;
            }
        }

        return true;
    }

    private function resolvePath(string $path): string
    {
        if (str_starts_with($path, '/')) {
            return $path;
        }

        return base_path($path);
    }

    private function makeReader(string $extension): CsvReader|XlsxReader
    {
        if ($extension === 'csv') {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = (string) $this->option('delimiter');
            $options->ENCODING = (string) $this->option('encoding');

            return new CsvReader($options);
        }

        return new XlsxReader;
    }

    private function norm($value): string
    {
        return (string) Str::of((string) $value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_');
    }

    private function s($value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        $value = is_string($value) ? trim($value) : $value;

        if ($value === null || $value === '') {
            return null;
        }

        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    private function toInt($value): ?int
    {
        $value = $this->s($value);

        if ($value === null) {
            return null;
        }

        $value = preg_replace('/[^\d\-]/', '', $value);

        return $value === '' ? null : (int) $value;
    }

    private function toDecimal($value): ?float
    {
        $value = $this->s($value);

        if ($value === null) {
            return null;
        }

        $value = str_replace([' ', ','], ['', ''], $value);
        $value = preg_replace('/[^\d\.\-]/', '', $value);

        return $value === '' ? null : (float) $value;
    }

    private function toDate($value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        $value = $this->s($value);

        if ($value === null) {
            return null;
        }

        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'm-d-Y'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->toDateString();
            } catch (Throwable) {
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
