<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
    faCube, faFileInvoice, faFolder, faFolderOpen, faAtom, faFolderTree,
    faChartLine, faShoppingCart, faStickyNote, faMoneyBillWave,
    faTools, faBalanceScale
} from "@fal"
import { faCheckCircle, faShapes, faStar } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import IndivisibleSetIcon from "@/Components/Catalogue/IndivisibleSetIcon.vue"
import { capitalize } from "@/Composables/capitalize"
import Tabs from "@/Components/Navigation/Tabs.vue"
import { computed, ref, inject, onMounted, watch } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import TableTradeUnits from "@/Components/Tables/Grp/Goods/TableTradeUnits.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import MasterProductShowcase from "@/Components/Showcases/Grp/MasterProductShowcase.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import TableProducts from "@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue"
import TradeUnitImagesManagement from "@/Components/Goods/ImagesManagement.vue"
import Breadcrumb from "primevue/breadcrumb"
import TradeUnitDocuments from "@/Components/Goods/TradeUnitDocuments.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import EditProductPriceAllShop from "@/Components/EditProductPriceAllShop.vue";
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import CopyMasterProductToMasterShop from "@/Components/Masters/CopyMasterProductToMasterShop.vue"
import { faCopy } from "@fal"
import { cloneDeep } from "lodash-es";
import { ctrans } from "@/Composables/useTrans"
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue"
import MasterAnomalyBlocks from "@/Components/Masters/MasterAnomalyBlocks.vue"
import { routeType } from "@/types/route"
import { notify } from "@kyvg/vue3-notification"
import { faWarning } from "@fortawesome/free-solid-svg-icons"
import SalesAnalysis from "@/Components/SalesAnalysis/SalesAnalysis.vue"
import TableMasterAssetCompetitorProducts from "@/Components/Tables/Grp/Masters/TableMasterAssetCompetitorProducts.vue"

const screenType = inject('screenType', ref('desktop'))

library.add(
    faChartLine, faCheckCircle, faFolderTree, faFolder, faCube,
    faShoppingCart, faFileInvoice, faStickyNote, faMoneyBillWave, faFolderOpen, faAtom, faBalanceScale
)

const props = defineProps<{
    pageHead: PageHeadingTypes
    tabs: {
        current: string
        navigation: {}
    }
    title: string
    showcase?: {}
    history?: {}
    language?: {}
    products?: {}
    sales?: {}
    competitors?: {}
    can_edit?: boolean
    trade_units?: {}
    salesData?: {}
    sales_analysis?: object
    sales_analysis_teaser?: object
    images?: {}
    mini_breadcrumbs?: any[]
    attachments?: {}
    shopsData: any[]
    masterAsset: { id: number }
    copyToMasterShop?: {
        products: string[]
        master_shops: { id: number, slug: string, code: string, name: string, existing_codes: string[], blockers: string[] }[]
    } | null
    tradeUnits : {}
    is_single_trade_unit?: boolean
    indivisible_set?: {
        parts: { code: string, name: string, quantity: number }[]
        route: routeType | null
    } | null
    trade_unit_slug?: string
    masterVariant?: {}
    is_variant_leader?: boolean
    mismatch_detected?: boolean
    anomalies?: {
        items: {
            product_id: number
            shop_code: string
            shop_slug: string
            url: string
            issues: string[]
            ignored_issues: string[]
        }[]
        fixRoute: routeType
        killRebelRoute: routeType
    } | null
}>()

const layout = inject('layout', {});
let currentTab = ref(props.tabs.current)
const deferredPropsOfTab: Record<string, string[]> = { showcase: ["sales_analysis_teaser"], sales_analysis: ["sales_analysis"] }
const handleTabUpdate = (tabSlug) => useTabChange(tabSlug, currentTab, deferredPropsOfTab[tabSlug] ?? [])
const showDialog = ref(false)
const showCopyDialog = ref(false)
const openCopyDialog = () => {
    showCopyDialog.value = true
    router.reload({ only: ["copyToMasterShop"] })
}
const tableData = ref(cloneDeep(props.shopsData))
const currency = props.masterCurrency ?? layout.group.currency;

const component = computed(() => {
    const components: Record<string, any> ={
        showcase: MasterProductShowcase,
        history: TableHistories,
        products: TableProducts,
        images: TradeUnitImagesManagement,
        trade_units: TableTradeUnits,
        attachments: TradeUnitDocuments,
        sales: ProductCategoryTimeSeriesTable,
        sales_analysis: SalesAnalysis,
        competitors: TableMasterAssetCompetitorProducts,
    }
    return components[currentTab.value]
})

function openModal() {
    refreshModalData()
    showDialog.value = true;
}

function refreshModalData() {
    const productCodes = new Set(
        props.products?.data?.map(p => p.shop_code)
    )

    tableData.value = {
        ...tableData.value,
        data: tableData.value.data.filter(
            item => !productCodes.has(item.code)
        )
    }
}

const routeVariant = () => {
    return route(
        'grp.masters.master_shops.show.master_families.master_variants.show',
        {
            masterShop: (route().params as RouteParams).masterShop,
            masterFamily: props.masterAsset.master_family.slug,
            masterVariant: props.masterVariant.slug
        }
    )
}

const repairTradeUnitToChildren = async () => {
    await axios.patch(route('grp.models.master_asset.repair_mismatch_trade_units', {
        masterAsset: props.masterAsset.id,
    })).then((response) => {
        notify({
            title: ctrans("Success!"),
            text: ctrans("Successfully repaired the product details"),
            type: "success"
        })
        router.visit(route('grp.masters.master_shops.show.master_products.show', route().params))
    }).catch((errors) => {
        notify({
            title: ctrans("Something went wrong"),
            text: errors.message || ctrans("Failed to update product quantity in basket"),
            type: "error"
        })
    })
}


