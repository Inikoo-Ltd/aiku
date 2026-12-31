<script setup lang="ts">
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faInfoCircle, faSave, faExclamationTriangle } from "@fas";
import Message from "@/Components/Pure/Message.vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import { faAlbumCollection, faEdit } from "@fal";
import { faPlus } from "@far";
import ProductCategoryCard from '@/Components/ProductCategoryCard.vue';
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue';
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue';
import SalesAnalysisMovers from '@/Components/SalesAnalysis/SalesAnalysisMovers.vue';
import ProductCategoryStats from '@/Components/Product/ProductCategoryStats.vue';
import { ctrans } from "@/Composables/useTrans"
import Dialog from '@/Components/Utils/Dialog.vue';
import { ref, inject } from 'vue';
import Button from '@/Components/Elements/Buttons/Button.vue';
import InputVolDiscount from '@/Components/Forms/Fields/InputVolDiscount.vue';
import MasterFamilyBestSellers from '@/Components/Master/MasterFamilyBestSellers.vue';
import MasterFamilyShopsStatus from '@/Components/Master/MasterFamilyShopsStatus.vue';
import MasterFamilyCompleteness from '@/Components/Master/MasterFamilyCompleteness.vue';

const screenType = inject('screenType', ref('desktop'))

library.add(faAlbumCollection);

const props = defineProps<{
    data: {
        family: {
            data: any,
        },
        tags?: Array<any>
        bestSellers?: {
            products: any[]
            currency: string
            route: { name: string, parameters: Record<string, any> }
        }
        shopsStatus?: any
        completeness?: any
    },
    master_vol_gr_reward?: {
        show_gr_vol: boolean
        gr_vol_discount_quantity: number
        gr_vol_discount_percentage: number
        missing_gr_children_count?: number
        missing_gr_route?: { name: string, parameters: Record<string, any> }
    }
    salesData?: object
    salesAnalysisTeaser?: object
    breakdownRoute?: (row: { id: number; slug: string | null }) => string | null
    actions?: any
}>();

const navigateTo = () => {
    const routeParams = route().params;

    switch (route().current()) {
        case "grp.masters.master_shops.show.master_sub_departments.master_families.show":
            router.visit(route("grp.masters.master_shops.show.master_sub_departments.master_families.edit", {
                ...routeParams,
                section: 1
            }));
            break;

        case "grp.masters.master_shops.show.master_families.show":
            router.visit(route("grp.masters.master_shops.show.master_families.edit", { ...routeParams, section: 1 }));
            break;

        default:
            router.visit(route("grp.masters.master_shops.show.master_departments.show.master_families.edit", {
                ...routeParams,
                section: 1
            }));
            break;
    }
}

const isOpenModalMasterGROffer = ref(false);

const grOfferForm = useForm({
    vol_gr_offer: {
        item_quantity: 0,
        percentage_off: 0,
    }
})

const openModalMasterGROffer = () => {
    grOfferForm.vol_gr_offer = {
        item_quantity: props.master_vol_gr_reward?.gr_vol_discount_quantity ?? 0,
        percentage_off: props.master_vol_gr_reward?.gr_vol_discount_percentage ?? 0,
    }
    isOpenModalMasterGROffer.value = true
}

const saveGROffer = () => {
    grOfferForm.patch(
        route('grp.models.master_product_category.update', props.data.family?.data?.id),
        {
            onSuccess: () => {
                isOpenModalMasterGROffer.value = false
            }
        }
    )
}
</script>

