<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RedirectIfNoDashboardAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        // Si no está logueado, que lo maneje 'auth'
        if (!$user) {
            return $next($request);
        }

        // Si NO tiene acceso al dashboard, redirige al listado de reportes
        if (!$user->can('dashboard.view')) {
            return redirect()->route('reportes.index'); // tu selector /reportes/listado
        }

        return $next($request);
    }
}
