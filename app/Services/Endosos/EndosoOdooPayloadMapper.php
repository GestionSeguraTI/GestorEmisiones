<?php

namespace App\Services\Endosos;

use App\Models\Client;
use App\Models\Endosos\EndosoContract;
use Carbon\Carbon;
use DateTimeInterface;

class EndosoOdooPayloadMapper
{
    public function __construct(private readonly TandicorpCatalog $catalog = new TandicorpCatalog()) {}

    /**
     * @return array<string, mixed>
     */
    public function toRow(EndosoContract $contract): array
    {
        $contract->loadMissing([
            'client.identificationType',
            'client.personType',
            'client.gender',
            'client.maritalStatus',
            'client.residenceCity',
            'client.residenceProvince',
            'client.birthProvince',
            'insured.identificationType',
            'insured.personType',
            'payer.identificationType',
            'payer.personType',
            'ramo',
            'commissions',
            'objects',
            'installments',
        ]);

        if ($contract->exists) {
            $contract->loadMissing(['product.ramo']);
        }

        $productPolicy = null;
        $productRamo = null;
        if ($contract->relationLoaded('product')) {
            $productPolicy = $contract->product?->policy_number;
            if ($contract->product?->relationLoaded('ramo')) {
                $productRamo = $contract->product->ramo?->name;
            }
        }

        $cliente = $this->person($contract->client);
        $asegurado = $this->person($contract->insured) ?: $cliente;
        $pagador = $this->person($contract->payer) ?: $cliente;

        return [
            'codigo_externo' => $contract->codigo_externo,
            'campana_origen' => $contract->campana_origen,
            'estado_contrato' => $contract->estado_contrato,
            'sucursal' => $contract->sucursal,
            'cliente' => $cliente,
            'asegurado' => $asegurado,
            'pagador' => $pagador,
            'canal' => $contract->canal,
            'referido' => $this->referido($contract),
            'ejecutivo' => $this->ejecutivo($contract->ejecutivo),
            'agencia' => null,
            'aseguradora' => $contract->aseguradora,
            'ramo' => $this->catalog->ramo($contract->ramo?->name ?: $productRamo),
            'nro_poliza' => $contract->nro_poliza ?: $productPolicy,
            'nro_certificado' => $contract->nro_certificado,
            'linea_negocio' => $contract->linea_negocio,
            'tipo_periodo' => $contract->tipo_periodo,
            'inicio_vigencia' => $this->dmy($contract->inicio_vigencia),
            'fin_vigencia' => $this->dmy($contract->fin_vigencia),
            'es_migrado' => (bool) $contract->es_migrado,
            'es_renovacion' => (bool) $contract->es_renovacion,
            'nro_poliza_origen' => $contract->nro_poliza_origen ?: ($contract->nro_poliza ?: $productPolicy),
            'endoso_tipo' => $contract->endoso_tipo,
            'endoso_nro' => $contract->endoso_nro,
            'endoso_inicio_vigencia' => $this->dmy($contract->endoso_inicio_vigencia),
            'endoso_fin_vigencia' => $this->dmy($contract->endoso_fin_vigencia),
            'endoso_prima' => $this->number($contract->endoso_prima),
            'endoso_supercias' => $this->number($contract->endoso_supercias),
            'endoso_campesino' => $this->number($contract->endoso_campesino),
            'endoso_iva' => $this->number($contract->endoso_iva),
            'endoso_derechos' => $this->number($contract->endoso_derechos),
            'endoso_otros' => $this->number($contract->endoso_otros),
            'endoso_cartera_total' => $this->number($contract->endoso_cartera_total),
            'endoso_porcentaje_comision' => $this->number($contract->endoso_porcentaje_comision),
            'endoso_comision_saldo' => $this->number($contract->endoso_comision_saldo),
            'endoso_comision' => $this->number($contract->endoso_comision),
            'comisiones' => $contract->commissions->map(fn ($row) => [
                'tipo' => $row->tipo,
                'valor' => $this->number($row->valor),
                'saldo' => $this->number($row->saldo),
                'porcentaje' => $this->number($row->porcentaje),
                'fecha_vencimiento' => $this->dmy($row->fecha_vencimiento),
                'invoiceNumber' => $row->invoice_number,
                'canal_identificacion' => $row->canal_identificacion,
            ])->all(),
            'endoso_nro_factura' => $contract->endoso_nro_factura,
            'endoso_cant_facturas' => $contract->endoso_cant_facturas,
            'endoso_fecha_emision' => $this->dmy($contract->endoso_fecha_emision),
            'endoso_fecha_factura' => $this->dmy($contract->endoso_fecha_factura),
            'endoso_va' => $this->number($contract->endoso_va),
            'objetos' => $contract->objects->map(fn ($object) => [
                'nombre' => $object->nombre,
                'va' => $this->number($object->valor_asegurado),
                'tasa' => $this->number($object->tasa),
                'prima' => $this->number($object->prima),
            ])->all(),
            'cuotas' => $contract->installments->map(fn ($row) => [
                'valor' => $this->number($row->valor),
                'saldo' => $this->number($row->saldo),
                'fecha' => $this->dmy($row->fecha),
            ])->all(),
            'nro_cuotas' => $contract->nro_cuotas ?? $contract->installments->count(),
        ];
    }

