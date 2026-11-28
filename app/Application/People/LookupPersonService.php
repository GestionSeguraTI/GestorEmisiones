<?php

namespace App\Application\People;

use App\Infrastructure\Datofast\DatofastClient;
use Illuminate\Support\Facades\Cache;

class LookupPersonService
{
    public function __construct(
        private readonly DatofastClient $client
    ) {}

    public function byCedula(string $cedula): array
    {
        return Cache::remember(
            key: "datofast.persona.{$cedula}",
            ttl: now()->addHours(6),
            callback: fn () => $this->client->getPersona($cedula),
        );
    }
}
