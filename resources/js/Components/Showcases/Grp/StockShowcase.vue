<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 04 Apr 2023 11:19:33 Malaysia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { inject, ref, computed, onMounted, nextTick } from "vue"
import { Link, router } from "@inertiajs/vue3"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrash as falTrash, faShoppingBasket, faEdit, faExternalLink, faStickyNote, faStopCircle, faFilePdf, faWeightHanging, faRulerCombined } from "@fal"
import { faCircle, faPlay, faTrash, faPlus, faInventory as fasInventory, faShoppingCart as fasShoppingCart, faShoppingBasket as fasShoppingBasket } from "@fas"
import { faExclamationTriangle, faFireAlt } from "@fad"
import { faChevronDown, faCheck, faTimes, faBarcode, faTrashAlt, faExclamationCircle } from "@fal"
import InputText from "primevue/inputtext"
import StocksManagement from "@/Components/Warehouse/Inventory/StocksManagement/StocksManagement.vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { StocksManagementTS } from "@/types/Inventory/StocksManagement"
import ProductCategoryCard from "@/Components/ProductCategoryCard.vue"
import ProductUnitLabel from "@/Components/Utils/Label/ProductUnitLabel.vue"
import SalesAnalyticsCompact from "@/Components/Product/SalesAnalyticsCompact.vue"
import Icon from "@/Components/Icon.vue"
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue"
import JsBarcode from "jsbarcode"
import { ctrans } from "@/Composables/useTrans"
import { usePageMessages } from "@/Composables/usePageMessages"
import axios from "axios"
import { barcodePackContents } from "@/Composables/barcodePackContents"
import { useFormatTime } from "@/Composables/useFormatTime"
import Modal from "@/Components/Utils/Modal.vue"
import OrgStockLabelModal from "@/Components/Warehouse/Inventory/OrgStockLabelModal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { useConfirm } from "primevue/useconfirm"
import ConfirmDialog from "primevue/confirmdialog"
import SalesAnalysisTeaser from "@/Components/SalesAnalysis/SalesAnalysisTeaser.vue"
import SalesAnalysisMovers from "@/Components/SalesAnalysis/SalesAnalysisMovers.vue"
import OrgStockProductionOverview from "@/Components/Production/OrgStockProductionOverview.vue"
import SupplierProductsShowcaseBox from "@/Components/SupplyChain/SupplierProductsShowcaseBox.vue"
library.add(faChevronDown, faExclamationTriangle, faFireAlt, faCircle, faTrash, falTrash, faShoppingBasket, fasInventory, fasShoppingCart, fasShoppingBasket, faEdit, faExternalLink, faStickyNote, faPlay, faPlus, faStopCircle, faFilePdf, faWeightHanging, faRulerCombined)

const props = defineProps < {
    data: {
        tariff_code_mismatch: { org_stock: string, trade_unit: string } | null
        trade_units: {
            brand: {}
            brand_routes: {
                index_brand: routeType
                store_brand: routeType
                update_brand: routeType
                delete_brand: routeType
                attach_brand: routeType
                detach_brand: routeType
            }
            tag_routes: {
                index_tag: routeType
                store_tag: routeType
                update_tag: routeType
                delete_tag: routeType
                attach_tag: routeType
                detach_tag: routeType
            }
            tags: {}[]
            tags_selected_id: number[]
        }[]
        stocks_management: StocksManagementTS
        currency_code: string
        is_quantity_excess: boolean
        has_no_products?: boolean
        barcodes?: {
            level: string
            label: string
            number: string
            quantity: number
            weight: number
            dimensions: {
                h?: number
                l?: number
                w?: number
                type?: string
                units?: string
            }
            packs: number | null
            editable: boolean
            warning?: string | null
        }[]
        barcode_update_route?: routeType
        can_edit_unit_barcode?: boolean
        unit_barcode_update_route?: routeType
        label_options_route?: routeType
        label_route?: {
            name: string
            parameters: Record<string, string>
        }
        latest_movements?: {
            id: number
            date: string
            type_label: string
            class_icon: string | object
            quantity: string | number
            quantity_fractional?: [number, [number, number]]
            is_negative: boolean
            running_quantity_org_stock: string | number
            running_quantity_org_stock_fractional?: [number, [number, number]]
            is_running_negative?: boolean
            location_code: string | null
            user_name: string | null
            reason_label: string | null
            parent_reference: string | null
        }[]
        stock_history_route?: routeType
        supplier_products?: InstanceType<typeof SupplierProductsShowcaseBox>["$props"]["supplierProducts"]
        production?: Record<string, any> | null
        future_orders?: {
            id: string
            reference: string
            supplier_name: string | null
            delivery_state_label: string
            estimated_received_at: string | null
            is_estimate: boolean
            quantity: string | number
            quantity_fractional?: [number, [number, number]]
            route: routeType
        }[]
    }
    reasons?: {
        increase: [],
        decrease: [],
        transfer: [],
    }
    org_stock_id: number
    salesAnalysisTeaser?: object
    compact?: boolean
    onOpenAnalysis?: () => void
}>()

