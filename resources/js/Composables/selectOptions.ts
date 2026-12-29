/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created on: 2026-12-29
 * Github: https://github.com/YudhistiraA
 * Copyright: 2026
 */

export type OptionField = string | ((option: any) => unknown)

export type FilterMatchMode = "contains" | "startsWith" | "endsWith" | "equals" | "notContains" | "notEquals"

export interface OptionGroupRow {
    optionGroup: any
    group: true
    index: number
}

export interface SelectFieldOptions {
    optionLabel?: OptionField | null
    optionValue?: OptionField | null
    optionDisabled?: OptionField | null
    optionGroupLabel?: OptionField | null
    optionGroupChildren?: OptionField | null
    dataKey?: OptionField | null
}

const isEmpty = (value: unknown): boolean =>
    value === null
    || value === undefined
    || value === ""
    || (Array.isArray(value) && value.length === 0)
    || (!(value instanceof Date) && typeof value === "object" && Object.keys(value as object).length === 0)

export const resolveField = (data: any, field: OptionField | null | undefined): any => {
    if (!data || !field) {
        return null
    }
    if (typeof field === "function") {
        return field(data)
    }
    if (typeof data !== "object") {
        return null
    }
    if (field in data || !field.includes(".")) {
        return data[field]
    }

    return field.split(".").reduce<any>((value, key) => (value === null || value === undefined ? null : value[key]), data)
}

export const deepEquals = (first: unknown, second: unknown): boolean => {
    if (first === second) {
        return true
    }
    if (first instanceof Date && second instanceof Date) {
        return first.getTime() === second.getTime()
    }
    if (first instanceof RegExp && second instanceof RegExp) {
        return first.toString() === second.toString()
    }
    if (!first || !second || typeof first !== "object" || typeof second !== "object") {
        return Number.isNaN(first) && Number.isNaN(second)
    }
    if (Array.isArray(first) !== Array.isArray(second)) {
        return false
    }
    if (Array.isArray(first) && Array.isArray(second)) {
        return first.length === second.length && first.every((item, index) => deepEquals(item, second[index]))
    }
    const firstKeys = Object.keys(first)
    const secondKeys = Object.keys(second)

    return firstKeys.length === secondKeys.length
        && firstKeys.every((key) => Object.prototype.hasOwnProperty.call(second, key) && deepEquals((first as any)[key], (second as any)[key]))
}

export const optionLabelOf = (option: any, fields: SelectFieldOptions): any =>
    fields.optionLabel ? resolveField(option, fields.optionLabel) : option

export const optionValueOf = (option: any, fields: SelectFieldOptions): any =>
    fields.optionValue ? resolveField(option, fields.optionValue) : option

export const isOptionGroupRow = (row: any): row is OptionGroupRow =>
    row !== null && typeof row === "object" && row.group === true && "optionGroup" in row

export const isOptionDisabled = (option: any, fields: SelectFieldOptions): boolean =>
    fields.optionDisabled ? Boolean(resolveField(option, fields.optionDisabled)) : false

export const isSelectableRow = (row: any, fields: SelectFieldOptions): boolean =>
    !isEmpty(row) && !isOptionGroupRow(row) && !isOptionDisabled(row, fields)

export const isSameValue = (selected: unknown, optionValue: unknown, fields: SelectFieldOptions): boolean => {
    const equalityKey = fields.optionValue ? null : fields.dataKey

    return equalityKey ? resolveField(selected, equalityKey) === resolveField(optionValue, equalityKey) : deepEquals(selected, optionValue)
}

export const isOptionSelected = (option: any, selected: unknown, fields: SelectFieldOptions): boolean =>
    isSameValue(selected, optionValueOf(option, fields), fields)

export const groupChildrenOf = (group: any, fields: SelectFieldOptions): any[] => resolveField(group, fields.optionGroupChildren) ?? []

export const flattenGroups = (groups: any[] | null | undefined, fields: SelectFieldOptions): any[] =>
    (groups ?? []).flatMap((group, index) => [{ optionGroup: group, group: true, index } satisfies OptionGroupRow, ...groupChildrenOf(group, fields)])

const LETTERS_WITHOUT_DECOMPOSITION: Record<string, string> = {
    ø: "o", Ø: "O", æ: "ae", Æ: "AE", œ: "oe", Œ: "OE", đ: "d", Đ: "D", ð: "d", Ð: "D", ł: "l", Ł: "L", ı: "i", þ: "p", Þ: "P", ħ: "h", Ħ: "H",
}

