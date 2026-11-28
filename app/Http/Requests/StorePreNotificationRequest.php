<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePreNotificationRequest extends FormRequest
{
  public function authorize(): bool { return true; }
  public function rules(): array {
    return [
      'document'        => ['required','string','max:20'],
      'first_name'      => ['required','string','max:100'],
      'middle_name'     => ['nullable','string','max:100'],
      'first_surname'   => ['required','string','max:100'],
      'second_surname'  => ['nullable','string','max:100'],
      'email'       => ['required','email','max:180'],
      'phone'       => ['required','string','max:30'],
      'occurred_at' => ['required','date'],
      'location'    => ['required','string','max:255'],
      'description' => ['required','string','max:2000'],
      'consent'     => ['accepted'],
    ];
  }
  public function attributes(): array {
    return [
      'document' => 'cédula',
      'first_name' => 'primer nombre',
      'middle_name' => 'segundo nombre',
      'first_surname' => 'primer apellido',
      'second_surname' => 'segundo apellido',
      'name' => 'nombres',
      'occurred_at' => 'fecha del suceso',
      'description' => 'detalle',
      'consent' => 'consentimiento',
    ];
  }
}
