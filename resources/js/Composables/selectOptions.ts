/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created on: 2026-12-29
 * Github: https://github.com/YudhistiraA
 * Copyright: 2026
 */

const callbackShape = <Arguments extends unknown[], Result = void>(...values: Arguments) => values as unknown as Result

export type Callback<Arguments extends unknown[], Result = void> = typeof callbackShape<Arguments, Result>

export type OptionField<Option = never> = string | Callback<[option: Option], unknown>

export type OptionFieldSetting<Option = never> = OptionField<Option> | null

export type FilterMatchMode = "contains" | "startsWith" | "endsWith" | "equals" | "notContains" | "notEquals"

export interface OptionGroupRow {
    optionGroup: unknown
    group: true
    index: number
}

export interface SelectFieldOptions {
    optionLabel?: OptionFieldSetting
    optionValue?: OptionFieldSetting
    optionDisabled?: OptionFieldSetting
    optionGroupLabel?: OptionFieldSetting
    optionGroupChildren?: OptionFieldSetting
    dataKey?: OptionFieldSetting
}

const isRecord = (value: unknown): value is Record<string, unknown> => value !== null && typeof value === "object"

const isEmpty = (value: unknown): boolean =>
    value === null
    || value === undefined
    || value === ""
    || (Array.isArray(value) && value.length === 0)
    || (!(value instanceof Date) && isRecord(value) && Object.keys(value).length === 0)

const readKey = (value: unknown, key: string): unknown => (value === null || value === undefined ? null : Reflect.get(Object(value), key))

const readField = (data: unknown, field: OptionField): unknown => {
    if (typeof field === "function") {
        return (field as Callback<[option: unknown], unknown>)(data)
    }
    if (!isRecord(data)) {
        return null
    }
    if (field in data || !field.includes(".")) {
        return Reflect.get(data, field)
    }

    return field.split(".").reduce<unknown>((value, key) => readKey(value, key), data)
}

export const resolveField = (data: unknown, field: OptionField | null | undefined): unknown => (data && field ? readField(data, field) : null)

const equalsAsValues = (first: unknown, second: unknown): boolean | null => {
    if (first === second) {
        return true
    }
    if (first instanceof Date && second instanceof Date) {
        return first.getTime() === second.getTime()
    }
    if (first instanceof RegExp && second instanceof RegExp) {
        return first.toString() === second.toString()
    }

    return null
}

const equalArrays = (first: unknown[], second: unknown[]): boolean =>
    first.length === second.length && first.every((item, index) => deepEquals(item, second.at(index)))

const equalRecords = (first: Record<string, unknown>, second: Record<string, unknown>): boolean => {
    const firstKeys = Object.keys(first)

    return firstKeys.length === Object.keys(second).length
        && firstKeys.every((key) => Object.hasOwn(second, key) && deepEquals(Reflect.get(first, key), Reflect.get(second, key)))
}

const equalContainers = (first: Record<string, unknown>, second: Record<string, unknown>): boolean => {
    if (Array.isArray(first) || Array.isArray(second)) {
        return Array.isArray(first) && Array.isArray(second) && equalArrays(first, second)
    }

    return equalRecords(first, second)
}

export const deepEquals = (first: unknown, second: unknown): boolean => {
    const asValues = equalsAsValues(first, second)
    if (asValues !== null) {
        return asValues
    }
    if (!isRecord(first) || !isRecord(second)) {
        return Number.isNaN(first) && Number.isNaN(second)
    }

    return equalContainers(first, second)
}

export const optionLabelOf = (option: unknown, fields: SelectFieldOptions): unknown =>
    fields.optionLabel ? resolveField(option, fields.optionLabel) : option

export const optionValueOf = (option: unknown, fields: SelectFieldOptions): unknown =>
    fields.optionValue ? resolveField(option, fields.optionValue) : option

export const isOptionGroupRow = (row: unknown): row is OptionGroupRow =>
    isRecord(row) && row.group === true && "optionGroup" in row

export const isOptionDisabled = (option: unknown, fields: SelectFieldOptions): boolean =>
    fields.optionDisabled ? Boolean(resolveField(option, fields.optionDisabled)) : false

export const isSelectableRow = (row: unknown, fields: SelectFieldOptions): boolean =>
    !isEmpty(row) && !isOptionGroupRow(row) && !isOptionDisabled(row, fields)

export const isSameValue = (selected: unknown, optionValue: unknown, fields: SelectFieldOptions): boolean => {
    const equalityKey = fields.optionValue ? null : fields.dataKey

    return equalityKey ? resolveField(selected, equalityKey) === resolveField(optionValue, equalityKey) : deepEquals(selected, optionValue)
}

export const isOptionSelected = (option: unknown, selected: unknown, fields: SelectFieldOptions): boolean =>
    isSameValue(selected, optionValueOf(option, fields), fields)

