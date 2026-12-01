<x-guest-layout>
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-ink-text">Account help</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">Get back into your Code Logic Trainer account.</p>
    </header>

    <section class="mt-6 space-y-5 text-sm leading-6 text-ink-muted">
        <div>
            <h2 class="font-medium text-ink-text">Forgot your password?</h2>
            <p class="mt-1">Use the password reset form to request a recovery link.</p>
            <a href="{{ route('password.request') }}" class="auth-link mt-2 inline-flex min-h-11 items-center">Reset password</a>
        </div>
        <div class="border-t border-white/10 pt-4">
            <h2 class="font-medium text-ink-text">Questions about your class or account?</h2>
            <p class="mt-1">Contact your instructor or platform administrator for help with account access, class assignments, and live quizzes.</p>
        </div>
    </section>

    <a href="{{ route('login') }}" class="auth-link mt-5 inline-flex min-h-11 items-center text-sm">Back to sign in</a>
</x-guest-layout>
