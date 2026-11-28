<?php

namespace App\Http\Requests\Agenciamiento\Concerns;

use App\Models\Ramo;
use Illuminate\Validation\Validator;

trait ValidatesAgencyContractRamo
{
    protected function validateAgencyContractRamo(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('ramo_id')) {
                return;
            }

            $ramoId = $this->input('ramo_id');
            if ($ramoId === null || $ramoId === '') {
                return;
            }

            $ramo = Ramo::query()->find($ramoId);
            if (! $ramo) {
                return;
            }

            // Cabecera: solo ramo principal (raíz).
            if ($ramo->parent_id !== null) {
                $validator->errors()->add(
                    'ramo_id',
                    'Debe seleccionar un ramo principal (sin padre).'
                );

                return;
            }

            $coverages = $this->input('coverages', []);
            if (! is_array($coverages)) {
                return;
            }

            $seen = [];
            foreach ($coverages as $index => $row) {
                if ($validator->errors()->has("coverages.{$index}.ramo_id")) {
                    continue;
                }

                $childId = (int) ($row['ramo_id'] ?? 0);
                if ($childId <= 0) {
                    continue;
                }

                if (isset($seen[$childId])) {
                    $validator->errors()->add(
                        "coverages.{$index}.ramo_id",
                        'La cobertura ya está asociada al contrato.'
                    );
                    continue;
                }
                $seen[$childId] = true;

                $child = Ramo::query()->find($childId);
                if (! $child || (int) $child->parent_id !== (int) $ramo->id) {
                    $validator->errors()->add(
                        "coverages.{$index}.ramo_id",
                        'La cobertura no pertenece al ramo principal seleccionado.'
                    );
                }
            }
        });
    }
}
