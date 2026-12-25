<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 29 Aug 2026 Malaga, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { ref, computed } from "vue"
import InputNumber from "primevue/inputnumber"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import RescueOrderButton from "@/Components/Procurements/RescueOrderButton.vue"
import { type Rescuable } from "@/Components/Procurements/PartnerRescuableSummary.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
    faExclamationTriangle,
    faWallet,
    faWarehouse,
    faStopwatch,
    faLayerGroup,
    faChevronRight,
    faChevronDown,
    faMagic,
    faTrashAlt,
    faCheck,
    faSkullCrossbones,
    faSeedling,
    faShoppingBasket,
    faClipboardList,
    faClock,
    faPoo,
    faBan,
    faTurtle,
    faTag,
} from "@fal"
import ModalAutoFillShoppingList from "@/Components/Procurement/ModalAutoFillShoppingList.vue"

library.add(
    faExclamationTriangle,
    faWallet,
    faWarehouse,
    faStopwatch,
    faLayerGroup,
    faChevronRight,
    faChevronDown,
    faMagic,
    faTrashAlt,
    faCheck,
    faSkullCrossbones,
    faSeedling,
    faShoppingBasket,
    faClipboardList,
    faClock,
    faPoo,
    faBan,
    faTurtle,
    faTag
)

type Tone = "red-deep" | "red" | "orange" | "amber" | "yellow" | "green" | "violet" | "gray"
type PriorityBreakdown = { priority: string, label: string, count: number }
type RankBreakdown = { rank: string, count: number, on_list: number }
type CoverBucket = { bucket: string, label: string, tone: Tone, count: number, on_list: number, on_the_way: number, stock_value: number, ranks: RankBreakdown[] }
type OrderCapacity = {
    partner_capacity: { delivers_to_us_per_30d: number | null, source: "measured" | "estimate", samples: number }
    list: { value: number, lines: number }
    warehouse: { total_locations: number, empty_locations: number, free_ratio: number | null, inbound_open_po_lines: number, partner_share_used: number, partner_share_limit: number }
    blocked: { at_capacity: boolean, warehouse_full: boolean }
}
type LatePurchaseOrder = { id: number, slug: string, reference: string, state: string, days_late: number, no_eta: boolean }

interface ShoppingListRow {
    state: "draft" | "open"
    reference: string
    state_label: string
    lines: number
    value: number
    date: string | null
    url: string
}

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    orgPartner: { id: number, slug: string, name: string, currency: string }
    browseRoute: routeType
    shoppingListRoute: routeType
    canBrowse: boolean
    stats: { open_items_count: number, oldest_item_at: string | null, estimated_total: number, priority_breakdown: PriorityBreakdown[] }
    coverBuckets: CoverBucket[]
    coverTotal: number
    leadTime: { days: number, source: "measured" | "estimate", samples: number }
    leadTimeRoute: routeType
    canEditLeadTime: boolean
    latePurchaseOrders: LatePurchaseOrder[]
    orderCapacity: OrderCapacity
    rescuable: Rescuable
    shoppingListRows: Record<string, ShoppingListRow>
    canPrepareOrder: boolean
}>()

const locale = useLocaleStore()

const leadTimeEstimate = ref<number | null>(props.leadTime.days)
const isSavingLeadTime = ref(false)

function saveLeadTimeEstimate() {
    if (!leadTimeEstimate.value || leadTimeEstimate.value === props.leadTime.days) {
        return
    }
    router.patch(
        route(props.leadTimeRoute.name, props.leadTimeRoute.parameters),
        { lead_time_days: leadTimeEstimate.value },
        {
            preserveScroll: true,
            onStart: () => (isSavingLeadTime.value = true),
            onFinish: () => (isSavingLeadTime.value = false),
        }
    )
}

