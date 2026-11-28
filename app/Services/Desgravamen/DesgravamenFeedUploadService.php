<?php

namespace App\Services\Desgravamen;

use App\Jobs\DesgravamenFeed;
use App\Jobs\ProcessZurichFeedBatch;
use App\Models\ZurichFeedBatch;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;

class DesgravamenFeedUploadService
{
    public function __construct(private readonly FileService $fileService) {}

    public function store(UploadedFile $uploadedFile, int $insurerId, ?int $userId, ?int $productId = null): ZurichFeedBatch
    {
        $batch = ZurichFeedBatch::query()->create([
            'user_id' => $userId,
            'insurer_id' => $insurerId,
            'product_id' => $productId,
            'original_filename' => $uploadedFile->getClientOriginalName(),
            'status' => 'queued',
        ]);

        try {
            $file = $this->fileService->store(
                domain: 'desgravamen',
                owner: $batch,
                upload: $uploadedFile,
                disk: null,
                metadata: [
                    'insurer_id' => $insurerId,
                    'upload_type' => 'desgravamen-feed',
                ],
            );
        } catch (\Throwable $exception) {
            $batch->update([
                'status' => 'failed',
                'last_error' => $exception->getMessage(),
                'finished_at' => now(),
            ]);

            throw $exception;
        }

        $batch->update([
            'file_id' => $file->id,
            'stored_path' => $file->path,
            'original_filename' => $uploadedFile->getClientOriginalName(),
        ]);

        if ($insurerId === 30) {
            ProcessZurichFeedBatch::dispatch($batch->id, $insurerId);
        }

        DesgravamenFeed::dispatch($batch->id, $insurerId);

        return $batch->fresh();
    }
}
