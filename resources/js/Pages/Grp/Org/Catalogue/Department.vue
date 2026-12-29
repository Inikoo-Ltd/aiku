<!--
  - Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
  - Created: Wed, 22 Feb 2023 10:36:47 Central European Standard Time, Malaga, Spain
  - Copyright (c) 2023, Inikoo LTD
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import {
    faBullhorn,
    faCameraRetro, faClock,
    faCube, faCubes,
    faFolder, faMoneyBillWave, faProjectDiagram, faTags, faUser, faFolders, faBrowser,faSeedling, faFolderDownload,
    faChartLine, faSortAmountDown
} from "@fal";

import PageHeading from "@/Components/Headings/PageHeading.vue";
import { computed, ref } from "vue";
import DepartmentShowcase from "@/Components/Showcases/Grp/DepartmentShowcase.vue";
import { useTabChange } from "@/Composables/tab-change";
import ModelDetails from "@/Components/ModelDetails.vue";
import TableCustomers from "@/Components/Tables/Grp/Org/CRM/TableCustomers.vue";
import Tabs from "@/Components/Navigation/Tabs.vue";
import TableMailshots from "@/Components/Tables/TableMailshots.vue";
import { faDiagramNext } from "@fortawesome/free-solid-svg-icons";
import TableProducts from "@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue";
import TableFamilies from "@/Components/Tables/Grp/Org/Catalogue/TableFamilies.vue";
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue";
import { PageHeadingTypes } from "@/types/PageHeading";
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { faOctopusDeploy } from "@fortawesome/free-brands-svg-icons";
import ImagesManagement from "@/Components/Goods/ImagesManagement.vue";
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue";
import Breadcrumb from 'primevue/breadcrumb'
import ModalCreateCategoryOffers from '@/Components/Offers/ModalCreateCategoryOffers.vue'
import TableOffers from "@/Components/Shop/Offers/TableOffers.vue"
import RelatedProductCategory from "@/Components/Master/RelatedProductCategory.vue"
import FamiliesOrder from "@/Components/Catalogue/FamiliesOrder.vue"
import ButtonExportWebsiteStructure from "@/Components/Catalogue/ButtonExportWebsiteStructure.vue"
import FamilyEditPage from "@/Components/Showcases/Grp/FamilyEditPage.vue"
import SalesAnalysis from "@/Components/SalesAnalysis/SalesAnalysis.vue"
import { ctrans } from "@/Composables/useTrans"

library.add(
    faFolder,
    faCube,
    faCameraRetro,
    faClock,
    faProjectDiagram,
    faBullhorn,
    faTags,
    faUser,
    faMoneyBillWave,
    faDiagramNext,
    faCubes,
    faFolders,
    faBrowser,
    faSeedling,
    faFolderDownload,
    faChartLine, faSortAmountDown
);


const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes,
    tabs: {
        current: string;
        navigation: object;
    }
    mini_breadcrumbs?: any[]
    products?: object
    families?: object;
    customers?: object;
    mailshots?: object;
    history?: object;
    showcase?: object
    url_master?:routeType
    images?:object
    sales?: object
    sales_analysis?: object
    sales_analysis_teaser?: object
    salesData?: object
    product_category_id?: number
    can_edit_offers?: boolean
    shop_data: {
        id: number
        slug: string
        currency_code: string
        default_dates?: {
            start: string            
        }
    }
    offers?: {}
    related_product_category?: object,
    families_order?: object,
    edit_page?: object,
}>();

let currentTab = ref(props.tabs.current);

const deferredPropsOfTab: Record<string, string[]> = { showcase: ["sales_analysis_teaser"], sales_analysis: ["sales_analysis"] }

const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab, deferredPropsOfTab[tabSlug] ?? []);

const breakdownRoute = (row: { slug: string | null }) => {
    const params = route().params
    return row.slug && params.organisation && params.shop && params.department
        ? route("grp.org.shops.show.catalogue.departments.show.families.show", [params.organisation, params.shop, params.department, row.slug])
        : null
}

const component = computed(() => {
    const components = {
        showcase: DepartmentShowcase,
        products: TableProducts,
        families: TableFamilies,
        mailshots: TableMailshots,
        customers: TableCustomers,
        details: ModelDetails,
        history: TableHistories,
        images: ImagesManagement,
        sales: ProductCategoryTimeSeriesTable,
        sales_analysis: SalesAnalysis,
        offers: TableOffers,
        related_product_category: RelatedProductCategory,
        families_order: FamiliesOrder,
        edit_page: FamilyEditPage,
    };
    return components[currentTab.value];

});

</script>


<template>
    <Head :title="title" />
    <PageHeading :data="pageHead">
        <template #button-export="{ action }">
            <ButtonExportWebsiteStructure
                :fields="action.fields"
                :states="action.states"
                :downloadRoute="action.download_route"
                :label="action.label"
                :tooltip="action.tooltip"
                :icon="action.icon"
            />
        </template>

        <template #button-delete="propx">
            <ModalConfirmationDelete
                :routeDelete="{
                    name: propx.action.route.name,
                    parameters: propx.action.route.parameters,
                }"
                :title="ctrans('Are you sure you want to delete department') + '?'"
                isFullLoading
            >
                <template #default="{ isOpenModal, changeModel }">
                    <div @click="changeModel" class="cursor-pointer bg-white/60 hover:bg-black/10 px-1 text-red-500 rounded-sm">
                        <Button type="delete"/>
                    </div>
                </template>
            </ModalConfirmationDelete>
        </template>

         <template #afterTitle>
           <div class="whitespace-nowrap">
            <Link v-if="url_master"  :href="route(url_master.name,url_master.parameters)"  v-tooltip="ctrans('Go to Master')" class="mr-1"  :class="'opacity-70 hover:opacity-100'">
                <FontAwesomeIcon
                    :icon="faOctopusDeploy"
                    color="#4B0082" fixed-width
                />
            </Link>
            </div>
        </template>

        <template #otherBefore>
            <ModalCreateCategoryOffers
                v-if="can_edit_offers && currentTab === 'offers'"
                :shop_data="props.shop_data"
                :product_category_id="props.product_category_id"
            />
        </template>
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />
     <div v-if="mini_breadcrumbs?.length" class="bg-white  px-4 py-2  w-full  border-gray-200 border-b overflow-x-auto">
        <Breadcrumb  :model="mini_breadcrumbs">
            <template #item="{ item, index }">
                <div class="flex items-center gap-1 whitespace-nowrap">
                    <!-- Breadcrumb link or text -->
                    <component :is="item.to ? Link : 'span'" :href="route(item.to.name,item.to.parameters)" v-tooltip="item.tooltip"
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
    </div>
    <component :is="component" :data="props[currentTab]" :tab="currentTab" :salesData="salesData" :salesAnalysisTeaser="sales_analysis_teaser" :breakdownRoute="breakdownRoute"></component>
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
