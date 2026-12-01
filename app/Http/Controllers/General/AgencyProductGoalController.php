<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Http\Requests\General\SaveAgencyProductGoalsRequest;
use App\Services\General\AgencyProductGoalService;
use Illuminate\Http\RedirectResponse;

class AgencyProductGoalController extends Controller
{
    public function store(
        SaveAgencyProductGoalsRequest $request,
        int $agency,
        AgencyProductGoalService $goals
    ): RedirectResponse {
        $goals->create($agency, $request->validated());

        return $this->returnToAgency($agency, 'Nueva vigencia mensual guardada.');
    }

    public function update(
        SaveAgencyProductGoalsRequest $request,
        int $agency,
        int $version,
        AgencyProductGoalService $goals
    ): RedirectResponse {
        $goals->update($agency, $version, $request->validated());

        return $this->returnToAgency($agency, 'Vigencia mensual actualizada.');
    }

    public function destroy(int $agency, int $version, AgencyProductGoalService $goals): RedirectResponse
    {
        $goals->delete($agency, $version);

        return $this->returnToAgency($agency, 'Vigencia mensual eliminada.');
    }

    private function returnToAgency(int $agency, string $message): RedirectResponse
    {
        return to_route('admin.regional-agencies.index', [
            'tab'                => 'goals',
            'selected_agency_id' => $agency,
        ])->with('success', $message);
    }
}
