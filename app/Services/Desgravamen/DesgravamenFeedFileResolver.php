<?php

namespace App\Services\Desgravamen;

use App\Models\File;
use App\Models\ZurichFeedBatch;
use App\Services\FileService;
use Illuminate\Support\Facades\Storage;

class DesgravamenFeedFileResolver
{
    /** @var list<string> */
    private array $temporaryPaths = [];

    public function __construct(private readonly FileService $fileService) {}

    public function localPath(ZurichFeedBatch $batch): string
    {
        if ($batch->file_id !== null) {
            $file = $batch->relationLoaded('file')
                ? $batch->file
                : $batch->file()->first();

            if (! $file instanceof File) {
                throw new \RuntimeException("El batch {$batch->id} tiene file_id pero no existe el File asociado.");
            }

            return $this->materializeTemporaryLocalPath($file);
        }

        if (empty($batch->stored_path)) {
            throw new \RuntimeException("El batch {$batch->id} no tiene file_id ni stored_path legible.");
        }

        return Storage::path($batch->stored_path);
    }

    public function cleanup(): void
    {
        foreach ($this->temporaryPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $this->temporaryPaths = [];
    }

    private function materializeTemporaryLocalPath(File $file): string
    {
        $extension = strtolower(pathinfo($file->path, PATHINFO_EXTENSION) ?: 'xlsx');
        $directory = storage_path('app/tmp/desgravamen');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new \RuntimeException('No se pudo crear el directorio temporal de Desgravamen.');
        }

        $temporaryPath = $directory.DIRECTORY_SEPARATOR.uniqid('feed_'.$file->id.'_', true).'.'.$extension;

        $storage = $this->fileService->storage($file->domain_slug, $file->disk);
        $stream = $storage->readStream($file->path);
        if (! is_resource($stream)) {
            throw new \RuntimeException("No se pudo leer el stream del File {$file->id}.");
        }

        $target = fopen($temporaryPath, 'wb');
        if ($target === false) {
            fclose($stream);
            throw new \RuntimeException('No se pudo crear el archivo temporal de Desgravamen.');
        }

        try {
            stream_copy_to_stream($stream, $target);
        } finally {
            fclose($stream);
            fclose($target);
        }

        $this->temporaryPaths[] = $temporaryPath;

        return $temporaryPath;
    }
}
