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
import Select from "primevue/select"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { usd } from "@/Composables/formatUsd"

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

const filtered = computed(() => props.data.rows.filter((row) => job.value === "all" || row.job === job.value))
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
        return new Date(`${name}T00:00:00`).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" })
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
const workersShare = (totals: ClaudeRunTotals) => (totals.cost ? Math.round((100 * totals.workers_cost) / totals.cost) + "%" : "—")
</script>

<template>
    <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="font-semibold text-gray-800">{{ ctrans("Claude jobs: what they use") }}</div>
                <p class="mt-0.5 text-xs text-gray-500">{{ ctrans("Last 14 days (UTC). API value is what the tokens would cost through the API, to compare runs. We do not pay it: the accounts are subscriptions.") }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Select v-if="!onlyGroup" v-model="job" :options="jobOptions" option-label="label" option-value="value" size="small" :aria-label="ctrans('Job')" />
                <SegmentedToggle v-model="groupBy" :options="groupOptions" :aria-label="ctrans('Group by')" />
            </div>
        </div>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full tabular-nums">
                <thead class="whitespace-nowrap text-xs text-gray-500">
                    <tr class="border-b border-gray-200 text-right">
                        <th class="py-1.5 pr-4 text-left font-medium">{{ groupLabel }}</th>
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
                    <tr v-for="group in groups" :key="group.name" class="border-b border-gray-100 text-right text-gray-600">
                        <td class="whitespace-nowrap py-2 pr-4 text-left text-gray-800">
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
                    <tr class="text-right font-medium text-gray-900">
                        <td class="py-2 pr-4 text-left">{{ ctrans("Total") }}</td>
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
        <p class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-500">
            {{ ctrans("Runs that stop before counting, and runs on a model without a price, are left out of the tokens and the API value. A run's last answer is not counted. Fast chat, after hours and the competitor check only record their runs that found nothing since 1 December.") }}
        </p>
    </div>
</template>
