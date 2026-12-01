<?php

namespace App\Jobs;

use App\Application\People\LookupPersonService;
use App\Mail\ZurichFeedProcessedMail;
use App\Models\User;
use App\Models\ZurichFeedBatch;
use App\Services\ClientDisplayNameService;
use App\Services\ClientService;
use App\Services\Desgravamen\DesgravamenFeedFileResolver;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class DesgravamenFeed implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const UPSERT_CHUNK_SIZE = 100;
    private const HEADER_LOOKUP_CHUNK_SIZE = 100;

    public int $timeout = 1800;
    public int $tries = 3;
    public int $insurerId = 0;
   # public int $batchId = 0;

    public function __construct(public int $batchId, int $insurerId) {
        $this->insurerId = $insurerId;
    }

    public function handle(DesgravamenFeedFileResolver $fileResolver): void
    {
        $batch = ZurichFeedBatch::findOrFail($this->batchId);
        $batch->forceFill([
            'status' => 'processing',
            'started_at' => now(),
        ])->save();
        $totalRows = 0;

        try {
            $inputAbs = $fileResolver->localPath($batch);
            $reader = new XlsxReader();
            $reader->open($inputAbs);
            $sheetIterator = $reader->getSheetIterator();
            $sheetIterator->rewind();
            $sheet = $sheetIterator->current();

            $rowNumber = 0;
            $totalCapital = 0;
            $totalSeguro = 0;
            $currentId = null;
            $currentAccount = null;
            $previousRawSaldoCapital = null;
            $previousEffectiveSaldoCapital = null;
            $previousCapital = 0.0;

            $desembolso = null;
            $uuid = Str::uuid();
            $headersUpsertBuffer = [];
            $detailsUpsertBuffer = [];

            $insurerMap = config("insurer.{$this->insurerId}.map_file");
            if (!$insurerMap) {
                throw new \Exception("Config no encontrada para este proveedor {$this->insurerId}");
            }

            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->getCells();
                $columnaA = $cells[0]->getValue() ?? null;
                if (empty($columnaA)) {  continue; }
                
                $rowNumber++;
                $cells = $row->toArray();   

                
                if ($rowNumber === 1) {
                    $headerIndexByKey = $this->getHeadersKey($cells);
                    continue; 
                }

                if ($this->isEmptyRowArray($cells)) {
                    continue;
                }
     
                $mapped = $this->resolveHipotecarioLayout(
                    $this->resolveMappedClientName($this->mapRowFromIndex($cells, $headerIndexByKey))
                );
                $mapped['desembolso'] = $this->firstMappedValue($mapped, [
                    'desembolso',
                    'fdesembolso',
                    'f_desembolso',
                    'fecha_desembolso',
                    'fecha_de_desembolso',
                ]);
                $mapped['tipo_cartera'] = $this->resolveTipoCartera($mapped);
                $mapped['uuid'] = $uuid;
                $mapped['insurer_id'] = $this->insurerId;
                $id = $mapped['identificacion'] ?? null;
                $account = $mapped['cuenta'] ?? null;

                if($desembolso === null){
                    $desembolso = $mapped['desembolso'];
                }
             
                if ($currentId !== null && ($currentId !== $id || $currentAccount !== $account)) {
                    $preMapped['total_capital'] = $totalCapital;
                    $preMapped['total_seguro'] = $totalSeguro;
                    $preMapped['batch_id'] = $this->batchId;
                    $preMapped['desembolso'] = $desembolso;                    
                    $uuid = Str::uuid();
                    $mapped['uuid'] = $uuid;
                    $headersUpsertBuffer[] = $preMapped;  
                    
                    $desembolso = $mapped['desembolso'] ?? null;
                    $totalCapital = 0;
                    $totalSeguro = 0;
                    $previousRawSaldoCapital = null;
                    $previousEffectiveSaldoCapital = null;
                    $previousCapital = 0.0;
                }

                [$rawSaldoCapital, $effectiveSaldoCapital] = $this->resolveSaldoCapital(
                    $mapped,
                    $previousRawSaldoCapital,
                    $previousEffectiveSaldoCapital,
                    $previousCapital
                );

                if ($effectiveSaldoCapital !== null) {
                    $mapped['saldo_de_capital'] = $effectiveSaldoCapital;
                }

                $detailsUpsertBuffer[] = $mapped;

                $preMapped = $mapped;
                $currentId = $id;
                $currentAccount = $account;
                $capital = (float) ($mapped['capital'] ?? 0);
                //$desembolso = $mapped['desembolso'];
                $totalCapital += $capital;
                $previousRawSaldoCapital = $rawSaldoCapital;
                $previousEffectiveSaldoCapital = $effectiveSaldoCapital;
                $previousCapital = $capital;

                $seguro = (float) ($mapped['valor_seguro'] ?? 0);
                $totalSeguro += $seguro;

                $totalRows++;         
            }

            if ($currentId !== null) {
                $preMapped['total_capital'] = $totalCapital;
                $preMapped['total_seguro'] = $totalSeguro;
                $preMapped['batch_id'] = $this->batchId;
                $headersUpsertBuffer[] = $preMapped;
            }

            $this->flushHeadersBuffers($headersUpsertBuffer, $detailsUpsertBuffer);
            $reader->close();
            app(\App\Services\Desgravamen\DesgravamenEndosoService::class)->generateForBatch($batch);
            app(\App\Services\Desgravamen\HipotecarioEndosoService::class)->generateForBatch($batch);
            $batch->forceFill([
                'status' => 'done',
                'total_rows' => $totalRows,
                'finished_at' => now(),
                'last_error' => null,
            ])->save();
        } catch (\Throwable $e) {
            $batch->forceFill([
                'status' => 'failed',
                'total_rows' => $totalRows,
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
            ])->save();
            throw $e;
        } finally {
            $fileResolver->cleanup();
        }
    }


    private function flushHeadersBuffers(array &$headersBuffer, array &$detailsBuffer): void
    {
        
        if (empty($headersBuffer)) return;

        $clientRows = [];

        DB::transaction(function () use (&$headersBuffer, &$detailsBuffer, &$clientRows) {

            if (!empty($headersBuffer)) {

                $tmp = [];
                $generatedUuidsByHeaderKey = [];
                foreach ($headersBuffer as $r) 
                {
                        $clientPayload = $this->clientPayloadFromRow($r);
                        if ($clientPayload !== null) {
                            $clientRows[$clientPayload['identification']] = $clientPayload;
                        }

                        $mapped = $this->mapRow($r, config("insurer.{$this->insurerId}.map_file"));
                        $mapped['created_at'] = now()->toDateTimeString();
                        $mapped['updated_at'] = null;
                        $headerKey = $this->headerUniqueKey($mapped);
                        $tmp[$headerKey] = $mapped;
                        $generatedUuidsByHeaderKey[$headerKey][] = (string) $mapped['uuid'];
                }

                $headersBuffer = array_values($tmp);

                $this->upsertInChunks(
                    'desgravamen_feed_headers',
                    $headersBuffer,
                    ['identificacion','cuenta','desembolso','capital'],
                    ['batch_id','nombre_cliente', 'sucursal', 'nombre_sucursal', 'oficina', 'nombre_oficina', 'tipo_cartera', 'updated_at' => now()->toDateTimeString()]
                ); 

                $headerUuidByGeneratedUuid = $this->getHeaderUuidByGeneratedUuid($headersBuffer, $generatedUuidsByHeaderKey);
                $tmp = [];
                
                foreach ($detailsBuffer as $r) 
                {
                        $mapped = $this->mapRow($r, config("insurer.{$this->insurerId}.map_file_detail"));
                        $mapped['header_uuid'] = $headerUuidByGeneratedUuid[(string) $mapped['header_uuid']] ?? $mapped['header_uuid'];
                        $mapped['created_at'] = now()->toDateTimeString();
                        $mapped['updated_at'] = null;
                        $tmp[] = $mapped;
                 }
                $detailsBuffer = array_values($tmp);

                $this->upsertInChunks(
                    'desgravamen_feed_details',
                    $detailsBuffer,
                    ['header_uuid', 'identificacion', 'cuenta', 'numero_pago'], 
                    ['nombre_cliente', 'sucursal', 'nombre_sucursal', 'oficina', 'nombre_oficina', 'updated_at' => now()->toDateTimeString()]
                );

            }

        });

        $chunks = array_chunk($headersBuffer, 1000);
        $transformed = [];

        foreach ($chunks as $chunk) {
            $partial = collect($chunk)->map(fn ($row) => [
                'identification' => $row['identificacion'],
                'name' => $row['nombre_cliente'] ?? null,
                'created_at' => now(),
            ])->toArray();

            $transformed = array_merge($transformed, $partial);
        }

        $clientsToSync = $clientRows !== [] ? array_values($clientRows) : $transformed;

        if ((int) $this->insurerId !== 30) {
            app(ClientService::class)->sync($clientsToSync, 'DESGRAVAMEN');
        }

        $headersBuffer = [];
    }

    private function upsertInChunks(
        string $table,
        array $rows,
        array $uniqueBy,
        array $updateColumns
    ): void {
        if (empty($rows)) {
            return;
        }

        foreach (array_chunk($rows, self::UPSERT_CHUNK_SIZE) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $updateColumns);
        }
    }

    private function getHeaderUuidByGeneratedUuid(array $headers, array $generatedUuidsByHeaderKey): array
    {
        if (empty($headers)) {
            return [];
        }

        $realUuidByGeneratedUuid = [];
        foreach (array_chunk($headers, self::HEADER_LOOKUP_CHUNK_SIZE) as $chunk) {
            $savedHeaders = DB::table('desgravamen_feed_headers')
                ->select('uuid', 'identificacion', 'cuenta', 'desembolso', 'capital')
                ->where(function ($query) use ($chunk) {
                    foreach ($chunk as $header) {
                        $query->orWhere(function ($query) use ($header) {
                            $query->where('identificacion', $header['identificacion'])
                                ->where('cuenta', $header['cuenta'])
                                ->where('desembolso', $header['desembolso'])
                                ->where('capital', $header['capital']);
                        });
                    }
                })
                ->get();

            foreach ($savedHeaders as $savedHeader) {
                foreach ($generatedUuidsByHeaderKey[$this->headerUniqueKey($savedHeader)] ?? [] as $generatedUuid) {
                    $realUuidByGeneratedUuid[(string) $generatedUuid] = (string) $savedHeader->uuid;
                }
            }
        }

        return $realUuidByGeneratedUuid;
    }

    private function headerUniqueKey(array|object $header): string
    {
        return implode('|', [
            $this->normalizeKeyValue($this->getRowValue($header, 'identificacion')),
            $this->normalizeKeyValue($this->getRowValue($header, 'cuenta')),
            $this->normalizeDateKeyValue($this->getRowValue($header, 'desembolso')),
            number_format((float) $this->getRowValue($header, 'capital'), 2, '.', ''),
        ]);
    }

    private function getRowValue(array|object $row, string $key): mixed
    {
        return is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);
    }

    private function clientPayloadFromRow(array $row): ?array
    {
        $identification = trim((string) ($row['identificacion'] ?? ''));
        if ($identification === '') {
            return null;
        }

        return [
            'identification' => $identification,
            'name' => $this->nullableTrim($row['nombre_cliente'] ?? null),
            'email' => $this->nullableTrim($row['correo_electronico'] ?? null),
            'account' => $this->nullableTrim($row['cuenta'] ?? null),
            'birth_date' => $this->nullableTrim($this->normalizeDateKeyValue($row['fecha_de_nacimiento'] ?? null)),
            'created_at' => now(),
        ];
    }

    /**
     * Consumo trae "Nombre Cliente"; hipotecario trae "APELLIDO" + "NOMBRE".
     *
     * @param  array<string, mixed>  $mapped
     * @return array<string, mixed>
     */
    private function resolveMappedClientName(array $mapped): array
    {
        $surnames = $this->nullableTrim($mapped['apellido'] ?? $mapped['apellidos'] ?? null);
        $givenNames = $this->nullableTrim($mapped['nombre'] ?? $mapped['nombres'] ?? null);

        if ($surnames === null && $givenNames === null) {
            return $mapped;
        }

        $split = app(ClientDisplayNameService::class)->splitFromSurnameAndGivenName($surnames, $givenNames);
        if ($split === null) {
            return $mapped;
        }

        $mapped['first_name'] = $split['first_name'];
        $mapped['middle_name'] = $split['middle_name'];
        $mapped['first_surname'] = $split['first_surname'];
        $mapped['second_surname'] = $split['second_surname'];
        $mapped['nombre_cliente'] = app(ClientDisplayNameService::class)->composedFromParts(
            $split['first_name'],
            $split['middle_name'],
            $split['first_surname'],
            $split['second_surname'],
        );

        return $mapped;
    }

    private function resolveTipoCartera(array $mapped): string
    {
        $grupo = Str::upper(Str::ascii((string) ($mapped['grupo_producto'] ?? '')));

        if ($grupo !== '' && (str_contains($grupo, 'HIPOTEC') || str_contains($grupo, 'INMOBILI'))) {
            return 'hipotecario';
        }

        if ($grupo !== '' && str_contains($grupo, 'CONSUMO')) {
            return 'consumo';
        }

        if (
            $this->nullableTrim($mapped['apellido'] ?? null) !== null
            || $this->nullableTrim($mapped['csucursal'] ?? null) !== null
        ) {
            return 'hipotecario';
        }

        return 'consumo';
    }

    /**
     * Hipotecario: CSUCURSAL/COFICINA son códigos; SUCURSAL/OFICINA son nombres.
     * También deja un número de pago cuando el archivo no trae cuotas.
     *
     * @param  array<string, mixed>  $mapped
     * @return array<string, mixed>
     */
    private function resolveHipotecarioLayout(array $mapped): array
    {
        if ($this->nullableTrim($mapped['csucursal'] ?? null) !== null) {
            $mapped['nombre_sucursal'] = $mapped['nombre_sucursal'] ?? $mapped['sucursal'] ?? null;
            $mapped['sucursal'] = $mapped['csucursal'];
        }

        if ($this->nullableTrim($mapped['coficina'] ?? null) !== null) {
            $mapped['nombre_oficina'] = $mapped['nombre_oficina'] ?? $mapped['oficina'] ?? null;
            $mapped['oficina'] = $mapped['coficina'];
        }

        if (! array_key_exists('no._pago', $mapped) || $this->nullableTrim($mapped['no._pago'] ?? null) === null) {
            $mapped['no._pago'] = 1;
        }

        $mapped['dias_vista'] = $this->resolveDiasVista($mapped);

        return $mapped;
    }

    private function resolveDiasVista(array $mapped): ?int
    {
        $dias = $this->toIntOrNull($mapped['dias_vista'] ?? $mapped['dias'] ?? null);
        if ($dias !== null) {
            return $dias;
        }

        $start = $mapped['finicio'] ?? null;
        $end = $mapped['ffin'] ?? null;
        if ($start === null || $end === null) {
            return null;
        }

        try {
            return (int) abs(Carbon::parse($this->normalizeDateKeyValue($end))
                ->diffInDays(Carbon::parse($this->normalizeDateKeyValue($start))));
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function normalizeKeyValue(mixed $value): string
    {
        return trim((string) $value);
    }

    private function normalizeDateKeyValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return $value;
        }
    }

    private function isEmptyRowArray(array $cells): bool
    {
        foreach ($cells as $v) {
            if (trim((string) $v) !== '') return false;
        }
        return true;
    }

    private function mapRow(array $row, array $mapping)
        {
            $mapped = [];

            foreach ($mapping as $excelField => $dbField) {
                $value = $row[$excelField] ?? null;
                if ($value === null && array_key_exists($dbField, $mapped) && $mapped[$dbField] !== null) {
                    continue;
                }
                $mapped[$dbField] = $value;
            }

            foreach (['dias_vista', 'numero_pago', 'numero_pagos'] as $integerField) {
                if (array_key_exists($integerField, $mapped)) {
                    $mapped[$integerField] = $this->toIntOrNull($mapped[$integerField]);
                }
            }

            return $mapped;
    }

    private function mapRowFromIndex(array $cells, array $headerIndex)
    {
        $mapped = [];
        foreach ($headerIndex as $field => $index) {
            $mapped[$field] = $cells[$index] ?? null;
        }
        return $mapped;
    }

    private function getHeadersKey(array $cells)
    {   
        $originalHeadings = array_map(fn($v) => trim((string) $v), $cells);
        $headerIndexByKey = [];
        foreach ($originalHeadings as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') continue;
            $key = $this->aliasHeaderKey($this->normalizeHeader($name));
            $headerIndexByKey[$key] = $i;
        }
        return $headerIndexByKey;       
    }

    private function normalizeHeader(string $header): string
    {
        $ascii = Str::of($header)->trim()->lower()->ascii()->value();
        return Str::snake($ascii);
    }

    private function aliasHeaderKey(string $key): string
    {
        $collapsed = preg_replace('/[^a-z0-9]/', '', $key) ?? $key;
        $aliases = config("insurer.{$this->insurerId}.header_aliases", []);

        foreach ($aliases as $from => $to) {
            $fromCollapsed = preg_replace('/[^a-z0-9]/', '', (string) $from) ?? (string) $from;
            if ($key === $from || $collapsed === $fromCollapsed) {
                return $to;
            }
        }

        return match ($collapsed) {
            'fdesembolso', 'fechadesembolso', 'fechadedesembolso' => 'desembolso',
            default => $key,
        };
    }

    /**
     * @param  array<string, mixed>  $mapped
     * @param  list<string>  $keys
     */
    private function firstMappedValue(array $mapped, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $mapped)) {
                continue;
            }

            $value = $mapped[$key];
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    function mapToModel(array $row, array $mapFile)
    {
        $mapped = [];

        foreach ($mapFile as $excelField => $dbField) {
            $mapped[$dbField] = $row[$excelField] ?? null;
        }

        return $mapped;
    }

    private function resolveSaldoCapital(
        array $mapped,
        ?float $previousRawSaldoCapital,
        ?float $previousEffectiveSaldoCapital,
        float $previousCapital
    ): array {
        $rawSaldoCapital = $this->toFloatOrNull($mapped['saldo_de_capital'] ?? null);

        if ($rawSaldoCapital === null) {
            return [null, null];
        }

        $effectiveSaldoCapital = $rawSaldoCapital;

        if (
            $previousRawSaldoCapital !== null
            && $previousEffectiveSaldoCapital !== null
            && $previousCapital > 0
            && abs($rawSaldoCapital - $previousRawSaldoCapital) < 0.00001
        ) {
            $effectiveSaldoCapital = round($previousEffectiveSaldoCapital - $previousCapital, 2);
        }

        return [$rawSaldoCapital, $effectiveSaldoCapital];
    }

    private function toIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value instanceof \DateTimeInterface) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) round($value);
        }

        $normalized = trim((string) $value);
        if ($normalized === '' || str_starts_with($normalized, '=') || ! is_numeric($normalized)) {
            return null;
        }

        return (int) $normalized;
    }

    private function toFloatOrNull(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);
        if ($normalized === '' || str_starts_with($normalized, '=')) {
            return null;
        }

        return (float) str_replace(',', '', $normalized);
    }


}
