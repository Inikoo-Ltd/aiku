import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch, type ComputedRef, type EmitFn, type Ref } from "vue"
import type { FunctionArgs } from "@vueuse/core"
import { useFloatingList } from "@/Composables/useFloatingList"
import {
    firstSelectableIndex,
    iconSizeClassOf,
    isOptionGroupRow,
    lastSelectableIndex,
    nextSelectableIndex,
    optionLabelOf,
    optionRowAt,
    passThroughAttributes,
    previousSelectableIndex,
    resolveField,
    sizeClassOf,
    typeAheadIndex,
    typedTextOf,
    virtualWindow,
    visibleOptionsOf,
    type FilterMatchMode,
    type OptionField,
    type OptionFieldSetting,
    type SelectChangeEvent,
    type SelectFieldOptions,
    type SelectFilterEvent,
    type SelectPassThrough,
    type SelectPassThroughSetting,
} from "@/Composables/selectOptions"

export interface OptionFieldProps {
    options?: unknown[] | null
    optionLabel?: OptionFieldSetting
    optionValue?: OptionFieldSetting
    optionDisabled?: OptionFieldSetting
    optionGroupLabel?: OptionFieldSetting
    optionGroupChildren?: OptionFieldSetting
    dataKey?: OptionFieldSetting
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
    modelValue?: unknown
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
    pt?: SelectPassThroughSetting
}

export interface SelectListEventMap<Value> {
    "update:modelValue": [value: Value]
    change: [event: SelectChangeEvent<Value>]
    filter: [event: SelectFilterEvent]
    focus: [event: FocusEvent]
    blur: [event: FocusEvent]
    "before-show": []
    "before-hide": []
    show: []
    hide: []
}

type KeyHandler = FunctionArgs<[event: KeyboardEvent], void>

export interface SelectListBehaviour<Value> {
    emptyValue: () => Value
    focusIndexOnShow: () => number
    firstFocusIndex: () => number
    lastFocusIndex: () => number
    pickFocused: FunctionArgs<[event: KeyboardEvent, row: unknown], void>
    onAltArrowUp?: FunctionArgs<[event: KeyboardEvent, focusedIndex: number], void>
    hideOnEnterWithoutFocus?: boolean
    onTab: KeyHandler
    onShortcut?: FunctionArgs<[event: KeyboardEvent], boolean>
    preventTypedKeyDefault?: boolean
    placeOnValueChange?: boolean
}

interface SelectList<Value> {
    props: SelectListProps
    emit: EmitFn<SelectListEventMap<Value>>
    behaviour: () => SelectListBehaviour<Value>
    state: ListState
    fields: ComputedRef<SelectFieldOptions>
    visibleOptions: ComputedRef<unknown[]>
}

const createListState = (props: SelectListProps) => {
    const id = useId()

    return {
        id,
        listId: `${id}_list`,
        root: ref<HTMLElement | null>(null),
        trigger: ref<HTMLElement | null>(null),
        overlay: ref<HTMLElement | null>(null),
        listContainer: ref<HTMLElement | null>(null),
        filterInput: ref<HTMLInputElement | null>(null),
        currentValue: ref<unknown>(props.modelValue),
        overlayVisible: ref(false),
        focused: ref(false),
        focusedIndex: ref(-1),
        filterValue: ref<string | null>(null),
        scrollTop: ref(0),
        viewportHeight: ref(0),
        typed: { text: "", timer: null as ReturnType<typeof setTimeout> | null },
    }
}

type ListState = ReturnType<typeof createListState>

const useListDisplay = <Value>({ props, state, fields, visibleOptions }: SelectList<Value>) => {
    const itemSize = computed(() => props.virtualScrollerOptions?.itemSize ?? null)

    const shownWindow = computed(() =>
        itemSize.value ? virtualWindow(visibleOptions.value.length, itemSize.value, state.scrollTop.value, state.viewportHeight.value || 400) : null,
    )

    const shownRows = computed(() => {
        const window = shownWindow.value
        const rows = window ? visibleOptions.value.slice(window.first, window.last) : visibleOptions.value

        return rows.map((row, position) => ({ row, index: (window?.first ?? 0) + position }))
    })

    const sectionAttributes = (section: keyof SelectPassThrough, context?: Record<string, unknown>) => passThroughAttributes(Reflect.get(props.pt ?? {}, section), context)

    const listContainerAttributes = computed(() => {
        const { onScroll, ...rest } = sectionAttributes("listContainer") as { onScroll?: FunctionArgs<[event: Event], void> }

        return { rest, onScroll }
    })

    const optionId = (index: number) => `${state.id}_${index}`

    const focusedOptionId = computed(() => (state.focusedIndex.value === -1 ? undefined : optionId(state.focusedIndex.value)))

    const groupLabelOf = (group: unknown) => resolveField(group, props.optionGroupLabel)

    const optionKeyOf = (row: unknown, index: number) => {
        if (props.dataKey) {
            return `${String(resolveField(row, props.dataKey))}_${index}`
        }

        return `${String(isOptionGroupRow(row) ? groupLabelOf(row.optionGroup) : optionLabelOf(row, fields.value))}_${index}`
    }

    return {
        itemSize,
        shownWindow,
        shownRows,
        sectionAttributes,
        listContainerAttributes,
        sizeClass: computed(() => sizeClassOf(props.size)),
        iconSizeClass: computed(() => iconSizeClassOf(props.size)),
        optionId,
        focusedOptionId,
        groupLabelOf,
        optionKeyOf,
    }
}

