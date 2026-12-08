<?php

namespace App\Providers;

use App\Models\Merchant;
use App\Modules\Merchants\Policies\MerchantPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureRateLimiting();

        // Policies live in their modules, outside Laravel's auto-discovery path.
        Gate::policy(Merchant::class, MerchantPolicy::class);
    }

    /**
     * Named limiters used by `throttle:<name>` in routes/api.php. Over the
     * limit, the API answers 429 { code: too_many_requests } with Retry-After.
     *
     * CLAUDE.md: login 5/min, OTP verify 5 per challenge (the challenge's own
     * attempt counter is the hard limit; this throttle stops bursts early).
     */
    private function configureRateLimiting(): void
    {
        // Per email + IP, so one attacker can't lock a victim out from elsewhere.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('otp-verify', fn (Request $request) => [
            Limit::perMinute(5)->by('challenge:'.$request->input('challenge_id')),
            // Guessing across many challenges from one address.
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('otp-resend', fn (Request $request) => [
            Limit::perMinute(3)->by('challenge:'.$request->input('challenge_id')),
            Limit::perMinute(10)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
