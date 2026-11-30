<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\PlatformSettingPolicy;
use App\Policies\UserPolicy;
use App\Services\SignInActivityRecorder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(
            Failed::class,
            static fn (Failed $event) => app(SignInActivityRecorder::class)->failed($event),
        );
        Event::listen(
            Lockout::class,
            static fn (Lockout $event) => app(SignInActivityRecorder::class)->rateLimited($event),
        );

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(PlatformSetting::class, PlatformSettingPolicy::class);

        Mail::extend('brevo', function (array $config) {
            $factory = new BrevoTransportFactory(null, HttpClient::create());
            $dsn = $config['dsn'] ?? null;

            if (is_string($dsn) && trim($dsn) !== '') {
                return $factory->create(Dsn::fromString($dsn));
            }

            $key = $config['key'] ?? config('services.brevo.key');

            if (! is_string($key) || trim($key) === '') {
                throw new InvalidArgumentException('Brevo mail transport requires BREVO_API_KEY or BREVO_DSN.');
            }

            return $factory->create(new Dsn('brevo+api', 'default', $key));
        });

        RateLimiter::for('quiz-generation', function (Request $request) {
            return Limit::perMinute(3)->by(
                (string) ($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });

        if (config('app.env') === 'production' || app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
