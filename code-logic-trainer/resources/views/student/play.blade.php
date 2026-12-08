<x-app-layout>
    <div class="student-play-page min-h-[calc(100dvh-4rem)] px-4 py-6 sm:px-6 lg:px-8 lg:py-10">
        <main class="mx-auto max-w-3xl space-y-5">
            <section
                class="student-quiz-panel p-4 sm:p-7"
                id="quiz-box"
                data-student-id="{{ auth()->id() }}">
                <div
                    class="mb-5 flex flex-col gap-3 border-b border-white/10 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-sm text-ink-subtle">{{ $session->language }} practice</p>
                        <h1 class="mt-1 break-words text-xl font-semibold tracking-normal text-ink-text">
                            {{ $session->topic }}</h1>
                        <span class="mt-2 inline-flex">
                            <x-student-difficulty-badge :level="$session->difficulty ?? 'intermediate'" />
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 sm:justify-end">
                        <span class="text-sm font-medium tabular-nums text-ink-muted" id="question-counter">Question 1 of
                            {{ count($session->questions) }}</span>
                        @if ($timerEnabled)
                            <span class="student-timer-wrap">
                                <svg class="student-timer-ring" viewBox="0 0 40 40" aria-hidden="true">
                                    <circle class="student-timer-ring-track" cx="20" cy="20" r="17"></circle>
                                    <circle id="question-timer-ring" class="student-timer-ring-progress" cx="20"
                                        cy="20" r="17"></circle>
                                </svg>
                                <span id="question-timer" role="timer" aria-label="Time remaining for this question"
                                    aria-live="off"
                                    class="font-mono text-lg font-semibold tabular-nums">{{ sprintf('%02d:%02d', intdiv($secondsPerQuestion, 60), $secondsPerQuestion % 60) }}</span>
                            </span>
                        @else
                            <span class="text-sm text-ink-subtle">No time limit</span>
                        @endif
                    </div>
                </div>
                <div class="mb-5" aria-label="Quiz progress">
                    <div class="mb-2 flex items-center justify-between text-xs text-ink-subtle">
                        <span>Progress</span>
                        <div class="flex items-center gap-3">
                            <span id="quiz-combo" class="hidden font-semibold text-amber-100" role="status"
                                aria-live="polite"></span>
                            <span id="quiz-milestone" class="hidden font-semibold text-accent-100" role="status"
                                aria-live="polite">Halfway there</span>
                            <span id="progress-text" class="tabular-nums">0%</span>
                        </div>
                    </div>
                    <div id="progress-track" role="progressbar" aria-label="Quiz progress" aria-valuemin="0"
                        aria-valuemax="100" aria-valuenow="0" aria-valuetext="0 percent complete"
                        class="student-segment-track">
                        <div id="progress-bar" class="student-segment-list"
                            style="--segment-count: {{ count($session->questions) }}">
                            @foreach ($session->questions as $segmentIndex => $progressQuestion)
                                <span class="student-segment" data-progress-index="{{ $segmentIndex }}"></span>
                            @endforeach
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
                        <p class="student-node-label inline-flex items-center gap-1.5 text-xs font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            {{ $session->dart_mode === 'multiplier_round' ? 'Potential NODE bonus this quiz' : 'NODE bonus this quiz' }}
                        </p>
                        <p id="session-node-bonus" class="student-node-value mt-1 text-lg font-semibold tabular-nums text-accent-100"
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
                            class="student-question-prompt mb-5 overflow-x-auto whitespace-pre-wrap p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <div class="mb-4 grid grid-cols-1 gap-2" role="radiogroup"
                                aria-labelledby="question-prompt-{{ $question->id }}">
                                @foreach ($question->options ?? [] as $optionIndex => $option)
                                    <button type="button" role="radio" aria-checked="false" aria-disabled="false"
                                        tabindex="{{ $optionIndex === 0 ? '0' : '-1' }}"
                                        class="option-btn student-answer-option min-h-12 w-full px-4 py-3 text-left text-sm font-semibold text-ink-soft"
                                        data-option="{{ $option }}" data-answer-letter="{{ chr(65 + $optionIndex) }}">
                                        <span class="student-answer-letter" aria-hidden="true">{{ chr(65 + $optionIndex) }}</span>
                                        <span>{{ preg_replace('/^[A-D][.)]\s*/i', '', $option) }}</span>
                                        <span class="student-answer-state-label hidden" aria-hidden="true"></span>
                                        <span class="student-answer-result-icon hidden" aria-hidden="true">
                                            <svg class="student-option-check hidden" viewBox="0 0 24 24" fill="none">
                                                <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2.5"
                                                    stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                            <svg class="student-option-cross hidden" viewBox="0 0 24 24" fill="none">
                                                <path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="2.5"
                                                    stroke-linecap="round" />
                                            </svg>
                                        </span>
                                        <span class="student-answer-lock-icon hidden" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" fill="none">
                                                <rect x="5" y="10" width="14" height="11" rx="2" stroke="currentColor" stroke-width="1.8" />
                                                <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                                            </svg>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="answer-lock-row hidden">
                                <p class="answer-selection-hint" role="status" aria-live="polite">Click again to lock in</p>
                            </div>
                        @else
                            <div class="mb-4 space-y-3">
                                <label for="answer-{{ $question->id }}" class="auth-label">Your answer</label>
                                <input id="answer-{{ $question->id }}" type="text" maxlength="1000"
                                    class="auth-input fill-answer" placeholder="Type your answer" autocomplete="off">
                                <button type="button"
                                    class="student-primary-button submit-fill-answer min-h-11 px-5">Check
                                    answer</button>
                            </div>
                        @endif

                        <p class="answer-checking hidden" role="status" aria-live="polite">
                            <span class="sr-only">Checking your answer</span>
                            <span class="student-thinking-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                            <span aria-hidden="true">One moment</span>
                        </p>
                        <div class="answer-feedback hidden" role="status" aria-live="polite">
                            <div class="student-feedback-sheet">
                                <div class="student-feedback-heading">
                                    <span class="feedback-status-icon" aria-hidden="true">
                                        <svg class="feedback-correct-icon hidden" viewBox="0 0 24 24" fill="none">
                                            <path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2.5"
                                                stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <svg class="feedback-wrong-icon hidden" viewBox="0 0 24 24" fill="none">
                                            <path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="2.5"
                                                stroke-linecap="round" />
                                        </svg>
                                    </span>
                                    <p class="feedback-status font-bold"></p>
                                </div>
                                <p class="feedback-points hidden"></p>
                                <p
                                    class="feedback-node hidden inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                                    <x-node-icon class="size-4" />
                                    <span></span>
                                </p>
                                <p class="feedback-correct-answer hidden">
                                    <span class="font-semibold">Correct answer:</span>
                                    <span class="feedback-correct-answer-text"></span>
                                </p>
                                <p class="feedback-explanation hidden leading-6 text-ink-soft">
                                    <span class="font-semibold">Explanation:</span>
                                    <span class="feedback-explanation-text"></span>
                                </p>
                                <button type="button"
                                    class="continue-question student-primary-button mt-4 hidden min-h-12 w-full">
                                    <span class="continue-question-label">Next question</span>
                                    <kbd>Enter</kbd>
                                </button>
                                <div class="feedback-celebration" aria-hidden="true">
                                    <span></span><span></span><span></span><span></span><span></span><span></span>
                                </div>
                            </div>
                        </div>
                        @if ($session->dart_mode === 'bonus_throw')
                            <div class="self-study-dart-panel mt-5 hidden border-t border-white/10 pt-5"
                                aria-label="Bonus dart throw">
                                <h2 class="text-base font-semibold tracking-normal text-ink-text">Aim your bonus dart
                                </h2>
                                <p class="mt-1 text-sm leading-6 text-ink-subtle">Choose a target on the board or use a
                                    button. A miss earns 0 NODE.</p>
                                <div data-self-study-dart-board data-dartboard-stage role="img"
                                    aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below."
                                    class="mx-auto mt-3 w-full max-w-56 cursor-crosshair">
                                    <x-dartboard />
                                    <div class="student-dart-overlay" aria-hidden="true">
                                        <svg class="student-dart-projectile" viewBox="0 0 40 14" fill="none">
                                            <path d="M37 7 28 2 30 6H7v2h23l-2 4 9-5Z" fill="currentColor" />
                                            <path d="M7 6 2 2l2 5-2 5 5-4" fill="#c4b5fd" />
                                        </svg>
                                        <span class="student-dart-impact"></span>
                                        <span class="student-dart-score-pop"></span>
                                    </div>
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
                    <p class="student-node-label mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-accent-200">
                        <x-node-icon class="size-4" />
                        Potential NODE: <span id="multiplier-node-bonus" class="student-node-value">{{ $session->node_bonus }}</span>
                    </p>
                    <p class="mt-2 text-sm text-ink-subtle">Bullseye earns 50 NODE, inner ring 25, outer ring 10, and a
                        miss 0.</p>
                    <div id="multiplier-dart-board" data-dartboard-stage role="img"
                        aria-label="Dartboard. Choose a position with touch or a pointer, or select a target button below."
                        class="mx-auto mt-4 w-full max-w-64 cursor-crosshair">
                        <x-dartboard />
                        <div class="student-dart-overlay" aria-hidden="true">
                            <svg class="student-dart-projectile" viewBox="0 0 40 14" fill="none">
                                <path d="M37 7 28 2 30 6H7v2h23l-2 4 9-5Z" fill="currentColor" />
                                <path d="M7 6 2 2l2 5-2 5 5-4" fill="#c4b5fd" />
                            </svg>
                            <span class="student-dart-impact"></span>
                            <span class="student-dart-score-pop"></span>
                        </div>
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
            const timerWrap = document.querySelector('.student-timer-wrap');
            const timerRing = document.getElementById('question-timer-ring');
            const comboIndicator = document.getElementById('quiz-combo');
            const milestoneIndicator = document.getElementById('quiz-milestone');
            const questionTimeLimit = @json($secondsPerQuestion);
            const timerEnabled = @json($timerEnabled);
            const timeoutAnswer = @json(\App\Http\Controllers\StudentQuizController::TIMEOUT_ANSWER);
            const dartMode = @js($session->dart_mode);
            let sessionNodeBonus = @json((int) $session->node_bonus);
            const lockHintStorageKey =
                `code-logic-trainer:lock-hint:v1:${document.getElementById('quiz-box')?.dataset.studentId || 'student'}`;
            const firstQuestionLockHint = slides[0]?.querySelector('.answer-lock-row');
            let showFirstQuestionLockHint = true;
            try {
                showFirstQuestionLockHint = window.localStorage.getItem(lockHintStorageKey) !== 'dismissed';
            } catch {
                // Storage can be unavailable in private browsing; keep the hint available for this quiz.
            }
            if (showFirstQuestionLockHint) firstQuestionLockHint?.classList.remove('hidden');
            const multiplierPanel = document.getElementById('multiplier-round');
            let multiplierThrows = [];
            let multiplierDartsAvailable = 0;
            let timerInterval = null;
            let remainingSeconds = questionTimeLimit;
            let questionStartedAt = Date.now();
            let consecutiveCorrect = 0;

            function updateProgress() {
                const percentage = Math.round((currentIndex / totalQuestions) * 100);
                progressBar.querySelectorAll('.student-segment').forEach((segment, index) => {
                    segment.classList.toggle('is-complete', index < currentIndex);
                    segment.classList.toggle('is-current', index === currentIndex && currentIndex < totalQuestions);
                });
                progressText.textContent = percentage + '%';
                progressTrack.setAttribute('aria-valuenow', String(percentage));
                progressTrack.setAttribute('aria-valuetext', `${percentage} percent complete`);
            }

            function animateCorrectPoints(total) {
                const pointsElement = document.getElementById('session-correct-points');
                const startValue = Number(pointsElement.textContent) || 0;
                const endValue = Number(total) || 0;
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    pointsElement.textContent = String(endValue);
                    return;
                }

                const startTime = performance.now();
                function updateCount(now) {
                    const progress = Math.min((now - startTime) / 320, 1);
                    pointsElement.textContent = String(Math.round(startValue + (endValue - startValue) * progress));
                    if (progress < 1) window.requestAnimationFrame(updateCount);
                }
                window.requestAnimationFrame(updateCount);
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

            function animateDartThrow(container, point) {
                const stage = container?.querySelector('[data-dartboard-stage]');
                const projectile = stage?.querySelector('.student-dart-projectile');
                const impact = stage?.querySelector('.student-dart-impact');
                if (!stage || !projectile || !impact) return null;

                const bounds = stage.getBoundingClientRect();
                if (!bounds.width || !bounds.height) return null;
                const startX = bounds.width * 0.12 - 20;
                const startY = bounds.height * 0.88 - 7;
                const targetX = bounds.width * Math.max(0, Math.min(1, point.x)) - 20;
                const targetY = bounds.height * Math.max(0, Math.min(1, point.y)) - 7;
                const apexX = (startX + targetX) / 2;
                const apexY = (startY + targetY) / 2 - Math.min(64, bounds.height * 0.25);
                const token = `${Date.now()}-${Math.random()}`;
                const startedAt = performance.now();

                stage.dataset.throwToken = token;
                stage.dataset.throwStartedAt = String(startedAt);
                projectile.style.setProperty('--dart-start-x', `${startX}px`);
                projectile.style.setProperty('--dart-start-y', `${startY}px`);
                projectile.style.setProperty('--dart-apex-x', `${apexX}px`);
                projectile.style.setProperty('--dart-apex-y', `${apexY}px`);
                projectile.style.setProperty('--dart-target-x', `${targetX}px`);
                projectile.style.setProperty('--dart-target-y', `${targetY}px`);
                impact.style.setProperty('--dart-target-x', `${targetX + 20}px`);
                impact.style.setProperty('--dart-target-y', `${targetY + 7}px`);

                projectile.classList.remove('is-throwing');
                impact.classList.remove('is-impacting');
                void projectile.offsetWidth;
                projectile.classList.add('is-throwing');
                impact.classList.add('is-impacting');

                setTimeout(() => {
                    if (stage.dataset.throwToken === token) projectile.classList.remove('is-throwing');
                }, 780);
                setTimeout(() => {
                    if (stage.dataset.throwToken === token) impact.classList.remove('is-impacting');
                }, 1050);

                return { stage, token, startedAt };
            }

            function showDartScore(point, value, isPotential, flight) {
                if (!flight) return;
                const stage = flight.stage;
                const scorePop = stage.querySelector('.student-dart-score-pop');
                if (!scorePop) return;
                const bounds = stage.getBoundingClientRect();
                const targetX = bounds.width * Math.max(0, Math.min(1, point.x));
                const targetY = bounds.height * Math.max(0, Math.min(1, point.y));
                scorePop.style.setProperty('--dart-score-x', `${targetX}px`);
                scorePop.style.setProperty('--dart-score-y', `${targetY}px`);
                const delay = window.matchMedia('(prefers-reduced-motion: reduce)').matches ?
                    0 : Math.max(0, 460 - (performance.now() - flight.startedAt));

                setTimeout(() => {
                    if (stage.dataset.throwToken !== flight.token) return;
                    scorePop.textContent = `${isPotential ? 'Potential ' : ''}+${Number(value) || 0} NODE`;
                    scorePop.classList.remove('is-visible');
                    void scorePop.offsetWidth;
                    scorePop.classList.add('is-visible');
                    setTimeout(() => {
                        if (stage.dataset.throwToken === flight.token) scorePop.classList.remove('is-visible');
                    }, 1100);
                }, delay);
            }

            function renderTimer() {
                if (!timer) return;
                const minutes = Math.floor(remainingSeconds / 60);
                const seconds = remainingSeconds % 60;
                timer.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                timerWrap?.classList.toggle('is-low', remainingSeconds <= 5);
                const circumference = 2 * Math.PI * 17;
                const fractionRemaining = questionTimeLimit > 0 ? remainingSeconds / questionTimeLimit : 1;
                if (timerRing) timerRing.style.strokeDashoffset = String(circumference * (1 - fractionRemaining));
                timer.setAttribute('aria-label', `${remainingSeconds} seconds remaining for this question`);
            }

            function stopTimer() {
                if (timerInterval !== null) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                }
            }

            function selectAnswerOption(slide, selectedButton) {
                if (selectedButton.disabled || slide.dataset.locked === 'true') return;

                slide.dataset.pendingAnswer = selectedButton.dataset.option;
                const lockRow = slide.querySelector('.answer-lock-row');
                const lockHint = lockRow?.querySelector('.answer-selection-hint');
                if (lockHint) lockHint.textContent = 'Selected. Click again to lock in.';
                lockRow?.classList.remove('hidden');
                slide.querySelectorAll('.option-btn').forEach(optionButton => {
                    const selected = optionButton === selectedButton;
                    optionButton.setAttribute('aria-checked', String(selected));
                    optionButton.tabIndex = selected ? 0 : -1;
                    optionButton.classList.toggle('is-selected', selected);
                    optionButton.classList.remove('is-locked', 'is-dimmed');
                    optionButton.removeAttribute('aria-description');
                    const stateLabel = optionButton.querySelector('.student-answer-state-label');
                    if (stateLabel) {
                        stateLabel.textContent = selected ? 'Selected' : '';
                        stateLabel.classList.toggle('hidden', !selected);
                    }
                });
            }

            function handleOptionClick(slide, button) {
                if (button.disabled || slide.dataset.locked === 'true') return;
                if (button.getAttribute('aria-checked') === 'true') {
                    lockSelectedAnswer(slide);
                    return;
                }

                selectAnswerOption(slide, button);
            }

            function lockSelectedAnswer(slide) {
                if (slide.dataset.locked === 'true') return;
                const options = Array.from(slide.querySelectorAll('.option-btn'));
                const selectedButton = options.find(button => button.getAttribute('aria-checked') === 'true');
                if (!selectedButton) return;

                slide.dataset.locked = 'true';
                const answer = selectedButton.dataset.option;
                answers[slide.dataset.questionId] = answer;
                const lockHint = slide.querySelector('.answer-lock-row .answer-selection-hint');
                if (lockHint) lockHint.textContent = 'Answer locked.';
                options.forEach(button => {
                    const selected = button === selectedButton;
                    button.disabled = true;
                    button.setAttribute('aria-disabled', 'true');
                    button.classList.toggle('is-locked', selected);
                    button.classList.toggle('is-dimmed', !selected);
                    if (selected) {
                        button.setAttribute('aria-description', 'Locked in as your final answer');
                        const stateLabel = button.querySelector('.student-answer-state-label');
                        if (stateLabel) stateLabel.textContent = 'Answer locked';
                        button.querySelector('.student-answer-lock-icon')?.classList.remove('hidden');
                    }
                });

                firstQuestionLockHint?.classList.add('hidden');
                try {
                    window.localStorage.setItem(lockHintStorageKey, 'dismissed');
                } catch {
                    // The hint stays dismissed for this page even if storage is unavailable.
                }
                stopTimer();
                checkAnswer(slide, answer, false);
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
                const nodeValue = nodeValueAtPoint(point);
                const flight = animateDartThrow(multiplierPanel, point);
                showDartScore(point, nodeValue, true, flight);
                renderNodeBonus(sessionNodeBonus + nodeValue);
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

            async function advanceQuestion(slide) {
                slide.classList.add('is-leaving');
                const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                await new Promise(resolve => setTimeout(resolve, reducedMotion ? 1 : 220));
                slide.classList.add('hidden');
                slide.classList.remove('is-leaving', 'is-checking', 'student-dart-active');
                currentIndex++;
                if (currentIndex < totalQuestions) {
                    const nextSlide = slides[currentIndex];
                    nextSlide.classList.remove('hidden');
                    nextSlide.classList.add('is-entering');
                    window.requestAnimationFrame(() => setTimeout(() => nextSlide.classList.remove('is-entering'),
                        reducedMotion ? 1 : 260));
                    counter.textContent = `Question ${currentIndex + 1} of ${totalQuestions}`;
                    updateProgress();
                    if (currentIndex === Math.ceil(totalQuestions / 2)) {
                        milestoneIndicator.classList.remove('hidden');
                        setTimeout(() => milestoneIndicator.classList.add('hidden'), 1800);
                    }
                    startTimer();
                    nextSlide.querySelector('.option-btn, .fill-answer')?.focus();
                } else {
                    submitQuiz();
                }
            }

            function markAnswerOption(button, outcome) {
                if (!button) return;
                button.classList.remove('is-dimmed');
                button.querySelector('.student-answer-lock-icon')?.classList.add('hidden');
                button.classList.add(outcome);
                button.querySelector('.student-answer-result-icon').classList.remove('hidden');
                button.querySelector(outcome === 'is-correct' ? '.student-option-check' : '.student-option-cross')
                    .classList.remove('hidden');
            }

            async function checkAnswer(slide, selectedAnswer, timedOut) {
                if (slide.dataset.checking === 'true' || slide.dataset.answered === 'true') return;

                const buttons = Array.from(slide.querySelectorAll('.option-btn'));
                const fillInput = slide.querySelector('.fill-answer');
                const fillSubmit = slide.querySelector('.submit-fill-answer');
                const feedback = slide.querySelector('.answer-feedback');
                const feedbackError = slide.querySelector('.answer-feedback-error');
                const checking = slide.querySelector('.answer-checking');
                const retryButton = slide.querySelector('.retry-answer');
                const lockRow = slide.querySelector('.answer-lock-row');

                slide.dataset.checking = 'true';
                buttons.forEach(button => button.disabled = true);
                if (fillInput) fillInput.disabled = true;
                if (fillSubmit) fillSubmit.disabled = true;
                if (retryButton) retryButton.disabled = true;
                checking.classList.remove('hidden');
                slide.classList.add('is-checking');
                slide.setAttribute('aria-busy', 'true');
                responseTimes[slide.dataset.questionId] = Math.max(0, Date.now() - questionStartedAt);
                feedbackError.classList.add('hidden');

                const minimumFeedbackTime = new Promise(resolve => setTimeout(resolve, 420));
                try {
                    const responsePromise = fetch("{{ route('student.quiz.answer', $session->id) }}", {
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
                    });
                    const [response] = await Promise.all([responsePromise, minimumFeedbackTime]);
                    const data = await response.json();
                    if (!response.ok || !data.success) throw new Error(data.message ||
                        'Could not check this answer.');

                    checking.classList.add('hidden');
                    slide.classList.remove('is-checking');
                    slide.removeAttribute('aria-busy');
                    slide.dataset.checking = 'false';
                    slide.dataset.answered = 'true';
                    feedback.classList.remove('hidden', 'is-open', 'is-correct', 'is-wrong');
                    const feedbackStatus = feedback.querySelector('.feedback-status');
                    const feedbackCorrectAnswer = feedback.querySelector('.feedback-correct-answer');
                    const feedbackExplanation = feedback.querySelector('.feedback-explanation');
                    const feedbackPoints = feedback.querySelector('.feedback-points');
                    const feedbackNode = feedback.querySelector('.feedback-node');
                    const correctIcon = feedback.querySelector('.feedback-correct-icon');
                    const wrongIcon = feedback.querySelector('.feedback-wrong-icon');
                    const correctPoints = data.correct_answer_points ?? Number(data.is_correct);

                    correctPointsByQuestion[slide.dataset.questionId] = correctPoints;
                    animateCorrectPoints(Object.values(correctPointsByQuestion).reduce((sum, points) => sum +
                        Number(points), 0));
                    if (data.session_node_bonus !== undefined) renderNodeBonus(data.session_node_bonus);
                    if (dartMode === 'answer_selector') {
                        feedbackNode.querySelector('span').textContent =
                            `NODE bonus: +${data.node_bonus ?? 0}`;
                        feedbackNode.classList.remove('hidden');
                    }
                    feedbackExplanation.querySelector('.feedback-explanation-text').textContent =
                        data.explanation || 'No explanation was provided.';
                    feedbackExplanation.classList.remove('hidden');
                    feedbackPoints.textContent = correctPoints > 0 ?
                        `+${correctPoints} correct-answer point${correctPoints === 1 ? '' : 's'}` :
                        'No correct-answer points this time';
                    feedbackPoints.classList.remove('hidden');
                    feedbackPoints.classList.toggle('student-float-points', Boolean(data.is_correct));

                    if (data.is_correct) {
                        feedback.classList.add('is-correct');
                        feedbackStatus.className = 'feedback-status font-bold text-emerald-100';
                        feedbackStatus.textContent = 'Correct';
                        correctIcon.classList.remove('hidden');
                        consecutiveCorrect++;
                        if (selectedAnswer !== null && buttons.length) {
                            const correctOption = buttons.find(button => button.dataset.option === selectedAnswer);
                            markAnswerOption(correctOption, 'is-correct');
                        }
                        if (consecutiveCorrect >= 2) {
                            comboIndicator.textContent = `${consecutiveCorrect} correct in a row`;
                            comboIndicator.classList.remove('hidden');
                        }
                    } else {
                        feedback.classList.add('is-wrong');
                        feedbackStatus.className = 'feedback-status font-bold text-rose-100';
                        feedbackStatus.textContent = timedOut ?
                            'Time is up. Here’s the correct answer.' : 'Almost. Here’s why.';
                        wrongIcon.classList.remove('hidden');
                        consecutiveCorrect = 0;
                        comboIndicator.classList.add('hidden');
                        feedbackCorrectAnswer.querySelector('.feedback-correct-answer-text')
                            .textContent = data.correct_answer;
                        feedbackCorrectAnswer.classList.remove('hidden');
                        if (buttons.length) {
                            const selectedOption = buttons.find(button => button.dataset.option === selectedAnswer);
                            const correctOption = buttons.find(button => button.dataset.option.trim() === String(data
                                .correct_answer).trim());
                            if (selectedAnswer !== null) markAnswerOption(selectedOption, 'is-wrong');
                            markAnswerOption(correctOption, 'is-correct');
                        }
                    }

                    const continueButton = feedback.querySelector('.continue-question');
                    continueButton.querySelector('.continue-question-label').textContent =
                        currentIndex === totalQuestions - 1 ? 'Finish quiz' : 'Next question';
                    continueButton.classList.remove('hidden');
                    window.requestAnimationFrame(() => feedback.classList.add('is-open'));
                    if (data.is_correct) {
                        feedback.classList.add('is-celebrating');
                        setTimeout(() => feedback.classList.remove('is-celebrating'), 520);
                    }
                    if (data.is_correct && dartMode === 'bonus_throw') {
                        const dartPanel = slide.querySelector('.self-study-dart-panel');
                        slide.classList.add('student-dart-active');
                        dartPanel?.classList.remove('hidden');
                        continueButton.classList.add('hidden');
                        dartPanel?.querySelector('[data-self-study-fallback]')?.focus();
                    } else {
                        continueButton.focus();
                    }
                } catch {
                    await minimumFeedbackTime;
                    checking.classList.add('hidden');
                    slide.classList.remove('is-checking');
                    slide.removeAttribute('aria-busy');
                    slide.dataset.checking = 'false';
                    feedbackError.classList.remove('hidden');
                    if (slide.dataset.locked !== 'true') {
                        buttons.forEach(button => button.disabled = false);
                    }
                    if (fillInput) fillInput.disabled = false;
                    if (fillSubmit) fillSubmit.disabled = false;
                    if (retryButton) {
                        retryButton.disabled = false;
                        retryButton.focus();
                    }
                }
            }

            slides.forEach(slide => {
                const buttons = slide.querySelectorAll('.option-btn');
                const fillInput = slide.querySelector('.fill-answer');
                const fillSubmit = slide.querySelector('.submit-fill-answer');
                const retryButton = slide.querySelector('.retry-answer');
                const continueButton = slide.querySelector('.continue-question');

                buttons.forEach(button => button.addEventListener('click', () => handleOptionClick(slide, button)));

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

            document.addEventListener('keydown', event => {
                const slide = slides[currentIndex];
                if (!slide || event.altKey || event.ctrlKey || event.metaKey) return;
                const activeElement = document.activeElement;
                if (activeElement?.matches('.fill-answer') && event.key === 'Enter') {
                    const fillSubmit = slide.querySelector('.submit-fill-answer');
                    if (activeElement.value.trim() && fillSubmit) {
                        event.preventDefault();
                        fillSubmit.click();
                    }
                    return;
                }
                if (activeElement?.matches('input, textarea, select, [contenteditable="true"]')) return;

                const feedback = slide.querySelector('.answer-feedback');
                const continueButton = feedback.querySelector('.continue-question');
                const isInteractiveTarget = activeElement?.matches('button, a');
                if (event.key === 'Enter') {
                    if (!continueButton.classList.contains('hidden')) {
                        event.preventDefault();
                        continueButton.click();
                    } else if (feedback.classList.contains('hidden') &&
                        slide.dataset.pendingAnswer !== undefined && slide.dataset.locked !== 'true') {
                        event.preventDefault();
                        lockSelectedAnswer(slide);
                    } else if (!isInteractiveTarget) {
                        const fillInput = slide.querySelector('.fill-answer');
                        const fillSubmit = slide.querySelector('.submit-fill-answer');
                        if (fillInput && fillInput.value.trim() && fillSubmit) {
                            event.preventDefault();
                            fillSubmit.click();
                        }
                    }
                    return;
                }

                if (slide.dataset.checking === 'true' || !feedback.classList.contains('hidden')) return;
                const options = Array.from(slide.querySelectorAll('.option-btn'));
                const arrowDirection = ['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 :
                    ['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 0;
                if (arrowDirection && options.length) {
                    event.preventDefault();
                    const focusedIndex = options.indexOf(activeElement);
                    const selectedIndex = options.findIndex(option => option.getAttribute('aria-checked') === 'true');
                    const currentOptionIndex = focusedIndex >= 0 ? focusedIndex : selectedIndex;
                    const nextIndex = currentOptionIndex < 0 ?
                        (arrowDirection > 0 ? 0 : options.length - 1) :
                        (currentOptionIndex + arrowDirection + options.length) % options.length;
                    const nextOption = options[nextIndex];
                    nextOption.focus();
                    selectAnswerOption(slide, nextOption);
                    return;
                }

                const answerNumber = Number.parseInt(event.key, 10);
                const answerLetter = /^[a-d]$/i.test(event.key) ? event.key.toUpperCase() : null;
                const option = options.find((button, index) =>
                    (answerLetter && button.dataset.answerLetter === answerLetter) ||
                    (answerNumber > 0 && index === answerNumber - 1)
                );
                if (option && !option.disabled) {
                    event.preventDefault();
                    option.focus();
                    selectAnswerOption(slide, option);
                }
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
                const flight = animateDartThrow(panel, point);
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

                    showDartScore(point, data.question_node_bonus, false, flight);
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
