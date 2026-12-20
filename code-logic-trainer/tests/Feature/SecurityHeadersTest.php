<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

it('adds security headers and keeps the content security policy in report-only mode', function () {
    $response = $this->get('/login');

    $response
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy-Report-Only');

    expect($response->baseResponse->headers->get('Content-Security-Policy'))->toBeNull()
        ->and($response->baseResponse->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('adds HSTS only when the request is secure', function () {
    $middleware = new SecurityHeaders();
    $secureResponse = $middleware->handle(
        Request::create('https://example.test/login'),
        fn () => new HttpResponse(),
    );
    $insecureResponse = $middleware->handle(
        Request::create('http://example.test/login'),
        fn () => new HttpResponse(),
    );

    expect($secureResponse->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000')
        ->and($insecureResponse->headers->has('Strict-Transport-Security'))->toBeFalse();
});
