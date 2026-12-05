<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { router } from "@inertiajs/vue3"
import { computed, onMounted, ref } from "vue"
import { Bar, Line } from "vue-chartjs"
import { BarElement, CategoryScale, Chart as ChartJS, LinearScale, LineElement, PointElement, Tooltip } from "chart.js"
import Select from "primevue/select"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowDown, faArrowUp, faClock, faLayerGroup, faMousePointer, faTimes, faUsers } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"

library.add(faArrowDown, faArrowUp, faClock, faLayerGroup, faMousePointer, faTimes, faUsers)
ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, BarElement, Tooltip)

type Totals = { users: number, seconds: number, views: number, clicks: number, busiest_module: string | null }
type UsagePage = { route: string, module: string, users: number, views: number, seconds: number, clicks: number, p95: number | null, avg: number | null }
type Person = { user_id: number, name: string, username: string | null, top_module: string | null, seconds: number, views: number, clicks: number, pages: number, days: number }
type ComparedPerson = { user_id: number, name: string, seconds: number, views: number, clicks: number, days: number, modules: { module: string, seconds: number }[], pages: { route: string, seconds: number, views: number, clicks: number }[] }

export type Usage = {
    days: number
    from: string
    to: string
    dataSince: string | null
    totals: Totals
    previous: Totals
    modules: { module: string, users: number, seconds: number, views: number, clicks: number, previous_seconds: number | null }[]
    daily: { date: string, users: number, seconds: number }[]
    pages: UsagePage[]
    people: Person[]
    page: { route: string, elements: { element: string, clicks: number, users: number }[], users: { user_id: number, name: string, seconds: number, views: number, clicks: number }[] } | null
    compare: ComparedPerson[] | null
    calendar: { from: string, to: string, since: string | null, days: { date: string, users: number, seconds: number, clicks: number }[] }
    hours: { timezone: string, since: string | null, cells: { day: number, hour: number, seconds: number, users: number, clicks: number }[] }
}

const props = defineProps<{ usage?: Usage | null }>()

const query = new URLSearchParams(window.location.search)
const range = ref<number>(Number(query.get("usage_range")) || 30)
const openedPage = ref<string | null>(query.get("usage_page"))
const compareUsers = ref<(number | null)[]>((query.get("usage_users") ?? "").split(",").map(Number).filter(Boolean).concat([null, null]).slice(0, 2))

const loading = ref(false)
const load = () => {
    loading.value = true
    const users = compareUsers.value.filter((userId): userId is number => !!userId)
    router.reload({
        only: ["usage"],
        data: { usage_range: range.value, usage_page: openedPage.value, usage_users: users.length === 2 ? users.join(",") : null },
        onFinish: () => loading.value = false,
    })
}
onMounted(() => !props.usage && load())

const setRange = (days: number) => {
    range.value = days
    load()
}
const togglePage = (route: string) => {
    openedPage.value = openedPage.value === route ? null : route
    if (openedPage.value) {
        load()
    }
}
const setCompare = (index: number, userId: number | null) => {
    compareUsers.value[index] = userId
    if (compareUsers.value.every(Boolean) || !compareUsers.value.some(Boolean)) {
        load()
    }
}

const rangeOptions = computed(() => [
    { label: ctrans("7 days"), value: 7 },
    { label: ctrans("30 days"), value: 30 },
    { label: ctrans("90 days"), value: 90 },
])

const hours = (seconds: number) => (seconds / 3600).toFixed(1)
const number = (value: number) => Intl.NumberFormat().format(value)
const pageName = (route: string) => {
    const segments = route.replace(/^grp\.(org\.)?/, "").split(".")
    return segments.filter((segment, index) => index === segments.length - 1 ? segment !== "index" : segment !== "show").join(" › ")
}
const elementName = (element: string) => {
    const [kind, ...rest] = element.split(":")
    const target = rest.join(":")
    return { kind, target: kind === "nav" ? pageName(target) : target }
}
const change = (current: number, previous: number | null | undefined) => {
    if (!previous) {
        return null
    }
    return Math.round((current - previous) / previous * 100)
}

const hasData = computed(() => !!props.usage && props.usage.totals.users > 0)

