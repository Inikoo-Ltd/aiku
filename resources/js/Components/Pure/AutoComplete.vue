<script setup lang="ts" generic="Value extends NonNullable<unknown>, Option extends NonNullable<unknown>">
import { computed, nextTick, onBeforeUnmount, ref, useAttrs, useId, watch, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown, faTimes, faTimesCircle } from "@far"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFloatingList } from "@/Composables/useFloatingList"
import {
    autoCompleteInputText,
    deepEquals,
    firstSelectableIndex,
    flattenGroups,
    iconSizeClassOf,
    isCompletableQuery,
    isOptionDisabled,
    isOptionGroupRow,
    lastSelectableIndex,
    matchingSuggestion,
    nestedPassThroughAttributes,
    nextSelectableIndex,
    optionLabelOf,
    optionRowAt,
    passThroughAttributes,
    previousSelectableIndex,
    resolveField,
    selectedValuesOf,
    sizeClassOf,
    typedTextOf,
    type AutoCompleteCompleteEvent,
    type AutoCompleteOptionEvent,
    type OptionFieldSetting,
    type SelectChangeEvent,
    type SelectFieldOptions,
    type SelectPassThrough,
    type SelectPassThroughSetting,
} from "@/Composables/selectOptions"

defineOptions({ inheritAttrs: false })

const props = withDefaults(
    defineProps<{
        modelValue?: Value | null
        suggestions?: Option[] | null
        optionLabel?: OptionFieldSetting<Option>
        optionDisabled?: OptionFieldSetting<Option>
        optionGroupLabel?: OptionFieldSetting<Option>
        optionGroupChildren?: OptionFieldSetting<Option>
        dataKey?: OptionFieldSetting<Option>
        multiple?: boolean
        dropdown?: boolean
        dropdownMode?: "blank" | "current"
        forceSelection?: boolean
        completeOnFocus?: boolean
        minLength?: number
        delay?: number
        autoOptionFocus?: boolean
        focusOnHover?: boolean
        showEmptyMessage?: boolean
        emptySearchMessage?: string | null
        showClear?: boolean
        placeholder?: string | null
        disabled?: boolean
        invalid?: boolean
        loading?: boolean
        size?: "small" | "large" | null
        fluid?: boolean
        variant?: "filled" | "outlined" | null
        inputId?: string | null
        name?: string
        tabindex?: number
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        inputClass?: unknown
        inputStyle?: StyleValue
        overlayClass?: unknown
        overlayStyle?: StyleValue
        panelClass?: unknown
        panelStyle?: StyleValue
        dropdownClass?: unknown
        appendTo?: string | HTMLElement
        scrollHeight?: string
        searchLocale?: string
        pt?: SelectPassThroughSetting
    }>(),
    {
        modelValue: null,
        suggestions: () => [],
        dropdown: false,
        disabled: false,
        fluid: false,
        dropdownMode: "blank",
        minLength: 1,
        delay: 300,
        focusOnHover: true,
        showEmptyMessage: true,
        tabindex: 0,
        appendTo: "body",
        scrollHeight: "14rem",
    },
)

const emit = defineEmits<{
    "update:modelValue": [value: Value | null]
    change: [event: SelectChangeEvent<Value | null>]
    complete: [event: AutoCompleteCompleteEvent]
    "option-select": [event: AutoCompleteOptionEvent]
    "option-unselect": [event: AutoCompleteOptionEvent]
    "item-select": [event: AutoCompleteOptionEvent]
    "item-unselect": [event: AutoCompleteOptionEvent]
    "dropdown-click": [event: { originalEvent: Event, query: string | undefined }]
    clear: []
    focus: [event: FocusEvent]
    blur: [event: FocusEvent]
    "before-show": []
    "before-hide": []
    show: []
    hide: []
}>()

const attrs = useAttrs()
const id = useId()
const listId = `${id}_list`

