<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { router } from "@inertiajs/vue3"
import { computed, onMounted, ref } from "vue"
import { Bar } from "vue-chartjs"
import { BarElement, CategoryScale, Chart as ChartJS, LinearScale, Tooltip } from "chart.js"
import Select from "@/Components/Pure/Select.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowDown, faArrowUp, faBalanceScale, faCalendarAlt, faClock, faExternalLink, faFileAlt, faHandPointer, faLayerGroup, faMousePointer, faThLarge, faUsers } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SectionRail from "@/Components/DevOps/SectionRail.vue"
import UsageTable from "@/Components/DevOps/UsageTable.vue"
import UsageStats from "@/Components/DevOps/UsageStats.vue"
import UsageDailyChart from "@/Components/DevOps/UsageDailyChart.vue"
import UsageHourHeatmap from "@/Components/DevOps/UsageHourHeatmap.vue"
import UsageElementName from "@/Components/DevOps/UsageElementName.vue"
import UsageDetail from "@/Components/DevOps/UsageDetail.vue"
import { change, ComparedPerson, DetailKind, elementName, emptyCell, heatColour, HeatMetric, heatRamp, heatZero, hours, number, pageName, Usage, usageColumns, UsageDetailData, UsageZone } from "@/Components/DevOps/usage"
import { dateLocale } from "@/Composables/dateLocale"

export type { Usage, UsageDetailData }

library.add(faArrowDown, faArrowUp, faBalanceScale, faCalendarAlt, faClock, faExternalLink, faFileAlt, faHandPointer, faLayerGroup, faMousePointer, faThLarge, faUsers)
ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip)

const props = defineProps<{ usage?: Usage | null, detail?: UsageDetailData | null }>()

type SectionKey = "overview" | "modules" | "pages" | "clicks" | "people" | "departments" | "compare" | "times"
const rail = computed(() => [
    { title: "", items: [{ key: "overview", title: ctrans("Overview"), icon: "fal fa-th-large" }] },
    { title: ctrans("What is used"), items: [
        { key: "modules", title: ctrans("Modules"), icon: "fal fa-layer-group" },
        { key: "pages", title: ctrans("Pages"), icon: "fal fa-file-alt" },
        { key: "clicks", title: ctrans("Clicks"), icon: "fal fa-hand-pointer" },
    ] },
    { title: ctrans("Who and when"), items: [
        { key: "people", title: ctrans("People"), icon: "fal fa-users" },
        { key: "times", title: ctrans("Activity times"), icon: "fal fa-calendar-alt" },
    ] },
])
const peopleViews = computed(() => [
    { label: ctrans("People"), value: "people" },
    { label: ctrans("Departments"), value: "departments" },
    { label: ctrans("Compare"), value: "compare" },
])
const sectionKeys = computed(() => [...rail.value.flatMap(group => group.items.map(item => item.key)), "departments", "compare"])
const railCurrent = computed(() => current.value === "departments" || current.value === "compare" ? "people" : current.value)
const sectionTitle = computed(() => rail.value.flatMap(group => group.items).find(item => item.key === railCurrent.value)?.title ?? "")
const detailSections: Record<DetailKind, SectionKey> = { module: "modules", page: "pages", element: "clicks", person: "people" }

const query = new URLSearchParams(window.location.search)
const requestedKind = query.get("usage_kind") as DetailKind | null
const opened = ref<{ kind: DetailKind, key: string } | null>(requestedKind && detailSections[requestedKind] && query.get("usage_key") ? { kind: requestedKind, key: String(query.get("usage_key")) } : null)
const requestedSection = query.get("usage_section") ?? ""
const current = ref<SectionKey>(opened.value ? detailSections[opened.value.kind] : (sectionKeys.value.includes(requestedSection) ? requestedSection as SectionKey : "overview"))
const range = ref<number>([1, 7, 30, 90].includes(Number(query.get("usage_range"))) ? Number(query.get("usage_range")) : 30)
const zone = ref<UsageZone>(query.get("usage_tz") === "utc" ? "utc" : "local")
const compareUsers = ref<(number | null)[]>((query.get("usage_users") ?? "").split(",").map(Number).filter(Boolean).concat([null, null]).slice(0, 2))

const freshReport = computed(() => props.usage && props.usage.days === range.value ? props.usage : null)
const freshDetail = computed(() => props.detail && opened.value && props.detail.kind === opened.value.kind && props.detail.key === opened.value.key && props.detail.days === range.value ? props.detail : null)
const comparedIds = computed(() => compareUsers.value.filter((userId): userId is number => !!userId))
const isCompareLoaded = computed(() => comparedIds.value.length === 2
    ? props.usage?.compare?.map(person => person.user_id).join(",") === comparedIds.value.join(",")
    : true)

