<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 13 Sept 2024 15:27:43 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import {Head} from '@inertiajs/vue3';
import PageHeading from '@/Components/Headings/PageHeading.vue';
import TableSupplierProducts from "@/Components/Tables/Grp/SupplyChain/TableSupplierProducts.vue";
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading";
import { ref } from 'vue';
import Button from '@/Components/Elements/Buttons/Button.vue';
import { ctrans } from '@/Composables/useTrans'
import UploadExcel from '@/Components/Upload/UploadExcel.vue';
import UploadReports from '@/Components/Upload/UploadReports.vue'
import Tabs from "@/Components/Navigation/Tabs.vue"
import { useTabChange } from "@/Composables/tab-change"
import { routeType } from "@/types/route"
import { CopyProducts, CopyTarget } from "@/types/supplier-products-copy"

const props = defineProps <{
    pageHead: PageHeadingTypes
    title: string
    data: object
    upload_spreadsheet?: object
    labels_print?: {
        plan_route: routeType
        pdf_route: routeType
    }
    tabs?: {
        current: string
        navigation: object
    }
    uploads?: object
    state_options?: { value: string, label: string }[] | null
    can_set_preferred?: boolean
    can_set_minimum_carton_order?: boolean
    copy_products?: CopyProducts | null
    copy_targets?: CopyTarget[]
    move_products?: { targets_route: routeType } | null
}>()

const isModalUploadOpen = ref(false)

const currentTab = ref(props.tabs?.current ?? 'products')
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

</script>

<template>
    <Head :title="capitalize(title)"/>
    <PageHeading :data="pageHead">
      <template #other>
          <Button
              v-if="upload_spreadsheet"
              @click="() => isModalUploadOpen = true"
              :label="ctrans('Attach file')"
              icon="fal fa-upload"
              type="secondary"
          />
      </template>
    </PageHeading>
    <Tabs v-if="tabs" :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />
    <UploadReports v-if="currentTab === 'uploads'" :data="uploads" tab="uploads" />
    <TableSupplierProducts v-else :data="data" :labelsPrint="labels_print" :stateOptions="state_options" :copyProducts="copy_products" :copyTargets="copy_targets" :moveProducts="move_products" :canSetPreferred="can_set_preferred" :canSetMinimumCartonOrder="can_set_minimum_carton_order" />
    <UploadExcel
        v-model="isModalUploadOpen"
        scope="Supplier Product"
        :title="{
            label: ctrans('Upload your new products'),
            information: ctrans('Upload the supplier parts sheet (Product data tab). Columns are matched by their heading row, so the title rows above it can stay.')
        }"
        v-if="upload_spreadsheet"
        progressDescription="Adding Products to Supplier"        
        :upload_spreadsheet="upload_spreadsheet"
        
    />
    
</template>

