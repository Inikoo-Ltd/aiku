<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useAttrs, useId, watch, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faChevronDown, faSearch, faTimes, faTimesCircle } from "@far"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFloatingList } from "@/Composables/useFloatingList"
import {
    allOptionsOf,
    areAllSelected,
    firstSelectableIndex,
    isMultipleOptionDisabled,
    isOptionGroupRow,
    isOptionInSelection,
    isOverSelectedLabels,
    labelOfValue,
    lastSelectableIndex,
    multipleSelectionLabel,
    nestedPassThroughAttributes,
    nextSelectableIndex,
    optionLabelOf,
    optionValueOf,
    passThroughAttributes,
    previousSelectableIndex,
    resolveField,
    selectableOptionsOf,
    selectedValuesOf,
    toggleOptionValue,
    typeAheadIndex,
    virtualWindow,
    visibleOptionsOf,
    withoutValue,
    type FilterMatchMode,
    type OptionField,
    type SelectChangeEvent,
    type SelectFilterEvent,
    type SelectPassThrough,
} from "@/Composables/selectOptions"

defineOptions({ inheritAttrs: false })

const props = withDefaults(
    defineProps<{
        modelValue?: any[] | null
        options?: any[] | null
        optionLabel?: OptionField | null
        optionValue?: OptionField | null
        optionDisabled?: OptionField | null
        optionGroupLabel?: OptionField | null
        optionGroupChildren?: OptionField | null
        dataKey?: OptionField | null
        placeholder?: string | null
        display?: "comma" | "chip"
        maxSelectedLabels?: number | null
        selectedItemsLabel?: string | null
        selectionLimit?: number | null
        showToggleAll?: boolean
        filter?: boolean
        filterFields?: OptionField[] | null
        filterMatchMode?: FilterMatchMode
        filterLocale?: string
        filterPlaceholder?: string | null
        autoFilterFocus?: boolean
        resetFilterOnHide?: boolean
        resetFilterOnClear?: boolean
        showClear?: boolean
        disabled?: boolean
        invalid?: boolean
        loading?: boolean
        size?: "small" | "large" | null
        fluid?: boolean
        variant?: "filled" | "outlined" | null
        inputId?: string | null
        tabindex?: number
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        emptyMessage?: string | null
        emptyFilterMessage?: string | null
        labelClass?: unknown
        labelStyle?: StyleValue
        overlayClass?: unknown
        overlayStyle?: StyleValue
        panelClass?: unknown
        panelStyle?: StyleValue
        appendTo?: string | HTMLElement
        scrollHeight?: string
        virtualScrollerOptions?: { itemSize?: number } | null
        autoOptionFocus?: boolean
        focusOnHover?: boolean
        dropdownIcon?: string | null
        pt?: SelectPassThrough | null
    }>(),
    {
        modelValue: null,
        options: () => [],
        display: "comma",
        maxSelectedLabels: null,
        selectionLimit: null,
        showToggleAll: true,
        filterMatchMode: "contains",
        tabindex: 0,
        appendTo: "body",
        scrollHeight: "14rem",
        focusOnHover: true,
    },
)

const emit = defineEmits<{
    (e: "update:modelValue", value: any[]): void
    (e: "change", event: SelectChangeEvent): void
    (e: "filter", event: SelectFilterEvent): void
    (e: "focus", event: FocusEvent): void
    (e: "blur", event: FocusEvent): void
    (e: "before-show"): void
    (e: "before-hide"): void
    (e: "show"): void
    (e: "hide"): void
}>()

const attrs = useAttrs()
const id = useId()
const listId = `${id}_list`

const root = ref<HTMLElement | null>(null)
const trigger = ref<HTMLElement | null>(null)
const overlay = ref<HTMLElement | null>(null)
const listContainer = ref<HTMLElement | null>(null)
const filterInput = ref<HTMLInputElement | null>(null)

const currentValue = ref<any[] | null>(props.modelValue)
const overlayVisible = ref(false)
const focused = ref(false)
const focusedIndex = ref(-1)
const filterValue = ref<string | null>(null)
const scrollTop = ref(0)
const viewportHeight = ref(0)

