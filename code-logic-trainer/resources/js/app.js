import './bootstrap';
import Alpine from 'alpinejs';
import { resolveQuizAnswerClick } from './quiz-answer-confirmation.mjs';

window.Alpine = Alpine;
window.resolveQuizAnswerClick = resolveQuizAnswerClick;
window.normalizeQuestionTimer = (value, commit = false) => {
    if (value === '' && !commit) return '';

    const seconds = Number.parseInt(value, 10);
    if (!Number.isFinite(seconds)) return 30;
    if (seconds === 0 && !commit) return 0;
    if (seconds <= 0) return 30;

    return Math.max(1, Math.min(100, seconds));
};
Alpine.data('searchableSelect', (config) => ({
    options: config.options || [],
    fieldName: config.name || '',
    initialValue: config.initialValue,
    placeholder: config.placeholder || 'Choose an option',
    searchPlaceholder: config.searchPlaceholder || 'Type to search',
    clearValue: config.clearValue,
    required: Boolean(config.required),
    invalid: Boolean(config.invalid),
    submitOnChange: Boolean(config.submitOnChange),
    listboxId: config.listboxId,
    selectedValue: '',
    selectedLabel: '',
    hasSelection: false,
    query: '',
    isOpen: false,
    activeIndex: 0,
    menuStyle: '',
    isSearching: false,
    previousValue: '',
    previousHasSelection: false,

    init() {
        if (this.initialValue !== null) {
            const initialOption = this.options.find((option) => option.value === this.initialValue);
            if (initialOption) this.setSelection(initialOption, true);
        }
        this.$watch('selectedValue', (value) => {
            if (!this.isSearching) this.syncFromModel(value);
        });
        this.syncValidity();
    },

    get filteredOptions() {
        const query = this.query.trim().toLocaleLowerCase();
        if (!query) return this.options;

        return this.options
            .map((option, order) => {
                const label = option.label.toLocaleLowerCase();
                const sublabel = option.sublabel.toLocaleLowerCase();
                const searchableText = `${label} ${sublabel}`;
                const rank = label.startsWith(query) || sublabel.startsWith(query) ? 0 : 1;

                return { option, order, rank, searchableText };
            })
            .filter((entry) => entry.searchableText.includes(query))
            .sort((left, right) => (
                left.rank - right.rank
                || left.option.label.localeCompare(right.option.label, undefined, { sensitivity: 'base' })
                || left.order - right.order
            ))
            .map((entry) => entry.option);
    },

    get activeDescendant() {
        return this.isOpen && this.filteredOptions.length > 0 ? this.optionId(this.activeIndex) : null;
    },

    optionId(index) {
        return `${this.listboxId}-option-${index}`;
    },

    scrollActiveOption() {
        this.$nextTick(() => {
            const option = document.getElementById(this.optionId(this.activeIndex));
            if (option) option.scrollIntoView({ block: 'nearest' });
        });
    },

    open() {
        if (!this.isOpen) {
            this.query = '';
            this.activeIndex = 0;
            this.isOpen = true;
        }
        this.$nextTick(() => {
            this.positionMenu();
            this.scrollActiveOption();
        });
    },

    close() {
        if (this.isSearching) {
            const previousOption = this.options.find((option) => option.value === this.previousValue);
            if (previousOption && this.previousHasSelection) {
                this.setSelection(previousOption, false);
            } else {
                this.selectedValue = '';
                this.selectedLabel = '';
                this.hasSelection = false;
            }
            this.isSearching = false;
        }

        this.isOpen = false;
        this.query = this.hasSelection ? this.selectedLabel : '';
        this.activeIndex = 0;
    },

    toggle() {
        if (this.isOpen) {
            this.close();
            return;
        }

        this.open();
        this.$nextTick(() => this.$refs.search.focus());
    },

    handleInput() {
        if (!this.isSearching) {
            this.previousValue = this.selectedValue;
            this.previousHasSelection = this.hasSelection;
        }
        this.isSearching = true;
        this.isOpen = true;
        this.selectedLabel = '';
        this.hasSelection = false;
        this.activeIndex = 0;
        this.syncValidity();
        this.$nextTick(() => this.positionMenu());
    },

    move(direction) {
        this.open();
        const count = this.filteredOptions.length;
        if (count === 0) return;

        this.activeIndex = (this.activeIndex + direction + count) % count;
        this.scrollActiveOption();
    },

    handleEnter(event) {
        if (!this.isOpen) return;

        event.preventDefault();
        this.selectActive();
    },

    selectActive() {
        const option = this.filteredOptions[this.activeIndex];
        if (option) this.select(option);
    },

    select(option) {
        const changed = !this.hasSelection || this.selectedValue !== option.value;
        this.setSelection(option, true);
        this.close();

        if (changed) {
            this.$dispatch('searchable-select-change', {
                name: this.fieldName,
                value: this.selectedValue,
                label: this.selectedLabel,
            });
        }

        if (changed && this.submitOnChange) this.submitForm();
    },

    setSelection(option, syncInput) {
        this.isSearching = false;
        this.selectedValue = option.value;
        this.selectedLabel = option.label;
        this.hasSelection = true;
        if (syncInput) this.query = option.label;
        this.syncValidity();
    },

    clearSelection() {
        const resetOption = this.options.find((option) => option.value === this.clearValue)
            || this.options.find((option) => option.value === '');
        if (resetOption) {
            this.select(resetOption);
            return;
        }

        this.isSearching = false;
        this.selectedValue = '';
        this.selectedLabel = '';
        this.hasSelection = false;
        this.query = '';
        this.activeIndex = 0;
        this.isOpen = true;
        this.syncValidity();
        this.$nextTick(() => this.positionMenu());
        this.$dispatch('searchable-select-change', {
            name: this.fieldName,
            value: '',
            label: '',
        });
        if (this.submitOnChange) this.submitForm();
    },

    syncFromModel(value) {
        const normalizedValue = value === null || value === undefined ? '' : String(value);
        const option = this.options.find((item) => item.value === normalizedValue);
        if (option) {
            this.selectedValue = option.value;
            this.selectedLabel = option.label;
            this.hasSelection = true;
            if (!this.isOpen) this.query = option.label;
        } else {
            this.selectedLabel = '';
            this.hasSelection = false;
            if (!this.isOpen) this.query = '';
        }
        this.syncValidity();
    },

    syncValidity() {
        this.$nextTick(() => {
            if (!this.$refs.search) return;

            const invalidSelection = this.required && (!this.hasSelection || this.selectedValue === '');
            this.$refs.search.setCustomValidity(invalidSelection ? 'Choose an option from the list.' : '');
        });
    },

    positionMenu() {
        if (!this.isOpen || !this.$refs.search) return;

        const rect = this.$refs.search.getBoundingClientRect();
        const viewportWidth = window.innerWidth;
        const viewportHeight = window.innerHeight;
        if (rect.bottom < 0 || rect.top > viewportHeight) {
            this.close();
            return;
        }

        const width = Math.min(rect.width, viewportWidth - 16);
        const left = Math.max(8, Math.min(rect.left, viewportWidth - width - 8));
        const expectedHeight = Math.min(320, this.filteredOptions.length * 52 + 48);
        const spaceBelow = viewportHeight - rect.bottom - 8;
        const spaceAbove = rect.top - 8;
        const placeAbove = spaceBelow < Math.min(expectedHeight, 160) && spaceAbove > spaceBelow;
        const availableHeight = Math.max(80, placeAbove ? spaceAbove : spaceBelow);
        const maxHeight = Math.min(320, availableHeight);
        const height = Math.min(expectedHeight, maxHeight);
        const top = placeAbove ? Math.max(8, rect.top - height - 8) : rect.bottom + 8;

        this.menuStyle = `left:${left}px;top:${top}px;width:${width}px;max-height:${maxHeight}px;--searchable-select-list-height:${Math.max(32, maxHeight - 48)}px;`;
    },

    submitForm() {
        const form = this.$el.closest('form');
        if (!form) throw new Error('submitOnChange requires a containing form.');
        if (typeof form.requestSubmit !== 'function') throw new Error('This browser does not support form.requestSubmit().');

        this.$nextTick(() => form.requestSubmit());
    },
}));

