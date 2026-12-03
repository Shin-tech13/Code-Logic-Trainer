<?php

use App\Exceptions\GroqProviderException;
use App\Exceptions\QuizProviderConfigurationException;
use App\Models\PlatformSetting;
use App\Models\QuizSession;
use App\Models\User;
use App\Services\GeminiQuizService;
use App\Services\PlatformSettingsService;
use App\Services\QuizGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('missing AI feature settings use and cache their enabled defaults', function () {
    Cache::flush();
    $settings = app(PlatformSettingsService::class);

    expect($settings->get('feature_cassie_enabled', true))->toBeTrue()
        ->and($settings->get('feature_cassie_enabled', null))->toBeTrue()
        ->and($settings->get('ai_groq_enabled', true))->toBeTrue()
        ->and($settings->get('ai_gemini_enabled', true))->toBeTrue()
        ->and(Cache::get('platform-setting:v3:feature_cassie_enabled'))->toBeTrue()
        ->and(Cache::get('platform-setting:v3:ai_groq_enabled'))->toBeTrue()
        ->and(Cache::get('platform-setting:v3:ai_gemini_enabled'))->toBeTrue()
        ->and(PlatformSetting::query()->whereIn('key', [
            'feature_cassie_enabled',
            'ai_groq_enabled',
            'ai_gemini_enabled',
        ])->exists())->toBeFalse();
});

test('stale v2 false cache values do not override enabled database settings', function () {
    Cache::flush();
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => true,
    ]);
    PlatformSetting::query()->create([
        'key' => 'ai_groq_enabled',
        'value' => true,
    ]);
    Cache::put('platform-setting:v2:feature_cassie_enabled', false, now()->addHour());
    Cache::put('platform-setting:v2:ai_groq_enabled', false, now()->addHour());
    $settings = app(PlatformSettingsService::class);

    expect($settings->get('feature_cassie_enabled', true))->toBeTrue()
        ->and($settings->get('ai_groq_enabled', true))->toBeTrue();
});

test('boolean feature settings normalize stored values consistently', function () {
    Cache::flush();
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => 'true',
    ]);
    PlatformSetting::query()->create([
        'key' => 'ai_groq_enabled',
        'value' => '1',
    ]);

    $settings = app(PlatformSettingsService::class);

    expect($settings->get('feature_cassie_enabled', true))->toBeTrue()
        ->and($settings->get('ai_groq_enabled', true))->toBeTrue();
});

test('explicit false and zero feature settings remain disabled', function () {
    Cache::flush();
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => false,
    ]);
    PlatformSetting::query()->create([
        'key' => 'ai_groq_enabled',
        'value' => '0',
    ]);
    PlatformSetting::query()->create([
        'key' => 'ai_gemini_enabled',
        'value' => 'false',
    ]);

    $settings = app(PlatformSettingsService::class);

    expect($settings->get('feature_cassie_enabled', true))->toBeFalse()
        ->and($settings->get('ai_groq_enabled', true))->toBeFalse()
        ->and($settings->get('ai_gemini_enabled', true))->toBeFalse();
});

test('Gemini reports missing API configuration when both feature flags are enabled', function () {
    Cache::flush();
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => true,
    ]);
    PlatformSetting::query()->create([
        'key' => 'ai_gemini_enabled',
        'value' => true,
    ]);
    config(['services.gemini.api_key' => null]);

    expect(fn () => app(GeminiQuizService::class)->generateQuizFromText(
        'A small source text.',
        'Source quiz',
    ))->toThrow(QuizProviderConfigurationException::class);
});

test('student topic quiz calls Groq with unseeded settings despite stale v2 disabled values', function () {
    Cache::flush();
    Cache::put('platform-setting:v2:feature_cassie_enabled', false, now()->addHour());
    Cache::put('platform-setting:v2:ai_groq_enabled', false, now()->addHour());
    config([
        'ai.primary_provider' => 'groq',
        'ai.fallback_provider' => 'gemini',
        'services.gemini.api_key' => null,
        'services.groq.api_key' => 'test-groq-key',
        'services.groq.model' => 'test-groq-model',
    ]);
    $questions = [];
    for ($index = 1; $index <= 10; $index++) {
        $questions[] = [
            'question_text' => "Which value is correct for question {$index}?",
            'options' => ['A. One', 'B. Two', 'C. Three', 'D. Four'],
            'correct_answer' => 'A. One',
            'explanation' => 'One is correct.',
            'needs_review' => false,
        ];
    }
    Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'finish_reason' => 'stop',
                'message' => [
                    'content' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR),
                ],
            ]],
        ]),
    ]);
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'is_whitelisted' => true,
    ]);

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-groq-key')
        && $request->data()['model'] === 'test-groq-model');
    expect(QuizSession::query()->where('student_id', $student->id)->exists())->toBeTrue();
});

test('student topic quiz returns a friendly service-unavailable response for provider configuration errors', function () {
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'is_whitelisted' => true,
    ]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->with('PHP', 'Arrays', 10, 'intermediate', 'multiple_choice')
            ->andThrow(new QuizProviderConfigurationException('groq'));
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
        ])
        ->assertStatus(503)
        ->assertJsonPath('success', false)
        ->assertJsonPath(
            'message',
            'Quiz generation is currently unavailable. Please try again later or contact your instructor.',
        );
});

test('student topic quiz reports provider outages as a safe service-unavailable response', function () {
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'is_whitelisted' => true,
    ]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->andThrow(new GroqProviderException(503, 'service_unavailable'));
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
        ])
        ->assertStatus(503)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Quiz generation is temporarily unavailable. Please try again later.');
});
