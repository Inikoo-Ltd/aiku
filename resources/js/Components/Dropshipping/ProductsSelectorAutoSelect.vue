<script setup lang="ts">

import { inject, ref, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import PureInput from '@/Components/Pure/PureInput.vue'
import { ctrans } from '@/Composables/useTrans'
import type { FailedProductAdd } from '@/Composables/useBasketProductAdds'
import { debounce, get, memoize, set } from 'lodash-es'
import Pagination from '@/Components/Table/Pagination.vue'
import Image from '../../Common/Components/Image.vue'
import { routeType } from '@/types/route'
import { faCheckCircle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import NumberWithButtonSave from '../NumberWithButtonSave.vue'
import LoadingIcon from '../Utils/LoadingIcon.vue'
import ConditionIcon from '../Utils/ConditionIcon.vue'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faImage } from "@fal"
library.add(faCheckCircle, faImage)

const props = defineProps<{
    routeFetch: routeType
    isLoadingSubmit?: boolean
    isLoadingComponent?: boolean
    headLabel?: string
    submitLabel?: string
    withQuantity?: boolean
    label_result?: string
    valueToRefetch?: string
    listLoadingProducts: {       
    }
    listFailedProducts?: Record<string, FailedProductAdd>
}>()


const emits = defineEmits<{
    (e: "submit", val: {}): void
}>()

interface Portfolio {
    id: number
    name: string
    code: string
    image: string
    gross_weight: string
    price: number
    currency_code: string
}

const layout = inject('layout', layoutStructure)
const locale = inject('locale', null)

const isLoadingFetch = ref(false)
const hasFailedFetch = ref(false)

// Method: Get a portfolio list
const queryPortfolio = ref('')
const portfoliosList = ref<Portfolio[]>([])
const portfoliosMeta = ref()
const portfoliosLinks = ref()
const getPortfoliosList = async (url?: string) => {
    isLoadingFetch.value = true
    hasFailedFetch.value = false
    try {
        const urlToFetch = url || route(props.routeFetch.name, {
            ...props.routeFetch.parameters,
            'filter[global]': queryPortfolio.value
        })
        const response = await axios.get(urlToFetch)
        portfoliosList.value = response.data.data
        portfoliosMeta.value = response?.data.meta || null
        portfoliosLinks.value = response?.data.links || null
        isLoadingFetch.value = false
    } catch (e) {
        console.error('Error', e)
        isLoadingFetch.value = false
        portfoliosList.value = []
        hasFailedFetch.value = true
    }
}
const debounceGetPortfoliosList = debounce(() => (getPortfoliosList()), 500)

const submitterOfProduct = memoize((_productId: number) => debounce((item: Portfolio) => {
    emits('submit', item)
}, 500))

const failedAdd = (item: { historic_asset_id: number }) => props.listFailedProducts?.[`id-${item.historic_asset_id}`]


onMounted(()=> {
    getPortfoliosList()
})

onUnmounted(() => {
    portfoliosList.value = []
    portfoliosMeta.value = null
    portfoliosLinks.value = null
    queryPortfolio.value = ''
})

watch(() => props.valueToRefetch, (newVal, oldVal) => {
    getPortfoliosList()
})
</script>

<template>
    <div>
        <slot name="header">
            <div class="mx-auto text-center text-lg md:text-2xl font-semibold pb-4">
                {{ headLabel ?? ctrans("Add products") }}
            </div>
        </slot>

        <div class="relative isolate">
            <div v-if="isLoadingSubmit" class="flex justify-center items-center text-7xl text-white absolute z-10 inset-0 bg-black/40">
                <LoadingIcon />
            </div>

            <div class="mb-2">
                <PureInput
                    v-model="queryPortfolio"
                    @update:modelValue="() => debounceGetPortfoliosList()"
                    :placeholder="ctrans('Input to search portfolios')"
                />
                <slot name="afterInput">
                </slot>
            </div>

            <div class="h-full md:h-[500px] text-base font-normal">
                <div class="col-span-4 pb-2 h-fit overflow-auto flex flex-col">
                    <div class="flex justify-between items-center">
                        <div class="font-semibold text-base md:text-lg py-1">{{ props.label_result ?? ctrans("Result") }} ({{ locale?.number(portfoliosMeta?.total || 0) }})</div>
                    </div>
                    <div class="border-t border-gray-300 mb-1"></div>
                    <div class="max-h-[380px] md:h-[400px] overflow-auto py-2 relative">
                        <!-- Products list -->
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-3 pb-2">
                            <template v-if="!isLoadingFetch">
                                <template v-if="portfoliosList.length > 0">
                                    <div
                                        v-for="(item, index) in portfoliosList"
                                        :key="index"
                                        class="relative h-auto rounded xcursor-pointer p-2 flex flex-col md:flex-row gap-x-2 border"
                                        :class="[
                                            typeof item.available_quantity !== 'undefined' && item.available_quantity < 1 ? 'bg-gray-200 border border-gray-300 opacity-40' : ''
                                        ]"
                                    >
                                        <slot name="product" :item="item">
                                            <div class="mx-auto md:m-0 w-16 h-16 aspect-square flex justify-center items-center">
                                                <Image v-if="item.image" :src="item.image" class="overflow-hidden" imageCover :alt="item.name" />
                                                <div v-else class="h-full w-full flex justify-center items-center border border-gray-300 rounded">
                                                    <FontAwesomeIcon icon="fal fa-image" class="text-2xl opacity-70" fixed-width aria-hidden="true" />
                                                </div>
                                            </div>

                                            <div class="flex flex-col justify-between h-full">
                                                <div>
                                                    <div class="w-fit" xclick="() => selectProduct(item)">
                                                        <div v-if="!item.no_code" v-tooltip="ctrans('Code')" class="w-fit text-xxs md:text-xs text-gray-400 italic mt-2 md:mt-0 md:mb-1">{{ item.code || 'no code' }}</div>
                                                        <div v-tooltip="ctrans('Name')" class="w-fit text-justify md:text-left font-semibold leading-none mb-1 text-sm md:text-base">{{ item.name || 'no name' }}</div>
                                                        <div v-tooltip="ctrans('Available stock')" class="w-fit text-xxs md:text-xs xtext-gray-400 italic mb-1">{{ ctrans("Stock") }}: {{ locale.number(item.available_quantity || 0) }} {{ ctrans("available") }}</div>
                                                        <div v-if="item.reference" v-tooltip="ctrans('Reference')" class="w-fit text-xs text-gray-400 italic">{{ item.reference || 'no reference' }}</div>
                                                        <div v-if="item.gross_weight" v-tooltip="ctrans('Weight')" class="w-fit text-xs text-gray-400 italic">{{ item.gross_weight }}</div>
                                                    </div>

                                                    <!-- Section: Price -->
                                                    <div v-if="!item.no_price" xclick="() => selectProduct(item)" v-tooltip="ctrans('Price')" class="mb-2 w-fit text-xs text-gray-x500">
                                                        {{ locale?.currencyFormat(layout?.iris?.currency?.code, item.price || 0) }}
                                                    </div>
                                                </div>

                                                <!-- Button: quantity -->
                                                <div v-if="withQuantity && (item?.available_quantity && item?.available_quantity > 0)" class="mt-auto flex items-center gap-x-2">
                                                    <NumberWithButtonSave
                                                        :key="failedAdd(item)?.times ?? 0"
                                                        :modelValue="get(item, 'quantity_ordered', 0)"
                                                        :bindToTarget="{
                                                            min: 0,
                                                            max: item?.available_quantity
                                                        }"
                                                        @update:modelValue="(e: number) => (
                                                            // Put auto select action here
                                                            set(item, 'quantity_selected', e),
                                                            submitterOfProduct(item.id)(item)
                                                        )"
                                                        allowZero
                                                        noUndoButton
                                                        noSaveButton
                                                        parentClass="w-min"
                                                    />
                                                    <ConditionIcon class="xabsolute -right-3 top-1" :state="get(listLoadingProducts, [`id-${item.historic_asset_id}`], undefined)" />
                                                </div>
                                                <p v-if="failedAdd(item)?.message" role="alert" class="mt-1 text-xs text-red-500">{{ failedAdd(item)?.message }}</p>
                                            </div>
                                        </slot>
                                    </div>
                                </template>
                                <div v-else-if="hasFailedFetch" role="alert" class="text-center text-red-500 col-span-3">
                                    {{ ctrans("Error while get the products list.") }}
                                </div>
                                <div v-else class="text-center text-gray-500 col-span-3">
                                    {{ ctrans("No products found") }}
                                </div>
                            </template>
                            <div
                                v-else
                                v-for="(item, index) in 6"
                                :key="index"
                                class="rounded cursor-pointer w-full h-20 flex gap-x-2 border skeleton"
                            >
                            </div>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <Pagination
                        v-if="portfoliosMeta"
                        :on-click="getPortfoliosList"
                        :has-data="true"
                        :meta="portfoliosMeta"
                        xexportLinks="queryBuilderProps.exportLinks"
                        :per-page-options="[]"
                        xon-per-page-change="onPerPageChange"
                    />

                    <div class="md:mt-4">
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
