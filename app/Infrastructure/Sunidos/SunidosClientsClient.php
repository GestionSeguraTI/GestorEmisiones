<?php

namespace App\Infrastructure\Sunidos;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SunidosClientsClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $saveClientPath,
        private readonly int $timeout,
        private readonly int $retryTimes,
        private readonly int $retrySleepMs,
        private readonly bool|string $tlsVerify,
        private readonly SunidosTokenService $tokenService,
    ) {}

    public static function make(): self
    {
        return new self(
            baseUrl: (string) config('services.sunidos.base_url'),
            saveClientPath: (string) config('services.sunidos.save_client_path', '/guardar_cliente'),
            timeout: (int) config('services.sunidos.timeout', 15),
            retryTimes: (int) config('services.sunidos.retry_times', 2),
            retrySleepMs: (int) config('services.sunidos.retry_sleep_ms', 300),
            tlsVerify: config('services.sunidos.tls_verify', true),
            tokenService: SunidosTokenService::make(),
        );
    }

    /**
     * @param  array<int, array<string, int|string>>  $clients
     * @return array{status: int, body: array<string, mixed>}
     */
    public function saveClients(array $clients): array
    {
        $this->ensureConfigured();

        $response = $this->post($clients, $this->tokenService->getAccessToken());

        if ($response->status() === 401) {
            $this->tokenService->forgetAccessToken();
            $response = $this->post(
                $clients,
                $this->tokenService->getAccessToken(refresh: true),
            );
        }

        return [
            'status' => $response->status(),
            'body'   => $this->decodeJsonResponse($response),
        ];
    }

    private function post(array $clients, string $token): Response
    {
        return $this->baseRequest()
            ->withToken($token)
            ->post($this->normalizePath($this->saveClientPath), $clients);
    }

    private function baseRequest(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['verify' => $this->tlsVerify])
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, $this->retrySleepMs);
    }

    private function ensureConfigured(): void
    {
        if (blank($this->baseUrl)) {
            throw new RuntimeException('Sunidos base URL is not configured.');
        }
    }

    private function normalizePath(string $path): string
    {
        return '/'.ltrim($path, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonResponse(Response $response): array
    {
        $decoded = $response->json();

        if (is_array($decoded)) {
            return $decoded;
        }

        $body = trim($response->body());

        return $body === '' ? [] : ['raw_response' => $body];
    }
}
