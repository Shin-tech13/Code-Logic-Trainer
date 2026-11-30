<x-guest-layout>
    <header class="mb-6 text-center">
        <h1 class="text-[1.625rem] font-bold leading-tight tracking-tight text-ink-text">Choose a new password</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">Set a personal password before continuing to your account.</p>
    </header>

    @if ($errors->any())
        <div class="mb-5 rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm text-rose-100" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.first-login.update') }}" class="space-y-5">
        @csrf
        @method('PUT')

        <div>
            <label for="password" class="auth-label">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required autofocus class="auth-input mt-2 block w-full">
        </div>

        <div>
            <label for="password_confirmation" class="auth-label">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="auth-input mt-2 block w-full">
        </div>

        <button type="submit" class="auth-primary-button min-h-12 w-full justify-center text-sm font-semibold">Update password</button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-5 text-center">
        @csrf
        <button type="submit" class="auth-link text-sm font-semibold">Log out</button>
    </form>
</x-guest-layout>
