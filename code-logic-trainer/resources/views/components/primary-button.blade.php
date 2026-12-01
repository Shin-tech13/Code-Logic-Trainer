<button {{ $attributes->merge(['type' => 'submit', 'class' => 'app-primary-button min-h-11 px-5 py-2.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 focus-visible:ring-offset-2 focus-visible:ring-offset-ink-850 disabled:cursor-not-allowed disabled:opacity-60']) }}>
    {{ $slot }}
</button>
