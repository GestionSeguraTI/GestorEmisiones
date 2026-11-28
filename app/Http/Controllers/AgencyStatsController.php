<?php

namespace App\Http\Controllers;

use App\Data\Nps\CreateNpsAttemptData;
use App\Models\AgencyVisit;
use App\Models\Marcacion;
use App\Models\QuestionType;
use App\Services\AgencyStatsService;
use App\Services\Nps\CreateNpsAttemptService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class AgencyStatsController extends Controller
{
    public function index(Request $request, AgencyStatsService $statsService): Response
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $now = now();
        $today = $now->toDateString();

        $visits = AgencyVisit::query()
            ->with('agency:id,bank_code,name')
            ->where('user_id', $request->user()->id)
            ->whereBetween('scheduled_date', [$monthStart, $monthEnd])
            ->whereHas('agency')
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        $todayAgencyId = $visits
            ->first(function (AgencyVisit $visit) use ($now, $today) {
                if (
                    $visit->scheduled_date?->toDateString() !== $today
                    || ! $visit->start_time
                    || ! $visit->end_time
                ) {
                    return false;
                }

                $start = Carbon::parse("{$today} {$visit->start_time}")->subMinutes(15);
                $end = Carbon::parse("{$today} {$visit->end_time}")->addMinutes(15);

                return $now->between($start, $end, true);
            })
            ?->agency_id;

        $currentVisitId = $visits
            ->first(function (AgencyVisit $visit) use ($now, $today) {
                if (
                    $visit->scheduled_date?->toDateString() !== $today
                    || ! $visit->start_time
                    || ! $visit->end_time
                ) {
                    return false;
                }

                $start = Carbon::parse("{$today} {$visit->start_time}")->subMinutes(15);
                $end = Carbon::parse("{$today} {$visit->end_time}")->addMinutes(15);

                return $now->between($start, $end, true);
            })
            ?->id;

        $agencies = $visits
            ->unique('agency_id')
            ->map(fn (AgencyVisit $visit) => $visit->agency)
            ->filter()
            ->values();

        $marks = Marcacion::query()
            ->with('agencyVisit:id,agency_id')
            ->where('usuarioId', $request->user()->id)
            ->whereHas('agencyVisit', fn ($query) => $query->whereIn('agency_id', $agencies->pluck('id')))
            ->orderByDesc('fecha')
            ->orderByDesc('hora_entrada1')
            ->orderByDesc('id')
            ->get();

        $latestMarks = $marks
            ->unique(fn (Marcacion $mark) => $mark->agencyVisit?->agency_id)
            ->keyBy(fn (Marcacion $mark) => $mark->agencyVisit?->agency_id);

        $user = $request->user();

        return Inertia::render('Promotoria/AgencyStats', [
            'agencyStatsList' => $agencies
                ->map(function ($agency) use ($statsService, $latestMarks, $marks, $visits, $currentVisitId, $user) {
                    $stats = $statsService->forAgency($agency, $user);
                    $mark = $latestMarks->get($agency->id);
                    $agencyVisits = $visits->where('agency_id', $agency->id);
                    $selectedVisit = $agencyVisits->firstWhere('id', $currentVisitId)
                        ?? $agencyVisits->sortByDesc('scheduled_date')->first();
                    $previousMark = $marks->first(fn (Marcacion $candidate) =>
                        $candidate->agencyVisit?->agency_id === $agency->id
                        && $candidate->id !== $mark?->id
                        && filled($candidate->observacion)
                    );

                    $stats['checkout'] = $mark ? [
                        'marcacion_id' => $mark->id,
                        'hora_salida' => $mark->hora_salida1,
                        'observacion' => $mark->observacion,
                    ] : null;
                    $stats['last_comment'] = $previousMark?->observacion;
                    $stats['agency_visit_id'] = $selectedVisit?->id;

                    return $stats;
                })
                ->values(),
            'initialAgencyId' => $todayAgencyId ?? $agencies->first()?->id,
            'npsQuestionType' => QuestionType::query()
                ->where('slug', 'nps_promotoria')
                ->where('is_active', true)
                ->first(['id', 'slug', 'name']),
        ]);
    }

    public function createNpsAttempt(
        Request $request,
        CreateNpsAttemptService $service
    ): JsonResponse {
        $data = $request->validate([
            'question_type_id' => ['required', 'integer', 'exists:question_types,id'],
            'agency_visit_id' => ['required', 'integer', 'exists:agency_visits,id'],
        ]);
        
        $questionType = QuestionType::query()
            ->whereKey($data['question_type_id'])
            ->where('slug', 'nps_promotoria')
            ->where('is_active', true)
            ->firstOrFail();

        $visit = AgencyVisit::query()
            ->whereKey($data['agency_visit_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $result = $service->createUrl(new CreateNpsAttemptData(
            questionTypeId: $questionType->id,
            promoterId: $request->user()->id,
            createdBy: $request->user()->id,
            source: 'manual',
            metadata: [
                'agency_visit_id' => $visit->id,
                'agency_id' => $visit->agency_id,
                'origin' => 'agency_stats',
            ],
        ));

        return response()->json([
            'attempt_id' => $result['attempt']->id,
            'uuid' => $result['uuid'],
            'url' => $result['url'],
        ], 201);
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'agency_id' => ['required', 'integer', 'exists:agencies,id'],
            'observacion' => ['required', 'string', 'max:1000'],
        ]);

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $authorizedVisit = AgencyVisit::query()
            ->where('user_id', $request->user()->id)
            ->where('agency_id', $data['agency_id'])
            ->whereBetween('scheduled_date', [$monthStart, $monthEnd])
            ->exists();

        abort_unless($authorizedVisit, 403);

        $marcacion = Marcacion::query()
            ->with('agencyVisit')
            ->where('usuarioId', $request->user()->id)
            ->whereHas('agencyVisit', fn ($query) => $query->where('agency_id', $data['agency_id']))
            ->orderByDesc('fecha')
            ->orderByDesc('hora_entrada1')
            ->orderByDesc('id')
            ->first();

        if (! $marcacion) {
            return response()->json([
                'message' => 'No existe una marcación asociada a la agencia seleccionada.',
            ], 404);
        }

        $checkoutAt = now();

        $marcacion->update([
            'hora_salida1' => $marcacion->hora_salida1 ?: $checkoutAt->format('H:i:s'),
            'observacion' => $data['observacion'],
        ]);

        $marcacion->agencyVisit?->update([
            'checkout_at' => $marcacion->agencyVisit->checkout_at ?: $checkoutAt,
            'notes' => $data['observacion'],
        ]);

        return response()->json([
            'message' => 'Checkout guardado correctamente.',
            'checkout' => [
                'marcacion_id' => $marcacion->id,
                'hora_salida' => $marcacion->hora_salida1,
                'observacion' => $marcacion->observacion,
            ],
        ]);
    }
}
