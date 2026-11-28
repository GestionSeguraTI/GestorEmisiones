<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Illuminate\Http\Request;

class PowerBiController extends Controller
{
    public function show(Request $request, string $reporte)
    {
        $report = config("reports.powerbi.$reporte");
        abort_unless(is_array($report), 404);

        if (!empty($report['permission'])) {
            abort_unless($request->user()->can($report['permission']), 403);
        } else {
            abort_unless($request->user()->can('reportes.access'), 403);
        }

        return Inertia::render('Reports/PowerBI', [
            'title'    => $report['title'],
            'embedUrl' => $report['embedUrl'],
        ]);
    }

}

