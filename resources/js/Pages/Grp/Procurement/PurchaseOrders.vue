<!--
  - Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
  - Created: Wed, 22 Feb 2023 12:20:38 Central European Standard Time, Malaga, Spain
  - Copyright (c) 2023, Inikoo LTD
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Head, router } from "@inertiajs/vue3"
import qs from "qs"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import TablePurchaseOrders from "@/Components/Tables/Grp/Org/Procurement/TablePurchaseOrders.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SupplierPurchaseOrdersImportDialog from "@/Components/SupplyChain/SupplierPurchaseOrdersImportDialog.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheckCircle, faCheckDouble, faExclamationCircle, faFileExcel, faGhost, faPaperPlane, faSeedling, faShare, faSignOutAlt, faSpellCheck, faTimesCircle } from "@fal"
import { faFilePdf, faHandHoldingUsd } from "@fas"

library.add(
    faShare,
    faSeedling,
    faSpellCheck,
    faSignOutAlt,
    faGhost,
    faExclamationCircle,
    faTimesCircle,
    faCheckDouble,
    faCheckCircle,
    faPaperPlane,
    faFileExcel,
    faFilePdf,
    faHandHoldingUsd,
)

type FilterOption = { label: string; value: string; count: number; tooltip?: string }

const props = defineProps<{
    pageHead: object
    title: string
    data: object
    filterOptions?: { organisation?: FilterOption[]; supplier?: FilterOption[] }
    purchase_orders_import?: { preview_route: routeType; import_route: routeType; order_columns: { heading: string; organisation: string }[] } | null
    oneRowPerPurchaseOrder?: boolean
    selected_purchase_orders_pdf?: { route: routeType; max: number } | null
    selected_purchase_orders_money_request?: { route: routeType; max: number } | null
}>()

const isImportDialogOpen = ref(false)

const selectedPurchaseOrderIds = ref<number[]>([])
const isOverSelectedPdfLimit = computed(() => !!props.selected_purchase_orders_pdf && selectedPurchaseOrderIds.value.length > props.selected_purchase_orders_pdf.max)
const selectedPurchaseOrdersPdfUrl = computed(() => {
    const pdf = props.selected_purchase_orders_pdf
    if (!pdf || !selectedPurchaseOrderIds.value.length || isOverSelectedPdfLimit.value) {
        return null
    }

    return route(pdf.route.name, { ...(pdf.route.parameters as Record<string, unknown>), ids: selectedPurchaseOrderIds.value })
})

const openSelectedPurchaseOrdersPdf = () => {
    if (selectedPurchaseOrdersPdfUrl.value) {
        window.open(selectedPurchaseOrdersPdfUrl.value, "_blank")
    }
}

const clientSlugByPurchaseOrderId = new Map<number, string>()
watch(
    () => (props.data as { data?: { id: number; organisation_slug?: string | null }[] })?.data,
    (purchaseOrders) => (purchaseOrders ?? []).forEach((purchaseOrder) => purchaseOrder.organisation_slug && clientSlugByPurchaseOrderId.set(purchaseOrder.id, purchaseOrder.organisation_slug)),
    { immediate: true },
)

const selectedClientSlugs = computed(() => [...new Set(selectedPurchaseOrderIds.value.map((id) => clientSlugByPurchaseOrderId.get(id)).filter(Boolean))] as string[])
const moneyRequestBlocker = computed(() => {
    const moneyRequest = props.selected_purchase_orders_money_request
    if (!moneyRequest) {
        return null
    }
    if (!selectedPurchaseOrderIds.value.length) {
        return ctrans("Tick purchase orders in the list to ask their AW company for the money they need")
    }
    if (selectedPurchaseOrderIds.value.length > moneyRequest.max) {
        return ctrans("Select at most :max purchase orders", { max: moneyRequest.max })
    }
    if (selectedClientSlugs.value.length > 1) {
        return ctrans("A money request is for one AW company: tick purchase orders of only one of them")
    }

    return null
})

const openSelectedPurchaseOrdersMoneyRequest = () => {
    const moneyRequest = props.selected_purchase_orders_money_request
    if (!moneyRequest || moneyRequestBlocker.value) {
        return
    }
    router.visit(
        route(moneyRequest.route.name, {
            ...(moneyRequest.route.parameters as Record<string, unknown>),
            ...(selectedClientSlugs.value[0] ? { client: selectedClientSlugs.value[0] } : {}),
            purchase_orders: selectedPurchaseOrderIds.value,
        }),
    )
}