    /**
     * El contrato de Tandicorp usa el objeto referido.
     * referido_identificacion y referido_nombre quedan solo en SGGS.
     *
     * @return array{identificacion: ?string, nombre1: ?string, apellido1: ?string}|null
     */
    private function referido(EndosoContract $contract): ?array
    {
        $identification = trim((string) ($contract->referido_identificacion ?? ''));
        $name = trim((string) ($contract->referido_nombre ?? ''));
        if ($identification === '' && $name === '') {
            return null;
        }

        $parts = preg_split('/\s+/', $name) ?: [];

        return [
            'identificacion' => $identification !== '' ? $identification : null,
            'nombre1' => $parts[0] ?? ($name !== '' ? $name : null),
            'apellido1' => $parts[1] ?? null,
        ];
    }

    /**
     * Tandicorp espera un objeto, no el texto que guarda SGGS.
     * Una cédula o RUC va en identificacion. Un nombre va en nombre1 y apellido1.
     * El valor original del endoso no se modifica.
     *
     * @return array{identificacion: string}|array{nombre1: string, apellido1: string}|null
     */
    private function ejecutivo(mixed $value): ?array
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{5,13}$/', $value) === 1) {
            return ['identificacion' => $value];
        }

        $parts = preg_split('/\s+/', $value) ?: [];

        return [
            'nombre1' => $parts[0] ?? $value,
            'apellido1' => $parts[1] ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function person(?Client $client): array
    {
        if ($client === null) {
            return [];
        }

        return [
            'nombre1' => $client->first_name ?: $client->name,
            'nombre2' => $client->middle_name,
            'apellido1' => $client->first_surname,
            'apellido2' => $client->second_surname,
            'tipo_identificacion' => $client->identificationType?->description,
            'identificacion' => $client->identification,
            'tipo_persona' => $client->personType?->description,
            'email' => $client->email,
            'telefono' => $client->phone,
            'nacimiento' => $this->dmy($client->birth_date),
            'estado_civil' => $client->maritalStatus?->description ?? null,
            'genero' => $client->gender?->description ?? null,
            'ciudad' => $client->residenceCity?->description ?? null,
            'provincia_nacimiento' => $client->birthProvince?->description ?? $client->residenceProvince?->description,
            'direccion' => $client->residence_address,
            'grupo_economico' => '',
        ];
    }

    private function dmy(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance(\DateTimeImmutable::createFromInterface($value))->format('d/m/Y');
        }

        try {
            return Carbon::parse((string) $value)->format('d/m/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}
