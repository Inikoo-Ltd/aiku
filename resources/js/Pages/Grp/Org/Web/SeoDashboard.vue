<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, provide, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Chart from "primevue/chart"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import DashboardSettings from "@/Components/DataDisplay/Dashboard/DashboardSettings.vue"
import ComparePeriod from "@/Components/DataDisplay/Dashboard/ComparePeriod.vue"
import DeltaBadge from "@/Components/DataDisplay/Dashboard/DeltaBadge.vue"
import { type CompareProp, keepCompareQuery } from "@/Components/DataDisplay/Dashboard/comparePeriod"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import TableWebpagesPerformance from "@/Components/Tables/Grp/Org/Web/TableWebpagesPerformance.vue"
import TableWebsiteConversionCustomers from "@/Components/Tables/Grp/Org/Web/TableWebsiteConversionCustomers.vue"
import SeoDashboardJourney from "@/Components/Seo/SeoDashboardJourney.vue"
import SeoDashboardMissingPages from "@/Components/Seo/SeoDashboardMissingPages.vue"
import SeoDashboardPageViews from "@/Components/Seo/SeoDashboardPageViews.vue"
import SeoDashboardVisitors from "@/Components/Seo/SeoDashboardVisitors.vue"
import SeoReportToggle from "@/Components/Seo/SeoReportToggle.vue"
import SeoSearchConsoleCard from "@/Components/Seo/SeoSearchConsoleCard.vue"
import SeoPageSpeedCard from "@/Components/Seo/SeoPageSpeedCard.vue"
import { accentColor, comparedDataset, comparedSeries, comparedWithText, dailyChartOptions, fillCalendar, formatDay } from "@/Components/Seo/seoCharts"
import type { PageSpeedSummary, SearchPerformance } from "@/Components/Seo/seoCharts"
import TableSearchConsoleQueries from "@/Components/Tables/Grp/Org/Web/TableSearchConsoleQueries.vue"
import TableWebpagesPageSpeed from "@/Components/Tables/Grp/Org/Web/TableWebpagesPageSpeed.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Intervals, Settings } from "@/types/Components/Dashboard"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBrowser, faSearch, faMousePointer, faTachometerAltFast, faCashRegister } from "@fal"

library.add(faBrowser, faSearch, faMousePointer, faTachometerAltFast, faCashRegister)

type DailyTraffic = {
    day: string
    visitors: number
    page_views: number
    add_to_baskets: number
    checkouts: number
    purchases: number
    revenue: number
}

type PerformanceSummary = {
    days_with_data: number
    first_day: string | null
    last_day: string | null
    visitors: number
    sessions: number
    page_views: number
    pages_per_session: number
    avg_session_duration: number
    bounce_rate: number
    new_visitors: number
    returning_visitors: number
    sessions_desktop: number
    sessions_mobile: number
    sessions_tablet: number
    add_to_baskets: number
    checkouts: number
    purchases: number
    revenue: number
    conversion_rate: number
    average_order_value: number
}

type PerformanceComparison = PerformanceSummary & {
    from: string
    to: string
    label: string | null
    daily: DailyTraffic[]
}

type WebsitePerformance = PerformanceSummary & {
    currency_code: string | null
    conversions_tracked_since: string | null
    comparison: PerformanceComparison | null
    daily: DailyTraffic[]
}

type PerformanceWebsite = {
    name: string
    domain: string
    url: string
    route: routeType
}

type ShareSegment = {
    label: string
    value: number
    previous?: number | null
    percentage: number
    swatchClass: string
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    intervals: Intervals
    settings: Settings
    compare: CompareProp
    website: PerformanceWebsite | null
    performance: WebsitePerformance | null
    search: SearchPerformance | null
    page_speed_summary: PageSpeedSummary | null
    page_speed?: object | null
    groupLinks: { label: string, icon: string, route: routeType }[]
    reportSubscription: { is_subscribed: boolean, route: routeType }
    pageTabs: {
        current: string
        navigation: Navigation
    }
    tabs: {
        current: string
        navigation: Navigation
    }
    webpages?: object | null
    visitors?: object | null
    page_views?: object | null
    journey?: object | null
    journey_order?: object | null
    missing_pages?: object | null
    conversions?: object | null
    search_queries?: object | null
    search_opportunities?: object | null
}>()

