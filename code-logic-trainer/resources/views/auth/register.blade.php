@php
    $firstErrorKey = $errors->getBag('default')->keys()[0] ?? null;
    $initialStep = $firstErrorKey === null || in_array($firstErrorKey, ['personal_email', 'password', 'password_confirmation'], true)
        ? 1
        : 2;
@endphp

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

    <section class="auth-login-form-card auth-register-form-card" aria-label="Create account">
        <form
            method="POST"
            action="{{ route('register') }}"
            class="auth-register-form"
            data-auth-request-form
            novalidate
            x-data="{
                step: @js($initialStep),
                direction: 'forward',
                animating: false,
                backArrowAnimating: false,
                backArrowAnimation: null,
                backReleaseTimer: null,
                backArrowUnlockTimer: null,
                loading: false,
                passwordVisible: false,
                confirmationVisible: false,
                termsAccepted: @js((bool) old('terms')),
                agreementCanAgree: false,
                agreementClosing: false,
                agreementObserver: null,
                agreementTrigger: null,
                agreementFocusTerms: false,
                previousBodyOverflow: '',
                heightMeasureFrame: 0,
                serverErrors: {
                    personal_email: @js($errors->has('personal_email')),
                    password: @js($errors->has('password')),
                    password_confirmation: @js($errors->has('password_confirmation')),
                },
                clientErrors: {
                    personal_email: '',
                    password: '',
                    password_confirmation: '',
                },
                initializeViewport() {
                    const viewport = this.$refs.stepViewport;
                    viewport.classList.add('auth-register-viewport--enhanced');

                    this.$nextTick(() => {
                        this.measureActivePanel();

                        if ('ResizeObserver' in window) {
                            const observer = new ResizeObserver(() => this.scheduleHeightMeasurement());
                            observer.observe(this.$refs.stepOnePanel);
                            observer.observe(this.$refs.stepTwoPanel);
                        }

                        window.addEventListener('resize', () => this.scheduleHeightMeasurement(), { passive: true });

                        if (document.fonts) {
                            document.fonts.ready.then(() => this.scheduleHeightMeasurement());
                            document.fonts.addEventListener('loadingdone', () => this.scheduleHeightMeasurement());
                        }

                        requestAnimationFrame(() => viewport.classList.add('auth-register-viewport--ready'));
                    });
                },
                measureActivePanel() {
                    const panel = this.step === 1 ? this.$refs.stepOnePanel : this.$refs.stepTwoPanel;

                    this.$refs.stepViewport.style.height = `${panel.getBoundingClientRect().height}px`;
                },
                scheduleHeightMeasurement() {
                    this.$nextTick(() => {
                        cancelAnimationFrame(this.heightMeasureFrame);
                        this.heightMeasureFrame = requestAnimationFrame(() => {
                            this.heightMeasureFrame = 0;
                            this.measureActivePanel();
                        });
                    });
                },
                validateFirstStep() {
                    const emailInput = this.$refs.personalEmail;
                    const email = emailInput.value.trim();
                    const password = this.$refs.password.value;
                    const confirmation = this.$refs.passwordConfirmation.value;
                    emailInput.value = email;

                    this.clientErrors.personal_email = !email
                        ? 'The personal email address field is required.'
                        : Array.from(email).length > 255
                            ? 'The personal email address may not be greater than 255 characters.'
                            : emailInput.validity.typeMismatch
                                ? 'Enter a valid email address.'
                                : '';
                    this.clientErrors.password = !password
                        ? 'The password field is required.'
                        : Array.from(password).length < 8
                            ? 'The password field must be at least 8 characters.'
                            : '';
                    this.clientErrors.password_confirmation = !confirmation
                        ? 'Please confirm your password.'
                        : password !== confirmation
                            ? 'The password confirmation does not match.'
                            : '';

                    this.serverErrors.personal_email = false;
                    this.serverErrors.password = false;
                    this.serverErrors.password_confirmation = false;
                    this.scheduleHeightMeasurement();

                    const firstInvalid = ['personal_email', 'password', 'password_confirmation']
                        .find(field => this.clientErrors[field]);

                    if (firstInvalid) {
                        this.$refs[firstInvalid === 'personal_email' ? 'personalEmail' : firstInvalid === 'password' ? 'password' : 'passwordConfirmation'].focus();
                        return false;
                    }

                    return true;
                },
                next() {
                    if (this.animating || this.loading || !this.validateFirstStep()) return;

                    this.changeStep(2);
                },
                changeStep(nextStep) {
                    if (this.animating || nextStep === this.step) return;

                    this.direction = nextStep > this.step ? 'forward' : 'backward';
                    this.animating = true;
                    this.step = nextStep;
                    this.$nextTick(() => this.measureActivePanel());
                },
                animateBackToStepOne() {
                    if (this.step !== 2 || this.animating || this.loading || this.backArrowAnimating) return;

                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        this.changeStep(1);
                        return;
                    }

                    const button = this.$refs.stepTwoBack;
                    const arrow = this.$refs.backArrow;
                    const styles = getComputedStyle(button);
                    const toMilliseconds = value => {
                        const duration = Number.parseFloat(value);
                        return value.trim().endsWith('ms') ? duration : duration * 1000;
                    };
                    const windupDistance = styles.getPropertyValue('--auth-register-back-windup-distance').trim();
                    const windupDuration = toMilliseconds(styles.getPropertyValue('--auth-register-back-windup-duration'));
                    const releaseDistance = styles.getPropertyValue('--auth-register-back-release-distance').trim();
                    const releaseDuration = toMilliseconds(styles.getPropertyValue('--auth-register-back-release-duration'));
                    const totalDuration = windupDuration + releaseDuration;

                    this.backArrowAnimating = true;
                    this.backArrowAnimation = arrow.animate([
                        {
                            transform: 'translateX(0)',
                            opacity: 1,
                            easing: styles.getPropertyValue('--auth-register-back-windup-easing').trim(),
                            offset: 0,
                        },
                        {
                            transform: `translateX(${windupDistance})`,
                            opacity: 1,
                            easing: styles.getPropertyValue('--auth-register-back-release-easing').trim(),
                            offset: windupDuration / totalDuration,
                        },
                        {
                            transform: `translateX(${releaseDistance})`,
                            opacity: 0.6,
                            offset: 1,
                        },
                    ], {
                        duration: totalDuration,
                        fill: 'forwards',
                    });

                    this.backReleaseTimer = window.setTimeout(() => {
                        this.backReleaseTimer = null;
                        this.changeStep(1);
                    }, windupDuration);

                    this.backArrowUnlockTimer = window.setTimeout(() => {
                        this.backArrowUnlockTimer = null;
                        this.backArrowAnimating = false;
                    }, totalDuration);
                },
                resetBackArrow() {
                    if (this.backReleaseTimer !== null) {
                        window.clearTimeout(this.backReleaseTimer);
                        this.backReleaseTimer = null;
                    }
                    if (this.backArrowUnlockTimer !== null) {
                        window.clearTimeout(this.backArrowUnlockTimer);
                        this.backArrowUnlockTimer = null;
                    }
                    if (this.backArrowAnimation) {
                        this.backArrowAnimation.cancel();
                        this.backArrowAnimation = null;
                    }

                    this.backArrowAnimating = false;
                },
                finishTransition(event) {
                    if (!this.animating) return;

                    const activePanel = this.step === 1 ? this.$refs.stepOnePanel : this.$refs.stepTwoPanel;
                    const expectedProperty = window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'opacity'
                        : 'transform';

                    if (event.target !== activePanel || event.propertyName !== expectedProperty) return;

                    if (this.step === 1) this.resetBackArrow();
                    this.animating = false;
                    this.$nextTick(() => {
                        const firstField = this.step === 1 ? this.$refs.personalEmail : this.$refs.name;
                        firstField.focus();
                    });
                },
                toggleAgreement(event) {
                    if (this.termsAccepted) {
                        return;
                    }

                    event.preventDefault();
                    this.openAgreement();
                },
                openAgreement() {
                    const dialog = this.$refs.agreementDialog;
                    if (dialog.open || this.agreementClosing) return;

                    this.agreementTrigger = document.activeElement;
                    this.agreementFocusTerms = false;
                    this.agreementCanAgree = false;
                    this.previousBodyOverflow = document.body.style.overflow;
                    document.body.style.overflow = 'hidden';
                    dialog.showModal();

                    this.$nextTick(() => {
                        this.$refs.agreementScroll.focus({ preventScroll: true });
                        this.observeAgreementEnd();
                        requestAnimationFrame(() => dialog.classList.add('auth-agreement-dialog--visible'));
                    });
                },
                observeAgreementEnd() {
                    if (this.agreementObserver) this.agreementObserver.disconnect();

                    const scrollArea = this.$refs.agreementScroll;
                    this.agreementObserver = new IntersectionObserver((entries) => {
                        if (entries.some(entry => entry.isIntersecting)) this.agreementCanAgree = true;
                    }, {
                        root: scrollArea,
                        threshold: 0,
                    });
                    this.agreementObserver.observe(this.$refs.agreementEnd);

                    this.$nextTick(() => {
                        if (scrollArea.scrollHeight <= scrollArea.clientHeight + 1) {
                            this.agreementCanAgree = true;
                        }
                    });
                },
                trapAgreementFocus(event) {
                    const dialog = this.$refs.agreementDialog;
                    const focusable = Array.from(dialog.querySelectorAll('button, a[href], [tabindex]'))
                        .filter(element => element.tabIndex >= 0 && !element.disabled && !element.hidden && getComputedStyle(element).visibility !== 'hidden');
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];

                    if (!first || !last) {
                        event.preventDefault();
                        this.$refs.agreementScroll.focus();
                        return;
                    }

                    if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
                        event.preventDefault();
                        first.focus();
                    }
                },
                agreeToTerms() {
                    this.termsAccepted = true;
                    this.agreementFocusTerms = true;
                    this.closeAgreement();
                },
                closeAgreement() {
                    const dialog = this.$refs.agreementDialog;
                    if (!dialog.open || this.agreementClosing) return;

                    this.agreementClosing = true;
                    if (this.agreementObserver) this.agreementObserver.disconnect();
                    dialog.classList.remove('auth-agreement-dialog--visible');

                    let finished = false;
                    const finishClose = () => {
                        if (finished) return;
                        finished = true;
                        dialog.close();
                        document.body.style.overflow = this.previousBodyOverflow;
                        this.agreementClosing = false;

                        const focusTarget = this.agreementFocusTerms ? this.$refs.terms : this.agreementTrigger;
                        this.agreementFocusTerms = false;
                        if (focusTarget && focusTarget.isConnected) {
                            this.$nextTick(() => focusTarget.focus());
                        }
                    };

                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        finishClose();
                        return;
                    }

                    const panel = this.$refs.agreementPanel;
                    const timeout = window.setTimeout(finishClose, 300);
                    const onTransitionEnd = (event) => {
                        if (event.target !== panel || event.propertyName !== 'transform') return;

                        window.clearTimeout(timeout);
                        panel.removeEventListener('transitionend', onTransitionEnd);
                        finishClose();
                    };
                    panel.addEventListener('transitionend', onTransitionEnd);
                },
                handleSubmit(event) {
                    if (this.step === 1) {
                        event.preventDefault();
                        this.next();
                        return;
                    }

                    this.loading = true;
                },
            }"
            x-on:pageshow.window="loading = false"
            x-on:submit="handleSubmit($event)"
        >
            @csrf

            <div class="auth-register-progress">
                <div
                    class="auth-register-progress-track"
                    role="progressbar"
                    aria-label="{{ __('Registration progress') }}"
                    aria-valuemin="1"
                    aria-valuemax="2"
                    aria-valuenow="{{ $initialStep }}"
                    aria-valuetext="Step {{ $initialStep }} of 2"
                    x-bind:aria-valuenow="step"
                    x-bind:aria-valuetext="'Step ' + step + ' of 2'"
                >
                    <span class="auth-register-progress-segment auth-register-progress-segment--active" aria-hidden="true"></span>
                    <span
                        class="auth-register-progress-segment"
                        aria-hidden="true"
                        x-bind:class="{ 'auth-register-progress-segment--active': step === 2 }"
                    ></span>
                </div>
                <span class="sr-only" aria-live="polite" aria-atomic="true" x-text="'Step ' + step + ' of 2'">Step {{ $initialStep }} of 2</span>
            </div>

            <div
                x-ref="stepViewport"
                x-init="initializeViewport()"
                class="auth-register-viewport {{ $initialStep === 2 ? 'auth-register-viewport--part-two' : '' }}"
                x-bind:class="{
                    'auth-register-viewport--part-two': step === 2,
                    'auth-register-viewport--forward': direction === 'forward',
                    'auth-register-viewport--backward': direction === 'backward',
                }"
                x-on:transitionend="finishTransition($event)"
            >
                <section
                    x-ref="stepOnePanel"
                    class="auth-register-panel auth-register-panel--part-one"
                    role="group"
                    aria-labelledby="registration-step-one-heading"
                    x-bind:inert="step !== 1"
                    x-bind:aria-hidden="step !== 1 ? 'true' : 'false'"
                >
                    <h2 id="registration-step-one-heading" class="sr-only">Personal details</h2>

                    <div class="auth-register-fields">
                        <div class="auth-register-field">
                            <x-input-label for="personal_email" class="auth-label" :value="__('Personal Email Address')" />
                            <div class="auth-input-focus-frame">
                                <x-text-input
                                    id="personal_email"
                                    x-ref="personalEmail"
                                    class="auth-input"
                                    type="email"
                                    name="personal_email"
                                    :value="old('personal_email')"
                                    required
                                    maxlength="255"
                                    inputmode="email"
                                    autocomplete="email"
                                    autocapitalize="none"
                                    autocorrect="off"
                                    spellcheck="false"
                                    placeholder="you@school.edu"
                                    aria-describedby="personal_email-error"
                                    aria-invalid="{{ $errors->has('personal_email') ? 'true' : 'false' }}"
                                    x-bind:aria-invalid="clientErrors.personal_email || serverErrors.personal_email ? 'true' : 'false'"
                                    x-bind:class="clientErrors.personal_email || serverErrors.personal_email ? 'auth-input--invalid' : ''"
                                    x-on:keydown.enter.prevent="next()"
                                    x-on:input="clientErrors.personal_email = ''; serverErrors.personal_email = false; scheduleHeightMeasurement()"
                                />
                            </div>
                            <div id="personal_email-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('personal_email')" class="auth-input-error" />
                                <p x-cloak x-show="clientErrors.personal_email" x-text="clientErrors.personal_email" class="auth-input-error" aria-live="polite"></p>
                            </div>
                        </div>

                        <div class="auth-register-field">
                            <x-input-label for="password" class="auth-label" :value="__('Password')" />
                            <div class="auth-login-password auth-input-focus-frame">
                                <x-text-input
                                    id="password"
                                    x-ref="password"
                                    class="auth-input auth-input--with-toggle"
                                    type="password"
                                    name="password"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Enter your password"
                                    x-bind:type="passwordVisible ? 'text' : 'password'"
                                    aria-describedby="password-error"
                                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                    x-bind:aria-invalid="clientErrors.password || serverErrors.password ? 'true' : 'false'"
                                    x-bind:class="clientErrors.password || serverErrors.password ? 'auth-input--invalid' : ''"
                                    x-on:keydown.enter.prevent="next()"
                                    x-on:input="clientErrors.password = ''; clientErrors.password_confirmation = ''; serverErrors.password = false; serverErrors.password_confirmation = false; scheduleHeightMeasurement()"
                                />
                                <button
                                    type="button"
                                    class="auth-login-password-toggle"
                                    x-on:click="passwordVisible = !passwordVisible; scheduleHeightMeasurement()"
                                    x-bind:aria-label="passwordVisible ? 'Hide password' : 'Show password'"
                                    aria-label="Show password"
                                    aria-controls="password"
                                >
                                    <svg x-show="!passwordVisible" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                                        <circle cx="12" cy="12" r="2.75" />
                                    </svg>
                                    <svg x-show="passwordVisible" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.25 0 9.75 6 9.75 6s-3.5 6-9.75 6c-1.35 0-2.55-.28-3.6-.72" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 9.88a3 3 0 0 0 4.24 4.24" />
                                    </svg>
                                </button>
                            </div>
                            <div id="password-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('password')" class="auth-input-error" />
                                <p x-cloak x-show="clientErrors.password" x-text="clientErrors.password" class="auth-input-error" aria-live="polite"></p>
                            </div>
                        </div>

                        <div class="auth-register-field">
                            <x-input-label for="password_confirmation" class="auth-label" :value="__('Confirm Password')" />
                            <div class="auth-login-password auth-input-focus-frame">
                                <x-text-input
                                    id="password_confirmation"
                                    x-ref="passwordConfirmation"
                                    class="auth-input auth-input--with-toggle"
                                    type="password"
                                    name="password_confirmation"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Confirm your password"
                                    x-bind:type="confirmationVisible ? 'text' : 'password'"
                                    aria-describedby="password_confirmation-error"
                                    aria-invalid="{{ $errors->has('password_confirmation') ? 'true' : 'false' }}"
                                    x-bind:aria-invalid="clientErrors.password_confirmation || serverErrors.password_confirmation ? 'true' : 'false'"
                                    x-bind:class="clientErrors.password_confirmation || serverErrors.password_confirmation ? 'auth-input--invalid' : ''"
                                    x-on:keydown.enter.prevent="next()"
                                    x-on:input="clientErrors.password_confirmation = ''; serverErrors.password_confirmation = false; scheduleHeightMeasurement()"
                                />
                                <button
                                    type="button"
                                    class="auth-login-password-toggle"
                                    x-on:click="confirmationVisible = !confirmationVisible; scheduleHeightMeasurement()"
                                    x-bind:aria-label="confirmationVisible ? 'Hide password' : 'Show password'"
                                    aria-label="Show password"
                                    aria-controls="password_confirmation"
                                >
                                    <svg x-show="!confirmationVisible" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                                        <circle cx="12" cy="12" r="2.75" />
                                    </svg>
                                    <svg x-show="confirmationVisible" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 6.2A10.7 10.7 0 0 1 12 6c6.25 0 9.75 6 9.75 6s-3.5 6-9.75 6c-1.35 0-2.55-.28-3.6-.72" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 9.88a3 3 0 0 0 4.24 4.24" />
                                    </svg>
                                </button>
                            </div>
                            <div id="password_confirmation-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('password_confirmation')" class="auth-input-error" />
                                <p x-cloak x-show="clientErrors.password_confirmation" x-text="clientErrors.password_confirmation" class="auth-input-error" aria-live="polite"></p>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="auth-login-submit auth-register-submit"
                        x-on:click="next()"
                        x-bind:disabled="animating || loading"
                    >
                        {{ __('Next') }}
                    </button>
                </section>

                <section
                    x-ref="stepTwoPanel"
                    class="auth-register-panel auth-register-panel--part-two"
                    role="group"
                    aria-labelledby="registration-step-two-heading"
                    x-bind:inert="step !== 2"
                    x-bind:aria-hidden="step !== 2 ? 'true' : 'false'"
                >
                    <h2 id="registration-step-two-heading" class="sr-only">Student details</h2>

                    <div class="auth-register-fields">
                        <div class="auth-register-field">
                            <x-input-label for="name" class="auth-label" :value="__('User Student Name')" />
                            <div class="auth-input-focus-frame">
                                <x-text-input
                                    id="name"
                                    x-ref="name"
                                    class="auth-input {{ $errors->has('name') ? 'auth-input--invalid' : '' }}"
                                    type="text"
                                    name="name"
                                    :value="old('name')"
                                    required
                                    maxlength="255"
                                    autocomplete="name"
                                    placeholder="Your Username"
                                    aria-describedby="name-error"
                                    aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
                                />
                            </div>
                            <div id="name-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('name')" class="auth-input-error" />
                            </div>
                        </div>

                        <div class="auth-register-field">
                            <x-input-label for="student_id" class="auth-label" :value="__('Student ID')" />
                            <div class="auth-input-focus-frame">
                                <x-text-input
                                    id="student_id"
                                    class="auth-input {{ $errors->has('student_id') ? 'auth-input--invalid' : '' }}"
                                    type="text"
                                    name="student_id"
                                    :value="old('student_id')"
                                    required
                                    maxlength="100"
                                    autocomplete="off"
                                    placeholder="Student ID Number"
                                    aria-describedby="student_id-error"
                                    aria-invalid="{{ $errors->has('student_id') ? 'true' : 'false' }}"
                                />
                            </div>
                            <div id="student_id-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('student_id')" class="auth-input-error" />
                            </div>
                        </div>

                        <div class="auth-register-field">
                            <label for="year_level-native" class="auth-label" x-bind:for="'year_level'">{{ __('Year Level') }}</label>
                            <x-searchable-select
                                id="year_level"
                                name="year_level"
                                :options="\App\Support\YearLevel::options()"
                                :value="old('year_level')"
                                placeholder="Select Student Year Level"
                                search-placeholder="Search student year levels"
                                :required="true"
                                :invalid="$errors->has('year_level')"
                                :normalize-year-level="true"
                                :inline="true"
                                described-by="year_level-error"
                                class="auth-register-year"
                            />
                            <div id="year_level-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('year_level')" class="auth-input-error" />
                            </div>
                        </div>

                        <div>
                            <label for="terms" class="auth-register-agreement">
                                <input
                                    id="terms"
                                    type="checkbox"
                                    name="terms"
                                    value="1"
                                    required
                                    @checked(old('terms'))
                                    class="auth-checkbox"
                                    x-ref="terms"
                                    x-model="termsAccepted"
                                    x-on:click="toggleAgreement($event)"
                                    aria-describedby="terms-error"
                                    aria-invalid="{{ $errors->has('terms') ? 'true' : 'false' }}"
                                >
                                <span class="auth-register-agreement-copy">
                                    {{ __('I agree to the') }}
                                    <a
                                        href="{{ route('legal.terms', ['return' => 'register']) }}"
                                        class="auth-link auth-register-agreement-link"
                                        aria-haspopup="dialog"
                                        aria-controls="registration-agreement-dialog"
                                        x-on:click.prevent.stop="openAgreement()"
                                    >{{ __('User Agreement & Academic Integrity Policy') }}</a>
                                </span>
                            </label>
                            <div id="terms-error" class="auth-register-field-error">
                                <x-input-error :messages="$errors->get('terms')" class="auth-input-error" />
                            </div>
                        </div>
                    </div>

                    <div class="auth-register-actions">
                        <button
                            type="button"
                            x-ref="stepTwoBack"
                            class="auth-register-back"
                            aria-label="{{ __('Back to step 1') }}"
                            x-on:click="animateBackToStepOne()"
                            x-bind:disabled="animating || loading"
                        >
                            <svg x-ref="backArrow" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m0 0 7 7m-7-7 7-7" />
                            </svg>
                        </button>
                        <button
                            type="submit"
                            class="auth-login-submit auth-register-submit"
                            data-auth-submit-button
                            x-bind:disabled="animating || loading"
                        >
                            <span x-show="!loading">{{ __('Create Account') }}</span>
                            <span x-show="loading" x-cloak class="inline-flex items-center gap-2" role="status" aria-live="polite">
                                <svg class="size-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z" />
                                </svg>
                                {{ __('Creating account...') }}
                            </span>
                        </button>
                    </div>
                </section>
            </div>

            <dialog
                x-ref="agreementDialog"
                id="registration-agreement-dialog"
                class="auth-agreement-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="registration-agreement-title"
                x-on:cancel.prevent="closeAgreement()"
                x-on:click.self="closeAgreement()"
                x-on:keydown.tab="trapAgreementFocus($event)"
            >
                <section x-ref="agreementPanel" class="auth-agreement-panel">
                    <header class="auth-agreement-header">
                        <h2 id="registration-agreement-title" class="auth-agreement-title">
                            {{ __('User Agreement & Academic Integrity Policy') }}
                        </h2>
                    </header>

                    <div
                        x-ref="agreementScroll"
                        class="auth-agreement-scroll"
                        tabindex="0"
                        aria-label="{{ __('User Agreement text') }}"
                    >
                        @include('components.user-agreement-content')
                        <span x-ref="agreementEnd" class="auth-agreement-end" aria-hidden="true"></span>
                    </div>

                    <footer class="auth-agreement-footer">
                        <p id="agreement-read-hint" x-cloak x-show="!agreementCanAgree" class="auth-agreement-hint">
                            {{ __('Scroll to the end to continue') }}
                        </p>
                        <div class="auth-agreement-actions">
                            <button
                                type="button"
                                class="auth-agreement-agree"
                                x-on:click="agreeToTerms()"
                                x-bind:disabled="!agreementCanAgree"
                                x-bind:aria-describedby="agreementCanAgree ? null : 'agreement-read-hint'"
                            >
                                {{ __('I agree') }}
                            </button>
                            <button
                                type="button"
                                class="auth-agreement-close"
                                aria-label="{{ __('Close agreement') }}"
                                x-on:click="closeAgreement()"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18" />
                                </svg>
                            </button>
                        </div>
                    </footer>
                </section>
            </dialog>
        </form>
    </section>

    <p class="auth-login-signup">
        <span>{{ __('Already have an account?') }}</span>
        <a href="{{ route('login') }}" class="auth-link" data-auth-navigation>{{ __('Log in') }}</a>
    </p>
</x-guest-layout>
