<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('ai check reports configured provider reachability without exposing credentials', function () {
    config([
        'services.groq.api_key' => 'groq-secret-test-key',
        'services.groq.model' => 'groq-test-model',
        'services.groq.api_url' => 'https://api.groq.com/openai/v1/chat/completions',
        'services.gemini.api_key' => 'gemini-secret-test-key',
        'services.gemini.model' => 'gemini-test-model',
        'services.gemini.api_url' => 'https://gemini.test/v1beta/models',
    ]);

    Http::fake([
        'https://api.groq.com/openai/v1/models' => Http::response(['data' => []]),
        'https://gemini.test/v1beta/models*' => Http::response(['models' => []]),
    ]);

    expect(Artisan::call('ai:check'))->toBe(0);
    $output = Artisan::output();
    expect($output)->toContain('GROQ: configured and reachable')
        ->and($output)->toContain('GEMINI: configured and reachable')
        ->and($output)->not->toContain('groq-secret-test-key')
        ->and($output)->not->toContain('gemini-secret-test-key');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.groq.com/openai/v1/models'
        && $request->hasHeader('Authorization', 'Bearer groq-secret-test-key'));
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://gemini.test/v1beta/models')
        && str_contains($request->url(), 'key=gemini-secret-test-key'));
});
