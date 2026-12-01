@props(['expanded' => false])

<details class="group" @if ($expanded) open @endif>
    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 rounded-[var(--radius-field)] border border-white/10 bg-white/[0.03] px-3 py-2 text-sm font-semibold leading-5 text-accent-200 transition-colors duration-quick hover:bg-white/[0.06] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400">
        <span>{{ $expanded ? __('User Agreement & Academic Integrity Policy') : __('Read the User Agreement & Academic Integrity Policy') }}</span>
        <svg class="h-4 w-4 shrink-0 transition-transform duration-quick group-open:rotate-180" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 0 1 1.06 0L10 11.19l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
        </svg>
    </summary>

    <div class="mt-3 space-y-3 rounded-[var(--radius-control)] border border-white/10 bg-ink-950/45 p-4 text-sm leading-6 text-ink-muted">
        <h2 class="font-semibold text-ink-text">{{ __('User Agreement & Academic Integrity Policy') }}</h2>
        <p>{{ __('Use Code Logic Trainer for your own learning and submit work that reflects your own effort. Do not copy answers, impersonate another person, share account credentials, or seek or provide unauthorized assistance.') }}</p>
        <p>{{ __('During a live exam, follow your professor’s instructions and use only permitted materials. Keep the exam tab and browser window in focus. Tab switches, minimizing the browser, or losing window focus may be recorded and reported to your professor for review. Do not attempt to bypass exam monitoring or controls.') }}</p>
        <p>{{ __('Use the platform only for authorized learning activities. Treat other users respectfully, protect your account, and do not disrupt the service, interfere with its security, or misuse its features. Academic concerns may be reviewed under your course and institution’s rules.') }}</p>
    </div>
</details>
