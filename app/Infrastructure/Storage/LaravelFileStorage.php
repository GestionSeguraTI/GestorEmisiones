<?php

namespace App\Infrastructure\Storage;

use App\Contracts\FileStorageInterface;
use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class LaravelFileStorage implements FileStorageInterface
{
    public function __construct(private readonly string $disk) {}

    private function storage(): FilesystemAdapter
    {
        return Storage::disk($this->disk);
    }

    public function put(string $path, string $contents, array $options = []): void
    {
        if (! $this->storage()->put($path, $contents, $options)) {
            throw new \RuntimeException('No se pudo almacenar el archivo.');
        }
    }

    public function get(string $path): string { return $this->storage()->get($path); }
    public function exists(string $path): bool { return $this->storage()->exists($path); }
    public function delete(string $path): bool { return $this->storage()->delete($path); }
    public function temporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        return $this->storage()->temporaryUrl($path, $expiration, $options);
    }
    public function readStream(string $path) { return $this->storage()->readStream($path); }
}
