<?php

namespace App\Http\Controllers;

use App\Models\InvoiceXmlDocument;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use App\Models\PaymentOrderStageFile;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PaymentOrderStage3Controller extends Controller
{
    /**
     * STAGE_3_ASIST_ORDEN (Asistente)
     * Lista FACTURAS aprobadas por Gerencia y aún no asignadas a una OP final.
     * Agrupadas por issuer_ruc (proveedor).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.generate_stage3'), 403);

        $q = trim($request->string('q')->toString() ?: '');

        $query = InvoiceXmlDocument::query()
            ->where('doc_type', 'FACTURA')
            ->whereIn('parse_status', ['ok', 'warning'])
            ->whereNotNull('approved_at')
            ->whereHas('paymentOrder', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->when(Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at'), fn ($qq) => $qq->whereNull('sent_to_assistant_at'));


        // Si existe control "sent_to_assistant_at", solo pendientes
        if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at')) {
            $query->whereNull('sent_to_assistant_at');
        }

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('issuer_name', 'like', "%{$q}%")
                    ->orWhere('issuer_ruc', 'like', "%{$q}%")
                    ->orWhere('receiver_name', 'like', "%{$q}%")
                    ->orWhere('access_key', 'like', "%{$q}%");
            });
        }

        $docs = $query
            ->orderBy('issuer_ruc')
            ->orderByDesc('emission_date')
            ->orderByDesc('id')
            ->get();

        $groups = $docs
            ->groupBy(fn ($d) => (string) ($d->issuer_ruc ?? ''))
            ->map(function ($items, $issuerRuc) {
                $first = $items->first();

                $issuerName = (string) ($first->issuer_name ?? '');

                $sumTotal = (float) $items->sum('total');
                $sumRet = (float) $items->sum('ret_withholding_total');
                $sumNet = max(0, $sumTotal - $sumRet);

                return [
                    'supplier_ruc' => $issuerRuc,
                    'supplier_name' => $issuerName,
                    'sum_total' => round($sumTotal, 2),
                    'sum_ret' => round($sumRet, 2),
                    'sum_net' => round($sumNet, 2),
                    'items' => $items->map(function ($d) {
                        $invoiceNumber = null;
                        if ($d->estab && $d->pto_emi && $d->sequential) {
                            $invoiceNumber = "{$d->estab}-{$d->pto_emi}-{$d->sequential}";
                        }

                        return [
                            'invoice_id' => $d->id,
                            'created_at' => $d->created_at?->format('Y-m-d H:i:s'),
                            'invoice_date' => $d->emission_date,
                            'invoice_number' => $invoiceNumber,
                            'invoice_access_key' => $d->access_key,
                            'total' => (float) $d->total,
                            'ret_withholding_total' => (float) $d->ret_withholding_total,
                            'net_total' => max(0, (float) $d->total - (float) $d->ret_withholding_total),
                            'approved_at' => $d->approved_at?->format('Y-m-d H:i:s'),
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        $paymentOrderId = PaymentOrder::query()
        ->whereNull('deleted_at')
        ->where('status', 'STAGE_3_ASIST_ORDEN')
            ->orderByDesc('id')
            ->value('id');


        return Inertia::render('PaymentOrders/Stage3AsistOrden', [
            'paymentOrderId' => $paymentOrderId,
            'groups' => $groups,
            'filters' => ['q' => $q],
        ]);
    }

    public function invoiceDetail(Request $request, InvoiceXmlDocument $doc)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.generate_stage3'), 403);

        abort_unless($doc->doc_type === 'FACTURA', 404);
        abort_unless(in_array($doc->parse_status, ['ok', 'warning'], true), 404);

        if (!$doc->approved_at) {
            abort(422, 'Esta factura aún no está aprobada por Gerencia.');
        }
        if ($doc->approved_payment_order_id) {
            abort(422, 'Esta factura ya fue asignada a una Orden de Pago.');
        }

        if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at')) {
            if ($doc->sent_to_assistant_at) {
                abort(422, 'Esta factura ya fue enviada a Asistente.');
            }
        }

        $doc->load(['items' => fn ($q) => $q->orderBy('id')]);

        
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

                'subtotal' => (float) $doc->subtotal,
                'tax_total' => (float) $doc->tax_total,
                'total' => (float) $doc->total,

                // Retención asociada (si aplica)
                'ret_access_key' => $doc->ret_access_key,
                'ret_emission_date' => $doc->ret_emission_date,
                'ret_withholding_total' => (float) $doc->ret_withholding_total,
                'pdf_url' => $pdfUrl,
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
     * Genera una PaymentOrder (OP final) para un proveedor con facturas seleccionadas.
     * Crea OP en STAGE_4_GERENCIA_APROB.
     */
   
    public function generate(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.generate_stage3'), 403);

        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['integer', 'exists:invoice_xml_documents,id'],
        ]);

        $invoiceIds = array_values(array_unique(array_map('intval', $data['invoice_ids'])));
        $batch = (string) Str::uuid();
        $fail = static function (string $message): void {
            throw ValidationException::withMessages([
                'invoice_ids' => $message,
            ]);
        };

        DB::transaction(function () use ($invoiceIds, $user, $batch, $fail) {

            // 1) Facturas seleccionadas
            $docs = InvoiceXmlDocument::query()
                ->whereIn('id', $invoiceIds)
                ->lockForUpdate()
                ->get();

            if ($docs->count() !== count($invoiceIds)) {
                $fail('Algunas facturas ya no están disponibles.');
            }

            // 2) Validaciones de documentos
            foreach ($docs as $doc) {
                if ($doc->doc_type !== 'FACTURA') {
                    $fail("Solo FACTURAS. Doc {$doc->id} es {$doc->doc_type}.");
                }
                if (!in_array($doc->parse_status, ['ok', 'warning'], true)) {
                    $fail("Factura {$doc->id} tiene parse_status inválido.");
                }
                if (!$doc->approved_at) {
                    $fail("Factura {$doc->id} no está aprobada por Gerencia.");
                }
                if ($doc->approved_payment_order_id) {
                    $fail("Factura {$doc->id} ya está asignada a una OP.");
                }
                if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at') && $doc->sent_to_assistant_at) {
                    $fail("Factura {$doc->id} ya fue enviada a Asistente.");
                }
            }

            $docsByPaymentOrder = $docs->groupBy(fn ($doc) => (int) $doc->payment_order_id);

            foreach ($docsByPaymentOrder as $parentPoId => $groupDocs) {
                $parentPoId = (int) $parentPoId;

                if ($parentPoId <= 0) {
                    $fail('No se pudo determinar la Orden de Pago origen de estas facturas.');
                }

                // 3) Cargar OP padre del grupo y asegurar estado correcto para Stage3
                $po = PaymentOrder::query()
                    ->whereKey($parentPoId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Aquí ajusta según tu diseño:
                // - Si en Stage2 solo apruebas facturas pero NO cambias estado, entonces Stage3 vendrá desde STAGE_2_APROB_FACTS.
                // - Si Stage2 al enviar a asistente lo pasa a STAGE_3_ASIST_ORDEN, entonces valida eso.
                if (!in_array($po->status, ['STAGE_2_APROB_FACTS', 'STAGE_3_ASIST_ORDEN', 'STAGE_4_GERENCIA_APROB', 'CLOSED'], true)) {
                    $fail("La Orden de Pago {$parentPoId} no está en un estado válido para generar (Stage2/Stage3).");
                }

                $existingAssignedDocs = InvoiceXmlDocument::query()
                    ->where('approved_payment_order_id', $po->id)
                    ->where('doc_type', 'FACTURA')
                    ->lockForUpdate()
                    ->get();

                $allDocsForPaymentOrder = $existingAssignedDocs->concat($groupDocs)->values();

                // 4) Proveedor: debe ser único dentro de la OP origen
                $issuerRuc = (string) ($groupDocs->first()->issuer_ruc ?? '');
                $issuerName = (string) ($groupDocs->first()->issuer_name ?? '');

                if ($issuerRuc === '') {
                    $fail("No se pudo determinar el RUC del proveedor para la Orden de Pago {$parentPoId}.");
                }

                foreach ($allDocsForPaymentOrder as $doc) {
                    if ((string) $doc->issuer_ruc !== $issuerRuc) {
                        $fail("Las facturas de la Orden de Pago {$parentPoId} deben pertenecer al mismo proveedor.");
                    }
                }

                // 5) Totales acumulados por OP origen, incluyendo parciales previos
                $sumSubtotal = (float) $allDocsForPaymentOrder->sum('subtotal');
                $sumTax      = (float) $allDocsForPaymentOrder->sum('tax_total');
                $sumTotal    = (float) $allDocsForPaymentOrder->sum('total');
                $sumRet      = (float) $allDocsForPaymentOrder->sum('ret_withholding_total');
                $sumNet      = max(0, $sumTotal - $sumRet);

                // 6) Actualizar la OP origen del grupo y enviarla a Stage4
                $po->update([
                    'status'             => 'STAGE_4_GERENCIA_APROB',
                    'currency'           => $po->currency ?: 'USD',
                    'supplier_ruc'       => $issuerRuc,
                    'supplier_name'      => $issuerName,
                    'subtotal'           => round($sumSubtotal, 2),
                    'tax_total'          => round($sumTax, 2),
                    'withholding_total'  => round($sumRet, 2),
                    'total'              => round($sumNet, 2),
                    'assigned_to'        => $po->assigned_to ?: $user->id,
                ]);

                // 7) Marcar solo las facturas del grupo como usadas en esta OP final
                $update = [
                    'approved_payment_order_id' => $po->id,
                ];

                if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at')) {
                    $update['sent_to_assistant_at'] = now();
                }
                if (Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_by')) {
                    $update['sent_to_assistant_by'] = $user->id;
                }
                if (Schema::hasColumn('invoice_xml_documents', 'approval_batch')) {
                    $update['approval_batch'] = $batch;
                }

                InvoiceXmlDocument::query()
                    ->whereIn('id', $groupDocs->pluck('id')->all())
                    ->update($update);

                PaymentOrderLog::create([
                    'payment_order_id' => $po->id,
                    'user_id' => $user->id,
                    'event' => 'stage3_po_updated_and_sent_to_stage4',
                    'comment' => 'Asistente armó OP final (misma OP) y la envió a aprobación de Gerencia',
                    'meta' => [
                        'invoice_ids' => $groupDocs->pluck('id')->values(),
                        'approval_batch' => $batch,
                        'issuer_ruc' => $issuerRuc,
                        'issuer_name' => $issuerName,
                        'sum_subtotal' => $sumSubtotal,
                        'sum_tax' => $sumTax,
                        'sum_total' => $sumTotal,
                        'sum_ret' => $sumRet,
                        'sum_net' => $sumNet,
                        'parent_payment_order_id' => $parentPoId,
                    ],
                ]);
            }
        });

        return back()->with('success', 'OP generada correctamente, se ha habilitado para la transferencia.');
    }
}
