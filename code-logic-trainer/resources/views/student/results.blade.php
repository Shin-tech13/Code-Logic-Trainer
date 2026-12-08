<x-app-layout>
    @php
        $questionCount = $session->questions->count();
        $score = (int) $session->score;
        $scorePercent = $questionCount > 0 ? (int) round(($score / $questionCount) * 100) : 0;
        $answers = $session->answers ?? [];
        $missedQuestions = $session->questions
            ->filter(fn ($question) => ! $question->isCorrectAnswer($answers[$question->id] ?? null))
            ->values();
        $nodeAwarded = max(0, (int) ($rewards['node_awarded'] ?? 0));
        $nodeBonus = max(0, (int) ($rewards['node_bonus'] ?? 0));
        $streak = max(0, (int) ($rewards['streak'] ?? 0));
        $totalNode = max(0, (int) ($rewards['total_node'] ?? 0));
        $previousNode = max(0, $totalNode - $nodeAwarded);
        $previousLevel = intdiv($previousNode, 200) + 1;
        $currentLevel = intdiv($totalNode, 200) + 1;
        $leveledUp = $currentLevel > $previousLevel;
        $badges = $rewards['badges'] ?? [];
        $newBadges = [];

        if ($previousNode < 500 && $totalNode >= 500 && in_array('500 NODE', $badges, true)) {
            $newBadges[] = '500 NODE';
        }
    @endphp

    <div class="student-results-page relative min-h-[calc(100vh-4rem)] px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div
            x-data="{ visible: true }"
            x-show="visible"
            x-transition.opacity.duration.300ms
            x-init="window.setTimeout(() => visible = false, 4500)"
            class="student-result-reward-toast"
            role="status"
            aria-live="polite"
        >
            <x-node-icon class="size-5 text-amber-200" />
            <span class="flex-1 font-semibold">+{{ $nodeAwarded }} NODE earned</span>
            <button type="button" @click="visible = false" aria-label="Dismiss NODE reward message">
                <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                </svg>
            </button>
        </div>

        <main class="mx-auto max-w-4xl space-y-6">
            <section class="student-results-hero" aria-labelledby="results-heading">
                @if ($scorePercent >= 80)
                    <div class="student-results-confetti" aria-hidden="true">
                        <span></span><span></span><span></span><span></span>
                        <span></span><span></span><span></span><span></span>
                    </div>
                @endif

                <div class="student-results-content">
                    <header class="student-results-header">
                        <div>
                            <p class="student-results-kicker">Self-study complete</p>
                            <h1 id="results-heading" class="mt-1 text-3xl font-extrabold tracking-tight text-ink-text sm:text-4xl">
                                Quiz complete
                            </h1>
                            <p class="mt-2 text-sm leading-6 text-ink-muted">{{ $session->language }} · {{ $session->topic }}</p>
                            <span class="mt-2 inline-flex">
                                <x-student-difficulty-badge :level="$session->difficulty ?? 'intermediate'" />
                            </span>
                        </div>
                        <span class="student-results-level">Level {{ $currentLevel }}</span>
                    </header>

                    <div class="student-results-main">
                        <div class="student-results-score">
                            <x-student-score-ring :score="$score" :total="$questionCount" />
                            <p class="student-results-points">
                                Correct-answer Points: <strong>{{ $score }} / {{ $questionCount }}</strong>
                            </p>
                        </div>

                        <div class="student-results-reward">
                            <p class="student-results-reward-label">Quiz reward</p>
                            <div class="student-results-node">
                                <x-node-icon class="size-7 text-amber-200" />
                                <p><strong>+{{ $nodeAwarded }}</strong> NODE earned this quiz</p>
                            </div>
                            <div class="student-results-stats">
                                <div>
                                    <span>Balance</span>
                                    <strong>{{ number_format($totalNode) }} NODE</strong>
                                </div>
                                <div>
                                    <span>Streak</span>
                                    <strong>{{ $streak }} {{ \Illuminate\Support\Str::plural('day', $streak) }}</strong>
                                </div>
                                <div>
                                    <span>Bonus</span>
                                    <strong>+{{ $nodeBonus }} NODE</strong>
                                </div>
                            </div>

                            @if (count($badges) > 0)
                                <div class="student-results-badges" aria-label="Badges earned">
                                    <p>Your badges</p>
                                    <div>
                                        @foreach ($badges as $badge)
                                            <span class="student-results-badge">
                                                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                                    <path d="M10 2.5 12 4l2.5-.2.5 2.5 2 1.7-1.2 2.3.4 2.5-2.4.8-1.3 2.1-2.5-.7-2.5.7-1.3-2.1-2.4-.8.4-2.5L2.5 8l2-1.7L5 3.8 7.5 4 10 2.5Z"
                                                        stroke="currentColor" stroke-width="1.3" stroke-linejoin="round" />
                                                    <path d="m7 9.8 2 2 4-4" stroke="currentColor" stroke-width="1.3"
                                                        stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                                {{ $badge }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <a href="{{ route('student.dashboard', ['practice_topic' => $session->topic, 'practice_language' => $session->language]) }}#topic" class="student-primary-button mt-5 min-h-12 px-6">
                                {{ $missedQuestions->isNotEmpty() ? 'Practice these topics' : 'Practice '.$session->topic.' again' }}
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            @if ($missedQuestions->isNotEmpty())
                <section class="student-results-missed" aria-labelledby="missed-concepts-heading">
                    <header>
                        <div>
                            <p class="student-results-kicker">Use the hint, then try again</p>
                            <h2 id="missed-concepts-heading">Concepts to revisit</h2>
                            <p>{{ $missedQuestions->count() }} {{ \Illuminate\Support\Str::plural('question', $missedQuestions->count()) }} to review in {{ $session->topic }}.</p>
                        </div>
                    </header>

                    <ul>
                        @foreach ($missedQuestions as $question)
                            <li>
                                <div>
                                    <p class="student-results-missed-label">Question {{ $session->questions->search($question) + 1 }}</p>
                                    <x-quiz-content :content="$question->question_text" class="student-results-missed-prompt" />
                                </div>
                                <div class="student-results-missed-hint">
                                    <span>Hint</span>
                                    @if (filled($question->explanation))
                                        <x-quiz-content :content="$question->explanation" />
                                    @else
                                        <p>Open the answer review below to see the correct answer.</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @include('student.answer-review', [
                'questions' => $session->questions,
                'answers' => $session->answers ?? [],
                'nodeBreakdown' => $session->node_breakdown ?? [],
                'attemptType' => 'self_study',
                'attemptId' => $session->id,
            ])
        </main>
    </div>

    @if ($leveledUp || count($newBadges) > 0)
        <dialog
            class="student-level-dialog"
            aria-labelledby="student-level-dialog-title"
            aria-describedby="student-level-dialog-description"
            x-data
            x-init="$nextTick(() => $el.showModal())"
        >
            <div class="student-level-dialog-mark" aria-hidden="true">
                <x-node-icon class="size-8 text-amber-200" />
            </div>
            @if ($leveledUp)
                <p class="student-results-kicker">Practice milestone</p>
                <h2 id="student-level-dialog-title">You reached Level {{ $currentLevel }}</h2>
                <p id="student-level-dialog-description">Your NODE balance crossed the next 200-point milestone.</p>
            @else
                <p class="student-results-kicker">Badge unlocked</p>
                <h2 id="student-level-dialog-title">{{ $newBadges[0] }} badge</h2>
                <p id="student-level-dialog-description">Your NODE balance reached 500. This badge is now part of your collection.</p>
            @endif
            @if ($leveledUp && count($newBadges) > 0)
                <p class="student-level-dialog-badge">Also unlocked: {{ implode(', ', $newBadges) }}</p>
            @endif
            <button type="button" autofocus class="student-primary-button mt-5 min-h-11 w-full"
                @click="$el.closest('dialog').close()">
                Keep practicing
            </button>
        </dialog>
    @endif
</x-app-layout>
