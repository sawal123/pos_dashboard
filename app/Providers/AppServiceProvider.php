<?php

namespace App\Providers;

use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\Auth\GoogleOidcVerifier;
use App\Services\Subscription\Midtrans\MidtransGateway;
use App\Services\Subscription\Midtrans\OfficialMidtransGateway;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
        $this->app->bind(MidtransGateway::class, OfficialMidtransGateway::class);
        $this->app->singleton(GoogleIdTokenVerifier::class, GoogleOidcVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configurePasswordResetUrl();
    }

    private function configurePasswordResetUrl(): void
    {
        $normalizeBaseUrl = static function (string $rawUrl): string {
            $trimmed = trim($rawUrl);
            // Guard against common .env paste typos such as `http:https://domain.tld`
            $cleaned = (string) preg_replace('/^(?:https?:\/\/|https?:)+(https?:\/\/)/i', '$1', $trimmed);
            if ($cleaned !== '' && ! preg_match('/^https?:\/\//i', $cleaned)) {
                $cleaned = 'https://'.ltrim($cleaned, '/');
            }

            return rtrim($cleaned, '/');
        };

        $buildResetUrl = static function (mixed $notifiable, string $token) use ($normalizeBaseUrl): string {
            $path = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false);

            $baseUrl = $normalizeBaseUrl((string) (config('auth.password_reset_url') ?: config('app.url')));

            return $baseUrl.$path;
        };

        ResetPassword::createUrlUsing($buildResetUrl);

        ResetPassword::toMailUsing(static function (mixed $notifiable, string $token) use ($buildResetUrl) {
            $url = $buildResetUrl($notifiable, $token);
            $expire = (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 30);

            return (new MailMessage)
                ->subject('Reset Kata Sandi Akun - NexaPOS')
                ->view('emails.auth.reset-password', [
                    'url' => $url,
                    'user' => $notifiable,
                    'count' => $expire,
                ]);
        });
    }

    /**
     * Throttle member invitation and membership mutations, keyed per actor
     * (or per IP for unauthenticated acceptance attempts).
     */
    protected function configureRateLimiting(): void
    {
        $byActor = static function (Request $request): string {
            $user = $request->user();

            return $user !== null
                ? 'user:'.$user->getAuthIdentifier()
                : 'ip:'.$request->ip();
        };

        foreach ([
            'subscription-checkout',
            'member-invitations',
            'member-invitation-resend',
            'member-invitation-revoke',
            'member-removal',
            'member-role-update',
            'member-invitation-accept',
        ] as $limiter) {
            RateLimiter::for(
                $limiter,
                static fn (Request $request) => Limit::perMinute(10)->by($byActor($request)),
            );
        }

        RateLimiter::for(
            'platform-admin-mutations',
            static fn (Request $request) => Limit::perMinute(30)->by($byActor($request)),
        );

        RateLimiter::for(
            'stock-write',
            static fn (Request $request) => Limit::perMinute(30)->by($byActor($request)),
        );

        RateLimiter::for(
            'pos-checkout',
            static fn (Request $request) => Limit::perMinute(60)->by($byActor($request)),
        );

        RateLimiter::for(
            'pos-shift',
            static fn (Request $request) => Limit::perMinute(15)->by($byActor($request)),
        );

        RateLimiter::for(
            'guide-chat',
            static fn (Request $request) => Limit::perMinute(20)->by($byActor($request)),
        );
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
