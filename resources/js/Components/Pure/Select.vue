<script setup lang="ts" generic="Value extends NonNullable<unknown>, Option extends NonNullable<unknown>">
import { computed, useAttrs, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faChevronDown, faSearch, faTimes } from "@far"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useSelectList, type SelectListBehaviour } from "@/Composables/useSelectList"
import {
    allOptionsOf,
    firstSelectableIndex,
    isOptionDisabled,
    isOptionGroupRow,
    isOptionSelected,
    lastSelectableIndex,
    nestedPassThroughAttributes,
    optionLabelOf,
    optionValueOf,
    selectedIndexOf,
    selectedOptionOf,
    type FilterMatchMode,
    type OptionField,
    type OptionFieldSetting,
    type SelectChangeEvent,
    type SelectFilterEvent,
    type SelectPassThroughSetting,
} from "@/Composables/selectOptions"

defineOptions({ inheritAttrs: false })

const props = withDefaults(
    defineProps<{
        modelValue?: Value | null
        options?: Option[] | null
        optionLabel?: OptionFieldSetting<Option>
        optionValue?: OptionFieldSetting<Option>
        optionDisabled?: OptionFieldSetting<Option>
        optionGroupLabel?: OptionFieldSetting<Option>
        optionGroupChildren?: OptionFieldSetting<Option>
        dataKey?: OptionFieldSetting<Option>
        placeholder?: string | null
        filter?: boolean
        filterFields?: OptionField<Option>[] | null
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
        name?: string
        tabindex?: number
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        emptyMessage?: string | null
        emptyFilterMessage?: string | null
        labelClass?: unknown
        labelStyle?: StyleValue
        inputClass?: unknown
        inputStyle?: StyleValue
        overlayClass?: unknown
        overlayStyle?: StyleValue
        panelClass?: unknown
        panelStyle?: StyleValue
        appendTo?: string | HTMLElement
        scrollHeight?: string
        virtualScrollerOptions?: { itemSize?: number } | null
        checkmark?: boolean
        highlightOnSelect?: boolean
        autoOptionFocus?: boolean
        focusOnHover?: boolean
        dropdownIcon?: string | null
        pt?: SelectPassThroughSetting
    }>(),
    {
        modelValue: null,
        options: () => [],
        filterMatchMode: "contains",
        tabindex: 0,
        appendTo: "body",
        scrollHeight: "14rem",
        highlightOnSelect: true,
        focusOnHover: true,
    },
)

const emit = defineEmits<{
    "update:modelValue": [value: Value | null]
    change: [event: SelectChangeEvent<Value | null>]
    filter: [event: SelectFilterEvent]
    focus: [event: FocusEvent]
    blur: [event: FocusEvent]
    "before-show": []
    "before-hide": []
    show: []
    hide: []
}>()

const attrs = useAttrs()

const selectedIndex = (): number => selectedIndexOf(visibleOptions.value, currentValue.value, fields.value)

const selectOption = (event: Event | null, option: unknown, hideAfter = true) => {
    updateModel(event, optionValueOf(option, fields.value) as Value)
    if (hideAfter) {
        hide(true)
    }
}

const list = useSelectList<Value | null>(props, emit, (): SelectListBehaviour<Value | null> => ({
    emptyValue: () => null,
    focusIndexOnShow: selectedIndex,
    firstFocusIndex: () => {
        const selected = selectedIndex()

        return selected === -1 ? firstSelectableIndex(visibleOptions.value, fields.value) : selected
    },
    lastFocusIndex: () => {
        const selected = selectedIndex()

        return selected === -1 ? lastSelectableIndex(visibleOptions.value, fields.value) : selected
    },
    pickFocused: (event, row) => {
        selectOption(event, row)
    },
    onAltArrowUp: (event, index) => {
        if (index !== -1) {
            selectOption(event, visibleOptions.value.at(index))
        }
    },
    hideOnEnterWithoutFocus: true,
    onTab: (event) => {
        if (!overlayVisible.value) {
            return
        }
        if (focusedIndex.value !== -1) {
            selectOption(event, visibleOptions.value.at(focusedIndex.value), false)
        }
        hide(false)
    },
}))

