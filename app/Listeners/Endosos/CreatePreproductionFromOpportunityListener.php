<?php

namespace App\Listeners\Endosos;

use App\Events\Crm\OpportunityFinalized;
use App\Services\Endosos\EndosoFromCrmOpportunityService;
use Illuminate\Support\Facades\Log;
use Throwable;

class CreatePreproductionFromOpportunityListener
{
    public function __construct(
        private readonly EndosoFromCrmOpportunityService $service
    ) {}

    public function handle(OpportunityFinalized $event): void
    {
        try {
            $this->service->generateFromOpportunity($event->opportunityId);
        } catch (Throwable $e) {
            Log::error('Endosos: no se pudo precargar la preproducción desde la oportunidad CRM.', [
                'opportunity_id' => $event->opportunityId,
                'exception' => $e,
            ]);
        }
    }
}