const currentPageTab = ref(props.pageTabs.current)

const handlePageTabUpdate = (tabSlug: string) => {
    if (tabSlug === currentPageTab.value) {
        return
    }

    const query = keepCompareQuery(new URLSearchParams({ tab: tabSlug }))

    router.get(`${window.location.pathname}?${query.toString()}`, {}, {
        preserveScroll: true,
        onSuccess: () => currentPageTab.value = tabSlug,
    })
}

const pageTabComponent = computed(() => ({
    visitors: SeoDashboardVisitors,
    page_views: SeoDashboardPageViews,
    journey: SeoDashboardJourney,
    missing_pages: SeoDashboardMissingPages,
} as Record<string, unknown>)[currentPageTab.value])

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => {
    if (tabSlug === currentTab.value) {
        return
    }

    const query = keepCompareQuery(new URLSearchParams({ tab: "overview", table: tabSlug }))

    router.get(`${window.location.pathname}?${query.toString()}`, {}, {
        only: [tabSlug, "queryBuilderProps"],
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => currentTab.value = tabSlug,
    })
}

const tabComponent = computed(() => ({
    webpages: TableWebpagesPerformance,
    conversions: TableWebsiteConversionCustomers,
    search_queries: TableSearchConsoleQueries,
    search_opportunities: TableSearchConsoleQueries,
    page_speed: TableWebpagesPageSpeed,
})[currentTab.value])

const reloadOnly = computed(() => ["intervals", "compare", "performance", "search", currentTab.value])

const compareReloadOnly = computed(() => ["compare", "performance", "search", currentTab.value])

const locale = useLocaleStore()

const isLoadingOnTable = ref(false)
provide("isLoadingOnTable", isLoadingOnTable)

const hasData = computed(() => (props.performance?.days_with_data ?? 0) > 0)

const periodText = computed(() => {
    if (!props.performance?.first_day || !props.performance?.last_day) {
        return ""
    }

    return ctrans(":from to :to, :days days with data", {
        from: formatDay(props.performance.first_day, "mdy"),
        to: formatDay(props.performance.last_day, "mdy"),
        days: locale.number(props.performance.days_with_data),
    })
})

const formatDuration = (totalSeconds: number) => {
    const hours = Math.floor(totalSeconds / 3600)
    const minutes = Math.floor((totalSeconds % 3600) / 60)
    const seconds = totalSeconds % 60

    if (hours > 0) {
        return `${hours}h ${minutes}m`
    }

    if (minutes > 0) {
        return `${minutes}m ${String(seconds).padStart(2, "0")}s`
    }

    return `${seconds}s`
}

const percentageOf = (part: number, whole: number) => whole > 0 ? part / whole * 100 : 0

const formatPercentage = (percentage: number) => `${percentage.toFixed(1)}%`

const comparison = computed(() => props.performance?.comparison ?? null)

const comparisonHasData = computed(() => (comparison.value?.days_with_data ?? 0) > 0)

type Delta = {
    previous: number | null
    unit?: "percent" | "points" | "difference"
    better?: "up" | "down" | "none"
    format?: (value: number) => string
}

const trafficDelta = (key: keyof PerformanceSummary, options: Omit<Delta, "previous"> = {}): Delta | null => comparison.value
    ? { previous: comparison.value[key] as number, ...options }
    : null