const root = ref<HTMLElement | null>(null)
const input = ref<HTMLInputElement | null>(null)
const overlay = ref<HTMLElement | null>(null)
const listContainer = ref<HTMLElement | null>(null)

const currentValue = ref<unknown>(props.modelValue)
const overlayVisible = ref(false)
const focused = ref(false)
const searching = ref(false)
const focusedIndex = ref(-1)
const focusedChipIndex = ref(-1)
const multipleText = ref("")

let searchTimer: ReturnType<typeof setTimeout> | null = null
let dirty = false

const floating = useFloatingList({
    anchor: root,
    overlay,
    appendTo: () => props.appendTo,
    onOutsidePress: () => {
        hide(false)
    },
})

watch(() => props.modelValue, (value) => {
    currentValue.value = value
})

const fields = computed<SelectFieldOptions>(() => ({
    optionLabel: props.optionLabel,
    optionValue: null,
    optionDisabled: props.optionDisabled,
    optionGroupLabel: props.optionGroupLabel,
    optionGroupChildren: props.optionGroupChildren,
    dataKey: props.dataKey,
}))

const visibleOptions = computed(() => (props.optionGroupLabel ? flattenGroups(props.suggestions, fields.value) : props.suggestions ?? []))

const shownValue = computed(() => currentValue.value as Value | null)

const shownOptions = computed(() => visibleOptions.value as Option[])

const asOption = (row: unknown) => row as Option

const chips = computed(() => selectedValuesOf(currentValue.value))

const inputText = computed(() => (props.multiple ? multipleText.value : autoCompleteInputText(currentValue.value, fields.value)))

const isFilled = computed(() => (props.multiple ? chips.value.length > 0 : currentValue.value !== null && currentValue.value !== undefined && currentValue.value !== ""))

const clearVisible = computed(() => props.showClear && isFilled.value && !props.disabled && !props.loading)

const isSame = (first: unknown, second: unknown) =>
    props.dataKey ? resolveField(first, props.dataKey) === resolveField(second, props.dataKey) : deepEquals(first, second)

const isSelected = (option: unknown) => (props.multiple ? chips.value.some((value) => isSame(value, option)) : isSame(currentValue.value, option))

const sectionAttributes = (section: keyof SelectPassThrough, context?: Record<string, unknown>) => passThroughAttributes(Reflect.get(props.pt ?? {}, section), context)

const sizeClass = computed(() => sizeClassOf(props.size))

const fieldStateClasses = computed(() => [
    props.disabled ? "bg-slate-200 text-slate-500" : props.variant === "filled" ? "bg-slate-50 text-slate-700" : "bg-white text-slate-700",
    props.invalid
        ? "border-red-400"
        : focused.value
            ? "border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
            : props.disabled ? "border-slate-300" : "border-slate-300 hover:border-slate-400",
])

const rootClasses = computed(() => [
    "app-autocomplete relative",
    props.fluid ? "flex w-full" : "inline-flex",
    { "app-autocomplete-open": overlayVisible.value, "app-autocomplete-focus": focused.value, "app-autocomplete-disabled": props.disabled, "app-autocomplete-invalid": props.invalid },
])

const inputClasses = computed(() => [
    "app-autocomplete-input appearance-none rounded-md border shadow-sm outline-none transition-colors duration-200",
    props.invalid ? "placeholder:text-red-600" : "placeholder:text-slate-500",
    sizeClass.value,
    fieldStateClasses.value,
    (props.fluid || props.dropdown) && "w-[1%] flex-auto",
    props.dropdown && "rounded-r-none",
    clearVisible.value && "pr-10",
    props.inputClass,
])

const multipleClasses = computed(() => [
    "app-autocomplete-input-multiple m-0 flex w-full cursor-text list-none flex-wrap items-center gap-1 overflow-hidden rounded-md border shadow-sm transition-colors duration-200",
    chips.value.length ? "px-1 py-1" : "px-3 py-1",
    iconSizeClassOf(props.size),
    fieldStateClasses.value,
    props.dropdown && "rounded-r-none",
])

