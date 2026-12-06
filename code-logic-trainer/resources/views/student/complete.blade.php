<x-app-layout>
    <div class="student-live-complete-page min-h-[calc(100vh-4rem)] px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        @php
            $questionCount = $session->quiz->questions->count();
            $score = (int) $participant->score;
            $nodeEarned = max(0, (int) $participant->node_earned);
            $nodeBonus = max(0, (int) $participant->node_bonus);
            $student = auth()->user();
            $nodeBalance = max(0, (int) $student->node_balance);
            $quizStreak = max(0, (int) $student->quiz_streak);
            $badges = $student->badges ?? [];
        @endphp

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
            <span class="flex-1 font-semibold">+{{ $nodeEarned }} NODE earned</span>
            <button type="button" @click="visible = false" aria-label="Dismiss NODE reward message">
                <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                </svg>
            </button>
        </div>

        <main class="mx-auto max-w-4xl space-y-6">
            <section class="student-live-complete-card" aria-labelledby="live-complete-heading">
                <div>
                    <p class="student-live-complete-kicker">Live assessment complete</p>
                    <h1 id="live-complete-heading" class="mt-1 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">
                        Quiz complete
                    </h1>
                    <p class="mt-2 text-sm leading-6 text-ink-muted">{{ $session->quiz->title }}</p>
                </div>

                <div class="student-live-complete-score">
                    <x-student-score-ring :score="$score" :total="$questionCount" :animated="false" />
                    <p class="student-results-points">
                        Correct-answer Points: <strong>{{ $score }} / {{ $questionCount }}</strong>
                    </p>
                </div>

                <div class="student-live-complete-reward">
                    <p class="student-live-complete-node">
                        <x-node-icon class="size-6 text-amber-200" />
                        <strong>+{{ $nodeEarned }} NODE earned</strong>
                    </p>
                    <p class="mt-2 text-sm text-ink-muted">
                        Bonus +{{ $nodeBonus }} NODE
                        <span aria-hidden="true">·</span>
                        Balance {{ number_format($nodeBalance) }} NODE
                        <span aria-hidden="true">·</span>
                        {{ $quizStreak }}-day streak
                    </p>
                    @if (!empty($badges))
                        <p class="mt-3 text-sm text-ink-muted">
                            Badges earned: {{ implode(' · ', $badges) }}
                        </p>
                    @endif
                    <div class="mt-5 flex flex-col justify-center gap-3 sm:flex-row">
                        <a href="{{ route('student.dashboard') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-6 py-2 font-semibold text-ink-soft">
                            Practice
                        </a>
                        <a href="{{ route('student.live.join') }}" class="student-primary-button min-h-11 px-6">
                            Join another quiz
                        </a>
                    </div>
                </div>
            </section>

            @include('student.answer-review', [
                'questions' => $session->quiz->questions,
                'answers' => $participant->answers ?? [],
                'nodeBreakdown' => $participant->node_breakdown ?? [],
                'attemptType' => 'live',
                'attemptId' => $participant->id,
            ])
        </main>
    </div>
</x-app-layout>
