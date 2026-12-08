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
        $nodeBalance = max(0, (int) (auth()->user()->node_balance ?? 0));
        $level = intdiv($nodeBalance, 200) + 1;
        $levelProgress = $nodeBalance % 200;
        $streak = max(0, (int) (auth()->user()->quiz_streak ?? 0));
        $badges = auth()->user()->badges ?? [];
        $mastery = collect($progressWidget['mastery'] ?? []);
        $weeklyActivity = $progressWidget['weekly_activity'] ?? [];
        $dailyQuests = $progressWidget['daily_quests'] ?? [];
        $recentAttempts = collect($progressWidget['recent_attempts'] ?? [])
            ->sortByDesc('taken_at')
            ->values();
        $recentTopics = $recentAttempts
            ->where('type', 'self_study')
            ->pluck('topic')
            ->filter(fn ($topic) => is_string($topic) && trim($topic) !== '')
            ->unique()
            ->take(3)
            ->values();
        $suggestedTopics = $mastery
            ->sortBy('accuracy')
            ->pluck('topic')
            ->filter(fn ($topic) => is_string($topic) && trim($topic) !== '')
            ->merge(['Loops', 'Arrays', 'Functions', 'Conditionals'])
            ->diff($recentTopics)
            ->unique()
            ->take(4)
            ->values();
        if ($suggestedTopics->isEmpty()) {
            $suggestedTopics = collect(['Loops', 'Arrays', 'Functions', 'Conditionals']);
        }
        $latestSelfStudyAttempt = $recentAttempts->first(fn (array $attempt) => $attempt['type'] === 'self_study');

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
            $quest['ring_offset'] = number_format(110 * (1 - ($quest['percent'] / 100)), 2, '.', '');
            $quest['completed'] = $quest['progress'] >= $quest['target'];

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
            $topic['tile_tone'] = $accuracy >= 80 ? 'strong' : ($accuracy >= 60 ? 'building' : 'focus');
            $topic['level_label'] = $accuracy >= 80 ? 'Strong' : ($accuracy >= 60 ? 'Building' : 'Focus');

            return $topic;
        });

        $weakestTopic = $progressWidget['weakest_topic'] ?? null;
        $focusTopic = $weakestTopic['topic'] ?? null;
        $focusLanguage = $weakestTopic['language'] ?? 'PHP';
        if (! in_array($focusLanguage, $languageValues, true)) {
            $focusLanguage = 'PHP';
        }
        $recommendedTopic = $focusTopic ?? ($latestSelfStudyAttempt['topic'] ?? null);
        $recommendedLanguage = $focusTopic
            ? $focusLanguage
            : ($latestSelfStudyAttempt['language'] ?? $selectedLanguage);
        if (! in_array($recommendedLanguage, $languageValues, true)) {
            $recommendedLanguage = 'PHP';
        }
        $chooseOwnStartsOpen = request()->filled('practice_topic') || request()->filled('practice_language');
    @endphp

    <div class="student-dashboard min-h-[calc(100vh-4rem)] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        <div class="student-dashboard-content mx-auto max-w-7xl"
            x-data="{ chooseOwnOpen: @js($chooseOwnStartsOpen) }"
            @click="if ($event.target.closest('a') && $event.target.closest('a').hash === '#topic') chooseOwnOpen = true">
            <header class="student-dashboard-header">
                <div>
                    <p class="student-dashboard-kicker">Practice and progress</p>
                    <h1 id="today-heading">Today's practice</h1>
                    <p class="student-dashboard-intro">Choose a topic, pick up a live assessment, or explore a skill.</p>
                </div>
                <a href="{{ route('student.progress') }}" class="student-dashboard-progress-link min-h-11">
                    My progress
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </a>
            </header>

            <section class="student-dashboard-next-step" aria-labelledby="student-next-step-heading">
                <div>
                    <p class="student-dashboard-kicker">Your next step</p>
                    @if ($activeSession)
                        <h2 id="student-next-step-heading">Continue learning</h2>
                        <p>Pick up your active {{ $activeSession->language }} quiz on {{ $activeSession->topic }}.</p>
                    @elseif ($focusTopic)
                        <h2 id="student-next-step-heading">Practice {{ $recommendedTopic }}</h2>
                        <p>Your current mastery is {{ number_format((float) $weakestTopic['accuracy'], 0) }}%. A focused quiz is ready when you are.</p>
                    @elseif ($latestSelfStudyAttempt)
                        <h2 id="student-next-step-heading">Continue learning</h2>
                        <p>Pick up where you left off with {{ $recommendedTopic }}.</p>
                    @else
                        <h2 id="student-next-step-heading">Start your first quiz</h2>
                        <p>Choose a language and topic to build a practice set.</p>
                    @endif
                </div>
                @if ($activeSession)
                    <a href="{{ route('student.play', $activeSession) }}" class="student-dashboard-next-action min-h-11">
                        Continue learning
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                @elseif ($recommendedTopic)
                    <a href="{{ route('student.dashboard', ['practice_topic' => $recommendedTopic, 'practice_language' => $recommendedLanguage]) }}#topic"
                        class="student-dashboard-next-action min-h-11">
                        Practice {{ $recommendedTopic }}
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                @else
                    <button type="button" class="student-dashboard-next-action min-h-11"
                        @click="chooseOwnOpen = true; $nextTick(() => $refs.chooseOwnSummary.focus())">
                        Choose your own
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                @endif
            </section>

            <section class="student-dashboard-hero" aria-label="Start a quiz and check your practice progress">
                <details id="choose-your-own" class="student-dashboard-choose-own"
                    x-ref="chooseOwn" :open="chooseOwnOpen" @toggle="chooseOwnOpen = $el.open">
                    <summary x-ref="chooseOwnSummary">
                        <span>Choose your own</span>
                        <span>Language, topic, difficulty and format</span>
                    </summary>
                    @include('student.partials.topic-quiz-starter')
                </details>

                <aside class="student-dashboard-rail">
                    <section class="student-dashboard-streak" aria-labelledby="streak-heading">
                        <div class="student-dashboard-streak-head">
                            <svg class="student-dashboard-flame" viewBox="0 0 32 40" fill="none" aria-hidden="true">
                                <path d="M16.3 2.8c1.1 5.2-1.3 7.3-3.5 9.9-1.8 1.9-3.2 3.9-3.2 7.3a6.4 6.4 0 0 0 12.8 0c0-2.5-1-4.5-2.9-6.6.2 3.6-1.8 5.2-3.6 5.5 1.3-5 .7-11-.3-16.1Z" fill="currentColor" />
                                <path d="M4 22.5a12 12 0 1 0 24 0" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                            </svg>
                            <div>
                                <h2 id="streak-heading">Practice streak</h2>
                                <p class="student-dashboard-streak-count">
                                    @if ($streak > 0)
                                        {{ $streak }} {{ \Illuminate\Support\Str::plural('day', $streak) }}
                                    @else
                                        Start today
                                    @endif
                                </p>
                            </div>
                        </div>
                        <p class="student-dashboard-streak-copy">
                            @if ($streak > 0)
                                Practice today to continue it. Rest days are okay.
                            @else
                                Your first quiz starts your streak.
                            @endif
                        </p>
                        <div class="student-dashboard-week" role="list" aria-label="Practice activity over the last seven days">
                            @foreach ($weeklyActivity as $day)
                                <div class="student-dashboard-week-day" role="listitem" aria-label="{{ \Illuminate\Support\Carbon::parse($day['date'])->format('l, F j') }}{{ $day['completed'] ? ', practice completed' : ', no completed practice' }}">
                                    <span class="{{ $day['completed'] ? 'is-complete' : '' }} {{ $day['is_today'] ? 'is-today' : '' }}">
                                        @if ($day['completed'])
                                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                                <path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        @else
                                            <span aria-hidden="true"></span>
                                        @endif
                                    </span>
                                    <span>{{ $day['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    <section class="student-dashboard-node" aria-labelledby="node-heading">
                        <div class="student-dashboard-node-ring" role="img" aria-label="Level {{ $level }}. {{ $levelProgress }} of 200 NODE to the next level.">
                            <svg viewBox="0 0 88 88" aria-hidden="true">
                                <circle cx="44" cy="44" r="37" class="student-dashboard-node-track" />
                                <circle cx="44" cy="44" r="37" class="student-dashboard-node-progress"
                                    stroke-dasharray="232.48"
                                    stroke-dashoffset="{{ number_format(232.48 * (1 - ($levelProgress / 200)), 2, '.', '') }}" />
                            </svg>
                            <span>
                                <span>Level</span>
                                <strong>{{ $level }}</strong>
                            </span>
                        </div>
                        <div class="student-dashboard-node-copy">
                            <h2 id="node-heading">NODE level</h2>
                            <p class="student-dashboard-node-balance">
                                <x-node-icon class="size-5" />
                                @if ($nodeBalance > 0)
                                    {{ number_format($nodeBalance) }} NODE
                                @elseif ($completedAssessments > 0)
                                    Keep earning NODE
                                @else
                                    Your first quiz earns 50 NODE
                                @endif
                            </p>
                            <p class="student-dashboard-node-next">
                                {{ $nodeBalance > 0 ? $levelProgress.' / 200 NODE to next level' : 'Earn 200 to reach Level '.($level + 1) }}
                            </p>
                            <p class="student-dashboard-node-footnote">Each 200 NODE marks a new practice level.</p>
                        </div>
                    </section>
                </aside>
            </section>

            @if ($liveSessions->isNotEmpty())
                <section class="student-dashboard-live" aria-labelledby="live-quizzes-heading">
                    <div class="student-dashboard-live-heading">
                        <div>
                            <p class="student-dashboard-kicker">Classroom</p>
                            <h2 id="live-quizzes-heading">Live quizzes are open</h2>
                            <p>Join a session shared with your class roster.</p>
                        </div>
                        <a href="{{ route('student.live.join') }}" class="student-dashboard-code-link min-h-11">
                            Join with code
                        </a>
                    </div>
                    <ul class="student-dashboard-live-list">
                        @foreach ($liveSessions as $liveSession)
                            @php
                                $participant = $liveSession->participants->first();
                            @endphp
                            <li class="student-dashboard-live-item">
                                <div class="student-dashboard-live-status">
                                    @if ($liveSession->status === 'in_progress')
                                        <span class="student-dashboard-live-dot is-active" aria-hidden="true"></span>
                                        <span>Live now</span>
                                    @else
                                        <span class="student-dashboard-live-dot" aria-hidden="true"></span>
                                        <span>Waiting to start</span>
                                    @endif
                                </div>
                                <div class="student-dashboard-live-info">
                                    <h3>{{ $liveSession->quiz?->title ?? 'Live quiz' }}</h3>
                                    @if ($liveSession->status === 'in_progress')
                                        <p>Your instructor controls when this session ends.</p>
                                    @endif
                                </div>
                                @if ($participant)
                                    <a href="{{ route('student.live.lobby', $liveSession) }}"
                                        class="student-dashboard-live-action {{ $loop->first ? 'is-primary' : '' }} min-h-11">
                                        Open session
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('student.live.join.store') }}" class="student-dashboard-live-form">
                                        @csrf
                                        <input type="hidden" name="quiz_code" value="{{ $liveSession->quiz_code }}">
                                        <button type="submit" class="student-dashboard-live-action {{ $loop->first ? 'is-primary' : '' }} min-h-11">
                                            Join quiz
                                        </button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @else
                <div class="student-dashboard-join">
                    <span>Have a class session code?</span>
                    <a href="{{ route('student.live.join') }}" class="student-dashboard-code-link min-h-11">Join with code</a>
                </div>
            @endif

            <details class="mt-6 overflow-hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-900/45">
                <summary class="flex min-h-14 cursor-pointer list-none flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 sm:px-6">
                    <span class="font-semibold text-ink-text">More practice and progress</span>
                    <span class="text-ink-subtle">Quests, skills, recent scores, and PDF quizzes</span>
                </summary>
                <div class="space-y-6 border-t border-white/10 px-4 py-5 sm:px-6">
            <section class="student-dashboard-quests" aria-labelledby="daily-quests-heading">
                <div class="student-dashboard-section-heading">
                    <div>
                        <p class="student-dashboard-kicker">A little progress adds up</p>
                        <h2 id="daily-quests-heading">Daily quests</h2>
                        <p>Short goals for a steady practice habit.</p>
                    </div>
                    <a href="{{ route('student.challenges.index') }}" class="student-dashboard-text-link min-h-11">
                        Coding challenges
                    </a>
                </div>

                <ul class="student-dashboard-quest-list">
                    @foreach ($questDefinitions as $quest)
                        <li class="student-dashboard-quest {{ $quest['completed'] ? 'is-complete' : '' }}">
                            <div class="student-dashboard-quest-progress">
                                <svg viewBox="0 0 44 44" role="img"
                                    aria-label="{{ $quest['title'] }}: {{ $quest['progress'] }} of {{ $quest['target'] }}">
                                    <circle cx="22" cy="22" r="17.5" class="student-dashboard-quest-track" />
                                    <circle cx="22" cy="22" r="17.5" class="student-dashboard-quest-ring"
                                        stroke-dasharray="110"
                                        stroke-dashoffset="{{ $quest['ring_offset'] }}" />
                                </svg>
                                <span>{{ $quest['progress'] }}/{{ $quest['target'] }}</span>
                            </div>
                            <div class="student-dashboard-quest-copy">
                                <h3>{{ $quest['title'] }}</h3>
                                <p>{{ $quest['progress'] }} of {{ $quest['target'] }} complete</p>
                                <div class="student-dashboard-reward">
                                    <x-node-icon class="size-4" />
                                    <span>Bonus NODE</span>
                                </div>
                            </div>
                            @if ($quest['completed'])
                                <span class="student-dashboard-quest-status">
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="m4 10 4 4 8-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                    Done
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="student-dashboard-badges">
                    <div class="student-dashboard-badges-heading">
                        <h3>Milestones</h3>
                        <span>{{ count($badges) }} earned</span>
                    </div>
                    <ul>
                        @foreach ($badgeDefinitions as $badge)
                            <li class="{{ $badge['earned'] ? 'is-earned' : '' }}">
                                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="m10 2 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8L10 2Z" stroke="currentColor" stroke-width="1.25" stroke-linejoin="round" />
                                </svg>
                                <span>{{ $badge['name'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="student-dashboard-skills" aria-labelledby="skill-map-heading">
                <div class="student-dashboard-section-heading">
                    <div>
                        <p class="student-dashboard-kicker">Skills in motion</p>
                        <h2 id="skill-map-heading">Skill map</h2>
                        <p>Mastery from quizzes and coding challenges.</p>
                    </div>
                    <div class="student-dashboard-section-links">
                        <a href="{{ route('student.progress') }}" class="student-dashboard-text-link min-h-11">Full progress</a>
                        <a href="{{ route('student.challenges.index') }}" class="student-dashboard-text-link min-h-11">Practice code</a>
                    </div>
                </div>

                @if ($mastery->isEmpty())
                    <div class="student-dashboard-empty">
                        <x-student-cassie class="student-dashboard-empty-cassie" />
                        <div>
                            <h3>Your map starts with one attempt</h3>
                            <p>Complete a quiz or run a coding challenge to see your strengths take shape.</p>
                            <a href="#topic" class="student-dashboard-inline-action min-h-11">Start with a topic</a>
                        </div>
                    </div>
                @else
                    <div class="student-dashboard-skill-groups">
                        @foreach ($mastery->groupBy('language') as $language => $topics)
                            <div>
                                <h3 class="student-dashboard-language-heading">{{ $language }}</h3>
                                <ul class="student-dashboard-skill-list">
                                    @foreach ($topics->take(6) as $topic)
                                        <li class="student-dashboard-skill-tile is-{{ $topic['tile_tone'] }}">
                                            <div class="student-dashboard-skill-topline">
                                                <span>{{ $topic['level_label'] }}</span>
                                                <span>{{ $topic['attempts'] }} {{ \Illuminate\Support\Str::plural('attempt', $topic['attempts']) }}</span>
                                            </div>
                                            <h4>{{ $topic['topic'] }}</h4>
                                            <p class="student-dashboard-skill-score">{{ number_format($topic['accuracy'], 0) }}% mastery</p>
                                            <div class="student-dashboard-skill-meter" role="progressbar"
                                                aria-label="{{ $language }} {{ $topic['topic'] }} mastery"
                                                aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($topic['accuracy']) }}">
                                                <span style="width: {{ $topic['accuracy'] }}%"></span>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($focusTopic)
                    <div class="student-dashboard-focus">
                        <div>
                            <h3 id="practice-next-heading">Best next focus</h3>
                            <p>{{ $focusTopic }} · {{ $focusLanguage }} · {{ number_format($weakestTopic['accuracy'], 0) }}% mastery</p>
                        </div>
                        <a href="{{ route('student.dashboard', ['practice_topic' => $focusTopic, 'practice_language' => $focusLanguage]) }}#topic"
                            class="student-dashboard-focus-action min-h-11">
                            Practice weakest topic
                        </a>
                    </div>
                @elseif ($mastery->isEmpty())
                    <h3 id="practice-next-heading" class="sr-only">Best next focus</h3>
                @endif
            </section>

            <section class="student-dashboard-recent" aria-labelledby="recent-progress-heading">
                <div class="student-dashboard-section-heading">
                    <div>
                        <p class="student-dashboard-kicker">Your learning trail</p>
                        <h2 id="recent-progress-heading">Recent progress</h2>
                        @if ($latestSelfStudyAttempt)
                            <p>Beat your last self-study score of {{ number_format($latestSelfStudyAttempt['score'], 0) }}% in {{ $latestSelfStudyAttempt['topic'] }}.</p>
                        @else
                            <p>Your next self-study quiz will give you a score to beat.</p>
                        @endif
                    </div>
                    <a href="{{ route('student.history') }}" class="student-dashboard-text-link min-h-11">Quiz history</a>
                </div>

                @if ($recentAttempts->isEmpty())
                    <div class="student-dashboard-empty student-dashboard-recent-empty">
                        <x-student-cassie class="student-dashboard-empty-cassie" />
                        <div>
                            <h3>Your first score is waiting</h3>
                            <p>Start a topic quiz. Your completed score and next step will show up here.</p>
                            <a href="#topic" class="student-dashboard-inline-action min-h-11">Choose a topic</a>
                        </div>
                    </div>
                @else
                    <ul class="student-dashboard-attempt-list">
                        @foreach ($recentAttempts as $attempt)
                            @php
                                $score = max(0, min(100, (float) $attempt['score']));
                                $scoreTone = $score >= 80 ? 'strong' : ($score >= 60 ? 'building' : 'focus');
                                $scoreOffset = number_format(138.23 * (1 - ($score / 100)), 2, '.', '');
                            @endphp
                            <li>
                                <a href="{{ route('student.history', ['type' => $attempt['type'], 'attempt_id' => $attempt['id']]) }}"
                                    class="student-dashboard-attempt">
                                    <svg class="student-dashboard-score-ring is-{{ $scoreTone }}" viewBox="0 0 56 56" role="img"
                                        aria-label="Score {{ number_format($score, 0) }} percent">
                                        <circle cx="28" cy="28" r="22" class="student-dashboard-score-track" />
                                        <circle cx="28" cy="28" r="22" class="student-dashboard-score-progress"
                                            stroke-dasharray="138.23" stroke-dashoffset="{{ $scoreOffset }}" />
                                        <text x="28" y="31" text-anchor="middle">{{ number_format($score, 0) }}%</text>
                                    </svg>
                                    <span class="student-dashboard-attempt-copy">
                                        <span class="student-dashboard-attempt-title">{{ $attempt['label'] }}</span>
                                        <span class="student-dashboard-attempt-meta">
                                            {{ $attempt['type'] === 'live' ? 'Live assessment' : 'Self-study' }}
                                            <span aria-hidden="true">·</span>
                                            {{ $attempt['taken_at']->diffForHumans() }}
                                        </span>
                                    </span>
                                    <svg class="student-dashboard-attempt-arrow" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @include('student.partials.pdf-quiz-builder')
                </div>
            </details>
        </div>
    </div>
</x-app-layout>
