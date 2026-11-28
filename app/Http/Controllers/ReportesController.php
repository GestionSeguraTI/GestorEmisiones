<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;

class ReportesController extends Controller
{

    public function index(Request $request)
    {
        $user = $request->user();
        $all = config('reports.powerbi', []);

        $reports = collect($all)
            ->map(function ($data, $slug) {
                return [
                    'slug' => $slug,
                    'title' => $data['title'] ?? $slug,
                    'permission' => $data['permission'] ?? null,
                ];
            })
            ->filter(function ($r) use ($user) {
                if (!empty($r['permission'])) {
                    return $user->can($r['permission']);
                }

                return $user->can('reportes.access'); // fallback si hay reportes sin permiso específico
            })
            ->map(function ($r) {
                $r['href'] = route('reportes.show', $r['slug']);
                return $r;
            })
            ->values()
            ->all();

        abort_if(empty($reports), 403);

        return Inertia::render('Reports/Index', [
            'reports' => $reports,
        ]);
    }


    
    public function show(string $key)
    {
        $report = config("reports.powerbi.$key");

        abort_unless($report, 404);
        abort_unless(auth()->user()->can($report['permission']), 403);

        return inertia('Reports/Show', [
            'title' => $report['title'],
            'embedUrl' => $report['embedUrl'],
        ]);
    }
}
