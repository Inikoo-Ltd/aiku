<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import { differenceInCalendarDays, format } from "date-fns"
import { formatInTimeZone } from "date-fns-tz"
import DatePicker from "primevue/datepicker"
import { Chart as ChartJS, CategoryScale, LinearScale, PointElement, LineElement, Tooltip } from "chart.js"
import { Line } from "vue-chartjs"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { hoursLabel, timeIn } from "@/Components/Warehouse/Team/format"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
    faStop, faPencil, faUserPlus, faDolly, faTruckLoading, faInboxIn, faPalletAlt, faTools, faExclamationTriangle,
    faInfoCircle, faUsers, faClock, faPercent, faArrowUp, faArrowDown,
} from "@fal"

library.add(faStop, faPencil, faUserPlus, faDolly, faTruckLoading, faInboxIn, faPalletAlt, faTools, faExclamationTriangle, faInfoCircle, faUsers, faClock, faPercent, faArrowUp, faArrowDown)
ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Tooltip)

export interface LabourSession {
    id: number
    employee_id: number
    employee_name: string
    activity: string
    activity_label: string
    fulfilment_customer_id: number | null
    customer_name: string | null
    started_at: string
    ended_at: string | null
    note: string | null
    is_clocked_in?: boolean
}

interface Kpi {
    value: number | null
    previous: number | null
}

export interface LabourDashboardData {
    period: string
    from: string
    to: string
    timezone: string
    now: string
    working_now: LabourSession[]
    left_running: LabourSession[]
    kpis: Record<"seconds" | "people" | "share", Kpi>
    people: { id: number; name: string; seconds: number; clocked_seconds: number; share: number | null; sessions: number }[]
    activities: { activity: string; label: string; seconds: number; people: number }[]
    customers: { id: number | null; name: string | null; slug: string | null; seconds: number; charged_seconds: number; people: number }[]
    daily: { days: string[]; hours: number[]; people: number[] }
    has_sessions: boolean
}

const props = defineProps<{
    data?: LabourDashboardData
    canRecord: boolean
    stoppingId: number | null
    stopErrors?: Record<number, string>
}>()

const emit = defineEmits<{
    (e: "assign"): void
    (e: "edit", session: LabourSession): void
    (e: "stop", session: LabourSession): void
}>()

const activityIcons: Record<string, any> = {
    picking_packing: faDolly,
    goods_in: faInboxIn,
    put_away: faPalletAlt,
    loading_unloading: faTruckLoading,
    other: faTools,
}

const periodOptions = [
    { value: "today", label: ctrans("Today") },
    { value: "yesterday", label: ctrans("Yesterday") },
    { value: "week", label: ctrans("7 days") },
    { value: "month", label: ctrans("30 days") },
]
const period = ref(props.data?.period ?? "today")
watch(() => props.data?.period, (value) => { if (value) period.value = value })
watch(period, (value) => {
    if (value !== props.data?.period) {
        range.value = null
        router.reload({ data: { period: value, from: null, to: null }, only: ["dashboard"] })
    }
})

const localDay = (day: string) => new Date(`${day}T00:00:00`)
const range = ref<(Date | null)[] | null>(props.data?.period === "custom" ? [localDay(props.data.from), localDay(props.data.to)] : null)
watch(range, (value) => {
    if (value?.[0] && value?.[1]) {
        router.reload({ data: { from: format(value[0], "yyyy-MM-dd"), to: format(value[1], "yyyy-MM-dd") }, only: ["dashboard"] })
    }
})
const rangePickerPt = { pcInputText: { root: { class: "!w-52 !py-1 !text-xs" } } }

const tz = computed(() => props.data?.timezone ?? "UTC")
const periodLabel = computed(() => {
    if (!props.data) return ""
    const from = formatInTimeZone(`${props.data.from}T12:00:00Z`, "UTC", "EEE d MMM")
    const to = formatInTimeZone(`${props.data.to}T12:00:00Z`, "UTC", "EEE d MMM")
    return props.data.from === props.data.to ? from : `${from} → ${to}`
})
const previousLabel = computed(() => {
    switch (props.data?.period) {
        case "today": return ctrans("vs yesterday")
        case "yesterday": return ctrans("vs day before")
        case "week": return ctrans("vs prev. 7 days")
        case "custom": {
            const days = differenceInCalendarDays(localDay(props.data.to), localDay(props.data.from)) + 1
            return days === 1 ? ctrans("vs day before") : ctrans("vs the :n days before", { n: days })
        }
        default: return ctrans("vs prev. 30 days")
    }
})

