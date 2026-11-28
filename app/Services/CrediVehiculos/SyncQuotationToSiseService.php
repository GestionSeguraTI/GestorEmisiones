<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\User;

class SyncQuotationToSiseService
{
    public function __construct(
        private readonly SyncQuotationClientsToSiseService $clients,
        private readonly SyncQuotationPolicyToSiseService $policy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function sync(Quotation $quotation, ?User $user = null): array
    {
        $clientsResult = $this->clients->sync($quotation, $user);

        if (! $clientsResult['sent']) {
            return array_replace($clientsResult, [
                'message' => 'No se pudo completar guardar_cliente. '.$clientsResult['message'],
                'steps'   => [
                    'clients' => $clientsResult,
                    'policy'  => null,
                ],
            ]);
        }

        $policyResult = $this->policy->sync($quotation, $user);

        return array_replace($policyResult, [
            'results' => $clientsResult['results'],
            'steps'   => [
                'clients' => $clientsResult,
                'policy'  => $policyResult,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function status(Quotation $quotation): array
    {
        if (! $quotation->exists) {
            return $this->pendingStatus();
        }

        $quotation->loadMissing('status:id,slug');
        $status = $quotation->status?->slug;
        $latestResult = $quotation->logs()
            ->whereIn('event', ['sise_sent', 'sise_failed'])
            ->first();

        if ($status === 'finalizado') {
            return [
                'sent'    => true,
                'status'  => 'success',
                'message' => $latestResult?->metadata['message']
                    ?? 'La cotización fue integrada correctamente en SISE.',
                'results'         => [],
                'policy_response' => [],
            ];
        }

        if ($status === 'pendiente-envio-proveedor') {
            return [
                'sent'    => false,
                'status'  => 'error',
                'message' => $latestResult?->metadata['message']
                    ?? 'No se pudo enviar la cotización a SISE. Puede reintentar el envío.',
                'results'         => [],
                'policy_response' => [],
            ];
        }

        return $this->pendingStatus(
            $status === 'pendiente-respaldo'
                ? 'La cotización requiere los respaldos antes de enviarse a SISE.'
                : 'La cotización está lista para enviarse a SISE.',
        );
    }

    private function pendingStatus(
        string $message = 'La cotización está lista para enviarse a SISE.',
    ): array {
        return [
            'sent'            => false,
            'status'          => 'pending',
            'message'         => $message,
            'results'         => [],
            'policy_response' => [],
        ];
    }
}
