<?php

namespace App\Providers;

use App\Nova\FbAdData;
use App\Nova\OauthConnection;
use App\Nova\User;
use App\Nova\UserDrop;
use App\Nova\Workflow;
use App\Nova\WebhookLog;
use App\Models\User as UserModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Laravel\Nova\Dashboards\Main;
use Laravel\Nova\Menu\MenuSection;
use Laravel\Nova\Menu\MenuItem;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaApplicationServiceProvider;
use Laravel\Nova\Http\Requests\NovaRequest;
use Vyuldashev\NovaPermission\NovaPermissionTool;
use App\Nova\Role;
use App\Nova\Permission;
use App\Nova\Plan;
use App\Nova\Subscription;
use App\Nova\SubscriptionItem;
use App\Nova\Transaction;
use App\Nova\ContactUs;
use Opcodes\LogViewer\Facades\LogViewer;
use Illuminate\Support\Facades\Auth;

class NovaServiceProvider extends NovaApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        Nova::withBreadcrumbs();
 
        // Customize Nova footer
        Nova::footer(function ($request) {
            return '<div style="text-align: center;">Powered by DropHero Ad Automation Platform</div>';
        });

        LogViewer::auth(function ($request) {
            $user = Auth::user();
            if (!$user) {
                // Force redirect instead of returning false
                redirect('/app/login')->send();
                exit;
            }

            // ✅ Allow only Admin or users with 'viewNova' permission
            if ($user->hasRole('Admin') || $user->can('viewNova')) {
                return true;
            }

            abort(403, 'Unauthorized access to Log Viewer.');
        });

        // Customize sidebar menu
        Nova::mainMenu(function (Request $request) {
            return [
                MenuSection::dashboard(Main::class)->icon('chart-bar')->canSee(fn() => $request->user()->can('viewMain')),

                MenuSection::make('User Management', [
                    MenuItem::resource(User::class),
                    MenuItem::resource(UserDrop::class),
                    MenuItem::resource(OauthConnection::class),
                    MenuItem::resource(Role::class),
                    MenuItem::resource(Permission::class),
                ])->icon('user')->collapsable(),

                MenuSection::make('Workflow Mgmt', [
                    MenuItem::resource(FbAdData::class),
                    MenuItem::resource(Workflow::class),
                ])->icon('cog')->collapsable(),

                MenuSection::make('Plans & Payments', [
                    MenuItem::resource(Plan::class),
                    MenuItem::resource(Subscription::class),
                    MenuItem::resource(SubscriptionItem::class),
                    MenuItem::resource(Transaction::class),
                ])->icon('banknotes')->collapsable(),

                MenuSection::make('Miscellaneous', [
                    MenuItem::externalLink('App Logs' , '/log-viewer')
                    ->canSee(fn($request) => $request->user()->hasRole('Admin') || $request->user()->can('viewNova')),
                    MenuItem::resource(WebhookLog::class),
                    MenuItem::resource(ContactUs::class),
                ])->icon('squares-2x2')->collapsable(),

                MenuSection::make('Analytics', [
    
                ])->icon('chart-line')->collapsable(),
            ];
        });
    }

    /**
     * Register the configurations for Laravel Fortify.
     */
    protected function fortify(): void
    {
        Nova::fortify()
            ->features([
                Features::updatePasswords(),
                // Features::emailVerification(),
                // Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
            ])
            ->register();
    }

    /**
     * Register the Nova routes.
     */
    protected function routes(): void
    {
        Nova::routes()
            ->withAuthenticationRoutes(default: true)
            ->withPasswordResetRoutes()
            ->withoutEmailVerificationRoutes()
            ->register();
    }

    /**
     * Register the Nova gate.
     *
     * This gate determines who can access Nova in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewNova', function (UserModel $user) {
            // Allow all users for now, you can restrict this later
            return true;
            // return in_array($user->email, [
            //     //
            // ]);
        });
    }

    /**
     * Get the dashboards that should be listed in the Nova sidebar.
     *
     * @return array<int, \Laravel\Nova\Dashboard>
     */
    protected function dashboards(): array
    {
        return [
            new \App\Nova\Dashboards\Main,
        ];
    }

    /**
     * Get the tools that should be listed in the Nova sidebar.
     *
     * @return array<int, \Laravel\Nova\Tool>
     */
    public function tools(): array
    {
        return [
            NovaPermissionTool::make(),
        ];
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        parent::register();

        //
    }
}
