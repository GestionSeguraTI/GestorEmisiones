<?php

namespace App\Http\Controllers;

use App\Models\AnswerType;
use App\Models\Question;
use App\Models\QuestionCampaign;
use App\Models\QuestionType;
use App\Exports\NpsPromotoriaResultsExport;
use App\Services\Nps\NpsPromotoriaResultsService;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class NpsManagementController extends Controller
{
    public function index()
    {
        return Inertia::render('Nps/Management', [
            'questionTypes' => QuestionType::query()
                ->with([
                    'questions' => fn ($query) => $query
                        ->withCount('responses')
                        ->orderBy('sort')
                        ->orderBy('id'),
                ])
                ->orderBy('sort')
                ->orderBy('name')
                ->get(),
            'answerTypes' => AnswerType::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->orderBy('name')
                ->get(['id', 'slug', 'name']),
            'campaigns' => QuestionCampaign::query()
                ->with('type:id,name,slug')
                ->withCount('attempts')
                ->latest()
                ->get(),
        ]);
    }

    public function results(Request $request, NpsPromotoriaResultsService $service)
    {
        $promotoriaFilters = $service->filters($request->all());

        return Inertia::render('Nps/Results', [
            'campaigns' => QuestionCampaign::query()
                ->with('type:id,name,slug')
                ->withCount('attempts')
                ->latest()
                ->get(),
            'promotoriaItems' => $service->paginated($promotoriaFilters),
            'promotoriaFilters' => $promotoriaFilters,
            'promotoriaProviders' => $service->providers(),
        ]);
    }

    public function exportPromotoriaResults(Request $request, NpsPromotoriaResultsService $service)
    {
        $filters = $service->filters($request->all());

        return Excel::download(
            new NpsPromotoriaResultsExport($service, $filters),
            'NPS_PROMOTORIAS_'.now()->format('Ymd_Hi').'.xlsx'
        );
    }

    public function storeType(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:question_types,slug'],
            'name' => ['required', 'string', 'max:255'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        QuestionType::create([
            'slug' => $data['slug'],
            'name' => $data['name'],
            'sort' => $data['sort'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return back()->with('success', 'Tipo de cuestionario creado.');
    }

    public function updateType(Request $request, QuestionType $questionType)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('question_types', 'slug')->ignore($questionType->id)],
            'name' => ['required', 'string', 'max:255'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $questionType->update([
            'slug' => $data['slug'],
            'name' => $data['name'],
            'sort' => $data['sort'] ?? 0,
            'is_active' => $data['is_active'] ?? false,
        ]);

        return back()->with('success', 'Tipo de cuestionario actualizado.');
    }

    public function storeQuestion(Request $request)
    {
        $data = $this->validateQuestion($request);

        Question::create($data);

        return back()->with('success', 'Pregunta creada.');
    }

    public function updateQuestion(Request $request, Question $question)
    {
        $hasResponses = $question->responses()->exists();

        if ($hasResponses) {
            $data = $request->validate([
                'sort' => ['nullable', 'integer', 'min:0'],
                'is_active' => ['boolean'],
            ]);

            $question->update([
                'sort' => $data['sort'] ?? $question->sort,
                'is_active' => $data['is_active'] ?? false,
            ]);

            return back()->with('success', 'Pregunta actualizada parcialmente.');
        }

        $question->update($this->validateQuestion($request));

        return back()->with('success', 'Pregunta actualizada.');
    }

    public function duplicateQuestion(Question $question)
    {
        $copy = $question->replicate();
        $copy->text = "{$question->text} (copia)";
        $copy->is_active = false;
        $copy->save();

        return back()->with('success', 'Pregunta duplicada como inactiva.');
    }

    public function destroyQuestion(Question $question)
    {
        if ($question->responses()->exists()) {
            return back()->withErrors([
                'question' => 'No puedes eliminar una pregunta que ya tiene respuestas.',
            ]);
        }

        $question->delete();

        return back()->with('success', 'Pregunta eliminada.');
    }

    public function storeCampaign(Request $request)
    {
        QuestionCampaign::create($this->validateCampaign($request));

        return back()->with('success', 'Campaña creada.');
    }

    public function updateCampaign(Request $request, QuestionCampaign $campaign)
    {
        $campaign->update($this->validateCampaign($request, $campaign));

        return back()->with('success', 'Campaña actualizada.');
    }

    private function validateQuestion(Request $request): array
    {
        $data = $request->validate([
            'question_type_id' => ['required', 'exists:question_types,id'],
            'answer_type_id' => ['required', 'exists:answer_types,id'],
            'text' => ['required', 'string'],
            'options' => ['nullable', 'array'],
            'settings' => ['nullable', 'array'],
            'correct_answer' => ['nullable', 'string', 'max:255'],
            'proveedor_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        return [
            'question_type_id' => $data['question_type_id'],
            'answer_type_id' => $data['answer_type_id'],
            'text' => $data['text'],
            'options' => $data['options'] ?? [],
            'settings' => $data['settings'] ?? null,
            'correct_answer' => $data['correct_answer'] ?? null,
            'proveedor_id' => $data['proveedor_id'] ?? null,
            'sort' => $data['sort'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    private function validateCampaign(Request $request, ?QuestionCampaign $campaign = null): array
    {
        $data = $request->validate([
            'question_type_id' => ['required', 'exists:question_types,id'],
            'slug' => ['nullable', 'string', 'max:100', 'alpha_dash', Rule::unique('question_campaigns', 'slug')->ignore($campaign?->id)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'settings' => ['nullable', 'array'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'allow_multiple_responses' => ['boolean'],
            'prevent_duplicate_responses' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        return [
            'question_type_id' => $data['question_type_id'],
            'slug' => $data['slug'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'settings' => $data['settings'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'allow_multiple_responses' => $data['allow_multiple_responses'] ?? true,
            'prevent_duplicate_responses' => $data['prevent_duplicate_responses'] ?? true,
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
