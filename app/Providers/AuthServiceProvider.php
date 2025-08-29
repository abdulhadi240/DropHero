<?php

namespace App\Providers;

// use Illuminate\Support\ServiceProvider;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Models\Role;
use App\Policies\RolePolicy;
use App\Models\Permission;
use App\Policies\PermissionPolicy;
use App\Models\OauthConnection;
use App\Policies\OauthConnectionPolicy;
use App\Models\Workflow;
use App\Policies\WorkflowPolicy;
use App\Models\FbAdData;
use App\Policies\FbAdDataPolicy;
use App\Models\WebhookLog;
use App\Policies\WebhookLogPolicy;
use App\Models\Plan;
use App\Policies\PlanPolicy;
use App\Models\Subscription;
use App\Policies\SubscriptionPolicy;
use App\Models\SubscriptionItem;
use App\Policies\SubscriptionItemPolicy;
use App\Models\Transaction;
use App\Policies\TransactionPolicy;
use App\Models\ContactUs;
use App\Policies\ContactUsPolicy;
use App\Models\UserDrop;
use App\Policies\UserDropPolicy;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */

    protected $policies = [
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class, 
        Permission::class => PermissionPolicy::class,
        OauthConnection::class => OauthConnectionPolicy::class,
        Workflow::class => WorkflowPolicy::class,
        FbAdData::class =>  FbAdDataPolicy::class,
        WebhookLog::class =>  WebhookLogPolicy::class,
        Plan::class =>  PlanPolicy::class,
        Subscription::class => SubscriptionPolicy::class,
        SubscriptionItem::class => SubscriptionItemPolicy::class,
        Transaction::class => TransactionPolicy::class,
        ContactUs::class => ContactUsPolicy::class,
        UserDrop::class => UserDropPolicy::class,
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
        $this->registerPolicies();

        Gate::define('viewNova', function (User $user) {
            return $user->hasPermissionTo('viewNova');
        });
    }
}