const layout = inject('layout', layoutStructure)
const locale = inject("locale", aikuLocaleStructure)
const selectedImage = ref(0)
const showAllStats = ref(false)

const displayedStats = computed(() => {
    if (!props.data.stats) return []
    const filtered = props.data.stats.filter(item => !item.name.toLowerCase().includes("all"))
    return showAllStats.value ? filtered : filtered.slice(0, 6)
})

const formatWeight = (weight: number | null | undefined): string | null => {
    if (weight == null) return null
    if (weight >= 1000) {
        return `${(weight / 1000).toLocaleString(locale.language.code, { maximumFractionDigits: 2 })} kg`
    }
    return `${weight.toLocaleString(locale.language.code, { maximumFractionDigits: 2 })} g`
}

const formatDimensions = (dimensions: { h?: number; l?: number; w?: number; units?: string } | null | undefined): string | null => {
    if (!dimensions) return null
    const sides = [dimensions.l, dimensions.w, dimensions.h].filter((value) => value != null)
    if (!sides.length) return null
    const units = dimensions.units ? ` ${dimensions.units}` : ""
    return `${sides.join(" × ")}${units}`
}

const hasStockPanel = computed(() => !!props.data.stocks_management)

const stockCostStats = computed(() => {
    const stockCost = props.data.stocks_management?.stock_cost
    const margins = props.data.stocks_management?.margins
    const format = (value: number | null | undefined) =>
        locale.currencyFormat(props.data.currency_code, value || 0)

    const valuationHint = (stockCost?.valuations || [])
        .map((valuation: { label: string; value: number | null }) =>
            `${valuation.label}: ${format(valuation.value)}`)
        .join("\n")

    return [
        { title: ctrans("Future delivered cost"), value: stockCost?.current_supplier_sku_cost || 0 },
        { title: ctrans("SKO value"), value: stockCost?.sku_value || 0, hint: valuationHint },
        { title: ctrans("Total stock value"), value: stockCost?.total_stock_value || 0, hint: valuationHint },
        ...(margins ? [{
            title: ctrans("Margin"),
            display: marginRange(margins),
            hint: [
                ctrans("Price against replacement cost, per shop"),
                ...margins.shops.map((shopMargin: { shop: string; min: number; max: number }) => `${shopMargin.shop}: ${marginRange(shopMargin)}`),
            ].join("\n"),
        }] : []),
    ]
})

const marginRange = ({ min, max }: { min: number; max: number }) =>
    min === max ? `${min}%` : `${min}% – ${max}%`

// watch(images, (newVal) => {
//     if (!newVal?.length || selectedImage.value > newVal.length - 1) {
//         selectedImage.value = 0
//     }
// }, { immediate: true })


const renderBarcodes = () => {
    props.data.barcodes?.forEach((barcode) => {
        const barcodeElement = document.getElementById("barcode-" + barcode.level)
        if (!barcode.number || !barcodeElement) return
        JsBarcode(barcodeElement, barcode.number, {
            format: /^\d{13}$/.test(barcode.number) ? "EAN13" : "CODE128",
            lineColor: "#000",
            width: 2,
            height: 50,
            displayValue: true,
        })
    })
}

onMounted(renderBarcodes)

// Section: edit or add a barcode (SKO or unit EAN), typed by hand or fed by a scanner into the input
const isFutureOrdersOpen = ref(true)
const isLatestMovementsOpen = ref(true)
const isBarcodeModalOpen = ref(false)
const barcodeInput = ref("")
const isSavingBarcode = ref(false)
const editingLevel = ref<string>("sko")
const editingHasNumber = ref(false)
const editingWarning = ref<string | null>(null)

const barcodeError = ref<string | null>(null)
const barcodeHolderUrl = ref<string | null>(null)