const tonePalette: Record<Tone, { text: string, soft: string, accent: string, chip: string, hex: string }> = {
    "red-deep": { text: "text-red-800", soft: "bg-red-50", accent: "bg-red-800", chip: "bg-red-100 text-red-800", hex: "#991b1b" },
    red: { text: "text-red-600", soft: "bg-red-50", accent: "bg-red-500", chip: "bg-red-100 text-red-700", hex: "#ef4444" },
    orange: { text: "text-orange-600", soft: "bg-orange-50", accent: "bg-orange-500", chip: "bg-orange-100 text-orange-700", hex: "#f97316" },
    amber: { text: "text-amber-600", soft: "bg-amber-50", accent: "bg-amber-500", chip: "bg-amber-100 text-amber-700", hex: "#f59e0b" },
    yellow: { text: "text-yellow-600", soft: "bg-yellow-50", accent: "bg-yellow-400", chip: "bg-yellow-100 text-yellow-700", hex: "#facc15" },
    green: { text: "text-green-700", soft: "bg-green-50", accent: "bg-green-500", chip: "bg-green-100 text-green-700", hex: "#22c55e" },
    violet: { text: "text-violet-700", soft: "bg-violet-50", accent: "bg-violet-400", chip: "bg-violet-100 text-violet-700", hex: "#a78bfa" },
    gray: { text: "text-gray-600", soft: "bg-gray-100", accent: "bg-gray-300", chip: "bg-gray-100 text-gray-600", hex: "#d1d5db" },
}

const stockCoverOpen = ref(localStorage.getItem("partnerShopping.stockCoverOpen") !== "0")
const toggleStockCover = () => {
    stockCoverOpen.value = !stockCoverOpen.value
    localStorage.setItem("partnerShopping.stockCoverOpen", stockCoverOpen.value ? "1" : "0")
}

const passiveBucketKeys = ["ok", "dead", "never"]
const passiveBucketIcons: Record<string, typeof faCheck> = { ok: faCheck, dead: faSkullCrossbones, never: faSeedling }
const rankClasses: Record<string, string> = { A: "", B: "", C: "", D: "opacity-50", Z: "opacity-50" }

const isPassiveBucket = (bucket: CoverBucket) => passiveBucketKeys.includes(bucket.bucket)
const orderingBuckets = computed(() => props.coverBuckets.filter((bucket) => !isPassiveBucket(bucket)))
const passiveBuckets = computed(() => props.coverBuckets.filter(isPassiveBucket))
const orderingCount = computed(() => orderingBuckets.value.reduce((sum, bucket) => sum + bucket.count, 0))

const coverPercentLabel = (bucket: CoverBucket) => {
    if (!props.coverTotal || !bucket.count) {
        return "0%"
    }
    const percent = (bucket.count / props.coverTotal) * 100
    return percent < 1 ? "<1%" : `${Math.round(percent)}%`
}

const DONUT_CENTER = 90
const DONUT_OUTER_RADIUS = 86
const DONUT_INNER_RADIUS = 56

const donutPoint = (radius: number, angle: number) => `${DONUT_CENTER + radius * Math.cos(angle)} ${DONUT_CENTER + radius * Math.sin(angle)}`

const donutArcPath = (start: number, end: number) => {
    const cappedEnd = Math.min(end, start + Math.PI * 2 - 0.001)
    const largeArc = cappedEnd - start > Math.PI ? 1 : 0
    return [
        `M ${donutPoint(DONUT_OUTER_RADIUS, start)}`,
        `A ${DONUT_OUTER_RADIUS} ${DONUT_OUTER_RADIUS} 0 ${largeArc} 1 ${donutPoint(DONUT_OUTER_RADIUS, cappedEnd)}`,
        `L ${donutPoint(DONUT_INNER_RADIUS, cappedEnd)}`,
        `A ${DONUT_INNER_RADIUS} ${DONUT_INNER_RADIUS} 0 ${largeArc} 0 ${donutPoint(DONUT_INNER_RADIUS, start)}`,
        "Z",
    ].join(" ")
}

const donutSegments = computed(() => {
    if (!props.coverTotal) {
        return []
    }
    let angle = -Math.PI / 2
    return props.coverBuckets
        .filter((bucket) => bucket.count > 0)
        .map((bucket) => {
            const sweep = (bucket.count / props.coverTotal) * Math.PI * 2
            const segment = { bucket, path: donutArcPath(angle, angle + sweep) }
            angle += sweep
            return segment
        })
})

