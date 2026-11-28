<?php

namespace App\Providers;

use App\Events\Crm\OpportunityFinalized;
use App\Events\PaymentOrderStatusChanged;
use App\Events\RefundRequestCreated;
use App\Events\RefundRequestSettled;
use App\Listeners\Endosos\CreatePreproductionFromOpportunityListener;
use App\Listeners\SendRefundRequestCreatedNotification;
use App\Listeners\SendRefundRequestSettledNotification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        PaymentOrderStatusChanged::class => [
            SendTeamsOnPaymentOrderStatusChanged::class,
        ],
        OpportunityFinalized::class => [
            CreatePreproductionFromOpportunityListener::class,
        ],
        RefundRequestCreated::class => [
            SendRefundRequestCreatedNotification::class,
        ],
        RefundRequestSettled::class => [
            SendRefundRequestSettledNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
