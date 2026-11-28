<?php

namespace App\Infrastructure\Sunidos;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use UnexpectedValueException;

class SunidosTokenService
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $tokenPath,
        private readonly string $username,
        private readonly string $password,
        private readonly ?string $bootstrapBearerToken,
        private readonly int $timeout,
        private readonly int $retryTimes,
        private readonly int $retrySleepMs,
        private readonly bool|string $tlsVerify,
        private readonly string $tokenCacheKey,
        private readonly int $tokenTtlFallback,
    ) {}

    public static function make(): self
    {
        return new self(
            baseUrl: (string) config('services.sunidos.base_url'),
            tokenPath: (string) config('services.sunidos.token_path', '/api/token/'),
            username: (string) config('services.sunidos.username'),
            password: (string) config('services.sunidos.password'),
            bootstrapBearerToken: config('services.sunidos.bootstrap_bearer_token'),
            timeout: (int) config('services.sunidos.timeout', 15),
            retryTimes: (int) config('services.sunidos.retry_times', 2),
            retrySleepMs: (int) config('services.sunidos.retry_sleep_ms', 300),
            tlsVerify: config('services.sunidos.tls_verify', true),
            tokenCacheKey: (string) config('services.sunidos.token_cache_key', 'sunidos:claims:access_token'),
            tokenTtlFallback: (int) config('services.sunidos.token_ttl_fallback', 3300),
        );
    }

    public function getAccessToken(bool $refresh = false): string
    {
        $this->ensureConfigured();

        if (! $refresh) {
            $cached = Cache::get($this->tokenCacheKey);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $payload = $this->requestTokenPayload();
        $token = $this->extractAccessToken($payload);
        $ttl = max(60, $this->resolveTokenTtl($token, $payload));

        Cache::put($this->tokenCacheKey, $token, now()->addSeconds($ttl));

        return $token;
    }

    public function forgetAccessToken(): void
    {
        Cache::forget($this->tokenCacheKey);
    }

    protected function requestTokenPayload(): array
    {
        $response = $this->tokenRequest()->post($this->normalizePath($this->tokenPath), [
            'username' => $this->username,
            'password' => $this->password,
        ]);

        $response->throw();

        return $this->decodeJsonResponse($response, 'Sunidos token response');
    }

    protected function tokenRequest(): PendingRequest
    {
        $request = $this->baseRequest()->asForm();

        if (filled($this->bootstrapBearerToken)) {
            $request = $request->withToken($this->bootstrapBearerToken);
        }

        return $request;
    }

    protected function baseRequest(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['verify' => $this->tlsVerify])
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry($this->retryTimes, $this->retrySleepMs);
    }

    protected function ensureConfigured(): void
    {
        if (blank($this->baseUrl)) {
            throw new RuntimeException('Sunidos base URL is not configured.');
        }

        if (blank($this->username) || blank($this->password)) {
            throw new RuntimeException('Sunidos credentials are not configured.');
        }
    }

    protected function normalizePath(string $path): string
    {
        return '/'.ltrim($path, '/');
    }

    protected function extractAccessToken(array $payload): string
    {
        foreach (['access', 'access_token', 'token'] as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        throw new UnexpectedValueException('Sunidos token response did not contain an access token.');
    }

    protected function resolveTokenTtl(string $token, array $payload): int
    {
        $expiresIn = $payload['expires_in'] ?? null;

        if (is_numeric($expiresIn)) {
            return max(60, ((int) $expiresIn) - 60);
        }

        $expiresAt = $this->extractJwtExpiration($token);

        if ($expiresAt !== null) {
            return max(60, $expiresAt - now()->timestamp - 60);
        }

        return max(60, $this->tokenTtlFallback);
    }

    protected function extractJwtExpiration(string $token): ?int
    {
        $segments = explode('.', $token);

        if (count($segments) < 2) {
            return null;
        }

        $payload = $segments[1];
        $remainder = strlen($payload) % 4;

        if ($remainder > 0) {
            $payload .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($payload, '-_', '+/'), true);

        if ($decoded === false) {
            return null;
        }

        $data = json_decode($decoded, true);

        if (! is_array($data) || ! isset($data['exp']) || ! is_numeric($data['exp'])) {
            return null;
        }

        return (int) $data['exp'];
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