<template>
    <div class="pb-8 m-5 [container-type:inline-size]">
        <Message
            v-if="!data.family?.data.description || !data.family?.data.description_title || !data.family?.data.description_extra && actions"
            severity="error" closable class="mb-4">
            <template #icon>
                <FontAwesomeIcon :icon="faInfoCircle" fixed-width />
            </template>
            <div class="ml-2">
                <div class="flex gap-2 flex-wrap box-border">
                    <span v-if="!data.family?.data.description_title">{{ ctrans("Description Title is missing")
                        }}.</span>
                    <span v-if="!data.family?.data.description">{{ ctrans("Description is missing") }}.</span>
                    <span v-if="!data.family?.data.description_extra">{{ ctrans("Extra description is missing")
                        }}.</span>
                </div>
                {{ ctrans("Please") }}
                <Link
                    @click="navigateTo"
                    class="underline font-bold">
                {{ ctrans("add missing description fields") }}
                </Link>.
            </div>
        </Message>

        <div class="grid grid-cols-1 gap-4 [@container(min-width:44rem)]:grid-cols-[minmax(16rem,1fr)_minmax(0,2fr)] [@container(min-width:76rem)]:grid-cols-[minmax(17rem,5fr)_minmax(0,11fr)_minmax(18rem,4fr)]">
            <div class="min-w-0">
                <dd v-if="data.tags && data.tags.length > 0" class="font-medium flex flex-wrap gap-1 pb-3">
                    <span v-for="tag in data.tags" :key="tag.id" v-tooltip="'tag'"
                        class="px-2 py-0.5 rounded-full text-xs bg-green-50 border border-blue-100">
                        {{ tag.name }}
                    </span>
                </dd>
                <ProductCategoryCard subtle :data="data.family?.data"  />
            </div>

            <div class="min-w-0">
                <SalesAnalysisTeaser :teaser="salesAnalysisTeaser" class="mb-4" />

                <div class="flex flex-wrap gap-4">
                    <SalesAnalyticsCompact v-if="salesData" :salesData="salesData" class="min-w-0 grow basis-[23rem]" />
                    <SalesAnalysisMovers :teaser="salesAnalysisTeaser" :breakdownRoute="breakdownRoute" class="min-w-0 grow-[2] basis-[22rem]" />
                </div>

                <MasterFamilyBestSellers v-if="data.bestSellers" :data="data.bestSellers" class="mt-4" />
            </div>

            <div class="min-w-0 [@container(min-width:44rem)]:col-span-2 [@container(min-width:76rem)]:col-span-1 space-y-4">
                <MasterFamilyShopsStatus v-if="data.shopsStatus" :data="data.shopsStatus" />
                <MasterFamilyCompleteness v-if="data.completeness" :data="data.completeness" :shopsTotal="data.shopsStatus?.total ?? 0" @edit="navigateTo" />

                <div v-if="master_vol_gr_reward?.show_gr_vol" class="offer">
                    <template v-if="master_vol_gr_reward?.show_gr_vol">
                        <div class="mb-1 flex items-center gap-2 font-bold">
                            {{ ctrans("Active Gold Reward offer") }}:
                            <FontAwesomeIcon v-if="props.master_vol_gr_reward?.gr_vol_discount_percentage" v-tooltip="ctrans('Edit')" :icon="faEdit" class="ml-auto cursor-pointer text-amber-500" fixed-width @click="openModalMasterGROffer" />
                        </div>
                        <div
                            v-if="props.master_vol_gr_reward?.gr_vol_discount_percentage"
                            @click="openModalMasterGROffer"
                            class="mb-1 grid w-full cursor-pointer grid-cols-[minmax(0,1fr)_auto] gap-x-2 rounded-md border border-amber-400 px-3 py-2 font-semibold"
                        >
                            <span>{{ ctrans('Trigger Quantity') }}</span>
                            <span class="whitespace-nowrap">: {{ props.master_vol_gr_reward?.gr_vol_discount_quantity }} {{ ctrans("Qty") }}</span>
                            <span>{{ ctrans('Discount Percentage') }}</span>
                            <span class="whitespace-nowrap">: {{ parseFloat(props.master_vol_gr_reward?.gr_vol_discount_percentage as any) }} %</span>
                        </div>
                        <div
                            v-else
                            class="mb-1 w-full py-2 px-4 border border-amber-400 rounded-md font-semibold text-white bg-gradient-to-br from-amber-300 to-amber-500 cursor-pointer"
                            @click="openModalMasterGROffer"
                        >
                            <FontAwesomeIcon :icon="faPlus" fixed-width />
                            {{ ctrans('Add Master GR Offer') }}
                        </div>
                        <Link
                            v-if="master_vol_gr_reward?.missing_gr_children_count && master_vol_gr_reward?.missing_gr_route"
                            :href="route(master_vol_gr_reward.missing_gr_route.name, master_vol_gr_reward.missing_gr_route.parameters)"
                            class="mt-1 text-sm text-yellow-600 flex items-center gap-1 hover:text-yellow-700"
                        >
                            <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width />
                            {{ master_vol_gr_reward.missing_gr_children_count }} {{ ctrans("shop family missing Gold Reward offer") }}
                        </Link>
                        <Dialog v-model:visible="isOpenModalMasterGROffer" modal header="Gold Reward Offer" :style="{ width: '50rem' }" closable :draggable="false" :dismissableMask="screenType === 'desktop'" closeOnEscape>
                            <InputVolDiscount
                                :form="grOfferForm"
                                fieldName="vol_gr_offer"
                                :fieldData="{ initial_value: { item_quantity: 0, percentage_off: 0 } }"
                            />
                            <div class="flex">
                                <Button
                                    :icon="faSave"
                                    :type="'save'"
                                    :class="'ml-auto'"
                                    :loading="grOfferForm.processing"
                                    @click="saveGROffer"
                                />
                            </div>
                        </Dialog>
                    </template>
                </div>

                <!-- Product State Stats -->
                <ProductCategoryStats v-if="data.family?.data.stats" :stats="data.family?.data.stats" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.offer :deep(.background-primary) {
    background-color: #ff862f;
}

.offer :deep(.text-primary) {
    color:#ff862f;
}
</style>
