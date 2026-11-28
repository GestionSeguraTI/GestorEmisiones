<?php

namespace App\Jobs;

use App\Models\InvoiceXmlDocument;
use App\Models\InvoiceXmlItem;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use App\Models\PaymentOrderStageFile;
use App\Services\FileService;
use App\Services\InvoiceRetentionReconciliationService;
use App\Services\XmlInvoiceParser;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ParseXmlJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public int $paymentOrderId,
        public int $stageFileId,
        public int $triggeredByUserId,
    ) {}

    public function handle(
        XmlInvoiceParser $parser,
        InvoiceRetentionReconciliationService $retentionReconciliation,
        FileService $fileService
    ): void {
        try {
            /** @var PaymentOrder $po */
            $po = PaymentOrder::query()->findOrFail($this->paymentOrderId);

            /** @var PaymentOrderStageFile $stageFile */
            $stageFile = PaymentOrderStageFile::query()
                ->where('payment_order_id', $po->id)
                ->with('file')
                ->findOrFail($this->stageFileId);

            if (($stageFile->type ?? null) !== 'xml') {
                return;
            }

            $xmlContent = $this->resolveXmlContent($stageFile, $fileService);
            if ($xmlContent === null) {
                $this->markAsError($po->id, $stageFile->id, 'Archivo XML no encontrado en storage.');

                return;
            }

            DB::transaction(function () use ($parser, $retentionReconciliation, $po, $stageFile, $xmlContent) {
                try {
                    $dto = $parser->parse($xmlContent);
                    $docType = $dto->docType ?? 'OTRO';
                } catch (\Throwable $e) {
                    $docType = 'OTRO';

                    InvoiceXmlDocument::query()->updateOrCreate(
                        [
                            'payment_order_id' => $po->id,
                            'stage_file_id' => $stageFile->id,
                        ],
                        [
                            'doc_type' => $docType,
                            'parse_status' => 'error',
                            'parse_error' => mb_substr(trim($e->getMessage()) ?: 'Error al parsear XML.', 0, 2000),
                            'raw' => ['root' => 'error'],
                        ]
                    );

                    $this->log($po->id, $this->triggeredByUserId, 'xml_parsed_error', 'Error al parsear XML', [
                        'stage_file_id' => $stageFile->id,
                        'doc_type' => $docType,
                    ]);

                    return;
                }

                $doc = InvoiceXmlDocument::query()->updateOrCreate(
                    [
                        'payment_order_id' => $po->id,
                        'stage_file_id' => $stageFile->id,
                    ],
                    [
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
                    ]
                );

                if ($docType === 'FACTURA') {
                    InvoiceXmlItem::query()
                        ->where('invoice_xml_document_id', $doc->id)
                        ->delete();

                    foreach (($dto->items ?? []) as $item) {
                        InvoiceXmlItem::query()->create([
                            'invoice_xml_document_id' => $doc->id,
                            'code' => $item['code'] ?? null,
                            'description' => $item['description'] ?? null,
                            'quantity' => (float) ($item['quantity'] ?? 0),
                            'unit_price' => (float) ($item['unit_price'] ?? 0),
                            'discount' => (float) ($item['discount'] ?? 0),
                            'subtotal' => (float) ($item['subtotal'] ?? 0),
                            'tax' => (float) ($item['tax'] ?? 0),
                            'total' => (float) ($item['total'] ?? 0),
                            'meta' => $item['meta'] ?? $item,
                        ]);
                    }
                }

                if ($docType === 'RETENCION') {
                    $retentionReconciliation->syncForRetentionDocument($doc);
                }

                if ($docType === 'FACTURA') {
                    $retDocs = InvoiceXmlDocument::query()
                        ->where('payment_order_id', $po->id)
                        ->where('doc_type', 'RETENCION')
                        ->whereIn('parse_status', ['ok', 'warning'])
                        ->get();

                    foreach ($retDocs as $ret) {
                        $retentionReconciliation->syncForRetentionDocument($ret);
                    }
                }

                $this->log($po->id, $this->triggeredByUserId, 'xml_parsed_ok', null, [
                    'stage_file_id' => $stageFile->id,
                    'document_id' => $doc->id,
                    'doc_type' => $doc->doc_type,
                    'access_key' => $doc->access_key,
                ]);
            });
        } catch (ModelNotFoundException $e) {
            // no-op
        } catch (Exception $e) {
            Log::error('ParseXmlJob failed', [
                'paymentOrderId' => $this->paymentOrderId,
                'stageFileId' => $this->stageFileId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function resolveXmlContent(PaymentOrderStageFile $stageFile, FileService $fileService): ?string
    {
        if ($stageFile->file_id && $stageFile->file) {
            $central = $stageFile->file;
            $domain = $central->domain_slug ?: 'payment_orders';
            $storage = $fileService->storage($domain, $central->disk);

            if (! $central->path || ! $storage->exists($central->path)) {
                return null;
            }

            return $storage->get($central->path);
        }

        $disk = $stageFile->disk ?: 'payment_orders';
        $path = $stageFile->path;

        if (! $path || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        return Storage::disk($disk)->get($path);
    }

    private function markAsError(int $paymentOrderId, int $stageFileId, string $message): void
    {
        DB::transaction(function () use ($paymentOrderId, $stageFileId, $message) {
            InvoiceXmlDocument::query()->updateOrCreate(
                [
                    'payment_order_id' => $paymentOrderId,
                    'stage_file_id' => $stageFileId,
                ],
                [
                    'doc_type' => 'OTRO',
                    'parse_status' => 'error',
                    'parse_error' => mb_substr(trim($message) ?: 'Error al parsear XML.', 0, 2000),
                    'raw' => ['root' => 'error'],
                ]
            );

            $this->log($paymentOrderId, $this->triggeredByUserId, 'xml_parsed_error', $message, [
                'stage_file_id' => $stageFileId,
                'doc_type' => 'OTRO',
            ]);
        });
    }

    private function log(int $paymentOrderId, int $userId, string $event, ?string $comment = null, array $meta = []): void
    {
        PaymentOrderLog::query()->create([
            'payment_order_id' => $paymentOrderId,
            'user_id' => $userId,
            'event' => $event,
            'comment' => $comment,
            'meta' => $meta,
        ]);
    }
}
