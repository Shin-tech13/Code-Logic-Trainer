<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

class AiProviderHealthReporter
{
    private const FAILURE_TTL_MINUTES = 1440;

    public function recordFailure(string $provider, string $reason): void
    {
        try {
            Cache::put($this->key($provider), [
                'failed_at' => now()->toIso8601String(),
                'reason' => preg_match('/^[a-z0-9._-]{1,60}$/i', $reason) === 1 ? $reason : 'provider_error',
            ], now()->addMinutes(self::FAILURE_TTL_MINUTES));
        } catch (Throwable) {
            // Health telemetry must not replace the original provider failure.
        }
    }

    public function recordSuccess(string $provider): void
    {
        try {
            Cache::forget($this->key($provider));
        } catch (Throwable) {
            // Health telemetry is best-effort.
        }
    }

    /** @return array{failed_at: string, reason: string}|null */
    public function recentFailure(string $provider): ?array
    {
        $failure = Cache::get($this->key($provider));

        return is_array($failure)
            && is_string($failure['failed_at'] ?? null)
            && is_string($failure['reason'] ?? null)
                ? $failure
                : null;
    }

    private function key(string $provider): string
    {
        return 'ai-provider-health:'.strtolower($provider);
    }
}
