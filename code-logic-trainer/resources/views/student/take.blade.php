<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div class="ambient-orb ambient-orb--violet" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--indigo" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--plum" aria-hidden="true"></div>

        <main class="relative z-10 mx-auto max-w-3xl space-y-6">
            <div id="tab-switch-warning" class="hidden rounded-[var(--radius-control)] border border-amber-300/25 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100 shadow-sm" role="status" aria-live="polite">
                <span id="tab-switch-warning-message"></span>
            </div>

            <section class="app-glass-panel p-4" aria-label="Live quiz progress">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <span class="truncate text-sm font-bold text-accent-200">{{ $session->quiz->title }}</span>
                    <span id="progress-text" class="text-sm font-bold tabular-nums text-ink-text">0%</span>
                </div>
                <div class="h-3 w-full overflow-hidden rounded-full bg-white/10">
                    <div id="progress-bar" class="h-full w-0 rounded-full bg-accent-500 transition-[width] duration-500"></div>
                </div>
            </section>
            <p id="progress-sync-warning" class="hidden rounded-[var(--radius-control)] border border-amber-300/25 bg-amber-400/10 px-4 py-3 text-sm leading-6 text-amber-100"
                role="status" aria-live="polite"></p>

            <section class="app-glass-panel p-5 sm:p-7" id="quiz-box">
                <div class="mb-5 flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <h1 class="text-xl font-bold tracking-tight text-ink-text">Live quiz</h1>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-sm font-semibold tabular-nums text-ink-muted" id="question-counter">Question 1 of {{ count($session->quiz->questions) }}</span>
                        @if ($timerEnabled)
                            <span id="question-timer" role="timer" aria-live="off" class="rounded-full border border-accent-300/20 bg-accent-300/10 px-3 py-1.5 text-sm font-bold tabular-nums text-accent-100">{{ sprintf('%02d:%02d', intdiv($secondsPerQuestion, 60), $secondsPerQuestion % 60) }}</span>
                        @else
                            <span class="text-xs text-ink-subtle">Timer off</span>
                        @endif
                    </div>
                </div>
                <div class="mb-5 grid gap-3 sm:grid-cols-2" aria-label="Live quiz points">
                    <div class="rounded-[var(--radius-control)] border border-white/10 bg-ink-950/25 p-3">
                        <p class="text-xs font-semibold text-ink-subtle">Correct-answer Points</p>
                        <p class="mt-1 text-sm font-semibold text-ink-soft">Revealed after submission</p>
                    </div>
                    <div class="rounded-[var(--radius-control)] border border-accent-300/15 bg-accent-300/[0.04] p-3">
                        <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            Potential NODE bonus this session
                        </p>
                        <p id="session-node-bonus" class="mt-1 text-lg font-bold tabular-nums text-accent-100" aria-live="polite">{{ $participant->node_bonus }}</p>
                        <p class="text-xs text-ink-subtle">Server-confirmed after submission</p>
                    </div>
                </div>
                @if ($session->dart_mode === 'answer_selector')
                    <p class="mb-4 rounded-[var(--radius-field)] border border-accent-300/15 bg-accent-300/[0.04] px-3 py-2 text-xs leading-5 text-ink-subtle">
                        Dart sectors map to answer buttons in order: A bullseye (+50), B inner ring (+25), C outer ring (+10), D miss (+0). Use the same accessible answer buttons as usual.
                    </p>
                @elseif ($session->dart_mode === 'bonus_throw')
                    <p class="mb-4 rounded-[var(--radius-field)] border border-accent-300/15 bg-accent-300/[0.04] px-3 py-2 text-xs leading-5 text-ink-subtle">
                        After each answer, aim one bonus dart. NODE is server-calculated after submission, and only correct answers qualify.
                    </p>
                @endif

                @foreach ($session->quiz->questions as $index => $question)
                    <div class="question-slide {{ $index > 0 ? 'hidden' : '' }}" data-index="{{ $index }}"
                        data-question-id="{{ $question->id }}" data-question-type="{{ $question->question_type ?? 'multiple_choice' }}">
                        <pre class="mb-6 overflow-x-auto whitespace-pre-wrap rounded-[var(--radius-control)] border border-white/10 bg-ink-950/70 p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <div class="grid grid-cols-1 gap-3">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <button type="button" aria-pressed="false" class="option-btn app-secondary-button min-h-12 w-full px-4 py-3 text-left text-sm font-medium text-ink-soft hover:border-accent-300/40 hover:bg-accent-300/[0.08]" data-option="{{ $option }}" data-option-index="{{ $optionIndex }}">
                                        @if ($session->dart_mode === 'answer_selector')
                                            <span class="mr-2 font-mono text-xs text-accent-200">{{ chr(65 + $optionIndex) }}</span>
                                        @endif
                                        {{ $option }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="answer-selection-hint sr-only" aria-live="polite"></p>
                        @else
                            <div class="space-y-3">
                                <label for="answer-{{ $question->id }}" class="auth-label">Your answer <span class="font-normal text-ink-subtle">(optional)</span></label>
                                <input id="answer-{{ $question->id }}" type="text" maxlength="1000" class="auth-input fill-answer" placeholder="Type a short answer" autocomplete="off">
                                <button type="button" class="auth-primary-button submit-fill-answer inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Submit answer</button>
                            </div>
                        @endif
                        @if ($session->dart_mode === 'bonus_throw')
                            <div class="dart-bonus-panel hidden rounded-[var(--radius-control)] border border-accent-300/20 bg-ink-950/35 p-4" aria-label="Bonus dart throw">
                                <p class="mb-3 text-sm font-semibold text-accent-100">Aim your dart. This does not reveal whether the answer is correct.</p>
                                <button type="button" data-dart-board aria-label="Aim dart by clicking or tapping a location on the board" class="mx-auto block w-full max-w-56 rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300">
                                    <svg viewBox="0 0 100 100" class="aspect-square w-full" aria-hidden="true">
                                        <circle cx="50" cy="50" r="48" fill="#171126" stroke="#a78bfa" stroke-width="1.5"/>
                                        <circle cx="50" cy="50" r="33" fill="#241b39" stroke="#c4b5fd" stroke-width="1.2"/>
                                        <circle cx="50" cy="50" r="18" fill="#31214b" stroke="#ddd6fe" stroke-width="1.2"/>
                                        <circle cx="50" cy="50" r="7.5" fill="#8b5cf6" stroke="#ede9fe" stroke-width="1.2"/>
                                    </svg>
                                </button>
                                <div class="mt-3 flex flex-wrap justify-center gap-2">
                                    <button type="button" data-dart-fallback="bullseye" class="app-secondary-button min-h-10 px-3 text-xs">Bullseye</button>
                                    <button type="button" data-dart-fallback="inner" class="app-secondary-button min-h-10 px-3 text-xs">Inner ring</button>
                                    <button type="button" data-dart-fallback="outer" class="app-secondary-button min-h-10 px-3 text-xs">Outer ring</button>
                                    <button type="button" data-dart-fallback="miss" class="app-secondary-button min-h-10 px-3 text-xs">Miss</button>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </section>

            @if ($session->dart_mode === 'multiplier_round')
                <section id="multiplier-round" class="app-glass-panel hidden p-5 text-center sm:p-7" aria-labelledby="multiplier-round-heading" aria-live="polite">
                    <h2 id="multiplier-round-heading" class="text-xl font-bold text-ink-text">Multiplier dart round</h2>
                    <p id="multiplier-round-progress" class="mt-2 text-sm text-ink-subtle"></p>
                    <p class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                        <x-node-icon class="size-4" />
                        Potential NODE bonus this session: <span id="multiplier-node-bonus">{{ $participant->node_bonus }}</span>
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
                    <p id="multiplier-round-error" class="mt-3 hidden text-sm text-rose-200" role="alert"></p>
                </section>
            @endif

            <div id="submission-error" class="app-glass-panel hidden border-rose-300/25 p-6 text-center text-rose-100" role="alert">
                <h2 class="text-lg font-bold tracking-tight text-ink-text">We couldn’t submit your quiz</h2>
                <p id="submission-error-message" class="mt-2"></p>
                <a href="{{ route('student.live.lobby', $session->id) }}" class="auth-primary-button mt-4 inline-flex min-h-11 items-center px-6 py-3 font-semibold">Return to Quiz Lobby</a>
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
                    `${darts} darts available, one for each correct answer. Throw all darts to finalize your score.`;
                document.getElementById('multiplier-dart-board')?.focus();
            }

            async function finishMultiplierRound() {
                const error = document.getElementById('multiplier-round-error');
                error.classList.add('hidden');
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
                    if (!response.ok || !data.success) throw new Error(data.message || 'Could not complete the bonus round.');
                    window.location.href = data.redirect_url;
                } catch (exception) {
                    error.textContent = exception.message;
                    error.classList.remove('hidden');
                }
            }

            function recordMultiplierThrow(point) {
                if (multiplierThrows.length >= multiplierDartsAvailable) return;
                multiplierThrows.push(point);
                potentialNodeBonus += nodeValueAtPoint(point);
                renderPotentialNodeBonus();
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

                    showTabSwitchWarning(`Tab switch recorded and reported to your professor (${data.tab_switch_count} total).`);
                }).catch(error => {
                    console.error('Could not record live quiz tab-switch flag:', error);
                    showTabSwitchWarning('Your tab switch could not be recorded. Return to the quiz and notify your professor.');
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
                        progressSyncWarning.textContent = 'Progress could not sync just now. Your final submission will still include your answers.';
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
                    if (!response.ok || !data.success) throw new Error(data.message || 'Could not submit quiz answers.');
                    if (data.bonus_round) {
                        startMultiplierRound(data.darts_available);
                        return;
                    }
                    window.location.href = data.redirect_url;
                }).catch(error => {
                    document.getElementById('submission-error-message').textContent = error.message;
                    document.getElementById('submission-error').classList.remove('hidden');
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
                if (dartMode === 'bonus_throw') {
                    const panel = slide.querySelector('.dart-bonus-panel');
                    panel?.classList.remove('hidden');
                    panel?.querySelector('[data-dart-board]')?.focus();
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
                            `Selected ${answer}. Click it again to confirm, or choose another answer.`;
                        return;
                    }

                    delete slide.dataset.pendingAnswer;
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
            startTimer();
            if (examActive) {
                sendHeartbeat();
                heartbeatInterval = window.setInterval(sendHeartbeat, 15000);
            }
        });
    </script>
</x-app-layout>