export const foldText = (text: unknown, locale?: string): string =>
    String(text)
        .normalize("NFD")
        .replace(/\p{Diacritic}/gu, "")
        .replace(/[øØæÆœŒđĐðÐłŁıþÞħĦ]/g, (letter) => LETTERS_WITHOUT_DECOMPOSITION[letter])
        .toLocaleLowerCase(locale)

const matchers: Record<FilterMatchMode, (value: string, filter: string) => boolean> = {
    contains: (value, filter) => value.includes(filter),
    notContains: (value, filter) => !value.includes(filter),
    startsWith: (value, filter) => value.startsWith(filter),
    endsWith: (value, filter) => value.endsWith(filter),
    equals: (value, filter) => value === filter,
    notEquals: (value, filter) => value !== filter,
}

export const matchesFilter = (value: unknown, filter: string, matchMode: FilterMatchMode = "contains", locale?: string): boolean => {
    if (filter === "") {
        return true
    }
    if (value === null || value === undefined) {
        return false
    }

    return matchers[matchMode](foldText(value, locale), foldText(filter, locale))
}

export const filterFieldsOf = (filterFields: OptionField[] | null | undefined, fields: SelectFieldOptions): OptionField[] =>
    filterFields?.length ? filterFields : fields.optionLabel ? [fields.optionLabel] : []

export const filterOptions = (
    options: any[],
    filter: string,
    searchFields: OptionField[],
    matchMode: FilterMatchMode = "contains",
    locale?: string,
): any[] =>
    options.filter((option) =>
        typeof option === "string" || typeof option === "number"
            ? matchesFilter(option, filter, matchMode, locale)
            : searchFields.some((field) => matchesFilter(resolveField(option, field), filter, matchMode, locale)),
    )

export interface VisibleOptionsInput extends SelectFieldOptions {
    options: any[] | null | undefined
    filter?: string | null
    filterFields?: OptionField[] | null
    filterMatchMode?: FilterMatchMode
    filterLocale?: string
}

export const visibleOptionsOf = (input: VisibleOptionsInput): any[] => {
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
        .map(({ group, children }) => ({ ...group, [childrenKey]: children }))

    return flattenGroups(filteredGroups, input)
}

export const allOptionsOf = (options: any[] | null | undefined, fields: SelectFieldOptions): any[] =>
    fields.optionGroupLabel ? flattenGroups(options, fields).filter((row) => !isOptionGroupRow(row)) : options ?? []

export const selectedOptionOf = (options: any[], selected: unknown, fields: SelectFieldOptions): any | undefined =>
    options.find((option) => !isOptionGroupRow(option) && isOptionSelected(option, selected, fields))

export const hasSelection = (value: unknown): boolean => value !== null && value !== undefined

export const firstSelectableIndex = (rows: any[], fields: SelectFieldOptions): number =>
    rows.findIndex((row) => isSelectableRow(row, fields))

export const lastSelectableIndex = (rows: any[], fields: SelectFieldOptions): number => {
    for (let index = rows.length - 1; index >= 0; index--) {
        if (isSelectableRow(rows[index], fields)) {
            return index
        }
    }

    return -1
}

export const nextSelectableIndex = (rows: any[], from: number, fields: SelectFieldOptions): number => {
    for (let index = from + 1; index < rows.length; index++) {
        if (isSelectableRow(rows[index], fields)) {
            return index
        }
    }

    return from
}

export const previousSelectableIndex = (rows: any[], from: number, fields: SelectFieldOptions): number => {
    for (let index = from - 1; index >= 0; index--) {
        if (isSelectableRow(rows[index], fields)) {
            return index
        }
    }

    return from
}

export const selectedIndexOf = (rows: any[], selected: unknown, fields: SelectFieldOptions): number =>
    rows.findIndex((row) => isSelectableRow(row, fields) && isOptionSelected(row, selected, fields))

