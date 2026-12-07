<script lang="ts">
export const formatMicroseconds = (microseconds: number | null | undefined) => {
    const value = Number(microseconds) || 0
    if (value < 1000) {
        return `${value.toFixed(0)}µs`
    }
    if (value < 1_000_000) {
        return `${(value / 1000).toFixed(value < 10_000 ? 2 : 0)}ms`
    }
    const seconds = value / 1_000_000
    if (seconds < 60) {
        return `${seconds.toFixed(2)}s`
    }
    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)}m ${Math.round(seconds % 60)}s`
    }
    return `${Math.floor(seconds / 3600)}h ${Math.round(seconds % 3600 / 60)}m`
}
</script>

<script setup lang="ts">
import { computed, ref } from "vue"
import Panel from "primevue/panel"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SqlCode from "@/Components/DevOps/SqlCode.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"

export type TraceSpan = { type: "query" | "cache" | "http" | "log" | "exception" | "job", offset: number, duration: number, label: string, file: string | null, line: number | null }
export type TracePanels = {
    info: { date: string, status_code: number, environment: string | null, server: string | null, request_size: number | null, response_size: number | null, peak_memory: number }
    user: { user_id: string | null, name: string | null, ip: string | null }
    headers: Record<string, string>
}
export type Trace = {
    summary: { kind: "request" | "job" | "command", title: string, subtitle: string | null, status: string | null, failed: boolean, duration: number, created_at: string, user_id: string | null, peak_memory_usage: number, exception_preview: string | null, panels?: TracePanels }
    stages: { label: string, duration: number }[]
    spans: TraceSpan[]
    truncated: boolean
}

const props = defineProps<{ trace: Trace }>()
defineEmits<{ close: [] }>()

const bars: Record<TraceSpan["type"], string> = {
    query: "border-sky-500 bg-sky-100", cache: "border-emerald-500 bg-emerald-100", http: "border-amber-500 bg-amber-100",
    log: "border-slate-500 bg-slate-200", exception: "border-rose-600 bg-rose-100", job: "border-violet-500 bg-violet-100",
}
const texts: Record<TraceSpan["type"], string> = { query: "text-sky-700", cache: "text-emerald-700", http: "text-amber-700", log: "text-slate-600", exception: "text-rose-600", job: "text-violet-700" }
const typeLabels = computed<Record<TraceSpan["type"], string>>(() => ({ query: ctrans("Query"), cache: ctrans("Cache"), http: ctrans("Outgoing"), log: ctrans("Log"), exception: ctrans("Exception"), job: ctrans("Job dispatch") }))

const total = computed(() => Math.max(props.trace.summary.duration, ...props.trace.spans.map(span => span.offset + span.duration), 1))
const percent = (value: number) => Math.min(100, Math.max(0, value) / total.value * 100)
const bar = (offset: number, duration: number) => ({ left: `${percent(offset)}%`, width: `max(3px, ${percent(duration)}%)` })
const caption = (offset: number) => percent(offset) <= 55 ? { left: `${percent(offset)}%` } : { right: `${100 - percent(offset)}%` }

const stages = computed(() => {
    let start = 0
    return props.trace.stages.map((stage) => {
        const positioned = { ...stage, offset: start }
        start += stage.duration
        return positioned
    })
})

const queryCounts = computed(() => props.trace.spans.reduce<Record<string, number>>((counts, span) => {
    if (span.type === "query") {
        counts[span.label] = (counts[span.label] ?? 0) + 1
    }
    return counts
}, {}))
const isDuplicate = (span: TraceSpan) => span.type === "query" && queryCounts.value[span.label] > 1

type Filter = TraceSpan["type"] | "all" | "duplicates"
const filter = ref<Filter>("all")
const filters = computed(() => {
    const types = [...new Set(props.trace.spans.map(span => span.type))]
    const duplicates = props.trace.spans.filter(isDuplicate).length
    return [
        { label: ctrans("All"), value: "all" as Filter, count: props.trace.spans.length },
        ...types.map(type => ({ label: typeLabels.value[type], value: type as Filter, count: props.trace.spans.filter(span => span.type === type).length })),
        ...(duplicates ? [{ label: ctrans("Duplicates"), value: "duplicates" as Filter, count: duplicates }] : []),
    ]
})
const spans = computed(() => props.trace.spans.map((span, index) => ({ span, index }))
    .filter(({ span }) => filter.value === "all" || (filter.value === "duplicates" ? isDuplicate(span) : span.type === filter.value)))

const opened = ref<number | null>(null)

const bytes = (value: number | null | undefined) => {
    const size = Number(value ?? 0)
    return size >= 1048576 ? `${(size / 1048576).toFixed(1)} MB` : size >= 1024 ? `${(size / 1024).toFixed(1)} kB` : `${size} B`
}
const info = computed(() => {
    const panel = props.trace.summary.panels?.info
    return panel ? [
        [ctrans("Date"), `${panel.date} UTC`], [ctrans("Status"), String(panel.status_code)], [ctrans("Environment"), panel.environment ?? "—"], [ctrans("Server"), panel.server ?? "—"],
        [ctrans("Request size"), bytes(panel.request_size)], [ctrans("Response size"), bytes(panel.response_size)], [ctrans("Peak memory"), bytes(panel.peak_memory)],
    ] : []
})
const user = computed(() => {
    const panel = props.trace.summary.panels?.user
    return panel ? [[ctrans("User"), panel.user_id ? `${panel.name || ctrans("Unknown")} · #${panel.user_id}` : ctrans("Guest")], ["IP", panel.ip ?? "—"]] : []
})
const panelPt = { header: "!px-3 !py-2 text-sm", content: "!px-3 !pb-3 !pt-0" }
</script>

