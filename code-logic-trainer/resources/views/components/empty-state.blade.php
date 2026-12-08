@props([
    'variant' => 'first-quiz',
    'title' => null,
    'message' => null,
    'actionLabel' => null,
    'actionUrl' => null,
])

@php
    $copy = match ($variant) {
        'first-quiz' => [
            'title' => 'Your first quiz starts here',
            'message' => 'No completed quizzes yet. Pick a topic to begin.',
            'action' => 'Choose a topic',
            'url' => route('student.dashboard').'#topic',
        ],
        'empty-history' => [
            'title' => 'Your history starts with a quiz',
            'message' => 'Completed quizzes will appear here.',
            'action' => 'Start a quiz',
            'url' => route('student.dashboard').'#topic',
        ],
        'no-results' => [
            'title' => 'No matching attempts',
            'message' => 'No attempts match these filters.',
            'action' => 'Clear filters',
            'url' => route('student.history'),
        ],
        'all-done' => [
            'title' => 'All challenges complete',
            'message' => 'You have earned every available challenge badge.',
            'action' => 'Practice a topic',
            'url' => route('student.dashboard').'#topic',
        ],
        'no-live-quiz' => [
            'title' => 'No live quiz found',
            'message' => 'That code has no active quiz. Check it or ask your professor for a current code.',
            'action' => 'Try another code',
            'url' => '#quiz_code',
        ],
        'no-alerts' => [
            'title' => 'You are all caught up',
            'message' => 'You have no new notifications.',
            'action' => 'Go to practice',
            'url' => route('student.dashboard'),
        ],
        'offline' => [
            'title' => 'You are offline',
            'message' => 'Answers need a connection to be checked and saved. Reconnect before continuing.',
            'action' => 'Stay on this quiz',
            'url' => '#quiz-box',
        ],
        'no-participants' => [
            'title' => 'No participants yet',
            'message' => 'No students have joined this session. Share the join code to invite your class.',
            'action' => 'Review the join code',
            'url' => '#join-code',
        ],
        default => throw new InvalidArgumentException("Unsupported empty-state variant [{$variant}]."),
    };

    $title ??= $copy['title'];
    $message ??= $copy['message'];
    $actionLabel ??= $copy['action'];
    $actionUrl ??= $copy['url'];
@endphp

<section {{ $attributes->class(['app-empty-state', 'app-empty-state--'.$variant]) }} role="status" aria-live="polite">
    <svg class="app-empty-state-art" viewBox="0 0 80 64" fill="none" aria-hidden="true">
        <path d="M12 12.5h56a4 4 0 0 1 4 4v31a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4v-31a4 4 0 0 1 4-4Z" class="app-empty-state-frame" />
        <path d="M8.5 22h63" class="app-empty-state-line" />
        @switch($variant)
            @case('first-quiz')
                    <path d="M24 33h32M24 40h20" class="app-empty-state-line" />
                    <circle cx="55" cy="39" r="3" class="app-empty-state-spark" />
                @break
            @case('empty-history')
                    <path d="M23 43V36m11 7V29m11 14V34m11 9V26" class="app-empty-state-line" />
                    <circle cx="56" cy="25" r="3" class="app-empty-state-spark" />
                @break
            @case('no-results')
                    <circle cx="37" cy="35" r="10" class="app-empty-state-line" />
                    <path d="m44.5 42.5 8 8" class="app-empty-state-line" />
                    <circle cx="37" cy="35" r="2" class="app-empty-state-spark" />
                @break
            @case('all-done')
                    <path d="m27 36 8 8 18-19" class="app-empty-state-line" />
                    <circle cx="56" cy="29" r="3" class="app-empty-state-spark" />
                @break
            @case('no-live-quiz')
                    <path d="M24 31h9m-9 7h15m-15 7h8" class="app-empty-state-line" />
                    <circle cx="53" cy="38" r="3" class="app-empty-state-spark" />
                @break
            @case('no-alerts')
                    <path d="M29 43h22l-3-4v-8a8 8 0 0 0-16 0v8l-3 4Zm8 5a4 4 0 0 0 8 0" class="app-empty-state-line" />
                    <circle cx="54" cy="29" r="3" class="app-empty-state-spark" />
                @break
            @case('offline')
                    <path d="M28 42h24a7 7 0 0 0 0-14 11 11 0 0 0-20-2 8 8 0 0 0-4 16Z" class="app-empty-state-line" />
                    <path d="m37 32 8 8m0-8-8 8" class="app-empty-state-line" />
                    <circle cx="54" cy="29" r="3" class="app-empty-state-spark" />
                @break
                @case('no-participants')
                    <circle cx="32" cy="33" r="5" class="app-empty-state-line" />
                    <circle cx="49" cy="33" r="5" class="app-empty-state-line" />
                    <path d="M22 48c1-5 4-7 10-7s9 2 10 7m-1 0c1-5 4-7 8-7s7 2 9 7" class="app-empty-state-line" />
                    <circle cx="57" cy="27" r="3" class="app-empty-state-spark" />
                @break
        @endswitch
    </svg>

    <div class="app-empty-state-copy">
        <h2 class="app-empty-state-title">{{ $title }}</h2>
        <p class="app-empty-state-message">{{ $message }}</p>
        <a href="{{ $actionUrl }}" class="app-empty-state-action">{{ $actionLabel }}</a>
    </div>
</section>
