<?php

namespace App\Console\Commands;

use App\Mail\MasivoEndosoVencimientoNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MasivoEndosoVencimientoNotificar extends Command
{
    protected $signature = 'app:masivo-endoso-vencimiento-notificar
                            {--targetMonth=2 : Meses a sumar desde el mes actual}';

    protected $description = 'Genera y envía el reporte de endosos por caducar';

    private const LOG_CHANNEL = 'masivo_endoso_vencimiento';

    private const COLUMNS = [
        'identificacion',
        'apellidos',
        'nombres',
        'email',
        'celular',
        'direccion',
        'fechaInicioVigencia',
        'fechaFinVigencia',
        'agencia',
        'ramo',
        'aseguradora',
    ];

    public function handle(): int
    {
        $targetMonthOption = (string) $this->option('targetMonth');

        if (! ctype_digit($targetMonthOption)) {
            $this->error('El valor de --targetMonth debe ser un entero no negativo.');
            return self::INVALID;
        }

        $targetMonth = (int) $targetMonthOption;
        $targetDate = now()->startOfMonth()->addMonths($targetMonth);
        $startDate = $targetDate->copy()->startOfMonth();
        $endDate = $targetDate->copy()->endOfMonth();
        $period = $targetDate->format('Ym');
        $logContext = [
            'targetMonth' => $targetMonth,
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ];

        try {
            $rows = DB::connection('mysql_masivo')
                ->table('vwventasendosos')
                ->select(self::COLUMNS)
                ->whereBetween('fechaFinVigencia', [
                    $startDate->toDateString(),
                    $endDate->toDateString(),
                ])
                ->get();

            $total = $rows->count();

            if ($total === 0) {
                Log::channel(self::LOG_CHANNEL)->info('No hay endosos por caducar.', [
                    ...$logContext,
                    'total' => 0,
                ]);
                $this->info('No hay datos para el periodo consultado.');
                return self::SUCCESS;
            }

            $attachmentName = "EndosoPorCaducar_{$period}.csv";
            $attachmentPath = storage_path("app/{$attachmentName}");

            $handle = fopen($attachmentPath, 'wb');
            if ($handle === false) {
                throw new \RuntimeException("No se pudo crear {$attachmentPath}.");
            }

            try {
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, self::COLUMNS, ';');

                foreach ($rows as $row) {
                    fputcsv($handle, array_map(
                        fn (string $column): mixed => $row->{$column},
                        self::COLUMNS
                    ), ';');
                }
            } finally {
                fclose($handle);
            }

            $recipients = $this->recipients();
            if ($recipients === []) {
                throw new \RuntimeException('No hay destinatarios configurados en MASIVO_ENDOSO_DESTINATARIOS.');
            }

            Mail::to($recipients)->send(new MasivoEndosoVencimientoNotification(
                targetMonth: $period,
                startDate: $startDate->toDateString(),
                endDate: $endDate->toDateString(),
                attachmentPath: $attachmentPath,
                attachmentName: $attachmentName,
                total: $total,
            ));

            Log::channel(self::LOG_CHANNEL)->info('Reporte enviado correctamente.', [
                ...$logContext,
                'total' => $total,
                'recipients_count' => count($recipients),
                'attachment' => $attachmentName,
            ]);
            $this->info("Reporte enviado: {$total} registros.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::channel(self::LOG_CHANNEL)->error('Error al generar o enviar el reporte.', [
                ...$logContext,
                'error' => $e->getMessage(),
            ]);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if (isset($attachmentPath) && is_file($attachmentPath)) {
                unlink($attachmentPath);
            }
        }
    }

    /** @return array<int, string> */
    private function recipients(): array
    {
        return collect(preg_split('/[,;]+/', (string) config('masivo.endoso_destinatarios', '')) ?: [])
            ->map(fn (string $recipient): string => trim($recipient))
            ->filter(fn (string $recipient): bool => filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }
}