const overlayClasses = computed(() => [
    "app-autocomplete-overlay flex flex-col overflow-hidden rounded-md border border-slate-200 bg-white text-slate-700 shadow-md",
    floating.positionClass.value,
    props.panelClass,
    props.overlayClass,
])

const optionClasses = (row: unknown, index: number) => {
    const selected = isSelected(row)
    const disabled = isOptionDisabled(row, fields.value)
    const isFocused = focusedIndex.value === index

    return [
        "app-autocomplete-option relative flex items-center overflow-hidden whitespace-nowrap rounded px-3 py-2 transition-colors duration-200",
        disabled ? "app-autocomplete-option-disabled cursor-default opacity-60" : "cursor-pointer",
        selected
            ? isFocused
                ? "app-autocomplete-option-selected bg-[var(--app-accent-muted,#f3f4f6)] text-[var(--app-accent-deep,#1f2937)]"
                : "app-autocomplete-option-selected bg-[var(--app-accent-soft,#f9fafb)] text-[var(--app-accent-deep,#374151)]"
            : isFocused && !disabled
                ? "app-autocomplete-option-focus bg-slate-100 text-slate-800"
                : "text-slate-700",
    ]
}

const optionId = (index: number) => `${id}_${index}`

const focusedOptionId = computed(() => (focusedIndex.value === -1 ? undefined : optionId(focusedIndex.value)))

const groupLabelOf = (group: unknown) => resolveField(group, props.optionGroupLabel)

const labelOf = (option: unknown) => {
    const label = optionLabelOf(option, fields.value)

    return label === null || label === undefined ? "" : String(label)
}

const rowKeyOf = (row: unknown) => {
    if (props.dataKey) {
        return resolveField(row, props.dataKey)
    }

    return isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : labelOf(row)
}

const optionKeyOf = (row: unknown, index: number) => `${String(rowKeyOf(row))}_${index}`

const focusInput = () => {
    input.value?.focus({ preventScroll: true })
}

const setInputText = (text: string) => {
    if (props.multiple) {
        multipleText.value = text
    }
    if (input.value) {
        input.value.value = text
    }
}

const updateModel = (event: Event | null, value: unknown) => {
    currentValue.value = value
    emit("update:modelValue", value as Value | null)
    emit("change", { originalEvent: event, value: value as Value | null })
}

const scrollToIndex = (index: number) => {
    void nextTick(() => {
        if (index >= 0) {
            listContainer.value?.querySelector(`[id="${optionId(index)}"]`)?.scrollIntoView({ block: "nearest", inline: "nearest" })
        }
    })
}

const moveFocus = (index: number) => {
    if (index === -1 || index === focusedIndex.value) {
        return
    }
    focusedIndex.value = index
    scrollToIndex(index)
}

const show = () => {
    if (overlayVisible.value) {
        return
    }
    emit("before-show")
    dirty = true
    floating.raise()
    overlayVisible.value = true
    focusedIndex.value = props.autoOptionFocus ? firstSelectableIndex(visibleOptions.value, fields.value) : -1
    void nextTick(() => {
        floating.follow()
        emit("show")
    })
}

const hide = (focusAfter = false) => {
    if (!overlayVisible.value) {
        return
    }
    emit("before-hide")
    floating.release()
    overlayVisible.value = false
    focusedIndex.value = -1
    dirty = focusAfter
    if (focusAfter) {
        focusInput()
    }
    emit("hide")
}

defineExpose({ show, hide })

const cancelSearch = () => {
    if (searchTimer) {
        clearTimeout(searchTimer)
        searchTimer = null
    }
}

