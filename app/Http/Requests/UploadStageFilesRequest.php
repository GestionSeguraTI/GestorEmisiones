<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadStageFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy en controller
    }

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:15360'], // 15MB
        ];
    }
}
