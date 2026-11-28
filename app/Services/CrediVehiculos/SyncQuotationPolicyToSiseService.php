<?php

namespace App\Services\CrediVehiculos;

use App\Infrastructure\Sunidos\SunidosPoliciesClient;
use App\Models\CrediVehiculos\Quotation;
use App\Models\Integrations\ClientInsurerReference;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncQuotationPolicyToSiseService
{
    private const SERVICE = 'integracion_poliza';

    public function __construct(
        private readonly SisePolicyPayloadMapper $mapper,
    ) {}

    /**
     * @return array{sent: bool, status: string, message: string, results: array<int, mixed>, policy_response: array<string, mixed>}
     */
    public function sync(Quotation $quotation, ?User $user = null): array
    {
        $startedTimer = microtime(true);
        $insurerId = $this->insurerId();
        $payload = null;
        $response = null;
        $httpStatus = null;

        try {
            Proveedor::query()->findOrFail($insurerId);

            [$ownerRemoteId, $payerRemoteId] = $this->clientRemoteIds($quotation, $insurerId);
            $payload = $this->mapper->map($quotation, $ownerRemoteId, $payerRemoteId);
            // dd($payload);
            $apiResponse = SunidosPoliciesClient::make()->integrate($payload);
            $httpStatus = $apiResponse['status'];
            $response = $apiResponse['body'];
            $sent = $this->isSuccessfulResponse($httpStatus, $response);
            $message = $this->responseMessage($sent, $response);

            $this->logConsumption(
                quotation: $quotation,
                user: $user,
                insurerId: $insurerId,
                startedTimer: $startedTimer,
                status: $sent ? 'success' : 'error',
                requestPayload: $payload,
                responsePayload: $response,
                httpStatus: $httpStatus,
                error: $sent ? null : $message,
            );

            return [
                'sent'            => $sent,
                'status'          => $sent ? 'success' : 'error',
                'message'         => $message,
                'results'         => [],
                'policy_response' => $response,
            ];
        } catch (Throwable $exception) {
            $message = $exception->getMessage();

            $this->logConsumption(
                quotation: $quotation,
                user: $user,
                insurerId: $insurerId,
                startedTimer: $startedTimer,
                status: 'error',
                requestPayload: $payload,
                responsePayload: $response,
                httpStatus: $httpStatus,
                error: $message,
            );

            return [
                'sent'            => false,
                'status'          => 'error',
                'message'         => $message,
                'results'         => [],
                'policy_response' => [],
            ];
        }
    }

    /**
     * @return array{string, string}
     */
    private function clientRemoteIds(Quotation $quotation, int $insurerId): array
    {
        $references = ClientInsurerReference::query()
            ->where('insurer_id', $insurerId)
            ->whereIn('client_id', [$quotation->owner_id, $quotation->payer_id])
            ->pluck('remote_id', 'client_id');

        $ownerRemoteId = $references->get($quotation->owner_id);
        $payerRemoteId = $references->get($quotation->payer_id);

        if (! is_string($ownerRemoteId) || ! is_string($payerRemoteId)) {
            throw new RuntimeException('No existen referencias SISE para el propietario y el pagador.');
        }

        return [$ownerRemoteId, $payerRemoteId];
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function isSuccessfulResponse(int $httpStatus, array $response): bool
    {
        if ($httpStatus < 200 || $httpStatus >= 300) {
            return false;
        }

        if (! array_key_exists('estado', $response)) {
            return true;
        }

        return filter_var($response['estado'], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function responseMessage(bool $sent, array $response): string
    {
        foreach (['mensaje', 'message', 'detail'] as $key) {
            if (is_string($response[$key] ?? null) && $response[$key] !== '') {
                return $response[$key];
            }
        }

        return $sent
            ? 'Póliza integrada correctamente en SISE.'
            : 'SISE no confirmó la integración de la póliza.';
    }

    /**
     * @param  array<string, mixed>|null  $requestPayload
     * @param  array<string, mixed>|null  $responsePayload
     */
    private function logConsumption(
        Quotation $quotation,
        ?User $user,
        int $insurerId,
        float $startedTimer,
        string $status,
        ?array $requestPayload,
        ?array $responsePayload,
        ?int $httpStatus,
        ?string $error,
    ): void {
        Log::channel('proxy_sunidos')->info('proxy_consumption', [
            'service'    => 'sunidos',
            'operation'  => self::SERVICE,
            'method'     => 'POST',
            'target_url' => rtrim((string) config('services.sunidos.base_url'), '/')
                .'/'.ltrim((string) config('services.sunidos.policy_path'), '/'),
            'quotation_id'     => $quotation->id,
            'insurer_id'       => $insurerId,
            'user_id'          => $user?->id,
            'client_ids'       => collect([$quotation->owner_id, $quotation->payer_id])->unique()->values()->all(),
            'status'           => $httpStatus,
            'result_status'    => $status,
            'duration_ms'      => round((microtime(true) - $startedTimer) * 1000, 2),
            'request_payload'  => $requestPayload,
            'response_payload' => $responsePayload,
            'error'            => $error,
        ]);
    }

    private function insurerId(): int
    {
        return (int) config('services.sunidos.insurer_id', 3);
    }
}
