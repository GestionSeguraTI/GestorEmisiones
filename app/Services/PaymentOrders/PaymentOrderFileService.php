<?php

namespace App\Services\PaymentOrders;

use App\Models\File;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderStageFile;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentOrderFileService
{
    public function __construct(private readonly FileService $fileService) {}

    public function store(
        PaymentOrder $paymentOrder,
        UploadedFile $upload,
        string $stage,
        string $type,
        int $uploadedBy,
        array $attributes = []
    ): PaymentOrderStageFile {
        if (empty($paymentOrder->public_id)) {
            $paymentOrder->refresh();
        }

        $file = $this->fileService->store(
            domain: 'payment_orders',
            owner: $paymentOrder,
            upload: $upload,
            disk: null,
            metadata: array_filter([
                'payment_order_id' => $paymentOrder->id,
                'stage' => $stage,
                'type' => $type,
            ])
        );

        try {
            return PaymentOrderStageFile::query()->create([
                'payment_order_id' => $paymentOrder->id,
                'file_id' => $file->id,
                'stage' => $stage,
                'type' => $type,
                'original_name' => $file->original_name,
                'disk' => $file->disk,
                'path' => $file->path,
                'mime' => $file->mime,
                'size' => $file->size,
                'version' => (int) ($attributes['version'] ?? 1),
                'sha256' => $file->checksum_sha256,
                'uploaded_by' => $uploadedBy,
            ]);
        } catch (\Throwable $exception) {
            $this->fileService->delete($file);
            throw $exception;
        }
    }

    public function view(PaymentOrderStageFile $stageFile, bool $download = false): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        $stageFile->loadMissing('file');

        if ($stageFile->file_id && $stageFile->file instanceof File) {
            return $this->fileService->view($stageFile->file, $download);
        }

        $disk = $stageFile->disk ?: 'payment_orders';
        abort_unless(Storage::disk($disk)->exists($stageFile->path), 404);

        $disposition = $download ? 'attachment' : 'inline';

        return Storage::disk($disk)->response(
            $stageFile->path,
            $stageFile->original_name,
            [
                'Content-Type' => $stageFile->mime ?: 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$stageFile->original_name.'"',
            ]
        );
    }
}
