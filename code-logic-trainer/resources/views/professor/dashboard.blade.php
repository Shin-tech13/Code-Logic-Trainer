<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">

        <main class="relative z-10 mx-auto max-w-5xl space-y-7">
            <header>
                <p class="text-xs font-semibold tracking-wide text-accent-300">Professor workspace</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">Quiz dashboard</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">
                    Turn course material into a quiz and manage your existing quizzes from one place.
                </p>
            </header>

            @if (session('status'))
                <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm leading-5 text-emerald-100"
                    role="status" aria-live="polite">
                    {{ session('status') }}
                </div>
            @endif

            <section class="app-glass-panel p-5 sm:p-7 lg:p-8" aria-labelledby="create-quiz-heading"
                x-data="{
                    title: '',
                    description: '',
                    language: 'PHP',
                    count: '',
                    quizFormat: 'multiple_choice',
                    dartMode: '',
                    timerEnabled: true,
                    pdfMode: 'upload',
                    savedPdfId: '',
                    fileName: '',
                    isGenerating: false,
                    isUploading: false,
                    uploadComplete: false,
                    errorMessage: '',
                    statusMessage: '',
                    controller: null,
                    idempotencyKey: @js($generationRequestId),

                    fileInput() {
                        return this.$el.querySelector('#quiz-pdf');
                    },

                    setFileDropState(state, detail = {}) {
                        const input = this.fileInput();
                        input?.dispatchEvent(new CustomEvent('file-drop-state', {
                            bubbles: true,
                            detail: { state, ...detail },
                        }));
                    },

                    selectPdf(event) {
                        const file = event.detail.file;
                        this.fileName = file ? file.name : '';
                        this.errorMessage = '';
                    },

                    clearPdf() {
                        this.fileInput().value = '';
                        this.fileName = '';
                        this.setFileDropState('reset');
                    },

                    async cancelGeneration() {
                        if (!this.isGenerating) return;
                        this.controller?.abort();
                        this.isGenerating = false;
                        this.isUploading = false;
                        this.uploadComplete = false;
                        this.statusMessage = 'Generation stopped. Your PDF remains saved.';
                        this.savedPdfId = '';
                        this.clearPdf();
                        try {
                            const response = await fetch(@js(route('professor.quizzes.generate.cancel')), {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': @js(csrf_token()),
                                },
                                body: JSON.stringify({ idempotency_key: this.idempotencyKey }),
                                keepalive: true,
                            });
                            if (!response.ok) throw new Error('The browser upload stopped, but the server could not confirm cancellation.');
                        } catch (error) {
                            this.errorMessage = error.message || 'The server could not confirm cancellation.';
                        }
                    },
                
                    async generateQuiz() {
                        if (!this.title.trim() || this.isGenerating) return;
                
                        const fileInput = this.fileInput();
                        if (this.pdfMode === 'upload' && !fileInput.files.length) {
                            this.errorMessage = 'Please select a PDF file.';
                            return;
                        }
                        if (this.pdfMode === 'saved' && !this.savedPdfId) {
                            this.errorMessage = 'Choose a saved PDF or switch to Upload new PDF.';
                            return;
                        }
                
                        this.isGenerating = true;
                        this.isUploading = this.pdfMode === 'upload';
                        this.uploadComplete = false;
                        this.errorMessage = '';
                        if (this.pdfMode === 'upload') this.setFileDropState('uploading');
                        else this.statusMessage = 'Generating your quiz...';
                        this.controller = new AbortController();
                
                        try {
                            const formData = new FormData();
                            if (this.pdfMode === 'upload') formData.append('pdf', fileInput.files[0]);
                            else formData.append('saved_pdf_id', this.savedPdfId);
                            formData.append('title', this.title.trim());
                            formData.append('description', this.description.trim());
                            formData.append('language', this.language);
                            formData.append('count', this.count || 0);
                            formData.append('seconds_per_question', window.normalizeQuestionTimer(this.$refs.secondsPerQuestion.value, true));
                            formData.append('timer_enabled', this.timerEnabled ? '1' : '0');
                            formData.append('quiz_format', this.quizFormat);
                            formData.append('dart_mode', this.dartMode);
                            formData.append('idempotency_key', this.idempotencyKey);
                            formData.append('_token', '{{ csrf_token() }}');
                
                            const response = await window.uploadFormDataWithProgress('{{ route('professor.quizzes.generate') }}', formData, {
                                signal: this.controller.signal,
                                csrfToken: @js(csrf_token()),
                                onProgress: (loaded, total) => {
                                    if (this.pdfMode === 'upload') this.setFileDropState('progress', { loaded, total });
                                },
                                onUploadComplete: () => {
                                    if (this.pdfMode === 'upload') {
                                        this.isUploading = false;
                                        this.uploadComplete = true;
                                        this.statusMessage = 'Generating your quiz...';
                                        this.setFileDropState('uploaded');
                                    }
                                },
                            });
                
                            const data = response.data;
                            if (!response.ok || !data.success) {
                                const validationMessage = data.errors ? Object.values(data.errors).flat()[0] : null;
                                throw new Error(validationMessage || data.message || `Request failed (${response.status})`);
                            }
                
                            this.statusMessage = `${data.question_count} questions generated. Opening your quiz for review...`;
                            await new Promise(resolve => setTimeout(resolve, 700));
                            window.location.href = data.redirect_url;
                        } catch (err) {
                            if (err.name === 'AbortError') {
                                this.statusMessage = 'Generation stopped.';
                                this.isGenerating = false;
                                this.isUploading = false;
                                this.uploadComplete = false;
                                return;
                            }
                            this.errorMessage = err.message || 'Quiz generation failed. Retry with a searchable PDF or use a topic quiz.';
                            this.isGenerating = false;
                            this.isUploading = false;
                            this.uploadComplete = false;
                            if (this.pdfMode === 'upload') this.setFileDropState('error', { message: this.errorMessage });
                        } finally {
                            this.controller = null;
                        }
                    }
                }">
                <ol class="mb-6 grid gap-2 text-xs sm:grid-cols-4" aria-label="Quiz creation steps">
                    <li aria-current="step" class="rounded-[var(--radius-control)] border border-accent-300/30 bg-accent-400/[0.08] px-3 py-2 font-semibold text-accent-100">
                        <span class="font-mono">1</span> Upload and set up
                    </li>
                    <li class="rounded-[var(--radius-control)] border border-white/10 bg-white/[0.02] px-3 py-2 text-ink-subtle">
                        <span class="font-mono">2</span> Review questions
                    </li>
                    <li class="rounded-[var(--radius-control)] border border-white/10 bg-white/[0.02] px-3 py-2 text-ink-subtle">
                        <span class="font-mono">3</span> Preview as a student
                    </li>
                    <li class="rounded-[var(--radius-control)] border border-white/10 bg-white/[0.02] px-3 py-2 text-ink-subtle">
                        <span class="font-mono">4</span> Save or launch
                    </li>
                </ol>
                <div class="mb-6 flex items-start gap-4">
                    <span
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-[var(--radius-control)] border border-accent-300/20 bg-accent-400/10 text-accent-200"
                        aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 16V4m0 0L7 9m5-5 5 5M5 14v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4" />
                        </svg>
                    </span>
                    <div>
                        <h2 id="create-quiz-heading" class="text-xl font-bold tracking-tight text-ink-text">Create quiz
                            from PDF</h2>
                        <p class="mt-1 text-sm leading-6 text-ink-subtle">Upload course material to create
                            multiple-choice or fill-in-the-blank questions grounded in the document.</p>
                    </div>
                </div>

                <form
                    @submit.prevent="generateQuiz"
                    @file-drop-change="selectPdf($event)"
                    class="grid gap-5 sm:grid-cols-2"
                    x-show="!isGenerating || isUploading || (pdfMode === 'upload' && uploadComplete)"
                    :aria-busy="isGenerating"
                >
                    <div class="sm:col-span-2">
                        <label for="quiz-title" class="auth-label">Quiz title</label>
                        <input id="quiz-title" type="text" x-model="title" required maxlength="255"
                            class="auth-input mt-2" placeholder="e.g. Data Structures Midterm">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="quiz-description" class="auth-label">Description <span
                                class="font-normal text-ink-subtle">(optional)</span></label>
                        <input id="quiz-description" type="text" x-model="description" maxlength="1000"
                            class="auth-input mt-2" placeholder="Add a short note about this quiz">
                    </div>

                    <div>
                        <label for="quiz-language" class="auth-label">Programming language</label>
                        <x-searchable-select
                            id="quiz-language"
                            name="language"
                            :options="$programmingLanguageOptions"
                            value="PHP"
                            placeholder="Choose a programming language"
                            search-placeholder="Search languages"
                            x-model="language"
                            class="mt-2"
                        />
                    </div>

                    <div>
                        <label for="quiz-count" class="auth-label">Number of questions <span
                                class="font-normal text-ink-subtle">(optional)</span></label>
                        <input id="quiz-count" type="number" x-model="count" min="0" max="40"
                            class="auth-input mt-2" placeholder="Automatic">
                        <p class="mt-2 text-xs leading-5 text-ink-subtle">Leave blank or enter 0 for automatic count.
                            Positive values are capped at 150.</p>
                    </div>

                    <div>
                        <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                            <input type="checkbox" x-model="timerEnabled" class="rounded border-white/20 bg-ink-950 text-accent-500 focus:ring-accent-400">
                            Enable per-question timer
                        </label>
                        <label for="quiz-seconds-per-question" class="auth-label mt-2 block">Seconds per question</label>
                        <input id="quiz-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question"
                            type="number" min="1" max="100" step="1" value="30"
                            placeholder="30 seconds" class="auth-input mt-2" :disabled="!timerEnabled"
                            @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                            @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                        <p class="mt-2 text-xs leading-5 text-ink-subtle">Defaults to 30 seconds; choose 1–100 seconds or turn the timer off.</p>
                    </div>

                    <div>
                        <label for="quiz-format" class="auth-label">Question format</label>
                        <x-searchable-select
                            id="quiz-format"
                            :options="[
                                ['value' => 'multiple_choice', 'label' => 'Multiple choice'],
                                ['value' => 'fill_in_the_blank', 'label' => 'Fill in the blank'],
                            ]"
                            value="multiple_choice"
                            placeholder="Choose a question format"
                            search-placeholder="Search formats"
                            x-model="quizFormat"
                            class="mt-2"
                        />
                        <p class="mt-2 text-xs leading-5 text-ink-subtle"
                            x-text="quizFormat === 'multiple_choice' ? ' ' : 'Students enter a short answer; equivalent answers may be accepted.'">
                        </p>
                    </div>

                    <div>
                        <label for="quiz-dart-mode" class="auth-label">Interactive dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                        <x-searchable-select
                            id="quiz-dart-mode"
                            name="dart_mode"
                            :options="[
                                ['value' => '', 'label' => 'Off'],
                                ['value' => 'bonus_throw', 'label' => 'Bonus throw'],
                                ['value' => 'answer_selector', 'label' => 'Answer selector'],
                                ['value' => 'multiplier_round', 'label' => 'Multiplier round'],
                            ]"
                            value=""
                            placeholder="Off"
                            search-placeholder="Search dart modes"
                            x-model="dartMode"
                            class="mt-2"
                        />
                    </div>

                    <div>
                        <label class="auth-label">PDF source</label>
                        <div class="mt-2 flex gap-2" role="group" aria-label="PDF source mode">
                            <button type="button" @click="pdfMode = 'saved'; savedPdfId = ''; clearPdf()" :aria-pressed="pdfMode === 'saved'" class="app-secondary-button min-h-10 px-3 text-sm">Saved PDF</button>
                            <button type="button" @click="pdfMode = 'upload'; savedPdfId = ''" :aria-pressed="pdfMode === 'upload'" class="app-secondary-button min-h-10 px-3 text-sm">Upload new PDF</button>
                        </div>
                        @if ($savedPdfs->isNotEmpty())
                            <div x-show="pdfMode === 'saved'" x-cloak class="mt-3">
                                <label for="saved-quiz-pdf" class="sr-only">Choose a saved PDF</label>
                                <x-searchable-select
                                    id="saved-quiz-pdf"
                                    name="saved_pdf_id"
                                    :options="$savedPdfs->map(fn ($pdf) => [
                                        'value' => (string) $pdf->id,
                                        'label' => $pdf->original_name,
                                        'sublabel' => trim(($pdf->page_count ? $pdf->page_count.' pages · ' : '').($pdf->file_size ? number_format($pdf->file_size / 1048576, 1).' MB' : '')),
                                    ])->all()"
                                    placeholder="Choose a saved PDF"
                                    search-placeholder="Search saved PDFs"
                                    x-model="savedPdfId"
                                    class="mt-2"
                                />
                            </div>
                        @else
                            <p x-show="pdfMode === 'saved'" x-cloak class="mt-3 text-sm text-ink-subtle">No saved PDFs yet. Upload one to make it available for later quizzes.</p>
                        @endif
                        <div x-show="pdfMode === 'upload'" x-cloak>
                            <x-file-drop
                                id="quiz-pdf"
                                x-ref="pdf"
                                accept="application/pdf"
                                file-types="PDF"
                                :max-size-mb="20"
                                :allowed-mime-types="['application/pdf']"
                                :allowed-extensions="['pdf']"
                                x-bind:required="pdfMode === 'upload'"
                                x-bind:disabled="isGenerating"
                                aria-describedby="pdf-guidance"
                                class="mt-2"
                            />
                        </div>
                        <p id="pdf-guidance" class="mt-2 text-xs leading-5 text-ink-subtle">Guidelines: -PDF only,
                            -Maximum 20 MB. Text extraction is local when possible; if the parser cannot read the PDF,
                            Gemini may receive it for extraction. Extracted text is normally sent to Gemini and may also
                            be sent to Groq if Gemini is temporarily unavailable. Review each provider's current
                            data-handling terms before uploading sensitive material.</p>
                    </div>

                    <div class="sm:col-span-2">
                        <button type="submit"
                            class="auth-primary-button inline-flex min-h-12 w-full items-center justify-center gap-2 px-5 text-sm font-semibold"
                            :disabled="isGenerating">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 3v3m0 12v3m9-9h-3M6 12H3m15.36-6.36-2.12 2.12M7.76 16.24l-2.12 2.12m12.72 0-2.12-2.12M7.76 7.76 5.64 5.64" />
                            </svg>
                            Generate quiz
                        </button>
                    </div>

                    <p x-show="errorMessage" x-text="errorMessage" x-cloak
                        class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm leading-5 text-rose-100 sm:col-span-2"
                        role="alert"></p>
                    <div x-show="errorMessage" x-cloak class="flex flex-wrap gap-3 sm:col-span-2">
                        <button type="button" @click="generateQuiz()" class="app-secondary-button min-h-11 px-4 text-sm font-semibold">Retry</button>
                        <a href="{{ route('professor.dashboard') }}#create-quiz-heading" class="auth-link inline-flex min-h-11 items-center text-sm font-semibold">Switch to manual / topic quiz</a>
                    </div>
                </form>

                <div x-show="isGenerating && (pdfMode === 'saved' || uploadComplete)" x-cloak class="mx-auto max-w-xl space-y-5 py-5 text-center" role="status"
                    aria-live="polite">
                    <p class="text-lg font-semibold text-accent-200" x-text="statusMessage"></p>
                    <button type="button" @click="cancelGeneration()" class="app-secondary-button min-h-11 px-5 text-sm font-semibold">Cancel upload / stop generation</button>
                </div>
            </section>

            <form method="GET" action="{{ route('professor.dashboard') }}" class="app-glass-panel flex flex-col gap-3 p-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="w-full sm:max-w-sm">
                    <label for="quiz-language-filter" class="auth-label">Filter quizzes by language</label>
                    <x-searchable-select id="quiz-language-filter" name="language"
                        :options="array_merge([['value' => '', 'label' => 'All languages']], $programmingLanguageOptions)"
                        :value="$filters['language'] ?? ''" placeholder="All languages"
                        search-placeholder="Search languages" class="mt-2" />
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="auth-primary-button min-h-11 px-4 text-sm font-semibold">Filter quizzes</button>
                    <a href="{{ route('professor.dashboard') }}" class="app-secondary-button inline-flex min-h-11 items-center px-4 text-sm font-semibold">Clear</a>
                </div>
            </form>

            <section class="app-glass-panel overflow-hidden" aria-labelledby="your-quizzes-heading">
                <header
                    class="flex flex-col gap-1 border-b border-white/10 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>
                        <h2 id="your-quizzes-heading" class="text-lg font-semibold tracking-tight text-ink-text">Your
                            quizzes</h2>
                        <p class="mt-1 text-sm text-ink-subtle">Quizzes created from your course materials.</p>
                    </div>
                    <span class="text-sm text-ink-muted">{{ $quizzes->count() }}
                        {{ $quizzes->count() === 1 ? 'quiz' : 'quizzes' }}</span>
                </header>

                @if ($quizzes->isEmpty())
                    <div class="p-4 sm:p-6">
                        <x-empty-state
                            variant="no-results"
                            title="No quizzes yet"
                            message="Upload course material to create your first quiz."
                            action-label="Go to PDF upload"
                            action-url="#create-quiz-heading"
                        />
                    </div>
                @else
                    <ul class="divide-y divide-white/[0.08]">
                        @foreach ($quizzes as $quiz)
                            <li
                                class="flex flex-col gap-4 px-5 py-5 transition-colors hover:bg-white/[0.025] sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                <div class="min-w-0">
                                    <a href="{{ route('professor.quizzes.show', $quiz->id) }}"
                                        class="rounded-sm text-base font-semibold text-accent-200 transition-colors duration-quick hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400">
                                        {{ $quiz->title }}
                                    </a>
                                    <p class="mt-1 text-sm text-ink-subtle">
                                        {{ $quiz->questions_count }}
                                        {{ $quiz->questions_count === 1 ? 'question' : 'questions' }}
                                        <span aria-hidden="true">·</span>
                                        {{ $quiz->language ?? 'General / Multi-Language' }}
                                        <span aria-hidden="true">·</span>
                                        {{ $quiz->timer_enabled ? $quiz->seconds_per_question.'s per question' : 'Timer off' }}
                                        <span aria-hidden="true">·</span>
                                        Created {{ $quiz->created_at->diffForHumans() }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <a href="{{ route('professor.sessions.create', $quiz->id) }}"
                                        class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                                        Start live session
                                    </a>
                                    <a href="{{ route('professor.analytics.show', $quiz->id) }}"
                                        class="app-secondary-button inline-flex min-h-10 items-center justify-center px-4 text-sm font-semibold">
                                        View analytics
                                    </a>
                                    <form method="POST" action="{{ route('professor.quizzes.destroy', $quiz->id) }}"
                                        onsubmit="return confirm('Delete this quiz?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="app-action-button min-h-11 rounded-[var(--radius-control)] border border-rose-300/20 px-4 text-sm text-rose-200 hover:bg-rose-300/10 hover:text-white">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </main>
    </div>
</x-app-layout>
