<x-app-layout>
    @php
        $outcomeOptions = [
            ['value' => '', 'label' => 'All outcomes'],
            ['value' => 'success', 'label' => 'Success'],
            ['value' => 'denied', 'label' => 'Denied'],
        ];
    @endphp
    <div class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-col gap-3 border-b border-white/10 pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold tracking-[0.12em] text-ink-subtle">PLATFORM GOVERNANCE</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text">Audit logs</h1>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">Append-only records of role, access, settings, and recovery changes. Sensitive values are redacted.</p>
            </div>
            <a href="{{ route('super-admin.dashboard') }}" class="app-secondary-button inline-flex min-h-10 items-center justify-center px-4 text-sm">System overview</a>
        </header>

        <form method="GET" action="{{ route('super-admin.audit-logs') }}" class="grid gap-4 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-5 lg:items-end">
            <div>
                <label for="action" class="auth-label">Action</label>
                <input id="action" name="action" value="{{ request('action') }}" class="auth-input mt-2 block w-full" placeholder="role.changed">
            </div>
            <div>
                <label for="outcome" class="auth-label">Outcome</label>
                <x-searchable-select id="outcome" name="outcome" :options="$outcomeOptions" :value="request('outcome', '')" placeholder="All outcomes" search-placeholder="Search outcomes" class="mt-2" />
            </div>
            <div>
                <label for="from" class="auth-label">From</label>
                <input id="from" type="date" name="from" value="{{ request('from') }}" class="auth-input mt-2 block w-full">
            </div>
            <div>
                <label for="to" class="auth-label">To</label>
                <input id="to" type="date" name="to" value="{{ request('to') }}" class="auth-input mt-2 block w-full">
            </div>
            <button type="submit" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">Filter log</button>
        </form>

        <section class="overflow-hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75" aria-label="Audit event records">
            <div class="flex items-center justify-between gap-3 border-b border-white/10 px-5 py-4">
                <h2 class="font-semibold text-ink-text">Recorded events</h2>
                <p class="text-sm text-ink-subtle">{{ number_format($logs->total()) }} events</p>
            </div>
            <div class="overflow-x-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400" role="region" aria-label="Audit log table. Scroll horizontally to view event details." tabindex="0">
                <table class="w-full min-w-[1050px] border-collapse text-left">
                    <thead class="bg-white/[0.035]">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Timestamp</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Actor</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Target</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Action / outcome</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Metadata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.08]">
                        @forelse ($logs as $log)
                            <tr class="align-top transition-colors duration-quick hover:bg-white/[0.025]">
                                <td class="whitespace-nowrap px-5 py-4 text-sm tabular-nums text-ink-soft">{{ $log->created_at?->format('Y-m-d H:i:s') ?? '—' }}</td>
                                <td class="px-5 py-4 text-sm text-ink-soft">
                                    @if ($log->actor)
                                        <span class="block font-medium text-ink-text">{{ $log->actor->name }}</span>
                                        <span class="text-xs text-ink-subtle">{{ $log->actor->role }}</span>
                                    @else
                                        <span class="text-ink-subtle">System / removed account</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-sm text-ink-soft">
                                    {{ $log->target_type ? class_basename($log->target_type) : 'Platform' }}
                                    @if ($log->target_id)<span class="font-mono text-xs text-ink-subtle"> #{{ $log->target_id }}</span>@endif
                                </td>
                                <td class="px-5 py-4">
                                    <span class="block font-mono text-sm text-ink-text">{{ $log->action }}</span>
                                    <span class="mt-1 inline-flex items-center gap-2 text-xs {{ $log->outcome === 'denied' ? 'text-rose-200' : 'text-emerald-200' }}">
                                        <span class="size-1.5 rounded-full {{ $log->outcome === 'denied' ? 'bg-rose-400' : 'bg-emerald-400' }}" aria-hidden="true"></span>
                                        {{ ucfirst($log->outcome) }}
                                    </span>
                                </td>
                                <td class="max-w-[30rem] px-5 py-4">
                                    <pre class="whitespace-pre-wrap break-words font-mono text-xs leading-5 text-ink-subtle">{{ json_encode($log->metadata ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-12 text-center text-sm text-ink-subtle">No audit events match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <div class="border-t border-white/10 px-5 py-4">{{ $logs->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
