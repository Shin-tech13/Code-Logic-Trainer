<x-app-layout>
    <div class="student-live-join-page auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-10 sm:px-6 lg:px-8">

        <main class="relative z-10 mx-auto max-w-md">
            <section class="student-live-join-card app-glass-panel p-6 sm:p-8">
                <p class="student-live-kicker">Classroom assessment</p>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink-text">Join a live quiz</h1>
                <p class="mt-2 text-sm leading-6 text-ink-subtle">Enter the quiz code provided by your professor.</p>

                <form method="POST" action="{{ route('student.live.join.store') }}" class="mt-6 space-y-4">
                    @csrf

                    @if ($errors->any())
                        <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm leading-5 text-rose-100" role="alert">
                            {{ $errors->first('quiz_code') }}
                        </div>
                    @endif

                    <div>
                        <label for="quiz_code" class="auth-label">Quiz code</label>
                        <input type="text" id="quiz_code" name="quiz_code" value="{{ old('quiz_code', request()->query('quiz_code')) }}" required maxlength="20" autocomplete="off"
                            class="student-live-code-input auth-input mt-2 text-center font-mono text-2xl tracking-widest uppercase"
                            placeholder="QZ-1234" aria-describedby="quiz-code-help">
                        <p id="quiz-code-help" class="mt-2 text-xs leading-5 text-ink-subtle">Enter the code exactly as shown by your professor.</p>
                    </div>

                    <button type="submit" class="student-live-primary-button auth-primary-button inline-flex min-h-12 w-full items-center justify-center px-5 font-semibold">
                        Join quiz
                    </button>
                </form>
            </section>
        </main>
    </div>
</x-app-layout>
