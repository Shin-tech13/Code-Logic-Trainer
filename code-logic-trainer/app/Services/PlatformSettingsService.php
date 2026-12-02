<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PlatformSettingsService
{
    private const CACHE_PREFIX = 'platform-setting:v3:';

    private const BOOLEAN_SETTINGS = [
        'registration_open',
        'feature_cassie_enabled',
        'ai_gemini_enabled',
        'ai_groq_enabled',
    ];

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return [
            'registration_open' => true,
            'student_email_domains' => [],
            'professor_email_domains' => [],
            'feature_cassie_enabled' => config('ai.features.cassie_enabled', true),
            'ai_gemini_enabled' => config('ai.features.gemini_enabled', true),
            'ai_groq_enabled' => config('ai.features.groq_enabled', true),
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $defaults = $this->defaults();
        $default ??= $defaults[$key] ?? null;

        if (! Schema::hasTable('platform_settings')) {
            return $this->normalizeBooleanSetting($key, $default, $default);
        }

        try {
            $value = Cache::remember(self::CACHE_PREFIX.$key, now()->addMinutes(5), function () use ($key, $default) {
                $setting = PlatformSetting::query()->where('key', $key)->first();

                return $this->normalizeBooleanSetting(
                    $key,
                    $setting?->value ?? $default,
                    $default,
                );
            });

            return $this->normalizeBooleanSetting($key, $value, $default);
        } catch (Throwable $exception) {
            Log::warning('Platform settings cache unavailable; using the database value.', [
                'setting_key' => $key,
                'exception_class' => $exception::class,
            ]);

            $setting = PlatformSetting::query()->where('key', $key)->first();

            return $this->normalizeBooleanSetting(
                $key,
                $setting?->value ?? $default,
                $default,
            );
        }
    }

    private function normalizeBooleanSetting(string $key, mixed $value, mixed $default): mixed
    {
        if (! in_array($key, self::BOOLEAN_SETTINGS, true)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value !== 0.0;
        }

        if (is_string($value) && trim($value) !== '') {
            $normalized = filter_var(
                trim($value),
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            );

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return (bool) $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $settings = $this->defaults();

        foreach (array_keys($settings) as $key) {
            $settings[$key] = $this->get($key, $settings[$key]);
        }

        return $settings;
    }

    public function emailDomainAllowed(string $kind, string $email): bool
    {
        $setting = $kind.'_email_domains';
        $domains = $this->get($setting, []);

        if (! is_array($domains) || $domains === []) {
            return true;
        }

        $separator = strrpos($email, '@');
        if ($separator === false) {
            return false;
        }

        return in_array(strtolower(substr($email, $separator + 1)), $domains, true);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, array{before: mixed, after: mixed}>
     */
    public function update(array $values, int $actorId): array
    {
        $defaults = $this->defaults();
        foreach (array_keys($values) as $key) {
            if (! array_key_exists($key, $defaults)) {
                throw new \InvalidArgumentException("Unknown platform setting [{$key}].");
            }
        }

        $changes = DB::transaction(function () use ($values, $actorId): array {
            $changes = [];

            foreach ($values as $key => $value) {
                $setting = PlatformSetting::query()
                    ->where('key', $key)
                    ->lockForUpdate()
                    ->first();

                $before = $setting?->value ?? $this->defaults()[$key];
                $setting ??= new PlatformSetting(['key' => $key]);
                $setting->forceFill([
                    'value' => $value,
                    'updated_by' => $actorId,
                ])->save();

                $changes[$key] = [
                    'before' => $before,
                    'after' => $value,
                ];
            }

            return $changes;
        });

        foreach (array_keys($values) as $key) {
            try {
                Cache::forget(self::CACHE_PREFIX.$key);
            } catch (Throwable $exception) {
                Log::warning('Platform setting cache could not be invalidated; the five-minute cache expiry will apply.', [
                    'setting_key' => $key,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $changes;
    }
}
