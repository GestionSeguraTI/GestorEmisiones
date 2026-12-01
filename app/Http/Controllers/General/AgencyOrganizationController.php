<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Http\Requests\General\MoveExecutiveAgencyRequest;
use App\Http\Requests\General\StoreAgencyRequest;
use App\Http\Requests\General\StoreExecutiveRequest;
use App\Services\General\AgencyOrganizationService;
use App\Services\General\AgencyProductGoalService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgencyOrganizationController extends Controller
{
    private const CONNECTION = 'mysql';

    public function index(
        Request $request,
        AgencyOrganizationService $organization,
        AgencyProductGoalService $goals
    ): Response {
        $filters = $request->validate([
            'q'                  => ['nullable', 'string', 'max:150'],
            'search'             => ['nullable', 'string', 'max:150'],
            'per_page'           => ['nullable', 'integer', 'min:10', 'max:100'],
            'as_of'              => ['nullable', 'date_format:Y-m-d'],
            'selected_agency_id' => ['nullable', 'integer', 'min:1'],
            'tab'                => ['nullable', 'in:agencies,executives,hierarchy,goals'],
            'sort_by'            => ['nullable', 'in:name,agency_name,exec_name,bank_code,executives_count,children_count,updated_at,cedula,email,agency_name_exec'],
            'sort_direction'     => ['nullable', 'in:asc,desc'],
            'agency_name'        => ['nullable', 'string', 'max:150'],
            'bank_code'          => ['nullable', 'string', 'max:60'],
            'parent_id'          => ['nullable', 'array'],
            'parent_id.*'        => ['nullable', 'string', 'max:20'],
            'has_executives'     => ['nullable', 'in:with,without'],
            'exec_name'          => ['nullable', 'string', 'max:150'],
            'cedula'             => ['nullable', 'string', 'max:40'],
            'email'              => ['nullable', 'string', 'max:150'],
            'agency_id'          => ['nullable', 'array'],
            'agency_id.*'        => ['nullable', 'string', 'max:20'],
            'assignment_status'  => ['nullable', 'in:active,unassigned'],
        ]);

        $date = $filters['as_of'] ?? today()->toDateString();
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $parentIds = array_values(array_unique(array_filter(array_map('strval', $filters['parent_id'] ?? []))));
        $agencyIds = array_values(array_unique(array_filter(array_map('strval', $filters['agency_id'] ?? []))));

        $normalizedFilters = [
            'search'            => $search,
            'q'                 => $search,
            'per_page'          => (int) ($filters['per_page'] ?? 20),
            'as_of'             => $date,
            'sort_by'           => $filters['sort_by'] ?? 'name',
            'sort_direction'    => $filters['sort_direction'] ?? 'asc',
            'agency_name'       => trim((string) ($filters['agency_name'] ?? '')),
            'bank_code'         => trim((string) ($filters['bank_code'] ?? '')),
            'parent_id'         => $parentIds,
            'has_executives'    => $filters['has_executives'] ?? '',
            'exec_name'         => trim((string) ($filters['exec_name'] ?? '')),
            'cedula'            => trim((string) ($filters['cedula'] ?? '')),
            'email'             => trim((string) ($filters['email'] ?? '')),
            'agency_id'         => $agencyIds,
            'assignment_status' => $filters['assignment_status'] ?? '',
        ];

        $selectedAgencyId = isset($filters['selected_agency_id'])
            ? (int) $filters['selected_agency_id']
            : null;
        $canManageOrganization = $request->user()->can('admin.admin');
        $canManageGoals = $request->user()->canAny(['admin.admin', 'promotoria.agencies']);
        $emptyPaginator = [
            'data'         => [],
            'total'        => 0,
            'current_page' => 1,
            'last_page'    => 1,
            'per_page'     => 20,
            'links'        => [],
        ];

        $props = [
            'sourceLabel'           => 'AFS',
            'asOf'                  => $date,
            'today'                 => today()->toDateString(),
            'activeTab'             => $canManageOrganization ? ($filters['tab'] ?? 'agencies') : 'goals',
            'canManageOrganization' => $canManageOrganization,
            'canManageGoals'        => $canManageGoals,
            'filters'               => $normalizedFilters,
            'agencyTree'            => $organization->tree($date, self::CONNECTION),
            'agencyOptions'         => $organization->agencyOptions(self::CONNECTION),
            'selectedAgencyId'      => $selectedAgencyId,
            'goalProducts'          => $goals->productOptions(),
            'goalVersions'          => $goals->versionsForAgency($selectedAgencyId),
        ];

        if ($canManageOrganization) {
            $props['agencies'] = $organization->agencies($normalizedFilters, self::CONNECTION);
            $props['executives'] = $organization->executives($normalizedFilters, self::CONNECTION);
            $props['assignedExecutives'] = $organization->assignedExecutives(
                $selectedAgencyId,
                $date,
                $normalizedFilters,
                self::CONNECTION
            );
        } else {
            $props['agencies'] = $emptyPaginator;
            $props['executives'] = $emptyPaginator;
            $props['assignedExecutives'] = $emptyPaginator;
        }

        return Inertia::render('General/Agencies/Index', $props);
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
            'as_of'              => $data['valid_from'],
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
