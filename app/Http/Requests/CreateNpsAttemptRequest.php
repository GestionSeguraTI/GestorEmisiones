<?php

namespace App\Http\Requests;

use App\Data\Nps\CreateNpsAttemptData;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateNpsAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nps.crear_attempt') ?? false;
    }

    public function rules(): array
    {
        return [
            'question_type_id' => [
                'nullable',
                'integer',
                'required_without:question_type_slug',
                Rule::exists('question_types', 'id')->where('is_active', true),
            ],
            'question_type_slug' => [
                'nullable',
                'string',
                'max:100',
                'required_without:question_type_id',
                Rule::exists('question_types', 'slug')->where('is_active', true),
            ],
            'client_id' => [
                'nullable',
                'integer',
                'required_without_all:promoter_id,executive_id',
                'exists:clients,id',
            ],
            'promoter_id' => [
                'nullable',
                'integer',
                'required_without_all:client_id,executive_id',
                'exists:users,id',
            ],
            'executive_id' => [
                'nullable',
                'integer',
                'required_without_all:client_id,promoter_id',
                'exists:executives,id',
            ],
            'source' => ['nullable', 'string', 'max:50', Rule::in(['front', 'manual', 'job', 'api'])],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    public function toData(): CreateNpsAttemptData
    {
        $data = $this->validated();

        return new CreateNpsAttemptData(
            questionTypeId: $this->questionTypeId($data),
            clientId: $data['client_id'] ?? null,
            promoterId: $data['promoter_id'] ?? null,
            executiveId: $data['executive_id'] ?? null,
            createdBy: $this->user()?->id,
            source: $data['source'] ?? 'front',
            expiresAt: $data['expires_at'] ?? null,
            metadata: $data['metadata'] ?? null,
        );
    }

    private function questionTypeId(array $data): int
    {
        if (! empty($data['question_type_id'])) {
            return (int) $data['question_type_id'];
        }

        return (int) QuestionType::query()
            ->where('slug', $data['question_type_slug'])
            ->where('is_active', true)
            ->firstOrFail(['id'])
            ->id;
    }
}
