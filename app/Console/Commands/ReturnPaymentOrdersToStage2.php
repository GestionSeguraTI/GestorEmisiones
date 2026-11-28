<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReturnPaymentOrdersToStage2 extends Command
{
    protected $signature = 'payment-orders:return-to-stage2
        {--ids= : IDs de órdenes de pago separados por coma (ej: 10,11,12)}
        {--from=STAGE_3_ASIST_ORDEN,STAGE_4_GERENCIA_APROB : Estados origen separados por coma}
        {--dry-run : Solo mostrar qué se actualizaría, sin aplicar cambios}';

    protected $description = 'Regresa órdenes de pago de Stage3/Stage5 hacia Stage2 y limpia aprobación previa de facturas.';

    public function handle(): int
    {
        $fromRaw = (string) $this->option('from');
        $fromStatuses = collect(explode(',', $fromRaw))
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->values()
            ->all();

        if (count($fromStatuses) === 0) {
            $this->error('Debes indicar al menos un estado en --from.');
            return self::INVALID;
        }

        $idsRaw = trim((string) ($this->option('ids') ?? ''));
        $ids = [];
        if ($idsRaw !== '') {
            $ids = collect(explode(',', $idsRaw))
                ->map(fn ($id) => trim((string) $id))
                ->filter()
                ->map(fn ($id) => ctype_digit($id) ? (int) $id : null)
                ->filter(fn ($id) => $id !== null && $id > 0)
                ->unique()
                ->values()
                ->all();

            if (count($ids) === 0) {
                $this->error('El valor de --ids no contiene IDs válidos.');
                return self::INVALID;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $hasSentToAssistantAt = Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_at');
        $hasSentToAssistantBy = Schema::hasColumn('invoice_xml_documents', 'sent_to_assistant_by');
        $hasApprovalBatch = Schema::hasColumn('invoice_xml_documents', 'approval_batch');

        $baseQuery = PaymentOrder::query()
            ->select(['id', 'status', 'code'])
            ->whereIn('status', $fromStatuses)
            ->when(count($ids) > 0, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id');

        $orders = $baseQuery->get();

        if ($orders->isEmpty()) {
            $this->warn('No se encontraron órdenes para regresar a Stage2 con los filtros indicados.');
            return self::SUCCESS;
        }

        $orderIds = $orders->pluck('id')->all();

        $invoiceQuery = DB::table('invoice_xml_documents')
            ->whereIn('payment_order_id', $orderIds)
            ->where('doc_type', 'FACTURA');

        $invoicesToReset = (int) (clone $invoiceQuery)->count();

        $this->line('Órdenes encontradas: '.count($orderIds));
        $this->line('Facturas a resetear: '.$invoicesToReset);
        $this->line('Estados origen: '.implode(', ', $fromStatuses));

        if ($dryRun) {
            $this->warn('DRY RUN: no se aplicaron cambios.');
            $this->table(
                ['payment_order_id', 'code', 'from_status', 'to_status'],
                $orders->map(fn ($po) => [$po->id, $po->code, $po->status, 'STAGE_2_APROB_FACTS'])->all()
            );
            return self::SUCCESS;
        }

        DB::transaction(function () use (
            $orderIds,
            $fromStatuses,
            $hasSentToAssistantAt,
            $hasSentToAssistantBy,
            $hasApprovalBatch
        ) {
            $ordersToUpdate = PaymentOrder::query()
                ->whereIn('id', $orderIds)
                ->whereIn('status', $fromStatuses)
                ->lockForUpdate()
                ->get(['id', 'status']);

            if ($ordersToUpdate->isEmpty()) {
                return;
            }

            $now = now();

            PaymentOrder::query()
                ->whereIn('id', $ordersToUpdate->pluck('id')->all())
                ->update([
                    'status' => 'STAGE_2_APROB_FACTS',
                    'closed_at' => null,
                    'updated_at' => $now,
                ]);

            $invoiceUpdate = [
                'approved_payment_order_id' => null,
                'approved_at' => null,
                'approved_by' => null,
                'updated_at' => $now,
            ];

            if ($hasSentToAssistantAt) {
                $invoiceUpdate['sent_to_assistant_at'] = null;
            }
            if ($hasSentToAssistantBy) {
                $invoiceUpdate['sent_to_assistant_by'] = null;
            }
            if ($hasApprovalBatch) {
                $invoiceUpdate['approval_batch'] = null;
            }

            DB::table('invoice_xml_documents')
                ->whereIn('payment_order_id', $ordersToUpdate->pluck('id')->all())
                ->where('doc_type', 'FACTURA')
                ->update($invoiceUpdate);

            $logs = $ordersToUpdate->map(function ($po) use ($now) {
                return [
                    'payment_order_id' => $po->id,
                    'user_id' => null,
                    'event' => 'approval_expired_back_to_stage2',
                    'from_status' => (string) $po->status,
                    'to_status' => 'STAGE_2_APROB_FACTS',
                    'comment' => 'Aprobación caducada: orden regresada a Stage2 mediante comando.',
                    'meta' => json_encode(['reason' => 'approval_expired'], JSON_UNESCAPED_UNICODE),
                    'ip' => null,
                    'user_agent' => 'artisan:payment-orders:return-to-stage2',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })->all();

            PaymentOrderLog::query()->insert($logs);
        });

        $this->info('Proceso completado. Las órdenes seleccionadas fueron regresadas a Stage2.');

        return self::SUCCESS;
    }
}