const metrics = computed(() => {
    const performance = props.performance

    if (!performance) {
        return []
    }

    return [
        { label: ctrans("Sessions"), value: locale.number(performance.sessions), current: performance.sessions, delta: trafficDelta("sessions", { format: locale.number }) },
        { label: ctrans("Page views"), value: locale.number(performance.page_views), current: performance.page_views, delta: trafficDelta("page_views", { format: locale.number }) },
        { label: ctrans("Pages per session"), value: locale.number(performance.pages_per_session), current: performance.pages_per_session, delta: trafficDelta("pages_per_session", { format: locale.number }) },
        { label: ctrans("Avg. session duration"), value: formatDuration(performance.avg_session_duration), current: performance.avg_session_duration, delta: trafficDelta("avg_session_duration", { format: formatDuration }) },
        { label: ctrans("Visit bounce rate"), value: `${locale.number(performance.bounce_rate)}%`, current: performance.bounce_rate, delta: trafficDelta("bounce_rate", { unit: "points", better: "down", format: (value: number) => `${locale.number(value)}%` }) },
    ]
})

const visitorTypes = computed<ShareSegment[]>(() => {
    const performance = props.performance

    if (!performance) {
        return []
    }

    return [
        { label: ctrans("New"), value: performance.new_visitors, previous: comparison.value?.new_visitors, swatchClass: "bg-[--app-accent]" },
        { label: ctrans("Returning"), value: performance.returning_visitors, previous: comparison.value?.returning_visitors, swatchClass: "bg-[--app-accent-muted]" },
    ].map((segment) => ({ ...segment, percentage: percentageOf(segment.value, performance.visitors) }))
})

const deviceSessions = computed<ShareSegment[]>(() => {
    const performance = props.performance

    if (!performance) {
        return []
    }

    const unclassifiedOf = (summary: PerformanceSummary) => Math.max(0, summary.sessions - summary.sessions_desktop - summary.sessions_mobile - summary.sessions_tablet)
    const compared = comparison.value

    return [
        { label: ctrans("Desktop"), value: performance.sessions_desktop, previous: compared?.sessions_desktop, swatchClass: "bg-[--app-accent]" },
        { label: ctrans("Mobile"), value: performance.sessions_mobile, previous: compared?.sessions_mobile, swatchClass: "bg-[--app-accent-muted]" },
        { label: ctrans("Tablet"), value: performance.sessions_tablet, previous: compared?.sessions_tablet, swatchClass: "bg-gray-500" },
        { label: ctrans("Other"), value: unclassifiedOf(performance), previous: compared ? unclassifiedOf(compared) : null, swatchClass: "bg-gray-300" },
    ].map((segment) => ({ ...segment, percentage: percentageOf(segment.value, performance.sessions) }))
})

const dailyTraffic = computed(() => fillCalendar(props.performance?.daily ?? [], ["visitors", "page_views"]))

const showDailyChart = computed(() => (props.performance?.daily.length ?? 0) > 1)

const dailyChartData = computed(() => {
    const pointRadius = dailyTraffic.value.length > 45 ? 0 : 2

    return {
        labels: dailyTraffic.value.map((record) => formatDay(record.day, "d MMM")),
        datasets: [
            {
                label: ctrans("Visitors"),
                data: dailyTraffic.value.map((record) => record.visitors),
                spanGaps: false,
                borderColor: accentColor(),
                backgroundColor: accentColor(),
                borderWidth: 2,
                pointRadius,
                tension: 0.25,
            },
            {
                label: ctrans("Page views"),
                data: dailyTraffic.value.map((record) => record.page_views),
                spanGaps: false,
                borderColor: "#9ca3af",
                backgroundColor: "#9ca3af",
                borderWidth: 1.5,
                borderDash: [4, 3],
                pointRadius,
                tension: 0.25,
            },
            ...(comparison.value ? [comparedDataset(ctrans("Visitors"), comparison.value.label, comparedSeries(dailyTraffic.value, comparison.value.daily, (record) => record.visitors))] : []),
        ],
    }
})

type ConversionMetricKey = "add_to_baskets" | "checkouts" | "purchases" | "revenue" | "conversion_rate" | "average_order_value"

