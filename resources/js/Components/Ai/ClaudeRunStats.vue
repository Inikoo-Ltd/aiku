<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 05:45:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
import { span } from "@/Components/Ai/ClaudeAccountUsage.vue"

export interface ClaudeRunTotals {
    runs: number
    no_result: number
    results: number
    counted_runs: number
    counted_results: number
    tokens: number
    cost: number
    workers_cost: number
    seconds: number
    timed_runs: number
    subscription_percent: number
    estimated_runs: number
}

export interface ClaudeRunStatsData {
    days: number
    jobs: Record<string, string>
    rows: (ClaudeRunTotals & { day: string, job: string, account: string })[]
}

const TOTALS = ["runs", "no_result", "results", "counted_runs", "counted_results", "tokens", "cost", "workers_cost", "seconds", "timed_runs", "subscription_percent", "estimated_runs"] as const

export const addTotals = (rows: ClaudeRunTotals[]) => Object.fromEntries(TOTALS.map((key) => [key, rows.reduce((sum, row) => sum + row[key], 0)])) as unknown as ClaudeRunTotals

export const compact = (value: number) => new Intl.NumberFormat(undefined, { notation: "compact", maximumFractionDigits: 1 }).format(value)
export const duration = (seconds: number) => (seconds < 60 ? `${Math.round(seconds)}s` : span(seconds))
export const upToPercent = (percent: number) => (percent < 0.1 ? "≤ 0.1%" : "≤ " + (Math.ceil(percent * 10) / 10).toLocaleString() + "%")
</script>

<script setup lang="ts">
import { computed, ref } from "vue"
import { Link } from "@inertiajs/vue3"
import Select from "@/Components/Pure/Select.vue"
import Chart from "@/Components/Utils/Chart.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { usd } from "@/Composables/formatUsd"
import { dateLocale } from "@/Composables/dateLocale"

const props = defineProps<{
    data: ClaudeRunStatsData
    onlyGroup?: "job" | "account"
}>()

const groupBy = ref<"job" | "account" | "day">(props.onlyGroup ?? "job")
const groupOptions = computed(() => [
    { label: ctrans("Job"), value: "job" as const },
    { label: ctrans("Account"), value: "account" as const },
    { label: ctrans("Day"), value: "day" as const },
].filter((option) => !props.onlyGroup || [props.onlyGroup, "day"].includes(option.value)))
const groupLabel = computed(() => groupOptions.value.find((option) => option.value === groupBy.value)?.label)

const job = ref("all")
const jobOptions = computed(() => [{ label: ctrans("All jobs"), value: "all" }, ...Object.entries(props.data.jobs).map(([value, label]) => ({ label, value }))])

const filtered = computed(() => props.data.rows.filter((row) => groupBy.value === "job" || job.value === "all" || row.job === job.value))
const total = computed(() => addTotals(filtered.value))
const groups = computed(() => {
    const names = [...new Set(filtered.value.map((row) => row[groupBy.value]))].sort()
    if (groupBy.value === "day") {
        names.reverse()
    }
    return names.map((name) => ({ name, label: nameLabel(name), ...addTotals(filtered.value.filter((row) => row[groupBy.value] === name)) }))
})

const nameLabel = (name: string) => {
    if (groupBy.value === "job") {
        return props.data.jobs[name]
    }
    if (groupBy.value === "day") {
        return new Date(`${name}T00:00:00`).toLocaleDateString(dateLocale(), { weekday: "short", day: "numeric", month: "short" })
    }
    return name || ctrans("Unknown")
}

