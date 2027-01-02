<script setup lang="ts">
import Button from '@/Components/Elements/Buttons/Button.vue'
import ConditionIcon from '@/Components/Utils/ConditionIcon.vue'
import { router } from '@inertiajs/vue3'
import { inject, ref, watch, computed } from 'vue'
import { debounce, set, toInteger } from 'lodash-es'
import axios from 'axios'

import { ProductResource } from '@/types/Iris/Products'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { pushGtmEvent, buildGtmProductPayload } from '@/Composables/useGtm'

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faLongArrowRight } from '@fal'
import { faPlus, faMinus } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
import { ctrans } from '@/Composables/useTrans'
import { stepDiscountTotal } from '@/Composables/stepDiscountTotal'
import { heldQuantityChange } from '@/Composables/sizeBasketAction'

library.add(faLongArrowRight, faPlus, faMinus)


const product = defineModel<ProductResource>('product', { required: true })


const props = withDefaults(
  defineProps<{
    customerData: any
    buttonStyle?: any
    classContainer?: string
    holdQuantity?: boolean
    sizeLabel?: string | null
    specialOfferPercentageOff?: number
  }>(),
  {
    classContainer: 'flex items-center gap-2 relative', // default string
    holdQuantity: false,
    sizeLabel: null,
    specialOfferPercentageOff: 0
  }
)



const layout = inject('layout', retinaLayoutStructure)
const locale = inject('locale', aikuLocaleStructure)


const customer = ref({ ...props.customerData })

const status = ref<null | 'loading' | 'success' | 'error'>(null)
const failureMessage = ref('')
const hasReachedStockLimit = ref(false)
let statusTimeout: ReturnType<typeof setTimeout> | null = null

const isLoadingSubmitQuantityProduct = ref(false)

const availableStock = computed(() => {
    if (product.value.pre_order) {
        return product.value.pre_order.max_quantity ?? Infinity
    }

    const stock = customer.value.stock ?? product.value.stock

    return Number.isFinite(Number(stock)) ? Number(stock) : Infinity
})


const pushAddToCart = (quantity: number) => {
    if (quantity <= 0) {
        return
    }

    pushGtmEvent('add_to_cart', buildGtmProductPayload(product.value as any, {
        currencyCode: layout?.iris?.currency?.code,
        quantity,
    }))
}

const setStatus = (newStatus: typeof status.value, message = '') => {
    status.value = newStatus
    failureMessage.value = message
    if (statusTimeout) clearTimeout(statusTimeout)

    if (newStatus === 'success' || newStatus === 'error') {
        statusTimeout = setTimeout(() => (status.value = null), 3000)
    }
}

const showWarning = () => {
    hasReachedStockLimit.value = true
}


// Section: fetch customer ordering product data (quantity_ordered_new, offers_data, etc..)
const fetchCustomerOrderingProduct = async () => {

    try {
        if (product.value.id) {
            const response = await axios.get(
                route("iris.json.product.ecom_ordering_data", {
                    product: product.value.id,
                })
            )

            const heldQuantity = holdsQuantity.value && hasUnsavedQuantity.value ? customer.value.quantity_ordered_new : null

            Object.keys(response.data).forEach(key => {
                if (props.customerData) {
                    props.customerData[key] = response.data[key]
                }

                customer.value[key] = response.data[key]
            })

            if (heldQuantity !== null) {
                customer.value.quantity_ordered_new = heldQuantity
                shareSelectedQuantity(heldQuantity)
            }
        } else throw new Error("Product ID is required")


    } catch (error: any) {
        console.error('error', error)
    }
}


