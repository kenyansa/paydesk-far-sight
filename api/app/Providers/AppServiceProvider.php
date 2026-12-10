<?php

namespace App\Providers;

use App\Models\Merchant;
use App\Models\Payment;
use App\Modules\Auth\Services\OtpService;
use App\Modules\Merchants\Policies\MerchantPolicy;
use App\Modules\Payments\Mpesa\DarajaMpesaClient;
use App\Modules\Payments\Mpesa\FakeMpesaClient;
use App\Modules\Payments\Mpesa\MpesaClient;
use App\Modules\Payments\Policies\PaymentPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Real Daraja, or the offline fake (tests, demos). Singleton so tests can script the fake.
        $this->app->singleton(MpesaClient::class, fn () => config('services.mpesa.fake')
            ? new FakeMpesaClient
            : new DarajaMpesaClient);

        // One instance per request: AuthController reads a demo account's code
        // from the same OtpService that issued it (see OtpService::demoCode).
        $this->app->scoped(OtpService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // MAIL_MAILER=brevo sends through Brevo's HTTPS API instead of SMTP.
        Mail::extend('brevo', fn () => (new BrevoTransportFactory)->create(
            new Dsn('brevo+api', 'default', (string) config('services.brevo.key')),
        ));

        $proxies = (string) config('paydesk.trusted_proxies');
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Policies live in their modules, outside Laravel's auto-discovery path.
        Gate::policy(Merchant::class, MerchantPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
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

        // 30/min per merchant (merchant routes) or per payer (POST /pay).
        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(30)
            ->by($request->user()?->merchant?->id ? 'merchant:'.$request->user()->merchant->id : 'user:'.$request->user()?->id));

        // CSV exports stream whole tables: a few per minute per user is plenty.
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(10)
            ->by((string) $request->user()?->id ?: $request->ip()));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
