<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCaseRequest extends FormRequest
{
    /**
     * Autorizar la petición.
     * Ajusta esto si tienes políticas/permisos específicos.
     */
    public function authorize(): bool
    {
        // Ejemplo: solo usuarios autenticados pueden crear casos
        return $this->user() !== null;
    }

    /**
     * Preparar datos antes de validar.
     * - Hace que `branch` sea alias de `ramo` (por compatibilidad)
     * - Setea un valor por defecto para `ramo` si nada viene.
     */
    protected function prepareForValidation(): void
    {
        $ramo = $this->input('ramo') ?? $this->input('branch');

        if (is_string($ramo)) {
            $ramo = mb_strtolower($ramo);
        }

        $this->merge([
            // ramo normalizado
            'ramo' => $ramo ?? 'vehiculos',
        ]);
    }

    /**
     * Reglas de validación.
     */
    public function rules(): array
    {
        return [
            // Puede venir null, o no venir, o con id válido
            'pre_id' => [
                'nullable',
                'integer',
                'exists:pre_notifications,id',
            ],

            // Ramo obligatorio; admitimos solo los ramos que usas
            'ramo' => [
                'required',
                'string',
                'in:vehiculos,hogar,vida,salud,otros',
            ],

            // Opción 1: status "simple" (texto), si aún no usas catálogo
            'status' => [
                'nullable',
                'string',
                'max:50',
            ],

            // Opción 2: si ya tienes catálogo de estados de caso
            'case_status_id' => [
                'nullable',
                'integer',
                'exists:case_statuses,id',
            ],

            // Cliente puede ser null (ej: caso aún sin cliente definido)
            'client_id' => [
                'nullable',
                'integer',
                'exists:clients,id',
            ],

            // Si envías algún otro campo mínimo (ej: título / referencia)
            // descomenta y adapta:
            // 'reference' => [
            //     'nullable',
            //     'string',
            //     'max:191',
            // ],
        ];
    }

    /**
     * Mensajes personalizados (opcional).
     */
    public function messages(): array
    {
        return [
            'pre_id.exists'         => 'La pre-notificación seleccionada no existe.',
            'ramo.required'         => 'Debes seleccionar el ramo del caso.',
            'ramo.in'               => 'El ramo seleccionado no es válido.',
            'client_id.exists'      => 'El cliente seleccionado no existe.',
            'case_status_id.exists' => 'El estado seleccionado no existe.',
        ];
    }

    /**
     * Nombres amigables para los atributos (opcional).
     */
    public function attributes(): array
    {
        return [
            'pre_id'         => 'pre-notificación',
            'ramo'           => 'ramo',
            'status'         => 'estado',
            'case_status_id' => 'estado del caso',
            'client_id'      => 'cliente',
        ];
    }
}
