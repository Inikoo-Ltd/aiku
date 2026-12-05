<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 04 Oct 2026 16:10:00 Coordinated Universal Time
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { router } from "@inertiajs/vue3"
import { computed, nextTick, onMounted, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faBriefcase, faCheckCircle, faClock, faDatabase, faEnvelope, faExclamationTriangle, faExternalLink, faGlobe, faHdd, faPaperPlane, faStream, faTerminal, faThLarge, faUsers } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import TraceWaterfall, { Trace } from "@/Components/DevOps/TraceWaterfall.vue"
import LogsView, { LogEntry, Logs } from "@/Components/DevOps/LogsView.vue"
import ExceptionDetail, { ExceptionDetailData, ExceptionOccurrence } from "@/Components/DevOps/ExceptionDetail.vue"
import TelemetrySeriesCards from "@/Components/DevOps/TelemetrySeriesCards.vue"
import TelemetrySection from "@/Components/DevOps/TelemetrySection.vue"
import TelemetryGroup from "@/Components/DevOps/TelemetryGroup.vue"
import { compact, GroupData, Point, Row, Run, SectionData, sectionDefinitions, SectionKey, sum, TraceKind } from "@/Components/DevOps/telemetry"

library.add(faBell, faBriefcase, faCheckCircle, faClock, faDatabase, faEnvelope, faExclamationTriangle, faExternalLink, faGlobe, faHdd, faPaperPlane, faStream, faTerminal, faThLarge, faUsers)

export type Telemetry = {
    range: string
    dataSince: string | null
    requests: Point[]
    jobs: Point[]
    exceptions: Point[]
    cache: { hits: number, misses: number, writes: number, fails: number } | null
    [table: string]: unknown
}

const props = defineProps<{
    telemetry?: Telemetry | null
    section?: SectionData | null
    group?: GroupData | null
    trace?: Trace | null
    exception?: ExceptionDetailData | null
    logs?: Logs | null
}>()

const definitions = computed(() => sectionDefinitions())
const query = new URLSearchParams(window.location.search)
const isSection = (key: string | null): key is SectionKey => definitions.value.some(definition => definition.key === key)
const requestedSection = query.get("section")
const current = ref<SectionKey>(isSection(requestedSection) ? requestedSection : "dashboard")
const range = ref(["1h", "24h", "7d"].includes(query.get("range") ?? "") ? String(query.get("range")) : "24h")
const groupHash = ref<string | null>(query.get("group") || null)
const order = ref<"latest" | "slowest">(query.get("order") === "slowest" ? "slowest" : "latest")

const definition = computed(() => definitions.value.find(item => item.key === current.value)!)
const hasOwnData = computed(() => !["dashboard", "logs"].includes(current.value))
const sectionData = computed(() => props.section && props.section.section === current.value && props.section.range === range.value ? props.section : null)
const groupData = computed(() => props.group && groupHash.value && props.group.section === current.value && props.group.hash === groupHash.value && props.group.range === range.value && props.group.order === order.value ? props.group : null)
const overview = computed(() => props.telemetry && props.telemetry.range === range.value ? props.telemetry : null)

