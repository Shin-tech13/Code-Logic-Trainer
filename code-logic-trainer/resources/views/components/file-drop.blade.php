@props([
    'accept' => '*/*',
    'fileTypes' => 'files',
    'maxSizeMb' => 10,
    'allowedMimeTypes' => [],
    'allowedExtensions' => [],
])

@php
    $inputId = $attributes->get('id');
    $wrapperClass = $attributes->get('class', '');
    $describedBy = trim(($attributes->get('aria-describedby') ?? '').' '.$inputId.'-file-drop-error');
    $inputAttributes = $attributes->except(['class', 'aria-describedby']);
@endphp

<div
    class="file-drop {{ $wrapperClass }}"
    x-data="fileDrop({
        fileTypes: @js($fileTypes),
        maxSizeBytes: {{ (int) $maxSizeMb * 1024 * 1024 }},
        maxSizeLabel: @js($maxSizeMb.' MB'),
        allowedMimeTypes: @js($allowedMimeTypes),
        allowedExtensions: @js($allowedExtensions),
    })"
    x-on:file-drop-state="applyState($event.detail)"
>
    <p
        x-show="state === 'uploading'"
        x-cloak
        class="file-drop-upload-label"
        aria-live="polite"
    >
        <span x-show="uploadPercent === null">Uploading...</span>
        <span x-show="uploadPercent !== null" x-text="`Uploading ${uploadPercent}%`"></span>
    </p>

    <label
        for="{{ $inputId }}"
        class="file-drop-pill"
        :class="{
            'is-dragging': isDragging,
            'is-selected': state === 'selected',
            'is-uploading': state === 'uploading',
            'is-done': state === 'done',
            'is-uploaded': state === 'uploaded',
            'is-error': state === 'error'
        }"
        :style="`--file-drop-progress: ${uploadPercent === null ? 0 : uploadPercent}%`"
        :aria-busy="state === 'uploading'"
        @dragenter.prevent="beginDrag()"
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="endDrag()"
        @drop.prevent="dropFile($event)"
    >
        <input
            {{ $inputAttributes->merge(['type' => 'file', 'accept' => $accept, 'class' => 'file-drop-input']) }}
            aria-describedby="{{ $describedBy }}"
            :aria-invalid="errorMessage ? 'true' : null"
            @change="selectFile($event)"
        >

        <span class="file-drop-icon" aria-hidden="true">
            <svg x-show="state !== 'done' && state !== 'uploaded'" viewBox="0 0 24 24" fill="none">
                <path d="M7.5 18.5H6a4 4 0 0 1-.2-8A6.5 6.5 0 0 1 18.3 9a4.75 4.75 0 0 1-.3 9.5h-1.5M12 15V7m0 0L9 10m3-3 3 3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <svg x-show="state === 'done' || state === 'uploaded'" x-cloak viewBox="0 0 24 24" fill="none">
                <path d="m5 12.5 4.5 4L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </span>

        <span
            x-show="state === 'resting' || state === 'dragging' || state === 'error'"
            class="file-drop-prompt"
            x-text="state === 'dragging' ? 'Release to upload' : (state === 'error' ? 'Choose another file' : 'Drop file to upload')"
        ></span>

        <span
            x-show="state === 'selected' || state === 'uploading' || state === 'done'"
            x-cloak
            class="file-drop-filename"
            :title="fileName"
            x-text="fileName"
        ></span>

        <span
            x-show="state === 'selected' || state === 'uploading' || state === 'done'"
            x-cloak
            class="file-drop-badge"
            x-text="fileTypeBadge"
        ></span>

        <span x-show="state === 'uploaded'" x-cloak class="file-drop-uploaded-label">Uploaded</span>
    </label>

    <div
        x-show="state === 'uploading'"
        x-cloak
        class="file-drop-accessible-progress"
        role="progressbar"
        aria-label="File upload progress"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="uploadPercent === null ? null : uploadPercent"
        :aria-valuetext="uploadPercent === null ? 'Uploading' : `Uploading ${uploadPercent}%`"
    ></div>

    <p
        id="{{ $inputId }}-file-drop-error"
        x-show="errorMessage"
        x-cloak
        class="file-drop-error"
        role="alert"
        x-text="errorMessage"
    ></p>
</div>
