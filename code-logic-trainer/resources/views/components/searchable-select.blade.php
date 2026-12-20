@props([
    'id' => null,
    'name' => null,
    'options' => [],
    'value' => null,
    'placeholder' => 'Choose an option',
    'searchPlaceholder' => 'Type to search',
    'clearValue' => null,
    'required' => false,
    'submitOnChange' => false,
    'describedBy' => null,
    'invalid' => false,
    'inline' => false,
    'normalizeYearLevel' => false,
])

@php
    $normalizedOptions = collect($options)->map(function ($option) {
        if (is_object($option)) {
            $option = (array) $option;
        }

        if (! is_array($option)) {
            $option = ['value' => $option, 'label' => $option];
        }

        $optionValue = (string) ($option['value'] ?? '');

        return [
            'value' => $optionValue,
            'label' => (string) ($option['label'] ?? $optionValue),
            'sublabel' => isset($option['sublabel']) ? (string) $option['sublabel'] : '',
        ];
    })->values()->all();
    $initialValue = $value === null ? null : (string) $value;
    $controlId = $id ?? 'searchable-select-'.\Illuminate\Support\Str::uuid();
    $isRequired = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    $isInvalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $submitImmediately = filter_var($submitOnChange, FILTER_VALIDATE_BOOLEAN);
    $isInline = filter_var($inline, FILTER_VALIDATE_BOOLEAN);
    $normalizesYearLevel = filter_var($normalizeYearLevel, FILTER_VALIDATE_BOOLEAN);
    $rootClass = $attributes->get('class', '');
@endphp

<div
    class="relative {{ $rootClass }}"
    x-data="searchableSelect({
        options: @js($normalizedOptions),
        name: @js($name),
        initialValue: @js($initialValue),
        listboxId: @js($controlId.'-listbox'),
        placeholder: @js($placeholder),
        searchPlaceholder: @js($searchPlaceholder),
        clearValue: @js($clearValue === null ? null : (string) $clearValue),
        required: @js($isRequired),
        invalid: @js($isInvalid),
        submitOnChange: @js($submitImmediately),
        inline: @js($isInline),
        describedBy: @js($describedBy),
        normalizeYearLevel: @js($normalizesYearLevel)
    })"
    x-modelable="selectedValue"
    x-effect="syncValidity()"
    @click.outside="close()"
    @keydown.escape.prevent.stop="close()"
    @keydown.arrow-down.prevent="move(1)"
    @keydown.arrow-up.prevent="move(-1)"
    @keydown.enter="handleEnter($event)"
    @keydown.tab="handleSearchTab()"
    @scroll.window.passive="handleWindowScroll()"
    @resize.window="handleViewportChange()"
    {{ $attributes->whereStartsWith('x-on:') }}
    {{ $attributes->whereStartsWith('x-model') }}