const scrollContainerTo = (container: HTMLElement, index: number, itemSize: number) => {
    const top = index * itemSize
    if (top < container.scrollTop) {
        container.scrollTop = top
    } else if (top + itemSize > container.scrollTop + container.clientHeight) {
        container.scrollTop = top + itemSize - container.clientHeight
    }
}

const useListOpening = <Value>({ props, emit, behaviour, state }: SelectList<Value>, display: ReturnType<typeof useListDisplay>) => {
    const floating = useFloatingList({
        anchor: state.root,
        overlay: state.overlay,
        appendTo: () => props.appendTo,
        onOutsidePress: () => {
            hide(false)
        },
    })

    const focusTrigger = () => {
        state.trigger.value?.focus({ preventScroll: true })
    }

    const scrollToIndex = (index: number) => {
        void nextTick(() => {
            const container = state.listContainer.value
            if (!container || index < 0) {
                return
            }
            if (display.itemSize.value) {
                scrollContainerTo(container, index, display.itemSize.value)

                return
            }
            container.querySelector(`[id="${display.optionId(index)}"]`)?.scrollIntoView({ block: "nearest", inline: "nearest" })
        })
    }

    const moveFocus = (index: number) => {
        if (index === -1 || index === state.focusedIndex.value) {
            return
        }
        state.focusedIndex.value = index
        scrollToIndex(index)
    }

    const afterShow = () => {
        floating.follow()
        state.viewportHeight.value = state.listContainer.value?.clientHeight ?? 0
        scrollToIndex(state.focusedIndex.value === -1 ? behaviour().focusIndexOnShow() : state.focusedIndex.value)
        if (props.filter && props.autoFilterFocus) {
            state.filterInput.value?.focus({ preventScroll: true })
        }
        emit("show")
    }

    const show = (focusAfter = false) => {
        if (state.overlayVisible.value || props.disabled) {
            return
        }
        emit("before-show")
        floating.raise()
        state.overlayVisible.value = true
        state.focusedIndex.value = props.autoOptionFocus ? behaviour().firstFocusIndex() : behaviour().focusIndexOnShow()
        if (focusAfter) {
            focusTrigger()
        }
        void nextTick(afterShow)
    }

    const hide = (focusAfter = false) => {
        if (!state.overlayVisible.value) {
            return
        }
        emit("before-hide")
        floating.release()
        state.overlayVisible.value = false
        state.focusedIndex.value = -1
        state.typed.text = ""
        state.scrollTop.value = 0
        if (props.resetFilterOnHide) {
            state.filterValue.value = null
        }
        if (focusAfter) {
            focusTrigger()
        }
        emit("hide")
    }

    return { floating, focusTrigger, scrollToIndex, moveFocus, show, hide }
}

const isInsideControl = (target: Element | null) =>
    target !== null && (target.closest("[data-select-clear]") !== null || target.closest("[data-chip-remove]") !== null)

