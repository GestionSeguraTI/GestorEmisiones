<?php

namespace App\Services;

use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use Illuminate\Support\Facades\DB;

class PaymentOrderWorkflowService
{
    public function stage1Requirements(): array
    {
        return [
            'min_pdf' => 1,
            'min_xml_ok' => 1,
            'allow_xml_warning' => false,
        ];
    }

    public function maybeAutoAdvanceFromDraft(PaymentOrder $po, ?int $userId = null): void
    {
        $po->refresh();
        if ($po->status !== 'DRAFT') return;

        if (blank($po->supplier_ruc) || blank($po->supplier_name)) return;

        $minPdf = 1;
        $minXmlOk = 1;

        // ✅ STAGE CORRECTO
        $pdfCount = $po->files()->where('stage', 'STAGE_1_CONTAB_DOCS')->where('type', 'pdf')->count();
        if ($pdfCount < $minPdf) return;

        $xmlOk = $po->xmlDocuments()->where('parse_status', 'ok')->count();
        $xmlPending = $po->xmlDocuments()->where('parse_status', 'pending')->count();
        $xmlError = $po->xmlDocuments()->where('parse_status', 'error')->count();

        if ($xmlOk < $minXmlOk) return;
        if ($xmlPending > 0) return;
        if ($xmlError > 0) return;

        DB::transaction(function () use ($po, $userId) {
            $po->update(['status' => 'STAGE_1_CONTAB_DOCS']);

            PaymentOrderLog::create([
                'payment_order_id' => $po->id,
                'user_id' => $userId,
                'event' => 'auto_transition',
                'comment' => 'Auto avance: Stage 1 completo (PDF+XML OK)',
                'meta' => [
                    'from' => 'DRAFT',
                    'to' => 'STAGE_1_CONTAB_DOCS',
                ],
            ]);
        });
    }
}
