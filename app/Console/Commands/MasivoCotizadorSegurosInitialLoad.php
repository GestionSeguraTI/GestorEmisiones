<?php

namespace App\Console\Commands;

use App\Services\Masivo\MapsMasivoCotizadorSegurosRows as MasivoMapsMasivoCotizadorSegurosRows;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MasivoCotizadorSegurosInitialLoad extends Command
{
    use MasivoMapsMasivoCotizadorSegurosRows;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:masivo-cotizador-seguros-initial-load
                            {--chunk=1000 : Cantidad de registros a procesar por lote}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Carga inicial desde mysql_masivo.vwcotizadorseguros hacia masivo_cotizador_seguro';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $chunkSize = max((int) $this->option('chunk'), 1000);
        $totalRead = 0;
        $totalProcessed = 0;
        $startedAt = now();

        try {
            DB::connection('mysql_masivo')
                ->table('vwcotizadorseguros')
                ->whereRaw('DATE(FROM_UNIXTIME(COALESCE(fechaVenta, UNIX_TIMESTAMP(DATE_SUB(NOW(), INTERVAL 1 DAY))))) < CURDATE()')
                ->orderByRaw('COALESCE(fechaVenta, 0)')
                ->orderByRaw('COALESCE(id, \'\')')
                ->chunk($chunkSize, function (Collection $rows) use (&$totalRead, &$totalProcessed, $startedAt) {
                    $data = [];

                    foreach ($rows as $row) {
                        $totalRead++;
                        $data[] = $this->mapMasivoRow($row, $startedAt);
                    }

                    if ($data === []) {
                        return;
                    }

                    DB::table('masivo_cotizador_seguro')->insert($data);

                    $totalProcessed += count($data);
                    $this->info("Procesados: {$totalProcessed}");
                });

            
            Log::channel('masivo_cotizador_seguro')
                ->info('Carga inicial finalizada', [
                        'Total leidos' => $totalRead,
                        'Total procesados' => $totalProcessed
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
