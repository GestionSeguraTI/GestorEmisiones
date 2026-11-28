<?php

namespace App\Services\Endosos;

use App\Models\Endosos\EndosoContract;

class EndosoReadinessService
{
    public function __construct(private readonly TandicorpCatalog $catalog = new TandicorpCatalog()) {}

    /**
     * Datos que el ejecutivo puede completar en la revisión.
     * No incluye homologaciones ni otras reglas exclusivas de Odoo.
     *
     * @return list<string>
     */
    public function reviewGaps(EndosoContract $contract): array
    {
        $contract->loadMissing(['client', 'ramo']);
        if ($contract->exists) {
            $contract->loadMissing(['product.ramo']);
        }

        $gaps = [];

        $identification = trim((string) ($contract->client?->identification ?? ''));
        if ($identification === '') {
            $gaps[] = 'Cliente con identificación';
        }

        if (! filled($contract->aseguradora)) {
            $gaps[] = 'Aseguradora (VAT)';
        }

        $productRamo = null;
        $productRamoId = null;
        $productPolicy = null;
        if ($contract->relationLoaded('product')) {
            $productRamoId = $contract->product?->ramo_id;
            $productPolicy = $contract->product?->policy_number;
            if ($contract->product?->relationLoaded('ramo')) {
                $productRamo = $contract->product->ramo?->name;
            }
        }

        $ramoName = $contract->ramo?->name ?: $productRamo;
        $ramoId = $contract->ramo_id ?: $productRamoId;
        if (! filled($ramoName) && ! filled($ramoId)) {
            $gaps[] = 'Ramo';
        }

        if (! filled($contract->nro_poliza ?: $productPolicy)) {
            $gaps[] = 'Nro. póliza';
        }

        if ($contract->inicio_vigencia === null) {
            $gaps[] = 'Inicio de vigencia';
        }

        if ($contract->fin_vigencia === null) {
            $gaps[] = 'Fin de vigencia';
        }

        return $gaps;
    }

    /**
     * El ramo del endoso puede diferir del producto mientras se prueba cuál acepta Odoo.
     *
     * @return list<string>
     */
    public function warnings(EndosoContract $contract): array
    {
        return [];
    }

    public function missing(EndosoContract $contract): array
    {
        $contract->loadMissing(['client', 'ramo']);

        $missing = $this->reviewGaps($contract);

        if (! filled($contract->codigo_externo)) {
            array_unshift($missing, 'Código externo');
        }

        $homologation = $this->homologationMessage($contract);
        if ($homologation !== null) {
            $missing[] = $homologation;
        }

        return array_values(array_unique($missing));
    }

    public function homologationMessage(EndosoContract $contract): ?string
    {
        $contract->loadMissing(['ramo']);
        if ($contract->exists) {
            $contract->loadMissing(['product.ramo']);
        }

        $productRamo = null;
        if ($contract->relationLoaded('product') && $contract->product?->relationLoaded('ramo')) {
            $productRamo = $contract->product->ramo?->name;
        }

        return $this->catalog->homologationMessage($contract->ramo?->name ?: $productRamo);
    }

    public function ready(EndosoContract $contract): bool
    {
        return $this->missing($contract) === [];
    }
}
