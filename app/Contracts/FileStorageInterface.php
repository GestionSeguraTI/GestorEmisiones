<?php

namespace App\Contracts;

use DateTimeInterface;

interface FileStorageInterface
{
    public function put(string $path, string $contents, array $options = []): void;
    public function get(string $path): string;
    public function exists(string $path): bool;
    public function delete(string $path): bool;
    public function temporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string;
    public function readStream(string $path);
}
