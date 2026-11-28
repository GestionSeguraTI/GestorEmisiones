<?php

namespace App\Console\Commands;

use App\Services\InvoiceRetentionReconciliationService;
use Illuminate\Console\Command;
use Throwable;

class ReconcileInvoiceRetentions extends Command
{
    protected $signature = 'xml:reconcile-retentions
        {--payment-order-id= : Reconciliar solo una orden de pago específica}
        {--dry-run : Solo valida, no actualiza registros}';

    protected $description = 'Valida y corrige facturas con retención no reflejada.';

    public function handle(InvoiceRetentionReconciliationService $reconciliation): int
    {
        $paymentOrderIdOpt = $this->option('payment-order-id');
        $dryRun = (bool)$this->option('dry-run');

        if ($paymentOrderIdOpt !== null && $paymentOrderIdOpt !== '' && !ctype_digit((string)$paymentOrderIdOpt)) {
            $this->error('El valor de --payment-order-id debe ser un entero positivo.');
            return self::INVALID;
        }

        $paymentOrderId = ($paymentOrderIdOpt !== null && $paymentOrderIdOpt !== '')
            ? (int)$paymentOrderIdOpt
            : null;

        $mode = $dryRun ? 'DRY RUN (sin cambios)' : 'APLICADO (con updates)';
        $scope = $paymentOrderId ? "payment_order_id={$paymentOrderId}" : 'todas las órdenes';

        $this->line("Conciliación de retenciones: {$mode} | Alcance: {$scope}");

        try {
            $summary = $reconciliation->reconcile($paymentOrderId, $dryRun);
        } catch (Throwable $e) {
            $this->error('No se pudo ejecutar la conciliación: '.$e->getMessage());
            return self::FAILURE;
        }

        if (!empty($summary['error'])) {
            $this->error($summary['error']);
            return self::FAILURE;
        }

        $invoiceUpdateLabel = $dryRun ? 'invoices_would_update' : 'invoices_updated';
        $poUpdateLabel = $dryRun ? 'payment_orders_would_update' : 'payment_orders_updated';
        $retUpdateLabel = $dryRun ? 'retentions_would_update' : 'retentions_updated';
        $reprocessLabel = $dryRun ? 'xml_docs_would_repopulate' : 'xml_docs_repopulated';

        $this->table(
            [
                'missing_xml_files',
                $reprocessLabel,
                'xml_reprocess_failed',
                'retentions_scanned',
                'without_support',
                'without_invoice_match',
                $retUpdateLabel,
                'affected_invoices',
                $invoiceUpdateLabel,
                'affected_payment_orders',
                $poUpdateLabel,
            ],
            [[
                $summary['missing_xml_stage_files_found'] ?? 0,
                $summary['missing_xml_stage_files_reprocessed'] ?? 0,
                $summary['missing_xml_stage_files_failed'] ?? 0,
                $summary['retentions_scanned'] ?? 0,
                $summary['retentions_without_support'] ?? 0,
                $summary['retentions_without_invoice_match'] ?? 0,
                $summary['retention_documents_updated'] ?? 0,
                $summary['affected_invoices_count'] ?? 0,
                $summary['invoices_updated'] ?? 0,
                $summary['affected_payment_orders_count'] ?? 0,
                $summary['payment_orders_updated'] ?? 0,
            ]]
        );

        $reprocessedStageFileIds = $summary['missing_xml_stage_file_ids_reprocessed'] ?? [];
        if (!empty($reprocessedStageFileIds)) {
            $preview = implode(', ', array_slice($reprocessedStageFileIds, 0, 50));
            $suffix = count($reprocessedStageFileIds) > 50 ? ', ...' : '';
            $this->line('Stage files XML reprocesados (ids): '.$preview.$suffix);
        }

        $failedStageFileIds = $summary['missing_xml_stage_file_ids_failed'] ?? [];
        if (!empty($failedStageFileIds)) {
            $preview = implode(', ', array_slice($failedStageFileIds, 0, 50));
            $suffix = count($failedStageFileIds) > 50 ? ', ...' : '';
            $this->warn('Stage files XML con error de parseo/lectura (ids): '.$preview.$suffix);
        }

        $ids = $summary['affected_invoice_ids'] ?? [];
        if (!empty($ids)) {
            $preview = implode(', ', array_slice($ids, 0, 50));
            $suffix = count($ids) > 50 ? ', ...' : '';
            $this->line('Facturas afectadas (invoice_xml_documents.id): '.$preview.$suffix);
        }

        $poIds = $summary['affected_payment_order_ids'] ?? [];
        if (!empty($poIds)) {
            $preview = implode(', ', array_slice($poIds, 0, 50));
            $suffix = count($poIds) > 50 ? ', ...' : '';
            $this->line('PaymentOrders afectadas (ids): '.$preview.$suffix);
        }

        $invoiceFieldChanges = $summary['invoice_field_changes'] ?? [];
        if (!empty($invoiceFieldChanges)) {
            $this->newLine();
            $this->line($dryRun
                ? 'Cambios detectados en invoice_xml_documents (simulados):'
                : 'Cambios aplicados en invoice_xml_documents:');

            $rows = [];
            foreach (array_slice($invoiceFieldChanges, 0, 250) as $c) {
                $rows[] = [
                    $c['doc_id'] ?? '',
                    $c['payment_order_id'] ?? '',
                    $c['doc_type'] ?? '',
                    $c['field'] ?? '',
                    $c['before'] ?? '',
                    $c['after'] ?? '',
                ];
            }

            $this->table(
                ['doc_id', 'payment_order_id', 'doc_type', 'field', 'before', 'after'],
                $rows
            );

            if (count($invoiceFieldChanges) > 250) {
                $this->line('...se omitieron '.(count($invoiceFieldChanges) - 250).' cambios adicionales.');
            }
        }

        $poFieldChanges = $summary['payment_order_field_changes'] ?? [];
        if (!empty($poFieldChanges)) {
            $this->newLine();
            $this->line($dryRun
                ? 'Cambios detectados en payment_orders (simulados):'
                : 'Cambios aplicados en payment_orders:');

            $rows = [];
            foreach (array_slice($poFieldChanges, 0, 250) as $c) {
                $rows[] = [
                    $c['payment_order_id'] ?? '',
                    $c['field'] ?? '',
                    $c['before'] ?? '',
                    $c['after'] ?? '',
                ];
            }

            $this->table(
                ['payment_order_id', 'field', 'before', 'after'],
                $rows
            );

            if (count($poFieldChanges) > 250) {
                $this->line('...se omitieron '.(count($poFieldChanges) - 250).' cambios adicionales.');
            }
        }

        return self::SUCCESS;
    }
}
