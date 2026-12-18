<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Sat, 22 Oct 2022 18:57:31 British Summer Time, Sheffield, UK
  -  Copyright (c) 2022, Raul A Perusquia Flores
  -->


<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
    faInventory,
    faBox,
    faClock,
    faCameraRetro,
    faPaperclip,
    faCube,
    faHandReceiving, faClipboard, faPoop, faScanner, faDollarSign,
    faExclamationCircle,
    faMoneyCheckEditAlt,
    faChartLine,
    faBoxAlt,
    faChevronDown,
    faBalanceScale
} from "@fal"
import {
faCloudRainbow,
faShoppingCart,
faShoppingBasket,
faInventory as faInventorySolid,
} from "@fas"
import Breadcrumb from 'primevue/breadcrumb'
import { computed, defineAsyncComponent, inject, ref } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import ModelDetails from "@/Components/ModelDetails.vue"
import TableOrgStockSupplierProducts from "@/Components/Tables/Grp/Org/Inventory/TableOrgStockSupplierProducts.vue"
import TableProducts from "@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import TableLocations from "@/Components/Tables/Grp/Org/Inventory/TableLocations.vue"
import StockShowcase from "@/Components/Showcases/Grp/StockShowcase.vue"
import { capitalize } from "@/Composables/capitalize"
import TablePurchaseOrders from "@/Components/Tables/Grp/Org/Procurement/TablePurchaseOrders.vue"
import TableOrgStockMovements from "@/Components/Tables/Grp/Org/Inventory/TableOrgStockMovements.vue"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import OrgStockDiscontinuePreviewModal from "@/Components/Warehouse/Inventory/OrgStockDiscontinuePreviewModal.vue"
import OrgStockEphemeralNote from "@/Components/Warehouse/Inventory/OrgStockEphemeralNote.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import TableTradeUnits from "@/Components/Tables/Grp/Goods/TableTradeUnits.vue"
import { faWarning } from "@fortawesome/free-solid-svg-icons"
import { Message } from "primevue"
import TableStockCustomerClaims from "@/Components/Tables/Grp/Org/CRM/TableStockCustomerClaims.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import TableArtefactBatches from "@/Components/Tables/Grp/Org/Production/TableArtefactBatches.vue"
import TableArtefactRecipe from "@/Components/Tables/Grp/Org/Production/TableArtefactRecipe.vue"
import TableArtefactCompliance from "@/Components/Tables/Grp/Org/Production/TableArtefactCompliance.vue"
import ArtefactLabels from "@/Components/Production/Artefact/ArtefactLabels.vue"
import StocksManagement from "@/Components/Warehouse/Inventory/StocksManagement/StocksManagement.vue"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue"
import SalesAnalysis from "@/Components/SalesAnalysis/SalesAnalysis.vue"
import OrgStockFifo from "@/Components/Warehouse/Inventory/OrgStockFifo.vue"
import OrgStockRevalueDialog, { type OrgStockRevalue } from "@/Components/Warehouse/Inventory/OrgStockRevalueDialog.vue"

library.add(
    faInventory,
    faBox,
    faClock,
    faCameraRetro,
    faPaperclip,
    faCube,
    faHandReceiving,
    faClipboard,
    faPoop,
    faScanner,
    faDollarSign,
    faCloudRainbow,
    faMoneyCheckEditAlt,
    faChartLine,
    faChevronDown,
    faShoppingCart,
    faShoppingBasket,
    faInventorySolid,
    faBoxAlt,
    faBalanceScale
)


const ModelChangelog = defineAsyncComponent(() => import("@/Components/ModelChangelog.vue"))

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes,
    tabs: TSTabs
    mini_breadcrumbs? : any[]
    showcase?: object
    sales_analysis?: object
    sales_analysis_teaser?: object
    supplier_products?: object
    locations?: object
    purchase_orders?: {}
    products?: {}
    trade_units?: {}
    stock_history?: {}
    purchase_history?: {}
    fifo?: {}
    master: {}
    masterRoute: routeType | null
    history?: {}
    feedbacks?: {}
    artefact_current_orders?: {}
    artefact_batches?: {}
    artefact_manufacture_tasks?: {}
    artefact_labels?: {}
    artefact_compliance?: {}
    reasons: {
        increase: [],
        decrease: [],
        transfer: [],
    }
    org_stock_id: number
    can_link_supplier_products?: boolean
    can_set_preferred_supplier?: boolean
    can_create_supplier_products?: boolean
    discontinue_preview_route: routeType
    discontinue_route: routeType
    ephemeral_note: { text: string, author: string | null, set_at: string | null, expires_at: string } | null
    ephemeral_note_route: routeType | null
    revalue: OrgStockRevalue | null
}>()

const isDiscontinuePreviewOpen = ref(false)
const isRevalueOpen = ref(false)

let currentTab = ref(props.tabs.current)
const deferredPropsOfTab: Record<string, string[]> = { showcase: ["sales_analysis_teaser"], sales_analysis: ["sales_analysis"] }
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab, deferredPropsOfTab[tabSlug] ?? [])

const locale = inject("locale", aikuLocaleStructure)
const stocksManagement = computed(() => (props.showcase as any)?.stocks_management)
const showHeaderStats = computed(() => !!stocksManagement.value && currentTab.value !== "showcase")

