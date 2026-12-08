@forelse ($events as $event)
    <tr id="audit-event-{{ $event['id'] }}" class="align-top transition-colors duration-quick hover:bg-white/[0.025]">
        <td class="whitespace-nowrap px-3 py-3.5 font-mono text-xs tabular-nums text-ink-soft sm:px-4">
            <time datetime="{{ $event['timestamp_iso'] }}">{{ $event['timestamp'] }}</time>
        </td>
        <td class="max-w-44 px-3 py-3.5 sm:px-4">
            <span class="block truncate text-sm font-medium text-ink-text">{{ $event['actor_name'] }}</span>
            @if ($event['actor_role'])
                <span class="mt-0.5 block text-xs text-ink-subtle">{{ str_replace('_', ' ', $event['actor_role']) }}</span>
            @endif
        </td>
        <td class="whitespace-nowrap px-3 py-3.5 text-sm text-ink-soft sm:px-4">{{ $event['target'] }}</td>
        <td class="px-3 py-3.5 sm:px-4">
            <span class="block whitespace-nowrap font-mono text-xs text-ink-text">{{ $event['action'] }}</span>
            <span class="mt-1 inline-flex items-center gap-2 text-xs {{ $event['outcome_tone'] === 'success' ? 'text-emerald-200' : ($event['outcome_tone'] === 'failure' ? 'text-rose-200' : 'text-ink-muted') }}">
                <span class="size-1.5 rounded-full {{ $event['outcome_tone'] === 'success' ? 'bg-emerald-400' : ($event['outcome_tone'] === 'failure' ? 'bg-rose-400' : 'bg-ink-faint') }}" aria-hidden="true"></span>
                {{ $event['outcome'] }}
            </span>
        </td>
        <td class="min-w-[19rem] max-w-[32rem] px-3 py-3.5 sm:px-4">
            <div class="space-y-1.5">
                <div>
                    <p class="text-sm font-medium text-ink-text">{{ $event['field_title'] }}</p>
                    @if ($event['field_key'])
                        <code class="mt-0.5 block font-mono text-[11px] text-ink-faint">{{ $event['field_key'] }}</code>
                    @endif
                </div>

                @if ($event['has_transition'])
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="inline-flex min-h-6 items-center rounded-md border border-white/10 bg-ink-900/80 px-2 font-mono text-[11px] text-ink-soft">{{ $event['before'] }}</span>
                        <span class="text-xs text-ink-faint" aria-label="changed to">&rarr;</span>
                        <span class="inline-flex min-h-6 items-center rounded-md border border-white/10 bg-ink-900/80 px-2 font-mono text-[11px] text-ink-soft">{{ $event['after'] }}</span>
                        @if ($event['no_change'])
                            <span class="ml-1 text-[11px] text-ink-faint">No change</span>
                        @endif
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-0.5">
                    <details data-audit-detail class="group" @toggle="syncExpandedState()">
                        <summary class="flex min-h-7 cursor-pointer list-none items-center gap-1 text-xs text-ink-muted underline decoration-white/20 underline-offset-2 transition-colors duration-quick hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300 [&::-webkit-details-marker]:hidden">
                            <svg class="size-3.5 shrink-0 transition-transform duration-quick group-open:rotate-90 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="m6 3.5 4.5 4.5L6 12.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            Details
                        </summary>
                        <dl class="mt-2 grid gap-x-4 gap-y-1.5 rounded-lg border border-white/[0.08] bg-ink-900/55 p-3 text-xs sm:grid-cols-[minmax(6rem,auto)_1fr]">
                            @foreach ($event['details'] as $detail)
                                <dt class="text-ink-subtle">{{ $detail['label'] }}</dt>
                                <dd class="min-w-0 break-words font-mono text-ink-soft">{{ $detail['value'] }}</dd>
                            @endforeach
                            @if ($event['ip_address'])
                                <dt class="text-ink-subtle">IP address</dt>
                                <dd class="min-w-0 break-all font-mono text-ink-soft">{{ $event['ip_address'] }}</dd>
                            @endif
                            @if ($event['details'] === [] && ! $event['ip_address'])
                                <dt class="text-ink-subtle">Context</dt>
                                <dd class="text-ink-muted">No additional context was recorded.</dd>
                            @endif
                        </dl>
                    </details>

                    <details data-audit-raw class="group">
                        <summary class="flex min-h-7 cursor-pointer list-none items-center gap-1 text-xs text-ink-faint underline decoration-white/15 underline-offset-2 transition-colors duration-quick hover:text-ink-muted focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300 [&::-webkit-details-marker]:hidden">
                            <svg class="size-3.5 shrink-0 transition-transform duration-quick group-open:rotate-90 motion-reduce:transition-none" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="m6 3.5 4.5 4.5L6 12.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            Raw payload
                        </summary>
                        <pre class="mt-2 max-h-56 overflow-auto rounded-lg border border-white/[0.07] bg-ink-950/70 p-3 font-mono text-[11px] leading-5 text-ink-faint [scrollbar-gutter:stable]" role="region" aria-label="Redacted raw audit metadata" tabindex="0">{{ $event['raw_payload'] }}</pre>
                    </details>
                </div>
            </div>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="5" class="px-5 py-14 text-center">
            <x-empty-state
                variant="no-results"
                :title="$hasActiveFilters ? 'No audit events match these filters.' : 'No audit events have been recorded yet.'"
                :message="$hasActiveFilters ? 'Adjust a filter or clear all filters to review every event.' : 'Recorded account, access, and settings changes will appear here.'"
                :action-label="$hasActiveFilters ? 'Clear filters' : 'Open system overview'"
                :action-url="$hasActiveFilters ? route('super-admin.audit-logs') : route('super-admin.dashboard')"
            />
        </td>
    </tr>
@endforelse