const ifCounted = (totals: ClaudeRunTotals, show: () => string) => (totals.counted_runs ? show() : "—")
const perResult = (totals: ClaudeRunTotals) => (totals.counted_results ? usd(totals.cost / totals.counted_results) : "—")
const averageTime = (totals: ClaudeRunTotals) => (totals.timed_runs ? duration(totals.seconds / totals.timed_runs) : "—")
const isOneAccount = computed(() => new Set(filtered.value.map((row) => row.account)).size === 1)
const subscription = (totals: ClaudeRunTotals) => (totals.estimated_runs ? upToPercent(totals.subscription_percent) : "—")
const groupUrl = (name: string) => {
    if (!name || groupBy.value === "day") {
        return null
    }
    return groupBy.value === "job" ? route("grp.ai.claude.jobs.show", { job: name }) : route("grp.ai.claude.accounts.show", { account: name })
}
const nameAlign = computed(() => (groupBy.value === "day" ? "text-right" : "text-left"))
const SERIES_COLORS = ["#c0399f", "#1f845a", "#f59e0b", "#3b82f6", "#dc2626", "#7c3aed", "#0891b2", "#65a30d"]
const seriesBy = computed(() => (groupBy.value === "account" ? "account" : "job"))
const chartDays = computed(() => Array.from({ length: props.data.days }, (_, index) => new Date(Date.now() - (props.data.days - 1 - index) * 86_400_000).toISOString().slice(0, 10)))
const dailyChart = computed(() => {
    const names = [...new Set(filtered.value.map((row) => row[seriesBy.value]))].sort()
    const pointRadius = chartDays.value.length > 40 ? 0 : 2
    return {
        labels: chartDays.value.map((day) => new Date(`${day}T00:00:00`).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" })),
        datasets: names.map((name, index) => {
            const color = SERIES_COLORS[index % SERIES_COLORS.length]
            return {
                label: seriesBy.value === "job" ? props.data.jobs[name] : name || ctrans("Unknown"),
                data: chartDays.value.map((day) => {
                    const dayRows = filtered.value.filter((row) => row.day === day && row[seriesBy.value] === name && row.counted_runs)
                    return dayRows.length ? dayRows.reduce((sum, row) => sum + row.cost, 0) : null
                }),
                borderColor: color,
                backgroundColor: color,
                tension: 0,
                borderWidth: 1.5,
                pointRadius,
            }
        }),
    }
})
const dailyChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: {
            position: "bottom",
            labels: { boxWidth: 12 },
            onClick: (_event: unknown, legendItem: { datasetIndex: number }, legend: { chart: any }) => {
                const chart = legend.chart
                const isVisible = chart.isDatasetVisible(legendItem.datasetIndex)
                const visibleCount = chart.data.datasets.filter((_dataset: unknown, index: number) => chart.isDatasetVisible(index)).length
                if (isVisible && visibleCount <= 1) {
                    return
                }
                chart.setDatasetVisibility(legendItem.datasetIndex, !isVisible)
                chart.update()
            },
        },
        tooltip: { callbacks: { label: (item: { dataset: { label: string }, parsed: { y: number } }) => `${item.dataset.label}: ${usd(item.parsed.y)}` } },
    },
    scales: {
        x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 12, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { callback: (value: number) => (value >= 10 || value === 0 ? "$" + Math.round(value).toLocaleString() : "$" + value.toFixed(2)) } },
    },
}
const workersShare = (totals: ClaudeRunTotals) => (totals.cost ? Math.round((100 * totals.workers_cost) / totals.cost) + "%" : "—")
</script>

