<?php

namespace App\Console\Commands;

use App\Services\PreNotificationClientMigrationService;
use Illuminate\Console\Command;
use Throwable;

class MigratePreNotificationsToClients extends Command
{
    protected $signature = 'pre-notifications:migrate-clients
        {--from-id=27 : Procesa solo pre_notifications con id mayor al indicado}
        {--chunk=200 : Tamaño de chunk para procesar registros}';

    protected $description = 'Migra datos de pre_notifications hacia clients y sincroniza user_id/client_id relacionados.';

    public function handle(PreNotificationClientMigrationService $service): int
    {
        $fromIdOpt = $this->option('from-id');
        $chunkOpt = $this->option('chunk');

        if (! ctype_digit((string) $fromIdOpt)) {
            $this->error('El valor de --from-id debe ser un entero no negativo.');
            return self::INVALID;
        }

        if (! ctype_digit((string) $chunkOpt) || (int) $chunkOpt < 1) {
            $this->error('El valor de --chunk debe ser un entero mayor a 0.');
            return self::INVALID;
        }

        $fromId = (int) $fromIdOpt;
        $chunkSize = (int) $chunkOpt;

        $this->line('Iniciando migración pre_notifications -> clients');
        $this->line("Parámetros: from-id > {$fromId}, chunk = {$chunkSize}");

        try {
            $summary = $service->migrate(
                $fromId,
                $chunkSize,
                function (string $level, string $message): void {
                    if ($level === 'error') {
                        $this->error($message);
                        return;
                    }

                    if ($level === 'warn') {
                        $this->warn($message);
                        return;
                    }

                    $this->line($message);
                }
            );
        } catch (Throwable $e) {
            $this->error('Fallo inesperado durante la migración: '.$e->getMessage());
            return self::FAILURE;
        }

        $this->newLine();
        $this->table(
            [
                'from_id',
                'chunk_size',
                'total_scanned',
                'total_processed',
                'skipped_invalid_document',
                'clients_created',
                'clients_reused',
                'clients_updated',
                'pre_notifications_updated',
                'cases_updated',
                'duplicate_client_documents',
                'errors',
            ],
            [[
                $summary['from_id'] ?? 0,
                $summary['chunk_size'] ?? 0,
                $summary['total_scanned'] ?? 0,
                $summary['total_processed'] ?? 0,
                $summary['skipped_invalid_document'] ?? 0,
                $summary['clients_created'] ?? 0,
                $summary['clients_reused'] ?? 0,
                $summary['clients_updated'] ?? 0,
                $summary['pre_notifications_updated'] ?? 0,
                $summary['cases_updated'] ?? 0,
                $summary['duplicate_client_documents'] ?? 0,
                $summary['errors'] ?? 0,
            ]]
        );

        $this->line('Inicio: '.($summary['started_at'] ?? '-'));
        $this->line('Fin: '.($summary['finished_at'] ?? '-'));

        if (($summary['errors'] ?? 0) > 0) {
            $this->warn('Migración finalizada con errores parciales. Revisa logs para detalle.');
            return self::FAILURE;
        }

        $this->info('Migración completada correctamente.');

        return self::SUCCESS;
    }
}
