@php($credentialsInvalid = $errors->first('email') === trans('auth.failed'))

<x-guest-layout login>
    <header class="auth-login-brand">
        <a href="/" class="auth-login-brand-link" aria-label="Code Logic Trainer home">
            <svg class="auth-login-logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <path d="M28.7 4.5 10 15.1v14.2l12.1 6.2 10.5-6v-8.1L22.1 28l-5.3-2.8v-7.4l11.9-6.7V4.5Z" fill="currentColor" />
            </svg>
            <span>Code Logic Trainer</span>
        </a>
    </header>

    <h1 class="auth-login-heading">
        <span>Practice logic,</span>
        <span>one line at a time.</span>
    </h1>

    <section class="auth-login-code-card" aria-label="Code example">
        <div class="auth-login-code-header">
            <span class="auth-login-code-file">max.php</span>
            <span class="auth-login-code-badge"><code>$max = 7</code></span>
        </div>
        <pre class="auth-login-code-scroll"><code><span class="auth-login-code-line"><span class="auth-login-code-highlight" aria-hidden="true"></span><span class="auth-login-code-number" data-code="1">1</span><span data-code="foreach ($items as $n) {">foreach ($items as $n) {</span></span><span class="auth-login-code-line auth-login-code-line--active"><span class="auth-login-code-highlight" aria-hidden="true"></span><span class="auth-login-code-number" data-code="2">2</span><span data-code="    if ($n &gt; $max) $max = $n;">    if ($n &gt; $max) $max = $n;</span></span><span class="auth-login-code-line"><span class="auth-login-code-highlight" aria-hidden="true"></span><span class="auth-login-code-number" data-code="3">3</span><span data-code="}">}</span></span></code></pre>
    </section>

    <section class="auth-login-form-card" aria-label="Sign in">
        <x-auth-session-status class="auth-session-status" :status="session('status')" />

        @if ($errors->any())
            <div id="login-error-banner" class="auth-login-error-banner" role="alert">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path stroke-linecap="round" d="M12 8v5m0 3h.01" />
                </svg>
                <div>
                    <p class="font-medium">
                        {{ $credentialsInvalid ? 'Sign-in did not succeed. Check your email and password and try again.' : 'Sign-in could not be completed. Review the message below and try again.' }}
                    </p>
                    <p class="mt-1">Review the message below if the problem continues.</p>
                </div>
            </div>
        @endif

        <form
            method="POST"
            action="{{ route('login') }}"
            class="auth-login-form"
            data-auth-request-form
            x-data="{ loading: false }"
            x-on:pageshow.window="loading = false"
            x-on:submit="loading = true"
        >
            @csrf

            <div class="auth-login-field">
                <x-input-label for="email" class="auth-label" :value="__('Login address')" />
                <div class="auth-input-focus-frame">
                    <x-text-input
                        id="email"
                        class="auth-input {{ $errors->has('email') ? 'auth-input--invalid' : '' }}"
                        type="email"
                        name="email"
                        :value="old('email')"
                        required
                        data-auth-autofocus
                        inputmode="email"
                        autocomplete="username"
                        autocapitalize="none"
                        autocorrect="off"
                        spellcheck="false"
                        placeholder="you@school.edu"
                        aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                        aria-describedby="{{ $errors->has('email') ? 'email-error' : '' }}"
                    />
                </div>
                <x-input-error id="email-error" :messages="$errors->get('email')" class="auth-input-error mt-2" />
            </div>

            <div class="auth-login-field" x-data="{ visible: false, capsLockOn: false }">
                <x-input-label for="password" class="auth-label" :value="__('Password')" />
                <div class="auth-login-password auth-input-focus-frame">
                    <x-text-input
                        id="password"
                        class="auth-input auth-input--with-toggle {{ $errors->has('password') || $credentialsInvalid ? 'auth-input--invalid' : '' }}"
                        type="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        x-bind:type="visible ? 'text' : 'password'"
                        x-on:keydown="capsLockOn = $event.getModifierState('CapsLock')"
                        x-on:keyup="capsLockOn = $event.getModifierState('CapsLock')"
                        x-on:blur="capsLockOn = false"
                        aria-invalid="{{ $errors->has('password') || $credentialsInvalid ? 'true' : 'false' }}"
                        aria-describedby="{{ $errors->has('password') ? 'password-error' : ($credentialsInvalid ? 'login-error-banner' : '') }}"
                    />
                    <button
                        type="button"
                        class="auth-login-password-toggle"
                        x-on:click="visible = !visible"
                        x-bind:aria-label="visible ? 'Hide password' : 'Show password'"
                        aria-label="Show password"
                        aria-controls="password"
                    >
                        <svg x-show="!visible" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                            <circle cx="12" cy="12" r="2.75" />
                        </svg>
                        <svg x-show="visible" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.25 0 9.75 6 9.75 6a17.2 17.2 0 0 1-3.1 3.75M6.2 6.2C3.65 7.85 2.25 12 2.25 12s3.5 6 9.75 6c1.35 0 2.55-.28 3.6-.72" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 9.88a3 3 0 0 0 4.24 4.24" />
                        </svg>
                    </button>
                </div>
                <p x-show="capsLockOn" x-cloak class="auth-login-caps-lock" role="status">Caps Lock is on</p>
                <x-input-error id="password-error" :messages="$errors->get('password')" class="auth-input-error mt-2" />
            </div>

            <div class="auth-login-options">
                <label for="remember_me" class="auth-login-remember">
                    <input id="remember_me" type="checkbox" class="auth-checkbox" name="remember" @checked(old('remember'))>
                    <span>{{ __('Keep me signed in') }}</span>
                </label>
                @if (Route::has('password.request'))
                    <a class="auth-link auth-login-forgot" href="{{ route('password.request') }}" data-auth-navigation>{{ __('Forgot password?') }}</a>
                @endif
            </div>

            <button
                type="submit"
                class="login-primary-button auth-login-submit"
                data-auth-submit-button
                x-bind:disabled="loading"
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
    </section>

    @if (Route::has('register'))
        <p class="auth-login-signup">
            <span>{{ __('New here?') }}</span>
            <a href="{{ route('register') }}" class="auth-link" data-auth-navigation>{{ __('Create an account') }}</a>
        </p>
    @endif
</x-guest-layout>
