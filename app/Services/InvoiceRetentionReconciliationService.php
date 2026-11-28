<?php

namespace App\Services;

use App\Models\InvoiceXmlDocument;
use App\Models\InvoiceXmlItem;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderStageFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class InvoiceRetentionReconciliationService
{
    private array $stageFileCache = [];
    private array $dtoCache = [];

    public function __construct(
        private readonly XmlInvoiceParser $parser
    ) {}

    public function syncForRetentionDocument(InvoiceXmlDocument $retDoc, bool $dryRun = false): int
    {
        if (($retDoc->doc_type ?? null) !== 'RETENCION') return 0;

        $summary = $this->reconcile((int)$retDoc->payment_order_id, $dryRun);
        return (int)($summary['invoices_updated'] ?? 0);
    }

    public function reconcile(?int $paymentOrderId = null, bool $dryRun = false): array
    {
        $summary = $this->newSummary();

        if (!$this->hasRetentionColumns()) {
            $summary['error'] = 'No existen columnas de retención en invoice_xml_documents.';
            return $summary;
        }

        $this->reprocessMissingXmlDocuments($paymentOrderId, $dryRun, $summary);

        $paymentOrderIds = $this->targetPaymentOrderIds($paymentOrderId);
        foreach ($paymentOrderIds as $poId) {
            $this->reconcilePaymentOrder((int)$poId, $dryRun, $summary);
        }

        $summary['affected_invoice_ids'] = array_values(array_map('intval', array_keys($summary['_changed_invoice_ids'])));
        $summary['affected_invoices_count'] = count($summary['affected_invoice_ids']);
        $summary['affected_payment_order_ids'] = array_values(array_map('intval', array_keys($summary['_changed_payment_order_ids'])));
        $summary['affected_payment_orders_count'] = count($summary['affected_payment_order_ids']);
        $summary['invoices_updated'] = $summary['affected_invoices_count'];
        $summary['payment_orders_updated'] = $summary['affected_payment_orders_count'];

        unset(
            $summary['_changed_invoice_ids'],
            $summary['_changed_payment_order_ids'],
            $summary['_missing_xml_stage_file_failed_ids']
        );

        return $summary;
    }

    /**
     * Repobla invoice_xml_documents para XML en payment_order_stage_files
     * que todavía no tengan documento parseado.
     */
    private function reprocessMissingXmlDocuments(?int $paymentOrderId, bool $dryRun, array &$summary): void
    {
        $stageFileIds = PaymentOrderStageFile::query()
            ->from('payment_order_stage_files as sf')
            ->leftJoin('invoice_xml_documents as docs', function ($join) {
                $join->on('docs.stage_file_id', '=', 'sf.id')
                    ->on('docs.payment_order_id', '=', 'sf.payment_order_id');
            })
            ->where('sf.type', 'xml')
            ->when($paymentOrderId, fn ($q) => $q->where('sf.payment_order_id', $paymentOrderId))
            ->where(function ($q) {
                $q->whereNull('docs.id')
                    ->orWhere('docs.parse_status', 'error');
            })
            ->orderBy('sf.id')
            ->select('sf.id')
            ->distinct()
            ->pluck('sf.id')
            ->map(fn ($id) => (int)$id)
            ->all();

        if (empty($stageFileIds)) {
            $summary['missing_xml_stage_files_found'] = 0;
            return;
        }

        $stageFilesById = PaymentOrderStageFile::query()
            ->whereIn('id', $stageFileIds)
            ->get()
            ->keyBy('id');

        $stageFiles = [];
        foreach ($stageFileIds as $id) {
            $stageFile = $stageFilesById->get($id);
            if ($stageFile) {
                $stageFiles[] = $stageFile;
            }
        }

        $summary['missing_xml_stage_files_found'] = count($stageFiles);

        foreach ($stageFiles as $stageFile) {
            $payload = $this->parseStageFilePayload($stageFile);
            $isError = ($payload['parse_status'] ?? 'error') === 'error';
            $items = $payload['_items'] ?? [];
            unset($payload['_items']);
            $persisted = false;

            if (!$dryRun) {
                try {
                    DB::transaction(function () use ($stageFile, $payload, $items): void {
                        $doc = InvoiceXmlDocument::query()->updateOrCreate(
                            [
                                'payment_order_id' => (int)$stageFile->payment_order_id,
                                'stage_file_id' => (int)$stageFile->id,
                            ],
                            $payload
                        );

                        if (($payload['doc_type'] ?? null) === 'FACTURA') {
                            InvoiceXmlItem::query()
                                ->where('invoice_xml_document_id', $doc->id)
                                ->delete();

                            foreach ($items as $item) {
                                InvoiceXmlItem::query()->create([
                                    'invoice_xml_document_id' => $doc->id,
                                    'code' => $item['code'] ?? null,
                                    'description' => $item['description'] ?? null,
                                    'quantity' => (float)($item['quantity'] ?? 0),
                                    'unit_price' => (float)($item['unit_price'] ?? 0),
                                    'discount' => (float)($item['discount'] ?? 0),
                                    'subtotal' => (float)($item['subtotal'] ?? 0),
                                    'tax' => (float)($item['tax'] ?? 0),
                                    'total' => (float)($item['total'] ?? 0),
                                    'meta' => $item['meta'] ?? $item,
                                ]);
                            }
                        }
                    });
                    $persisted = true;
                } catch (\Throwable) {
                    $this->markMissingXmlStageFileFailed($summary, (int)$stageFile->id);
                }
            }

            if ($dryRun || $persisted) {
                $summary['missing_xml_stage_files_reprocessed']++;
                $summary['missing_xml_stage_file_ids_reprocessed'][] = (int)$stageFile->id;
            }

            if ($isError) {
                $this->markMissingXmlStageFileFailed($summary, (int)$stageFile->id);
            }
        }
    }

    private function markMissingXmlStageFileFailed(array &$summary, int $stageFileId): void
    {
        if (!empty($summary['_missing_xml_stage_file_failed_ids'][$stageFileId])) {
            return;
        }

        $summary['_missing_xml_stage_file_failed_ids'][$stageFileId] = true;
        $summary['missing_xml_stage_files_failed']++;
        $summary['missing_xml_stage_file_ids_failed'][] = $stageFileId;
    }

    private function targetPaymentOrderIds(?int $paymentOrderId): array
    {
        if ($paymentOrderId) {
            return [$paymentOrderId];
        }

        return InvoiceXmlDocument::query()
            ->where('doc_type', 'RETENCION')
            ->whereIn('parse_status', ['ok', 'warning'])
            ->distinct()
            ->orderBy('payment_order_id')
            ->pluck('payment_order_id')
            ->map(fn ($v) => (int)$v)
            ->all();
    }

    private function parseStageFilePayload(PaymentOrderStageFile $stageFile): array
    {
        $source = $this->readStageFileXmlContent($stageFile);
        if (empty($source['ok'])) {
            return [
                'doc_type' => 'OTRO',
                'parse_status' => 'error',
                'parse_error' => $source['error'] ?? 'Archivo XML no encontrado en storage.',
                'raw' => ['root' => 'error'],
            ];
        }

        try {
            $xmlContent = $source['xml'];
            $dto = $this->parser->parse($xmlContent);
            $docType = $dto->docType ?? 'OTRO';

            return [
                'doc_type' => $docType,
                'access_key' => $dto->accessKey,
                'estab' => $dto->estab,
                'pto_emi' => $dto->ptoEmi,
                'sequential' => $dto->sequential,
                'emission_date' => $dto->emissionDate,
                'issuer_ruc' => $dto->issuerRuc,
                'issuer_name' => $dto->issuerName,
                'receiver_ruc' => $dto->receiverRuc,
                'receiver_name' => $dto->receiverName,
                'subtotal' => $dto->subtotal,
                'tax_total' => $dto->taxTotal,
                'withholding_total' => $dto->withholdingTotal,
                'total' => $dto->total,
                'raw' => $dto->raw,
                'parse_status' => 'ok',
                'parse_error' => null,
                '_items' => $dto->items ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'doc_type' => 'OTRO',
                'parse_status' => 'error',
                'parse_error' => mb_substr(trim($e->getMessage()) ?: 'Error al parsear XML.', 0, 2000),
                'raw' => ['root' => 'error'],
            ];
        }
    }

    private function readStageFileXmlContent(PaymentOrderStageFile $stageFile): array
    {
        $rawDisk = trim((string)($stageFile->disk ?: 'payment_orders'));
        $rawPath = trim((string)($stageFile->path ?? ''));

        $candidateDisks = $this->candidateDisks($rawDisk);
        $candidatePaths = $this->candidatePaths($rawPath, (int)$stageFile->payment_order_id);

        foreach ($candidateDisks as $disk) {
            try {
                $driver = Storage::disk($disk);
            } catch (\Throwable) {
                continue;
            }

            foreach ($candidatePaths as $path) {
                if (!$path) {
                    continue;
                }
                if (!$driver->exists($path)) {
                    continue;
                }

                try {
                    return [
                        'ok' => true,
                        'xml' => $driver->get($path),
                        'disk' => $disk,
                        'path' => $path,
                    ];
                } catch (\Throwable) {
                    // Intentar siguiente candidato
                }
            }
        }

        return [
            'ok' => false,
            'error' => 'Archivo XML no encontrado en storage. disk='
                .$rawDisk
                .', path='
                .$rawPath,
        ];
    }

    private function candidateDisks(string $rawDisk): array
    {
        $normalized = $this->normalizeDiskName($rawDisk);
        return array_values(array_unique(array_filter([
            $rawDisk,
            $normalized,
            'payment_orders',
            'local',
        ])));
    }

    private function normalizeDiskName(string $disk): string
    {
        $disk = trim($disk);
        if ($disk === 'payments_orders') {
            return 'payment_orders';
        }
        return $disk;
    }

    private function candidatePaths(string $rawPath, int $paymentOrderId): array
    {
        $rawNormalized = str_replace('\\', '/', trim($rawPath));
        $normalized = ltrim($rawNormalized, '/');

        $paths = [];
        $paths[] = $normalized;
        $paths[] = preg_replace('#^storage/app/#', '', $normalized) ?? $normalized;
        $paths[] = preg_replace('#^app/#', '', $normalized) ?? $normalized;
        $paths[] = preg_replace('#^payment_orders/#', '', $normalized) ?? $normalized;
        $paths[] = preg_replace('#^payments_orders/#', '', $normalized) ?? $normalized;

        // Si viene path absoluto en BD, convertirlo a relativo al root del disk.
        $diskRoots = [
            (string)config('filesystems.disks.payment_orders.root', ''),
            (string)config('filesystems.disks.local.root', ''),
        ];
        foreach ($diskRoots as $root) {
            $root = str_replace('\\', '/', trim($root));
            if ($root === '') {
                continue;
            }

            $rootNoLeading = ltrim($root, '/');
            $rootWithSlash = rtrim($root, '/').'/';
            $rootNoLeadingWithSlash = rtrim($rootNoLeading, '/').'/';

            if (str_starts_with($rawNormalized, $rootWithSlash)) {
                $paths[] = ltrim(substr($rawNormalized, strlen($rootWithSlash)), '/');
            }

            if (str_starts_with($normalized, $rootNoLeadingWithSlash)) {
                $paths[] = ltrim(substr($normalized, strlen($rootNoLeadingWithSlash)), '/');
            }
        }

        $filename = basename($normalized);
        if ($filename && $filename !== '.' && $filename !== '..') {
            $paths[] = "{$paymentOrderId}/stage1/{$filename}";
            $paths[] = "{$paymentOrderId}/STAGE_1_CONTAB_DOCS/{$filename}";
            $paths[] = "payment-orders/{$paymentOrderId}/stage1/{$filename}";
            $paths[] = "payment-orders/{$paymentOrderId}/STAGE_1_CONTAB_DOCS/{$filename}";
        }

        return array_values(array_unique(array_filter($paths)));
    }

    private function reconcilePaymentOrder(int $paymentOrderId, bool $dryRun, array &$summary): void
    {
        $po = PaymentOrder::query()->find($paymentOrderId);
        if (!$po) return;

        $docs = InvoiceXmlDocument::query()
            ->where('payment_order_id', $paymentOrderId)
            ->whereIn('doc_type', ['FACTURA', 'RETENCION'])
            ->whereIn('parse_status', ['ok', 'warning'])
            ->orderBy('id')
            ->get();

        if ($docs->isEmpty()) return;

        $invoiceDocs = $docs->where('doc_type', 'FACTURA')->values();
        $retentionDocs = $docs->where('doc_type', 'RETENCION')->values();

        // 1) Recalcular/normalizar docs desde XML fuente (evita contaminación por ediciones manuales)
        foreach ($invoiceDocs as $doc) {
            $payload = $this->canonicalInvoicePayloadFromSource($doc);
            if ($payload === null) {
                continue;
            }

            $changes = $this->applyPayload(
                $doc,
                $payload,
                $dryRun,
                ['subtotal', 'tax_total', 'withholding_total', 'ret_withholding_total', 'total'],
                ['ret_raw']
            );

            if (!empty($changes)) {
                $this->markInvoiceChanged($summary, $doc);
                $this->pushInvoiceFieldChanges($summary, $doc, $changes);
            }
        }

        foreach ($retentionDocs as $retDoc) {
            $summary['retentions_scanned']++;

            $retentionTotal = $this->canonicalRetentionTotalFromSource($retDoc);
            $payload = [
                'withholding_total' => $retentionTotal,
                'total' => $retentionTotal,
            ];

            $changes = $this->applyPayload(
                $retDoc,
                $payload,
                $dryRun,
                ['withholding_total', 'total']
            );

            if (!empty($changes)) {
                $summary['retention_documents_updated']++;
                $this->pushInvoiceFieldChanges($summary, $retDoc, $changes);
            }
        }

        // 2) Volver a vincular retenciones -> facturas y propagar withholding
        $invoiceByDigits = [];
        foreach ($invoiceDocs as $inv) {
            $digits = $this->invoiceDigits15($inv);
            if ($digits) {
                $invoiceByDigits[$digits] = $inv;
            }
        }

        foreach ($retentionDocs as $retDoc) {
            $supportDigits = $this->extractSupportDigits($retDoc);
            if (empty($supportDigits)) {
                $summary['retentions_without_support']++;
                continue;
            }

            $matchedInvoices = [];
            foreach ($supportDigits as $digits) {
                if (isset($invoiceByDigits[$digits])) {
                    $matchedInvoices[$invoiceByDigits[$digits]->id] = $invoiceByDigits[$digits];
                }
            }

            if (empty($matchedInvoices)) {
                $summary['retentions_without_invoice_match']++;
                continue;
            }

            $retentionTotal = $this->roundMoney((float)($retDoc->withholding_total ?? 0));
            foreach ($matchedInvoices as $invoice) {
                $payload = [
                    'ret_stage_file_id' => $retDoc->stage_file_id,
                    'ret_access_key' => $retDoc->access_key,
                    'ret_emission_date' => $retDoc->emission_date,
                    'ret_withholding_total' => $retentionTotal,
                    'withholding_total' => $retentionTotal,
                    'ret_raw' => $retDoc->raw,
                ];

                $changes = $this->applyPayload(
                    $invoice,
                    $payload,
                    $dryRun,
                    ['ret_withholding_total', 'withholding_total'],
                    ['ret_raw']
                );

                if (!empty($changes)) {
                    $this->markInvoiceChanged($summary, $invoice);
                    $this->pushInvoiceFieldChanges($summary, $invoice, $changes);
                }
            }
        }

        // 3) Recalcular cabecera OP desde facturas ya consistentes
        $this->recalculatePaymentOrderHeader($po, $invoiceDocs, $dryRun, $summary);
    }

    private function canonicalInvoicePayloadFromSource(InvoiceXmlDocument $doc): ?array
    {
        $dto = $this->dtoFromSource($doc);
        if (!$dto || ($dto->docType ?? null) !== 'FACTURA') {
            return null;
        }

        return [
            'subtotal' => $this->roundMoney((float)$dto->subtotal),
            'tax_total' => $this->roundMoney((float)$dto->taxTotal),
            'total' => $this->roundMoney((float)$dto->total),

            // Se resetea antes de re-vincular retenciones
            'withholding_total' => 0.0,
            'ret_stage_file_id' => null,
            'ret_access_key' => null,
            'ret_emission_date' => null,
            'ret_withholding_total' => 0.0,
            'ret_raw' => null,
        ];
    }

    private function canonicalRetentionTotalFromSource(InvoiceXmlDocument $doc): float
    {
        $dto = $this->dtoFromSource($doc);
        if ($dto && ($dto->docType ?? null) === 'RETENCION') {
            return $this->roundMoney((float)$dto->withholdingTotal);
        }

        // fallback por compatibilidad
        return $this->roundMoney($this->computeRetentionFromRaw($doc));
    }

    /**
     * Fórmula contable requerida:
     * payment_orders.total = subtotal + tax_total - withholding_total
     */
    private function recalculatePaymentOrderHeader(
        PaymentOrder $po,
        $invoiceDocs,
        bool $dryRun,
        array &$summary
    ): void {
        if ($invoiceDocs->isEmpty()) {
            return;
        }

        $subtotal = $this->roundMoney((float)$invoiceDocs->sum('subtotal'));
        $taxTotal = $this->roundMoney((float)$invoiceDocs->sum('tax_total'));
        $withholdingTotal = $this->roundMoney((float)$invoiceDocs->sum('withholding_total'));
        $total = $this->roundMoney($subtotal + $taxTotal - $withholdingTotal);

        $payload = [
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'withholding_total' => $withholdingTotal,
            'total' => $total,
        ];

        $changes = $this->diffPayload($po, $payload, ['subtotal', 'tax_total', 'withholding_total', 'total']);
        if (empty($changes)) {
            return;
        }

        if (!$dryRun) {
            $po->update($payload);
        } else {
            foreach ($payload as $k => $v) {
                $po->{$k} = $v;
            }
        }

        $summary['_changed_payment_order_ids'][(int)$po->id] = true;
        foreach ($changes as $field => $change) {
            $summary['payment_order_field_changes'][] = [
                'payment_order_id' => (int)$po->id,
                'field' => $field,
                'before' => $this->stringifyValue($change['before']),
                'after' => $this->stringifyValue($change['after']),
            ];
        }
    }

    private function dtoFromSource(InvoiceXmlDocument $doc): ?object
    {
        $stageFileId = (int)($doc->stage_file_id ?? 0);
        if ($stageFileId <= 0) {
            return null;
        }

        if (array_key_exists($stageFileId, $this->dtoCache)) {
            return $this->dtoCache[$stageFileId];
        }

        $stageFile = $this->stageFileById($stageFileId);
        if (!$stageFile || ($stageFile->type ?? null) !== 'xml') {
            return $this->dtoCache[$stageFileId] = null;
        }

        $source = $this->readStageFileXmlContent($stageFile);
        if (empty($source['ok'])) {
            return $this->dtoCache[$stageFileId] = null;
        }

        try {
            $xmlContent = $source['xml'];
            return $this->dtoCache[$stageFileId] = $this->parser->parse($xmlContent);
        } catch (\Throwable) {
            return $this->dtoCache[$stageFileId] = null;
        }
    }

    private function stageFileById(int $id): ?PaymentOrderStageFile
    {
        if (array_key_exists($id, $this->stageFileCache)) {
            return $this->stageFileCache[$id];
        }

        return $this->stageFileCache[$id] = PaymentOrderStageFile::query()->find($id);
    }

    private function invoiceDigits15(InvoiceXmlDocument $invoice): ?string
    {
        $estab = preg_replace('/\D+/', '', (string)($invoice->estab ?? ''));
        $pto = preg_replace('/\D+/', '', (string)($invoice->pto_emi ?? ''));
        $sec = preg_replace('/\D+/', '', (string)($invoice->sequential ?? ''));

        if (strlen($estab) !== 3 || strlen($pto) !== 3 || $sec === '') {
            return null;
        }

        $sec = str_pad($sec, 9, '0', STR_PAD_LEFT);
        return $estab.$pto.$sec;
    }

    private function markInvoiceChanged(array &$summary, InvoiceXmlDocument $doc): void
    {
        $summary['_changed_invoice_ids'][(int)$doc->id] = true;
    }

    private function applyPayload(
        InvoiceXmlDocument $doc,
        array $payload,
        bool $dryRun,
        array $numericFields = [],
        array $jsonFields = []
    ): array {
        $changes = $this->diffPayload($doc, $payload, $numericFields, $jsonFields);
        if (empty($changes)) {
            return [];
        }

        if (!$dryRun) {
            $doc->update($payload);
        } else {
            foreach ($payload as $k => $v) {
                $doc->{$k} = $v;
            }
        }

        return $changes;
    }

    private function diffPayload($model, array $payload, array $numericFields = [], array $jsonFields = []): array
    {
        $changes = [];

        foreach ($payload as $field => $newValue) {
            $oldValue = $model->{$field};
            $changed = false;

            if (in_array($field, $jsonFields, true)) {
                $changed = json_encode($oldValue ?? []) !== json_encode($newValue ?? []);
            } elseif (in_array($field, $numericFields, true)) {
                $changed = abs($this->toFloat($oldValue) - $this->toFloat($newValue)) > 0.0001;
            } else {
                $changed = $oldValue !== $newValue;
            }

            if ($changed) {
                $changes[$field] = ['before' => $oldValue, 'after' => $newValue];
            }
        }

        return $changes;
    }

    private function pushInvoiceFieldChanges(array &$summary, InvoiceXmlDocument $doc, array $changes): void
    {
        foreach ($changes as $field => $change) {
            $summary['invoice_field_changes'][] = [
                'doc_id' => (int)$doc->id,
                'payment_order_id' => (int)$doc->payment_order_id,
                'doc_type' => (string)$doc->doc_type,
                'field' => $field,
                'before' => $this->stringifyValue($change['before']),
                'after' => $this->stringifyValue($change['after']),
            ];
        }
    }

    private function computeRetentionFromRaw(InvoiceXmlDocument $retDoc): float
    {
        $raw = $retDoc->raw;
        if (is_string($raw)) $raw = json_decode($raw, true);
        $raw = is_array($raw) ? $raw : [];

        $sum = 0.0;
        if (isset($raw['impuestos']) && is_array($raw['impuestos'])) {
            foreach ($raw['impuestos'] as $imp) {
                if (!is_array($imp)) continue;
                $sum += $this->toFloat($imp['valorRetenido'] ?? 0);
            }
        }

        if ($sum <= 0) {
            $sum = $this->toFloat($retDoc->withholding_total ?? 0);
        }

        return $sum;
    }

    private function extractSupportDigits(InvoiceXmlDocument $retDoc): array
    {
        $raw = $retDoc->raw;
        if (is_string($raw)) $raw = json_decode($raw, true);
        $raw = is_array($raw) ? $raw : [];

        $candidates = [];

        foreach (['supportDigits', 'numDocSustentoDigits', 'numDocSustento'] as $k) {
            if (!isset($raw[$k])) continue;
            $val = $raw[$k];
            if (is_array($val)) $candidates = array_merge($candidates, $val);
            else $candidates[] = $val;
        }

        if (isset($raw['impuestos']) && is_array($raw['impuestos'])) {
            foreach ($raw['impuestos'] as $imp) {
                if (!is_array($imp)) continue;

                if (!empty($imp['numDocSustentoDigits'])) $candidates[] = $imp['numDocSustentoDigits'];
                if (!empty($imp['numDocSustento'])) $candidates[] = $imp['numDocSustento'];

                $est = preg_replace('/\D+/', '', (string)($imp['estabDocSustento'] ?? ''));
                $pto = preg_replace('/\D+/', '', (string)($imp['ptoEmiDocSustento'] ?? ''));
                $sec = preg_replace('/\D+/', '', (string)($imp['secuencialDocSustento'] ?? ''));
                if ($est && $pto && $sec) {
                    $sec = str_pad($sec, 9, '0', STR_PAD_LEFT);
                    $candidates[] = $est.$pto.$sec;
                }
            }
        }

        if (isset($raw['docsSustento']) && is_array($raw['docsSustento'])) {
            foreach ($raw['docsSustento'] as $docSustento) {
                if (!is_array($docSustento)) continue;
                if (!empty($docSustento['digits15'])) $candidates[] = $docSustento['digits15'];
                if (!empty($docSustento['digitsFromNum'])) $candidates[] = $docSustento['digitsFromNum'];
                if (!empty($docSustento['numDocSustento'])) $candidates[] = $docSustento['numDocSustento'];
            }
        }

        $digits = [];
        foreach ($candidates as $candidate) {
            $d15 = $this->normalizeInvoiceDigits15($candidate);
            if ($d15) $digits[] = $d15;
        }

        return array_values(array_unique($digits));
    }

    private function normalizeInvoiceDigits15($value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string)$value);
        if (!$digits) return null;
        if (strlen($digits) > 15) $digits = substr($digits, -15);
        if (strlen($digits) !== 15) return null;
        return $digits;
    }

    private function stringifyValue($value): string
    {
        if (is_null($value)) return 'null';
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        }
        if (is_numeric($value)) {
            return (string)$this->roundMoney((float)$value);
        }
        return (string)$value;
    }

    private function roundMoney(float $value): float
    {
        return round($value, 2);
    }

    private function toFloat($value): float
    {
        $s = trim((string)$value);
        $s = str_replace([' ', "\t", "\n"], '', $s);
        $s = str_replace(',', '.', $s);
        return (float)$s;
    }

    private function newSummary(): array
    {
        return [
            'missing_xml_stage_files_found' => 0,
            'missing_xml_stage_files_reprocessed' => 0,
            'missing_xml_stage_files_failed' => 0,
            'missing_xml_stage_file_ids_reprocessed' => [],
            'missing_xml_stage_file_ids_failed' => [],
            '_missing_xml_stage_file_failed_ids' => [],

            'retentions_scanned' => 0,
            'retentions_without_support' => 0,
            'retentions_without_invoice_match' => 0,
            'retention_documents_updated' => 0,
            'invoices_updated' => 0,
            'payment_orders_updated' => 0,

            'affected_invoice_ids' => [],
            'affected_invoices_count' => 0,
            'affected_payment_order_ids' => [],
            'affected_payment_orders_count' => 0,

            'invoice_field_changes' => [],
            'payment_order_field_changes' => [],

            '_changed_invoice_ids' => [],
            '_changed_payment_order_ids' => [],
        ];
    }

    private function hasRetentionColumns(): bool
    {
        return Schema::hasColumn('invoice_xml_documents', 'ret_access_key')
            && Schema::hasColumn('invoice_xml_documents', 'ret_withholding_total')
            && Schema::hasColumn('invoice_xml_documents', 'ret_raw')
            && Schema::hasColumn('invoice_xml_documents', 'ret_stage_file_id')
            && Schema::hasColumn('invoice_xml_documents', 'ret_emission_date');
    }
}
