<script setup lang="ts" generic="Value extends NonNullable<unknown>, Option extends NonNullable<unknown>">
import { computed, nextTick, ref, useId, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faSearch } from "@far"
import { ctrans } from "@/Composables/useTrans"
import type { FunctionArgs } from "@vueuse/core"
import { useVisibleOptions } from "@/Composables/useSelectList"
import {
    firstSelectableIndex,
    isOptionDisabled,
    isOptionGroupRow,
    isOptionInSelection,
    isOptionSelected,
    lastSelectableIndex,
    nextSelectableIndex,
    optionLabelOf,
    optionRowAt,
    optionValueOf,
    previousSelectableIndex,
    resolveField,
    selectedIndexOf,
    toggleOptionValue,
    typedTextOf,
    type FilterMatchMode,
    type OptionField,
    type OptionFieldSetting,
    type SelectChangeEvent,
    type SelectFilterEvent,
} from "@/Composables/selectOptions"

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
        multiple?: boolean
        filter?: boolean
        filterFields?: OptionField<Option>[] | null
        filterMatchMode?: FilterMatchMode
        filterLocale?: string
        filterPlaceholder?: string | null
        scrollHeight?: string
        checkmark?: boolean
        highlightOnSelect?: boolean
        focusOnHover?: boolean
        disabled?: boolean
        invalid?: boolean
        emptyMessage?: string | null
        emptyFilterMessage?: string | null
        listStyle?: string | Record<string, string> | null
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        tabindex?: number
    }>(),
    {
        modelValue: null,
        options: () => [],
        disabled: false,
        filterMatchMode: "contains",
        scrollHeight: "14rem",
        highlightOnSelect: true,
        focusOnHover: true,
        tabindex: 0,
    },
)

const emit = defineEmits<{
    "update:modelValue": [value: Value | null]
    change: [event: SelectChangeEvent<Value | null>]
    filter: [event: SelectFilterEvent]
    focus: [event: FocusEvent]
    blur: [event: FocusEvent]
}>()

const id = useId()
const listId = `${id}_list`

const list = ref<HTMLElement | null>(null)
const listContainer = ref<HTMLElement | null>(null)

const currentValue = ref<unknown>(props.modelValue)
const filterValue = ref<string | null>(null)
const focusedIndex = ref(-1)
const focused = ref(false)

watch(() => props.modelValue, (value) => {
    currentValue.value = value
})

const { fields, visibleOptions } = useVisibleOptions(props, filterValue)

const shownValue = computed(() => currentValue.value as Value | null)

const shownOptions = computed(() => visibleOptions.value as Option[])

const asOption = (row: unknown) => row as Option

const isSelected = (row: unknown) => (props.multiple ? isOptionInSelection(row, currentValue.value, fields.value) : isOptionSelected(row, currentValue.value, fields.value))

const isDisabled = (row: unknown) => props.disabled || isOptionDisabled(row, fields.value)

const optionId = (index: number) => `${id}_${index}`

const focusedOptionId = computed(() => (focusedIndex.value === -1 ? undefined : optionId(focusedIndex.value)))

const groupLabelOf = (group: unknown) => resolveField(group, props.optionGroupLabel)

const rowKeyOf = (row: unknown) => {
    if (props.dataKey) {
        return resolveField(row, props.dataKey)
    }

    return isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : optionLabelOf(row, fields.value)
}

const optionKeyOf = (row: unknown, index: number) => `${String(rowKeyOf(row))}_${index}`

const optionStateClass = (selected: boolean, isFocused: boolean, disabled: boolean) => {
    if (selected) {
        return isFocused
            ? "app-listbox-option-selected bg-[var(--app-accent-muted,#f3f4f6)] text-[var(--app-accent-deep,#1f2937)]"
            : "app-listbox-option-selected bg-[var(--app-accent-soft,#f9fafb)] text-[var(--app-accent-deep,#374151)]"
    }
    if (isFocused && !disabled) {
        return "app-listbox-option-focus bg-slate-100 text-slate-800"
    }

    return disabled ? "text-slate-700" : "text-slate-700 hover:bg-slate-100 hover:text-slate-800"
}

