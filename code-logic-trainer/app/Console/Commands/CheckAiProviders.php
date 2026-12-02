<?php

namespace App\Console\Commands;

use App\Services\PlatformSettingsService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class CheckAiProviders extends Command
{
    protected $signature = 'ai:check';

    protected $description = 'Check AI provider configuration and endpoint reachability without displaying credentials.';

    public function handle(PlatformSettingsService $settings): int
    {
        $featureEnabled = $settings->get('feature_cassie_enabled');
        $hasConfiguredProvider = false;
        $hasUnreachableProvider = false;

        foreach (['groq', 'gemini'] as $provider) {
            $prefix = 'services.'.$provider.'.';
            $key = config($prefix.'api_key');
            $model = config($prefix.'model');
            $apiUrl = (string) config($prefix.'api_url', '');

            if (! filled($key) || ! filled($model) || trim($apiUrl) === '') {
                $this->line(strtoupper($provider).': not configured (key, model, or API URL missing)');

                continue;
            }

            $hasConfiguredProvider = true;
            if (! $featureEnabled || $settings->get('ai_'.$provider.'_enabled') === false) {
                $this->line(strtoupper($provider).': configured, disabled by platform settings');

                continue;
            }

            try {
                $response = $provider === 'groq'
                    ? Http::connectTimeout(3)
                        ->timeout(5)
                        ->withToken((string) $key)
                        ->get($this->groqModelsUrl($apiUrl))
                    : Http::connectTimeout(3)
                        ->timeout(5)
                        ->get(rtrim($apiUrl, '/'), ['key' => $key]);
            } catch (ConnectionException) {
                $this->error(strtoupper($provider).': configured, endpoint unreachable');
                $hasUnreachableProvider = true;

                continue;
            }

            if ($response->successful()) {
                $this->info(strtoupper($provider).': configured and reachable');
            } else {
                $this->error(strtoupper($provider).': configured, endpoint returned HTTP '.$response->status());
                $hasUnreachableProvider = true;
            }
        }

        if (! $featureEnabled) {
            $this->comment('The quiz-generation feature is disabled by platform settings.');
        }

        return $hasConfiguredProvider && ! $hasUnreachableProvider ? self::SUCCESS : self::FAILURE;
    }

    private function groqModelsUrl(string $completionUrl): string
    {
        $modelsUrl = preg_replace('#/chat/completions/?$#', '/models', rtrim($completionUrl, '/'));

        return is_string($modelsUrl) && $modelsUrl !== ''
            ? $modelsUrl
            : rtrim($completionUrl, '/').'/models';
    }
}
