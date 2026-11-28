<?php

namespace App\Services\Endosos;

use App\Models\Endosos\EndosoContract;
use Illuminate\Support\Facades\DB;

class OdooContractService
{
    public function __construct(private readonly EndosoObjectNormalizer $objects) {}
    public function store(array $payload): EndosoContract
    {
        $row = array_is_list($payload) ? ($payload[0] ?? []) : $payload;

        return DB::transaction(function () use ($row) {
            $contract = EndosoContract::updateOrCreate(
                ['codigo_externo' => $row['codigo_externo']],
                array_diff_key($row, array_flip([
                    'comisiones',
                    'objetos',
                    'cuotas',
                    'send_status',
                    'odoo_contract_id',
                    'odoo_movement_id',
                    'odoo_contract_name',
                    'last_send_error',
                    'last_sent_at',
                ]))
            );

            $contract->commissions()->delete();
            $contract->objects()->delete();
            $contract->installments()->delete();

            foreach (($row['comisiones'] ?? []) as $commission) {
                $contract->commissions()->create($commission);
            }

            foreach (($row['objetos'] ?? []) as $object) {
                $contract->objects()->create($this->objects->forPersistence((array) $object));
            }

            foreach (($row['cuotas'] ?? []) as $installment) {
                $contract->installments()->create($installment);
            }

            return $contract->load('client', 'insured', 'payer', 'ramo', 'commissions', 'objects', 'installments');
        });
    }
}