const loading = ref(false)
const report = computed(() => freshReport.value ?? (loading.value ? props.usage ?? null : null))
const openedDetail = computed(() => freshDetail.value ?? (loading.value && props.detail && opened.value && props.detail.kind === opened.value.kind && props.detail.key === opened.value.key ? props.detail : null))
const sync = () => {
    const only = [
        ...(freshReport.value && isCompareLoaded.value ? [] : ["usage"]),
        ...(opened.value && !freshDetail.value ? ["usageDetail"] : []),
    ]
    const state = {
        usage_range: range.value,
        usage_section: current.value === "overview" ? null : current.value,
        usage_kind: opened.value?.kind ?? null,
        usage_key: opened.value?.key ?? null,
        usage_users: comparedIds.value.length === 2 ? comparedIds.value.join(",") : null,
    }
    if (!only.length) {
        const url = new URL(window.location.href)
        Object.entries(state).forEach(([key, value]) => value === null ? url.searchParams.delete(key) : url.searchParams.set(key, String(value)))
        window.history.replaceState(window.history.state, "", url)
        return
    }
    loading.value = true
    router.reload({ only, data: state, onFinish: () => loading.value = false })
}
onMounted(sync)

const selectSection = (key: string) => {
    current.value = key as SectionKey
    opened.value = null
    sync()
}
const setRange = (days: number) => {
    range.value = days
    sync()
}
const setZone = (value: UsageZone) => {
    zone.value = value
    const url = new URL(window.location.href)
    value === "utc" ? url.searchParams.set("usage_tz", "utc") : url.searchParams.delete("usage_tz")
    window.history.replaceState(window.history.state, "", url)
}
const zoneOptions = computed(() => [
    { label: ctrans("Local time"), value: "local" },
    { label: "UTC", value: "utc" },
])
const open = (kind: DetailKind, key: string) => {
    opened.value = { kind, key }
    current.value = detailSections[kind]
    sync()
}
const closeDetail = () => {
    opened.value = null
    sync()
}
const setCompare = (index: number, userId: number | null) => {
    compareUsers.value[index] = userId
    if (compareUsers.value.every(Boolean) || !compareUsers.value.some(Boolean)) {
        sync()
    }
}

const rangeOptions = computed(() => [
    { label: ctrans("24 hours"), value: 1 },
    { label: ctrans("7 days"), value: 7 },
    { label: ctrans("30 days"), value: 30 },
    { label: ctrans("90 days"), value: 90 },
])
const columns = computed(() => usageColumns())
const hasData = computed(() => !!report.value && report.value.totals.users > 0)

