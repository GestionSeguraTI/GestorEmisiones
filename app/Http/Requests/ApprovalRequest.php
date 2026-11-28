<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy
    }

    public function rules(): array
    {
        return [
            'comment' => ['nullable','string','max:2000'],
            'back_to_status' => ['nullable','string'],
        ];
    }
}