const segmentWidth = (bucket: CoverBucket, part: number) => (bucket.count ? `${Math.max((part / bucket.count) * 100, part ? 1.5 : 0)}%` : "0%")
const shouldNotBeOrdered = (bucket: CoverBucket) => ["ok", "dead"].includes(bucket.bucket) && bucket.on_list > 0
const linesToOrder = (bucket: CoverBucket) => props.rescuable.buckets.find((rescuableBucket) => rescuableBucket.bucket === bucket.bucket)?.order_lines
const reasonRows = computed(() =>
    Object.fromEntries(
        props.rescuable.buckets.map((bucket) => {
            const leftOut = bucket.left_out ?? {}
            return [
                bucket.bucket,
                [
                    { key: "ordered", icon: faCheck, iconClass: "text-green-600", label: ctrans("already ordered"), count: (leftOut.on_draft ?? 0) + (leftOut.coming ?? 0) },
                    { key: "lasts", icon: faClock, iconClass: "text-gray-400", label: ctrans("will last until it arrives"), count: bucket.count - bucket.order_lines },
                    { key: "blocked", icon: faBan, iconClass: "text-red-500", label: ctrans("blocked, never order"), count: leftOut.excluded ?? 0 },
                    { key: "season", icon: faClock, iconClass: "text-gray-400", label: ctrans("seasonal, not the time to order"), count: leftOut.out_of_season ?? 0 },
                    { key: "small", icon: faTurtle, iconClass: "text-gray-400", label: ctrans("sell too little"), count: leftOut.too_small ?? 0 },
                    { key: "price", icon: faTag, iconClass: "text-gray-400", label: ctrans("no price at :partner", { partner: props.orgPartner.name }), count: leftOut.no_price ?? 0 },
                    { key: "dead", icon: faPoo, iconClass: "text-amber-800", label: ctrans("dead, not selling"), count: leftOut.not_selling ?? 0 },
                ].filter((row) => row.count > 0),
            ]
        })
    )
)
const bucketTotals = computed(() => Object.fromEntries(props.coverBuckets.map((bucket) => [bucket.bucket, bucket.count])))
const canAutoFill = (bucket: CoverBucket) => !isPassiveBucket(bucket) && bucket.ranks.some((rank) => rank.count > rank.on_list)
const visibleRanks = (bucket: CoverBucket) => bucket.ranks.filter((rank) => rank.count > 0)

const capacityShare = computed(() => {
    const cap = props.orderCapacity.partner_capacity.delivers_to_us_per_30d
    return cap ? Math.min(props.orderCapacity.list.value / cap, 1) : null
})

const meterTone = (share: number) => (share >= 1 ? "bg-red-500" : share >= 0.8 ? "bg-amber-500" : "bg-green-500")

const usedLocations = computed(() => props.orderCapacity.warehouse.total_locations - props.orderCapacity.warehouse.empty_locations)
const warehouseSegment = (part: number) => `${(part / Math.max(props.orderCapacity.warehouse.total_locations, 1)) * 100}%`
const warehouseLegend = computed(() => [
    { label: ctrans("in use"), value: usedLocations.value, dot: "bg-gray-400" },
    { label: ctrans("inbound PO/SD lines"), value: props.orderCapacity.warehouse.inbound_open_po_lines, dot: "bg-indigo-400" },
    { label: ctrans("on the ongoing PO or sent, not arrived"), value: props.orderCapacity.list.lines, dot: "bg-violet-400" },
])

const bucketRoute = (bucket: string, rank?: string) => `${route(props.browseRoute.name, props.browseRoute.parameters)}?cover=${bucket}${rank ? `&rank=${rank}` : ""}`
const bucketItemsRoute = (bucket: string) => `${route("grp.org.procurement.org_partners.show.shopping.items.index", [route().params.organisation, props.orgPartner.id])}?cover=${bucket}`
const purchaseOrderRoute = (purchaseOrder: LatePurchaseOrder) => route("grp.org.procurement.org_partners.show.purchase-orders.show", [route().params.organisation, props.orgPartner.id, purchaseOrder.slug])