<template>
    <div class="rounded-lg border bg-white p-4">
        <div class="mb-3 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="break-all font-mono text-sm font-semibold text-gray-900">{{ trace.summary.title }}</div>
                <div class="mt-1 text-xs text-gray-500">
                    <template v-if="trace.summary.subtitle">{{ trace.summary.subtitle }} · </template>
                    <span :class="trace.summary.failed ? 'font-semibold text-rose-600' : ''">{{ trace.summary.status }}</span> ·
                    {{ formatMicroseconds(trace.summary.duration) }} · {{ bytes(trace.summary.peak_memory_usage) }} · {{ trace.summary.created_at }} UTC
                    <template v-if="trace.summary.user_id"> · {{ ctrans("user") }} {{ trace.summary.user_id }}</template>
                </div>
                <div v-if="trace.truncated" class="mt-1 text-xs text-amber-700">{{ ctrans("Showing the first 500 of each kind of event") }}</div>
                <div v-if="trace.summary.exception_preview" class="mt-1 text-xs text-rose-700">{{ trace.summary.exception_preview }}</div>
            </div>
            <Button type="tertiary" size="xs" :label="ctrans('Close')" data-track="action:telemetry-close-trace" @click="$emit('close')">
                <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>

        <div v-if="trace.summary.panels" class="mb-4 grid grid-cols-1 gap-3 lg:grid-cols-2">
            <Panel :header="ctrans('Info')" toggleable :pt="panelPt">
                <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs">
                    <template v-for="[label, value] in info" :key="label"><dt class="text-gray-500">{{ label }}</dt><dd class="font-mono text-gray-700">{{ value }}</dd></template>
                </dl>
            </Panel>
            <Panel :header="ctrans('User')" toggleable :pt="panelPt">
                <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs">
                    <template v-for="[label, value] in user" :key="label"><dt class="text-gray-500">{{ label }}</dt><dd class="font-mono text-gray-700">{{ value }}</dd></template>
                </dl>
            </Panel>
            <Panel :header="ctrans('Headers')" toggleable collapsed class="lg:col-span-2" :pt="panelPt">
                <dl class="grid grid-cols-[14rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs">
                    <template v-for="(value, name) in trace.summary.panels.headers" :key="name"><dt class="truncate font-mono text-gray-500">{{ name }}</dt><dd class="break-all font-mono text-gray-700">{{ value }}</dd></template>
                </dl>
                <div v-if="!Object.keys(trace.summary.panels.headers).length" class="text-xs text-gray-500">{{ ctrans("No headers were recorded") }}</div>
            </Panel>
        </div>

        <SegmentedToggle v-if="trace.spans.length" v-model="filter" :options="filters" :aria-label="ctrans('Kind of event')" class="mb-3" />

        <div class="max-h-[40rem] overflow-y-auto">
            <div class="grid grid-cols-[minmax(0,17rem)_minmax(0,1fr)] items-center gap-x-3 gap-y-1 font-mono text-[11px] leading-6">
                <div class="truncate font-semibold uppercase text-gray-900">{{ trace.summary.kind }} <span class="font-normal normal-case text-gray-500">{{ trace.summary.title }}</span></div>
                <div class="truncate rounded border border-[var(--app-accent)] bg-[var(--app-accent-soft)] px-1.5 text-gray-700">
                    <span class="font-semibold uppercase text-gray-900">{{ trace.summary.kind }}</span>
                    <span class="mx-1.5 rounded px-1 font-semibold" :class="trace.summary.failed ? 'bg-rose-600 text-white' : 'bg-emerald-600 text-white'">{{ trace.summary.status }}</span>
                    {{ formatMicroseconds(trace.summary.duration) }} <span class="text-gray-500">{{ trace.summary.title }}</span>
                </div>

                <template v-if="filter === 'all'">
                    <template v-for="stage in stages" :key="stage.label">
                        <div class="truncate pl-3 font-semibold uppercase text-gray-600">{{ stage.label }}</div>
                        <div class="relative h-6 overflow-hidden">
                            <div class="absolute inset-y-0.5 rounded-sm border-l-2 border-gray-400 bg-gray-100" :style="bar(stage.offset, stage.duration)" />
                            <div class="absolute inset-y-0 flex items-center gap-1.5 whitespace-nowrap px-1.5" :style="caption(stage.offset)">
                                <span class="font-semibold uppercase text-gray-600">{{ stage.label }}</span><span class="text-gray-500">{{ formatMicroseconds(stage.duration) }}</span>
                            </div>
                        </div>
                    </template>
                </template>

                <template v-for="{ span, index } in spans" :key="index">
                    <button class="flex min-w-0 items-center gap-1.5 pl-6 text-left" :title="span.label" @click="opened = opened === index ? null : index">
                        <span class="shrink-0 font-semibold uppercase" :class="isDuplicate(span) ? 'text-amber-600' : texts[span.type]">{{ typeLabels[span.type] }}</span>
                        <SqlCode v-if="span.type === 'query'" :sql="span.label" inline class="min-w-0 !text-[11px]" />
                        <span v-else class="truncate text-gray-500">{{ span.label }}</span>
                    </button>
                    <button class="relative block h-6 overflow-hidden text-left" :aria-expanded="opened === index" @click="opened = opened === index ? null : index">
                        <span class="absolute inset-y-0.5 rounded-sm border-l-2" :class="bars[span.type]" :style="bar(span.offset, span.duration)" />
                        <span class="absolute inset-y-0 flex max-w-full items-center gap-1.5 whitespace-nowrap px-1.5" :style="caption(span.offset)">
                            <span class="font-semibold uppercase" :class="isDuplicate(span) ? 'text-amber-600' : texts[span.type]">{{ typeLabels[span.type] }}</span>
                            <span v-if="span.duration" class="text-gray-600">{{ formatMicroseconds(span.duration) }}</span>
                            <SqlCode v-if="span.type === 'query'" :sql="span.label" inline class="min-w-0 !text-[11px]" />
                            <span v-else class="truncate text-gray-500">{{ span.label }}</span>
                        </span>
                    </button>
                    <div v-if="opened === index" class="col-span-2 mb-2 rounded bg-gray-50 p-2 leading-5">
                        <SqlCode v-if="span.type === 'query'" :sql="span.label" />
                        <div v-else class="break-all">{{ span.label }}</div>
                        <div v-if="span.file" class="mt-1 text-gray-500">{{ span.file }}:{{ span.line }}</div>
                        <div class="mt-1 text-gray-500">
                            {{ ctrans("Starts at") }} {{ formatMicroseconds(span.offset) }}
                            <template v-if="isDuplicate(span)"> · {{ ctrans("this query ran :count times in this request", { count: queryCounts[span.label] }) }}</template>
                        </div>
                    </div>
                </template>
                <div v-if="!trace.spans.length" class="col-span-2 py-2 font-sans text-xs text-gray-500">{{ ctrans("No queries, cache events or outgoing requests were recorded") }}</div>
            </div>
        </div>
    </div>
</template>
