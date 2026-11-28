<?php

namespace App\Jobs;

use App\Application\People\LookupPersonService;
use App\Mail\ZurichFeedProcessedMail;
use App\Models\User;
use App\Models\ZurichFeedBatch;
use App\Services\ClientLegacyHydrationService;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class ProcessZurichFeedBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;
    public int $tries = 3;
    public int $insurerId = 0;

    public function __construct(public int $batchId, int $insurerId) {
        $this->insurerId = $insurerId;
    }

    public function handle(
        LookupPersonService $lookup,
        DesgravamenFeedFileResolver $fileResolver,
        ClientLegacyHydrationService $hydrator,
        ClientService $clientService
    ): void
    {
        $batch = ZurichFeedBatch::findOrFail($this->batchId);

        if ($this->hasColumn($batch, 'status')) {
            $batch->update([
                'status' => 'processing',
                'started_at' => now(),
                'finished_at' => null,
                'last_error' => null,
            ]);
        }

        try {
            $ttlDays = (int) config('services.datofast.cache_days', 90);
            $minConsultedAt = now()->subDays($ttlDays);

            $inputAbs = $fileResolver->localPath($batch);

            $resultFilename = "resultado_enriquecido_{$batch->id}.xlsx";
            $resultRelPath  = "zurich/feeds/{$batch->id}/{$resultFilename}";
            $tmpAbs         = storage_path("app/tmp_{$resultFilename}");

            /**
             * PASS 1: recolectar cédulas únicas (rápido, 5k filas no duele)
             */
            [$originalHeadings, $headerIndexByKey, $cedulas, $rowOmitted] = $this->scanHeadersAndCedulas($inputAbs);
            //dd($originalHeadings);

            if (empty($originalHeadings)) {
                $this->finalizeBatch($batch, $resultRelPath, 0, 0);
                return;
            }

            /**
             * Prefetch DB: clientes y consultas OK recientes, en 2 queries grandes (con chunk de whereIn)
             */
            $clientsByCedula = $this->prefetchClients($cedulas);
            $consultOkByCedula = $this->prefetchOkConsultations($cedulas, $minConsultedAt);

            // Writer streaming
            $writer = new XlsxWriter();
            $writer->openToFile($tmpAbs);
            $writer->addRow($this->makeRow(array_merge($originalHeadings, ['Fecha Nacimiento', 'Nacionalidad'])));

            // Reader streaming (PASS 2 para escribir resultado)
            $reader = new XlsxReader();
            $reader->open($inputAbs);
            $sheetIterator = $reader->getSheetIterator();
            $sheetIterator->rewind();
            $sheet = $sheetIterator->current();

            if (!$sheet) {
                $reader->close();
                $writer->close();
                $this->finalizeBatch($batch, $resultRelPath, 0, 0);
                return;
            }

            // buffers para escritura masiva
            $now = now();
            $clientsUpsertBuffer = [];         // rows para upsert clients
            $consultationsInsertBuffer = [];   // rows para insert datamall_consultations
            $missingUpsertBuffer = [];         // rows para upsert zurich_missing_cedulas

            // métricas
            $rowNumber = 0;
            $totalRows = 0;
            $missingSet = [];

            // Map para obtener configuracion de no
            $insurerMap = config("insurer.{$this->insurerId}");
            if (!$insurerMap) {
                throw new \Exception("Config no encontrada para este proveedor {$this->insurerId}");
            }

            // cache de enriquecimiento en memoria por cédula (para 5k filas va sobrado)
            $enrichmentCache = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rowNumber++;
                $cells = $row->toArray();

                if ($rowNumber === 1) {
                    continue; // ya escribimos header
                }
                if ($this->isEmptyRowArray($cells)) {
                    continue;
                }

                $totalRows++;         
                $cedula = trim((string) $this->getByKey($cells, $headerIndexByKey, $insurerMap['identification']));

                if ($cedula === '') {
                    $writer->addRow($this->makeRow(array_merge($cells, ['', ''])));
                    continue;
                }

                // Datos excel
                $nombre = (string) $this->getByKey($cells, $headerIndexByKey, $insurerMap['name']);
                $cuenta = (string) $this->getByKey($cells, $headerIndexByKey, $insurerMap['account']);
                $email  = (string) $this->getByKey($cells, $headerIndexByKey, $insurerMap['email']);

                // Base client desde prefetch (o vacío)
                $client = $clientsByCedula[$cedula] ?? [
                    'identification' => $cedula,
                    'name' => null,
                    'first_name' => null,
                    'middle_name' => null,
                    'first_surname' => null,
                    'second_surname' => null,
                    'identification_type_id' => null,
                    'person_type_id' => null,
                    'account' => null,
                    'email' => null,
                    'birth_date' => null,
                    'nationality' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // llenar desde excel SOLO si está vacío
                if (empty($client['name']) && trim($nombre) !== '') $client['name'] = $nombre;
                if (empty($client['account']) && trim($cuenta) !== '') $client['account'] = $cuenta;
                if (empty($client['email']) && trim($email) !== '') $client['email'] = $email;

                $fechaNacimientoExcel = $this->getByKey($cells, $headerIndexByKey, 'fecha_de_nacimiento');
                if (empty($client['birth_date']) && $fechaNacimientoExcel) {
                    $client['birth_date'] = $clientService->normalizeBirthDate($fechaNacimientoExcel);
                }

                $birthDate = $client['birth_date'] ? Carbon::parse($client['birth_date']) : null;
                $nationality = $client['nationality'] ?? null;

                /**
                 * 1) cache in-memory por cédula
                 */
                if ((!$birthDate || !$nationality) && isset($enrichmentCache[$cedula])) {
                    $birthDate = $birthDate ?: ($enrichmentCache[$cedula]['birth_date'] ?? null);
                    $nationality = $nationality ?: ($enrichmentCache[$cedula]['nationality'] ?? null);
                }

                /**
                 * 2) reusar consulta OK prefetched (SIN query por fila)
                 */
                if (!$birthDate || !$nationality) {
                    $prev = $consultOkByCedula[$cedula] ?? null;
                    if ($prev && is_array($prev)) {
                        $birthDate = $birthDate ?: $this->parseDatofastDate($prev['fecha_nacimiento'] ?? null);
                        $nationality = $nationality ?: ($prev['nacionalidad'] ?? null);

                        if (empty($client['email']) && !empty($prev['email'])) {
                            $client['email'] = (string) $prev['email'];
                        }

                        $enrichmentCache[$cedula] = [
                            'birth_date' => $birthDate,
                            'nationality' => $nationality,
                            'ok' => true,
                        ];
                    }
                }

                /**
                 * 3) llamada externa SOLO si aún falta y NO está cacheado
                 */
                
                $calledApi = false;
                
                if (!$birthDate || !$nationality) {
                    $calledApi = true;

                    $lookupResult = null;
                    $ok = false;
                    $errorMessage = null;

                    try {
                        $lookupResult = $lookup->byCedula($cedula);
                        $ok = !empty($lookupResult)
                            && isset($lookupResult['data'])
                            && is_array($lookupResult['data']);
                    } catch (\Throwable $e) {
                        $ok = false;
                        $errorMessage = $e->getMessage();
                    }

                    // guardar consulta en buffer (insert masivo)
                    $consultationsInsertBuffer[] = [
                        'cedula' => $cedula,
                        'response_json' => $lookupResult ? json_encode($lookupResult, JSON_UNESCAPED_UNICODE) : null,
                        'ok' => $ok ? 1 : 0,
                        'error_message' => $errorMessage,
                        'consulted_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($ok) {
                        $data = $lookupResult['data'];

                        $birthDate = $birthDate ?: $this->parseDatofastDate($data['fecha_nacimiento'] ?? null);
                        $nationality = $nationality ?: ($data['nacionalidad'] ?? null);

                        if (empty($client['email']) && !empty($data['email'])) {
                            $client['email'] = (string) $data['email'];
                        }

                        $enrichmentCache[$cedula] = [
                            'birth_date' => $birthDate,
                            'nationality' => $nationality,
                            'ok' => true,
                        ];
                    } else {
                        $missingSet[$cedula] = true;

                        $missingUpsertBuffer[] = [
                            'batch_id' => $batch->id,
                            'cedula' => $cedula,
                            'reason' => $errorMessage ?: 'Sin data en respuesta',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        $enrichmentCache[$cedula] = [
                            'birth_date' => null,
                            'nationality' => null,
                            'ok' => false,
                        ];
                    }
                }

                // actualizar client (en array)
                if ($birthDate) $client['birth_date'] = $birthDate->toDateString();
                if ($nationality) $client['nationality'] = $nationality;
                $client['updated_at'] = $now;
                $client = $hydrator->hydrateAttributes($client);

                // guardar en cache prefetched (para siguientes filas)
                $clientsByCedula[$cedula] = $client;

                // buffer upsert clients SOLO si tiene algo nuevo útil
                $clientsUpsertBuffer[] = $client;

                // si quedó sin enriquecimiento, registrar missing (buffer)
                if (!$birthDate && !$nationality) {
                    $missingSet[$cedula] = true;

                    $missingUpsertBuffer[] = [
                        'batch_id' => $batch->id,
                        'cedula' => $cedula,
                        'reason' => 'Sin enriquecimiento',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // escribir al excel salida
                $birthStr = $birthDate ? $birthDate->format('d/m/Y') : '';
                $natStr   = (string) ($nationality ?? '');
                $writer->addRow($this->makeRow(array_merge($cells, [$birthStr, $natStr])));

                // flush por lotes (tamaño cómodo para 5k)
                if (count($clientsUpsertBuffer) >= 500) {
                    $this->flushBuffers($clientsUpsertBuffer, $consultationsInsertBuffer, $missingUpsertBuffer, $clientService);
                }

                // micro-pausa SOLO si llamaste al API (mantén tu rate limit)
                if ($calledApi) {
                    usleep(40_000);
                }
            }

            // flush final
            $this->flushBuffers($clientsUpsertBuffer, $consultationsInsertBuffer, $missingUpsertBuffer, $clientService);

            $reader->close();
            $writer->close();

            // subir resultado
            Storage::put($resultRelPath, file_get_contents($tmpAbs));
            @unlink($tmpAbs);

            $batch->update([
                'result_path' => $resultRelPath,
                'total_rows' => $totalRows,
                'missing_count' => count($missingSet),
            ]);

            if ($this->hasColumn($batch, 'status')) {
                $batch->update([
                    'status' => 'done',
                    'finished_at' => now(),
                ]);
            }

            $user = $batch->user_id ? User::find($batch->user_id) : null;
            if ($user && $user->email) {
                Mail::to($user->email)->queue(new ZurichFeedProcessedMail($batch->id));
            }

        } catch (\Throwable $e) {
            if ($this->hasColumn($batch, 'status')) {
                $batch->update([
                    'status' => 'failed',
                    'finished_at' => now(),
                    'last_error' => $e->getMessage(),
                ]);
            }
            throw $e;
        } finally {
            $fileResolver->cleanup();
        }
    }

    /**
     * PASS 1
     */
    private function scanHeadersAndCedulas(string $inputAbs): array
    {
        $reader = new XlsxReader();
        $reader->open($inputAbs);

        $sheetIterator = $reader->getSheetIterator();
        $sheetIterator->rewind();
        $sheet = $sheetIterator->current();

        if (!$sheet) {
            $reader->close();
            return [[], [], []];
        }

        $rowNumber = 0;
        $rowOmittedNumber = 0;
        $originalHeadings = [];
        $headerIndexByKey = [];
        $cedulas = [];

        foreach ($sheet->getRowIterator() as $row) {

            $cells = $row->getCells();
            $columnaA = $cells[0]->getValue() ?? null;
            if (empty($columnaA)) { $rowOmittedNumber++; continue; }

            $rowNumber++;
            $cells = $row->toArray();

            if ($rowNumber === 1) {
                $originalHeadings = array_map(fn($v) => trim((string) $v), $cells);
                foreach ($originalHeadings as $i => $name) {
                    $name = trim((string) $name);
                    if ($name === '') continue;
                    $key = $this->normalizeHeader($name);
                    $headerIndexByKey[$key] = $i;
                }
                continue;
            }

            if ($this->isEmptyRowArray($cells)) continue;

            $cedula = trim((string) $this->getByKey($cells, $headerIndexByKey, 'identificacion'));
            if ($cedula !== '') $cedulas[$cedula] = true;
        }

        $reader->close();

        return [$originalHeadings, $headerIndexByKey, array_keys($cedulas),$rowOmittedNumber];
    }

    private function prefetchClients(array $cedulas): array
    {
        if (empty($cedulas)) return [];

        $out = [];
        foreach (array_chunk($cedulas, 1000) as $chunk) {
            $rows = DB::table('clients')
                ->select(
                    'identification',
                    'name',
                    'first_name',
                    'middle_name',
                    'first_surname',
                    'second_surname',
                    'identification_type_id',
                    'person_type_id',
                    'account',
                    'email',
                    'birth_date',
                    'nationality',
                    'created_at',
                    'updated_at'
                )
                ->whereIn('identification', $chunk)
                ->get();

            foreach ($rows as $r) {
                $out[$r->identification] = [
                    'identification' => $r->identification,
                    'name' => $r->name,
                    'first_name' => $r->first_name,
                    'middle_name' => $r->middle_name,
                    'first_surname' => $r->first_surname,
                    'second_surname' => $r->second_surname,
                    'identification_type_id' => $r->identification_type_id,
                    'person_type_id' => $r->person_type_id,
                    'account' => $r->account,
                    'email' => $r->email,
                    'birth_date' => $r->birth_date,
                    'nationality' => $r->nationality,
                    'created_at' => $r->created_at ?? now(),
                    'updated_at' => $r->updated_at ?? now(),
                ];
            }
        }

        return $out;
    }

    private function prefetchOkConsultations(array $cedulas, $minConsultedAt): array
    {
        if (empty($cedulas)) return [];

        $out = [];

        // Traemos la última OK por cédula (para 5k funciona bien).
        // Nota: si quieres 100% “última” por cédula, se puede hacer con window functions,
        // pero esto ya reduce miles de queries a pocas.
        foreach (array_chunk($cedulas, 1000) as $chunk) {
            $rows = DB::table('datamall_consultations')
                ->select('cedula', 'response_json', 'consulted_at')
                ->whereIn('cedula', $chunk)
                ->where('ok', 1)
                ->where('consulted_at', '>=', $minConsultedAt)
                ->orderByDesc('consulted_at')
                ->get();

            foreach ($rows as $r) {
                if (isset($out[$r->cedula])) continue; // como viene ordenado DESC, la primera es la más nueva
                $json = is_array($r->response_json)
                    ? $r->response_json
                    : json_decode($r->response_json ?? 'null', true);
                $data = $json['data'] ?? null;
                if (is_array($data)) $out[$r->cedula] = $data;
            }
        }

        return $out;
    }

    private function flushBuffers(array &$clientsUpsert, array &$consultInsert, array &$missingUpsert, ClientService $clientService): void
    {
        if (empty($clientsUpsert) && empty($consultInsert) && empty($missingUpsert)) return;

        DB::transaction(function () use (&$clientsUpsert, &$consultInsert, &$missingUpsert, $clientService) {

            if (!empty($clientsUpsert)) {
                $tmp = [];
                foreach ($clientsUpsert as $r) {
                    $tmp[$r['identification']] = $r;
                }

                $clientService->sync(array_values($tmp), 'DESGRAVAMEN');
                $clientsUpsert = [];
            }

            if (!empty($consultInsert)) {
                // insert masivo de consultas
                DB::table('datamall_consultations')->insert($consultInsert);
                $consultInsert = [];
            }

            if (!empty($missingUpsert)) {
                // reduce duplicados (batch_id, cedula)
                $tmp = [];
                foreach ($missingUpsert as $r) $tmp[$r['batch_id'].'|'.$r['cedula']] = $r;
                $missingUpsert = array_values($tmp);

                DB::table('zurich_missing_cedulas')->upsert(
                    $missingUpsert,
                    ['batch_id', 'cedula'],
                    ['reason', 'updated_at']
                );

                $missingUpsert = [];
            }
        });
    }

    private function normalizeHeader(string $header): string
    {
        $ascii = Str::of($header)->trim()->lower()->ascii()->value();
        return Str::snake($ascii);
    }

    private function getByKey(array $cells, array $headerIndexByKey, string $wantedKey)
    {
        $idx = $headerIndexByKey[$wantedKey] ?? null;
        return $idx === null ? null : ($cells[$idx] ?? null);
    }

    private function isEmptyRowArray(array $cells): bool
    {
        foreach ($cells as $v) {
            if (trim((string) $v) !== '') return false;
        }
        return true;
    }

    private function parseDatofastDate($value): ?Carbon
    {
        if (!is_string($value)) return null;
        $v = trim($value);
        if ($v === '') return null;

        try {
            return Carbon::createFromFormat('d/m/Y', $v)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function makeRow(array $values): Row
    {
        if (method_exists(Row::class, 'fromValues')) return Row::fromValues($values);
        return new Row($values);
    }

    private function hasColumn(ZurichFeedBatch $batch, string $column): bool
    {
        return array_key_exists($column, $batch->getAttributes());
    }

    private function finalizeBatch(ZurichFeedBatch $batch, string $resultPath, int $total, int $missing): void
    {
        $batch->update([
            'result_path' => $resultPath,
            'total_rows' => $total,
            'missing_count' => $missing,
        ]);

        if ($this->hasColumn($batch, 'status')) {
            $batch->update([
                'status' => 'done',
                'finished_at' => now(),
            ]);
        }
    }
}
