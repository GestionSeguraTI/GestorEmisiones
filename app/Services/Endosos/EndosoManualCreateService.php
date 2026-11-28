<?php

namespace App\Services\Endosos;

use App\Models\Endosos\EndosoContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EndosoManualCreateService
{
    public const CAMPANA_ORIGEN = 'manual';

    public const CODIGO_FINAL_PREFIX = 'END_';

    private const CODIGO_TEMPORAL_PREFIX = 'TMP-END-';

    public function __construct(private readonly EndosoContractReviewService $review) {}

    /**
     * Crea un endoso en preproducción. No envía a Odoo y no crea comisiones hijas.
     *
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): EndosoContract
    {
        return DB::transaction(function () use ($payload) {
            $contract = new EndosoContract();
            $contract->codigo_externo = self::CODIGO_TEMPORAL_PREFIX.Str::ulid();
            $contract->campana_origen = self::CAMPANA_ORIGEN;
            $contract->estado_contrato = filled($payload['estado_contrato'] ?? null)
                ? $payload['estado_contrato']
                : 'pendiente_revision';
            $contract->send_status = EndosoContract::SEND_PENDING;
            $contract->save();
            $contract->codigo_externo = self::CODIGO_FINAL_PREFIX.$contract->id;
            $contract->save();

            unset(
                $payload['campana_origen'],
                $payload['codigo_externo'],
                $payload['id'],
                $payload['send_status'],
                $payload['comisiones'],
            );
            $payload['estado_contrato'] = $contract->estado_contrato;

            $saved = $this->review->update($contract, $payload);
            $saved->codigo_externo = self::CODIGO_FINAL_PREFIX.$saved->id;
            $saved->campana_origen = self::CAMPANA_ORIGEN;
            $saved->send_status = EndosoContract::SEND_PENDING;
            $saved->save();

            return $saved->fresh([
                'client',
                'insured',
                'payer',
                'ramo',
                'commissions',
                'objects',
                'installments',
            ]);
        });
    }

}