const search = (event: Event, query: string | null | undefined, source: "input" | "dropdown" | "focus") => {
    if (query === null || query === undefined) {
        return
    }
    if (source === "input" && query.trim().length === 0) {
        return
    }
    searching.value = true
    emit("complete", { originalEvent: event, query })
}

watch(() => props.suggestions, () => {
    if (!searching.value) {
        return
    }
    searching.value = false
    if (!props.showEmptyMessage && visibleOptions.value.length === 0) {
        hide(false)

        return
    }
    show()
    focusedIndex.value = props.autoOptionFocus ? firstSelectableIndex(visibleOptions.value, fields.value) : -1
    void nextTick(floating.place)
})

const onInput = (event: Event) => {
    cancelSearch()
    const query = typedTextOf(event)
    if (props.multiple) {
        multipleText.value = query
    } else {
        updateModel(event, query)
    }
    if (query.length === 0) {
        searching.value = false
        hide(false)
        emit("clear")

        return
    }
    if (!isCompletableQuery(query, props.minLength)) {
        searching.value = false
        hide(false)

        return
    }
    focusedIndex.value = -1
    searchTimer = setTimeout(() => {
        search(event, query, "input")
    }, props.delay)
}

const selectOption = (event: Event | null, option: unknown, hideAfter = true) => {
    if (props.multiple) {
        setInputText("")
        if (!isSelected(option)) {
            updateModel(event, [...chips.value, option])
        }
    } else {
        updateModel(event, option)
        setInputText(labelOf(option))
    }
    emit("item-select", { originalEvent: event, value: option })
    emit("option-select", { originalEvent: event, value: option })
    if (hideAfter) {
        hide(true)
    }
}

const onChange = (event: Event) => {
    if (!props.forceSelection || props.multiple) {
        return
    }
    const text = typedTextOf(event)
    const matched = matchingSuggestion(visibleOptions.value, text, fields.value, props.searchLocale)
    if (matched !== undefined) {
        if (!isSelected(matched)) {
            selectOption(event, matched, false)
        }

        return
    }
    setInputText("")
    emit("clear")
    updateModel(event, null)
}

const removeChip = (event: Event, index: number) => {
    event.stopPropagation()
    const removed = chips.value.at(index)
    updateModel(event, chips.value.filter((_, position) => position !== index))
    emit("item-unselect", { originalEvent: event, value: removed })
    emit("option-unselect", { originalEvent: event, value: removed })
    focusInput()
}

const onClear = (event: Event) => {
    event.stopPropagation()
    setInputText("")
    updateModel(event, props.multiple ? [] : null)
}

const onFocus = (event: FocusEvent) => {
    if (props.disabled) {
        return
    }
    if (!dirty && props.completeOnFocus) {
        search(event, typedTextOf(event), "focus")
    }
    dirty = true
    focused.value = true
    emit("focus", event)
}

const onBlur = (event: FocusEvent) => {
    dirty = false
    focused.value = false
    focusedIndex.value = -1
    emit("blur", event)
}

const onDropdownClick = (event: MouseEvent) => {
    let query: string | undefined
    if (overlayVisible.value) {
        hide(true)
    } else {
        focusInput()
        query = input.value?.value ?? ""
        search(event, props.dropdownMode === "blank" ? "" : query, "dropdown")
    }
    emit("dropdown-click", { originalEvent: event, query })
}

const isInsideDropdownOrList = (target: Element | null) =>
    target !== null && (target.closest("[data-autocomplete-dropdown]") !== null || overlay.value?.contains(target) === true)

const onContainerClick = (event: MouseEvent) => {
    if (props.disabled) {
        return
    }
    if (props.loading) {
        return
    }
    if (!isInsideDropdownOrList(event.target as Element | null)) {
        focusInput()
    }
}

const onEscape = (event: KeyboardEvent) => {
    if (!overlayVisible.value) {
        return
    }
    event.preventDefault()
    event.stopPropagation()
    hide(true)
}