const clockOffset = ref(0)
const tick = ref(Date.now())
watch(() => props.data?.now, (serverNow) => {
    if (serverNow) {
        clockOffset.value = new Date(serverNow).getTime() - Date.now()
    }
}, { immediate: true })
let timer: ReturnType<typeof setInterval>
onMounted(() => (timer = setInterval(() => (tick.value = Date.now()), 1000)))
onUnmounted(() => clearInterval(timer))

const runningFor = (startedAt: string) => {
    const seconds = Math.max(0, Math.floor((tick.value + clockOffset.value - new Date(startedAt).getTime()) / 1000))
    const pad = (value: number) => String(value).padStart(2, "0")
    return `${Math.floor(seconds / 3600)}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`
}

const change = (kpi: Kpi) => {
    if (kpi.value === null || kpi.previous === null || kpi.previous === 0) return null
    const percent = Math.round(((kpi.value - kpi.previous) / kpi.previous) * 100)
    if (percent === 0) return null
    return { text: `${Math.abs(percent)}%`, icon: percent > 0 ? faArrowUp : faArrowDown }
}
const kpiTiles = computed(() => {
    const kpis = props.data?.kpis
    if (!kpis) return []
    const percent = (value: number | null) => (value === null ? "–" : `${value}%`)
    return [
        { key: "seconds", label: ctrans("Hours on fulfilment"), icon: faClock, value: hoursLabel(kpis.seconds.value, "0m"), previous: hoursLabel(kpis.seconds.previous, "0m"), change: change(kpis.seconds), hint: ctrans("Only time on the clock counts, so a lunch break is left out") },
        { key: "people", label: ctrans("People who worked on it"), icon: faUsers, value: String(kpis.people.value ?? 0), previous: String(kpis.people.previous ?? 0), change: change(kpis.people), hint: "" },
        { key: "share", label: ctrans("Share of their clocked time"), icon: faPercent, value: percent(kpis.share.value), previous: percent(kpis.share.previous), change: null, hint: ctrans("Of all the hours these people clocked, the part that went to fulfilment") },
    ]
})

const maxOf = (rows: { seconds: number }[]) => Math.max(1, ...rows.map((row) => row.seconds))
const barWidth = (seconds: number, max: number) => `${Math.max(2, Math.round((seconds / max) * 100))}%`

const dayLabels = computed(() => (props.data?.daily.days ?? []).map((day) => formatInTimeZone(`${day}T12:00:00Z`, "UTC", "d MMM")))
const trendHasData = computed(() => (props.data?.daily.hours ?? []).some((hours) => hours > 0))
// Chart.js draws on a canvas, so it takes the organisation's colour as a value, not as var(--app-accent).
const accent = () => getComputedStyle(document.documentElement).getPropertyValue("--app-accent").trim() || "#6b7280"
const trendChart = computed(() => ({
    labels: dayLabels.value,
    datasets: [
        { label: ctrans("Hours on fulfilment"), data: props.data?.daily.hours ?? [], borderColor: accent(), backgroundColor: accent(), tension: 0, borderWidth: 1.5, pointRadius: 2, pointHoverRadius: 4, fill: false },
    ],
}))
const trendOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index" as const, intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            callbacks: {
                label: (context: { parsed: { y: number } }) => ctrans(":hours hours", { hours: context.parsed.y }),
                afterLabel: (context: { dataIndex: number }) => ctrans(":n people", { n: props.data?.daily.people[context.dataIndex] ?? 0 }),
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { font: { size: 10 }, maxRotation: 0, autoSkipPadding: 16 } },
        y: { beginAtZero: true, grid: { color: "rgba(0,0,0,0.05)" }, ticks: { font: { size: 10 } } },
    },
}))
</script>