let typedText = ""
let typedTimer: ReturnType<typeof setTimeout> | null = null
let labelElement: HTMLLabelElement | null = null

const floating = useFloatingList({
    anchor: root,
    overlay,
    appendTo: () => props.appendTo,
    onOutsidePress: () => hide(false),
})

watch(() => props.modelValue, (value) => {
    currentValue.value = value
})

const fields = computed(() => ({
    optionLabel: props.optionLabel,
    optionValue: props.optionValue,
    optionDisabled: props.optionDisabled,
    optionGroupLabel: props.optionGroupLabel,
    optionGroupChildren: props.optionGroupChildren,
    dataKey: props.dataKey,
}))

const visibleOptions = computed(() =>
    visibleOptionsOf({
        options: props.options,
        filter: filterValue.value,
        filterFields: props.filterFields,
        filterMatchMode: props.filterMatchMode,
        filterLocale: props.filterLocale,
        ...fields.value,
    }),
)

const allOptions = computed(() => allOptionsOf(props.options, fields.value))

const selectedValues = computed(() => selectedValuesOf(currentValue.value))

const hasValues = computed(() => selectedValues.value.length > 0)

const label = computed(() => multipleSelectionLabel(selectedValues.value, allOptions.value, fields.value, props.maxSelectedLabels, props.selectedItemsLabel))

const showsChips = computed(() => props.display === "chip" && hasValues.value && !isOverSelectedLabels(selectedValues.value, props.maxSelectedLabels))

const showsToggleAll = computed(() => props.showToggleAll && !props.selectionLimit)

const allSelected = computed(() => areAllSelected(visibleOptions.value, selectedValues.value, fields.value))

const clearVisible = computed(() => props.showClear && hasValues.value && (props.options?.length ?? 0) > 0 && !props.disabled && !props.loading)

const itemSize = computed(() => props.virtualScrollerOptions?.itemSize ?? null)

const shownWindow = computed(() =>
    itemSize.value ? virtualWindow(visibleOptions.value.length, itemSize.value, scrollTop.value, viewportHeight.value || 400) : null,
)

const shownRows = computed(() => {
    const window = shownWindow.value
    const rows = window ? visibleOptions.value.slice(window.first, window.last) : visibleOptions.value

    return rows.map((row, position) => ({ row, index: (window?.first ?? 0) + position }))
})

const sectionAttributes = (section: keyof SelectPassThrough, context?: Record<string, unknown>) => passThroughAttributes(props.pt?.[section], context)

const listContainerAttributes = computed(() => {
    const { onScroll, ...rest } = sectionAttributes("listContainer") as { onScroll?: (event: Event) => void }

    return { rest, onScroll }
})

const sizeClass = computed(() => {
    if (props.size === "small") {
        return "px-2.5 py-1.5 text-sm"
    }
    if (props.size === "large") {
        return "px-3.5 py-2.5 text-lg"
    }

    return "px-3 py-2 text-base"
})

const iconSizeClass = computed(() => (props.size === "small" ? "text-sm" : props.size === "large" ? "text-lg" : "text-base"))

const rootClasses = computed(() => [
    "app-multiselect relative select-none rounded-md border shadow-sm transition-colors duration-200",
    props.fluid ? "flex w-full" : "inline-flex",
    props.display === "chip" && "app-multiselect-display-chip",
    props.disabled ? "app-multiselect-disabled cursor-default bg-slate-200" : props.variant === "filled" ? "cursor-pointer bg-slate-50" : "cursor-pointer bg-white",
    props.invalid
        ? "app-multiselect-invalid border-red-400"
        : focused.value || overlayVisible.value
            ? "border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
            : props.disabled ? "border-slate-300" : "border-slate-300 hover:border-slate-400",
    { "app-multiselect-open": overlayVisible.value, "app-multiselect-focus": focused.value },
])

const labelClasses = computed(() => [
    "app-multiselect-label overflow-hidden text-ellipsis whitespace-nowrap",
    props.disabled ? "cursor-default" : "cursor-pointer",
    showsChips.value ? "flex items-center gap-1 px-1.5 py-1" : sizeClass.value,
    showsChips.value && props.size === "small" && "text-sm",
    showsChips.value && props.size === "large" && "text-lg",
    !hasValues.value
        ? props.invalid ? "app-multiselect-placeholder text-red-600" : "app-multiselect-placeholder text-slate-500"
        : props.disabled ? "text-slate-500" : "text-slate-700",
    props.labelClass,
])

