<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { routeType } from "@/types/route"
import { faExternalLink, faFlask, faPlay, faStop, faTrophy } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faExternalLink, faFlask, faPlay, faStop, faTrophy)

type Variant = {
    id: number
    code: string
    label: string
    is_control: boolean
    traffic_percent: number
    source_title: string | null
    source_url: string | null
}

type VariantResult = {
    variant_id: number
    code: string
    label: string
    is_control: boolean
    visitors: number
    new_visitors: number
    bounce_rate: number | null
    pages_per_visit: number | null
    clicks_per_visitor: number | null
    registrations: number
    registrations_per_100: number | null
    new_visitors_30_days_ago: number
    first_orders_30_days: number
    first_orders_30_days_per_100: number | null
    new_visitors_60_days_ago: number
    first_orders_60_days: number
    first_orders_60_days_per_100: number | null
    lcp_p75_ms: number | null
    lcp_samples: number
    top_blocks: { block: string, clicks: number }[]
}

type DeviceResult = {
    device: string
    variants: VariantResult[]
    verdict: {
        status: "not_started" | "collecting" | "winner" | "no_difference"
        winner_code: string | null
        days_running: number
        days_left: number
        new_visitors_needed: number
        z_scores: Record<string, number | null>
    }
}

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    test: {
        id: number
        name: string
        state: "draft" | "running" | "stopped"
        state_label: string
        device_scope: string
        minimum_days: number
        minimum_new_visitors_per_variant: number
        started_at: string | null
        stopped_at: string | null
        winner_variant_id: number | null
        webpage: { title: string, url: string | null }
        variants: Variant[]
    }
    devices: { value: string, label: string }[]
    results: Record<string, DeviceResult> | null
    canEdit: boolean
    startRoute: routeType
    stopRoute: routeType
}>()

const device = ref("all")
const current = computed<DeviceResult | null>(() => props.results?.[device.value] ?? null)

const deviceOptions = computed(() => props.devices)

const actionError = ref<string | null>(null)
const isBusy = ref(false)

const start = () => {
    actionError.value = null
    router.patch(route(props.startRoute.name, props.startRoute.parameters), {}, {
        preserveScroll: true,
        onStart: () => isBusy.value = true,
        onFinish: () => isBusy.value = false,
        onError: (errors) => actionError.value = Object.values(errors).join(" "),
    })
}

const isStopping = ref(false)
const winnerVariantId = ref<number | null>(null)
const winnerOptions = computed(() => props.test.variants.map((variant) => ({ value: variant.id, label: `${variant.code.toUpperCase()}: ${variant.label}` })))

const openStop = () => {
    const suggested = current.value?.verdict.winner_code
    winnerVariantId.value = props.test.variants.find((variant) => variant.code === suggested)?.id ?? null
    isStopping.value = true
}

const stop = () => {
    actionError.value = null
    router.patch(route(props.stopRoute.name, props.stopRoute.parameters), { winner_variant_id: winnerVariantId.value }, {
        preserveScroll: true,
        onStart: () => isBusy.value = true,
        onFinish: () => isBusy.value = false,
        onSuccess: () => isStopping.value = false,
        onError: (errors) => actionError.value = Object.values(errors).join(" "),
    })
}

type Metric = {
    key: keyof VariantResult
    label: string
    format: (value: any, variant: VariantResult) => string
    higherIsBetter: boolean | null
    note?: (variant: VariantResult) => string | null
}

const formatNumber = (value: number | null) => value === null ? "-" : value.toLocaleString()
const formatPercent = (value: number | null) => value === null ? "-" : `${value.toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 })}`

const metrics: Metric[] = [
    { key: "visitors", label: ctrans("Visitors"), format: formatNumber, higherIsBetter: null },
    { key: "new_visitors", label: ctrans("New visitors"), format: formatNumber, higherIsBetter: null },
    { key: "registrations_per_100", label: ctrans("Sign-ups per 100 new visitors"), format: formatPercent, higherIsBetter: true, note: (variant) => `${variant.registrations.toLocaleString()} / ${variant.new_visitors.toLocaleString()}` },
    { key: "first_orders_30_days_per_100", label: ctrans("First orders within 30 days, per 100"), format: formatPercent, higherIsBetter: true, note: (variant) => ctrans(":orders of :visitors seen 30+ days ago", { orders: variant.first_orders_30_days, visitors: variant.new_visitors_30_days_ago }) },
    { key: "first_orders_60_days_per_100", label: ctrans("First orders within 60 days, per 100"), format: formatPercent, higherIsBetter: true, note: (variant) => ctrans(":orders of :visitors seen 60+ days ago", { orders: variant.first_orders_60_days, visitors: variant.new_visitors_60_days_ago }) },
    { key: "bounce_rate", label: ctrans("Bounce rate %"), format: formatPercent, higherIsBetter: false },
    { key: "pages_per_visit", label: ctrans("Pages per visit"), format: (value) => value === null ? "-" : value.toFixed(2), higherIsBetter: true },
    { key: "clicks_per_visitor", label: ctrans("Clicks on the page per visitor"), format: (value) => value === null ? "-" : value.toFixed(2), higherIsBetter: true },
    { key: "lcp_p75_ms", label: ctrans("Main content shown after (75% of visits)"), format: (value) => value === null ? "-" : `${(value / 1000).toFixed(1)} s`, higherIsBetter: false, note: (variant) => variant.lcp_samples ? ctrans(":count measurements", { count: variant.lcp_samples }) : null },
]

