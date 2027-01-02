<script setup lang="ts" generic="Row">
import { computed, ref, useSlots, watch, type FunctionalComponent, type StyleValue } from "vue"
import type { AnyFn } from "@vueuse/core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheckSquare } from "@fas"
import { faSquare } from "@fal"
import Column from "@/Components/Pure/DataTable/Column.vue"
import Pagination from "@/Components/Table/Pagination.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import {
    columnsFrom,
    isOn,
    isSameRow,
    nextSortRules,
    pagedAbove,
    pageStart,
    sortRows,
    toggledSelection,
    type ColumnNode,
    type RowSelection,
    type SortRule,
    type SortState,
    type TableColumn,
} from "@/Composables/dataTable"
import { pageLinksFor, pageOfLink } from "@/Composables/pageLinks"
import { resolveField } from "@/Composables/selectOptions"
import { ctrans } from "@/Composables/useTrans"

const props = withDefaults(
    defineProps<{
        value?: Row[] | null
        dataKey?: string
        loading?: boolean
        lazy?: boolean
        paginator?: boolean
        rows?: number
        first?: number
        totalRecords?: number
        rowsPerPageOptions?: number[]
        sortField?: string | null
        sortOrder?: number | null
        sortMode?: "single" | "multiple"
        removableSort?: boolean
        selection?: RowSelection<Row>
        selectionMode?: "single"
        rowClass?: AnyFn
        scrollable?: boolean
        scrollHeight?: string
        tableStyle?: StyleValue
    }>(),
    { rows: 10, first: 0, sortMode: "single", rowsPerPageOptions: () => [] },
)

const emit = defineEmits<{
    "update:first": [first: number]
    "update:selection": [selection: Row[]]
    page: [event: { page: number, rows: number, first: number }]
    sort: [event: { sortField: string | null, sortOrder: SortState }]
    "row-click": [event: { originalEvent: Event, data: Row, index: number }]
    scroll: [event: Event]
}>()

const slots = useSlots()

const SlotContent: FunctionalComponent<{ render: unknown, scope?: object }> = ({ render, scope }) =>
    typeof render === "function" ? render(scope) : null
SlotContent.props = ["render", "scope"]

const tableColumns = (): TableColumn[] => columnsFrom((slots.default?.() ?? []) as ColumnNode[], Column)

const rulesFromProps = (): SortRule[] =>
    props.sortField && props.sortOrder ? [{ field: props.sortField, order: props.sortOrder > 0 ? 1 : -1 }] : []

const sortRules = ref<SortRule[]>(rulesFromProps())
const firstRow = ref(props.first)
const rowsPerPage = ref(props.rows)

watch(() => [props.sortField, props.sortOrder], () => (sortRules.value = rulesFromProps()))
watch(() => props.first, (first) => (firstRow.value = first))
watch(() => props.rows, (rows) => (rowsPerPage.value = rows))

const allRows = computed<Row[]>(() => props.value ?? [])
const sortedRows = computed(() => (props.lazy ? allRows.value : sortRows(allRows.value, sortRules.value)))
const total = computed(() => (props.lazy ? props.totalRecords ?? 0 : allRows.value.length))
const start = computed(() => (props.paginator ? pageStart(firstRow.value, rowsPerPage.value, total.value) : 0))
const shownRows = computed(() =>
    props.paginator && !props.lazy ? sortedRows.value.slice(start.value, start.value + rowsPerPage.value) : sortedRows.value,
)
const pageLinks = computed(() => pageLinksFor(start.value / rowsPerPage.value + 1, rowsPerPage.value, total.value))

const goTo = (first: number) => {
    firstRow.value = first
    emit("update:first", first)
    emit("page", { page: first / rowsPerPage.value, rows: rowsPerPage.value, first })
}

const onPageLink = (url: string | null) => {
    const page = pageOfLink(url)

    if (page) {
        goTo((page - 1) * rowsPerPage.value)
    }
}

const onRowsPerPage = (rows: number | string) => {
    rowsPerPage.value = Number(rows)
    goTo(0)
}

const sortKey = ({ props: column }: TableColumn): string => column.sortField ?? column.field ?? ""
const orderOf = (column: TableColumn): SortState => sortRules.value.find(({ field }) => field === sortKey(column))?.order ?? null
const ariaSort = (column: TableColumn) => {
    if (!isOn(column.props.sortable)) {
        return undefined
    }

    return { "1": "ascending", "-1": "descending", null: "none" }[String(orderOf(column))] as "ascending" | "descending" | "none"
}

