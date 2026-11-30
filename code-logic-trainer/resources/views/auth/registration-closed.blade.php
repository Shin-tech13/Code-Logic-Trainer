<x-guest-layout>
    <header class="text-center">
        <h1 class="text-[1.625rem] font-bold leading-tight tracking-tight text-ink-text">Registration is closed</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">New student accounts are not being accepted right now. Contact your professor or administrator for access.</p>
    </header>

    @if ($errors->any())
        <div class="mt-5 rounded-[var(--radius-control)] border border-amber-300/20 bg-amber-400/5 px-4 py-3 text-sm leading-5 text-amber-100" role="status">
            {{ $errors->first() }}
        </div>
    @endif

    <a href="{{ route('login') }}" class="auth-primary-button mt-6 flex min-h-12 w-full items-center justify-center text-sm font-semibold">Go to sign in</a>
</x-guest-layout>
