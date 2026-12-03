<section id="topic" class="student-dashboard-topic" aria-labelledby="topic-quiz-heading"
    x-data="{
        language: @js($selectedLanguage),
        topic: @js(request('practice_topic', '')),
        dartMode: '',
        difficulty: 'intermediate',
        quizFormat: 'multiple_choice',
        isGenerating: false,
        timerEnabled: false,
        showMoreLanguages: false,
        progress: 0,
        statusMessage: '',
        errorMessage: '',
        loadingMessages: [
            'Cassie is writing :difficulty-level questions...',
            'Cassie is tracing a few code paths...',
            'Cassie is building questions to test your understanding...',
            'Cassie is checking your practice set...',
        ],
        loadingTips: [
            'Try tracing one value at a time through the code.',
            'Ask what changes after each loop iteration.',
            'Work a tiny example by hand before you run the code.',
        ],
        messageIndex: 0,
        tipIndex: 0,
        _timer: null,
        _copyTimer: null,
        initializeDifficulty() {
            try {
                const saved = window.localStorage.getItem('student-quiz-difficulty');
                if (['beginner', 'intermediate', 'advanced', 'expert'].includes(saved)) this.difficulty = saved;
                const savedFormat = window.localStorage.getItem('student-quiz-format');
                if (['multiple_choice', 'fill_in_the_blank'].includes(savedFormat)) this.quizFormat = savedFormat;
            } catch (error) {
                if (typeof DOMException !== 'undefined' && error instanceof DOMException && error.name === 'SecurityError') {
                    console.warn('Quiz preferences are unavailable because local storage is disabled.', error);
                    return;
                }
                throw error;
            }
        },
        rememberDifficulty() {
            try {
                window.localStorage.setItem('student-quiz-difficulty', this.difficulty);
            } catch (error) {
                if (typeof DOMException !== 'undefined' && error instanceof DOMException && error.name === 'SecurityError') {
                    console.warn('Quiz preferences could not be saved because local storage is disabled.', error);
                    return;
                }
                throw error;
            }
        },
        rememberFormat() {
            try {
                window.localStorage.setItem('student-quiz-format', this.quizFormat);
            } catch (error) {
                if (typeof DOMException !== 'undefined' && error instanceof DOMException && error.name === 'SecurityError') {
                    console.warn('Quiz format could not be saved because local storage is disabled.', error);
                    return;
                }
                throw error;
            }
        },
        updateStatusMessage() {
            this.statusMessage = this.loadingMessages[this.messageIndex].replace(':difficulty', this.difficulty);
        },
        startProgress() {
            this.progress = 3;
            this.messageIndex = 0;
            this.tipIndex = 0;
            this.updateStatusMessage();
            this._timer = setInterval(() => {
                if (this.progress < 98) {
                    this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
                }
            }, 400);
            this._copyTimer = setInterval(() => {
                this.messageIndex = (this.messageIndex + 1) % this.loadingMessages.length;
                this.tipIndex = (this.tipIndex + 1) % this.loadingTips.length;
                this.updateStatusMessage();
            }, 3200);
        },
        stopProgress() {
            if (this._timer) { clearInterval(this._timer); this._timer = null; }
            if (this._copyTimer) { clearInterval(this._copyTimer); this._copyTimer = null; }
        },
        async generateQuiz() {
            if (!this.topic.trim()) {
                this.errorMessage = 'Enter a topic to build your quiz.';
                this.$refs.topic.focus();
                return;
            }
            if (this.isGenerating) return;
            const secondsPerQuestion = window.normalizeQuestionTimer(this.$refs.secondsPerQuestion.value, true);
            this.$refs.secondsPerQuestion.value = secondsPerQuestion;
            this.isGenerating = true;
            this.errorMessage = '';
            this.startProgress();
            try {
                const response = await fetch('{{ route('student.quiz.generate') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        language: this.language,
                        topic: this.topic.trim(),
                        difficulty: this.difficulty,
                        quiz_format: this.quizFormat,
                        seconds_per_question: secondsPerQuestion,
                        timer_enabled: this.timerEnabled,
                        dart_mode: this.dartMode,
                    }),
                });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    const validationMessage = data.errors ? Object.values(data.errors).flat()[0] : null;
                    throw new Error(validationMessage || data.message || `Request failed (${response.status})`);
                }
                const redirectUrl = new URL(data.redirect_url, window.location.origin);
                if (redirectUrl.origin !== window.location.origin) throw new Error('Invalid quiz destination.');
                this.stopProgress();
                this.progress = 100;
                this.statusMessage = 'Your quiz is ready. Loading...';
                window.location.href = redirectUrl.pathname + redirectUrl.search + redirectUrl.hash;
            } catch (error) {
                this.stopProgress();
                this.errorMessage = error.message || 'Quiz generation failed. Please try again.';
                this.isGenerating = false;
                this.progress = 0;
            }
        }
    }"
    x-effect="if (quizFormat === 'fill_in_the_blank' && dartMode === 'answer_selector') dartMode = ''"
    x-init="initializeDifficulty()">
    <div class="student-dashboard-topic-heading">
        <div>
            <p class="student-dashboard-kicker">Self-study</p>
            <h2 id="topic-quiz-heading">Start with a topic</h2>
            <p class="student-dashboard-topic-description">Build a 10-question quiz around a programming concept.</p>
        </div>
        @if ($activeSession)
            <a href="{{ route('student.play', $activeSession) }}" class="student-dashboard-resume">
                Resume quiz
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </a>
        @endif
    </div>

    <form @submit.prevent="generateQuiz" class="student-dashboard-quiz-form" x-show="!isGenerating">
        <fieldset>
            <legend class="student-dashboard-field-label">Choose a language</legend>
            <div class="student-dashboard-language-list">
                @foreach (array_slice($programmingLanguageOptions, 0, 4) as $languageOption)
                    <button type="button" @click="language = @js($languageOption['value'])" :aria-pressed="(language === @js($languageOption['value'])).toString()"
                        :class="language === @js($languageOption['value']) ? 'is-selected' : ''"
                        class="student-dashboard-language-chip">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="m6.5 5-4 5 4 5M13.5 5l4 5-4 5M11.5 3l-3 14" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        {{ $languageOption['label'] }}
                    </button>
                @endforeach
                <button type="button" @click="showMoreLanguages = !showMoreLanguages" :aria-expanded="showMoreLanguages.toString()" class="student-dashboard-language-more">
                    <span x-text="showMoreLanguages ? 'Fewer languages' : 'More languages'"></span>
                </button>
            </div>
            <div x-show="showMoreLanguages" x-cloak class="mt-3">
                <label for="topic-language" class="sr-only">More programming languages</label>
                <x-searchable-select
                    id="topic-language"
                    name="language"
                    :options="$programmingLanguageOptions"
                    :value="$selectedLanguage"
                    placeholder="Choose another language"
                    search-placeholder="Search languages"
                    x-model="language"
                />
            </div>
            <p x-show="!['PHP', 'JavaScript', 'TypeScript', 'Python'].includes(language)" x-cloak class="mt-2 text-sm text-ink-muted">
                Selected language: <span class="font-semibold text-ink-soft" x-text="language"></span>
            </p>
        </fieldset>

        <div>
            <label for="topic-input" class="student-dashboard-field-label">Topic</label>
            <input type="text" id="topic-input" x-ref="topic" x-model="topic" @input="errorMessage = ''" :aria-invalid="errorMessage ? 'true' : null" aria-required="true" maxlength="255" placeholder="Arrays, loops, functions" class="auth-input student-dashboard-topic-input">
        </div>

        <div class="student-dashboard-choice-row">
            @include('student.partials.quiz-difficulty-picker', ['model' => 'difficulty', 'idPrefix' => 'topic'])

            <fieldset>
                <legend class="student-dashboard-field-label">Question format</legend>
                <div class="mt-2 grid grid-cols-2 gap-2" role="radiogroup" aria-label="Question format">
                    <label for="topic-format-multiple-choice" class="block cursor-pointer">
                        <input id="topic-format-multiple-choice" type="radio" name="quiz_format"
                            value="multiple_choice" x-model="quizFormat" @change="rememberFormat"
                            @checked(true) class="peer sr-only">
                        <span class="flex min-h-11 items-center justify-center rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-3 text-center text-sm font-medium text-ink-muted peer-checked:border-accent-300/70 peer-checked:bg-accent-500/12 peer-checked:font-semibold peer-checked:text-accent-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300">
                            Multiple choice
                        </span>
                    </label>
                    <label for="topic-format-fill-blank" class="block cursor-pointer">
                        <input id="topic-format-fill-blank" type="radio" name="quiz_format"
                            value="fill_in_the_blank" x-model="quizFormat" @change="rememberFormat"
                            class="peer sr-only">
                        <span class="flex min-h-11 items-center justify-center rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-3 text-center text-sm font-medium text-ink-muted peer-checked:border-accent-300/70 peer-checked:bg-accent-500/12 peer-checked:font-semibold peer-checked:text-accent-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300">
                            Fill in the blank
                        </span>
                    </label>
                </div>
            </fieldset>
        </div>

        @php
            $topicSuggestions = collect($recentTopics ?? [])
                ->merge($suggestedTopics ?? [])
                ->filter(fn ($topicSuggestion) => is_string($topicSuggestion) && trim($topicSuggestion) !== '')
                ->map(fn ($topicSuggestion) => trim($topicSuggestion))
                ->unique()
                ->take(8)
                ->values();
        @endphp
        @if ($topicSuggestions->isNotEmpty())
            <div>
                <p class="student-dashboard-field-label">Topics</p>
                <div class="student-dashboard-topic-chips" aria-label="Choose a recent or suggested topic">
                    @foreach ($topicSuggestions as $topicSuggestion)
                        <button type="button" @click="topic = @js($topicSuggestion)" class="student-dashboard-topic-chip min-h-11">
                            {{ $topicSuggestion }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <details class="student-dashboard-options">
            <summary>
                <span>Options</span>
                <span class="student-dashboard-options-summary">
                    10 questions · <span x-text="difficulty.charAt(0).toUpperCase() + difficulty.slice(1)">Intermediate</span>
                    · <span x-text="quizFormat === 'multiple_choice' ? 'Multiple choice' : 'Fill in the blank'"></span>
                    · <span x-text="timerEnabled ? 'Timer on' : 'Timer off'"></span>
                    · <span x-text="dartMode ? 'Dart mode on' : 'Dart mode off'"></span>
                </span>
            </summary>
            <div class="student-dashboard-options-body">
                <div>
                    <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                        <input type="checkbox" x-model="timerEnabled" class="auth-checkbox">
                        Enable a per-question timer
                    </label>
                    <div x-show="timerEnabled" x-cloak class="mt-2">
                        <label for="topic-seconds-per-question" class="student-dashboard-field-label">Seconds per question</label>
                        <input id="topic-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" class="auth-input mt-2"
                            @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                            @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                        <p class="mt-1 text-sm text-ink-subtle">Choose from 1 to 100 seconds. No timer is used by default.</p>
                    </div>
                </div>
                <div>
                    <label for="topic-dart-mode" class="student-dashboard-field-label">Dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                    <select id="topic-dart-mode" name="dart_mode" x-model="dartMode" class="auth-input mt-2 min-h-11">
                        @foreach ($dartModeOptions as $dartModeOption)
                            <option value="{{ $dartModeOption['value'] }}"
                                :disabled="quizFormat === 'fill_in_the_blank' && @js($dartModeOption['value'] === 'answer_selector')">
                                {{ $dartModeOption['label'] }}
                            </option>
                        @endforeach
                    </select>
                    <p x-show="quizFormat === 'fill_in_the_blank'" x-cloak class="mt-1 text-sm text-amber-100">
                        Answer selector is unavailable for fill-in-the-blank questions.
                    </p>
                    <p x-show="quizFormat === 'multiple_choice'" x-cloak class="mt-1 text-sm text-ink-subtle">
                        NODE is calculated on the server and does not change quiz accuracy.
                    </p>
                </div>
                <p class="text-sm text-ink-subtle">Question count is fixed at 10 for topic quizzes.</p>
            </div>
        </details>

        <button type="submit" :disabled="isGenerating" class="student-dashboard-start-button">
            Start quiz
            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
        <div x-show="errorMessage" x-cloak class="student-generation-error" role="alert">
            <x-student-cassie state="oops" />
            <div class="min-w-0 flex-1">
                <p class="student-generation-error-title">Cassie hit a snag</p>
                <p x-text="errorMessage" class="mt-1 text-sm leading-5"></p>
                <button type="button" @click="generateQuiz()" class="student-generation-retry mt-3 min-h-11 px-4">
                    Try again
                </button>
            </div>
        </div>
    </form>

    <div x-show="isGenerating" x-cloak class="student-generation-state mt-6" role="status" aria-live="polite" aria-busy="true">
        <div class="student-generation-main">
            <x-student-cassie />
            <div class="min-w-0">
                <p class="student-generation-eyebrow">Building your quiz</p>
                <p class="student-generation-message" x-text="statusMessage"></p>
            </div>
        </div>
        <div class="student-generation-progress" role="progressbar" aria-label="Estimated quiz generation progress"
            aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)"
            :aria-valuetext="'Estimated ' + Math.round(progress) + '% while your quiz is prepared'">
            <div class="student-generation-progress-fill" :style="'width: ' + Math.round(progress) + '%'"></div>
        </div>
        <div class="student-generation-tip">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M9 18h6m-5 3h4m-2-19a7 7 0 0 0-4 12.7c.8.6 1.2 1.3 1.2 2.3h5.6c0-1 .4-1.7 1.2-2.3A7 7 0 0 0 12 2Z" stroke="currentColor"
                    stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <p><span>Practice tip</span><span x-text="loadingTips[tipIndex]"></span></p>
        </div>
    </div>
</section>