const optionClasses = (row: unknown, index: number) => {
    const selected = props.highlightOnSelect && !props.checkmark && isSelected(row)
    const disabled = isDisabled(row)

    return [
        "app-listbox-option relative flex items-center overflow-hidden whitespace-nowrap rounded px-3 py-2 transition-colors duration-200",
        disabled ? "app-listbox-option-disabled cursor-default opacity-60" : "cursor-pointer",
        optionStateClass(selected, focused.value && focusedIndex.value === index, disabled),
    ]
}

const updateModel = (event: Event | null, value: unknown) => {
    currentValue.value = value
    emit("update:modelValue", value as Value | null)
    emit("change", { originalEvent: event, value: value as Value | null })
}

const selectOption = (event: Event | null, row: unknown) => {
    if (isDisabled(row)) {
        return
    }
    if (props.multiple) {
        updateModel(event, toggleOptionValue(currentValue.value, row, fields.value))

        return
    }
    updateModel(event, isSelected(row) ? null : optionValueOf(row, fields.value))
}

const scrollToIndex = (index: number) => {
    void nextTick(() => {
        if (index >= 0) {
            listContainer.value?.querySelector(`[id="${optionId(index)}"]`)?.scrollIntoView({ block: "nearest", inline: "nearest" })
        }
    })
}

const moveFocus = (index: number) => {
    if (index === -1) {
        return
    }
    focusedIndex.value = index
    scrollToIndex(index)
}

const firstFocusIndex = () => {
    const selected = props.multiple ? visibleOptions.value.findIndex((row) => !isOptionGroupRow(row) && isSelected(row)) : selectedIndexOf(visibleOptions.value, currentValue.value, fields.value)

    return selected === -1 ? firstSelectableIndex(visibleOptions.value, fields.value) : selected
}

const onListFocus = (event: FocusEvent) => {
    if (props.disabled) {
        return
    }
    focused.value = true
    if (focusedIndex.value === -1) {
        focusedIndex.value = firstFocusIndex()
    }
    emit("focus", event)
}

const onListBlur = (event: FocusEvent) => {
    focused.value = false
    focusedIndex.value = -1
    emit("blur", event)
}

const selectFocused = (event: KeyboardEvent) => {
    event.preventDefault()
    if (focusedIndex.value !== -1) {
        selectOption(event, visibleOptions.value.at(focusedIndex.value))
    }
}

