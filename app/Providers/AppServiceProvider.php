<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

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
        \Carbon\Carbon::setLocale('id');

        \Illuminate\Support\Facades\DB::prohibitDestructiveCommands($this->app->isProduction());

        if (str_starts_with((string) config('app.url'), 'https://') || app()->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // BUG-22: Share consistent workspace owner & business display metadata across authenticated views
        \Illuminate\Support\Facades\View::composer('*', function ($view) {
            if (\Illuminate\Support\Facades\Auth::check()) {
                $authUser = \Illuminate\Support\Facades\Auth::user();
                $effectiveOwner = method_exists($authUser, 'getEffectiveOwner') ? $authUser->getEffectiveOwner() : $authUser;
                $view->with('sharedOwner', $effectiveOwner);
                $view->with('sharedBusinessName', $effectiveOwner?->business_name ?: 'PENAPICT');
                $view->with('sharedPlanName', 'Pro Studio');
                $view->with('sharedPlanPrice', 'Rp125.000 / bulan atau Rp1.250.000 / tahun');
                $view->with('sharedPlanSeats', 99);
            } else {
                $view->with('sharedBusinessName', 'PENAPICT');
                $view->with('sharedPlanName', 'Pro Studio');
                $view->with('sharedPlanPrice', 'Rp125.000 / bulan atau Rp1.250.000 / tahun');
                $view->with('sharedPlanSeats', 99);
            }
        });
    }
}
