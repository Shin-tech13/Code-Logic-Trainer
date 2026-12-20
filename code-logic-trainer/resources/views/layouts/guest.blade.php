@props(['split' => false, 'arcade' => false, 'login' => false, 'authNavigation' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="Sign in or create your account to practice programming logic with quizzes and class sessions.">

        <title>{{ config('app.name', 'Code Logic Trainer') }}</title>

        <link rel="preload" href="{{ asset('fonts/inter-latin-variable.woff2') }}" as="font" type="font/woff2" crossorigin>

        @if ($login || $authNavigation)
            @vite(['resources/css/app.css', 'resources/js/auth.js'])
        @else
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif

        @if ($login || $authNavigation)
            <style>
                @@view-transition {
                    navigation: auto;
                }
            </style>
        @endif
    </head>
    <body class="font-sans antialiased">
        @if ($login || $authNavigation)
            <div class="auth-navigation-progress" data-auth-navigation-progress aria-hidden="true"></div>
        @endif

        @if ($login)
            <main class="auth-shell auth-login-shell" data-auth-navigation-scope>
                <div class="auth-login-content">
                    {{ $slot }}
                </div>
            </main>
        @elseif ($split)
            <main class="auth-shell login-shell">
                <div class="login-layout">
                    <section class="login-form-side">
                        <a href="/" class="login-logo rounded-[var(--radius-control)] focus-visible:ring-2 focus-visible:ring-accent-300 focus-visible:ring-offset-4 focus-visible:ring-offset-ink-850">
                            <x-application-logo class="h-9 w-auto" />
                            <span class="text-sm font-medium text-ink-muted">Code Logic Trainer</span>
                        </a>

                        <div class="login-form-content">
                            {{ $slot }}
                        </div>

                        <footer class="login-footer">
                            <nav class="flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm" aria-label="Help and policies">
                                <a class="auth-link" href="{{ route('help') }}">Help</a>
                                <a class="auth-link" href="{{ route('legal.privacy') }}">Privacy</a>
                                <a class="auth-link" href="{{ route('legal.terms') }}">Terms</a>
                            </nav>
                            <p class="mt-3 text-center text-xs leading-5 text-ink-subtle">
                                Programming logic practice for students and classroom quizzes for instructors.
                            </p>
                        </footer>
                    </section>

                    <aside class="login-brand-panel" aria-label="Code Logic Trainer learning tools">
                        {{ $brand }}
                    </aside>
                </div>
            </main>
        @else
            <main
                class="auth-shell relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-4 py-6 sm:px-6 sm:py-10 {{ $arcade ? 'auth-arcade-shell' : '' }} {{ $authNavigation ? 'auth-guest-navigation-shell' : '' }}"
                @if ($authNavigation) data-auth-navigation-scope @endif
            >
                <div class="relative z-10 mb-6 text-center sm:mb-8">
                    <a href="/" class="inline-flex flex-col items-center rounded-[var(--radius-control)] transition-opacity duration-quick hover:opacity-90 focus-visible:ring-2 focus-visible:ring-accent-300 focus-visible:ring-offset-4 focus-visible:ring-offset-ink-900">
                        <x-application-logo class="h-12 w-auto sm:h-14" />
                        <span class="mt-2 text-sm font-medium text-ink-muted">Code Logic Trainer</span>
                    </a>
                </div>

                <section class="app-glass-panel auth-card relative z-10 w-full max-w-[25rem] px-5 py-6 sm:px-8 sm:py-8 {{ $authNavigation ? 'auth-guest-navigation-card' : '' }} @if ($errors->any()) auth-card--has-errors @endif">
                    {{ $slot }}
                </section>

                @if ($arcade)
                    <nav class="relative z-10 mt-5 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm" aria-label="Help and policies">
                        <a class="auth-link" href="{{ route('help') }}">Help</a>
                        <a class="auth-link" href="{{ route('legal.privacy') }}">Privacy</a>
                        <a class="auth-link" href="{{ route('legal.terms') }}">Terms</a>
                    </nav>
                @endif

                <p class="relative z-10 mt-5 text-center text-xs leading-5 text-ink-subtle sm:mt-6">
                    Programming logic practice for students and classroom quizzes for instructors.
                </p>
            </main>
        @endif
    </body>
</html>
