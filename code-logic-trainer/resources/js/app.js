import './bootstrap';
import Alpine from 'alpinejs';
import { resolveQuizAnswerClick } from './quiz-answer-confirmation.mjs';

const YEAR_LEVEL_ERROR = 'Please enter a year level from 1 to 5.';

function normalizeYearLevelText(value) {
    if (typeof value !== 'string' || [...value].length > 30) return null;

    const text = value.trim();
    if (!text || [...text].some(character => /\p{N}/u.test(character) && !/[0-9]/.test(character))) {
        return null;
    }

    const numbers = [...new Set((text.match(/[0-9]+/g) || []).map(digits => digits.replace(/^0+/, '') || '0'))];
    if (numbers.length !== 1 || !['1', '2', '3', '4', '5'].includes(numbers[0])) return null;

    const number = Number(numbers[0]);
    const lastTwoDigits = number % 100;
    const suffix = [11, 12, 13].includes(lastTwoDigits)
        ? 'th'
        : ({ 1: 'st', 2: 'nd', 3: 'rd' }[number % 10] || 'th');

    return `${number}${suffix} Year`;
}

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
    describedBy: config.describedBy || '',
    normalizeYearLevel: Boolean(config.normalizeYearLevel),
    normalizationErrorId: `${config.listboxId}-normalization-error`,
    normalizationError: '',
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

        if (this.normalizeYearLevel) {
            const normalized = normalizeYearLevelText(this.query);
            if (normalized) return this.options.filter(option => option.value === normalized);
        }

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
            if (!this.normalizeYearLevel || !this.normalizationError) this.query = '';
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
        const keepInvalidYearText = this.normalizeYearLevel && this.normalizationError && !this.hasSelection;
        this.query = this.hasSelection ? this.selectedLabel : (keepInvalidYearText ? this.query : '');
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
        this.normalizationError = '';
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

    handleSearchBlur(event) {
        const targetIsOption = event.relatedTarget instanceof Element
            && event.relatedTarget.closest('[role="option"]');
        if (this.normalizeYearLevel && this.isSearching && !targetIsOption) {
            this.commitYearLevel(false);
            return;
        }

        this.syncValidity();
    },

    handleSearchTab() {
        if (this.normalizeYearLevel && this.isSearching) {
            this.commitYearLevel(false);
            return;
        }

        this.close();
    },

    commitYearLevel(restoreFocus) {
        const normalized = normalizeYearLevelText(this.query);
        const option = normalized && this.options.find(item => item.value === normalized);

        if (!option) {
            this.normalizationError = YEAR_LEVEL_ERROR;
            this.selectedValue = '';
            this.selectedLabel = '';
            this.hasSelection = false;
            this.isSearching = false;
            this.isOpen = false;
            this.activeIndex = 0;
            this.syncValidity();
            return false;
        }

        this.normalizationError = '';
        this.select(option, restoreFocus);
        return true;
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
        if (this.normalizeYearLevel && this.isSearching) {
            this.commitYearLevel(true);
            return;
        }

        this.selectActive();
    },

    selectActive() {
        const option = this.filteredOptions[this.activeIndex];
        if (option) this.select(option);
    },

    select(option, restoreFocus = true) {
        const changed = !this.hasSelection || this.selectedValue !== option.value;
        this.setSelection(option, true);
        this.close();

        if (this.inline && restoreFocus) {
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
        this.normalizationError = '';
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

            if (this.normalizeYearLevel) {
                this.$refs.search.setCustomValidity('');
                return;
            }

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

function initializeAuthNavigationFeedback() {
    const scope = document.querySelector('[data-auth-navigation-scope]');
    if (!scope) return;

    const startNavigationFeedback = (link) => {
        document.documentElement.classList.add('auth-navigation-pending');
        if (link) link.classList.add('auth-navigation-link-pending');
    };

    const isEligibleLinkActivation = (link, event) => {
        if (
            !link
            || event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || link.hasAttribute('download')
            || (link.target && link.target !== '_self')
        ) {
            return false;
        }

        const destination = new URL(link.href, window.location.href);
        return destination.origin === window.location.origin
            && destination.href !== window.location.href;
    };

    const findNavigationLink = (target) => (
        target instanceof Element ? target.closest('a[data-auth-navigation]') : null
    );

    scope.addEventListener('pointerdown', (event) => {
        const link = findNavigationLink(event.target);
        if (isEligibleLinkActivation(link, event)) startNavigationFeedback(link);
    }, true);

    scope.addEventListener('click', (event) => {
        const link = findNavigationLink(event.target);
        if (isEligibleLinkActivation(link, event)) startNavigationFeedback(link);
    }, true);

    scope.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('form[data-auth-request-form]')) return;

        if (
            form.classList.contains('auth-register-form')
            && scope.querySelector('[role="progressbar"]')?.getAttribute('aria-valuenow') !== '2'
        ) {
            return;
        }

        startNavigationFeedback(null);
        form.classList.add('auth-navigation-form-pending');

        const submitButton = event.submitter instanceof HTMLButtonElement
            ? event.submitter
            : form.querySelector('[data-auth-submit-button]');
        if (submitButton) {
            submitButton.dataset.authPreviousDisabled = String(submitButton.disabled);
            submitButton.disabled = true;
            submitButton.classList.add('auth-submit-pending');
            submitButton.setAttribute('aria-busy', 'true');
        }
    }, true);

    window.addEventListener('pageshow', () => {
        document.documentElement.classList.remove('auth-navigation-pending');
        scope.querySelectorAll('.auth-navigation-link-pending, .auth-navigation-form-pending, .auth-submit-pending')
            .forEach((element) => {
                element.classList.remove(
                    'auth-navigation-link-pending',
                    'auth-navigation-form-pending',
                    'auth-submit-pending',
                );
                if (element instanceof HTMLButtonElement) {
                    element.removeAttribute('aria-busy');
                    element.disabled = element.dataset.authPreviousDisabled === 'true';
                    delete element.dataset.authPreviousDisabled;
                }
            });
    });
}

initializeAuthNavigationFeedback();
Alpine.start();
