<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 24 Mar 2024 21:09:00 Malaysia Time, Mexico City, Mexico
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3"
import { bucketQuery } from "@/Composables/bucketQuery"
import { notify } from "@kyvg/vue3-notification"
import Table from "@/Components/Table/Table.vue"
import { Stock } from "@/types/stock"
import { computed, inject, ref } from "vue"
import Dialog from "primevue/dialog"
import DataTable from "primevue/datatable"
import Column from "primevue/column"
import PureInputNumber from "@/Components/Pure/PureInputNumber.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import Icon from "@/Components/Icon.vue"
import { faCheckCircle, faTimesCircle, faPauseCircle, faExclamationCircle, faTriangle, faEquals, faMinus } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { RouteParams } from "@/types/route-params"
import { OrgStock } from "@/types/org-stock"
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue"
import { faForklift, faCheck, faHandPaper, faUnlink, faShoppingCart, faTruck, faClipboard } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureMultiselectInfiniteScroll from '@/Components/Pure/PureMultiselectInfiniteScroll.vue'
import PureCheckbox from '@/Components/Pure/PureCheckbox.vue'
import Multiselect from '@vueform/multiselect'
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import OrgStockDiscontinuePreviewModal from "@/Components/Warehouse/Inventory/OrgStockDiscontinuePreviewModal.vue"
import { routeType } from "@/types/route"
import { faBan } from "@fal"
import Checkbox from "primevue/checkbox"
import { useFormatTime } from "@/Composables/useFormatTime"

library.add(faCheckCircle, faTimesCircle, faPauseCircle, faExclamationCircle, faTriangle, faEquals, faMinus, faUnlink)

const props = defineProps<{
    data: object
    tab?: string
    canMoveAllSku?:boolean,
    location_id?: number,
    transfer_reason?: {}
    discontinue_preview_route?: routeType | null
    discontinue_route?: routeType | null
    create_order_route?: routeType | null
    packing_progress?: { id: number, code: string, slug: string, packed: number, total: number, is_current: boolean }[] | null
}>()

const packingIds = ref<Record<number, boolean>>({})

function onTogglePacked(stock: { location_org_stock_id: number }, packed: boolean) {
    packingIds.value[stock.location_org_stock_id] = true
    router.patch(
        route("grp.models.location_org_stock.packed", { locationOrgStock: stock.location_org_stock_id }),
        { packed },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: Object.values(errors).flat().join(" "),
                    type: "error",
                })
            },
            onFinish: () => {
                delete packingIds.value[stock.location_org_stock_id]
            },
        }
    )
}

const isDiscontinuePreviewOpen = ref(false)
const isSelectable = computed(() => !!props.canMoveAllSku || !!props.discontinue_preview_route || !!props.create_order_route)
const isCreatingOrder = ref(false)

const layout = inject('layout', layoutStructure)
const locale = inject("locale", aikuLocaleStructure)

const marginRange = ({ min, max }: { min: number; max: number }) =>
    min === max ? `${min}%` : `${min}% – ${max}%`
const isOpenMoveAllSku = ref(false)
const transferReasonOptions = computed(() => props.transfer_reason ?? {})
const defaultReason = computed(() => Object.keys(transferReasonOptions.value)[0] ?? null)
const key = ref(1)

const form = useForm<{ location_id: number | null; remove_after_move: boolean; reason: string | null; note: string | null }>({
    location_id: null,
    remove_after_move : false,
    reason: null,
    note: null,
})

interface PartialMoveRow {
    org_stock_id: number
    code: string
    name: string
    available: number
    quantity_to_move: number
    remove_after_move: boolean
}

function onCancelPartialMoveSku() {
    isOpenPartialMove.value = false
}

const isOpenPartialMove = ref(false)
const selectedRows = ref<Record<string, boolean>>({})

const selectedStocks = computed(() => {
    const rows = (props.data as { data?: OrgStock[] })?.data ?? []
    return rows.filter((row) => selectedRows.value[row.id])
})

const hasSelection = computed(() => selectedStocks.value.length > 0)
const selectedOrgStockIds = computed(() => selectedStocks.value.map((stock) => stock.id))
const selectedStocksWithQuantity = computed(() => selectedStocks.value.filter((stock) => Number(stock.quantity) !== 0))

