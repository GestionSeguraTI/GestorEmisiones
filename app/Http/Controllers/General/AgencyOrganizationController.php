<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Http\Requests\General\MoveExecutiveAgencyRequest;
use App\Http\Requests\General\StoreAgencyRequest;
use App\Http\Requests\General\StoreExecutiveRequest;
use App\Services\General\AgencyOrganizationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgencyOrganizationController extends Controller
{
    private const CONNECTION = 'mysql';

    public function index(Request $request, AgencyOrganizationService $organization): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'selected_agency_id' => ['nullable', 'integer', 'min:1'],
            'tab' => ['nullable', 'in:agencies,executives,hierarchy'],
            'sort_by' => ['nullable', 'in:name,bank_code,updated_at'],
            'sort_direction' => ['nullable', 'in:asc,desc'],
        ]);
        $date = $filters['as_of'] ?? today()->toDateString();
        $filters['as_of'] = $date;
        $selectedAgencyId = $filters['selected_agency_id'] ?? null;

        return Inertia::render('General/Agencies/Index', [
            'sourceLabel' => 'AFS',
            'asOf' => $date,
            'today' => today()->toDateString(),
            'activeTab' => $filters['tab'] ?? 'agencies',
            'filters' => [
                'q' => $filters['q'] ?? '',
                'per_page' => (int) ($filters['per_page'] ?? 20),
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
            ],
            'agencies' => $organization->agencies($filters, self::CONNECTION),
            'agencyTree' => $organization->tree($date, self::CONNECTION),
            'agencyOptions' => $organization->agencyOptions(self::CONNECTION),
            'executives' => $organization->executives($filters, self::CONNECTION),
            'selectedAgencyId' => $selectedAgencyId,
            'assignedExecutives' => $organization->assignedExecutives($selectedAgencyId, $date, $filters, self::CONNECTION),
        ]);
    }

    public function storeAgency(StoreAgencyRequest $request, AgencyOrganizationService $organization)
    {
        $organization->createAgency($request->validated(), self::CONNECTION);
        return $this->returnToTab('agencies', 'Agencia creada.');
    }

    public function updateAgency(StoreAgencyRequest $request, int $agency, AgencyOrganizationService $organization)
    {
        $organization->updateAgency($agency, $request->validated(), self::CONNECTION);
        return $this->returnToTab('agencies', 'Agencia actualizada.');
    }

    public function destroyAgency(int $agency, AgencyOrganizationService $organization)
    {
        $logical = $organization->deleteAgency($agency, self::CONNECTION);
        return $this->returnToTab('agencies', $logical
            ? 'Agencia desactivada para conservar sus referencias e historial.'
            : 'Agencia eliminada.');
    }

    public function storeExecutive(StoreExecutiveRequest $request, AgencyOrganizationService $organization)
    {
        $organization->createExecutive($request->validated(), self::CONNECTION);
        return $this->returnToTab('executives', 'Ejecutivo creado.');
    }

    public function updateExecutive(StoreExecutiveRequest $request, int $executive, AgencyOrganizationService $organization)
    {
        $organization->updateExecutive($executive, $request->validated(), self::CONNECTION);
        return $this->returnToTab('executives', 'Ejecutivo actualizado.');
    }

    public function moveExecutive(MoveExecutiveAgencyRequest $request, int $executive, AgencyOrganizationService $organization)
    {
        $data = $request->validated();
        $organization->moveExecutive($executive, (int) $data['agency_id'], $data['valid_from'], self::CONNECTION);
        return $this->returnToTab($data['tab'] ?? 'hierarchy', 'Traslado del ejecutivo registrado.', [
            'as_of' => $data['valid_from'],
            'selected_agency_id' => $data['agency_id'],
        ]);
    }

    public function executiveHistory(Request $request, int $executive, AgencyOrganizationService $organization)
    {
        $date = $request->query('as_of', today()->toDateString());
        return response()->json($organization->executiveHistory($executive, $date, self::CONNECTION));
    }

    public function destroyAssignment(Request $request, int $assignment, AgencyOrganizationService $organization)
    {
        $data = $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d']]);
        $organization->deleteAssignment($assignment, self::CONNECTION);
        return $this->returnToTab('executives', 'Se eliminó el registro histórico de la asignación.', array_filter(['as_of' => $data['as_of'] ?? null]));
    }

    private function returnToTab(string $tab, string $message, array $query = [])
    {
        return to_route('admin.regional-agencies.index', ['tab' => $tab, ...$query])->with('success', $message);
    }
}
