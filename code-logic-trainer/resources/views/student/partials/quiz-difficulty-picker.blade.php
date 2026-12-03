@php
    $difficultySteps = [
        'beginner' => 1,
        'intermediate' => 2,
        'advanced' => 3,
        'expert' => 4,
    ];
@endphp

<fieldset>
    <legend class="student-dashboard-field-label">Difficulty</legend>
    <div class="mt-2 grid grid-cols-2 gap-2 xl:grid-cols-4" role="radiogroup" aria-label="Quiz difficulty">
        @foreach (config('ai.quiz_difficulties') as $level => $settings)
            @php $step = $difficultySteps[$level] ?? 1; @endphp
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
                <span class="student-difficulty-chip flex min-h-11 items-center justify-center gap-2 rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-2 text-sm font-medium text-ink-muted peer-checked:border-accent-300/70 peer-checked:bg-accent-500/12 peer-checked:font-semibold peer-checked:text-accent-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300">
                    <span class="student-difficulty-bars" aria-hidden="true">
                        @for ($bar = 1; $bar <= 4; $bar++)
                            <span class="{{ $bar <= $step ? 'is-filled' : '' }}"></span>
                        @endfor
                    </span>
                    <span>{{ ucfirst($level) }}</span>
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
