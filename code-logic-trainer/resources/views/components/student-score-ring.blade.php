@props(['score' => 0, 'total' => 0, 'animated' => true])

@php
    $boundedTotal = max(0, (int) $total);
    $boundedScore = max(0, min($boundedTotal, (int) $score));
    $percentage = $boundedTotal > 0 ? (int) round(($boundedScore / $boundedTotal) * 100) : 0;
    $tone = $percentage >= 80 ? 'strong' : ($percentage >= 60 ? 'building' : 'starting');
@endphp

<div
    class="student-score-ring student-score-ring--{{ $tone }}"
    role="img"
    aria-label="Quiz score: {{ $percentage }} percent"
    x-data="{
        displayedScore: @js($percentage),
        progress: @js((float) $percentage),
        target: @js($percentage),
        countUp() {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            this.displayedScore = 0;
            this.progress = 0;
            const start = performance.now();
            const update = (now) => {
                const fraction = Math.min(1, (now - start) / 850);
                this.displayedScore = Math.round(this.target * fraction);
                this.progress = this.target * fraction;
                if (fraction < 1) window.requestAnimationFrame(update);
            };
            window.requestAnimationFrame(update);
        }
    }"
    x-init="if (@js($animated)) countUp()"
>
    <svg viewBox="0 0 100 100" aria-hidden="true">
        <circle class="student-score-ring-track" cx="50" cy="50" r="40"></circle>
        <circle
            class="student-score-ring-value"
            cx="50"
            cy="50"
            r="40"
            stroke-dasharray="251.33"
            :stroke-dashoffset="251.33 * (1 - progress / 100)"
        ></circle>
    </svg>
    <div class="student-score-ring-center" aria-hidden="true">
        <span x-text="displayedScore">{{ $percentage }}</span>
        <span class="student-score-ring-percent">%</span>
    </div>
</div>
