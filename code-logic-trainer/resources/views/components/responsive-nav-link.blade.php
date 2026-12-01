@props(['active'])

@php
$classes = ($active ?? false)
            ? 'flex min-h-11 w-full items-center border-l-2 border-accent-300 bg-white/[0.04] py-2 ps-3 pe-4 text-start text-base font-medium text-ink-text focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 transition-colors duration-quick'
            : 'flex min-h-11 w-full items-center border-l-2 border-transparent py-2 ps-3 pe-4 text-start text-base font-medium text-ink-muted hover:border-white/20 hover:bg-white/5 hover:text-ink-text focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-300 transition-colors duration-quick';
@endphp

<a @if ($active ?? false) aria-current="page" @endif {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