const { listId, root, trigger, overlay, listContainer, filterInput } = list
const { currentValue, overlayVisible, focused, focusedIndex, filterValue, fields, visibleOptions } = list
const { floating, itemSize, shownWindow, shownRows, sectionAttributes, listContainerAttributes, sizeClass, iconSizeClass } = list
const { optionId, focusedOptionId, groupLabelOf, optionKeyOf, updateModel, hide } = list
const { onContainerClick, onClear, onFocus, onBlur, onEscape, onRootKeydown, optionAt, onFilterKeydown, onFilterInput, onOptionHover, onListScroll } = list

const onOverlayClick = (event: MouseEvent) => {
    const picked = optionAt(event)
    if (picked) {
        onOptionClick(event, picked.row)
    }
}

const shownValue = computed(() => currentValue.value as Value | null)

const shownOptions = computed(() => visibleOptions.value as Option[])

const asOption = (row: unknown) => row as Option

const selectedOption = computed(() => selectedOptionOf(allOptionsOf(props.options, fields.value), currentValue.value, fields.value))

const selectedLabel = computed(() => (selectedOption.value === undefined ? null : optionLabelOf(selectedOption.value, fields.value)))

const showsPlaceholder = computed(() => selectedOption.value === undefined)

const clearVisible = computed(() => props.showClear && currentValue.value !== null && currentValue.value !== undefined && !props.disabled && !props.loading)

const filterAttributes = computed(() => nestedPassThroughAttributes(props.pt?.pcFilter))

const rootClasses = computed(() => [
    "app-select relative select-none rounded-md border shadow-sm transition-colors duration-200",
    props.fluid ? "flex w-full" : "inline-flex",
    props.disabled ? "app-select-disabled cursor-default bg-slate-200" : props.variant === "filled" ? "cursor-pointer bg-slate-50" : "cursor-pointer bg-white",
    props.invalid
        ? "app-select-invalid border-red-400"
        : focused.value || overlayVisible.value
            ? "border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
            : props.disabled ? "border-slate-300" : "border-slate-300 hover:border-slate-400",
    { "app-select-open": overlayVisible.value, "app-select-focus": focused.value },
])

const labelClasses = computed(() => [
    "app-select-label block w-[1%] flex-auto overflow-hidden text-ellipsis whitespace-nowrap bg-transparent outline-none",
    props.disabled ? "cursor-default" : "cursor-pointer",
    sizeClass.value,
    showsPlaceholder.value
        ? props.invalid ? "app-select-placeholder text-red-600" : "app-select-placeholder text-slate-500"
        : props.disabled ? "text-slate-500" : "text-slate-700",
    props.inputClass,
    props.labelClass,
])

const overlayClasses = computed(() => [
    "app-select-overlay overflow-hidden rounded-md border border-slate-200 bg-white text-slate-700 shadow-md",
    floating.positionClass.value,
    props.panelClass,
    props.overlayClass,
])

const optionClasses = (row: unknown, index: number) => {
    const isSelected = props.highlightOnSelect && !props.checkmark && isOptionSelected(row, currentValue.value, fields.value)
    const isDisabled = isOptionDisabled(row, fields.value)
    const isFocused = focusedIndex.value === index

    return [
        "app-select-option relative flex items-center overflow-hidden whitespace-nowrap rounded px-3 py-2 transition-colors duration-200",
        isDisabled ? "app-select-option-disabled cursor-default opacity-60" : "cursor-pointer",
        isSelected
            ? isFocused
                ? "app-select-option-selected bg-[var(--app-accent-muted,#f3f4f6)] text-[var(--app-accent-deep,#1f2937)]"
                : "app-select-option-selected bg-[var(--app-accent-soft,#f9fafb)] text-[var(--app-accent-deep,#374151)]"
            : isFocused && !isDisabled
                ? "app-select-option-focus bg-slate-100 text-slate-800"
                : "text-slate-700",
    ]
}

