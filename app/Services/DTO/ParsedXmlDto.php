<?php

namespace App\Services\DTO;

class ParsedXmlDto
{
    public function __construct(
        public string $docType,
        public ?string $accessKey,
        public ?string $estab,
        public ?string $ptoEmi,
        public ?string $sequential,
        public ?string $emissionDate,
        public ?string $issuerRuc,
        public ?string $issuerName,
        public ?string $receiverRuc,
        public ?string $receiverName,
        public float $subtotal,
        public float $taxTotal,
        public float $withholdingTotal,
        public float $total,
        /** @var array<int,array> */
        public array $items,
        public array $raw
    ) {}
}
