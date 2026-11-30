<x-app-layout>
    @php
        $outcomeOptions = [
            '' => 'All outcomes',
            'success' => 'Success',
            'denied' => 'Failed',
        ];
        $showingCount = $logs->currentPage() === 1
            ? $logs->count()
            : ($logs->lastItem() ?? 0);
    @endphp

    <div
        class="mx-auto max-w-7xl space-y-5"
        x-data="{
            expandedAll: false,
            loadingMore: false,
            loadError: '',
            showing: @js($showingCount),
            total: @js($logs->total()),
            currentPage: @js($logs->currentPage()),
            nextPageUrl: @js($logs->currentPage() === 1 ? $logs->nextPageUrl() : null),
            toggleAll() {
                const details = [...this.$refs.rows.querySelectorAll('details[data-audit-detail]')];
                const shouldExpand = details.some(detail => !detail.open);
                details.forEach(detail => detail.open = shouldExpand);
                this.expandedAll = shouldExpand;
            },
            syncExpandedState() {
                const details = [...this.$refs.rows.querySelectorAll('details[data-audit-detail]')];
                this.expandedAll = details.length > 0 && details.every(detail => detail.open);
            },
            async loadMore() {
                if (!this.nextPageUrl || this.loadingMore) return;
                this.loadingMore = true;
                this.loadError = '';

                try {
                    const response = await fetch(this.nextPageUrl, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) throw new Error('Audit events could not be loaded.');

                    const payload = await response.json();
                    if (typeof payload.html !== 'string' || typeof payload.nextPageUrl === 'undefined') {
                        throw new Error('The audit response was incomplete.');
                    }

                    this.$refs.rows.insertAdjacentHTML('beforeend', payload.html);
                    this.showing = payload.showing;
                    this.total = payload.total;
                    this.nextPageUrl = payload.nextPageUrl;

                    this.$nextTick(() => {
                        if (this.expandedAll) {
                            this.$refs.rows.querySelectorAll('details[data-audit-detail]').forEach(detail => detail.open = true);
                        }
                    });
                } catch (error) {
                    this.loadError = 'Could not load more events. Try again.';
                } finally {
                    this.loadingMore = false;
                }
            },
        }"
    >
        <header class="flex flex-col gap-3 border-b border-white/10 pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-[11px] font-semibold tracking-[0.12em] text-ink-subtle">PLATFORM GOVERNANCE</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-text sm:text-3xl">Audit logs</h1>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">Append-only records of role, access, settings, and recovery changes. Sensitive values are redacted.</p>
            </div>
            <a href="{{ route('super-admin.dashboard') }}" class="app-secondary-button inline-flex min-h-11 shrink-0 items-center justify-center px-4 text-sm">
                System overview
            </a>
        </header>

        <form method="GET" action="{{ route('super-admin.audit-logs') }}" class="grid gap-3 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[minmax(12rem,1.35fr)_minmax(10rem,1fr)_minmax(9rem,1fr)_minmax(9rem,1fr)_auto] lg:items-end">
            <div>
                <label for="action" class="auth-label">Action</label>
                <input id="action" name="action" type="text" maxlength="100" value="{{ $filters['action'] ?? '' }}" class="auth-input mt-1.5 block min-h-11 w-full text-base sm:text-sm" placeholder="role.changed">
            </div>
            <div>
                <label for="outcome" class="auth-label">Outcome</label>
                <select id="outcome" name="outcome" class="auth-input mt-1.5 block min-h-11 w-full text-base sm:text-sm">
                    @foreach ($outcomeOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['outcome'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="from" class="auth-label">From</label>
                <input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" @if (! empty($filters['to'])) max="{{ $filters['to'] }}" @endif class="auth-input mt-1.5 block min-h-11 w-full text-base sm:text-sm">
            </div>
            <div>
                <label for="to" class="auth-label">To</label>
                <input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" @if (! empty($filters['from'])) min="{{ $filters['from'] }}" @endif class="auth-input mt-1.5 block min-h-11 w-full text-base sm:text-sm">
            </div>
            <div class="flex flex-wrap items-center gap-3 lg:justify-end">
                <button type="submit" class="app-secondary-button inline-flex min-h-11 items-center justify-center gap-2 px-4 text-sm font-medium">
                    <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="M3 4h14l-5.5 6.3v4.4l-3 1.5v-5.9L3 4Z" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    Filter log
                </button>
                @if ($hasActiveFilters)
                    <a href="{{ route('super-admin.audit-logs') }}" class="min-h-11 inline-flex items-center text-sm text-ink-muted underline decoration-white/20 underline-offset-4 transition-colors duration-quick hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300">
                        Clear filters
                    </a>
                @endif
            </div>
        </form>

        <section class="overflow-hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75" aria-label="Audit event records">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-3.5 sm:px-5">
                <h2 class="text-sm font-semibold text-ink-text">Recorded events</h2>
                <div class="flex items-center gap-3">
                    @if ($logs->total() > 0)
                        <button
                            type="button"
                            @click="toggleAll()"
                            :aria-pressed="expandedAll.toString()"
                            class="app-secondary-button inline-flex min-h-9 items-center gap-1.5 px-3 text-xs"
                        >
                            <svg class="size-3.5 transition-transform duration-quick motion-reduce:transition-none" :class="expandedAll ? 'rotate-180' : ''" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="m3.5 6 4.5 4.5L12.5 6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span x-text="expandedAll ? 'Collapse all' : 'Expand all'">Expand all</span>
                        </button>
                    @endif
                    <p class="text-xs tabular-nums text-ink-subtle">
                        <span class="font-medium text-ink-soft">{{ number_format($logs->total()) }}</span>
                        {{ $logs->total() === 1 ? 'event' : 'events' }}
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto [scrollbar-gutter:stable] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-accent-300" role="region" aria-label="Audit log table. Scroll horizontally to view event details." tabindex="0">
                <table class="w-full min-w-[980px] border-collapse text-left">
                    <thead class="sticky top-0 z-10 bg-ink-800">
                        <tr>
                            <th scope="col" class="px-3 py-2.5 text-xs font-medium text-ink-muted sm:px-4">Timestamp</th>
                            <th scope="col" class="px-3 py-2.5 text-xs font-medium text-ink-muted sm:px-4">Actor</th>
                            <th scope="col" class="px-3 py-2.5 text-xs font-medium text-ink-muted sm:px-4">Target</th>
                            <th scope="col" class="px-3 py-2.5 text-xs font-medium text-ink-muted sm:px-4">Action / outcome</th>
                            <th scope="col" class="px-3 py-2.5 text-xs font-medium text-ink-muted sm:px-4">Metadata</th>
                        </tr>
                    </thead>
                    <tbody id="audit-log-rows" x-ref="rows" class="divide-y divide-white/[0.08]">
                        @include('super-admin.partials.audit-log-rows', ['events' => $logs->getCollection()])
                    </tbody>
                </table>
            </div>

            <footer class="flex flex-col gap-3 border-t border-white/10 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <p class="text-xs tabular-nums text-ink-subtle" aria-live="polite">
                    @if ($logs->currentPage() === 1)
                        <span x-show="currentPage === 1" x-text="'Showing ' + showing + ' of ' + total + ' events">Showing {{ $logs->count() }} of {{ number_format($logs->total()) }} events</span>
                    @else
                        Showing {{ $logs->firstItem() ?? 0 }}&ndash;{{ $logs->lastItem() ?? 0 }} of {{ number_format($logs->total()) }} events
                    @endif
                </p>
                <div class="flex flex-col items-start gap-2 sm:items-end">
                    @if ($logs->hasMorePages())
                        <a
                            href="{{ $logs->nextPageUrl() }}"
                            @if ($logs->currentPage() === 1) @click.prevent="loadMore()" @endif
                            x-show="nextPageUrl"
                            :href="nextPageUrl || '#'"
                            :aria-disabled="loadingMore ? 'true' : 'false'"
                            :aria-busy="loadingMore.toString()"
                            :class="loadingMore ? 'cursor-wait opacity-70' : ''"
                            class="app-secondary-button inline-flex min-h-10 items-center justify-center gap-2 px-3 text-xs"
                        >
                            <svg x-show="!loadingMore" class="size-3.5" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="M8 3v10m0 0 4-4m-4 4L4 9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <span x-text="loadingMore ? 'Loading events…' : 'Load more events'">Load more events</span>
                        </a>
                    @endif
                    <p x-show="loadError" x-cloak x-text="loadError" class="text-xs text-rose-200" role="alert"></p>
                </div>
            </footer>
        </section>
    </div>
</x-app-layout>
