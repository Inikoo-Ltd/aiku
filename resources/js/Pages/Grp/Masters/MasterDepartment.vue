<!--
  - Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
  - Created: Wed, 22 Feb 2023 10:36:47 Central European Standard Time, Malaga, Spain
  - Copyright (c) 2023, Inikoo LTD
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import {
    faBullhorn,
    faCameraRetro, faClock,
    faCube, faCubes, faQuoteLeft,
    faFolder, faMoneyBillWave, faProjectDiagram, faTags, faUser, faFolders, faBrowser,faSeedling,
    faTrashAlt, faChartLine, faSortAmountDown
} from "@fal";

import PageHeading from "@/Components/Headings/PageHeading.vue";
import { computed, ref } from "vue";
import MasterDepartmentShowcase from "@/Components/Showcases/Grp/MasterDepartmentShowcase.vue";
import { useTabChange } from "@/Composables/tab-change";
import ModelDetails from "@/Components/ModelDetails.vue";
import TableCustomers from "@/Components/Tables/Grp/Org/CRM/TableCustomers.vue";
import Tabs from "@/Components/Navigation/Tabs.vue";
import TableMailshots from "@/Components/Tables/TableMailshots.vue";
import { faDiagramNext } from "@fortawesome/free-solid-svg-icons";
import TableProducts from "@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue";
import TableFamilies from "@/Components/Tables/Grp/Org/Catalogue/TableFamilies.vue";
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue";
import { capitalize } from "@/Composables/capitalize";
import { PageHeadingTypes } from "@/types/PageHeading";
import { ctrans } from "@/Composables/useTrans"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { faOctopusDeploy } from "@fortawesome/free-brands-svg-icons";
import TableDepartments from "@/Components/Tables/Grp/Org/Catalogue/TableDepartments.vue";
import ImagesManagement from "@/Components/Goods/ImagesManagement.vue";
import Breadcrumb from 'primevue/breadcrumb'
import axios from "axios"
import MasterContentProductCategory from "@/Components/Master/MasterContentProductCategory.vue"
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue";
import RelatedProductCategory from "@/Components/Master/RelatedProductCategory.vue"
import FamiliesOrder from "@/Components/Catalogue/FamiliesOrder.vue"
import { Department } from "@/types/department";
import SalesAnalysis from "@/Components/SalesAnalysis/SalesAnalysis.vue"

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
    faFolders, faBrowser, faSeedling, faQuoteLeft,
    faTrashAlt, faChartLine, faSortAmountDown
);


const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes,
    tabs: {
        current: string;
        navigation: Record<string, any>;
    }
    products?: object
    families?: object;
    customers?: object;
    mailshots?: object;
    history?: object;
    departments?: object
    showcase?: object
    content?: object
    url_master?:routeType
    images?:object
    sales?: object
    salesData?: object
    sales_analysis?: object
    sales_analysis_teaser?: object
    mini_breadcrumbs?: any[]
    related_product_category? : object
    families_order?: object
    delete_route?: routeType;
    delete_condition?: {
        can_delete: boolean;
        master_shop_slug: string;
    };
}>();

let currentTab = ref(props.tabs.current);
const deferredPropsOfTab: Record<string, string[]> = { showcase: ["sales_analysis_teaser"], sales_analysis: ["sales_analysis"] }
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab, deferredPropsOfTab[tabSlug] ?? []);
const component = computed(() => {
    const components: Record<string, any> = {
        showcase: MasterDepartmentShowcase,
        products: TableProducts,
        families: TableFamilies,
        departments: TableDepartments,
        mailshots: TableMailshots,
        customers: TableCustomers,
        details: ModelDetails,
        history: TableHistories,
        images: ImagesManagement,
        content : MasterContentProductCategory,
        sales: ProductCategoryTimeSeriesTable,
        sales_analysis: SalesAnalysis,
        related_product_category: RelatedProductCategory,
        families_order: FamiliesOrder,
    };
    return components[currentTab.value] ?? null;
});

const currentData = computed(() => {
    return (props as Record<string, any>)[currentTab.value];
});

const breakdownRoute = (row: { slug: string | null }) => {
    const params = route().params
    if (!row.slug || !params.masterDepartment) {
        return null
    }
    return params.masterShop
        ? route("grp.masters.master_shops.show.master_departments.show.master_families.show", [params.masterShop, params.masterDepartment, row.slug])
        : route("grp.masters.master_departments.show.master_families.show", [params.masterDepartment, row.slug])
}


function masterDepartmentRoute(department: Department) {
    if(!department.master_product_category_id){
        return '';
    }

    return route(
        "grp.majordomo.redirect_master_product_category",
        [department.master_product_category_id]);
}

const isLoadingDelete = ref(false);

async function deleteItem() {
    await router.delete(route(props.delete_route?.name, props.delete_route?.parameters), {
        preserveScroll: true,
        onStart: () => { 
            isLoadingDelete.value = true 
        },
        onSuccess: () => {
            notify({
                title: ctrans('Success'),
                text: ctrans('Successfully deleted Master Department'),
                type: 'error'
            })
        },
        onError: () => {
            notify({
                title: ctrans('Error'),
                text: ctrans('Failed to delete bundle'),
                type: 'error'
            })
        },
        onFinish: () => {
            isLoadingDelete.value = false;
        }
    })
}


</script>


<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
          <template #other>
            <ModalConfirmationDelete
                @onYes="deleteItem"
                :title="ctrans('Are you sure you want to delete this Master Department?')"
                isFullLoading
            >
                <template #default="{ isOpenModal, changeModel }">
                    <Button
                        :loading="isLoadingDelete"
                        :disabled="!props.delete_condition?.can_delete"
                        icon="fal fa-trash-alt"
                        type="negative"
                        @click="changeModel"
                        :tooltip="props.delete_condition?.can_delete ? ctrans('Delete') : ctrans('Cannot delete this Master Department due to existing children')"
                    />
                </template>
            </ModalConfirmationDelete>
        </template>

        <template #afterTitle2>
            <div class="whitespace-nowrap">
                <Link v-if="url_master" :href="route(url_master.name,url_master.parameters)" v-tooltip="ctrans('Go to Master')"
                    class="mr-1" :class="'opacity-70 hover:opacity-100'">
                <FontAwesomeIcon :icon="faOctopusDeploy" color="#4B0082" fixed-width />
                </Link>
            </div>
        </template>
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />
    <div class="bg-white  px-4 py-2  w-full  border-gray-200 border-b overflow-x-auto">
        <Breadcrumb :model="mini_breadcrumbs">
            <template #item="{ item, index }">
                <div class="flex items-center gap-1 whitespace-nowrap">
                    <!-- Breadcrumb link or text -->
                    <component :is="item.to ? Link : 'span'" :href="route(item.to.name,item.to.parameters)"
                        v-tooltip="item.tooltip" :title="item.title"
                        class="flex items-center gap-2 text-sm transition-colors duration-150" :class="item.to
                            ? 'text-gray-500'
                            : 'text-gray-500 cursor-default'">
                        <FontAwesomeIcon :icon="item.icon" class="w-4 h-4" fixed-width />
                        <span class="">{{ item.label || '-' }}</span>
                    </component>
                </div>
            </template>
        </Breadcrumb>
    </div>
    
    <component :is="component" :data="currentData" :tab="currentTab" is-master :salesData="salesData" :salesAnalysisTeaser="sales_analysis_teaser" :breakdownRoute="breakdownRoute"></component>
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
