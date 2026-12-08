<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <main class="relative z-10 mx-auto max-w-6xl space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">{{ $student->name }}</h1>
                    <p class="mt-2 text-sm text-ink-subtle">Completed live assessments from quizzes you own.</p>
                </div>
                <a href="{{ route('professor.students.index') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">Back to students</a>
            </header>

            <section class="app-glass-panel grid gap-4 p-4 sm:grid-cols-3 sm:p-5" aria-label="Student progress summary">
                <div>
                    <h2 class="text-sm font-medium text-ink-subtle">Completed assessments</h2>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-ink-text">{{ $progress['total_attempts'] }}</p>
                </div>
                <div>
                    <h2 class="text-sm font-medium text-ink-subtle">Average score</h2>
                    @php($scores = collect($progress['attempts'])->pluck('score')->filter(fn ($score) => $score !== null))
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-ink-text">{{ $scores->isEmpty() ? '—' : number_format($scores->avg(), 1).'%' }}</p>
                </div>
                <div>
                    <h2 class="text-sm font-medium text-ink-subtle">Topics to revisit</h2>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-ink-text">{{ $progress['missed_topics']->count() }}</p>
                </div>
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="student-attempts-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="student-attempts-heading" class="text-lg font-semibold tracking-tight text-ink-text">Recent attempts</h2>
                    <p class="text-xs text-ink-subtle">Only quizzes assigned to this instructor are included.</p>
                </div>
                @if (collect($progress['attempts'])->isEmpty())
                    <div class="mt-4">
                        <x-empty-state
                            variant="no-results"
                            title="No completed assessments yet"
                            message="This student’s completed results will appear after a managed live assessment."
                            action-label="Back to students"
                            :action-url="route('professor.students.index')"
                        />
                    </div>
                @else
                    <ol class="mt-4 divide-y divide-white/[0.08]">
                        @foreach (collect($progress['attempts'])->sortByDesc('taken_at')->take(8) as $attempt)
                            <li class="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <h3 class="font-medium text-ink-soft">{{ $attempt['label'] }}</h3>
                                    <p class="mt-1 text-xs text-ink-subtle">{{ $attempt['language'] }} · {{ $attempt['taken_at']?->format('M j, Y g:i A') ?? 'Date unavailable' }}</p>
                                </div>
                                <p class="font-mono text-sm tabular-nums text-ink-text">{{ $attempt['score'] === null ? 'Score unavailable' : number_format($attempt['score'], 1).'%' }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="student-mastery-heading">
                <h2 id="student-mastery-heading" class="text-lg font-semibold tracking-tight text-ink-text">Progress by quiz topic</h2>
                <p class="mt-1 text-sm text-ink-subtle">Based on completed assessments in quizzes you own.</p>
                @if ($progress['mastery']->isEmpty())
                    <div class="mt-4">
                        <x-empty-state
                            variant="no-results"
                            title="No progress data yet"
                            message="Topic progress will appear after this student completes a managed live assessment."
                            action-label="Back to students"
                            :action-url="route('professor.students.index')"
                        />
                    </div>
                @else
                    <div class="mt-4 space-y-4">
                        @foreach ($progress['mastery'] as $topic)
                            @php($barColor = $topic['accuracy'] >= 80 ? 'bg-emerald-400' : ($topic['accuracy'] >= 60 ? 'bg-amber-300' : 'bg-rose-400'))
                            <div>
                                <div class="mb-1.5 flex flex-wrap items-baseline justify-between gap-2 text-sm">
                                    <span class="text-ink-soft">{{ $topic['language'] }} <span class="text-ink-faint">/</span> {{ $topic['topic'] }}</span>
                                    <span class="font-mono tabular-nums text-ink-text">{{ number_format($topic['accuracy'], 1) }}% · {{ $topic['attempts'] }} attempt(s)</span>
                                </div>
                                <div class="h-2 overflow-hidden rounded-full bg-white/[0.07]" role="img" aria-label="{{ $topic['language'] }} {{ $topic['topic'] }} average score {{ number_format($topic['accuracy'], 1) }} percent">
                                    <div class="h-full rounded-full {{ $barColor }}" style="width: {{ min(100, max(0, $topic['accuracy'])) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="student-missed-heading">
                <h2 id="student-missed-heading" class="text-lg font-semibold tracking-tight text-ink-text">Missed topics and explanations</h2>
                @if ($progress['missed_topics']->isEmpty())
                    <div class="mt-4">
                        <x-empty-state
                            variant="no-results"
                            title="No missed questions to review"
                            message="Missed topics will appear here when a completed assessment includes them."
                            action-label="Back to students"
                            :action-url="route('professor.students.index')"
                        />
                    </div>
                @else
                    <div class="mt-4 space-y-4">
                        @foreach ($progress['missed_topics'] as $topic)
                            <article class="rounded-[var(--radius-control)] border border-white/10 bg-white/[0.02] p-4">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <h3 class="font-semibold text-ink-soft">{{ $topic['language'] }} · {{ $topic['topic'] }}</h3>
                                    <span class="text-xs text-ink-subtle">{{ $topic['missed_questions'] }} missed · {{ $topic['attempts'] }} assessment(s)</span>
                                </div>
                                <ul class="mt-3 space-y-3">
                                    @foreach ($topic['examples'] as $example)
                                        <li class="rounded-[var(--radius-field)] bg-white/[0.025] p-3">
                                            <p class="font-mono text-xs leading-5 text-ink-soft">{{ $example['question'] ?: 'Question text unavailable.' }}</p>
                                            <p class="mt-1 text-sm leading-5 text-ink-subtle">{{ $example['explanation'] ?: 'No explanation is available for this question.' }}</p>
                                        </li>
                                    @endforeach
                                </ul>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="student-report-reviews-heading">
                <h2 id="student-report-reviews-heading" class="text-lg font-semibold tracking-tight text-ink-text">Question report reviews</h2>
                <p class="mt-1 text-sm leading-5 text-ink-subtle">The current report workflow records review status, not written instructor replies.</p>
                @if ($questionReports->isEmpty())
                    <div class="mt-4">
                        <x-empty-state
                            variant="no-results"
                            title="No question reports yet"
                            message="Student reports for quizzes you own will appear here."
                            action-label="Back to students"
                            :action-url="route('professor.students.index')"
                        />
                    </div>
                @else
                    <ul class="mt-4 divide-y divide-white/[0.08]">
                        @foreach ($questionReports as $report)
                            <li class="py-4">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <h3 class="font-medium text-ink-soft">{{ $report->quiz?->title ?? 'Quiz' }} · {{ $report->question_text_snapshot }}</h3>
                                    <span class="rounded-[var(--radius-field)] border px-2.5 py-1 text-xs {{ $report->status === 'resolved' ? 'border-emerald-300/20 bg-emerald-300/[0.05] text-emerald-100' : 'border-amber-300/20 bg-amber-300/[0.05] text-amber-100' }}">
                                        {{ ucfirst(str_replace('_', ' ', $report->status)) }}
                                    </span>
                                </div>
                                <p class="mt-2 text-xs text-ink-subtle">
                                    {{ ucfirst(str_replace('_', ' ', $report->reason)) }}
                                    @if ($report->resolved_at)
                                        <span aria-hidden="true">·</span> Reviewed {{ $report->resolved_at->format('M j, Y') }}
                                    @endif
                                </p>
                                @if (filled($report->details))
                                    <p class="mt-2 whitespace-pre-wrap text-sm leading-5 text-ink-muted">{{ $report->details }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </main>
    </div>
</x-app-layout>
