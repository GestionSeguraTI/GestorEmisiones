<?php

namespace App\Listeners;

use App\Events\RefundRequestSettled;
use App\Mail\RefundRequestSettledNotification;
use App\Services\RefundRequestLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendRefundRequestSettledNotification
{
    public function __construct(private RefundRequestLogService $logs) {}

    public function handle(RefundRequestSettled $event): void
    {
        $refund = $this->findRefund($event->refundId);
        $mail = $refund ? new RefundRequestSettledNotification($refund) : null;

        if (! $mail || ! $refund->requesting_executive_email) {
            if ($mail) {
                $this->logs->record($event->refundId, 'settled', null, $mail->subjectLine(), $mail->bodyHtml(), 'error', 'El ejecutivo no tiene correo configurado.');
            }
            return;
        }

        $loggedUserEmail = auth()->user()?->email;
        $recipientsForLog = $refund->requesting_executive_email;

        try {
            $pendingMail = Mail::to($refund->requesting_executive_email);

            if ($loggedUserEmail && strcasecmp($loggedUserEmail, $refund->requesting_executive_email) !== 0) {
                $pendingMail->cc($loggedUserEmail);
                $recipientsForLog .= " (CC: {$loggedUserEmail})";
            }

            $pendingMail->queue($mail);
            $this->logs->record($event->refundId, 'settled', $recipientsForLog, $mail->subjectLine(), $mail->bodyHtml(), 'enviado');
        } catch (Throwable $exception) {
            $this->logs->record($event->refundId, 'settled', $recipientsForLog, $mail->subjectLine(), $mail->bodyHtml(), 'error', $exception->getMessage());
        }
    }

    private function findRefund(int $refundId): ?object
    {
        return DB::table('refund_requests as r')
            ->leftJoin('proveedores as p', 'p.id', '=', 'r.insurer_id')
            ->leftJoin('executives as e', 'e.id', '=', 'r.requesting_executive_id')
            ->leftJoin('executives as legacy_e', 'legacy_e.name', '=', 'r.requesting_executive')
            ->where('r.id', $refundId)
            ->select(
                'r.*',
                'p.name as proveedor_name',
                DB::raw('COALESCE(e.email, legacy_e.email) as requesting_executive_email')
            )
            ->first();
    }
}
