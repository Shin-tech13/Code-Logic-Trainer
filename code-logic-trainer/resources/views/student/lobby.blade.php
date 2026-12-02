<x-app-layout>
    <div class="student-live-lobby-page auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10"
        x-data="{
            status: @js($session->status),
            participants: [],
            countdown: null,
            countdownTimer: null,
            pollError: '',
            quizCode: @js($session->quiz_code),
            quizTitle: @js($session->quiz->title),
            _timer: null,
            _beginCountdown() {
                if (this.countdown !== null) return;
                window.clearInterval(this._timer);
                this.countdown = 3;
                this.countdownTimer = window.setInterval(() => {
                    if (this.countdown <= 1) {
                        window.clearInterval(this.countdownTimer);
                        window.location.href = '{{ route('student.live.take', $session->id) }}';
                        return;
                    }
                    this.countdown--;
                }, 1000);
            },
            _poll() {
                fetch('{{ route('student.live.status', $session->id) }}', {
                    headers: { 'Accept': 'application/json' }
                })
                .then(response => {
                    if (!response.ok) throw new Error('The waiting room status could not be refreshed.');
                    return response.json();
                })
                .then(data => {
                    this.status = data.status;
                    this.participants = data.participants;
                    this.quizCode = data.quiz_code;
                    this.quizTitle = data.quiz_title;
                    this.pollError = '';
                    if (data.status === 'in_progress') this._beginCountdown();
                })
                .catch(error => {
                    console.error('Could not refresh the live quiz waiting room:', error);
                    this.pollError = 'The waiting room could not refresh. We’ll try again shortly.';
                });
            },
            init() {
                this._poll();
                this._timer = setInterval(() => this._poll(), 3000);
            },
            destroy() {
                window.clearInterval(this._timer);
                window.clearInterval(this.countdownTimer);
            }
        }">

        <main class="relative z-10 mx-auto max-w-3xl space-y-6">
            <section class="student-live-lobby-hero app-glass-panel p-6 text-center sm:p-8">
                <p class="student-live-kicker">Waiting room</p>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink-text" x-text="quizTitle"></h1>
                <p class="mt-3 text-sm text-ink-subtle">Quiz code:
                    <span class="student-live-lobby-code font-mono font-bold tracking-widest" x-text="quizCode"></span>
                </p>

                <template x-if="status === 'waiting'">
                    <p class="mt-5 inline-flex items-center rounded-full border border-amber-300/25 bg-amber-300/10 px-3 py-1 text-sm font-semibold text-amber-100" role="status">
                        <span class="student-live-status-dot" aria-hidden="true"></span>
                        Waiting for the professor to start
                    </p>
                </template>
                <template x-if="status === 'in_progress'">
                    <p class="student-live-countdown" role="status" aria-live="polite">
                        <span>Quiz starts in</span>
                        <span class="student-live-countdown-number" x-text="countdown ?? 3"></span>
                    </p>
                </template>
                <p x-show="pollError" x-text="pollError" class="student-live-poll-error mt-4 text-sm" role="alert"></p>
            </section>

            <section class="student-live-participants app-glass-panel p-5 sm:p-6">
                <h2 class="text-lg font-bold tracking-tight text-ink-text">
                    Participants (<span x-text="participants.length"></span>)
                </h2>
                <ul class="mt-3 divide-y divide-white/[0.08]">
                    <template x-for="(p, i) in participants" :key="i">
                        <li class="student-live-participant flex items-center justify-between gap-3 py-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="student-live-avatar" aria-hidden="true"
                                    x-text="(p.name || '?').trim().charAt(0).toUpperCase() || '?'"></span>
                                <p class="truncate font-medium text-ink-soft" x-text="p.name"></p>
                            </div>
                            <span class="rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-xs font-semibold text-ink-muted" x-text="p.status"></span>
                        </li>
                    </template>
                </ul>
                <p x-show="participants.length === 0" class="mt-3 text-sm leading-6 text-ink-subtle">You are in the session. Other participants will appear here.</p>
            </section>
        </main>
    </div>
</x-app-layout>