export const groupChildrenOf = (group: unknown, fields: SelectFieldOptions): unknown[] => {
    const children = resolveField(group, fields.optionGroupChildren)

    return Array.isArray(children) ? children : []
}

export const flattenGroups = (groups: unknown[] | null | undefined, fields: SelectFieldOptions): unknown[] =>
    (groups ?? []).flatMap((group, index) => [{ optionGroup: group, group: true, index } satisfies OptionGroupRow, ...groupChildrenOf(group, fields)])

const LETTERS_WITHOUT_DECOMPOSITION = new Map(Object.entries({
    ø: "o", Ø: "O", æ: "ae", Æ: "AE", œ: "oe", Œ: "OE", đ: "d", Đ: "D", ð: "d", Ð: "D", ł: "l", Ł: "L", ı: "i", þ: "p", Þ: "P", ħ: "h", Ħ: "H",
}))

export const foldText = (text: unknown, locale?: string): string =>
    String(text)
        .normalize("NFD")
        .replace(/\p{Diacritic}/gu, "")
        .replace(/[øØæÆœŒđĐðÐłŁıþÞħĦ]/g, (letter) => LETTERS_WITHOUT_DECOMPOSITION.get(letter) ?? letter)
        .toLocaleLowerCase(locale)

const matchesFolded = (value: string, filter: string, matchMode: FilterMatchMode): boolean => {
    switch (matchMode) {
        case "notContains":
            return !value.includes(filter)
        case "startsWith":
            return value.startsWith(filter)
        case "endsWith":
            return value.endsWith(filter)
        case "equals":
            return value === filter
        case "notEquals":
            return value !== filter
        default:
            return value.includes(filter)
    }
}

export const matchesFilter = (value: unknown, filter: string, matchMode: FilterMatchMode = "contains", locale?: string): boolean => {
    if (filter === "") {
        return true
    }
    if (value === null || value === undefined) {
        return false
    }

    return matchesFolded(foldText(value, locale), foldText(filter, locale), matchMode)
}

export const filterFieldsOf = (filterFields: OptionField[] | null | undefined, fields: SelectFieldOptions): OptionField[] =>
    filterFields?.length ? filterFields : fields.optionLabel ? [fields.optionLabel] : []

export const filterOptions = (
    options: unknown[],
    filter: string,
    searchFields: OptionField[],
    matchMode: FilterMatchMode = "contains",
    locale?: string,
): unknown[] =>
    options.filter((option) =>
        typeof option === "string" || typeof option === "number"
            ? matchesFilter(option, filter, matchMode, locale)
            : searchFields.some((field) => matchesFilter(resolveField(option, field), filter, matchMode, locale)),
    )

export interface VisibleOptionsInput extends SelectFieldOptions {
    options: unknown[] | null | undefined
    filter?: string | null
    filterFields?: OptionField[] | null
    filterMatchMode?: FilterMatchMode
    filterLocale?: string
}

export const visibleOptionsOf = (input: VisibleOptionsInput): unknown[] => {
    const grouped = Boolean(input.optionGroupLabel)
    const options = input.options ?? []
    const filter = input.filter ?? ""
    if (filter === "") {
        return grouped ? flattenGroups(options, input) : options
    }
    const searchFields = filterFieldsOf(input.filterFields, input)
    if (!grouped) {
        return filterOptions(options, filter, searchFields, input.filterMatchMode, input.filterLocale)
    }
    const childrenKey = typeof input.optionGroupChildren === "string" ? input.optionGroupChildren : "items"
    const filteredGroups = options
        .map((group) => ({ group, children: filterOptions(groupChildrenOf(group, input), filter, searchFields, input.filterMatchMode, input.filterLocale) }))
        .filter(({ children }) => children.length > 0)
        .map(({ group, children }) => ({ ...(isRecord(group) ? group : {}), [childrenKey]: children }))

    return flattenGroups(filteredGroups, input)
}

export const allOptionsOf = (options: unknown[] | null | undefined, fields: SelectFieldOptions): unknown[] =>
    fields.optionGroupLabel ? flattenGroups(options, fields).filter((row) => !isOptionGroupRow(row)) : options ?? []

export const selectedOptionOf = (options: unknown[], selected: unknown, fields: SelectFieldOptions): unknown =>
    options.find((option) => !isOptionGroupRow(option) && isOptionSelected(option, selected, fields))

export const hasSelection = (value: unknown): boolean => value !== null && value !== undefined

export const firstSelectableIndex = (rows: unknown[], fields: SelectFieldOptions): number =>
    rows.findIndex((row) => isSelectableRow(row, fields))