Alpine.data('fileDrop', (config) => ({
    fileTypes: config.fileTypes || 'files',
    maxSizeBytes: config.maxSizeBytes || 10 * 1024 * 1024,
    maxSizeLabel: config.maxSizeLabel || '10 MB',
    allowedMimeTypes: (config.allowedMimeTypes || []).map((type) => type.toLowerCase()),
    allowedExtensions: (config.allowedExtensions || []).map((extension) => extension.toLowerCase().replace(/^\./, '')),
    state: 'resting',
    isDragging: false,
    dragDepth: 0,
    fileName: '',
    fileTypeBadge: '',
    errorMessage: '',
    uploadPercent: null,
    uploadedTimer: null,

    destroy() {
        if (this.uploadedTimer) clearTimeout(this.uploadedTimer);
    },

    fileInput() {
        return this.$el.querySelector('input[type="file"]');
    },

    selectFile(event) {
        const file = event.target.files?.[0] || null;
        this.errorMessage = '';
        this.uploadPercent = null;
        this.isDragging = false;
        this.dragDepth = 0;

        if (!file) {
            this.state = 'resting';
            this.fileName = '';
            this.fileTypeBadge = '';
            this.$dispatch('file-drop-change', { file: null });
            return;
        }

        if (file.size > this.maxSizeBytes) {
            this.rejectFile(`Only ${this.fileTypes} files are allowed, max ${this.maxSizeLabel}. This file is too large.`);
            return;
        }

        if (!this.isAllowedType(file)) {
            this.rejectFile(`Only ${this.fileTypes} files are allowed, max ${this.maxSizeLabel}. Choose a supported file.`);
            return;
        }

        this.state = 'selected';
        this.fileName = file.name;
        this.fileTypeBadge = file.name.split('.').pop()?.slice(0, 6).toUpperCase() || 'FILE';
        this.$dispatch('file-drop-change', { file });
    },

    isAllowedType(file) {
        if (this.allowedMimeTypes.length === 0 && this.allowedExtensions.length === 0) return true;

        const mimeType = (file.type || '').toLowerCase();
        const extension = file.name.split('.').pop()?.toLowerCase() || '';
        if (this.allowedMimeTypes.includes(mimeType)) return true;

        return (!mimeType || mimeType === 'application/octet-stream')
            && this.allowedExtensions.includes(extension);
    },

    rejectFile(message) {
        this.fileInput().value = '';
        this.state = 'error';
        this.fileName = '';
        this.fileTypeBadge = '';
        this.errorMessage = message;
        this.uploadPercent = null;
        this.$dispatch('file-drop-change', { file: null });
    },

    beginDrag() {
        this.dragDepth += 1;
        this.isDragging = true;
        this.state = 'dragging';
    },

    endDrag() {
        this.dragDepth = Math.max(0, this.dragDepth - 1);
        if (this.dragDepth === 0) {
            this.isDragging = false;
            if (this.state === 'dragging') this.state = this.fileName ? 'selected' : 'resting';
        }
    },

    dropFile(event) {
        this.dragDepth = 0;
        this.isDragging = false;
        const files = event.dataTransfer?.files;
        if (!files?.length) {
            if (this.state === 'dragging') this.state = this.fileName ? 'selected' : 'resting';
            return;
        }

        try {
            this.fileInput().files = files;
        } catch (error) {
            this.rejectFile('Your browser could not attach that file. Choose it from your device instead.');
            return;
        }

        this.selectFile({ target: this.fileInput() });
    },

    applyState(detail) {
        if (this.uploadedTimer) {
            clearTimeout(this.uploadedTimer);
            this.uploadedTimer = null;
        }

        if (detail.state === 'uploading') {
            this.state = 'uploading';
            this.uploadPercent = null;
            this.errorMessage = '';
            return;
        }

        if (detail.state === 'progress') {
            const loaded = Number(detail.loaded);
            const total = Number(detail.total);
            if (this.state === 'uploading' && Number.isFinite(loaded) && Number.isFinite(total) && total > 0) {
                this.uploadPercent = Math.max(0, Math.min(100, Math.round((loaded / total) * 100)));
            }
            return;
        }

        if (detail.state === 'uploaded') {
            this.state = 'done';
            this.uploadPercent = null;
            this.uploadedTimer = setTimeout(() => {
                if (this.state === 'done') this.state = 'uploaded';
                this.uploadedTimer = null;
            }, 320);
            return;
        }

        if (detail.state === 'error') {
            this.state = 'error';
            this.errorMessage = detail.message || 'The upload failed. Choose a file to retry.';
            this.uploadPercent = null;
            return;
        }

        if (detail.state === 'reset') {
            this.fileInput().value = '';
            this.state = 'resting';
            this.isDragging = false;
            this.dragDepth = 0;
            this.fileName = '';
            this.fileTypeBadge = '';
            this.errorMessage = '';
            this.uploadPercent = null;
        }
    },
}));

