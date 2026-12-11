<?php

namespace App\Providers;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One shared context per process; ResolveTenantAndBranch/IdentifyTenant clear it at the end of every request.
        $this->app->singleton(TenantContext::class);
    }

    public function boot(): void
    {
        // Forgot-password limits, counted on their own (not shared with sign-in): per IP and per email.
        \Illuminate\Support\Facades\RateLimiter::for('password-reset', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 5)->by('pwreset-ip|' . $r->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 3)->by('pwreset-email|' . strtolower((string) $r->input('email'))),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('password-reset-use', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 10)->by('pwreset-use|' . $r->ip()));
    }
}
