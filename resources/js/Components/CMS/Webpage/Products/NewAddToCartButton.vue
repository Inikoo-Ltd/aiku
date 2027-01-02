<script setup lang="ts">
import { inject, ref, computed, watch } from 'vue'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { router } from '@inertiajs/vue3'
import { notify } from '@kyvg/vue3-notification'
import { ctrans } from '@/Composables/useTrans'
import { debounce, get, set } from 'lodash-es'
import { ProductResource } from '@/types/Iris/Products'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { pushGtmEvent, buildGtmProductPayload } from '@/Composables/useGtm'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import axios from 'axios'
import { library } from "@fortawesome/fontawesome-svg-core"
import { routeType } from '@/types/route'
import { faGalaxy, faTimesCircle, faPlus, faMinus, faCartPlus } from "@fas";
import { faBaby, faCactus, faCircle, faObjectGroup, faUser, faHouse, faTruck, faTag, faPhone, faBars, faHeart } from "@fal";
import { faBasketShopping } from "@fortawesome/free-solid-svg-icons"
import {
  faBackpack,
  faTruckLoading,
  faTruckMoving,
  faTruckContainer,
  faUser as faUserRegular,
  faWarehouse,
  faWarehouseAlt,
  faShippingFast,
  faInventory,
  faDollyFlatbedAlt,
  faBoxes,
  faShoppingCart,
  faBadgePercent,
  faChevronRight,
  faCaretRight,
  faPhoneAlt,
  faGlobe,
  faPercent,
  faPoundSign,
  faClock,
} from "@far";
import { faLambda } from "@fad";

// Add icons to the library
library.add(
  faTimesCircle, faUser, faCactus, faBaby, faObjectGroup, faGalaxy, faLambda, faBackpack, faHouse, faTruck, faTag, faPhone, faPlus, faMinus, faCartPlus,
  faTruckLoading, faTruckMoving, faTruckContainer, faUserRegular, faWarehouse, faWarehouseAlt, faShippingFast, faInventory, faBars, faBasketShopping, 
  faDollyFlatbedAlt, faBoxes, faShoppingCart, faBadgePercent, faChevronRight, faCaretRight, faPhoneAlt, faGlobe, faPercent, faPoundSign, faClock, faHeart
);


library.add(faPlus, faMinus, faCartPlus)

const props = withDefaults(
    defineProps<{
        product: ProductResource
        addToBasketRoute: routeType
        updateBasketQuantityRoute: routeType
        hasInBasket?: any
        buttonStyle?: any
        buttonStyleHover?: any
        icon?: string | [string, string]
        routeGettransactionProductData?: routeType
    }>(),
    {
        routeGettransactionProductData: 
        { 
            name: 'iris.json.basket_transaction_product_data' 
        },
        hasInBasket: {
            id: null,
            quantity_ordered: 0,
            quantity_ordered_new: 0,
            asset_id: null
        }
    }
)

const localBasket = ref({...props.hasInBasket})
const layout = inject('layout', retinaLayoutStructure)
const isLoadingSubmitQuantityProduct = ref(false)
type Status = null | 'loading' | 'success' | 'error' | 'connectionLost'
const status = ref<Status>(null)

const pushAddToCart = (quantity: number) => {
    if (quantity <= 0) {
        return
    }

    pushGtmEvent('add_to_cart', buildGtmProductPayload(props.product as any, {
        currencyCode: layout?.iris?.currency?.code,
        quantity,
    }))
}


const currentQuantity = computed(() => {
  const quantityNew = Number(get(localBasket.value, 'quantity_ordered_new') ?? 0)
  const quantity = Number(get(localBasket.value, 'quantity_ordered') ?? 0)

    return quantityNew
        
})



// Check if value is dirty (changed) - dari ButtonAddToBasketInFamily
const compIsValueDirty = computed(() => {
    return get(localBasket.value, ['quantity_ordered_new'], null) !== get(localBasket.value, ['quantity_ordered'], null)
})

// Set status with timeout - dari ButtonAddToBasketInFamily
let statusTimeout: ReturnType<typeof setTimeout> | null = null
const setStatus = (newStatus: Status) => {
    status.value = newStatus
    if (statusTimeout) clearTimeout(statusTimeout)
    if (newStatus && newStatus !== 'loading') {
        statusTimeout = setTimeout(() => {
            status.value = null
        }, 3000)
    }
}

