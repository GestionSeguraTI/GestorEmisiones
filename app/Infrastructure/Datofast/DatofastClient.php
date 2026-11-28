<?php

namespace App\Infrastructure\Datofast;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class DatofastClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly int $timeout,
    ) {}

    public static function make(): self
    {
        return new self(
            baseUrl: config('services.datofast.base_url'),
            username: config('services.datofast.username'),
            password: config('services.datofast.password'),
            timeout: (int) config('services.datofast.timeout', 15),
        );
    }

    /**
     * GET /personas/{cedula}
     */
    public function getPersona(string $cedula): array
    {
        $base = rtrim($this->baseUrl, '/').'/';
        $path = ltrim($cedula, '/'); // solo la cédula

        $response = Http::baseUrl($base)
            ->timeout($this->timeout)
            ->acceptJson()
            ->withBasicAuth($this->username, $this->password)
            ->retry(2, 300)
            ->get($path);

        logger()->info('DatoFast CALLED', [
            'effective_url' => (string) $response->effectiveUri(),
            'status' => $response->status(),
            'body' => $response->json(),
        ]);

        if ($response->status() === 404) {
            return [];
        }

        $response->throw();

        return $response->json() ?? [];
    }

}
