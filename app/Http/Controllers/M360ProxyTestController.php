<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class M360ProxyTestController extends Controller
{
    private const HOP_BY_HOP_HEADERS = [
        'host',
        'connection',
        'content-length',
        'transfer-encoding',
        'expect',
        'accept-encoding',
    ];

    public function __invoke(Request $request): Response
    {
        $targetUrl = config('services.m360_test_proxy.url');

        if (blank($targetUrl)) {
            return response()->json([
                'message' => 'M360 proxy target URL is not configured.',
            ], 500);
        }

        $startedAt = microtime(true);

        try {
            $proxiedResponse = Http::withHeaders($this->forwardHeaders($request))
                ->timeout((int) config('services.m360_test_proxy.timeout', 30))
                ->send($request->method(), $targetUrl, [
                    'query' => $request->query(),
                    'body'  => $request->getContent(),
                ]);
        } catch (ConnectionException $exception) {
            $this->logConsumption($request, $targetUrl, $startedAt, null, null, $exception->getMessage());

            report($exception);

            return response()->json([
                'message' => 'M360 proxy could not reach the target service.',
            ], 502);
        }

        $this->logConsumption(
            request: $request,
            targetUrl: $targetUrl,
            startedAt: $startedAt,
            status: $proxiedResponse->status(),
            response: $proxiedResponse->body(),
        );

        return response($proxiedResponse->body(), $proxiedResponse->status())
            ->withHeaders($this->responseHeaders($proxiedResponse->headers()));
    }

    private function forwardHeaders(Request $request): array
    {
        return collect($request->headers->all())
            ->reject(fn (array $value, string $name) => in_array(strtolower($name), self::HOP_BY_HOP_HEADERS, true))
            ->map(fn (array $value) => implode(', ', $value))
            ->all();
    }

    private function responseHeaders(array $headers): array
    {
        return collect($headers)
            ->reject(fn (array $value, string $name) => in_array(strtolower($name), [
                ...self::HOP_BY_HOP_HEADERS,
                'content-encoding',
            ], true))
            ->map(fn (array $value) => implode(', ', $value))
            ->all();
    }

    private function logConsumption(
        Request $request,
        string $targetUrl,
        float $startedAt,
        ?int $status,
        ?string $response,
        ?string $error = null,
    ): void {
        Log::channel('proxy_m_test_360')->info('proxy_consumption', [
            'service'     => 'm360',
            'method'      => $request->method(),
            'path'        => $request->path(),
            'target_url'  => $targetUrl,
            'status'      => $status,
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            'response'    => $response === null ? null : $this->singleLine($response),
            'error'       => $error === null ? null : $this->singleLine($error),
        ]);
    }

    private function singleLine(string $value, int $limit = 4000): string
    {
        $value = preg_replace('/\s+/', ' ', trim($value)) ?? '';

        return mb_strimwidth($value, 0, $limit, '...');
    }
}