const stats = computed(() => {
    const usage = props.usage
    if (!usage) {
        return []
    }
    const busiest = usage.modules[0]
    return [
        { icon: "fal fa-users", label: ctrans("Active users"), value: number(usage.totals.users), change: change(usage.totals.users, usage.previous.users) },
        { icon: "fal fa-clock", label: ctrans("Active hours"), value: hours(usage.totals.seconds), change: change(usage.totals.seconds, usage.previous.seconds) },
        { icon: "fal fa-mouse-pointer", label: ctrans("Clicks"), value: number(usage.totals.clicks), change: change(usage.totals.clicks, usage.previous.clicks) },
        { icon: "fal fa-layer-group", label: ctrans("Busiest module"), value: busiest?.module ?? "", note: busiest ? `${hours(busiest.seconds)} h` : "", change: busiest ? change(busiest.seconds, busiest.previous_seconds) : null },
    ]
})

const moduleChart = computed(() => ({
    labels: props.usage?.modules.map((module) => module.module) ?? [],
    datasets: [{ label: ctrans("Hours"), data: props.usage?.modules.map((module) => Number(hours(module.seconds))) ?? [], backgroundColor: "#0f766e", borderRadius: 2, barThickness: 14 }],
}))
const moduleChartHeight = computed(() => Math.max(160, (props.usage?.modules.length ?? 0) * 22 + 30))
const moduleOptions = { indexAxis: "y" as const, responsive: true, maintainAspectRatio: false, animation: false as const, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { callback: (value: string | number) => `${value} h` } }, y: { grid: { display: false } } } }

const dailyChart = computed(() => {
    const daily = props.usage?.daily ?? []
    const radius = daily.length > 40 ? 0 : 2.5
    return {
        labels: daily.map((day) => new Date(`${day.date}T00:00:00`).toLocaleDateString(undefined, { day: "numeric", month: "short" })),
        datasets: [
            { label: ctrans("Active hours"), data: daily.map((day) => Number(hours(day.seconds))), borderColor: "#0f766e", backgroundColor: "#0f766e", borderWidth: 1.5, pointRadius: radius, tension: 0, fill: false, yAxisID: "y" },
            { label: ctrans("Active users"), data: daily.map((day) => day.users), borderColor: "#d97706", backgroundColor: "#d97706", borderWidth: 1.5, pointRadius: radius, tension: 0, fill: false, yAxisID: "users" },
        ],
    }
})
const dailyOptions = {
    responsive: true, maintainAspectRatio: false, animation: false as const,
    interaction: { mode: "index" as const, intersect: false },
    plugins: { legend: { display: false } },
    scales: {
        x: { ticks: { maxTicksLimit: 10 }, grid: { display: false } },
        y: { beginAtZero: true, ticks: { callback: (value: string | number) => `${value} h` } },
        users: { position: "right" as const, beginAtZero: true, grid: { display: false }, ticks: { precision: 0 } },
    },
}

type HeatMetric = "seconds" | "users" | "clicks"
const heatMetric = ref<HeatMetric>("seconds")
const heatMetricOptions = computed(() => [
    { label: ctrans("Active hours"), value: "seconds" as HeatMetric },
    { label: ctrans("Active users"), value: "users" as HeatMetric },
    { label: ctrans("Clicks"), value: "clicks" as HeatMetric },
])
const heatZero = "#e5e7eb"
const heatRamp = ["#ccfbf1", "#5eead4", "#14b8a6", "#0f766e", "#134e4a"]
const heatColour = (value: number, max: number) => value > 0 && max > 0 ? heatRamp[Math.max(0, Math.min(4, Math.ceil(value / max * 5) - 1))] : heatZero
const emptyCell = { boxShadow: `inset 0 0 0 1px ${heatZero}` }

