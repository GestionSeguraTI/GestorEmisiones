<?php

namespace App\Data\Nps;

class CreateNpsAttemptData
{
    public function __construct(
        public readonly int $questionTypeId,
        public readonly ?int $clientId = null,
        public readonly ?int $promoterId = null,
        public readonly ?int $executiveId = null,
        public readonly ?int $createdBy = null,
        public readonly string $source = 'front',
        public readonly ?string $expiresAt = null,
        public readonly ?array $metadata = null,
    ) {
    }
}
