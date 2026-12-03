<x-app-layout>
    @php
        $node = $progress['node_progress'];
        $attempts = collect($progress['attempts']);
        $masteryByLanguage = $progress['mastery']->groupBy('language');
        $weekly = $progress['weekly_comparison'];
        $weakestTopic = $progress['weakest_topic'];
        $bestAttempt = $progress['personal_best'];
        $bestTopicAttempt = $progress['best_topic_attempt'];
        $latestAttempt = $progress['latest_attempt'];
        $chartAttempts = $attempts;
        if ($bestAttempt && ! $attempts->contains(
            fn (array $attempt) => $attempt['id'] === $bestAttempt['id'] && $attempt['type'] === $bestAttempt['type']
        )) {
            $chartAttempts = $attempts->concat([$bestAttempt])->sortBy('taken_at')->values();
        }
        $chartWidth = max(560, $chartAttempts->count() * 72);
        $chartPoints = [];
        $chartCount = max(1, $chartAttempts->count());
        $chartStep = $chartCount > 1 ? ($chartWidth - 56) / ($chartCount - 1) : 0;

        foreach ($chartAttempts->values() as $index => $attempt) {
            $x = $chartCount > 1 ? 28 + ($index * $chartStep) : $chartWidth / 2;
            $y = 140 - (min(100, max(0, (float) $attempt['score'])) * 0.96);
            $chartPoints[] = number_format($x, 2, '.', '').','.number_format($y, 2, '.', '');
        }

        $scoreDelta = $weekly['score_delta'];
        $quizDelta = $weekly['quiz_delta'];
    @endphp

    <div class="student-progress-page auth-shell min-h-[calc(100vh-4rem)] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <main
            class="mx-auto max-w-7xl space-y-6"
            x-data="{
                nodeTarget: @js($node['balance']),
                levelTarget: @js($node['level']),
                displayedNode: @js($node['balance']),
                displayedLevel: @js($node['level']),
                showLevelUp: false,
                showPerfectBurst: false,
                init() {
                    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    this.checkCelebrations(reducedMotion);
                    if (reducedMotion) return;
                    this.countMetric('displayedNode', this.nodeTarget);
                    this.countMetric('displayedLevel', this.levelTarget);
                },
                countMetric(key, target) {
                    const startedAt = performance.now();
                    const duration = 300;
                    const frame = (now) => {
                        const progress = Math.min(1, (now - startedAt) / duration);
                        this[key] = Math.round(target * progress);
                        if (progress < 1) requestAnimationFrame(frame);
                    };
                    requestAnimationFrame(frame);
                },
                checkCelebrations(reducedMotion) {
                    const levelKey = 'student-progress-level-{{ auth()->id() }}';
                    const attemptKey = 'student-progress-attempt-{{ auth()->id() }}';
                    const latestAttemptId = @js($latestAttempt['id'] ?? null);
                    const latestAttemptScore = @js($latestAttempt['score'] ?? null);

                    try {
                        const previousLevel = Number(window.sessionStorage.getItem(levelKey));
                        const previousAttemptId = window.sessionStorage.getItem(attemptKey);
                        if (previousLevel > 0 && this.levelTarget > previousLevel) {
                            this.showLevelUp = true;
                            window.setTimeout(() => { this.showLevelUp = false; }, 700);
                        }
                        if (!reducedMotion && previousAttemptId && latestAttemptId
                            && previousAttemptId !== String(latestAttemptId) && latestAttemptScore >= 100) {
                            this.showPerfectBurst = true;
                            window.setTimeout(() => { this.showPerfectBurst = false; }, 500);
                        }
                        window.sessionStorage.setItem(levelKey, String(this.levelTarget));
                        if (latestAttemptId) window.sessionStorage.setItem(attemptKey, String(latestAttemptId));
                    } catch (error) {
                        if (error instanceof DOMException && error.name === 'SecurityError') {
                            console.warn('Progress celebrations are unavailable because session storage is disabled.', error);
                            return;
                        }
                        throw error;
                    }
                }
            }"
        >
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-ink-muted">Your learning record</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text sm:text-4xl">My progress</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">See what is getting stronger and choose what to practice next.</p>
                </div>
                <a href="{{ route('student.dashboard') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">
                    Back to practice
                </a>
            </header>

            <section class="app-glass-panel overflow-hidden" aria-labelledby="growth-heading">
                <div class="grid lg:grid-cols-[1fr_0.85fr]">
                    <div class="relative p-5 sm:p-7">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-sm text-ink-muted">A learning record built one attempt at a time</p>
                                <h2 id="growth-heading" class="mt-2 text-2xl font-semibold tracking-tight text-ink-text sm:text-3xl">
                                    {{ $progress['growth_label'] }}
                                </h2>
                            </div>
                            <span class="inline-flex min-h-9 items-center gap-2 rounded-[var(--radius-control)] border border-reward-gold/25 bg-reward-gold/[0.07] px-3 text-sm font-medium text-reward-gold">
                                <x-node-icon class="size-4" />
                                Level <span x-text="displayedLevel">{{ $node['level'] }}</span> · {{ $node['level_name'] }}
                            </span>
                        </div>

                        <div class="mt-6 max-w-xl">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                <p class="flex items-center gap-2 text-sm font-medium text-ink-soft">
                                    <x-node-icon class="size-4 text-reward-gold" />
                                    NODE progress
                                </p>
                                <p class="font-mono text-sm tabular-nums text-ink-muted">
                                    <span x-text="displayedNode.toLocaleString()">{{ number_format($node['balance']) }}</span>
                                    <span aria-hidden="true"> / </span>{{ $node['target'] }} NODE
                                    <span class="sr-only">to the next practice level</span>
                                </p>
                            </div>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="NODE progress to next practice level" aria-valuemin="0" aria-valuemax="{{ $node['target'] }}" aria-valuenow="{{ $node['current'] }}">
                                <div class="student-progress-node-bar h-full rounded-full bg-reward-gold" style="width: {{ ($node['current'] / $node['target']) * 100 }}%"></div>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-ink-subtle">
                                <span>
                                    {{ $node['base_quizzes_to_next'] }} {{ \Illuminate\Support\Str::plural('quiz', $node['base_quizzes_to_next']) }} at the base reward to Level {{ $node['level'] + 1 }}
                                </span>
                                <span>Each 200 NODE marks a new practice level</span>
                            </div>
                        </div>

                        <div class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-white/10 pt-4">
                            <span class="inline-flex items-center gap-2 text-sm font-medium text-ink-soft">
                                <svg class="size-4 text-amber-200" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M12.2 2.8c.7 3.2-.8 4.5-2.2 6.1-1.1 1.2-2 2.4-2 4.5a4 4 0 0 0 8 0c0-1.5-.6-2.8-1.8-4.1.1 2.2-1.1 3.2-2.2 3.4.8-3.1.4-6.8.2-9.9Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M4.5 14.2a7.5 7.5 0 1 0 15 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                                </svg>
                                @if ((int) (auth()->user()->quiz_streak ?? 0) > 0)
                                    {{ auth()->user()->quiz_streak }} {{ \Illuminate\Support\Str::plural('day', auth()->user()->quiz_streak) }} in a row
                                @else
                                    Start a streak with one quiz today
                                @endif
                            </span>
                            @if ($progress['total_attempts'] === 0)
                                <span class="text-sm text-ink-subtle">Your first completed quiz earns at least 50 NODE</span>
                            @else
                                <span class="text-sm text-ink-subtle">Quiz completion starts at +50 NODE; accuracy and streak bonuses may add more</span>
                            @endif
                        </div>

                        <div x-show="showLevelUp" x-cloak x-transition.opacity.duration.300ms class="absolute end-5 top-5 inline-flex items-center gap-2 rounded-[var(--radius-control)] border border-reward-gold/30 bg-ink-900 px-3 py-2 text-sm font-semibold text-reward-gold" role="status" aria-live="polite">
                            <x-node-icon class="size-4" />
                            Level up
                        </div>
                        <div x-show="showPerfectBurst" x-cloak class="student-progress-confetti absolute inset-x-1/2 top-1/2" aria-hidden="true">
                            <span></span><span></span><span></span><span></span><span></span><span></span>
                        </div>
                    </div>

                    <aside class="border-t border-white/10 bg-ink-900/35 p-5 sm:p-7 lg:border-s lg:border-t-0" aria-labelledby="next-up-heading">
                        <p class="text-sm font-medium text-ink-muted">Next up</p>
                        @if ($weakestTopic)
                            <h2 id="next-up-heading" class="mt-2 text-xl font-semibold text-ink-text">Build on {{ $weakestTopic['topic'] }}</h2>
                            <p class="mt-2 text-sm leading-6 text-ink-subtle">
                                {{ $weakestTopic['language'] }} is at {{ number_format($weakestTopic['accuracy'], 1) }}% across {{ $weakestTopic['attempts'] }} recorded {{ \Illuminate\Support\Str::plural('attempt', $weakestTopic['attempts']) }}. One more round is a useful next step.
                            </p>
                            <a href="{{ route('student.dashboard', ['practice_topic' => $weakestTopic['topic'], 'practice_language' => $weakestTopic['language']]) }}#topic" class="auth-primary-button mt-5 inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                Practice weakest topic
                            </a>
                        @else
                            <h2 id="next-up-heading" class="mt-2 text-xl font-semibold text-ink-text">Set your first topic goal</h2>
                            <p class="mt-2 text-sm leading-6 text-ink-subtle">Choose a language and topic. Your first quiz starts the skill map and score history.</p>
                            <a href="{{ route('student.dashboard') }}#topic" class="auth-primary-button mt-5 inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                Start a topic quiz
                            </a>
                        @endif

                        @if ($bestTopicAttempt)
                            <a href="{{ route('student.dashboard', ['practice_topic' => $bestTopicAttempt['topic'], 'practice_language' => $bestTopicAttempt['language']]) }}#topic" class="auth-link mt-4 inline-flex min-h-10 items-center text-sm font-medium">
                                Beat your {{ number_format($bestTopicAttempt['score'], 0) }}% in {{ $bestTopicAttempt['topic'] }}
                            </a>
                        @endif
                        <p class="mt-3 text-xs leading-5 text-ink-muted">
                            @if ($progress['estimated_quiz_minutes'] !== null)
                                About {{ $progress['estimated_quiz_minutes'] }} {{ \Illuminate\Support\Str::plural('minute', $progress['estimated_quiz_minutes']) }} at your recent pace · 10 questions
                            @else
                                10 questions · take them at your own pace
                            @endif
                        </p>
                    </aside>
                </div>
            </section>

            <section class="app-glass-panel px-5 py-4 sm:px-6" aria-labelledby="weekly-heading">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="sm:w-44">
                        <h2 id="weekly-heading" class="text-base font-semibold text-ink-text">You vs. last week</h2>
                        <p class="mt-1 text-xs text-ink-subtle">Recent seven days compared with the seven before</p>
                    </div>
                    <div class="grid flex-1 gap-4 sm:grid-cols-3 sm:gap-6">
                        <div class="border-t border-white/10 pt-3 sm:border-s sm:border-t-0 sm:ps-5 sm:pt-0">
                            <p class="text-xs text-ink-muted">Average quiz score</p>
                            <p class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                @if ($weekly['current_average'] !== null)
                                    <span class="font-mono text-lg tabular-nums text-ink-text">{{ number_format($weekly['current_average'], 1) }}%</span>
                                @else
                                    <span class="text-sm text-ink-subtle">No quiz scores this week</span>
                                @endif
                                @if ($scoreDelta !== null)
                                    <span class="inline-flex items-center gap-1 text-xs {{ $scoreDelta > 0 ? 'text-emerald-200' : 'text-ink-muted' }}" aria-label="{{ number_format(abs($scoreDelta), 1) }} percentage points {{ $scoreDelta > 0 ? 'up' : ($scoreDelta < 0 ? 'down' : 'unchanged') }} versus last week">
                                        @if ($scoreDelta > 0)
                                            <svg class="size-3.5" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 11 11 3M5 3h6v6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                            +{{ number_format($scoreDelta, 1) }} pts
                                        @elseif ($scoreDelta < 0)
                                            <svg class="size-3.5 rotate-90" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 11 11 3M5 3h6v6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                            {{ number_format($scoreDelta, 1) }} pts
                                        @else
                                            No change
                                        @endif
                                        <span class="text-ink-faint">vs last week</span>
                                    </span>
                                @elseif ($weekly['previous_average'] === null)
                                    <span class="text-xs text-ink-faint">A second week of scores will show a comparison</span>
                                @endif
                            </p>
                        </div>
                        <div class="border-t border-white/10 pt-3 sm:border-s sm:border-t-0 sm:ps-5 sm:pt-0">
                            <p class="text-xs text-ink-muted">Quizzes completed</p>
                            <p class="mt-1 font-mono text-lg tabular-nums text-ink-text">
                                {{ $weekly['current_quizzes'] }}
                                <span class="font-sans text-xs font-normal text-ink-subtle">vs {{ $weekly['previous_quizzes'] }} last week</span>
                            </p>
                        </div>
                        <div class="border-t border-white/10 pt-3 sm:border-s sm:border-t-0 sm:ps-5 sm:pt-0">
                            <p class="text-xs text-ink-muted">Personal best</p>
                            @if ($bestAttempt)
                                <p class="mt-1 truncate text-sm font-medium text-ink-text" title="{{ $bestAttempt['label'] }}">
                                    {{ number_format($bestAttempt['score'], 1) }}% · {{ $bestAttempt['label'] }}
                                </p>
                            @else
                                <p class="mt-1 text-sm text-ink-subtle">Your first score will set a baseline</p>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="difficulty-scores-heading">
                <div>
                    <h2 id="difficulty-scores-heading" class="text-lg font-semibold text-ink-text">Scores by quiz difficulty</h2>
                    <p class="mt-1 text-sm text-ink-subtle">Average score and the share of attempts reaching 80% or higher.</p>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach (config('ai.quiz_difficulties') as $level => $settings)
                        @php
                            $difficultySummary = $progress['quiz_difficulty_scores']->firstWhere('key', $level);
                            $averageScore = $difficultySummary['average_score'] ?? null;
                            $averageColor = $averageScore === null
                                ? 'text-ink-muted'
                                : ($averageScore >= 80 ? 'text-emerald-200' : ($averageScore >= 60 ? 'text-amber-200' : 'text-rose-200'));
                            $barColor = $averageScore === null
                                ? 'bg-ink-600'
                                : ($averageScore >= 80 ? 'bg-emerald-300' : ($averageScore >= 60 ? 'bg-amber-300' : 'bg-rose-300'));
                        @endphp
                        <article class="rounded-[var(--radius-control)] border border-white/10 bg-ink-900/45 p-4">
                            <h3 class="flex items-center gap-2 text-sm font-semibold text-ink-text">
                                <span class="student-difficulty-bars" aria-hidden="true">
                                    @for ($bar = 1; $bar <= 4; $bar++)
                                        @php
                                            $difficultyStep = match ($level) {
                                                'beginner' => 1,
                                                'intermediate' => 2,
                                                'advanced' => 3,
                                                'expert' => 4,
                                                default => 1,
                                            };
                                        @endphp
                                        <span class="{{ $bar <= $difficultyStep ? 'is-filled' : '' }}"></span>
                                    @endfor
                                </span>
                                {{ ucfirst($level) }}
                            </h3>
                            @if ($difficultySummary)
                                <p class="mt-3 font-mono text-xl tabular-nums {{ $averageColor }}">{{ number_format($averageScore, 1) }}%</p>
                                <p class="mt-1 text-xs text-ink-subtle">Average · {{ $difficultySummary['attempts'] }} {{ \Illuminate\Support\Str::plural('attempt', $difficultySummary['attempts']) }}</p>
                                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-ink-700" role="progressbar"
                                    aria-label="{{ ucfirst($level) }} average score"
                                    aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $averageScore }}">
                                    <div class="h-full rounded-full {{ $barColor }}" style="width: {{ min(100, max(0, $averageScore)) }}%"></div>
                                </div>
                                <p class="mt-2 text-xs text-ink-muted">{{ number_format($difficultySummary['strong_score_rate'], 1) }}% of attempts scored 80%+</p>
                            @else
                                <p class="mt-3 text-sm text-ink-subtle">No completed quiz yet</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>

            <div class="grid gap-6 xl:grid-cols-[1.35fr_0.65fr]">
                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="mastery-heading">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="mastery-heading" class="text-lg font-semibold text-ink-text">Topic map</h2>
                            <p class="mt-1 text-sm text-ink-subtle">Bronze at 60% · Silver at 80% · Gold at 95%</p>
                        </div>
                        <a href="{{ route('student.dashboard') }}#topic" class="auth-link inline-flex min-h-10 items-center text-sm font-medium">Choose a topic</a>
                    </div>

                    @if ($progress['mastery']->isEmpty())
                        <div class="mt-5 border-t border-white/10 pt-5">
                            <p class="text-sm leading-6 text-ink-subtle">Complete a quiz or run a coding challenge to add your first language and topic here.</p>
                            <a href="{{ route('student.dashboard') }}#topic" class="auth-primary-button mt-4 inline-flex min-h-10 items-center justify-center px-4 text-sm font-semibold">Start a topic quiz</a>
                        </div>
                    @else
                        <div class="mt-5 space-y-5">
                            @foreach ($masteryByLanguage as $language => $topics)
                                <div>
                                    <h3 class="mb-2 text-sm font-medium text-ink-muted">{{ $language }}</h3>
                                    <ul class="divide-y divide-white/[0.08] border-s border-white/10 ps-3">
                                        @foreach ($topics as $item)
                                            @php
                                                $accuracy = min(100, max(0, (float) $item['accuracy']));
                                                $ringOffset = number_format(113 * (1 - ($accuracy / 100)), 2, '.', '');
                                                $tier = $accuracy >= 95 ? 'Gold' : ($accuracy >= 80 ? 'Silver' : ($accuracy >= 60 ? 'Bronze' : null));
                                            @endphp
                                            <li class="flex items-center gap-3 py-3 first:pt-2 last:pb-2">
                                                <svg class="size-11 shrink-0" viewBox="0 0 40 40" role="img" aria-label="{{ $language }} {{ $item['topic'] }} mastery {{ number_format($accuracy, 1) }} percent">
                                                    <circle cx="20" cy="20" r="18" fill="none" stroke="currentColor" class="text-ink-700" stroke-width="2.5" />
                                                    <circle cx="20" cy="20" r="18" fill="none" stroke="currentColor" class="{{ $accuracy >= 95 ? 'text-reward-gold' : ($accuracy >= 80 ? 'text-emerald-300' : 'text-amber-200') }}" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="113" stroke-dashoffset="{{ $ringOffset }}" transform="rotate(-90 20 20)" />
                                                </svg>
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                                        <h4 class="truncate text-sm font-medium text-ink-text">{{ $item['topic'] }}</h4>
                                                        <span class="font-mono text-sm tabular-nums text-ink-soft">{{ number_format($accuracy, 1) }}%</span>
                                                    </div>
                                                    <div class="mt-1 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs">
                                                        <span class="{{ $accuracy >= 95 ? 'text-reward-gold' : ($accuracy >= 80 ? 'text-emerald-200' : 'text-amber-200') }}">
                                                            @if ($accuracy >= 95)
                                                                Gold · strong
                                                            @elseif ($accuracy >= 80)
                                                                Silver · strong
                                                            @elseif ($accuracy >= 60)
                                                                Bronze · in progress
                                                            @else
                                                                In progress
                                                            @endif
                                                        </span>
                                                        <span class="text-ink-faint">{{ $item['attempts'] }} {{ \Illuminate\Support\Str::plural('recorded result', $item['attempts']) }}</span>
                                                    </div>
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <p class="mt-4 border-t border-white/10 pt-4 text-xs leading-5 text-ink-faint">New topics appear when you choose and complete a quiz or coding challenge. A topic can be practiced at any time.</p>
                </section>

                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="milestones-heading">
                    <div>
                        <h2 id="milestones-heading" class="text-lg font-semibold text-ink-text">Milestones</h2>
                        <p class="mt-1 text-sm text-ink-subtle">Small markers for practice you can build on.</p>
                    </div>
                    <ul class="mt-4 divide-y divide-white/[0.08]">
                        @foreach ($progress['milestones'] as $milestone)
                            <li class="flex items-start gap-3 py-3 first:pt-1 last:pb-1">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-[var(--radius-field)] border {{ $milestone['complete'] ? 'border-reward-gold/35 bg-reward-gold/[0.08] text-reward-gold' : 'border-accent-300/20 bg-accent-300/[0.04] text-accent-200' }}">
                                    @if ($milestone['complete'])
                                        <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                    @else
                                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                        <h3 class="text-sm font-medium {{ $milestone['complete'] ? 'text-reward-gold' : 'text-ink-text' }}">{{ $milestone['name'] }}</h3>
                                        <span class="text-xs {{ $milestone['complete'] ? 'text-reward-gold' : 'text-ink-muted' }}">
                                            {{ $milestone['complete'] ? 'Reached' : $milestone['progress'].' / '.$milestone['target'] }}
                                        </span>
                                    </div>
                                    <p class="mt-1 text-xs text-ink-subtle">{{ $milestone['complete'] ? 'Nice work. Keep building on it.' : $milestone['requirement'] }}</p>
                                    @if (!$milestone['complete'] && $milestone['target'] > 1)
                                        <div class="mt-2 h-1 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="{{ $milestone['name'] }} progress" aria-valuemin="0" aria-valuemax="{{ $milestone['target'] }}" aria-valuenow="{{ $milestone['progress'] }}">
                                            <div class="h-full rounded-full bg-accent-400" style="width: {{ ($milestone['progress'] / $milestone['target']) * 100 }}%"></div>
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if (!empty(auth()->user()->badges))
                        <div class="mt-4 border-t border-white/10 pt-4">
                            <h3 class="text-xs font-medium text-ink-muted">Earned badges</h3>
                            <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-2" aria-label="Earned badges">
                                @foreach (auth()->user()->badges as $badge)
                                    <li class="inline-flex items-center gap-1.5 text-xs text-reward-gold">
                                        <x-node-icon class="size-3.5" />
                                        {{ $badge }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>
            </div>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="score-trend-heading">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 id="score-trend-heading" class="text-lg font-semibold text-ink-text">Score trend</h2>
                        <p class="mt-1 text-sm text-ink-subtle">Select a bar to open that attempt in your answer history.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-ink-muted" aria-label="Score chart guide">
                        <span class="inline-flex items-center gap-2"><span class="size-2 rounded-full bg-accent-300" aria-hidden="true"></span>Self-study</span>
                        <span class="inline-flex items-center gap-2"><span class="size-2 border border-accent-200 bg-ink-850" aria-hidden="true"></span>Live assessment</span>
                        <span class="inline-flex items-center gap-2"><span class="w-4 border-t border-dashed border-ink-muted" aria-hidden="true"></span>80% goal</span>
                    </div>
                </div>

                @if ($attempts->isEmpty())
                    <div class="mt-5 overflow-x-auto rounded-[var(--radius-control)] border border-white/[0.08] bg-ink-900/40 p-4" tabindex="0" role="region" aria-label="Preview of the score trend chart">
                        <div class="relative h-40 min-w-[35rem]">
                            <div class="absolute inset-x-0 top-[30%] border-t border-dashed border-ink-muted/50"></div>
                            <div class="absolute inset-x-0 top-1/2 border-t border-white/[0.07]"></div>
                            <div class="absolute inset-x-0 bottom-0 border-t border-white/[0.12]"></div>
                            <p class="absolute inset-0 flex items-center justify-center text-sm text-ink-subtle">Your first score will set the starting point</p>
                        </div>
                    </div>
                    <p class="mt-3 text-sm text-ink-subtle">Take 3 quizzes to see a useful trend. Your first quiz starts the history.</p>
                    <a href="{{ route('student.dashboard') }}#topic" class="auth-primary-button mt-4 inline-flex min-h-10 items-center justify-center px-4 text-sm font-semibold">Start a topic quiz</a>
                @else
                    <div class="mt-5 overflow-x-auto pb-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300" tabindex="0" role="region" aria-label="Horizontally scrollable score trend and selectable attempts">
                        <div class="relative h-40" style="width: {{ $chartWidth }}px">
                            <svg class="pointer-events-none absolute inset-0 z-20 h-full w-full overflow-visible" viewBox="0 0 {{ $chartWidth }} 160" preserveAspectRatio="none" role="img" aria-label="Score trend line with an 80 percent goal">
                                <line x1="0" y1="44" x2="{{ $chartWidth }}" y2="44" stroke="rgb(255 255 255 / 8%)" stroke-width="1" />
                                <line x1="0" y1="92" x2="{{ $chartWidth }}" y2="92" stroke="rgb(255 255 255 / 8%)" stroke-width="1" />
                                <line x1="0" y1="63.2" x2="{{ $chartWidth }}" y2="63.2" stroke="rgb(177 183 193 / 55%)" stroke-width="1" stroke-dasharray="4 5" />
                                <line x1="0" y1="140" x2="{{ $chartWidth }}" y2="140" stroke="rgb(255 255 255 / 14%)" stroke-width="1" />
                                @if ($attempts->count() > 1)
                                    <polyline points="{{ implode(' ', $chartPoints) }}" fill="none" stroke="rgb(185 172 216 / 90%)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                @endif
                                @foreach ($chartAttempts->values() as $index => $attempt)
                                    @php
                                        $pointX = $chartCount > 1 ? 28 + ($index * $chartStep) : $chartWidth / 2;
                                        $pointY = 140 - (min(100, max(0, (float) $attempt['score'])) * 0.96);
                                    @endphp
                                    <circle cx="{{ number_format($pointX, 2, '.', '') }}" cy="{{ number_format($pointY, 2, '.', '') }}" r="{{ $bestAttempt && $attempt['id'] === $bestAttempt['id'] && $attempt['type'] === $bestAttempt['type'] ? 5 : 3.5 }}" fill="{{ $bestAttempt && $attempt['id'] === $bestAttempt['id'] && $attempt['type'] === $bestAttempt['type'] ? '#f2f4f7' : '#b9acd8' }}" stroke="#171a20" stroke-width="2" />
                                @endforeach
                            </svg>

                            <div class="absolute inset-x-0 bottom-0 z-10 flex h-full items-end justify-between">
                                @foreach ($chartAttempts as $attempt)
                                    @php
                                        $score = min(100, max(0, (float) $attempt['score']));
                                        $isBest = $bestAttempt && $attempt['id'] === $bestAttempt['id'] && $attempt['type'] === $bestAttempt['type'];
                                    @endphp
                                    <a href="{{ route('student.history', ['attempt_id' => $attempt['id'], 'type' => $attempt['type']]) }}#history-attempt-{{ $attempt['type'] }}-{{ $attempt['id'] }}"
                                        class="group flex h-full w-14 shrink-0 flex-col items-center justify-end gap-1 rounded-md p-1 text-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300"
                                        aria-label="{{ ($attempt['type'] === 'live' ? 'Live assessment' : 'Self-study').': '.$attempt['label'].', '.number_format($score, 1).' percent, '.$attempt['taken_at']->format('M j, Y').($isBest ? ', personal best' : '') }}"
                                        title="{{ $attempt['label'] }} · {{ number_format($score, 1) }}%">
                                        <span class="text-[11px] tabular-nums text-ink-muted">{{ number_format($score, 0) }}%</span>
                                        <span class="flex h-24 w-7 items-end overflow-hidden rounded-t-sm bg-white/[0.06]">
                                            <span class="w-full {{ $attempt['type'] === 'live' ? 'border border-accent-200 bg-ink-750' : 'bg-accent-500/75' }} transition-[background-color,border-color] duration-quick group-hover:bg-accent-300" style="height: {{ $score }}%"></span>
                                        </span>
                                        <span class="w-full truncate text-[11px] text-ink-subtle">{{ $attempt['taken_at']->format('M j') }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @if ($progress['total_attempts'] < 3)
                        <p class="mt-3 text-sm text-ink-subtle">
                            Take {{ 3 - $progress['total_attempts'] }} more {{ \Illuminate\Support\Str::plural('quiz', 3 - $progress['total_attempts']) }} to make the direction clearer. Your personal best is marked in the chart.
                        </p>
                    @else
                        <p class="mt-3 text-sm text-ink-subtle">
                            Personal best: {{ number_format($bestAttempt['score'], 1) }}% · {{ $bestAttempt['label'] }}
                        </p>
                    @endif
                    <ul class="mt-4 divide-y divide-white/[0.07]">
                        @foreach ($attempts->take(6) as $attempt)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-ink-soft">{{ $attempt['label'] }}</p>
                                    <p class="mt-1 text-xs text-ink-subtle">{{ $attempt['type'] === 'live' ? 'Live assessment' : 'Self-study' }} · {{ $attempt['taken_at']->format('M j, Y') }}</p>
                                </div>
                                <a href="{{ route('student.history', ['attempt_id' => $attempt['id'], 'type' => $attempt['type']]) }}#history-attempt-{{ $attempt['type'] }}-{{ $attempt['id'] }}" class="shrink-0 rounded-sm text-sm font-medium tabular-nums text-ink-soft hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300">
                                    {{ number_format($attempt['score'], 1) }}% <span class="sr-only">Review answers</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <div class="grid gap-6 xl:grid-cols-[1fr_1fr]">
                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="activity-heading">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 id="activity-heading" class="text-lg font-semibold text-ink-text">Practice activity</h2>
                            <p class="mt-1 text-sm text-ink-subtle">A mark for each day you completed a quiz or ran a challenge</p>
                        </div>
                        <span class="text-xs text-ink-muted">12 weeks · through today</span>
                    </div>
                    <div class="mt-5 overflow-x-auto pb-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300" tabindex="0" role="region" aria-label="Scrollable 12-week practice activity heatmap">
                        <ul class="grid w-max grid-flow-col grid-rows-7 auto-cols-3 gap-1" aria-label="Daily practice activity">
                            @foreach ($progress['activity_heatmap'] as $day)
                                @php
                                    $cellTone = $day['count'] === 0
                                        ? 'bg-ink-700'
                                        : ($day['count'] === 1 ? 'bg-accent-800' : ($day['count'] === 2 ? 'bg-accent-600' : 'bg-accent-400'));
                                @endphp
                                <li class="size-3 rounded-[3px] {{ $cellTone }} {{ $day['future'] ? 'opacity-0' : '' }}" aria-label="{{ $day['label'] }}: {{ $day['future'] ? 'upcoming' : $day['count'].' '.\Illuminate\Support\Str::plural('practice activity', $day['count']) }}"></li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="mt-3 flex items-center justify-between gap-4 text-xs text-ink-faint">
                        <span>{{ \Illuminate\Support\Carbon::parse($progress['activity_heatmap']->first()['date'])->format('M j') }}</span>
                        <span class="inline-flex items-center gap-2" aria-label="Activity intensity: none, one, two, three or more">
                            Less
                            <span class="size-3 rounded-[3px] bg-ink-700"></span>
                            <span class="size-3 rounded-[3px] bg-accent-800"></span>
                            <span class="size-3 rounded-[3px] bg-accent-600"></span>
                            <span class="size-3 rounded-[3px] bg-accent-400"></span>
                            More
                        </span>
                        <span>Today</span>
                    </div>
                    @if ($progress['activity_heatmap']->sum('count') === 0)
                        <p class="mt-4 border-t border-white/10 pt-4 text-sm text-ink-subtle">Your next completed quiz or challenge will mark the first square.</p>
                    @endif
                </section>

                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="challenge-insights-heading">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h2 id="challenge-insights-heading" class="text-lg font-semibold text-ink-text">Coding challenge insights</h2>
                            <p class="mt-1 text-sm text-ink-subtle">{{ $progress['challenge_runs'] }} {{ \Illuminate\Support\Str::plural('run', $progress['challenge_runs']) }} recorded</p>
                        </div>
                        @if ($progress['challenge_pass_rate'] !== null)
                            <p class="text-right font-mono text-lg tabular-nums text-emerald-200" aria-label="Overall challenge pass rate">
                                {{ number_format($progress['challenge_pass_rate'], 1) }}%
                                <span class="block font-sans text-xs text-ink-subtle">pass rate</span>
                            </p>
                        @endif
                    </div>
                    @if ($progress['challenge_runs'] === 0)
                        <div class="mt-5 border-t border-white/10 pt-4">
                            <p class="text-sm leading-6 text-ink-subtle">No challenge runs yet. Your first run will show which concepts are clicking and what to revisit.</p>
                            <a href="{{ route('student.challenges.index') }}" class="auth-primary-button mt-4 inline-flex min-h-10 items-center justify-center px-4 text-sm font-semibold">Try a coding challenge</a>
                        </div>
                    @else
                        @if ($progress['challenge_failures']->isNotEmpty())
                            <div class="mt-4 border-s-2 border-rose-300/40 ps-3">
                                <p class="text-xs font-medium text-ink-muted">Most common snag</p>
                                <p class="mt-1 text-sm font-medium text-rose-200">{{ str_replace('_', ' ', ucfirst($progress['challenge_failures']->keys()->first())) }}</p>
                            </div>
                        @endif
                        <h3 class="mt-5 text-sm font-medium text-ink-soft">Pass rate by difficulty</h3>
                        <div class="mt-3 space-y-3">
                            @foreach ($progress['challenge_difficulty'] as $item)
                                <div>
                                    <div class="mb-1 flex justify-between gap-3 text-sm">
                                        <span class="text-ink-soft">{{ $item['difficulty'] }}</span>
                                        <span class="tabular-nums text-ink-muted">{{ number_format($item['pass_rate'], 1) }}% <span class="text-ink-faint">· {{ $item['runs'] }} runs</span></span>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-ink-700" role="img" aria-label="{{ $item['difficulty'].' pass rate '.number_format($item['pass_rate'], 1).' percent' }}">
                                        <div class="h-full rounded-full bg-emerald-300" style="width: {{ $item['pass_rate'] }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <h3 class="mt-5 text-sm font-medium text-ink-soft">Pass rate by concept</h3>
                        <ul class="mt-2 divide-y divide-white/[0.07]">
                            @foreach ($progress['challenge_concepts'] as $item)
                                <li class="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span class="truncate text-ink-soft">{{ $item['concept'] }}</span>
                                    <span class="shrink-0 tabular-nums text-ink-muted">{{ number_format($item['pass_rate'], 1) }}% <span class="text-ink-faint">({{ $item['runs'] }})</span></span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($progress['challenge_failures']->isNotEmpty())
                            <details class="mt-4 border-t border-white/10 pt-3">
                                <summary class="min-h-10 cursor-pointer py-2 text-sm font-medium text-ink-muted focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Review other mistake types</summary>
                                <ul class="divide-y divide-white/[0.07]">
                                    @foreach ($progress['challenge_failures'] as $type => $count)
                                        <li class="flex justify-between gap-3 py-2 text-sm">
                                            <span class="text-ink-soft">{{ str_replace('_', ' ', ucfirst($type)) }}</span>
                                            <span class="tabular-nums text-ink-muted">{{ $count }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    @endif
                </section>
            </div>
        </main>
    </div>
</x-app-layout>
