<?php

namespace App\Http\Requests\General;

use App\Http\Requests\Concerns\ValidatesClientProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveClientRequest extends FormRequest
{
    use ValidatesClientProfile;

    protected function prepareForValidation(): void
    {
        $nullable = [
            'first_name',
            'middle_name',
            'first_surname',
            'second_surname',
            'name',
            'birth_date',
            'birth_city_id',
            'residence_province_id',
            'residence_city_id',
            'phone',
            'email',
        ];

        $payload = [];
        foreach ($nullable as $field) {
            if ($this->input($field) === '') {
                $payload[$field] = null;
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) ($user && (
            $user->can('general.clients')
            || $user->can('crm.opportunities')
            || $user->can('crm.admin')
            || $user->hasRole('SuperAdmin')
        ));
    }

    public function rules(): array
    {
        $clientId = $this->route('client')?->id;

        return array_merge(
            [
                'identification' => array_merge(
                    [
                        'required',
                        'string',
                        Rule::unique('clients', 'identification')->ignore($clientId),
                    ],
                    $this->identificationFormatRules()
                ),
                'identification_type' => ['required', Rule::in(array_keys(config('crm.identification_types', [])))],
                'phone'               => ['nullable', 'regex:/^[0-9]{10}$/'],
                'email'               => ['nullable', 'email', 'max:255'],
            ],
            $this->clientProfileRules()
        );
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => $this->validateClientProfile($validator));
    }

    public function attributes(): array
    {
        return [
            'person_kind'           => 'tipo de persona',
            'first_name'            => 'primer nombre',
            'middle_name'           => 'segundo nombre',
            'first_surname'         => 'primer apellido',
            'second_surname'        => 'segundo apellido',
            'name'                  => 'razón social',
            'birth_date'            => 'fecha de nacimiento',
            'birth_city_id'         => 'ciudad de nacimiento',
            'residence_province_id' => 'provincia de residencia',
            'residence_city_id'     => 'ciudad de residencia',
            'identification'        => 'identificación',
            'identification_type'   => 'tipo de identificación',
            'phone'                 => 'celular',
            'email'                 => 'correo electrónico',
        ];
    }

    public function messages(): array
    {
        return [
            'identification.regex' => $this->identificationFormatMessage(),
            'phone.regex'          => 'El celular debe tener 10 dígitos, solo números.',
            'email.email'          => 'Ingresa un correo válido. Ej. correo@servidor.com',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function identificationFormatRules(): array
    {
        return match ($this->input('identification_type')) {
            'cedula'    => ['regex:/^[0-9]{10}$/'],
            'ruc'       => ['regex:/^[0-9]{13}$/'],
            'pasaporte' => ['regex:/^[A-Za-z0-9]{5,20}$/'],
            default     => ['max:30'],
        };
    }

    private function identificationFormatMessage(): string
    {
        return match ($this->input('identification_type')) {
            'ruc'       => 'El RUC debe tener 13 dígitos, solo números. Ej. 1234567890001',
            'pasaporte' => 'El pasaporte admite letras y números. Ej. A1234567',
            default     => 'La cédula debe tener 10 dígitos, solo números. Ej. 1234567890',
        };
    }
}