const useListPointer = <Value>({ props, emit, behaviour, state, visibleOptions }: SelectList<Value>, opening: ReturnType<typeof useListOpening>, display: ReturnType<typeof useListDisplay>) => {
    const onContainerClick = (event: MouseEvent) => {
        if (props.disabled) {
            return
        }
        if (props.loading) {
            return
        }
        const target = event.target as Element | null
        if (isInsideControl(target) || state.overlay.value?.contains(target)) {
            return
        }
        if (state.overlayVisible.value) {
            opening.hide(true)
        } else {
            opening.show(true)
        }
    }

    const onFocus = (event: FocusEvent) => {
        if (props.disabled) {
            return
        }
        state.focused.value = true
        emit("focus", event)
    }

    const onBlur = (event: FocusEvent) => {
        state.focused.value = false
        emit("blur", event)
    }

    const optionAt = (event: Event) => optionRowAt(event, visibleOptions.value)

    const onOptionHover = (index: number) => {
        if (props.focusOnHover && state.focusedIndex.value !== index) {
            state.focusedIndex.value = index
        }
    }

    const onListScroll = (event: Event) => {
        const scrolled = event.target as Element
        state.scrollTop.value = scrolled.scrollTop
        state.viewportHeight.value = scrolled.clientHeight
        display.listContainerAttributes.value.onScroll?.(event)
    }

    const onClear = (event: Event) => {
        event.stopPropagation()
        updateModel({ emit, state }, event, behaviour().emptyValue())
        if (props.resetFilterOnClear) {
            state.filterValue.value = null
        }
    }

    return { onContainerClick, onClear, onFocus, onBlur, optionAt, onOptionHover, onListScroll }
}

const updateModel = <Value>({ emit, state }: Pick<SelectList<Value>, "emit" | "state">, event: Event | null, value: Value) => {
    state.currentValue.value = value
    emit("update:modelValue", value)
    emit("change", { originalEvent: event, value })
}

const isPrintable = (event: KeyboardEvent) => event.key.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey

const useListTyping = <Value>({ props, emit, behaviour, state, fields, visibleOptions }: SelectList<Value>, opening: ReturnType<typeof useListOpening>) => {
    const searchByTyping = (key: string) => {
        state.typed.text += key
        const index = typeAheadIndex(visibleOptions.value, state.typed.text, fields.value, props.filterLocale)
        opening.moveFocus(index === -1 && state.focusedIndex.value === -1 ? behaviour().firstFocusIndex() : index)
        if (state.typed.timer) {
            clearTimeout(state.typed.timer)
        }
        state.typed.timer = setTimeout(() => {
            state.typed.text = ""
            state.typed.timer = null
        }, 500)
    }

    const setFilter = (event: Event, value: string) => {
        state.filterValue.value = value
        state.focusedIndex.value = -1
        state.scrollTop.value = 0
        if (state.listContainer.value) {
            state.listContainer.value.scrollTop = 0
        }
        emit("filter", { originalEvent: event, value })
    }

    const startFilter = (event: KeyboardEvent) => {
        event.preventDefault()
        opening.show()
        setFilter(event, event.key)
        void nextTick(() => {
            state.filterInput.value?.focus({ preventScroll: true })
        })
    }

    const onTypedKey = (event: KeyboardEvent) => {
        if (behaviour().onShortcut?.(event)) {
            return
        }
        if (!isPrintable(event)) {
            return
        }
        if (props.filter) {
            startFilter(event)

            return
        }
        if (behaviour().preventTypedKeyDefault) {
            event.preventDefault()
        }
        opening.show()
        searchByTyping(event.key)
    }

    const onFilterInput = (event: Event) => {
        setFilter(event, typedTextOf(event))
    }

    return { onTypedKey, onFilterInput }
}