// Section: get updated product to manipulating props.product
const fetchProduct = async (transId?: string|number|null) => {
    if (!transId) return

    try {
        const response = await axios.get(
            route(props.routeGettransactionProductData.name, {transaction: transId})
        )

        const newProduct = response.data
        Object.keys(newProduct).forEach(key => {
            props.product[key] = newProduct[key]
        })

        return newProduct
    } catch (error: any) {
        console.error('error', error)

        if (error.response?.status === 404) {
            return { quantity_ordered: 0 }
        }
    }
}

const removeBasketDataOfProduct = () => {
    delete props.product.transaction_id
    delete props.product.offer_net_amount_per_quantity
    delete props.product.offer_price_per_unit
    delete props.product.offers_data
}

// Add to basket function - exact copy dari ButtonAddToBasketInFamily
const onAddToBasket = async (product: ProductResource, basket: any) => {
    try {
        setStatus('loading')
        isLoadingSubmitQuantityProduct.value = true
        const response = await axios.post(
            route(props.addToBasketRoute.name, {
                product: product.id
            }),
            {
                quantity: get(basket, ['quantity_ordered_new'], basket.quantity_ordered),
                ...props.addToBasketRoute.body,
            }
        )

        if (response.status !== 200) {
            throw new Error('Failed to add to basket')
        }

        const productToAddToBasket = {
            ...product,
            transaction_id: response.data?.transaction_id,
            quantity_ordered: response.data?.quantity_ordered,
            quantity_ordered_new: response.data?.quantity_ordered,
        }

        // Check the product in Basket, if exist: replace, not exist: push
        const products = layout.rightbasket?.products
        if (products) {
            const index = products.findIndex((p: any) => p.transaction_id === productToAddToBasket.transaction_id)
            if (index !== -1) {
                products[index] = productToAddToBasket
            } else {
                products.unshift(productToAddToBasket)
            }
        }

        layout.reload_handle()
        fetchProduct(response.data?.transaction_id)
        const currentList = layout.family_page?.productInBasket?.list || {}

        const updatedList = {
            ...currentList,
            [product.id]: {
                transaction_id: response.data?.transaction_id,
                quantity_ordered: response.data?.quantity_ordered,
                quantity_ordered_new: response.data?.quantity_ordered,
                department_id: response.data?.department_id,
                sub_department_id: response.data?.sub_department_id,
                family_id: response.data?.family_id,
                is_golden_product: response.data?.is_golden_product,
            }
        }


        set(layout, ['family_page', 'productInBasket', 'list'], updatedList)

        product.transaction_id = response.data?.transaction_id
        basket.quantity_ordered = response.data?.quantity_ordered
        setStatus('success')


        pushAddToCart(response.data?.quantity_ordered ?? get(basket, ['quantity_ordered_new'], 0))

    } catch (error: any) {
        setStatus('error')
        set(basket, ['quantity_ordered_new'], basket.quantity_ordered ?? 0)
        notify({
            title: ctrans("Something went wrong"),
            text: error.response?.data?.message || ctrans("Failed to add product to basket"),
            type: "error"
        })
    } finally {
        isLoadingSubmitQuantityProduct.value = false
    }
}

