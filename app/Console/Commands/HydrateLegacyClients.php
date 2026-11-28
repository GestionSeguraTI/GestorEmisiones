<?php

namespace App\Console\Commands;

use App\Services\ClientLegacyHydrationService;
use Illuminate\Console\Command;

class HydrateLegacyClients extends Command
{
    protected $signature = 'clients:hydrate-legacy
                            {--dry-run : Recorre y muestra el recuento sin guardar}
                            {--chunk=200 : Tamaño del lote}
                            {--only=all : all, names o types}';

    protected $description = 'Hidrata clientes: corta name en 4 campos y asigna identification_type_id / person_type_id';

    public function handle(ClientLegacyHydrationService $hydrator): int
    {
        $only = strtolower((string) $this->option('only'));
        $steps = match ($only) {
            'names' => [ClientLegacyHydrationService::STEP_NAMES],
            'types' => [ClientLegacyHydrationService::STEP_TYPES],
            'all' => [
                ClientLegacyHydrationService::STEP_TYPES,
                ClientLegacyHydrationService::STEP_NAMES,
            ],
            default => null,
        };

        if ($steps === null) {
            $this->error('Usa --only=all, --only=names o --only=types.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $previews = [];

        $stats = $hydrator->processAll(
            dryRun: $dryRun,
            chunk: max(1, (int) $this->option('chunk')),
            steps: $steps,
            onChanged: function ($client, array $result) use (&$previews) {
                if (count($previews) >= 15) {
                    return;
                }

                $previews[] = [
                    (string) $client->id,
                    (string) $client->identification,
                    $result['identification_type'] ?? '—',
                    $result['person_kind'] ?? '—',
                    (string) $client->name,
                    $result['names'] ? 'sí' : 'no',
                    $result['types'] ? 'sí' : 'no',
                ];
            },
        );

        if ($previews !== []) {
            $this->table(
                ['id', 'identification', 'doc', 'persona', 'name', 'nombres', 'tipos'],
                $previews,
            );
        }

        $this->table(['paso', 'filas'], [
            ['Con cambios (nombres y/o tipos)', (string) $stats['updated']],
            ['Solo nombres', (string) $stats['names']],
            ['Solo tipos de ID/persona', (string) $stats['types']],
            ['Sin cambios', (string) $stats['skipped']],
        ]);

        $this->info($dryRun
            ? "Simulación: {$stats['updated']} se actualizarían, {$stats['skipped']} sin cambios."
            : "Actualizados: {$stats['updated']}. Sin cambios: {$stats['skipped']}."
        );
        $this->comment('Para un cliente: app(ClientLegacyHydrationService::class)->persist($client);');

        return self::SUCCESS;
    }
}
