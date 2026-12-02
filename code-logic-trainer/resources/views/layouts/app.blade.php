<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600&display=swap" rel="stylesheet" />
        @if (request()->routeIs('student.play', 'student.dashboard', 'student.results', 'student.history', 'student.progress', 'student.challenges.*', 'profile.edit', 'student.live.complete'))
            <link href="https://fonts.bunny.net/css?family=nunito:600,700,800&display=swap" rel="stylesheet" />
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="admin-directory-shell relative min-h-screen">
            @include('layouts.navigation')

            @isset($header)
                <header class="relative z-10 border-b border-white/10 bg-ink-900/35">
                    <div class="mx-auto max-w-[88rem] px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset


            <main class="relative z-10 mx-auto w-full max-w-[88rem] px-4 py-6 sm:px-6 sm:py-8 lg:px-8 lg:py-10">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
