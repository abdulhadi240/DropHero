<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Paddle\Events\SubscriptionCreated;
use Laravel\Paddle\Events\SubscriptionCanceled;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */

    protected $listen = [
        SubscriptionCreated::class => [
            HandleSubscriptionCreated::class,
        ],
        SubscriptionCanceled::class => [
            HandleSubscriptionCanceled::class,
        ],
    ];
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
