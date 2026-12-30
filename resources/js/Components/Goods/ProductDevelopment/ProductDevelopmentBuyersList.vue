<!--
  - Author Louis Perez
  - Created on 26-10-2026-17h-40m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { nextTick, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ProductDevelopmentRemoteSelect from "@/Components/Goods/ProductDevelopment/ProductDevelopmentRemoteSelect.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faShoppingCart, faCheckCircle, faClock, faCheck, faUndo, faTimes, faInfoCircle, faLink, faUnlink, faClipboardList, faMagic } from "@fal"
library.add(faShoppingCart, faCheckCircle, faClock, faCheck, faUndo, faTimes, faInfoCircle, faLink, faUnlink, faClipboardList, faMagic)

interface LinkedPurchaseOrder {
    id: number
    reference: string
    organisation: string
    state: string
    date: string | null
    linked: "auto" | "manual"
    estimated_delivery: string | null
    is_draft: boolean
    ordered: number | null
    received: number | null
    on_order: number
    route: routeType
}

interface Row {
    trade_unit_id: number
    code: string
    name: string
    route: routeType
    skus: string[]
    required: number
    in_stock: number
    available: number
    on_order: number
    outstanding: number
    approved: boolean
    status: string
    purchase: { confirmed_at: string | null, confirmed_by: string | null, note: string | null } | null
    purchase_orders: LinkedPurchaseOrder[]
    suggested_purchase_orders: Pick<LinkedPurchaseOrder, "id" | "reference" | "organisation" | "state" | "ordered" | "route">[]
    can_confirm: boolean
    can_undo: boolean
}

const props = defineProps<{
    data: {
        rows: Row[]
        totals: { components: number, approved: number, confirmed: number, covered: number }
        organisation: string | null
        route: routeType
        link: { route: routeType, search_route: routeType } | null
    }
}>()

const formatQuantity = (quantity: number) => Number(quantity.toFixed(3)).toLocaleString()
const formatDate = (date: string | null) => date ? useFormatTime(date, { formatTime: "d MMM yyyy" }) : ""

const confirmDialog = ref<{ row: Row, note: string } | null>(null)
const working = ref<number | null>(null)
const errors = ref<Record<string, string>>({})

/* Linking purchase orders: one per organisation the component is bought for */

const linkPopover = ref<InstanceType<typeof Popover> | null>(null)
const linkRow = ref<Row | null>(null)
const picked = ref<number | null>(null)
const linking = ref<string | null>(null)
const linkErrors = ref<Record<number, string>>({})

function openLink(row: Row, event: Event) {
    const target = event.currentTarget as HTMLElement
    linkRow.value = row
    picked.value = null
    linkPopover.value?.hide()
    nextTick(() => linkPopover.value?.show(event, target))
}

function linkPurchaseOrder(row: Row, purchaseOrderId: number, operation: "link" | "unlink") {
    if (!props.data.link) {
        return
    }
    router.patch(route(props.data.link.route.name, props.data.link.route.parameters), { trade_unit_id: row.trade_unit_id, purchase_order_ids: [purchaseOrderId], operation }, {
        preserveScroll: true,
        only: ["buyers_list", "recentActivity"],
        onStart: () => {
            linking.value = `${row.trade_unit_id}-${purchaseOrderId}`
            delete linkErrors.value[row.trade_unit_id]
        },
        onFinish: () => linking.value = null,
        onSuccess: () => {
            if (operation === "link") {
                linkPopover.value?.hide()
            }
        },
        onError: (validationErrors) => linkErrors.value[row.trade_unit_id] = Object.values(validationErrors).join(" "),
    })
}

function onPicked(option: { value: number, label: string }) {
    if (linkRow.value && !linkRow.value.purchase_orders.some((purchaseOrder) => purchaseOrder.id === option.value)) {
        linkPurchaseOrder(linkRow.value, option.value, "link")
    }
    setTimeout(() => picked.value = null)
}

function send(row: Row, confirmed: boolean, note: string | null) {
    router.patch(route(props.data.route.name, props.data.route.parameters), { trade_unit_id: row.trade_unit_id, confirmed, note }, {
        preserveScroll: true,
        only: ["buyers_list", "recentActivity"],
        onStart: () => working.value = row.trade_unit_id,
        onFinish: () => working.value = null,
        onSuccess: () => { confirmDialog.value = null; errors.value = {} },
        onError: (validationErrors) => errors.value = validationErrors,
    })
}
</script>

<template>
    <section v-if="data" class="overflow-hidden rounded-lg border border-gray-200 bg-white">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-gray-100 px-4 py-3">
            <FontAwesomeIcon icon="fal fa-shopping-cart" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
            <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Buyer's list") }}</h3>
            <span class="text-xs text-gray-500">{{ ctrans(":approved of :total approved for purchasing, :covered covered by stock or orders, :confirmed confirmed bought", { approved: String(data.totals.approved), total: String(data.totals.components), covered: String(data.totals.covered), confirmed: String(data.totals.confirmed) }) }}</span>
        </header>
        <p class="flex items-start gap-2 border-b border-gray-100 bg-gray-50 px-4 py-2 text-xs text-gray-600">
            <FontAwesomeIcon icon="fal fa-info-circle" class="mt-0.5 shrink-0 text-[var(--app-accent)]" fixed-width aria-hidden="true" />
            <span>
                <template v-if="data.organisation">{{ ctrans("Stock and purchase orders of :organisation are found by themselves. Available stock is shared with everything else :organisation sells or makes.", { organisation: data.organisation }) }} </template>
                {{ ctrans("Link a purchase order by hand when the component is bought on another organisation's order; a component can have several.") }}
            </span>
        </p>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-sm">
                <thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-4 py-2">{{ ctrans("Component") }}</th>
                        <th class="px-2 py-2 text-right">{{ ctrans("Needed") }}</th>
                        <th class="px-2 py-2 text-right">{{ ctrans("In stock") }}</th>
                        <th class="px-2 py-2 text-right">{{ ctrans("Available stock") }}</th>
                        <th class="px-2 py-2 text-right">{{ ctrans("On order") }}</th>
                        <th class="px-4 py-2 text-right">{{ ctrans("Still to order") }}</th>
                    </tr>
                </thead>
                <tbody v-for="row in data.rows" :key="row.trade_unit_id" class="border-t border-gray-100">
                    <tr class="align-top">
                        <td class="px-4 pb-1.5 pt-2.5">
                            <a :href="route(row.route.name, row.route.parameters)" class="whitespace-nowrap font-medium text-gray-900 hover:text-[var(--app-accent)]">{{ row.code }}</a>
                            <div class="text-xs text-gray-500">{{ row.name }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">
                                {{ ctrans("For") }}:
                                <template v-for="(sku, index) in row.skus" :key="sku"><span class="whitespace-nowrap text-gray-700">{{ sku }}</span><template v-if="index < row.skus.length - 1">, </template></template>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-2 text-xs">
                                <span class="inline-flex items-center gap-1 whitespace-nowrap" :class="row.approved ? 'text-green-700' : 'text-amber-700'">
                                    <FontAwesomeIcon :icon="row.approved ? 'fal fa-check-circle' : 'fal fa-clock'" fixed-width aria-hidden="true" />
                                    {{ row.status }}
                                </span>
                                <template v-if="row.purchase">
                                    <span><span class="font-medium text-green-700">{{ ctrans("Bought") }}</span><span class="text-gray-500"> · {{ ctrans(":name, :date", { name: row.purchase.confirmed_by ?? "", date: formatDate(row.purchase.confirmed_at) }) }}</span></span>
                                </template>
                                <span v-else-if="row.approved" class="text-gray-400">{{ ctrans("Not confirmed bought yet") }}</span>
                            </div>
                            <div v-if="row.purchase?.note" class="text-xs text-gray-700">{{ row.purchase.note }}</div>
                        </td>
                        <td class="whitespace-nowrap px-2 pb-1.5 pt-2.5 text-right tabular-nums">{{ formatQuantity(row.required) }}</td>
                        <td class="whitespace-nowrap px-2 pb-1.5 pt-2.5 text-right tabular-nums text-gray-600">{{ formatQuantity(row.in_stock) }}</td>
                        <td class="whitespace-nowrap px-2 pb-1.5 pt-2.5 text-right tabular-nums text-gray-600">{{ formatQuantity(row.available) }}</td>
                        <td class="whitespace-nowrap px-2 pb-1.5 pt-2.5 text-right tabular-nums text-gray-600">{{ formatQuantity(row.on_order) }}</td>
                        <td class="whitespace-nowrap px-4 pb-1.5 pt-2.5 text-right tabular-nums">
                            <span v-if="row.outstanding > 0" class="font-semibold text-amber-700">{{ formatQuantity(row.outstanding) }}</span>
                            <span v-else class="inline-flex items-center gap-1 text-xs font-medium text-green-700">
                                <FontAwesomeIcon icon="fal fa-check-circle" fixed-width aria-hidden="true" />
                                {{ ctrans("Covered") }}
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="6" class="px-4 pb-3 pt-1 text-xs">
                            <div class="flex flex-wrap items-start gap-2">
                                <div v-for="purchaseOrder in row.purchase_orders" :key="purchaseOrder.id" class="group flex items-start gap-1.5 rounded border border-gray-200 px-2 py-1 leading-5">
                                    <FontAwesomeIcon icon="fal fa-clipboard-list" class="mt-0.5 shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                                    <span class="whitespace-nowrap">
                                        <span class="flex items-center gap-1">
                                            <Link :href="route(purchaseOrder.route.name, purchaseOrder.route.parameters)" class="font-medium text-gray-800 hover:text-[var(--app-accent)]">{{ purchaseOrder.reference }}</Link>
                                            <FontAwesomeIcon v-if="purchaseOrder.linked === 'auto'" icon="fal fa-magic" class="text-gray-400" fixed-width v-tooltip="ctrans('Found by itself: it orders this component')" :aria-label="ctrans('Found by itself')" />
                                            <span v-if="purchaseOrder.is_draft" class="inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 font-medium text-amber-700" v-tooltip="ctrans('Not counted as on order until it is sent to the supplier')">
                                                <FontAwesomeIcon icon="fal fa-clock" fixed-width aria-hidden="true" />
                                                {{ ctrans("Draft – not sent yet") }}
                                            </span>
                                        </span>
                                        <span class="block text-gray-500">{{ purchaseOrder.organisation }} · {{ purchaseOrder.state }}</span>
                                        <span class="block text-gray-500">
                                            {{ purchaseOrder.ordered !== null ? ctrans(":ordered ordered · :received received", { ordered: formatQuantity(purchaseOrder.ordered), received: formatQuantity(purchaseOrder.received ?? 0) }) : ctrans("not on this PO yet") }}<template v-if="purchaseOrder.estimated_delivery"> · {{ ctrans("Expected :date", { date: formatDate(purchaseOrder.estimated_delivery) }) }}</template>
                                        </span>
                                    </span>
                                    <button v-if="data.link && purchaseOrder.linked === 'manual'" type="button" class="shrink-0 rounded p-1 text-gray-400 opacity-0 transition hover:bg-red-50 hover:text-red-600 focus:opacity-100 group-hover:opacity-100" v-tooltip="ctrans('Unlink')" :aria-label="ctrans('Unlink :reference', { reference: purchaseOrder.reference })" :disabled="linking === `${row.trade_unit_id}-${purchaseOrder.id}`" @click="linkPurchaseOrder(row, purchaseOrder.id, 'unlink')">
                                        <FontAwesomeIcon icon="fal fa-unlink" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                                <span v-if="!row.purchase_orders.length" class="py-1 text-gray-400">{{ ctrans("No purchase orders") }}</span>
                                <button v-if="data.link" type="button" class="flex items-center gap-1 whitespace-nowrap py-1 text-[var(--app-accent)] hover:text-[var(--app-accent-strong)]" @click="(event) => openLink(row, event)">
                                    <FontAwesomeIcon icon="fal fa-link" fixed-width aria-hidden="true" />
                                    {{ ctrans("Link purchase order") }}
                                </button>
                                <span class="ml-auto whitespace-nowrap">
                                    <Button v-if="row.can_undo" type="tertiary" size="xs" :label="ctrans('Undo')" :loading="working === row.trade_unit_id" data-track="action:buyers_list_undo_bought" @click="send(row, false, null)">
                                        <template #icon><FontAwesomeIcon icon="fal fa-undo" class="text-orange-500" fixed-width aria-hidden="true" /></template>
                                    </Button>
                                    <Button v-else-if="row.can_confirm" type="tertiary" size="xs" :label="ctrans('Confirm bought')" data-track="action:buyers_list_confirm_bought" @click="confirmDialog = { row, note: '' }">
                                        <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                                    </Button>
                                </span>
                            </div>
                            <div v-if="data.link && row.suggested_purchase_orders.length" class="mt-2 rounded border border-dashed border-gray-200 bg-gray-50 px-2 py-1.5">
                                <p class="text-gray-500">{{ ctrans("Found on, not linked yet") }}</p>
                                <div class="mt-1 flex flex-wrap items-start gap-2">
                                    <div v-for="purchaseOrder in row.suggested_purchase_orders" :key="purchaseOrder.id" class="flex items-start gap-1.5 leading-5">
                                        <span class="whitespace-nowrap">
                                            <Link :href="route(purchaseOrder.route.name, purchaseOrder.route.parameters)" class="font-medium text-gray-700 hover:text-[var(--app-accent)]">{{ purchaseOrder.reference }}</Link>
                                            <span class="block text-gray-500">{{ purchaseOrder.organisation }} · {{ purchaseOrder.state }}<template v-if="purchaseOrder.ordered !== null"> · {{ ctrans(":quantity ordered", { quantity: formatQuantity(purchaseOrder.ordered) }) }}</template></span>
                                        </span>
                                        <button type="button" class="flex shrink-0 items-center gap-1 rounded px-1 py-0.5 text-[var(--app-accent)] hover:bg-[var(--app-accent-soft)] hover:text-[var(--app-accent-strong)] disabled:opacity-50" :aria-label="ctrans('Link :reference to :code', { reference: purchaseOrder.reference, code: row.code })" :disabled="linking === `${row.trade_unit_id}-${purchaseOrder.id}`" data-track="action:buyers_list_link_suggested_purchase_order" @click="linkPurchaseOrder(row, purchaseOrder.id, 'link')">
                                            <FontAwesomeIcon icon="fal fa-link" fixed-width aria-hidden="true" />
                                            {{ ctrans("Link") }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <p v-if="linkErrors[row.trade_unit_id]" class="mt-1 text-red-600">{{ linkErrors[row.trade_unit_id] }}</p>
                        </td>
                    </tr>
                </tbody>
                <tbody v-if="!data.rows.length">
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-400">{{ ctrans("No components yet. Add them per SKU in Formulation & trial runs.") }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Popover ref="linkPopover">
            <div v-if="linkRow && data.link" class="w-80 space-y-2 text-sm">
                <p class="text-xs text-gray-500">{{ ctrans("Link a purchase order to :code", { code: linkRow.code }) }}</p>
                <ProductDevelopmentRemoteSelect v-model="picked" :searchRoute="data.link.search_route" :placeholder="ctrans('Search by reference')" @picked="onPicked" />
                <p class="text-xs text-gray-500">{{ ctrans("Purchase orders of the making organisation are found by themselves. Link one here when the component is bought on another organisation's order, or split across orders.") }}</p>
                <p v-if="linkRow && linkErrors[linkRow.trade_unit_id]" class="text-xs text-red-600">{{ linkErrors[linkRow.trade_unit_id] }}</p>
            </div>
        </Popover>

        <Dialog :visible="!!confirmDialog" modal :header="confirmDialog ? ctrans('Confirm :code is bought', { code: confirmDialog.row.code }) : ''" :style="{ width: '28rem' }" :breakpoints="{ '640px': '94vw' }" @update:visible="(visible) => !visible && (confirmDialog = null)">
            <div v-if="confirmDialog" class="space-y-2 text-sm">
                <p class="text-gray-600">{{ ctrans(":quantity needed for :skus.", { quantity: formatQuantity(confirmDialog.row.required), skus: confirmDialog.row.skus.join(", ") }) }}</p>
                <label class="block text-xs text-gray-500">{{ ctrans("Note (optional)") }}</label>
                <InputText v-model="confirmDialog.note" maxlength="255" class="w-full" :placeholder="ctrans('e.g. PO 1234, 600 ordered from Glassworks')" />
                <p v-if="Object.keys(errors).length" class="text-xs text-red-600">{{ Object.values(errors)[0] }}</p>
            </div>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="confirmDialog = null">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Confirm bought')" :loading="working === confirmDialog?.row.trade_unit_id" @click="confirmDialog && send(confirmDialog.row, true, confirmDialog.note || null)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </section>
</template>
