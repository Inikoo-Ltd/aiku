<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 24 Mar 2024 21:06:12 Malaysia Time, Mexico City, Mexico
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3";
import PageHeading from "@/Components/Headings/PageHeading.vue";
import TableTradeUnits from "@/Components/Tables/Grp/Goods/TableTradeUnits.vue";
import { capitalize } from "@/Composables/capitalize";
import { PageHeadingTypes } from "@/types/PageHeading";
import { computed, ref } from "vue";
import Tabs from "@/Components/Navigation/Tabs.vue";
import { useTabChange } from "@/Composables/tab-change";
import Button from "@/Components/Elements/Buttons/Button.vue";
import Dialog from "@/Components/Utils/Dialog.vue";
import InputText from "@/Components/Pure/InputText.vue";
import PickList from 'primevue/picklist';
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue";
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue";
import Image from "@common/Components/Image.vue";
import { faTrash } from "@fas";
import { faPencil, faAtom } from "@fal";
import BulkEditSectionsModal from "@/Components/Forms/BulkEditSectionsModal.vue";
import BulkTranslateTradeUnitNamesButton from "@/Components/Goods/BulkTranslateTradeUnitNamesButton.vue";
import { ctrans } from "@/Composables/useTrans";
import { TradeUnit } from "@/types/trade-unit";

const props = defineProps<{
    title: string;
    pageHead: PageHeadingTypes;
    tabs: {
        current: string;
        navigation: {};
    };
    index?: {};
    sales?: {};
    currentBrand?: {
        slug: string
        id: number
    }
    is_checkbox?: boolean
    bulk_edit?: {
        sections: Record<string, any>
    } | null
}>();

const currentTab = ref<string>(props?.tabs?.current ?? "index");
const handleTabUpdate = (tabSlug: string) => {
    selectedTradeUnits.value = []
    useTabChange(tabSlug, currentTab)
};

const _tableTradeUnits = ref<InstanceType<typeof TableTradeUnits> | null>(null)
const selectedTradeUnits = ref<TradeUnit[]>([])
const isBulkEditVisible = ref(false)
const modalVisible = ref(false);
const valueTradeUnit = ref([])
const loading = ref(false)
const openModal = () => {
    modalVisible.value = true;
};

const closeModal = () => {
    modalVisible.value = false;
};

const component = computed(() => {
    const components: Record<string, any> = {
        index: TableTradeUnits,
        sales: TableTradeUnits,
    };

    return components[currentTab.value];
});

const addTradeUnit = () => {
    router.patch(
        route("grp.models.brand.brands.attach-multiple", {
            brand: props.currentBrand.id
        }), // adjust to your actual route name
        { trade_units : valueTradeUnit.value},
        {
            onStart : () => {loading.value = true},
            onSuccess: () => {
                modalVisible.value = false;
            },
            onError: (errors) => {
                console.error(errors);
            },
            onFinish : () => {loading.value = false}
        }
    ); 
};

const removeTradeUnit = (id: number) => {
    valueTradeUnit.value = valueTradeUnit.value.filter(
        (item: any) => item.id !== id
    );
};


</script>

<template>

    <Head :title="capitalize(title)" />

    <PageHeading :data="pageHead">
        <template v-if="bulk_edit" #otherBefore>
            <Button
                v-tooltip="selectedTradeUnits.length ? '' : ctrans('Select trade units in the table first')"
                :icon="faPencil"
                :label="selectedTradeUnits.length ? `${ctrans('Bulk Edit')} (${selectedTradeUnits.length})` : ctrans('Bulk Edit')"
                type="secondary"
                :disabled="!selectedTradeUnits.length"
                @click="isBulkEditVisible = true"
            />
            <BulkTranslateTradeUnitNamesButton :tradeUnits="selectedTradeUnits" />
        </template>
        <template #button-add-trade-units="{ action }">
            <Button :icon="action.icon" :label="action.label" :style="action.style" @click="openModal" />
        </template>
    </PageHeading>

    <Tabs :current="currentTab" :navigation="tabs?.navigation" @update:tab="handleTabUpdate" />

    <component
        :is="component"
        ref="_tableTradeUnits"
        :key="currentTab"
        :tab="currentTab"
        :data="props[currentTab]"
        :isCheckBox="is_checkbox"
        @onSelectTradeUnits="(tradeUnits: TradeUnit[]) => selectedTradeUnits = tradeUnits"
    />

    <BulkEditSectionsModal
        v-if="bulk_edit"
        v-model:visible="isBulkEditVisible"
        :sections="bulk_edit.sections"
        :items="selectedTradeUnits"
        itemsKey="trade_units"
        :itemsLabel="ctrans('trade units')"
        :itemsIcon="faAtom"
        @removeItem="(tradeUnitId: number) => _tableTradeUnits?.deselectTradeUnit(tradeUnitId)"
    />

    <!-- PrimeVue Dialog -->
    <Dialog 
        v-if="currentBrand"
        v-model:visible="modalVisible" 
        modal 
        header="Add Trade Unit" 
        :style="{ width: '60vw', height: '80vh'}"
        :contentStyle="{ maxHeight: '80vh', overflowY: 'visible' }"
        :on-close="valueTradeUnit = []"
    >
        <div class="flex flex-col gap-3 h-full">
            <label class="text-sm font-medium">{{ ctrans("Trade Unit") }}</label>

            <PureMultiselectInfiniteScroll v-model="valueTradeUnit"
                :fetch-route="{ name: 'grp.json.brand.all_trade_units', parameters: {
                    brand: currentBrand?.id
                } }"
                :object="true" labelProp="name" value-prop="id" ref="_pureMultiselectInfiniteScroll" mode="multiple"
                :showClear="false" :required="true">
            </PureMultiselectInfiniteScroll>

            <div class="max-h-[50vh] h-[50vh] overflow-y-auto flex flex-col border rounded p-1">
                <div v-for="item in valueTradeUnit" :key="item.id"
                    class="flex items-center justify-between py-1 px-2 border rounded">
                    <!-- Left: Image + Info -->
                    <div class="flex items-center gap-2">
                        <Image :src="item?.image?.thumbnail"
                            class="w-10 h-10 object-cover rounded border border-gray-200" />

                        <div class="flex flex-col leading-tight">
                            <div class="text-sm font-semibold text-gray-800">
                                {{ item.code }}
                            </div>
                            <div class="text-xs text-gray-500">
                                {{ item.name }}
                            </div>
                        </div>
                    </div>

                    <!-- Right: Delete -->
                    <Button :icon="faTrash" type="negative" size="xs" @click="removeTradeUnit(item.id)" />
                </div>
            </div>

            <div class="flex justify-end gap-2 mt-4">
                <Button :label="ctrans('Cancel')" type="gray" @click="closeModal" />
                <Button :label="ctrans('Save')" @click="addTradeUnit" :loading="loading" />
            </div>
        </div>
    </Dialog>
</template>