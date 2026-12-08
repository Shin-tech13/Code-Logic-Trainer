<x-app-layout>
    <div class="mx-auto max-w-5xl space-y-5">
        <header class="border-b border-white/10 pb-5">
            <p class="text-sm font-medium text-ink-muted">Platform governance</p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text">Platform settings</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">Control registration, approved account domains, and AI availability. Secret values stay in the deployment environment and are never shown here.</p>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">
                <p>{{ session('status') }} Current service health is shown below.</p>
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    <a href="{{ route('super-admin.dashboard').'#system-health' }}" class="underline decoration-emerald-100/35 underline-offset-4">Review current status</a>
                    <a href="{{ route('super-admin.audit-logs', ['action' => 'setting.updated']) }}" class="underline decoration-emerald-100/35 underline-offset-4">View settings audit records</a>
                </div>
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm text-rose-100" role="alert">
                <p class="font-semibold">Settings could not be saved.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="space-y-3" aria-labelledby="settings-health-heading">
            <header class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="settings-health-heading" class="text-lg font-semibold tracking-tight text-ink-text">Current service health</h2>
                    <p class="mt-1 text-sm text-ink-subtle">
                        Last checked
                        <time datetime="{{ $healthCheckedAt->toIso8601String() }}" title="{{ $healthCheckedAt->format('M j, Y g:i:s A T') }}">
                            {{ $healthCheckedAt->diffForHumans() }}
                        </time>
                    </p>
                </div>
                <a href="{{ route('super-admin.dashboard').'#system-health' }}" class="min-h-11 inline-flex items-center text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4">
                    Open system overview
                </a>
            </header>
            <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['mailer' => 'Mail delivery', 'gemini' => 'Gemini provider', 'groq' => 'Groq provider'] as $key => $label)
                @php $item = $health[$key]; @endphp
                @php
                    $statusClass = match ($item['status']) {
                        'ready', 'configured' => 'app-status-success',
                        'missing' => 'app-status-warning',
                        'recent_failure', 'unavailable' => 'app-status-danger',
                        default => 'app-status-neutral',
                    };
                @endphp
                <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                        <h2 class="font-medium text-ink-text">{{ $label }}</h2>
                        <p class="mt-1 text-sm text-ink-subtle">{{ $item['detail'] }}</p>
                    </div>
                    <span class="shrink-0 {{ $statusClass }}">
                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                        {{ str_replace('_', ' ', $item['status']) }}
                    </span>
                    </div>
                    <p class="mt-3 text-xs text-ink-subtle">
                        Last checked
                        <time datetime="{{ $item['checked_at']->toIso8601String() }}" title="{{ $item['checked_at']->format('M j, Y g:i:s A T') }}">
                            {{ $item['checked_at']->diffForHumans() }}
                        </time>
                    </p>
                    <p class="mt-2 text-xs leading-5 text-ink-muted"><span class="font-medium text-ink-soft">Affects:</span> {{ $item['affects'] }}</p>
                    <p class="mt-1 text-xs leading-5 text-ink-muted"><span class="font-medium text-ink-soft">Next action:</span> {{ $item['next_action'] }}</p>
                </article>
            @endforeach
            </div>
        </section>

        <form
            method="POST"
            action="{{ route('super-admin.settings.update') }}"
            class="space-y-6 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-5 sm:p-7"
            x-data="{
                initialSettings: @js($settings),
                labels: {
                    registration_open: 'Student registration',
                    student_email_domains: 'Approved student email domains',
                    professor_email_domains: 'Approved professor email domains',
                    feature_cassie_enabled: 'Cassie quiz generation',
                    ai_gemini_enabled: 'Gemini requests',
                    ai_groq_enabled: 'Groq requests'
                },
                impacts: {
                    registration_open: 'students registering after this change',
                    student_email_domains: 'new student registrations',
                    professor_email_domains: 'new professor registrations and future professor role changes',
                    feature_cassie_enabled: 'new AI quiz-generation requests',
                    ai_gemini_enabled: 'new AI quiz-generation requests routed through Gemini',
                    ai_groq_enabled: 'new AI quiz-generation requests routed through Groq'
                },
                normalizeDomains(value) {
                    return value.split(/\r?\n/).map(domain => domain.trim().toLowerCase()).filter(Boolean).sort();
                },
                currentValue(form, key) {
                    if (typeof this.initialSettings[key] === 'boolean') {
                        return Boolean(form.querySelector(`[type='checkbox'][name='${key}']`)?.checked);
                    }
                    return this.normalizeDomains(form.querySelector(`[name='${key}']`)?.value || '');
                },
                displayValue(value, key) {
                    if (typeof value === 'boolean') return value ? 'Enabled' : 'Disabled';
                    return value.length ? value.join(', ') : 'Any email domain';
                },
                confirmChanges(form) {
                    const changes = Object.keys(this.labels).flatMap(key => {
                        const before = this.initialSettings[key];
                        const after = this.currentValue(form, key);
                        return JSON.stringify(before) === JSON.stringify(after) ? [] : [
                            `${this.labels[key]}: ${this.displayValue(before, key)} → ${this.displayValue(after, key)}. Affects ${this.impacts[key]}.`
                        ];
                    });
                    if (changes.length === 0) {
                        window.alert('No platform settings have changed.');
                        return false;
                    }
                    return window.confirm(`Review these platform changes:\n\n${changes.join('\n\n')}\n\nEach change is recorded in the audit history. Save these settings?`);
                }
            }"
            @submit="if (!confirmChanges($el)) $event.preventDefault()"
        >
            @csrf
            @method('PATCH')
            <section class="space-y-4" aria-labelledby="registration-heading">
                <div>
                    <h2 id="registration-heading" class="text-lg font-semibold text-ink-text">Registration rules</h2>
                    <p class="mt-1 text-sm text-ink-subtle">An empty domain list allows all email domains for that account type.</p>
                </div>
                @foreach ([
                    'registration_open' => 'Allow new student registrations',
                ] as $key => $label)
                    <label class="flex items-start gap-3 rounded-[var(--radius-control)] border border-white/10 bg-white/[0.025] p-4">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $settings[$key])) class="mt-1 rounded border-white/20 bg-ink-900 text-accent-400 focus:ring-accent-400">
                        <span><span class="block text-sm font-medium text-ink-text">{{ $label }}</span><span class="mt-1 block text-xs text-ink-subtle">Closed registration blocks public student signup.</span></span>
                    </label>
                @endforeach

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="student_email_domains" class="auth-label">Approved student email domains</label>
                        <textarea id="student_email_domains" name="student_email_domains" rows="4" class="auth-input mt-2 block w-full resize-y font-mono text-sm" placeholder="school.edu&#10;example.org">{{ old('student_email_domains', $settings['student_email_domains']) }}</textarea>
                    </div>
                    <div>
                        <label for="professor_email_domains" class="auth-label">Approved professor email domains</label>
                        <textarea id="professor_email_domains" name="professor_email_domains" rows="4" class="auth-input mt-2 block w-full resize-y font-mono text-sm" placeholder="school.edu">{{ old('professor_email_domains', $settings['professor_email_domains']) }}</textarea>
                    </div>
                </div>
            </section>

            <section class="space-y-4 border-t border-white/10 pt-6" aria-labelledby="ai-heading">
                <div>
                    <h2 id="ai-heading" class="text-lg font-semibold text-ink-text">AI availability</h2>
                    <p class="mt-1 text-sm text-ink-subtle">Configured indicates deployment credentials are present; it does not expose or validate secret values.</p>
                </div>
                @foreach ([
                    'feature_cassie_enabled' => 'Enable Cassie quiz generation',
                    'ai_gemini_enabled' => 'Allow Gemini provider requests',
                    'ai_groq_enabled' => 'Allow Groq provider requests',
                ] as $key => $label)
                    <label class="flex items-start gap-3 rounded-[var(--radius-control)] border border-white/10 bg-white/[0.025] p-4">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $settings[$key])) class="mt-1 rounded border-white/20 bg-ink-900 text-accent-400 focus:ring-accent-400">
                        <span class="text-sm font-medium text-ink-text">{{ $label }}</span>
                    </label>
                @endforeach
            </section>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-5">
                <a href="{{ route('super-admin.audit-logs', ['action' => 'setting.updated']) }}" class="text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4">Review settings audit history</a>
                <button type="submit" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Save platform rules</button>
            </div>
        </form>
    </div>
</x-app-layout>
