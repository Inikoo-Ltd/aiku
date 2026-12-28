<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 07:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head } from "@inertiajs/vue3"
import Chart from "@/Components/Utils/Chart.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faList, faTachometerAltFast } from "@fal"
import { faAnthropic } from "@/Components/Ai/anthropicIcon"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { usd } from "@/Composables/formatUsd"
import { useTabChange } from "@/Composables/tab-change"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import ClaudeAccountUsage, { ClaudeUsage } from "@/Components/Ai/ClaudeAccountUsage.vue"
import ClaudeRunStats, { addTotals, ClaudeRunStatsData, compact, duration, upToPercent } from "@/Components/Ai/ClaudeRunStats.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faAnthropic, faList, faTachometerAltFast)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    tabs: { current: string, navigation: {} }
    overview?: {
        stats: ClaudeRunStatsData
        group_by: "job" | "account"
        usage: ClaudeUsage | null
        readings: { at: string, percent: number | null }[]
    }
    runs?: {}
}>()

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const LINE_COLOR = "#c0399f"

const total = computed(() => addTotals(props.overview?.stats.rows ?? []))
const cards = computed(() => {
    const { runs, no_result, results, counted_runs, counted_results, tokens, cost, seconds, timed_runs } = total.value

    return [
        { label: ctrans("Runs"), value: runs.toLocaleString(), note: ctrans(":count with no result", { count: no_result.toLocaleString() }) },
        { label: ctrans("Results"), value: results.toLocaleString(), note: "" },
        { label: ctrans("Average time"), value: timed_runs ? duration(seconds / timed_runs) : "—", note: "" },
        { label: ctrans("Tokens"), value: counted_runs ? compact(tokens) : "—", note: ctrans(":count runs counted", { count: counted_runs.toLocaleString() }) },
        { label: ctrans("API value"), value: counted_runs ? usd(cost) : "—", note: ctrans("Not paid: subscription") },
        { label: ctrans("API value per result"), value: counted_results ? usd(cost / counted_results) : "—", note: "" },
    ]
})

const days = computed(() => [...new Set((props.overview?.stats.rows ?? []).map((row) => row.day))].sort())
const line = (label: string, data: (number | null)[]) => ({ label, data, borderColor: LINE_COLOR, backgroundColor: LINE_COLOR, tension: 0, borderWidth: 1.5, pointRadius: 2 })

const runsChart = computed(() => ({
    labels: days.value.map((day) => new Date(`${day}T00:00:00`).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" })),
    datasets: [line(ctrans("API value"), days.value.map((day) => {
        const totals = addTotals((props.overview?.stats.rows ?? []).filter((row) => row.day === day))
        return totals.counted_runs ? totals.cost : null
    }))],
}))

const usageChart = computed(() => ({
    datasets: [{ ...line(ctrans("Weekly limit used"), []), data: (props.overview?.readings ?? []).map((reading) => ({ x: Date.parse(reading.at), y: reading.percent })), spanGaps: false, pointRadius: 1 }],
}))

const DAY = 86_400_000
const firstDay = computed(() => new Date(props.overview?.readings[0]?.at ?? Date.now()).setHours(0, 0, 0, 0))
const usageOptions = computed(() => {
    const base = options((value) => value + "%")

    return {
        ...base,
        interaction: { mode: "nearest", axis: "x", intersect: false },
        plugins: {
            ...base.plugins,
            tooltip: {
                callbacks: {
                    ...base.plugins.tooltip.callbacks,
                    title: (items: { parsed: { x: number } }[]) => (items.length ? new Date(items[0].parsed.x).toLocaleString(dateLocale(), { weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }) : ""),
                },
            },
        },
        scales: {
            x: {
                type: "linear",
                min: firstDay.value,
                max: Date.now(),
                grid: { display: false },
                ticks: { stepSize: 2 * DAY, includeBounds: false, maxRotation: 0, callback: (value: number) => new Date(value).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" }) },
            },
            y: { ...base.scales.y, min: 0, max: 100 },
        },
    }
})

const options = (format: (value: number) => string) => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: { legend: { display: false }, tooltip: { callbacks: { label: (item: { parsed: { y: number } }) => format(item.parsed.y) } } },
    scales: {
        x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 8, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { callback: (value: number) => format(value) } },
    },
})

const stateLabel = (state: string) => (state === "working" ? ctrans("Working") : ctrans("Stopped"))
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />

    <div v-if="currentTab === 'overview' && overview" class="space-y-6 p-4 text-sm text-gray-700">
        <p class="-mb-3 text-xs text-gray-500">{{ ctrans("Last 30 days (UTC)") }}</p>
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-6">
            <div v-for="card in cards" :key="card.label" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="text-xs text-gray-500">{{ card.label }}</div>
                <div class="mt-1 text-xl font-semibold tabular-nums text-gray-900">{{ card.value }}</div>
                <div v-if="card.note" class="mt-0.5 text-xs text-gray-400">{{ card.note }}</div>
            </div>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <ClaudeAccountUsage v-if="overview.usage" :usage="{ [title]: overview.usage }" />
            <div v-if="overview.readings.length" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="font-semibold text-gray-800">{{ ctrans("Weekly limit used") }}</div>
                <div class="text-xs text-gray-500">{{ ctrans("Everything on the account, programmers' work too. The line breaks where the week was reset, which can also happen early") }}</div>
                <div class="mt-4 h-56"><Chart type="line" :data="usageChart" :options="usageOptions" class="h-full" /></div>
            </div>
            <div v-if="total.counted_runs" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="font-semibold text-gray-800">{{ ctrans("API value per day") }}</div>
                <div class="text-xs text-gray-500">{{ ctrans("Only the runs that counted their tokens") }}</div>
                <div class="mt-4 h-56"><Chart type="line" :data="runsChart" :options="options(usd)" class="h-full" /></div>
            </div>
        </div>

        <ClaudeRunStats :data="overview.stats" :only-group="overview.group_by" />
    </div>

    <div v-else-if="currentTab === 'runs' && runs" class="text-sm">
        <Table :resource="runs" name="runs">
            <template #cell(started_at)="{ item }">
                <span class="whitespace-nowrap tabular-nums">{{ useFormatTime(item.started_at, { formatTime: "aiku" }) }} <span class="text-gray-400">{{ useFormatTime(item.started_at, { formatTime: "HH:mm" }) }}</span></span>
            </template>
            <template #cell(account)="{ item }">{{ item.account ?? ctrans("Unknown") }}</template>
            <template #cell(seconds)="{ item }">
                <span v-if="item.state !== 'finished'" :class="item.state === 'stopped' ? 'text-red-600' : 'text-gray-500'">{{ stateLabel(item.state) }}</span>
                <template v-else>{{ item.seconds === null ? "—" : duration(item.seconds) }}</template>
            </template>
            <template #cell(results)="{ item }">{{ item.results.toLocaleString() }}</template>
            <template #cell(tokens)="{ item }">{{ item.tokens === null ? "—" : compact(item.tokens) }}</template>
            <template #cell(cost)="{ item }">{{ item.cost === null ? "—" : usd(item.cost) }}</template>
            <template #cell(share_percent)="{ item }">{{ item.share_percent === null ? "—" : upToPercent(item.share_percent) }}</template>
        </Table>
        <p class="px-4 py-3 text-xs text-gray-500">
            {{ ctrans("Subscription is an estimate: Claude gives no usage per run. It compares the API value of our runs with how much the account's weekly usage went up meanwhile, programmers' work included, and gets closer as more runs are counted. Empty until there is enough data.") }}
        </p>
    </div>
</template>
