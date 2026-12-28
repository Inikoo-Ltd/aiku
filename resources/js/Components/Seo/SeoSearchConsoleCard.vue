<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, inject, ref, type Ref } from "vue"
import { router } from "@inertiajs/vue3"
import Chart from "@/Components/Utils/Chart.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCopy, faPlug } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DeltaBadge from "@/Components/DataDisplay/Dashboard/DeltaBadge.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { accentColor, comparedDataset, comparedSeries, comparedWithText, dailyChartOptions, fillCalendar, formatDay } from "@/Components/Seo/seoCharts"
import type { SearchPerformance } from "@/Components/Seo/seoCharts"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import type { routeType } from "@/types/route"

library.add(faCopy, faPlug)

const props = defineProps<{
    search: SearchPerformance
    domain: string
    connection?: { connect: routeType, disconnect: routeType } | null
}>()

const isSending = ref(false)
const connectionError = ref<string | null>(null)

const send = (target: routeType) => {
    router.visit(route(target.name, target.parameters), {
        method: target.method as "post" | "delete",
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            isSending.value = true
            connectionError.value = null
        },
        onError: (errors) => connectionError.value = Object.values(errors)[0] ?? null,
        onFinish: () => isSending.value = false,
    })
}

const copyEmail = () => navigator.clipboard?.writeText(props.search.service_account_email ?? "")

const locale = useLocaleStore()

const isLoadingOnTable = inject<Ref<boolean>>("isLoadingOnTable", ref(false))

const isSearchConnected = computed(() => props.search?.is_connected ?? false)

const hasSearchData = computed(() => (props.search?.days_with_data ?? 0) > 0)

const searchPeriodText = computed(() => {
    if (!props.search?.first_day || !props.search?.last_day) {
        return ""
    }

    return ctrans(":from to :to, :days days with data", {
        from: formatDay(props.search.first_day, "mdy"),
        to: formatDay(props.search.last_day, "mdy"),
        days: locale.number(props.search.days_with_data),
    })
})

const latestSearchDayText = computed(() => props.search?.latest_stored_day
    ? ctrans("Latest day from Google: :day", { day: formatDay(props.search.latest_stored_day, "mdy") })
    : "")

const searchComparison = computed(() => props.search?.comparison ?? null)

const searchComparisonHasData = computed(() => (searchComparison.value?.days_with_data ?? 0) > 0)

const searchMetrics = computed(() => {
    const search = props.search

    if (!search) {
        return []
    }

    const compared = searchComparison.value

    return [
        { label: ctrans("Impressions"), value: locale.number(search.impressions), current: search.impressions, delta: compared ? { previous: compared.impressions, format: locale.number } : null },
        { label: ctrans("CTR"), value: `${locale.number(search.ctr)}%`, current: search.ctr, delta: compared ? { previous: compared.ctr, unit: "points" as const, format: (value: number) => `${locale.number(value)}%` } : null },
        { label: ctrans("Avg. position"), value: search.position !== null ? locale.number(search.position) : "-", current: search.position, delta: compared ? { previous: compared.position, unit: "difference" as const, better: "down" as const, format: locale.number } : null },
    ]
})

const dailySearch = computed(() => fillCalendar(props.search?.daily ?? [], ["clicks", "impressions"]))

const showSearchChart = computed(() => (props.search?.daily.length ?? 0) > 1)

const searchChartData = computed(() => {
    const pointRadius = dailySearch.value.length > 45 ? 0 : 2

    return {
        labels: dailySearch.value.map((record) => formatDay(record.day, "d MMM")),
        datasets: [
            {
                label: ctrans("Clicks"),
                data: dailySearch.value.map((record) => record.clicks),
                yAxisID: "y",
                spanGaps: false,
                borderColor: accentColor(),
                backgroundColor: accentColor(),
                borderWidth: 2,
                pointRadius,
                tension: 0.25,
            },
            {
                label: ctrans("Impressions"),
                data: dailySearch.value.map((record) => record.impressions),
                yAxisID: "impressions",
                spanGaps: false,
                borderColor: "#9ca3af",
                backgroundColor: "#9ca3af",
                borderWidth: 1.5,
                borderDash: [4, 3],
                pointRadius,
                tension: 0.25,
            },
            ...(searchComparison.value ? [comparedDataset(ctrans("Clicks"), searchComparison.value.label, comparedSeries(dailySearch.value, searchComparison.value.daily, (record) => record.clicks), { yAxisID: "y" })] : []),
        ],
    }
})

const searchChartOptions = {
    ...dailyChartOptions,
    scales: {
        ...dailyChartOptions.scales,
        impressions: { position: "right", beginAtZero: true, border: { display: false }, grid: { display: false }, ticks: { color: "#9ca3af", precision: 0, maxTicksLimit: 5 } },
    },
}

