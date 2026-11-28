<?php

namespace App\Services\Promotoria;

use App\Imports\AgencyVisitsImport;
use App\Models\AgencyVisitFile;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class AgencyVisitFileService
{
    public function __construct(private readonly FileService $fileService) {}

    public function store(UploadedFile $uploadedFile, int $insurerId, ?int $createdBy): array
    {
        $agencyVisitFile = AgencyVisitFile::query()->create([
            'insurer_id' => $insurerId,
            'created_by' => $createdBy,
            'status' => 'pending',
        ]);

        try {
            $file = $this->fileService->store(
                domain: 'promotoria',
                owner: $agencyVisitFile,
                upload: $uploadedFile,
                disk: null,
                metadata: [
                    'insurer_id' => $insurerId,
                    'upload_type' => 'agency-visits',
                ],
            );
        } catch (\Throwable $exception) {
            $agencyVisitFile->update([
                'status' => 'failed',
                'file_id' => null,
            ]);

            throw $exception;
        }

        $agencyVisitFile->update([
            'file_id' => $file->id,
            'status' => 'processing',
        ]);

        try {
            $import = new AgencyVisitsImport($insurerId);
            Excel::import($import, $uploadedFile);

            $summary = $import->summary();
            $agencyVisitFile->update([
                'status' => 'processed',
                'metadata' => $summary,
            ]);

            return $summary;
        } catch (\Throwable $exception) {
            $agencyVisitFile->update([
                'status' => 'failed',
            ]);

            throw $exception;
        }
    }
}
