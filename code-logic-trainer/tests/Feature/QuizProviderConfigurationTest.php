<?php

use App\Exceptions\QuizProviderConfigurationException;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\GeminiQuizService;
use App\Services\PlatformSettingsService;
use App\Services\QuizGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

test('missing AI feature settings use and cache their enabled defaults', function () {
    Cache::flush();
    $settings = app(PlatformSettingsService::class);

    expect($settings->get('feature_cassie_enabled', true))->toBeTrue()
        ->and($settings->get('ai_gemini_enabled', true))->toBeTrue()
        ->and(Cache::get('platform-setting:feature_cassie_enabled'))->toBeTrue()
        ->and(Cache::get('platform-setting:ai_gemini_enabled'))->toBeTrue()
        ->and(PlatformSetting::query()->whereIn('key', [
            'feature_cassie_enabled',
            'ai_gemini_enabled',
        ])->exists())->toBeFalse();
});

test('an explicitly disabled feature setting remains disabled', function () {
    PlatformSetting::query()->create([
        'key' => 'feature_cassie_enabled',
        'value' => false,
    ]);

    expect(app(PlatformSettingsService::class)->get('feature_cassie_enabled', true))->toBeFalse();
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

test('student topic quiz returns a friendly service-unavailable response for provider configuration errors', function () {
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'is_whitelisted' => true,
    ]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->with('PHP', 'Arrays', 10)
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
