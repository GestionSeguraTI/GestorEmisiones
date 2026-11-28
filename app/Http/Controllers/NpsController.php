<?php

namespace App\Http\Controllers;

use App\Models\QuestionAttempt;
use App\Models\QuestionCampaign;
use App\Models\QuestionResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class NpsController extends Controller
{
    public function show(string $uuid)
    {
        $attempt = QuestionAttempt::with([
            'type.questions',
        ])
            ->where('uuid', $uuid)
            ->first();

        if (! $attempt) {
            return $this->message('Enlace inválido', 'El enlace proporcionado no es válido o ha expirado.');
        }

        if ($this->attemptIsExpired($attempt)) {
            return $this->message('Enlace expirado', 'El enlace proporcionado ha expirado.');
        }

        if ($this->attemptWasAnswered($attempt)) {
            return $this->alreadyRegisteredMessage();
        }

        $questions = $this->questionsForType($attempt->type?->questions ?? collect());

        if ($questions->isEmpty()) {
            return $this->message('Sin preguntas disponibles', 'No hay preguntas disponibles para esta encuesta.');
        }

        return Inertia::render('Nps/Form', [
            'title' => $attempt->type?->name ?? 'Encuesta de Satisfacción',
            'description' => null,
            'badges' => $this->defaultBadges(),
            'submitUrl' => route('nps.submit', $attempt->uuid),
            'storageKey' => "nps_attempt_{$attempt->uuid}_answered",
            'questions' => $questions->values(),
        ]);
    }

    public function submit(Request $request, string $uuid)
    {
        $attempt = QuestionAttempt::with([
            'type.questions',
        ])
            ->where('uuid', $uuid)
            ->first();

        if (! $attempt) {
            return $this->message('Enlace inválido', 'El enlace proporcionado no es válido o ha expirado.');
        }

        if ($this->attemptIsExpired($attempt)) {
            return $this->message('Enlace expirado', 'El enlace proporcionado ha expirado.');
        }

        if ($this->attemptWasAnswered($attempt)) {
            return $this->alreadyRegisteredMessage();
        }

        $questions = $this->questionsForType($attempt->type?->questions ?? collect());
        $validationError = $this->validateAnswers($request, $questions);

        if ($validationError) {
            return back()->withErrors($validationError);
        }

        DB::beginTransaction();

        try {
            $lockedAttempt = QuestionAttempt::whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->attemptWasAnswered($lockedAttempt)) {
                DB::rollBack();

                return $this->alreadyRegisteredMessage();
            }

            if ($this->attemptIsExpired($lockedAttempt)) {
                DB::rollBack();

                return $this->message('Enlace expirado', 'El enlace proporcionado ha expirado.');
            }

            $this->storeResponses($request, $lockedAttempt, $questions);

            $lockedAttempt->update([
                'status' => QuestionAttempt::STATUS_FINISHED,
                'score' => 0,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error saving NPS attempt response.', [
                'attempt_id' => $attempt->id,
                'uuid' => $attempt->uuid,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'error' => 'Error al guardar la respuesta.',
            ]);
        }

        return $this->alreadyRegisteredMessage();
    }

    public function showCampaign(Request $request, string $campaignUuid)
    {
        $campaign = $this->findActiveCampaign($campaignUuid);

        if (! $campaign) {
            return $this->message('Campaña inválida', 'La campaña no está disponible o ha expirado.');
        }

        $visitorHash = $this->visitorHash($request, $campaign->uuid);

        if ($campaign->prevent_duplicate_responses && $this->campaignVisitorAnswered($campaign, $visitorHash)) {
            return $this->alreadyRegisteredMessage();
        }

        if (! $campaign->allow_multiple_responses && $this->campaignHasResponses($campaign)) {
            return $this->alreadyRegisteredMessage();
        }

        $questions = $this->questionsForType($campaign->type?->questions ?? collect());

        if ($questions->isEmpty()) {
            return $this->message('Sin preguntas disponibles', 'No hay preguntas disponibles para esta encuesta.');
        }

        return Inertia::render('Nps/Form', [
            'title' => $campaign->name,
            'description' => $campaign->description,
            'badges' => $this->campaignBadges($campaign),
            'submitUrl' => route('nps.campaign.submit', $campaign->uuid),
            'storageKey' => $campaign->prevent_duplicate_responses
                ? "nps_campaign_{$campaign->uuid}_answered"
                : null,
            'questions' => $questions->values(),
        ]);
    }

    public function submitCampaign(Request $request, string $campaignUuid)
    {
        $campaign = $this->findActiveCampaign($campaignUuid);

        if (! $campaign) {
            return $this->message('Campaña inválida', 'La campaña no está disponible o ha expirado.');
        }

        $visitorHash = $this->visitorHash($request, $campaign->uuid);

        if ($campaign->prevent_duplicate_responses && $this->campaignVisitorAnswered($campaign, $visitorHash)) {
            return $this->alreadyRegisteredMessage();
        }

        if (! $campaign->allow_multiple_responses && $this->campaignHasResponses($campaign)) {
            return $this->alreadyRegisteredMessage();
        }

        $questions = $this->questionsForType($campaign->type?->questions ?? collect());
        $validationError = $this->validateAnswers($request, $questions);

        if ($validationError) {
            return back()->withErrors($validationError);
        }

        DB::beginTransaction();

        try {
            if (! $campaign->allow_multiple_responses && $this->campaignHasResponses($campaign, true)) {
                DB::rollBack();

                return $this->alreadyRegisteredMessage();
            }

            if ($campaign->prevent_duplicate_responses && $this->campaignVisitorAnswered($campaign, $visitorHash, true)) {
                DB::rollBack();

                return $this->alreadyRegisteredMessage();
            }

            $attempt = QuestionAttempt::create([
                'question_campaign_id' => $campaign->id,
                'question_type_id' => $campaign->question_type_id,
                'status' => QuestionAttempt::STATUS_FINISHED,
                'attempt_number' => $campaign->attempts()->count() + 1,
                'score' => 0,
                'visitor_hash' => $visitorHash,
            ]);

            $this->storeResponses($request, $attempt, $questions);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error saving NPS campaign response.', [
                'campaign_id' => $campaign->id,
                'campaign_uuid' => $campaign->uuid,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'error' => 'Error al guardar la respuesta.',
            ]);
        }

        return $this->alreadyRegisteredMessage();
    }

    private function findActiveCampaign(string $uuid): ?QuestionCampaign
    {
        return QuestionCampaign::with([
            'type.questions',
        ])
            ->where('uuid', $uuid)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            })
            ->first();
    }

    private function questionsForType(Collection $questions): Collection
    {
        return $questions
            ->where('is_active', true)
            ->sortBy([
                ['sort', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    private function validateAnswers(Request $request, Collection $questions): ?array
    {
        $request->validate([
            'answers' => ['required', 'array'],
        ]);

        if ($questions->isEmpty()) {
            return ['answers' => 'No hay preguntas disponibles para esta encuesta.'];
        }

        $optionBasedTypes = ['radio', 'stars', 'emoji_scale', 'nps_scale'];

        foreach ($questions as $question) {
            $answer = $request->input("answers.{$question->id}");
            $answerType = $this->answerTypeSlug($question);

            if ($answer === null || $answer === '') {
                return ['answers' => 'Todas las preguntas son obligatorias.'];
            }

            if (in_array($answerType, $optionBasedTypes, true)
                && ! array_key_exists((string) $answer, $question->options ?? [])) {
                Log::warning('Invalid NPS answer option.', [
                    'question_id' => $question->id,
                    'resolved_answer_type' => $answerType,
                    'answer_type_id' => $question->answer_type_id,
                    'answer' => $answer,
                    'valid_options' => array_keys($question->options ?? []),
                    'options' => $question->options,
                ]);

                return ['answers' => 'Una de las respuestas seleccionadas no es válida.'];
            }
        }

        return null;
    }

    private function answerTypeSlug($question): string
    {
        return match ((int) $question->answer_type_id) {
            2 => 'textarea',
            3 => 'stars',
            4 => 'emoji_scale',
            5 => 'nps_scale',
            default => 'radio',
        };
    }

    private function storeResponses(Request $request, QuestionAttempt $attempt, Collection $questions): void
    {
        foreach ($questions as $question) {
            QuestionResponse::create([
                'question_attempt_id' => $attempt->id,
                'executive_id' => $attempt->executive_id,
                'question_id' => $question->id,
                'answer' => $request->input("answers.{$question->id}"),
                'is_correct' => null,
            ]);
        }
    }

    private function attemptWasAnswered(QuestionAttempt $attempt): bool
    {
        return $attempt->status === QuestionAttempt::STATUS_FINISHED || $attempt->responses()->exists();
    }

    private function attemptIsExpired(QuestionAttempt $attempt): bool
    {
        return $attempt->expires_at !== null && $attempt->expires_at->isPast();
    }

    private function campaignVisitorAnswered(QuestionCampaign $campaign, string $visitorHash, bool $lock = false): bool
    {
        $query = $campaign->attempts()
            ->where('visitor_hash', $visitorHash)
            ->where('status', QuestionAttempt::STATUS_FINISHED);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

    private function campaignHasResponses(QuestionCampaign $campaign, bool $lock = false): bool
    {
        $query = $campaign->attempts()
            ->where('status', QuestionAttempt::STATUS_FINISHED);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

    private function visitorHash(Request $request, string $scope): string
    {
        return hash('sha256', implode('|', [
            $scope,
            $request->ip(),
            (string) $request->userAgent(),
        ]));
    }

    private function defaultBadges(): array
    {
        return [
            ['label' => 'Toma menos de 2 minutos'],
            ['label' => '100% confidencial'],
            ['label' => 'Sus respuestas son seguras'],
        ];
    }

    private function campaignBadges(QuestionCampaign $campaign): array
    {
        $badges = $campaign->settings['badges'] ?? null;

        if (! is_array($badges)) {
            return $this->defaultBadges();
        }

        $badges = array_values(array_filter($badges, function ($badge) {
            $label = is_array($badge) ? ($badge['label'] ?? '') : $badge;

            return trim((string) $label) !== '';
        }));

        return $badges ?: $this->defaultBadges();
    }

    private function alreadyRegisteredMessage()
    {
        return $this->message('Respuesta registrada', 'Su respuesta ya fue registrada.');
    }

    private function message(string $title, string $message)
    {
        return Inertia::render('Nps/Message', [
            'title' => $title,
            'message' => $message,
        ]);
    }
}
