<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 26 Jul 2026 14:10:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, defineAsyncComponent, inject, onUnmounted, ref, watch } from "vue"
import { onClickOutside, useEventListener } from "@vueuse/core"
import { Link } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle } from "@fal"
import { faSpinnerThird } from "@fad"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ctrans } from "@/Composables/useTrans"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { RouteParams } from "@/types/route-params"
import axios from "axios"
import Image from "@common/Components/Image.vue"
import Modal from "@/Components/Utils/Modal.vue"
import PureMultiplePriceCurrency from "@/Components/Pure/PureMultiplePriceCurrency.vue"
import EffectiveCostBreakdownPopover from "@/Components/Masters/EffectiveCostBreakdownPopover.vue"
import CompetitorPriceRange from "@/Components/Masters/CompetitorPriceRange.vue"
import { useForm, router } from "@inertiajs/vue3"
import { faPencil, faSave, faLink } from "@fal"
library.add(faExclamationTriangle, faSpinnerThird, faPencil, faSave)

const PartnerPricesTable = defineAsyncComponent(() => import("@/Components/Masters/PartnerPricesTable.vue"))

interface CurrencyValue {
    value: string | number | null
    independent?: boolean
}

interface MasterProductPricing {
    id: number
    slug: string
    code: string
    master_family_code?: string | null
    master_family_slug?: string | null
    master_department_slug?: string | null
    name: string
    units: number
    unit: string | null
    effective_cost: string | number | null
    effective_cost_breakdown?: { flagged: boolean, trade_units: any[] } | null
    competitor_prices?: { competitor: string, competitor_slug: string, retail: boolean, price: number | null, difference: number | null, url: string | null }[]
    image_thumbnail: object | null
    trade_units_label: string | null
    price: string | number | null
    rrp: string | number | null
    currency_code: string
    units_review: string | null
    price_review: string | null
    price_outlier: { times: number, reason: string } | null
    master_prices: Record<string, CurrencyValue>
    master_rrps: Record<string, CurrencyValue>
    is_dropship?: boolean
    used_in: number
    favourites: number
    price_rebels: number
    stock_min: number | null
    stock_max: number | null
    orgs_out_of_stock: number
    orgs_with_stock: number
    stock_by_org: { code: string, qty: number }[]
    sales: string | number | null
    sold: number
    customers: number
    sales_ly: string | number | null
    price_tip: { id: number, label: string, reason: string } | null
    price_tip_note: string | null
    partner_pricing?: PartnerPricingRow | null
}

interface PartnerPricingPartner {
    org_partner_id: number
    code: string
    name: string
    currency_code: string
    currency_symbol: string
    from_base_rate: number
    shop_currencies: string[]
}

interface PartnerPricingMeta {
    seller_code: string
    rates_from_base: Record<string, number>
    base_currency: { code: string, symbol: string }
    partner_discount: number
    partners: PartnerPricingPartner[]
}

interface PartnerPricingRow {
    list_price: number
    cost: number | null
    overhead?: number
    prices: Record<string, number | null>
    sibling: {
        id: number
        code: string
        master_shop: string
        units: number
        master_prices: Record<string, CurrencyValue> | null
        master_rrps: Record<string, CurrencyValue> | null
        currencies: Record<string, { is_major?: boolean }>
        costs: Record<string, number | null> | null
        update_route: { name: string, parameters: Record<string, string | number> }
    } | null
}

interface SalesFigures {
    sales: string | number | null
    sold: number
    customers: number
    sales_ly: string | number | null
}

const props = defineProps<{
    data: object
    tab?: string
    majorCurrencies?: string[]
    pricingCurrencies?: Record<string, any>
    masterProductCategoryId?: number
    bulkEditField?: 'master_prices' | 'master_rrps' | null
    pricingCostRates?: Record<string, number | null>
    partnerPricingMeta?: PartnerPricingMeta | null
}>()

const partnerEditingId = ref<number | null>(null)
const partnerEditing = computed(() =>
    (((props.data as any)?.data ?? []) as MasterProductPricing[]).find(row => row.id === partnerEditingId.value) ?? null
)

const partnerDefaultPrice = (row: PartnerPricingRow, partner: PartnerPricingPartner): number =>
    Math.round(row.list_price * (1 - (props.partnerPricingMeta?.partner_discount ?? 0)) * partner.from_base_rate * 100) / 100

const partnerPaid = (row: PartnerPricingRow, partner: PartnerPricingPartner): number =>
    row.prices[partner.org_partner_id] ?? partnerDefaultPrice(row, partner)

const partnerSellerMargin = (row: PartnerPricingRow, partner: PartnerPricingPartner): string => {
    const paidInBase = partnerPaid(row, partner) / (partner.from_base_rate || 1)
    if (row.cost === null || !paidInBase) {
        return ''
    }

    return Math.round(((paidInBase - row.cost) / paidInBase) * 100) + '%'
}

const partnerIsAboveList = (row: PartnerPricingRow, partner: PartnerPricingPartner): boolean =>
    row.prices[partner.org_partner_id] != null && partnerPaid(row, partner) / (partner.from_base_rate || 1) > row.list_price + 0.005

const siblingMajors = (row: PartnerPricingRow): string[] =>
    Object.entries(row.sibling?.currencies ?? {}).filter(([, rate]) => rate.is_major).map(([code]) => code)

const siblingMinors = (row: PartnerPricingRow): string[] =>
    Object.entries(row.sibling?.currencies ?? {}).filter(([, rate]) => !rate.is_major).map(([code]) => code)

const siblingPartnerCost = (row: PartnerPricingRow, code: string): number | null => {
    const rate = props.partnerPricingMeta?.rates_from_base?.[code]
    const paidByPartners = (props.partnerPricingMeta?.partners ?? [])
        .filter(partner => rate && partner.shop_currencies?.includes(code))
        .map(partner => partnerPaid(row, partner) / (partner.from_base_rate || 1) * rate!)

    return paidByPartners.length ? Math.max(...paidByPartners) : (row.sibling?.costs?.[code] ?? null)
}

const siblingPriceMargin = (row: PartnerPricingRow, code: string): string => {
    const price = Number(row.sibling?.master_prices?.[code]?.value ?? 0)
    const cost = siblingPartnerCost(row, code)
    if (!price || cost === null) {
        return ''
    }

    return Math.round(((price - cost) / price) * 100) + '%'
}

