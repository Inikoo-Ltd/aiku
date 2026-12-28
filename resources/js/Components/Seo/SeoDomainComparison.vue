<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import SeoDomainPicker from "@/Components/Seo/SeoDomainPicker.vue"
import { accentColor } from "@/Components/Seo/seoCharts"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import Table from "@/Components/Table/Table.vue"
import { staticTable, youTag } from "@/Components/Seo/Ui/seoUi"

type DomainRow = {
    domain: string
    is_ours: boolean
    rank: number | null
    referring_domains: number | null
    backlinks: number | null
    organic_keywords: number | null
    estimated_traffic: number | null
    top_3: number | null
    top_10: number | null
    intents: Record<string, number>
    fetched_at: string | null
    search_traffic: number | null
    search_traffic_year_ago: number | null
    paid_traffic: number | null
    traffic_month: string | null
    traffic_fetched_at: string | null
    traffic_history: Record<string, number>
}

type ComparisonData = {
    competitors: string[]
    domains: string[]
    max: number
    parameter: string
    result: DomainRow[] | null
    error: string | null
}

defineOptions({ inheritAttrs: false })

const props = defineProps<{
    data?: ComparisonData | null
    tab: string
    market: { domain: string, country: string, language: string } | null
}>()

const locale = useLocaleStore()

const number = (value: number | null) => value === null ? "-" : locale.number(Math.round(value))

const intentLabels = computed<Record<string, string>>(() => ({
    informational: ctrans("Informational"),
    navigational: ctrans("Navigational"),
    commercial: ctrans("Commercial"),
    transactional: ctrans("Transactional"),
}))

const yearChange = (row: DomainRow) => {
    if (row.search_traffic === null || !row.search_traffic_year_ago) {
        return { text: "-", class: "" }
    }

    const percent = Math.round((row.search_traffic - row.search_traffic_year_ago) / row.search_traffic_year_ago * 100)

    return { text: `${percent > 0 ? "+" : ""}${locale.number(percent)}%`, class: percent > 0 ? "text-green-700" : percent < 0 ? "text-red-700" : "" }
}

const NUMBER_COLUMNS = ["rank", "referring_domains", "backlinks", "organic_keywords", "estimated_traffic", "top_3", "top_10", "search_traffic", "paid_traffic"] as const

const COMPETITOR_COLOURS = ["#d97706", "#0891b2", "#7c3aed", "#db2777", "#65a30d", "#475569"]

const trafficChart = computed(() => {
    const rows = props.data?.result ?? []
    const months = [...new Set(rows.flatMap((row) => Object.keys(row.traffic_history ?? {})))].sort()

    if (months.length < 2) {
        return null
    }

    let competitorIndex = 0

    return {
        labels: months.map((month) => useFormatTime(`${month}-01`, { formatTime: "MMM yy" })),
        datasets: rows.map((row) => {
            const colour = row.is_ours ? accentColor() : COMPETITOR_COLOURS[competitorIndex++ % COMPETITOR_COLOURS.length]

            return {
                label: row.domain,
                data: months.map((month) => row.traffic_history?.[month] ?? null),
                borderColor: colour,
                backgroundColor: colour,
                borderWidth: row.is_ours ? 2 : 1,
                pointRadius: 0,
                spanGaps: false,
            }
        }),
    }
})

const trafficChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: { position: "bottom", labels: { boxWidth: 10, color: "#4b5563" } },
        tooltip: { callbacks: { label: (context: { dataset: { label: string }, raw: number | null }) => `${context.dataset.label}: ${context.raw === null ? "-" : locale.number(context.raw)}` } },
    },
    scales: {
        x: { grid: { display: false }, ticks: { color: "#6b7280", maxRotation: 0, autoSkipPadding: 12 } },
        y: { min: 0, border: { display: false }, grid: { color: "#f3f4f6" }, ticks: { color: "#6b7280", callback: (value: number) => locale.number(value) } },
    },
}

const hasMissing = computed(() => props.data?.result?.some((row) => row.fetched_at === null || row.traffic_fetched_at === null) ?? false)
</script>

<template>
    <div v-if="data" class="space-y-4 px-4 py-4">
        <SeoDomainPicker
            :tab="tab"
            :parameter="data.parameter"
            :competitors="data.competitors"
            :domains="data.domains"
            :max="data.max"
            :label="ctrans('Compare')" />

        <p v-if="data.error" role="alert" class="rounded-xl bg-white px-5 py-4 text-sm text-red-700 shadow-sm ring-1 ring-gray-200">{{ data.error }}</p>

        <p v-if="!data.result" class="text-sm text-gray-600">
            {{ ctrans("Pick up to :max competitors to see them next to :domain. A domain not fetched in the last four weeks costs about 15 cents of DataForSEO credit, and its search traffic history about 12 cents for all the domains compared.", { max: data.max, domain: market?.domain ?? "" }) }}
        </p>

        <section v-else class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Domain comparison')">
            <Table :resource="staticTable(data.result)" name="domain_comparison">
                <template #pagination><span /></template>
                <template #cell(domain)="{ item: row }">
                    <span :class="row.is_ours ? 'font-semibold text-gray-900' : 'text-gray-900'">{{ row.domain }}</span>
                    <span v-if="row.is_ours" :class="youTag">{{ ctrans("You") }}</span>
                </template>
                <template v-for="key in NUMBER_COLUMNS" :key="key" #[`cell(${key})`]="{ item: row }">
                    <span class="tabular-nums" :class="{ 'font-semibold': row.is_ours }">{{ number(row[key]) }}</span>
                </template>
                <template v-for="intent in Object.keys(intentLabels)" :key="intent" #[`cell(intent_${intent})`]="{ item: row }">
                    <span class="tabular-nums">{{ row.intents[intent] === undefined ? "-" : `${row.intents[intent]}%` }}</span>
                </template>
                <template #cell(traffic_change)="{ item: row }"><span class="tabular-nums" :class="yearChange(row).class">{{ yearChange(row).text }}</span></template>
                <template #cell(fetched_at)="{ item: row }"><span class="text-xs text-gray-500">{{ row.fetched_at ? useFormatTime(row.fetched_at) : ctrans("Not yet") }}</span></template>
                <template #cell(traffic_fetched_at)="{ item: row }"><span class="text-xs text-gray-500">{{ row.traffic_fetched_at ? useFormatTime(row.traffic_fetched_at) : ctrans("Not yet") }}</span></template>
            </Table>
            <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                {{ ctrans("Backlinks from DataForSEO Backlinks, weekly. Organic search in :country from DataForSEO Labs estimates from Google rankings, monthly. Search traffic from DataForSEO Labs, monthly history back to October 2020.", { country: market?.country ?? "" }) }}
            </p>
            <p v-if="hasMissing" class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                {{ ctrans("Some domains have not been fetched yet. Press Compare to fetch them now, or wait for the weekly run.") }}
            </p>
        </section>

        <section v-if="trafficChart" class="rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Organic search traffic per month')">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-medium text-gray-900">{{ ctrans("Organic search traffic per month") }}</h2>
                <p class="text-xs text-gray-500">{{ ctrans("Estimated monthly visits from Google in :country over the last three years. A gap means DataForSEO did not see the domain that month.", { country: market?.country ?? "" }) }}</p>
            </div>
            <div class="h-72 px-5 py-4" role="img" :aria-label="ctrans('Estimated organic visits per month for each domain')">
                <Chart type="line" :data="trafficChart" :options="trafficChartOptions" class="h-full" />
            </div>
        </section>
    </div>
</template>
