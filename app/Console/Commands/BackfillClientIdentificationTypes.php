<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class BackfillClientIdentificationTypes extends Command
{
    protected $signature = 'clients:backfill-identification-types
                            {--dry-run : Recorre y muestra el recuento sin guardar}
                            {--chunk=500 : Tamaño del lote}';

    protected $description = 'Alias: asigna identification_type_id y person_type_id. Usa clients:hydrate-legacy --only=types';

    public function handle(): int
    {
        return $this->call('clients:hydrate-legacy', [
            '--dry-run' => $this->option('dry-run'),
            '--chunk' => $this->option('chunk'),
            '--only' => 'types',
        ]);
    }
}
