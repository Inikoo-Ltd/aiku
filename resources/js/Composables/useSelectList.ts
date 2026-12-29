import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch, type Ref } from "vue"
import { useFloatingList } from "@/Composables/useFloatingList"
import {
    firstSelectableIndex,
    isOptionGroupRow,
    lastSelectableIndex,
    nextSelectableIndex,
    optionLabelOf,
    passThroughAttributes,
    previousSelectableIndex,
    resolveField,
    typeAheadIndex,
    virtualWindow,
    visibleOptionsOf,
    type FilterMatchMode,
    type OptionField,
    type SelectFieldOptions,
    type SelectFilterEvent,
    type SelectPassThrough,
} from "@/Composables/selectOptions"

export interface OptionFieldProps {
    options?: any[] | null
    optionLabel?: OptionField | null
    optionValue?: OptionField | null
    optionDisabled?: OptionField | null
    optionGroupLabel?: OptionField | null
    optionGroupChildren?: OptionField | null
    dataKey?: OptionField | null
    filterFields?: OptionField[] | null
    filterMatchMode?: FilterMatchMode
    filterLocale?: string
}

export const useVisibleOptions = (props: OptionFieldProps, filterValue: Ref<string | null>) => {
    const fields = computed<SelectFieldOptions>(() => ({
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

    return { fields, visibleOptions }
}

export interface SelectListProps extends OptionFieldProps {
    modelValue?: any
    filter?: boolean
    autoFilterFocus?: boolean
    resetFilterOnHide?: boolean
    resetFilterOnClear?: boolean
    disabled?: boolean
    loading?: boolean
    size?: "small" | "large" | null
    inputId?: string | null
    appendTo?: string | HTMLElement
    virtualScrollerOptions?: { itemSize?: number } | null
    autoOptionFocus?: boolean
    focusOnHover?: boolean
    pt?: SelectPassThrough | null
}

export interface SelectListEvents {
    (e: "update:modelValue", value: any): void
    (e: "change", event: { originalEvent: Event | null; value: any }): void
    (e: "filter", event: SelectFilterEvent): void
    (e: "focus", event: FocusEvent): void
    (e: "blur", event: FocusEvent): void
    (e: "before-show"): void
    (e: "before-hide"): void
    (e: "show"): void
    (e: "hide"): void
}

export interface SelectListBehaviour {
    emptyValue: () => any
    focusIndexOnShow: () => number
    firstFocusIndex: () => number
    lastFocusIndex: () => number
    pickFocused: (event: KeyboardEvent, row: any) => void
    onAltArrowUp?: (event: KeyboardEvent, focusedIndex: number) => void
    hideOnEnterWithoutFocus?: boolean
    onTab: (event: KeyboardEvent) => void
    onShortcut?: (event: KeyboardEvent) => boolean
    preventTypedKeyDefault?: boolean
    placeOnValueChange?: boolean
}

export const useSelectList = (props: SelectListProps, emit: SelectListEvents, behaviour: () => SelectListBehaviour) => {
    const id = useId()
    const listId = `${id}_list`

    const root = ref<HTMLElement | null>(null)
    const trigger = ref<HTMLElement | null>(null)
    const overlay = ref<HTMLElement | null>(null)
    const listContainer = ref<HTMLElement | null>(null)
    const filterInput = ref<HTMLInputElement | null>(null)

    const currentValue = ref<any>(props.modelValue)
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

    const { fields, visibleOptions } = useVisibleOptions(props, filterValue)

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

    const iconSizeClass = computed(() => {
        if (props.size === "small") {
            return "text-sm"
        }

        return props.size === "large" ? "text-lg" : "text-base"
    })

    const optionId = (index: number) => `${id}_${index}`

    const focusedOptionId = computed(() => (focusedIndex.value === -1 ? undefined : optionId(focusedIndex.value)))

    const groupLabelOf = (group: any) => resolveField(group, props.optionGroupLabel)

    const optionKeyOf = (row: any, index: number) => {
        if (props.dataKey) {
            return `${resolveField(row, props.dataKey)}_${index}`
        }

        return `${isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : optionLabelOf(row, fields.value)}_${index}`
    }

    const updateModel = (event: Event | null, value: any) => {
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

    const show = (focusAfter = false) => {
        if (overlayVisible.value || props.disabled) {
            return
        }
        emit("before-show")
        floating.raise()
        overlayVisible.value = true
        focusedIndex.value = props.autoOptionFocus ? behaviour().firstFocusIndex() : behaviour().focusIndexOnShow()
        if (focusAfter) {
            focusTrigger()
        }
        nextTick(() => {
            floating.follow()
            viewportHeight.value = listContainer.value?.clientHeight ?? 0
            scrollToIndex(focusedIndex.value === -1 ? behaviour().focusIndexOnShow() : focusedIndex.value)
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

    const onContainerClick = (event: MouseEvent) => {
        if (props.disabled || props.loading) {
            return
        }
        const target = event.target as Element | null
        if (target?.closest("[data-select-clear]") || target?.closest("[data-chip-remove]") || overlay.value?.contains(target)) {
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
        updateModel(event, behaviour().emptyValue())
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
        moveFocus(index === -1 && focusedIndex.value === -1 ? behaviour().firstFocusIndex() : index)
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
        moveFocus(focusedIndex.value === -1 ? behaviour().firstFocusIndex() : nextSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
    }

    const onArrowUp = (event: KeyboardEvent, insideFilter: boolean) => {
        event.preventDefault()
        if (event.altKey && !insideFilter) {
            behaviour().onAltArrowUp?.(event, focusedIndex.value)
            hide(true)

            return
        }
        moveFocus(focusedIndex.value === -1 ? behaviour().lastFocusIndex() : previousSelectableIndex(visibleOptions.value, focusedIndex.value, fields.value))
        show()
    }

    const onEnter = (event: KeyboardEvent) => {
        event.preventDefault()
        if (!overlayVisible.value) {
            show()

            return
        }
        if (focusedIndex.value !== -1) {
            behaviour().pickFocused(event, visibleOptions.value[focusedIndex.value])

            return
        }
        if (behaviour().hideOnEnterWithoutFocus) {
            hide(true)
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

    const onTypedKey = (event: KeyboardEvent) => {
        if (behaviour().onShortcut?.(event) || !isPrintable(event)) {
            return
        }
        if (props.filter) {
            event.preventDefault()
            show()
            setFilter(event, event.key)
            nextTick(() => filterInput.value?.focus({ preventScroll: true }))

            return
        }
        if (behaviour().preventTypedKeyDefault) {
            event.preventDefault()
        }
        show()
        searchByTyping(event.key)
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
                behaviour().onTab(event)
                break
            default:
                onTypedKey(event)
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

    const onRootKeydown = (event: KeyboardEvent) => {
        if (event.target === trigger.value) {
            onTriggerKeydown(event)
        }
    }

    const optionAt = (event: Event): { row: any; index: number } | null => {
        const element = (event.target as Element | null)?.closest?.("[data-option-index]")
        if (!element) {
            return null
        }
        const index = Number(element.getAttribute("data-option-index"))
        const row = visibleOptions.value[index]

        return row === undefined || isOptionGroupRow(row) ? null : { row, index }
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

    watch(() => [visibleOptions.value, behaviour().placeOnValueChange ? currentValue.value : null], () => {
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

    return {
        listId,
        root,
        trigger,
        overlay,
        listContainer,
        filterInput,
        currentValue,
        overlayVisible,
        focused,
        focusedIndex,
        filterValue,
        floating,
        fields,
        visibleOptions,
        itemSize,
        shownWindow,
        shownRows,
        sectionAttributes,
        listContainerAttributes,
        sizeClass,
        iconSizeClass,
        optionId,
        focusedOptionId,
        groupLabelOf,
        optionKeyOf,
        updateModel,
        focusTrigger,
        moveFocus,
        show,
        hide,
        onContainerClick,
        onClear,
        onFocus,
        onBlur,
        onEscape,
        onRootKeydown,
        optionAt,
        onFilterKeydown,
        onFilterInput,
        onOptionHover,
        onListScroll,
    }
}
