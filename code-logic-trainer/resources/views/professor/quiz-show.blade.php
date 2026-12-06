<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">

        <main class="relative z-10 mx-auto max-w-5xl space-y-6">
            <header class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="text-xs font-semibold tracking-wide text-accent-300">Quiz review</p>
                    <h1 class="mt-2 break-words text-3xl font-bold tracking-tight text-ink-text">{{ $quiz->title }}</h1>
                    @if ($quiz->description)
                        <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">{{ $quiz->description }}</p>
                    @endif
                    <p class="mt-2 text-sm text-ink-muted">
                        {{ $quiz->questions->count() }} questions
                        <span aria-hidden="true">·</span>
                        {{ str_replace('_', ' ', ucfirst($quiz->quiz_format ?? 'multiple_choice')) }}
                        <span aria-hidden="true">·</span>
                        {{ $quiz->language ?? 'General / Multi-Language' }}
                        <span aria-hidden="true">·</span>
                        {{ $quiz->timer_enabled ? $quiz->seconds_per_question.' seconds per question' : 'No question timer' }}
                        @if ($quiz->dart_mode)
                            <span aria-hidden="true">·</span>
                            {{ str_replace('_', ' ', ucfirst($quiz->dart_mode)) }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('professor.dashboard') }}" class="app-secondary-button inline-flex min-h-11 items-center px-4 text-sm font-semibold text-ink-soft">
                        Back to dashboard
                    </a>
                    <a href="{{ route('professor.analytics.show', $quiz->id) }}" class="app-secondary-button inline-flex min-h-11 items-center px-4 text-sm font-semibold text-ink-soft">
                        View analytics
                    </a>
                    <a href="{{ route('professor.question-reports.index', ['quiz_id' => $quiz->id]) }}" class="app-secondary-button inline-flex min-h-11 items-center px-4 text-sm font-semibold text-ink-soft">
                        Question reports <span class="ml-1 tabular-nums">({{ $openQuestionReportCount }})</span>
                    </a>
                    <a href="{{ route('professor.sessions.create', $quiz->id) }}" class="auth-primary-button inline-flex min-h-11 items-center px-4 text-sm font-semibold">
                        Start live session
                    </a>
                </div>
            </header>

            @if (session('status'))
                <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm leading-5 text-emerald-100" role="status" aria-live="polite">
                    {{ session('status') }}
                </div>
            @endif

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="quiz-settings-heading">
                <div class="mb-4">
                    <h2 id="quiz-settings-heading" class="text-lg font-semibold tracking-tight text-ink-text">Quiz settings</h2>
                    <p class="mt-1 text-sm leading-6 text-ink-subtle">These settings apply to new sessions and future quiz runs.</p>
                </div>
                <form method="POST" action="{{ route('professor.quizzes.settings.update', $quiz->id) }}"
                    x-data="{ timerEnabled: @js((bool) $quiz->timer_enabled) }"
                    @submit="$refs.secondsPerQuestion.value = window.normalizeQuestionTimer($refs.secondsPerQuestion.value, true)">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="timer_enabled" value="0">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="quiz-description" class="auth-label">Description <span class="font-normal text-ink-subtle">(optional)</span></label>
                            <textarea id="quiz-description" name="description" rows="3" maxlength="1000" class="auth-input mt-2">{{ old('description', $quiz->description) }}</textarea>
                        </div>
                        <div>
                            <label for="quiz-language" class="auth-label">Programming language</label>
                            <x-searchable-select id="quiz-language" name="language" :options="config('languages.options')"
                                :value="old('language', $quiz->language ?? 'General / Multi-Language')"
                                placeholder="Choose a language" search-placeholder="Search languages" class="mt-2" />
                        </div>
                        <div>
                            <label class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-ink-soft">
                                <input type="checkbox" name="timer_enabled" value="1" x-model="timerEnabled" @checked(old('timer_enabled', $quiz->timer_enabled)) class="rounded border-white/20 bg-ink-950 text-accent-500 focus:ring-accent-400">
                                Enable per-question timer
                            </label>
                            <input id="quiz-seconds-per-question" x-ref="secondsPerQuestion" name="seconds_per_question" type="number" min="1" max="100" step="1"
                                value="{{ old('seconds_per_question', $quiz->seconds_per_question) }}" placeholder="30 seconds" class="auth-input mt-2" :disabled="!timerEnabled"
                                @input="$event.target.value = window.normalizeQuestionTimer($event.target.value)"
                                @blur="$event.target.value = window.normalizeQuestionTimer($event.target.value, true)">
                            <p class="mt-2 text-xs leading-5 text-ink-subtle">Defaults to 30 seconds; choose 1–100 seconds or turn the timer off.</p>
                        </div>
                        <div>
                            <label for="quiz-dart-mode" class="auth-label">Interactive dart mode <span class="font-normal text-ink-subtle">(optional)</span></label>
                            <x-searchable-select id="quiz-dart-mode" name="dart_mode"
                                :options="[
                                    ['value' => '', 'label' => 'Off'],
                                    ['value' => 'bonus_throw', 'label' => 'Bonus throw'],
                                    ['value' => 'answer_selector', 'label' => 'Answer selector'],
                                    ['value' => 'multiplier_round', 'label' => 'Multiplier round'],
                                ]"
                                :value="old('dart_mode', $quiz->dart_mode ?? '')"
                                placeholder="Off" search-placeholder="Search dart modes" class="mt-2" />
                        </div>
                    </div>
                    <button type="submit" class="auth-primary-button mt-5 inline-flex min-h-11 items-center justify-center px-5 text-sm font-semibold">Save quiz settings</button>
                    @error('seconds_per_question')
                        <p class="auth-input-error mt-2 text-sm" role="alert">{{ $message }}</p>
                    @enderror
                    @error('description')<p class="auth-input-error mt-2 text-sm" role="alert">{{ $message }}</p>@enderror
                    @error('language')<p class="auth-input-error mt-2 text-sm" role="alert">{{ $message }}</p>@enderror
                    @error('dart_mode')<p class="auth-input-error mt-2 text-sm" role="alert">{{ $message }}</p>@enderror
                </form>
            </section>

            <div class="space-y-4">
                @foreach ($quiz->questions as $index => $question)
                    <article class="app-glass-panel p-5 sm:p-6">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="font-semibold text-ink-text">Question {{ $index + 1 }}</h2>
                            @if ($question->needs_review)
                                <span class="rounded-full border border-amber-300/25 bg-amber-300/10 px-3 py-1 text-xs font-semibold text-amber-100">
                                    Professor review recommended
                                </span>
                            @endif
                        </div>

                        <pre class="mt-4 whitespace-pre-wrap break-words rounded-[var(--radius-control)] border border-white/10 bg-ink-950/70 p-4 font-mono text-sm leading-6 text-ink-soft">{{ $question->question_text }}</pre>

                        @if (($question->question_type ?? 'multiple_choice') === 'multiple_choice')
                            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                                @foreach ($question->options ?? [] as $option)
                                    <div class="rounded-[var(--radius-field)] border px-3 py-2 text-sm leading-5 {{ $option === $question->correct_answer ? 'border-emerald-300/25 bg-emerald-300/[0.06] text-emerald-100' : 'border-white/10 bg-white/[0.02] text-ink-soft' }}">
                                        {{ $option }}
                                        @if ($option === $question->correct_answer)
                                            <span class="ml-1 font-semibold">(Correct)</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="mt-4 rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-300/[0.05] p-4 text-sm leading-6 text-emerald-100">
                                <span class="font-semibold">Accepted answer(s):</span>
                                {{ implode(' · ', $question->accepted_answers ?? [$question->correct_answer]) }}
                            </div>
                        @endif

                        <div class="mt-4 rounded-[var(--radius-control)] border border-white/10 bg-ink-950/20 p-4 text-sm leading-6 text-ink-soft">
                            <span class="font-semibold text-accent-200">Explanation:</span>
                            {{ filled($question->explanation) ? $question->explanation : 'No explanation provided.' }}
                        </div>
                    </article>
                @endforeach
            </div>
        </main>
    </div>
</x-app-layout>