const barcodeInputElement = ref<{ $el: HTMLInputElement } | null>(null)

const barcodeRouteForLevel = (level: string): routeType | undefined =>
    level === "unit" ? props.data.unit_barcode_update_route : props.data.barcode_update_route

const canEditBarcode = (barcode: { level: string, editable: boolean }): boolean => {
    if (barcode.level === "unit") return !!barcode.editable && !!props.data.can_edit_unit_barcode
    return !!barcode.editable && !!props.data.barcode_update_route
}

const openBarcodeModal = (barcode: { level: string, number: string, warning?: string | null }) => {
    editingLevel.value = barcode.level
    editingHasNumber.value = !!barcode.number
    editingWarning.value = barcode.warning ?? null
    barcodeInput.value = barcode.number || ""
    barcodeError.value = null
    isBarcodeModalOpen.value = true
    nextTick(() => barcodeInputElement.value?.$el?.focus())
}

const applyBarcodeChange = (value: string | null, fromPool = false) => {
    const route_ = barcodeRouteForLevel(editingLevel.value)
    if (!route_ || isSavingBarcode.value) return

    const field = { unit: "unit_barcode", carton: "carton_barcode" }[editingLevel.value] ?? "barcode"

    router.patch(
        route(route_.name, route_.parameters),
        fromPool ? { from_pool: true } : { [field]: value },
        {
            preserveScroll: true,
            onStart: () => {
                isSavingBarcode.value = true
                barcodeError.value = null
                barcodeHolderUrl.value = null
            },
            onFinish: () => isSavingBarcode.value = false,
            onSuccess: () => {
                isBarcodeModalOpen.value = false
                nextTick(renderBarcodes)
            },
            onError: (errors) => {
                barcodeError.value = errors[field] || errors.barcode || ctrans("Could not save the barcode")
                barcodeHolderUrl.value = errors.unit_barcode_holder_url || null
                nextTick(() => barcodeInputElement.value?.$el?.select())
            },
        }
    )
}

const isLabelModalOpen = ref(false)
const labelLevel = ref<string>("unit")
const labelOptions = ref(null)
const isLoadingLabelOptions = ref(false)
const { reportError } = usePageMessages()

const openLabelModal = async (level: string) => {
    if (!props.data.label_options_route || isLoadingLabelOptions.value) {
        return
    }

    isLoadingLabelOptions.value = true

    try {
        const { data: response } = await axios.get(route(props.data.label_options_route.name, props.data.label_options_route.parameters))
        labelOptions.value = response.options
        labelLevel.value = level
        isLabelModalOpen.value = true
    } catch {
        reportError(ctrans("Could not load the label options"))
    } finally {
        isLoadingLabelOptions.value = false
    }
}

const confirm = useConfirm()

const rejectProps = {
    label: ctrans("Cancel"),
    severity: "secondary",
    outlined: true,
}

const assignUnitBarcodeFromPool = () => {
    confirm.require({
        message: ctrans("Use this only for our own products. If the item already has a barcode printed on it, type or scan that one instead. The new EAN goes to the website and every sales channel."),
        header: ctrans("Take the next free barcode from the pool"),
        icon: "pi pi-exclamation-triangle",
        acceptLabel: ctrans("Yes, assign it"),
        rejectLabel: ctrans("Cancel"),
        rejectProps,
        accept: () => applyBarcodeChange(null, true),
    })
}

const saveBarcode = (value: string | null) => {
    if (editingLevel.value === "unit") {
        confirm.require({
            message: ctrans("Changing the unit EAN updates the product barcode on the website and every sales channel (Shopify, eBay, Amazon, etc.) — this affects customers. Continue?"),
            header: ctrans("Confirm unit EAN change"),
            icon: "pi pi-exclamation-triangle",
            acceptLabel: ctrans("Yes, update it"),
            rejectLabel: ctrans("Cancel"),
            rejectProps,
            accept: () => applyBarcodeChange(value),
        })
        return
    }

    // Clearing the slot is what the warning asks for, so only putting a number into it is questioned.
    if (!value || !editingWarning.value) {
        applyBarcodeChange(value)
        return
    }

    confirm.require({
        message: ctrans("1 unit per SKO: no SKO barcode needed, scan the unit EAN13."),
        header: ctrans("This SKO has no outer packing"),
        icon: "pi pi-exclamation-triangle",
        acceptLabel: ctrans("Save it as the SKO barcode anyway"),
        rejectLabel: ctrans("Cancel"),
        rejectProps,
        accept: () => applyBarcodeChange(value),
    })
}

