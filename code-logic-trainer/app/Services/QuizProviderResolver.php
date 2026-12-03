<?php

namespace App\Services;

use App\Contracts\QuizProvider;
use App\Exceptions\InvalidQuizOutputException;
use App\Exceptions\QuizProviderConfigurationException;
use App\Exceptions\QuizProviderException;
use App\Services\QuizProviders\GeminiQuizProvider;
use App\Services\QuizProviders\GroqQuizProvider;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class QuizProviderResolver
{
    /** @var array<string, QuizProvider> */
    private array $providers;

    public function __construct(
        GroqQuizProvider $groq,
        GeminiQuizProvider $gemini,
        private readonly PlatformSettingsService $settings,
        private readonly AiProviderHealthReporter $providerHealth,
    ) {
        $this->providers = [
            'groq' => $groq,
            'gemini' => $gemini,
        ];
    }

    public function assertFeatureEnabled(): void
    {
        if ($this->settings->get('feature_cassie_enabled') === false) {
            throw new QuizProviderConfigurationException(
                $this->firstConfiguredProviderName() ?? 'none',
                'feature_disabled',
                'feature_cassie_enabled',
            );
        }
    }

    /**
     * @param  array{prompt: string, format: string, count: int, difficulty?: string, exact_count?: bool, prefer_gemini?: bool, cache_for_user?: bool}  $params
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function generateQuiz(array $params, ?Closure $topUpPromptBuilder = null): array
    {
        $this->assertFeatureEnabled();

        [$providers, $unavailable] = $this->availableProviders($params['prefer_gemini'] ?? false);
        if ($providers === []) {
            $primary = $this->firstConfiguredProviderName() ?? 'none';
            $reasonCode = $unavailable['reason_code'] ?? 'no_provider_available';
            $settingName = $unavailable['setting_name'] ?? null;

            throw new QuizProviderConfigurationException($primary, $reasonCode, $settingName);
        }

        $cacheKey = $this->cacheKey($params, $providers);
        if ($cacheKey !== null) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && array_is_list($cached) && $cached !== []) {
                    return $cached;
                }
            } catch (Throwable $exception) {
                Log::warning('AI quiz result cache read failed; continuing with provider generation.', [
                    'exception_class' => $exception::class,
                ]);
            }
        }

        $initialFailure = null;
        try {
            $questions = $this->generateWithFallback($params, $providers);
        } catch (InvalidQuizOutputException $exception) {
            if ($topUpPromptBuilder === null) {
                throw $exception;
            }

            $initialFailure = $exception;
            $questions = [];
        }

        if ($topUpPromptBuilder !== null && count($questions) < $params['count']) {
            $missingCount = $params['count'] - count($questions);
            $topUpParams = array_merge(
                $params,
                $topUpPromptBuilder($missingCount, $questions),
                ['count' => $missingCount, 'exact_count' => false, 'cache_for_user' => false],
            );

            try {
                $topUpQuestions = $this->generateWithFallback($topUpParams, $providers);
                $questions = $this->mergeUniqueQuestions($questions, $topUpQuestions);
            } catch (InvalidQuizOutputException|QuizProviderException|QuizProviderConfigurationException $exception) {
                if ($questions === []) {
                    throw $exception;
                }

                Log::channel('stderr')->warning('AI fill-in-the-blank top-up failed; returning the valid partial quiz.', [
                    'provider' => $exception->providerName,
                    'reason_code' => $exception instanceof InvalidQuizOutputException
                        ? $exception->reasonCode
                        : ($exception instanceof QuizProviderException ? $exception->providerErrorCode : $exception->reasonCode),
                    'valid_question_count' => count($questions),
                    'requested_question_count' => $params['count'],
                ]);
            }
        }

        if ($topUpPromptBuilder !== null && $questions === []) {
            throw $initialFailure ?? new InvalidQuizOutputException($providers[0]->name(), 'no_valid_questions');
        }

        if ($cacheKey !== null) {
            try {
                Cache::put(
                    $cacheKey,
                    $questions,
                    now()->addSeconds((int) config('ai.topic_cache_seconds', 90)),
                );
            } catch (Throwable $exception) {
                Log::warning('AI quiz result cache write failed after successful generation.', [
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $questions;
    }

    /**
     * @param  array{prompt: string, format: string, count: int, difficulty?: string, exact_count?: bool, prefer_gemini?: bool, cache_for_user?: bool}  $params
     * @param  array<int, QuizProvider>  $providers
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    private function generateWithFallback(array $params, array $providers): array
    {
        $lastFailure = null;

        foreach ($providers as $providerIndex => $provider) {
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $questions = $provider->generateQuiz($params);
                    if (($params['exact_count'] ?? false) && count($questions) !== $params['count']) {
                        throw new InvalidQuizOutputException($provider->name(), 'wrong_question_count');
                    }

                    return $questions;
                } catch (InvalidQuizOutputException $exception) {
                    $lastFailure = $exception;
                    if ($attempt < 2) {
                        Log::warning('AI provider returned malformed quiz data; retrying once.', [
                            'provider' => $provider->name(),
                            'reason_code' => $exception->reasonCode,
                        ]);

                        continue;
                    }

                    $this->providerHealth->recordFailure($provider->name(), $exception->reasonCode);
                } catch (QuizProviderException $exception) {
                    $lastFailure = $exception;
                    if (! $exception->transient) {
                        throw $exception;
                    }
                }

                break;
            }

            if (isset($providers[$providerIndex + 1])) {
                Log::channel('stderr')->warning('AI provider failed; trying the configured fallback provider.', [
                    'provider' => $provider->name(),
                    'fallback_provider' => $providers[$providerIndex + 1]->name(),
                    'failure_class' => $lastFailure::class,
                    'reason_code' => $lastFailure instanceof InvalidQuizOutputException
                        ? $lastFailure->reasonCode
                        : $lastFailure->providerErrorCode,
                ]);
            }
        }

        if ($lastFailure instanceof Throwable) {
            throw $lastFailure;
        }

        throw new QuizProviderConfigurationException('none', 'no_provider_available');
    }

    /**
     * @return array{0: array<int, QuizProvider>, 1: array{reason_code: string, setting_name: string|null}}
     */
    private function availableProviders(bool $preferGemini): array
    {
        $order = $this->providerOrder($preferGemini);
        $available = [];
        $disabledSettings = [];
        $missingSettings = [];

        foreach ($order as $name) {
            $settingName = 'ai_'.$name.'_enabled';
            if ($this->settings->get($settingName) === false) {
                $disabledSettings[] = $settingName;

                continue;
            }

            $provider = $this->providers[$name];
            foreach ([
                'api_key' => strtoupper($name).'_API_KEY',
                'model' => strtoupper($name).'_MODEL',
                'api_url' => strtoupper($name).'_API_URL',
            ] as $configKey => $settingName) {
                if (! filled(config('services.'.$name.'.'.$configKey))) {
                    $missingSettings[] = $settingName;
                }
            }
            if (! $provider->isConfigured()) {
                continue;
            }

            $available[] = $provider;
        }

        if ($available !== []) {
            return [$available, ['reason_code' => '', 'setting_name' => null]];
        }

        if ($order === []) {
            return [[], ['reason_code' => 'invalid_provider_order', 'setting_name' => 'AI_PRIMARY_PROVIDER']];
        }

        if ($disabledSettings !== []) {
            return [[], [
                'reason_code' => 'providers_disabled_or_unconfigured',
                'setting_name' => implode(',', array_values(array_unique(array_merge($disabledSettings, $missingSettings)))),
            ]];
        }

        $missingSettings = array_values(array_unique($missingSettings));
        $onlyKeysAreMissing = $missingSettings !== []
            && count(array_filter($missingSettings, static fn (string $setting) => ! str_ends_with($setting, '_API_KEY'))) === 0;

        return [[], [
            'reason_code' => $onlyKeysAreMissing ? 'provider_key_missing' : 'provider_configuration_missing',
            'setting_name' => implode(',', $missingSettings),
        ]];
    }

    /** @return array<int, string> */
    private function providerOrder(bool $preferGemini): array
    {
        $primary = strtolower(trim((string) config('ai.primary_provider', 'groq')));
        $fallback = strtolower(trim((string) config('ai.fallback_provider', 'gemini')));
        $order = array_values(array_filter(
            [$primary, $fallback],
            fn (string $name) => isset($this->providers[$name]),
        ));

        if ($preferGemini) {
            array_unshift($order, 'gemini');
        }

        return array_values(array_unique($order));
    }

    private function firstConfiguredProviderName(): ?string
    {
        return $this->providerOrder(false)[0] ?? null;
    }

    /**
     * @param  array{prompt: string, format: string, count: int, exact_count?: bool, prefer_gemini?: bool, cache_for_user?: bool}  $params
     * @param  array<int, QuizProvider>  $providers
     */
    private function cacheKey(array $params, array $providers): ?string
    {
        $userId = Auth::id();
        $ttl = (int) config('ai.topic_cache_seconds', 90);
        if (! ($params['cache_for_user'] ?? false) || $userId === null || $ttl < 1) {
            return null;
        }

        $identity = [
            'version' => 2,
            'user_id' => $userId,
            'prompt' => $params['prompt'],
            'format' => $params['format'],
            'count' => $params['count'],
            'difficulty' => $params['difficulty'] ?? 'intermediate',
            'providers' => array_map(static fn (QuizProvider $provider) => $provider->name(), $providers),
            'groq_model' => config('services.groq.model'),
            'gemini_model' => config('services.gemini.model'),
        ];

        return 'ai-quiz-result:v2:'.hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @param  array<int, array<string, mixed>>  $additionalQuestions
     * @return array<int, array<string, mixed>>
     */
    private function mergeUniqueQuestions(array $questions, array $additionalQuestions): array
    {
        $seen = [];
        foreach ($questions as $question) {
            $identity = mb_strtolower(
                preg_replace('/\s+/u', ' ', trim((string) $question['question_text'])) ?? trim((string) $question['question_text']),
                'UTF-8',
            );
            $seen[$identity] = true;
        }

        foreach ($additionalQuestions as $question) {
            $identity = mb_strtolower(
                preg_replace('/\s+/u', ' ', trim((string) $question['question_text'])) ?? trim((string) $question['question_text']),
                'UTF-8',
            );
            if (isset($seen[$identity])) {
                continue;
            }

            $questions[] = $question;
            $seen[$identity] = true;
        }

        return $questions;
    }
}