watch(() => currentTab.value, (value) => {
    if (value === "products") {
        refreshModalData()
    }
})

onMounted(() => {
    refreshModalData();
})


</script>

<template>

    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #afterTitle="{data}">
            <component v-if="data.iconRight || data.titleRight || data.afterTitle"
                :is="data?.iconRight?.url ? 'a' : 'div'"
                :href="data?.iconRight?.url ? route(data?.iconRight?.url.name, data?.iconRight?.url.parameters) : ''">
                <div class="flex gap-x-2 items-center">
                    <FontAwesomeIcon v-if="data.iconRight" v-tooltip="data.iconRight.tooltip || ''"
                        :icon="data.iconRight?.icon || data.iconRight" class="align-top" :class="data.iconRight.class"
                        fixed-width aria-hidden="true" :color="data.iconRight.color" :rotation="data?.iconRight?.icon_rotation" />
                    <span v-if="data.titleRight" class="text-lg">{{ data.titleRight }}</span>
                    <div v-if="data.afterTitle" class="font-normal text-lg leading-none">
                        {{ data.afterTitle.label }}
                    </div>
                </div>
            </component>
            <Link v-if="is_single_trade_unit && trade_unit_slug" :href="route('grp.trade_units.units.show', [trade_unit_slug])" v-tooltip="ctrans('Go to Trade Unit')">
                <FontAwesomeIcon
                    icon="fal fa-atom" fixed-width
                />
            </Link>
            <IndivisibleSetIcon v-if="indivisible_set" :set="indivisible_set"
                :note="ctrans('Shop products that follow this master\'s trade units are sold the same way.')" />
            <!-- TODO PLEASE CHANGE TO HAVE LINK TO MASTER VARIANT -->
            <Link v-if="masterVariant" :href="routeVariant()" v-tooltip="ctrans('Go to Master Variant')">
                <FontAwesomeIcon  :icon="is_variant_leader ? faStar : faShapes" class="text-yellow-500 cursor-pointer" fixed-width />
            </Link>
        </template>
        
        <template #afterTitle2>
            <FontAwesomeIcon 
                v-if="mismatch_detected" 
                :icon="faWarning" 
                class="text-red-500" 
                v-tooltip="ctrans('One or more product under this master has mismatched trade units data. Please fix it by modifying the master products trade units')" fixed-width
            />
        </template>

        <template #button-repair-mismatch="{ action }">
            <Button v-if="mismatch_detected" :icon="faTools" :label="ctrans('Repair trade units')" v-tooltip="ctrans('Will force child to follow master products trade units')" @click="repairTradeUnitToChildren()" :style="'warning'" />
        </template>

        <template #button-assign="{ action }">
            <Button :disabled="tableData.data.length == 0" v-tooltip="tableData.data.length == 0 ? ctrans('Product already exists on all shops under this master shop') : ''" :icon="action.icon" :label="action.label" @click="openModal()" :style="action.style"/>
        </template>

        <template #button-copy-to-master-shop="{ action }">
            <Button type="tertiary" :icon="faCopy" :label="action.label" @click="openCopyDialog()" />
        </template>
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />
    <div  class="bg-white pt-2 w-full border-gray-200 border-b overflow-x-auto breadcrumbs-container">
        <Breadcrumb :model="mini_breadcrumbs">
            <template #item="{ item }">
                <div class="flex items-center gap-1 whitespace-nowrap px-4 pb-2">
                    <component :is="item.to ? Link : 'span'" :handleTabUpdate="handleTabUpdate"
                        :href="item.to ? route(item.to.name, item.to.parameters) : undefined" :title="item.title"
                        class="flex items-center gap-2 text-sm transition-colors duration-150"
                        :class="item.to ? 'text-gray-500' : 'text-gray-500 cursor-default'">
                        <FontAwesomeIcon :icon="item.icon" class="w-4 h-4" fixed-width />
                        <span>{{ item.label || '-' }}</span>
                    </component>
                </div>
            </template>
        </Breadcrumb>
    </div>

    <div v-if="anomalies?.items?.length" class="px-4 py-3">
        <MasterAnomalyBlocks :anomalies="anomalies" />
    </div>

    <component :is="component" :tab="currentTab" :master="true" :data="props[currentTab]" :salesData="props.salesData" :salesAnalysisTeaser="sales_analysis_teaser" :anomalies="anomalies" :handleTabUpdate :currency="currency" :canEdit="can_edit" />

    <!-- ✅ PrimeVue Dialog -->
    <Dialog 
        v-model:visible="showDialog" 
        modal 
        :header="ctrans('Add to Other Shops')"
        :closable="true" 
        :dismissableMask="screenType === 'desktop'" 
        :style="{ width: '60vw'  }" 
        :contentClass="'!pb-0 mb-2'"
    >
        <EditProductPriceAllShop
            :shops-data="props.shopsData"
            :trade-units="props.tradeUnits"
            :master-asset="props.masterAsset"
            :products="props.products"
            :currency="currency"
            @saved="showDialog = false"
        />
    </Dialog>

    <Dialog
        v-model:visible="showCopyDialog"
        modal
        :header="ctrans('Copy to master shop')"
        :closable="true"
        :style="{ width: '36rem' }"
        contentClass="!overflow-visible"
    >
        <CopyMasterProductToMasterShop
            v-if="copyToMasterShop"
            :master-asset-id="props.masterAsset.id"
            :products="copyToMasterShop.products"
            :master-shops="copyToMasterShop.master_shops"
        />
        <div v-else class="flex justify-center py-6 text-gray-400">
            <LoadingIcon />
        </div>
    </Dialog>
</template>

<style scoped>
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