// Update quantity function - exact copy dari ButtonAddToBasketInFamily
const onUpdateQuantity = (product: ProductResource, basket: any) => {
    const isWillRemoveFrombasket = get(basket, ['quantity_ordered_new'], 0) === 0
    const productTransactionId = product.transaction_id
    const previousQuantity = Number(get(basket, ['quantity_ordered'], 0)) || 0
    const nextQuantity = Number(get(basket, ['quantity_ordered_new'], basket.quantity_ordered)) || 0

    let onUpdateFinished: () => void = () => {}
    const updateFinished = new Promise<void>(resolve => onUpdateFinished = resolve)

    router[props.updateBasketQuantityRoute.method || 'post'](
        route(props.updateBasketQuantityRoute.name, {
            transaction: product.transaction_id,
            product: product.id
        }),
        {
            quantity_ordered: get(basket, ['quantity_ordered_new'], basket.quantity_ordered),
            quantity: get(basket, ['quantity_ordered_new'], basket.quantity_ordered)
        },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['iris'],
            onStart: () => {
                setStatus('loading')
                isLoadingSubmitQuantityProduct.value = true
            },
            onSuccess: () => {
                setStatus('success')
                layout.reload_handle()
                basket.quantity_ordered = nextQuantity
                pushAddToCart(nextQuantity - previousQuantity)
                if (isWillRemoveFrombasket) {
                    // Remove product from layout basket
                    const products = layout.rightbasket?.products
                    if (products) {
                        const index = products.findIndex((p: any) => p.transaction_id === productTransactionId)
                        if (index !== -1) {
                            products.splice(index, 1)
                        }
                    }

                    removeBasketDataOfProduct()
                } else {
                    // Update product quantity in layout basket
                    const products = layout.rightbasket?.products
                    if (products) {
                        const index = products.findIndex((p: any) => p.transaction_id === productTransactionId)
                        if (index !== -1) {
                            products[index].quantity_ordered = nextQuantity
                            products[index].quantity_ordered_new = nextQuantity
                        }
                    }

                    fetchProduct(productTransactionId)
                }

                const currentList = layout.family_page?.productInBasket?.list || {}
                const existingEntry = currentList[product.id] || {}
                const updatedList = {
                    ...currentList,
                    [product.id]: {
                        transaction_id: product.transaction_id,
                        quantity_ordered: nextQuantity,
                        quantity_ordered_new: nextQuantity,
                        department_id: existingEntry.department_id ?? null,
                        sub_department_id: existingEntry.sub_department_id ?? null,
                        family_id: existingEntry.family_id ?? null,
                        is_golden_product: existingEntry.is_golden_product ?? false,
                    }
                }


        set(layout, ['family_page', 'productInBasket', 'list'], updatedList)
            },
            onError: errors => {
                setStatus('error')
                basket.quantity_ordered_new = basket.quantity_ordered
                notify({
                    title: ctrans("Something went wrong"),
                    text: errors.message || ctrans("Failed to update product quantity in basket"),
                    type: "error"
                })
            },
            onNetworkError: () => {
                setStatus('connectionLost')
                basket.quantity_ordered_new = basket.quantity_ordered
                layout.reload_handle()
                fetchProduct(productTransactionId).then(savedProduct => {
                    if (!savedProduct) {
                        return
                    }

                    basket.quantity_ordered = savedProduct.quantity_ordered
                    basket.quantity_ordered_new = savedProduct.quantity_ordered

                    if (savedProduct.quantity_ordered === 0) {
                        product.quantity_ordered = 0
                        product.quantity_ordered_new = 0
                        removeBasketDataOfProduct()
                        set(layout, ['family_page', 'productInBasket', 'list'], {
                            ...layout.family_page?.productInBasket?.list,
                            [product.id]: { quantity_ordered: 0, quantity_ordered_new: 0 }
                        })
                    }
                })

                return false
            },
            onFinish: () => {
                isLoadingSubmitQuantityProduct.value = false
                onUpdateFinished()
            },
        }
    )

    return updateFinished
}

// Main function to add/update product - dari ButtonAddToBasketInFamily
const addAndUpdateProduct = () => {
    if (!localBasket.value.quantity_ordered) {
        onAddToBasket(props.product, localBasket.value)
    } else if (localBasket.value.quantity_ordered_new === 0) {
        onUpdateQuantity(props.product, localBasket.value)
    } else {
        onUpdateQuantity(props.product, localBasket.value)
    }
}

// Debounced version - dari ButtonAddToBasketInFamily
const debAddAndUpdateProduct = debounce(() => {
    addAndUpdateProduct()
}, 900)

// Handle quantity change
const updateQuantity = (newQuantity: number) => {

    if (newQuantity === 0) {
        set(localBasket.value, ['quantity_ordered_new'], 0)
    } else {
        set(localBasket.value, ['quantity_ordered_new'], Math.max(0, newQuantity))
    }

    // trigger debounced update jika berubah
    if (compIsValueDirty.value) {
        debAddAndUpdateProduct()
    }
}


// Handle increment
const increment = () => {
    if (currentQuantity.value === 0) {
        // First time adding to cart, set to 1
        updateQuantity(1)
    } else {
        updateQuantity(currentQuantity.value + 1)
    }
}

// Handle decrement  
const decrement = () => {
    updateQuantity(currentQuantity.value - 1)
}


const orderQuantity = async (quantity: number) => {
    set(localBasket.value, ['quantity_ordered_new'], Math.max(0, quantity))

    if (!localBasket.value.quantity_ordered) {
        await onAddToBasket(props.product, localBasket.value)

        return
    }

    await onUpdateQuantity(props.product, localBasket.value)
}

defineExpose({ orderQuantity })

const instantAddToBasket = () => {
    set(localBasket.value, ['quantity_ordered_new'], 1)
    onAddToBasket(props.product, localBasket.value)
}

const showChartButton = computed(() => {
    const quantityOrdered = get(localBasket.value, ['quantity_ordered'], 0)
    return !quantityOrdered && currentQuantity.value === 0
})

const canOrder = computed(() => {
    return props.product.stock > 0 || !!props.product.pre_order
})

const hoveredButton = ref<string | null>(null)


watch(
  () => props.hasInBasket,
  (newVal) => {
    localBasket.value = { ...newVal }
  },
  { deep: true, immediate: true }
)