const formatMoney = (amount: number) => props.performance?.currency_code
    ? String(locale.currencyFormat(props.performance.currency_code, amount))
    : locale.number(amount)

const metricValue = (source: PerformanceSummary, key: ConversionMetricKey) => {
    if (key === "average_order_value") {
        return source.purchases > 0 ? source.revenue / source.purchases : 0
    }

    return source[key]
}

const isTrackedSinceEventStart = (key: ConversionMetricKey) => key !== "add_to_baskets"

/**
 * Checkouts and purchases are recorded only since the conversion tracking began, so a compared
 * period starting before then has no figure to compare them with.
 */
const isComparedBeforeTracking = (key: ConversionMetricKey) => {
    const trackedSince = props.performance?.conversions_tracked_since

    return isTrackedSinceEventStart(key) && !!comparison.value && (!trackedSince || comparison.value.from < trackedSince)
}

const conversionDelta = (key: ConversionMetricKey) => {
    const performance = props.performance
    const compared = comparison.value

    if (!performance || !compared) {
        return null
    }

    return {
        current: metricValue(performance, key),
        previous: metricValue(compared, key),
        unavailable: !comparisonHasData.value || isComparedBeforeTracking(key),
        unit: key === "conversion_rate" ? "points" as const : "percent" as const,
        format: key === "revenue" || key === "average_order_value"
            ? formatMoney
            : key === "conversion_rate" ? (value: number) => `${locale.number(value)}%` : locale.number,
    }
}

const conversionMetrics = computed(() => {
    const performance = props.performance

    if (!performance) {
        return []
    }

    return [
        { key: "add_to_baskets" as const, label: ctrans("Add to basket"), value: locale.number(performance.add_to_baskets) },
        { key: "checkouts" as const, label: ctrans("Checkouts"), value: locale.number(performance.checkouts) },
        { key: "purchases" as const, label: ctrans("Purchases"), value: locale.number(performance.purchases) },
        { key: "revenue" as const, label: ctrans("Revenue"), value: formatMoney(performance.revenue) },
        { key: "conversion_rate" as const, label: ctrans("Conversion rate"), hint: ctrans("Purchases per 100 visitors"), value: `${locale.number(performance.conversion_rate)}%` },
        { key: "average_order_value" as const, label: ctrans("Avg. order value"), value: formatMoney(performance.average_order_value) },
    ]
})

const hasConversions = computed(() => {
    const performance = props.performance

    return !!performance && performance.add_to_baskets + performance.checkouts + performance.purchases > 0
})

const noConversionsText = computed(() => props.performance?.conversions_tracked_since
    ? ctrans("No add to basket, checkout or purchase in this period. Pick a longer interval above to compare with older days.")
    : ctrans("No checkout or purchase has been recorded on this website yet. They are recorded from the storefront as customers add to basket, reach the checkout and submit their order."))

const conversionsTrackedText = computed(() => props.performance?.conversions_tracked_since
    ? ctrans("Checkouts and purchases recorded since :date", { date: formatDay(props.performance.conversions_tracked_since, "mdy") })
    : ctrans("No checkout or purchase recorded yet"))

const dailyConversions = computed(() => fillCalendar(props.performance?.daily ?? [], ["add_to_baskets", "checkouts", "purchases"]))

