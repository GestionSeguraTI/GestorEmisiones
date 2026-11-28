<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePowerBiReportAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $slug = (string) $request->route('reporte');

        // 1) Debe tener permiso general de acceso a reportes
        abort_unless($user->can('reportes.access'), 403);

        // 2) Debe existir el reporte
        $report = config("reports.powerbi.$slug");
        abort_unless(is_array($report), 404);

        // 3) Debe estar habilitado para su proveedor_id
        $allowed = config("reports.providers.{$user->proveedor_id}", []);
        abort_unless(in_array($slug, $allowed, true), 403);

        // 4) Debe tener permiso específico (recomendado)
        $permission = $report['permission'] ?? null;
        if ($permission) {
            abort_unless($user->can($permission), 403);
        }

        return $next($request);
    }
}
