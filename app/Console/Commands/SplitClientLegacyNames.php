<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SplitClientLegacyNames extends Command
{
    protected $signature = 'clients:split-legacy-names
                            {--dry-run : Recorre y muestra el recuento sin guardar}
                            {--chunk=200 : Tamaño del lote}';

    protected $description = 'Alias: parte names históricos. Usa clients:hydrate-legacy --only=names';

    public function handle(): int
    {
        return $this->call('clients:hydrate-legacy', [
            '--dry-run' => $this->option('dry-run'),
            '--chunk' => $this->option('chunk'),
            '--only' => 'names',
        ]);
    }
}
