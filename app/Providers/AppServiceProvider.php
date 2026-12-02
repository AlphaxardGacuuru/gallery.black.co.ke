<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configurePulse();
        $this->configureMailRateLimit();
    }

    /**
     * Queued emails share one limit (see ThrottlesMail), so a blast to
     * every user is spread out instead of tripping Gmail's rate limit.
     */
    protected function configureMailRateLimit(): void
    {
        RateLimiter::for('mail', fn () => Limit::perMinute(config('mail.rate_limit_per_minute')));
    }

    /**
     * The Pulse dashboard (/pulse) is for the same people as Horizon, so
     * there's one admin list to maintain (see HorizonServiceProvider).
     * The AI usage page is for the same people as Telescope.
     */
    protected function configurePulse(): void
    {
        Gate::define('viewPulse', fn (?User $user = null): bool => Gate::forUser($user)->allows('viewHorizon'));
        Gate::define('viewAiUsage', fn (?User $user = null): bool => Gate::forUser($user)
            ->allows('viewTelescope'));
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
