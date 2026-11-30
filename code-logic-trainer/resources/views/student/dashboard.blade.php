<x-app-layout>
    @php
        $programmingLanguageOptions = $programmingLanguageOptions ?? config('languages.options');
        $questionFormatOptions = [
            ['value' => 'multiple_choice', 'label' => 'Multiple choice'],
            ['value' => 'fill_in_the_blank', 'label' => 'Fill in the blank'],
        ];
        $dartModeOptions = [
            ['value' => '', 'label' => 'Off'],
            ['value' => 'bonus_throw', 'label' => 'Bonus throw after correct answers'],
            ['value' => 'answer_selector', 'label' => 'Answer selector (multiple choice)'],
            ['value' => 'multiplier_round', 'label' => 'Multiplier round at the end'],
        ];
    @endphp
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div class="ambient-orb ambient-orb--violet" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--indigo" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--plum" aria-hidden="true"></div>

        <main class="relative z-10 mx-auto max-w-5xl space-y-6">
            <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold tracking-wide text-accent-300">Student workspace</p>
                    <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">Practice your coding logic</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">Generate a topic quiz or create one from your own course PDF.</p>
                </div>
                <a href="{{ route('student.challenges.index') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                    Explore coding challenges
                </a>
            </header>

            <section class="app-glass-panel flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6" aria-labelledby="progress-summary-heading">
                <div>
                    <h2 id="progress-summary-heading" class="text-lg font-semibold text-ink-text">Your progress</h2>
                    <p class="mt-1 text-sm text-ink-subtle">
                        {{ $progressWidget['attempt_count'] }} completed {{ \Illuminate\Support\Str::plural('assessment', $progressWidget['attempt_count']) }}
                        @if ($progressWidget['weakest_topic'])
                            <span aria-hidden="true">·</span>
                            Focus area: {{ $progressWidget['weakest_topic']['topic'] }}
                        @endif
                    </p>
                    <p class="mt-2 text-xs text-ink-muted">
                        <span class="inline-flex items-center gap-1.5 font-semibold text-accent-200">
                            <x-node-icon class="size-4" />
                            {{ auth()->user()->node_balance ?? 0 }} NODE
                        </span>
                        <span aria-hidden="true">·</span>
                        {{ auth()->user()->quiz_streak ?? 0 }}-day streak
                        @if (!empty(auth()->user()->badges))
                            <span aria-hidden="true">·</span>
                            {{ count(auth()->user()->badges) }} {{ \Illuminate\Support\Str::plural('badge', count(auth()->user()->badges)) }} unlocked
                        @endif
                    </p>
                    @if (!empty(auth()->user()->badges))
                        <div class="mt-2 flex flex-wrap gap-2" aria-label="Unlocked badges">
                            @foreach (array_slice(auth()->user()->badges, 0, 3) as $badge)
                                <span class="rounded-[var(--radius-field)] border border-amber-300/20 bg-amber-300/[0.05] px-2.5 py-1 text-xs text-amber-100">{{ $badge }}</span>
                            @endforeach
                            @if (count(auth()->user()->badges) > 3)
                                <span class="self-center text-xs text-ink-faint">+{{ count(auth()->user()->badges) - 3 }} more</span>
                            @endif
                        </div>
                    @endif
                </div>
                <a href="{{ route('student.progress') }}" class="app-secondary-button inline-flex min-h-11 shrink-0 items-center justify-center px-4 text-sm font-semibold">View my progress</a>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="app-glass-panel p-5 sm:p-7" aria-labelledby="topic-quiz-heading"
                    x-data="{
                        language: @js(request('practice_language', 'PHP')),
                        topic: @js(request('practice_topic', '')),
                        dartMode: '',
                        isGenerating: false,
                        timerEnabled: false,
                        progress: 0,
                        statusMessage: '',
                        errorMessage: '',
                        _timer: null,
                        startProgress() {
                            this.progress = 3;
                            this.statusMessage = 'Preparing your practice quiz...';
                            this._timer = setInterval(() => {
                                if (this.progress < 98) {
                                    this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
                                }
                                if (this.progress >= 75) this.statusMessage = 'Finalizing your questions...';
                                else if (this.progress >= 25) this.statusMessage = 'Building code-tracing challenges...';
                            }, 400);
                        },
                        stopProgress() {
                            if (this._timer) { clearInterval(this._timer); this._timer = null; }
                        },
                        async generateQuiz() {
                            if (!this.topic.trim() || this.isGenerating) return;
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
                    }">
                    <h2 id="topic-quiz-heading" class="text-xl font-bold tracking-tight text-ink-text">Practice a topic</h2>
                    <p class="mt-1 text-sm leading-6 text-ink-subtle">Build a multiple-choice quiz from a programming concept.</p>

                    <form @submit.prevent="generateQuiz" class="mt-6 space-y-4" x-show="!isGenerating">
                        <div>
                            <label for="topic-language" class="auth-label">Programming language</label>
                            <x-searchable-select
                                id="topic-language"
                                name="language"
                                :options="$programmingLanguageOptions"
                                :value="request('practice_language', 'PHP')"
                                placeholder="Choose a programming language"
                                search-placeholder="Search languages"
                                x-model="language"
                                class="mt-2"
                            />
                        </div>
                        <div>
                            <label for="topic" class="auth-label">Topic</label>
                            <input type="text" id="topic" x-model="topic" placeholder="e.g. Arrays, loops" required maxlength="255" class="auth-input mt-2">
                        </div>
                        <div>
                            <label for="topic-dart-mode" class="auth-label">Interactive dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                            <x-searchable-select
                                id="topic-dart-mode"
                                name="dart_mode"
                                :options="$dartModeOptions"
                                value=""
                                placeholder="Off"
                                search-placeholder="Search dart modes"
                                x-model="dartMode"
                                class="mt-2"
                            />
                            <p class="mt-1 text-xs leading-5 text-ink-subtle">NODE is calculated on the server and never changes your quiz accuracy.</p>
                        </div>
                        <div>
                            <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                                <input type="checkbox" x-model="timerEnabled" class="rounded border-white/20 bg-ink-950 text-accent-500 focus:ring-accent-400">
                                Enable per-question timer
                            </label>
                            <input id="topic-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" placeholder="30 seconds" class="auth-input mt-2" :disabled="!timerEnabled"
                                @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                            <p class="mt-1 text-xs leading-5 text-ink-subtle">Timer is off by default. When enabled, choose 1–100 seconds per question.</p>
                        </div>
                        <button type="submit" :disabled="!topic.trim() || isGenerating" class="auth-primary-button inline-flex min-h-12 w-full items-center justify-center px-5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-60">
                            Generate topic quiz
                        </button>
                        <p x-show="errorMessage" x-text="errorMessage" x-cloak class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm leading-5 text-rose-100" role="alert"></p>
                    </form>

                    <div x-show="isGenerating" x-cloak class="mt-6 space-y-4" role="status" aria-live="polite">
                        <p class="font-semibold text-accent-200" x-text="statusMessage"></p>
                        <div class="h-3 overflow-hidden rounded-full bg-white/10" role="progressbar" aria-label="Quiz generation progress" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)">
                            <div class="h-full rounded-full bg-gradient-to-r from-accent-600 to-accent-400 transition-[width] duration-700" :style="'width: ' + Math.round(progress) + '%'"></div>
                        </div>
                    </div>
                </section>

                <section class="app-glass-panel p-5 sm:p-7" aria-labelledby="document-quiz-heading"
                    x-data="{
                        title: '',
                        language: 'PHP',
                        count: '',
                        quizFormat: 'multiple_choice',
                        dartMode: '',
                        fileName: '',
                        isGenerating: false,
                        timerEnabled: false,
                        progress: 0,
                        errorMessage: '',
                        statusMessage: '',
                        _timer: null,
                        controller: null,
                        generationId: @js($documentGenerationId),
                        selectPdf(event) { this.fileName = event.target.files[0]?.name || ''; this.errorMessage = ''; },
                        startProgress() {
                            this.progress = 3;
                            this.statusMessage = 'Uploading PDF and extracting text...';
                            this._timer = setInterval(() => {
                                if (this.progress < 98) this.progress = Math.min(98, this.progress + Math.max(0.2, (98 - this.progress) * 0.05));
                                this.statusMessage = this.progress >= 65 ? 'Generating and checking questions...' : 'Analyzing your course material...';
                            }, 500);
                        },
                        stopProgress() { if (this._timer) { clearInterval(this._timer); this._timer = null; } },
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
                    }">
                    <h2 id="document-quiz-heading" class="text-xl font-bold tracking-tight text-ink-text">Generate from a PDF</h2>
                    <p class="mt-1 text-sm leading-6 text-ink-subtle">Use your course material to create a source-grounded quiz.</p>

                    <form @submit.prevent="generateFromPdf" class="mt-6 space-y-4" x-show="!isGenerating">
                        <div>
                            <label for="document-title" class="auth-label">Quiz title</label>
                            <input id="document-title" type="text" x-model="title" required maxlength="255" class="auth-input mt-2" placeholder="e.g. Data structures review">
                        </div>
                        <div>
                            <label for="document-language" class="auth-label">Programming language</label>
                            <x-searchable-select
                                id="document-language"
                                name="language"
                                :options="$programmingLanguageOptions"
                                value="PHP"
                                placeholder="Choose a programming language"
                                search-placeholder="Search languages"
                                x-model="language"
                                class="mt-2"
                            />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="document-count" class="auth-label">Question count <span class="font-normal text-ink-subtle">(optional)</span></label>
                                <input id="document-count" type="number" x-model="count" min="0" max="150" class="auth-input mt-2" placeholder="Automatic">
                                <p class="mt-1 text-xs leading-5 text-ink-subtle">Blank or 0: generate up to 150. Fewer questions are returned when the source contains fewer.</p>
                            </div>
                            <div>
                                <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                                    <input type="checkbox" x-model="timerEnabled" class="rounded border-white/20 bg-ink-950 text-accent-500 focus:ring-accent-400">
                                    Enable per-question timer
                                </label>
                                <input id="document-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1" value="30" placeholder="30 seconds" class="auth-input mt-2" :disabled="!timerEnabled"
                                    @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                    @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                                <p class="mt-1 text-xs leading-5 text-ink-subtle">Timer is off by default. When enabled, choose 1–100 seconds per question.</p>
                            </div>
                            <div>
                                <label for="document-format" class="auth-label">Question format</label>
                                <x-searchable-select
                                    id="document-format"
                                    name="quiz_format"
                                    :options="$questionFormatOptions"
                                    value="multiple_choice"
                                    placeholder="Choose a question format"
                                    search-placeholder="Search formats"
                                    x-model="quizFormat"
                                    class="mt-2"
                                />
                                <p class="mt-1 text-xs leading-5 text-ink-subtle" x-text="quizFormat === 'multiple_choice' ? 'Four answer choices.' : 'Type a short answer.'"></p>
                            </div>
                            <div>
                                <label for="document-dart-mode" class="auth-label">Interactive dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                                <x-searchable-select
                                    id="document-dart-mode"
                                    name="dart_mode"
                                    :options="$dartModeOptions"
                                    value=""
                                    placeholder="Off"
                                    search-placeholder="Search dart modes"
                                    x-model="dartMode"
                                    class="mt-2"
                                />
                                <p class="mt-1 text-xs leading-5 text-ink-subtle">Answer selector mode requires multiple-choice questions.</p>
                            </div>
                        </div>
                        <div>
                            <label for="document-pdf" class="auth-label">PDF file</label>
                            <input id="document-pdf" type="file" x-ref="pdf" accept="application/pdf" required @change="selectPdf($event)" class="professor-file-input mt-2 block w-full" aria-describedby="student-pdf-guidance">
                            <p id="student-pdf-guidance" class="mt-1 text-xs leading-5 text-ink-subtle">PDF only · maximum 20 MB. Text is extracted locally when possible; if extraction requires a provider, Gemini may receive the PDF. Extracted text is sent to Groq for quiz generation. Review provider data-handling terms before uploading sensitive material.</p>
                            <p x-show="fileName" x-cloak class="mt-2 break-all text-xs text-accent-200" aria-live="polite"><span class="font-semibold">Selected:</span> <span x-text="fileName"></span></p>
                        </div>
                        <button type="submit" :disabled="isGenerating" class="auth-primary-button inline-flex min-h-12 w-full items-center justify-center px-5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-60">
                            Generate quiz from PDF
                        </button>
                        <div x-show="errorMessage" x-cloak class="space-y-3">
                            <p x-text="errorMessage" class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm leading-5 text-rose-100" role="alert"></p>
                            <div class="flex flex-wrap gap-3">
                                <button type="button" @click="generateFromPdf()" class="app-secondary-button min-h-11 px-4 text-sm font-semibold">Retry</button>
                                <a href="#topic-quiz-heading" class="auth-link inline-flex min-h-11 items-center text-sm font-semibold">Switch to topic quiz</a>
                            </div>
                        </div>
                    </form>

                    <div x-show="isGenerating" x-cloak class="mt-6 space-y-4" role="status" aria-live="polite">
                        <p class="font-semibold text-accent-200" x-text="statusMessage"></p>
                        <div class="h-3 overflow-hidden rounded-full bg-white/10" role="progressbar" aria-label="Document quiz generation progress" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round(progress)">
                            <div class="h-full rounded-full bg-gradient-to-r from-accent-600 to-accent-400 transition-[width] duration-700" :style="'width: ' + Math.round(progress) + '%'"></div>
                        </div>
                        <p class="text-xs leading-5 text-ink-subtle">Keep this page open while the document is processed.</p>
                        <button type="button" @click="cancelGeneration()" class="app-secondary-button min-h-11 px-5 text-sm font-semibold">Cancel upload / stop generation</button>
                    </div>
                </section>
            </div>
        </main>
    </div>
</x-app-layout>