const optionContext = (row: unknown, index: number) => ({
    option: row,
    index,
    selected: isOptionSelected(row, currentValue.value, fields.value),
    focused: focusedIndex.value === index,
    disabled: isOptionDisabled(row, fields.value),
})

const ariaSetSize = computed(() => visibleOptions.value.filter((row) => !isOptionGroupRow(row)).length)

const onOptionClick = (event: MouseEvent, row: unknown) => {
    if (isOptionDisabled(row, fields.value)) {
        return
    }
    selectOption(event, row)
}
</script>

<template>
    <div ref="root" v-bind="{ ...attrs, ...sectionAttributes('root') }" :class="rootClasses" :data-p-disabled="disabled || undefined" @click="onContainerClick" @keydown="onRootKeydown">
        <span
            ref="trigger"
            :id="inputId ?? undefined"
            :class="labelClasses"
            :style="[inputStyle, labelStyle]"
            :tabindex="disabled ? -1 : tabindex"
            role="combobox"
            aria-haspopup="listbox"
            :aria-label="ariaLabel ?? (showsPlaceholder ? undefined : String(selectedLabel ?? ''))"
            :aria-labelledby="ariaLabelledby ?? undefined"
            :aria-expanded="overlayVisible"
            :aria-controls="listId"
            :aria-activedescendant="focused && focusedOptionId ? focusedOptionId : undefined"
            :aria-invalid="invalid || undefined"
            :aria-disabled="disabled"
            v-bind="sectionAttributes('label')"
            @focus="onFocus"
            @blur="onBlur"
        >
            <slot name="value" :value="shownValue" :placeholder="placeholder">{{ showsPlaceholder ? placeholder || "\u00A0" : selectedLabel ?? "\u00A0" }}</slot>
        </span>
        <slot v-if="clearVisible" name="clearicon" class="app-select-clear-icon" :clearCallback="onClear">
            <button type="button" tabindex="-1" data-select-clear class="app-select-clear-icon flex items-center self-center text-slate-400 hover:text-slate-500" :aria-label="ctrans('Clear')" v-bind="sectionAttributes('clearIcon')" @click="onClear">
                <FontAwesomeIcon :icon="faTimes" :class="iconSizeClass" fixed-width aria-hidden="true" />
            </button>
        </slot>
        <div class="app-select-dropdown flex w-10 shrink-0 items-center justify-center rounded-r-md text-slate-400" v-bind="sectionAttributes('dropdown')">
            <slot v-if="loading" name="loadingicon" class="app-select-loading-icon">
                <LoadingIcon :class="iconSizeClass" />
            </slot>
            <slot v-else name="dropdownicon" class="app-select-dropdown-icon">
                <span v-if="dropdownIcon" :class="['app-select-dropdown-icon', dropdownIcon]" aria-hidden="true" />
                <FontAwesomeIcon v-else :icon="faChevronDown" :class="['app-select-dropdown-icon', iconSizeClass]" fixed-width aria-hidden="true" />
            </slot>
        </div>
        <Teleport v-if="overlayVisible" :to="floating.teleportTarget.value" :disabled="floating.isInline()">
            <div
                ref="overlay"
                data-overlay="list"
                :class="overlayClasses"
                :style="[floating.overlayStyle.value, panelStyle, overlayStyle]"
                class="flex flex-col"
                v-bind="sectionAttributes('overlay')"
                @click.stop="onOverlayClick"
                @keydown.esc="onEscape"
            >
                <slot name="header" :value="shownValue" :options="shownOptions" />
                <div v-if="filter" class="app-select-header px-4 pb-1 pt-2" v-bind="sectionAttributes('header')">
                    <div class="relative">
                        <input
                            ref="filterInput"
                            :id="`${listId}_filter`"
                            type="text"
                            role="searchbox"
                            autocomplete="off"
                            :value="filterValue ?? ''"
                            :placeholder="filterPlaceholder ?? undefined"
                            :aria-label="filterPlaceholder || ctrans('Search')"
                            :aria-controls="listId"
                            :aria-activedescendant="focusedOptionId"
                            class="app-select-filter w-full rounded-md border border-slate-300 bg-white px-3 py-2 pr-10 text-base text-slate-700 shadow-sm outline-none transition-colors duration-200 placeholder:text-slate-500 hover:border-slate-400 focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
                            v-bind="filterAttributes"
                            @input="onFilterInput"
                            @keydown="onFilterKeydown"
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
                    class="app-select-list-container min-h-0 overflow-auto"
                    :style="{ maxHeight: scrollHeight }"
                    v-bind="listContainerAttributes.rest"
                    @scroll="onListScroll"
                >
                    <div :style="shownWindow ? { height: `${shownWindow.total}px`, position: 'relative' } : undefined">
                        <ul
                            :id="listId"
                            role="listbox"
                            class="app-select-list m-0 flex list-none flex-col gap-0.5 p-1"
                            :style="shownWindow ? { transform: `translateY(${shownWindow.offset}px)` } : undefined"
                            v-bind="sectionAttributes('list')"
                        >
                            <template v-for="{ row, index } in shownRows" :key="optionKeyOf(row, index)">
                                <li
                                    v-if="isOptionGroupRow(row)"
                                    :id="optionId(index)"
                                    role="presentation"
                                    class="app-select-option-group m-0 cursor-auto bg-transparent px-3 py-2 font-semibold text-slate-500"
                                    :style="itemSize ? { height: `${itemSize}px` } : undefined"
                                    v-bind="sectionAttributes('optionGroup')"
                                >
                                    <slot name="optiongroup" :option="row.optionGroup" :index="index">
                                        <span class="app-select-option-group-label">{{ groupLabelOf(row.optionGroup) }}</span>
                                    </slot>
                                </li>
                                <li
                                    v-else
                                    :id="optionId(index)"
                                    role="option"
                                    :data-option-index="index"
                                    :class="optionClasses(row, index)"
                                    :style="itemSize ? { height: `${itemSize}px` } : undefined"
                                    :aria-label="String(optionLabelOf(row, fields) ?? '')"
                                    :aria-selected="isOptionSelected(row, currentValue, fields)"
                                    :aria-disabled="isOptionDisabled(row, fields)"
                                    :aria-setsize="ariaSetSize"
                                    :data-p-selected="isOptionSelected(row, currentValue, fields)"
                                    :data-p-focused="focusedIndex === index"
                                    :data-p-disabled="isOptionDisabled(row, fields)"
                                    v-bind="sectionAttributes('option', optionContext(row, index))"
                                    @mousedown.prevent
                                    @mousemove="onOptionHover(index)"
                                >
                                    <template v-if="checkmark">
                                        <FontAwesomeIcon v-if="isOptionSelected(row, currentValue, fields)" :icon="faCheck" class="relative -ml-1.5 mr-1.5 shrink-0 text-sm" fixed-width aria-hidden="true" />
                                        <span v-else class="relative -ml-1.5 mr-1.5 inline-block w-[1.25em] shrink-0" aria-hidden="true" />
                                    </template>
                                    <slot name="option" :option="asOption(row)" :selected="isOptionSelected(row, currentValue, fields)" :index="index">
                                        <span class="app-select-option-label">{{ optionLabelOf(row, fields) }}</span>
                                    </slot>
                                </li>
                            </template>
                            <li v-if="filterValue && visibleOptions.length === 0" role="option" aria-selected="false" aria-disabled="true" class="app-select-empty-message px-3 py-2" v-bind="sectionAttributes('emptyMessage')">
                                <slot name="emptyfilter">{{ emptyFilterMessage || ctrans("No results found") }}</slot>
                            </li>
                            <li v-else-if="!options || options.length === 0" role="option" aria-selected="false" aria-disabled="true" class="app-select-empty-message px-3 py-2" v-bind="sectionAttributes('emptyMessage')">
                                <slot name="empty">{{ emptyMessage || ctrans("No available options") }}</slot>
                            </li>
                        </ul>
                    </div>
                </div>
                <slot name="footer" :value="shownValue" :options="shownOptions" />
            </div>
        </Teleport>
    </div>
</template>