const overlayClasses = computed(() => [
    "app-multiselect-overlay flex flex-col overflow-hidden rounded-md border border-slate-200 bg-white text-slate-700 shadow-md",
    floating.positionClass.value,
    props.panelClass,
    props.overlayClass,
])

const checkboxClasses = (checked: boolean, disabled = false) => [
    "app-multiselect-checkbox flex size-5 shrink-0 items-center justify-center rounded border transition-colors duration-200",
    checked
        ? "border-[var(--app-accent,var(--theme-color-0,#4b5563))] bg-[var(--app-accent,var(--theme-color-0,#4b5563))] text-[var(--app-accent-text,#ffffff)]"
        : "border-slate-300 bg-white",
    disabled && "opacity-60",
]

const optionClasses = (row: any, index: number) => {
    const isSelected = isOptionInSelection(row, selectedValues.value, fields.value)
    const isDisabled = isMultipleOptionDisabled(row, selectedValues.value, fields.value, props.selectionLimit)
    const isFocused = focusedIndex.value === index

    return [
        "app-multiselect-option relative flex items-center gap-2 overflow-hidden whitespace-nowrap rounded px-3 py-2 transition-colors duration-200",
        isDisabled ? "app-multiselect-option-disabled cursor-default opacity-60" : "cursor-pointer",
        isSelected
            ? isFocused
                ? "app-multiselect-option-selected bg-[var(--app-accent-muted,#f3f4f6)] text-[var(--app-accent-deep,#1f2937)]"
                : "app-multiselect-option-selected bg-[var(--app-accent-soft,#f9fafb)] text-[var(--app-accent-deep,#374151)]"
            : isFocused && !isDisabled
                ? "app-multiselect-option-focus bg-slate-100 text-slate-800"
                : "text-slate-700",
    ]
}

const optionId = (index: number) => `${id}_${index}`

const focusedOptionId = computed(() => (focusedIndex.value === -1 ? undefined : optionId(focusedIndex.value)))

const isSelected = (row: any) => isOptionInSelection(row, selectedValues.value, fields.value)

const isDisabled = (row: any) => isMultipleOptionDisabled(row, selectedValues.value, fields.value, props.selectionLimit)

const optionContext = (row: any, index: number) => ({
    option: row,
    index,
    selected: isSelected(row),
    focused: focusedIndex.value === index,
    disabled: isDisabled(row),
})

const groupLabelOf = (group: any) => resolveField(group, props.optionGroupLabel)

const optionKeyOf = (row: any, index: number) => `${props.dataKey ? resolveField(row, props.dataKey) : isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : optionLabelOf(row, fields.value)}_${index}`

const chipKeyOf = (value: any, index: number) => `chip-${props.optionValue ? value : labelOfValue(value, allOptions.value, fields.value)}_${index}`

const updateModel = (event: Event | null, value: any[]) => {
    currentValue.value = value
    emit("update:modelValue", value)
    emit("change", { originalEvent: event, value })
}

const focusTrigger = () => trigger.value?.focus({ preventScroll: true })

const scrollToIndex = (index: number) => {
    nextTick(() => {
        const container = listContainer.value
        if (!container || index < 0) {
            return
        }
        if (itemSize.value) {
            const top = index * itemSize.value
            if (top < container.scrollTop) {
                container.scrollTop = top
            } else if (top + itemSize.value > container.scrollTop + container.clientHeight) {
                container.scrollTop = top + itemSize.value - container.clientHeight
            }

            return
        }
        container.querySelector(`[id="${optionId(index)}"]`)?.scrollIntoView({ block: "nearest", inline: "nearest" })
    })
}

const moveFocus = (index: number) => {
    if (index === -1 || index === focusedIndex.value) {
        return
    }
    focusedIndex.value = index
    scrollToIndex(index)
}

const firstSelectedIndex = () => visibleOptions.value.findIndex((row) => !isOptionGroupRow(row) && isSelected(row))

