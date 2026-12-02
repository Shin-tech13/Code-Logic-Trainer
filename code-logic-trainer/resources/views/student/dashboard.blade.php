<x-app-layout>
    @php
        $programmingLanguageOptions = $programmingLanguageOptions ?? config('languages.options');
        $languageValues = array_column($programmingLanguageOptions, 'value');
        $selectedLanguage = request('practice_language', 'PHP');
        if (! in_array($selectedLanguage, $languageValues, true)) {
            $selectedLanguage = 'PHP';
        }

        $dartModeOptions = [
            ['value' => '', 'label' => 'Off'],
            ['value' => 'bonus_throw', 'label' => 'Bonus throw after correct answers'],
            ['value' => 'answer_selector', 'label' => 'Answer selector (multiple choice)'],
            ['value' => 'multiplier_round', 'label' => 'Multiplier round at the end'],
        ];
        $completedAssessments = (int) ($progressWidget['attempt_count'] ?? 0);
        $todayCompleted = min(1, max(0, (int) ($progressWidget['completed_today'] ?? 0)));
        $nodeBalance = max(0, (int) (auth()->user()->node_balance ?? 0));
        $level = intdiv($nodeBalance, 200) + 1;
        $levelProgress = $nodeBalance % 200;
        $badges = auth()->user()->badges ?? [];
        $mastery = collect($progressWidget['mastery'] ?? []);
        $weeklyActivity = $progressWidget['weekly_activity'] ?? [];
        $dailyQuests = $progressWidget['daily_quests'] ?? [];
        $questDefinitions = [
            [
                'key' => 'php_questions',
                'title' => 'Answer 10 PHP questions',
                'target' => 10,
                'progress' => min(10, (int) ($dailyQuests['php_questions'] ?? 0)),
            ],
            [
                'key' => 'strong_score',
                'title' => 'Score 80% once',
                'target' => 1,
                'progress' => min(1, (int) ($dailyQuests['strong_score'] ?? 0)),
            ],
            [
                'key' => 'challenge_runs',
                'title' => 'Try a coding challenge',
                'target' => 1,
                'progress' => min(1, (int) ($dailyQuests['challenge_runs'] ?? 0)),
            ],
        ];
        $badgeDefinitions = [
            ['name' => 'First quiz', 'hint' => 'Complete one quiz'],
            ['name' => '500 NODE', 'hint' => 'Earn 500 NODE'],
            ['name' => '7-day streak', 'hint' => 'Practice for 7 days in a row'],
        ];
        $questDefinitions = collect($questDefinitions)->map(function (array $quest): array {
            $quest['percent'] = $quest['target'] > 0
                ? min(100, ($quest['progress'] / $quest['target']) * 100)
                : 0;

            return $quest;
        });
        $badgeDefinitions = collect($badgeDefinitions)->map(function (array $badge) use ($badges): array {
            $badge['earned'] = in_array($badge['name'], $badges, true);

            return $badge;
        });
        $mastery = $mastery->map(function (array $topic): array {
            $accuracy = min(100, max(0, (float) $topic['accuracy']));
            $topic['accuracy'] = $accuracy;
            $topic['ring_tone'] = $accuracy >= 80 ? 'text-emerald-300' : ($accuracy >= 60 ? 'text-amber-200' : 'text-rose-300');
            $topic['ring_offset'] = number_format(110 * (1 - ($accuracy / 100)), 2, '.', '');

            return $topic;
        });
    @endphp

    <div class="auth-shell min-h-[calc(100vh-4rem)] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <main class="mx-auto max-w-7xl space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-ink-muted">Practice and progress</p>
                    <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text sm:text-4xl">Today's practice</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">Pick up a quiz, work on a topic, or solve a coding challenge.</p>
                </div>
                <a href="{{ route('student.progress') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">
                    My progress
                </a>
            </header>

            <section class="app-glass-panel overflow-hidden" aria-labelledby="today-heading" x-data="{ streakVisible: true }">
                <div class="grid lg:grid-cols-[1.15fr_0.85fr]">
                    <div class="p-5 sm:p-7">
                        <p class="text-sm text-ink-muted">Good to see you, {{ auth()->user()->name }}</p>
                        <h2 id="today-heading" class="mt-2 text-2xl font-semibold tracking-tight text-ink-text sm:text-3xl">
                            {{ $activeSession ? 'Continue where you left off' : 'One quiz, one step forward' }}
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-ink-subtle">
                            @if ($todayCompleted > 0)
                                Today's practice is complete. Come back when you're ready for another.
                            @elseif ((int) (auth()->user()->quiz_streak ?? 0) > 0)
                                One quiz to keep your streak. No rush; your practice is yours to pace.
                            @else
                                Your first quiz starts your practice streak. Take it one question at a time.
                            @endif
                        </p>

                        <div class="mt-5 max-w-xl">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-medium text-ink-soft">Today’s goal</span>
                                <span class="font-mono tabular-nums text-ink-muted">{{ $todayCompleted }}/1</span>
                            </div>
                            <div class="mt-2 h-2 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="Today's quiz goal" aria-valuemin="0" aria-valuemax="1" aria-valuenow="{{ $todayCompleted }}">
                                <div class="h-full rounded-full bg-accent-300 transition-[width] duration-300" style="width: {{ $todayCompleted * 100 }}%"></div>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap items-center gap-3">
                            @if ($activeSession)
                                <a href="{{ route('student.play', $activeSession) }}" class="auth-primary-button inline-flex min-h-12 items-center justify-center px-5 text-sm font-semibold">
                                    Continue quiz
                                </a>
                            @else
                                <a href="#topic" class="auth-primary-button inline-flex min-h-12 items-center justify-center px-5 text-sm font-semibold">
                                    Start a quiz
                                </a>
                            @endif
                            <a href="{{ route('student.challenges.index') }}" class="app-action-button inline-flex min-h-11 items-center px-3 text-sm font-medium">
                                Try a coding challenge
                            </a>
                        </div>
                    </div>

                    <div class="border-t border-white/10 p-5 sm:p-7 lg:border-s lg:border-t-0">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-medium text-ink-muted">Practice streak</p>
                                <p class="mt-1 inline-flex items-center gap-2 text-2xl font-semibold tabular-nums text-ink-text">
                                    <svg class="size-5 text-amber-200" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M12.2 2.8c.7 3.2-.8 4.5-2.2 6.1-1.1 1.2-2 2.4-2 4.5a4 4 0 0 0 8 0c0-1.5-.6-2.8-1.8-4.1.1 2.2-1.1 3.2-2.2 3.4.8-3.1.4-6.8.2-9.9Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        <path d="M4.5 14.2a7.5 7.5 0 1 0 15 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                                    </svg>
                                    @if ((int) (auth()->user()->quiz_streak ?? 0) > 0)
                                        {{ auth()->user()->quiz_streak }} {{ \Illuminate\Support\Str::plural('day', auth()->user()->quiz_streak) }}
                                    @else
                                        Ready to begin
                                    @endif
                                </p>
                            </div>
                            <button type="button" @click="streakVisible = !streakVisible" :aria-pressed="(!streakVisible).toString()" class="app-action-button min-h-10 shrink-0 px-2 text-xs">
                                <span x-text="streakVisible ? 'Hide streak details' : 'Show streak details'"></span>
                            </button>
                        </div>

                        <div x-show="streakVisible" x-cloak>
                            <p class="mt-1 text-sm text-ink-subtle">
                                @if ((int) (auth()->user()->quiz_streak ?? 0) > 0)
                                    Practice today to continue it. Rest days are okay.
                                @else
                                    No streak to maintain yet. Start whenever you're ready.
                                @endif
                            </p>
                            <div class="mt-4">
                                <p class="mb-2 text-xs font-medium text-ink-muted">Practice days this week</p>
                                <div class="grid grid-cols-7 gap-2" role="list" aria-label="Practice activity over the last seven days">
                                    @foreach ($weeklyActivity as $day)
                                        <div role="listitem" class="min-w-0 text-center" aria-label="{{ \Illuminate\Support\Carbon::parse($day['date'])->format('l, F j') }}{{ $day['completed'] ? ', practice completed' : ', no completed practice' }}">
                                            <span class="mx-auto flex size-8 items-center justify-center rounded-[var(--radius-field)] border {{ $day['completed'] ? 'border-accent-400/40 bg-accent-500/20 text-accent-100' : 'border-white/10 bg-ink-900 text-ink-faint' }} {{ $day['is_today'] ? 'ring-1 ring-accent-300/50' : '' }}">
                                                @if ($day['completed'])
                                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                                @else
                                                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                                @endif
                                            </span>
                                            <span class="mt-1 block truncate text-[11px] text-ink-faint">{{ $day['label'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="mt-5 border-t border-white/10 pt-5">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-sm font-medium text-ink-muted">NODE progress</p>
                                    <p class="mt-1 inline-flex items-center gap-2 text-lg font-semibold text-ink-text">
                                        <x-node-icon class="size-5 text-accent-200" />
                                        @if ($nodeBalance > 0)
                                            {{ number_format($nodeBalance) }} NODE
                                        @elseif ($completedAssessments > 0)
                                            Keep practicing to earn NODE
                                        @else
                                            Your first quiz earns 50 NODE
                                        @endif
                                    </p>
                                </div>
                                <span class="rounded-[var(--radius-field)] border border-white/10 bg-ink-900 px-2.5 py-1 text-xs font-medium text-ink-muted">
                                    Level {{ $level }}
                                </span>
                            </div>
                            <div class="mt-3 flex items-center justify-between gap-3 text-xs text-ink-subtle">
                                <span>Next practice milestone</span>
                                <span class="font-mono tabular-nums">{{ $nodeBalance > 0 ? $levelProgress.' / 200 NODE' : 'Earn 200 to reach Level '.($level + 1) }}</span>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="NODE progress to next practice milestone" aria-valuemin="0" aria-valuemax="200" aria-valuenow="{{ $levelProgress }}">
                                <div class="h-full rounded-full bg-accent-300 transition-[width] duration-300" style="width: {{ ($levelProgress / 200) * 100 }}%"></div>
                            </div>
                            <p class="mt-2 text-xs leading-5 text-ink-faint">Each 200 NODE marks a new practice level.</p>
                        </div>
                    </div>
                </div>
            </section>

            <div class="grid gap-5 xl:grid-cols-[1.05fr_0.95fr]">
                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="daily-quests-heading">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 id="daily-quests-heading" class="text-lg font-semibold text-ink-text">Practice goals for today</h2>
                            <p class="mt-1 text-sm text-ink-subtle">Small goals to build a steady practice habit.</p>
                        </div>
                    </div>
                    <ul class="mt-4 divide-y divide-white/[0.08]">
                        @foreach ($questDefinitions as $quest)
                            <li class="py-4 first:pt-1 last:pb-1">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-ink-text">{{ $quest['title'] }}</p>
                                        <p class="mt-1 text-xs text-ink-muted">Progress {{ $quest['progress'] }} / {{ $quest['target'] }}</p>
                                    </div>
                                </div>
                                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="{{ $quest['title'] }} progress" aria-valuemin="0" aria-valuemax="{{ $quest['target'] }}" aria-valuenow="{{ $quest['progress'] }}">
                                    <div class="h-full rounded-full {{ $quest['progress'] >= $quest['target'] ? 'bg-emerald-300' : 'bg-accent-300' }}" style="width: {{ $quest['percent'] }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-5 border-t border-white/10 pt-4">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-sm font-medium text-ink-soft">Badge shelf</h3>
                            <span class="text-xs text-ink-faint">{{ count($badges) }} earned</span>
                        </div>
                        <ul class="mt-3 grid gap-2 sm:grid-cols-3">
                            @foreach ($badgeDefinitions as $badge)
                                <li class="rounded-[var(--radius-control)] border {{ $badge['earned'] ? 'border-amber-300/20 bg-amber-300/[0.06]' : 'border-white/[0.08] bg-ink-900/70' }} px-3 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <svg class="size-4 {{ $badge['earned'] ? 'text-amber-200' : 'text-ink-faint' }}" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                            <path d="m10 2 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8L10 2Z" stroke="currentColor" stroke-width="1.25" stroke-linejoin="round" />
                                        </svg>
                                        <span class="text-xs font-medium {{ $badge['earned'] ? 'text-amber-100' : 'text-ink-muted' }}">{{ $badge['name'] }}</span>
                                    </div>
                                    <p class="mt-1 text-[11px] text-ink-faint">{{ $badge['earned'] ? 'Earned' : $badge['hint'] }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>

                <div class="space-y-5">
                    <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="skill-map-heading">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h2 id="skill-map-heading" class="text-lg font-semibold text-ink-text">Skill map</h2>
                                <p class="mt-1 text-sm text-ink-subtle">Mastery from quizzes and coding challenges.</p>
                            </div>
                            <a href="{{ route('student.progress') }}" class="auth-link shrink-0 text-sm font-medium">Full progress</a>
                        </div>

                        @if ($mastery->isEmpty())
                            <div class="mt-4 border-t border-white/10 pt-4">
                                <p class="text-sm leading-6 text-ink-subtle">Your topic map will fill in as you complete quizzes or run coding challenges.</p>
                                <a href="#topic" class="auth-link mt-3 inline-flex min-h-10 items-center text-sm font-semibold">Start with a topic</a>
                            </div>
                        @else
                            <div class="mt-4 max-h-72 space-y-4 overflow-y-auto pe-1">
                                @foreach ($mastery->groupBy('language') as $language => $topics)
                                    <div>
                                        <h3 class="mb-2 text-xs font-medium text-ink-muted">{{ $language }}</h3>
                                        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                            @foreach ($topics->take(6) as $topic)
                                                <li class="min-w-0">
                                                    <div class="flex items-center gap-2.5">
                                                        <svg class="size-11 shrink-0" viewBox="0 0 40 40" role="img" aria-label="{{ $language }} {{ $topic['topic'] }} mastery {{ number_format($topic['accuracy'], 0) }} percent">
                                                            <circle cx="20" cy="20" r="17.5" fill="none" stroke="currentColor" class="text-ink-700" stroke-width="3" />
                                                            <circle cx="20" cy="20" r="17.5" fill="none" stroke="currentColor" class="student-mastery-ring-progress {{ $topic['ring_tone'] }}" stroke-width="3" stroke-linecap="round" stroke-dasharray="110" stroke-dashoffset="{{ $topic['ring_offset'] }}" transform="rotate(-90 20 20)" />
                                                        </svg>
                                                        <div class="min-w-0">
                                                            <p class="truncate text-sm font-medium text-ink-soft">{{ $topic['topic'] }}</p>
                                                            <p class="mt-0.5 text-xs tabular-nums {{ $topic['ring_tone'] }}">{{ number_format($topic['accuracy'], 0) }}%</p>
                                                        </div>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if (!empty($progressWidget['weakest_topic']))
                            @php
                                $focusTopic = $progressWidget['weakest_topic']['topic'];
                                $focusLanguage = $progressWidget['weakest_topic']['language'] ?? 'PHP';
                                if (! in_array($focusLanguage, $languageValues, true)) {
                                    $focusLanguage = 'PHP';
                                }
                            @endphp
                            <a href="{{ route('student.dashboard', ['practice_topic' => $focusTopic, 'practice_language' => $focusLanguage]) }}#topic" class="app-secondary-button mt-4 inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                Practice weakest topic
                            </a>
                        @endif
                    </section>

                    <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="practice-next-heading">
                        <div>
                            <h2 id="practice-next-heading" class="text-lg font-semibold text-ink-text">Choose your next topic</h2>
                            <p class="mt-1 text-sm text-ink-subtle">Use your scores and topic map to guide what you practice next.</p>
                        </div>
                        <a href="#topic" class="app-secondary-button mt-4 inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">Choose a topic</a>
                    </section>
                </div>
            </div>

            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(19rem,0.9fr)]">
                <section id="topic" class="app-glass-panel p-5 sm:p-6" aria-labelledby="topic-quiz-heading"
                    x-data="{
                        language: @js($selectedLanguage),
                        topic: @js(request('practice_topic', '')),
                        dartMode: '',
                        isGenerating: false,
                        timerEnabled: false,
                        showMoreLanguages: false,
                        progress: 0,
                        statusMessage: '',
                        errorMessage: '',
                        loadingMessages: [
                            'Cassie is mapping the idea...',
                            'Cassie is tracing a few code paths...',
                            'Cassie is building questions to test your understanding...',
                            'Cassie is checking your practice set...',
                        ],
                        loadingTips: [
                            'Try tracing one value at a time through the code.',
                            'Ask what changes after each loop iteration.',
                            'Work a tiny example by hand before you run the code.',
                        ],
                        messageIndex: 0,
                        tipIndex: 0,
                        _timer: null,
                        _copyTimer: null,
                        startProgress() {
                            this.progress = 3;
                            this.messageIndex = 0;
                            this.tipIndex = 0;
                            this.statusMessage = this.loadingMessages[this.messageIndex];
                            this._timer = setInterval(() => {
                                if (this.progress < 98) {
                                    this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
                                }
                            }, 400);
                            this._copyTimer = setInterval(() => {
                                this.messageIndex = (this.messageIndex + 1) % this.loadingMessages.length;
                                this.tipIndex = (this.tipIndex + 1) % this.loadingTips.length;
                                this.statusMessage = this.loadingMessages[this.messageIndex];
                            }, 3200);
                        },
                        stopProgress() {
                            if (this._timer) { clearInterval(this._timer); this._timer = null; }
                            if (this._copyTimer) { clearInterval(this._copyTimer); this._copyTimer = null; }
                        },
                        async generateQuiz() {
                            if (!this.topic.trim()) {
                                this.errorMessage = 'Enter a topic to build your quiz.';
                                this.$refs.topic.focus();
                                return;
                            }
                            if (this.isGenerating) return;
                            const secondsPerQuestion = window.normalizeQuestionTimer(this.$refs.secondsPerQuestion.value, true);
                            this.$refs.secondsPerQuestion.value = secondsPerQuestion;
                            this.isGenerating = true;
                            this.errorMessage = '';
                            this.startProgress();
                            try {
                                const response = await fetch('{{ route('student.quiz.generate') }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    },
                                    body: JSON.stringify({
                                        language: this.language,
                                        topic: this.topic.trim(),
                                        seconds_per_question: secondsPerQuestion,
                                        timer_enabled: this.timerEnabled,
                                        dart_mode: this.dartMode,
                                    }),
                                });
                                const data = await response.json();
                                if (!response.ok || !data.success) {
                                    const validationMessage = data.errors ? Object.values(data.errors).flat()[0] : null;
                                    throw new Error(validationMessage || data.message || `Request failed (${response.status})`);
                                }
                                const redirectUrl = new URL(data.redirect_url, window.location.origin);
                                if (redirectUrl.origin !== window.location.origin) throw new Error('Invalid quiz destination.');
                                this.stopProgress();
                                this.progress = 100;
                                this.statusMessage = 'Your quiz is ready. Loading...';
                                window.location.href = redirectUrl.pathname + redirectUrl.search + redirectUrl.hash;
                            } catch (error) {
                                this.stopProgress();
                                this.errorMessage = error.message || 'Quiz generation failed. Please try again.';
                                this.isGenerating = false;
                                this.progress = 0;
                            }
                        }
                    }">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="topic-quiz-heading" class="text-xl font-semibold tracking-tight text-ink-text">Start with a topic</h2>
                            <p class="mt-1 text-sm leading-6 text-ink-subtle">Build a 10-question quiz around a programming concept.</p>
                        </div>
                        <span class="text-xs text-ink-faint">Self-study</span>
                    </div>

                    <form @submit.prevent="generateQuiz" class="mt-5 space-y-4" x-show="!isGenerating">
                        <fieldset>
                            <legend class="auth-label">Choose a language</legend>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach (array_slice($programmingLanguageOptions, 0, 4) as $languageOption)
                                    <button type="button" @click="language = @js($languageOption['value'])" :aria-pressed="(language === @js($languageOption['value'])).toString()"
                                        :class="language === @js($languageOption['value']) ? 'border-accent-300/50 bg-accent-500/15 text-ink-text' : 'border-white/12 bg-ink-900 text-ink-muted hover:border-white/25 hover:text-ink-text'"
                                        class="inline-flex min-h-10 items-center gap-2 rounded-[var(--radius-field)] border px-3 text-sm font-medium transition-colors duration-quick focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                                        <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                            <path d="m6.5 5-4 5 4 5M13.5 5l4 5-4 5M11.5 3l-3 14" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        {{ $languageOption['label'] }}
                                    </button>
                                @endforeach
                                <button type="button" @click="showMoreLanguages = !showMoreLanguages" :aria-expanded="showMoreLanguages.toString()" class="app-secondary-button min-h-10 px-3 text-sm font-medium">
                                    <span x-text="showMoreLanguages ? 'Fewer languages' : 'More languages'"></span>
                                </button>
                            </div>
                            <div x-show="showMoreLanguages" x-cloak class="mt-3">
                                <label for="topic-language" class="sr-only">More programming languages</label>
                                <x-searchable-select
                                    id="topic-language"
                                    name="language"
                                    :options="$programmingLanguageOptions"
                                    :value="$selectedLanguage"
                                    placeholder="Choose another language"
                                    search-placeholder="Search languages"
                                    x-model="language"
                                />
                            </div>
                            <p x-show="!['PHP', 'JavaScript', 'TypeScript', 'Python'].includes(language)" x-cloak class="mt-2 text-xs text-ink-muted">
                                Selected language: <span class="font-medium text-ink-soft" x-text="language"></span>
                            </p>
                        </fieldset>

                        <div>
                            <label for="topic-input" class="auth-label">Topic</label>
                            <input type="text" id="topic-input" x-ref="topic" x-model="topic" @input="errorMessage = ''" :aria-invalid="errorMessage ? 'true' : null" aria-required="true" maxlength="255" placeholder="Arrays, loops, functions" class="auth-input mt-2">
                        </div>

                        <details class="rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-4">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 py-2 text-sm font-medium text-ink-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                                <span>Options</span>
                                <span class="text-xs font-normal text-ink-muted">10 questions · Timer off · Dart mode off</span>
                            </summary>
                            <div class="space-y-4 border-t border-white/10 py-4">
                                <div>
                                    <label class="inline-flex min-h-10 items-center gap-2 text-sm font-medium text-ink-soft">
                                        <input type="checkbox" x-model="timerEnabled" class="auth-checkbox">
                                        Enable a per-question timer
                                    </label>
                                    <div x-show="timerEnabled" x-cloak class="mt-2">
                                        <label for="topic-seconds-per-question" class="auth-label">Seconds per question</label>
                                        <input id="topic-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" class="auth-input mt-2"
                                            @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                            @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                                        <p class="mt-1 text-xs text-ink-subtle">Choose from 1 to 100 seconds. No timer is used by default.</p>
                                    </div>
                                </div>
                                <div>
                                    <label for="topic-dart-mode" class="auth-label">Dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                                    <x-searchable-select
                                        id="topic-dart-mode"
                                        name="dart_mode"
                                        :options="$dartModeOptions"
                                        value=""
                                        placeholder="Off"
                                        search-placeholder="Search dart modes"
                                        x-model="dartMode"
                                        class="mt-2"
                                    />
                                    <p class="mt-1 text-xs leading-5 text-ink-subtle">NODE is calculated on the server and does not change quiz accuracy.</p>
                                </div>
                                <p class="text-xs text-ink-faint">Question count is fixed at 10 for topic quizzes.</p>
                            </div>
                        </details>

                        <button type="submit" :disabled="isGenerating" class="auth-primary-button inline-flex min-h-12 w-full items-center justify-center px-5 text-sm font-semibold disabled:cursor-wait disabled:opacity-70">
                            Start topic quiz
                        </button>
                        <div x-show="errorMessage" x-cloak class="student-generation-error" role="alert">
                            <x-student-cassie state="oops" />
                            <div class="min-w-0 flex-1">
                                <p class="student-generation-error-title">Cassie hit a snag</p>
                                <p x-text="errorMessage" class="mt-1 text-sm leading-5"></p>
                                <button type="button" @click="generateQuiz()" class="student-generation-retry mt-3 min-h-11 px-4">
                                    Try again
                                </button>
                            </div>
                        </div>
                    </form>

                    <div x-show="isGenerating" x-cloak class="student-generation-state mt-6" role="status" aria-live="polite" aria-busy="true">
                        <div class="student-generation-main">
                            <x-student-cassie />
                            <div class="min-w-0">
                                <p class="student-generation-eyebrow">Building your quiz</p>
                                <p class="student-generation-message" x-text="statusMessage"></p>
                            </div>
                        </div>
                        <div class="student-generation-progress" role="progressbar" aria-label="Estimated quiz generation progress"
                            aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)"
                            :aria-valuetext="'Estimated ' + Math.round(progress) + '% while your quiz is prepared'">
                            <div class="student-generation-progress-fill" :style="'width: ' + Math.round(progress) + '%'"></div>
                        </div>
                        <div class="student-generation-tip">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M9 18h6m-5 3h4m-2-19a7 7 0 0 0-4 12.7c.8.6 1.2 1.3 1.2 2.3h5.6c0-1 .4-1.7 1.2-2.3A7 7 0 0 0 12 2Z" stroke="currentColor"
                                    stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <p><span>Practice tip</span><span x-text="loadingTips[tipIndex]"></span></p>
                        </div>
                    </div>
                </section>

                <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="live-quizzes-heading">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 id="live-quizzes-heading" class="text-lg font-semibold text-ink-text">
                                Live quizzes
                            </h2>
                            <p class="mt-1 text-sm text-ink-subtle">
                                @if ($liveSessions->contains('status', 'in_progress'))
                                    Live now · sessions open to your class roster
                                @else
                                    Sessions open to your class roster
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('student.live.join') }}" class="auth-link inline-flex min-h-10 items-center text-sm font-medium">Join by code</a>
                    </div>

                    @if ($liveSessions->isEmpty())
                        <div class="mt-4 border-t border-white/10 pt-4">
                            <p class="text-sm text-ink-subtle">No live quizzes are open for your account right now.</p>
                        </div>
                    @else
                        <ul class="mt-3 divide-y divide-white/10">
                            @foreach ($liveSessions as $liveSession)
                                @php
                                    $participant = $liveSession->participants->first();
                                @endphp
                                <li class="py-3 first:pt-1 last:pb-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h3 class="truncate text-sm font-medium text-ink-text">{{ $liveSession->quiz?->title ?? 'Live quiz' }}</h3>
                                            <p class="mt-1 flex items-center gap-2 text-xs text-ink-muted">
                                                @if ($liveSession->status === 'in_progress')
                                                    <span class="student-live-pulse size-2 shrink-0 rounded-full bg-emerald-300" aria-hidden="true"></span>
                                                    <span>Live now</span>
                                                @else
                                                    <span class="size-2 shrink-0 rounded-full bg-ink-faint" aria-hidden="true"></span>
                                                    <span>Waiting to start</span>
                                                @endif
                                            </p>
                                            @if ($liveSession->status === 'in_progress')
                                                <p class="mt-1 text-xs text-ink-faint">The instructor controls when this session ends.</p>
                                            @endif
                                        </div>
                                        @if ($participant)
                                            <a href="{{ route('student.live.lobby', $liveSession) }}" class="app-secondary-button inline-flex min-h-10 shrink-0 items-center justify-center px-3 text-xs font-semibold">
                                                Open session
                                            </a>
                                        @else
                                            <form method="POST" action="{{ route('student.live.join.store') }}" class="shrink-0">
                                                @csrf
                                                <input type="hidden" name="quiz_code" value="{{ $liveSession->quiz_code }}">
                                                <button type="submit" class="app-primary-button min-h-10 px-3 text-xs font-semibold">Join quiz</button>
                                            </form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="document-quiz-heading"
                x-data="{
                    title: '',
                    language: 'PHP',
                    count: '',
                    quizFormat: 'multiple_choice',
                    dartMode: '',
                    fileName: '',
                    isGenerating: false,
                    timerEnabled: false,
                    progress: 0,
                    errorMessage: '',
                    statusMessage: '',
                    loadingMessages: [
                        'Cassie is reading your course material...',
                        'Cassie is finding the main ideas...',
                        'Cassie is building questions from your source...',
                        'Cassie is checking each question before you begin...',
                    ],
                    loadingTips: [
                        'Your quiz is based on the content in this PDF.',
                        'A short example can make a tricky concept easier to remember.',
                        'You can review each answer after you finish.',
                    ],
                    messageIndex: 0,
                    tipIndex: 0,
                    _timer: null,
                    _copyTimer: null,
                    controller: null,
                    generationId: @js($documentGenerationId),
                    selectPdf(event) { this.fileName = event.target.files[0]?.name || ''; this.errorMessage = ''; },
                    startProgress() {
                        this.progress = 3;
                        this.messageIndex = 0;
                        this.tipIndex = 0;
                        this.statusMessage = this.loadingMessages[this.messageIndex];
                        this._timer = setInterval(() => {
                            if (this.progress < 98) this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
                        }, 500);
                        this._copyTimer = setInterval(() => {
                            this.messageIndex = (this.messageIndex + 1) % this.loadingMessages.length;
                            this.tipIndex = (this.tipIndex + 1) % this.loadingTips.length;
                            this.statusMessage = this.loadingMessages[this.messageIndex];
                        }, 3200);
                    },
                    stopProgress() {
                        if (this._timer) { clearInterval(this._timer); this._timer = null; }
                        if (this._copyTimer) { clearInterval(this._copyTimer); this._copyTimer = null; }
                    },
                    async cancelGeneration() {
                        if (!this.isGenerating) return;
                        this.controller?.abort();
                        this.stopProgress();
                        this.isGenerating = false;
                        this.progress = 0;
                        this.statusMessage = 'Generation stopped.';
                        this.$refs.pdf.value = '';
                        this.fileName = '';
                        try {
                            const response = await fetch(@js(route('student.quiz.generate.document.cancel')), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                                body: JSON.stringify({ generation_id: this.generationId }),
                                keepalive: true,
                            });
                            if (!response.ok) throw new Error('The browser upload stopped, but the server could not confirm cancellation.');
                        } catch (error) {
                            this.errorMessage = error.message || 'The server could not confirm cancellation.';
                        }
                    },
                    async generateFromPdf() {
                        if (this.isGenerating) return;
                        const file = this.$refs.pdf.files[0];
                        if (!file) { this.errorMessage = 'Select a PDF file to continue.'; return; }
                        this.isGenerating = true;
                        this.errorMessage = '';
                        this.startProgress();
                        this.controller = new AbortController();
                        try {
                            const formData = new FormData();
                            formData.append('pdf', file);
                            formData.append('title', this.title.trim());
                            formData.append('language', this.language);
                            formData.append('count', this.count || 0);
                            formData.append('seconds_per_question', window.normalizeQuestionTimer(this.$refs.secondsPerQuestion.value, true));
                            formData.append('timer_enabled', this.timerEnabled ? '1' : '0');
                            formData.append('generation_id', this.generationId);
                            formData.append('quiz_format', this.quizFormat);
                            formData.append('dart_mode', this.dartMode);
                            formData.append('_token', '{{ csrf_token() }}');
                            const response = await fetch('{{ route('student.quiz.generate.document') }}', {
                                method: 'POST',
                                headers: { 'Accept': 'application/json' },
                                body: formData,
                                signal: this.controller.signal,
                            });
                            const data = await response.json();
                            if (!response.ok || !data.success) throw new Error(data.message || `Request failed (${response.status})`);
                            const redirectUrl = new URL(data.redirect_url, window.location.origin);
                            if (redirectUrl.origin !== window.location.origin) throw new Error('Invalid quiz destination.');
                            this.stopProgress();
                            this.progress = 100;
                            this.statusMessage = `${data.question_count} questions generated. Loading your quiz...`;
                            window.location.href = redirectUrl.pathname + redirectUrl.search + redirectUrl.hash;
                        } catch (error) {
                            this.stopProgress();
                            if (error.name === 'AbortError') return;
                            this.errorMessage = error.message || 'Quiz generation failed. Please try again later.';
                            this.isGenerating = false;
                            this.progress = 0;
                        } finally {
                            this.controller = null;
                        }
                    }
                }">
                <details>
                    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-[var(--radius-control)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                        <span>
                            <span id="document-quiz-heading" class="block text-base font-semibold text-ink-text">Build a quiz from a PDF</span>
                            <span class="mt-1 block text-sm text-ink-subtle">Optional · use questions grounded in your course material</span>
                        </span>
                        <span class="text-sm text-ink-muted" aria-hidden="true">Show</span>
                    </summary>

                    <div class="mt-5 border-t border-white/10 pt-5">
                        <form @submit.prevent="generateFromPdf" class="space-y-4" x-show="!isGenerating">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="document-title" class="auth-label">Quiz title</label>
                                    <input id="document-title" type="text" x-model="title" required maxlength="255" class="auth-input mt-2" placeholder="e.g. Data structures review">
                                </div>
                                <div>
                                    <label for="document-language" class="auth-label">Programming language</label>
                                    <x-searchable-select
                                        id="document-language"
                                        name="language"
                                        :options="$programmingLanguageOptions"
                                        value="PHP"
                                        placeholder="Choose a programming language"
                                        search-placeholder="Search languages"
                                        x-model="language"
                                    />
                                </div>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label for="document-count" class="auth-label">Question count <span class="font-normal text-ink-subtle">(optional)</span></label>
                                    <input id="document-count" type="number" x-model="count" min="0" max="150" class="auth-input mt-2" placeholder="Automatic">
                                    <p class="mt-1 text-xs leading-5 text-ink-subtle">Blank or 0: generate up to 150. Fewer questions are returned when the source contains fewer.</p>
                                </div>
                                <div>
                                    <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                                        <input type="checkbox" x-model="timerEnabled" class="auth-checkbox">
                                        Enable per-question timer
                                    </label>
                                    <div x-show="timerEnabled" x-cloak class="mt-2">
                                        <label for="document-seconds-per-question" class="auth-label">Seconds per question</label>
                                        <input id="document-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" class="auth-input mt-2"
                                            @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                            @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                                        <p class="mt-1 text-xs leading-5 text-ink-subtle">Off by default. Choose 1–100 seconds when enabled.</p>
                                    </div>
                                </div>
                                <div>
                                    <label for="document-format" class="auth-label">Question format</label>
                                    <x-searchable-select
                                        id="document-format"
                                        name="quiz_format"
                                        :options="[
                                            ['value' => 'multiple_choice', 'label' => 'Multiple choice'],
                                            ['value' => 'fill_in_the_blank', 'label' => 'Fill in the blank'],
                                        ]"
                                        value="multiple_choice"
                                        placeholder="Choose a question format"
                                        search-placeholder="Search formats"
                                        x-model="quizFormat"
                                    />
                                    <p class="mt-1 text-xs leading-5 text-ink-subtle" x-text="quizFormat === 'multiple_choice' ? 'Four answer choices.' : 'Type a short answer.'"></p>
                                </div>
                                <div>
                                    <label for="document-dart-mode" class="auth-label">Dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                                    <x-searchable-select
                                        id="document-dart-mode"
                                        name="dart_mode"
                                        :options="$dartModeOptions"
                                        value=""
                                        placeholder="Off"
                                        search-placeholder="Search dart modes"
                                        x-model="dartMode"
                                    />
                                    <p class="mt-1 text-xs leading-5 text-ink-subtle">Answer selector requires multiple-choice questions.</p>
                                </div>
                            </div>
                            <div>
                                <label for="document-pdf" class="auth-label">PDF file</label>
                                <input id="document-pdf" type="file" x-ref="pdf" accept="application/pdf" required @change="selectPdf($event)" class="professor-file-input mt-2 block w-full" aria-describedby="student-pdf-guidance">
                                <p id="student-pdf-guidance" class="mt-1 text-xs leading-5 text-ink-subtle">PDF only · maximum 20 MB. Text is extracted locally when possible; if extraction requires a provider, Gemini may receive the PDF. Extracted text is sent to Groq for quiz generation. Review provider data-handling terms before uploading sensitive material.</p>
                                <p x-show="fileName" x-cloak class="mt-2 break-all text-xs text-accent-200" aria-live="polite"><span class="font-semibold">Selected:</span> <span x-text="fileName"></span></p>
                            </div>
                            <button type="submit" :disabled="isGenerating" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold disabled:cursor-wait disabled:opacity-70">
                                Generate quiz from PDF
                            </button>
                            <div x-show="errorMessage" x-cloak class="space-y-3">
                                <div class="student-generation-error" role="alert">
                                    <x-student-cassie state="oops" />
                                    <div class="min-w-0 flex-1">
                                        <p class="student-generation-error-title">Cassie hit a snag</p>
                                        <p x-text="errorMessage" class="mt-1 text-sm leading-5"></p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-3">
                                    <button type="button" @click="generateFromPdf()" class="app-secondary-button min-h-11 px-4 text-sm font-semibold">Retry</button>
                                    <a href="#topic" class="auth-link inline-flex min-h-11 items-center text-sm font-semibold">Switch to topic quiz</a>
                                </div>
                            </div>
                        </form>

                        <div x-show="isGenerating" x-cloak class="student-generation-state" role="status" aria-live="polite" aria-busy="true">
                            <div class="student-generation-main">
                                <x-student-cassie />
                                <div class="min-w-0">
                                    <p class="student-generation-eyebrow">Making a quiz from your PDF</p>
                                    <p class="student-generation-message" x-text="statusMessage"></p>
                                </div>
                            </div>
                            <div class="student-generation-progress" role="progressbar" aria-label="Estimated document quiz generation progress"
                                aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)"
                                :aria-valuetext="'Estimated ' + Math.round(progress) + '% while your document quiz is prepared'">
                                <div class="student-generation-progress-fill" :style="'width: ' + Math.round(progress) + '%'"></div>
                            </div>
                            <div class="student-generation-tip">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M9 18h6m-5 3h4m-2-19a7 7 0 0 0-4 12.7c.8.6 1.2 1.3 1.2 2.3h5.6c0-1 .4-1.7 1.2-2.3A7 7 0 0 0 12 2Z" stroke="currentColor"
                                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <p><span>While you wait</span><span x-text="loadingTips[tipIndex]"></span></p>
                            </div>
                            <div class="student-generation-footer">
                                <p>Keep this page open while your document is processed.</p>
                                <button type="button" @click="cancelGeneration()" class="student-generation-cancel min-h-11 px-4">
                                    Cancel generation
                                </button>
                            </div>
                        </div>
                    </div>
                </details>
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="recent-progress-heading">
                <div class="flex items-baseline justify-between gap-3">
                    <div>
                        <h2 id="recent-progress-heading" class="text-lg font-semibold text-ink-text">Recent progress</h2>
                        <p class="mt-1 text-sm text-ink-subtle">A quick look at your latest completed quizzes.</p>
                    </div>
                    <a href="{{ route('student.history') }}" class="auth-link text-sm font-medium">Quiz history</a>
                </div>

                @forelse ($progressWidget['recent_attempts'] as $attempt)
                    @php
                        $score = max(0, min(100, (float) $attempt['score']));
                        $scoreTone = $score >= 80 ? 'text-emerald-200' : ($score >= 60 ? 'text-amber-200' : 'text-rose-200');
                        $scoreBar = $score >= 80 ? 'bg-emerald-300' : ($score >= 60 ? 'bg-amber-300' : 'bg-rose-300');
                    @endphp
                    <a href="{{ route('student.history', ['type' => $attempt['type'], 'attempt_id' => $attempt['id']]) }}" class="mt-4 block rounded-[var(--radius-control)] px-2 py-3 transition-colors duration-quick hover:bg-white/[0.035] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex min-w-0 items-center gap-2.5">
                                <svg class="size-4 shrink-0 {{ $scoreTone }}" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    @if ($score >= 80)
                                        <circle cx="10" cy="10" r="7.5" stroke="currentColor" stroke-width="1.4" />
                                        <path d="m6.5 10 2.2 2.2 4.8-5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                                    @elseif ($score >= 60)
                                        <circle cx="10" cy="10" r="7.5" stroke="currentColor" stroke-width="1.4" />
                                        <path d="M6.5 10h7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                                    @else
                                        <path d="M10 3v10m0 0 4-4m-4 4-4-4M4 16.5h12" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                                    @endif
                                </svg>
                                <span class="truncate text-sm font-medium text-ink-text">{{ $attempt['label'] }}</span>
                            </span>
                            <span class="shrink-0 font-mono text-sm tabular-nums {{ $scoreTone }}">{{ number_format($score, 0) }}%</span>
                        </div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-ink-700" role="progressbar" aria-label="Score for {{ $attempt['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($score) }}">
                            <div class="h-full rounded-full {{ $scoreBar }}" style="width: {{ $score }}%"></div>
                        </div>
                        <p class="mt-1 text-xs text-ink-muted">
                            {{ $attempt['type'] === 'live' ? 'Live assessment' : 'Self-study' }}
                            <span aria-hidden="true">·</span>
                            {{ $attempt['taken_at']->diffForHumans() }}
                        </p>
                    </a>
                @empty
                    <div class="mt-4 border-t border-white/10 pt-4">
                        <p class="text-sm font-medium text-ink-text">Your first quiz earns 50 NODE</p>
                        <p class="mt-1 text-sm text-ink-subtle">Start with a topic and your completed score will appear here.</p>
                        <a href="#topic" class="auth-link mt-3 inline-flex min-h-10 items-center text-sm font-semibold">Choose a topic</a>
                    </div>
                @endforelse
            </section>
        </main>
    </div>
</x-app-layout>
