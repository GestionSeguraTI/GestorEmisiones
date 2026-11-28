<?php

namespace App\Http\Requests\General;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExecutiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.admin') ?? false;
    }

    public function rules(): array
    {
        $executiveId = $this->route('executive');
        return [
            'name' => ['required', 'string', 'max:255'],
            'cedula' => ['required', 'string', 'max:255', Rule::unique('mysql.executives', 'cedula')->ignore($executiveId)],
            'email' => ['nullable', 'email', 'max:255'],
            'agency_id' => ['required', 'integer', Rule::exists('mysql.agencies', 'id')],
            'valid_from' => ['nullable', 'date_format:Y-m-d', 'required_unless:cover_all_dates,1'],
            'cover_all_dates' => ['required', 'boolean'],
        ];
    }
}