const onAddToBasket = async (productData: ProductResource, quantity: number) => {
    try {
        setStatus('loading')
        isLoadingSubmitQuantityProduct.value = true

        const response = await axios.post(
            route('iris.models.transaction.store', { product: productData.id }),
            { quantity }
        )

        const payload = response.data

        Object.assign(customer.value, {
            transaction_id: payload.transaction_id,
            quantity_ordered: payload.quantity_ordered,
            quantity_ordered_new: payload.quantity_ordered
        })

        Object.assign(product.value, {
            transaction_id: payload.transaction_id,
            quantity_ordered: payload.quantity_ordered
        })

        pushAddToCart(payload.quantity_ordered ?? quantity)

        const products = layout.rightbasket?.products
        if (products) {
            const manipProduct = {
                ...product.value,
                quantity_ordered: payload.quantity_ordered,
                quantity_ordered_new: payload.quantity_ordered,
                web_image_thumbnail: product.value?.web_images?.main?.thumbnail
            }
            const index = products.findIndex((p: any) => p.transaction_id === payload.transaction_id)
            index !== -1
                ? (products[index] = { ...manipProduct })
                : products.unshift({ ...manipProduct })
        }

        const currentList = layout.family_page?.productInBasket?.list || {}
        const updatedList = {
            ...currentList,
            [product.value.id]: {
                transaction_id: payload.transaction_id,
                quantity_ordered: payload.quantity_ordered,
                quantity_ordered_new:  payload.quantity_ordered,
                department_id: payload.department_id,
                sub_department_id: payload.sub_department_id,
                family_id: payload.family_id,
                is_golden_product: payload.is_golden_product,
            }
        }
        set(layout, ['family_page', 'productInBasket', 'list'], updatedList)
        layout.reload_handle()
        fetchCustomerOrderingProduct()

        setStatus('success')
    } catch (error: any) {
        setStatus('error', error.response?.data?.message || ctrans('Failed to add product to basket'))
    } finally {
        isLoadingSubmitQuantityProduct.value = false
    }
}

const onUpdateQuantity = async () => {
    const qty = customer.value.quantity_ordered_new ?? 0
    const transactionId = customer.value.transaction_id
    const willRemove = qty === 0
    const previousQty = customer.value.quantity_ordered ?? 0

    try {
        setStatus('loading')
        isLoadingSubmitQuantityProduct.value = true

        const response = await axios.post(
            route('iris.models.transaction.update', { transaction: transactionId }),
            { quantity_ordered: qty }
        )

        const payload = response.data

        customer.value.quantity_ordered = payload.quantity_ordered
        customer.value.transaction_id = payload.transaction_id
        product.value.quantity_ordered = payload.quantity_ordered
        product.value.transaction_id = payload.transaction_id

        const products = layout.rightbasket?.products
        if (products) {
            const index = products.findIndex((p: any) => p.transaction_id === transactionId)
            if (index !== -1) {
                if (willRemove) {
                    products.splice(index, 1)
                } else {
                    products[index].quantity_ordered = qty
                    products[index].quantity_ordered_new = qty
                }
            }
        }

        const currentList = layout.family_page?.productInBasket?.list || {}
        const updatedList = {
            ...currentList,
            [product.value.id]: {
                transaction_id: payload.transaction_id,
                quantity_ordered: payload.quantity_ordered,
                quantity_ordered_new:  qty,
                department_id: payload.department_id,
                sub_department_id: payload.sub_department_id,
                family_id: payload.family_id,
                is_golden_product: payload.is_golden_product,
            }
        }
        set(layout, ['family_page', 'productInBasket', 'list'], updatedList)
        pushAddToCart(payload.quantity_ordered - previousQty)
        fetchCustomerOrderingProduct()
        layout.reload_handle()

        setStatus('success')
    } catch (error: any) {
        setStatus('error', error.response?.data?.message || ctrans('Failed to update product quantity'))
    } finally {
        isLoadingSubmitQuantityProduct.value = false
    }
}

const debouncedSync = debounce(() => {
    const current = customer.value.quantity_ordered || 0
    const next = customer.value.quantity_ordered_new ?? current

    if (!customer.value.transaction_id && next > 0) {
        onAddToBasket(product.value, next)
        return
    }

    onUpdateQuantity()
}, 700)

const hasStepDiscount = computed(() => (product.value.step_discount?.steps?.length ?? 0) > 0)