<template>
    <div v-if="!data" class="space-y-4 px-4 py-4" aria-busy="true">
        <div class="skeleton h-8 w-72 rounded" />
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4"><div v-for="i in 4" :key="i" class="skeleton h-28 rounded-lg" /></div>
        <div class="grid gap-3 sm:grid-cols-3"><div v-for="i in 3" :key="i" class="skeleton h-24 rounded-lg" /></div>
        <div class="skeleton h-64 rounded-lg" />
    </div>

    <div v-else class="space-y-6 px-4 py-4">
        <div v-if="data.left_running.length" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
            <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
            <span class="font-medium">{{ ctrans("Left running with no clock-out. Set when the work really ended:") }}</span>
            <component
                :is="canRecord ? 'button' : 'span'"
                v-for="session in data.left_running"
                :key="session.id"
                :type="canRecord ? 'button' : undefined"
                class="rounded-full border border-amber-300 bg-white px-2 py-0.5 text-xs"
                :class="canRecord ? 'hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)]' : ''"
                @click="canRecord && emit('edit', session)"
            >
                {{ session.employee_name }} · {{ timeIn(session.started_at, tz, "EEE d MMM HH:mm") }}
            </component>
        </div>

        <section>
            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-semibold">
                    {{ ctrans("On fulfilment work now") }}
                    <span class="ml-1 text-sm font-normal text-gray-500">{{ timeIn(data.now, tz, "EEE d MMM, HH:mm") }}</span>
                </h2>
                <span v-if="data.working_now.length" class="text-xs text-gray-500">{{ data.working_now.length === 1 ? ctrans("1 person") : ctrans(":n people", { n: data.working_now.length }) }}</span>
            </div>

            <div v-if="!data.working_now.length" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed border-gray-300 bg-white px-4 py-5">
                <div class="text-sm text-gray-600">
                    <div class="font-medium text-gray-800">{{ ctrans("Nobody is on fulfilment work right now") }}</div>
                    <div v-if="canRecord">{{ ctrans("When you move somebody onto a fulfilment job, record it here so the hours are seen.") }}</div>
                </div>
                <Button v-if="canRecord" type="create" :icon="faUserPlus" :label="ctrans('Assign staff')" data-track="action:fulfilment-labour-assign-empty" @click="emit('assign')" />
            </div>

            <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                <div v-for="session in data.working_now" :key="session.id" class="flex flex-col rounded-lg border border-gray-200 bg-white px-4 py-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ session.employee_name }}</div>
                            <div class="mt-0.5 flex items-center gap-1.5 text-sm text-gray-600">
                                <FontAwesomeIcon :icon="activityIcons[session.activity] ?? faTools" fixed-width aria-hidden="true" class="text-[var(--app-accent)]" />
                                <span class="truncate">{{ session.activity_label }}</span>
                            </div>
                            <div v-if="session.customer_name" class="truncate text-xs text-gray-500">{{ ctrans("for :customer", { customer: session.customer_name }) }}</div>
                        </div>
                        <span v-if="!session.is_clocked_in" class="shrink-0 whitespace-nowrap rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ ctrans("Not clocked in") }}</span>
                    </div>
                    <div class="mt-3 flex items-end justify-between gap-2">
                        <div>
                            <div class="font-mono text-2xl font-semibold tabular-nums leading-none">{{ runningFor(session.started_at) }}</div>
                            <div class="mt-1 text-xs text-gray-500">{{ ctrans("since :time", { time: timeIn(session.started_at, tz, "HH:mm") }) }}</div>
                        </div>
                        <div v-if="canRecord" class="flex items-center gap-1">
                            <Button type="tertiary" size="xs" :label="ctrans('Edit')" :icon="faPencil" data-track="action:fulfilment-labour-edit" @click="emit('edit', session)" />
                            <Button type="tertiary" size="xs" :label="ctrans('Stop')" :loading="stoppingId === session.id" data-track="action:fulfilment-labour-stop" @click="emit('stop', session)">
                                <template #icon><FontAwesomeIcon :icon="faStop" class="text-red-500" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </div>
                    </div>
                    <p v-if="stopErrors?.[session.id]" class="mt-1 text-xs text-red-600">{{ stopErrors[session.id] }}</p>
                    <div v-if="session.note" class="mt-2 truncate border-t border-gray-100 pt-2 text-xs text-gray-500">{{ session.note }}</div>
                </div>
            </div>
        </section>

        <section>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ ctrans("What fulfilment took") }} <span class="ml-1 text-sm font-normal text-gray-500">{{ periodLabel }}</span></h2>
                <div class="flex flex-wrap items-center gap-2">
                    <SegmentedToggle v-model="period" :options="periodOptions" :ariaLabel="ctrans('Period')" />
                    <DatePicker
                        v-model="range"
                        selectionMode="range"
                        :maxDate="new Date()"
                        :manualInput="false"
                        hideOnRangeSelection
                        showIcon
                        iconDisplay="input"
                        dateFormat="d M yy"
                        class="[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
                        :pt="rangePickerPt"
                        :placeholder="ctrans('Pick dates')"
                        :aria-label="ctrans('Pick dates')"
                    />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div v-for="tile in kpiTiles" :key="tile.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                    <div class="flex items-center gap-2 text-xs text-gray-500">
                        <FontAwesomeIcon :icon="tile.icon" fixed-width aria-hidden="true" class="text-[var(--app-accent)]" />
                        <span class="truncate">{{ tile.label }}</span>
                    </div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">{{ tile.value }}</div>
                    <div class="mt-0.5 flex items-center gap-1 text-xs text-gray-500">
                        <span v-if="tile.change" class="inline-flex items-center gap-0.5 font-medium text-gray-600">
                            <FontAwesomeIcon :icon="tile.change.icon" aria-hidden="true" class="text-[10px]" />{{ tile.change.text }}
                        </span>
                        <span class="truncate">{{ tile.previous }} {{ previousLabel }}</span>
                    </div>
                    <div v-if="tile.hint" class="mt-1 text-xs text-gray-400">{{ tile.hint }}</div>
                </div>
            </div>
            <div v-if="!data.kpis.seconds.value" class="mt-3 flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2 text-sm text-gray-600">
                <FontAwesomeIcon :icon="faInfoCircle" fixed-width aria-hidden="true" />
                <span>{{ data.has_sessions ? ctrans("No fulfilment work was recorded in this period.") : ctrans("No fulfilment work has been recorded yet.") }}</span>
            </div>
        </section>

        <section v-if="data.kpis.seconds.value" class="grid gap-3 xl:grid-cols-3">
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <h3 class="text-sm font-semibold">{{ ctrans("By person") }}</h3>
                <p class="mb-3 text-xs text-gray-500">{{ ctrans("Hours on fulfilment, and the part of the hours they clocked") }}</p>
                <ul class="space-y-2.5">
                    <li v-for="person in data.people" :key="person.id">
                        <div class="flex items-baseline justify-between gap-2 text-sm">
                            <span class="truncate font-medium">{{ person.name }}</span>
                            <span class="shrink-0 whitespace-nowrap tabular-nums">{{ hoursLabel(person.seconds, "0m") }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div v-if="person.share !== null" class="h-full rounded-full bg-[var(--app-accent)]" :style="{ width: `${Math.max(2, person.share)}%` }" />
                        </div>
                        <div class="mt-0.5 text-xs" :class="person.share === null ? 'text-amber-700' : 'text-gray-500'">
                            <template v-if="person.share === null">{{ ctrans("No clocking in this period") }}</template>
                            <template v-else>{{ ctrans(":share% of :hours clocked", { share: person.share, hours: hoursLabel(person.clocked_seconds, "0m") }) }}</template>
                        </div>
                    </li>
                </ul>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <h3 class="text-sm font-semibold">{{ ctrans("By activity") }}</h3>
                <p class="mb-3 text-xs text-gray-500">{{ ctrans("What the hours went on") }}</p>
                <ul class="space-y-2.5">
                    <li v-for="activity in data.activities" :key="activity.activity">
                        <div class="flex items-baseline justify-between gap-2 text-sm">
                            <span class="flex min-w-0 items-center gap-1.5">
                                <FontAwesomeIcon :icon="activityIcons[activity.activity] ?? faTools" fixed-width aria-hidden="true" class="text-gray-400" />
                                <span class="truncate font-medium">{{ activity.label }}</span>
                            </span>
                            <span class="shrink-0 whitespace-nowrap tabular-nums">{{ hoursLabel(activity.seconds, "0m") }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div class="h-full rounded-full bg-[var(--app-accent)]" :style="{ width: barWidth(activity.seconds, maxOf(data.activities)) }" />
                        </div>
                        <div class="mt-0.5 text-xs text-gray-500">{{ activity.people === 1 ? ctrans("1 person") : ctrans(":n people", { n: activity.people }) }}</div>
                    </li>
                </ul>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <h3 class="text-sm font-semibold">{{ ctrans("By customer") }}</h3>
                <p class="mb-3 text-xs text-gray-500">{{ ctrans("Who the work was for") }}</p>
                <ul class="space-y-2.5">
                    <li v-for="customer in data.customers" :key="customer.id ?? 0">
                        <div class="flex items-baseline justify-between gap-2 text-sm">
                            <span class="truncate font-medium" :class="customer.id ? '' : 'text-gray-500'">{{ customer.name ?? ctrans("No customer in particular") }}</span>
                            <span class="shrink-0 whitespace-nowrap tabular-nums">{{ hoursLabel(customer.seconds, "0m") }}</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div class="h-full rounded-full" :class="customer.id ? 'bg-[var(--app-accent)]' : 'bg-gray-400'" :style="{ width: barWidth(customer.seconds, maxOf(data.customers)) }" />
                        </div>
                        <div class="mt-0.5 text-xs text-gray-500">
                            {{ customer.people === 1 ? ctrans("1 person") : ctrans(":n people", { n: customer.people }) }}
                            <template v-if="customer.id"> · {{ customer.charged_seconds ? ctrans(":hours in jobs charged", { hours: hoursLabel(customer.charged_seconds, "0m") }) : ctrans("nothing charged") }}</template>
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <section v-if="trendHasData" class="rounded-lg border border-gray-200 bg-white p-4">
            <h3 class="text-sm font-semibold">{{ ctrans("Last 30 days") }}</h3>
            <p class="mb-2 text-xs text-gray-500">{{ ctrans("Hours on fulfilment work per day") }}</p>
            <div class="h-56"><Line :data="trendChart" :options="trendOptions" /></div>
        </section>
    </div>
</template>
