<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationFile;
use App\Models\File;
use App\Models\User;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QuotationAttachmentService
{
    public function __construct(private readonly FileService $fileService) {}

    public function rules(): array
    {
        $configuration = config('credivehiculos.attachments', []);
        $types = $configuration['types'] ?? [];
        $slugs = array_values(array_unique([
            ...($configuration['required'] ?? []),
            ...($configuration['optional'] ?? []),
        ]));

        if ($slugs === []) {
            return ['attachments' => ['nullable', 'array']];
        }

        $rules = ['attachments' => ['nullable', 'array']];
        foreach ($slugs as $slug) {
            $type = $types[$slug] ?? [];
            $rules["attachments.{$slug}"] = [
                'nullable',
                'array',
                'max:'.(int) ($type['max_files'] ?? 1),
            ];
            $rules["attachments.{$slug}.*"] = [
                'file',
                'max:'.(int) ($type['max_kb'] ?? 2048),
                'mimes:'.implode(',', $type['mimes'] ?? ['pdf', 'jpg', 'jpeg', 'png', 'webp']),
            ];
        }

        return $rules;
    }

    /** @param array<string, UploadedFile|UploadedFile[]> $uploads */
    public function store(Quotation $quotation, array $uploads, User $user): array
    {
        $types = config('credivehiculos.attachments.types', []);
        $allowed = array_values(array_unique([
            ...config('credivehiculos.attachments.required', []),
            ...config('credivehiculos.attachments.optional', []),
        ]));
        $stored = [];
        $files = [];
        $connection = $quotation->getConnectionName() ?? 'mysql';

        try {
            DB::connection($connection)->transaction(function () use ($quotation, $uploads, $user, $types, $allowed, &$stored, &$files, $connection): void {
                foreach ($uploads as $slug => $items) {
                    if (! in_array($slug, $allowed, true)) {
                        throw ValidationException::withMessages(["attachments.{$slug}" => 'El tipo de archivo no está configurado.']);
                    }

                    $items = is_array($items) ? $items : [$items];
                    if ($items === []) {
                        continue;
                    }

                    if (! ($types[$slug]['multiple'] ?? false)) {
                        $quotation->files()
                            ->where('document_type', $slug)
                            ->where('is_current', true)
                            ->update(['is_current' => false]);
                    }

                    foreach ($items as $upload) {
                        if (! $upload instanceof UploadedFile) {
                            continue;
                        }

                        $file = $this->fileService->store(
                            domain: 'credivehiculos',
                            owner: $quotation,
                            upload: $upload,
                            metadata: ['document_type' => $slug, 'quotation_id' => $quotation->id],
                            connectionName: $connection,
                        );
                        $stored[] = $file;

                        $fileData = [
                            'quotation_id' => $quotation->id,
                            'file_id' => $file->id,
                            'document_type' => $slug,
                            'is_current' => true,
                        ];
                        if (Schema::connection($connection)->hasColumn('cot_quotation_files', 'user_uuid')) {
                            $fileData['user_uuid'] = $user->uuid;
                        } elseif (Schema::connection($connection)->hasColumn('cot_quotation_files', 'user_id')) {
                            $fileData['user_id'] = $user->id;
                        }
                        $relation = QuotationFile::on($connection)->create($fileData);
                        $files[] = $relation->load('file');
                    }
                }
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $file) {
                $this->fileService->delete($file);
            }

            throw $exception;
        }

        return $files;
    }

    public function validateRequired(Quotation $quotation): void
    {
        foreach (config('credivehiculos.attachments.required', []) as $slug) {
            if (! $quotation->files()->where('document_type', $slug)->where('is_current', true)->exists()) {
                throw ValidationException::withMessages([
                    "attachments.{$slug}" => 'Debe cargar este documento antes de enviar la cotización a SISE.',
                ]);
            }
        }
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function serialize(Quotation $quotation): array
    {
        $quotation->loadMissing(['files.file', 'product']);
        return $quotation->files
            ->where('is_current', true)
            ->filter(fn (QuotationFile $relation): bool => $relation->file !== null)
            ->groupBy('document_type')
            ->map(fn ($relations) => $relations->map(fn (QuotationFile $relation): array => [
                'id' => $relation->id,
                'original_name' => $relation->file->original_name,
                'mime' => $relation->file->mime,
                'size' => $relation->file->size,
                'uploaded_at' => $relation->created_at?->toISOString(),
                'preview_url' => route('cotizadores.product.files.view', [$quotation->product->identifier, $quotation->id, $relation->file->public_id, 'inline' => 1]),
                'download_url' => route('cotizadores.product.files.view', [$quotation->product->identifier, $quotation->id, $relation->file->public_id]),
            ])->values()->all())->all();
    }
}
