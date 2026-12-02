<?php

use App\Exceptions\QuizProviderConfigurationException;
use App\Models\PlatformSetting;
use App\Services\QuizGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config([
        'ai.primary_provider' => 'groq',
        'ai.fallback_provider' => 'gemini',
        'services.groq.api_key' => 'groq-test-key',
        'services.groq.model' => 'groq-test-model',
        'services.groq.api_url' => 'https://api.groq.com/openai/v1/chat/completions',
        'services.gemini.api_key' => 'gemini-test-key',
        'services.gemini.model' => 'gemini-test-model',
        'services.gemini.api_url' => 'https://gemini.test/v1beta/models',
    ]);
});

function resolverTestQuestions(int $count): array
{
    $questions = [];
    for ($index = 1; $index <= $count; $index++) {
        $questions[] = [
            'question_text' => "Question {$index}",
            'options' => ['A. First', 'B. Second', 'C. Third', 'D. Fourth'],
            'correct_answer' => 'A. First',
            'explanation' => 'First is correct.',
            'needs_review' => false,
        ];
    }

    return $questions;
}

function groqResolverResponse(array $questions): array
{
    return [
        'choices' => [[
            'finish_reason' => 'stop',
            'message' => ['content' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR)],
        ]],
    ];
}

function geminiResolverResponse(array $questions): array
{
    return [
        'candidates' => [[
            'content' => [
                'parts' => [[
                    'text' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR),
                ]],
            ],
            'finishReason' => 'STOP',
        ]],
    ];
}

test('topic quiz generation uses the configured primary provider and returns validated questions', function () {
    Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => Http::response(
            groqResolverResponse(resolverTestQuestions(5)),
        ),
    ]);

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toHaveCount(5);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.groq.com/openai/v1/chat/completions');
});

test('missing provider keys raise a configuration exception without making an HTTP request', function () {
    config([
        'services.groq.api_key' => null,
        'services.gemini.api_key' => null,
    ]);
    Http::fake();

    try {
        app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5);
        $this->fail('Expected missing provider configuration to be reported.');
    } catch (QuizProviderConfigurationException $exception) {
        expect($exception->reasonCode)->toBe('provider_key_missing')
            ->and($exception->settingName)->toBe('GROQ_API_KEY,GEMINI_API_KEY');
    }

    Http::assertNothingSent();
});

test('missing provider model reports the exact setting name', function () {
    config([
        'services.groq.model' => null,
        'services.gemini.api_key' => null,
    ]);
    Http::fake();

    try {
        app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5);
        $this->fail('Expected missing model configuration to be reported.');
    } catch (QuizProviderConfigurationException $exception) {
        expect($exception->reasonCode)->toBe('provider_configuration_missing')
            ->and($exception->settingName)->toBe('GROQ_MODEL,GEMINI_API_KEY');
    }

    Http::assertNothingSent();
});

test('a Groq 429 retries then falls back to Gemini', function () {
    Http::fake(function ($request) {
        if (str_starts_with($request->url(), 'https://api.groq.com/')) {
            return Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '0']);
        }

        return Http::response(geminiResolverResponse(resolverTestQuestions(5)));
    });

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toHaveCount(5);

    $requests = Http::recorded()->pluck(0);
    expect($requests)->toHaveCount(3)
        ->and($requests[0]->url())->toContain('api.groq.com')
        ->and($requests[1]->url())->toContain('api.groq.com')
        ->and($requests[2]->url())->toContain('gemini.test');
});

test('malformed provider output is retried once before accepting a valid response', function () {
    Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => 'not JSON']]]])
            ->push(groqResolverResponse(resolverTestQuestions(5))),
    ]);

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toHaveCount(5);

    expect(Http::recorded())->toHaveCount(2);
});

test('malformed output falls back after the primary provider retry fails', function () {
    Http::fake(function ($request) {
        if (str_starts_with($request->url(), 'https://api.groq.com/')) {
            return Http::response(['choices' => [['message' => ['content' => 'not JSON']]]]);
        }

        return Http::response(geminiResolverResponse(resolverTestQuestions(5)));
    });

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toHaveCount(5);

    $requests = Http::recorded()->pluck(0);
    expect($requests)->toHaveCount(3)
        ->and($requests[2]->url())->toContain('gemini.test');
});

test('a disabled feature flag blocks generation before any provider request', function () {
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => false,
    ]);
    Http::fake();

    expect(fn () => app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toThrow(QuizProviderConfigurationException::class);

    Http::assertNothingSent();
});
