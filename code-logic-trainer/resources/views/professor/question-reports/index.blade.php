<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <main class="relative z-10 mx-auto max-w-5xl space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold tracking-wide text-accent-300">Professor workspace</p>
                    <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">Question reports</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">
                        Review student feedback for quizzes you own.
                    </p>
                </div>
                @if (!empty($filters['quiz_id']))
                    <a href="{{ route('professor.quizzes.show', $filters['quiz_id']) }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                        Back to quiz
                    </a>
                @endif
            </header>

            @if (session('status'))
                <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm leading-5 text-emerald-100" role="status" aria-live="polite">
                    {{ session('status') }}
                </div>
            @endif

            <section class="app-glass-panel overflow-hidden" aria-label="Question reports">
                @if ($reports->isEmpty())
                    <div class="p-4 sm:p-6">
                        <x-empty-state
                            variant="no-results"
                            :title="!empty($filters['quiz_id']) ? 'No reports for this quiz yet' : 'No question reports yet'"
                            message="Student feedback for your quizzes will appear here."
                            :action-label="!empty($filters['quiz_id']) ? 'Back to quiz' : 'View your quizzes'"
                            :action-url="!empty($filters['quiz_id']) ? route('professor.quizzes.show', $filters['quiz_id']) : route('professor.dashboard')"
                        />
                    </div>
                @else
                    <div class="divide-y divide-white/[0.08]">
                        @foreach ($reports as $report)
                            @php
                                $reasonLabels = [
                                    'wrong_answer' => 'The answer may be wrong',
                                    'ambiguous' => 'The question is ambiguous',
                                    'typo_unclear_wording' => 'Typo or unclear wording',
                                    'other' => 'Other',
                                ];
                            @endphp
                            <article class="space-y-4 p-5 sm:p-6">
                                <header class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h2 class="font-semibold text-ink-text">{{ $report->quiz?->title ?? 'Quiz no longer available' }}</h2>
                                        <p class="mt-1 text-sm text-ink-subtle">
                                            Question reference #{{ $report->reported_question_id }}
                                            <span aria-hidden="true">·</span>
                                            Reported by {{ $report->reporter?->name ?? 'Former student' }}
                                            <span aria-hidden="true">·</span>
                                            {{ $report->created_at->format('M j, Y g:i A') }}
                                        </p>
                                    </div>
                                    <span class="inline-flex min-h-8 items-center rounded-full border px-3 text-xs font-semibold
                                        {{ $report->status === 'open' ? 'border-amber-300/20 bg-amber-300/[0.06] text-amber-200' : 'border-white/10 bg-white/[0.03] text-ink-muted' }}">
                                        {{ ucfirst($report->status) }}
                                    </span>
                                </header>

                                <div>
                                    <p class="text-sm font-medium text-ink-soft">{{ $reasonLabels[$report->reason] ?? 'Other' }}</p>
                                    @if ($report->details !== null && $report->details !== '')
                                        <p class="mt-2 whitespace-pre-wrap break-words rounded-[var(--radius-control)] border border-white/10 bg-ink-950/35 p-3 text-sm leading-6 text-ink-subtle">{{ $report->details }}</p>
                                    @endif
                                </div>

                                @if ($report->status === 'open')
                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('professor.question-reports.update', $report) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="resolved">
                                            <button type="submit" class="app-primary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                                Mark resolved
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('professor.question-reports.update', $report) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="dismissed">
                                            <button type="submit" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                                Dismiss
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </article>
                        @endforeach
                    </div>

                    <div class="border-t border-white/10 px-5 py-4 sm:px-6">
                        {{ $reports->links() }}
                    </div>
                @endif
            </section>
        </main>
    </div>
</x-app-layout>
