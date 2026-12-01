<?php

namespace App\Http\Controllers\Promotoria;

use App\Exports\Promotoria\AgencyVisitsExport;
use App\Exports\Promotoria\AgencyVisitsTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\Promotoria\AgencyVisitsImport;
use App\Models\AgencyVisit;
use App\Services\Promotoria\AgencyVisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AgencyVisitController extends Controller
{
    public function index(Request $request, AgencyVisitService $service): Response
    {
        $filters = $service->filtersFromRequest($request);
        $selectedMonth = $filters['selectedMonth'];
        $visits = $service->items($filters);

        return Inertia::render('Promotoria/AgencyVisits/Index', [
            'month' => $filters['month'],
            'monthLabel' => ucfirst($selectedMonth->copy()->locale('es')->translatedFormat('F Y')),
            'availableMonths' => $service->availableMonths(),
            'visits' => $visits,
            'stats' => $service->stats($visits),
            'agencies' => $service->agencyTreeOptions(),
            'executives' => $service->executiveOptions($selectedMonth->toDateString()),
            'filters' => [
                'month' => $filters['month'],
                'agency_id' => $filters['agency_id'],
                'include_children' => $filters['include_children'],
                'executive_id' => $filters['executive_id'],
                'state' => $filters['state'],
            ],
            'canEdit' => $request->user()->can('promotoria.calendar.edit'),
            'canUpload' => $request->user()->can('promotoria.carga'),
        ]);
    }

    public function export(Request $request, AgencyVisitService $service): BinaryFileResponse
    {
        $filters = $service->filtersFromRequest($request);
        $filename = sprintf('visitas-agencias-afs-%s.xlsx', $filters['month']);

        return Excel::download(new AgencyVisitsExport($service, $filters), $filename);
    }

    public function store(Request $request, AgencyVisitService $service): JsonResponse
    {
        $data = $request->validate([
            'agency_id' => [
                'required',
                Rule::exists('agencies', 'id')->whereNull('deleted_at'),
            ],
            'executive_id' => ['required', Rule::exists('executives', 'id')],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after_or_equal:start_time'],
            'modality' => ['required', Rule::in(['P', 'V'])],
            'target_team' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $visit = $service->store($data, (int) $request->user()->id);

        return response()->json([
            'message' => 'Visita programada correctamente.',
            'visit' => $service->serialize($visit),
        ], 201);
    }

    public function update(Request $request, AgencyVisit $agencyVisit, AgencyVisitService $service): JsonResponse
    {
        $data = $request->validate([
            'agency_id' => [
                'required',
                Rule::exists('agencies', 'id')->whereNull('deleted_at'),
            ],
            'executive_id' => ['required', Rule::exists('executives', 'id')],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after_or_equal:start_time'],
            'modality' => ['required', Rule::in(['P', 'V'])],
            'target_team' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $service->update($agencyVisit, $data, (int) $request->user()->id);

        return response()->json([
            'message' => 'Visita actualizada correctamente.',
            'visit' => $service->serialize($updated),
        ]);
    }

    public function justify(Request $request, AgencyVisit $agencyVisit, AgencyVisitService $service): JsonResponse
    {
        $data = $request->validate([
            'justification_note' => ['required', 'string', 'max:2000'],
        ]);

        $justified = $service->justify($agencyVisit, $data['justification_note'], (int) $request->user()->id);

        return response()->json([
            'message' => 'Visita justificada correctamente.',
            'visit' => $service->serialize($justified),
        ]);
    }

    public function destroy(AgencyVisit $agencyVisit, AgencyVisitService $service): JsonResponse
    {
        $service->destroy($agencyVisit);

        return response()->json([
            'message' => 'Visita eliminada correctamente.',
        ]);
    }

    public function importPage(AgencyVisitService $service): Response
    {
        $agencies = $service->agencyTreeOptions();
        $executives = $service->executiveOptions();

        return Inertia::render('Promotoria/AgencyVisits/Import', [
            'stats' => [
                'agenciesCount' => count($agencies),
                'executivesCount' => count($executives),
                'visitsCount' => AgencyVisit::query()->count(),
            ],
        ]);
    }

    public function downloadTemplate(AgencyVisitService $service): BinaryFileResponse
    {
        return Excel::download(
            new AgencyVisitsTemplateExport($service),
            'plantilla-visitas-agencias-afs.xlsx'
        );
    }

    public function processImport(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:31744',
        ]);

        $import = new AgencyVisitsImport((int) $request->user()->id);
        Excel::import($import, $request->file('file'));

        return back()
            ->with('agency_visit_import', $import->summary())
            ->with('success', 'Archivo procesado correctamente mediante upsert.');
    }
}
