<?php

namespace App\Events\Crm;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se emite cuando una oportunidad CRM pasa realmente a slug "finalizado".
 * Transporta solo el ID; el Listener/Service carga el estado autoritativo.
 */
class OpportunityFinalized
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $opportunityId
    ) {}
}
