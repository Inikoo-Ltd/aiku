<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
    faBullhorn,
    faCameraRetro,
    faCube,
    faFolder,
    faMoneyBillWave,
    faProjectDiagram,
    faTag,
    faUser,
    faBrowser,
    faUpload,
    faChartLine,
    faChevronDown,
    faMoneyBill,
    faPlus,
} from "@fal"
import { faExclamationTriangle, faCactus } from "@fas"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { computed, inject, ref } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import ModelDetails from "@/Components/ModelDetails.vue"
import TableCustomers from "@/Components/Tables/Grp/Org/CRM/TableCustomers.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import TableMailshots from "@/Components/Tables/TableMailshots.vue"
import { capitalize } from "@/Composables/capitalize"
import MasterFamilyShowcase from "@/Components/Showcases/Grp/MasterFamilyShowcase.vue"
import { Message } from "primevue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import TradeUnitDocuments from "@/Components/Goods/TradeUnitDocuments.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import { routeType } from "@/types/route";
import FormCreateMasterProduct from "@/Components/FormCreateMasterProduct.vue"
import { faOctopusDeploy } from "@fortawesome/free-brands-svg-icons"
import TableFamilies from "@/Components/Tables/Grp/Org/Catalogue/TableFamilies.vue"
import ImagesManagement from "@/Components/Goods/ImagesManagement.vue"
import Breadcrumb from 'primevue/breadcrumb'
import UploadExcel from "@/Components/Upload/UploadExcel.vue"
import TableMasterVariants from "@/Components/Tables/Grp/Goods/TableMasterVariants.vue"
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue"
import { faWarning } from "@fortawesome/free-solid-svg-icons"
import ProductCategoryRecomendation from "@/Components/Master/ProductCategoryRecomendation.vue"
import RelatedProductCategory from "@/Components/Master/RelatedProductCategory.vue"
import MasterFamilyIndexOrdering from "@/Components/Master/MasterFamilyIndexOrdering.vue"
import MasterFamilyWebpageLockButton from "@/Components/CMS/Webpage/MasterFamilyWebpageLockButton.vue"
import SalesAnalysis from "@/Components/SalesAnalysis/SalesAnalysis.vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"

library.add(
    faMoneyBill,
    faFolder,
    faCube,
    faCameraRetro,
    faTag,
    faBullhorn,
    faProjectDiagram,
    faUser,
    faMoneyBillWave,
    faBrowser,
    faExclamationTriangle,
    faCactus,
    faChartLine
)


const props = defineProps<{
    title: string
    pageHead: object
    tabs: {
        current: string
        navigation: object
    }
    storeProductRoute : routeType
    customers?: object
    mailshots?: object
    showcase?: object
    details?: object
    history?: object;
    families?: object
    is_orphan?: boolean
    sales?:object
    salesData?:object
    sales_analysis?: object
    sales_analysis_teaser?: object
    currency?:Object
    url_master?:routeType
    shopsData? :any
    masterProductCategoryId?:number
    images?:object
    mini_breadcrumbs?: any[]
    variants?:object
    isPerfectFamily: boolean
    mismatch_detected?: boolean
    webpage_locks?: any
    related_products? : object
    related_product_category? : object
    index_ordering?: object
    vol_gr_reward?: {
        show_gr_vol: boolean
        gr_vol_discount_quantity?: number
        gr_vol_discount_percentage?: number
        missing_gr_children_count?: number
    }
}>()
const layout = inject("layout")
const currentTab = ref(props.tabs.current)
const isModalUploadOpen = ref(false)

const deferredPropsOfTab: Record<string, string[]> = { showcase: ["sales_analysis_teaser"], sales_analysis: ["sales_analysis"] }

const breakdownRoute = (row: { slug: string | null }) => {
    const params = route().params
    return row.slug && params.masterShop && params.masterFamily
        ? route("grp.masters.master_shops.show.master_families.master_products.show", [params.masterShop, params.masterFamily, row.slug])
        : null
}

const handleTabUpdate = (tabSlug: string) => {
    useTabChange(tabSlug, currentTab, deferredPropsOfTab[tabSlug] ?? [])
}

const component = computed(() => {
    const components = {
        showcase: MasterFamilyShowcase,
        mailshots: TableMailshots,
        families: TableFamilies,
        customers: TableCustomers,
        details: ModelDetails,
        history: TableHistories,
        attachments: TradeUnitDocuments,
        images : ImagesManagement,
        sales: ProductCategoryTimeSeriesTable,
        sales_analysis: SalesAnalysis,
        variants: TableMasterVariants,
        related_products: ProductCategoryRecomendation,
        related_product_category: RelatedProductCategory,
        index_ordering: MasterFamilyIndexOrdering,
    }
    return components[currentTab.value] ?? ModelDetails
})

const showDialog = ref(false);

const addMenu = ref<InstanceType<typeof FloatingMenu> | null>(null)

type PageHeadAction = { key?: string, route: routeType } | false

const findAction = (key: string) => ((props.pageHead as { actions?: PageHeadAction[] }).actions ?? []).find((action): action is Exclude<PageHeadAction, false> => !!action && action.key === key)

const actionsInMenus = ["variants"]