const useListKeyboard = <Value>(list: SelectList<Value>, opening: ReturnType<typeof useListOpening>, onTypedKey: KeyHandler) => {
    const { props, behaviour, state, fields, visibleOptions } = list
    const focusedOr = (whenNone: () => number, whenFocused: FunctionArgs<[from: number], number>) =>
        state.focusedIndex.value === -1 ? whenNone() : whenFocused(state.focusedIndex.value)

    const onArrowDown = (event: KeyboardEvent) => {
        event.preventDefault()
        if (!state.overlayVisible.value) {
            opening.show()

            return
        }
        opening.moveFocus(focusedOr(behaviour().firstFocusIndex, (from) => nextSelectableIndex(visibleOptions.value, from, fields.value)))
    }

    const onArrowUp = (event: KeyboardEvent, insideFilter: boolean) => {
        event.preventDefault()
        if (event.altKey && !insideFilter) {
            behaviour().onAltArrowUp?.(event, state.focusedIndex.value)
            opening.hide(true)

            return
        }
        opening.moveFocus(focusedOr(behaviour().lastFocusIndex, (from) => previousSelectableIndex(visibleOptions.value, from, fields.value)))
        opening.show()
    }

    const onEnter = (event: KeyboardEvent) => {
        event.preventDefault()
        if (!state.overlayVisible.value) {
            opening.show()

            return
        }
        if (state.focusedIndex.value !== -1) {
            behaviour().pickFocused(event, visibleOptions.value.at(state.focusedIndex.value))

            return
        }
        if (behaviour().hideOnEnterWithoutFocus) {
            opening.hide(true)
        }
    }

    const onEscape = (event: KeyboardEvent) => {
        if (!state.overlayVisible.value) {
            return
        }
        event.preventDefault()
        event.stopPropagation()
        opening.hide(true)
    }

    const jumpTo = (index: () => number): KeyHandler => (event) => {
        event.preventDefault()
        opening.moveFocus(index())
        opening.show()
    }

    const scrollTo = (index: () => number): KeyHandler => (event) => {
        event.preventDefault()
        opening.scrollToIndex(index())
    }

    const triggerKeys = new Map<string, KeyHandler>([
        ["ArrowDown", onArrowDown],
        ["ArrowUp", (event) => { onArrowUp(event, false) }],
        ["Home", jumpTo(() => firstSelectableIndex(visibleOptions.value, fields.value))],
        ["End", jumpTo(() => lastSelectableIndex(visibleOptions.value, fields.value))],
        ["PageUp", scrollTo(() => 0)],
        ["PageDown", scrollTo(() => visibleOptions.value.length - 1)],
        ["Enter", onEnter],
        [" ", onEnter],
        ["Escape", onEscape],
        ["Tab", (event) => { behaviour().onTab(event) }],
    ])

    const filterKeys = new Map<string, KeyHandler>([
        ["ArrowDown", onArrowDown],
        ["ArrowUp", (event) => { onArrowUp(event, true) }],
        ["Enter", onEnter],
        ["Escape", onEscape],
        ["Tab", () => { opening.hide(true) }],
    ])

    const onTriggerKeydown = (event: KeyboardEvent) => {
        if (props.disabled) {
            event.preventDefault()

            return
        }
        const handler = triggerKeys.get(event.key) ?? onTypedKey
        handler(event)
    }

    const onFilterKeydown = (event: KeyboardEvent) => {
        if (!event.isComposing) {
            filterKeys.get(event.key)?.(event)
        }
    }

    const onRootKeydown = (event: KeyboardEvent) => {
        if (event.target === state.trigger.value) {
            onTriggerKeydown(event)
        }
    }

    return { onEscape, onFilterKeydown, onRootKeydown }
}

const useLabelFocus = (props: SelectListProps, focusTrigger: () => void) => {
    let labelElement: HTMLLabelElement | null = null

    const bindLabel = () => {
        labelElement?.removeEventListener("click", focusTrigger)
        labelElement = props.inputId ? document.querySelector<HTMLLabelElement>(`label[for="${CSS.escape(props.inputId)}"]`) : null
        labelElement?.addEventListener("click", focusTrigger)
    }

    watch(() => props.inputId, () => {
        void nextTick(bindLabel)
    })

    onMounted(bindLabel)

    onBeforeUnmount(() => {
        labelElement?.removeEventListener("click", focusTrigger)
    })
}

const useListWatchers = <Value>({ props, behaviour, state, visibleOptions }: SelectList<Value>, opening: ReturnType<typeof useListOpening>) => {
    watch(() => props.modelValue, (value) => {
        state.currentValue.value = value
    })

    watch(() => props.disabled, (disabled) => {
        if (disabled) {
            opening.hide(false)
        }
    })

    watch(() => [visibleOptions.value, behaviour().placeOnValueChange ? state.currentValue.value : null], () => {
        if (state.overlayVisible.value) {
            void nextTick(opening.floating.place)
        }
    })

    onBeforeUnmount(() => {
        if (state.typed.timer) {
            clearTimeout(state.typed.timer)
        }
    })
}

export const useSelectList = <Value>(props: SelectListProps, emit: EmitFn<SelectListEventMap<Value>>, behaviour: () => SelectListBehaviour<Value>) => {
    const state = createListState(props)
    const { fields, visibleOptions } = useVisibleOptions(props, state.filterValue)
    const list: SelectList<Value> = { props, emit, behaviour, state, fields, visibleOptions }
    const display = useListDisplay(list)
    const opening = useListOpening(list, display)
    const typing = useListTyping(list, opening)
    const keyboard = useListKeyboard(list, opening, typing.onTypedKey)
    useLabelFocus(props, opening.focusTrigger)
    useListWatchers(list, opening)

    return {
        ...state,
        fields,
        visibleOptions,
        ...display,
        ...opening,
        ...useListPointer(list, opening, display),
        onFilterInput: typing.onFilterInput,
        ...keyboard,
        updateModel: (event: Event | null, value: Value) => {
            updateModel(list, event, value)
        },
    }
}
