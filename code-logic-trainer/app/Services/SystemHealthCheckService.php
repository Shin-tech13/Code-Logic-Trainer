<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemHealthCheckService
{
    public function __construct(private readonly AiProviderHealthReporter $providerHealth) {}

    /** @return array<string, array{status: string, detail: string}> */
    public function inspect(): array
    {
        $database = $this->database();

        return [
            'database' => $database,
            'cache' => $this->cache(),
            'queue' => $this->queue(),
            'mailer' => $this->mailer(),
            'gemini' => $database['status'] === 'ready'
                ? $this->aiProvider('gemini')
                : ['status' => 'unavailable', 'detail' => 'Platform settings cannot be read while the database is unavailable'],
            'groq' => $database['status'] === 'ready'
                ? $this->aiProvider('groq')
                : ['status' => 'unavailable', 'detail' => 'Platform settings cannot be read while the database is unavailable'],
        ];
    }

    /** @return array{status: string, detail: string} */
    private function database(): array
    {
        try {
            DB::select('SELECT 1');

            return ['status' => 'ready', 'detail' => 'Connection available'];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'detail' => 'Connection check failed'];
        }
    }

    /** @return array{status: string, detail: string} */
    private function cache(): array
    {
        try {
            $key = 'system-health-check:'.bin2hex(random_bytes(8));
            Cache::put($key, 'ok', now()->addMinute());
            $available = Cache::get($key) === 'ok';
            Cache::forget($key);

            return [
                'status' => $available ? 'ready' : 'unavailable',
                'detail' => $available ? 'Read/write check passed' : 'Read/write check failed',
            ];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'detail' => 'Read/write check failed'];
        }
    }

    /** @return array{status: string, detail: string} */
    private function queue(): array
    {
        $driver = (string) config('queue.default', '');
        $supported = ['sync', 'database', 'redis', 'sqs', 'beanstalkd'];

        if (! in_array($driver, $supported, true)) {
            return ['status' => 'missing', 'detail' => 'No supported queue driver configured'];
        }

        if ($driver === 'database') {
            try {
                if (! Schema::hasTable('jobs')) {
                    return ['status' => 'unavailable', 'detail' => 'Database jobs table is missing'];
                }
            } catch (Throwable) {
                return ['status' => 'unavailable', 'detail' => 'Database queue check failed'];
            }
        }

        return ['status' => 'configured', 'detail' => 'Driver: '.$driver];
    }

    /** @return array{status: string, detail: string} */
    private function mailer(): array
    {
        $driver = (string) config('mail.default', '');
        $config = config("mail.mailers.{$driver}", []);
        $ready = match ($driver) {
            'brevo' => filled($config['key'] ?? config('services.brevo.key'))
                || filled($config['dsn'] ?? null),
            'smtp' => filled($config['host'] ?? null)
                && filled($config['username'] ?? null)
                && filled($config['password'] ?? null),
            'ses' => filled(config('services.ses.key'))
                && filled(config('services.ses.secret')),
            'log', 'array' => true,
            default => false,
        };

        return [
            'status' => $ready ? 'configured' : 'missing',
            'detail' => $ready ? 'Mailer: '.$driver : 'Mailer credentials or transport are incomplete',
        ];
    }

    /** @return array{status: string, detail: string} */
    private function aiProvider(string $provider): array
    {
        $settings = app(PlatformSettingsService::class);
        $enabled = $settings->get('feature_cassie_enabled', true)
            && $settings->get('ai_'.$provider.'_enabled', true);
        $configured = filled(config('services.'.$provider.'.api_key'));
        try {
            $failure = $this->providerHealth->recentFailure($provider);
        } catch (Throwable) {
            return ['status' => 'unavailable', 'detail' => 'Recent failure status could not be checked'];
        }

        if (! $enabled) {
            return ['status' => 'disabled', 'detail' => 'Provider disabled by platform setting'];
        }

        if (! $configured) {
            return ['status' => 'missing', 'detail' => 'API key is not configured'];
        }

        if ($failure !== null) {
            return [
                'status' => 'recent_failure',
                'detail' => 'Recent failure at '.$failure['failed_at'].' ('.$failure['reason'].')',
            ];
        }

        return ['status' => 'configured', 'detail' => 'API key configured; no recent failure recorded'];
    }
}