const holdsQuantity = computed(() => props.holdQuantity || hasStepDiscount.value)

const hasUnsavedQuantity = computed(() =>
    Number(customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0) !== Number(customer.value.quantity_ordered ?? 0)
)

const selectedQuantity = computed<number>(() =>
    Number(customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0) || 0
)

const basketQuantity = computed<number>(() => Number(customer.value.quantity_ordered ?? 0) || 0)

const heldChange = computed(() =>
    heldQuantityChange(basketQuantity.value, selectedQuantity.value, props.sizeLabel ?? (product.value.size_resolved ? product.value.size_label : null))
)

const heldButtonLabel = computed<string>(() => ctrans(heldChange.value.label.text, heldChange.value.label.replacements))

const showsSelectionTotal = computed<boolean>(() =>
    holdsQuantity.value && hasUnsavedQuantity.value && selectedQuantity.value > 0
)

const selectionTotal = computed(() =>
    stepDiscountTotal(Number(product.value.price) || 0, product.value.step_discount?.steps, selectedQuantity.value, props.specialOfferPercentageOff)
)

const syncOrHoldQuantity = () => {
    if (holdsQuantity.value) {
        return
    }

    debouncedSync()
}

const selectQuantity = (quantity: number) => {
    debouncedSync.cancel()

    if (quantity <= 0) {
        set(customer.value, ['quantity_ordered_new'], customer.value.quantity_ordered ?? 0)
        return
    }

    const next = Math.min(quantity, availableStock.value)
    if (next !== quantity) showWarning()

    set(customer.value, ['quantity_ordered_new'], next)
}

const onSubmitHeldQuantity = async () => {
    const quantity = customer.value.quantity_ordered_new ?? 0

    if (!customer.value.transaction_id) {
        await onAddToBasket(product.value, quantity > 0 ? quantity : 1)
        return
    }

    await onUpdateQuantity()
}


const incrementQty = () => {
    const current = customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0

    if (current >= availableStock.value) {
        showWarning()
        return
    }

    set(customer.value, ['quantity_ordered_new'], current + 1)
    syncOrHoldQuantity()
}

const decrementQty = () => {
    const current = customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0
    set(customer.value, ['quantity_ordered_new'], Math.max(0, current - 1))
    syncOrHoldQuantity()
}


const setQuantity = async (quantity: number) => {
    const next = Math.min(Math.max(0, quantity), customer.value.stock)

    if (next !== quantity) showWarning()

    debouncedSync.cancel()
    set(customer.value, ['quantity_ordered_new'], next)

    if (!customer.value.transaction_id && next > 0) {
        await onAddToBasket(product.value, next)
        return
    }

    await onUpdateQuantity()
}

const onManualInput = (e: Event) => {
    const value = Number((e.target as HTMLInputElement).value)
    if (Number.isNaN(value)) return

    const next = Math.min(Math.max(0, value), availableStock.value)
    if (next !== value) showWarning()

    set(customer.value, ['quantity_ordered_new'], next)
    syncOrHoldQuantity()
}

const isDecimalQty = computed(() => {
    const qty = customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0
    return qty % 1 !== 0
})

const numerator = computed(() => {
    const qty = customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0
    return Math.round(qty * (product.value.units ?? 1))
})

const onNumeratorInput = (e: Event) => {
    const value = Math.round(Number((e.target as HTMLInputElement).value))
    if (Number.isNaN(value) || value < 0) return

    const units = product.value.units ?? 1
    const next = value / units

    if (next > availableStock.value) {
        showWarning()
        set(customer.value, ['quantity_ordered_new'], availableStock.value)
    } else {
        set(customer.value, ['quantity_ordered_new'], next)
    }
    syncOrHoldQuantity()
}



const disableDecrement = computed(() => {
    const currentQty = customer.value.quantity_ordered_new ?? customer.value.quantity_ordered ?? 0
    return isLoadingSubmitQuantityProduct.value || currentQty <= 0
})


