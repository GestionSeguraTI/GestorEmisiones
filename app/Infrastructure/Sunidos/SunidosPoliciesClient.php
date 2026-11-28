<?php

namespace App\Infrastructure\Sunidos;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SunidosPoliciesClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $policyPath,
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
            policyPath: (string) config('services.sunidos.policy_path', '/ws_integracion_poliza'),
            timeout: (int) config('services.sunidos.timeout', 15),
            retryTimes: (int) config('services.sunidos.retry_times', 2),
            retrySleepMs: (int) config('services.sunidos.retry_sleep_ms', 300),
            tlsVerify: config('services.sunidos.tls_verify', true),
            tokenService: SunidosTokenService::make(),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function integrate(array $payload): array
    {
        $this->ensureConfigured();

        $response = $this->post($payload, $this->tokenService->getAccessToken());

        if ($response->status() === 401) {
            $this->tokenService->forgetAccessToken();
            $response = $this->post(
                $payload,
                $this->tokenService->getAccessToken(refresh: true),
            );
        }

        return [
            'status' => $response->status(),
            'body'   => $this->decodeJsonResponse($response),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(array $payload, string $token): Response
    {
        return $this->baseRequest()
            ->withToken($token)
            ->post($this->normalizePath($this->policyPath), $payload);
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