const stats = computed(() => {
    const usage = report.value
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

const moduleMetric = ref<"seconds" | "users">("seconds")
const moduleMetricOptions = computed(() => [
    { label: ctrans("Hours"), value: "seconds" },
    { label: ctrans("People"), value: "users" },
])
const usedModules = computed(() => (report.value?.modules ?? []).filter(module => module.seconds > 0 || module.views > 0).sort((a, b) => b[moduleMetric.value] - a[moduleMetric.value]))
const sectionPalette = ["#2563eb", "#d97706", "#7c3aed", "#db2777", "#0891b2", "#65a30d"]
const moduleChart = computed(() => {
    const parents = [...new Set(usedModules.value.filter(module => module.module.includes(".")).map(module => module.module.split(".")[0]))]
    const colourOf = (module: string) => {
        const parent = parents.indexOf(module.split(".")[0])
        return parent < 0 ? "#0f766e" : sectionPalette[parent % sectionPalette.length]
    }
    return {
        labels: usedModules.value.map(module => module.module.replace(".", " · ")),
        datasets: [{ label: moduleMetric.value === "users" ? ctrans("People") : ctrans("Hours"), data: usedModules.value.map(module => moduleMetric.value === "users" ? module.users : Number(hours(module.seconds))), backgroundColor: usedModules.value.map(module => colourOf(module.module)), borderRadius: 2, barThickness: 14 }],
    }
})
const moduleChartHeight = computed(() => Math.max(160, usedModules.value.length * 22 + 30))
const moduleOptions = {
    indexAxis: "y" as const, responsive: true, maintainAspectRatio: false, animation: false as const, plugins: { legend: { display: false } },
    scales: { x: { beginAtZero: true, ticks: { callback: (value: string | number) => moduleMetric.value === "users" ? value : `${value} h` } }, y: { grid: { display: false } } },
}
const openModuleAt = (event: MouseEvent) => {
    const chart = event.target instanceof HTMLCanvasElement ? ChartJS.getChart(event.target) : undefined
    const module = chart ? usedModules.value[chart.scales.y.getValueForPixel(event.offsetY) ?? -1] : undefined
    if (module && report.value) {
        open("module", module.module)
    }
}

const moduleRows = computed(() => (report.value?.modules ?? []).map(module => ({ ...module, change: change(module.seconds, module.previous_seconds) })))
const moduleColumns = computed(() => [...columns.value.modules, { key: "change", label: ctrans("Change"), format: "percent" as const }])

type PageFilter = "all" | "care" | "fix" | "hardly"
const pageFilter = ref<PageFilter>("all")
const pageFilterOptions = computed(() => [
    { label: ctrans("Most time"), value: "all" as PageFilter },
    { label: ctrans("Handle with care"), value: "care" as PageFilter, help: ctrans("Pages many people spend a lot of time on: a change here touches the most work") },
    { label: ctrans("Fix first"), value: "fix" as PageFilter, help: ctrans("Heavily used pages with slow server time (P95): speeding these up saves the most time") },
    { label: ctrans("Hardly used"), value: "hardly" as PageFilter, help: ctrans("Pages opened by few people for little time in this period. Pages nobody opened are not listed") },
])
const pageRows = computed(() => {
    const pages = (report.value?.pages ?? []).map(page => ({ ...page, care: page.users * page.seconds, fix: page.p95 === null || page.p95 === undefined ? null : page.seconds * page.p95, hardly: -(page.users * 1_000_000 + page.seconds) }))
    return pageFilter.value === "fix" ? pages.filter(page => page.fix !== null) : pages
})
const pageSort = computed(() => ({ all: "seconds", care: "care", fix: "fix", hardly: "hardly" })[pageFilter.value])
const pageColumns = computed(() => [{ key: "module", label: ctrans("Module"), format: "text" as const }, ...columns.value.pages, { key: "p95", label: ctrans("Server P95"), format: "ms" as const }])

const clickKind = ref("all")
const kindOf = (element: string) => elementName(element).kind.replace(/^btn$/, "button")
const clickKinds = computed(() => {
    const names: Record<string, string> = { tab: ctrans("Tabs"), nav: ctrans("Menu"), top: ctrans("Top menu"), rail: ctrans("Rail"), button: ctrans("Buttons"), action: ctrans("Actions"), filter: ctrans("Filters") }
    const kinds = [...new Set((report.value?.elements ?? []).map(element => kindOf(element.element)))]
    return [{ label: ctrans("All"), value: "all" }, ...kinds.map(kind => ({ label: names[kind] ?? kind, value: kind }))]
})
const clickRows = computed(() => (report.value?.elements ?? []).filter(element => clickKind.value === "all" || kindOf(element.element) === clickKind.value))

type Heat = HeatMetric
const heatMetric = ref<Heat>("seconds")
const heatMetricOptions = computed(() => [
    { label: ctrans("Active hours"), value: "seconds" as Heat },
    { label: ctrans("Active users"), value: "users" as Heat },
    { label: ctrans("Clicks"), value: "clicks" as Heat },
])
const calendarMap = computed(() => {
    const calendar = report.value?.calendar
    if (!calendar) {
        return { cells: [], months: [], weeks: 0 }
    }
    const metric = heatMetric.value
    const byDate = new Map(calendar.days.map(day => [day.date, day]))
    const max = Math.max(0, ...calendar.days.map(day => day[metric]))
    const cells = []
    const months = []
    const day = new Date(`${calendar.from}T00:00:00Z`)
    for (let index = 0; day.toISOString().slice(0, 10) <= calendar.to || index % 7 !== 0; index++, day.setUTCDate(day.getUTCDate() + 1)) {
        const date = day.toISOString().slice(0, 10)
        const label = day.toLocaleDateString(dateLocale(), { weekday: "short", day: "numeric", month: "short", year: "numeric", timeZone: "UTC" })
        const column = Math.floor(index / 7) + 2
        if (day.getUTCDate() === 1) {
            months.push({ column, label: day.toLocaleDateString(dateLocale(), { month: "short", timeZone: "UTC" }) })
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
const weekdayNames = computed(() => [1, 2, 3, 4, 5, 6, 7].map(day => new Date(Date.UTC(2024, 0, day)).toLocaleDateString(dateLocale(), { weekday: "short", timeZone: "UTC" })))

const userOptions = computed(() => (report.value?.people ?? []).map(person => ({ label: person.name, value: person.user_id })))
const departmentRows = computed(() => {
    const groups = new Map<string, { department: string, people: number, seconds: number, views: number, clicks: number }>()
    for (const person of report.value?.people ?? []) {
        const department = person.department || ctrans("No department")
        const group = groups.get(department) ?? { department, people: 0, seconds: 0, views: 0, clicks: 0 }
        group.people++
        group.seconds += person.seconds
        group.views += person.views
        group.clicks += person.clicks
        groups.set(department, group)
    }
    return [...groups.values()].map(group => ({ ...group, per_person: Math.round(group.seconds / group.people) }))
})
const compared = computed(() => isCompareLoaded.value ? report.value?.compare ?? null : null)
const comparedModules = computed(() => {
    const [first, second] = compared.value ?? []
    if (!first || !second) {
        return []
    }
    const modules = [...new Set([...first.modules, ...second.modules].map(module => module.module))]
    const secondsOf = (person: ComparedPerson, module: string) => person.modules.find(row => row.module === module)?.seconds ?? 0
    const max = Math.max(1, ...modules.flatMap(module => [secondsOf(first, module), secondsOf(second, module)]))
    return modules.map((module) => {
        const a = secondsOf(first, module)
        const b = secondsOf(second, module)
        return { module, a, b, difference: b - a, aWidth: a / max * 100, bWidth: b / max * 100 }
    }).sort((x, y) => Math.max(y.a, y.b) - Math.max(x.a, x.b))
})
</script>

<template>
    <div class="lg:flex lg:items-start lg:gap-6">
        <SectionRail :groups="rail" :current="railCurrent" track="usage" :label="ctrans('Usage sections')" @select="selectSection" />

        <div class="min-w-0 flex-1 space-y-4 text-sm">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ sectionTitle }}</h2>
                <LoadingIcon v-if="loading" />
                <span v-if="report && hasData && current === 'overview'" class="text-xs text-gray-500">{{ report.days === 1 ? ctrans("Compared with the previous 24 hours") : ctrans("Compared with the previous :days days", { days: report.days }) }}</span>
                <span v-if="usage?.dataSince" class="ml-auto text-xs text-gray-500">{{ ctrans("Data since :date", { date: usage.dataSince }) }}</span>
                <SegmentedToggle :model-value="range" :options="rangeOptions" :aria-label="ctrans('Period')" :class="usage?.dataSince ? '' : 'ml-auto'" @update:model-value="value => setRange(Number(value))" />
            </div>

            <template v-if="opened">
                <UsageDetail v-if="openedDetail" :detail="openedDetail" :zone="zone" :back-label="sectionTitle" @back="closeDetail" @open="open" />
                <div v-else class="space-y-4" aria-busy="true">
                    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4"><div v-for="index in 4" :key="index" class="skeleton h-20 rounded-lg" /></div>
                    <div class="skeleton h-72 rounded-lg" />
                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2"><div class="skeleton h-64 rounded-lg" /><div class="skeleton h-64 rounded-lg" /></div>
                </div>
            </template>

            <div v-else-if="!report" class="space-y-4" aria-busy="true">
                <div class="grid grid-cols-2 gap-4 lg:grid-cols-4"><div v-for="index in 4" :key="index" class="skeleton h-20 rounded-lg" /></div>
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2"><div class="skeleton h-64 rounded-lg" /><div class="skeleton h-64 rounded-lg" /></div>
                <div class="skeleton h-72 rounded-lg" />
            </div>

            <div v-else-if="!hasData" class="rounded-lg border bg-white p-8 text-center">
                <FontAwesomeIcon icon="fal fa-mouse-pointer" class="text-2xl text-gray-400" fixed-width aria-hidden="true" />
                <div class="mt-2 font-semibold text-gray-700">{{ report.dataSince ? ctrans("Nobody used Aiku in this period") : ctrans("No usage recorded yet") }}</div>
                <p class="mx-auto mt-1 max-w-md text-gray-500">
                    {{ report.dataSince
                        ? ctrans("Usage has been recorded since :date. Pick a longer period.", { date: report.dataSince })
                        : ctrans("Staff screens start counting page time and clicks from the deploy that ships usage tracking. Data starts from that date.") }}
                </p>
            </div>

            <template v-else-if="current === 'overview'">
                <UsageStats :stats="stats" compared />
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="rounded-lg border bg-white p-4">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-xs font-semibold text-gray-600">{{ moduleMetric === "users" ? ctrans("Who uses what (people by module)") : ctrans("Where time goes (hours by module)") }}</div>
                            <SegmentedToggle v-model="moduleMetric" :options="moduleMetricOptions" :aria-label="ctrans('Measure')" />
                        </div>
                        <div class="mt-2 cursor-pointer" :style="{ height: `${moduleChartHeight}px` }" @click="openModuleAt"><Bar :data="moduleChart" :options="moduleOptions" /></div>
                    </div>
                    <UsageDailyChart :daily="report.daily" />
                </div>
                <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <UsageTable :title="ctrans('Pages, most time')" :rows="report.pages.slice(0, 8)" row-key="route" :label-header="ctrans('Page')" :columns="columns.pages.slice(0, 3)" default-sort="seconds" clickable @open="row => open('page', row.route)">
                        <template #toolbar>
                            <Button type="tertiary" size="xs" class="ml-auto" :label="ctrans('All pages')" data-track="action:usage-open-pages" @click="selectSection('pages')">
                                <template #icon><FontAwesomeIcon :icon="faExternalLink" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </template>
                        <template #label="{ row }"><span :title="row.route">{{ pageName(row.route) }}</span></template>
                    </UsageTable>
                    <UsageTable :title="ctrans('People, most active')" :rows="report.people.slice(0, 8)" row-key="user_id" :label-header="ctrans('User')" :columns="[columns.people[0], columns.people[1], columns.people[3]]" default-sort="seconds" clickable @open="row => open('person', String(row.user_id))">
                        <template #toolbar>
                            <Button type="tertiary" size="xs" class="ml-auto" :label="ctrans('All people')" data-track="action:usage-open-people" @click="selectSection('people')">
                                <template #icon><FontAwesomeIcon :icon="faExternalLink" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </template>
                        <template #label="{ row }">{{ row.name }}</template>
                    </UsageTable>
                </div>
            </template>

            <UsageTable v-else-if="current === 'modules'" :title="ctrans('Modules')" :rows="moduleRows" row-key="module" :label-header="ctrans('Module')" :columns="moduleColumns" default-sort="seconds" clickable
                :search="row => row.module" @open="row => open('module', row.module)" />

            <template v-else-if="current === 'pages'">
                <div v-if="pageFilter === 'fix' && !pageRows.length" class="rounded-lg border bg-white p-4 text-gray-500">
                    <SegmentedToggle v-model="pageFilter" :options="pageFilterOptions" :aria-label="ctrans('Pages')" class="mb-3" />
                    {{ ctrans("Server times are not available: telemetry has no data for these pages") }}
                </div>
                <UsageTable v-else :key="pageFilter" :title="ctrans('Pages')" :rows="pageRows" row-key="route" :label-header="ctrans('Page')" :columns="pageColumns" :default-sort="pageSort" clickable
                    :search="row => `${row.route} ${row.module}`" :note="report.pages.length >= 500 ? ctrans('Top :count by time', { count: 500 }) : undefined" @open="row => open('page', row.route)">
                    <template #toolbar><SegmentedToggle v-model="pageFilter" :options="pageFilterOptions" :aria-label="ctrans('Pages')" /></template>
                    <template #label="{ row }"><span :title="row.route">{{ pageName(row.route) }}</span></template>
                </UsageTable>
            </template>

            <UsageTable v-else-if="current === 'clicks'" :title="ctrans('Clicked elements')" :rows="clickRows" row-key="element" :label-header="ctrans('Element')" :columns="columns.elements" default-sort="clicks" clickable
                :search="row => row.element" :note="report.elements.length >= 500 ? ctrans('Top :count by clicks', { count: 500 }) : ctrans('Only controls that carry a tracking key are counted')" @open="row => open('element', row.element)">
                <template #toolbar><SegmentedToggle v-model="clickKind" :options="clickKinds" :aria-label="ctrans('Kind of element')" /></template>
                <template #label="{ row }"><UsageElementName :element="row.element" /></template>
            </UsageTable>

            <UsageTable v-else-if="current === 'people'" :title="ctrans('People')" :rows="report.people" row-key="user_id" :label-header="ctrans('User')"
                :columns="[{ key: 'department', label: ctrans('Department'), format: 'text' }, columns.people[0], columns.people[1], { key: 'pages', label: ctrans('Pages') }, columns.people[3], { key: 'top_module', label: ctrans('Top module'), format: 'text' }]" default-sort="seconds" clickable
                :search="row => `${row.name} ${row.username ?? ''} ${row.department ?? ''}`" :note="ctrans('Hours are time with clicks, typing or scrolling in Aiku in the browser, not hours worked')" @open="row => open('person', String(row.user_id))">
                <template #toolbar><SegmentedToggle :model-value="current" :options="peopleViews" :aria-label="ctrans('People')" @update:model-value="selectSection" /></template>
                <template #label="{ row }">{{ row.name }}</template>
            </UsageTable>

            <UsageTable v-else-if="current === 'departments'" :title="ctrans('Departments')" :rows="departmentRows" row-key="department" :label-header="ctrans('Department')"
                :columns="[{ key: 'people', label: ctrans('People') }, columns.people[0], { key: 'per_person', label: ctrans('Hours per person'), format: 'hours' }, columns.people[2], columns.people[3]]" default-sort="seconds"
                :search="row => row.department" :note="ctrans('Department from HR, people with no employee record are under No department')">
                <template #toolbar><SegmentedToggle :model-value="current" :options="peopleViews" :aria-label="ctrans('People')" @update:model-value="selectSection" /></template>
            </UsageTable>

            <div v-else-if="current === 'compare'" class="rounded-lg border bg-white">
                <div class="flex flex-wrap items-center gap-2 border-b p-3">
                    <SegmentedToggle :model-value="current" :options="peopleViews" :aria-label="ctrans('People')" @update:model-value="selectSection" />
                    <Select v-for="index in [0, 1]" :key="index" :model-value="compareUsers[index]" :options="userOptions" optionLabel="label" optionValue="value"
                        filter showClear size="small" class="w-56" :placeholder="index === 0 ? ctrans('User A') : ctrans('User B')"
                        @update:model-value="(value: number | null) => setCompare(index, value ?? null)" />
                </div>
                <div v-if="!compared" class="p-4 text-gray-500">{{ ctrans("Pick two people to see their hours per module and their top pages side by side") }}</div>
                <div v-else class="space-y-4 p-3">
                    <table class="min-w-full text-xs">
                        <thead class="whitespace-nowrap text-left text-gray-600">
                            <tr>
                                <th class="px-2 py-1.5 font-medium">{{ ctrans("Module") }}</th>
                                <th class="px-2 py-1.5 text-right font-medium">{{ compared[0].name }}</th>
                                <th class="w-1/3 px-2 py-1.5" />
                                <th class="px-2 py-1.5 text-right font-medium">{{ compared[1].name }}</th>
                                <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Difference") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-t font-medium text-gray-700">
                                <td class="px-2 py-1">{{ ctrans("All") }}</td>
                                <td class="px-2 py-1 text-right tabular-nums">{{ hours(compared[0].seconds) }} h</td>
                                <td />
                                <td class="px-2 py-1 text-right tabular-nums">{{ hours(compared[1].seconds) }} h</td>
                                <td class="px-2 py-1 text-right tabular-nums">{{ compared[1].seconds >= compared[0].seconds ? "+" : "−" }}{{ hours(Math.abs(compared[1].seconds - compared[0].seconds)) }} h</td>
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
                        <table v-for="(person, index) in compared" :key="person.user_id" class="min-w-full text-xs">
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
                                <tr v-for="page in person.pages" :key="page.route" class="cursor-pointer border-t hover:bg-gray-50" @click="open('page', page.route)">
                                    <td class="whitespace-nowrap px-2 py-1 text-gray-700" :title="page.route">{{ pageName(page.route) }}</td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ hours(page.seconds) }}</td>
                                    <td class="px-2 py-1 text-right tabular-nums">{{ number(page.clicks) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div v-else class="rounded-lg border bg-white">
                <div class="flex flex-wrap items-center gap-3 border-b p-3">
                    <SegmentedToggle v-model="heatMetric" :options="heatMetricOptions" :aria-label="ctrans('Heatmap metric')" />
                    <SegmentedToggle :model-value="zone" :options="zoneOptions" :aria-label="ctrans('Time zone')" @update:model-value="value => setZone(value as UsageZone)" />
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
                    <UsageHourHeatmap :data="zone === 'utc' ? report.hoursUtc ?? report.hours : report.hours" :metric="heatMetric" :days="report.days" />
                </div>
            </div>
        </div>
    </div>
</template>