const loading = ref(false)
const isExceptionOpen = ref(Boolean(props.exception))
const isTraceOpen = ref(Boolean(props.trace))
const sync = (extra: string[] = []) => {
    const only = [
        ...extra,
        ...(overview.value ? [] : ["telemetry"]),
        ...(hasOwnData.value && !groupHash.value && !sectionData.value ? ["telemetrySection"] : []),
        ...(groupHash.value && !groupData.value ? ["telemetryGroup"] : []),
        ...(current.value === "logs" && (!props.logs || props.logs.range !== range.value) ? ["telemetryLogs"] : []),
    ]
    const state = {
        range: range.value, section: current.value === "dashboard" ? null : current.value, group: groupHash.value, order: groupHash.value ? order.value : null,
        ...(isTraceOpen.value || extra.includes("telemetryTrace") ? {} : { trace: null, id: null, execution: null, at: null }),
        ...(isExceptionOpen.value || extra.includes("telemetryException") ? {} : { exception: null, occurrence: null, occurrence_at: null }),
    }
    if (!only.length) {
        const url = new URL(window.location.href)
        Object.entries(state).forEach(([key, value]) => value === null ? url.searchParams.delete(key) : url.searchParams.set(key, value))
        window.history.replaceState(window.history.state, "", url)
        return
    }
    loading.value = true
    router.reload({ only, data: state, onFinish: () => {
        loading.value = false
        isTraceOpen.value = isTraceOpen.value || (extra.includes("telemetryTrace") && Boolean(props.trace))
        isExceptionOpen.value = isExceptionOpen.value || (extra.includes("telemetryException") && Boolean(props.exception))
    } })
}
onMounted(() => sync([...(query.get("trace") ? ["telemetryTrace"] : []), ...(query.get("exception") ? ["telemetryException"] : [])]))

const selectSection = (key: SectionKey) => {
    current.value = key
    groupHash.value = null
    isTraceOpen.value = false
    isExceptionOpen.value = false
    sync()
}
const setRange = (value: string) => {
    range.value = value
    sync()
}
const openGroup = (row: Row) => {
    groupHash.value = row.group_hash
    order.value = "latest"
    sync()
}
const closeGroup = () => {
    groupHash.value = null
    sync()
}
const setOrder = (value: "latest" | "slowest") => {
    order.value = value
    sync()
}

const closeDetail = () => {
    isTraceOpen.value = false
    isExceptionOpen.value = false
    sync()
}

const detail = ref<HTMLElement | null>(null)
const showDetail = () => nextTick(() => detail.value?.scrollIntoView({ behavior: "smooth", block: "start" }))

const openException = (fingerprint: string, occurrence?: ExceptionOccurrence) => {
    loading.value = true
    router.reload({ only: ["telemetryException"], data: { exception: fingerprint, occurrence: occurrence?.id ?? null, occurrence_at: occurrence?.created_at ?? null }, onFinish: () => {
        loading.value = false
        isTraceOpen.value = false
        isExceptionOpen.value = true
        showDetail()
    } })
}

const loadTrace = (data: Record<string, string | number | null>) => {
    loading.value = true
    router.reload({ only: ["telemetryTrace"], data, onFinish: () => {
        loading.value = false
        isTraceOpen.value = true
        showDetail()
    } })
}
const openTrace = (kind: TraceKind, row: { id: number, created_at: string }) => loadTrace({ trace: kind, id: row.id, execution: null, at: row.created_at })
const openExecution = (entry: { source?: string | null, execution_source?: string | null, execution_id?: string | null, created_at: string }) => loadTrace({ trace: entry.source ?? entry.execution_source ?? null, execution: entry.execution_id ?? null, id: null, at: entry.created_at })
const openRun = (run: Run) => definition.value.trace && run.id !== undefined ? openTrace(definition.value.trace, { id: run.id, created_at: run.created_at }) : openExecution(run)

const loadLogs = (filters: { level: string | null, search: string | null }) => {
    loading.value = true
    router.reload({ only: ["telemetryLogs"], data: { range: range.value, ...filters }, onFinish: () => loading.value = false })
}

const rangeOptions = [{ label: "1H", value: "1h" }, { label: "24H", value: "24h" }, { label: "7D", value: "7d" }]
const rail = computed(() => [
    { title: "", items: definitions.value.filter(item => item.rail === "main") },
    { title: ctrans("Activity"), items: definitions.value.filter(item => item.rail === "activity") },
    { title: ctrans("Monitoring"), items: definitions.value.filter(item => item.rail === "monitoring") },
])
const countsOf = (key: SectionKey) => definitions.value.find(item => item.key === key)!.chart