const calendarMap = computed(() => {
    const calendar = props.usage?.calendar
    if (!calendar) {
        return { cells: [], months: [], weeks: 0 }
    }
    const metric = heatMetric.value
    const byDate = new Map(calendar.days.map((day) => [day.date, day]))
    const max = Math.max(0, ...calendar.days.map((day) => day[metric]))
    const cells = []
    const months = []
    const day = new Date(`${calendar.from}T00:00:00Z`)
    for (let index = 0; day.toISOString().slice(0, 10) <= calendar.to || index % 7 !== 0; index++, day.setUTCDate(day.getUTCDate() + 1)) {
        const date = day.toISOString().slice(0, 10)
        const label = day.toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short", year: "numeric", timeZone: "UTC" })
        const column = Math.floor(index / 7) + 2
        if (day.getUTCDate() === 1) {
            months.push({ column, label: day.toLocaleDateString(undefined, { month: "short", timeZone: "UTC" }) })
        }
        const row = byDate.get(date) ?? { users: 0, seconds: 0, clicks: 0 }
        const empty = !calendar.since || date < calendar.since || date > calendar.to
        cells.push({
            date,
            style: { gridRow: index % 7 + 2, gridColumn: column, ...(empty ? emptyCell : { backgroundColor: heatColour(row[metric], max) }) },
            title: empty
                ? ctrans(":date: no data", { date: label })
                : ctrans(":date: :hours h, :users users, :clicks clicks", { date: label, hours: hours(row.seconds), users: row.users, clicks: number(row.clicks) }),
        })
    }
    return { cells, months, weeks: Math.ceil(cells.length / 7) }
})

const weekdayNames = computed(() => [1, 2, 3, 4, 5, 6, 7].map((day) => new Date(Date.UTC(2024, 0, day)).toLocaleDateString(undefined, { weekday: "short", timeZone: "UTC" })))
const hourCells = computed(() => {
    const cells = props.usage?.hours.cells ?? []
    const metric = heatMetric.value
    const max = Math.max(0, ...cells.map((cell) => cell[metric]))
    const byKey = new Map(cells.map((cell) => [`${cell.day}-${cell.hour}`, cell]))
    return [1, 2, 3, 4, 5, 6, 7].flatMap((day) => Array.from({ length: 24 }, (_, hour) => {
        const cell = byKey.get(`${day}-${hour}`) ?? { seconds: 0, users: 0, clicks: 0 }
        const time = (value: number) => `${String(value).padStart(2, "0")}:00`
        return {
            key: `${day}-${hour}`,
            style: { gridRow: day + 1, gridColumn: hour + 2, backgroundColor: heatColour(cell[metric], max) },
            title: ctrans(":day :from–:to: :hours h, :users users, :clicks clicks on average", { day: weekdayNames.value[day - 1], from: time(hour), to: time(hour + 1), hours: hours(cell.seconds), users: cell.users, clicks: number(cell.clicks) }),
        }
    }))
})

type PageFilter = "all" | "care" | "fix" | "hardly"
const pageFilter = ref<PageFilter>("all")
const pageFilterOptions = computed(() => [
    { label: ctrans("Most time"), value: "all" as PageFilter },
    { label: ctrans("Handle with care"), value: "care" as PageFilter, help: ctrans("Pages many people spend a lot of time on: a change here touches the most work") },
    { label: ctrans("Fix first"), value: "fix" as PageFilter, help: ctrans("Heavily used pages with slow server time (P95): speeding these up saves the most time") },
    { label: ctrans("Hardly used"), value: "hardly" as PageFilter, help: ctrans("Pages opened by few people for little time in this period. Pages nobody opened are not listed") },
])
const showAllPages = ref(false)
const filteredPages = computed(() => {
    const pages = [...(props.usage?.pages ?? [])]
    const sorted = {
        all: () => pages,
        care: () => pages.sort((a, b) => b.users * b.seconds - a.users * a.seconds),
        fix: () => pages.filter((page) => page.p95 !== null).sort((a, b) => b.seconds * Number(b.p95) - a.seconds * Number(a.p95)),
        hardly: () => pages.sort((a, b) => a.users - b.users || a.seconds - b.seconds || a.views - b.views),
    }[pageFilter.value]()
    return showAllPages.value ? sorted : sorted.slice(0, 25)
})
const totalFilteredPages = computed(() => pageFilter.value === "fix" ? (props.usage?.pages ?? []).filter((page) => page.p95 !== null).length : props.usage?.pages.length ?? 0)
const milliseconds = (microseconds: number | null) => microseconds === null ? "" : `${Intl.NumberFormat(undefined, { maximumFractionDigits: 0 }).format(microseconds / 1000)} ms`
const slowClass = (microseconds: number | null) => microseconds === null ? "" : microseconds >= 1_000_000 ? "text-red-600" : microseconds >= 400_000 ? "text-amber-600" : ""

