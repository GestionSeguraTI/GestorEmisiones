<?php

namespace App\Http\Controllers\Desgravamen;

use App\Http\Controllers\Controller;
use App\Services\Desgravamen\RefundBiService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RefundBiController extends Controller
{
    public function __invoke(Request $request, RefundBiService $service): Response
    {
        abort_unless(
            $request->user()?->can('desgravamen.bi') || $request->user()?->hasRole('SuperAdmin'),
            403
        );

        $filters = $service->filters($request->all());

        return Inertia::render('Desgravamen/RefundBi', [
            'filters'   => $filters,
            'options'   => $service->options($filters['year']),
            'dashboard' => $service->dashboard($filters),
        ]);
    }
}
