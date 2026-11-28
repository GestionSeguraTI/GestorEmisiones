<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrder;
use App\Models\PaymentOrderStageFile;
use App\Services\PaymentOrders\PaymentOrderFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentOrderStage5Controller extends Controller
{
    /**
     * Estado actual (Gerencia aprueba)
     */
    private const CURRENT_STATUS = 'STAGE_4_GERENCIA_APROB';

    /**
     * Estado siguiente (Asistente transfiere / sube comprobante)
     */
    private const NEXT_STATUS = 'STAGE_5_ASIST_TRANSFER';

    /**
     * Permiso requerido
     */
    private const PERMISSION = 'payment_orders.approve_stage4';

    public function index(Request $request)
    {
        abort_unless($request->user()->can('payment_orders.transfer_stage5'), 403);

        $q = trim((string) $request->get('q', ''));

        $rows = PaymentOrder::query()
            ->select([
                'id',
                'code',
                'status',
                'supplier_ruc',
                'supplier_name',
                'total',
                'description',
                'created_at',
            ])
            ->where('status', self::CURRENT_STATUS)
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where(function ($w) use ($q) {
                    $w->where('code', 'like', "%{$q}%")
                        ->orWhere('supplier_ruc', 'like', "%{$q}%")
                        ->orWhere('supplier_name', 'like', "%{$q}%");
                });
            })
            ->orderBy('supplier_ruc')
            ->orderByDesc('id')
            ->get();

        $groups = $rows->groupBy('supplier_ruc')->map(function ($items, $supplierRuc) {
            $first = $items->first();

            return [
                'supplier_ruc' => $supplierRuc,
                'supplier_name' => $first?->supplier_name,
                'count' => $items->count(),
                'sum_total' => (float) $items->sum('total'),
                'items' => $items->values()->map(fn ($po) => [
                    'id' => $po->id,
                    'code' => $po->code,
                    'description' => $po->description,
                    'total' => $po->total,
                    'created_at' => optional($po->created_at)->format('Y-m-d H:i'),
                ])->all(),
            ];
        })->values()->all();

        return inertia('PaymentOrders/Stage5AsistTransfer', [
            'groups' => $groups,
            'filters' => ['q' => $q],
        ]);
    }

    public function closeWithTransfer(Request $request, PaymentOrderFileService $paymentOrderFileService)
    {
        abort_unless($request->user()->can('payment_orders.transfer_stage5'), 403);

        $data = $request->validate([
            'payment_order_ids' => ['required', 'array', 'min:1'],
            'payment_order_ids.*' => ['integer'],
            'transfer_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $ids = $data['payment_order_ids'];
        $file = $data['transfer_pdf'];

        DB::transaction(function () use ($ids, $file, $request, $paymentOrderFileService) {
            $orders = PaymentOrder::query()
                ->whereIn('id', $ids)
                ->where('status', self::CURRENT_STATUS)
                ->lockForUpdate()
                ->get();

            if ($orders->count() !== count($ids)) {
                abort(422, 'Una o más Órdenes ya no están disponibles para transferencia.');
            }

            foreach ($orders as $po) {
                $lastVersion = (int) PaymentOrderStageFile::query()
                    ->where('payment_order_id', $po->id)
                    ->where('stage', 'stage5')
                    ->where('type', 'TRANSFER_PDF')
                    ->max('version');

                $version = max(1, $lastVersion + 1);

                $paymentOrderFileService->store(
                    $po,
                    $file,
                    'stage5',
                    'TRANSFER_PDF',
                    $request->user()->id,
                    ['version' => $version]
                );

                $po->update([
                    'status' => 'CLOSED',
                    'closed_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Transferencia registrada y Órdenes cerradas.');
    }
}