const siblingRrpMargin = (row: PartnerPricingRow, code: string): string => {
    const price = Number(row.sibling?.master_prices?.[code]?.value ?? 0)
    const rrp = Number(row.sibling?.master_rrps?.[code]?.value ?? 0)
    if (!price || !rrp) {
        return ''
    }

    return Math.round(((rrp - price) / rrp) * 100) + '%'
}

const emits = defineEmits<{
    (e: 'selectedRow', value: Record<string, boolean>): void
    (e: 'bulkEditHandled'): void
}>()

// Modal editing a row's prices or rrps with the same component as EditMasterProduct.
// In bulk mode the same values apply to every selected product (RRP entered per unit,
// scaled by each product's own units server side; independent entries never touched).
const editingProduct = ref<MasterProductPricing | null>(null)
const editingField = ref<'master_prices' | 'master_rrps'>('master_prices')
const editForm = ref<any>(null)
const bulkMode = ref(false)
const selectedIds = ref<Record<string, boolean>>({})

const compSelectedIds = computed(() =>
    Object.keys(selectedIds.value).filter(key => selectedIds.value[key]).map(Number)
)

// Selection survives pagination but props.data only holds the current page, so every
// row seen is cached: bulk edit must judge "all same" over the whole selection, not
// just the rows that happen to be visible when the modal opens.
const rowCache = ref<Record<number, MasterProductPricing>>({})

watch(() => (props.data as any)?.data, (rows: MasterProductPricing[] | undefined) => {
    for (const row of rows ?? []) {
        rowCache.value[row.id] = row
    }
}, { immediate: true, deep: false })

const isDropship = computed(() => !!((props.data as any)?.data?.[0]?.is_dropship))

// Cascade progress tracked at table level so it survives closing the modal
// (and several products can cascade at the same time, each on its own row)
const cascadeByAsset = ref<Record<number, { state: string, type?: string, done: number, total: number, doneAt?: string }>>({})
const subscribedAssetIds = ref<Set<number>>(new Set())

const subscribeCascade = (masterAssetId: number) => {
    if (!window.Echo || !masterAssetId || subscribedAssetIds.value.has(masterAssetId)) {
        return
    }

    window.Echo.private(`grp.master-asset.${masterAssetId}`)
        .listen('.prices-cascade-progress', (event: { state: string, type?: string, done: number, total: number }) => {
            cascadeByAsset.value[masterAssetId] = {
                ...event,
                doneAt: event.state === 'done' ? new Date().toLocaleString() : undefined,
            }
        })
    subscribedAssetIds.value.add(masterAssetId)
}

onUnmounted(() => {
    if (window.Echo) {
        subscribedAssetIds.value.forEach(masterAssetId => window.Echo.leave(`grp.master-asset.${masterAssetId}`))
    }
})

const cascadeFor = (masterProduct: MasterProductPricing, field: 'price' | 'rrp') => {
    const progress = cascadeByAsset.value[masterProduct.id]

    if (!progress || (progress.type && progress.type !== 'both' && progress.type !== field)) {
        return null
    }

    return progress
}

const openEdit = (masterProduct: MasterProductPricing, field: 'master_prices' | 'master_rrps') => {
    bulkMode.value = false
    editingProduct.value = masterProduct
    editingField.value = field
    editForm.value = useForm({
        [field]: JSON.parse(JSON.stringify(masterProduct[field] ?? {})),
    })
    subscribeCascade(masterProduct.id)
}

const bulkPrefilled = ref(false)
const bulkCounterpart = ref<Record<string, CurrencyValue> | null>(null)
const bulkEffectiveCost = ref<number | null>(null)

// Effective cost (group currency) converted to every currency via the page-provided rates
const costsFor = (effectiveCost: string | number | null): Record<string, number | null> | null => {
    const cost = Number(effectiveCost ?? 0)
    if (!cost || !props.pricingCostRates) {
        return null
    }

    return Object.fromEntries(
        Object.entries(props.pricingCostRates).map(([code, rate]) => [
            code,
            rate ? Math.round(cost * Number(rate) * 100) / 100 : null,
        ])
    )
}

// The page-head buttons trigger bulk editing from outside the table
watch(() => props.bulkEditField, (field) => {
    if (field) {
        openBulkEdit(field)
        emits('bulkEditHandled')
    }
})

const canonicalRecord = (record: Record<string, CurrencyValue> | undefined): string =>
    JSON.stringify(
        Object.keys(record ?? {}).sort().map(code => [code, Number(record![code]?.value ?? 0), !!record![code]?.independent])
    )

const openBulkEdit = (field: 'master_prices' | 'master_rrps') => {
    if (!compSelectedIds.value.length) {
        return
    }

    const rows = compSelectedIds.value
        .map(id => rowCache.value[id])
        .filter((row): row is MasterProductPricing => !!row)

    // Prefill (and the shared margin context below) only when the cache covers the
    // entire selection AND every selected product already shares the exact same
    // values (and units, for the per-unit rrp) — otherwise start blank so values
    // shown never misrepresent off-screen rows.
    const selectionFullyKnown = rows.length === compSelectedIds.value.length

    const firstRecord = canonicalRecord(rows[0]?.[field])
    const allSame = selectionFullyKnown
        && rows.length > 0
        && rows.every(row => canonicalRecord(row[field]) === firstRecord)
        && (field !== 'master_rrps' || isDropship.value || rows.every(row => Number(row.units) === Number(rows[0].units)))

    let prefill: Record<string, CurrencyValue> = {}
    if (allSame) {
        prefill = JSON.parse(JSON.stringify(rows[0][field] ?? {}))
        if (field === 'master_rrps' && !isDropship.value && Number(rows[0].units) > 0) {
            const units = Number(rows[0].units)
            // enough per-unit decimals that saving the untouched prefill (× units
            // server side) reproduces the stored outer value instead of drifting it
            const factor = units > 1 ? Math.pow(10, Math.min(6, 2 + Math.ceil(Math.log10(units)))) : 100
            for (const code of Object.keys(prefill)) {
                if (prefill[code]?.value != null) {
                    prefill[code].value = Math.round(Number(prefill[code].value) / units * factor) / factor
                }
            }
        }
    }

    // Margin impact needs the other field's values — only meaningful when they
    // are identical across the whole selection
    const otherField = field === 'master_prices' ? 'master_rrps' : 'master_prices'
    const firstOther = canonicalRecord(rows[0]?.[otherField])
    bulkCounterpart.value = selectionFullyKnown && rows.every(row => canonicalRecord(row[otherField]) === firstOther)
        ? (rows[0]?.[otherField] ?? null)
        : null

    bulkEffectiveCost.value = selectionFullyKnown && rows.length && rows.every(row => Number(row.effective_cost ?? 0) === Number(rows[0].effective_cost ?? 0))
        ? Number(rows[0].effective_cost ?? 0) || null
        : null

    bulkPrefilled.value = allSame
    bulkMode.value = true
    editingProduct.value = null
    editingField.value = field
    editForm.value = useForm({
        ids: compSelectedIds.value,
        rrp_per_unit: !isDropship.value,
        [field]: prefill,
    })
}

