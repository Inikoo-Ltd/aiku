import type { StyleValue } from "vue"
import { deepEquals, resolveField } from "./selectOptions.ts"

export type SortOrder = 1 | -1

export type SortState = SortOrder | null

export type RowSelection<Row> = Row | Row[] | null

export interface SortRule {
    field: string
    order: SortOrder
}

export type ColumnAlign = "left" | "right" | "center"

export interface ColumnProps {
    field?: string
    header?: string
    align?: ColumnAlign
    sortable?: unknown
    sortField?: string
    selectionMode?: "multiple"
    frozen?: unknown
    alignFrozen?: "left" | "right"
    class?: unknown
    style?: StyleValue
    headerClass?: unknown
    headerStyle?: StyleValue
    bodyClass?: unknown
}

export interface ColumnNode {
    type?: unknown
    props?: Record<string, unknown> | null
    children?: unknown
}

export interface TableColumn {
    key: string
    props: ColumnProps
    slots: Record<string, unknown>
}

const isEmpty = (value: unknown): boolean =>
    value === null || value === undefined || value === "" || (Array.isArray(value) && value.length === 0)

const camelCase = (name: string): string => name.replace(/-(\w)/g, (_, letter: string) => letter.toUpperCase())

const slotsOf = (children: unknown): Record<string, unknown> =>
    children && typeof children === "object" && !Array.isArray(children) ? { ...children } : {}

export const columnsFrom = (nodes: (ColumnNode | null)[], columnType: unknown): TableColumn[] => {
    const flatten = (list: (ColumnNode | null)[]): ColumnNode[] =>
        list.flatMap((node) => {
            if (node?.type === columnType) {
                return [node]
            }

            return Array.isArray(node?.children) ? flatten(node.children) : []
        })

    const used = new Map<string, number>()

    return flatten(nodes).map((node) => {
        const props = Object.fromEntries(Object.entries(node.props ?? {}).map(([name, value]) => [camelCase(name), value])) as ColumnProps
        const name = props.field ?? props.header ?? "column"
        const count = used.get(name) ?? 0
        used.set(name, count + 1)

        return { key: count ? `${name}-${count}` : name, props, slots: slotsOf(node.children) }
    })
}

export const isOn = (value: unknown): boolean => value === "" || Boolean(value)

const collator = new Intl.Collator(undefined, { numeric: true })

const compareValues = (first: unknown, second: unknown, order: SortOrder): number => {
    if (isEmpty(first) || isEmpty(second)) {
        return Number(isEmpty(first)) - Number(isEmpty(second))
    }
    if (typeof first === "string" && typeof second === "string") {
        return collator.compare(first, second) * order
    }
    if (first === second) {
        return 0
    }

    return ((first as number) < (second as number) ? -1 : 1) * order
}

export const sortRows = <Row>(rows: Row[], rules: SortRule[]): Row[] => {
    if (!rules.length) {
        return rows
    }

    return [...rows].sort((first, second) => {
        for (const { field, order } of rules) {
            const result = compareValues(resolveField(first, field), resolveField(second, field), order)

            if (result) {
                return result
            }
        }

        return 0
    })
}

export const nextSortRules = (rules: SortRule[], field: string, removable: boolean, keepOthers = false): SortRule[] => {
    const current = rules.find((rule) => rule.field === field)
    const others = keepOthers ? rules.filter((rule) => rule.field !== field) : []

    if (!current) {
        return [...others, { field, order: 1 }]
    }
    if (current.order === -1 && removable) {
        return others
    }

    const turned: SortRule = { field, order: current.order === 1 ? -1 : 1 }

    return keepOthers ? rules.map((rule) => (rule.field === field ? turned : rule)) : [turned]
}

export const pageStart = (first: number, rowsPerPage: number, total: number): number => {
    const lastPageStart = Math.max(0, Math.ceil(total / rowsPerPage) - 1) * rowsPerPage

    return Math.min(Math.max(0, Math.floor(first / rowsPerPage) * rowsPerPage), lastPageStart)
}

export const pagedAbove = (rowsPerPage: number, rowsPerPageOptions: number[]): number => Math.min(15, rowsPerPage, ...rowsPerPageOptions)

export const isSameRow = (first: unknown, second: unknown, dataKey?: string): boolean =>
    dataKey ? resolveField(first, dataKey) === resolveField(second, dataKey) : deepEquals(first, second)

export const toggledSelection = <Row>(selection: Row[], row: Row, dataKey?: string): Row[] =>
    selection.some((item) => isSameRow(item, row, dataKey))
        ? selection.filter((item) => !isSameRow(item, row, dataKey))
        : [...selection, row]
