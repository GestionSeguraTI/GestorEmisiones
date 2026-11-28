<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use App\Services\General\AgencyOrganizationService;
use App\Models\Question;
use App\Models\QuestionAttempt;
use App\Models\QuestionResponse;
use App\Models\User;
use Carbon\Carbon;
use DB;
class ExamController extends Controller
{
    public function showForm()
    {
        $agencies = Agency::all();
        $questions = Question::where('is_active', true)
            ->whereHas('type', fn ($query) => $query->where('slug', 'quiz_seguros'))
            ->inRandomOrder()
            ->take(10)
            ->get();

        return view('exam.form', compact('agencies', 'questions'));
    }

    public function submitForm(Request $request)
    {
        $request->validate([
            'cedula' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'name' => ['required', 'string'],
            'agency_id' => ['required', 'exists:agencies,id'],
            'answers' => ['required', 'array'],
            'promoter_id' => ['required', 'exists:users,id'],
        ]);

        $executive = Executive::on('mysql')->updateOrCreate(
            ['cedula' => $request->cedula],
            ['name' => $request->name]
        );
        $organization = app(AgencyOrganizationService::class);
        $organization->moveExecutive($executive->id, (int) $request->agency_id, today()->toDateString(), 'mysql');
        $activeAgencyId = AgencyExecutiveAssignment::on('mysql')
            ->activeAt(today()->toDateString())->where('executive_id', $executive->id)->value('agency_id');
        $assignedAgency = $activeAgencyId ? Agency::on('mysql')->find($activeAgencyId) : null;

        $attemptNumber = QuestionAttempt::where('executive_id', $executive->id)
            ->where('promoter_id', $request->promoter_id)
            ->count() + 1;

        // Obtener todas las preguntas de una sola vez
        $questionIds = array_keys($request->answers);
        $questions = Question::whereIn('id', $questionIds)
            ->get()
            ->keyBy('id'); // Para acceso rápido por ID

        $correctAnswers = 0;
        $totalQuestions = count($questionIds);
        $responsesToInsert = [];

        foreach ($request->answers as $questionId => $selectedAnswer) {
            $question = $questions->get($questionId);

            if (!$question) continue;

            $isCorrect = $selectedAnswer === $question->correct_answer;
            if ($isCorrect) $correctAnswers++;

            $responsesToInsert[] = [
                'question_id' => $questionId,
                'executive_id' => $executive->id,
                'answer' => $selectedAnswer,
                'is_correct' => $isCorrect,
                'created_at' => now(),
                'updated_at' => now(), // necesario si usas timestamps
            ];
        }

        $score = round(($correctAnswers / $totalQuestions) * 10, 2);

        DB::beginTransaction();

        try {
            $attempt = QuestionAttempt::create([
                'executive_id' => $executive->id,
                'promoter_id' => $request->promoter_id,
                'attempt_number' => $attemptNumber,
                'score' => $score,
            ]);

            // Asignar el attempt_id a cada respuesta
            foreach ($responsesToInsert as &$response) {
                $response['question_attempt_id'] = $attempt->id;
            }

            // Inserción masiva
            QuestionResponse::insert($responsesToInsert);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Error al guardar el intento.']);
        }
        

        $today = Carbon::today();

        $attemptCountToday = QuestionAttempt::where('executive_id', $executive->id)
            ->whereDate('created_at', $today)
            ->count();

        $promoter = User::find($request->promoter_id);

        return Inertia::render('Cuestionario/result', [
            'resultExam' => $correctAnswers,
            'totalQuestions' => $totalQuestions,
            'executiveName' => $executive->name,
            'agencyName' => $assignedAgency?->name ?? 'Sin agencia',
            'attempt' => $attemptCountToday,
            'promoterUuid' => $promoter?->uuid,
        ]);
    }

}
