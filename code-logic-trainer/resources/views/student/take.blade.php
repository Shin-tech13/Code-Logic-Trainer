<x-app-layout>
    <div class="student-live-take-page min-h-[calc(100dvh-4rem)] bg-ink-900 px-4 py-6 sm:px-6 lg:px-8 lg:py-10">
        <main class="mx-auto max-w-3xl space-y-5">
            <div id="tab-switch-warning" class="student-live-warning hidden border-s border-amber-300/50 bg-amber-400/[0.08] px-4 py-3 text-sm leading-6 text-amber-100" role="status" aria-live="polite">
                <span id="tab-switch-warning-message"></span>
            </div>
            <p id="progress-sync-warning" class="student-live-warning hidden border-s border-amber-300/50 bg-amber-400/[0.08] px-4 py-3 text-sm leading-6 text-amber-100"
                role="status" aria-live="polite"></p>

            <section class="rounded-[var(--radius-panel)] border border-white/10 bg-ink-850 p-4 sm:p-7" id="quiz-box" aria-label="Live quiz">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <span class="text-xs text-ink-subtle">Quiz progress</span>
                    <span id="progress-text" class="text-xs font-medium tabular-nums text-ink-muted">0%</span>
                </div>
                <div id="progress-track" role="progressbar" aria-label="Quiz progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="0 percent complete" class="mb-5 h-2 w-full overflow-hidden rounded-full bg-ink-700">
                    <div id="progress-bar" class="h-full w-0 rounded-full bg-accent-400"></div>
                </div>
                <div class="mb-5 flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-sm text-ink-subtle">Live quiz</p>
                        <h1 class="mt-1 break-words text-xl font-semibold tracking-normal text-ink-text">{{ $session->quiz->title }}</h1>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 sm:justify-end">
                        <span class="text-sm font-medium tabular-nums text-ink-muted" id="question-counter">Question 1 of {{ count($session->quiz->questions) }}</span>
                        @if ($timerEnabled)
                            <span id="question-timer" role="timer" aria-label="Time remaining for this question" aria-live="off" class="font-mono text-lg font-semibold tabular-nums text-accent-100">{{ sprintf('%02d:%02d', intdiv($secondsPerQuestion, 60), $secondsPerQuestion % 60) }}</span>
                        @else
                            <span class="text-sm text-ink-subtle">No time limit</span>
                        @endif
                    </div>
                </div>
                <div class="mb-5 flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-white/10 pb-5" aria-label="Live quiz points">
                    <div>
                        <p class="text-xs font-semibold text-ink-subtle">Correct-answer Points</p>
                        <p class="mt-1 text-sm font-medium text-ink-soft">Revealed after submission</p>
                    </div>
                    <div>
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            Potential NODE this session
                        </p>
                        <p id="session-node-bonus" class="mt-1 text-lg font-semibold tabular-nums text-accent-100" aria-live="polite">{{ $participant->node_bonus }}</p>
                        <p class="text-xs text-ink-subtle">Confirmed after submission</p>
                    </div>
                </div>
                @if ($session->dart_mode === 'answer_selector')
                    <p class="mb-5 text-sm leading-6 text-ink-subtle">
                        Answer choices also select a target: A earns 50 NODE, B earns 25, C earns 10, and D earns 0. NODE never changes Correct-answer Points.
                    </p>
                @elseif ($session->dart_mode === 'bonus_throw')
                    <p class="mb-5 text-sm leading-6 text-ink-subtle">
                        Aim one dart after each answer. A bullseye earns 50 NODE, the inner ring 25, and the outer ring 10. Only correct answers qualify, and results stay hidden until submission.
                    </p>
                @endif

                @foreach ($session->quiz->questions as $index => $question)
                    <div class="question-slide {{ $index > 0 ? 'hidden' : '' }}" data-index="{{ $index }}"
                        data-question-id="{{ $question->id }}" data-question-type="{{ $question->question_type ?? 'multiple_choice' }}">
                        <pre id="question-prompt-{{ $question->id }}" class="mb-5 overflow-x-auto whitespace-pre-wrap rounded-[var(--radius-control)] border border-white/10 bg-ink-950/70 p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <p class="answer-selection-hint mb-3 min-h-5 text-sm leading-5 text-ink-subtle" aria-live="polite" tabindex="-1">Choose an answer, then choose it again to lock it in.</p>
                            <div class="grid grid-cols-1 gap-2" role="group" aria-labelledby="question-prompt-{{ $question->id }}">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <button type="button" aria-pressed="false" class="option-btn app-secondary-button min-h-12 w-full px-4 py-3 text-left text-sm font-medium text-ink-soft" data-option="{{ $option }}" data-option-index="{{ $optionIndex }}">
                                        @if ($session->dart_mode === 'answer_selector')
                                            <span class="mr-2 font-mono text-xs text-accent-200">{{ chr(65 + $optionIndex) }}</span>
                                        @endif
                                        {{ $option }}
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <div class="space-y-3">
                                <label for="answer-{{ $question->id }}" class="auth-label">Your answer <span class="font-normal text-ink-subtle">(optional)</span></label>
                                <input id="answer-{{ $question->id }}" type="text" maxlength="1000" class="auth-input fill-answer" placeholder="Type a short answer" autocomplete="off">
                                <button type="button" class="auth-primary-button submit-fill-answer inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Submit answer</button>
                            </div>
                            <p class="answer-selection-hint sr-only" aria-live="polite" tabindex="-1"></p>
                        @endif
                        @if ($session->dart_mode === 'bonus_throw')
                            <div class="dart-bonus-panel hidden mt-5 border-t border-white/10 pt-5" aria-label="Bonus dart throw">
                                <h2 class="text-base font-semibold tracking-normal text-ink-text">Aim your dart</h2>
                                <p class="mt-1 text-sm leading-6 text-ink-subtle">Choose a target on the board or use a button. Results stay hidden until submission.</p>
                                <div data-dart-board role="img" aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below." class="mx-auto mt-3 w-full max-w-56 cursor-crosshair">
                                    <x-dartboard />
                                </div>
                                <div class="mt-3 flex flex-wrap justify-center gap-2">
                                    <button type="button" data-dart-fallback="bullseye" class="app-secondary-button min-h-11 px-3 text-sm">Bullseye (+50 NODE)</button>
                                    <button type="button" data-dart-fallback="inner" class="app-secondary-button min-h-11 px-3 text-sm">Inner ring (+25 NODE)</button>
                                    <button type="button" data-dart-fallback="outer" class="app-secondary-button min-h-11 px-3 text-sm">Outer ring (+10 NODE)</button>
                                    <button type="button" data-dart-fallback="miss" class="app-secondary-button min-h-11 px-3 text-sm">Miss (0 NODE)</button>
                                </div>
                                <p class="dart-selection-status sr-only" role="status" aria-live="polite"></p>
                            </div>
                        @endif
                    </div>
                @endforeach
            </section>

            @if ($session->dart_mode === 'multiplier_round')
                <section id="multiplier-round" class="hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850 p-4 sm:p-7" aria-labelledby="multiplier-round-heading" aria-live="polite">
                    <h2 id="multiplier-round-heading" class="text-xl font-semibold tracking-normal text-ink-text">Bonus dart round</h2>
                    <p id="multiplier-round-progress" class="mt-2 text-sm leading-6 text-ink-subtle"></p>
                    <p class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                        <x-node-icon class="size-4" />
                        Potential NODE: <span id="multiplier-node-bonus">{{ $participant->node_bonus }}</span>
                    </p>
                    <p class="mt-2 text-sm text-ink-subtle">Bullseye earns 50 NODE, inner ring 25, outer ring 10, and a miss 0.</p>
                    <div id="multiplier-dart-board" role="img" aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below." class="mx-auto mt-4 w-full max-w-64 cursor-crosshair">
                        <x-dartboard />
                    </div>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <button type="button" data-multiplier-fallback="bullseye" class="app-secondary-button min-h-11 px-3 text-sm">Bullseye (+50 NODE)</button>
                        <button type="button" data-multiplier-fallback="inner" class="app-secondary-button min-h-11 px-3 text-sm">Inner ring (+25 NODE)</button>
                        <button type="button" data-multiplier-fallback="outer" class="app-secondary-button min-h-11 px-3 text-sm">Outer ring (+10 NODE)</button>
                        <button type="button" data-multiplier-fallback="miss" class="app-secondary-button min-h-11 px-3 text-sm">Miss (0 NODE)</button>
                    </div>
                    <div id="multiplier-round-error" class="mt-4 hidden text-sm text-rose-200" role="alert">
                        <p id="multiplier-round-error-message"></p>
                        <button type="button" id="retry-multiplier-round" class="mt-2 min-h-11 font-semibold underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">Save NODE results again</button>
                    </div>
                </section>
            @endif

            <div id="submission-error" class="hidden rounded-[var(--radius-panel)] border border-rose-300/25 bg-ink-850 p-5 text-rose-100 sm:p-7" role="alert">
                <h2 tabindex="-1" class="text-lg font-semibold tracking-normal text-ink-text">We couldn’t submit your quiz</h2>
                <p id="submission-error-message" class="mt-2"></p>
                <a href="{{ route('student.live.lobby', $session->id) }}" class="auth-primary-button mt-4 inline-flex min-h-11 items-center px-5 py-3 font-semibold">Return to quiz lobby</a>
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const slides = Array.from(document.querySelectorAll('.question-slide'));
            const totalQuestions = slides.length;
            let currentIndex = 0;
            const answers = {};
            const responseTimes = {};
            const dartThrows = {};
            let potentialNodeBonus = @json((int) $participant->node_bonus);
            const counter = document.getElementById('question-counter');
            const progressBar = document.getElementById('progress-bar');
            const progressTrack = document.getElementById('progress-track');
            const progressText = document.getElementById('progress-text');
            const timer = document.getElementById('question-timer');
            const questionTimeLimit = @json($secondsPerQuestion);
            const timerEnabled = @json($timerEnabled);
            const dartMode = @js($session->dart_mode);
            let timerInterval = null;
            let remainingSeconds = questionTimeLimit;
            let questionStartedAt = Date.now();
            const tabSwitchWarning = document.getElementById('tab-switch-warning');
            const tabSwitchWarningMessage = document.getElementById('tab-switch-warning-message');
            const progressSyncWarning = document.getElementById('progress-sync-warning');
            const heartbeatUrl = @json(route('student.live.heartbeat', $session->id));
            const pendingProgressSaves = new Set();
            let examActive = @json($examActive);
            let heartbeatInterval = null;
            let lastTabSwitchSentAt = 0;
            let tabSwitchWarningTimeout = null;
            const multiplierPanel = document.getElementById('multiplier-round');
            let multiplierThrows = [];
            let multiplierDartsAvailable = 0;
            let isFinalizingMultiplier = false;

            function dartPoint(name) {
                return {
                    bullseye: { x: 0.5, y: 0.5 },
                    inner: { x: 0.5, y: 0.34 },
                    outer: { x: 0.5, y: 0.2 },
                    miss: { x: 0.99, y: 0.99 },
                }[name];
            }

            function renderPotentialNodeBonus() {
                document.getElementById('session-node-bonus').textContent = String(potentialNodeBonus);
                const multiplierNode = document.getElementById('multiplier-node-bonus');
                if (multiplierNode) multiplierNode.textContent = String(potentialNodeBonus);
            }

            function nodeValueAtPoint(point) {
                const distance = Math.sqrt(((point.x - 0.5) ** 2) + ((point.y - 0.5) ** 2));
                if (distance <= 0.075) return 50;
                if (distance <= 0.18) return 25;
                if (distance <= 0.34) return 10;
                return 0;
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

            async function finishMultiplierRound() {
                const error = document.getElementById('multiplier-round-error');
                const errorMessage = document.getElementById('multiplier-round-error-message');
                const retryButton = document.getElementById('retry-multiplier-round');
                const throwControls = multiplierPanel.querySelectorAll('#multiplier-dart-board, [data-multiplier-fallback]');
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
                    const response = await fetch("{{ route('student.live.bonus', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ dart_throws: multiplierThrows })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'The server did not save your NODE results. Try again.');
                    window.location.href = data.redirect_url;
                } catch (exception) {
                    errorMessage.textContent = exception instanceof TypeError
                        ? 'Your results could not be saved. Check your connection, then try again.'
                        : (exception.message || 'Your results could not be saved. Try again.');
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
                potentialNodeBonus += nodeValueAtPoint(point);
                renderPotentialNodeBonus();
                if (multiplierThrows.length >= multiplierDartsAvailable) {
                    document.getElementById('multiplier-round-progress').textContent = 'All darts thrown. Saving your results…';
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
                button.addEventListener('click', () => recordMultiplierThrow(dartPoint(button.dataset.multiplierFallback)));
            });

            async function sendHeartbeat() {
                if (!examActive) return;

                try {
                    const response = await fetch(heartbeatUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    });
                    const data = await response.json();
                    if (!response.ok || !data.alive) {
                        throw new Error(data.message || 'The live session heartbeat could not be recorded.');
                    }

                    progressSyncWarning.classList.add('hidden');
                } catch (error) {
                    console.error('Could not update live quiz activity:', error);
                    if (examActive) {
                        progressSyncWarning.textContent = 'Your connection to the live session is interrupted. Check your connection before continuing.';
                        progressSyncWarning.classList.remove('hidden');
                    }
                }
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

            function startTimer() {
                questionStartedAt = Date.now();
                if (!timerEnabled) return;
                remainingSeconds = questionTimeLimit;
                renderTimer();
                timerInterval = window.setInterval(() => {
                    remainingSeconds--;
                    renderTimer();
                    if (remainingSeconds <= 0) {
                        stopTimer();
                        answerQuestion(slides[currentIndex], '', null);
                    }
                }, 1000);
            }

            function showTabSwitchWarning(message) {
                tabSwitchWarningMessage.textContent = message;
                tabSwitchWarning.classList.remove('hidden');
                window.clearTimeout(tabSwitchWarningTimeout);
                tabSwitchWarningTimeout = window.setTimeout(() => {
                    tabSwitchWarning.classList.add('hidden');
                }, 8000);
            }

            function flagTabSwitch() {
                if (!examActive) return;

                const now = Date.now();
                if (now - lastTabSwitchSentAt < 1500) return;
                lastTabSwitchSentAt = now;

                fetch("{{ route('student.live.flag-tab-switch', $session->id) }}", {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    keepalive: true
                }).then(async response => {
                    const data = await response.json();
                    if (!response.ok || !data.flagged) {
                        throw new Error(data.message || 'The tab-switch alert could not be recorded.');
                    }

                    showTabSwitchWarning(`Tab switch recorded and shared with your professor (${data.tab_switch_count} total). This is a focus signal, not a conclusion about intent.`);
                }).catch(error => {
                    console.error('Could not record live quiz tab-switch flag:', error);
                    showTabSwitchWarning('We couldn’t record this focus change. Return to the quiz when you’re ready and let your professor know if the issue continues.');
                });
            }

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') flagTabSwitch();
            });
            window.addEventListener('blur', flagTabSwitch);

            function updateProgress() {
                const percentage = Math.round((currentIndex / totalQuestions) * 100);
                progressBar.style.width = percentage + '%';
                progressText.textContent = percentage + '%';
                progressTrack.setAttribute('aria-valuenow', String(percentage));
                progressTrack.setAttribute('aria-valuetext', `${percentage} percent complete`);
            }

            async function saveProgress(questionId, answer) {
                try {
                    const response = await fetch("{{ route('student.live.progress', $session->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ question_id: questionId, answer, response_time_ms: responseTimes[questionId] ?? null })
                    });
                    const data = await response.json();
                    if (!response.ok || !data.saved) throw new Error(data.message || 'Could not sync quiz progress.');

                    progressSyncWarning.classList.add('hidden');
                } catch (error) {
                    console.error('Could not sync live quiz progress:', error);
                    if (examActive) {
                        progressSyncWarning.textContent = 'Progress could not sync. Stay on this page and check your connection before submitting.';
                        progressSyncWarning.classList.remove('hidden');
                    }
                }
            }

            function queueProgressSave(questionId, answer) {
                const pending = saveProgress(questionId, answer).finally(() => pendingProgressSaves.delete(pending));
                pendingProgressSaves.add(pending);
            }

            async function submitQuiz() {
                stopTimer();
                examActive = false;
                if (heartbeatInterval !== null) {
                    window.clearInterval(heartbeatInterval);
                    heartbeatInterval = null;
                }
                updateProgress();
                document.getElementById('quiz-box').classList.add('hidden');
                await Promise.race([
                    Promise.all([...pendingProgressSaves]),
                    new Promise(resolve => window.setTimeout(resolve, 1500))
                ]);
                fetch("{{ route('student.live.submit', $session->id) }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ answers, dart_throws: dartThrows })
                }).then(async response => {
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message || 'The server did not confirm your quiz submission.');
                    if (data.bonus_round) {
                        startMultiplierRound(data.darts_available);
                        return;
                    }
                    window.location.href = data.redirect_url;
                }).catch(error => {
                    document.getElementById('submission-error-message').textContent = error instanceof TypeError
                        ? 'We couldn’t confirm your submission. Check your connection before leaving this page.'
                        : (error.message || 'The server did not confirm your quiz submission.');
                    const errorPanel = document.getElementById('submission-error');
                    errorPanel.classList.remove('hidden');
                    errorPanel.querySelector('h2')?.focus();
                });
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

            function answerQuestion(slide, answer, button) {
                stopTimer();
                const controls = slide.querySelectorAll('.option-btn, .fill-answer, .submit-fill-answer');
                controls.forEach(control => control.disabled = true);
                answers[slide.dataset.questionId] = answer;
                responseTimes[slide.dataset.questionId] = Math.max(0, Date.now() - questionStartedAt);
                queueProgressSave(slide.dataset.questionId, answer);
                button?.classList.add('border-accent-300/40', 'bg-accent-300/10');
                const selectionHint = slide.querySelector('.answer-selection-hint');
                selectionHint.textContent = 'Answer recorded. Results appear after submission.';
                selectionHint.focus();
                if (dartMode === 'bonus_throw') {
                    const panel = slide.querySelector('.dart-bonus-panel');
                    panel?.classList.remove('hidden');
                    panel?.querySelector('[data-dart-fallback]')?.focus();
                    return;
                }
                window.setTimeout(() => advanceQuestion(slide), 3000);
            }

            function storeAnswerDart(slide, point) {
                const questionId = slide.dataset.questionId;
                if (dartThrows[questionId]) return;
                dartThrows[questionId] = point;
                potentialNodeBonus += nodeValueAtPoint(point);
                renderPotentialNodeBonus();
                slide.querySelector('.dart-selection-status').textContent =
                    'Dart recorded. NODE is confirmed after submission.';
                slide.querySelector('.dart-bonus-panel')?.classList.add('hidden');
                window.setTimeout(() => advanceQuestion(slide), 250);
            }

            document.querySelectorAll('[data-dart-board]').forEach(board => {
                board.addEventListener('click', event => {
                    const rect = event.currentTarget.getBoundingClientRect();
                    const slide = event.currentTarget.closest('.question-slide');
                    storeAnswerDart(slide, {
                        x: Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)),
                        y: Math.max(0, Math.min(1, (event.clientY - rect.top) / rect.height)),
                    });
                });
            });
            document.querySelectorAll('[data-dart-fallback]').forEach(button => {
                button.addEventListener('click', () => storeAnswerDart(
                    button.closest('.question-slide'),
                    dartPoint(button.dataset.dartFallback)
                ));
            });

            slides.forEach(slide => {
                const buttons = slide.querySelectorAll('.option-btn');
                const fillInput = slide.querySelector('.fill-answer');
                const fillSubmit = slide.querySelector('.submit-fill-answer');

                buttons.forEach(button => button.addEventListener('click', () => {
                    const answer = button.getAttribute('data-option');
                    const decision = window.resolveQuizAnswerClick(slide.dataset.pendingAnswer ?? null, answer);
                    if (decision.action === 'select') {
                        slide.dataset.pendingAnswer = decision.pendingAnswer;
                        buttons.forEach(optionButton => {
                            const selected = optionButton === button;
                            optionButton.setAttribute('aria-pressed', selected ? 'true' : 'false');
                            optionButton.classList.toggle('border-accent-300/45', selected);
                            optionButton.classList.toggle('bg-accent-300/10', selected);
                        });
                        slide.querySelector('.answer-selection-hint').textContent =
                            `Selected ${answer}. Select it again to lock it in, or choose another answer.`;
                        return;
                    }

                    delete slide.dataset.pendingAnswer;
                    slide.querySelector('.answer-selection-hint').textContent = 'Answer locked in.';
                    answerQuestion(slide, answer, button);
                }));

                fillSubmit?.addEventListener('click', () => {
                    answerQuestion(slide, fillInput?.value ?? '', fillSubmit);
                });
            });

            updateProgress();
            if (@json($participant->bonus_pending)) {
                startMultiplierRound(@json((int) $participant->score));
            }
            document.getElementById('retry-multiplier-round')?.addEventListener('click', finishMultiplierRound);
            startTimer();
            if (examActive) {
                sendHeartbeat();
                heartbeatInterval = window.setInterval(sendHeartbeat, 15000);
            }
        });
    </script>
</x-app-layout>