</script>


<template>
    <div class="grid gap-6 p-6" :class="hasStockPanel ? 'md:grid-cols-4' : 'md:grid-cols-3'">
        <!-- Section: Trade Units -->
        <div class="md:col-span-2">
            <!-- Header: Unit label + Product name -->
            <div v-if="data?.trade_units?.[0]" class="flex items-center gap-2 border-b pb-3 mb-4">
                <ProductUnitLabel v-if="data?.trade_units?.[0]?.units"
                    :units="data.trade_units[0].units"
                    :unit="data.trade_units[0].unit" />
                <span class="align-middle text-xl font-semibold text-gray-800">
                    {{ data?.trade_units?.[0]?.name }}
                </span>
            </div>

            <!-- Body: Image + Stock Summary -->
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <!-- Image -->
                <div class="self-start w-full max-w-sm xl:max-w-none">
                    <ProductCategoryCard subtle imageOnly :data="{ image: data?.trade_units?.[0]?.images?.[0]?.images }" />
                </div>

                <div class="min-w-0 flex flex-col gap-4 self-start">
                    <div v-if="data.tariff_code_mismatch" class="flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3">
                        <FontAwesomeIcon icon="fad fa-exclamation-triangle" class="text-red-400 text-lg mt-0.5" fixed-width aria-hidden="true" />
                        <div>
                            <div class="text-sm font-semibold text-red-600">{{ ctrans("Tariff code heading differs from the trade unit") }}</div>
                            <div class="mt-1 text-xs text-red-500">
                                {{ ctrans("This organisation: :own, trade unit: :tradeUnit. The first 6 digits should match, check which one is right and correct it in Edit.", { own: data.tariff_code_mismatch.org_stock, tradeUnit: data.tariff_code_mismatch.trade_unit }) }}
                            </div>
                        </div>
                    </div>

                    <!-- Card: No product warning -->
                    <div v-if="data.has_no_products"
                        class="relative overflow-hidden rounded-lg border border-red-200 bg-red-50 px-4 py-4 shadow-sm">
                        <FontAwesomeIcon icon="fad fa-fire-alt"
                            class="text-red-400 opacity-20 absolute -bottom-2 -right-4 text-8xl -z-0 pointer-events-none"
                            fixed-width aria-hidden="true" />
                        <div class="relative z-10 flex items-start gap-3">
                            <FontAwesomeIcon icon="fad fa-exclamation-triangle" class="text-red-400 text-lg mt-0.5" fixed-width aria-hidden="true" />
                            <div>
                                <div class="text-sm font-semibold text-red-600">
                                    {{ ctrans("This SKO has no product") }}
                                </div>
                                <div class="mt-1 text-xs text-red-500">
                                    {{ ctrans("It cannot be sold until it is attached to a product") }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Card: Stock Summary -->
                    <div v-else-if="hasStockPanel" class="flex flex-wrap gap-3">
                        <div v-for="stat in stockCostStats" :key="stat.title"
                            class="flex-1 min-w-max rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm transition hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md">
                            <div class="text-xs font-medium uppercase tracking-wide text-gray-400 whitespace-nowrap">
                                {{ stat.title }}
                                <FontAwesomeIcon v-if="stat.hint"
                                    icon="fal fa-question-circle"
                                    class="ml-0.5 cursor-help text-gray-300 hover:text-gray-500"
                                    fixed-width
                                    aria-hidden="true"
                                    v-tooltip="{ content: stat.hint.replace(/\n/g, '<br>'), html: true }" />
                            </div>
                            <div class="mt-1.5 text-2xl font-bold text-gray-800 whitespace-nowrap">
                                {{ stat.display ?? locale.currencyFormat(data.currency_code, stat.value) }}
                            </div>
                        </div>
                    </div>

                    <OrgStockProductionOverview v-if="data.production" :data="data.production" />

                    <template v-if="salesAnalysisTeaser !== undefined">
                        <SalesAnalysisTeaser :teaser="salesAnalysisTeaser" :compact="compact" :onOpenAnalysis="onOpenAnalysis" />
                        <SalesAnalysisMovers v-if="!compact" :teaser="salesAnalysisTeaser" />
                    </template>

                    <!-- Card: Sales Analytics -->
                    <SalesAnalyticsCompact v-if="!compact && data.sales_data && !data.has_no_products" :salesData="data.sales_data" />

                    <SupplierProductsShowcaseBox v-if="data.supplier_products" :supplierProducts="data.supplier_products" />
                </div>
            </div>
        </div>

        <!-- Section: Stock in each Org SKO -->
        <div v-if="!hasStockPanel && data.org_stocks" class="self-start rounded-lg bg-white p-4 shadow-md space-y-4">
            <h2 class="text-xs font-medium uppercase tracking-wide text-gray-400">
                {{ ctrans("Stock Overview") }}
            </h2>
            <div v-if="compact" class="space-y-2 py-2">
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div v-for="(item, key) in data.org_stocks.summary" :key="key" v-tooltip="item.icon_state.tooltip"
                        class="flex min-w-0 items-center justify-center gap-1.5 rounded bg-gray-100 px-1.5 py-2">
                        <Icon :data="{ ...item.icon_state, tooltip: null }" />
                        <span class="whitespace-nowrap text-sm font-bold tabular-nums">{{ locale.number(item.value ?? 0) }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between rounded border border-green-200 bg-green-100 px-3 py-2">
                    <span class="text-xs font-medium text-green-800">{{ ctrans("Stock in Location") }}</span>
                    <span class="text-base font-semibold tabular-nums">{{ locale.number(data.org_stocks.quantity_in_locations ?? 0) }}</span>
                </div>
            </div>
            <div v-else class="grid grid-cols-7 gap-1 py-2">
                <div class="col-span-6 grid grid-cols-3 gap-2 text-center">
                    <div v-for="(item, key) in data.org_stocks.summary" :key="key" v-tooltip="item.icon_state.tooltip"
                        class="rounded bg-gray-100 p-2">
                        <Icon :data="{ ...item.icon_state, tooltip: null }" />
                        <span class="ml-2 inline-flex align-middle text-lg font-bold">{{ locale.number(item.value ?? 0) }}</span>
                    </div>
                </div>

                <div class="grid border-l">
                    <span v-tooltip="ctrans('Stock in Location')"
                        class="mx-1 my-auto flex items-center justify-center rounded border border-green-200 bg-green-100 px-4 py-2 text-center text-lg font-semibold tabular-nums">
                        {{ locale.number(data.org_stocks.quantity_in_locations ?? 0) }}
                    </span>
                </div>
            </div>

            <div class="border-t pt-2 text-gray-700">
                <div v-for="orgStock in data.org_stocks.items" :key="orgStock.id"
                    class="flex items-center gap-3 rounded px-2 py-2 hover:bg-gray-50"
                    :class="{ 'group transition-colors hover:!bg-[--app-accent-soft]': compact }">
                    <span v-tooltip="orgStock.organisation_name"
                        class="w-12 shrink-0 text-xs font-medium uppercase tracking-wide text-gray-500">
                        {{ orgStock.organisation_code }}
                    </span>
                    <Link :href="route(orgStock.route.name, orgStock.route.parameters)" class="secondaryLink min-w-0 truncate" :class="{ 'transition-colors group-hover:text-[--app-accent]': compact }">
                        {{ orgStock.code }}
                    </Link>
                    <span class="ml-auto border-l text-right font-semibold tabular-nums" :class="compact ? 'w-20 shrink-0 pl-3 transition-colors group-hover:text-[--app-accent]' : 'pl-4'">
                        {{ locale.number(orgStock.quantity_in_locations ?? 0) }}
                    </span>
                </div>

                <div v-if="!data.org_stocks.items?.length" class="py-4 text-center text-sm text-gray-400">
                    {{ ctrans("No Org SKOs") }}
                </div>
            </div>
        </div>

        <div v-if="compact" class="grid grid-cols-1 gap-6 lg:grid-cols-2" :class="hasStockPanel ? 'md:col-span-4' : 'md:col-span-3'">
            <SalesAnalyticsCompact v-if="data.sales_data && !data.has_no_products" :salesData="data.sales_data" />
            <SalesAnalysisMovers v-if="salesAnalysisTeaser !== undefined" :teaser="salesAnalysisTeaser" class="self-start" />
        </div>

        <!-- Section: Stocks Management -->
        <div v-if="hasStockPanel" class="md:col-span-2">
            <StocksManagement
                :header_title="ctrans('Stock Control')"
                v-if="data.stocks_management"
                :data
                :stocks_management="data.stocks_management"
                :trade_units="data.trade_units"
                :reasons
                :org_stock_id
            />

            <!-- Barcodes -->
            <div v-if="data.barcodes?.length" class="mt-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid grid-cols-1 gap-3 xl:grid-cols-[auto_auto_auto_auto_1fr] xl:items-center xl:gap-x-4 xl:gap-y-3">
                <template v-for="barcode in data.barcodes" :key="barcode.level">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-gray-100 p-3 xl:contents">
                        <div class="min-w-12 shrink-0" v-tooltip="ctrans(barcode.label)">
                            <div class="text-sm font-medium uppercase tracking-wide text-gray-500">{{ { sko: ctrans('SKO'), unit: ctrans('Unit'), carton: ctrans('Carton') }[barcode.level] }}</div>
                            <div v-if="barcodePackContents(barcode)" class="whitespace-nowrap text-xs text-gray-400">{{ barcodePackContents(barcode) }}</div>
                        </div>

                        <button v-if="barcode.number && data.label_route && data.label_options_route"
                            type="button"
                            v-tooltip="ctrans('Print PDF label')"
                            :disabled="isLoadingLabelOptions"
                            class="min-w-0 max-w-full justify-self-start transition hover:opacity-60"
                            :class="isLoadingLabelOptions ? 'cursor-wait opacity-60' : ''"
                            @click="openLabelModal(barcode.level)">
                            <svg :id="'barcode-' + barcode.level" class="h-14 max-w-full"></svg>
                        </button>
                        <svg v-else-if="barcode.number" :id="'barcode-' + barcode.level" class="h-14 max-w-full justify-self-start"></svg>

                        <button
                            v-else-if="canEditBarcode(barcode)"
                            type="button"
                            class="flex h-14 max-w-full px-2 items-center justify-center gap-2 rounded-lg border-2 border-dashed border-gray-300 text-left text-sm text-gray-400 transition hover:border-[--app-accent] hover:text-[--app-accent]"
                            @click="openBarcodeModal(barcode)">
                            <Icon :data="{ icon: 'fal fa-plus' }" />
                            {{ ctrans("Add barcode (type or scan it)") }}
                        </button>

                        <div v-else class="h-14 text-sm italic text-gray-400 flex items-center">{{ ctrans("No barcode") }}</div>

                        <span class="inline-flex items-center gap-2">
                            <button
                                v-if="barcode.number && canEditBarcode(barcode)"
                                type="button"
                                v-tooltip="ctrans('Edit barcode')"
                                class="text-gray-300 transition hover:text-[--app-accent]"
                                @click="openBarcodeModal(barcode)">
                                <Icon :data="{ icon: 'fal fa-edit' }" />
                            </button>
                            <span v-if="barcode.number && barcode.warning" v-tooltip="barcode.warning">
                                <Icon :data="{ icon: 'fal fa-exclamation-triangle' }" class="text-amber-500" />
                            </span>
                        </span>

                        <span v-if="formatWeight(barcode.weight)"
                            v-tooltip="barcode.level === 'sko' ? ctrans('Outer packing weight') : ctrans('Marketing weight (shown on website)')"
                            class="inline-flex items-center gap-2 whitespace-nowrap text-sm text-gray-700">
                            <Icon :data="{ icon: 'fal fa-weight-hanging' }" class="w-4 shrink-0 text-gray-400" />
                            <span class="font-medium tabular-nums">{{ formatWeight(barcode.weight) }}</span>
                        </span>
                        <span v-else class="hidden text-sm text-gray-300 xl:inline">—</span>

                        <span v-if="formatDimensions(barcode.dimensions)"
                            v-tooltip="ctrans('Dimensions (L × W × H)')"
                            class="inline-flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm text-gray-700">
                            <Icon :data="{ icon: 'fal fa-ruler-combined' }" class="w-4 shrink-0 text-gray-400" />
                            <span class="whitespace-nowrap font-medium tabular-nums">{{ formatDimensions(barcode.dimensions) }}</span>
                            <span v-if="barcode.dimensions?.type"
                                class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium capitalize text-gray-500">
                                {{ barcode.dimensions.type }}
                            </span>
                        </span>
                        <span v-else-if="barcode.warning"
                            class="inline-flex min-w-0 items-start gap-2 text-xs leading-snug text-amber-700">
                            <Icon :data="{ icon: 'fal fa-exclamation-triangle' }" class="w-4 shrink-0 mt-0.5 text-amber-500" />
                            <span>{{ barcode.warning }}</span>
                        </span>
                        <span v-else class="hidden text-sm text-gray-300 xl:inline">—</span>

                    </div>
                </template>
            </div>
            </div>

            <!-- Future orders -->
            <div v-if="data.future_orders?.length" class="mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex cursor-pointer select-none items-center gap-2 px-4 py-3" :class="{ 'border-b border-gray-200': isFutureOrdersOpen }"
                    @click="isFutureOrdersOpen = !isFutureOrdersOpen">
                    <span class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        {{ ctrans("Future orders") }}
                    </span>
                    <span class="ml-auto text-xs text-gray-400">
                        {{ ctrans("ordered or requested, not yet on the shelf") }}
                    </span>
                    <button type="button"
                        class="flex h-6 w-6 items-center justify-center rounded text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700"
                        @click.stop="isFutureOrdersOpen = !isFutureOrdersOpen">
                        <FontAwesomeIcon icon="fal fa-chevron-down" class="transition-transform" :class="{ 'rotate-180': isFutureOrdersOpen }" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div v-if="isFutureOrdersOpen" class="divide-y divide-gray-100">
                    <Link v-for="futureOrder in data.future_orders" :key="futureOrder.id"
                        :href="route(futureOrder.route.name, futureOrder.route.parameters)"
                        class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-gray-50">
                        <Icon :data="{ icon: 'fal fa-truck-loading' }" class="w-4 shrink-0 text-gray-400" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-gray-700">
                                {{ futureOrder.reference }}
                                <span v-if="futureOrder.supplier_name" class="font-normal text-gray-500">· {{ futureOrder.supplier_name }}</span>
                            </div>
                            <div class="truncate text-xs text-gray-400">
                                {{ futureOrder.delivery_state_label }}
                                <span v-if="futureOrder.estimated_received_at">
                                    · {{ futureOrder.is_estimate ? ctrans("estimated") : ctrans("expected") }} {{ useFormatTime(futureOrder.estimated_received_at) }}
                                </span>
                                <span v-else>· {{ ctrans("no expected date") }}</span>
                            </div>
                        </div>
                        <div class="font-semibold tabular-nums text-green-600 flex items-center">
                            +
                            <FractionDisplay v-if="futureOrder.quantity_fractional" :fractionData="futureOrder.quantity_fractional" />
                            <template v-else>{{ futureOrder.quantity }}</template>
                        </div>
                    </Link>
                </div>
            </div>

            <!-- Latest movements -->
            <div v-if="data.latest_movements?.length" class="mt-6 rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex cursor-pointer select-none items-center gap-2 px-4 py-3" :class="{ 'border-b border-gray-200': isLatestMovementsOpen }"
                    @click="isLatestMovementsOpen = !isLatestMovementsOpen">
                    <span class="text-xs font-medium uppercase tracking-wide text-gray-400">
                        {{ ctrans("Latest movements") }}
                    </span>
                    <div class="flex-1" />
                    <span v-if="data.stock_history_route" @click.stop>
                        <Link :href="route(data.stock_history_route.name, data.stock_history_route.parameters)"
                            class="text-xs font-medium text-[var(--app-accent)] hover:text-[var(--app-accent-strong)]">
                            {{ ctrans("View all") }}
                        </Link>
                    </span>
                    <button type="button"
                        class="flex h-6 w-6 items-center justify-center rounded text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700"
                        @click.stop="isLatestMovementsOpen = !isLatestMovementsOpen">
                        <FontAwesomeIcon icon="fal fa-chevron-down" class="transition-transform" :class="{ 'rotate-180': isLatestMovementsOpen }" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div v-if="isLatestMovementsOpen" class="divide-y divide-gray-100">
                    <div v-for="movement in data.latest_movements" :key="movement.id"
                        class="flex items-center gap-3 px-4 py-2.5 text-sm">
                        <Icon :data="movement.class_icon" class="w-4 shrink-0 text-gray-400" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-gray-700">
                                {{ movement.type_label }}
                                <Link v-if="movement.parent_reference"
                                    :href="route('grp.majordomo.redirect_org_stock_movement_parent', [movement.id])"
                                    class="primaryLink whitespace-nowrap">{{ movement.parent_reference }}</Link>
                                <span v-if="movement.reason_label" class="font-normal text-gray-500">· {{ movement.reason_label }}</span>
                            </div>
                            <div class="truncate text-xs text-gray-400">
                                {{ useFormatTime(movement.date, { formatTime: "hms" }) }}
                                <span v-if="movement.location_code"> · {{ movement.location_code }}</span>
                                <span v-if="movement.user_name"> · {{ movement.user_name }}</span>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-semibold tabular-nums flex items-center justify-end" :class="movement.is_negative ? 'text-red-500' : 'text-green-600'">
                                <template v-if="movement.quantity_fractional">
                                    {{ movement.is_negative ? '−' : '+' }}
                                    <FractionDisplay :fractionData="movement.quantity_fractional" />
                                </template>
                                <template v-else>
                                    {{ movement.is_negative ? '' : '+' }}{{ movement.quantity }}
                                </template>
                            </div>
                            <div class="text-xs tabular-nums text-gray-400 flex items-center justify-end" v-tooltip="ctrans('Running quantity')">
                                <template v-if="movement.running_quantity_org_stock_fractional">
                                    <template v-if="movement.is_running_negative">−</template>
                                    <FractionDisplay :fractionData="movement.running_quantity_org_stock_fractional" />
                                </template>
                                <template v-else>
                                    {{ movement.running_quantity_org_stock || '-' }}
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal: add or edit the org stock barcode by typing or scanning into the input -->
        <Modal :isOpen="isBarcodeModalOpen" @onClose="isBarcodeModalOpen = false" width="w-full max-w-md">
            <div class="flex flex-col gap-4 p-2">
                <div class="flex justify-between items-center">
                    <div class="text-lg font-semibold">{{ { unit: ctrans("Unit EAN13 barcode"), carton: ctrans("Carton barcode") }[editingLevel] ?? ctrans("SKO (outer packing) barcode") }}</div>
                    <div class="text-3xl">
                        <FontAwesomeIcon icon='fal fa-barcode' class='' fixed-width aria-hidden='true' />
                    </div>
                </div>
                <div class="text-sm text-gray-500">
                    {{ ctrans("Type the barcode, or click the field and scan the item with a barcode scanner.") }}
                </div>
                <InputText
                    ref="barcodeInputElement"
                    v-model="barcodeInput"
                    autocomplete="off"
                    spellcheck="false"
                    maxlength="54"
                    :invalid="!!barcodeError"
                    :placeholder="ctrans('e.g. 5055796528387')"
                    class="w-full font-mono text-lg tracking-wide"
                    @update:modelValue="barcodeError = null"
                    @keydown.enter.prevent="saveBarcode(barcodeInput.trim() || null)"
                />
                <div v-if="barcodeError" role="alert" class="flex gap-3 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                    <FontAwesomeIcon :icon="faExclamationCircle" class="mt-0.5 text-red-500" fixed-width aria-hidden="true" />
                    <div>
                        <div class="font-semibold">{{ ctrans("The barcode was not saved") }}</div>
                        <div class="mt-1">{{ barcodeError }}</div>
                        <a v-if="barcodeHolderUrl" :href="barcodeHolderUrl" target="_blank" class="mt-2 inline-block font-semibold underline">
                            {{ ctrans("Open that trade unit") }}
                        </a>
                    </div>
                </div>
                <Button
                    v-if="editingLevel === 'unit' && !editingHasNumber"
                    type="tertiary"
                    :label="ctrans('Take the next free barcode from the pool')"
                    :loading="isSavingBarcode"
                    full
                    @click="assignUnitBarcodeFromPool">
                    <template #icon>
                        <FontAwesomeIcon :icon="faBarcode" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <div class="flex justify-between gap-2">
                    <Button
                        v-if="editingHasNumber"
                        type="tertiary"
                        :label="ctrans('Remove barcode')"
                        :loading="isSavingBarcode"
                        @click="saveBarcode(null)">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTrashAlt" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <div class="ml-auto flex gap-2 w-full">
                        <Button type="tertiary" :label="ctrans('Cancel')" @click="isBarcodeModalOpen = false">
                            <template #icon>
                                <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <Button
                            type="tertiary"
                            :label="ctrans('Save')"
                            :loading="isSavingBarcode"
                            full
                            :disabled="!barcodeInput.trim()"
                            @click="saveBarcode(barcodeInput.trim())">
                            <template #icon>
                                <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </div>
                </div>
            </div>
        </Modal>

        <OrgStockLabelModal
            v-if="data.label_route && labelOptions"
            :isOpen="isLabelModalOpen"
            :level="labelLevel"
            :labelRoute="data.label_route"
            :options="labelOptions"
            @onClose="isLabelModalOpen = false" />

        <ConfirmDialog />
    </div>
</template>