const onSort = (column: TableColumn, event: MouseEvent) => {
    const keepOthers = props.sortMode === "multiple" && (event.ctrlKey || event.metaKey)

    sortRules.value = nextSortRules(sortRules.value, sortKey(column), props.removableSort, keepOthers)
    emit("sort", { sortField: sortRules.value[0]?.field ?? null, sortOrder: sortRules.value[0]?.order ?? null })

    if (props.paginator) {
        goTo(0)
    }
}

const cellValue = (row: Row, column: TableColumn): unknown => resolveField(row, column.props.field)
const alignClass = ({ props: column }: TableColumn) => (column.align && column.align !== "left" ? `app-datatable-${column.align}` : "")
const frozenClass = ({ props: column }: TableColumn) => {
    if (!isOn(column.frozen)) {
        return ""
    }

    return column.alignFrozen === "right" ? "app-datatable-frozen-end" : "app-datatable-frozen-start"
}

const rowKey = (row: Row, index: number): PropertyKey => (resolveField(row, props.dataKey) as PropertyKey | null) ?? `row-${index}`

const selectedRows = computed<Row[]>(() => {
    if (Array.isArray(props.selection)) {
        return props.selection
    }

    return props.selection ? [props.selection as Row] : []
})
const isSelected = (row: Row): boolean => selectedRows.value.some((item) => isSameRow(item, row, props.dataKey))
const isAllSelected = computed(() => allRows.value.length > 0 && allRows.value.every(isSelected))

const toggleRow = (row: Row) => {
    emit("update:selection", toggledSelection(selectedRows.value, row, props.dataKey))
}

const toggleAll = () => {
    emit("update:selection", isAllSelected.value ? [] : [...sortedRows.value])
}

const isControl = (event: Event): boolean => {
    const control = (event.target as HTMLElement).closest("a, button, input, select, textarea, label, [role='combobox']")

    return control !== null && (event.currentTarget as HTMLElement).contains(control)
}

const onRowClick = (event: Event, row: Row, index: number) => {
    if (!isControl(event)) {
        emit("row-click", { originalEvent: event, data: row, index })
    }
}

const tableBodies = ref<HTMLTableSectionElement[]>([])
const focusRow = (index: number) => {
    tableBodies.value.at(0)?.rows.item(index - start.value)?.focus()
}

const onRowKey = (event: KeyboardEvent, row: Row, index: number) => {
    if (!props.selectionMode || event.target !== event.currentTarget) {
        return
    }

    if (event.key === "Enter" || event.key === " ") {
        event.preventDefault()
        onRowClick(event, row, index)
    } else if (event.key === "ArrowDown") {
        event.preventDefault()
        focusRow(index + 1)
    } else if (event.key === "ArrowUp") {
        event.preventDefault()
        focusRow(index - 1)
    }
}
</script>

