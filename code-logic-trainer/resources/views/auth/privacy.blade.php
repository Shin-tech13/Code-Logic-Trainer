<x-guest-layout>
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-ink-text">Privacy overview</h1>
        <p class="mt-2 text-sm leading-6 text-ink-subtle">A summary of information handled by Code Logic Trainer.</p>
    </header>

    <div class="mt-6 space-y-5 text-sm leading-6 text-ink-muted">
        <p>This overview describes application behavior. Your school or institution may have additional privacy and records policies.</p>

        <section>
            <h2 class="font-medium text-ink-text">Account and learning records</h2>
            <p class="mt-1">The application stores account and class information, quiz attempts, answers, scores, and coding challenge activity to provide learning features and reporting.</p>
        </section>

        <section class="border-t border-white/10 pt-4">
            <h2 class="font-medium text-ink-text">Live assessments</h2>
            <p class="mt-1">Tab switches and changes in window focus may be recorded and shown to the instructor. These are monitoring signals, not proof of misconduct.</p>
        </section>

        <section class="border-t border-white/10 pt-4">
            <h2 class="font-medium text-ink-text">Uploaded course documents</h2>
            <p class="mt-1">Text extraction runs locally when possible. Depending on the quiz flow, a configured AI provider may receive the PDF or extracted text to generate questions. Review provider data-handling terms before uploading sensitive material.</p>
            <p class="mt-2">Uploaded source documents are kept in private application storage. There is no automatic cleanup job, and deleting a quiz does not delete its source PDF. The application does not configure or guarantee provider-side retention or training behavior.</p>
        </section>

        <p>For questions about how your institution manages these records, contact your instructor or platform administrator.</p>
    </div>

    <a href="{{ route('login') }}" class="auth-link mt-5 inline-flex min-h-11 items-center text-sm">Back to sign in</a>
</x-guest-layout>
