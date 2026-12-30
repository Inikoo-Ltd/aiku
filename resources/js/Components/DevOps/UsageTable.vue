<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts" generic="T extends Record<string, any>">
import { computed, ref, watch } from "vue"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPlus } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { hours, number } from "@/Components/DevOps/usage"

export type UsageColumn = { key: string, label: string, format?: "number" | "hours" | "ms" | "percent" | "text" }

const props = withDefaults(defineProps<{
    title: string
    rows: T[]
    rowKey: string
    labelHeader: string
    columns: UsageColumn[]
    defaultSort: string
    search?: (row: T) => string
    clickable?: boolean
    pageSize?: number
    note?: string
}>(), { pageSize: 50 })
const emit = defineEmits<{ open: [row: T] }>()

const needle = ref("")
const sortKey = ref(props.defaultSort)
const isDescending = ref(true)
const shown = ref(props.pageSize)
watch(() => props.defaultSort, (key) => {
    sortKey.value = key
    isDescending.value = true
})
watch(() => props.rows, () => shown.value = props.pageSize)

const sortBy = (key: string) => {
    isDescending.value = sortKey.value === key ? !isDescending.value : true
    sortKey.value = key
    shown.value = props.pageSize
}
const sorted = computed(() => {
    const text = needle.value.trim().toLowerCase()
    const column = props.columns.find(item => item.key === sortKey.value)
    const direction = isDescending.value ? -1 : 1
    const rows = props.rows.filter(row => !text || (props.search?.(row) ?? "").toLowerCase().includes(text))
    return sortKey.value
        ? [...rows].sort((a, b) => (column?.format === "text" ? String(b[sortKey.value] ?? "").localeCompare(String(a[sortKey.value] ?? "")) : Number(a[sortKey.value] ?? -Infinity) - Number(b[sortKey.value] ?? -Infinity)) * direction)
        : rows
})
const cell = (row: T, column: UsageColumn) => {
    const value = row[column.key]
    if (value === null || value === undefined) {
        return "—"
    }
    return {
        hours: () => hours(value),
        ms: () => `${Intl.NumberFormat(undefined, { maximumFractionDigits: 0 }).format(value / 1000)} ms`,
        percent: () => `${value >= 0 ? "+" : "−"}${Math.abs(value)}%`,
        text: () => String(value),
        number: () => number(value),
    }[column.format ?? "number"]()
}
const tone = (row: T, column: UsageColumn) => {
    if (column.format === "ms") {
        return row[column.key] >= 1_000_000 ? "text-red-600" : row[column.key] >= 400_000 ? "text-amber-600" : "text-gray-700"
    }
    return column.format === "text" ? "text-gray-500" : Number(row[column.key]) ? "text-gray-700" : "text-gray-400"
}
</script>

<template>
    <div class="rounded-lg border bg-white">
        <div class="flex flex-wrap items-center gap-3 px-3 py-2.5">
            <div class="text-sm font-semibold text-gray-900"><span class="tabular-nums">{{ number(sorted.length) }}</span> {{ title }}</div>
            <slot name="toolbar" />
            <span v-if="note" class="text-xs text-gray-500">{{ note }}</span>
            <InputText v-if="search" v-model="needle" size="small" class="ml-auto w-56" :placeholder="ctrans('Search')" :aria-label="ctrans('Search')" />
        </div>
        <div class="overflow-x-auto border-t">
            <table class="min-w-full text-xs">
                <thead class="whitespace-nowrap text-left text-gray-600">
                    <tr class="border-b-2 border-gray-300">
                        <th class="px-3 py-2 font-medium">{{ labelHeader }}</th>
                        <th v-for="column in columns" :key="column.key" class="px-3 py-2 font-medium" :class="column.format === 'text' ? '' : 'text-right'" :aria-sort="sortKey === column.key ? (isDescending ? 'descending' : 'ascending') : undefined">
                            <button class="hover:text-gray-900" :class="sortKey === column.key ? 'text-gray-900' : ''" :data-track="`action:usage-sort-${column.key}`" @click="sortBy(column.key)">
                                {{ column.label }} <span aria-hidden="true">{{ sortKey === column.key ? (isDescending ? "▾" : "▴") : "" }}</span>
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in sorted.slice(0, shown)" :key="String(row[rowKey])" class="border-t" :class="clickable ? 'cursor-pointer hover:bg-gray-50' : ''" @click="clickable && emit('open', row)">
                        <td class="w-full max-w-0 truncate px-3 py-1.5 font-medium text-gray-700"><slot name="label" :row="row">{{ row[rowKey] }}</slot></td>
                        <td v-for="column in columns" :key="column.key" class="whitespace-nowrap px-3 py-1.5 tabular-nums" :class="[column.format === 'text' ? '' : 'text-right', tone(row, column)]">{{ cell(row, column) }}</td>
                    </tr>
                    <tr v-if="!sorted.length"><td :colspan="columns.length + 1" class="px-3 py-6 text-center text-sm text-gray-500">{{ needle ? ctrans("Nothing matches the search") : ctrans("Nothing recorded in this period") }}</td></tr>
                </tbody>
            </table>
            <div v-if="sorted.length > shown" class="flex items-center gap-3 border-t px-3 py-2 text-xs text-gray-500">
                {{ ctrans("Showing :shown of :total", { shown: number(shown), total: number(sorted.length) }) }}
                <Button type="tertiary" size="xs" :label="ctrans('Show more')" data-track="action:usage-show-more" @click="shown += pageSize">
                    <template #icon><FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </div>
    </div>
</template>
