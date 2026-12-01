@php($credentialsInvalid = $errors->first('email') === trans('auth.failed'))

<x-guest-layout split>
    <x-slot:brand>
        <div>
            <p class="text-sm font-medium text-accent-200">Learn by tracing</p>
            <h2 class="mt-4 max-w-md text-3xl font-semibold leading-tight tracking-tight text-ink-text sm:text-4xl">
                Make each line of logic count
            </h2>
            <p class="mt-4 max-w-sm text-base leading-7 text-ink-muted">
                Quizzes, coding practice and live class sessions.
            </p>
        </div>

        <pre class="login-brand-code" aria-label="Example code for tracing a loop"><code><span class="text-accent-200">for</span> ($i = 0; $i &lt; count($items); $i++) {
    <span class="text-accent-200">if</span> ($items[$i] &gt; $target) {
        $total += $items[$i];
    }
}

<span class="text-ink-subtle">return</span> $total;</code></pre>

        <div x-data="{
            tips: [
                'Trace the loop before you run it',
                'Check the condition at each iteration',
                'Test one edge case before you submit'
            ],
            current: 0
        }" x-init="setInterval(() => current = (current + 1) % tips.length, 8000)">
            <p class="text-xs font-medium text-ink-subtle">Practice tip</p>
            <p class="mt-2 text-sm leading-6 text-ink-soft" aria-live="off" x-text="tips[current]">Trace the loop before you run it</p>
        </div>
    </x-slot:brand>

    <header class="mb-6">
        <h1 class="text-2xl font-semibold leading-tight tracking-tight text-ink-text sm:text-[1.75rem]">Sign in</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">Students and instructors use their Code Logic login address.</p>
    </header>

    <x-auth-session-status class="auth-session-status mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5" x-data="{ loading: false }" x-on:submit="loading = true">
        @csrf

        @if ($errors->any())
            <div id="login-error-banner" class="flex items-start gap-3 rounded-[var(--radius-control)] border border-rose-300/30 bg-rose-300/[0.07] p-3.5 text-sm leading-5 text-rose-100" role="alert">
                <svg class="mt-0.5 size-5 shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path stroke-linecap="round" d="M12 8v5m0 3h.01" />
                </svg>
                <div>
                    <p class="font-medium">
                        {{ $credentialsInvalid ? 'Sign-in did not succeed. Check your email and password and try again.' : 'Sign-in could not be completed. Review the message below and try again.' }}
                    </p>
                    <p class="mt-1 text-rose-100/80">Review the message below if the problem continues.</p>
                </div>
            </div>
        @endif

        <div>
            <x-input-label for="email" class="auth-label" :value="__('Code Logic login address')" />
            <x-text-input
                id="email"
                class="auth-input mt-2 block w-full {{ $errors->has('email') ? 'auth-input--invalid' : '' }}"
                type="email"
                name="email"
                :value="old('email')"
                required
                autofocus
                autocomplete="username"
                placeholder="example@codelogic.com"
                aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                aria-describedby="{{ $errors->has('email') ? 'email-error' : '' }}"
            />
            <x-input-error id="email-error" :messages="$errors->get('email')" class="auth-input-error mt-2" />
        </div>

        <div x-data="{ visible: false, capsLockOn: false }">
            <div class="flex items-center justify-between gap-3">
                <x-input-label for="password" class="auth-label" :value="__('Password')" />
            </div>
            <div class="relative mt-2">
                <x-text-input
                    id="password"
                    class="auth-input auth-input--with-toggle block w-full {{ $errors->has('password') || $credentialsInvalid ? 'auth-input--invalid' : '' }}"
                    x-bind:type="visible ? 'text' : 'password'"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Enter your password"
                    x-on:keydown="capsLockOn = $event.getModifierState('CapsLock')"
                    x-on:keyup="capsLockOn = $event.getModifierState('CapsLock')"
                    x-on:blur="capsLockOn = false"
                    aria-invalid="{{ $errors->has('password') || $credentialsInvalid ? 'true' : 'false' }}"
                    aria-describedby="{{ $errors->has('password') ? 'password-error' : ($credentialsInvalid ? 'login-error-banner' : '') }}"
                />
                <button
                    type="button"
                    class="auth-password-toggle absolute inset-y-0 right-0 inline-flex min-w-11 items-center justify-center rounded-r-[var(--radius-field)] px-3 text-ink-subtle transition-colors duration-quick hover:text-ink-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent-400"
                    x-on:click="visible = !visible"
                    x-bind:aria-label="visible ? 'Hide password' : 'Show password'"
                    aria-controls="password"
                >
                    <svg x-show="!visible" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                        <circle cx="12" cy="12" r="2.75" />
                    </svg>
                    <svg x-show="visible" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.25 0 9.75 6 9.75 6a17.2 17.2 0 0 1-3.1 3.75M6.2 6.2C3.65 7.85 2.25 12 2.25 12s3.5 6 9.75 6c1.35 0 2.55-.28 3.6-.72" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 9.88a3 3 0 0 0 4.24 4.24" />
                    </svg>
                </button>
            </div>
            <p x-show="capsLockOn" x-cloak class="mt-2 text-sm text-amber-200" role="status">Caps Lock is on</p>
            <x-input-error id="password-error" :messages="$errors->get('password')" class="auth-input-error mt-2" />
        </div>

        <div class="flex min-h-11 items-center justify-between gap-4">
            <label for="remember_me" class="inline-flex min-h-11 cursor-pointer items-center gap-2.5">
                <input id="remember_me" type="checkbox" class="auth-checkbox" name="remember" @checked(old('remember'))>
                <span class="text-sm leading-5 text-ink-muted">{{ __('Remember me') }}</span>
            </label>
            @if (Route::has('password.request'))
                <a class="auth-link text-sm" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
            @endif
        </div>

        <button
            type="submit"
            class="login-primary-button"
            x-bind:disabled="loading"
            x-bind:aria-busy="loading"
        >
            <span x-show="!loading">{{ __('Sign in') }}</span>
            <span x-show="loading" x-cloak class="inline-flex items-center gap-2" role="status" aria-live="polite">
                <svg class="size-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                </svg>
                {{ __('Signing in...') }}
            </span>
        </button>
    </form>

    @if (Route::has('register'))
        <p class="mt-5 text-sm leading-6 text-ink-muted">
            {{ __('New to Code Logic Trainer?') }}
            <a href="{{ route('register') }}" class="auth-link font-semibold">{{ __('Create an account') }}</a>
        </p>
    @endif
</x-guest-layout>
