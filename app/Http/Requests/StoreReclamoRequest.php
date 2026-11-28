<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReclamoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cedula' => ['required', 'digits:10'],

            // Si quieres dejarlo libre, elimina el regex:
            'nombres' => ['required', 'string', 'min:2', 'max:120', 'regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u'],
            'apellidos' => ['required', 'string', 'min:2', 'max:120', 'regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u'],

            'email' => ['required', 'email', 'max:190'],

            // Asegura que sea string para que el regex aplique bien
            'celular' => ['required', 'string', 'regex:/^\+?\d{9,15}$/'],

            'descripcion' => ['required', 'string', 'min:10', 'max:500'],

            'autorizacion' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'autorizacion.accepted' => 'Debes aceptar la autorización de uso de datos personales.',
            'celular.regex' => 'Número inválido. Debe tener entre 9 y 15 dígitos.',
            'nombres.regex' => 'Los nombres solo pueden contener letras y espacios.',
            'apellidos.regex' => 'Los apellidos solo pueden contener letras y espacios.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $cedula = preg_replace('/\D+/', '', (string) $this->input('cedula', ''));

        // deja solo + y dígitos, y permite + solo al inicio
        $celular = (string) $this->input('celular', '');
        $celular = preg_replace('/[^\d+]/', '', $celular); // quita todo menos dígitos y +
        $celular = ltrim($celular, '+');                   // quita + extra
        $celular = ($this->input('celular', '') && str_starts_with((string)$this->input('celular'), '+'))
            ? '+' . $celular
            : $celular;

        $this->merge([
            'cedula' => $cedula,
            'celular' => $celular,
            'nombres' => trim((string) $this->input('nombres', '')),
            'apellidos' => trim((string) $this->input('apellidos', '')),
            'descripcion' => trim((string) $this->input('descripcion', '')),
            'email' => trim((string) $this->input('email', '')),
        ]);
    }
}