const selectFocused = (event: KeyboardEvent, hideAfter = true) => {
    if (focusedIndex.value !== -1) {
        selectOption(event, visibleOptions.value.at(focusedIndex.value), hideAfter)
    }
}

const onArrowDownKey = (event: KeyboardEvent) => {
    if (!overlayVisible.value) {
        return
    }
    event.preventDefault()
    moveFocus(focusedIndex.value === -1 ? firstSelectableIndex(visibleOptions.value, fields.value) : nextSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
}

const onArrowUpKey = (event: KeyboardEvent) => {
    if (!overlayVisible.value) {
        return
    }
    event.preventDefault()
    if (event.altKey) {
        selectFocused(event)
        hide(false)

        return
    }
    moveFocus(focusedIndex.value === -1 ? lastSelectableIndex(visibleOptions.value, fields.value) : previousSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
}

const onEnterKey = (event: KeyboardEvent) => {
    if (!overlayVisible.value) {
        return
    }
    event.preventDefault()
    if (focusedIndex.value !== -1) {
        selectFocused(event)

        return
    }
    hide(false)
}

const onTabKey = (event: KeyboardEvent) => {
    selectFocused(event, false)
    hide(false)
}

const onBackspaceKey = (event: KeyboardEvent) => {
    if (!props.multiple || chips.value.length === 0 || multipleText.value) {
        return
    }
    const removed = chips.value.at(-1)
    updateModel(event, chips.value.slice(0, -1))
    emit("item-unselect", { originalEvent: event, value: removed })
    emit("option-unselect", { originalEvent: event, value: removed })
}

const clearOptionFocus = () => {
    focusedIndex.value = -1
}

const inputKeys = new Map([
    ["ArrowDown", onArrowDownKey],
    ["ArrowUp", onArrowUpKey],
    ["ArrowLeft", clearOptionFocus],
    ["ArrowRight", clearOptionFocus],
    ["Enter", onEnterKey],
    ["Escape", onEscape],
    ["Tab", onTabKey],
    ["Backspace", onBackspaceKey],
])

const onKeydown = (event: KeyboardEvent) => {
    if (props.disabled) {
        event.preventDefault()

        return
    }
    if (!event.isComposing) {
        inputKeys.get(event.key)?.(event)
    }
}

const focusPreviousChip = () => {
    focusedChipIndex.value = focusedChipIndex.value < 1 ? 0 : focusedChipIndex.value - 1
}

const focusNextChip = () => {
    focusedChipIndex.value++
    if (focusedChipIndex.value > chips.value.length - 1) {
        focusedChipIndex.value = -1
        focusInput()
    }
}

const removeFocusedChip = (event: KeyboardEvent) => {
    if (focusedChipIndex.value !== -1) {
        removeChip(event, focusedChipIndex.value)
    }
}

const chipKeys = new Map([
    ["ArrowLeft", focusPreviousChip],
    ["ArrowRight", focusNextChip],
    ["Backspace", removeFocusedChip],
])

const onChipsKeydown = (event: KeyboardEvent) => {
    if (props.disabled || event.target === input.value) {
        return
    }
    chipKeys.get(event.key)?.(event)
}

const onOptionClick = (event: MouseEvent, row: unknown) => {
    if (isOptionDisabled(row, fields.value)) {
        return
    }
    selectOption(event, row)
}

const onOverlayClick = (event: MouseEvent) => {
    const picked = optionRowAt(event, visibleOptions.value)
    if (picked) {
        onOptionClick(event, picked.row)
    }
}

const onRootKeydown = (event: KeyboardEvent) => {
    if (event.target === input.value) {
        onKeydown(event)
    }
}

const onOptionHover = (index: number) => {
    if (props.focusOnHover && focusedIndex.value !== index) {
        focusedIndex.value = index
    }
}

watch(() => props.disabled, (disabled) => {
    if (disabled) {
        hide(false)
    }
})

onBeforeUnmount(cancelSearch)
</script>

<template>
    <div ref="root" v-bind="{ ...attrs, ...sectionAttributes('root') }" :class="rootClasses" @click="onContainerClick" @keydown="onRootKeydown">
        <input
            v-if="!multiple"
            ref="input"
            :id="inputId ?? undefined"
            type="text"
            :name="name"
            :value="inputText"
            :placeholder="placeholder ?? undefined"
            :tabindex="disabled ? -1 : tabindex"
            :disabled="disabled"
            autocomplete="off"
            role="combobox"
            aria-autocomplete="list"
            aria-haspopup="listbox"
            :aria-label="ariaLabel ?? undefined"
            :aria-labelledby="ariaLabelledby ?? undefined"
            :aria-expanded="overlayVisible"
            :aria-controls="listId"
            :aria-activedescendant="focused && focusedOptionId ? focusedOptionId : undefined"
            :aria-invalid="invalid || undefined"
            :class="inputClasses"
            :style="inputStyle"
            v-bind="nestedPassThroughAttributes(pt?.pcInputText)"
            @focus="onFocus"
            @blur="onBlur"
            @input="onInput"
            @change="onChange"
        />
        <ul v-else :class="multipleClasses" tabindex="-1" @keydown="onChipsKeydown" @focusout="focusedChipIndex = -1">
            <li
                v-for="(option, index) in chips"
                :key="`${index}_${labelOf(option)}`"
                class="app-autocomplete-chip-item"
                :aria-selected="true"
                v-bind="sectionAttributes('chipItem')"
            >
                <slot name="chip" :value="asOption(option)" :index="index" :removeCallback="(event: Event) => removeChip(event, index)">
                    <span :class="['app-autocomplete-chip inline-flex items-center gap-2 rounded py-1 pl-3 pr-2', focusedChipIndex === index ? 'bg-slate-200 text-slate-800' : 'bg-slate-100 text-slate-800']">
                        <span class="app-autocomplete-chip-label">{{ labelOf(option) }}</span>
                        <button type="button" tabindex="-1" class="app-autocomplete-chip-remove flex cursor-pointer items-center" :aria-label="ctrans('Remove')" @click="removeChip($event, index)">
                            <FontAwesomeIcon :icon="faTimesCircle" class="text-sm" fixed-width aria-hidden="true" />
                        </button>
                    </span>
                </slot>
            </li>
            <li class="app-autocomplete-input-chip inline-flex min-w-16 flex-auto">
                <input
                    ref="input"
                    :id="inputId ?? undefined"
                    type="text"
                    :value="multipleText"
                    :placeholder="placeholder ?? undefined"
                    :tabindex="disabled ? -1 : tabindex"
                    :disabled="disabled"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-haspopup="listbox"
                    :aria-label="ariaLabel ?? undefined"
                    :aria-labelledby="ariaLabelledby ?? undefined"
                    :aria-expanded="overlayVisible"
                    :aria-controls="listId"
                    :aria-activedescendant="focused && focusedOptionId ? focusedOptionId : undefined"
                    :class="['w-full min-w-0 border-0 bg-transparent p-0 py-1 shadow-none outline-none ring-0 placeholder:text-slate-500 focus:ring-0', inputClass]"
                    :style="inputStyle"
                    @focus="onFocus"
                    @blur="onBlur"
                    @input="onInput"
                />
            </li>
        </ul>
        <button v-if="clearVisible" type="button" tabindex="-1" class="app-autocomplete-clear-icon absolute inset-y-0 flex items-center text-slate-400 hover:text-slate-500" :class="dropdown ? 'right-12' : 'right-3'" :aria-label="ctrans('Clear')" @click="onClear">
            <FontAwesomeIcon :icon="faTimes" class="text-sm" fixed-width aria-hidden="true" />
        </button>
        <span v-if="loading" class="app-autocomplete-loader pointer-events-none absolute inset-y-0 flex items-center text-slate-400" :class="dropdown ? 'right-12' : 'right-3'">
            <LoadingIcon />
        </span>
        <slot name="dropdown" :toggleCallback="onDropdownClick">
            <button
                v-if="dropdown"
                type="button"
                data-autocomplete-dropdown
                :class="[
                    'app-autocomplete-dropdown inline-flex shrink-0 items-center justify-center rounded-r-md border border-l-0 border-slate-300 bg-slate-100 text-slate-600 transition-colors duration-200 hover:bg-slate-200 disabled:cursor-default disabled:hover:bg-slate-100',
                    size === 'small' ? 'w-8' : size === 'large' ? 'w-12' : 'w-10',
                    dropdownClass,
                ]"
                :disabled="disabled"
                :aria-label="ctrans('Show options')"
                tabindex="-1"
                v-bind="sectionAttributes('dropdown')"
                @click="onDropdownClick"
            >
                <slot name="dropdownicon">
                    <FontAwesomeIcon :icon="faChevronDown" class="text-sm" fixed-width aria-hidden="true" />
                </slot>
            </button>
        </slot>
        <Teleport v-if="overlayVisible" :to="floating.teleportTarget.value" :disabled="floating.isInline()">
            <div
                ref="overlay"
                data-overlay="list"
                :class="overlayClasses"
                :style="[floating.overlayStyle.value, panelStyle, overlayStyle]"
                v-bind="sectionAttributes('overlay')"
                @click.stop="onOverlayClick"
                @keydown.esc="onEscape"
            >
                <slot name="header" :value="shownValue" :suggestions="shownOptions" />
                <div ref="listContainer" class="app-autocomplete-list-container min-h-0 overflow-auto" :style="{ maxHeight: scrollHeight }" v-bind="sectionAttributes('listContainer')">
                    <ul :id="listId" role="listbox" class="app-autocomplete-list m-0 flex list-none flex-col gap-0.5 p-1" v-bind="sectionAttributes('list')">
                        <template v-for="(row, index) in visibleOptions" :key="optionKeyOf(row, index)">
                            <li
                                v-if="isOptionGroupRow(row)"
                                :id="optionId(index)"
                                role="presentation"
                                class="app-autocomplete-option-group m-0 cursor-auto bg-transparent px-3 py-2 font-semibold text-slate-500"
                                v-bind="sectionAttributes('optionGroup')"
                            >
                                <slot name="optiongroup" :option="row.optionGroup" :index="index">{{ groupLabelOf(row.optionGroup) }}</slot>
                            </li>
                            <li
                                v-else
                                :id="optionId(index)"
                                role="option"
                                :data-option-index="index"
                                :class="optionClasses(row, index)"
                                :aria-label="labelOf(row)"
                                :aria-selected="isSelected(row)"
                                :aria-disabled="isOptionDisabled(row, fields)"
                                :data-p-selected="isSelected(row)"
                                :data-p-focused="focusedIndex === index"
                                :data-p-disabled="isOptionDisabled(row, fields)"
                                v-bind="sectionAttributes('option', { option: row, index, selected: isSelected(row), focused: focusedIndex === index })"
                                @mousedown.prevent
                                @mousemove="onOptionHover(index)"
                            >
                                <slot name="option" :option="asOption(row)" :index="index">{{ labelOf(row) }}</slot>
                            </li>
                        </template>
                        <li v-if="showEmptyMessage && visibleOptions.length === 0" role="option" aria-selected="false" aria-disabled="true" class="app-autocomplete-empty-message px-3 py-2" v-bind="sectionAttributes('emptyMessage')">
                            <slot name="empty">{{ emptySearchMessage || ctrans("No results found") }}</slot>
                        </li>
                    </ul>
                </div>
                <slot name="footer" :value="shownValue" :suggestions="shownOptions" />
            </div>
        </Teleport>
    </div>
</template>
