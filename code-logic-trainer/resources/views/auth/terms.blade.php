<x-guest-layout>
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-ink-text">User Agreement &amp; Academic Integrity Policy</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">Terms for using Code Logic Trainer.</p>
    </header>

    <div class="mt-5">
        <x-user-agreement-disclosure :expanded="true" />
    </div>

    <a href="{{ route('login') }}" class="auth-link mt-5 inline-flex min-h-11 items-center text-sm">Back to sign in</a>
</x-guest-layout>
