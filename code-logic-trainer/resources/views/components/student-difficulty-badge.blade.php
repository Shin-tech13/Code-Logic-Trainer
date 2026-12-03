@props(['level' => 'intermediate'])

@php
    $level = in_array($level, ['beginner', 'intermediate', 'advanced', 'expert'], true)
        ? $level
        : 'intermediate';
    $steps = [
        'beginner' => 1,
        'intermediate' => 2,
        'advanced' => 3,
        'expert' => 4,
    ];
@endphp

<span class="student-difficulty-badge app-filter-chip inline-flex items-center gap-2">
    <span class="student-difficulty-bars" aria-hidden="true">
        @for ($bar = 1; $bar <= 4; $bar++)
            <span class="{{ $bar <= $steps[$level] ? 'is-filled' : '' }}"></span>
        @endfor
    </span>
    <span>{{ ucfirst($level) }} difficulty</span>
</span>
