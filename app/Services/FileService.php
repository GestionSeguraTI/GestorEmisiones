<?php

namespace App\Services;

use App\Contracts\FileStorageInterface;
use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileService
{
    public function storage(string $domain, ?string $disk = null): FileStorageInterface
    {
        $configured = config("files.domains.{$domain}");
        if (! is_array($configured)) {
            throw new \InvalidArgumentException("Dominio de archivos no configurado: {$domain}");
        }

        return new \App\Infrastructure\Storage\LaravelFileStorage(
            $disk ?: ($configured['disk'] ?? config('files.default_disk'))
        );
    }

    public function store(
        string $domain,
        Model $owner,
        UploadedFile $upload,
        ?string $disk = null,
        array $metadata = [],
        ?string $connectionName = null,
    ): File
    {
        $configured = config("files.domains.{$domain}");
        if (! is_array($configured)) {
            throw new \InvalidArgumentException("Dominio de archivos no configurado: {$domain}");
        }
        $uuid = (string) Str::uuid();
        $publicId = (string) Str::ulid();
        $extension = strtolower($upload->getClientOriginalExtension() ?: 'bin');
        $ownerPublicId = $owner->public_id ?? $owner->uuid;
        if (! $ownerPublicId) {
            throw new \InvalidArgumentException("La entidad propietaria debe tener public_id o uuid para almacenar archivos.");
        }
        $path = trim($configured['base_path'], '/').'/'.$ownerPublicId.'/'.$uuid.'.'.$extension;
        $effectiveDisk = $disk ?: ($configured['disk'] ?? config('files.default_disk'));
        $contents = file_get_contents($upload->getRealPath());
        if ($contents === false) {
            throw new \RuntimeException('No se pudo leer el archivo recibido.');
        }

        $storage = $this->storage($domain, $effectiveDisk);
        $storage->put($path, $contents, ['visibility' => 'private']);

        try {
            $connection = $connectionName ?? $owner->getConnectionName();
            $fileData = [
                'uuid' => $uuid,
                'public_id' => $publicId,
                'domain_slug' => $domain,
                'owner_uuid' => (string) $ownerPublicId,
                'disk' => $effectiveDisk,
                'path' => $path,
                'original_name' => $upload->getClientOriginalName(),
                'stored_name' => basename($path),
                'mime' => $upload->getMimeType(),
                'size' => $upload->getSize() ?: strlen($contents),
                'checksum_sha256' => hash('sha256', $contents),
                'metadata' => $metadata,
            ];
            if ($connection && Schema::connection($connection)->hasColumn('files', 'created_by_user_uuid')) {
                $fileData['created_by_user_uuid'] = auth()->user()?->uuid;
            } elseif (Schema::hasColumn('files', 'created_by')) {
                $fileData['created_by'] = auth()->id();
            }

            $fileQuery = $connection ? File::on($connection) : File::query();
            $transaction = $connection ? DB::connection($connection) : DB::connection();

            return $transaction->transaction(fn () => $fileQuery->create($fileData));
        } catch (\Throwable $exception) {
            $storage->delete($path);
            throw $exception;
        }
    }

    public function storeContents(
        string $domain,
        Model $owner,
        string $contents,
        string $originalName,
        string $mime,
        ?string $disk = null,
        array $metadata = [],
        ?string $connectionName = null,
        ?string $createdByUserUuid = null,
    ): File {
        $configured = config("files.domains.{$domain}");
        if (! is_array($configured)) {
            throw new \InvalidArgumentException("Dominio de archivos no configurado: {$domain}");
        }

        if ($contents === '') {
            throw new \InvalidArgumentException('El contenido del archivo no puede estar vacío.');
        }

        $originalName = basename(str_replace('\\', '/', $originalName));
        $uuid = (string) Str::uuid();
        $publicId = (string) Str::ulid();
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'bin');
        $ownerPublicId = $owner->public_id ?? $owner->uuid;
        if (! $ownerPublicId) {
            throw new \InvalidArgumentException('La entidad propietaria debe tener public_id o uuid para almacenar archivos.');
        }

        $path = trim($configured['base_path'], '/').'/'.$ownerPublicId.'/'.$uuid.'.'.$extension;
        $effectiveDisk = $disk ?: ($configured['disk'] ?? config('files.default_disk'));
        $storage = $this->storage($domain, $effectiveDisk);
        $storage->put($path, $contents, ['visibility' => 'private']);

        try {
            $connection = $connectionName ?? $owner->getConnectionName();
            $fileData = [
                'uuid' => $uuid,
                'public_id' => $publicId,
                'domain_slug' => $domain,
                'owner_uuid' => (string) $ownerPublicId,
                'disk' => $effectiveDisk,
                'path' => $path,
                'original_name' => $originalName,
                'stored_name' => basename($path),
                'mime' => $mime,
                'size' => strlen($contents),
                'checksum_sha256' => hash('sha256', $contents),
                'metadata' => $metadata,
            ];

            if ($connection && Schema::connection($connection)->hasColumn('files', 'created_by_user_uuid')) {
                $fileData['created_by_user_uuid'] = $createdByUserUuid ?? auth()->user()?->uuid;
            } elseif (
                $connection
                    ? Schema::connection($connection)->hasColumn('files', 'created_by')
                    : Schema::hasColumn('files', 'created_by')
            ) {
                $fileData['created_by'] = auth()->id();
            }

            $fileQuery = $connection ? File::on($connection) : File::query();
            $transaction = $connection ? DB::connection($connection) : DB::connection();

            return $transaction->transaction(fn () => $fileQuery->create($fileData));
        } catch (\Throwable $exception) {
            $storage->delete($path);
            throw $exception;
        }
    }

    public function get(File $file): string
    {
        abort_unless($this->belongsToConfiguredDomain($file), 404);

        return $this->storage($file->domain_slug, $file->disk)->get($file->path);
    }

    public function exists(File $file): bool
    {
        return $this->belongsToConfiguredDomain($file)
            && $this->storage($file->domain_slug, $file->disk)->exists($file->path);
    }

    public function temporaryUrl(File $file, \DateTimeInterface $expiration, array $options = []): string
    {
        abort_unless($this->belongsToConfiguredDomain($file), 404);

        return $this->storage($file->domain_slug, $file->disk)->temporaryUrl($file->path, $expiration, $options);
    }

    public function view(File $file, bool $download = false): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        abort_unless($this->belongsToConfiguredDomain($file), 404);

        $storage = $this->storage($file->domain_slug, $file->disk);
        abort_unless($this->exists($file), 404);

        $filename = basename(str_replace('\\', '/', str_replace(["\r", "\n"], '', $file->original_name ?: $file->stored_name)));
        $fallback = Str::ascii($filename) ?: 'documento';
        $disposition = HeaderUtils::makeDisposition($download ? 'attachment' : 'inline', $filename, $fallback);

        if (config("filesystems.disks.{$file->disk}.driver") === 's3') {
            return redirect()->away($this->temporaryUrl($file, now()->addMinutes(5), [
                'ResponseContentDisposition' => $disposition,
                'ResponseContentType' => $file->mime ?: 'application/octet-stream',
            ]));
        }

        $stream = $storage->readStream($file->path);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'Content-Disposition' => $disposition,
            'Content-Length' => (string) $file->size,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(File $file): void
    {
        abort_unless($this->belongsToConfiguredDomain($file), 404);

        $storage = $this->storage($file->domain_slug, $file->disk);
        if ($storage->exists($file->path) && ! $storage->delete($file->path)) {
            throw new \RuntimeException('No se pudo eliminar el archivo almacenado.');
        }

        $file->delete();
    }

    private function belongsToConfiguredDomain(File $file): bool
    {
        return is_array(config("files.domains.{$file->domain_slug}"));
    }
}
