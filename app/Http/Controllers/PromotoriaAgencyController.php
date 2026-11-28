<?php

namespace App\Http\Controllers;

use App\Exports\AgenciesExport;
use App\Models\General\Agency;
use App\Services\AgencyService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class PromotoriaAgencyController extends Controller
{
    public function index(Request $request, AgencyService $service)
    {
        $filters = $service->filters($request->only('q'));

        return Inertia::render('Promotoria/Agencies/Index', [
            'filters' => $filters,
            'agencies' => $service->paginate($filters),
        ]);
    }

    public function export(Request $request, AgencyService $service)
    {
        $filters = $service->filters($request->only('q'));
        $filename = 'AGENCIAS_PROMOTORIA_'.now()->format('Ymd_Hi').'.xlsx';

        return Excel::download(new AgenciesExport($service, $filters), $filename);
    }

    public function store(Request $request)
    {
        $data = $this->validateAgency($request);

        Agency::create($data);

        return back()->with('success', 'Agencia creada correctamente.');
    }

    public function update(Request $request, Agency $agency)
    {
        $data = $this->validateAgency($request);

        $agency->update($data);

        return back()->with('success', 'Agencia actualizada correctamente.');
    }

    private function validateAgency(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'latitud' => ['required', 'numeric'],
            'longitud' => ['required', 'numeric'],
            'bank_code' => ['required', 'string', 'max:255'],
        ]);
    }
}
