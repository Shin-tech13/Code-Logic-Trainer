<section class="student-dashboard-pdf"
    aria-labelledby="document-quiz-heading"
    x-data="{
        title: '',
        language: 'PHP',
        count: '',
        quizFormat: 'multiple_choice',
        dartMode: '',
        difficulty: 'intermediate',
        fileName: '',
        isGenerating: false,
        timerEnabled: false,
        progress: 0,
        errorMessage: '',
        statusMessage: '',
        loadingMessages: [
            'Cassie is writing :difficulty-level questions from your PDF...',
            'Cassie is reading your course material...',
            'Cassie is finding the main ideas...',
            'Cassie is building questions from your source...',
            'Cassie is checking each question before you begin...',
        ],
        loadingTips: [
            'Your quiz is based on the content in this PDF.',
            'A short example can make a tricky concept easier to remember.',
            'You can review each answer after you finish.',
        ],
        messageIndex: 0,
        tipIndex: 0,
        _timer: null,
        _copyTimer: null,
        controller: null,
        generationId: @js($documentGenerationId),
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
        selectPdf(event) { this.fileName = event.target.files[0]?.name || ''; this.errorMessage = ''; },
        startProgress() {
            this.progress = 3;
            this.messageIndex = 0;
            this.tipIndex = 0;
            this.updateStatusMessage();
            this._timer = setInterval(() => {
                if (this.progress < 98) this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
            }, 500);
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
        async cancelGeneration() {
            if (!this.isGenerating) return;
            this.controller?.abort();
            this.stopProgress();
            this.isGenerating = false;
            this.progress = 0;
            this.statusMessage = 'Generation stopped.';
            this.$refs.pdf.value = '';
            this.fileName = '';
            try {
                const response = await fetch(@js(route('student.quiz.generate.document.cancel')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ generation_id: this.generationId }),
                    keepalive: true,
                });
                if (!response.ok) throw new Error('The browser upload stopped, but the server could not confirm cancellation.');
            } catch (error) {
                this.errorMessage = error.message || 'The server could not confirm cancellation.';
            }
        },
        async generateFromPdf() {
            if (this.isGenerating) return;
            const file = this.$refs.pdf.files[0];
            if (!file) { this.errorMessage = 'Select a PDF file to continue.'; return; }
            this.isGenerating = true;
            this.errorMessage = '';
            this.startProgress();
            this.controller = new AbortController();
            try {
                const formData = new FormData();
                formData.append('pdf', file);
                formData.append('title', this.title.trim());
                formData.append('language', this.language);
                formData.append('count', this.count || 0);
                formData.append('seconds_per_question', window.normalizeQuestionTimer(this.$refs.secondsPerQuestion.value, true));
                formData.append('timer_enabled', this.timerEnabled ? '1' : '0');
                formData.append('generation_id', this.generationId);
                formData.append('quiz_format', this.quizFormat);
                formData.append('difficulty', this.difficulty);
                formData.append('dart_mode', this.dartMode);
                formData.append('_token', '{{ csrf_token() }}');
                const response = await fetch('{{ route('student.quiz.generate.document') }}', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: formData,
                    signal: this.controller.signal,
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || `Request failed (${response.status})`);
                const redirectUrl = new URL(data.redirect_url, window.location.origin);
                if (redirectUrl.origin !== window.location.origin) throw new Error('Invalid quiz destination.');
                this.stopProgress();
                this.progress = 100;
                this.statusMessage = `${data.question_count} questions generated. Loading your quiz...`;
                window.location.href = redirectUrl.pathname + redirectUrl.search + redirectUrl.hash;
            } catch (error) {
                this.stopProgress();
                if (error.name === 'AbortError') return;
                this.errorMessage = error.message || 'Quiz generation failed. Please try again later.';
                this.isGenerating = false;
                this.progress = 0;
            } finally {
                this.controller = null;
            }
        }
    }"
    x-effect="if (quizFormat === 'fill_in_the_blank' && dartMode === 'answer_selector') dartMode = ''"
    x-on:searchable-select-change="if ($event.detail.name === 'quiz_format') rememberFormat()"
    x-init="initializeDifficulty()">
    <details>
        <summary class="student-dashboard-pdf-summary">
            <span>
                <span id="document-quiz-heading" class="student-dashboard-pdf-title">Build a quiz from a PDF</span>
                <span class="student-dashboard-pdf-description">Optional. Generate questions grounded in your course material.</span>
            </span>
            <span class="student-dashboard-pdf-action" aria-hidden="true">Open PDF options</span>
        </summary>

        <div class="student-dashboard-pdf-body">
            <form @submit.prevent="generateFromPdf" class="space-y-5" x-show="!isGenerating">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="document-title" class="student-dashboard-field-label">Quiz title</label>
                        <input id="document-title" type="text" x-model="title" required maxlength="255" class="auth-input mt-2" placeholder="e.g. Data structures review">
                    </div>
                    <div>
                        <label for="document-language" class="student-dashboard-field-label">Programming language</label>
                        <x-searchable-select
                            id="document-language"
                            name="language"
                            :options="$programmingLanguageOptions"
                            value="PHP"
                            placeholder="Choose a programming language"
                            search-placeholder="Search languages"
                            x-model="language"
                        />
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="document-count" class="student-dashboard-field-label">Question count <span class="font-normal text-ink-subtle">(optional)</span></label>
                        <input id="document-count" type="number" x-model="count" min="0" max="150" class="auth-input mt-2" placeholder="Automatic">
                        <p class="mt-1 text-sm leading-5 text-ink-subtle">Blank or 0: generate up to 150. Fewer questions are returned when the source contains fewer.</p>
                    </div>
                    <div>
                        <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                            <input type="checkbox" x-model="timerEnabled" class="auth-checkbox">
                            Enable per-question timer
                        </label>
                        <div x-show="timerEnabled" x-cloak class="mt-2">
                            <label for="document-seconds-per-question" class="student-dashboard-field-label">Seconds per question</label>
                            <input id="document-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" class="auth-input mt-2"
                                @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                            <p class="mt-1 text-sm text-ink-subtle">Off by default. Choose 1–100 seconds when enabled.</p>
                        </div>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        @include('student.partials.quiz-difficulty-picker', ['model' => 'difficulty', 'idPrefix' => 'document'])
                    </div>
                    <fieldset id="document-format">
                        <legend class="student-dashboard-field-label">Question format</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2" role="radiogroup" aria-label="Question format">
                            <label for="document-format-multiple-choice" class="block cursor-pointer">
                                <input id="document-format-multiple-choice" type="radio" name="quiz_format"
                                    value="multiple_choice" x-model="quizFormat" @change="rememberFormat"
                                    @checked(true) class="peer sr-only">
                                <span class="flex min-h-11 items-center justify-center rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-3 text-center text-sm font-medium text-ink-muted peer-checked:border-accent-300/70 peer-checked:bg-accent-500/12 peer-checked:font-semibold peer-checked:text-accent-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300">
                                    Multiple choice
                                </span>
                            </label>
                            <label for="document-format-fill-blank" class="block cursor-pointer">
                                <input id="document-format-fill-blank" type="radio" name="quiz_format"
                                    value="fill_in_the_blank" x-model="quizFormat" @change="rememberFormat"
                                    class="peer sr-only">
                                <span class="flex min-h-11 items-center justify-center rounded-[var(--radius-control)] border border-white/10 bg-ink-900/60 px-3 text-center text-sm font-medium text-ink-muted peer-checked:border-accent-300/70 peer-checked:bg-accent-500/12 peer-checked:font-semibold peer-checked:text-accent-100 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-300">
                                    Fill in the blank
                                </span>
                            </label>
                        </div>
                        <p class="mt-1 text-sm leading-5 text-ink-subtle" x-text="quizFormat === 'multiple_choice' ? 'Four answer choices.' : 'Type a short answer.'"></p>
                    </fieldset>
                </div>
                <div>
                    <label for="document-dart-mode" class="student-dashboard-field-label">Dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                    <select id="document-dart-mode" name="dart_mode" x-model="dartMode" class="auth-input mt-2 min-h-11">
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
                <div>
                    <label for="document-pdf" class="student-dashboard-field-label">PDF file</label>
                    <input id="document-pdf" type="file" x-ref="pdf" accept="application/pdf" required @change="selectPdf($event)" class="professor-file-input mt-2 block min-h-11 w-full" aria-describedby="student-pdf-guidance">
                    <p id="student-pdf-guidance" class="mt-2 text-sm leading-6 text-ink-subtle">PDF only · maximum 20 MB. Text is extracted locally when possible; if extraction requires a provider, Gemini may receive the PDF. Extracted text is sent to Groq for quiz generation. Review provider data-handling terms before uploading sensitive material.</p>
                    <p x-show="fileName" x-cloak class="mt-2 break-all text-sm text-accent-200" aria-live="polite"><span class="font-semibold">Selected:</span> <span x-text="fileName"></span></p>
                </div>
                <button type="submit" :disabled="isGenerating" class="student-dashboard-pdf-submit min-h-11 px-5">
                    Generate quiz from PDF
                </button>
                <div x-show="errorMessage" x-cloak class="space-y-3">
                    <div class="student-generation-error" role="alert">
                        <x-student-cassie state="oops" />
                        <div class="min-w-0 flex-1">
                            <p class="student-generation-error-title">Cassie hit a snag</p>
                            <p x-text="errorMessage" class="mt-1 text-sm leading-5"></p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button type="button" @click="generateFromPdf()" class="app-secondary-button min-h-11 px-4 text-sm font-semibold">Retry</button>
                        <a href="#topic" class="auth-link inline-flex min-h-11 items-center text-sm font-semibold">Switch to topic quiz</a>
                    </div>
                </div>
            </form>

            <div x-show="isGenerating" x-cloak class="student-generation-state" role="status" aria-live="polite" aria-busy="true">
                <div class="student-generation-main">
                    <x-student-cassie />
                    <div class="min-w-0">
                        <p class="student-generation-eyebrow">Making a quiz from your PDF</p>
                        <p class="student-generation-message" x-text="statusMessage"></p>
                    </div>
                </div>
                <div class="student-generation-progress" role="progressbar" aria-label="Estimated document quiz generation progress"
                    aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)"
                    :aria-valuetext="'Estimated ' + Math.round(progress) + '% while your document quiz is prepared'">
                    <div class="student-generation-progress-fill" :style="'width: ' + Math.round(progress) + '%'"></div>
                </div>
                <div class="student-generation-tip">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M9 18h6m-5 3h4m-2-19a7 7 0 0 0-4 12.7c.8.6 1.2 1.3 1.2 2.3h5.6c0-1 .4-1.7 1.2-2.3A7 7 0 0 0 12 2Z" stroke="currentColor"
                            stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <p><span>While you wait</span><span x-text="loadingTips[tipIndex]"></span></p>
                </div>
                <div class="student-generation-footer">
                    <p>Keep this page open while your document is processed.</p>
                    <button type="button" @click="cancelGeneration()" class="student-generation-cancel min-h-11 px-4">
                        Cancel generation
                    </button>
                </div>
            </div>
        </div>
    </details>
</section>
