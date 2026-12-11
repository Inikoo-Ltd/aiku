<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Link } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { coreWebVitalLimits, coreWebVitalRating, formatCoreWebVital, ratingStyles } from "@/Components/DataDisplay/coreWebVitals"
import type { CoreWebVital } from "@/Components/DataDisplay/coreWebVitals"
import type { DeviceVitals, PageSpeedSummary } from "@/Components/Seo/seoCharts"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { routeType } from "@/types/route"

/* Core Web Vitals of a website, from Google (CrUX) or measured in our visitors' browsers (INI-715) */
const props = defineProps<{
    summary: PageSpeedSummary
    historyRoute: routeType | null
}>()

type SpeedSource = "crux" | "visitors"

const speedSource = ref<SpeedSource>(props.summary?.crux ? "crux" : "visitors")

const speedSourceOptions = [
    { label: ctrans("Google"), value: "crux" },
    { label: ctrans("Our visitors"), value: "visitors" },
]

const speedDevices = [
    { key: "phone" as const, label: ctrans("Mobile") },
    { key: "desktop" as const, label: ctrans("Desktop") },
]

const speedMetrics: Array<{ key: CoreWebVital, label: string, description: string }> = [
    { key: "lcp", label: "LCP", description: ctrans("Largest Contentful Paint: how long until the main content shows. Good is 2.5 s or less") },
    { key: "inp", label: "INP", description: ctrans("Interaction to Next Paint: how fast the page reacts to a tap or click. Good is 200 ms or less") },
    { key: "cls", label: "CLS", description: ctrans("Cumulative Layout Shift: how much the page jumps while loading. Good is 0.1 or less") },
]

const speedData = computed(() => props.summary?.[speedSource.value] ?? null)

const speedPeriodText = computed(() => {
    if (speedSource.value === "crux") {
        const crux = props.summary?.crux

        return crux?.period_end
            ? ctrans("Chrome users, 28 days to :date", { date: useFormatTime(`${crux.period_end}T00:00:00`, { formatTime: "mdy" }) })
            : ""
    }

    const visitors = props.summary?.visitors

    return visitors ? ctrans("Measured in visitors' browsers, last :days days", { days: visitors.days }) : ""
})

const deviceVerdict = (vitals: DeviceVitals) => {
    if (!vitals) {
        return null
    }

    const ratings = speedMetrics.map((metric) => coreWebVitalRating(metric.key, vitals[metric.key])).filter((rating) => rating !== null)

    if (!ratings.length) {
        return null
    }

    return ratings.includes("poor") ? "poor" : ratings.includes("needs_improvement") ? "needs_improvement" : "good"
}

// Where a value sits on the good / needs improvement / poor bar: good takes 40%, needs improvement 35%, poor the rest up to twice its limit (INI-731)
const markerAt = (metric: CoreWebVital, value: number | null | undefined) => {
    if (value === null || value === undefined) {
        return null
    }

    const [good, poor] = coreWebVitalLimits[metric]

    if (value <= good) {
        return value / good * 40
    }

    if (value <= poor) {
        return 40 + (value - good) / (poor - good) * 35
    }

    return Math.min(98, 75 + (value - poor) / poor * 25)
}

const verdictPills = {
    good: "bg-green-50 text-green-800 ring-green-600/20",
    needs_improvement: "bg-amber-50 text-amber-800 ring-amber-600/20",
    poor: "bg-red-50 text-red-800 ring-red-600/20",
}

const verdictText = (rating: "good" | "needs_improvement" | "poor") => ({
    good: ctrans("Passes Core Web Vitals"),
    needs_improvement: ctrans("Needs improvement"),
    poor: ctrans("Fails Core Web Vitals"),
})[rating]
</script>

<template>
    <section
        :aria-label="ctrans('Page speed')"
        class="relative mx-4 mb-4 rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 pt-4">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <span class="font-semibold text-gray-900">{{ ctrans("Page speed") }}</span>
                <SegmentedToggle v-model="speedSource" :options="speedSourceOptions" :aria-label="ctrans('Data source')" />
            </div>
            <span v-if="speedPeriodText" class="text-xs text-gray-500">{{ speedPeriodText }}</span>
        </div>

        <p v-if="!speedData" class="px-5 pb-5 pt-3 text-sm text-gray-600">
            {{
                speedSource === "crux"
                    ? ctrans("Google has not reported this website yet. It needs enough Chrome visits over 28 days, and the report is fetched every Tuesday.")
                    : ctrans("Not enough page loads measured in visitors' browsers in the last 28 days.")
            }}
        </p>

        <div v-else class="grid grid-cols-1 gap-4 px-5 pb-5 pt-4 sm:grid-cols-2">
            <div v-for="device in speedDevices" :key="device.key" class="rounded-lg p-4 ring-1 ring-gray-100">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                    <h3 class="text-sm font-semibold text-gray-900">{{ device.label }}</h3>
                    <span
                        v-if="deviceVerdict(speedData.devices[device.key])"
                        class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
                        :class="verdictPills[deviceVerdict(speedData.devices[device.key])!]">
                        <span class="size-2 rounded-full" :class="ratingStyles[deviceVerdict(speedData.devices[device.key])!].dot" aria-hidden="true" />
                        {{ verdictText(deviceVerdict(speedData.devices[device.key])!) }}
                    </span>
                    <span v-else class="text-xs text-gray-500">{{ ctrans("No data") }}</span>
                </div>

                <dl v-if="speedData.devices[device.key]" class="mt-3 space-y-3 text-sm">
                    <div v-for="metric in speedMetrics" :key="metric.key">
                        <div class="flex items-baseline gap-2">
                            <dt class="font-medium text-gray-700" v-tooltip="metric.description">{{ metric.label }}</dt>
                            <dd class="ml-auto flex items-baseline gap-1.5 tabular-nums">
                                <span class="font-semibold text-gray-900">{{ formatCoreWebVital(metric.key, speedData.devices[device.key]?.[metric.key]) }}</span>
                                <span
                                    v-if="coreWebVitalRating(metric.key, speedData.devices[device.key]?.[metric.key])"
                                    class="text-xs"
                                    :class="ratingStyles[coreWebVitalRating(metric.key, speedData.devices[device.key]?.[metric.key])!].text">
                                    {{ ratingStyles[coreWebVitalRating(metric.key, speedData.devices[device.key]?.[metric.key])!].label }}
                                </span>
                            </dd>
                        </div>
                        <div v-if="markerAt(metric.key, speedData.devices[device.key]?.[metric.key]) !== null" class="relative mt-1.5" aria-hidden="true">
                            <div class="flex h-1.5 gap-0.5 overflow-hidden rounded-full">
                                <span class="w-[40%] bg-green-500" />
                                <span class="w-[35%] bg-amber-400" />
                                <span class="flex-1 bg-red-500" />
                            </div>
                            <span class="absolute -top-1 h-3.5 w-1 -translate-x-1/2 rounded-full bg-gray-900 ring-2 ring-white" :style="{ left: `${markerAt(metric.key, speedData.devices[device.key]?.[metric.key])}%` }" />
                        </div>
                    </div>
                </dl>
            </div>
        </div>

        <div class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">
            {{ ctrans("75th percentile of real page loads.") }}
            <Link v-if="historyRoute" :href="route(historyRoute.name, historyRoute.parameters)" class="text-gray-700 underline underline-offset-2 hover:text-gray-900">{{ ctrans("See the weekly history") }}</Link>
        </div>
    </section>
</template>
