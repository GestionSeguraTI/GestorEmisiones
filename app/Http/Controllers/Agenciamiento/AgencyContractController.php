<?php

namespace App\Http\Controllers\Agenciamiento;

use App\Enums\AgencyContractStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenciamiento\StoreAgencyContractRequest;
use App\Http\Requests\Agenciamiento\UpdateAgencyContractRequest;
use App\Models\Agenciamiento\AgencyContract;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Services\Agenciamiento\AgencyContractService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgencyContractController extends Controller
{
    public function __construct(private readonly AgencyContractService $service) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Agenciamiento/Contracts/Index', [
            'contracts' => $this->service->paginate($request->all()),
            'filters'   => $request->only([
                'search', 'insurer_id', 'ramo_id', 'status', 'sort_by', 'sort_direction', 'per_page',
            ]),
            'catalogs' => $this->catalogs(),
            'can'      => $this->permissions($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Agenciamiento/Contracts/Form', [
            'contract' => null,
            'catalogs' => $this->catalogs(),
            'can'      => $this->permissions($request),
        ]);
    }

    public function store(StoreAgencyContractRequest $request): RedirectResponse
    {
        $this->service->create($request->validated(), $request->user());

        return redirect()
            ->route('agency-contracts.index')
            ->with('success', 'Contrato de agenciamiento creado correctamente.');
    }

    public function edit(Request $request, AgencyContract $agencyContract): Response
    {
        $agencyContract->load([
            'insurer:id,name',
            'ramo:id,name,parent_id',
            'coverages.ramo:id,name,parent_id',
            'logs.user:id,name',
        ]);

        return Inertia::render('Agenciamiento/Contracts/Form', [
            'contract' => $agencyContract,
            'catalogs' => $this->catalogs(),
            'can'      => $this->permissions($request),
        ]);
    }

    public function update(UpdateAgencyContractRequest $request, AgencyContract $agencyContract): RedirectResponse
    {
        $this->service->update($agencyContract, $request->validated(), $request->user());

        return redirect()
            ->route('agency-contracts.edit', $agencyContract)
            ->with('success', 'Contrato de agenciamiento actualizado correctamente.');
    }

    public function toggleStatus(Request $request, AgencyContract $agencyContract): RedirectResponse
    {
        abort_unless($request->user()?->can('agency_contracts.update'), 403);

        $next = $agencyContract->status === AgencyContractStatus::Active
            ? AgencyContractStatus::Inactive
            : AgencyContractStatus::Active;

        $this->service->setStatus($agencyContract, $next, $request->user());

        return back()->with('success', 'Estado del contrato actualizado.');
    }

    public function destroy(Request $request, AgencyContract $agencyContract): RedirectResponse
    {
        abort_unless($request->user()?->can('agency_contracts.update'), 403);

        $this->service->delete($agencyContract);

        return redirect()
            ->route('agency-contracts.index')
            ->with('success', 'Contrato de agenciamiento eliminado.');
    }

    private function catalogs(): array
    {
        return [
            'insurers' => Proveedor::query()->orderBy('name')->get(['id', 'name']),
            'ramos' => $this->ramosHierarchyCatalog(),
            'statuses' => collect(AgencyContractStatus::cases())->map(fn ($s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ])->values(),
        ];
    }

    /**
     * Solo ramos principales (parent_id NULL) con children eager-loaded.
     */
    private function ramosHierarchyCatalog()
    {
        $active = fn ($query) => $query->when(
            \Illuminate\Support\Facades\Schema::hasColumn('ramos', 'is_active'),
            fn ($q) => $q->where('is_active', true)
        );

        return Ramo::query()
            ->roots()
            ->tap($active)
            ->with(['children' => function ($children) use ($active) {
                $active($children);
                $children->orderBy('name')->select(['id', 'name', 'parent_id']);
            }])
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(function (Ramo $ramo) {
                return [
                    'id' => $ramo->id,
                    'name' => $this->normalizeRamoName($ramo->name),
                    'children' => $ramo->children
                        ->map(fn (Ramo $child) => [
                            'id' => $child->id,
                            'name' => $this->normalizeRamoName($child->name),
                        ])
                        ->values(),
                ];
            })
            ->values();
    }

    private function normalizeRamoName(?string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(["\t", "\n", "\r"], ' ', (string) $name)));
    }

    private function permissions(Request $request): array
    {
        $user = $request->user();

        return [
            'view'   => $user?->can('agency_contracts.view') ?? false,
            'create' => $user?->can('agency_contracts.create') ?? false,
            'update' => $user?->can('agency_contracts.update') ?? false,
        ];
    }
}
