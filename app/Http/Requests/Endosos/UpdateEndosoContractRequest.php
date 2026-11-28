<?php

namespace App\Http\Requests\Endosos;

use App\Models\Endosos\EndosoContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEndosoContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('endosos.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'cliente_id' => ['nullable', 'integer', 'exists:clients,id'],
            'asegurado_id' => ['nullable', 'integer', 'exists:clients,id'],
            'pagador_id' => ['nullable', 'integer', 'exists:clients,id'],
            'ramo_id' => ['nullable', 'integer', 'exists:ramos,id'],
            'campana_origen' => ['nullable', 'string', 'max:150'],
            'estado_contrato' => ['nullable', 'string', 'max:80'],
            'sucursal' => ['nullable', 'string', 'max:150', Rule::in($this->sucursalesPermitidas())],
            'sponsor' => ['nullable', 'string', 'max:150'],
            'canal' => ['nullable', 'string', 'max:150'],
            'referido_identificacion' => ['nullable', 'string', 'max:50'],
            'referido_nombre' => ['nullable', 'string', 'max:150'],
            'ejecutivo' => ['nullable', 'string', 'max:50'],
            'agencia' => ['nullable', 'string', 'max:150'],
            'aseguradora' => ['nullable', 'string', 'max:50'],
            'nro_poliza' => ['nullable', 'string', 'max:100'],
            'nro_certificado' => ['nullable', 'string', 'max:100'],
            'linea_negocio' => ['nullable', 'string', 'max:150'],
            'tipo_periodo' => ['nullable', 'string', 'max:80'],
            'inicio_vigencia' => ['nullable', 'date'],
            'fin_vigencia' => ['nullable', 'date'],
            'es_migrado' => ['nullable', 'boolean'],
            'es_renovacion' => ['nullable', 'boolean'],
            'nro_poliza_origen' => ['nullable', 'string', 'max:100'],
            'endoso_tipo' => ['nullable', 'string', 'max:50'],
            'endoso_nro' => ['nullable', 'string', 'max:80'],
            'endoso_inicio_vigencia' => ['nullable', 'date'],
            'endoso_fin_vigencia' => ['nullable', 'date'],
            'endoso_prima' => ['nullable', 'numeric'],
            'endoso_supercias' => ['nullable', 'numeric'],
            'endoso_campesino' => ['nullable', 'numeric'],
            'endoso_iva' => ['nullable', 'numeric'],
            'endoso_derechos' => ['nullable', 'numeric'],
            'endoso_otros' => ['nullable', 'numeric'],
            'endoso_cartera_total' => ['nullable', 'numeric'],
            'endoso_porcentaje_comision' => ['nullable', 'numeric'],
            'endoso_comision_saldo' => ['nullable', 'numeric'],
            'endoso_comision' => ['nullable', 'numeric'],
            'endoso_nro_factura' => ['nullable', 'string', 'max:80'],
            'endoso_cant_facturas' => ['nullable', 'integer'],
            'endoso_fecha_emision' => ['nullable', 'date'],
            'endoso_fecha_factura' => ['nullable', 'date'],
            'endoso_va' => ['nullable', 'numeric'],
            'nro_cuotas' => ['nullable', 'integer'],
            'comisiones' => ['nullable', 'array'],
            'comisiones.*.tipo' => ['nullable', 'string', 'max:50'],
            'comisiones.*.valor' => ['nullable', 'numeric'],
            'comisiones.*.saldo' => ['nullable', 'numeric'],
            'comisiones.*.porcentaje' => ['nullable', 'numeric'],
            'comisiones.*.fecha_vencimiento' => ['nullable', 'date'],
            'comisiones.*.invoice_number' => ['nullable', 'string', 'max:80'],
            'comisiones.*.canal_identificacion' => ['nullable', 'string', 'max:50'],
            'objetos' => ['nullable', 'array'],
            'objetos.*.nombre' => ['nullable', 'string', 'max:255'],
            'objetos.*.valor_asegurado' => ['nullable', 'numeric'],
            'objetos.*.tasa' => ['nullable', 'numeric'],
            'objetos.*.prima' => ['nullable', 'numeric'],
            'cuotas' => ['nullable', 'array'],
            'cuotas.*.numero_cuota' => ['nullable', 'integer'],
            'cuotas.*.valor' => ['nullable', 'numeric'],
            'cuotas.*.saldo' => ['nullable', 'numeric'],
            'cuotas.*.fecha' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        foreach (['es_migrado', 'es_renovacion'] as $field) {
            if ($this->exists($field)) {
                $merged[$field] = filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN);
            }
        }

        $nullable = [
            'cliente_id', 'asegurado_id', 'pagador_id', 'ramo_id', 'sucursal',
            'inicio_vigencia', 'fin_vigencia', 'endoso_inicio_vigencia', 'endoso_fin_vigencia',
            'endoso_fecha_emision', 'endoso_fecha_factura',
        ];
        foreach ($nullable as $field) {
            if ($this->input($field) === '') {
                $merged[$field] = null;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return list<string>
     */
    private function sucursalesPermitidas(): array
    {
        $opciones = array_values(array_filter(
            config('tandicorp.sucursales', []),
            fn ($sucursal) => is_string($sucursal) && $sucursal !== ''
        ));

        $endoso = $this->route('endoso');
        $actual = $endoso instanceof EndosoContract ? $endoso->sucursal : null;
        if (is_string($actual) && $actual !== '' && ! in_array($actual, $opciones, true)) {
            $opciones[] = $actual;
        }

        return $opciones;
    }
}
