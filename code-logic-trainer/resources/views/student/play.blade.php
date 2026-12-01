<x-app-layout>
    <div class="min-h-[calc(100dvh-4rem)] bg-ink-900 px-4 py-6 sm:px-6 lg:px-8 lg:py-10">
        <main class="mx-auto max-w-3xl space-y-5">
            <section
                class="rounded-[var(--radius-panel)] border border-white/10 bg-ink-850 p-4 sm:p-7"
                id="quiz-box">
                <div
                    class="mb-5 flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-sm text-ink-subtle">{{ $session->language }} practice</p>
                        <h1 class="mt-1 break-words text-xl font-semibold tracking-normal text-ink-text">
                            {{ $session->topic }}</h1>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 sm:justify-end">
                        <span class="text-sm font-medium tabular-nums text-ink-muted" id="question-counter">Question 1 of
                            {{ count($session->questions) }}</span>
                        @if ($timerEnabled)
                            <span id="question-timer" role="timer" aria-label="Time remaining for this question"
                                aria-live="off"
                                class="font-mono text-lg font-semibold tabular-nums text-accent-100">{{ sprintf('%02d:%02d', intdiv($secondsPerQuestion, 60), $secondsPerQuestion % 60) }}</span>
                        @else
                            <span class="text-sm text-ink-subtle">No time limit</span>
                        @endif
                    </div>
                </div>
                <div class="mb-5" aria-label="Quiz progress">
                    <div class="mb-2 flex items-center justify-between text-xs text-ink-subtle">
                        <span>Progress</span>
                        <span id="progress-text" class="tabular-nums">0%</span>
                    </div>
                    <div id="progress-track" role="progressbar" aria-label="Quiz progress" aria-valuemin="0"
                        aria-valuemax="100" aria-valuenow="0" aria-valuetext="0 percent complete"
                        class="h-2 w-full overflow-hidden rounded-full bg-ink-700">
                        <div id="progress-bar"
                            class="h-full w-0 rounded-full bg-accent-400">
                        </div>
                    </div>
                </div>
                <div class="mb-5 flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-white/10 pb-5"
                    aria-label="Quiz points">
                    <div>
                        <p class="text-xs font-semibold text-ink-subtle">Correct-answer Points</p>
                        <p class="mt-1 text-lg font-semibold tabular-nums text-emerald-100">
                            <span id="session-correct-points">0</span><span class="text-sm font-normal text-ink-subtle">
                                / {{ count($session->questions) }}</span>
                        </p>
                    </div>
                    <div>
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            {{ $session->dart_mode === 'multiplier_round' ? 'Potential NODE bonus this quiz' : 'NODE bonus this quiz' }}
                        </p>
                        <p id="session-node-bonus" class="mt-1 text-lg font-semibold tabular-nums text-accent-100"
                            aria-live="polite">{{ $session->node_bonus }}</p>
                    </div>
                </div>
                @if ($session->dart_mode === 'answer_selector')
                    <p class="mb-5 text-sm leading-6 text-ink-subtle">
                        Answer choices also select a target: A earns 50 NODE, B earns 25, C earns 10, and D earns 0.
                        NODE never changes Correct-answer Points.
                    </p>
                @elseif ($session->dart_mode === 'bonus_throw')
                    <p class="mb-5 text-sm leading-6 text-ink-subtle">
                        Each correct answer unlocks one throw. A bullseye earns 50 NODE, the inner ring 25, and the
                        outer ring 10. NODE stays separate from quiz accuracy.
                    </p>
                @endif

                @foreach ($session->questions as $index => $question)
                    <div class="question-slide {{ $index > 0 ? 'hidden' : '' }}" data-index="{{ $index }}"
                        data-question-id="{{ $question->id }}"
                        data-question-type="{{ $question->question_type ?? 'multiple_choice' }}">
                        <pre id="question-prompt-{{ $question->id }}"
                            class="mb-5 overflow-x-auto whitespace-pre-wrap rounded-[var(--radius-control)] border border-white/10 bg-ink-950/70 p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <p class="answer-selection-hint mb-3 min-h-5 text-sm leading-5 text-ink-subtle"
                                aria-live="polite">Choose an answer, then choose it again to lock it in.</p>
                            <div class="mb-4 grid grid-cols-1 gap-2" role="group"
                                aria-labelledby="question-prompt-{{ $question->id }}">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <button type="button" aria-pressed="false"
                                        class="option-btn app-secondary-button min-h-12 w-full px-4 py-3 text-left text-sm font-medium text-ink-soft"
                                        data-option="{{ $option }}">
                                        @if ($session->dart_mode === 'answer_selector')
                                            <span
                                                class="mr-2 font-mono text-xs text-accent-200">{{ chr(65 + $optionIndex) }}</span>
                                        @endif
                                        {{ $option }}
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="mb-4 space-y-3">
                                <label for="answer-{{ $question->id }}" class="auth-label">Your answer</label>
                                <input id="answer-{{ $question->id }}" type="text" maxlength="1000"
                                    class="auth-input fill-answer" placeholder="Type your answer" autocomplete="off">
                                <button type="button"
                                    class="auth-primary-button submit-fill-answer inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Check
                                    answer</button>
                            </div>
                        @endif

                        <p class="answer-checking mb-3 hidden text-sm text-ink-subtle" role="status"
                            aria-live="polite">Checking your answer…</p>
                        <div class="answer-feedback hidden border-t border-white/10 pt-4" role="status"
                            aria-live="polite">
                            <p class="feedback-status font-bold text-ink-text"></p>
                            <p class="feedback-points mt-2 hidden text-sm font-semibold text-emerald-100"></p>
                            <p
                                class="feedback-node mt-1 hidden inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                                <x-node-icon class="size-4" />
                                <span></span>
                            </p>
                            <p class="feedback-correct-answer mt-2 hidden text-emerald-100">
                                <span class="font-semibold">Correct answer:</span>
                                <span class="feedback-correct-answer-text"></span>
                            </p>
                            <p class="feedback-explanation mt-2 hidden leading-6 text-ink-soft">
                                <span class="font-semibold">Explanation:</span>
                                <span class="feedback-explanation-text"></span>
                            </p>
                            <button type="button"
                                class="continue-question auth-primary-button mt-4 hidden min-h-11 px-4 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Next
                                question</button>
                        </div>
                        @if ($session->dart_mode === 'bonus_throw')
                            <div class="self-study-dart-panel mt-5 hidden border-t border-white/10 pt-5"
                                aria-label="Bonus dart throw">
                                <h2 class="text-base font-semibold tracking-normal text-ink-text">Aim your bonus dart
                                </h2>
                                <p class="mt-1 text-sm leading-6 text-ink-subtle">Choose a target on the board or use a
                                    button. A miss earns 0 NODE.</p>
                                <div data-self-study-dart-board role="img"
                                    aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below."
                                    class="mx-auto mt-3 w-full max-w-56 cursor-crosshair">
                                    <x-dartboard />
                                </div>
                                <div class="mt-3 flex flex-wrap justify-center gap-2">
                                    <button type="button" data-self-study-fallback="bullseye"
                                        class="app-secondary-button min-h-11 px-3 text-sm">Bullseye (+50 NODE)</button>
                                    <button type="button" data-self-study-fallback="inner"
                                        class="app-secondary-button min-h-11 px-3 text-sm">Inner ring (+25
                                        NODE)</button>
                                    <button type="button" data-self-study-fallback="outer"
                                        class="app-secondary-button min-h-11 px-3 text-sm">Outer ring (+10
                                        NODE)</button>
                                    <button type="button" data-self-study-fallback="miss"
                                        class="app-secondary-button min-h-11 px-3 text-sm">Miss (0 NODE)</button>
                                </div>
                                <p class="dart-sync-status mt-3 hidden text-sm text-ink-subtle" role="status"
                                    aria-live="polite">Saving dart result…</p>
                                <p class="dart-sync-error mt-3 hidden text-sm text-rose-200" role="alert"></p>
                            </div>
                        @endif
                        <div class="answer-feedback-error mt-4 hidden border-t border-rose-300/25 pt-4 text-sm leading-5 text-rose-100"
                            role="alert">
                            <p>Your answer wasn’t checked. Check your connection, then try again.</p>
                            <button type="button"
                                class="retry-answer mt-2 min-h-11 font-semibold underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Check
                                answer again</button>
                        </div>
                    </div>
                @endforeach
            </section>

            @if ($session->dart_mode === 'multiplier_round')
                <section id="multiplier-round"
                    class="hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850 p-4 sm:p-7"
                    aria-labelledby="multiplier-round-heading" aria-live="polite">
                    <h2 id="multiplier-round-heading" class="text-xl font-semibold tracking-normal text-ink-text">
                        Bonus dart round</h2>
                    <p id="multiplier-round-progress" class="mt-2 text-sm leading-6 text-ink-subtle"></p>
                    <p class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                        <x-node-icon class="size-4" />
                        Potential NODE: <span id="multiplier-node-bonus">{{ $session->node_bonus }}</span>
                    </p>
                    <p class="mt-2 text-sm text-ink-subtle">Bullseye earns 50 NODE, inner ring 25, outer ring 10, and a
                        miss 0.</p>
                    <div id="multiplier-dart-board" role="img"
                        aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below."
                        class="mx-auto mt-4 w-full max-w-64 cursor-crosshair">
                        <x-dartboard />
                    </div>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <button type="button" data-multiplier-fallback="bullseye"
                            class="app-secondary-button min-h-11 px-3 text-sm">Bullseye (+50 NODE)</button>
                        <button type="button" data-multiplier-fallback="inner"
                            class="app-secondary-button min-h-11 px-3 text-sm">Inner ring (+25 NODE)</button>
                        <button type="button" data-multiplier-fallback="outer"
                            class="app-secondary-button min-h-11 px-3 text-sm">Outer ring (+10 NODE)</button>
                        <button type="button" data-multiplier-fallback="miss"
                            class="app-secondary-button min-h-11 px-3 text-sm">Miss (0 NODE)</button>
                    </div>
                    <div id="multiplier-round-error" class="mt-4 hidden text-sm text-rose-200" role="alert">
                        <p id="multiplier-round-error-message"></p>
                        <button type="button" id="retry-multiplier-round"
                            class="mt-2 min-h-11 font-semibold underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Save NODE results again</button>
                    </div>
                </section>
            @endif

            <div id="submission-error"
                class="hidden rounded-[var(--radius-panel)] border border-rose-300/25 bg-ink-850 p-5 text-rose-100 sm:p-7"
                role="alert">
                <h2 tabindex="-1" class="text-lg font-semibold tracking-normal text-ink-text">We couldn’t submit your
                    quiz</h2>
                <p id="submission-error-message" class="mt-2"></p>
                <a href="{{ route('student.dashboard') }}"
                    class="auth-primary-button mt-4 inline-flex min-h-11 items-center px-5 py-3 font-semibold">Return
                    to dashboard</a>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const slides = Array.from(document.querySelectorAll('.question-slide'));
            const totalQuestions = slides.length;
            let currentIndex = 0;
            const answers = {};
            const responseTimes = {};
            const dartThrows = {};
            const correctPointsByQuestion = {};
            const progressBar = document.getElementById('progress-bar');
            const progressTrack = document.getElementById('progress-track');
            const progressText = document.getElementById('progress-text');
            const counter = document.getElementById('question-counter');
            const timer = document.getElementById('question-timer');
            const questionTimeLimit = @json($secondsPerQuestion);
            const timerEnabled = @json($timerEnabled);
            const timeoutAnswer = @json(\App\Http\Controllers\StudentQuizController::TIMEOUT_ANSWER);
            const dartMode = @js($session->dart_mode);
            let sessionNodeBonus = @json((int) $session->node_bonus);
            const multiplierPanel = document.getElementById('multiplier-round');
            let multiplierThrows = [];
            let multiplierDartsAvailable = 0;
            let timerInterval = null;
            let remainingSeconds = questionTimeLimit;
            let questionStartedAt = Date.now();

            function updateProgress() {
                const percentage = Math.round((currentIndex / totalQuestions) * 100);
                progressBar.style.width = percentage + '%';
                progressText.textContent = percentage + '%';
                progressTrack.setAttribute('aria-valuenow', String(percentage));
                progressTrack.setAttribute('aria-valuetext', `${percentage} percent complete`);
            }

            function renderNodeBonus(value) {
                sessionNodeBonus = Number(value);
                document.getElementById('session-node-bonus').textContent = String(sessionNodeBonus);
                const multiplierNode = document.getElementById('multiplier-node-bonus');
                if (multiplierNode) multiplierNode.textContent = String(sessionNodeBonus);
            }

            function nodeValueAtPoint(point) {
                const distance = Math.sqrt(((point.x - 0.5) ** 2) + ((point.y - 0.5) ** 2));
                if (distance <= 0.075) return 50;
                if (distance <= 0.18) return 25;
                if (distance <= 0.34) return 10;
                return 0;
            }

            function renderTimer() {
                if (!timer) return;
                const minutes = Math.floor(remainingSeconds / 60);
                const seconds = remainingSeconds % 60;
                timer.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                timer.classList.toggle('text-rose-100', remainingSeconds <= 3);
                timer.classList.toggle('text-accent-100', remainingSeconds > 3);
                timer.setAttribute('aria-label', `${remainingSeconds} seconds remaining for this question`);
            }

            function stopTimer() {
                if (timerInterval !== null) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                }
            }

            function dartPoint(name) {
                return {
                    bullseye: {
                        x: 0.5,
                        y: 0.5
                    },
                    inner: {
                        x: 0.5,
                        y: 0.34
                    },
                    outer: {
                        x: 0.5,
                        y: 0.2
                    },
                    miss: {
                        x: 0.99,
                        y: 0.99
                    },
                } [name];
            }

            function startMultiplierRound(darts) {
                multiplierDartsAvailable = darts;
                multiplierThrows = [];
                document.getElementById('quiz-box').classList.add('hidden');
                multiplierPanel?.classList.remove('hidden');
                document.getElementById('multiplier-round-progress').textContent =
                    `You earned ${darts} darts, one for each correct answer. Choose a target for each dart to finish.`;
                multiplierPanel?.querySelector('[data-multiplier-fallback]')?.focus();
            }

            let isFinalizingMultiplier = false;

            async function finishMultiplierRound() {
                const error = document.getElementById('multiplier-round-error');
                const errorMessage = document.getElementById('multiplier-round-error-message');
                const retryButton = document.getElementById('retry-multiplier-round');
                const throwControls = multiplierPanel.querySelectorAll(
                    '#multiplier-dart-board, [data-multiplier-fallback]');
                const progress = document.getElementById('multiplier-round-progress');
                if (isFinalizingMultiplier) return;

                isFinalizingMultiplier = true;
                error.classList.add('hidden');
                multiplierPanel.setAttribute('aria-busy', 'true');
                retryButton.disabled = true;
                throwControls.forEach(control => {
                    if (control.matches('button')) control.disabled = true;
                    else control.setAttribute('aria-disabled', 'true');
                });
                progress.textContent = 'Saving your NODE results…';

                try {
                    const response = await fetch("{{ route('student.quiz.bonus', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            dart_throws: multiplierThrows
                        })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message ||
                        'The server did not save your NODE results. Try again.');
                    window.location.href = data.redirect_url;
                } catch (exception) {
                    errorMessage.textContent = exception instanceof TypeError ?
                        'Your results could not be saved. Check your connection, then try again.' :
                        (exception.message || 'Your results could not be saved. Try again.');
                    error.classList.remove('hidden');
                    retryButton.focus();
                } finally {
                    isFinalizingMultiplier = false;
                    multiplierPanel.removeAttribute('aria-busy');
                    retryButton.disabled = false;
                    const noThrowsLeft = multiplierThrows.length >= multiplierDartsAvailable;
                    throwControls.forEach(control => {
                        if (control.matches('button')) control.disabled = noThrowsLeft;
                        else control.setAttribute('aria-disabled', String(noThrowsLeft));
                    });
                }
            }

            function recordMultiplierThrow(point) {
                if (multiplierThrows.length >= multiplierDartsAvailable) return;
                multiplierThrows.push(point);
                renderNodeBonus(sessionNodeBonus + nodeValueAtPoint(point));
                if (multiplierThrows.length >= multiplierDartsAvailable) {
                    document.getElementById('multiplier-round-progress').textContent =
                        'All darts thrown. Saving your results…';
                    finishMultiplierRound();
                    return;
                }
                document.getElementById('multiplier-round-progress').textContent =
                    `Dart ${multiplierThrows.length + 1} of ${multiplierDartsAvailable}. Choose a target.`;
            }

            document.getElementById('multiplier-dart-board')?.addEventListener('click', event => {
                const rect = event.currentTarget.getBoundingClientRect();
                recordMultiplierThrow({
                    x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)),
                    y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height)),
                });
            });
            document.querySelectorAll('[data-multiplier-fallback]').forEach(button => {
                button.addEventListener('click', () => recordMultiplierThrow(dartPoint(button.dataset
                    .multiplierFallback)));
            });
            document.getElementById('retry-multiplier-round')?.addEventListener('click', finishMultiplierRound);

            function startTimer() {
                questionStartedAt = Date.now();
                if (!timerEnabled) return;
                remainingSeconds = questionTimeLimit;
                renderTimer();
                timerInterval = setInterval(() => {
                    remainingSeconds--;
                    renderTimer();
                    if (remainingSeconds <= 0) {
                        stopTimer();
                        const slide = slides[currentIndex];
                        answers[slide.dataset.questionId] = timeoutAnswer;
                        responseTimes[slide.dataset.questionId] = questionTimeLimit * 1000;
                        checkAnswer(slide, null, true);
                    }
                }, 1000);
            }

            function showSubmissionError(message) {
                document.getElementById('submission-error-message').textContent = message;
                const errorPanel = document.getElementById('submission-error');
                errorPanel.classList.remove('hidden');
                errorPanel.querySelector('h2')?.focus();
            }

            function submitQuiz() {
                updateProgress();
                document.getElementById('quiz-box').classList.add('hidden');
                fetch("{{ route('student.quiz.submit', $session->id) }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        answers,
                        response_times: responseTimes,
                        dart_throws: dartThrows
                    })
                }).then(async response => {
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message ||
                        'The server did not confirm your quiz submission.');
                    if (data.bonus_round) {
                        startMultiplierRound(data.darts_available);
                        return;
                    }
                    window.location.href = data.redirect_url;
                }).catch(error => showSubmissionError(
                    error instanceof TypeError ?
                    'We couldn’t confirm your submission. Check your connection before leaving this page.' :
                    (error.message || 'The server did not confirm your quiz submission.')
                ));
            }

            function advanceQuestion(slide) {
                slide.classList.add('hidden');
                currentIndex++;
                if (currentIndex < totalQuestions) {
                    slides[currentIndex].classList.remove('hidden');
                    counter.textContent = `Question ${currentIndex + 1} of ${totalQuestions}`;
                    updateProgress();
                    startTimer();
                    slides[currentIndex].querySelector('.option-btn, .fill-answer')?.focus();
                } else {
                    submitQuiz();
                }
            }

            function checkAnswer(slide, selectedAnswer, timedOut) {
                const buttons = Array.from(slide.querySelectorAll('.option-btn'));
                const fillInput = slide.querySelector('.fill-answer');
                const fillSubmit = slide.querySelector('.submit-fill-answer');
                const feedback = slide.querySelector('.answer-feedback');
                const feedbackError = slide.querySelector('.answer-feedback-error');
                const checking = slide.querySelector('.answer-checking');
                const retryButton = slide.querySelector('.retry-answer');

                buttons.forEach(button => button.disabled = true);
                if (fillInput) fillInput.disabled = true;
                if (fillSubmit) fillSubmit.disabled = true;
                if (retryButton) retryButton.disabled = true;
                checking.classList.remove('hidden');
                slide.setAttribute('aria-busy', 'true');
                responseTimes[slide.dataset.questionId] = Math.max(0, Date.now() - questionStartedAt);
                feedbackError.classList.add('hidden');

                fetch("{{ route('student.quiz.answer', $session->id) }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        question_id: slide.dataset.questionId,
                        answer: selectedAnswer,
                        timed_out: timedOut
                    })
                }).then(async response => {
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message ||
                        'Could not check this answer.');

                    checking.classList.add('hidden');
                    slide.removeAttribute('aria-busy');
                    feedback.classList.remove('hidden', 'border-emerald-300/25',
                        'bg-emerald-300/[0.05]', 'border-rose-300/25', 'bg-rose-300/[0.05]');
                    const feedbackStatus = feedback.querySelector('.feedback-status');
                    const feedbackCorrectAnswer = feedback.querySelector('.feedback-correct-answer');
                    const feedbackExplanation = feedback.querySelector('.feedback-explanation');
                    const feedbackPoints = feedback.querySelector('.feedback-points');
                    const feedbackNode = feedback.querySelector('.feedback-node');
                    const correctPoints = data.correct_answer_points ?? Number(data.is_correct);

                    correctPointsByQuestion[slide.dataset.questionId] = correctPoints;
                    document.getElementById('session-correct-points').textContent =
                        String(Object.values(correctPointsByQuestion).reduce((sum, points) => sum +
                            Number(points), 0));
                    feedbackPoints.textContent = `Correct-answer Points: +${correctPoints}`;
                    feedbackPoints.classList.remove('hidden');
                    if (data.session_node_bonus !== undefined) renderNodeBonus(data.session_node_bonus);
                    if (dartMode === 'answer_selector') {
                        feedbackNode.querySelector('span').textContent =
                            `NODE bonus: +${data.node_bonus ?? 0}`;
                        feedbackNode.classList.remove('hidden');
                    }

                    if (data.is_correct) {
                        feedback.classList.add('border-emerald-300/25', 'bg-emerald-300/[0.05]');
                        feedbackStatus.className = 'feedback-status font-bold text-emerald-100';
                        feedbackStatus.textContent = 'Correct!';
                        if (selectedAnswer !== null && buttons.length) {
                            buttons.find(button => button.dataset.option === selectedAnswer)?.classList
                                .add('border-emerald-300/40', 'bg-emerald-300/10');
                        }
                    } else {
                        feedback.classList.add('border-rose-300/25', 'bg-rose-300/[0.05]');
                        feedbackStatus.className = 'feedback-status font-bold text-rose-100';
                        feedbackStatus.textContent = timedOut ?
                            'Time expired. Your answer is incorrect.' : 'Incorrect.';
                        feedbackCorrectAnswer.querySelector('.feedback-correct-answer-text')
                            .textContent = data.correct_answer;
                        feedbackCorrectAnswer.classList.remove('hidden');
                        feedbackExplanation.querySelector('.feedback-explanation-text').textContent =
                            data.explanation || 'No explanation was provided.';
                        feedbackExplanation.classList.remove('hidden');
                        if (selectedAnswer !== null && buttons.length) {
                            buttons.find(button => button.dataset.option === selectedAnswer)?.classList
                                .add('border-rose-300/40', 'bg-rose-300/10');
                            buttons.find(button => button.dataset.option.trim() === String(data
                                .correct_answer).trim())?.classList.add('border-emerald-300/40',
                                'bg-emerald-300/10');
                        }
                    }

                    const continueButton = feedback.querySelector('.continue-question');
                    continueButton.textContent = currentIndex === totalQuestions - 1 ? 'Finish quiz' :
                        'Next question';
                    continueButton.classList.remove('hidden');
                    if (data.is_correct && dartMode === 'bonus_throw') {
                        const dartPanel = slide.querySelector('.self-study-dart-panel');
                        dartPanel?.classList.remove('hidden');
                        continueButton.classList.add('hidden');
                        dartPanel?.querySelector('[data-self-study-fallback]')?.focus();
                    } else {
                        continueButton.focus();
                    }
                }).catch(() => {
                    checking.classList.add('hidden');
                    slide.removeAttribute('aria-busy');
                    feedbackError.classList.remove('hidden');
                    buttons.forEach(button => button.disabled = false);
                    if (fillInput) fillInput.disabled = false;
                    if (fillSubmit) fillSubmit.disabled = false;
                    if (retryButton) {
                        retryButton.disabled = false;
                        retryButton.focus();
                    }
                });
            }

            slides.forEach(slide => {
                const buttons = slide.querySelectorAll('.option-btn');
                const fillInput = slide.querySelector('.fill-answer');
                const fillSubmit = slide.querySelector('.submit-fill-answer');
                const retryButton = slide.querySelector('.retry-answer');
                const continueButton = slide.querySelector('.continue-question');

                buttons.forEach(button => button.addEventListener('click', function() {
                    const answer = this.getAttribute('data-option');
                    const decision = window.resolveQuizAnswerClick(slide.dataset
                        .pendingAnswer ?? null, answer);
                    if (decision.action === 'select') {
                        slide.dataset.pendingAnswer = decision.pendingAnswer;
                        buttons.forEach(optionButton => {
                            const selected = optionButton === this;
                            optionButton.setAttribute('aria-pressed', selected ?
                                'true' : 'false');
                            optionButton.classList.toggle('border-accent-300/45',
                                selected);
                            optionButton.classList.toggle('bg-accent-300/10', selected);
                        });
                        slide.querySelector('.answer-selection-hint').textContent =
                            `Selected ${answer}. Select it again to lock it in, or choose another answer.`;
                        return;
                    }

                    delete slide.dataset.pendingAnswer;
                    answers[slide.dataset.questionId] = answer;
                    stopTimer();
                    slide.querySelector('.answer-selection-hint').textContent =
                        'Answer locked in.';
                    checkAnswer(slide, answer, false);
                }));

                fillSubmit?.addEventListener('click', () => {
                    if (!fillInput) return;
                    answers[slide.dataset.questionId] = fillInput.value;
                    stopTimer();
                    checkAnswer(slide, fillInput.value, false);
                });

                retryButton.addEventListener('click', () => {
                    const answer = answers[slide.dataset.questionId];
                    if (fillInput && answer !== timeoutAnswer) fillInput.value = answer || '';
                    checkAnswer(slide, answer === timeoutAnswer ? null : answer, answer ===
                        timeoutAnswer);
                });

                continueButton.addEventListener('click', () => {
                    continueButton.disabled = true;
                    advanceQuestion(slide);
                });
            });

            async function storeAnswerDart(slide, point) {
                const panel = slide.querySelector('.self-study-dart-panel');
                const error = panel.querySelector('.dart-sync-error');
                const questionId = slide.dataset.questionId;
                const answer = answers[questionId];
                const status = panel.querySelector('.dart-sync-status');
                const controls = panel.querySelectorAll('button');
                if (panel.dataset.saving === 'true') return;
                panel.dataset.saving = 'true';
                dartThrows[questionId] = point;
                error.classList.add('hidden');
                status.classList.remove('hidden');
                controls.forEach(control => control.disabled = true);

                try {
                    const response = await fetch("{{ route('student.quiz.dart', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            question_id: questionId,
                            answer,
                            ...point
                        })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message ||
                        'The NODE bonus could not be saved.');

                    renderNodeBonus(data.session_node_bonus);
                    const feedbackNode = slide.querySelector('.feedback-node');
                    feedbackNode.querySelector('span').textContent = `NODE bonus: +${data.question_node_bonus}`;
                    feedbackNode.classList.remove('hidden');
                    status.classList.add('hidden');
                    panel.classList.add('hidden');
                    const continueButton = slide.querySelector('.continue-question');
                    continueButton.classList.remove('hidden');
                    continueButton.focus();
                } catch (exception) {
                    error.textContent = exception instanceof TypeError ?
                        'This throw was not saved. Check your connection, then choose a target again.' :
                        (exception.message || 'This throw was not saved. Choose a target to try again.');
                    error.classList.remove('hidden');
                } finally {
                    panel.dataset.saving = 'false';
                    status.classList.add('hidden');
                    controls.forEach(control => control.disabled = false);
                }
            }

            document.querySelectorAll('[data-self-study-dart-board]').forEach(board => {
                board.addEventListener('click', event => {
                    const rect = event.currentTarget.getBoundingClientRect();
                    const slide = event.currentTarget.closest('.question-slide');
                    storeAnswerDart(slide, {
                        x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect
                            .width)),
                        y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect
                            .height)),
                    });
                });
            });
            document.querySelectorAll('[data-self-study-fallback]').forEach(button => {
                button.addEventListener('click', () => storeAnswerDart(
                    button.closest('.question-slide'),
                    dartPoint(button.dataset.selfStudyFallback)
                ));
            });

            updateProgress();
            if (@json($session->bonus_pending)) {
                startMultiplierRound(@json((int) $session->score));
            } else {
                startTimer();
            }
        });
    </script>
</x-app-layout>
