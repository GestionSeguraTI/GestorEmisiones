<?php

namespace App\Providers;

use App\Models\CrediVehiculos\Quotation;
use App\Models\User;
use App\Policies\CrediVehiculos\QuotationPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Quotation::class => QuotationPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        Gate::before(function ($user, $ability) {
            return $user->hasRole('SuperAdmin') ? true : null;
        });

        Gate::define('viewPulse', function (User $user): bool {
            return $user->hasRole(['SuperAdmin', 'Admin'])
                || $user->can('admin.admin');
        });
    }
}
