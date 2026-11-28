<?php

namespace App\Http\Requests\General;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveExecutiveAgencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'agency_id' => ['required', 'integer', Rule::exists('mysql.agencies', 'id')],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'tab' => ['nullable', 'string', 'in:agencies,executives,hierarchy'],
        ];
    }
}
