<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Minimum length 12 everywhere (system architecture §6.3). The breached-password check calls
        // an external service, so it runs in production only.
        // At least 12 characters; in production also not found in known data breaches. No
        // composition rules (mixed case, symbols): they don't add real strength (NIST SP 800-63B).
        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(12),
        );

        // The business-user session cookie name, before the platform routes switch to their own.
        config(['session.tenant_cookie' => config('session.cookie')]);
    }
}