export const lastSelectableIndex = (rows: unknown[], fields: SelectFieldOptions): number => {
    for (let index = rows.length - 1; index >= 0; index--) {
        if (isSelectableRow(rows.at(index), fields)) {
            return index
        }
    }

    return -1
}

export const nextSelectableIndex = (rows: unknown[], from: number, fields: SelectFieldOptions): number => {
    for (let index = from + 1; index < rows.length; index++) {
        if (isSelectableRow(rows.at(index), fields)) {
            return index
        }
    }

    return from
}

export const previousSelectableIndex = (rows: unknown[], from: number, fields: SelectFieldOptions): number => {
    for (let index = from - 1; index >= 0; index--) {
        if (isSelectableRow(rows.at(index), fields)) {
            return index
        }
    }

    return from
}

export const selectedIndexOf = (rows: unknown[], selected: unknown, fields: SelectFieldOptions): number =>
    rows.findIndex((row) => isSelectableRow(row, fields) && isOptionSelected(row, selected, fields))

export const typeAheadIndex = (rows: unknown[], typed: string, fields: SelectFieldOptions, locale?: string): number => {
    if (typed === "") {
        return -1
    }
    const wanted = typed.toLocaleLowerCase(locale)
    const labelOf = (row: unknown): string | null => {
        const label = isSelectableRow(row, fields) ? optionLabelOf(row, fields) : null

        return typeof label === "string" ? label.toLocaleLowerCase(locale) : null
    }
    const exact = rows.findIndex((row) => labelOf(row) === wanted)

    return exact !== -1 ? exact : rows.findIndex((row) => labelOf(row)?.startsWith(wanted) ?? false)
}

export interface VirtualWindow {
    first: number
    last: number
    offset: number
    total: number
}

export const virtualWindow = (count: number, itemSize: number, scrollTop: number, viewportHeight: number, overscan = 5): VirtualWindow => {
    const first = Math.max(0, Math.floor(scrollTop / itemSize) - overscan)
    const last = Math.min(count, Math.ceil((scrollTop + viewportHeight) / itemSize) + overscan)

    return { first, last, offset: first * itemSize, total: count * itemSize }
}

export interface SelectChangeEvent<Value = unknown> {
    originalEvent: Event | null
    value: Value
}

export interface AutoCompleteCompleteEvent {
    originalEvent: Event
    query: string
}

export interface AutoCompleteOptionEvent {
    originalEvent: Event | null
    value: unknown
}

export interface SelectFilterEvent {
    originalEvent: Event
    value: string
}

type SelectSectionPassThrough = string | Record<string, unknown> | Callback<[options: { context?: Record<string, unknown> }], Record<string, unknown>>

export type SelectPassThrough = Partial<
    Record<"root" | "label" | "labelContainer" | "clearIcon" | "dropdown" | "overlay" | "header" | "listContainer" | "list" | "option" | "optionGroup" | "emptyMessage" | "chipItem", SelectSectionPassThrough>
> & { pcFilter?: SelectSectionPassThrough | { root?: SelectSectionPassThrough }, pcInputText?: SelectSectionPassThrough | { root?: SelectSectionPassThrough } }

export type SelectPassThroughSetting = SelectPassThrough | null

export const passThroughAttributes = (value: unknown, context?: Record<string, unknown>): Record<string, unknown> => {
    const resolved = typeof value === "function" ? value({ context }) : value

    return typeof resolved === "string" ? { class: resolved } : (resolved as Record<string, unknown> | undefined) ?? {}
}

export const nestedPassThroughAttributes = (value: unknown): Record<string, unknown> =>
    passThroughAttributes(value && typeof value === "object" && "root" in value ? (value as { root: unknown }).root : value)

export const selectedValuesOf = (value: unknown): unknown[] => (Array.isArray(value) ? value : [])

export const isOptionInSelection = (option: unknown, values: unknown, fields: SelectFieldOptions): boolean =>
    selectedValuesOf(values).some((selected) => isSameValue(selected, optionValueOf(option, fields), fields))

export const isSelectionLimitReached = (values: unknown, selectionLimit: number | null | undefined): boolean =>
    !!selectionLimit && selectedValuesOf(values).length >= selectionLimit

export const isMultipleOptionDisabled = (option: unknown, values: unknown, fields: SelectFieldOptions, selectionLimit?: number | null): boolean =>
    isOptionDisabled(option, fields) || (isSelectionLimitReached(values, selectionLimit) && !isOptionInSelection(option, values, fields))

export const toggleOptionValue = (values: unknown, option: unknown, fields: SelectFieldOptions): unknown[] => {
    const current = selectedValuesOf(values)
    const value = optionValueOf(option, fields)

    return isOptionInSelection(option, current, fields)
        ? current.filter((selected) => !isSameValue(selected, value, fields))
        : [...current, value]
}