watch(
    () => props.customerData,
    val => {
        const pendingQuantity = holdsQuantity.value && hasUnsavedQuantity.value ? customer.value.quantity_ordered_new : null
        customer.value = { ...val }

        if (pendingQuantity !== null) {
            customer.value.quantity_ordered_new = pendingQuantity
        }
    },
    { deep: true }
)
const shareSelectedQuantity = (quantity: number) => {
    if (!holdsQuantity.value || !props.customerData) {
        return
    }

    if (Number(props.customerData.quantity_ordered_new ?? props.customerData.quantity_ordered ?? 0) !== quantity) {
        props.customerData.quantity_ordered_new = quantity
    }
}

watch(selectedQuantity, shareSelectedQuantity)

watch(() => product.value.id, () => {
    failureMessage.value = ''
    hasReachedStockLimit.value = false
})

defineExpose({ setQuantity, selectQuantity })
</script>

<template>
    <div>
        <div :class="[props.classContainer, { 'is-step-discount': holdsQuantity }]">
            <span v-if="holdsQuantity && basketQuantity > 0" class="qty-control-label">{{ ctrans('Total in basket') }}</span>
            <div class="qty-control">
                <button class="qty-btn" :disabled="disableDecrement" @click="decrementQty">
                    <FontAwesomeIcon icon="fas fa-minus" fixed-width />
                </button>

                <!-- Fix this UI: make the denominator inside the same box with input -->
                <template v-if="isDecimalQty">
                    <input type="number" class="qty-input" :disabled="isLoadingSubmitQuantityProduct"
                        :value="numerator" @input="onNumeratorInput" />
                    <span class="opacity-70 xtext-sm select-none px-1">/{{ product.units }}</span>
                </template>

           
                <input v-else type="number" class="qty-input" :disabled="isLoadingSubmitQuantityProduct"
                    :value="toInteger(customer.quantity_ordered_new) ?? toInteger(customer.quantity_ordered) ?? 0" @input="onManualInput" />

                <button class="qty-btn" :disabled="isLoadingSubmitQuantityProduct" @click="incrementQty">
                    <FontAwesomeIcon icon="fas fa-plus" fixed-width />
                </button>
            </div>

            <ConditionIcon class="qty-status" :state="status" />

            <slot name="qty-add-button" :data="{product,customer,onAddToBasket,isLoadingSubmitQuantityProduct}">
                 <Button
                    v-if="holdsQuantity"
                    class="qty-add-btn"
                    :icon="['decrease', 'remove'].includes(heldChange.direction) ? 'fas fa-minus' : 'fas fa-plus'"
                    :label="heldButtonLabel"
                    type="primary"
                    :injectStyle="buttonStyle"
                    size="lg"
                    :disabled="!!customer.transaction_id && !hasUnsavedQuantity"
                    :loading="isLoadingSubmitQuantityProduct"
                    @click="onSubmitHeldQuantity"
                />
                 <Button
                    v-else-if="!customer.quantity_ordered && !customer.quantity_ordered_new"
                    class="qty-add-btn"
                    icon="fas fa-plus" 
                    :label="ctrans('Add to basket')" 
                    type="primary" 
                    :injectStyle="buttonStyle" 
                    size="lg"
                    :loading="isLoadingSubmitQuantityProduct" 
                    @click="onAddToBasket(product, 1)" 
                />
            </slot>
       

            <div v-if="showsSelectionTotal" class="qty-info">
                <span class="qty-info-label">
                    {{ ctrans('Total for :quantity', { quantity: String(selectedQuantity) }) }}:
                </span>

                <strong v-if="selectionTotal.net < selectionTotal.gross" class="qty-price qty-price--offer">
                    <span class="qty-price-old">{{ locale.currencyFormat(layout?.iris?.currency?.code, selectionTotal.gross) }}</span>
                    <span class="qty-price-new">{{ locale.currencyFormat(layout?.iris?.currency?.code, selectionTotal.net) }}</span>
                </strong>
                <strong v-else class="qty-price">
                    {{ locale.currencyFormat(layout?.iris?.currency?.code, selectionTotal.gross) }}
                </strong>

                <span v-if="basketQuantity > 0" class="basis-full text-xs"
                    :class="heldChange.direction === 'decrease' ? 'font-medium text-amber-600' : 'qty-info-label'">
                    {{ ctrans('Your basket: :from → :to (not saved yet)', { from: String(basketQuantity), to: String(selectedQuantity) }) }}
                </span>
            </div>

            <div v-else-if="customer.quantity_ordered" class="qty-info">
                <span class="qty-info-label">
                    {{ ctrans('Current amount in basket') }}:
                </span>

                <!-- WITH OFFER -->
                <strong v-if="customer?.offer_price_per_unit && Object.keys(customer.offers_data).length"
                    class="qty-price qty-price--offer">
                    <span class="qty-price-old">
                        {{ locale.currencyFormat(layout?.iris?.currency?.code, product.price * customer.quantity_ordered) }}
                    </span>

                    <span class="qty-price-new">
                        {{ locale.currencyFormat(layout?.iris?.currency?.code, customer.offer_net_amount_per_quantity *
                            customer.quantity_ordered) }}
                    </span>
                </strong>

                <!-- NO OFFER -->
                <strong v-else class="qty-price">
                    {{ locale.currencyFormat(layout?.iris?.currency?.code, product.price * customer.quantity_ordered) }}
                </strong>
            </div>
        </div>

        <p v-if="failureMessage" role="alert" class="mt-2 text-xs text-red-500">{{ failureMessage }}</p>
        <p v-if="hasReachedStockLimit && selectedQuantity >= availableStock" role="status" class="mt-2 text-xs text-amber-600">
            {{ ctrans('You cannot add more than :stock items.', { stock: String(availableStock) }) }}
        </p>
    </div>
