<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__ . '/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'account-approved' => \App\Http\Middleware\EnsureAccountApproved::class,
            'professor' => \App\Http\Middleware\EnsureProfessor::class,
            'student' => \App\Http\Middleware\EnsureStudent::class,
            'whitelisted' => \App\Http\Middleware\EnsureStudentIsWhitelisted::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'super-admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'user-directory' => \App\Http\Middleware\EnsureUserDirectoryAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session has expired. Please refresh and try again.',
                ], 419);
            }

            return redirect()
                ->route('login')
                ->with('status', 'Your session expired. Please sign in again and retry the action.');
        });
    })->create();
