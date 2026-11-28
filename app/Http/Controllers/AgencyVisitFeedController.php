<?php

namespace App\Http\Controllers;

use App\Exports\AgencyVisitsExport;
use App\Models\General\Agency;
use App\Models\AgencyVisit;
use App\Models\User;
use App\Services\AgencyVisitCalendarService;
use App\Services\InsurerService;
use App\Services\Promotoria\AgencyVisitFileService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class AgencyVisitFeedController extends Controller
{
    public function index(InsurerService $insurers)
    {
        return Inertia::render('Desgravamen/AgencyVisits/Feed/Index', [
            'providers' => $insurers->promotoria(),
        ]);
    }

    public function calendar(Request $request, AgencyVisitCalendarService $service, InsurerService $insurers)
    {
        $filters = $service->filtersFromRequest($request);
        $selectedMonth = $filters['selectedMonth'];
        $visits = $service->items($filters);

        return Inertia::render('Desgravamen/AgencyVisits/Calendar/Index', [
            'month'           => $selectedMonth->format('Y-m'),
            'monthLabel'      => $selectedMonth->locale('es')->translatedFormat('F Y'),
            'availableMonths' => $service->availableMonths(),
            'visits'          => $visits,
            'stats'           => $service->stats($visits),
            'agencies'        => Agency::query()
                ->whereHas('visits')
                ->orderBy('name')
                ->get(['id', 'name', 'bank_code']),
            'users' => User::query()
                ->whereHas('agencyVisits', fn ($query) => $query
                    ->when($filters['insurer_id'], fn ($query) => $query->where('insurer_id', $filters['insurer_id'])))
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'identificacion']),
            'insurers' => $insurers->promotoria(),
            'filters' => [
                'agency_id' => $filters['agency_id'],
                'user_id'   => $filters['user_id'],
                'insurer_id' => $filters['insurer_id'],
            ],
            'canEdit' => $request->user()->can('promotoria.calendar.edit'),
        ]);
    }

    public function exportCalendar(Request $request, AgencyVisitCalendarService $service)
    {
        $filters = $service->filtersFromRequest($request);
        $selectedMonth = $filters['selectedMonth'];

        $filename = 'VISITAS_AGENCIAS_'.$selectedMonth->format('Ym').'_'.now()->format('Ymd_Hi').'.xlsx';

        return Excel::download(new AgencyVisitsExport($service, $filters), $filename);
    }

    public function storeSchedule(Request $request, AgencyVisitCalendarService $service, InsurerService $insurers)
    {
        $data = $request->validate([
            'agency_id'      => ['required', 'integer', 'exists:agencies,id'],
            'user_id'        => ['required', 'integer', 'exists:users,id'],
            'scheduled_date' => ['required', 'date', 'after:today'],
            'start_time'     => ['nullable', 'date_format:H:i'],
            'end_time'       => ['nullable', 'date_format:H:i', 'after:start_time'],
            'insurer_id'     => ['required', 'integer', Rule::in($insurers->promotoriaIds())],
            'modality'       => ['required', 'string', 'in:P,V'],
            'notes'          => ['nullable', 'string', 'max:2000'],
        ]);

        $agencyVisit = AgencyVisit::create([
            ...$data,
            'status' => 'scheduled',
        ]);

        $agencyVisit->load([
            'agency:id,name,bank_code',
            'user:id,name,email,identificacion',
            'insurer:id,name',
            'modifiedBy:id,name',
            'marcaciones' => fn ($query) => $query
                ->select([
                    'id',
                    'agency_visit_id',
                    'usuarioId',
                    'fecha',
                    'hora_entrada1',
                    'hora_salida1',
                    'observacion',
                ])
                ->whereNotNull('observacion')
                ->where('observacion', '<>', ''),
            'marcaciones.usuario:id,name',
        ])->loadCount('marcaciones');

        return response()->json($service->serialize($agencyVisit), 201);
    }

    public function updateSchedule(Request $request, AgencyVisit $agencyVisit, AgencyVisitCalendarService $service, InsurerService $insurers)
    {
        if ($request->has('start')) {
            $data = $request->validate([
                'start' => ['required', 'date'],
                'end'   => ['nullable', 'date', 'after:start'],
            ]);

            $start = Carbon::parse($data['start']);
            $end = isset($data['end']) ? Carbon::parse($data['end']) : null;
            $scheduleWasChanged = $service->scheduleWasChanged($agencyVisit, [
                'scheduled_date' => $start->toDateString(),
                'start_time'     => $start->format('H:i:s'),
                'end_time'       => $end?->format('H:i:s'),
            ]);

            $payload = [
                'scheduled_date' => $start->toDateString(),
                'start_time'     => $start->format('H:i:s'),
                'end_time'       => $end?->format('H:i:s'),
            ];

            if ($scheduleWasChanged) {
                $payload += $this->modificationAuditPayload($request);
            }

            $agencyVisit->update($payload);
        } else {
            $data = $request->validate([
                'agency_id'      => ['required', 'integer', 'exists:agencies,id'],
                'user_id'        => ['required', 'integer', 'exists:users,id'],
                'scheduled_date' => ['required', 'date'],
                'start_time'     => ['nullable', 'date_format:H:i'],
                'end_time'       => ['nullable', 'date_format:H:i', 'after:start_time'],
                'insurer_id'     => ['required', 'integer', Rule::in($insurers->promotoriaIds())],
                'modality'       => ['required', 'string', 'in:P,V'],
                'notes'          => ['nullable', 'string', 'max:2000'],
            ]);

            if (
                $agencyVisit->marcaciones()->exists()
                && (
                    (int) $data['agency_id'] !== (int) $agencyVisit->agency_id
                    || (int) $data['user_id'] !== (int) $agencyVisit->user_id
                    || (int) $data['insurer_id'] !== (int) $agencyVisit->insurer_id
                    || (string) $data['modality'] !== (string) ($agencyVisit->modality ?: 'P')
                )
            ) {
                throw ValidationException::withMessages([
                    'agency_id' => 'No se puede cambiar la agencia, usuario, aseguradora o modalidad porque la visita ya tiene marcaciones.',
                ]);
            }

            $scheduleWasChanged = $service->visitWasChanged($agencyVisit, $data);

            if ($scheduleWasChanged) {
                $data += $this->modificationAuditPayload($request);
            }

            $agencyVisit->update($data);
        }

        $agencyVisit->load([
            'agency:id,name,bank_code',
            'user:id,name,email,identificacion',
            'insurer:id,name',
            'modifiedBy:id,name',
            'marcaciones' => fn ($query) => $query
                ->select([
                    'id',
                    'agency_visit_id',
                    'usuarioId',
                    'fecha',
                    'hora_entrada1',
                    'hora_salida1',
                    'observacion',
                ])
                ->whereNotNull('observacion')
                ->where('observacion', '<>', '')
                ->orderByDesc('fecha')
                ->orderByDesc('hora_entrada1')
                ->orderByDesc('id'),
            'marcaciones.usuario:id,name',
        ])->loadCount('marcaciones');

        return response()->json($service->serialize($agencyVisit));
    }

    public function destroySchedule(AgencyVisit $agencyVisit)
    {
        if ($agencyVisit->checkin_at || $agencyVisit->checkout_at || $agencyVisit->marcaciones()->exists()) {
            throw ValidationException::withMessages([
                'agency_visit' => 'No se puede eliminar una visita con actividad registrada.',
            ]);
        }

        $agencyVisit->delete();

        return response()->json([
            'message' => 'Visita eliminada correctamente.',
        ]);
    }

    public function justifyVisit(Request $request, AgencyVisit $agencyVisit)
    {
        $data = $request->validate([
            'justification_note' => ['required', 'string', 'max:2000'],
            'checkin_time'       => ['required', 'date_format:H:i'],
            'checkout_time'      => ['required', 'date_format:H:i', 'after:checkin_time'],
        ]);

        if ($agencyVisit->checkin_at) {
            throw ValidationException::withMessages([
                'agency_visit' => 'No se puede justificar una visita que ya tiene check-in.',
            ]);
        }

        if ($agencyVisit->justified_at) {
            throw ValidationException::withMessages([
                'agency_visit' => 'Esta visita ya fue justificada.',
            ]);
        }

        $now = now();
        $visitDate = $agencyVisit->scheduled_date->toDateString();
        $checkinAt = Carbon::createFromFormat('Y-m-d H:i', $visitDate.' '.$data['checkin_time']);
        $checkoutAt = Carbon::createFromFormat('Y-m-d H:i', $visitDate.' '.$data['checkout_time']);

        $agencyVisit->update([
            'checkin_at'         => $checkinAt,
            'checkout_at'        => $checkoutAt,
            'justified_at'       => $now,
            'justified_by'       => $request->user()->id,
            'justification_note' => $data['justification_note'],
        ]);

        return response()->json([
            'message' => 'Visita justificada correctamente.',
            'visit' => [
                'visit_state'       => 'justified',
                'visit_color'       => '#16a34a',
                'checkin_at'       => $checkinAt->toIso8601String(),
                'checkout_at'      => $checkoutAt->toIso8601String(),
                'justified_at'      => $now->toIso8601String(),
                'justified_by'      => [
                    'id'   => $request->user()->id,
                    'name' => $request->user()->name,
                ],
                'justification_note' => $data['justification_note'],
            ],
        ]);
    }

    public function store(Request $request, InsurerService $insurers, AgencyVisitFileService $agencyVisitFileService)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:31744'],
            'insurer_id' => ['required', 'integer', Rule::in($insurers->promotoriaIds())],
        ]);

        $summary = $agencyVisitFileService->store(
            $data['file'],
            (int) $data['insurer_id'],
            $request->user()?->id
        );
        $message = "Carga finalizada. Registros insertados: {$summary['inserted']}. Filas omitidas: {$summary['skipped']}.";

        return back()
            ->with('success', $message)
            ->with('agency_visit_import', $summary);
    }

    private function modificationAuditPayload(Request $request): array
    {
        return [
            'is_modified' => true,
            'modified_at' => now(),
            'modified_by' => $request->user()?->id,
        ];
    }
}
