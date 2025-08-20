<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Paddle\Cashier;
use App\Models\Transaction;
use App\Models\Subscription;
use App\Models\SubscriptionItem;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {   
        Cashier::useTransactionModel(Transaction::class);
        Cashier::useSubscriptionModel(Subscription::class);
        Cashier::useSubscriptionItemModel(SubscriptionItem::class);
    }
}
