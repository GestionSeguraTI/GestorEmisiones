<?php

namespace App\Services\Nps;

use App\Data\Nps\CreateNpsAttemptData;
use App\Models\QuestionAttempt;
use Illuminate\Support\Facades\DB;

class CreateNpsAttemptService
{
    public function create(CreateNpsAttemptData $data): QuestionAttempt
    {
        return DB::transaction(function () use ($data) {
            return QuestionAttempt::create([
                'question_type_id' => $data->questionTypeId,
                'client_id' => $data->clientId,
                'promoter_id' => $data->promoterId,
                'executive_id' => $data->executiveId,
                'status' => QuestionAttempt::STATUS_CREATED,
                'score' => 0,
                'attempt_number' => $this->nextAttemptNumber(),
                'created_by' => $data->createdBy,
                'source' => $data->source,
                'expires_at' => $data->expiresAt,
                'metadata' => $data->metadata,
            ]);
        });
    }

    public function createUrl(CreateNpsAttemptData $data): array
    {
        $attempt = $this->create($data);

        return [
            'attempt' => $attempt,
            'uuid' => $attempt->uuid,
            'url' => route('nps.show', $attempt->uuid),
        ];
    }

    private function nextAttemptNumber(): int
    {
        return ((int) QuestionAttempt::query()->max('attempt_number')) + 1;
    }
}
