<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import InputText from "@/Components/Pure/InputText.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPlus } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import SqlCode from "@/Components/DevOps/SqlCode.vue"
import TelemetrySeriesCards from "@/Components/DevOps/TelemetrySeriesCards.vue"
import TelemetryRuns from "@/Components/DevOps/TelemetryRuns.vue"
import { formatMicroseconds } from "@/Components/DevOps/TraceWaterfall.vue"
import { localTime, routeParts, Row, Run, SectionData, SectionDefinition, toneText, whole } from "@/Components/DevOps/telemetry"

const props = defineProps<{ definition: SectionDefinition, data: SectionData }>()
const emit = defineEmits<{ openGroup: [row: Row], openRun: [run: Run], openException: [fingerprint: string] }>()

const pageSize = 100
const search = ref("")
const sortKey = ref(props.definition.defaultSort)
const isDescending = ref(true)
const shown = ref(pageSize)
const view = ref<"groups" | "slow">("groups")
watch(() => props.definition.key, () => {
    search.value = ""
    sortKey.value = props.definition.defaultSort
    isDescending.value = true
    shown.value = pageSize
    view.value = "groups"
})

type Column = { key: string, label: string, format: "count" | "duration", tone: string }
const totalKey = computed(() => props.definition.key === "exceptions" ? "occurrences" : "calls")
const columns = computed<Column[]>(() => [
    ...props.definition.columns.map(count => ({ key: count.key, label: count.label, format: "count" as const, tone: toneText[count.tone] })),
    ...(props.definition.hasTotal ? [{ key: totalKey.value, label: props.definition.key === "users" ? ctrans("Requests") : ctrans("Total"), format: "count" as const, tone: "" }] : []),
    ...(props.definition.hasTiming ? [
        { key: "avg", label: ctrans("Avg"), format: "duration" as const, tone: "" },
        { key: "p95", label: "P95", format: "duration" as const, tone: "" },
        { key: "max_duration", label: ctrans("Slowest"), format: "duration" as const, tone: "" },
        { key: "total_duration", label: ctrans("Total time"), format: "duration" as const, tone: "" },
    ] : []),
])

const sortBy = (key: string) => {
    isDescending.value = sortKey.value === key ? !isDescending.value : true
    sortKey.value = key
    shown.value = pageSize
}

const searchable = (row: Row) => [row.label, row.exception_class, row.exception_message, row.user_id, row.queue, row.channel].filter(Boolean).join(" ").toLowerCase()
const rows = computed(() => {
    const needle = search.value.trim().toLowerCase()
    const direction = isDescending.value ? -1 : 1
    return props.data.rows
        .filter(row => !needle || searchable(row).includes(needle))
        .sort((a, b) => (Number(a[sortKey.value] ?? 0) - Number(b[sortKey.value] ?? 0)) * direction)
})

const isClickable = computed(() => props.definition.canDrill || props.definition.key === "exceptions")
const open = (row: Row) => {
    if (props.definition.key === "exceptions") {
        emit("openException", String(row.fingerprint))
    } else if (props.definition.canDrill) {
        emit("openGroup", row)
    }
}
const rowKey = (row: Row) => String(row.group_hash ?? row.fingerprint)
const subtitle = (row: Row) => [row.queue, row.expression, row.connection, row.channel, row.store].filter(Boolean).join(" · ")
const cell = (row: Row, column: Column) => {
    const value = row[column.key]
    if (value === null || value === undefined) {
        return "—"
    }
    return column.format === "duration" ? formatMicroseconds(Number(value)) : whole(value)
}

const viewOptions = computed(() => [
    { label: props.definition.noun, value: "groups" as const },
    { label: props.definition.key === "commands" ? ctrans("Slowest, last day") : ctrans("Slowest, last hour"), value: "slow" as const },
])
</script>