const explainingTip = ref<MasterProductPricing | null>(null)

const MAX_TRADE_UNITS_INLINE = 3
const tradeUnitsOf = (masterProduct: MasterProductPricing): string[] => (masterProduct.trade_units_label ?? '').split(', ').filter(Boolean)
const showingTradeUnits = ref<MasterProductPricing | null>(null)
const givingFeedback = ref(false)
const dismissForm = useForm({ dismissed_reason: '' })

const tipPanel = ref<HTMLElement | null>(null)
const tipPanelPosition = ref({ top: 0, left: 0 })
const TIP_PANEL_WIDTH = 380

const openExplain = (masterProduct: MasterProductPricing, event: Event) => {
    if (explainingTip.value?.id === masterProduct.id) {
        closeExplain()
        return
    }
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
    tipPanelPosition.value = {
        top: rect.bottom + 6,
        left: Math.max(8, Math.min(rect.right - TIP_PANEL_WIDTH, window.innerWidth - TIP_PANEL_WIDTH - 8)),
    }
    dismissForm.reset()
    dismissForm.clearErrors()
    givingFeedback.value = false
    explainingTip.value = masterProduct
}

const closeExplain = () => {
    explainingTip.value = null
}

onClickOutside(tipPanel, closeExplain, { ignore: ['.price-tip-trigger'] })
useEventListener('keydown', (event: KeyboardEvent) => event.key === 'Escape' && closeExplain())
useEventListener('scroll', closeExplain, { capture: true, passive: true })

const submitDismiss = () => {
    dismissForm.patch(route('grp.models.master_asset_price_tip.dismiss', { masterAssetPriceTip: explainingTip.value!.price_tip!.id }), {
        preserveScroll: true,
        onSuccess: () => {
            closeExplain()
            router.reload({ only: ['pricing'] })
        },
    })
}

const closeEdit = () => {
    editingProduct.value = null
    editForm.value = null
    bulkMode.value = false
}

const submitEdit = () => {
    if (!editForm.value) {
        return
    }

    if (bulkMode.value) {
        const bulkIds: number[] = [...(editForm.value.ids ?? [])]

        editForm.value.patch(route('grp.models.master_asset.prices.bulk_update'), {
            preserveScroll: true,
            onSuccess: () => {
                bulkIds.forEach(masterAssetId => subscribeCascade(masterAssetId))
                closeEdit()
                router.reload({ only: ['pricing'] })
            },
        })

        return
    }

    if (!editingProduct.value) {
        return
    }

    editForm.value.patch(route('grp.models.master_asset.prices.update', { masterAsset: editingProduct.value.id }), {
        preserveScroll: true,
        onSuccess: () => router.reload({ only: ['pricing'] }),
    })
}

const majorSet = computed(() => new Set(props.majorCurrencies ?? []))

const independentMinors = (record: Record<string, CurrencyValue> | undefined) =>
    Object.entries(record ?? {})
        .filter(([code, entry]) => !majorSet.value.has(code) && entry?.independent)
        .map(([code]) => code)
        .sort()

const derivedMinors = (record: Record<string, CurrencyValue> | undefined) =>
    Object.entries(record ?? {})
        .filter(([code, entry]) => !majorSet.value.has(code) && !entry?.independent)
        .map(([code]) => code)
        .sort()

const expandedMinors = ref<Record<string, boolean>>({})

const toggleMinors = (key: string) => {
    expandedMinors.value[key] = !expandedMinors.value[key]
}

// Sales interval: last 12 months comes precomputed with the page, others fetched on demand
const salesInterval = ref<'month' | 'quarter' | 'year'>('year')
const salesOverrides = ref<Record<number, SalesFigures>>({})
const isLoadingSales = ref(false)

const intervalLabels: Record<string, string> = {
    month: ctrans('Last month'),
    quarter: ctrans('Last quarter'),
    year: ctrans('Last 12 months'),
}

const salesFor = (masterProduct: MasterProductPricing): SalesFigures =>
    salesInterval.value === 'year'
        ? masterProduct
        : (salesOverrides.value[masterProduct.id] ?? { sales: null, sold: 0, customers: 0, sales_ly: null })

const salesDelta = (figures: SalesFigures): number | null => {
    const current = Number(figures.sales ?? 0)
    const previous = Number(figures.sales_ly ?? 0)

    if (previous <= 0) {
        return null
    }

    return Math.round(((current - previous) / previous) * 100)
}

const rowIds = computed(() => (((props.data as any)?.data ?? []) as MasterProductPricing[]).map(row => row.id))

const nextInterval: Record<string, 'month' | 'quarter' | 'year'> = {
    year: 'quarter',
    quarter: 'month',
    month: 'year',
}

const cycleInterval = async () => {
    const interval = nextInterval[salesInterval.value]

    if (interval === 'year') {
        salesInterval.value = interval

        return
    }

    isLoadingSales.value = true
    try {
        const { data } = await axios.post(
            props.masterProductCategoryId
                ? route('grp.json.master_product_category.pricing_sales', { masterProductCategory: props.masterProductCategoryId })
                : route('grp.json.master_shop.pricing_sales', { masterShop: (route().params as RouteParams).masterShop }),
            {
                interval: interval,
                ids: rowIds.value,
            }
        )
        salesOverrides.value = data ?? {}
        salesInterval.value = interval
    } finally {
        isLoadingSales.value = false
    }
}

const locale = inject("locale", aikuLocaleStructure)