const bestCode = (metric: Metric): string | null => {
    if (metric.higherIsBetter === null || !current.value) {
        return null
    }
    const values = current.value.variants.filter((variant) => variant[metric.key] !== null)
    if (values.length < 2) {
        return null
    }
    const sorted = [...values].sort((a, b) => (Number(a[metric.key]) - Number(b[metric.key])) * (metric.higherIsBetter ? -1 : 1))
    return Number(sorted[0][metric.key]) === Number(sorted[1][metric.key]) ? null : sorted[0].code
}

const verdictText = computed(() => {
    const verdict = current.value?.verdict
    if (!verdict) {
        return null
    }
    if (verdict.status === "collecting" && props.test.state === "stopped") {
        return ctrans("Stopped before there was enough data to call a winner.")
    }
    if (verdict.status === "collecting") {
        const parts = []
        if (verdict.days_left > 0) {
            parts.push(ctrans(":days more days", { days: verdict.days_left }))
        }
        if (verdict.new_visitors_needed > 0) {
            parts.push(ctrans(":count more new visitors in the smallest version", { count: verdict.new_visitors_needed.toLocaleString() }))
        }
        return ctrans("Too early to call. Keep it running: :parts.", { parts: parts.join(", ") })
    }
    if (verdict.status === "winner" && verdict.winner_code) {
        const winner = current.value?.variants.find((variant) => variant.code === verdict.winner_code)
        return ctrans("Version :code (:label) brings clearly more sign-ups per 100 new visitors (95% confidence).", { code: verdict.winner_code.toUpperCase(), label: winner?.label ?? "" })
    }
    if (verdict.status === "no_difference") {
        return ctrans("No clear difference in sign-ups between the versions yet. Running longer only helps if the gap is real.")
    }
    return null
})

const verdictClass = computed(() => ({
    collecting: "border-amber-200 bg-amber-50 text-amber-800",
    winner: "border-green-200 bg-green-50 text-green-800",
    no_difference: "border-gray-200 bg-gray-50 text-gray-700",
    not_started: "border-gray-200 bg-gray-50 text-gray-700",
}[current.value?.verdict.status ?? "not_started"]))

const blockLabel = (block: string) => {
    const [position, type] = block.split(":")
    return `${Number(position) + 1}. ${type}`
}