export const withoutValue = (values: unknown, value: unknown, fields: SelectFieldOptions): unknown[] =>
    selectedValuesOf(values).filter((selected) => !isSameValue(selected, value, fields))

export const selectableOptionsOf = (rows: unknown[], values: unknown, fields: SelectFieldOptions, selectionLimit?: number | null): unknown[] =>
    rows.filter((row) => !isOptionGroupRow(row) && !isMultipleOptionDisabled(row, values, fields, selectionLimit))

export const areAllSelected = (rows: unknown[], values: unknown, fields: SelectFieldOptions): boolean => {
    const options = rows.filter((row) => !isOptionGroupRow(row))

    return options.length > 0 && options.every((row) => isOptionDisabled(row, fields) || isOptionInSelection(row, values, fields))
}

const labelWithoutOption = (value: unknown, fields: SelectFieldOptions): unknown => {
    if (fields.optionValue) {
        return value
    }
    if (!isRecord(value)) {
        return value
    }

    return resolveField(value, fields.optionLabel)
}

export const labelOfValue = (value: unknown, options: unknown[], fields: SelectFieldOptions): string => {
    const option = options.find((row) => !isOptionGroupRow(row) && isSameValue(value, optionValueOf(row, fields), fields))
    const label = option === undefined ? labelWithoutOption(value, fields) : optionLabelOf(option, fields)

    return label === null || label === undefined ? "" : String(label)
}

const lineBreaks = new Set(["\n", "\r", "\u2028", "\u2029"])

const placeholderSpanOf = (text: string): [number, number] | null => {
    let start = -1
    for (let index = 0; index < text.length; index++) {
        const character = text.charAt(index)
        if (lineBreaks.has(character)) {
            start = -1
        } else if (character === "{" && start === -1) {
            start = index
        } else if (character === "}" && start !== -1) {
            return [start, index]
        }
    }

    return null
}

export const selectedItemsLabelOf = (pattern: string | null | undefined, count: number): string => {
    const text = pattern ? pattern : "{0} items selected"
    const span = placeholderSpanOf(text)
    if (!span) {
        return text
    }

    return text.slice(0, span[0]) + String(count) + text.slice(span[1] + 1)
}

export const isOverSelectedLabels = (values: unknown, maxSelectedLabels: number | null | undefined): boolean =>
    maxSelectedLabels !== null && maxSelectedLabels !== undefined && selectedValuesOf(values).length > maxSelectedLabels

export const multipleSelectionLabel = (values: unknown, options: unknown[], fields: SelectFieldOptions, maxSelectedLabels?: number | null, selectedItemsLabel?: string | null): string => {
    const selected = selectedValuesOf(values)
    if (isOverSelectedLabels(selected, maxSelectedLabels)) {
        return selectedItemsLabelOf(selectedItemsLabel, selected.length)
    }

    return selected.map((value) => labelOfValue(value, options, fields)).join(", ")
}

export const optionRowAt = (event: Event, rows: unknown[]): { row: unknown; index: number } | null => {
    const element = (event.target as Element | null)?.closest("[data-option-index]")
    const index = Number(element?.getAttribute("data-option-index") ?? Number.NaN)
    if (!Number.isInteger(index) || index < 0) {
        return null
    }
    const row = rows.at(index)

    return row === undefined || isOptionGroupRow(row) ? null : { row, index }
}

export const sizeClassOf = (size: "small" | "large" | null | undefined): string => {
    if (size === "small") {
        return "px-2.5 py-1.5 text-sm"
    }

    return size === "large" ? "px-3.5 py-2.5 text-lg" : "px-3 py-2 text-base"
}

export const iconSizeClassOf = (size: "small" | "large" | null | undefined): string => {
    if (size === "small") {
        return "text-sm"
    }

    return size === "large" ? "text-lg" : "text-base"
}

type TextField = HTMLInputElement

export const typedTextOf = (event: Event): string => (event.target as TextField | null)?.value ?? ""

export const isCompletableQuery = (query: string | null | undefined, minLength: number): boolean =>
    typeof query === "string" && query.trim().length > 0 && query.length >= minLength

export const matchingSuggestion = (suggestions: unknown[], text: string, fields: SelectFieldOptions, locale?: string): unknown =>
    suggestions.find((option) => !isOptionGroupRow(option) && !isOptionDisabled(option, fields) && String(optionLabelOf(option, fields) ?? "").toLocaleLowerCase(locale) === text.toLocaleLowerCase(locale))

export const autoCompleteInputText = (value: unknown, fields: SelectFieldOptions): string => {
    if (value === null || value === undefined) {
        return ""
    }
    if (typeof value === "object") {
        const label = optionLabelOf(value, fields)

        return label === null || label === undefined ? String(value) : String(label)
    }

    return String(value)
}
