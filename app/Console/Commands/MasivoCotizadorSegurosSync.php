<?php

namespace App\Console\Commands;

use App\Services\ClientService;
use App\Services\Masivo\MapsMasivoCotizadorSegurosRows as MasivoMapsMasivoCotizadorSegurosRows;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MasivoCotizadorSegurosSync extends Command
{
    use MasivoMapsMasivoCotizadorSegurosRows;

    protected $signature = 'app:masivo-cotizador-seguros-sync
                            {--chunk=1000 : Cantidad de registros a procesar por lote}
                            {--days-back=0 : Dias hacia atras desde hoy para definir la fecha inicial}
                            {--day=0 : Dias a sumar desde la fecha inicial para definir la fecha final}';

    protected $description = 'Sincroniza masivo_cotizador_seguro mediante upsert por id remoto';

    public function handle(): int
    {
        $chunkSize = max((int) $this->option('chunk'), 100);
        $daysBack = max((int) $this->option('days-back'), 0);
        $day = max((int) $this->option('day'), 0);
        $startDate = now()->startOfDay()->subDays($daysBack);
        $endDate = (clone $startDate)->addDays($day);
        $totalRead = 0;
        $totalProcessed = 0;
        $startedAt = now();

        try {
            DB::connection('mysql_masivo')
                ->table('vwcotizadorseguros')
                ->whereNotNull('id')
                ->whereRaw(
                    'DATE(FROM_UNIXTIME(fechaVenta)) BETWEEN ? AND ?',
                    [
                        $startDate->toDateString(),
                        $endDate->toDateString(),
                    ]
                )
                ->chunkById($chunkSize, function (Collection $rows) use (&$totalRead, &$totalProcessed, $startedAt) {
                    $data = [];

                    foreach ($rows as $row) {
                        $totalRead++;
                        $data[] = $this->mapMasivoRow($row, $startedAt);
                    }

                    if ($data === []) {
                        return;
                    }
                    
                    DB::table('masivo_cotizador_seguro')->upsert(
                        $data,
                        ['id_origen'],
                        $this->upsertColumns()
                    );

                    $totalProcessed += count($data);
                    $this->info("Procesados: {$totalProcessed} - " . now());

                    $client = collect($data)->map(fn ($row) => [
                        'identification' => $row['identificacion'],
                        'name' => $row['cliente_nombre'] ?? null,
                        'created_at' => now(),
                    ])->toArray();

           
                    app(ClientService::class)->sync($client, 'MASIVO');

 
                }, 'id');

            Log::channel('masivo_cotizador_seguro')
                ->info('Sync finalizada', [
                            'Total leidos' => $totalRead,
                            'Total procesados' => $totalProcessed,
                            'days_back' => $daysBack,
                            'day' => $day,
                            'fecha_inicio' => $startDate->toDateString(),
                            'fecha_fin' => $endDate->toDateString(),                           
                            'start' => $startedAt,
                            'end' => now(),
                        ]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::channel('masivo_cotizador_seguro')
                ->error('Sync error', [
                            'error' => $e->getMessage(),
                        ]);
            return self::FAILURE;
        }
    }
}
