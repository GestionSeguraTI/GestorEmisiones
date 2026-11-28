<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentOrderApprovalController extends Controller
{
    public function approve(Request $request, PaymentOrder $paymentOrder)
    {
        Gate::authorize('approve', $paymentOrder);

        // Solo en etapa 3
        if ($paymentOrder->status !== 'STAGE_3_GERENCIA_APROB') {
            abort(422, 'La orden no está en etapa de aprobación.');
        }

        $paymentOrder->status = 'STAGE_4_ASIST_TRANSFER';
        $paymentOrder->save();

        PaymentOrderLog::query()->create([
            'payment_order_id' => $paymentOrder->id,
            'user_id' => $request->user()->id,
            'event' => 'approved',
            'comment' => null,
            'meta' => [
                'from' => 'STAGE_3_GERENCIA_APROB',
                'to' => 'STAGE_4_ASIST_TRANSFER',
            ],
        ]);

        // (luego) notificación Teams

        return back()->with('success', 'Orden aprobada. Pasó a etapa de transferencia.');
    }

    public function reject(Request $request, PaymentOrder $paymentOrder)
    {
        Gate::authorize('reject', $paymentOrder);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        if ($paymentOrder->status !== 'STAGE_3_GERENCIA_APROB') {
            abort(422, 'La orden no está en etapa de aprobación.');
        }

        $paymentOrder->status = 'REJECTED';
        $paymentOrder->save();

        PaymentOrderLog::query()->create([
            'payment_order_id' => $paymentOrder->id,
            'user_id' => $request->user()->id,
            'event' => 'rejected',
            'comment' => $validated['comment'],
            'meta' => [
                'from' => 'STAGE_3_GERENCIA_APROB',
                'to' => 'REJECTED',
            ],
        ]);

        // (luego) notificación Teams

        return back()->with('success', 'Orden rechazada.');
    }

    public function observe(Request $request, PaymentOrder $paymentOrder)
    {
        Gate::authorize('observe', $paymentOrder);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'min:5', 'max:2000'],
            'return_to' => ['required', 'string', 'in:STAGE_1_CONTAB_DOCS,STAGE_2_ASIST_ORDEN'],
        ]);

        if ($paymentOrder->status !== 'STAGE_3_GERENCIA_APROB') {
            abort(422, 'La orden no está en etapa de aprobación.');
        }

        $meta = $paymentOrder->meta ?? [];
        $meta['observed'] = [
            'return_to' => $validated['return_to'],
            'comment' => $validated['comment'],
            'at' => now()->toDateTimeString(),
            'by' => $request->user()->id,
        ];

        $paymentOrder->meta = $meta;
        $paymentOrder->status = 'OBSERVED';
        $paymentOrder->save();

        PaymentOrderLog::query()->create([
            'payment_order_id' => $paymentOrder->id,
            'user_id' => $request->user()->id,
            'event' => 'observed',
            'comment' => $validated['comment'],
            'meta' => [
                'from' => 'STAGE_3_GERENCIA_APROB',
                'to' => 'OBSERVED',
                'return_to' => $validated['return_to'],
            ],
        ]);

        // (luego) notificación Teams

        return back()->with('success', 'Orden observada. Regresará según lo indicado.');
    }
}
