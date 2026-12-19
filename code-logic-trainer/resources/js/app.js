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
    inline: Boolean(config.inline),
    listboxId: config.listboxId,
    enhanced: false,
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
    suppressFocusOpen: false,

    init() {
        if (this.inline) {
            this.enhanced = true;
            if (window.visualViewport) {
                window.visualViewport.addEventListener('resize', () => this.scrollSearchIntoView());
            }
        }

        if (this.initialValue !== null) {
            const initialOption = this.options.find((option) => option.value === this.initialValue);
            if (initialOption) this.setSelection(initialOption, true);
        }
        this.$watch('selectedValue', (value) => {
            if (!this.isSearching) this.syncFromModel(value);
        });
        this.syncValidity();
    },

    handleSearchFocus() {
        if (!this.suppressFocusOpen) this.open();
        if (this.inline) this.scrollSearchIntoView();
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
            if (!this.inline) this.positionMenu();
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
        this.$nextTick(() => {
            if (!this.inline) this.positionMenu();
        });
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

        if (this.inline) {
            this.$nextTick(() => {
                this.suppressFocusOpen = true;
                this.$refs.search.focus({ preventScroll: true });
                this.scrollSearchIntoView();
                queueMicrotask(() => {
                    this.suppressFocusOpen = false;
                });
            });
        }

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
        this.$nextTick(() => {
            if (!this.inline) this.positionMenu();
        });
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

    handleWindowScroll() {
        if (!this.inline) this.positionMenu();
    },

    handleViewportChange() {
        if (this.inline) {
            this.scrollSearchIntoView();
            return;
        }

        this.positionMenu();
    },

    scrollSearchIntoView() {
        if (!this.inline || document.activeElement !== this.$refs.search) return;

        requestAnimationFrame(() => {
            if (document.activeElement === this.$refs.search) {
                this.$refs.search.scrollIntoView({ block: 'center' });
            }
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
Alpine.start();
