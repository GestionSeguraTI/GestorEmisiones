<?php

namespace App\Http\Controllers;

use App\Models\InvoiceXmlDocument;
use App\Models\PaymentOrderLog;
use App\Models\PaymentOrderStageFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PaymentOrderStage2Controller extends Controller
{
    /**
     * STAGE_2_APROB_FACTS (Gerencia)
     * - Lista FACTURAS pendientes (approved_at = null)
     * - SOLO de PaymentOrders en STAGE_2_APROB_FACTS
     * - Agrupadas por issuer_ruc (proveedor)
     */
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.approve_facts_stage2'), 403);

        $q = trim($request->string('q')->toString() ?: '');

        $query = InvoiceXmlDocument::query()
            ->where('doc_type', 'FACTURA')
            ->whereIn('parse_status', ['ok', 'warning'])
            ->whereNull('approved_at')
            ->whereHas('paymentOrder', fn ($qq) => $qq->where('status', 'STAGE_2_APROB_FACTS'))
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where(function ($w) use ($q) {
                    $w->where('issuer_name', 'like', "%{$q}%")
                        ->orWhere('issuer_ruc', 'like', "%{$q}%")
                        ->orWhere('receiver_name', 'like', "%{$q}%")
                        ->orWhere('access_key', 'like', "%{$q}%");
                });
            });

        // Si existen campos de "enviado a asistente", excluir los ya enviados.
        if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at')) {
            $query->whereNull('sent_to_assistant_at');
        }

        $docs = $query
            ->orderBy('issuer_ruc')
            ->orderByDesc('emission_date')
            ->orderByDesc('id')
            ->get();

        $paymentOrderIds = $docs
            ->pluck('payment_order_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $expiredByOrder = [];
        if (!empty($paymentOrderIds)) {
            $expiredByOrder = PaymentOrderLog::query()
                ->whereIn('payment_order_id', $paymentOrderIds)
                ->where('event', 'approval_expired_back_to_stage2')
                ->select('payment_order_id')
                ->distinct()
                ->pluck('payment_order_id')
                ->mapWithKeys(fn ($id) => [(int) $id => true])
                ->all();
        }

        // Agrupar por proveedor (issuer_ruc)
        $groups = $docs
            ->groupBy(fn ($d) => (string)($d->issuer_ruc ?? ''))
            ->map(function ($items, $issuerRuc) use ($expiredByOrder) {
                $issuerName = (string) optional($items->first())->issuer_name;

                $sumTotal = (float) $items->sum('total');
                $sumRet   = (float) $items->sum('ret_withholding_total');
                $sumNet   = max(0, $sumTotal - $sumRet);

                return [
                    'supplier_ruc'  => $issuerRuc,
                    'supplier_name' => $issuerName,
                    'sum_total'     => round($sumTotal, 2),
                    'sum_ret'       => round($sumRet, 2),
                    'sum_net'       => round($sumNet, 2),
                    'items'         => $items->map(function ($d) {
                        $invoiceNumber = null;
                        if ($d->estab && $d->pto_emi && $d->sequential) {
                            $invoiceNumber = "{$d->estab}-{$d->pto_emi}-{$d->sequential}";
                        }

                        return [
                            'invoice_id'            => $d->id,
                            'payment_order_id'      => (int) $d->payment_order_id,
                            'created_at'            => optional($d->created_at)->format('Y-m-d H:i:s'),
                            'invoice_date'          => $d->emission_date,
                            'invoice_number'        => $invoiceNumber,
                            'invoice_access_key'    => $d->access_key,
                            'total'                 => (float) $d->total,
                            'ret_withholding_total' => (float) $d->ret_withholding_total,
                            'net_total'             => max(0, (float) $d->total - (float) $d->ret_withholding_total),
                            'approval_expired'      => (bool)($expiredByOrder[(int) $d->payment_order_id] ?? false),
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('PaymentOrders/Stage2AprobFacts', [
            'groups'  => $groups,
            'filters' => ['q' => $q],
        ]);
    }

    /**
     * Drawer: devuelve factura + items + retención embebida (si existe).
     * ❌ NO devuelve XML crudo (raw / ret_raw).
     */
    public function invoiceDetail(Request $request, InvoiceXmlDocument $doc)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.approve_facts_stage2'), 403);

        abort_unless($doc->doc_type === 'FACTURA', 404);

        // Debe pertenecer a OP en STAGE_2_APROB_FACTS
        $doc->load(['paymentOrder:id,status,description', 'items' => fn ($q) => $q->orderBy('id')]);

        if (!$doc->paymentOrder || $doc->paymentOrder->status !== 'STAGE_2_APROB_FACTS') {
            abort(422, 'Esta factura no está en etapa STAGE_2_APROB_FACTS.');
        }

        // Solo pendientes (para no abrir facturas ya aprobadas / ya enviadas)
        if ($doc->approved_at) {
            abort(422, 'Esta factura ya fue aprobada.');
        }

        if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at') && $doc->sent_to_assistant_at) {
            abort(422, 'Esta factura ya fue enviada a Asistente.');
        }
       
        
        $pdfUrl = null;

        $pdfFile = PaymentOrderStageFile::query()
            ->where('payment_order_id', $doc->payment_order_id)
            ->where('stage', 'STAGE_1_CONTAB_DOCS')
            ->where('type', 'pdf')
            ->orderByDesc('id')
            ->first();

        if ($pdfFile) {
            $pdfUrl = route('payment-orders.files.show', $pdfFile);
        }



        return response()->json([
            'doc' => [
                'id' => $doc->id,
                'issuer_name' => $doc->issuer_name,
                'issuer_ruc' => $doc->issuer_ruc,
                'receiver_name' => $doc->receiver_name,
                'receiver_ruc' => $doc->receiver_ruc,

                'estab' => $doc->estab,
                'pto_emi' => $doc->pto_emi,
                'sequential' => $doc->sequential,
                'access_key' => $doc->access_key,
                'emission_date' => $doc->emission_date,
                'approved_at' => optional($doc->approved_at)->toDateTimeString(),

                'subtotal' => (float) $doc->subtotal,
                'tax_total' => (float) $doc->tax_total,
                'total' => (float) $doc->total,

                // Retención embebida
                'ret_access_key' => $doc->ret_access_key,
                'ret_emission_date' => $doc->ret_emission_date,
                'ret_withholding_total' => (float) $doc->ret_withholding_total,
                'pdf_url' => $pdfUrl,
            ],
            'payment_order' => [
                'id' => $doc->paymentOrder?->id,
                'status' => $doc->paymentOrder?->status,
                'description' => $doc->paymentOrder?->description,
            ],
            'items' => $doc->items->map(fn ($i) => [
                'id' => $i->id,
                'code' => $i->code,
                'description' => $i->description,
                'quantity' => (float) $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'discount' => (float) $i->discount,
                'subtotal' => (float) $i->subtotal,
                'tax' => (float) $i->tax,
                'total' => (float) $i->total,
            ])->values()->all(),
        ]);
    }

    /**
     * POST: approveSelected
     * - Aprueba facturas seleccionadas
     * - NO cambia estado de PaymentOrder
     * - Crea approval_batch por proveedor (issuer_ruc)
     * - setea approved_at/by + approved_payment_order_id + approval_batch
     */
    public function approveSelected(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.approve_facts_stage2'), 403);

        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['integer', 'exists:invoice_xml_documents,id'],
        ]);

        $invoiceIds = array_values(array_unique(array_map('intval', $data['invoice_ids'])));

        $hasBatchCol = Schema::hasColumn('invoice_xml_documents', 'approval_batch');
        $hasSentCols = Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at')
            && Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_by');

        DB::transaction(function () use ($invoiceIds, $user, $hasBatchCol, $hasSentCols) {

            $docs = InvoiceXmlDocument::query()
                ->with('paymentOrder:id,status')
                ->whereIn('id', $invoiceIds)
                ->lockForUpdate()
                ->get();

            if ($docs->count() < 1) {
                abort(422, 'No hay facturas válidas para aprobar.');
            }

            foreach ($docs as $doc) {
                if ($doc->doc_type !== 'FACTURA') {
                    abort(422, "Solo puedes aprobar FACTURAS. Doc ID {$doc->id} es {$doc->doc_type}.");
                }

                if (!in_array($doc->parse_status, ['ok', 'warning'], true)) {
                    abort(422, "Factura {$doc->id} no está parseada OK/WARNING.");
                }

                if ($doc->approved_at) {
                    abort(422, "Factura {$doc->id} ya fue aprobada.");
                }

                if ($hasSentCols && $doc->sent_to_assistant_at) {
                    abort(422, "Factura {$doc->id} ya fue enviada a Asistente.");
                }

                $po = $doc->paymentOrder;
                if (!$po) {
                    abort(422, "Factura {$doc->id} no tiene PaymentOrder.");
                }

                if ($po->status !== 'STAGE_2_APROB_FACTS') {
                    abort(422, "Factura {$doc->id} no está en STAGE_2_APROB_FACTS (OP {$po->id} status={$po->status}).");
                }
            }

            // Agrupar por proveedor (issuer_ruc) para asignar approval_batch por proveedor
            $byProvider = $docs->groupBy(fn ($d) => (string)($d->issuer_ruc ?? ''));

            foreach ($byProvider as $issuerRuc => $rows) {
                $batch = (string) \Illuminate\Support\Str::uuid();

                // ✅ Stage2 SOLO marca aprobado (NO toca approved_payment_order_id)
                $update = [
                    'approved_at' => now(),
                    'approved_by' => $user->id,
                ];

                if ($hasBatchCol) {
                    $update['approval_batch'] = $batch;
                }

                InvoiceXmlDocument::query()
                    ->whereIn('id', $rows->pluck('id')->all())
                    ->update($update);

                // Logs por PaymentOrder (no cambiamos estado aquí)
                $byPo = $rows->groupBy('payment_order_id');

                foreach ($byPo as $paymentOrderId => $poRows) {
                    PaymentOrderLog::query()->create([
                        'payment_order_id' => $paymentOrderId,
                        'user_id' => $user->id,
                        'event' => 'stage2_batch_approved',
                        'comment' => 'Gerencia aprobó facturas (lote)',
                        'meta' => [
                            'issuer_ruc' => $issuerRuc,
                            'issuer_name' => (string) optional($poRows->first())->issuer_name,
                            'approval_batch' => $hasBatchCol ? $batch : null,
                            'invoice_ids' => $poRows->pluck('id')->values(),
                            'count' => $poRows->count(),
                            'sum_total' => (float) $poRows->sum('total'),
                            'sum_ret' => (float) $poRows->sum('ret_withholding_total'),
                        ],
                    ]);
                }
            }
        });

        return back()->with('success', 'Facturas aprobadas correctamente.');
    }

}
