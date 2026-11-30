<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-7">
        <header class="flex flex-col gap-4 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-accent-200">Platform governance</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text">System overview</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">Read-only service health and account totals. Provider credentials are never displayed here.</p>
            </div>
            <a href="{{ route('super-admin.accounts.index') }}" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Manage accounts</a>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">{{ session('status') }}</div>
        @endif

        <section class="grid gap-3 sm:grid-cols-3" aria-label="Platform account totals">
            <div class="app-glass-panel p-5">
                <p class="text-sm text-ink-subtle">Active accounts</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-ink-text">{{ $counts['active_accounts'] === null ? 'Unavailable' : number_format($counts['active_accounts']) }}</p>
            </div>
            <div class="app-glass-panel p-5">
                <p class="text-sm text-ink-subtle">Administrators</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-ink-text">{{ $counts['admins'] === null ? 'Unavailable' : number_format($counts['admins']) }}</p>
            </div>
            <div class="app-glass-panel p-5">
                <p class="text-sm text-ink-subtle">Suspended accounts</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums text-ink-text">{{ $counts['suspended_accounts'] === null ? 'Unavailable' : number_format($counts['suspended_accounts']) }}</p>
                <p class="mt-2 text-xs text-ink-subtle">
                    @if ($counts['active_super_admins'] === null)
                        Active super admin count unavailable while the database is offline.
                    @else
                        {{ $counts['active_super_admins'] }} active super admin{{ $counts['active_super_admins'] === 1 ? '' : 's' }}; the last is protected.
                    @endif
                </p>
            </div>
        </section>

        <section aria-labelledby="health-heading">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="health-heading" class="text-xl font-semibold tracking-tight text-ink-text">System health</h2>
                    <p class="mt-1 text-sm text-ink-subtle">Availability checks run when this page loads.</p>
                </div>
                <a href="{{ route('super-admin.settings') }}" class="text-sm font-medium text-accent-200 underline decoration-accent-300/30 underline-offset-4 hover:text-accent-100">Review platform settings</a>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($health as $service => $item)
                    @php
                        $healthColor = match ($item['status']) {
                            'ready', 'configured' => 'text-emerald-200',
                            'recent_failure', 'unavailable', 'missing' => 'text-amber-200',
                            'disabled' => 'text-ink-muted',
                            default => 'text-ink-soft',
                        };
                    @endphp
                    <article class="app-glass-panel flex min-h-32 flex-col justify-between p-5">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="font-semibold capitalize text-ink-text">{{ $service }}</h3>
                            <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-xs font-medium {{ $healthColor }}">{{ str_replace('_', ' ', $item['status']) }}</span>
                        </div>
                        <p class="mt-5 text-sm leading-5 text-ink-subtle">{{ $item['detail'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <nav class="flex flex-wrap gap-2 border-t border-white/10 pt-5" aria-label="Governance sections">
            <a href="{{ route('super-admin.accounts.index') }}" class="app-secondary-button inline-flex min-h-10 items-center px-4 text-sm">Account governance</a>
            <a href="{{ route('super-admin.settings') }}" class="app-secondary-button inline-flex min-h-10 items-center px-4 text-sm">Platform settings</a>
            <a href="{{ route('super-admin.audit-logs') }}" class="app-secondary-button inline-flex min-h-10 items-center px-4 text-sm">Audit logs</a>
        </nav>
    </div>
</x-app-layout>
