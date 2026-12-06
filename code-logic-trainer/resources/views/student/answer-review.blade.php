<div class="mt-8 space-y-5 text-left">
    <h3 class="text-xl font-bold tracking-tight text-ink-text">Answer review</h3>

    @if (session('question_report_status'))
        <p class="rounded-[var(--radius-control)] border border-accent-300/20 bg-accent-300/[0.05] px-4 py-3 text-sm text-accent-100" role="status" aria-live="polite">
            {{ session('question_report_status') }}
        </p>
    @endif
    @error('reason')
        <p class="text-sm text-rose-200" role="alert">{{ $message }}</p>
    @enderror
    @error('details')
        <p class="text-sm text-rose-200" role="alert">{{ $message }}</p>
    @enderror

    @foreach ($questions as $index => $question)
        @php
            $selectedAnswer = $answers[$question->id] ?? null;
            $timedOut = $selectedAnswer === \App\Http\Controllers\StudentQuizController::TIMEOUT_ANSWER;
            $isCorrect = ! $timedOut && $question->isCorrectAnswer($selectedAnswer);
            $isBlank = $selectedAnswer === null || trim((string) $selectedAnswer) === '';
            $questionNode = (int) (($nodeBreakdown ?? [])[$question->id] ?? ($nodeBreakdown ?? [])[(string) $question->id] ?? 0);
        @endphp

        <article class="app-glass-panel p-5 sm:p-6 {{ $isCorrect ? 'border-emerald-300/25 bg-emerald-300/[0.04]' : 'border-rose-300/20 bg-rose-300/[0.04]' }}">
            <div class="flex items-center justify-between gap-3">
                <h4 class="font-semibold text-ink-text">Question {{ $index + 1 }}</h4>
                <span class="rounded-full border px-3 py-1 text-sm font-semibold {{ $isCorrect ? 'border-emerald-300/25 bg-emerald-300/10 text-emerald-100' : 'border-rose-300/25 bg-rose-300/10 text-rose-100' }}">
                    {{ $isCorrect ? 'Correct' : 'Incorrect' }}
                </span>
            </div>
            <x-quiz-content :content="$question->question_text" class="mt-3 leading-6 text-ink-soft" />

            <div class="mt-4">
                <p class="text-sm font-semibold text-ink-soft">
                    Correct-answer Points:
                    <span class="{{ $isCorrect ? 'text-emerald-200' : 'text-ink-muted' }}">{{ $isCorrect ? '+1' : '+0' }}</span>
                </p>
                <p class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                    <x-node-icon class="size-4" />
                    NODE bonus: +{{ $questionNode }}
                </p>
            </div>

            <div class="mt-4">
                <h5 class="mb-1 text-sm font-semibold text-ink-muted">Your answer:</h5>
                <div class="rounded-[var(--radius-control)] border border-white/10 bg-ink-950/30 p-3 leading-6 {{ $isCorrect ? 'text-emerald-100' : 'text-rose-100' }}">
                    <x-quiz-content :content="$timedOut ? 'Time expired' : ($isBlank ? 'No answer submitted' : $selectedAnswer)" />
                </div>
            </div>

            <div class="mt-3">
                <h5 class="mb-1 text-sm font-semibold text-ink-muted">Correct answer:</h5>
                <div class="rounded-[var(--radius-control)] border border-emerald-300/15 bg-emerald-300/[0.04] p-3 leading-6 text-emerald-100">
                    <x-quiz-content :content="$question->correct_answer" />
                </div>
            </div>

            <div class="mt-3 rounded-[var(--radius-control)] border border-accent-300/15 bg-accent-300/[0.035] p-4 text-sm leading-6 text-ink-soft">
                <h5 class="mb-1 font-semibold text-accent-200">Explanation:</h5>
                <x-quiz-content :content="filled($question->explanation) ? $question->explanation : 'No explanation provided.'" />
            </div>

            <details class="mt-4 border-t border-white/10 pt-3">
                <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-ink-muted underline decoration-white/20 underline-offset-4 hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300">
                    Report this question
                </summary>
                <form method="POST" action="{{ route('student.question-reports.store') }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="attempt_type" value="{{ $attemptType }}">
                    <input type="hidden" name="attempt_id" value="{{ $attemptId }}">
                    <input type="hidden" name="question_id" value="{{ $question->id }}">

                    <div>
                        <label for="question-report-reason-{{ $question->id }}" class="auth-label">What should the instructor review?</label>
                        <select id="question-report-reason-{{ $question->id }}" name="reason" required class="auth-input mt-2 min-h-11">
                            <option value="">Choose a reason</option>
                            <option value="wrong_answer" @selected(old('reason') === 'wrong_answer')>The answer may be wrong</option>
                            <option value="ambiguous" @selected(old('reason') === 'ambiguous')>The question is ambiguous</option>
                            <option value="typo_unclear_wording" @selected(old('reason') === 'typo_unclear_wording')>Typo or unclear wording</option>
                            <option value="other" @selected(old('reason') === 'other')>Other</option>
                        </select>
                    </div>
                    <div>
                        <label for="question-report-details-{{ $question->id }}" class="auth-label">Details <span class="font-normal text-ink-subtle">(optional, up to 500 characters)</span></label>
                        <textarea id="question-report-details-{{ $question->id }}" name="details" rows="3" maxlength="500" class="auth-input mt-2">{{ old('details') }}</textarea>
                    </div>
                    <button type="submit" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                        Send report
                    </button>
                </form>
            </details>
        </article>
    @endforeach
</div>