// HELP-5221: our price or RRP per unit in group currency, next to what competitors sell the same item for
const ourPerUnit = (masterProduct: MasterProductPricing, field: "master_prices" | "master_rrps") => {
    const outer = Number(masterProduct[field]?.[masterProduct.currency_code]?.value ?? 0)
    return outer ? outer / (Number(masterProduct.units) || 1) : null
}

const productRoute = (masterProduct: MasterProductPricing) => {
    return route("grp.masters.master_shops.show.master_products.show", {
        masterShop: (route().params as RouteParams).masterShop,
        masterProduct: masterProduct.slug,
    })
}

const familyPricingRoute = (masterProduct: MasterProductPricing) =>
    route("grp.masters.master_shops.show.master_departments.show.master_families.show.master_products.index", {
        masterShop: (route().params as RouteParams).masterShop,
        masterDepartment: masterProduct.master_department_slug,
        masterFamily: masterProduct.master_family_slug,
        tab: "pricing",
    })

const formatMoney = (value: string | number | null, currencyCode: string) => {
    if (value == null) {
        return "-"
    }

    return locale.currencyFormat(currencyCode, Number(value))
}

// DB stores RRP per outer; the UI shows RRP per unit, except dropshipping, which resells whole outers
const formatRrpPerUnit = (value: string | number | null, currencyCode: string, units: number) => {
    if (isDropship.value) {
        units = 1
    }

    if (value == null) {
        return "-"
    }

    return locale.currencyFormat(currencyCode, units > 0 ? Number(value) / units : Number(value))
}

const stockByOrgTooltip = (masterProduct: MasterProductPricing): string =>
    (masterProduct.stock_by_org ?? [])
        .map(orgStock => `${orgStock.code}: ${locale.number(Math.floor(Number(orgStock.qty)))}`)
        .join(' · ')

const priceMarginPct = (masterProduct: MasterProductPricing, code: string, priceChangePct = 0): string | null => {
    const cost  = costsFor(masterProduct.effective_cost)?.[code] ?? null
    const price = Number(masterProduct.master_prices?.[code]?.value ?? 0) * (1 + priceChangePct / 100)

    if (!cost || !price) {
        return null
    }

    return Math.round(((price - cost) / price) * 100) + '%'
}

const priceWarning = (masterProduct: MasterProductPricing): string | null => {
    const warnings = []
    if (masterProduct.price_review) {
        warnings.push(ctrans('The composition changed after this price was set, review the price and save it'))
    }
    if (masterProduct.price_outlier) {
        warnings.push(masterProduct.price_outlier.reason)
    }

    return warnings.length ? warnings.join('. ') : null
}

const marginPct = (masterProduct: MasterProductPricing, code: string): string | null => {
    const price = Number(masterProduct.master_prices?.[code]?.value ?? 0)
    const rrp   = Number(masterProduct.master_rrps?.[code]?.value ?? 0)

    if (!price || !rrp) {
        return null
    }

    return Math.round(((rrp - price) / rrp) * 100) + '%'
}
</script>

