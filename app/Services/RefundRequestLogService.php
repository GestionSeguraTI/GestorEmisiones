<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefundRequestLogService
{
    public function record(
        int $refundRequestId,
        string $notificationType,
        ?string $recipient,
        string $subject,
        string $content,
        string $result = 'enviado',
        ?string $errorMessage = null
    ): int {
        return (int) DB::table('refund_request_logs')->insertGetId([
            'refund_request_id' => $refundRequestId,
            'notification_type' => $notificationType,
            'attempted_at' => now(),
            'recipient' => $recipient,
            'message' => json_encode([
                'subject' => $subject,
                'content' => $content,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'result' => $result,
            'error_message' => $errorMessage,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function forRefund(int $refundRequestId): Collection
    {
        return DB::table('refund_request_logs')
            ->where('refund_request_id', $refundRequestId)
            ->orderByDesc('attempted_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (object $log): array {
                return [
                    'id' => (int) $log->id,
                    'notification_type' => $log->notification_type,
                    'attempted_at' => $log->attempted_at,
                    'recipient' => $log->recipient,
                    'message' => is_string($log->message)
                        ? (json_decode($log->message, true) ?: [])
                        : ($log->message ?? []),
                    'result' => $log->result === 'error' ? 'error' : 'enviado',
                    'error_message' => $log->error_message,
                ];
            });
    }
}