const pageHeadWithMenus = computed(() => {
    const pageHead = props.pageHead as { actions?: PageHeadAction[] }

    return {
        ...pageHead,
        actions: (pageHead.actions ?? []).filter(action => !action || !actionsInMenus.includes(action.key ?? "")),
    }
})

const addMenuItems = computed(() => {
    const variantsAction = findAction("variants")

    return [
        { label: ctrans("Master Product"), faIcon: faCube, command: () => (showDialog.value = true) },
        ...(variantsAction
            ? [{
                label: ctrans("Variants"),
                faIcon: faProjectDiagram,
                disabled: !props.isPerfectFamily,
                tooltip: props.isPerfectFamily ? null : ctrans("Unable to create new variant. Please fix data that are related to this Master Family"),
                command: () => router.visit(route(variantsAction.route.name, variantsAction.route.parameters)),
            }]
            : []),
        ...(layout?.app?.environment === "local"
            ? [{ label: ctrans("Upload Excel"), faIcon: faUpload, command: () => (isModalUploadOpen.value = true) }]
            : []),
    ]
})

</script>

<template>

    <Head :title="capitalize(title)" />

    <PageHeading :data="pageHeadWithMenus">
        <template #button-master-product>
            <Button type="primary" :label="ctrans('Add')" :icon="faPlus" :iconRight="faChevronDown" aria-haspopup="true" aria-controls="master-family-add-menu" @click="(event) => addMenu?.toggle(event)" />
            <FloatingMenu id="master-family-add-menu" ref="addMenu" :model="addMenuItems" class="text-sm">
                <template #item="{ item, props: itemProps }">
                    <a v-bind="itemProps.action" v-tooltip="item.tooltip" class="flex items-center gap-2">
                        <FontAwesomeIcon :icon="item.faIcon" class="text-gray-500" fixed-width aria-hidden="true" />
                        <span>{{ item.label }}</span>
                    </a>
                </template>
            </FloatingMenu>
        </template>

        <template #afterTitle2>
           <div class="whitespace-nowrap">
                <Link v-if="url_master"  :href="route(url_master.name,url_master.parameters)"  v-tooltip="ctrans('Go to Master')" class="mr-1"  :class="'opacity-70 hover:opacity-100'">
                    <FontAwesomeIcon
                        :icon="faOctopusDeploy"
                        color="#4B0082" fixed-width
                    />
                </Link>
                <FontAwesomeIcon 
                    v-if="mismatch_detected" 
                    :icon="faWarning" 
                    class="text-red-500" 
                    v-tooltip="ctrans('One or more products under the master family contain mismatched trade unit data. Please fix it by modifying the related master products trade units')" fixed-width
                />
            </div>
        </template>

        <template #other>
            <MasterFamilyWebpageLockButton v-if="webpage_locks" :locks="webpage_locks" compact />
        </template>
    </PageHeading>

    <Message v-if="is_orphan" severity="warn" class="m-4 mb-2">
        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" />
        {{ ctrans("This family is not assigned to any department. You can add it in edit section.") }}
    </Message>
    <Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />
     <div  class="bg-white pt-2 w-full  border-gray-200 border-b overflow-x-auto">
        <Breadcrumb :model="mini_breadcrumbs">
            <template #item="{ item, index }">
                <div class="flex items-center gap-1 whitespace-nowrap px-4 pb-2">
                    <!-- Breadcrumb link or text -->
                    <span v-if="!item.to">
                        {{ item.label || '-' }}
                    </span>
                    <component v-else :is="item.to ? Link : 'span'" :href="route(item.to.name,item.to.parameters)" v-tooltip="item.tooltip"
                        :title="item.title" class="flex items-center gap-2 text-sm transition-colors duration-150"
                        :class="item.to
                            ? 'text-gray-500'
                            : 'text-gray-500 cursor-default'">
                        <FontAwesomeIcon :icon="item.icon" class="w-4 h-4" fixed-width />
                        <span class="">{{ item.label || '-' }}</span>
                    </component>
                </div>
            </template>
        </Breadcrumb>
        <Message v-if="mismatch_detected" :severity="'error'">
            <FontAwesomeIcon
                :icon="faWarning"
                class="text-red-500 mr-1" fixed-width
            />
            {{ ctrans("One or more products under the master family contain mismatched trade unit data. Please fix it by modifying the related master products trade units.") }}
        </Message>
    </div>

    <component :is="component" :data="props[currentTab]" :tab="currentTab" is-master :salesData="salesData" :salesAnalysisTeaser="sales_analysis_teaser" :breakdownRoute="breakdownRoute" :product_category_id="props.masterProductCategoryId" :master_vol_gr_reward="props.vol_gr_reward" :historyScopeToggle="currentTab === 'history'"/>

    <FormCreateMasterProduct
        :showDialog="showDialog"
        :storeProductRoute="storeProductRoute"
        @update:show-dialog="(value) => showDialog = value"
        :master-currency="currency"
        :shopsData="shopsData"
        :masterProductCategoryId="masterProductCategoryId"
        :is_dropship="route().params['masterShop'] == 'ds'"
    />


    <UploadExcel
		v-model="isModalUploadOpen"
		scope="Pallet delivery"
		:title="{
			label: 'Upload your excel file',
			information: `The list of column file:`,
		}"
		progressDescription="Adding Pallet Deliveries"
		:additionalDataToSend="undefined" />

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
