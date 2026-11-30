<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div class="ambient-orb ambient-orb--violet" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--indigo" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--plum" aria-hidden="true"></div>

        <main class="relative z-10 mx-auto max-w-3xl space-y-6">
            <section class="app-glass-panel p-4" aria-label="Quiz progress">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-sm font-bold text-accent-200">Quiz progress</span>
                    <span id="progress-text" class="text-sm font-bold tabular-nums text-ink-text">0%</span>
                </div>
                <div class="h-3 w-full overflow-hidden rounded-full bg-white/10">
                    <div id="progress-bar" class="h-full w-0 rounded-full bg-accent-500 transition-[width] duration-500"></div>
                </div>
            </section>

            <section class="app-glass-panel p-5 sm:p-7" id="quiz-box">
                <div class="mb-5 flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-accent-300">{{ $session->language }} practice</p>
                        <h1 class="mt-1 text-xl font-bold tracking-tight text-ink-text">{{ $session->topic }}</h1>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <span class="text-sm font-semibold tabular-nums text-ink-muted" id="question-counter">Question 1 of {{ count($session->questions) }}</span>
                        @if ($timerEnabled)
                            <span id="question-timer" role="timer" aria-live="off" class="rounded-full border border-accent-300/20 bg-accent-300/10 px-4 py-2 text-base font-bold tabular-nums text-accent-100">{{ sprintf('%02d:%02d', intdiv($secondsPerQuestion, 60), $secondsPerQuestion % 60) }}</span>
                        @else
                            <span class="text-xs text-ink-subtle">Timer off</span>
                        @endif
                    </div>
                </div>
                <div class="mb-5 grid gap-3 sm:grid-cols-2" aria-label="Quiz points">
                    <div class="rounded-[var(--radius-control)] border border-white/10 bg-ink-950/25 p-3">
                        <p class="text-xs font-semibold text-ink-subtle">Correct-answer Points</p>
                        <p class="mt-1 text-lg font-bold tabular-nums text-emerald-100">
                            <span id="session-correct-points">0</span> / {{ count($session->questions) }}
                        </p>
                    </div>
                    <div class="rounded-[var(--radius-control)] border border-accent-300/15 bg-accent-300/[0.04] p-3">
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            {{ $session->dart_mode === 'multiplier_round' ? 'Potential NODE bonus this quiz' : 'NODE bonus this quiz' }}
                        </p>
                        <p id="session-node-bonus" class="mt-1 text-lg font-bold tabular-nums text-accent-100" aria-live="polite">{{ $session->node_bonus }}</p>
                    </div>
                </div>
                @if ($session->dart_mode === 'answer_selector')
                    <p class="mb-4 rounded-[var(--radius-field)] border border-accent-300/15 bg-accent-300/[0.04] px-3 py-2 text-xs leading-5 text-ink-subtle">
                        Answer buttons also select dart sectors: A bullseye (+50), B inner ring (+25), C outer ring (+10), D miss (+0). Use the same keyboard-accessible answer buttons.
                    </p>
                @elseif ($session->dart_mode === 'bonus_throw')
                    <p class="mb-4 rounded-[var(--radius-field)] border border-accent-300/15 bg-accent-300/[0.04] px-3 py-2 text-xs leading-5 text-ink-subtle">
                        Correct answers unlock one bonus throw. NODE is server-scored separately from quiz accuracy.
                    </p>
                @endif

                @foreach ($session->questions as $index => $question)
                    <div class="question-slide {{ $index > 0 ? 'hidden' : '' }}" data-index="{{ $index }}"
                        data-question-id="{{ $question->id }}" data-question-type="{{ $question->question_type ?? 'multiple_choice' }}">
                        <pre class="mb-6 overflow-x-auto whitespace-pre-wrap rounded-[var(--radius-control)] border border-white/10 bg-ink-950/70 p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <div class="mb-4 grid grid-cols-1 gap-3">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <button type="button" aria-pressed="false" class="option-btn app-secondary-button min-h-12 w-full px-4 py-3 text-left text-sm font-medium text-ink-soft hover:border-violet-300/40 hover:bg-violet-300/[0.08]" data-option="{{ $option }}">
                                        @if ($session->dart_mode === 'answer_selector')
                                            <span class="mr-2 font-mono text-xs text-accent-200">{{ chr(65 + $optionIndex) }}</span>
                                        @endif
                                        {{ $option }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="answer-selection-hint sr-only" aria-live="polite"></p>
                        @else
                            <div class="mb-4 space-y-3">
                                <label for="answer-{{ $question->id }}" class="auth-label">Your answer</label>
                                <input id="answer-{{ $question->id }}" type="text" maxlength="1000" class="auth-input fill-answer" placeholder="Type your answer" autocomplete="off">
                                <button type="button" class="auth-primary-button submit-fill-answer inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Check answer</button>
                            </div>
                        @endif

                        <div class="answer-feedback hidden rounded-xl border border-white/10 p-4" role="status" aria-live="polite">
                            <p class="feedback-status font-bold text-ink-text"></p>
                            <p class="feedback-points mt-2 hidden text-sm font-semibold text-emerald-100"></p>
                            <p class="feedback-node mt-1 hidden inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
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
                            <button type="button" class="continue-question auth-primary-button mt-4 hidden min-h-10 px-4 py-2 text-sm font-semibold">Continue</button>
                        </div>
                        @if ($session->dart_mode === 'bonus_throw')
                            <div class="self-study-dart-panel mt-4 hidden rounded-[var(--radius-control)] border border-accent-300/20 bg-ink-950/35 p-4" aria-label="Bonus dart throw">
                                <p class="mb-3 text-sm font-semibold text-accent-100">Correct answer. Aim your bonus dart.</p>
                                <button type="button" data-self-study-dart-board aria-label="Aim bonus dart by clicking or tapping a location on the board" class="mx-auto block w-full max-w-56 rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                                    <svg viewBox="0 0 100 100" class="aspect-square w-full" aria-hidden="true">
                                        <circle cx="50" cy="50" r="48" fill="#171126" stroke="#a78bfa" stroke-width="1.5"/>
                                        <circle cx="50" cy="50" r="33" fill="#241b39" stroke="#c4b5fd" stroke-width="1.2"/>
                                        <circle cx="50" cy="50" r="18" fill="#31214b" stroke="#ddd6fe" stroke-width="1.2"/>
                                        <circle cx="50" cy="50" r="7.5" fill="#8b5cf6" stroke="#ede9fe" stroke-width="1.2"/>
                                    </svg>
                                </button>
                                <div class="mt-3 flex flex-wrap justify-center gap-2">
                                    <button type="button" data-self-study-fallback="bullseye" class="app-secondary-button min-h-10 px-3 text-xs">Bullseye</button>
                                    <button type="button" data-self-study-fallback="inner" class="app-secondary-button min-h-10 px-3 text-xs">Inner ring</button>
                                    <button type="button" data-self-study-fallback="outer" class="app-secondary-button min-h-10 px-3 text-xs">Outer ring</button>
                                    <button type="button" data-self-study-fallback="miss" class="app-secondary-button min-h-10 px-3 text-xs">Miss</button>
                                </div>
                                <p class="dart-sync-error mt-3 hidden text-sm text-rose-200" role="alert"></p>
                            </div>
                        @endif
                        <div class="answer-feedback-error mt-3 hidden rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 p-3 text-sm leading-5 text-rose-100" role="alert">
                            <p>We couldn’t check your answer. Please try again.</p>
                            <button type="button" class="retry-answer mt-2 min-h-11 font-semibold underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-violet-300">Retry</button>
                        </div>
                    </div>
                @endforeach
            </section>

            @if ($session->dart_mode === 'multiplier_round')
                <section id="multiplier-round" class="app-glass-panel hidden p-5 text-center sm:p-7" aria-labelledby="multiplier-round-heading" aria-live="polite">
                    <h2 id="multiplier-round-heading" class="text-xl font-bold text-ink-text">Multiplier dart round</h2>
                    <p id="multiplier-round-progress" class="mt-2 text-sm text-ink-subtle"></p>
                    <p class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                        <x-node-icon class="size-4" />
                        NODE bonus this quiz: <span id="multiplier-node-bonus">{{ $session->node_bonus }}</span>
                    </p>
                    <button id="multiplier-dart-board" type="button" aria-label="Aim and throw a dart" class="mx-auto mt-4 block w-full max-w-64 rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                        <svg viewBox="0 0 100 100" class="aspect-square w-full" aria-hidden="true">
                            <circle cx="50" cy="50" r="48" fill="#171126" stroke="#a78bfa" stroke-width="1.5"/>
                            <circle cx="50" cy="50" r="33" fill="#241b39" stroke="#c4b5fd" stroke-width="1.2"/>
                            <circle cx="50" cy="50" r="18" fill="#31214b" stroke="#ddd6fe" stroke-width="1.2"/>
                            <circle cx="50" cy="50" r="7.5" fill="#8b5cf6" stroke="#ede9fe" stroke-width="1.2"/>
                        </svg>
                    </button>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <button type="button" data-multiplier-fallback="bullseye" class="app-secondary-button min-h-10 px-3 text-xs">Bullseye</button>
                        <button type="button" data-multiplier-fallback="inner" class="app-secondary-button min-h-10 px-3 text-xs">Inner ring</button>
                        <button type="button" data-multiplier-fallback="outer" class="app-secondary-button min-h-10 px-3 text-xs">Outer ring</button>
                        <button type="button" data-multiplier-fallback="miss" class="app-secondary-button min-h-10 px-3 text-xs">Miss</button>
                    </div>
                    <div id="multiplier-round-error" class="mt-3 hidden text-sm text-rose-200" role="alert">
                        <p id="multiplier-round-error-message"></p>
                        <button type="button" id="retry-multiplier-round" class="mt-2 min-h-10 font-semibold underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300">Retry finalization</button>
                    </div>
                </section>
            @endif

            <div id="submission-error" class="app-glass-panel hidden border-rose-300/25 p-6 text-center text-rose-100" role="alert">
                <h2 class="text-lg font-bold tracking-tight text-ink-text">We couldn’t submit your quiz</h2>
                <p id="submission-error-message" class="mt-2"></p>
                <a href="{{ route('student.dashboard') }}" class="auth-primary-button mt-4 inline-flex min-h-11 items-center px-6 py-3 font-semibold">Return to Dashboard</a>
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
                timer.classList.toggle('border-rose-300/30', remainingSeconds <= 3);
                timer.classList.toggle('text-rose-100', remainingSeconds <= 3);
                timer.classList.toggle('border-accent-300/20', remainingSeconds > 3);
                timer.classList.toggle('text-accent-100', remainingSeconds > 3);
            }

            function stopTimer() {
                if (timerInterval !== null) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                }
            }

            function dartPoint(name) {
                return {
                    bullseye: { x: 0.5, y: 0.5 },
                    inner: { x: 0.5, y: 0.34 },
                    outer: { x: 0.5, y: 0.2 },
                    miss: { x: 0.99, y: 0.99 },
                }[name];
            }

            function startMultiplierRound(darts) {
                multiplierDartsAvailable = darts;
                multiplierThrows = [];
                document.getElementById('quiz-box').classList.add('hidden');
                multiplierPanel?.classList.remove('hidden');
                document.getElementById('multiplier-round-progress').textContent =
                    `${darts} darts available, one for each correct answer. Throw all darts to finalize your score.`;
                document.getElementById('multiplier-dart-board')?.focus();
            }

            async function finishMultiplierRound() {
                const error = document.getElementById('multiplier-round-error');
                const errorMessage = document.getElementById('multiplier-round-error-message');
                error.classList.add('hidden');
                try {
                    const response = await fetch("{{ route('student.quiz.bonus', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ dart_throws: multiplierThrows })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'Could not complete the bonus round.');
                    window.location.href = data.redirect_url;
                } catch (exception) {
                    errorMessage.textContent = exception.message;
                    error.classList.remove('hidden');
                }
            }

            function recordMultiplierThrow(point) {
                if (multiplierThrows.length >= multiplierDartsAvailable) return;
                multiplierThrows.push(point);
                renderNodeBonus(sessionNodeBonus + nodeValueAtPoint(point));
                if (multiplierThrows.length >= multiplierDartsAvailable) {
                    document.getElementById('multiplier-round-progress').textContent = 'All darts thrown. Finalizing your score...';
                    finishMultiplierRound();
                    return;
                }
                document.getElementById('multiplier-round-progress').textContent =
                    `Dart ${multiplierThrows.length + 1} of ${multiplierDartsAvailable}. Aim and throw.`;
            }

            document.getElementById('multiplier-dart-board')?.addEventListener('click', event => {
                const rect = event.currentTarget.getBoundingClientRect();
                recordMultiplierThrow({
                    x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)),
                    y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height)),
                });
            });
            document.querySelectorAll('[data-multiplier-fallback]').forEach(button => {
                button.addEventListener('click', () => recordMultiplierThrow(dartPoint(button.dataset.multiplierFallback)));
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
                document.getElementById('submission-error').classList.remove('hidden');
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
                    body: JSON.stringify({ answers, response_times: responseTimes, dart_throws: dartThrows })
                }).then(async response => {
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'Could not submit quiz answers.');
                    if (data.bonus_round) {
                        startMultiplierRound(data.darts_available);
                        return;
                    }
                    window.location.href = data.redirect_url;
                }).catch(error => showSubmissionError(error.message));
            }

            function advanceQuestion(slide) {
                slide.classList.add('hidden');
                currentIndex++;
                if (currentIndex < totalQuestions) {
                    slides[currentIndex].classList.remove('hidden');
                    counter.textContent = `Question ${currentIndex + 1} of ${totalQuestions}`;
                    updateProgress();
                    startTimer();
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

                buttons.forEach(button => button.disabled = true);
                if (fillInput) fillInput.disabled = true;
                if (fillSubmit) fillSubmit.disabled = true;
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
                    if (!response.ok || !data.success) throw new Error(data.message || 'Could not check this answer.');

                    feedback.classList.remove('hidden', 'border-emerald-300/25', 'bg-emerald-300/[0.05]', 'border-rose-300/25', 'bg-rose-300/[0.05]');
                    const feedbackStatus = feedback.querySelector('.feedback-status');
                    const feedbackCorrectAnswer = feedback.querySelector('.feedback-correct-answer');
                    const feedbackExplanation = feedback.querySelector('.feedback-explanation');
                    const feedbackPoints = feedback.querySelector('.feedback-points');
                    const feedbackNode = feedback.querySelector('.feedback-node');
                    const correctPoints = data.correct_answer_points ?? Number(data.is_correct);

                    correctPointsByQuestion[slide.dataset.questionId] = correctPoints;
                    document.getElementById('session-correct-points').textContent =
                        String(Object.values(correctPointsByQuestion).reduce((sum, points) => sum + Number(points), 0));
                    feedbackPoints.textContent = `Correct-answer Points: +${correctPoints}`;
                    feedbackPoints.classList.remove('hidden');
                    if (data.session_node_bonus !== undefined) renderNodeBonus(data.session_node_bonus);
                    if (dartMode === 'answer_selector') {
                        feedbackNode.querySelector('span').textContent = `NODE bonus: +${data.node_bonus ?? 0}`;
                        feedbackNode.classList.remove('hidden');
                    }

                    if (data.is_correct) {
                        feedback.classList.add('border-emerald-300/25', 'bg-emerald-300/[0.05]');
                        feedbackStatus.className = 'feedback-status font-bold text-emerald-100';
                        feedbackStatus.textContent = 'Correct!';
                        if (selectedAnswer !== null && buttons.length) {
                            buttons.find(button => button.dataset.option === selectedAnswer)?.classList.add('border-emerald-300/40', 'bg-emerald-300/10');
                        }
                    } else {
                        feedback.classList.add('border-rose-300/25', 'bg-rose-300/[0.05]');
                        feedbackStatus.className = 'feedback-status font-bold text-rose-100';
                        feedbackStatus.textContent = timedOut ? 'Time expired. Your answer is incorrect.' : 'Incorrect.';
                        feedbackCorrectAnswer.querySelector('.feedback-correct-answer-text').textContent = data.correct_answer;
                        feedbackCorrectAnswer.classList.remove('hidden');
                        feedbackExplanation.querySelector('.feedback-explanation-text').textContent = data.explanation || 'No explanation was provided.';
                        feedbackExplanation.classList.remove('hidden');
                        if (selectedAnswer !== null && buttons.length) {
                            buttons.find(button => button.dataset.option === selectedAnswer)?.classList.add('border-rose-300/40', 'bg-rose-300/10');
                            buttons.find(button => button.dataset.option.trim() === String(data.correct_answer).trim())?.classList.add('border-emerald-300/40', 'bg-emerald-300/10');
                        }
                    }

                    const continueButton = feedback.querySelector('.continue-question');
                    continueButton.classList.remove('hidden');
                    if (data.is_correct && dartMode === 'bonus_throw') {
                        const dartPanel = slide.querySelector('.self-study-dart-panel');
                        dartPanel?.classList.remove('hidden');
                        continueButton.classList.add('hidden');
                        dartPanel?.querySelector('[data-self-study-dart-board]')?.focus();
                    }
                }).catch(() => {
                    feedbackError.classList.remove('hidden');
                    buttons.forEach(button => button.disabled = false);
                    if (fillInput) fillInput.disabled = false;
                    if (fillSubmit) fillSubmit.disabled = false;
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
                    const decision = window.resolveQuizAnswerClick(slide.dataset.pendingAnswer ?? null, answer);
                    if (decision.action === 'select') {
                        slide.dataset.pendingAnswer = decision.pendingAnswer;
                        buttons.forEach(optionButton => {
                            const selected = optionButton === this;
                            optionButton.setAttribute('aria-pressed', selected ? 'true' : 'false');
                            optionButton.classList.toggle('border-accent-300/45', selected);
                            optionButton.classList.toggle('bg-accent-300/10', selected);
                        });
                        slide.querySelector('.answer-selection-hint').textContent =
                            `Selected ${answer}. Click it again to confirm, or choose another answer.`;
                        return;
                    }

                    delete slide.dataset.pendingAnswer;
                    answers[slide.dataset.questionId] = answer;
                    stopTimer();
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
                    checkAnswer(slide, answer === timeoutAnswer ? null : answer, answer === timeoutAnswer);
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
                if (panel.dataset.saving === 'true') return;
                panel.dataset.saving = 'true';
                dartThrows[questionId] = point;
                error.classList.add('hidden');

                try {
                    const response = await fetch("{{ route('student.quiz.dart', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ question_id: questionId, answer, ...point })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'The NODE bonus could not be saved.');

                    renderNodeBonus(data.session_node_bonus);
                    const feedbackNode = slide.querySelector('.feedback-node');
                    feedbackNode.querySelector('span').textContent = `NODE bonus: +${data.question_node_bonus}`;
                    feedbackNode.classList.remove('hidden');
                    panel.classList.add('hidden');
                    const continueButton = slide.querySelector('.continue-question');
                    continueButton.classList.remove('hidden');
                    continueButton.focus();
                } catch (exception) {
                    error.textContent = exception.message || 'The NODE bonus could not be saved. Try the throw again.';
                    error.classList.remove('hidden');
                } finally {
                    panel.dataset.saving = 'false';
                }
            }

            document.querySelectorAll('[data-self-study-dart-board]').forEach(board => {
                board.addEventListener('click', event => {
                    const rect = event.currentTarget.getBoundingClientRect();
                    const slide = event.currentTarget.closest('.question-slide');
                    storeAnswerDart(slide, {
                        x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)),
                        y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height)),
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
