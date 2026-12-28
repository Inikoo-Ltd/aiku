<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 08 May 2024 23:30:18 British Summer Time, Sheffield, UK
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import Table from '@/Components/Table/Table.vue'
import {RouteParams} from "@/types/route-params";
import {Link, router} from '@inertiajs/vue3'
import { ref, inject } from 'vue';
import { faFolderTree } from "@fal";
import Button from "@/Components/Elements/Buttons/Button.vue";
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue";
import Dialog from '@/Components/Utils/Dialog.vue';
import axios from "axios";
import {notify} from "@kyvg/vue3-notification";
import { ctrans } from "@/Composables/useTrans"
import Image from "@common/Components/Image.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { faTriangle, faEquals, faMinus } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

defineProps<{
    data: object,
    tab?: string
}>()

const locale = inject("locale", aikuLocaleStructure)

const selectedSubDepartment = ref([])
const tableKey = ref(1)
const visibleDialog = ref(false);
const selectedParentId = ref(null)
const loadingChangeParent = ref(false)

function masterSubDepartmentRoute(subDepartment: {}) {
    switch (route().current()) {
        case 'grp.masters.master_shops.show.master_sub_departments.index':
            return route(
                'grp.masters.master_shops.show.master_sub_departments.show',
                [
                    (route().params as RouteParams).masterShop,
                    subDepartment.slug
                ]);
        case 'grp.masters.master_departments.show.master_sub_departments.index':
            return route(
                'grp.masters.master_departments.show.master_sub_departments.show',
                [
                    (route().params as RouteParams).masterDepartment,
                    subDepartment.slug
                ]);
        case 'grp.masters.master_shops.show.master_departments.show.master_sub_departments.index':
            return route(
                'grp.masters.master_shops.show.master_departments.show.master_sub_departments.show',
                [
                    (route().params as RouteParams).masterShop,
                    (route().params as RouteParams).masterDepartment,
                    subDepartment.slug
                ]);
        default:
            return route(
                'grp.masters.master_shops.show.master_sub_departments.show',
                [
                    (route().params as RouteParams).masterShop,
                    subDepartment.slug
                ]
            );
    }
}

const onSaveChangeParent = async () => {
    if (!selectedParentId.value) {
        alert(ctrans("Please choose a parent first."));
        return;
    }

    try {
        loadingChangeParent.value = true;

        const response = await  axios.patch(
                route("grp.models.master_product_category.master_sub_department.parent.update", {
                    masterProductCategory: selectedParentId.value
                }),
                {
                    master_sub_department_ids : selectedSubDepartment.value,
                }
            );

        if (response.status !== 200) {
            notify({title: ctrans("Error updating parent"), type: "error"});
        }

        visibleDialog.value = false;
        selectedSubDepartment.value = [];
        selectedParentId.value = null;
        tableKey.value++

        router.reload()

    } catch (error) {
        console.error("Failed updating parent", error);
    } finally {
        loadingChangeParent.value = false;
    }
};

const onChangeCheked = (checked: boolean, item: { id: number }) => {
    if (!selectedSubDepartment.value) return

    if (checked) {
        if (!selectedSubDepartment.value.includes(item.id)) {
            selectedSubDepartment.value.push(item.id)
        }
    } else {
        selectedSubDepartment.value = selectedSubDepartment.value.filter(id => id != item.id)
    }
}

const onCheckedAll = (handle: { allChecked: boolean, data: Array<{id: number}> }) => {
    if (handle.allChecked) {
        // Set selectedSubDepartment with all data.id values
        selectedSubDepartment.value = handle.data.map(item => item.id);
    } else {
        // Clear selectedSubDepartment
        selectedSubDepartment.value = [];
    }
}

const getIntervalChangesIcon = (isPositive: boolean) => {
    if (isPositive) {
        return {
            icon: faTriangle
        }
    } else if (!isPositive) {
        return {
            icon: faTriangle,
            class: 'rotate-180'
        }
    }
}

const getIntervalStateColor = (isPositive: boolean) => {
    if (isPositive) {
        return 'text-green-500'
    } else if (!isPositive) {
        return 'text-red-500'
    }
}

</script>

<template>
    <Table @onCheckedAll="onCheckedAll" :resource="data" :name="tab" class="mt-5" :isCheckBox="true" :key="tableKey"
    @onChecked="(item) => onChangeCheked(true, item)" @onUnchecked="(item) => onChangeCheked(false, item)"
        checkboxKey='id' :isChecked="(item) => selectedSubDepartment.includes(item.id)" ref="_table">
        <template #cell(image_thumbnail)="{ item: collection }">
            <div class="flex justify-center">
                <Image :src="collection['image_thumbnail']" class="w-6 aspect-square rounded-full overflow-hidden shadow" />
            </div>
        </template>
           <template #add-on-button>
            <div v-if="selectedSubDepartment.length != 0">
                <Button :icon="faFolderTree" :label="ctrans('Assign to another department')" @click="visibleDialog = true" :size="'xs'"
                    type="secondary" />
            </div>
        </template>

        <template #cell(sold)="{ item }">
            <div class="inline" v-tooltip="ctrans('Number of outers sold')">{{ item.sold }}</div>
        </template>

        <template #cell(sales_grp_currency_external)="{ item: subDepartment }">
            <span class="tabular-nums">{{ locale.currencyFormat(subDepartment.currency_code, subDepartment.sales_grp_currency_external) }}</span>
        </template>

        <template #cell(sales_grp_currency_external_delta)="{ item }">
            <div v-if="item.sales_grp_currency_external_delta">
                <span>{{ item.sales_grp_currency_external_delta.formatted }}</span>
                <FontAwesomeIcon
                    :icon="getIntervalChangesIcon(item.sales_grp_currency_external_delta.is_positive)?.icon"
                    class="text-xxs md:text-sm"
                    :class="[
                        getIntervalChangesIcon(item.sales_grp_currency_external_delta.is_positive).class,
                        getIntervalStateColor(item.sales_grp_currency_external_delta.is_positive),
                    ]"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
            <div v-else>
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faEquals"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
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
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faMinus"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
                <FontAwesomeIcon
                    :icon="faEquals"
                    class="text-xxs md:text-sm"
                    fixed-width
                    aria-hidden="true"
                />
            </div>
        </template>

        <template #cell(code)="{ item: subDepartment }">
            <Link v-if="masterSubDepartmentRoute(subDepartment)" :href="masterSubDepartmentRoute(subDepartment)"
                  class="primaryLink">
                {{ subDepartment["code"] }}
            </Link>
        </template>
    </Table>

     <Dialog v-model:visible="visibleDialog" modal header="Edit Parent" :style="{ width: '25rem' }"
        :content-style="{ overflow: 'visible', paddingLeft: '20px', paddingRight: '20px', }">
        <div>
            <PureMultiselectInfiniteScroll :fetchRoute="{
                name: 'grp.json.master_shop.master_departments_and_sub_departments',
                parameters: {
                    masterShop: (route().params as RouteParams).masterShop,
                    master_department_only: true
                }
            }" :required="true" valueProp="id" type_label="department-and-sub-department" labelProp="code"
            v-model="selectedParentId" />
        </div>

        <div class="flex justify-end gap-2 mt-4">
            <Button type="tertiary" :label="ctrans('Cancel')" @click="visibleDialog = false" />
            <Button type="save" :label="ctrans('Save')" @click="onSaveChangeParent"  :loading="loadingChangeParent"/>
        </div>
    </Dialog>
</template>