const component = computed(() => {

    const components = {
        showcase: StockShowcase,
        feedbacks: TableStockCustomerClaims,
        locations: TableLocations,
        supplier_products: TableOrgStockSupplierProducts,
        products: TableProducts,
        trade_units: TableTradeUnits,
        sales_analysis: SalesAnalysis,
        stock_history: TableOrgStockMovements,
        purchase_history: TableOrgStockMovements,
        fifo: OrgStockFifo,
        details: ModelDetails,
        history: TableHistories,
        purchase_orders: TablePurchaseOrders,
        artefact_current_orders: TableArtefactBatches,
        artefact_batches: TableArtefactBatches,
        artefact_manufacture_tasks: TableArtefactRecipe,
        artefact_labels: ArtefactLabels,
        artefact_compliance: TableArtefactCompliance,
    }
    return components[currentTab.value]

})

</script>


<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #afterTitle2>
            <Link
                v-if="master"
                :href="masterRoute?.name ? route(masterRoute.name, masterRoute.parameters) : ''"
                v-tooltip="ctrans('Go to Master')"
            >
                <FontAwesomeIcon
                    icon="fas fa-cloud-rainbow"
                    color="#4B0082"
                    fixed-width
                />
            </Link>
        </template>

        <template #button-revalue="{ action }">
            <Button type="tertiary" :icon="action.icon" :label="action.label" @click="isRevalueOpen = true" />
        </template>

        <template #button-discontinue="{ action }">
            <Button :style="action.style" :icon="action.icon" :label="action.label" @click="isDiscontinuePreviewOpen = true" />
        </template>

        <template #otherBefore v-if="showHeaderStats">
            <Popover class="relative" v-slot="{ open }">
                <PopoverButton
                    v-tooltip="ctrans('Click to view stock details')"
                    class="group flex cursor-pointer items-center justify-between gap-x-3 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm transition hover:border-indigo-400 hover:bg-gray-50 focus:outline-none"
                    :class="open ? 'ring-1 ring-indigo-400' : ''"
                >
                    <template v-for="(item, key) in stocksManagement.summary" :key="key">
                        <span v-tooltip="item.icon_state.tooltip" class="flex items-center gap-x-1 text-gray-500 tabular-nums">
                            <FontAwesomeIcon :icon="item.icon_state.icon" fixed-width aria-hidden="true" />
                            {{ locale.number(item.value ?? 0) }}
                        </span>
                    </template>
                    <span class="flex items-center border-l border-gray-200 pl-3 transition"
                        :class="open ? 'text-indigo-600' : 'text-indigo-500 group-hover:text-indigo-600'"
                    >
                        <FontAwesomeIcon
                            :icon="faChevronDown"
                            fixed-width
                            aria-hidden="true"
                            class="text-xs transition-transform duration-200"
                            :class="open ? 'rotate-180' : ''"
                        />
                    </span>
                </PopoverButton>

                <Transition name="headlessui">
                    <PopoverPanel class="absolute right-0 top-[120%] z-50 w-max max-w-[90vw] max-h-[70vh] overflow-auto rounded-md border border-gray-300 bg-white shadow-lg">
                        <StocksManagement
                            :stocks_management="stocksManagement"
                            :trade_units="showcase.trade_units"
                            :data="{ is_quantity_excess: showcase.is_quantity_excess, currency_code: showcase.currency_code }"
                            :reasons
                            :org_stock_id
                        />
                    </PopoverPanel>
                </Transition>
            </Popover>
        </template>
    </PageHeading>
    <!-- <div>
        <Message :severity="'warn'">
            <FontAwesomeIcon
                :icon="faExclamationCircle"
                class="text-yellow-500 mr-1"
            />
            {{ ctrans("Stock location changes for this Org SKO may be overwritten during Aurora imports.") }}
        </Message>
    </div> -->
    <OrgStockEphemeralNote :note="ephemeral_note" :updateRoute="ephemeral_note_route" />
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />

    <div v-if="mini_breadcrumbs?.length" class="bg-white  px-4 py-2  w-full  border-gray-200 border-b overflow-x-auto">
        <Breadcrumb :model="mini_breadcrumbs">
            <template #item="{ item, index }">
                <div class="flex items-center gap-1 whitespace-nowrap">
                    <component :is="item.to ? Link : 'span'" v-bind="item.to ? { href: route(item.to.name, item.to.parameters) } : {}" v-tooltip="item.tooltip"
                        :title="item.label" class="flex items-center gap-2 text-sm transition-colors duration-150"
                        :class="item.to
                            ? 'text-gray-500'
                            : 'text-gray-500 cursor-default'">
                        <FontAwesomeIcon :icon="item.icon" class="w-4 h-4" fixed-width />
                        <span>{{ item.label || '-' }}</span> <span v-if="item.post_label" class="text-gray-400">{{ item.post_label }}</span>
                    </component>
                </div>
            </template>
        </Breadcrumb>
    </div>
    <component :is="component" :data="props[currentTab]" :tab="currentTab" :reasons :org_stock_id :can_link_supplier_products :can_create_supplier_products :can_set_preferred_supplier :salesAnalysisTeaser="sales_analysis_teaser"></component>

    <OrgStockDiscontinuePreviewModal
        :isOpen="isDiscontinuePreviewOpen"
        :orgStockIds="[org_stock_id]"
        :previewRoute="discontinue_preview_route"
        :discontinueRoute="discontinue_route"
        @onClose="isDiscontinuePreviewOpen = false"
    />

    <OrgStockRevalueDialog v-if="revalue" v-model:visible="isRevalueOpen" :revalue />
</template>
<style scoped>
/* Remove default breadcrumb styles */
:deep(.p-breadcrumb) {
    padding: 0;
    margin: 0;
    background: transparent;
    border: none;
}

:deep(.p-breadcrumb-list > li.p-breadcrumb-separator:first-child) {
    display: none !important;
}
</style>
