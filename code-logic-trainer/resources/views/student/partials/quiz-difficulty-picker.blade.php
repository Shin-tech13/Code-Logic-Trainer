@php
    $difficultyColors = [
        'beginner' => 'peer-checked:border-emerald-300/40 peer-checked:bg-emerald-300/10 peer-checked:text-emerald-100',
        'intermediate' => 'peer-checked:border-accent-300/40 peer-checked:bg-accent-300/10 peer-checked:text-accent-100',
        'advanced' => 'peer-checked:border-amber-300/40 peer-checked:bg-amber-300/10 peer-checked:text-amber-100',
        'expert' => 'peer-checked:border-rose-300/40 peer-checked:bg-rose-300/10 peer-checked:text-rose-100',
    ];
@endphp

<fieldset>
    <legend class="student-dashboard-field-label">Difficulty</legend>
    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Quiz difficulty">
        @foreach (config('ai.quiz_difficulties') as $level => $settings)
            <label for="{{ $idPrefix }}-difficulty-{{ $level }}" class="block cursor-pointer">
                <input
                    id="{{ $idPrefix }}-difficulty-{{ $level }}"
                    type="radio"
                    name="difficulty"
                    value="{{ $level }}"
                    x-model="{{ $model }}"
                    @change="rememberDifficulty"
                    @checked($level === 'intermediate')
                    class="peer sr-only"
                >
                <span class="flex min-h-11 items-center justify-center gap-1.5 rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-2 text-sm font-medium text-ink-muted transition-colors peer-checked:font-semibold peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300 {{ $difficultyColors[$level] }}">
                    <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        @if ($level === 'beginner')
                            <path d="M15.5 4.5c-5.8 0-9 2.2-9 6.2a4.8 4.8 0 0 0 4.8 4.8c4 0 6.2-3.2 6.2-9v-2h-2Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                            <path d="m5 15 7-7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                        @elseif ($level === 'intermediate')
                            <circle cx="10" cy="10" r="7" stroke="currentColor" stroke-width="1.4" />
                            <path d="M10 6v4l2.5 1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                        @elseif ($level === 'advanced')
                            <path d="M4 15.5 8 11l2.5 2 5.5-6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M12.5 7H16v3.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        @else
                            <path d="m10 2.5 1.8 5.7 5.7 1.8-5.7 1.8-1.8 5.7-1.8-5.7-5.7-1.8 5.7-1.8L10 2.5Z" stroke="currentColor" stroke-width="1.35" stroke-linejoin="round" />
                        @endif
                    </svg>
                    {{ ucfirst($level) }}
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