function onRemovedFromLocation() {
    selectedRows.value = {}
    key.value++
}

function onSelectRow(value: Record<string, boolean>) {
    selectedRows.value = { ...value }
}

function onCreateOrder() {
    if (!props.create_order_route || !hasSelection.value || isCreatingOrder.value) return
    isCreatingOrder.value = true
    router.post(
        route(props.create_order_route.name, props.create_order_route.parameters),
        { org_stock_ids: selectedOrgStockIds.value },
        {
            onError: (errors) => {
                notify({
                    title: ctrans("Order not created"),
                    text: Object.values(errors).flat().join(" "),
                    type: "error",
                })
            },
            onFinish: () => {
                isCreatingOrder.value = false
            },
        }
    )
}

const partialForm = useForm<{ location_id: number | null; org_stocks: PartialMoveRow[]; reason: string | null; note: string | null }>({
    location_id: null,
    org_stocks: [],
    reason: null,
    note: null,
})

const isPartialMoveValid = computed(() => {
    if (!partialForm.location_id || partialForm.org_stocks.length === 0) {
        return false
    }

    return partialForm.org_stocks.every((row) => Number(row.quantity_to_move) > 0 && Number(row.quantity_to_move) <= row.available)
})

function openMoveAllSku() {
    form.reset()
    form.reason = defaultReason.value
    isOpenMoveAllSku.value = true
}

function openPartialMoveSku() {
    partialForm.reset()
    partialForm.location_id = null
    partialForm.reason = defaultReason.value
    partialForm.org_stocks = selectedStocks.value.map((stock) => ({
        org_stock_id: stock.id,
        code: stock.code,
        name: stock.name,
        available: Number(stock.quantity),
        quantity_to_move: Number(stock.quantity),
        remove_after_move: false,
    }))
    isOpenPartialMove.value = true
}

function onToggleRemoveAfterMove(row: PartialMoveRow) {
    if (row.remove_after_move) {
        row.quantity_to_move = row.available
    }
}

function onSavePartialMoveSku() {
    const params = route().params as RouteParams
    partialForm
        .transform((data) => ({
            location_id: data.location_id,
            reason: data.reason,
            note: data.note,
            org_stocks: data.org_stocks.map((row) => ({
                org_stock_id: row.org_stock_id,
                quantity: row.quantity_to_move,
                remove_after_move: row.remove_after_move,
            })),
        }))
        .post(
            route("grp.models.location.partial_move_stock", {
                location: props.location_id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    isOpenPartialMove.value = false
                    partialForm.reset()
                    selectedRows.value = {}
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("SKO moved successfully"),
                        type: "success",
                    })
                    router.reload()
                    key.value ++
                },
                onError: () => {
                    notify({
                        title: ctrans("Something went wrong"),
                        text: ctrans("Failed to move SKO"),
                        type: "error",
                    })
                },
            }
        )
}

function onSaveMoveAllSku() {

    form.post(
        route("grp.models.location.mass_move_stock", {
            location: props.location_id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                isOpenMoveAllSku.value = false
                form.reset()
                notify({
                    title: ctrans("Success"),
                    text: ctrans("All SKO moved successfully"),
                    type: "success",
                })
            },
            onError: () => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to move all SKO"),
                    type: "error",
                })
            },
        }
    )
}

function onCancelMoveAllSku() {
    isOpenMoveAllSku.value = false
}

const routeCurrent = route().current()
const routeParams = route().params as RouteParams

function orgStockHref(orgStock: OrgStock) {
    const bucket = routeCurrent?.match(/\.org_stocks\.(\w+)_org_stocks\.index$/)?.[1]

    return orgStockRoute(orgStock) + bucketQuery(bucket)
}

