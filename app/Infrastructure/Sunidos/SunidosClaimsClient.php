<?php

namespace App\Infrastructure\Sunidos;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use UnexpectedValueException;

class SunidosClaimsClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $claimsPath,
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
            claimsPath: (string) config('services.sunidos.claims_path', '/consultar-siniestros-clientes'),
            timeout: (int) config('services.sunidos.timeout', 15),
            retryTimes: (int) config('services.sunidos.retry_times', 2),
            retrySleepMs: (int) config('services.sunidos.retry_sleep_ms', 300),
            tlsVerify: config('services.sunidos.tls_verify', true),
            tokenService: SunidosTokenService::make(),
        );
    }

    public function consultClaims(
        int $tipoFecha,
        DateTimeInterface|string $fechaDesde,
        DateTimeInterface|string $fechaHasta,
        array $extraQuery = []
    ): array {
        $this->ensureConfigured();

        $query = array_merge($extraQuery, [
            'tipo_fecha'  => $tipoFecha,
            'fecha_desde' => $this->normalizeDate($fechaDesde, 'fecha_desde'),
            'fecha_hasta' => $this->normalizeDate($fechaHasta, 'fecha_hasta'),
        ]);

        $response = $this->authenticatedRequest($this->tokenService->getAccessToken())
            ->get($this->normalizePath($this->claimsPath), $query);

        if ($response->status() === 401) {
            $this->tokenService->forgetAccessToken();

            $response = $this->authenticatedRequest($this->tokenService->getAccessToken(refresh: true))
                ->get($this->normalizePath($this->claimsPath), $query);
        }

        $response->throw();

        return $this->decodeJsonResponse($response, 'Sunidos claims response');
    }

    protected function authenticatedRequest(string $token): PendingRequest
    {
        return $this->baseRequest()->withToken($token);
    }

    protected function baseRequest(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['verify' => $this->tlsVerify])
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, $this->retrySleepMs);
    }

    protected function normalizeDate(DateTimeInterface|string $value, string $field): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Ymd');
        }

        $value = trim($value);

        if (preg_match('/^\d{8}$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return str_replace('-', '', $value);
        }

        try {
            return CarbonImmutable::parse($value)->format('Ymd');
        } catch (\Throwable $exception) {
            throw new RuntimeException("Invalid {$field} value [{$value}] for Sunidos claims query.", previous: $exception);
        }
    }

    protected function normalizePath(string $path): string
    {
        return '/'.ltrim($path, '/');
    }

    protected function ensureConfigured(): void
    {
        if (blank($this->baseUrl)) {
            throw new RuntimeException('Sunidos base URL is not configured.');
        }
    }

    protected function decodeJsonResponse(Response $response, string $context): array
    {
        $decoded = $response->json();

        if (is_array($decoded)) {
            return $decoded;
        }

        $body = trim($response->body());

        if ($body === '') {
            return [];
        }

        throw new UnexpectedValueException("{$context} was not valid JSON.");
    }
}
