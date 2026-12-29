<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faSearch } from "@far"
import { ctrans } from "@/Composables/useTrans"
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
    optionValueOf,
    previousSelectableIndex,
    resolveField,
    selectedIndexOf,
    toggleOptionValue,
    type FilterMatchMode,
    type OptionField,
    type SelectChangeEvent,
    type SelectFilterEvent,
} from "@/Composables/selectOptions"

const props = withDefaults(
    defineProps<{
        modelValue?: any
        options?: any[] | null
        optionLabel?: OptionField | null
        optionValue?: OptionField | null
        optionDisabled?: OptionField | null
        optionGroupLabel?: OptionField | null
        optionGroupChildren?: OptionField | null
        dataKey?: OptionField | null
        multiple?: boolean
        filter?: boolean
        filterFields?: OptionField[] | null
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
        filterMatchMode: "contains",
        scrollHeight: "14rem",
        highlightOnSelect: true,
        focusOnHover: true,
        tabindex: 0,
    },
)

const emit = defineEmits<{
    (e: "update:modelValue", value: any): void
    (e: "change", event: SelectChangeEvent): void
    (e: "filter", event: SelectFilterEvent): void
    (e: "focus", event: FocusEvent): void
    (e: "blur", event: FocusEvent): void
}>()

const id = useId()
const listId = `${id}_list`

const list = ref<HTMLElement | null>(null)
const listContainer = ref<HTMLElement | null>(null)

const currentValue = ref<any>(props.modelValue)
const filterValue = ref<string | null>(null)
const focusedIndex = ref(-1)
const focused = ref(false)

watch(() => props.modelValue, (value) => {
    currentValue.value = value
})

const { fields, visibleOptions } = useVisibleOptions(props, filterValue)

const isSelected = (row: any) => (props.multiple ? isOptionInSelection(row, currentValue.value, fields.value) : isOptionSelected(row, currentValue.value, fields.value))

const isDisabled = (row: any) => props.disabled || isOptionDisabled(row, fields.value)

const optionId = (index: number) => `${id}_${index}`

const focusedOptionId = computed(() => (focusedIndex.value === -1 ? undefined : optionId(focusedIndex.value)))

const groupLabelOf = (group: any) => resolveField(group, props.optionGroupLabel)

const optionKeyOf = (row: any, index: number) => `${props.dataKey ? resolveField(row, props.dataKey) : isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : optionLabelOf(row, fields.value)}_${index}`

const optionClasses = (row: any, index: number) => {
    const selected = props.highlightOnSelect && !props.checkmark && isSelected(row)
    const disabled = isDisabled(row)
    const isFocused = focused.value && focusedIndex.value === index

    return [
        "app-listbox-option relative flex items-center overflow-hidden whitespace-nowrap rounded px-3 py-2 transition-colors duration-200",
        disabled ? "app-listbox-option-disabled cursor-default opacity-60" : "cursor-pointer",
        selected
            ? isFocused
                ? "app-listbox-option-selected bg-[var(--app-accent-muted,#f3f4f6)] text-[var(--app-accent-deep,#1f2937)]"
                : "app-listbox-option-selected bg-[var(--app-accent-soft,#f9fafb)] text-[var(--app-accent-deep,#374151)]"
            : isFocused && !disabled
                ? "app-listbox-option-focus bg-slate-100 text-slate-800"
                : disabled ? "text-slate-700" : "text-slate-700 hover:bg-slate-100 hover:text-slate-800",
    ]
}

const updateModel = (event: Event | null, value: any) => {
    currentValue.value = value
    emit("update:modelValue", value)
    emit("change", { originalEvent: event, value })
}

const selectOption = (event: Event | null, row: any) => {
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
    nextTick(() => {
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

const onKeydown = (event: KeyboardEvent) => {
    if (props.disabled || event.isComposing) {
        return
    }
    switch (event.key) {
        case "ArrowDown":
            event.preventDefault()
            moveFocus(focusedIndex.value === -1 ? firstFocusIndex() : nextSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
            break
        case "ArrowUp":
            event.preventDefault()
            moveFocus(focusedIndex.value === -1 ? lastSelectableIndex(visibleOptions.value, fields.value) : previousSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
            break
        case "Home":
            if (event.target === list.value) {
                event.preventDefault()
                moveFocus(firstSelectableIndex(visibleOptions.value, fields.value))
            }
            break
        case "End":
            if (event.target === list.value) {
                event.preventDefault()
                moveFocus(lastSelectableIndex(visibleOptions.value, fields.value))
            }
            break
        case "Enter":
            event.preventDefault()
            if (focusedIndex.value !== -1) {
                selectOption(event, visibleOptions.value[focusedIndex.value])
            }
            break
        case " ":
            if (event.target === list.value) {
                event.preventDefault()
                if (focusedIndex.value !== -1) {
                    selectOption(event, visibleOptions.value[focusedIndex.value])
                }
            }
            break
    }
}

const onFilterInput = (event: Event) => {
    const value = (event.target as HTMLInputElement).value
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
    const index = Number((event.target as Element | null)?.closest?.("[data-option-index]")?.getAttribute("data-option-index") ?? -1)
    const row = visibleOptions.value[index]
    if (index !== -1 && row !== undefined && !isOptionGroupRow(row)) {
        selectOption(event, row)
        focusedIndex.value = index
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
                        <slot name="option" :option="row" :selected="isSelected(row)" :index="index">{{ optionLabelOf(row, fields) }}</slot>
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
        <slot name="footer" :value="currentValue" :options="visibleOptions" />
    </div>
</template>

<style>
:where(.app-listbox) {
    border-width: 1px;
}
</style>