const exceptionTotal = computed(() => overview.value ? sum(overview.value.exceptions, "handled") + sum(overview.value.exceptions, "unhandled") : 0)
const periodName = computed(() => ({ "1h": ctrans("the last hour"), "24h": ctrans("the last 24 hours"), "7d": ctrans("the last 7 days") })[range.value])
const cacheHitRate = computed(() => {
    const cache = overview.value?.cache
    const reads = Number(cache?.hits ?? 0) + Number(cache?.misses ?? 0)
    return reads ? Math.round(Number(cache?.hits) / reads * 100) : null
})
</script>

<template>
    <div class="lg:flex lg:items-start lg:gap-6">
        <nav class="mb-4 flex gap-1 overflow-x-auto lg:sticky lg:top-4 lg:mb-0 lg:w-48 lg:shrink-0 lg:flex-col lg:overflow-visible" :aria-label="ctrans('Telemetry sections')">
            <template v-for="railGroup in rail" :key="railGroup.title">
                <div v-if="railGroup.title" class="hidden px-2 pb-1 pt-4 text-xs font-medium text-gray-500 lg:block">{{ railGroup.title }}</div>
                <button v-for="item in railGroup.items" :key="item.key" :data-track="`tab:telemetry-${item.key}`" :aria-current="current === item.key ? 'page' : undefined"
                    class="flex items-center gap-2 whitespace-nowrap rounded-md px-2 py-1.5 text-left text-sm"
                    :class="current === item.key ? 'bg-[var(--app-accent-soft)] font-medium text-[var(--app-accent-deep)]' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900'"
                    @click="selectSection(item.key)">
                    <FontAwesomeIcon :icon="item.icon" fixed-width aria-hidden="true" />
                    {{ item.title }}
                </button>
            </template>
        </nav>

        <div class="min-w-0 flex-1 space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ definition.title }}</h2>
                <LoadingIcon v-if="loading" />
                <span v-if="telemetry?.dataSince" class="ml-auto text-xs text-gray-500">{{ ctrans("Data since") }} {{ telemetry.dataSince }} UTC</span>
                <SegmentedToggle :model-value="range" :options="rangeOptions" :aria-label="ctrans('Period')" :class="telemetry?.dataSince ? '' : 'ml-auto'" @update:model-value="value => setRange(String(value))" />
            </div>

            <div ref="detail" class="scroll-mt-20 space-y-4">
                <ExceptionDetail v-if="exception && isExceptionOpen" :exception="exception" @close="closeDetail"
                    @open-occurrence="occurrence => openException(exception!.fingerprint, occurrence)" @open-trace="openTrace" />
                <TraceWaterfall v-if="trace && isTraceOpen" :trace="trace" @close="closeDetail" />
            </div>

            <template v-if="current === 'dashboard'">
                <div v-if="!overview" class="grid grid-cols-1 gap-4 xl:grid-cols-2" aria-busy="true">
                    <div v-for="index in 4" :key="index" class="skeleton h-64 rounded-lg" />
                </div>
                <template v-else>
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Activity") }}</h3>
                        <Button type="tertiary" size="xs" :label="ctrans('Requests')" data-track="action:telemetry-open-requests" @click="selectSection('requests')">
                            <template #icon><FontAwesomeIcon :icon="faExternalLink" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>
                    <TelemetrySeriesCards :points="overview.requests" :counts="countsOf('requests')" :range="range" :count-title="ctrans('Requests')" :duration-title="ctrans('Duration')" />

                    <div class="flex items-center justify-between pt-2">
                        <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Application") }}</h3>
                        <Button type="tertiary" size="xs" :label="ctrans('Jobs')" data-track="action:telemetry-open-jobs" @click="selectSection('jobs')">
                            <template #icon><FontAwesomeIcon :icon="faExternalLink" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                        <div class="space-y-4">
                            <button class="block w-full rounded-lg border bg-white p-4 text-left hover:bg-gray-50" data-track="action:telemetry-open-exceptions" @click="selectSection('exceptions')">
                                <div class="text-xs font-medium uppercase tracking-wide" :class="exceptionTotal ? 'text-rose-600' : 'text-emerald-600'">{{ ctrans("Exceptions") }}</div>
                                <div class="mt-1 flex items-center gap-2 text-sm font-semibold text-gray-900">
                                    <FontAwesomeIcon v-if="!exceptionTotal" :icon="faCheckCircle" class="text-emerald-500" fixed-width aria-hidden="true" />
                                    {{ exceptionTotal ? ctrans(":count exceptions reported in :period", { count: compact(exceptionTotal), period: periodName }) : ctrans("No exceptions reported in :period", { period: periodName }) }}
                                </div>
                            </button>
                            <TelemetrySeriesCards v-if="exceptionTotal" :points="overview.exceptions" :counts="countsOf('exceptions')" :range="range" :count-title="ctrans('Exceptions')" :total="exceptionTotal" />
                            <button class="block w-full rounded-lg border bg-white p-4 text-left hover:bg-gray-50" data-track="action:telemetry-open-cache" @click="selectSection('cache')">
                                <div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ ctrans("Cache") }}</div>
                                <div class="font-mono text-xl text-gray-900">{{ cacheHitRate === null ? "—" : `${cacheHitRate}%` }} <span class="font-sans text-xs text-gray-500">{{ ctrans("hit rate") }}</span></div>
                                <dl class="mt-3 grid grid-cols-4 gap-2 text-sm">
                                    <div><dt class="text-xs text-gray-500">{{ ctrans("Hits") }}</dt><dd class="font-mono tabular-nums text-gray-700">{{ compact(overview.cache?.hits) }}</dd></div>
                                    <div><dt class="text-xs text-gray-500">{{ ctrans("Misses") }}</dt><dd class="font-mono tabular-nums text-gray-700">{{ compact(overview.cache?.misses) }}</dd></div>
                                    <div><dt class="text-xs text-gray-500">{{ ctrans("Writes") }}</dt><dd class="font-mono tabular-nums text-gray-700">{{ compact(overview.cache?.writes) }}</dd></div>
                                    <div><dt class="text-xs text-gray-500">{{ ctrans("Failures") }}</dt><dd class="font-mono tabular-nums" :class="Number(overview.cache?.fails) ? 'text-rose-600' : 'text-gray-700'">{{ compact(overview.cache?.fails) }}</dd></div>
                                </dl>
                            </button>
                        </div>
                        <TelemetrySeriesCards class="!grid-cols-1" :points="overview.jobs" :counts="countsOf('jobs')" :range="range" :count-title="ctrans('Jobs')" :duration-title="ctrans('Job duration')" />
                    </div>
                </template>
            </template>

            <template v-else-if="current === 'logs'">
                <div v-if="logs" class="rounded-lg border bg-white"><LogsView :logs="logs" @filter="loadLogs" @open-execution="(entry: LogEntry) => openExecution(entry)" /></div>
                <div v-else class="skeleton h-64 rounded-lg" aria-busy="true" />
            </template>

            <template v-else-if="groupHash">
                <TelemetryGroup v-if="groupData" :definition="definition" :group="groupData" @back="closeGroup" @order="setOrder" @open-run="openRun" />
                <div v-else class="space-y-4" aria-busy="true">
                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2"><div class="skeleton h-64 rounded-lg" /><div class="skeleton h-64 rounded-lg" /></div>
                    <div class="skeleton h-72 rounded-lg" />
                </div>
            </template>

            <template v-else>
                <TelemetrySection v-if="sectionData" :definition="definition" :data="sectionData" @open-group="openGroup" @open-run="openRun" @open-exception="openException" />
                <div v-else class="space-y-4" aria-busy="true">
                    <div v-if="definition.chart.length" class="grid grid-cols-1 gap-4 xl:grid-cols-2"><div class="skeleton h-64 rounded-lg" /><div class="skeleton h-64 rounded-lg" /></div>
                    <div class="skeleton h-72 rounded-lg" />
                </div>
            </template>
        </div>
    </div>
</template>