const dashboardReload = { only: ["coverBuckets", "coverTotal", "orderCapacity", "stats"], preserveScroll: true }

const removeMisplaced = (bucket: string) => {
    router.delete(
        route("grp.org.procurement.org_partners.show.shopping.misplaced.destroy", [route().params.organisation, props.orgPartner.id]),
        { data: { bucket }, ...dashboardReload }
    )
}

const autoFillOpen = ref(false)
const autoFillScope = ref<{ bucket: string, rank: string | null, label: string } | null>(null)

const openAutoFill = (bucket: CoverBucket, rank: string | null = null) => {
    autoFillScope.value = { bucket: bucket.bucket, rank, label: rank ? `${bucket.label} · ${rank}` : bucket.label }
    autoFillOpen.value = true
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="mx-4 mt-4 flex flex-col gap-6 pb-8">
        <RescueOrderButton
            v-if="canPrepareOrder"
            inline
            :orgPartnerId="orgPartner.id"
            :partnerName="orgPartner.name"
            :currencyCode="orgPartner.currency"
            :buckets="rescuable.buckets"
            :bucketTotals="bucketTotals"
            isHub
            :onList="{ lines: shoppingListRows.draft?.lines ?? 0, cost: shoppingListRows.draft?.value ?? 0 }" />

        <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="flex flex-col rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                            <FontAwesomeIcon :icon="faWallet" fixed-width aria-hidden="true" />
                        </span>
                        <span class="text-sm font-medium text-gray-600">{{ ctrans("Order budget used") }}</span>
                    </div>
                    <span v-if="orderCapacity.blocked.at_capacity" class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-700">
                        {{ ctrans("at capacity") }}
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap items-baseline gap-x-1.5">
                    <span class="text-2xl font-semibold tabular-nums text-gray-900">{{ locale.currencyFormat(orgPartner.currency, stats.estimated_total) }}</span>
                    <span v-if="orderCapacity.partner_capacity.delivers_to_us_per_30d" class="text-sm tabular-nums text-gray-400">
                        / {{ locale.currencyFormat(orgPartner.currency, orderCapacity.partner_capacity.delivers_to_us_per_30d) }}
                    </span>
                </div>
                <template v-if="capacityShare !== null">
                    <div class="mt-3 flex items-center gap-2">
                        <div class="h-2 grow overflow-hidden rounded-full bg-gray-100">
                            <div class="h-full rounded-full transition-all" :class="meterTone(capacityShare)" :style="{ width: `${capacityShare * 100}%` }" />
                        </div>
                        <span class="w-10 text-right text-xs font-medium tabular-nums text-gray-500">{{ Math.round(capacityShare * 100) }}%</span>
                    </div>
                    <p class="mt-2 text-xs leading-5 text-gray-500">
                        <template v-if="orderCapacity.partner_capacity.source === 'measured'">
                            {{ ctrans("one order cycle of what they historically deliver to us, measured from :n deliveries", { n: orderCapacity.partner_capacity.samples }) }}
                        </template>
                        <template v-else>
                            {{ ctrans("budget = one order cycle (:days days) of what we actually sell of their products", { days: Math.min(leadTime.days + 7, 30) }) }}
                        </template>
                    </p>
                </template>
                <p v-else class="mt-3 text-xs leading-5 text-gray-500">
                    {{ ctrans("No budget: no delivery history and no forecast data yet — the list is uncapped.") }}
                </p>
            </div>

            <div class="flex flex-col rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                            <FontAwesomeIcon :icon="faWarehouse" fixed-width aria-hidden="true" />
                        </span>
                        <span class="text-sm font-medium text-gray-600">{{ ctrans("Warehouse space") }}</span>
                    </div>
                    <span v-if="orderCapacity.blocked.warehouse_full" class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-700">
                        {{ ctrans("full") }}
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap items-baseline gap-x-1.5">
                    <span class="text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(orderCapacity.warehouse.empty_locations) }}</span>
                    <span class="text-sm tabular-nums text-gray-400">/ {{ locale.number(orderCapacity.warehouse.total_locations) }} {{ ctrans("locations free") }}</span>
                </div>
                <div class="mt-3 flex h-2 w-full gap-px overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full bg-gray-400" :style="{ width: warehouseSegment(usedLocations) }" />
                    <div class="h-full bg-indigo-400" :style="{ width: warehouseSegment(orderCapacity.warehouse.inbound_open_po_lines) }" />
                    <div class="h-full bg-violet-400" :style="{ width: warehouseSegment(orderCapacity.list.lines) }" />
                </div>
                <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs tabular-nums text-gray-500">
                    <span v-for="legend in warehouseLegend" :key="legend.label" class="flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full" :class="legend.dot" />
                        <b class="font-medium text-gray-700">{{ locale.number(legend.value) }}</b> {{ legend.label }}
                    </span>
                </div>
                <p class="mt-2 text-xs leading-5 text-gray-500">
                    {{ ctrans("new products from this partner: :used of :limit free slots (their fair share)", { used: orderCapacity.warehouse.partner_share_used, limit: orderCapacity.warehouse.partner_share_limit }) }}
                </p>
            </div>

            <div class="flex flex-col rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                            <FontAwesomeIcon :icon="faStopwatch" fixed-width aria-hidden="true" />
                        </span>
                        <span class="truncate text-sm font-medium text-gray-600">{{ ctrans("Lead time") }} · {{ orgPartner.name }}</span>
                    </div>
                    <span v-if="latePurchaseOrders.length" class="shrink-0 rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-red-700">
                        {{ latePurchaseOrders.length }} {{ ctrans("late") }}
                    </span>
                </div>
                <div class="mt-3 flex flex-wrap items-baseline gap-x-1.5">
                    <span class="text-2xl font-semibold tabular-nums text-gray-900">{{ leadTime.days }}</span>
                    <span class="text-sm text-gray-400">{{ ctrans("days order → booked in") }}</span>
                </div>
                <p class="mt-3 text-xs leading-5 text-gray-500">
                    <template v-if="leadTime.source === 'measured'">
                        {{ ctrans("measured from :samples deliveries", { samples: leadTime.samples }) }}
                    </template>
                    <template v-else>
                        {{ ctrans("estimate until :count of our deliveries from them are booked in", { count: 5 }) }}
                    </template>
                </p>
                <form v-if="leadTime.source === 'estimate' && canEditLeadTime" class="mt-2 flex items-center gap-2" @submit.prevent="saveLeadTimeEstimate">
                    <InputNumber
                        v-model="leadTimeEstimate"
                        :min="1"
                        :max="365"
                        :suffix="' ' + ctrans('days')"
                        :aria-label="ctrans('Estimated lead time in days')"
                        :pt="{ pcInputText: { root: { class: '!w-24 !py-1 text-sm' } } }"
                    />
                    <Button type="tertiary" size="xs" :label="ctrans('Save')" :loading="isSavingLeadTime" :disabled="!leadTimeEstimate || leadTimeEstimate === leadTime.days" @click="saveLeadTimeEstimate">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </form>
                <p v-if="latePurchaseOrders.length" class="mt-1 flex items-center gap-1.5 text-xs text-red-600">
                    <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                    {{ ctrans("worst delay :days days", { days: latePurchaseOrders[0].days_late }) }}
                </p>
                <p class="mt-1 text-xs text-gray-400">{{ ctrans(":total products in their catalogue", { total: locale.number(coverTotal) }) }}</p>
            </div>
        </section>

        <section v-if="canBrowse" class="rounded-r bg-indigo-300/5 border-l-4 border-indigo-500">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                <div>
                    <button type="button" class="flex items-center gap-2 text-sm font-semibold text-gray-800" :aria-expanded="stockCoverOpen" @click="toggleStockCover">
                        <FontAwesomeIcon :icon="faLayerGroup" class="text-gray-400" fixed-width aria-hidden="true" />
                        {{ ctrans("Stock cover") }}
                        <FontAwesomeIcon :icon="faChevronDown" class="text-[10px] text-gray-400 transition-transform" :class="{ '-rotate-90': !stockCoverOpen }" fixed-width aria-hidden="true" />
                    </button>
                    <p class="mt-0.5 text-xs text-gray-500">
                        {{ ctrans(":total products in their catalogue, grouped by how long our stock lasts against a :days day lead time", { total: locale.number(coverTotal), days: leadTime.days }) }}
                    </p>
                </div>
                <Link :href="route(browseRoute.name, browseRoute.parameters)" class="inline-flex items-center gap-1 text-xs font-medium text-gray-700 hover:text-gray-900 hover:underline">
                    {{ ctrans("Browse catalogue") }}
                    <FontAwesomeIcon :icon="faChevronRight" class="text-[10px]" fixed-width aria-hidden="true" />
                </Link>
            </div>

            <div class="flex flex-col gap-3 px-4 py-3">
                <div v-if="donutSegments.length" v-show="stockCoverOpen" class="flex flex-col items-center gap-x-6 gap-y-3 sm:flex-row">
                    <div class="relative h-24 w-24 shrink-0">
                        <svg viewBox="0 0 180 180" class="h-full w-full" role="img" :aria-label="ctrans('Stock cover distribution')">
                            <path
                                v-for="segment in donutSegments"
                                :key="segment.bucket.bucket"
                                v-tooltip="`${segment.bucket.label}: ${locale.number(segment.bucket.count)} (${coverPercentLabel(segment.bucket)})`"
                                :d="segment.path"
                                :fill="tonePalette[segment.bucket.tone].hex"
                                stroke="white"
                                stroke-width="2"
                                class="night:stroke-[var(--tone-canvas)] cursor-pointer transition-opacity hover:opacity-75"
                                @click="router.visit(bucketRoute(segment.bucket.bucket))"
                            />
                        </svg>
                        <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-base font-semibold leading-none tabular-nums text-gray-900">{{ locale.number(coverTotal) }}</span>
                            <span class="mt-0.5 text-[10px] text-gray-500">{{ ctrans("products") }}</span>
                        </div>
                    </div>
                    <div class="grid w-full min-w-0 grow grid-cols-1 gap-x-6 gap-y-0 sm:grid-cols-2 xl:grid-cols-4">
                        <Link
                            v-for="bucket in coverBuckets"
                            :key="bucket.bucket"
                            :href="bucketRoute(bucket.bucket)"
                            class="group flex items-center gap-2 rounded-md px-2 py-0.5 text-xs hover:bg-gray-50"
                        >
                            <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :class="tonePalette[bucket.tone].accent" />
                            <span class="min-w-0 grow truncate font-medium text-gray-700 group-hover:text-gray-900 group-hover:underline">{{ bucket.label }}</span>
                            <span class="shrink-0 font-semibold tabular-nums text-gray-900">{{ locale.number(bucket.count) }}</span>
                            <span class="w-9 shrink-0 text-right tabular-nums text-gray-400">{{ coverPercentLabel(bucket) }}</span>
                        </Link>
                    </div>
                </div>

                <div v-show="stockCoverOpen" class="border-t border-dashed border-indigo-500/30" />

                <div class="">
                    <div class="mb-2 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        {{ ctrans("Needs ordering") }}
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 normal-case tracking-normal tabular-nums text-gray-600">{{ locale.number(orderingCount) }}</span>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
                        <div
                            v-for="bucket in orderingBuckets"
                            :key="bucket.bucket"
                            class="flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white transition hover:border-gray-300 hover:shadow-sm"
                        >
                            <div class="h-1 w-full" :class="tonePalette[bucket.tone].accent" />
                            <div class="flex grow flex-col gap-2.5 p-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <Link
                                            :href="bucketItemsRoute(bucket.bucket)"
                                            class="text-3xl font-semibold leading-none tabular-nums hover:underline"
                                            :class="bucket.count ? tonePalette[bucket.tone].text : 'text-gray-300'"
                                        >
                                            {{ locale.number(bucket.count) }}
                                        </Link>
                                        <Link :href="bucketRoute(bucket.bucket)" class="mt-1.5 block text-xs font-medium leading-4 text-gray-700 hover:text-gray-900 hover:underline">
                                            {{ bucket.label }}
                                        </Link>
                                    </div>
                                    <span
                                        v-if="linesToOrder(bucket)"
                                        v-tooltip="ctrans('What Prepare order adds from this group, the rest sell too little, are already ordered or are set never to order')"
                                        class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums"
                                        :class="tonePalette[bucket.tone].chip"
                                    >
                                        {{ ctrans(":count to order", { count: locale.number(linesToOrder(bucket)!) }) }}
                                    </span>
                                    <span v-else-if="bucket.count && linesToOrder(bucket) === 0" class="shrink-0 rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-semibold text-green-700">
                                        {{ ctrans("nothing to order") }}
                                    </span>
                                </div>

                                <ul v-if="reasonRows[bucket.bucket]?.length" class="space-y-0.5 text-[11px] tabular-nums text-gray-500">
                                    <li v-for="row in reasonRows[bucket.bucket]" :key="row.key" class="flex items-center gap-1.5">
                                        <FontAwesomeIcon :icon="row.icon" :class="row.iconClass" fixed-width aria-hidden="true" />
                                        <span class="min-w-0 truncate">{{ row.label }}</span>
                                        <span class="ml-auto">{{ locale.number(row.count) }}</span>
                                    </li>
                                </ul>
                                <template v-else-if="bucket.on_the_way || bucket.on_list">
                                    <div class="flex h-1.5 w-full gap-px overflow-hidden rounded-full bg-gray-100">
                                        <div v-if="bucket.on_the_way" class="h-full" :class="tonePalette[bucket.tone].accent" :style="{ width: segmentWidth(bucket, bucket.on_the_way) }" />
                                        <div v-if="bucket.on_list" class="h-full opacity-40" :class="tonePalette[bucket.tone].accent" :style="{ width: segmentWidth(bucket, bucket.on_list) }" />
                                    </div>
                                    <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] tabular-nums text-gray-500">
                                        <span v-if="bucket.on_the_way" class="flex items-center gap-1">
                                            <span class="h-1.5 w-1.5 rounded-full" :class="tonePalette[bucket.tone].accent" />
                                            {{ bucket.on_the_way }} {{ ctrans("on the way") }}
                                        </span>
                                        <span v-if="bucket.on_list" class="flex items-center gap-1">
                                            <span class="h-1.5 w-1.5 rounded-full opacity-40" :class="tonePalette[bucket.tone].accent" />
                                            {{ bucket.on_list }} {{ ctrans("on list") }}
                                        </span>
                                    </div>
                                </template>

                                <div class="mt-auto flex flex-wrap items-center gap-1.5 pt-1">
                                    <Link
                                        v-for="rank in visibleRanks(bucket)"
                                        :key="rank.rank"
                                        :href="bucketRoute(bucket.bucket, rank.rank)"
                                        v-tooltip="ctrans(':count ranked :rank, :on_list already on the list', { count: rank.count, rank: rank.rank, on_list: rank.on_list })"
                                        class="rounded-md border border-gray-200 px-1.5 py-0.5 text-[11px] tabular-nums text-gray-600 hover:border-gray-300 hover:bg-gray-50"
                                        :class="rankClasses[rank.rank]"
                                    >
                                        <b class="font-bold text-gray-800">{{ rank.rank }}</b> {{ rank.count }}<span v-if="rank.on_list" class="text-gray-400">/{{ rank.on_list }}</span>
                                    </Link>
                                    <button
                                        v-if="canAutoFill(bucket)"
                                        type="button"
                                        v-tooltip="ctrans('Add to the ongoing PO from this bucket')"
                                        class="ml-auto inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-2 py-0.5 text-[11px] font-medium text-gray-700 hover:bg-gray-50"
                                        @click="openAutoFill(bucket)"
                                    >
                                        <FontAwesomeIcon :icon="faMagic" fixed-width aria-hidden="true" />
                                        {{ ctrans("Auto-fill") }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Not for ordering") }}</div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div
                            v-for="bucket in passiveBuckets"
                            :key="bucket.bucket"
                            class="flex items-center gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2.5 transition hover:border-gray-300 hover:shadow-sm"
                        >
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" :class="[tonePalette[bucket.tone].soft, tonePalette[bucket.tone].text]">
                                <FontAwesomeIcon :icon="passiveBucketIcons[bucket.bucket]" fixed-width aria-hidden="true" />
                            </span>
                            <div class="min-w-0 grow">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <Link :href="bucketItemsRoute(bucket.bucket)" class="text-xl font-semibold leading-none tabular-nums hover:underline" :class="tonePalette[bucket.tone].text">
                                        {{ locale.number(bucket.count) }}
                                    </Link>
                                    <Link :href="bucketRoute(bucket.bucket)" class="text-xs font-medium text-gray-700 hover:text-gray-900 hover:underline">{{ bucket.label }}</Link>
                                    <span v-if="bucket.bucket === 'dead'" class="text-xs tabular-nums text-gray-400">
                                        {{ locale.currencyFormat(orgPartner.currency, bucket.stock_value) }}
                                    </span>
                                </div>
                                <div v-if="visibleRanks(bucket).length || shouldNotBeOrdered(bucket)" class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] tabular-nums text-gray-500">
                                    <Link
                                        v-for="rank in visibleRanks(bucket)"
                                        :key="rank.rank"
                                        :href="bucketRoute(bucket.bucket, rank.rank)"
                                        class="hover:underline"
                                        :class="rankClasses[rank.rank]"
                                    >
                                        <b class="font-bold text-gray-700">{{ rank.rank }}</b> {{ rank.count }}
                                    </Link>
                                    <span
                                        v-if="shouldNotBeOrdered(bucket)"
                                        v-tooltip="ctrans('On the ongoing PO but not short of stock')"
                                        class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 font-medium text-red-700"
                                    >
                                        <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                                        {{ bucket.on_list }} {{ ctrans("on list") }}
                                        <button type="button" class="ml-0.5 inline-flex items-center gap-1 rounded border border-red-300 px-1 text-[10px] hover:bg-red-100" @click="removeMisplaced(bucket.bucket)">
                                            <FontAwesomeIcon :icon="faTrashAlt" fixed-width aria-hidden="true" />
                                            {{ ctrans("remove") }}
                                        </button>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="latePurchaseOrders.length" class="max-w-3xl">
            <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                <FontAwesomeIcon :icon="faExclamationTriangle" class="text-red-500" fixed-width aria-hidden="true" />
                {{ ctrans("Late from this partner") }}
                <span class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-red-700">{{ latePurchaseOrders.length }}</span>
            </h3>
            <ul class="mt-3 divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <li v-for="purchaseOrder in latePurchaseOrders" :key="purchaseOrder.id" class="flex items-center justify-between gap-3 px-4 py-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600">
                            <FontAwesomeIcon :icon="faClock" fixed-width aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <Link class="text-sm font-semibold text-gray-900 hover:underline" :href="purchaseOrderRoute(purchaseOrder)">
                                {{ purchaseOrder.reference }}
                            </Link>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                                <span class="capitalize">{{ purchaseOrder.state }}</span>
                                <span v-if="purchaseOrder.no_eta" class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium text-gray-500">{{ ctrans("no delivery date given") }}</span>
                            </div>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums" :class="purchaseOrder.days_late > 14 ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700'">
                        {{ ctrans(":days days late", { days: purchaseOrder.days_late }) }}
                    </span>
                </li>
            </ul>
        </section>
    </div>

    <ModalAutoFillShoppingList
        v-model="autoFillOpen"
        :orgPartnerId="orgPartner.id"
        :currency="orgPartner.currency"
        :bucket="autoFillScope?.bucket"
        :rank="autoFillScope?.rank"
        :scopeLabel="autoFillScope?.label"
    />
</template>
