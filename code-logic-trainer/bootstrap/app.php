<?php

use App\Http\Middleware\EnsureAccountApproved;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureProfessor;
use App\Http\Middleware\EnsureStudent;
use App\Http\Middleware\EnsureStudentIsWhitelisted;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserDirectoryAccess;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TemporaryStudentPageProfiler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->trimStrings(except: ['year_level']);
        $middleware->prependToGroup('web', [
            TemporaryStudentPageProfiler::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'account-approved' => EnsureAccountApproved::class,
            'professor' => EnsureProfessor::class,
            'student' => EnsureStudent::class,
            'whitelisted' => EnsureStudentIsWhitelisted::class,
            'admin' => EnsureAdmin::class,
            'super-admin' => EnsureSuperAdmin::class,
            'user-directory' => EnsureUserDirectoryAccess::class,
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
