<x-app-layout>
    @php
        $statusLabels = [
            'ready' => 'Ready',
            'configured' => 'Configured',
            'missing' => 'Missing',
            'recent_failure' => 'Recent failure',
            'unavailable' => 'Degraded',
            'disabled' => 'Disabled',
        ];
        $statusClasses = [
            'ready' => 'app-status-success',
            'configured' => 'app-status-success',
            'missing' => 'app-status-warning',
            'recent_failure' => 'app-status-danger',
            'unavailable' => 'app-status-danger',
            'disabled' => 'app-status-neutral',
        ];
        $serviceLabels = [
            'database' => 'Database',
            'cache' => 'Cache',
            'queue' => 'Queue',
            'mailer' => 'Mailer',
            'gemini' => 'Gemini',
            'groq' => 'Groq',
        ];
    @endphp

    <div class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-col gap-4 border-b border-white/10 pb-5 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-ink-muted">Platform governance</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text">System overview</h1>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">
                    Read-only service health and account totals. Credentials and secret values are never displayed.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <time datetime="{{ $checkedAt->toIso8601String() }}" title="{{ $checkedAt->format('M j, Y g:i:s A T') }}"
                    class="mr-1 text-xs tabular-nums text-ink-subtle">
                    Checked {{ $checkedAt->diffForHumans() }}
                </time>
                <a href="{{ route('super-admin.dashboard') }}" aria-label="Re-run system health checks"
                    class="app-secondary-button inline-flex min-h-11 items-center justify-center gap-2 px-4 text-sm">
                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 20 20" fill="none">
                        <path d="M16 8a6 6 0 0 0-10.2-3L4 7m0-4v4h4m-4 5a6 6 0 0 0 10.2 3L16 13m0 4v-4h-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Re-run checks
                </a>
                <a href="{{ route('super-admin.accounts.index') }}"
                    class="auth-primary-button inline-flex min-h-11 items-center justify-center gap-2 px-4 text-sm font-semibold">
                    Manage accounts
                </a>
            </div>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($attentionServices !== [])
            <aside class="flex flex-col gap-4 rounded-[var(--radius-control)] border border-amber-300/20 bg-amber-300/[0.07] px-4 py-4 sm:flex-row sm:items-center sm:justify-between"
                role="status" aria-live="polite">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-300/10 text-amber-200" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none">
                            <path d="M10 2.5 18 17H2L10 2.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
                            <path d="M10 7v4m0 2.5v.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold text-amber-100">
                            {{ count($attentionServices) }} service{{ count($attentionServices) === 1 ? '' : 's' }}
                            {{ count($attentionServices) === 1 ? 'needs' : 'need' }} attention
                        </p>
                        <p class="mt-1 text-sm leading-5 text-amber-100/75">
                            {{ $attentionServices[0]['name'] }}: {{ $attentionServices[0]['detail'] }}
                            @if (count($attentionServices) > 1)
                                {{ count($attentionServices) - 1 }} more need review.
                            @endif
                        </p>
                    </div>
                </div>
                <a href="{{ route('super-admin.settings') }}"
                    class="app-secondary-button inline-flex min-h-11 shrink-0 items-center justify-center px-4 text-sm font-semibold text-amber-100">
                    Review platform settings
                </a>
            </aside>
        @endif

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Platform summary">
            <article class="rounded-[var(--radius-control)] border border-accent-300/20 bg-accent-500/[0.08] p-4">
                <p class="text-sm text-ink-muted">Active accounts</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight text-ink-text">
                    {{ $counts['active_accounts'] === null ? 'Unavailable' : number_format($counts['active_accounts']) }}
                </p>
                <p class="mt-1 text-xs text-ink-subtle">Approved across all roles</p>
            </article>

            <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                <p class="text-sm text-ink-muted">Administrators</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight text-ink-text">
                    {{ $counts['administrators'] === null ? 'Unavailable' : number_format($counts['administrators']) }}
                </p>
                <p class="mt-1 text-xs text-ink-subtle">
                    @if ($counts['admins'] === null || $counts['active_super_admins'] === null)
                        Role counts unavailable.
                    @else
                        {{ number_format($counts['admins']) }} admins · {{ number_format($counts['active_super_admins']) }} super admins
                    @endif
                </p>
            </article>

            <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                <p class="text-sm text-ink-muted">Suspended accounts</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight text-ink-text">
                    {{ $counts['suspended_accounts'] === null ? 'Unavailable' : number_format($counts['suspended_accounts']) }}
                </p>
                <p class="mt-1 text-xs text-ink-subtle">The last active super admin is protected.</p>
            </article>

            <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-sm text-ink-muted">Services healthy</p>
                    <span class="text-xs tabular-nums text-ink-subtle" aria-hidden="true">
                        {{ $serviceHealth['healthy'] }}/{{ $serviceHealth['monitored'] }}
                    </span>
                </div>
                <p class="mt-2 text-3xl font-semibold tabular-nums tracking-tight text-ink-text">
                    {{ $serviceHealth['percent'] }}<span class="text-lg text-ink-subtle">%</span>
                </p>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-white/10"
                    role="progressbar"
                    aria-label="Services healthy"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ $serviceHealth['percent'] }}">
                    <div class="h-full rounded-full bg-emerald-400" style="width: {{ $serviceHealth['percent'] }}%"></div>
                </div>
                <p class="mt-1 text-xs text-ink-subtle">Disabled providers are excluded.</p>
            </article>
        </section>

        <section class="grid gap-4 lg:grid-cols-[minmax(0,1.8fr)_minmax(17rem,0.9fr)]" aria-label="Platform analytics">
            <article class="min-w-0 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-4 sm:p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-ink-text">Sign-in activity</h2>
                        <p class="mt-1 text-sm text-ink-subtle">Successful and failed sign-ins over the past 14 days.</p>
                    </div>
                    @if ($databaseAvailable && $signInChart['has_data'])
                        <div class="flex flex-wrap gap-x-4 gap-y-2 text-xs text-ink-muted" aria-label="Chart series">
                            <span class="inline-flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full bg-emerald-400" aria-hidden="true"></span>
                                Successful <span class="tabular-nums text-ink-text">{{ number_format($signInChart['successful_total']) }}</span>
                            </span>
                            <span class="inline-flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full bg-rose-400" aria-hidden="true"></span>
                                Failed <span class="tabular-nums text-ink-text">{{ number_format($signInChart['failed_total']) }}</span>
                            </span>
                        </div>
                    @endif
                </div>

                @if (! $databaseAvailable)
                    <div class="mt-5 grid min-h-44 place-items-center rounded-lg border border-white/8 bg-ink-900/40 px-4 text-center text-sm text-ink-subtle" role="status">
                        Sign-in activity is unavailable while the database check is failing.
                    </div>
                @elseif (! $signInChart['has_data'])
                    <div class="mt-5">
                        <x-empty-state
                            variant="no-results"
                            title="No sign-ins have been recorded in the past 14 days."
                            message="Recorded sign-in activity will appear here."
                            action-label="Open audit logs"
                            :action-url="route('super-admin.audit-logs')"
                        />
                    </div>
                @else
                    <div class="mt-4 overflow-x-auto rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300"
                        role="region" aria-label="14-day sign-in activity chart. Scroll horizontally to inspect dates." tabindex="0">
                        <svg class="block h-48 min-w-[38rem] w-full" viewBox="0 0 680 166" role="img" aria-labelledby="signin-chart-title signin-chart-description">
                            <title id="signin-chart-title">Successful and failed sign-ins by day</title>
                            <desc id="signin-chart-description">Daily sign-in totals for the last fourteen days. Values are also listed in the chart legend.</desc>
                            <defs>
                                <linearGradient id="successful-area" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stop-color="#34d399" stop-opacity=".16" />
                                    <stop offset="100%" stop-color="#34d399" stop-opacity="0" />
                                </linearGradient>
                                <linearGradient id="failed-area" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stop-color="#fb7185" stop-opacity=".12" />
                                    <stop offset="100%" stop-color="#fb7185" stop-opacity="0" />
                                </linearGradient>
                            </defs>
                            @foreach ($signInChart['ticks'] as $tick)
                                <line x1="38" y1="{{ $tick['y'] }}" x2="662" y2="{{ $tick['y'] }}" stroke="rgba(255,255,255,.09)" stroke-width="1" />
                                <text x="29" y="{{ (float) $tick['y'] + 4 }}" text-anchor="end" fill="#a59eb8" font-size="10">{{ $tick['value'] }}</text>
                            @endforeach
                            <path d="{{ $signInChart['successful_area'] }}" fill="url(#successful-area)" />
                            <path d="{{ $signInChart['failed_area'] }}" fill="url(#failed-area)" />
                            <path d="{{ $signInChart['successful_line'] }}" fill="none" stroke="#34d399" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="{{ $signInChart['failed_line'] }}" fill="none" stroke="#fb7185" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            @foreach ($signInChart['days'] as $index => $day)
                                @php $x = 38 + ((662 - 38) / 13 * $index); @endphp
                                <text x="{{ number_format($x, 2, '.', '') }}" y="151" text-anchor="middle" fill="#a59eb8" font-size="10">{{ $day['label'] }}</text>
                            @endforeach
                        </svg>
                    </div>
                @endif
            </article>

            <article class="min-w-0 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-4 sm:p-5">
                <div>
                    <h2 class="text-lg font-semibold text-ink-text">Accounts by role</h2>
                    <p class="mt-1 text-sm text-ink-subtle">Approved accounts only.</p>
                </div>

                @if (! $databaseAvailable)
                    <p class="mt-5 rounded-lg border border-white/8 bg-ink-900/40 p-4 text-sm text-ink-subtle" role="status">
                        Role counts are unavailable while the database check is failing.
                    </p>
                @elseif ($roleBreakdown->sum('count') === 0)
                    <div class="mt-5">
                        <x-empty-state
                            variant="no-results"
                            title="No approved accounts yet"
                            message="Approved accounts will appear in this breakdown."
                            action-label="Manage accounts"
                            :action-url="route('super-admin.accounts.index')"
                        />
                    </div>
                @else
                    @php $activeRoleTotal = $roleBreakdown->sum('count'); @endphp
                    <ol class="mt-5 space-y-4">
                        @foreach ($roleBreakdown as $role)
                            @php $share = $activeRoleTotal > 0 ? (int) round(($role['count'] / $activeRoleTotal) * 100) : 0; @endphp
                            <li>
                                <div class="mb-1.5 flex items-center justify-between gap-3 text-sm">
                                    <span class="text-ink-soft">{{ $role['label'] }}</span>
                                    <span class="tabular-nums text-ink-muted">{{ number_format($role['count']) }} <span class="text-xs text-ink-subtle">({{ $share }}%)</span></span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-white/10"
                                    role="progressbar"
                                    aria-label="{{ $role['label'] }} share of active accounts"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    aria-valuenow="{{ $share }}">
                                    <div class="h-full rounded-full bg-accent-400" style="width: {{ $share }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </article>
        </section>

        <section id="system-health" aria-labelledby="health-heading">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="health-heading" class="text-xl font-semibold tracking-tight text-ink-text">System health</h2>
                    <p class="mt-1 text-sm text-ink-subtle">Read-only checks run each time this page loads.</p>
                </div>
                <a href="{{ route('super-admin.settings') }}" class="text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4 hover:text-accent-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                    Review platform settings
                </a>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($health as $service => $item)
                    @php
                        $status = $item['status'];
                        $statusLabel = $statusLabels[$status] ?? \Illuminate\Support\Str::headline(str_replace('_', ' ', $status));
                        $statusClass = $statusClasses[$status] ?? 'border-white/10 bg-white/5 text-ink-soft';
                        $needsReview = in_array($status, ['missing', 'recent_failure', 'unavailable'], true);
                        $hasSettingsRoute = in_array($service, ['mailer', 'gemini', 'groq'], true);
                    @endphp
                    <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/75 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-medium text-ink-text">{{ $serviceLabels[$service] ?? ucfirst($service) }}</h3>
                            <span class="shrink-0 {{ $statusClass }}">
                                <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                {{ $statusLabel }}
                            </span>
                        </div>
                        <p class="mt-3 text-sm leading-5 text-ink-subtle">{{ $item['detail'] }}</p>
                        <p class="mt-3 text-xs text-ink-subtle">
                            Last checked
                            <time datetime="{{ $item['checked_at']->toIso8601String() }}" title="{{ $item['checked_at']->format('M j, Y g:i:s A T') }}">
                                {{ $item['checked_at']->diffForHumans() }}
                            </time>
                        </p>
                        <p class="mt-2 text-xs leading-5 text-ink-muted"><span class="font-medium text-ink-soft">Affects:</span> {{ $item['affects'] }}</p>
                        <p class="mt-1 text-xs leading-5 text-ink-muted"><span class="font-medium text-ink-soft">Next action:</span> {{ $item['next_action'] }}</p>
                        @if ($needsReview && $hasSettingsRoute)
                            <a href="{{ route('super-admin.settings') }}" class="mt-2 inline-flex min-h-11 items-center text-xs font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                                Review settings and rerun checks
                            </a>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <section id="audit-activity" class="grid gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(16rem,0.85fr)]" aria-label="Audit activity and actions">
            <article class="overflow-hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-4 sm:px-5">
                    <div>
                        <h2 class="font-semibold text-ink-text">Recent audit activity</h2>
                        <p class="mt-1 text-xs text-ink-subtle">Latest platform events, with sensitive values omitted.</p>
                    </div>
                    <a href="{{ route('super-admin.audit-logs') }}" class="text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4 hover:text-accent-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                        View all logs
                    </a>
                </div>

                @if (! $databaseAvailable)
                    <p class="px-4 py-8 text-sm text-ink-subtle sm:px-5" role="status">Audit activity is unavailable while the database check is failing.</p>
                @elseif ($recentAuditActivity->isEmpty())
                    <div class="p-4 sm:p-5">
                        <x-empty-state
                            variant="no-results"
                            title="No audit activity has been recorded yet."
                            message="Recorded account, access, and settings changes will appear here."
                            action-label="Open audit logs"
                            :action-url="route('super-admin.audit-logs')"
                        />
                    </div>
                @else
                    <ul class="divide-y divide-white/[0.07]" aria-label="Latest audit events">
                        @foreach ($recentAuditActivity as $activity)
                            <li class="flex min-h-14 items-center justify-between gap-3 px-4 py-3 sm:px-5">
                                <div class="min-w-0">
                                    <p class="truncate text-sm text-ink-text">
                                        <span class="font-medium">{{ $activity['label'] }}</span>
                                        <span class="text-ink-faint"> · </span>
                                        <span class="text-ink-subtle">{{ $activity['actor'] }}</span>
                                    </p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-xs {{ $activity['outcome'] === 'denied' ? 'text-rose-200' : 'text-emerald-200' }}">
                                        {{ ucfirst($activity['outcome']) }}
                                    </span>
                                    <time datetime="{{ $activity['created_at']?->toIso8601String() }}"
                                        title="{{ $activity['created_at']?->format('M j, Y g:i:s A T') }}"
                                        class="text-xs tabular-nums text-ink-subtle">
                                        {{ $activity['created_at']?->diffForHumans() ?? 'Time unavailable' }}
                                    </time>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>

            <aside class="rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-4 sm:p-5" aria-labelledby="quick-actions-heading">
                <h2 id="quick-actions-heading" class="font-semibold text-ink-text">Quick actions</h2>
                <div class="mt-4 grid gap-2">
                    <a href="{{ route('super-admin.accounts.index') }}" class="app-secondary-button flex min-h-11 items-center justify-between gap-3 px-3 text-sm">
                        Account governance
                        <span class="text-ink-subtle" aria-hidden="true">›</span>
                    </a>
                    <a href="{{ route('super-admin.settings') }}" class="app-secondary-button flex min-h-11 items-center justify-between gap-3 px-3 text-sm">
                        Platform settings
                        <span class="text-ink-subtle" aria-hidden="true">›</span>
                    </a>
                    <a href="{{ route('super-admin.audit-logs') }}" class="app-secondary-button flex min-h-11 items-center justify-between gap-3 px-3 text-sm">
                        Audit logs
                        <span class="text-ink-subtle" aria-hidden="true">›</span>
                    </a>
                </div>
            </aside>
        </section>
    </div>
</x-app-layout>