</script>

<template>
    <div class="group relative">
        <!-- State awal: qty 0, tampilkan icon + -->
        <button v-if="showChartButton" @click.stop.prevent="instantAddToBasket" :style="buttonStyle"
            :disabled="isLoadingSubmitQuantityProduct || !canOrder"
            class="rounded-full button-cart hover:bg-green-700 bg-gray-800 text-gray-300  h-10 w-10 flex items-center justify-center transition-all disabled:opacity-50 disabled:cursor-not-allowed shadow-lg"
            v-tooltip="ctrans('Add to basket')">
            <LoadingIcon v-if="isLoadingSubmitQuantityProduct" class="text-gray-600" />
            <FontAwesomeIcon v-else :icon="icon ? icon : faShoppingCart" fixed-width />
        </button>

        <!-- State: qty > 0, tampilkan quantity dan expand saat hover -->
        <div v-else @click.stop :style="buttonStyleHover"
            class="rounded-full button-cart bg-gray-200 h-10 transition-all flex items-center justify-between md:justify-center group-hover:justify-between group-hover:bg-gray-300 overflow-hidden relative shadow md:shadow-lg"
            :class="[
                'group-hover:w-24 w-24 md:w-10',
                { 'opacity-50': isLoadingSubmitQuantityProduct }
            ]">

            <!-- Loading overlay -->
            <div v-if="isLoadingSubmitQuantityProduct"
                class="absolute inset-0 flex items-center justify-center bg-gray-200 rounded-full z-10">
                <LoadingIcon class="text-gray-600" />
            </div>

            <!-- Minus button (visible on hover) -->
            <button @click.stop.prevent="decrement" :disabled="isLoadingSubmitQuantityProduct || currentQuantity <= 0" @mouseenter="hoveredButton = 'minus'" @mouseleave="hoveredButton = null"  type="button"
                class="md:hidden group-hover:flex w-9 h-9 md:w-6 md:h-6 text-gray-100 hover:bg-gray-100 text-xs items-center justify-center  rounded-full disabled:opacity-30 disabled:cursor-not-allowed absolute left-1 z-20">
                <FontAwesomeIcon :icon="faMinus" :style="{
                    color: hoveredButton === 'minus' ? 'black' : buttonStyleHover?.color
                }" fixed-width  />
            </button>

            <!-- Quantity display (always visible) -->
            <span @click.stop.prevent
                class="text-sm font-medium  min-w-[1rem] cursor-default relative z-10 px-1 text-center self-center">
                {{ currentQuantity }}
            </span>

            <!-- Plus button (visible on hover) -->
            <button @click.stop.prevent="increment"  type="button"
                :disabled="isLoadingSubmitQuantityProduct" @mouseenter="hoveredButton = 'plus'" @mouseleave="hoveredButton = null"
                class="md:hidden group-hover:flex w-9 h-9 md:w-6 md:h-6 text-gray-100 hover:bg-gray-100 text-xs items-center justify-center  rounded-full disabled:opacity-30 disabled:cursor-not-allowed absolute right-1 z-20">
                <FontAwesomeIcon :icon="faPlus" :style="{
                    color: hoveredButton === 'plus' ? 'black' : buttonStyleHover?.color
                }" fixed-width />
            </button>
        </div>

        <p v-if="status === 'connectionLost'" role="alert" class="absolute bottom-full right-0 z-30 mb-1 w-36 rounded bg-white px-1.5 py-1 text-right text-xs text-red-500 shadow">
            {{ ctrans("Failed to update product quantity in basket") }}
        </p>
    </div>
</template>

<style scoped lang="scss">
/* Ensure smooth transitions */
.group:hover .group-hover\:w-20 {
    transition: width 0.2s ease-in-out;
}

/* Prevent text selection on buttons */
button {
    user-select: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
}

/* Ensure buttons don't interfere with parent click events */
button {
    position: relative;
    z-index: 30;
}

/* Prevent event bubbling to parent Link */
.group {
    pointer-events: auto;
}

.group * {
    pointer-events: auto;
}


.button-cart {
    &:hover {
        background: v-bind('`${buttonStyleHover?.background ?? "var(--theme-color-2)"}`') !important;
        color: v-bind('`${buttonStyleHover?.color ?? "var(--theme-color-3)"}`') !important;
        font-family: v-bind('`${buttonStyleHover?.fontFamily}`') !important;
        font-size: v-bind('`${buttonStyleHover?.fontSize}`') !important;
        font-style: v-bind('`${buttonStyleHover?.fontStyle}`') !important;
    }
}
</style>