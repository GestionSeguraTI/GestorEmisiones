<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule
            ->command('credivehiculos:expire-inactive-quotations')
            ->dailyAt('00:15')
            ->withoutOverlapping();

        $syncCron = env('MASIVO_COTIZADOR_SEGUROS_SYNC_CRON');
        $syncChunk = env('MASIVO_COTIZADOR_SEGUROS_SYNC_CHUNK', 1000);
        $syncDaysBack = env('MASIVO_COTIZADOR_SEGUROS_SYNC_DAYS_BACK', 0);

        if ($syncCron) {
            $schedule
                ->command("app:masivo-cotizador-seguros-sync --chunk={$syncChunk} --days-back={$syncDaysBack}")
                ->cron($syncCron)
                ->withoutOverlapping();
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
