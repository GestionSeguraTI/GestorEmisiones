<?php

namespace App\Services\Crm;

use App\Models\Crm\CrmOpportunity;
use App\Models\Crm\CrmOpportunityFile;
use App\Models\Crm\CrmOpportunityLog;
use App\Models\File;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;

class OpportunityDocumentService
{
    public function __construct(private readonly FileService $fileService) {}

    public function statusDefinition(?string $statusSlug): array
    {
        $definition = config("crm.documents.status_requirements.{$statusSlug}", []);

        return [
            'required' => array_values($definition['required'] ?? []),
            'optional' => array_values($definition['optional'] ?? []),
        ];
    }

    public function visibleTypes(?string $statusSlug): array
    {
        $definition = $this->statusDefinition($statusSlug);
        $configuredTypes = array_keys(config('crm.documents.types', []));

        return array_values(array_intersect(
            array_unique([...$definition['required'], ...$definition['optional']]),
            $configuredTypes
        ));
    }

    public function hasCurrentDocument(?CrmOpportunity $opportunity, string $documentType): bool
    {
        return $opportunity !== null
            && $opportunity->files()
                ->where('document_type', $documentType)
                ->where('is_current', true)
                ->exists();
    }

    public function storeFile(
        CrmOpportunity $opportunity,
        UploadedFile $uploadedFile,
        array $metadata = [],
        array &$storedPaths = []
    ): File {
        $file = $this->fileService->store('crm', $opportunity, $uploadedFile, null, $metadata);
        $storedPaths[] = ['disk' => $file->disk, 'path' => $file->path];

        return $file;
    }

    /**
     * @param  array<string, UploadedFile[]>  $uploads
     * @param  array<int, array{disk: string, path: string}>  $storedPaths
     * @param  array<int, array{disk: string, path: string}>  $obsoletePaths
     * @return array<int, array<string, mixed>>
     */
    public function store(
        CrmOpportunity $opportunity,
        CrmOpportunityLog $log,
        int $userId,
        array $uploads,
        array &$storedPaths,
        array &$obsoletePaths
    ): array {
        $stored = [];
        $types = config('crm.documents.types', []);

        foreach ($uploads as $documentType => $files) {
            $typeConfig = $types[$documentType] ?? null;

            if (! $typeConfig || $files === []) {
                continue;
            }

            if (! ($typeConfig['multiple'] ?? false)) {
                $this->retireCurrentDocuments($opportunity, $documentType, $typeConfig, $obsoletePaths);
            }

            foreach ($files as $uploadedFile) {
                $fileRecord = $this->storeFile(
                    $opportunity,
                    $uploadedFile,
                    ['document_type' => $documentType, 'log_id' => $log->id],
                    $storedPaths
                );

                $file = CrmOpportunityFile::create([
                    'opportunity_id' => $opportunity->id,
                    'file_id'        => $fileRecord->id,
                    'log_id'         => $log->id,
                    'user_id'        => $userId,
                    'document_type'  => $documentType,
                    'is_current'     => true,
                    'disk'           => $fileRecord->disk,
                    'path'           => $fileRecord->path,
                    'original_name'  => $uploadedFile->getClientOriginalName(),
                    'mime'           => $uploadedFile->getClientMimeType(),
                    'size'           => $uploadedFile->getSize(),
                ]);

                if ($documentType === config('crm.documents.payment_type_slug', 'documento-pago')) {
                    $opportunity->payment_document_file_id = $file->id;
                    $opportunity->save();
                }

                $stored[] = [
                    'file_id'       => $file->id,
                    'document_type' => $documentType,
                    'label'         => $typeConfig['label'] ?? $documentType,
                    'original_name' => $file->original_name,
                ];
            }
        }

        return $stored;
    }

    /**
     * @param  array<string, mixed>  $typeConfig
     * @param  array<int, array{disk: string, path: string}>  $obsoletePaths
     */
    private function retireCurrentDocuments(
        CrmOpportunity $opportunity,
        string $documentType,
        array $typeConfig,
        array &$obsoletePaths
    ): void {
        $currentFiles = $opportunity->files()
            ->where('document_type', $documentType)
            ->where('is_current', true)
            ->get();

        foreach ($currentFiles as $currentFile) {
            if ($typeConfig['keep_previous'] ?? true) {
                $currentFile->update(['is_current' => false]);

                continue;
            }

            $obsoletePaths[] = [
                'disk' => $currentFile->disk,
                'path' => $currentFile->path,
            ];
            $currentFile->delete();
        }
    }
}