const searchChartSummary = computed(() => ctrans("Google Search clicks and impressions per day, :from to :to", {
    from: props.search?.first_day ? formatDay(props.search.first_day, "mdy") : "",
    to: props.search?.last_day ? formatDay(props.search.last_day, "mdy") : "",
}))
</script>

<template>
    <section
        :aria-label="ctrans('Google Search performance')"
        :aria-busy="isLoadingOnTable"
        class="relative mx-4 mb-4 rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
        <div v-if="isLoadingOnTable" class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60">
            <LoadingIcon class="text-3xl text-[var(--app-accent-strong)]" />
        </div>

        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 pt-4">
            <p class="flex min-w-0 flex-wrap items-baseline gap-x-2 text-sm">
                <span class="font-medium text-gray-900">{{ ctrans("Google Search") }}</span>
                <span v-if="search.site_url" class="break-all text-gray-600">{{ search.site_url }}</span>
            </p>
            <span v-if="hasSearchData" class="text-right text-xs text-gray-500">
                {{ searchPeriodText }}
                <span v-if="searchComparison" class="block">{{ comparedWithText(searchComparison) }}</span>
            </span>
            <Button v-if="connection && isSearchConnected" type="tertiary" size="xs" :label="ctrans('Disconnect')" :loading="isSending" @click="send(connection.disconnect)" />
        </div>

        <div v-if="!isSearchConnected" class="px-5 pb-5 pt-3 text-sm text-gray-600">
            <p>{{ ctrans("Aiku cannot read Google Search Console for :domain yet.", { domain }) }}</p>
            <template v-if="search.service_account_email">
                <p class="mt-1">
                    {{ ctrans("Add this account as a user on the domain's Search Console property:") }}
                    <span class="break-all font-mono text-xs text-gray-900">{{ search.service_account_email }}</span>
                    <Button v-if="connection" type="tertiary" size="xs" icon="fal fa-copy" :label="ctrans('Copy')" class="ml-2" @click="copyEmail" />
                </p>
                <template v-if="connection">
                    <p class="mt-2">{{ ctrans("In Search Console open Settings, then Users and permissions, then Add user. Paste the account with Restricted permission, then check access here. Only an owner of the property can add users.") }}</p>
                    <Button type="secondary" class="mt-3" :label="ctrans('Check access')" icon="fal fa-plug" :loading="isSending" @click="send(connection.connect)" />
                </template>
            </template>
            <p v-else class="mt-1">{{ ctrans("No Google service account is set up on this installation.") }}</p>
            <p v-if="connectionError" role="alert" class="mt-2 text-red-700">{{ connectionError }}</p>
        </div>

        <p v-else-if="!search.latest_stored_day" class="px-5 pb-5 pt-3 text-sm text-gray-600">
            {{ ctrans("Search Console data is fetched every night. The first fetch loads the last 16 months.") }}
        </p>

        <p v-else-if="!hasSearchData" class="px-5 pb-5 pt-3 text-sm text-gray-600">
            {{ ctrans("No Google Search data in this period. Google sends it two to three days late.") }}
            <span class="text-gray-500">{{ latestSearchDayText }}</span>
        </p>

        <template v-else>
            <div
                class="grid grid-cols-1 gap-x-8 gap-y-6 px-5 pb-5 pt-5"
                :class="{ 'lg:grid-cols-[minmax(0,17rem)_minmax(0,1fr)]': showSearchChart }">
                <div class="flex flex-col justify-between gap-y-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-x-2">
                            <span class="text-4xl font-semibold tabular-nums tracking-tight text-gray-900">{{ locale.number(search.clicks) }}</span>
                            <DeltaBadge v-if="searchComparison" :current="search.clicks" :previous="searchComparison.clicks" :unavailable="!searchComparisonHasData" :label="searchComparison.label ?? undefined" :format="locale.number" />
                        </div>
                        <div class="mt-1 text-sm text-gray-600">{{ ctrans("Clicks") }}</div>
                        <div class="text-xs text-gray-500">{{ latestSearchDayText }}</div>
                    </div>

                    <dl class="space-y-1 text-sm">
                        <div v-for="metric in searchMetrics" :key="metric.label" class="flex items-center gap-2">
                            <dt class="text-gray-600">{{ metric.label }}</dt>
                            <dd class="ml-auto flex items-center gap-1.5 tabular-nums text-gray-900">
                                <DeltaBadge
                                    v-if="metric.delta"
                                    :current="metric.current"
                                    :previous="metric.delta.previous"
                                    :unit="metric.delta.unit"
                                    :better="metric.delta.better"
                                    :format="metric.delta.format"
                                    :unavailable="!searchComparisonHasData"
                                    :label="searchComparison?.label ?? undefined" />
                                {{ metric.value }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div v-if="showSearchChart" class="min-w-0">
                    <div class="h-56 sm:h-64" role="img" :aria-label="searchChartSummary">
                        <Chart type="line" :data="searchChartData" :options="searchChartOptions" class="h-full" />
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>