<template>
    <div class="app-datatable" :aria-busy="loading || undefined">
        <div v-if="$slots.header" class="app-datatable-header">
            <slot name="header" />
        </div>

        <div class="app-datatable-body">
            <div class="app-datatable-scroll" :style="{ maxHeight: scrollHeight }" @scroll="emit('scroll', $event)">
                <template v-for="(columns, table) in [tableColumns()]" :key="table">
                    <table class="app-datatable-table" :style="tableStyle">
                        <thead class="app-datatable-thead" :class="{ 'app-datatable-thead-sticky': scrollHeight }">
                            <tr>
                                <th
                                    v-for="column in columns"
                                    :key="column.key"
                                    scope="col"
                                    class="app-datatable-header-cell"
                                    :class="[alignClass(column), frozenClass(column), column.props.class, column.props.headerClass]"
                                    :style="[column.props.style, column.props.headerStyle]"
                                    :aria-sort="ariaSort(column)">
                                    <button
                                        v-if="column.props.selectionMode"
                                        type="button"
                                        role="checkbox"
                                        class="app-datatable-check"
                                        :aria-checked="isAllSelected"
                                        :aria-label="ctrans('Select all')"
                                        @click="toggleAll">
                                        <FontAwesomeIcon :icon="isAllSelected ? faCheckSquare : faSquare" :class="isAllSelected ? 'text-green-500' : 'text-gray-500 hover:text-gray-700'" fixed-width aria-hidden="true" />
                                    </button>
                                    <component
                                        :is="isOn(column.props.sortable) ? 'button' : 'div'"
                                        v-else
                                        :type="isOn(column.props.sortable) ? 'button' : undefined"
                                        class="app-datatable-header-content"
                                        @click="isOn(column.props.sortable) && onSort(column, $event)">
                                        <SlotContent v-if="column.slots.header" :render="column.slots.header" />
                                        <span v-else>{{ column.props.header }}</span>
                                        <svg
                                            v-if="isOn(column.props.sortable)"
                                            class="app-datatable-sort-icon"
                                            :class="orderOf(column) ? 'text-green-500' : 'text-gray-400'"
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 320 512"
                                            aria-hidden="true">
                                            <path v-if="orderOf(column) !== -1" fill="currentColor" d="M279 224H41c-21.4 0-32.1-25.9-17-41L143 64c9.4-9.4 24.6-9.4 33.9 0l119 119c15.2 15.1 4.5 41-16.9 41z" />
                                            <path v-if="orderOf(column) !== 1" fill="currentColor" d="M41 288h238c21.4 0 32.1 25.9 17 41L177 448c-9.4 9.4-24.6 9.4-33.9 0L24 329c-15.1-15.1-4.4-41 17-41z" />
                                        </svg>
                                    </component>
                                </th>
                            </tr>
                        </thead>

                        <tbody ref="tableBodies" class="app-datatable-tbody">
                            <tr
                                v-for="(row, index) in shownRows"
                                :key="rowKey(row, start + index)"
                                class="app-datatable-row"
                                :class="[{ 'app-datatable-row-selected': isSelected(row), 'app-datatable-row-selectable': selectionMode }, rowClass?.(row)]"
                                :tabindex="selectionMode ? 0 : undefined"
                                :aria-selected="selectionMode ? isSelected(row) : undefined"
                                @click="onRowClick($event, row, start + index)"
                                @keydown="onRowKey($event, row, start + index)">
                                <td
                                    v-for="column in columns"
                                    :key="column.key"
                                    class="app-datatable-cell"
                                    :class="[alignClass(column), frozenClass(column), column.props.class, column.props.bodyClass]"
                                    :style="column.props.style">
                                    <button
                                        v-if="column.props.selectionMode"
                                        type="button"
                                        role="checkbox"
                                        class="app-datatable-check"
                                        :aria-checked="isSelected(row)"
                                        :aria-label="ctrans('Select row')"
                                        @click="toggleRow(row)">
                                        <FontAwesomeIcon :icon="isSelected(row) ? faCheckSquare : faSquare" :class="isSelected(row) ? 'text-green-500' : 'text-gray-500 hover:text-gray-700'" fixed-width aria-hidden="true" />
                                    </button>
                                    <SlotContent v-else-if="column.slots.body" :render="column.slots.body" :scope="{ data: row, index: start + index }" />
                                    <template v-else>{{ cellValue(row, column) }}</template>
                                </td>
                            </tr>
                            <tr v-if="!shownRows.length">
                                <td :colspan="columns.length" class="app-datatable-empty">
                                    <template v-if="!loading">
                                        <slot name="empty">{{ ctrans("No data available.") }}</slot>
                                    </template>
                                </td>
                            </tr>
                        </tbody>

                        <tfoot v-if="columns.some((column) => column.slots.footer)" class="app-datatable-tfoot">
                            <tr>
                                <td
                                    v-for="column in columns"
                                    :key="column.key"
                                    class="app-datatable-cell"
                                    :class="[alignClass(column), frozenClass(column), column.props.class]"
                                    :style="column.props.style">
                                    <SlotContent :render="column.slots.footer" />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </template>
            </div>

            <div v-if="loading" class="app-datatable-loading">
                <slot name="loading"><LoadingIcon class="text-2xl" /></slot>
            </div>
        </div>

        <div v-if="$slots.footer" class="app-datatable-footer">
            <slot name="footer" />
        </div>

        <Pagination
            v-if="paginator && total > 0"
            :hasData="true"
            :meta="pageLinks"
            :maxPages="7"
            :perPageOptions="rowsPerPageOptions"
            :pagedAbove="pagedAbove(rowsPerPage, rowsPerPageOptions)"
            :onClick="onPageLink"
            :onPerPageChange="onRowsPerPage" />
    </div>
</template>

<style src="../../../../css/data-table.css"></style>
