<?php

namespace App\Http\Requests\Agenciamiento\Concerns;

use App\Models\Agenciamiento\AgencyContract;
use Illuminate\Validation\Validator;

trait ValidatesAgencyContractInsurerRamoUnique
{
    /**
     * Un alta nueva no puede repetir insurer_id + ramo_id + contract_date.
     * Una edición que conserva esa clave sí puede guardarse aunque exista
     * otro contrato histórico con la misma terna.
     * Si la edición cambia la clave, no puede ocuparla otro contrato.
     *
     * No hay índice UNIQUE: los históricos 17 y 18 comparten terna.
     * Dos altas simultáneas pueden pasar esta consulta. Esa carrera queda
     * pendiente hasta decidir si los históricos se conservan para siempre.
     */
    protected function validateUniqueInsurerRamo(Validator $validator, ?int $ignoreContractId = null): void
    {
        $validator->after(function (Validator $validator) use ($ignoreContractId): void {
            if ($validator->errors()->has('insurer_id')
                || $validator->errors()->has('ramo_id')
                || $validator->errors()->has('contract_date')) {
                return;
            }

            $insurerId = $this->input('insurer_id');
            $ramoId = $this->input('ramo_id');
            $contractDate = $this->input('contract_date');

            if ($insurerId === null || $insurerId === '' || $ramoId === null || $ramoId === '' || $contractDate === null || $contractDate === '') {
                return;
            }

            if ($ignoreContractId !== null && $this->keepsBusinessKey($ignoreContractId, (int) $insurerId, (int) $ramoId, (string) $contractDate)) {
                return;
            }

            $query = AgencyContract::query()
                ->where('insurer_id', (int) $insurerId)
                ->where('ramo_id', (int) $ramoId)
                ->whereDate('contract_date', $contractDate);

            if ($ignoreContractId !== null) {
                $query->whereKeyNot($ignoreContractId);
            }

            if (! $query->exists()) {
                return;
            }

            $message = 'Ya existe un contrato de agenciamiento para la aseguradora, ramo y fecha seleccionados.';
            $validator->errors()->add('insurer_id', $message);
            $validator->errors()->add('ramo_id', $message);
            $validator->errors()->add('contract_date', $message);
        });
    }

    private function keepsBusinessKey(int $contractId, int $insurerId, int $ramoId, string $contractDate): bool
    {
        $current = AgencyContract::query()->find($contractId);
        if ($current === null) {
            return false;
        }

        $storedDate = $current->contract_date?->format('Y-m-d') ?? substr((string) $current->contract_date, 0, 10);

        return (int) $current->insurer_id === $insurerId
            && (int) $current->ramo_id === $ramoId
            && $storedDate === substr($contractDate, 0, 10);
    }
}
