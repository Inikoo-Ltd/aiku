<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import Button from "../Elements/Buttons/Button.vue"
import { notify } from "@kyvg/vue3-notification"
import { router } from "@inertiajs/vue3"
import { ref } from "vue"
import { routeType } from "@/types/route"
import ProductsSelector from "./ProductsSelector.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

const props = defineProps<{
    step: {
        current: number
    }
    routes: {
        syncAllRoute: routeType
        addPortfolioRoute: routeType
        bulk_upload: routeType
        itemRoute: routeType
        updatePortfolioRoute: routeType
        batchDeletePortfolioRoute: routeType
    }
    platform_data: {
        id: number
        code: string
        name: string
        type: string
    }
    platform_user_id: number
    productTextsLanguage?: string
}>()


const emits = defineEmits<(e: "onDone") => void>()


// Section: Add portfolios
const isLoadingSubmit = ref(false)
const onSubmitAddPortfolios = async (idProduct: number[]) => {
    router.post(route(props.routes.addPortfolioRoute.name, props.routes.addPortfolioRoute.parameters), {
        items: idProduct
    }, {
        onBefore: () => isLoadingSubmit.value = true,
        onError: (error) => {
            notify({
                title: ctrans("Something went wrong."),
                text: error.products || undefined,
                type: "error"
            })
        },
        onSuccess: () => {
            router.reload({ only: ["pageHead", "products"] })
            notify({
                title: ctrans("Success!"),
                text: ctrans("Successfully added portfolios"),
                type: "success"
            })
            emits("onDone")
        },
        onFinish: () => isLoadingSubmit.value = false
    })
}


// Filter portfolios by type
const filterList = [
    {
        label: ctrans("Product"),
        value: "product"
    },
    {
        label: ctrans("Department"),
        value: "department"
    },
    {
        label: ctrans("Sub-department"),
        value: "sub_department"
    },
    {
        label: ctrans("Family"),
        value: "family"
    }
]
const selectedList = ref(filterList[0])

// const portfoliosList = ref([])
// const stepLoading = ref(false)

// const fetchIndexUnuploadedPortfolios = async () => {
// 	stepLoading.value = true
// 	const data = await axios.get(
// 		route('retina.dropshipping.customer_sales_channels.portfolios.index',
// 			{
// 				customerSalesChannel: route().params.customerSalesChannel,
// 				'filter[un_upload]': 'true',
// 			}
// 		)
// 	)
// 	portfoliosList.value = data.data.data
// 	stepLoading.value = false
// }

// watch(() => props.step.current, async (newStep, oldStep) => {
// 	// console.log('Step changed to:', oldStep, newStep)
// 	if (newStep === 1 || newStep === 2) {
// 		fetchIndexUnuploadedPortfolios()
// 	}
// })

// onMounted(() => {
//     fetchIndexUnuploadedPortfolios()
// })
</script>

<template>
    <div>
        <!-- Head: step 0 -->
        <div class="grid grid-cols-4 mb-4">
            <div class="relative">
            </div>
            <div class="col-span-2 mx-auto text-center text-2xl font-semibold pb-4">
                {{ ctrans("Add products to your product") }}
                <FontAwesomeIcon v-tooltip="ctrans(`Will added to My Products section`)" icon="fal fa-info-circle" class="text-lg text-gray-400 hover:text-gray-600" fixed-width aria-hidden="true" />
                <div v-if="productTextsLanguage" class="mt-1 text-sm font-normal text-gray-500">
                    {{ ctrans("Names and descriptions are added in :language", { language: productTextsLanguage }) }}
                </div>
            </div>
        </div>

        <!-- 0: Select Product -->
        <KeepAlive>
            <ProductsSelector
                :headLabel="ctrans('Add products to portfolios')"
                :route-fetch="{
                    name: props.routes.itemRoute.name,
                    parameters: {
                        ...props.routes.itemRoute.parameters,
                        'filter[type]': selectedList.value,
                    },
                }"
                :valueToRefetch="selectedList.value"
                :label_result="selectedList.label"
                :isLoadingSubmit
                @submit="(products: {}[]) => onSubmitAddPortfolios(products.map((product: any) => product.id))"
                class="px-4"
            >
                <template #header>
                    <div>
                    </div>
                </template>

                <template #afterInput>
                    <div class="flex gap-2 text-sm font-semibold text-gray-500 mt-2 max-w-sm">
                        <div v-for="list in filterList"
                             @click="selectedList = list"
                             class="whitespace-nowrap py-2 px-3 cursor-pointer rounded border "
                             :class="selectedList.value === list.value ? 'bg-gray-700 text-white border-gray-400' : 'border-gray-300 hover:bg-gray-200'"
                        >
                            {{ list.label }}
                        </div>
                    </div>
                </template>

                <template #bottom-button="{ selectedProduct, isLoadingSubmit }">
                    <div class="mt-4">
                        <Button
                            @click="() => onSubmitAddPortfolios(selectedProduct.map((product: any) => product.id))"
                            :disabled="selectedProduct.length < 1"
                            v-tooltip="selectedProduct.length < 1 ? ctrans('Select at least one product') : ''"
                            :label="`${ctrans('Add')} ${selectedProduct.length} products and close`"
                            type="primary"
                            full
                            icon="fas fa-plus"
                            :loading="isLoadingSubmit"
                        />
                    </div>
                </template>
            </ProductsSelector>
        </KeepAlive>
    </div>
</template>
