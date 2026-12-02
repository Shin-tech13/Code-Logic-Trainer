@props(['state' => 'thinking'])

<span {{ $attributes->class(['student-cassie', 'student-cassie--'.$state])->merge([
    'role' => 'img',
    'aria-label' => $state === 'oops' ? 'Cassie hit a snag' : 'Cassie is thinking',
]) }}>
    <svg viewBox="0 0 96 96" fill="none" aria-hidden="true">
        <path d="M48 15V9" stroke="#c4b5fd" stroke-width="3" stroke-linecap="round" />
        <circle cx="48" cy="7" r="4" fill="#f6cf73" />
        <rect x="18" y="21" width="60" height="55" rx="17" fill="#252a48" stroke="#a78bfa" stroke-width="3" />
        <rect x="26" y="30" width="44" height="29" rx="10" fill="#111324" />
        <path d="M32 40h-3M67 40h-3" stroke="#7dd8e8" stroke-width="2.5" stroke-linecap="round" />
        <circle cx="39" cy="44" r="4" fill="#a7f3d0" />
        <circle cx="57" cy="44" r="4" fill="#a7f3d0" />
        <path class="student-cassie-smile" d="M40 52c2 3 5 4 8 4s6-1 8-4" stroke="#a7f3d0" stroke-width="2.5"
            stroke-linecap="round" />
        <path class="student-cassie-frown" d="M41 56c2-3 4-4 7-4s5 1 7 4" stroke="#ffb4a9" stroke-width="2.5"
            stroke-linecap="round" />
        <path d="M35 76v6M61 76v6" stroke="#c4b5fd" stroke-width="4" stroke-linecap="round" />
        <path d="M38 68h20" stroke="#7dd8e8" stroke-width="2" stroke-linecap="round" />
        <circle class="student-cassie-thought" cx="76" cy="16" r="3" fill="#7dd8e8" />
        <circle class="student-cassie-thought student-cassie-thought--far" cx="84" cy="9" r="2" fill="#a78bfa" />
        <path class="student-cassie-oops-mark" d="M79 13v5m0 4h.01" stroke="#ffb4a9" stroke-width="2.5"
            stroke-linecap="round" />
    </svg>
</span>