>
    <input
        type="hidden"
        @if ($name && ! $isInline) name="{{ $name }}" @endif
        value="{{ $initialValue ?? '' }}"
        :name="inline ? (enhanced && hasSelection && fieldName ? fieldName : null) : (fieldName || null)"
        :value="hasSelection ? selectedValue : ''"
    >

    @if ($isInline)
        <select
            id="{{ $controlId }}-native"
            @if ($name) name="{{ $name }}" @endif
            @if ($isRequired) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($isInvalid) aria-invalid="true" @endif
            x-bind:hidden="enhanced"
            x-bind:disabled="enhanced"
            x-bind:value="hasSelection ? selectedValue : ''"
            class="auth-input auth-searchable-select-native"
        >
            <option value="" disabled @selected($initialValue === null || $initialValue === '')>{{ $placeholder }}</option>
            @foreach ($normalizedOptions as $option)
                <option value="{{ $option['value'] }}" @selected($initialValue === $option['value'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
    @endif

    <div class="relative" @if ($isInline) x-cloak x-show="enhanced" @endif>
            <div class="relative {{ $isInline ? 'auth-input-focus-frame' : '' }}">
                <input
                    id="{{ $controlId }}"
                    x-ref="search"
                    x-model="query"
                    type="text"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-haspopup="listbox"
                    :aria-expanded="isOpen ? 'true' : 'false'"
                    :aria-controls="listboxId"
                    :aria-activedescendant="activeDescendant"
                    :aria-required="required ? 'true' : null"
                    :aria-invalid="invalid || Boolean(normalizationError) || (required && (!hasSelection || selectedValue === '')) ? 'true' : null"
                    :aria-describedby="normalizationError && describedBy ? describedBy + ' ' + normalizationErrorId : (describedBy || (normalizationError ? normalizationErrorId : null))"
                    :placeholder="isOpen ? searchPlaceholder : (hasSelection ? selectedLabel : placeholder)"
                    :required="required && !normalizeYearLevel"
                    :maxlength="normalizeYearLevel ? 30 : null"
                    autocomplete="off"
                    spellcheck="false"
                    @focus="handleSearchFocus()"
                    @input="handleInput()"
                    @click="open()"
                    @blur="handleSearchBlur($event)"
                    class="min-h-11 w-full rounded-[var(--radius-field)] border border-white/15 bg-ink-950/85 px-3 py-2 pr-20 text-base text-ink-text placeholder:text-ink-subtle {{ $isInline ? 'auth-searchable-select-input transition-[background-color] duration-base sm:text-sm' : 'transition-[border-color,box-shadow] duration-base focus:border-accent-400 focus:outline-none focus:ring-2 focus:ring-accent-400/30 sm:text-sm' }}"
            >

                <div class="absolute inset-y-0 right-1 flex items-center gap-1">
                    <button
                        type="button"
                        x-show="hasSelection && selectedValue !== '' && selectedValue !== clearValue"
                        x-cloak
                        @click.prevent.stop="clearSelection(); $refs.search.focus()"
                        class="inline-flex size-9 items-center justify-center rounded-[var(--radius-field)] text-lg leading-none text-ink-muted transition-colors duration-quick hover:bg-white/[0.06] hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300"
                        aria-label="Clear selection"
                    >
                        <span aria-hidden="true">&times;</span>
                    </button>
                    <button
                        type="button"
                        @click.prevent.stop="toggle()"
                        class="inline-flex size-9 items-center justify-center rounded-[var(--radius-field)] text-ink-muted transition-colors duration-quick hover:bg-white/[0.06] hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300"
                        aria-label="Toggle options"
                        :aria-expanded="isOpen ? 'true' : 'false'"
                        aria-haspopup="listbox"
                        :aria-controls="listboxId"
                    >
                        <svg class="size-4 transition-transform duration-quick" :class="isOpen ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                </div>
        </div>

        <div
            x-show="isOpen"
            x-cloak
            x-transition:enter="transition ease-craft-out duration-base"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-craft-in duration-quick"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-1"
            :style="inline ? '' : menuStyle"
            class="motion-reduce:transition-none {{ $isInline ? 'auth-searchable-select-menu--inline' : 'fixed z-[100] overflow-hidden rounded-[var(--radius-control)] border border-white/12 bg-ink-800' }}"
        >
            <ul
                x-show="filteredOptions.length > 0"
                :id="listboxId"
                role="listbox"
                aria-label="Available options"
                :style="inline ? '' : 'max-height: var(--searchable-select-list-height)'"
                class="{{ $isInline ? 'auth-searchable-select-listbox--inline' : 'overflow-y-auto p-1 [scrollbar-gutter:stable]' }}"
            >
                <template x-for="(option, index) in filteredOptions" :key="option.value">
                    <li role="presentation">
                        <button
                            type="button"
                            role="option"
                            tabindex="-1"
                            :id="optionId(index)"
                            :aria-selected="hasSelection && selectedValue === option.value ? 'true' : 'false'"
                            @mouseenter="activeIndex = index"
                            @click.prevent="select(option)"
                            class="flex min-h-11 w-full items-center justify-between gap-3 rounded-[var(--radius-field)] px-3 py-2 text-left text-sm text-ink-soft transition-colors duration-quick hover:bg-white/[0.05] hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300 {{ $isInline ? 'auth-searchable-select-option--inline' : '' }}"
                            :class="inline
                                ? {
                                    'auth-searchable-select-option--active': activeIndex === index,
                                    'auth-searchable-select-option--selected': hasSelection && selectedValue === option.value
                                }
                                : (activeIndex === index ? 'bg-accent-500/12 text-accent-100' : '')"
                        >
                            <span class="min-w-0">
                                <span class="block break-words" x-text="option.label"></span>
                                <span x-show="option.sublabel" class="mt-0.5 block break-all font-mono text-xs text-ink-subtle" x-text="option.sublabel"></span>
                            </span>
                            <svg
                                x-show="hasSelection && selectedValue === option.value"
                                class="size-4 shrink-0 text-accent-300"
                                viewBox="0 0 20 20"
                                fill="none"
                                aria-hidden="true"
                            >
                                <path d="m4.5 10 3.5 3.5 7.5-7.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </li>
                </template>
            </ul>

            <p x-show="filteredOptions.length === 0" role="status" class="px-3 py-4 text-sm text-ink-subtle">
                {{ $isInline ? __('No matching year level') : __('No matching options.') }}
            </p>

            <p class="border-t border-white/[0.08] px-3 py-2 text-xs text-ink-faint {{ $isInline ? 'auth-searchable-select-keyboard-hint' : '' }}">
                ↑ ↓ move <span aria-hidden="true">·</span> Enter select <span aria-hidden="true">·</span> Esc close
            </p>
        </div>
        <p
            x-cloak
            x-show="normalizationError"
            :id="normalizationErrorId"
            role="alert"
            class="mt-2 text-sm text-rose-200"
            x-text="normalizationError"
        ></p>
    </div>
</div>
