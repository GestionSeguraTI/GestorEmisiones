<?php

namespace App\Console\Commands;

use App\Services\CrediVehiculos\QuotationService;
use Illuminate\Console\Command;

class ExpireInactiveCrediVehiculosQuotations extends Command
{
    protected $signature = 'credivehiculos:expire-inactive-quotations';

    protected $description = 'Caduca las cotizaciones de CrediVehículos sin actividad dentro del plazo configurado';

    public function handle(QuotationService $quotations): int
    {
        $expired = $quotations->expireInactive();

        $this->info("Cotizaciones caducadas: {$expired}");

        return self::SUCCESS;
    }
}