<template>
    <Table :resource="data" :name="tab" class="master-products-pricing-table mt-5" :isCheckBox="true" :useTopPagination="true" :stickyHeader="true"
        @onSelectRow="(items: Record<string, boolean>) => { selectedIds = items; emits('selectedRow', items) }">
        <template #cell(code)="{ item: masterProduct }">
            <Link :href="productRoute(masterProduct)" class="primaryLink whitespace-nowrap">
                {{ masterProduct.code }}
            </Link>
            <FontAwesomeIcon
                v-if="masterProduct.units_review"
                :icon="faExclamationTriangle"
                class="ml-1 text-amber-500"
                v-tooltip="ctrans('Units mismatch detected (:bucket) — per-unit prices may be wrong', { bucket: masterProduct.units_review })"
                fixed-width
                aria-hidden="true"
            />
        </template>

        <template #cell(master_family_code)="{ item: masterProduct }">
            <Link v-if="masterProduct.master_family_slug && masterProduct.master_department_slug"
                :href="familyPricingRoute(masterProduct)" class="secondaryLink">
                {{ masterProduct.master_family_code }}
            </Link>
            <span v-else>{{ masterProduct.master_family_code }}</span>
        </template>

        <template #cell(name)="{ item: masterProduct }">
            <div class="flex items-start gap-x-2">
                <Image
                    v-if="masterProduct.image_thumbnail"
                    :src="masterProduct.image_thumbnail"
                    class="mt-0.5 w-9 aspect-square shrink-0 rounded overflow-hidden shadow"
                />
                <div class="flex flex-col gap-y-0.5">
                <span class="font-medium">
                    {{ masterProduct.name }}
                    <span class="ml-1 text-xs font-normal text-gray-400">{{ ctrans('In :n shops', { n: `${masterProduct.used_in ?? 0}` }) }}</span>
                    <span
                        v-if="masterProduct.trade_units_label"
                        class="ml-1 whitespace-nowrap rounded border border-emerald-300 px-1 py-px text-xs font-normal text-emerald-700 tabular-nums"
                        v-tooltip="ctrans('Trade units')"
                    >
                        <button
                            v-if="tradeUnitsOf(masterProduct).length > MAX_TRADE_UNITS_INLINE"
                            type="button"
                            class="underline decoration-dotted underline-offset-2 hover:text-emerald-900"
                            @click="showingTradeUnits = masterProduct"
                        >
                            {{ ctrans(':n different trade units', { n: `${tradeUnitsOf(masterProduct).length}` }) }}
                        </button>
                        <template v-else>{{ masterProduct.trade_units_label }}</template>
                        <span class="text-gray-600">| {{ locale.number(masterProduct.units) }} {{ masterProduct.unit }}</span>
                    </span>
                </span>

                <span class="text-xs text-gray-500 tabular-nums">
                    <button
                        type="button"
                        class="underline decoration-dotted underline-offset-2 hover:text-gray-700"
                        v-tooltip="ctrans('Click to change interval')"
                        :disabled="isLoadingSales"
                        @click="cycleInterval"
                    >{{ intervalLabels[salesInterval] }}</button>:
                    <template v-if="isLoadingSales">
                        <FontAwesomeIcon icon="fad fa-spinner-third" class="animate-spin" fixed-width aria-hidden="true" />
                    </template>
                    <template v-else>
                        <span class="font-medium text-gray-700">{{ formatMoney(salesFor(masterProduct).sales ?? 0, masterProduct.currency_code) }}</span>
                        · {{ locale.number(salesFor(masterProduct).sold ?? 0) }} {{ ctrans('sold') }}
                        · {{ locale.number(salesFor(masterProduct).customers ?? 0) }} {{ ctrans('customers') }}
                        <span
                            v-if="salesDelta(salesFor(masterProduct)) !== null"
                            class="ml-1 font-medium"
                            :class="salesDelta(salesFor(masterProduct))! >= 0 ? 'text-green-600' : 'text-red-600'"
                            v-tooltip="ctrans('vs same period a year earlier')"
                        >
                            {{ salesDelta(salesFor(masterProduct))! >= 0 ? '+' : '' }}{{ salesDelta(salesFor(masterProduct)) }}%
                            {{ salesDelta(salesFor(masterProduct))! >= 0 ? '▲' : '▼' }}
                        </span>
                    </template>
                </span>

                <span class="text-xs text-gray-500 tabular-nums">
                    <span v-if="masterProduct.orgs_with_stock" v-tooltip="stockByOrgTooltip(masterProduct)">
                        {{ ctrans('Stock') }}
                        <span class="font-medium text-gray-700">
                            <template v-if="masterProduct.stock_min === masterProduct.stock_max">{{ locale.number(masterProduct.stock_min ?? 0) }}</template>
                            <template v-else>{{ locale.number(masterProduct.stock_min ?? 0) }}–{{ locale.number(masterProduct.stock_max ?? 0) }}</template>
                        </span>
                    </span>
                    <span v-if="masterProduct.orgs_out_of_stock" class="font-medium text-red-600" v-tooltip="stockByOrgTooltip(masterProduct)">
                        <template v-if="masterProduct.orgs_with_stock">· </template>{{ ctrans(':n Org no stock', { n: `${masterProduct.orgs_out_of_stock}` }) }}
                    </span>
                    <template v-if="masterProduct.favourites">
                        · ❤ {{ locale.number(masterProduct.favourites) }}
                    </template>
                    <span v-if="masterProduct.price_rebels" class="text-amber-600">
                        · {{ masterProduct.price_rebels }} {{ ctrans('price rebels') }}
                    </span>
                </span>
                </div>
            </div>
        </template>

        <template #cell(effective_cost)="{ item: masterProduct }">
            <EffectiveCostBreakdownPopover
                :breakdown="masterProduct.effective_cost_breakdown"
                :rate="pricingCostRates?.[masterProduct.currency_code] ?? null"
                :currency-code="masterProduct.currency_code"
                :price="masterProduct.master_prices?.[masterProduct.currency_code]?.value ?? masterProduct.price"
                :product-code="masterProduct.code"
            >
                <div v-if="majorCurrencies?.length" class="flex flex-col items-end gap-y-0.5 tabular-nums">
                    <span v-for="code in majorCurrencies" :key="code" class="whitespace-nowrap">
                        {{ formatMoney(costsFor(masterProduct.effective_cost)?.[code] ?? null, code) }}
                    </span>
                </div>
                <span v-else class="whitespace-nowrap tabular-nums">
                    {{ formatMoney(costsFor(masterProduct.effective_cost)?.[masterProduct.currency_code] ?? null, masterProduct.currency_code) }}
                </span>
                <FontAwesomeIcon v-if="masterProduct.effective_cost_breakdown?.flagged" :icon="faExclamationTriangle" class="ml-1 text-amber-500" fixed-width aria-hidden="true" />
            </EffectiveCostBreakdownPopover>
            <div
                v-if="masterProduct.partner_pricing?.overhead"
                class="whitespace-nowrap text-right text-xs tabular-nums text-gray-400"
                v-tooltip="ctrans('Overhead estimate, not in the cost: a rough share of Aromatics running costs per unit made (staff time not on products, building, energy, ads, software)')"
            >
                +{{ formatMoney(costsFor(masterProduct.partner_pricing.overhead)?.[majorCurrencies?.[0] ?? masterProduct.currency_code] ?? null, majorCurrencies?.[0] ?? masterProduct.currency_code) }} {{ ctrans('overhead') }}
            </div>
        </template>

        <template #cell(price)="{ item: masterProduct }">
            <div v-if="majorCurrencies?.length" class="grid grid-cols-[auto_auto_auto] justify-end gap-x-3 gap-y-0.5">
                <template v-for="(code, index) in majorCurrencies" :key="code">
                    <span class="flex items-center justify-end gap-x-1.5 self-center">
                        <template v-if="index === 0">
                            <span v-if="cascadeFor(masterProduct, 'price')" class="whitespace-nowrap text-xs tabular-nums" v-tooltip="cascadeFor(masterProduct, 'price')!.doneAt ? ctrans('Websites updated at :time', { time: cascadeFor(masterProduct, 'price')!.doneAt! }) : ''" :class="cascadeFor(masterProduct, 'price')!.state === 'done' ? 'text-green-600' : 'text-gray-500'">
                                <template v-if="cascadeFor(masterProduct, 'price')!.state !== 'done'">
                                    <FontAwesomeIcon icon="fad fa-spinner-third" class="animate-spin" fixed-width aria-hidden="true" />
                                    {{ cascadeFor(masterProduct, 'price')!.done }}/{{ cascadeFor(masterProduct, 'price')!.total }}
                                </template>
                                <template v-else>✓</template>
                            </span>
                            <FontAwesomeIcon
                                v-if="priceWarning(masterProduct)"
                                :icon="faExclamationTriangle"
                                class="text-red-500"
                                v-tooltip="priceWarning(masterProduct)"
                                fixed-width
                                aria-hidden="true"
                            />
                            <button
                                type="button"
                                class="text-sm text-gray-400 hover:text-[var(--app-accent)]"
                                v-tooltip="ctrans('Edit prices')"
                                @click="openEdit(masterProduct, 'master_prices')"
                            >
                                <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </span>
                    <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ priceMarginPct(masterProduct, code) ?? '' }}</span>
                    <span class="tabular-nums text-right" :class="{ 'font-semibold text-red-600': priceWarning(masterProduct) }">{{ formatMoney(masterProduct.master_prices?.[code]?.value ?? null, code) }}</span>
                </template>
                <template v-for="code in independentMinors(masterProduct.master_prices)" :key="code">
                    <span />
                    <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ priceMarginPct(masterProduct, code) ?? '' }}</span>
                    <span class="tabular-nums text-right text-green-600" v-tooltip="ctrans('Independent price')">
                        {{ formatMoney(masterProduct.master_prices?.[code]?.value ?? null, code) }}
                    </span>
                </template>
                <button
                    v-if="derivedMinors(masterProduct.master_prices).length"
                    type="button"
                    class="col-span-3 text-right text-xs text-gray-400 hover:text-gray-600"
                    @click="toggleMinors(`${masterProduct.id}-price`)"
                >
                    {{ ctrans('Minor currencies') }} ({{ derivedMinors(masterProduct.master_prices).length }})
                </button>
                <template v-if="expandedMinors[`${masterProduct.id}-price`]">
                    <template v-for="code in derivedMinors(masterProduct.master_prices)" :key="code">
                        <span />
                        <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ priceMarginPct(masterProduct, code) ?? '' }}</span>
                        <span class="tabular-nums text-right text-gray-400">
                            {{ formatMoney(masterProduct.master_prices?.[code]?.value ?? null, code) }}
                        </span>
                    </template>
                </template>
            </div>
            <span v-else class="tabular-nums">{{ formatMoney(masterProduct.price, masterProduct.currency_code) }}</span>
        </template>

        <template #cell(partner_prices)="{ item: masterProduct }">
            <div v-if="masterProduct.partner_pricing && partnerPricingMeta" class="flex items-start gap-x-2">
                <button type="button" class="text-sm text-gray-400 hover:text-[var(--app-accent)]" v-tooltip="ctrans('Edit partner prices')" @click="partnerEditingId = masterProduct.id">
                    <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                </button>
                <div class="grid grid-cols-[auto_auto_auto_auto] items-center gap-x-2 gap-y-0.5 whitespace-nowrap">
                    <template v-for="partner in partnerPricingMeta.partners" :key="partner.org_partner_id">
                        <span class="text-xs font-semibold text-gray-500">{{ partner.code }}</span>
                        <span class="text-right text-xs tabular-nums text-gray-400" v-tooltip="ctrans(':seller margin', { seller: partnerPricingMeta.seller_code })">{{ partnerSellerMargin(masterProduct.partner_pricing, partner) }}</span>
                        <span class="text-right tabular-nums" :class="masterProduct.partner_pricing.prices[partner.org_partner_id] == null ? 'text-gray-400' : ''">
                            {{ formatMoney(partnerPaid(masterProduct.partner_pricing, partner), partner.currency_code) }}
                        </span>
                        <FontAwesomeIcon
                            v-if="masterProduct.partner_pricing.prices[partner.org_partner_id] == null"
                            :icon="faLink"
                            class="text-xs text-[var(--app-accent)]"
                            v-tooltip="ctrans('Not a custom amount: Price / Outer less :discount%', { discount: Math.round(partnerPricingMeta.partner_discount * 100) })"
                            fixed-width
                            aria-hidden="true"
                        />
                        <FontAwesomeIcon
                            v-else-if="partnerIsAboveList(masterProduct.partner_pricing, partner)"
                            :icon="faExclamationTriangle"
                            class="text-xs text-amber-500"
                            v-tooltip="ctrans('Higher than Price / Outer. Default: :default', { default: formatMoney(partnerDefaultPrice(masterProduct.partner_pricing, partner), partner.currency_code) })"
                            fixed-width
                            aria-hidden="true"
                        />
                        <span v-else />
                    </template>
                </div>
            </div>
        </template>

        <template #cell(sibling_price)="{ item: masterProduct }">
            <div v-if="masterProduct.partner_pricing?.sibling" class="flex items-start gap-x-2">
                <button type="button" class="text-sm text-gray-400 hover:text-[var(--app-accent)]" v-tooltip="ctrans('Edit :code in :class', { code: masterProduct.partner_pricing.sibling.code, class: masterProduct.partner_pricing.sibling.master_shop })" @click="partnerEditingId = masterProduct.id">
                    <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                </button>
                <div class="grid grid-cols-[auto_auto_auto] items-center gap-x-2 gap-y-0.5 whitespace-nowrap">
                    <template v-for="code in siblingMajors(masterProduct.partner_pricing)" :key="code">
                        <span class="text-xs font-semibold text-gray-500">{{ code }}</span>
                        <span class="text-right text-xs tabular-nums text-gray-400" v-tooltip="ctrans('Partner margin over what it pays :seller', { seller: partnerPricingMeta?.seller_code ?? '' })">{{ siblingPriceMargin(masterProduct.partner_pricing, code) }}</span>
                        <span class="text-right tabular-nums">{{ formatMoney(masterProduct.partner_pricing.sibling.master_prices?.[code]?.value ?? null, code) }}</span>
                    </template>
                    <button v-if="siblingMinors(masterProduct.partner_pricing).length" type="button" class="col-span-3 text-left text-xs text-gray-400 hover:text-gray-600" @click="toggleMinors(`${masterProduct.id}-sibling-price`)">
                        {{ ctrans('Minor currencies') }} ({{ siblingMinors(masterProduct.partner_pricing).length }})
                    </button>
                    <template v-if="expandedMinors[`${masterProduct.id}-sibling-price`]">
                        <template v-for="code in siblingMinors(masterProduct.partner_pricing)" :key="code">
                            <span class="text-xs text-gray-400">{{ code }}</span>
                            <span />
                            <span class="text-right tabular-nums text-gray-400">{{ formatMoney(masterProduct.partner_pricing.sibling.master_prices?.[code]?.value ?? null, code) }}</span>
                        </template>
                    </template>
                </div>
            </div>
            <span v-else-if="masterProduct.partner_pricing" class="text-xs text-gray-400">{{ ctrans('No sibling') }}</span>
        </template>

        <template #cell(sibling_rrp)="{ item: masterProduct }">
            <div v-if="masterProduct.partner_pricing?.sibling" class="flex items-start gap-x-2">
                <button type="button" class="text-sm text-gray-400 hover:text-[var(--app-accent)]" v-tooltip="ctrans('Edit :code in :class', { code: masterProduct.partner_pricing.sibling.code, class: masterProduct.partner_pricing.sibling.master_shop })" @click="partnerEditingId = masterProduct.id">
                    <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                </button>
                <div class="grid grid-cols-[auto_auto_auto] items-center gap-x-2 gap-y-0.5 whitespace-nowrap">
                    <template v-for="code in siblingMajors(masterProduct.partner_pricing)" :key="code">
                        <span class="text-xs font-semibold text-gray-500">{{ code }}</span>
                        <span class="text-right text-xs tabular-nums text-gray-400">{{ siblingRrpMargin(masterProduct.partner_pricing, code) }}</span>
                        <span class="text-right tabular-nums">{{ formatRrpPerUnit(masterProduct.partner_pricing.sibling.master_rrps?.[code]?.value ?? null, code, masterProduct.partner_pricing.sibling.units) }}</span>
                    </template>
                    <button v-if="siblingMinors(masterProduct.partner_pricing).length" type="button" class="col-span-3 text-left text-xs text-gray-400 hover:text-gray-600" @click="toggleMinors(`${masterProduct.id}-sibling-rrp`)">
                        {{ ctrans('Minor currencies') }} ({{ siblingMinors(masterProduct.partner_pricing).length }})
                    </button>
                    <template v-if="expandedMinors[`${masterProduct.id}-sibling-rrp`]">
                        <template v-for="code in siblingMinors(masterProduct.partner_pricing)" :key="code">
                            <span class="text-xs text-gray-400">{{ code }}</span>
                            <span />
                            <span class="text-right tabular-nums text-gray-400">{{ formatRrpPerUnit(masterProduct.partner_pricing.sibling.master_rrps?.[code]?.value ?? null, code, masterProduct.partner_pricing.sibling.units) }}</span>
                        </template>
                    </template>
                </div>
            </div>
            <span v-else-if="masterProduct.partner_pricing" class="text-xs text-gray-400">{{ ctrans('No sibling') }}</span>
        </template>

        <template #cell(price_tip)="{ item: masterProduct }">
            <button
                v-if="masterProduct.price_tip"
                type="button"
                class="price-tip-trigger ml-auto block w-36 rounded border border-amber-300 px-1.5 py-0.5 text-right text-xs font-medium text-amber-700 hover:bg-amber-50"
                v-tooltip="ctrans('Worth a look: see why')"
                @click="openExplain(masterProduct, $event)"
            >
                {{ masterProduct.price_tip.label }}
            </button>
            <div v-else-if="masterProduct.price_tip_note" class="ml-auto w-36 text-right text-xs text-gray-400">
                {{ masterProduct.price_tip_note }}
            </div>
            <CompetitorPriceRange
                v-if="masterProduct.competitor_prices?.length"
                class="mt-1"
                :prices="masterProduct.competitor_prices"
                :currency-code="masterProduct.currency_code"
                :our-price="ourPerUnit(masterProduct, 'master_prices')"
                :our-rrp="ourPerUnit(masterProduct, 'master_rrps')"
                :competitors-url="`${productRoute(masterProduct)}?tab=competitors`"
            />
        </template>

        <template #cell(rrp)="{ item: masterProduct }">
            <div v-if="majorCurrencies?.length" class="grid grid-cols-[auto_auto_auto] justify-end gap-x-3 gap-y-0.5">
                <template v-for="(code, index) in majorCurrencies" :key="code">
                    <span class="flex items-center justify-end gap-x-1.5 self-center">
                        <template v-if="index === 0">
                            <span v-if="cascadeFor(masterProduct, 'rrp')" class="whitespace-nowrap text-xs tabular-nums" v-tooltip="cascadeFor(masterProduct, 'rrp')!.doneAt ? ctrans('Websites updated at :time', { time: cascadeFor(masterProduct, 'rrp')!.doneAt! }) : ''" :class="cascadeFor(masterProduct, 'rrp')!.state === 'done' ? 'text-green-600' : 'text-gray-500'">
                                <template v-if="cascadeFor(masterProduct, 'rrp')!.state !== 'done'">
                                    <FontAwesomeIcon icon="fad fa-spinner-third" class="animate-spin" fixed-width aria-hidden="true" />
                                    {{ cascadeFor(masterProduct, 'rrp')!.done }}/{{ cascadeFor(masterProduct, 'rrp')!.total }}
                                </template>
                                <template v-else>✓</template>
                            </span>
                            <button
                                type="button"
                                class="text-sm text-gray-400 hover:text-[var(--app-accent)]"
                                v-tooltip="ctrans('Edit RRPs')"
                                @click="openEdit(masterProduct, 'master_rrps')"
                            >
                                <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </span>
                    <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ marginPct(masterProduct, code) ?? '' }}</span>
                    <span class="tabular-nums text-right">{{ formatRrpPerUnit(masterProduct.master_rrps?.[code]?.value ?? null, code, masterProduct.units) }}</span>
                </template>
                <template v-for="code in independentMinors(masterProduct.master_rrps)" :key="code">
                    <span />
                    <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ marginPct(masterProduct, code) ?? '' }}</span>
                    <span class="tabular-nums text-right text-green-600" v-tooltip="ctrans('Independent price')">
                        {{ formatRrpPerUnit(masterProduct.master_rrps?.[code]?.value ?? null, code, masterProduct.units) }}
                    </span>
                </template>
                <button
                    v-if="derivedMinors(masterProduct.master_rrps).length"
                    type="button"
                    class="col-span-3 text-right text-xs text-gray-400 hover:text-gray-600"
                    @click="toggleMinors(`${masterProduct.id}-rrp`)"
                >
                    {{ ctrans('Minor currencies') }} ({{ derivedMinors(masterProduct.master_rrps).length }})
                </button>
                <template v-if="expandedMinors[`${masterProduct.id}-rrp`]">
                    <template v-for="code in derivedMinors(masterProduct.master_rrps)" :key="code">
                        <span />
                        <span class="tabular-nums text-right text-xs self-center text-gray-400">{{ marginPct(masterProduct, code) ?? '' }}</span>
                        <span class="tabular-nums text-right text-gray-400">
                            {{ formatRrpPerUnit(masterProduct.master_rrps?.[code]?.value ?? null, code, masterProduct.units) }}
                        </span>
                    </template>
                </template>
            </div>
            <span v-else class="tabular-nums">{{ formatMoney(masterProduct.rrp, masterProduct.currency_code) }}</span>
        </template>
    </Table>

    <Modal :isOpen="!!showingTradeUnits" @onClose="showingTradeUnits = null" width="w-full max-w-sm">
        <div v-if="showingTradeUnits">
            <div class="mb-1 text-sm font-medium text-gray-700">{{ showingTradeUnits.code }} — {{ ctrans('Trade units') }}</div>
            <p class="mb-3 text-xs text-gray-500">{{ showingTradeUnits.name }}</p>
            <ul class="divide-y divide-gray-100 text-sm tabular-nums text-gray-700">
                <li v-for="tradeUnit in tradeUnitsOf(showingTradeUnits)" :key="tradeUnit" class="py-1">{{ tradeUnit }}</li>
            </ul>
        </div>
    </Modal>

    <Modal :isOpen="!!editingProduct || bulkMode" @onClose="closeEdit" width="w-full max-w-xl">
        <div v-if="editForm">
            <div class="mb-3 text-sm font-medium text-gray-700">
                <template v-if="bulkMode">
                    {{ ctrans('Bulk edit') }} — {{ editingField === 'master_prices' ? `${ctrans('Price')} / ${ctrans('Outer')}` : `${ctrans('RRP')} / ${isDropship ? ctrans('Outer') : ctrans('Unit')}` }}
                    <span class="ml-1 font-normal text-gray-400">{{ ctrans(':n products', { n: `${editForm.ids?.length}` }) }}</span>
                </template>
                <template v-else-if="editingProduct">
                    {{ editingProduct.code }} — {{ editingField === 'master_prices' ? `${ctrans('Price')} / ${ctrans('Outer')}` : `${ctrans('RRP')} / ${isDropship ? ctrans('Outer') : ctrans('Unit')}` }}
                    <span class="ml-1 font-normal text-gray-400">{{ editingProduct.name }}</span>
                </template>
            </div>
            <div v-if="bulkMode && !bulkPrefilled" class="mb-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-700">
                {{ ctrans('Only currencies you fill will be applied; independent prices are never overwritten.') }}
                <template v-if="editingField === 'master_rrps' && !isDropship">{{ ctrans('RRP is entered per unit and scaled by each product\'s units.') }}</template>
            </div>
            <PureMultiplePriceCurrency
                v-model="editForm[editingField]"
                :currencies="pricingCurrencies ?? {}"
                :masterAsset="editingProduct?.id ?? 0"
                :type_input="editingField === 'master_prices' ? 'price' : 'rrp'"
                :perUnits="!bulkMode && !isDropship && editingField === 'master_rrps' ? editingProduct?.units : undefined"
                :form="editForm"
                :submitForm="submitEdit"
                :inputPlaceholder="bulkMode && !bulkPrefilled ? '' : undefined"
                :counterpartRecord="bulkMode
                    ? bulkCounterpart
                    : (editingField === 'master_prices' ? editingProduct?.master_rrps : editingProduct?.master_prices)"
                :costs="costsFor(bulkMode ? bulkEffectiveCost : editingProduct?.effective_cost ?? null)"
            />
        </div>
    </Modal>

    <Modal :isOpen="!!partnerEditing && !!partnerEditing.partner_pricing && !!partnerPricingMeta" @onClose="partnerEditingId = null" width="w-full max-w-7xl">
        <div v-if="partnerEditing?.partner_pricing && partnerPricingMeta">
            <div class="mb-3 text-sm font-medium text-gray-700">
                {{ partnerEditing.code }} — {{ ctrans('Partner prices') }}
                <span class="ml-1 font-normal text-gray-400">{{ partnerEditing.name }}</span>
            </div>
            <PartnerPricesTable
                :meta="partnerPricingMeta"
                :row="partnerEditing.partner_pricing"
                :masterAssetCode="partnerEditing.code"
                :updateRoute="{ name: 'grp.models.master_asset.partner_prices.update', parameters: { masterAsset: partnerEditing.id } }"
            />
        </div>
    </Modal>

    <Teleport to="body">
        <form v-if="explainingTip?.price_tip" ref="tipPanel" class="fixed z-50 rounded-lg border border-gray-200 bg-white p-4 shadow-lg" :style="{ top: `${tipPanelPosition.top}px`, left: `${tipPanelPosition.left}px`, width: `${TIP_PANEL_WIDTH}px` }" @submit.prevent="submitDismiss">
            <div class="mb-1 text-sm font-medium text-gray-700">{{ ctrans('Worth a look') }} — {{ explainingTip.code }}</div>
            <p class="mb-1 text-xs text-gray-500">{{ explainingTip.name }}</p>
            <p class="mb-3 text-sm font-medium text-amber-700">{{ explainingTip.price_tip.label }}</p>
            <ul class="list-disc space-y-0.5 pl-5 text-xs text-gray-700">
                <li v-for="(line, index) in explainingTip.price_tip.reason.split(', ')" :key="index">{{ line }}</li>
            </ul>
            <p class="mt-3 text-xs text-gray-500">{{ ctrans('This is a pointer, not a price. Decide the price yourself, or review the whole family with your AI assistant.') }}</p>
            <div v-if="!givingFeedback" class="mt-3">
                <button type="button" class="text-xs text-gray-500 underline hover:text-gray-700" @click="givingFeedback = true">{{ ctrans('Not relevant') }}</button>
            </div>
            <div v-if="givingFeedback" class="mt-3 border-t border-gray-100 pt-3">
                <label for="dismissed_reason" class="mb-1 block text-xs font-medium text-gray-600">{{ ctrans('Why not? It is kept with the product and shown to whoever reviews the family next') }}</label>
                <textarea id="dismissed_reason" v-model="dismissForm.dismissed_reason" rows="2" required maxlength="500" class="w-full rounded-md border-gray-300 text-sm" :placeholder="ctrans('e.g. Christmas stock, sells in December')" />
                <p v-if="dismissForm.errors.dismissed_reason" class="mt-1 text-xs text-red-600">{{ dismissForm.errors.dismissed_reason }}</p>
                <div class="mt-2 flex justify-end">
                    <button type="submit" :disabled="dismissForm.processing" class="rounded-md border border-gray-300 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50">{{ ctrans('Save and hide for 30 days') }}</button>
                </div>
            </div>
        </form>
    </Teleport>
</template>

<style>
main:has(.master-products-pricing-table) {
    padding-bottom: 1.5rem;
}
</style>