</template>

<style scoped>
input[type='number']::-webkit-inner-spin-button,
input[type='number']::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

input[type='number'] {
    -moz-appearance: textfield;
}


/* .qty-root {
  @apply  props. classContainer flex items-center gap-2 relative;
} */

.qty-control {
  @apply flex items-center border border-gray-200 rounded-lg overflow-hidden min-w-28 max-w-36;
}

.qty-control-label {
  @apply basis-full -mb-2 text-[11px] uppercase tracking-wide text-gray-500;
}

.qty-btn {
  @apply px-2.5 py-2 disabled:opacity-50 disabled:cursor-not-allowed;
}

.qty-input {
  @apply w-full h-10 text-center outline-none;
}

/* remove spinner */
.qty-input::-webkit-inner-spin-button,
.qty-input::-webkit-outer-spin-button {
  -webkit-appearance: none;
  margin: 0;
}

.qty-input {
  -moz-appearance: textfield;
}

.qty-status {
  @apply absolute -right-7 top-1/2 -translate-y-1/2;
}

.qty-add-btn {
  @apply ml-8;
}

.qty-info {
  @apply ml-2 text-gray-700 flex flex-col gap-0.5 text-xs sm:text-sm;
}

.is-step-discount {
  @apply flex-wrap gap-x-4 gap-y-3;
}

.is-step-discount .qty-add-btn {
  @apply ml-0 shrink-0 whitespace-nowrap;
}

.is-step-discount .qty-add-btn:disabled {
  @apply opacity-40 cursor-not-allowed;
}

.is-step-discount .qty-info {
  @apply ml-0 basis-full flex-row flex-wrap items-baseline gap-x-2 gap-y-0.5;
}

.qty-info-label {
  @apply text-gray-500;
}

.qty-price {
  @apply font-semibold text-gray-800 text-sm sm:text-base md:text-lg;
}

.qty-price--offer {
  @apply flex flex-wrap items-baseline gap-1;
}

.qty-price-old {
  @apply line-through opacity-60 text-gray-600 text-[10px] sm:text-xs;
}

.qty-price-new {
  @apply font-semibold text-green-600 text-base sm:text-lg md:text-xl;
}
</style>