const conversionChartData = computed(() => {
    const pointRadius = dailyConversions.value.length > 45 ? 0 : 2

    return {
        labels: dailyConversions.value.map((record) => formatDay(record.day, "d MMM")),
        datasets: [
            {
                label: ctrans("Purchases"),
                data: dailyConversions.value.map((record) => record.purchases),
                spanGaps: false,
                borderColor: accentColor(),
                backgroundColor: accentColor(),
                borderWidth: 2,
                pointRadius,
                tension: 0.25,
            },
            {
                label: ctrans("Checkouts"),
                data: dailyConversions.value.map((record) => record.checkouts),
                spanGaps: false,
                borderColor: "#4b5563",
                backgroundColor: "#4b5563",
                borderWidth: 1.5,
                pointRadius,
                tension: 0.25,
            },
            {
                label: ctrans("Add to basket"),
                data: dailyConversions.value.map((record) => record.add_to_baskets),
                spanGaps: false,
                borderColor: "#9ca3af",
                backgroundColor: "#9ca3af",
                borderWidth: 1.5,
                borderDash: [4, 3],
                pointRadius,
                tension: 0.25,
            },
            ...(comparison.value && !isComparedBeforeTracking("purchases") ? [comparedDataset(ctrans("Purchases"), comparison.value.label, comparedSeries(dailyConversions.value, comparison.value.daily, (record) => record.purchases))] : []),
        ],
    }
})

const conversionChartSummary = computed(() => ctrans("Add to basket, checkouts and purchases per day, :from to :to", {
    from: props.performance?.first_day ? formatDay(props.performance.first_day, "mdy") : "",
    to: props.performance?.last_day ? formatDay(props.performance.last_day, "mdy") : "",
}))