<template>
    <div class="space-y-4">
        <TelemetrySeriesCards v-if="definition.chart.length" :points="data.series" :counts="definition.chart" :range="data.range" :count-title="definition.title"
            :duration-title="definition.hasDurationChart ? ctrans('Duration') : undefined" />

        <div class="rounded-lg border bg-white">
            <div class="flex flex-wrap items-center gap-3 px-3 py-2.5">
                <div class="text-sm font-semibold text-gray-900"><span class="tabular-nums">{{ whole(view === "slow" ? data.slow?.length : rows.length) }}</span> {{ definition.noun }}</div>
                <SegmentedToggle v-if="data.slow?.length" v-model="view" :options="viewOptions" :aria-label="ctrans('View')" />
                <span v-if="view === 'groups' && data.rows.length >= data.limit" class="text-xs text-gray-500">{{ definition.key === "cache" || definition.key === "users" ? ctrans("Busiest :count", { count: data.limit }) : ctrans("Top :count by total time", { count: data.limit }) }}</span>
                <span v-if="data.guests" class="text-xs text-gray-500">{{ ctrans(":count requests from guests are not listed", { count: whole(data.guests) }) }}</span>
                <InputText v-if="view === 'groups'" v-model="search" size="small" class="ml-auto w-56" :placeholder="ctrans('Search')" :aria-label="ctrans('Search')" />
            </div>

            <TelemetryRuns v-if="view === 'slow'" :section="definition.key" :runs="data.slow ?? []" class="border-t" @open="run => emit('openRun', run)" />

            <div v-else class="overflow-x-auto border-t">
                <table class="min-w-full text-sm">
                    <thead class="whitespace-nowrap text-left text-xs text-gray-600">
                        <tr>
                            <th class="px-3 py-2 font-medium">{{ definition.noun }}</th>
                            <th v-for="column in columns" :key="column.key" class="px-3 py-2 text-right font-medium" :aria-sort="sortKey === column.key ? (isDescending ? 'descending' : 'ascending') : undefined">
                                <button class="hover:text-gray-900" :class="sortKey === column.key ? 'text-gray-900' : ''" :data-track="`action:telemetry-sort-${column.key}`" @click="sortBy(column.key)">
                                    {{ column.label }} <span aria-hidden="true">{{ sortKey === column.key ? (isDescending ? "▾" : "▴") : "" }}</span>
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows.slice(0, shown)" :key="rowKey(row)" class="border-t align-top" :class="isClickable ? 'cursor-pointer hover:bg-gray-50' : ''" @click="open(row)">
                            <td class="w-full max-w-0 px-3 py-1.5">
                                <div v-if="definition.key === 'requests'" class="flex items-center gap-2 font-mono text-xs text-gray-700">
                                    <span v-if="routeParts(row.label).methods" class="shrink-0 rounded bg-gray-100 px-1 py-0.5 text-[10px] font-medium text-gray-600">{{ routeParts(row.label).methods }}</span>
                                    <span class="truncate" :title="routeParts(row.label).path">{{ routeParts(row.label).path || ctrans("No matching route") }}</span>
                                </div>
                                <SqlCode v-else-if="definition.key === 'queries'" :sql="row.label ?? ''" compact />
                                <template v-else-if="definition.key === 'exceptions'">
                                    <div class="font-mono text-xs font-medium text-gray-700">{{ row.exception_class ?? row.fingerprint }}</div>
                                    <div class="line-clamp-2 text-xs text-gray-500">{{ row.exception_message }}</div>
                                    <div class="text-xs text-gray-500">{{ [row.status, row.priority, row.last_seen_at ? localTime(String(row.last_seen_at)) : null].filter(Boolean).join(" · ") }}</div>
                                </template>
                                <template v-else-if="definition.key === 'users'">
                                    <div class="truncate text-xs font-medium text-gray-700">{{ row.label ?? ctrans("Unknown") }}</div>
                                    <div class="text-xs tabular-nums text-gray-500">#{{ row.user_id }}</div>
                                </template>
                                <div v-else class="truncate font-mono text-xs text-gray-700" :title="row.label ?? ''">{{ row.label }}</div>
                                <div v-if="subtitle(row)" class="truncate text-xs text-gray-500">{{ subtitle(row) }}</div>
                            </td>
                            <td v-for="column in columns" :key="column.key" class="whitespace-nowrap px-3 py-1.5 text-right text-xs tabular-nums"
                                :class="[column.format === 'duration' ? 'font-mono text-gray-700' : Number(row[column.key]) ? (column.tone || 'text-gray-700') : 'text-gray-400']">
                                {{ cell(row, column) }}
                            </td>
                        </tr>
                        <tr v-if="!rows.length"><td :colspan="columns.length + 1" class="px-3 py-6 text-center text-sm text-gray-500">{{ search ? ctrans("Nothing matches the search") : ctrans("Nothing recorded in this period") }}</td></tr>
                    </tbody>
                </table>
                <div v-if="rows.length > shown" class="flex items-center gap-3 border-t px-3 py-2 text-xs text-gray-500">
                    {{ ctrans("Showing :shown of :total", { shown: whole(shown), total: whole(rows.length) }) }}
                    <Button type="tertiary" size="xs" :label="ctrans('Show more')" data-track="action:telemetry-show-more" @click="shown += pageSize">
                        <template #icon><FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
