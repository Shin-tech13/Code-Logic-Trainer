<x-app-layout>
    <div class="student-challenges-page mx-auto min-h-[calc(100vh-4rem)] max-w-5xl space-y-6 px-4 py-8 sm:px-6 sm:py-10">
        <header>
            <p class="student-challenges-kicker">Practice by building</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">Coding challenges</h1>
            <p class="mt-2 text-sm leading-6 text-ink-subtle sm:text-base">Write PHP solutions, run private test cases, and earn badges.</p>
        </header>

        <div class="grid gap-5 sm:grid-cols-2">
            @forelse ($challenges as $challenge)
                @php
                    $difficultyTone = match (strtolower($challenge->difficulty)) {
                        'beginner' => 'student-challenge-difficulty--beginner',
                        'intermediate' => 'student-challenge-difficulty--intermediate',
                        'advanced' => 'student-challenge-difficulty--advanced',
                        default => 'student-challenge-difficulty--default',
                    };
                @endphp
                <a href="{{ route('student.challenges.show', $challenge) }}"
                    class="app-glass-panel student-challenge-card block p-5 transition-[border-color,background-color,box-shadow,transform] duration-base hover:-translate-y-0.5 hover:border-accent-300/30 hover:bg-ink-750/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-300 sm:p-6">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-xl font-bold tracking-tight text-ink-text">{{ $challenge->title }}</h2>
                        <span class="student-challenge-difficulty {{ $difficultyTone }}">
                            {{ ucfirst($challenge->difficulty) }}
                        </span>
                    </div>
                    <p class="mt-3 text-sm leading-6 text-ink-subtle">{{ $challenge->description }}</p>
                    <p class="student-challenge-badge mt-5 text-sm font-semibold {{ $challenge->completed_by_user ? 'text-emerald-200' : 'text-accent-200' }}">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M10 2.5 12 4l2.5-.2.5 2.5 2 1.7-1.2 2.3.4 2.5-2.4.8-1.3 2.1-2.5-.7-2.5.7-1.3-2.1-2.4-.8.4-2.5L2.5 8l2-1.7L5 3.8 7.5 4 10 2.5Z"
                                stroke="currentColor" stroke-width="1.3" stroke-linejoin="round" />
                            <path d="m7 9.8 2 2 4-4" stroke="currentColor" stroke-width="1.3"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        {{ $challenge->completed_by_user ? 'Badge unlocked: '.$challenge->badge_name : 'Badge: '.$challenge->badge_name }}
                    </p>
                </a>
            @empty
                <div class="app-glass-panel student-challenges-empty p-6 sm:p-8">
                    <svg viewBox="0 0 48 48" fill="none" aria-hidden="true">
                        <path d="M17 15 8 24l9 9M31 15l9 9-9 9M27 10l-6 28" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <div>
                        <h2 class="font-bold text-ink-text">No active challenges right now</h2>
                        <p class="mt-1 text-sm leading-6 text-ink-subtle">You can keep building your skills with a topic quiz.</p>
                        <a href="{{ route('student.dashboard') }}#topic" class="auth-primary-button mt-4 inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">
                            Start a topic quiz
                        </a>
                    </div>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
