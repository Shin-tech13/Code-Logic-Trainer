<x-app-layout>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div class="ambient-orb ambient-orb--violet" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--indigo" aria-hidden="true"></div>
        <div class="ambient-orb ambient-orb--plum" aria-hidden="true"></div>
        <main class="relative z-10 mx-auto max-w-3xl space-y-6">
            <section class="app-glass-panel p-6 text-center sm:p-8">
                <p class="text-xs font-semibold tracking-wide text-accent-300">Live assessment complete</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text">Quiz complete</h1>
                <p class="mt-2 text-sm leading-6 text-ink-subtle">{{ $session->quiz->title }}</p>
                <p class="my-6 text-4xl font-extrabold tabular-nums text-emerald-200 sm:text-5xl">
                    Correct-answer Points: {{ $participant->score }} / {{ $session->quiz->questions->count() }}
                </p>
                <p class="mt-3 inline-flex items-center justify-center gap-2 text-lg font-semibold text-accent-200">
                    <x-node-icon class="size-5" />
                    +{{ $participant->node_earned }} NODE earned this quiz
                </p>
                <p class="mt-1 text-sm text-ink-subtle">
                    NODE bonus: +{{ $participant->node_bonus }}
                    <span aria-hidden="true">·</span>
                    Balance: {{ auth()->user()->node_balance }} NODE
                    <span aria-hidden="true">·</span>
                    {{ auth()->user()->quiz_streak }}-day streak
                </p>
                @if (!empty(auth()->user()->badges))
                    <p class="mt-2 text-xs text-amber-100">Badges: {{ implode(' · ', auth()->user()->badges) }}</p>
                @endif
                <div class="flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('student.dashboard') }}" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-6 py-2 font-semibold text-ink-soft">
                        Practice
                    </a>
                    <a href="{{ route('student.live.join') }}" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-6 py-2 font-semibold">
                        Join another quiz
                    </a>
                </div>
            </section>

            @include('student.answer-review', [
                'questions' => $session->quiz->questions,
                'answers' => $participant->answers ?? [],
                'nodeBreakdown' => $participant->node_breakdown ?? [],
            ])
        </main>
    </div>
</x-app-layout>