window.uploadFormDataWithProgress = (url, formData, { signal, csrfToken, onProgress, onUploadComplete } = {}) => new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    let settled = false;

    const cleanup = () => signal?.removeEventListener('abort', abort);
    const fail = (error) => {
        if (settled) return;
        settled = true;
        cleanup();
        reject(error);
    };
    const succeed = (response) => {
        if (settled) return;
        settled = true;
        cleanup();
        resolve(response);
    };
    const abort = () => xhr.abort();

    if (signal?.aborted) {
        fail(new DOMException('The upload was cancelled.', 'AbortError'));
        return;
    }

    xhr.open('POST', url, true);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
    xhr.upload.addEventListener('progress', (event) => {
        if (event.lengthComputable) onProgress?.(event.loaded, event.total);
    });
    xhr.upload.addEventListener('load', () => onUploadComplete?.());
    xhr.addEventListener('load', () => {
        let data;
        try {
            data = JSON.parse(xhr.responseText);
        } catch (error) {
            fail(new Error('The server returned an unreadable upload response.'));
            return;
        }

        succeed({
            ok: xhr.status >= 200 && xhr.status < 300,
            status: xhr.status,
            data,
        });
    });
    xhr.addEventListener('error', () => fail(new Error('The upload failed. Check your connection and try again.')));
    xhr.addEventListener('abort', () => fail(new DOMException('The upload was cancelled.', 'AbortError')));

    signal?.addEventListener('abort', abort, { once: true });
    xhr.send(formData);
});

Alpine.start();
