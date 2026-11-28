<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCaseVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            // Póliza
            'policy_number' => ['nullable', 'string', 'max:64'],
            'insurer_id'    => ['nullable', 'integer', 'max:120'],
            'coverage'      => ['nullable', 'string', 'max:120'],
            'claim_number'  => ['nullable', 'string', 'max:64'],

            // Vehículo
            'plate' => ['nullable', 'string', 'max:16'],
            'vin'   => ['nullable', 'string', 'max:32'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'year'  => ['nullable', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'color' => ['nullable', 'string', 'max:40'],

            // Evento
            'incident_at'        => ['nullable', 'date'],
            'incident_place'     => ['nullable', 'string', 'max:255'],
            'damage_description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'policy_number' => 'número de póliza',
            'insurer_name'  => 'aseguradora',
            'incident_at'   => 'fecha del incidente',
        ];
    }
}