const dailyChartSummary = computed(() => ctrans("Visitors and page views per day, :from to :to", {
    from: props.performance?.first_day ? formatDay(props.performance.first_day, "mdy") : "",
    to: props.performance?.last_day ? formatDay(props.performance.last_day, "mdy") : "",
}))
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #other>
            <SeoReportToggle :subscription="reportSubscription" />
            <Link v-for="groupLink in groupLinks" :key="groupLink.route.name" :href="route(groupLink.route.name, groupLink.route.parameters)">
                <Button type="tertiary" :icon="groupLink.icon" :label="groupLink.label" v-tooltip="ctrans('All shops together, at group level')" />
            </Link>
        </template>
    </PageHeading>
    <Tabs :current="currentPageTab" :navigation="pageTabs.navigation" @update:tab="handlePageTabUpdate" />

    <component
        :is="pageTabComponent"
        v-if="currentPageTab !== 'overview'"
        :key="currentPageTab"
        :data="(props as Record<string, any>)[currentPageTab]"
        :tab="currentPageTab" />

    <template v-else>
        <div class="pt-3">
            <DashboardSettings :intervals="intervals" :settings="settings" currentTab="seo" :reloadOnly="reloadOnly">
                <template #actions>
                    <ComparePeriod
                        :compare="compare"
                        :reloadOnly="compareReloadOnly"
                        :note="ctrans('The cards and charts above the tables are compared with this period. Google Search figures are compared over the days Google has sent.')" />
                </template>
            </DashboardSettings>
        </div>

        <section
            :aria-label="ctrans('Website performance')"
            :aria-busy="isLoadingOnTable"
            class="relative mx-4 my-4 rounded-xl bg-white ring-1 ring-gray-200">
            <div v-if="isLoadingOnTable" class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60">
                <LoadingIcon class="text-3xl text-[--app-accent-strong]" />
            </div>

            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 pt-4">
                <p v-if="website" class="flex min-w-0 flex-wrap items-baseline gap-x-2 text-sm">
                    <Link
                        :href="route(website.route.name, website.route.parameters)"
                        class="font-medium text-gray-900 underline-offset-2 hover:underline focus-visible:underline">
                        {{ website.name }}
                    </Link>
                    <a
                        :href="website.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="break-all text-gray-600 underline-offset-2 hover:underline focus-visible:underline">
                        {{ website.domain }}
                    </a>
                </p>
                <span v-if="hasData" class="text-right text-xs text-gray-500">
                    {{ periodText }}
                    <span v-if="comparison" class="block">{{ comparedWithText(comparison) }}</span>
                </span>
            </div>

            <p v-if="!performance" class="px-5 pb-5 pt-3 text-sm text-gray-600">
                {{ ctrans("This website has no traffic records yet. They are built every night from the visits tracked on the storefront.") }}
            </p>

            <p v-else-if="!hasData" class="px-5 pb-5 pt-3 text-sm text-gray-600">
                {{ ctrans("No traffic was recorded in this period. Pick a longer interval above to see older days.") }}
            </p>

            <template v-else>
                <div
                    class="grid grid-cols-1 gap-x-8 gap-y-6 px-5 pb-5 pt-5"
                    :class="{ 'lg:grid-cols-[minmax(0,17rem)_minmax(0,1fr)]': showDailyChart }">
                    <div class="flex flex-col justify-between gap-y-5">
                        <div>
                            <div class="flex flex-wrap items-center gap-x-2">
                                <span class="text-4xl font-semibold tabular-nums tracking-tight text-gray-900">{{ locale.number(performance.visitors) }}</span>
                                <DeltaBadge v-if="comparison" :current="performance.visitors" :previous="comparison.visitors" :unavailable="!comparisonHasData" :label="comparison.label ?? undefined" :format="locale.number" />
                            </div>
                            <div class="mt-1 text-sm text-gray-600">{{ ctrans("Visitors") }}</div>
                            <div class="text-xs text-gray-500">{{ ctrans("unique visitors per day, added up") }}</div>
                        </div>

                        <div>
                            <div class="flex h-2 gap-0.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                                <div
                                    v-for="segment in visitorTypes"
                                    :key="segment.label"
                                    :class="segment.swatchClass"
                                    :style="{ width: `${segment.percentage}%` }" />
                            </div>
                            <dl class="mt-2 space-y-1 text-sm">
                                <div v-for="segment in visitorTypes" :key="segment.label" class="flex items-center gap-2">
                                    <span class="size-2.5 shrink-0 rounded-sm" :class="segment.swatchClass" aria-hidden="true" />
                                    <dt class="text-gray-600">{{ segment.label }}</dt>
                                    <dd class="ml-auto flex items-center gap-1.5 tabular-nums text-gray-900">
                                        <DeltaBadge v-if="comparison && comparisonHasData" :current="segment.value" :previous="segment.previous" :label="comparison.label ?? undefined" :format="locale.number" />
                                        {{ locale.number(segment.value) }}
                                        <span class="inline-block w-12 text-right text-gray-500">{{ formatPercentage(segment.percentage) }}</span>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <div v-if="showDailyChart" class="min-w-0">
                        <div class="h-56 sm:h-64" role="img" :aria-label="dailyChartSummary">
                            <Chart type="line" :data="dailyChartData" :options="dailyChartOptions" class="h-full" />
                        </div>
                    </div>
                </div>

                <dl class="grid grid-cols-2 border-t border-gray-100 sm:grid-cols-3 lg:grid-cols-5">
                    <div
                        v-for="metric in metrics"
                        :key="metric.label"
                        class="min-w-0 px-5 py-4 lg:border-l lg:border-gray-100 lg:first:border-l-0">
                        <dt class="text-xs text-gray-500">{{ metric.label }}</dt>
                        <dd class="mt-1 break-words text-lg font-medium tabular-nums text-gray-900">{{ metric.value }}</dd>
                        <dd v-if="metric.delta" class="mt-0.5">
                            <DeltaBadge
                                :current="metric.current"
                                :previous="metric.delta.previous"
                                :unit="metric.delta.unit"
                                :better="metric.delta.better"
                                :format="metric.delta.format"
                                :unavailable="!comparisonHasData"
                                :label="comparison?.label ?? undefined" />
                        </dd>
                    </div>
                </dl>

                <div class="border-t border-gray-100 px-5 py-4">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                        <h3 class="text-xs font-medium text-gray-700">{{ ctrans("Sessions by device") }}</h3>
                        <span class="text-xs text-gray-500">{{ ctrans(":sessions sessions", { sessions: locale.number(performance.sessions) }) }}</span>
                    </div>
                    <div class="mt-2 flex h-2 gap-0.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                        <div
                            v-for="segment in deviceSessions"
                            :key="segment.label"
                            :class="segment.swatchClass"
                            :style="{ width: `${segment.percentage}%` }" />
                    </div>
                    <dl class="mt-3 grid grid-cols-1 gap-x-8 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div v-for="segment in deviceSessions" :key="segment.label" class="flex items-center gap-2">
                            <span class="size-2.5 shrink-0 rounded-sm" :class="segment.swatchClass" aria-hidden="true" />
                            <dt class="text-gray-600">{{ segment.label }}</dt>
                            <dd class="ml-auto flex items-center gap-1.5 tabular-nums text-gray-900">
                                <DeltaBadge v-if="comparison && comparisonHasData" :current="segment.value" :previous="segment.previous" :label="comparison.label ?? undefined" :format="locale.number" />
                                {{ locale.number(segment.value) }}
                                <span class="inline-block w-12 text-right text-gray-500">{{ formatPercentage(segment.percentage) }}</span>
                            </dd>
                        </div>
                    </dl>
                </div>
            </template>
        </section>

        <section
            v-if="performance && hasData"
            :aria-label="ctrans('Conversions')"
            :aria-busy="isLoadingOnTable"
            class="relative mx-4 mb-4 rounded-xl bg-white ring-1 ring-gray-200">
            <div v-if="isLoadingOnTable" class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60">
                <LoadingIcon class="text-3xl text-[--app-accent-strong]" />
            </div>

            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 pt-4">
                <span class="text-sm font-medium text-gray-900">{{ ctrans("Conversions") }}</span>
                <span class="text-right text-xs text-gray-500">
                    {{ conversionsTrackedText }}
                    <span v-if="comparison && hasConversions" class="block">{{ comparedWithText(comparison) }}</span>
                </span>
            </div>

            <p v-if="!hasConversions" class="px-5 pb-5 pt-3 text-sm text-gray-600">
                {{ noConversionsText }}
            </p>

            <div v-else-if="showDailyChart" class="px-5 pt-4">
                <div class="h-48 sm:h-56" role="img" :aria-label="conversionChartSummary">
                    <Chart type="line" :data="conversionChartData" :options="dailyChartOptions" class="h-full" />
                </div>
            </div>

            <dl v-if="hasConversions" class="mt-4 grid grid-cols-2 border-t border-gray-100 sm:grid-cols-3 lg:grid-cols-6">
                <div
                    v-for="metric in conversionMetrics"
                    :key="metric.key"
                    class="min-w-0 px-5 py-4 lg:border-l lg:border-gray-100 lg:first:border-l-0">
                    <dt class="text-xs text-gray-500" v-tooltip="metric.hint">{{ metric.label }}</dt>
                    <dd class="mt-1 break-words text-lg font-medium tabular-nums text-gray-900">{{ metric.value }}</dd>
                    <dd v-if="conversionDelta(metric.key)" class="mt-0.5">
                        <DeltaBadge v-bind="conversionDelta(metric.key)!" :label="comparison?.label ?? undefined" />
                    </dd>
                </div>
            </dl>
        </section>

        <SeoSearchConsoleCard v-if="search" :search="search" :domain="website?.domain ?? ''" />

        <SeoPageSpeedCard v-if="page_speed_summary" :summary="page_speed_summary" :historyRoute="website?.route ?? null" />

        <section
            v-if="website"
            :aria-label="ctrans('Webpages and search queries')"
            :aria-busy="isLoadingOnTable"
            class="relative mx-4 mb-4 rounded-xl bg-white pb-3 pt-2 ring-1 ring-gray-200">
            <div v-if="isLoadingOnTable" class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60">
                <LoadingIcon class="text-3xl text-[--app-accent-strong]" />
            </div>

            <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />

            <div class="pt-3">
                <component :is="tabComponent" v-if="props[currentTab]" :key="currentTab" :data="props[currentTab]" :tab="currentTab" v-bind="currentTab === 'conversions' ? { currencyCode: performance?.currency_code } : {}" />
            </div>
        </section>
    </template>
</template>