const userOptions = computed(() => (props.usage?.people ?? []).map((person) => ({ label: person.name, value: person.user_id })))
const comparedModules = computed(() => {
    const [first, second] = props.usage?.compare ?? []
    if (!first || !second) {
        return []
    }
    const modules = [...new Set([...first.modules, ...second.modules].map((module) => module.module))]
    const secondsOf = (person: ComparedPerson, module: string) => person.modules.find((row) => row.module === module)?.seconds ?? 0
    const max = Math.max(1, ...modules.flatMap((module) => [secondsOf(first, module), secondsOf(second, module)]))
    return modules.map((module) => {
        const a = secondsOf(first, module)
        const b = secondsOf(second, module)
        return { module, a, b, difference: b - a, aWidth: a / max * 100, bWidth: b / max * 100 }
    }).sort((x, y) => Math.max(y.a, y.b) - Math.max(x.a, x.b))
})
</script>

<template>
    <div class="space-y-4 text-sm">
        <div class="flex flex-wrap items-center gap-3">
            <SegmentedToggle :model-value="range" :options="rangeOptions" :aria-label="ctrans('Period')" @update:model-value="(value) => setRange(Number(value))" />
            <span v-if="loading" class="text-gray-500"><LoadingIcon /></span>
            <span v-if="usage && hasData" class="text-xs text-gray-500">{{ ctrans("Compared with the previous :days days", { days: usage.days }) }}</span>
            <span v-if="usage?.dataSince" class="ml-auto text-xs text-gray-500">{{ ctrans("Data since :date", { date: usage.dataSince }) }}</span>
        </div>

        <div v-if="!usage" class="space-y-4" aria-busy="true">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div v-for="index in 4" :key="index" class="skeleton h-20 rounded" />
            </div>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="skeleton h-64 rounded" />
                <div class="skeleton h-64 rounded" />
            </div>
            <div class="skeleton h-72 rounded" />
        </div>

        <div v-else-if="!hasData" class="rounded border bg-white p-8 text-center">
            <FontAwesomeIcon icon="fal fa-mouse-pointer" class="text-2xl text-gray-400" fixed-width aria-hidden="true" />
            <div class="mt-2 font-semibold text-gray-700">
                {{ usage.dataSince ? ctrans("Nobody used Aiku in this period") : ctrans("No usage recorded yet") }}
            </div>
            <p class="mx-auto mt-1 max-w-md text-gray-500">
                {{ usage.dataSince
                    ? ctrans("Usage has been recorded since :date. Pick a longer period.", { date: usage.dataSince })
                    : ctrans("Staff screens start counting page time and clicks from the deploy that ships usage tracking. Data starts from that date.") }}
            </p>
        </div>

        <template v-else>
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div v-for="stat in stats" :key="stat.label" class="rounded border bg-white p-4">
                    <div class="flex items-center gap-1.5 text-xs text-gray-500">
                        <FontAwesomeIcon :icon="stat.icon" fixed-width aria-hidden="true" />{{ stat.label }}
                    </div>
                    <div class="mt-1 flex items-baseline gap-2">
                        <span class="whitespace-nowrap text-xl font-semibold tabular-nums text-gray-900">{{ stat.value }}</span>
                        <span v-if="stat.note" class="text-xs tabular-nums text-gray-500">{{ stat.note }}</span>
                    </div>
                    <div class="mt-0.5 text-xs tabular-nums text-gray-500">
                        <template v-if="stat.change !== null">
                            <FontAwesomeIcon :icon="stat.change >= 0 ? 'fal fa-arrow-up' : 'fal fa-arrow-down'" fixed-width aria-hidden="true" />
                            {{ Math.abs(stat.change) }}% {{ ctrans("vs previous period") }}
                        </template>
                        <template v-else>{{ ctrans("No previous period to compare") }}</template>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="rounded border bg-white p-4">
                    <div class="text-xs font-semibold text-gray-600">{{ ctrans("Where time goes (hours by module)") }}</div>
                    <div class="mt-2" :style="{ height: `${moduleChartHeight}px` }"><Bar :data="moduleChart" :options="moduleOptions" /></div>
                </div>
                <div class="rounded border bg-white p-4">
                    <div class="flex items-center gap-3 text-xs">
                        <span class="font-semibold text-gray-600">{{ ctrans("Daily") }}</span>
                        <span class="flex items-center gap-1 text-gray-500"><span class="inline-block h-2 w-2 rounded-full bg-teal-700" />{{ ctrans("Active hours") }}</span>
                        <span class="flex items-center gap-1 text-gray-500"><span class="inline-block h-2 w-2 rounded-full bg-amber-600" />{{ ctrans("Active users") }}</span>
                    </div>
                    <div class="mt-2 h-64"><Line :data="dailyChart" :options="dailyOptions" /></div>
                </div>
            </div>

            <div class="rounded border bg-white">
                <div class="flex flex-wrap items-center gap-3 border-b p-3">
                    <span class="text-xs font-semibold text-gray-600">{{ ctrans("When Aiku is used") }}</span>
                    <SegmentedToggle v-model="heatMetric" :options="heatMetricOptions" :aria-label="ctrans('Heatmap metric')" />
                    <span class="ml-auto flex items-center gap-1 text-xs text-gray-500">
                        {{ ctrans("Less") }}
                        <span v-for="colour in [heatZero, ...heatRamp]" :key="colour" class="inline-block h-2.5 w-2.5 rounded-sm" :style="{ backgroundColor: colour }" />
                        {{ ctrans("More") }}
                        <span class="ml-3 inline-block h-2.5 w-2.5 rounded-sm" :style="emptyCell" />
                        {{ ctrans("No data") }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-x-12 gap-y-6 p-4">
                    <div class="min-w-0 max-w-full">
                        <div class="mb-2 text-xs text-gray-500">{{ ctrans("Last 12 months, by day (UTC dates)") }}</div>
                        <div class="overflow-x-auto pb-1">
                            <div class="inline-grid gap-[2px] text-[10px] leading-none text-gray-500" :style="{ gridTemplateColumns: `auto repeat(${calendarMap.weeks}, 11px)`, gridTemplateRows: 'auto repeat(7, 11px)' }">
                                <span v-for="month in calendarMap.months" :key="month.column" class="whitespace-nowrap pb-1" :style="{ gridRow: 1, gridColumn: `${month.column} / span 3` }">{{ month.label }}</span>
                                <span v-for="day in [1, 3, 5]" :key="day" class="whitespace-nowrap pr-1.5 leading-[11px]" :style="{ gridRow: day + 1, gridColumn: 1 }">{{ weekdayNames[day - 1] }}</span>
                                <span v-for="cell in calendarMap.cells" :key="cell.date" class="rounded-sm" :style="cell.style" :title="cell.title" />
                            </div>
                        </div>
                    </div>
                    <div class="min-w-0 max-w-full">
                        <div class="mb-2 text-xs text-gray-500">{{ ctrans("Average per weekday and hour, last :days days (:timezone time)", { days: usage.days, timezone: usage.hours.timezone }) }}</div>
                        <div v-if="!usage.hours.since" class="text-xs text-gray-500">{{ ctrans("Hours of the day are recorded from the deploy that adds them; this chart shows complete days, starting the day after") }}</div>
                        <div v-else class="overflow-x-auto pb-1">
                            <div class="inline-grid gap-[2px] text-[10px] leading-none text-gray-500" :style="{ gridTemplateColumns: 'auto repeat(24, 16px)', gridTemplateRows: 'auto repeat(7, 14px)' }">
                                <span v-for="hour in [0, 3, 6, 9, 12, 15, 18, 21]" :key="hour" class="whitespace-nowrap pb-1" :style="{ gridRow: 1, gridColumn: `${hour + 2} / span 3` }">{{ String(hour).padStart(2, "0") }}</span>
                                <span v-for="(name, index) in weekdayNames" :key="name" class="whitespace-nowrap pr-1.5 leading-[14px]" :style="{ gridRow: index + 2, gridColumn: 1 }">{{ name }}</span>
                                <span v-for="cell in hourCells" :key="cell.key" class="rounded-sm" :style="cell.style" :title="cell.title" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="rounded border bg-white">
                <div class="flex flex-wrap items-center gap-3 border-b p-3">
                    <span class="text-xs font-semibold text-gray-600">{{ ctrans("Pages") }}</span>
                    <SegmentedToggle v-model="pageFilter" :options="pageFilterOptions" :aria-label="ctrans('Pages')" />
                    <span class="ml-auto text-xs text-gray-500">{{ ctrans("Click a page to see its most clicked elements and its users") }}</span>
                </div>
                <div v-if="pageFilter === 'fix' && !totalFilteredPages" class="p-4 text-gray-500">{{ ctrans("Server times are not available: telemetry has no data for these pages") }}</div>
                <table v-else class="min-w-full text-xs">
                    <thead class="whitespace-nowrap text-left text-gray-600">
                        <tr>
                            <th class="px-3 py-2 font-medium">{{ ctrans("Page") }}</th>
                            <th class="px-3 py-2 font-medium">{{ ctrans("Module") }}</th>
                            <th class="px-3 py-2 text-right font-medium">{{ ctrans("Users") }}</th>
                            <th class="px-3 py-2 text-right font-medium">{{ ctrans("Views") }}</th>
                            <th class="px-3 py-2 text-right font-medium">{{ ctrans("Hours") }}</th>
                            <th class="px-3 py-2 text-right font-medium">{{ ctrans("Clicks") }}</th>
                            <th class="px-3 py-2 text-right font-medium" v-tooltip="ctrans('Server time for 95% of requests to this page')">{{ ctrans("Server P95") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="page in filteredPages" :key="page.route">
                            <tr class="cursor-pointer border-t hover:bg-gray-50" :class="openedPage === page.route ? 'bg-gray-50' : ''" @click="togglePage(page.route)">
                                <td class="whitespace-nowrap px-3 py-1.5 font-medium text-gray-700" :title="page.route">{{ pageName(page.route) }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-gray-500">{{ page.module }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number(page.users) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number(page.views) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ hours(page.seconds) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number(page.clicks) }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums" :class="slowClass(page.p95)">{{ milliseconds(page.p95) }}</td>
                            </tr>
                            <tr v-if="openedPage === page.route" class="border-t bg-gray-50">
                                <td colspan="7" class="px-3 pb-3 pt-1">
                                    <div v-if="usage.page?.route !== page.route" class="py-2"><LoadingIcon /></div>
                                    <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                        <table class="min-w-full bg-white">
                                            <thead class="whitespace-nowrap text-left text-gray-600">
                                                <tr>
                                                    <th class="px-3 py-1.5 font-medium">{{ ctrans("Element") }}</th>
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Clicks") }}</th>
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Users") }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="element in usage.page.elements" :key="element.element" class="border-t">
                                                    <td class="whitespace-nowrap px-3 py-1" :title="element.element">
                                                        <span class="text-gray-500">{{ elementName(element.element).kind }}</span>
                                                        <span class="ml-1.5 font-mono text-gray-700">{{ elementName(element.element).target }}</span>
                                                    </td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ number(element.clicks) }}</td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ number(element.users) }}</td>
                                                </tr>
                                                <tr v-if="!usage.page.elements.length" class="border-t"><td colspan="3" class="px-3 py-2 text-gray-500">{{ ctrans("No clicks recorded on this page") }}</td></tr>
                                            </tbody>
                                        </table>
                                        <table class="min-w-full bg-white">
                                            <thead class="whitespace-nowrap text-left text-gray-600">
                                                <tr>
                                                    <th class="px-3 py-1.5 font-medium">{{ ctrans("User") }}</th>
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Hours") }}</th>
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Views") }}</th>
                                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Clicks") }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="user in usage.page.users" :key="user.user_id" class="border-t">
                                                    <td class="whitespace-nowrap px-3 py-1 text-gray-700">{{ user.name }}</td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ hours(user.seconds) }}</td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ number(user.views) }}</td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ number(user.clicks) }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <div v-if="totalFilteredPages > 25" class="border-t px-3 py-2">
                    <button type="button" class="text-xs font-medium text-gray-700 hover:underline" @click="showAllPages = !showAllPages">
                        {{ showAllPages ? ctrans("Show the first 25") : ctrans("Show all :count pages", { count: totalFilteredPages }) }}
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <div class="rounded border bg-white">
                    <div class="border-b p-3 text-xs font-semibold text-gray-600">
                        {{ ctrans("People") }}
                        <span class="ml-2 font-normal text-gray-500">{{ ctrans("Hours are time with clicks, typing or scrolling in Aiku in the browser, not hours worked") }}</span>
                    </div>
                    <table class="min-w-full text-xs">
                        <thead class="whitespace-nowrap text-left text-gray-600">
                            <tr>
                                <th class="px-3 py-2 font-medium">{{ ctrans("User") }}</th>
                                <th class="px-3 py-2 text-right font-medium">{{ ctrans("Hours") }}</th>
                                <th class="px-3 py-2 text-right font-medium">{{ ctrans("Days") }}</th>
                                <th class="px-3 py-2 text-right font-medium">{{ ctrans("Pages") }}</th>
                                <th class="px-3 py-2 text-right font-medium">{{ ctrans("Clicks") }}</th>
                                <th class="px-3 py-2 font-medium">{{ ctrans("Top module") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="person in usage.people" :key="person.user_id" class="border-t" :class="compareUsers.includes(person.user_id) ? 'bg-gray-50' : ''">
                                <td class="whitespace-nowrap px-3 py-1.5 font-medium text-gray-700">{{ person.name }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ hours(person.seconds) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ person.days }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ person.pages }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number(person.clicks) }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-gray-500">{{ person.top_module }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="rounded border bg-white">
                    <div class="flex flex-wrap items-center gap-2 border-b p-3">
                        <span class="text-xs font-semibold text-gray-600">{{ ctrans("Compare") }}</span>
                        <Select v-for="index in [0, 1]" :key="index" :model-value="compareUsers[index]" :options="userOptions" optionLabel="label" optionValue="value"
                            filter showClear size="small" class="w-48" :placeholder="index === 0 ? ctrans('User A') : ctrans('User B')"
                            @update:model-value="(value: number | null) => setCompare(index, value ?? null)" />
                    </div>
                    <div v-if="!usage.compare" class="p-4 text-gray-500">{{ ctrans("Pick two people to see their hours per module and their top pages side by side") }}</div>
                    <div v-else class="space-y-4 p-3">
                        <table class="min-w-full text-xs">
                            <thead class="whitespace-nowrap text-left text-gray-600">
                                <tr>
                                    <th class="px-2 py-1.5 font-medium">{{ ctrans("Module") }}</th>
                                    <th class="px-2 py-1.5 text-right font-medium">{{ usage.compare[0].name }}</th>
                                    <th class="w-1/3 px-2 py-1.5" />
                                    <th class="px-2 py-1.5 text-right font-medium">{{ usage.compare[1].name }}</th>
                                    <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Difference") }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="border-t font-medium text-gray-700">
                                    <td class="px-2 py-1">{{ ctrans("All") }}</td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ hours(usage.compare[0].seconds) }} h</td>
                                    <td />
                                    <td class="px-2 py-1 text-right tabular-nums">{{ hours(usage.compare[1].seconds) }} h</td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ usage.compare[1].seconds >= usage.compare[0].seconds ? "+" : "−" }}{{ hours(Math.abs(usage.compare[1].seconds - usage.compare[0].seconds)) }} h</td>
                                </tr>
                                <tr v-for="row in comparedModules" :key="row.module" class="border-t">
                                    <td class="whitespace-nowrap px-2 py-1 text-gray-700">{{ row.module }}</td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ hours(row.a) }}</td>
                                    <td class="px-2 py-1">
                                        <div class="grid grid-cols-2 gap-px">
                                            <div class="flex justify-end"><div class="h-2 rounded-l bg-teal-700" :style="{ width: `${row.aWidth}%` }" /></div>
                                            <div><div class="h-2 rounded-r bg-amber-600" :style="{ width: `${row.bWidth}%` }" /></div>
                                        </div>
                                    </td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ hours(row.b) }}</td>
                                    <td class="px-2 py-1 text-right tabular-nums" :class="Math.abs(row.difference) >= 3600 ? 'font-medium text-gray-900' : 'text-gray-500'">{{ row.difference >= 0 ? "+" : "−" }}{{ hours(Math.abs(row.difference)) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <table v-for="(person, index) in usage.compare" :key="person.user_id" class="min-w-full text-xs">
                                <thead class="whitespace-nowrap text-left text-gray-600">
                                    <tr>
                                        <th class="px-2 py-1.5 font-medium">
                                            <span class="mr-1 inline-block h-2 w-2 rounded-full" :class="index === 0 ? 'bg-teal-700' : 'bg-amber-600'" />{{ ctrans(":name top pages", { name: person.name }) }}
                                        </th>
                                        <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Hours") }}</th>
                                        <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Clicks") }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="page in person.pages" :key="page.route" class="border-t">
                                        <td class="whitespace-nowrap px-2 py-1 text-gray-700" :title="page.route">{{ pageName(page.route) }}</td>
                                        <td class="px-2 py-1 text-right tabular-nums">{{ hours(page.seconds) }}</td>
                                        <td class="px-2 py-1 text-right tabular-nums">{{ number(page.clicks) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
