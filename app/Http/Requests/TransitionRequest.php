<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // workflow + policy
    }

    public function rules(): array
    {
        return [
            'to_status' => ['required','string'],
            'comment' => ['nullable','string','max:2000'],
            'back_to_status' => ['nullable','string'], // usado en observe
        ];
    }
}
