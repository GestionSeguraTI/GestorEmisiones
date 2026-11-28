<?php

namespace App\Services\CrediVehiculos;

use App\Infrastructure\Sunidos\SunidosClientsClient;
use App\Models\Client;
use App\Models\CrediVehiculos\Quotation;
use App\Models\Integrations\ClientInsurerReference;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncQuotationClientsToSiseService
{
    private const SERVICE = 'guardar_cliente';

    private const STATUS_SUCCESS = 'success';

    private const STATUS_PARTIAL = 'partial';

    private const STATUS_ERROR = 'error';

    public function __construct(
        private readonly SiseClientPayloadMapper $mapper,
    ) {}

    /**
     * @return array{sent: bool, status: string, message: string, results: array<int, mixed>}
     */
    public function sync(Quotation $quotation, ?User $user = null): array
    {
        $currentStatus = $this->status($quotation);

        if ($currentStatus['sent']) {
            return $currentStatus;
        }

        $startedTimer = microtime(true);
        $insurerId = $this->insurerId();
        $payload = null;
        $response = null;
        $httpStatus = null;

        try {
            Proveedor::query()->findOrFail($insurerId);

            $clients = $this->quotationClients($quotation);
            $payload = $clients
                ->map(fn (Client $client) => $this->mapper->map($client))
                ->values()
                ->all();

            $apiResponse = SunidosClientsClient::make()->saveClients($payload);
            $httpStatus = $apiResponse['status'];
            $response = $apiResponse['body'];
            $results = is_array($response['resultados'] ?? null)
                ? $response['resultados']
                : [];

            $sent = $httpStatus >= 200 && $httpStatus < 300
            ? $this->storeMissingReferences($quotation, $clients, $results, $insurerId)
            : false;

            $successful = $httpStatus >= 200 && $httpStatus < 300
                ? collect($results)->filter(fn ($result) => $this->isSuccessfulResult($result))->count()
                : 0;

            // dd($sent, $successful, $results);
            $status = $sent
                ? self::STATUS_SUCCESS
                : ($successful > 0 ? self::STATUS_PARTIAL : self::STATUS_ERROR);
            $message = $this->responseMessage($status, $response, $results);

            $this->logConsumption(
                quotation: $quotation,
                user: $user,
                insurerId: $insurerId,
                startedTimer: $startedTimer,
                status: $status,
                requestPayload: $payload,
                responsePayload: $response,
                httpStatus: $httpStatus,
                error: $status === self::STATUS_SUCCESS ? null : $message,
            );

            return [
                'sent'    => $sent,
                'status'  => $status,
                'message' => $message,
                'results' => $results,
            ];
        } catch (Throwable $exception) {
            $message = $exception->getMessage();

            $this->logConsumption(
                quotation: $quotation,
                user: $user,
                insurerId: $insurerId,
                startedTimer: $startedTimer,
                status: self::STATUS_ERROR,
                requestPayload: $payload,
                responsePayload: $response,
                httpStatus: $httpStatus,
                error: $message,
            );

            return [
                'sent'    => false,
                'status'  => self::STATUS_ERROR,
                'message' => $message,
                'results' => [],
            ];
        }
    }

    /**
     * @return array{sent: bool, status: string, message: string, results: array<int, mixed>}
     */
    public function status(Quotation $quotation): array
    {
        $progress = $this->referenceProgress($quotation, $this->insurerId());
        $sent = $progress['total'] > 0 && $progress['synced'] === $progress['total'];
        $partial = ! $sent && $progress['synced'] > 0;

        return [
            'sent'    => $sent,
            'status'  => $sent ? self::STATUS_SUCCESS : ($partial ? self::STATUS_PARTIAL : 'pending'),
            'message' => $sent
                ? 'Clientes enviados correctamente a SISE.'
                : ($partial
                    ? 'Algunos clientes fueron enviados. Puedes reintentar los pendientes.'
                    : 'Los clientes todavía no han sido enviados a SISE.'),
            'results' => [],
        ];
    }

    /**
     * @return Collection<int, Client>
     */
    private function quotationClients(Quotation $quotation): Collection
    {
        $quotation->loadMissing([
            'owner.identificationType',
            'owner.maritalStatus',
            'owner.gender',
            'owner.residenceProvince.country',
            'owner.residenceCity',
            'owner.birthCountry',
            'owner.birthCity',
            'payer.identificationType',
            'payer.maritalStatus',
            'payer.gender',
            'payer.residenceProvince.country',
            'payer.residenceCity',
            'payer.birthCountry',
            'payer.birthCity',
        ]);

        return collect([$quotation->owner, $quotation->payer])
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @param  array<int, mixed>  $results
     */
    private function storeMissingReferences(
        Quotation $quotation,
        Collection $clients,
        array $results,
        int $insurerId,
    ): bool {

        $clientsByIdentification = $clients->keyBy(
            fn (Client $client) => (string) $client->identification
        );

        foreach ($results as $result) {
            /*if (! $this->isSuccessfulResult($result)) {
                continue; BPB
            }*/

            $client = $clientsByIdentification->get((string) ($result['i_cliIdentificacion'] ?? ''));

            if (! $client) {
                continue;
            }
            ClientInsurerReference::query()->firstOrCreate(
                [
                    'client_id'  => $client->id,
                    'insurer_id' => $insurerId,
                ],
                ['remote_id' => (string) $result['datos']['cliCodigoCore']],
            );
        }

        $progress = $this->referenceProgress($quotation, $insurerId);

        return $progress['total'] > 0 && $progress['synced'] === $progress['total'];
    }

    /**
     * @return array{total: int, synced: int}
     */
    private function referenceProgress(Quotation $quotation, int $insurerId): array
    {
        $clientIds = collect([$quotation->owner_id, $quotation->payer_id])
            ->filter()
            ->unique()
            ->values();

        if ($clientIds->isEmpty()) {
            return ['total' => 0, 'synced' => 0];
        }

        $referenceCount = ClientInsurerReference::query()
            ->where('insurer_id', $insurerId)
            ->whereIn('client_id', $clientIds)
            ->count();

        return [
            'total'  => $clientIds->count(),
            'synced' => $referenceCount,
        ];
    }

    private function isSuccessfulResult(mixed $result): bool
    {
        return is_array($result)
            && filter_var($result['estado'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && filled($result['cod_aseg'] ?? null);
    }

    /**
     * @param  array<int, mixed>  $results
     */
    private function responseMessage(string $status, array $response, array $results): string
    {
        if ($status === self::STATUS_SUCCESS) {
            return 'Clientes enviados correctamente a SISE.';
        }

        foreach (['mensaje', 'message', 'detail'] as $key) {
            if (is_string($response[$key] ?? null) && $response[$key] !== '') {
                return $response[$key];
            }
        }

        $messages = collect($results)
            ->filter(fn ($result) => is_array($result) && ! $this->isSuccessfulResult($result))
            ->pluck('mensaje')
            ->filter()
            ->unique()
            ->implode(' ');

        return $messages !== ''
            ? $messages
            : 'SISE no confirmó el registro de todos los clientes.';
    }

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
                .'/'.ltrim((string) config('services.sunidos.save_client_path'), '/'),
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