const onArrowDownKey = (event: KeyboardEvent) => {
    event.preventDefault()
    moveFocus(focusedIndex.value === -1 ? firstFocusIndex() : nextSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
}

const onArrowUpKey = (event: KeyboardEvent) => {
    event.preventDefault()
    moveFocus(focusedIndex.value === -1 ? lastSelectableIndex(visibleOptions.value, fields.value) : previousSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
}

const jumpTo = (index: () => number) => (event: KeyboardEvent) => {
    event.preventDefault()
    moveFocus(index())
}

const onlyOnList = (handler: FunctionArgs<[event: KeyboardEvent], void>) => (event: KeyboardEvent) => {
    if (event.target === list.value) {
        handler(event)
    }
}

const listKeys = new Map([
    ["ArrowDown", onArrowDownKey],
    ["ArrowUp", onArrowUpKey],
    ["Home", onlyOnList(jumpTo(() => firstSelectableIndex(visibleOptions.value, fields.value)))],
    ["End", onlyOnList(jumpTo(() => lastSelectableIndex(visibleOptions.value, fields.value)))],
    ["Enter", selectFocused],
    [" ", onlyOnList(selectFocused)],
])

const onKeydown = (event: KeyboardEvent) => {
    if (props.disabled || event.isComposing) {
        return
    }
    listKeys.get(event.key)?.(event)
}

const onFilterInput = (event: Event) => {
    const value = typedTextOf(event)
    filterValue.value = value
    focusedIndex.value = -1
    emit("filter", { originalEvent: event, value })
}

const onFilterFocus = () => {
    focused.value = true
}

const onFilterBlur = () => {
    focused.value = false
    focusedIndex.value = -1
}

const onListClick = (event: MouseEvent) => {
    const picked = optionRowAt(event, visibleOptions.value)
    if (picked) {
        selectOption(event, picked.row)
        focusedIndex.value = picked.index
    }
}

const onOptionHover = (index: number) => {
    if (props.focusOnHover && focused.value) {
        focusedIndex.value = index
    }
}
</script>

<template>
    <div :class="['app-listbox rounded-md border-slate-300 bg-white text-slate-700 shadow-sm', { 'app-listbox-disabled opacity-60': disabled, 'app-listbox-invalid border-red-400': invalid }]">
        <div v-if="filter" class="app-listbox-header px-2 pb-1 pt-2">
            <div class="relative">
                <input
                    :id="`${listId}_filter`"
                    type="text"
                    role="searchbox"
                    autocomplete="off"
                    :value="filterValue ?? ''"
                    :placeholder="filterPlaceholder ?? undefined"
                    :disabled="disabled"
                    :aria-label="filterPlaceholder || ctrans('Search')"
                    :aria-controls="listId"
                    :aria-activedescendant="focusedOptionId"
                    class="app-listbox-filter w-full rounded-md border border-slate-300 bg-white px-3 py-2 pr-10 text-base text-slate-700 shadow-sm outline-none transition-colors duration-200 placeholder:text-slate-500 hover:border-slate-400 focus:border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
                    @input="onFilterInput"
                    @keydown="onKeydown"
                    @focus="onFilterFocus"
                    @blur="onFilterBlur"
                />
                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-slate-400">
                    <FontAwesomeIcon :icon="faSearch" class="text-sm" fixed-width aria-hidden="true" />
                </span>
            </div>
        </div>
        <div ref="listContainer" class="app-listbox-list-container overflow-auto" :style="{ maxHeight: scrollHeight }">
            <ul
                ref="list"
                :id="listId"
                role="listbox"
                class="app-listbox-list m-0 flex list-none flex-col gap-0.5 p-1 outline-none"
                :style="listStyle ?? undefined"
                :tabindex="disabled ? -1 : tabindex"
                :aria-label="ariaLabel ?? undefined"
                :aria-labelledby="ariaLabelledby ?? undefined"
                :aria-multiselectable="multiple || undefined"
                :aria-activedescendant="focused && focusedOptionId ? focusedOptionId : undefined"
                :aria-disabled="disabled || undefined"
                @focus="onListFocus"
                @blur="onListBlur"
                @keydown="onKeydown"
                @click="onListClick"
            >
                <template v-for="(row, index) in visibleOptions" :key="optionKeyOf(row, index)">
                    <li v-if="isOptionGroupRow(row)" :id="optionId(index)" role="presentation" class="app-listbox-option-group m-0 cursor-auto px-3 py-2 font-semibold text-slate-500">
                        <slot name="optiongroup" :option="row.optionGroup" :index="index">{{ groupLabelOf(row.optionGroup) }}</slot>
                    </li>
                    <li
                        v-else
                        :id="optionId(index)"
                        role="option"
                        :data-option-index="index"
                        :class="optionClasses(row, index)"
                        :aria-label="String(optionLabelOf(row, fields) ?? '')"
                        :aria-selected="isSelected(row)"
                        :aria-disabled="isDisabled(row)"
                        :data-p-selected="isSelected(row)"
                        :data-p-focused="focused && focusedIndex === index"
                        @mousedown.prevent
                        @mousemove="onOptionHover(index)"
                    >
                        <template v-if="checkmark">
                            <FontAwesomeIcon v-if="isSelected(row)" :icon="faCheck" class="relative -ml-1.5 mr-1.5 shrink-0 text-sm" fixed-width aria-hidden="true" />
                            <span v-else class="relative -ml-1.5 mr-1.5 inline-block w-[1.25em] shrink-0" aria-hidden="true" />
                        </template>
                        <slot name="option" :option="asOption(row)" :selected="isSelected(row)" :index="index">{{ optionLabelOf(row, fields) }}</slot>
                    </li>
                </template>
                <li v-if="filterValue && visibleOptions.length === 0" role="option" aria-selected="false" aria-disabled="true" class="app-listbox-empty-message px-3 py-2">
                    <slot name="emptyfilter">{{ emptyFilterMessage || ctrans("No results found") }}</slot>
                </li>
                <li v-else-if="!options || options.length === 0" role="option" aria-selected="false" aria-disabled="true" class="app-listbox-empty-message px-3 py-2">
                    <slot name="empty">{{ emptyMessage || ctrans("No available options") }}</slot>
                </li>
            </ul>
        </div>
        <slot name="footer" :value="shownValue" :options="shownOptions" />
    </div>
</template>

<style>
:where(.app-listbox) {
    border-width: 1px;
}
</style>
