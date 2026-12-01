<x-app-layout>
    <div
        x-data="{ visible: true }"
        x-show="visible"
        x-transition.opacity.duration.300ms
        x-init="window.setTimeout(() => visible = false, 3000)"
        class="fixed inset-x-4 top-20 z-50 mx-auto flex max-w-sm items-center gap-3 rounded-[var(--radius-control)] border border-accent-300/25 bg-ink-800 px-4 py-3 text-sm text-ink-text sm:left-auto sm:right-6"
        role="status"
        aria-live="polite"
    >
        <x-node-icon class="size-5 text-accent-200" />
        <span class="flex-1 font-medium">+{{ $rewards['node_awarded'] }} NODE earned</span>
        <button type="button" @click="visible = false" class="min-h-8 min-w-8 rounded-[var(--radius-field)] text-ink-muted hover:bg-white/5 hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300" aria-label="Dismiss NODE reward message">
            <svg class="mx-auto size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" /></svg>
        </button>
    </div>
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <main class="relative z-10 mx-auto max-w-3xl space-y-6">
            <section class="app-glass-panel p-6 text-center sm:p-8">
                <p class="text-xs font-semibold tracking-wide text-accent-300">Practice complete</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text">Quiz complete</h1>
                <p class="mt-2 text-sm leading-6 text-ink-subtle">{{ $session->language }}: {{ $session->topic }}</p>
                <p class="my-6 text-4xl font-extrabold tabular-nums text-emerald-200 sm:text-5xl">
                    Correct-answer Points: {{ $session->score }} / {{ $session->questions->count() }}
                </p>
                <p class="inline-flex items-center justify-center gap-2 text-lg font-semibold text-accent-200">
                    <x-node-icon class="size-5" />
                    +{{ $rewards['node_awarded'] }} NODE earned this quiz
                </p>
                <p class="mt-1 text-sm text-ink-subtle">
                    NODE bonus: +{{ $session->node_bonus }}
                    <span aria-hidden="true">·</span>
                    Balance: {{ $rewards['total_node'] }} NODE
                    <span aria-hidden="true">·</span>
                    {{ $rewards['streak'] }}-day streak
                </p>
                @if (count($rewards['badges']) > 0)
                    <div class="mt-4 flex flex-wrap justify-center gap-2" aria-label="New badges unlocked">
                        @foreach ($rewards['badges'] as $badge)
                            <span class="rounded-[var(--radius-field)] border border-amber-300/25 bg-amber-300/[0.08] px-3 py-1 text-xs font-semibold text-amber-100">{{ $badge }} badge unlocked</span>
                        @endforeach
                    </div>
                @endif
                <a href="{{ route('student.dashboard') }}" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-6 py-3 font-semibold">
                    Return to practice
                </a>
            </section>

            @include('student.answer-review', [
                'questions' => $session->questions,
                'answers' => $session->answers ?? [],
                'nodeBreakdown' => $session->node_breakdown ?? [],
            ])
        </main>
    </div>
</x-app-layout>
