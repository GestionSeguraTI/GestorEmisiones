<?php

namespace App\Services\Endosos;

use App\Models\Endosos\EndosoContract;
use Illuminate\Support\Facades\DB;

class EndosoContractReviewService
{
    public function __construct(private readonly EndosoObjectNormalizer $objects) {}
    /**
     * Actualiza el mismo endoso. No crea otro registro.
     * Si no vienen arreglos de detalle, conserva comisiones, objetos y cuotas.
     */
    public function update(EndosoContract $contract, array $payload): EndosoContract
    {
        return DB::transaction(function () use ($contract, $payload) {
            $header = array_diff_key($payload, array_flip([
                'comisiones',
                'objetos',
                'cuotas',
                'codigo_externo',
                'id',
                'send_status',
                'odoo_contract_id',
                'odoo_movement_id',
                'odoo_contract_name',
                'last_send_error',
                'last_sent_at',
            ]));

            $contract->fill($header);
            $contract->save();

            if (array_key_exists('comisiones', $payload)) {
                $contract->commissions()->delete();
                foreach ($payload['comisiones'] ?? [] as $commission) {
                    $contract->commissions()->create($this->withoutIds((array) $commission));
                }
            }

            if (array_key_exists('objetos', $payload)) {
                $contract->objects()->delete();
                foreach ($payload['objetos'] ?? [] as $object) {
                    $row = $this->objects->forPersistence($this->withoutIds((array) $object));
                    $contract->objects()->create($row);
                }
            }

            if (array_key_exists('cuotas', $payload)) {
                $contract->installments()->delete();
                foreach ($payload['cuotas'] ?? [] as $installment) {
                    $contract->installments()->create($this->withoutIds((array) $installment));
                }
            }

            return $contract->fresh([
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

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withoutIds(array $row): array
    {
        unset($row['id'], $row['endoso_contract_id'], $row['created_at'], $row['updated_at']);

        return $row;
    }
}
