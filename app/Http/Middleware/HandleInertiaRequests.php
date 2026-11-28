<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->getRoleNames() ?? [],
                'permissions' => $request->user()
                    ? $request->user()->getAllPermissions()->pluck('name')->values()
                    : [],
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'sise_result' => fn () => $request->session()->get('sise_result'),
                'agency_visit_import' => fn () => $request->session()->get('agency_visit_import'),
                'endoso_send' => fn () => $request->session()->get('endoso_send'),
            ],
            'template' => [
                'toast' => [
                    'enabled' => (bool) config('template.toast.enabled', true),
                    'duration_ms' => max(0, (int) config('template.toast.duration_ms', 2000)),
                    'position' => (string) config('template.toast.position', 'top-center'),
                ],
            ],
        ]);
    }
}
