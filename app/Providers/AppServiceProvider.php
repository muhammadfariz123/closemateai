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

        // UI-04: Never expose legacy brand name in browser titles or email headers even if stale env exists
        if (empty(config('app.name')) || preg_match('/closemate/i', (string) config('app.name'))) {
            config(['app.name' => 'PENAPICT App']);
        }
        if (empty(config('mail.from.name')) || preg_match('/closemate/i', (string) config('mail.from.name'))) {
            config(['mail.from.name' => 'PENAPICT App']);
        }

        \Illuminate\Support\Facades\DB::prohibitDestructiveCommands($this->app->isProduction());

        // SEC-04: Register server-side Laravel Authorization Policies for all tenant resources
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Booking::class, \App\Policies\BookingPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\HrisPayroll::class, \App\Policies\HrisPayrollPolicy::class);
        foreach ([
            \App\Models\Quotation::class,
            \App\Models\Invoice::class,
            \App\Models\StockItem::class,
            \App\Models\StockOpname::class,
            \App\Models\StockTransaction::class,
            \App\Models\HrisEmployee::class,
            \App\Models\HrisLeave::class,
            \App\Models\HrisOvertime::class,
            \App\Models\HrisAnnouncement::class,
            \App\Models\Chat::class,
            \App\Models\FinancialExpense::class,
            \App\Models\ClientReview::class,
            \App\Models\OfficeWorkEvaluation::class,
            \App\Models\Faq::class,
            \App\Models\TeamMember::class,
            \App\Models\StudioPackage::class,
            \App\Models\StudioAddon::class,
            \App\Models\InvoicePackage::class,
            \App\Models\Payment::class,
            \App\Models\CrewFeeTariff::class,
            \App\Models\BookingCrewAssignment::class,
            \App\Models\PrintPriceConfig::class,
            \App\Models\MonthlySettlement::class,
        ] as $tenantModel) {
            \Illuminate\Support\Facades\Gate::policy($tenantModel, \App\Policies\TenantOwnedPolicy::class);
        }

        // RT-22: Login rate limit uses combined normalized email + true client IP
        \Illuminate\Support\Facades\RateLimiter::for('login', function (\Illuminate\Http\Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $ip = \App\Services\StudioHelper::getRealClientIp($request);
            return \Illuminate\Cache\RateLimiting\Limit::perMinutes(15, 6)
                ->by(sha1(($email !== '' ? $email : 'anon') . '|' . $ip));
        });

        // BUG-37: Public booking & review rate limit (5 per 10 minutes per real client IP)
        \Illuminate\Support\Facades\RateLimiter::for('public-form', function (\Illuminate\Http\Request $request) {
            $ip = \App\Services\StudioHelper::getRealClientIp($request);
            return \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 5)
                ->by('pub:' . sha1($ip))
                ->response(function (\Illuminate\Http\Request $req, array $headers) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Terlalu banyak percobaan pengiriman formulir. Maksimal 5 kiriman per 10 menit. Silakan tunggu beberapa menit lalu coba lagi.',
                        'error' => 'Terlalu banyak percobaan pengiriman formulir.',
                    ], 429, $headers);
                });
        });

        if (str_starts_with((string) config('app.url'), 'https://') || app()->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // BUG-22 & UI-04: Share consistent workspace owner & business display metadata across authenticated views
        \Illuminate\Support\Facades\View::composer('*', function ($view) {
            $appBase = config('app.name', 'PENAPICT App');
            if (\Illuminate\Support\Facades\Auth::check()) {
                $authUser = \Illuminate\Support\Facades\Auth::user();
                $effectiveOwner = method_exists($authUser, 'getEffectiveOwner') ? $authUser->getEffectiveOwner() : $authUser;
                $bizName = trim((string) ($effectiveOwner?->business_name ?: 'PENAPICT'));
                $appTitle = str_ends_with(strtolower($bizName), ' app') ? $bizName : ($bizName . ' App');
                $view->with('sharedOwner', $effectiveOwner);
                $view->with('sharedBusinessName', $bizName);
                $view->with('sharedAppTitle', $appTitle);
                $view->with('sharedPlanName', 'Pro Studio');
                $view->with('sharedPlanPrice', 'Rp125.000 / bulan atau Rp1.250.000 / tahun');
                $view->with('sharedPlanSeats', 99);
            } else {
                $view->with('sharedBusinessName', 'PENAPICT');
                $view->with('sharedAppTitle', $appBase);
                $view->with('sharedPlanName', 'Pro Studio');
                $view->with('sharedPlanPrice', 'Rp125.000 / bulan atau Rp1.250.000 / tahun');
                $view->with('sharedPlanSeats', 99);
            }
        });
    }
}