const currentQuery = () => qs.parse(location.search.substring(1)) as Record<string, any>
const organisation = ref<string | null>(currentQuery().filter?.organisation ?? null)
const supplier = ref<string | null>(currentQuery().filter?.supplier ?? null)

watch([organisation, supplier], () => {
    const query = currentQuery()
    query.filter = { ...(query.filter ?? {}), organisation: organisation.value || undefined, supplier: supplier.value || undefined }
    delete query.page
    router.get(`${location.pathname}?${qs.stringify(query, { skipNulls: true })}`, {}, { preserveState: true, preserveScroll: true, replace: true })
})
</script>

<template>
    <Head :title="capitalize(title)"/>
    <PageHeading :data="pageHead">
        <template v-if="purchase_orders_import || selected_purchase_orders_pdf || selected_purchase_orders_money_request" #other>
            <Button
                v-if="selected_purchase_orders_pdf"
                v-tooltip.bottom="isOverSelectedPdfLimit ? ctrans('Select at most :max purchase orders', { max: selected_purchase_orders_pdf.max }) : ctrans('Tick purchase orders in the list to download them as one PDF, grouped by supplier')"
                type="tertiary"
                key="1"
                :label="selectedPurchaseOrderIds.length ? ctrans('Download PDF (:count)', { count: selectedPurchaseOrderIds.length }) : ctrans('Download PDF')"
                :disabled="!selectedPurchaseOrdersPdfUrl"
                data-track="action:selected-purchase-orders-pdf"
                @click="openSelectedPurchaseOrdersPdf"
            >
                <template #icon>
                    <FontAwesomeIcon icon="fas fa-file-pdf" :class="selectedPurchaseOrdersPdfUrl ? 'text-red-500' : 'text-gray-400'" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button
                v-if="selected_purchase_orders_money_request"
                v-tooltip.bottom="moneyRequestBlocker ?? ctrans('Open a new money request with only the ticked purchase orders')"
                type="tertiary"
                key="3"
                :label="selectedPurchaseOrderIds.length ? ctrans('Request money (:count)', { count: selectedPurchaseOrderIds.length }) : ctrans('Request money')"
                :disabled="!!moneyRequestBlocker"
                data-track="action:selected-purchase-orders-money-request"
                @click="openSelectedPurchaseOrdersMoneyRequest"
            >
                <template #icon>
                    <FontAwesomeIcon icon="fas fa-hand-holding-usd" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button
                v-if="purchase_orders_import"
                v-tooltip.bottom="ctrans('Upload the supplier sheet with Order Cartons columns (UK, SK, ES…): one draft purchase order per organisation, previewed before anything is created')"
                type="secondary"
                key="2"
                :label="ctrans('Import Excel')"
                @click="isImportDialogOpen = true"
            >
                <template #icon>
                    <FontAwesomeIcon icon="fas fa-file-excel" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </PageHeading>
    <div v-if="filterOptions?.organisation?.length" class="flex flex-wrap gap-x-4 gap-y-2 px-4 pt-3">
        <PillFilterBar :label="ctrans('AW company')" :options="filterOptions.organisation" :selected="organisation" @select="(value) => (organisation = value)" />
        <PillFilterBar v-if="filterOptions.supplier?.length" dropdown :label="ctrans('Supplier')" :options="filterOptions.supplier" :selected="supplier" @select="(value) => (supplier = value)" />
    </div>
    <TablePurchaseOrders
        :data="data"
        :oneRowPerPurchaseOrder="oneRowPerPurchaseOrder"
        :selectable="!!selected_purchase_orders_pdf"
        @selectPurchaseOrders="(ids) => (selectedPurchaseOrderIds = ids)"
    />
    <SupplierPurchaseOrdersImportDialog
        v-if="purchase_orders_import"
        v-model:visible="isImportDialogOpen"
        :previewRoute="purchase_orders_import.preview_route"
        :importRoute="purchase_orders_import.import_route"
        :orderColumns="purchase_orders_import.order_columns"
    />
</template>
