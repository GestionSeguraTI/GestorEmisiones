<?php

namespace App\Services\Endosos;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TandicorpContractClient
{
    public static function redirectDetail(int $status, ?string $location): ?string
    {
        if ($status < 300 || $status > 399) {
            return null;
        }

        $target = strtolower((string) $location);
        if (str_contains($target, '/web/login') || str_contains($target, 'login')) {
            return 'La sesión de Tandicorp venció o no es válida. Renueve la sesión antes de enviar.';
        }

        return 'Tandicorp respondió con una redirección. No se marcó como enviado.';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{ok: bool, status: int, body: array<string, mixed>, raw: string}
     */
    public function postContracts(array $rows): array
    {
        $baseUrl = rtrim((string) config('services.tandicorp.base_url'), '/');
        $sessionId = trim((string) config('services.tandicorp.session_id'));

        if ($baseUrl === '') {
            throw new RuntimeException('No está configurada la URL de Tandicorp.');
        }

        if ($sessionId === '') {
            throw new RuntimeException('No hay sesión Tandicorp configurada. No se envía el endoso.');
        }

        /** @var Response $response */
        $response = Http::timeout((int) config('services.tandicorp.timeout', 30))
            ->acceptJson()
            ->withoutRedirecting()
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Cookie' => 'session_id='.$sessionId,
            ])
            ->post($baseUrl.'/contracts', ['rows' => $rows]);

        $redirectDetail = self::redirectDetail($response->status(), $response->header('Location'));
        if ($redirectDetail !== null) {
            return [
                'ok' => false,
                'status' => $response->status(),
                'body' => ['detail' => $redirectDetail],
                'raw' => '',
            ];
        }

        $raw = $response->body();
        $body = $response->json();

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => is_array($body) ? $body : [],
            'raw' => $raw,
        ];
    }
}
