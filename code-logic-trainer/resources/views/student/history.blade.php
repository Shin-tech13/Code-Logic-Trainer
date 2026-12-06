<x-app-layout>
    @php
        $hasDateFilter = ! empty($filters['date_from']) || ! empty($filters['date_to']);
        $hasActiveFilters = $hasDateFilter || ! empty($filters['type']) || ! empty($filters['difficulty']);
        $lastSevenStart = now()->subDays(6)->toDateString();
        $today = now()->toDateString();
        $isLastSevenDays = ($filters['date_from'] ?? '') === $lastSevenStart
            && ($filters['date_to'] ?? '') === $today;
        $historyByDay = $history->getCollection()->groupBy(
            fn (array $attempt) => $attempt['taken_at']?->format('Y-m-d') ?? 'unknown',
        );
        $trendTarget = 5;
        $trendCount = (int) $overallSummary->attempts;
        $trendRemaining = max(0, $trendTarget - $trendCount);
        $scoreRatio = $trendTarget > 0 ? min(100, ($trendCount / $trendTarget) * 100) : 0;
    @endphp

    <div class="student-history-page history-shell auth-shell relative isolate min-h-[calc(100vh-4rem)] px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <main class="relative z-10 mx-auto max-w-6xl space-y-8">
            <header class="space-y-2">
                <h1 class="text-3xl font-semibold tracking-tight text-ink-text sm:text-4xl">Quiz history</h1>
                <p class="max-w-2xl text-sm leading-6 text-ink-subtle">A record of your self-study quizzes and live class assessments.</p>
            </header>

            <section class="app-glass-panel overflow-hidden" aria-label="History summary">
                <dl class="grid grid-cols-2 divide-x divide-y divide-white/10 sm:grid-cols-4 sm:divide-y-0">
                    <div class="min-w-0 p-4 sm:p-5">
                        <dt class="text-sm text-ink-muted">Attempts</dt>
                        <dd class="mt-2 font-mono text-2xl tabular-nums text-ink-text">{{ number_format((int) $summary->attempts) }}</dd>
                        <p class="mt-1 text-xs text-ink-faint">Matching this view</p>
                    </div>
                    <div class="min-w-0 p-4 sm:p-5">
                        <dt class="text-sm text-ink-muted">Best score</dt>
                        <dd class="mt-2 font-mono text-2xl tabular-nums text-ink-text">
                            {{ $summary->best_score === null ? '—' : number_format((float) $summary->best_score, 1).'%' }}
                        </dd>
                        <p class="mt-1 text-xs text-ink-faint">Across matching attempts</p>
                    </div>
                    <div class="min-w-0 p-4 sm:p-5">
                        <dt class="text-sm text-ink-muted">Average score</dt>
                        <dd class="mt-2 font-mono text-2xl tabular-nums text-ink-text">
                            {{ $summary->average_score === null ? '—' : number_format((float) $summary->average_score, 1).'%' }}
                        </dd>
                        @if ($weeklyDelta !== null)
                            <p class="mt-1 text-xs {{ $weeklyDelta > 0 ? 'text-emerald-300' : ($weeklyDelta < 0 ? 'text-ink-muted' : 'text-ink-faint') }}">
                                @if ($weeklyDelta > 0)
                                    Up {{ number_format(abs($weeklyDelta), 1) }} pp vs prior 7 days
                                @elseif ($weeklyDelta < 0)
                                    Down {{ number_format(abs($weeklyDelta), 1) }} pp vs prior 7 days
                                @else
                                    No change vs prior 7 days
                                @endif
                            </p>
                        @else
                            <p class="mt-1 text-xs text-ink-faint">Across matching attempts</p>
                        @endif
                    </div>
                    <div class="min-w-0 p-4 sm:p-5">
                        <dt class="text-sm text-ink-muted">NODE earned</dt>
                        <dd class="mt-2 font-mono text-2xl tabular-nums text-reward-gold">
                            {{ (int) $summary->reward_records === 0 && (int) $summary->attempts > 0 ? '—' : number_format((int) $summary->total_node) }}
                        </dd>
                        <p class="mt-1 text-xs text-ink-faint">
                            @if ((int) $summary->reward_records === 0 && (int) $summary->attempts > 0)
                                Reward history unavailable
                            @elseif ((int) $summary->reward_records < (int) $summary->attempts)
                                Recorded for {{ number_format((int) $summary->reward_records) }} of {{ number_format((int) $summary->attempts) }} attempts
                            @else
                                Across matching attempts
                            @endif
                        </p>
                    </div>
                </dl>
            </section>

            @if ($trendCount > 0 && $trendRemaining > 0)
                <section class="flex flex-col gap-3 border-s-2 border-accent-300/50 ps-4 sm:flex-row sm:items-center sm:justify-between" aria-label="Trend availability">
                    <div>
                        <h2 class="text-sm font-medium text-ink-text">Complete {{ $trendRemaining }} more {{ \Illuminate\Support\Str::plural('quiz', $trendRemaining) }} to unlock your trend</h2>
                        <p class="mt-1 text-sm text-ink-subtle">A few more results will make your score direction clearer</p>
                    </div>
                    <div class="w-full max-w-48" role="progressbar" aria-label="Quizzes completed toward trend" aria-valuemin="0" aria-valuemax="{{ $trendTarget }}" aria-valuenow="{{ min($trendCount, $trendTarget) }}">
                        <div class="h-1.5 overflow-hidden rounded-full bg-ink-700">
                            <div class="h-full rounded-full bg-accent-300" style="width: {{ $scoreRatio }}%"></div>
                        </div>
                        <p class="mt-1.5 text-end font-mono text-xs tabular-nums text-ink-faint">{{ min($trendCount, $trendTarget) }} / {{ $trendTarget }}</p>
                    </div>
                </section>
            @endif

            <section class="space-y-3" aria-label="History filters" x-data="{ customDates: @js($hasDateFilter) }">
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        href="{{ route('student.history', array_filter(['date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null, 'difficulty' => $filters['difficulty'] ?? null])) }}"
                        @if (empty($filters['type'])) aria-current="page" @endif
                        class="inline-flex min-h-9 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 {{ empty($filters['type']) ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text' }}"
                    >All</a>
                    <a
                        href="{{ route('student.history', array_filter(['type' => 'self_study', 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null, 'difficulty' => $filters['difficulty'] ?? null])) }}"
                        @if (($filters['type'] ?? '') === 'self_study') aria-current="page" @endif
                        class="inline-flex min-h-9 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 {{ ($filters['type'] ?? '') === 'self_study' ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text' }}"
                    >Self-study</a>
                    <a
                        href="{{ route('student.history', array_filter(['type' => 'live', 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null, 'difficulty' => $filters['difficulty'] ?? null])) }}"
                        @if (($filters['type'] ?? '') === 'live') aria-current="page" @endif
                        class="inline-flex min-h-9 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 {{ ($filters['type'] ?? '') === 'live' ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text' }}"
                    >Live</a>
                </div>

                <details class="rounded-[var(--radius-control)] border border-white/10 bg-ink-850/50" @if ($hasDateFilter || ! empty($filters['difficulty'])) open @endif>
                    <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-3 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                        <span class="font-medium text-ink-text">Refine attempts</span>
                        <span class="text-ink-subtle">Date and difficulty</span>
                    </summary>
                    <div class="space-y-3 border-t border-white/10 p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <a
                                href="{{ route('student.history', array_filter(['type' => $filters['type'] ?? null, 'date_from' => $lastSevenStart, 'date_to' => $today, 'difficulty' => $filters['difficulty'] ?? null])) }}"
                                @if ($isLastSevenDays) aria-current="page" @endif
                                class="inline-flex min-h-9 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 {{ $isLastSevenDays ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text' }}"
                            >Last 7 days</a>
                            <button
                                type="button"
                                @click="customDates = !customDates"
                                :aria-expanded="customDates.toString()"
                                aria-controls="history-custom-dates"
                                class="inline-flex min-h-11 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300"
                                :class="customDates ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text'"
                            >Custom dates</button>
                            @if ($hasActiveFilters)
                                <a href="{{ route('student.history') }}" class="inline-flex min-h-11 items-center px-2 text-sm text-ink-subtle underline decoration-white/20 underline-offset-4 hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Clear filters</a>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2" aria-label="Filter by quiz difficulty">
                            @foreach (['all' => 'All difficulties', 'beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced', 'expert' => 'Expert'] as $difficultyValue => $difficultyLabel)
                                @php
                                    $selectedDifficulty = $difficultyValue === 'all' ? null : $difficultyValue;
                                    $difficultyFilters = array_filter([
                                        'type' => $filters['type'] ?? null,
                                        'date_from' => $filters['date_from'] ?? null,
                                        'date_to' => $filters['date_to'] ?? null,
                                        'difficulty' => $selectedDifficulty,
                                    ]);
                                    $isDifficultySelected = ($filters['difficulty'] ?? null) === $selectedDifficulty;
                                @endphp
                                <a
                                    href="{{ route('student.history', $difficultyFilters) }}"
                                    @if ($isDifficultySelected) aria-current="page" @endif
                                    class="inline-flex min-h-11 items-center rounded-[var(--radius-control)] border px-3 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 {{ $isDifficultySelected ? 'border-ink-650 bg-ink-700 text-ink-text' : 'border-white/10 bg-ink-850 text-ink-muted hover:bg-ink-800 hover:text-ink-text' }}"
                                >{{ $difficultyLabel }}</a>
                            @endforeach
                        </div>

                        <form
                            id="history-custom-dates"
                            method="GET"
                            action="{{ route('student.history') }}"
                            x-show="customDates"
                            x-cloak
                            class="grid gap-3 rounded-[var(--radius-panel)] border border-white/10 bg-ink-850 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        >
                            @if (! empty($filters['type']))
                                <input type="hidden" name="type" value="{{ $filters['type'] }}">
                            @endif
                            @if (! empty($filters['difficulty']))
                                <input type="hidden" name="difficulty" value="{{ $filters['difficulty'] }}">
                            @endif
                            <div>
                                <label for="history-date-from" class="auth-label">From date</label>
                                <input id="history-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="auth-input mt-2">
                                <x-input-error :messages="$errors->get('date_from')" class="mt-2" />
                            </div>
                            <div>
                                <label for="history-date-to" class="auth-label">To date</label>
                                <input id="history-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="auth-input mt-2">
                                <x-input-error :messages="$errors->get('date_to')" class="mt-2" />
                            </div>
                            <button type="submit" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">Apply dates</button>
                        </form>
                    </div>
                </details>
            </section>

            @if ($history->isNotEmpty())
                <section aria-label="Completed quiz attempts">
                    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-medium text-ink-text">Your learning journey</h2>
                            <p class="mt-1 text-sm text-ink-subtle">{{ number_format((int) $summary->attempts) }} {{ \Illuminate\Support\Str::plural('attempt', (int) $summary->attempts) }}</p>
                        </div>
                    </div>

                    <div class="history-timeline space-y-8">
                        @foreach ($historyByDay as $dateKey => $dayAttempts)
                            @php
                                $dayDate = $dateKey === 'unknown' ? null : \Illuminate\Support\Carbon::parse($dateKey);
                                $dayTitle = $dayDate?->isToday()
                                    ? 'Today'
                                    : ($dayDate?->isYesterday()
                                        ? 'Yesterday'
                                        : ($dayDate?->isCurrentWeek() ? 'This week' : 'Earlier'));
                            @endphp
                            <section class="space-y-3" aria-label="{{ $dayDate?->format('F j, Y') ?? 'Date unavailable' }}">
                                <header class="history-day-heading">
                                    <h3 class="text-sm font-medium text-ink-text">{{ $dayTitle }}</h3>
                                    <p class="mt-1 text-xs text-ink-faint">{{ $dayDate?->format('l, M j') ?? 'Date unavailable' }}</p>
                                </header>

                                <div class="space-y-4">
                                    @foreach ($dayAttempts as $attempt)
                                        @php
                                            $attemptId = 'history-attempt-'.$attempt['type'].'-'.$attempt['attempt_id'];
                                            $isTargeted = (string) request('attempt_id') === (string) $attempt['attempt_id']
                                                && request('type') === $attempt['type'];
                                            $accuracy = $attempt['accuracy'];
                                            $ringColor = $accuracy === null || $accuracy === 0
                                                ? 'text-ink-muted'
                                                : ($accuracy >= 80 ? 'text-emerald-300' : 'text-amber-200');
                                            $ringOffset = $accuracy === null ? 107 : 107 - (($accuracy / 100) * 107);
                                            $previousScore = $attempt['previous_topic_score'];
                                            $topicDelta = $accuracy !== null && $previousScore !== null
                                                ? round($accuracy - $previousScore, 1)
                                                : null;
                                            $practiceUrl = $attempt['type'] === 'self_study' && $attempt['language'] && $attempt['topic']
                                                ? route('student.dashboard', [
                                                    'practice_language' => $attempt['language'],
                                                    'practice_topic' => $attempt['topic'],
                                                ]).'#topic'
                                                : route('student.dashboard').'#topic';
                                        @endphp

                                        <article id="{{ $attemptId }}" class="history-timeline-entry app-glass-panel overflow-hidden">
                                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between sm:p-5">
                                                <details
                                                    class="min-w-0 flex-1"
                                                    x-data="{ expanded: @js($isTargeted) }"
                                                    x-init="$el.open = expanded"
                                                    @toggle="expanded = $el.open"
                                                    @if ($isTargeted) open @endif
                                                >
                                                    <summary class="cursor-pointer list-none rounded-[var(--radius-control)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-300">
                                                        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-center">
                                                            <div class="min-w-0">
                                                                <div class="flex flex-wrap items-center gap-2">
                                                                    <h3 class="text-base font-medium text-ink-text">{{ $attempt['title'] }}</h3>
                                                                    <span class="app-filter-chip">{{ $attempt['type'] === 'live' ? 'Live class' : 'Self-study' }}</span>
                                                                    @if ($attempt['difficulty'])
                                                                        <x-student-difficulty-badge :level="$attempt['difficulty']" />
                                                                    @endif
                                                                    @if ($attempt['is_personal_best'])
                                                                        <span class="text-xs text-ink-muted">Personal best</span>
                                                                    @endif
                                                                    @if ($attempt['badge_earned'])
                                                                        <span class="text-xs text-reward-gold">{{ $attempt['badge_earned'] }}</span>
                                                                    @endif
                                                                </div>
                                                                <p class="mt-1 text-sm text-ink-subtle">{{ $attempt['taken_at']?->format('M j, Y \a\t g:i A') ?? 'Date unavailable' }}</p>
                                                                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                                                    <span class="text-amber-100/90">{{ $attempt['incorrect']->count() }} to revisit</span>
                                                                </div>
                                                                @if ($attempt['node_earned'] !== null)
                                                                    <p class="mt-2 font-mono text-xs tabular-nums text-reward-gold">+{{ number_format($attempt['node_earned']) }} NODE</p>
                                                                @else
                                                                    <p class="mt-2 text-xs text-ink-faint">NODE reward not recorded</p>
                                                                @endif
                                                                @if ($accuracy !== null && $accuracy < 60)
                                                                    <p class="mt-2 text-sm text-ink-subtle">Review these answers to plan your next round</p>
                                                                @endif
                                                                @if ($topicDelta !== null)
                                                                    <p class="mt-2 text-xs {{ $topicDelta > 0 ? 'text-emerald-300' : 'text-ink-subtle' }}">
                                                                        {{ $attempt['language'] }} {{ $attempt['topic'] }}:
                                                                        {{ number_format($accuracy, 1) }}%
                                                                        @if ($topicDelta > 0)
                                                                            (up {{ number_format(abs($topicDelta), 1) }} pp from {{ number_format($previousScore, 1) }}%)
                                                                        @elseif ($topicDelta < 0)
                                                                            (down {{ number_format(abs($topicDelta), 1) }} pp from {{ number_format($previousScore, 1) }}%)
                                                                        @else
                                                                            (same as {{ number_format($previousScore, 1) }}%)
                                                                        @endif
                                                                    </p>
                                                                @endif
                                                            </div>

                                                            <div class="flex items-center gap-3 sm:justify-end">
                                                                <div class="relative size-12 shrink-0" aria-hidden="true">
                                                                    <svg viewBox="0 0 40 40" class="size-12 -rotate-90">
                                                                        <circle cx="20" cy="20" r="17" fill="none" stroke="currentColor" class="text-ink-700" stroke-width="2.5" />
                                                                        <circle cx="20" cy="20" r="17" fill="none" stroke="currentColor" class="{{ $ringColor }}" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="107" stroke-dashoffset="{{ $ringOffset }}" />
                                                                    </svg>
                                                                    <span class="absolute inset-0 flex items-center justify-center font-mono text-xs tabular-nums {{ $ringColor }}">
                                                                        {{ $accuracy === null ? '—' : number_format($accuracy, 0).'%' }}
                                                                    </span>
                                                                </div>
                                                                <span class="min-w-16 text-sm text-ink-muted">
                                                                    {{ $attempt['score'] }} / {{ $attempt['total'] }}
                                                                    <span class="block text-xs text-ink-faint">Score</span>
                                                                </span>
                                                            </div>

                                                            <span class="min-w-32 text-sm font-medium text-accent-200">
                                                                <span x-text="expanded ? 'Hide answers' : 'Review answers'">Review answers</span>
                                                            </span>
                                                        </div>
                                                        <span class="sr-only">
                                                            {{ $accuracy === null ? 'Score unavailable' : number_format($accuracy, 1).'% accuracy' }}.
                                                            {{ $attempt['correct_count'] }} correct and {{ $attempt['incorrect']->count() }} to revisit.
                                                        </span>
                                                    </summary>

                                                    <div class="mt-5 border-t border-white/10 pt-4" x-data="{ answerView: 'incorrect' }">
                                                        @if ($attempt['incorrect']->isEmpty())
                                                            <p class="mb-4 text-sm text-emerald-200">Every recorded answer was correct</p>
                                                        @endif

                                                        @if ($attempt['total'] > 0)
                                                            <div class="mb-4 flex flex-wrap items-center gap-2" aria-label="Choose answers to display">
                                                                <button
                                                                    type="button"
                                                                    @click="answerView = 'incorrect'"
                                                                    :aria-pressed="answerView === 'incorrect'"
                                                                    class="app-secondary-button min-h-10 px-3 py-2 text-sm font-medium"
                                                                >
                                                                    To revisit ({{ $attempt['incorrect']->count() }})
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    @click="answerView = 'all'"
                                                                    :aria-pressed="answerView === 'all'"
                                                                    class="app-secondary-button min-h-10 px-3 py-2 text-sm font-medium"
                                                                >
                                                                    All answers ({{ $attempt['total'] }})
                                                                </button>
                                                            </div>

                                                            <div class="space-y-4">
                                                                @foreach ($attempt['answers'] as $item)
                                                                    <section
                                                                        x-cloak
                                                                        x-show="answerView === 'all' || ! {{ $item['is_correct'] ? 'true' : 'false' }}"
                                                                        class="border-t border-white/10 pt-4 first:border-t-0 first:pt-0"
                                                                    >
                                                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                                                            <h4 class="text-sm font-medium text-ink-text">Question {{ $item['number'] }}</h4>
                                                                            <span class="text-xs {{ $item['is_correct'] ? 'text-emerald-200' : 'text-rose-200' }}">
                                                                                {{ $item['is_correct'] ? 'Correct' : 'Needs review' }}
                                                                            </span>
                                                                        </div>
                                                                        <x-quiz-content :content="$item['question']" class="mt-3" />

                                                                        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                                                            <div>
                                                                                <dt class="mb-1 text-xs text-ink-muted">Your answer</dt>
                                                                                <dd class="rounded-[var(--radius-field)] border border-white/10 bg-ink-900 p-3 text-ink-soft">
                                                                                    <x-quiz-content :content="$item['answer']" />
                                                                                </dd>
                                                                            </div>
                                                                            <div>
                                                                                <dt class="mb-1 text-xs text-ink-muted">Correct answer</dt>
                                                                                <dd class="rounded-[var(--radius-field)] border border-white/10 bg-ink-900 p-3 text-ink-soft">
                                                                                    <x-quiz-content :content="$item['correct_answer']" />
                                                                                </dd>
                                                                            </div>
                                                                            <div class="sm:col-span-2">
                                                                                <dt class="mb-1 text-xs text-ink-muted">Explanation</dt>
                                                                                <dd class="rounded-[var(--radius-field)] bg-ink-900/70 p-3 text-ink-soft">
                                                                                    <x-quiz-content :content="$item['explanation']" />
                                                                                </dd>
                                                                            </div>
                                                                        </dl>

                                                                        <div class="mt-3" x-data="{ marked: false }">
                                                                            <button
                                                                                type="button"
                                                                                @click="marked = !marked"
                                                                                :aria-pressed="marked.toString()"
                                                                                class="inline-flex min-h-9 items-center rounded-[var(--radius-control)] px-2 text-sm text-ink-subtle transition-colors hover:bg-white/5 hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300"
                                                                            >
                                                                                <span x-text="marked ? 'Marked to revisit' : 'Mark to revisit'">Mark to revisit</span>
                                                                            </button>
                                                                        </div>
                                                                    </section>
                                                                @endforeach
                                                            </div>
                                                        @else
                                                            <p class="text-sm text-ink-subtle">No answer details are available for this attempt</p>
                                                        @endif
                                                    </div>
                                                </details>

                                                <a
                                                    href="{{ $practiceUrl }}"
                                                    class="app-secondary-button inline-flex min-h-10 shrink-0 items-center justify-center px-3 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300"
                                                >Practice this</a>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                </section>
            @else
                <section class="app-glass-panel px-6 py-10 sm:px-8" aria-live="polite">
                    <h2 class="text-lg font-medium text-ink-text">
                        {{ $hasActiveFilters ? 'No attempts match these filters' : 'Your first quiz starts your history' }}
                    </h2>
                    <p class="mt-2 max-w-xl text-sm leading-6 text-ink-subtle">
                        {{ $hasActiveFilters ? 'Choose another date range or type, or clear the filters to see your attempts.' : 'Complete a self-study quiz or live assessment and its score, answers, and recorded NODE will appear here.' }}
                    </p>
                    <a href="{{ $hasActiveFilters ? route('student.history') : route('student.dashboard') }}" class="auth-primary-button mt-5 inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">
                        {{ $hasActiveFilters ? 'Clear filters' : 'Start a quiz' }}
                    </a>
                </section>
            @endif

            @if ($history->hasPages())
                <div class="border-t border-white/10 pt-4">
                    {{ $history->links() }}
                </div>
            @endif
        </main>
    </div>
</x-app-layout>