function orgStockRoute(orgStock: OrgStock) {
    const current = routeCurrent

    if (current === "grp.org.warehouses.show.inventory.org_stock_families.show") {
        return route(
            "grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show",
            [
                routeParams.organisation,
                routeParams.warehouse,
                routeParams.orgStockFamily,
                orgStock.slug
            ]
        )
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show",
            [
                routeParams.organisation,
                routeParams.warehouse,
                orgStock.slug
            ]
        )
    } else if (current === "grp.overview.inventory.org-stocks.index" || current === "grp.org.shops.show.catalogue.products.all_products.show") {
        return route(
            "grp.majordomo.redirect_org_stock",
            [orgStock.id])
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.show",
            [
                routeParams.organisation,
                routeParams.warehouse,
                orgStock.slug
            ]
        )
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show",
            [
                routeParams.organisation,
                routeParams.warehouse,
                orgStock.slug
            ]
        )
    }else{
      return route(
            "grp.majordomo.redirect_org_stock",
            [
                orgStock.id
            ]
        )
    }
}

const getIntervalChangesIcon = (isPositive: boolean) => {
    if (isPositive) {
        return { icon: faTriangle }
    } else {
        return { icon: faTriangle, class: "rotate-180" }
    }
}

const getIntervalStateColor = (isPositive: boolean) => {
    return isPositive ? "text-green-500" : "text-red-500"
}

function nextDeliveryRoute(orgStock: { organisation_slug: string, warehouse_slug: string }, delivery: { type: string, slug: string }) {
    if (delivery.type === "stock_delivery") {
        return route("grp.org.warehouses.show.incoming.stock_deliveries.show", [orgStock.organisation_slug, orgStock.warehouse_slug, delivery.slug])
    }
    return route("grp.org.procurement.purchase_orders.show", [orgStock.organisation_slug, delivery.slug])
}

function stockFamilyRoute(stock: Stock) {
    return route(
        "grp.org.warehouses.show.inventory.org_stock_families.show",
        [
            routeParams.organisation,
            routeParams.warehouse,
            stock.family_slug
        ]
    )
}


const orgStockRouteProductIndex = (orgStock: OrgStock) => {
    const current = routeCurrent

    if (current === "grp.org.warehouses.show.inventory.org_stock_families.show") {
        return route(
            "grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show.products",
            {
                organisation: routeParams.organisation,
                warehouse: routeParams.warehouse,
                orgStockFamily: routeParams.orgStockFamily,
                orgStock: orgStock.slug,
                tab: 'products'
            }
        )
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show.products",
            {
                organisation: routeParams.organisation,
                warehouse: routeParams.warehouse,
                orgStock: orgStock.slug,
                tab: 'products'
            }
        )
    } else if (current === "grp.overview.inventory.org-stocks.index" || current === "grp.org.shops.show.catalogue.products.all_products.show") {
        return route(
            "grp.majordomo.redirect_org_stock",
            [orgStock.id])
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.show.products",
            {
                organisation: routeParams.organisation,
                warehouse: routeParams.warehouse,
                orgStock: orgStock.slug,
                tab: 'products'
            }
        )
    } else if (current === "grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.index") {
        return route(
            "grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show.products",
            {
                organisation: routeParams.organisation,
                warehouse: routeParams.warehouse,
                orgStock: orgStock.slug,
                tab: 'products'
            }
        )
    }else{
      return route(
            "grp.majordomo.redirect_org_stock.to_products_index",
            [
                orgStock.id
            ]
        )
    }
}
</script>

