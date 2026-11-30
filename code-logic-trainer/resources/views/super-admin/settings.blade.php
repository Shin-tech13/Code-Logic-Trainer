<x-app-layout>
    <div class="mx-auto max-w-5xl space-y-5">
        <header class="border-b border-white/10 pb-5">
            <p class="text-xs font-semibold tracking-[0.12em] text-ink-subtle">PLATFORM GOVERNANCE</p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text">Platform settings</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">Control registration, approved account domains, and AI availability. Secret values stay in the deployment environment and are never shown here.</p>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm text-rose-100" role="alert">
                <p class="font-semibold">Settings could not be saved.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="grid gap-3 sm:grid-cols-2" aria-label="Credential readiness">
            @foreach (['mailer' => 'Mail delivery', 'gemini' => 'Gemini provider', 'groq' => 'Groq provider'] as $key => $label)
                @php $item = $health[$key]; @endphp
                @php
                    $statusTone = match ($item['status']) {
                        'ready', 'configured' => 'bg-emerald-400',
                        'missing' => 'bg-amber-300',
                        'recent_failure', 'unavailable' => 'bg-rose-400',
                        default => 'bg-ink-faint',
                    };
                @endphp
                <div class="flex items-center justify-between gap-4 rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                    <div>
                        <h2 class="font-medium text-ink-text">{{ $label }}</h2>
                        <p class="mt-1 text-sm text-ink-subtle">{{ $item['detail'] }}</p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-2 text-xs font-medium capitalize text-ink-soft">
                        <span class="size-1.5 rounded-full {{ $statusTone }}" aria-hidden="true"></span>
                        {{ str_replace('_', ' ', $item['status']) }}
                    </span>
                </div>
            @endforeach
        </section>

        <form method="POST" action="{{ route('super-admin.settings.update') }}" class="space-y-6 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-5 sm:p-7" onsubmit="return confirm('Save these platform rules? Changes affect new registrations and AI requests immediately.')">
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
                <a href="{{ route('super-admin.audit-logs') }}" class="text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4">Review audit history</a>
                <button type="submit" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Save platform rules</button>
            </div>
        </form>
    </div>
</x-app-layout>
