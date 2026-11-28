<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use Illuminate\Http\JsonResponse;

class ExecutiveLookupController extends Controller
{
    public function __invoke(string $cedula): JsonResponse
    {
        $executive = Executive::on('mysql')->where('cedula', $cedula)->first();
        $agencyId = $executive
            ? AgencyExecutiveAssignment::on('mysql')->activeAt(today()->toDateString())->where('executive_id', $executive->id)->value('agency_id')
            : null;

        return response()->json(['name' => $executive?->name, 'agency_id' => $agencyId]);
    }
}