export const typeAheadIndex = (rows: any[], typed: string, fields: SelectFieldOptions, locale?: string): number => {
    if (typed === "") {
        return -1
    }
    const wanted = typed.toLocaleLowerCase(locale)
    const labelOf = (row: any): string | null => {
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

export interface SelectChangeEvent {
    originalEvent: Event | null
    value: any
}

export interface AutoCompleteCompleteEvent {
    originalEvent: Event
    query: string
}

export interface AutoCompleteOptionEvent {
    originalEvent: Event | null
    value: any
}

export interface SelectFilterEvent {
    originalEvent: Event
    value: string
}

type SelectSectionPassThrough = string | Record<string, unknown> | ((options: { context?: Record<string, unknown> }) => Record<string, unknown>)

export type SelectPassThrough = Partial<
    Record<"root" | "label" | "labelContainer" | "clearIcon" | "dropdown" | "overlay" | "header" | "listContainer" | "list" | "option" | "optionGroup" | "emptyMessage" | "chipItem", SelectSectionPassThrough>
> & { pcFilter?: SelectSectionPassThrough | { root?: SelectSectionPassThrough }, pcInputText?: SelectSectionPassThrough | { root?: SelectSectionPassThrough } }

export const passThroughAttributes = (value: unknown, context?: Record<string, unknown>): Record<string, unknown> => {
    const resolved = typeof value === "function" ? value({ context }) : value

    return typeof resolved === "string" ? { class: resolved } : (resolved as Record<string, unknown> | undefined) ?? {}
}

export const nestedPassThroughAttributes = (value: unknown): Record<string, unknown> =>
    passThroughAttributes(value && typeof value === "object" && "root" in value ? (value as { root: unknown }).root : value)

export const selectedValuesOf = (value: unknown): any[] => (Array.isArray(value) ? value : [])

export const isOptionInSelection = (option: any, values: unknown, fields: SelectFieldOptions): boolean =>
    selectedValuesOf(values).some((selected) => isSameValue(selected, optionValueOf(option, fields), fields))

export const isSelectionLimitReached = (values: unknown, selectionLimit: number | null | undefined): boolean =>
    !!selectionLimit && selectedValuesOf(values).length >= selectionLimit

export const isMultipleOptionDisabled = (option: any, values: unknown, fields: SelectFieldOptions, selectionLimit?: number | null): boolean =>
    isOptionDisabled(option, fields) || (isSelectionLimitReached(values, selectionLimit) && !isOptionInSelection(option, values, fields))

export const toggleOptionValue = (values: unknown, option: any, fields: SelectFieldOptions): any[] => {
    const current = selectedValuesOf(values)
    const value = optionValueOf(option, fields)

    return isOptionInSelection(option, current, fields)
        ? current.filter((selected) => !isSameValue(selected, value, fields))
        : [...current, value]
}

export const withoutValue = (values: unknown, value: unknown, fields: SelectFieldOptions): any[] =>
    selectedValuesOf(values).filter((selected) => !isSameValue(selected, value, fields))

export const selectableOptionsOf = (rows: any[], values: unknown, fields: SelectFieldOptions, selectionLimit?: number | null): any[] =>
    rows.filter((row) => !isOptionGroupRow(row) && !isMultipleOptionDisabled(row, values, fields, selectionLimit))

export const areAllSelected = (rows: any[], values: unknown, fields: SelectFieldOptions): boolean => {
    const options = rows.filter((row) => !isOptionGroupRow(row))

    return options.length > 0 && options.every((row) => isOptionDisabled(row, fields) || isOptionInSelection(row, values, fields))
}

export const labelOfValue = (value: unknown, options: any[], fields: SelectFieldOptions): string => {
    const option = options.find((row) => !isOptionGroupRow(row) && isSameValue(value, optionValueOf(row, fields), fields))
    const label = option === undefined ? (fields.optionValue || value === null || typeof value !== "object" ? value : resolveField(value, fields.optionLabel)) : optionLabelOf(option, fields)

    return label === null || label === undefined ? "" : String(label)
}

const lineBreaks = new Set(["\n", "\r", "\u2028", "\u2029"])

const placeholderSpanOf = (text: string): [number, number] | null => {
    let start = -1
    for (let index = 0; index < text.length; index++) {
        const character = text[index]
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
    const text = pattern || "{0} items selected"
    const span = placeholderSpanOf(text)
    if (!span) {
        return text
    }

    return text.slice(0, span[0]) + String(count) + text.slice(span[1] + 1)
}

export const isOverSelectedLabels = (values: unknown, maxSelectedLabels: number | null | undefined): boolean =>
    maxSelectedLabels !== null && maxSelectedLabels !== undefined && selectedValuesOf(values).length > maxSelectedLabels

export const multipleSelectionLabel = (values: unknown, options: any[], fields: SelectFieldOptions, maxSelectedLabels?: number | null, selectedItemsLabel?: string | null): string => {
    const selected = selectedValuesOf(values)
    if (isOverSelectedLabels(selected, maxSelectedLabels)) {
        return selectedItemsLabelOf(selectedItemsLabel, selected.length)
    }

    return selected.map((value) => labelOfValue(value, options, fields)).join(", ")
}

export const isCompletableQuery = (query: string | null | undefined, minLength: number): boolean =>
    typeof query === "string" && query.trim().length > 0 && query.length >= minLength

export const matchingSuggestion = (suggestions: any[], text: string, fields: SelectFieldOptions, locale?: string): any | undefined =>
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