<template>
    <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="font-semibold text-gray-800">{{ ctrans("Claude jobs: what they use") }}</div>
                <p class="mt-0.5 text-xs text-gray-500">{{ ctrans("Last 30 days (UTC). API value is what the tokens would cost through the API, to compare runs. We do not pay it: the accounts are subscriptions.") }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Select v-if="!onlyGroup && groupBy !== 'job'" v-model="job" :options="jobOptions" option-label="label" option-value="value" size="small" :aria-label="ctrans('Job')" />
                <SegmentedToggle v-model="groupBy" :options="groupOptions" :aria-label="ctrans('Group by')" />
            </div>
        </div>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full tabular-nums">
                <thead class="whitespace-nowrap text-xs text-gray-500">
                    <tr class="border-b border-gray-200 text-right">
                        <th class="py-1.5 pr-4 font-medium" :class="nameAlign">{{ groupLabel }}</th>
                        <th class="px-3 py-1.5 font-medium">{{ ctrans("Runs") }}</th>
                        <th class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Finished runs without a draft, an answer or a checked match')">{{ ctrans("No result") }}</th>
                        <th class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Drafts saved, WhatsApp answers sent after hours and competitor matches checked')">{{ ctrans("Results") }}</th>
                        <th class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Runs that counted their tokens. Only these are in the next columns')">{{ ctrans("Runs counted") }}</th>
                        <th class="px-3 py-1.5 font-medium">{{ ctrans("Tokens") }}</th>
                        <th class="px-3 py-1.5 font-medium">{{ ctrans("API value") }}</th>
                        <th class="px-3 py-1.5 font-medium">{{ ctrans("Per run") }}</th>
                        <th class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Includes the runs that had no result')">{{ ctrans("Per result") }}</th>
                        <th class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Average time of a run')">{{ ctrans("Time") }}</th>
                        <th v-if="isOneAccount || groupBy === 'account'" class="px-3 py-1.5 font-medium" v-tooltip="ctrans('Estimate: at most this many points of the weekly limit of the account, for the runs counted')">{{ ctrans("Subscription") }}</th>
                        <th class="py-1.5 pl-3 font-medium" v-tooltip="ctrans('Share of the API value used by the workers a run starts')">{{ ctrans("Workers") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="group in groups" :key="group.name" class="border-b border-gray-100 text-right text-gray-600 last:border-b-0">
                        <td class="whitespace-nowrap py-2 pr-4 text-gray-800" :class="nameAlign">
                            <Link v-if="groupUrl(group.name)" :href="groupUrl(group.name)!" class="text-gray-800 hover:underline">{{ group.label }}</Link>
                            <template v-else>{{ group.label }}</template>
                        </td>
                        <td class="px-3 py-2">{{ group.runs.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ group.no_result.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ group.results.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ group.counted_runs.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ ifCounted(group, () => compact(group.tokens)) }}</td>
                        <td class="px-3 py-2 font-medium text-gray-900">{{ ifCounted(group, () => usd(group.cost)) }}</td>
                        <td class="px-3 py-2">{{ ifCounted(group, () => usd(group.cost / group.counted_runs)) }}</td>
                        <td class="px-3 py-2">{{ perResult(group) }}</td>
                        <td class="px-3 py-2">{{ averageTime(group) }}</td>
                        <td v-if="isOneAccount || groupBy === 'account'" class="px-3 py-2">{{ subscription(group) }}</td>
                        <td class="py-2 pl-3">{{ workersShare(group) }}</td>
                    </tr>
                    <tr v-if="!groups.length">
                        <td colspan="12" class="py-4 text-center text-gray-500">{{ ctrans("No runs") }}</td>
                    </tr>
                </tbody>
                <tfoot v-if="groups.length > 1">
                    <tr class="border-t border-gray-400 text-right font-medium text-gray-900">
                        <td class="py-2 pr-4" :class="nameAlign">{{ ctrans("Total") }}</td>
                        <td class="px-3 py-2">{{ total.runs.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ total.no_result.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ total.results.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ total.counted_runs.toLocaleString() }}</td>
                        <td class="px-3 py-2">{{ ifCounted(total, () => compact(total.tokens)) }}</td>
                        <td class="px-3 py-2">{{ ifCounted(total, () => usd(total.cost)) }}</td>
                        <td class="px-3 py-2">{{ ifCounted(total, () => usd(total.cost / total.counted_runs)) }}</td>
                        <td class="px-3 py-2">{{ perResult(total) }}</td>
                        <td class="px-3 py-2">{{ averageTime(total) }}</td>
                        <td v-if="isOneAccount || groupBy === 'account'" class="px-3 py-2">{{ isOneAccount ? subscription(total) : "" }}</td>
                        <td class="py-2 pl-3">{{ workersShare(total) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div v-if="total.counted_runs" class="mt-4 border-t border-gray-100 pt-3">
            <div class="text-xs font-medium text-gray-500">{{ ctrans("API value per day") }}</div>
            <div class="mt-2 h-72">
                <Chart type="line" :data="dailyChart" :options="dailyChartOptions" class="h-full" />
            </div>
        </div>
        <p class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-500">
            {{ ctrans("Runs that stop before counting, and runs on a model without a price, are left out of the tokens and the API value. A run's last answer is not counted. Fast chat, after hours and the competitor check only record their runs that found nothing since 1 December.") }}
        </p>
    </div>
</template>