const stateClass: Record<string, string> = {
    draft: "border-gray-200 bg-gray-50 text-gray-600",
    running: "border-green-200 bg-green-50 text-green-700",
    stopped: "border-gray-200 bg-white text-gray-500",
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="canEdit" #other>
            <Button v-if="test.state === 'draft'" type="tertiary" icon="fal fa-play" :label="ctrans('Start test')" :loading="isBusy" @click="start" />
            <Button v-if="test.state === 'running'" type="tertiary" icon="fal fa-stop" :label="ctrans('Stop test')" :loading="isBusy" @click="openStop" />
        </template>
    </PageHeading>

    <div class="flex flex-col gap-5 p-4 text-sm text-gray-700">
        <p v-if="actionError" class="rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">{{ actionError }}</p>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
            <span class="inline-flex rounded border px-1.5 py-0.5 text-xs" :class="stateClass[test.state]">{{ test.state_label }}</span>
            <span>
                <span class="text-gray-500">{{ ctrans("Page") }}</span>
                <a v-if="test.webpage.url" :href="test.webpage.url" target="_blank" class="ml-1.5 font-medium hover:underline">{{ test.webpage.title }} <FontAwesomeIcon :icon="faExternalLink" class="text-xs text-gray-400" /></a>
                <span v-else class="ml-1.5 font-medium">{{ test.webpage.title }}</span>
            </span>
            <span><span class="text-gray-500">{{ ctrans("Devices") }}</span> <span class="ml-1.5 font-medium">{{ test.device_scope }}</span></span>
            <span v-if="test.started_at"><span class="text-gray-500">{{ ctrans("Started") }}</span> <span class="ml-1.5 font-medium tabular-nums">{{ useFormatTime(test.started_at) }}</span></span>
            <span v-if="test.stopped_at"><span class="text-gray-500">{{ ctrans("Stopped") }}</span> <span class="ml-1.5 font-medium tabular-nums">{{ useFormatTime(test.stopped_at) }}</span></span>
            <span><span class="text-gray-500">{{ ctrans("Minimum") }}</span> <span class="ml-1.5 font-medium tabular-nums">{{ ctrans(":days days, :count new visitors per version", { days: test.minimum_days, count: test.minimum_new_visitors_per_variant }) }}</span></span>
        </div>

        <div class="grid gap-2" :style="{ gridTemplateColumns: `repeat(${test.variants.length}, minmax(0, 1fr))` }">
            <div v-for="variant in test.variants" :key="variant.id" class="rounded border border-gray-200 px-3 py-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-semibold">{{ variant.code.toUpperCase() }} · {{ variant.label }}</span>
                    <span class="text-xs tabular-nums text-gray-500">{{ variant.traffic_percent }}%</span>
                </div>
                <div class="mt-0.5 flex items-center gap-1 text-xs text-gray-500">
                    <FontAwesomeIcon v-if="test.winner_variant_id === variant.id" :icon="faTrophy" class="text-green-600" />
                    <span v-if="variant.is_control">{{ ctrans("The page as it is") }}</span>
                    <a v-else-if="variant.source_url" :href="variant.source_url" target="_blank" class="hover:underline">{{ variant.source_title }} <FontAwesomeIcon :icon="faExternalLink" class="text-gray-400" /></a>
                </div>
            </div>
        </div>

        <div v-if="test.state === 'draft'" class="rounded border border-gray-200 bg-gray-50 px-3 py-2 text-gray-600">
            {{ ctrans("Not started. Starting the test tells Cloudflare to split logged-out visitors of this page between the versions; logged-in customers and search engines keep seeing the current page.") }}
        </div>

        <template v-if="current">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <SegmentedToggle v-model="device" :options="deviceOptions" :ariaLabel="ctrans('Devices')" />
            </div>

            <div v-if="verdictText" class="rounded border px-3 py-2" :class="verdictClass">{{ verdictText }}</div>

            <div class="overflow-hidden rounded border border-gray-200">
                <div class="grid border-b border-gray-200 bg-gray-50 text-xs text-gray-600" :style="{ gridTemplateColumns: `minmax(14rem, 1.4fr) repeat(${current.variants.length}, minmax(7rem, 1fr))` }">
                    <div class="whitespace-nowrap px-3 py-2"></div>
                    <div v-for="variant in current.variants" :key="variant.code" class="whitespace-nowrap px-3 py-2 text-right font-semibold">
                        {{ variant.code.toUpperCase() }} · {{ variant.label }}
                    </div>
                </div>
                <div v-for="metric in metrics" :key="metric.key" class="grid border-b border-gray-100 last:border-b-0" :style="{ gridTemplateColumns: `minmax(14rem, 1.4fr) repeat(${current.variants.length}, minmax(7rem, 1fr))` }">
                    <div class="px-3 py-2 text-gray-500">{{ metric.label }}</div>
                    <div v-for="variant in current.variants" :key="variant.code" class="px-3 py-2 text-right">
                        <div class="tabular-nums font-medium" :class="bestCode(metric) === variant.code ? 'text-green-700' : 'text-gray-700'">
                            {{ metric.format(variant[metric.key], variant) }}
                        </div>
                        <div v-if="metric.note && metric.note(variant)" class="text-xs tabular-nums text-gray-500">{{ metric.note(variant) }}</div>
                    </div>
                </div>
            </div>

            <div class="grid gap-3" :style="{ gridTemplateColumns: `repeat(${current.variants.length}, minmax(0, 1fr))` }">
                <div v-for="variant in current.variants" :key="variant.code" class="rounded border border-gray-200 px-3 py-2">
                    <div class="text-xs text-gray-600">{{ ctrans("Most clicked blocks") }} · {{ variant.code.toUpperCase() }}</div>
                    <ul v-if="variant.top_blocks.length" class="mt-1 flex flex-col gap-0.5">
                        <li v-for="block in variant.top_blocks" :key="block.block" class="flex justify-between gap-2 text-xs">
                            <span class="truncate">{{ blockLabel(block.block) }}</span>
                            <span class="tabular-nums text-gray-500">{{ block.clicks.toLocaleString() }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-1 text-xs text-gray-500">{{ ctrans("No clicks recorded yet") }}</p>
                </div>
            </div>

            <p class="text-xs text-gray-500">
                {{ ctrans("Only logged-out visitors of this page count, once each, in the version they first saw. Sign-ups count within 30 days of that first visit. First orders count only visitors seen at least 30 or 60 days ago, so those figures fill in after the test.") }}
            </p>
        </template>
    </div>

    <Dialog v-model:visible="isStopping" modal :header="ctrans('Stop test')" :style="{ width: '28rem' }">
        <div class="flex flex-col gap-3 text-sm">
            <p class="text-gray-600">{{ ctrans("Every visitor sees the current page again. Choose the winner if you are going to keep it; the results stay here.") }}</p>
            <Select v-model="winnerVariantId" :options="winnerOptions" optionLabel="label" optionValue="value" :placeholder="ctrans('No winner')" showClear />
            <p v-if="actionError" class="text-xs text-red-500">{{ actionError }}</p>
            <Button type="tertiary" full icon="fal fa-stop" :label="ctrans('Stop test')" :loading="isBusy" @click="stop" />
        </div>
    </Dialog>
</template>