<template>
    <div v-if="packing_progress?.length" class="mt-4 px-4 flex flex-wrap gap-2">
        <Link
            v-for="bay in packing_progress"
            :key="bay.id"
            :href="route('grp.org.warehouses.show.infrastructure.locations.show', { organisation: routeParams.organisation, warehouse: routeParams.warehouse, location: bay.slug, tab: 'org_stocks' })"
            class="rounded border px-3 py-1.5 text-sm tabular-nums"
            :class="bay.is_current ? 'border-gray-500 bg-gray-100 font-semibold' : 'border-gray-200 hover:bg-gray-50'"
        >
            {{ bay.code }}:
            <span :class="bay.total > 0 && bay.packed === bay.total ? 'text-green-600' : ''">
                {{ ctrans(":packed of :total packed", { packed: locale.number(bay.packed), total: locale.number(bay.total) }) }}
            </span>
        </Link>
    </div>
    <Table :resource="data" :name="tab" class="mt-5" :isCheckBox="isSelectable" @onSelectRow="onSelectRow" :key="key">
          <template #add-on-button v-if="isSelectable">
                <Button v-if="canMoveAllSku" :label="ctrans('Move All SKO')" type="white" :icon="faForklift" size="xs" @click="openMoveAllSku"></Button>
                <Button v-if="canMoveAllSku && hasSelection" :label="ctrans('Partialy Move SKO')" type="white" :icon="faForklift" size="xs" @click="openPartialMoveSku"></Button>
                <ModalConfirmationDelete
                    v-if="canMoveAllSku && hasSelection"
                    :routeDelete="{
                        name: 'grp.models.location.remove_org_stocks',
                        parameters: { location: location_id },
                        method: 'post',
                    }"
                    :extraBody="{ org_stock_ids: selectedOrgStockIds }"
                    :title="ctrans('Remove :count SKO from this location?', { count: selectedStocks.length })"
                    :description="ctrans('The selected SKO will be unlinked from this location. This action cannot be undone.')"
                    :noLabel="ctrans('Yes, remove SKO')"
                    noIcon="fal fa-unlink"
                    @success="onRemovedFromLocation"
                >
                    <template #default="{ changeModel }">
                        <Button :label="ctrans('Remove SKO from Location')" type="white" :icon="faUnlink" size="xs" @click="changeModel"></Button>
                    </template>
                    <template #warning>
                        <div v-if="selectedStocksWithQuantity.length" class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
                            <div class="flex items-center gap-2 font-semibold">
                                <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
                                {{ ctrans('These SKO still have stock in this location. It will be removed and marked as lost:') }}
                            </div>
                            <ul class="mt-2 space-y-0.5 pl-6">
                                <li v-for="stock in selectedStocksWithQuantity" :key="stock.id" class="flex justify-between gap-4">
                                    <span class="whitespace-nowrap font-medium">{{ stock.code }}</span>
                                    <span class="tabular-nums">{{ locale.number(Number(stock.quantity)) }}</span>
                                </li>
                            </ul>
                        </div>
                    </template>
                </ModalConfirmationDelete>
                <Button v-if="discontinue_preview_route" :label="ctrans('Discontinue')" type="white" :icon="faBan" size="xs" :disabled="!hasSelection" @click="isDiscontinuePreviewOpen = true"></Button>
                <Button v-if="create_order_route" :label="ctrans('Create Order')" type="white" :icon="faShoppingCart" size="xs" :disabled="!hasSelection" :loading="isCreatingOrder" @click="onCreateOrder"></Button>
          </template>
        <template #cell(state)="{ item: stock }">
            <Icon :data="stock.state"></Icon>
        </template>
        <template #cell(type)="{ item: stock }">
            <FontAwesomeIcon v-if="stock.type" :icon="stock.type == 'picking' ? faCheck : faHandPaper  " :data="stock.type" fixed-width></FontAwesomeIcon>
        </template>
        <template #cell(org_sku)="{ item: stock }">
            <Link :href="orgStockHref(stock) as string" class="primaryLink">
                {{ stock["organisation_code"] }}
            </Link>
        </template>

        <template #cell(code)="{ item: stock }">
            <span class="whitespace-nowrap">
                <Link :href="orgStockHref(stock) as string" class="primaryLink">
                    {{ stock["code"] }}
                </Link>
                <span v-for="(unNumber, index) in stock.un_numbers ?? []" :key="index"
                    v-tooltip="unNumber.shipping_name ? ctrans('Dangerous goods: :name', { name: unNumber.shipping_name }) : ctrans('Dangerous goods')"
                    class="border border-red-700 rounded-sm px-1 text-red-700 bg-amber-500 ml-1">
                    {{ unNumber.number }}
                </span>
            </span>
        </template>
        <template #cell(name)="{ item: stock }">
            <div class="flex gap-3">
                {{ stock["name"] }} <span v-if="stock?.is_on_demand"
												class="text-[10px] px-1.5 rounded bg-amber-100 text-amber-700">
												On Demand
											</span>
                <span v-if="stock?.is_missing_artefact"
                    class="text-[10px] px-1.5 rounded bg-amber-100 text-amber-700 whitespace-nowrap"
                    v-tooltip="ctrans('Made in-house but no artefact (recipe) is attached')">
                    {{ ctrans('No artefact') }}
                </span>
            </div>
        </template>
        <template #cell(family_code)="{ item: stock }">
            <!--suppress TypeScriptUnresolvedReference -->
            <Link v-if="stock.family_slug" :href="stockFamilyRoute(stock)" class="secondaryLink">
                {{ stock["family_code"] }}
            </Link>
        </template>
        <!-- <template #cell(type)="{ item: stock }">
            {{ stock.type ?? "" }}
        </template> -->

        <template #cell(picking_priority)="{ item: stock }">
            {{ stock.picking_priority ?? "" }}
        </template>

        <template #cell(value)="{ item: stock }">
            {{ locale.currencyFormat(stock.currency_code, stock.value) }}
        </template>

        <template #cell(dropshipping_pipe)="{ item: stock }">
            {{ stock.dropshipping_pipe ?? "" }}
        </template>

        <template #cell(quantity)="{ item: stock }">
            <div class="text-right">
                <FractionDisplay v-if="stock.pick_fractional?.length > 0" :fractionData="stock.pick_fractional"/>
                <span v-else>
                    {{ stock.quantity }}
                </span>
            </div>
        </template>

        <template #cell(packed)="{ item: stock }">
            <div class="flex items-start gap-2">
                <LoadingIcon v-if="packingIds[stock.location_org_stock_id]" />
                <Checkbox
                    v-else
                    :modelValue="stock.is_packed"
                    binary
                    @update:modelValue="(value: boolean) => onTogglePacked(stock, value)"
                />
                <div v-if="stock.packed_at" class="text-xs leading-tight">
                    <div class="text-gray-700">{{ stock.packed_by }}</div>
                    <div class="text-gray-500">{{ useFormatTime(stock.packed_at, { formatTime: "short-datetime" }) }}</div>
                    <div v-if="!stock.is_packed" class="text-amber-600">
                        {{ ctrans("Packed :packed, now :quantity: tick again once packed", { packed: stock.packed_quantity, quantity: stock.quantity }) }}
                    </div>
                </div>
            </div>
        </template>

        <template #cell(notes)="{ item: stock }">
            {{ stock.notes ?? "" }}
        </template>

        <template #cell(woc)="{ item }">
            <span v-if="item.woc !== null" class="tabular-nums">{{ item.woc }}w</span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(unit_cost)="{ item }">
            <span class="tabular-nums">{{ locale.currencyFormat(item.currency_code, item.unit_cost) }}</span>
        </template>

        <template #cell(on_the_way_po_value)="{ item }">
            <span class="tabular-nums">
                {{ locale.currencyFormat(item.currency_code, item.on_the_way_po_value) }}
                <span v-if="item.on_the_way_po_count > 0" class="text-gray-400">({{ item.on_the_way_po_count }})</span>
            </span>
        </template>

         <template #cell(stock_value)="{ item }">
            <span class="tabular-nums">{{ locale.currencyFormat(item.currency_code, item.stock_value) }}</span>
        </template>

        <template #cell(potential_sales)="{ item }">
            <span class="tabular-nums">{{ locale.currencyFormat(item.currency_code, item.potential_sales) }}</span>
        </template>

        <template #cell(margins)="{ item }">
            <span v-if="item.margins" class="tabular-nums whitespace-nowrap"
                v-tooltip="item.margins.shops.map((shopMargin: { shop: string; min: number; max: number }) => `${shopMargin.shop}: ${marginRange(shopMargin)}`).join('\n')">
                {{ marginRange(item.margins) }}
            </span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(stock_cover)="{ item }">
            <span v-if="item.stock_cover !== null" class="tabular-nums whitespace-nowrap">{{ item.stock_cover.toFixed(1) }} mo</span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(sales_org_currency_external)="{ item }">
            <span class="tabular-nums">{{ locale.currencyFormat(item.currency_code, item.sales_org_currency_external) }}</span>
        </template>

        <template #cell(gross_profit)="{ item }">
            <span
                v-tooltip="item.gross_profit_percentage !== null ? `${item.gross_profit_percentage}%` : undefined"
                class="tabular-nums"
                :class="item.gross_profit_percentage !== null ? 'cursor-help' : ''"
            >{{ locale.currencyFormat(item.currency_code, item.gross_profit) }}</span>
        </template>

        <template #cell(sales_org_currency_external_delta)="{ item }">
            <div v-if="item.sales_org_currency_external_delta">
                <span>{{ item.sales_org_currency_external_delta.formatted }}</span>
                <FontAwesomeIcon
                    :icon="getIntervalChangesIcon(item.sales_org_currency_external_delta.is_positive)?.icon"
                    class="text-xxs md:text-sm"
                    :class="[
                        getIntervalChangesIcon(item.sales_org_currency_external_delta.is_positive).class,
                        getIntervalStateColor(item.sales_org_currency_external_delta.is_positive),
                    ]"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
            <div v-else>
                <FontAwesomeIcon :icon="faMinus" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
                <FontAwesomeIcon :icon="faMinus" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
                <FontAwesomeIcon :icon="faEquals" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
            </div>
        </template>

        <template #cell(invoices)="{ item }">
            <span class="tabular-nums">{{ item.invoices }}</span>
        </template>

        <template #cell(invoices_delta)="{ item }">
            <div v-if="item.invoices_delta">
                <span>{{ item.invoices_delta.formatted }}</span>
                <FontAwesomeIcon
                    :icon="getIntervalChangesIcon(item.invoices_delta.is_positive)?.icon"
                    class="text-xxs md:text-sm"
                    :class="[
                        getIntervalChangesIcon(item.invoices_delta.is_positive).class,
                        getIntervalStateColor(item.invoices_delta.is_positive),
                    ]"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
            <div v-else>
                <FontAwesomeIcon :icon="faMinus" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
                <FontAwesomeIcon :icon="faMinus" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
                <FontAwesomeIcon :icon="faEquals" class="text-xxs md:text-sm" fixed-width aria-hidden="true" />
            </div>
        </template>

        <template #cell(product_count)="{ item }">
            <Link :href="orgStockRouteProductIndex(item) as string" class="primaryLink">
                {{ item.product_count }}
            </Link>
        </template>

        <template #cell(locations_list)="{ item }">
            <div v-if="item.locations_list?.length" class="space-y-0.5 text-sm">
                <div v-for="location in item.locations_list" :key="location.slug" class="flex justify-between gap-6 max-w-xs">
                    <Link :href="route('grp.org.warehouses.show.infrastructure.locations.show', [item.organisation_slug, item.warehouse_slug, location.slug])" class="whitespace-nowrap text-gray-700 hover:underline">
                        {{ location.code }}
                    </Link>
                    <span class="tabular-nums">{{ locale.number(location.quantity) }}</span>
                </div>
            </div>
            <span v-else class="text-gray-400">{{ ctrans("No locations") }}</span>
        </template>

        <template #cell(next_deliveries)="{ item }">
            <div v-if="item.next_deliveries?.length" class="space-y-0.5 text-sm">
                <div v-for="delivery in item.next_deliveries" :key="delivery.type + delivery.slug" class="flex justify-between gap-6 max-w-md" :class="delivery.type === 'purchase_order' ? 'text-gray-400' : ''">
                    <span class="flex items-center gap-1.5 whitespace-nowrap">
                        <FontAwesomeIcon :icon="delivery.type === 'stock_delivery' ? faTruck : faClipboard" fixed-width aria-hidden="true" v-tooltip="delivery.type === 'stock_delivery' ? ctrans('Stock delivery') : ctrans('Purchase order not yet on a delivery')" />
                        <Link :href="nextDeliveryRoute(item, delivery)" class="hover:underline" :class="delivery.type === 'stock_delivery' ? 'text-gray-700' : 'text-gray-400'">
                            {{ delivery.reference }}
                        </Link>
                        <span class="text-xs italic">{{ delivery.state_label }}</span>
                    </span>
                    <span class="tabular-nums whitespace-nowrap font-semibold">
                        <template v-if="delivery.skos !== null">+{{ locale.number(delivery.skos) }} <span class="text-xs font-normal">{{ ctrans("SKOs") }}</span></template>
                        <template v-else>+{{ locale.number(delivery.units) }} <span class="text-xs font-normal">{{ ctrans("units") }}</span></template>
                    </span>
                </div>
            </div>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(quantity_in_locations)="{ item }">
            <span class="tabular-nums">{{ locale.number(item.quantity_in_locations) }}</span>
        </template>

        <template #cell(org_stock_lpp_value)="{ item }">
            <span v-if="item.org_stock_lpp_value">{{ locale.currencyFormat(item.currency_code, item.org_stock_lpp_value) }}</span>
        </template>

        <template #cell(org_stock_wac_value)="{ item }">
            <span v-if="item.org_stock_wac_value != null">{{ locale.currencyFormat(item.currency_code, item.org_stock_wac_value) }}</span>
        </template>

        <template #cell(org_stock_fifo_value)="{ item }">
            <span v-if="item.org_stock_fifo_value != null">{{ locale.currencyFormat(item.currency_code, item.org_stock_fifo_value) }}</span>
        </template>

        <template #cell(sold_within_1y)="{ item }">
            <Icon :data="item.sold_within_1y" />
        </template>

        <template #cell(non_moving_1y)="{ item }">
            <span class="tabular-nums">{{ locale.number(item.non_moving_1y) }}</span>
        </template>

        <template #cell(actions)="{ item: stock }">
            <div v-if="layout.app.environment === 'local'" class="flex justify-end">
                <ModalConfirmationDelete
                    :routeDelete="{
                        name: 'grp.models.location_org_stock.delete',
                        parameters: { 
                            locationOrgStock: stock.location_org_stock_id
                        },
                    }"
                    :title="ctrans('Are you sure you want to unlink this SKO from the location?')"
                    :description="ctrans(':qty stock will be removed and marked as lost!', { qty: locale.number(Number(stock.quantity)) })"
                    isFullLoading
                    :noLabel="ctrans('Yes, unlink SKO :code', { code: stock.code })"
                    noIcon="fal fa-unlink"
                >
                    <template #default="{ changeModel, isLoadingdelete }">
                        <div
                            @click="changeModel"
                            class="cursor-pointer text-red-500 opacity-50 hover:opacity-100"
                            v-tooltip="ctrans('Unlink from location')"
                        >
                            <LoadingIcon v-if="isLoadingdelete" />
                            <FontAwesomeIcon v-else :icon="faUnlink" fixed-width aria-hidden="true" />
                        </div>
                    </template>
                </ModalConfirmationDelete>
            </div>
        </template>



    </Table>

    <OrgStockDiscontinuePreviewModal
        v-if="discontinue_preview_route"
        :isOpen="isDiscontinuePreviewOpen"
        :orgStockIds="selectedOrgStockIds"
        :previewRoute="discontinue_preview_route"
        :discontinueRoute="discontinue_route"
        @onClose="isDiscontinuePreviewOpen = false"
        @onDone="() => { isDiscontinuePreviewOpen = false; selectedRows = {}; key++ }"
    />

    <Dialog
        :header="ctrans('Move All SKO')"
        v-model:visible="isOpenMoveAllSku"
        modal
        closable
        :content-style="{ width: '500px', overflow : 'visible' }"
    >
        <div class="px-2">
            <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Move to location') }} <span class="text-red-500">*</span></label>
            <PureMultiselectInfiniteScroll
                mode="single"
                v-model="form.location_id"
                :fetchRoute="{
                    name: 'grp.org.warehouses.show.infrastructure.locations.index',
                    parameters: {
                        organisation: routeParams.organisation,
                        warehouse: routeParams.warehouse,
                    },
                }"
                valueProp="id"
                labelProp="code"
                :placeholder="ctrans('Select a location')"
            />

            <label class="mt-4 flex items-center gap-2 cursor-pointer">
                <PureCheckbox v-model="form.remove_after_move" />
                <span>{{ ctrans('Remove after move') }}</span>
            </label>

            <div class="mt-4">
                <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Transfer Reason') }}</label>
                <Multiselect
                    v-model="form.reason"
                    :options="transferReasonOptions"
                    :placeholder="ctrans('Select your reason')"
                    :canClear="false"
                    mode="single"
                    :closeOnSelect="true"
                    :canDeselect="false"
                    :searchable="true"
                />
            </div>

            <div class="mt-4">
                <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Note') }}</label>
                <textarea
                    v-model.trim="form.note"
                    :rows="2"
                    :placeholder="ctrans('Add a note (Optional)')"
                    class="block w-full rounded-md border-gray-300 placeholder:text-gray-400 shadow-sm focus:ring-indigo-500 sm:text-sm"
                />
            </div>
        </div>

        <template #footer>
            <div class="flex justify-end gap-2">
                <Button type="cancel" :label="ctrans('Cancel')" @click="onCancelMoveAllSku" />
                <Button type="save" :label="ctrans('Save')" :loading="form.processing" :disabled="!form.location_id" @click="onSaveMoveAllSku" />
            </div>
        </template>
    </Dialog>

    <Dialog
        :header="ctrans('Partialy Move SKO')"
        v-model:visible="isOpenPartialMove"
        modal
        closable
        :content-style="{ width: '720px', overflow: 'visible' }"
    >
        <div class="px-2 space-y-4">
            <div>
                <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Move to location') }} <span class="text-red-500">*</span></label>
                <PureMultiselectInfiniteScroll
                    mode="single"
                    v-model="partialForm.location_id"
                    :fetchRoute="{
                        name: 'grp.org.warehouses.show.infrastructure.locations.index',
                        parameters: {
                            organisation: routeParams.organisation,
                            warehouse: routeParams.warehouse,
                        },
                    }"
                    valueProp="id"
                    labelProp="code"
                    :placeholder="ctrans('Select a location')"
                />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Transfer Reason') }}</label>
                    <Multiselect
                        v-model="partialForm.reason"
                        :options="transferReasonOptions"
                        :placeholder="ctrans('Select your reason')"
                        :canClear="false"
                        mode="single"
                        :closeOnSelect="true"
                        :canDeselect="false"
                        :searchable="true"
                    />
                </div>
                <div>
                    <label class="block mb-1 text-sm text-gray-600">{{ ctrans('Note') }}</label>
                    <textarea
                        v-model.trim="partialForm.note"
                        :rows="2"
                        :placeholder="ctrans('Add a note (Optional)')"
                        class="block w-full rounded-md border-gray-300 placeholder:text-gray-400 shadow-sm focus:ring-indigo-500 sm:text-sm"
                    />
                </div>
            </div>

            <DataTable :value="partialForm.org_stocks" class="border border-gray-200 rounded-md" scrollable scrollHeight="360px">
                <Column field="code" :header="ctrans('Reference')">
                    <template #body="{ data }">
                        <div class="flex flex-col">
                            <span class="font-medium">{{ data.code }}</span>
                            <span class="text-xs text-gray-500">{{ data.name }}</span>
                        </div>
                    </template>
                </Column>
                <Column :header="ctrans('Available')">
                    <template #body="{ data }">
                        <span class="tabular-nums">{{ data.available }}</span>
                    </template>
                </Column>
                <Column :header="ctrans('Quantity to move')">
                    <template #body="{ data }">
                        <PureInputNumber
                            v-model="data.quantity_to_move"
                            :minValue="0"
                            :maxValue="data.available"
                            :disabled="data.remove_after_move"
                        />
                    </template>
                </Column>
                <Column :header="ctrans('Remove after move')">
                    <template #body="{ data }">
                        <div class="flex justify-center">
                            <PureCheckbox v-model="data.remove_after_move" @update:modelValue="onToggleRemoveAfterMove(data)" />
                        </div>
                    </template>
                </Column>
            </DataTable>
        </div>

        <template #footer>
            <div class="flex justify-end gap-2">
                <Button type="cancel" :label="ctrans('Cancel')" @click="onCancelPartialMoveSku" />
                <Button type="save" :label="ctrans('Save')" :loading="partialForm.processing" :disabled="!isPartialMoveValid" @click="onSavePartialMoveSku" />
            </div>
        </template>
    </Dialog>
</template>