const firstFocusIndex = () => {
    const selected = firstSelectedIndex()

    return selected === -1 ? firstSelectableIndex(visibleOptions.value, fields.value) : selected
}

const show = (focusAfter = false) => {
    if (overlayVisible.value || props.disabled) {
        return
    }
    emit("before-show")
    floating.raise()
    overlayVisible.value = true
    focusedIndex.value = props.autoOptionFocus ? firstFocusIndex() : firstSelectedIndex()
    if (focusAfter) {
        focusTrigger()
    }
    nextTick(() => {
        floating.follow()
        viewportHeight.value = listContainer.value?.clientHeight ?? 0
        scrollToIndex(focusedIndex.value)
        if (props.filter && props.autoFilterFocus) {
            filterInput.value?.focus({ preventScroll: true })
        }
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
    typedText = ""
    scrollTop.value = 0
    if (props.resetFilterOnHide) {
        filterValue.value = null
    }
    if (focusAfter) {
        focusTrigger()
    }
    emit("hide")
}

defineExpose({ show, hide })

const toggleOption = (event: Event | null, row: any) => {
    if (props.disabled || isDisabled(row)) {
        return
    }
    updateModel(event, toggleOptionValue(selectedValues.value, row, fields.value))
}

const selectVisible = (event: Event) =>
    updateModel(event, selectableOptionsOf(visibleOptions.value, selectedValues.value, fields.value).map((row) => optionValueOf(row, fields.value)))

const onToggleAll = (event: Event) => {
    if (props.disabled) {
        return
    }
    if (allSelected.value) {
        updateModel(event, [])

        return
    }
    selectVisible(event)
}

const removeValue = (event: Event, value: any) => {
    event.stopPropagation()
    updateModel(event, withoutValue(selectedValues.value, value, fields.value))
}

const onContainerClick = (event: MouseEvent) => {
    if (props.disabled || props.loading) {
        return
    }
    const target = event.target as Element | null
    if (target?.closest("[data-select-clear]") || target?.closest("[data-chip-remove]") || (overlay.value && overlay.value.contains(target))) {
        return
    }
    if (overlayVisible.value) {
        hide(true)
    } else {
        show(true)
    }
}

const onClear = (event: Event) => {
    event.stopPropagation()
    updateModel(event, [])
    if (props.resetFilterOnClear) {
        filterValue.value = null
    }
}

const onFocus = (event: FocusEvent) => {
    if (props.disabled) {
        return
    }
    focused.value = true
    emit("focus", event)
}

const onBlur = (event: FocusEvent) => {
    focused.value = false
    emit("blur", event)
}

const searchByTyping = (key: string) => {
    typedText += key
    const index = typeAheadIndex(visibleOptions.value, typedText, fields.value, props.filterLocale)
    moveFocus(index === -1 && focusedIndex.value === -1 ? firstFocusIndex() : index)
    if (typedTimer) {
        clearTimeout(typedTimer)
    }
    typedTimer = setTimeout(() => {
        typedText = ""
        typedTimer = null
    }, 500)
}

const isPrintable = (event: KeyboardEvent) => event.key.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey

const setFilter = (event: Event, value: string) => {
    filterValue.value = value
    focusedIndex.value = -1
    scrollTop.value = 0
    if (listContainer.value) {
        listContainer.value.scrollTop = 0
    }
    emit("filter", { originalEvent: event, value })
}

const onArrowDown = (event: KeyboardEvent) => {
    event.preventDefault()
    if (!overlayVisible.value) {
        show()

        return
    }
    moveFocus(focusedIndex.value === -1 ? firstFocusIndex() : nextSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
}

const onArrowUp = (event: KeyboardEvent, insideFilter: boolean) => {
    event.preventDefault()
    if (event.altKey && !insideFilter) {
        hide(true)

        return
    }
    moveFocus(focusedIndex.value === -1 ? lastSelectableIndex(visibleOptions.value, fields.value) : previousSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
    show()
}

const onEnter = (event: KeyboardEvent) => {
    event.preventDefault()
    if (!overlayVisible.value) {
        show()

        return
    }
    if (focusedIndex.value !== -1) {
        toggleOption(event, visibleOptions.value[focusedIndex.value])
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

const onTriggerKeydown = (event: KeyboardEvent) => {
    if (props.disabled) {
        event.preventDefault()

        return
    }
    switch (event.key) {
        case "ArrowDown":
            onArrowDown(event)
            break
        case "ArrowUp":
            onArrowUp(event, false)
            break
        case "Home":
            event.preventDefault()
            moveFocus(firstSelectableIndex(visibleOptions.value, fields.value))
            show()
            break
        case "End":
            event.preventDefault()
            moveFocus(lastSelectableIndex(visibleOptions.value, fields.value))
            show()
            break
        case "PageUp":
            event.preventDefault()
            scrollToIndex(0)
            break
        case "PageDown":
            event.preventDefault()
            scrollToIndex(visibleOptions.value.length - 1)
            break
        case "Enter":
        case " ":
            onEnter(event)
            break
        case "Escape":
            onEscape(event)
            break
        case "Tab":
            hide(false)
            break
        default:
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "a") {
                event.preventDefault()
                selectVisible(event)
                break
            }
            if (!isPrintable(event)) {
                break
            }
            event.preventDefault()
            if (props.filter) {
                show()
                setFilter(event, event.key)
                nextTick(() => filterInput.value?.focus({ preventScroll: true }))
                break
            }
            show()
            searchByTyping(event.key)
    }
}

const onFilterKeydown = (event: KeyboardEvent) => {
    if (event.isComposing) {
        return
    }
    switch (event.key) {
        case "ArrowDown":
            onArrowDown(event)
            break
        case "ArrowUp":
            onArrowUp(event, true)
            break
        case "Enter":
            onEnter(event)
            break
        case "Escape":
            onEscape(event)
            break
        case "Tab":
            hide(true)
            break
    }
}

const onFilterInput = (event: Event) => setFilter(event, (event.target as HTMLInputElement).value)

const onOptionHover = (index: number) => {
    if (props.focusOnHover && focusedIndex.value !== index) {
        focusedIndex.value = index
    }
}

const onListScroll = (event: Event) => {
    scrollTop.value = (event.target as HTMLElement).scrollTop
    viewportHeight.value = (event.target as HTMLElement).clientHeight
    listContainerAttributes.value.onScroll?.(event)
}

const focusFromLabel = () => focusTrigger()

const bindLabel = () => {
    labelElement?.removeEventListener("click", focusFromLabel)
    labelElement = props.inputId ? document.querySelector<HTMLLabelElement>(`label[for="${CSS.escape(props.inputId)}"]`) : null
    labelElement?.addEventListener("click", focusFromLabel)
}

watch(() => props.inputId, () => nextTick(bindLabel))

watch(() => props.disabled, (disabled) => {
    if (disabled) {
        hide(false)
    }
})

watch([visibleOptions, currentValue], () => {
    if (overlayVisible.value) {
        nextTick(floating.place)
    }
})

onMounted(bindLabel)

onBeforeUnmount(() => {
    labelElement?.removeEventListener("click", focusFromLabel)
    if (typedTimer) {
        clearTimeout(typedTimer)
    }
})
</script>

<template>
    <div ref="root" v-bind="{ ...attrs, ...sectionAttributes('root') }" :class="rootClasses" :data-p-disabled="disabled || undefined" @click="onContainerClick">
        <div
            ref="trigger"
            :id="inputId ?? undefined"
            class="app-multiselect-label-container w-[1%] flex-auto overflow-hidden outline-none"
            :tabindex="disabled ? -1 : tabindex"
            role="combobox"
            aria-haspopup="listbox"
            :aria-label="ariaLabel ?? undefined"
            :aria-labelledby="ariaLabelledby ?? undefined"
            :aria-expanded="overlayVisible"
            :aria-controls="listId"
            :aria-activedescendant="focused && focusedOptionId ? focusedOptionId : undefined"
            :aria-invalid="invalid || undefined"
            :aria-disabled="disabled"
            v-bind="sectionAttributes('labelContainer')"
            @focus="onFocus"
            @blur="onBlur"
            @keydown="onTriggerKeydown"
        >
            <div :class="labelClasses" :style="labelStyle" v-bind="sectionAttributes('label')">
                <slot name="value" :value="currentValue" :placeholder="placeholder">
                    <template v-if="showsChips">
                        <span v-for="(value, index) in selectedValues" :key="chipKeyOf(value, index)" class="app-multiselect-chip-item" v-bind="sectionAttributes('chipItem')">
                            <slot name="chip" :value="value" :removeCallback="(event: Event) => removeValue(event, value)">
                                <span class="app-multiselect-chip inline-flex items-center gap-2 rounded bg-slate-100 py-1 pl-3 pr-2 text-slate-800">
                                    <span class="app-multiselect-chip-label">{{ labelOfValue(value, allOptions, fields) }}</span>
                                    <span data-chip-remove class="app-multiselect-chip-remove flex cursor-pointer items-center text-slate-800" :aria-label="ctrans('Remove')" @click="removeValue($event, value)">
                                        <FontAwesomeIcon :icon="faTimesCircle" class="text-sm" fixed-width aria-hidden="true" />
                                    </span>
                                </span>
                            </slot>
                        </span>
                    </template>
                    <template v-else>{{ hasValues ? label || "\u00A0" : placeholder || "\u00A0" }}</template>
                </slot>
            </div>
        </div>
        <slot v-if="clearVisible" name="clearicon" class="app-multiselect-clear-icon" :clearCallback="onClear">
            <span data-select-clear class="app-multiselect-clear-icon flex items-center self-center text-slate-400 hover:text-slate-500" v-bind="sectionAttributes('clearIcon')" @click="onClear">
                <FontAwesomeIcon :icon="faTimes" :class="iconSizeClass" fixed-width aria-hidden="true" />
            </span>
        </slot>
        <div class="app-multiselect-dropdown flex w-10 shrink-0 items-center justify-center rounded-r-md text-slate-400" v-bind="sectionAttributes('dropdown')">
            <slot v-if="loading" name="loadingicon" class="app-multiselect-loading-icon">
                <LoadingIcon :class="iconSizeClass" />
            </slot>
            <slot v-else name="dropdownicon" class="app-multiselect-dropdown-icon">
                <span v-if="dropdownIcon" :class="['app-multiselect-dropdown-icon', dropdownIcon]" aria-hidden="true" />
                <FontAwesomeIcon v-else :icon="faChevronDown" :class="['app-multiselect-dropdown-icon', iconSizeClass]" fixed-width aria-hidden="true" />
            </slot>
        </div>
        <Teleport v-if="overlayVisible" :to="floating.teleportTarget.value" :disabled="floating.isInline()">
            <div
                ref="overlay"
                data-overlay="list"
                :class="overlayClasses"
                :style="[floating.overlayStyle.value, panelStyle, overlayStyle]"
                v-bind="sectionAttributes('overlay')"
                @click.stop
                @keydown.esc="onEscape"
            >
                <slot name="header" :value="currentValue" :options="visibleOptions" />
                <div v-if="showsToggleAll || filter" class="app-multiselect-header flex items-center gap-2 px-4 pb-1 pt-2" v-bind="sectionAttributes('header')">
                    <span
                        v-if="showsToggleAll"
                        role="checkbox"
                        tabindex="0"
                        :aria-checked="allSelected"
                        :aria-label="ctrans('Select all')"
                        :class="[checkboxClasses(allSelected, disabled), disabled ? 'cursor-default' : 'cursor-pointer']"
                        @mousedown.prevent
                        @click="onToggleAll"
                        @keydown.enter.prevent="onToggleAll"
                        @keydown.space.prevent="onToggleAll"
                    >
                        <FontAwesomeIcon v-if="allSelected" :icon="faCheck" class="text-xs" fixed-width aria-hidden="true" />
                    </span>
                    <div v-if="filter" class="relative flex-auto">
                        <input
                            ref="filterInput"
                            type="text"
                            role="searchbox"
                            autocomplete="off"
                            :value="filterValue ?? ''"
                            :placeholder="filterPlaceholder ?? undefined"
                            :aria-controls="listId"
                            :aria-activedescendant="focusedOptionId"
                            class="app-multiselect-filter w-full rounded-md border border-slate-300 bg-white px-3 py-2 pr-10 text-base text-slate-700 shadow-sm outline-none transition-colors duration-200 placeholder:text-slate-500 hover:border-slate-400 focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
                            v-bind="nestedPassThroughAttributes(pt?.pcFilter)"
                            @input="onFilterInput"
                            @keydown="onFilterKeydown"
                            @blur="focusedIndex = -1"
                        />
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-slate-400">
                            <slot name="filtericon">
                                <FontAwesomeIcon :icon="faSearch" class="text-sm" fixed-width aria-hidden="true" />
                            </slot>
                        </span>
                    </div>
                </div>
                <div
                    ref="listContainer"
                    class="app-multiselect-list-container min-h-0 overflow-auto"
                    :style="{ maxHeight: scrollHeight }"
                    v-bind="listContainerAttributes.rest"
                    @scroll="onListScroll"
                >
                    <div :style="shownWindow ? { height: `${shownWindow.total}px`, position: 'relative' } : undefined">
                        <ul
                            :id="listId"
                            role="listbox"
                            aria-multiselectable="true"
                            class="app-multiselect-list m-0 flex list-none flex-col gap-0.5 p-1"
                            :style="shownWindow ? { transform: `translateY(${shownWindow.offset}px)` } : undefined"
                            v-bind="sectionAttributes('list')"
                        >
                            <template v-for="{ row, index } in shownRows" :key="optionKeyOf(row, index)">
                                <li
                                    v-if="isOptionGroupRow(row)"
                                    :id="optionId(index)"
                                    role="option"
                                    class="app-multiselect-option-group m-0 cursor-auto bg-transparent px-3 py-2 font-semibold text-slate-500"
                                    :style="itemSize ? { height: `${itemSize}px` } : undefined"
                                    v-bind="sectionAttributes('optionGroup')"
                                >
                                    <slot name="optiongroup" :option="row.optionGroup" :index="index">
                                        <span class="app-multiselect-option-group-label">{{ groupLabelOf(row.optionGroup) }}</span>
                                    </slot>
                                </li>
                                <li
                                    v-else
                                    :id="optionId(index)"
                                    role="option"
                                    :class="optionClasses(row, index)"
                                    :style="itemSize ? { height: `${itemSize}px` } : undefined"
                                    :aria-label="String(optionLabelOf(row, fields) ?? '')"
                                    :aria-selected="isSelected(row)"
                                    :aria-disabled="isDisabled(row)"
                                    :data-p-selected="isSelected(row)"
                                    :data-p-focused="focusedIndex === index"
                                    :data-p-disabled="isDisabled(row)"
                                    v-bind="sectionAttributes('option', optionContext(row, index))"
                                    @mousedown.prevent
                                    @click.stop="toggleOption($event, row); focusedIndex = index"
                                    @mousemove="onOptionHover(index)"
                                >
                                    <span :class="checkboxClasses(isSelected(row), isDisabled(row))" aria-hidden="true">
                                        <FontAwesomeIcon v-if="isSelected(row)" :icon="faCheck" class="text-xs" fixed-width />
                                    </span>
                                    <slot name="option" :option="row" :selected="isSelected(row)" :index="index">
                                        <span class="app-multiselect-option-label">{{ optionLabelOf(row, fields) }}</span>
                                    </slot>
                                </li>
                            </template>
                            <li v-if="filterValue && visibleOptions.length === 0" role="option" class="app-multiselect-empty-message px-3 py-2" v-bind="sectionAttributes('emptyMessage')">
                                <slot name="emptyfilter">{{ emptyFilterMessage || ctrans("No results found") }}</slot>
                            </li>
                            <li v-else-if="!options || options.length === 0" role="option" class="app-multiselect-empty-message px-3 py-2" v-bind="sectionAttributes('emptyMessage')">
                                <slot name="empty">{{ emptyMessage || ctrans("No available options") }}</slot>
                            </li>
                        </ul>
                    </div>
                </div>
                <slot name="footer" :value="currentValue" :options="visibleOptions" />
            </div>
        </Teleport>
    </div>
</template>
