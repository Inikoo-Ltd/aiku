<script setup lang="ts">
import { ctrans } from '@/Composables/useTrans'
import EcomCheckoutSummary from "@/Components/Retina/Ecom/EcomCheckoutSummary.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { Head, Link, router } from "@inertiajs/vue3"
import { inject, ref, onMounted, nextTick, onBeforeUnmount, computed, watch } from "vue"
import { notify } from "@kyvg/vue3-notification"
import axios from "axios"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTag, faStar, faBoxHeart, faShieldAlt,faExclamationTriangle } from "@fas"
import { faCheck, faPlus as farPlus } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import { debounce } from 'lodash-es'
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import GiftMessagePanel from "@/Components/Order/GiftMessagePanel.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import TableEcomBasket from "@/Components/Retina/Ecom/Order/TableEcomBasket.vue"
import BasketStockIssues, { StockIssues } from "@/Components/Retina/Basket/BasketStockIssues.vue"
import BasketPreOrders, { BasketPreOrders as BasketPreOrdersData } from "@/Components/Retina/Basket/BasketPreOrders.vue"
import { Image as ImageTS } from "@/types/Image"
import { PageHeadingTypes } from "@/types/PageHeading"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import BasketDicRequest from "@/Components/Retina/Ecom/BasketDicRequest.vue"
import BasketEuVatOffer from "@/Components/Retina/Ecom/BasketEuVatOffer.vue"
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import EmptyState from '@/Components/Utils/EmptyState.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import Modal from '@/Components/Utils/Modal.vue'
import ProductsSelectorAutoSelect from '@/Components/Dropshipping/ProductsSelectorAutoSelect.vue'
import BasketRecommendationsInternal from '@/Components/Retina/BasketRecommendationsInternal.vue'
import { Address, AddressManagement } from '@/types/PureComponent/Address'
import { InputText, ToggleSwitch } from 'primevue'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import InformationIcon from '@/Components/Utils/InformationIcon.vue'
import { useLayoutStore } from "@/Stores/retinaLayout"
import EligibleGift from '@/Components/Order/EligibleGift.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import InputVoucherInBasket from '@/Components/Retina/Ecom/Order/InputVoucherInBasket.vue'
import UploadExcel from '@/Components/Upload/UploadExcel.vue'
import { UploadPallet } from '@/types/Pallet'
import WhatsAppNewsletterOptIn from "@/Components/Retina/Ecom/WhatsAppNewsletterOptIn.vue"
import { pushGtmEvent, buildGtmProductPayload } from '@/Composables/useGtm'
import { BasketBonusStock } from '@/types/Iris/BasketBonusStock'
library.add(faTag, faCheck, faExclamationTriangle)

interface ChargeResource {
    label: string
    name: string
    description: string
    state: string
    amount: number
    currency_code: string
}

const props = defineProps<{
    pageHead: PageHeadingTypes
    order: {
        id: string
        reference: string
        is_fully_paid: string
        customer_notes: string | null
        public_notes: string | null
        shipping_notes: string | null
        voucher_code: string | null
        unpaid_amount: string
        total_amount: string
        payment_amount: string
        currency_code: string
        customer_slug: string
        customer_name: string
        slug: string
        has_gift_message?: boolean
        gift_message?: string | null
        has_gift_message_pdf?: boolean
        gift_message_pdf_name?: string | null
    }
    bonus_stock?: BasketBonusStock[]
    dic_request?: { customer_id: number; dic: string | null } | null
    eu_vat_offer?: { customer_id: number; adoszam: string } | null
    upcoming_transactions: {
        data: {
            id: number
            product_code: string | null
            product_name: string | null
            quantity: number | string
            public_notes: string | null
            type: 'gift' | 'follow_on'
            state: string
        }[]
    }
    transactions: {
        data: {
            id: string
            state: string
            status: string
            quantity_ordered: string
            quantity_bonus: string
            quantity_dispatched: string
            quantity_fail: string
            quantity_cancelled: string
            gross_amount: string
            net_amount: string
            asset_code: string
            asset_name: string
            asset_type: string
            product_slug: string
            image: ImageTS
            created_at: string
            available_quantity: string
            currency_code: string
            deleteRoute: routeType
        }[]
    }
    summary: {
        net_amount: string
        gross_amount: string
        tax_amount: string
        goods_amount: string
        services_amount: string
        charges_amount: string
    }
    balance: string
    whatsapp_newsletter?: {
        is_subscribed: boolean
        label: string
        update_route: routeType
    }
    whatsapp_notifications?: {
        is_subscribed: boolean
        label: string
        update_route: routeType
    } | null
    total_to_pay: string
    cart_gross_amount: number
    routes: {
        update_route: routeType
        submit_route: routeType
        select_products: routeType
        pay_whit_balance: routeType
    }
    total_products: number
    is_in_basket: boolean
    contact_address: Address | null
    address_management: AddressManagement
    is_forbidden_delivery: boolean
    is_forbidden_billing: boolean
    charges: {
        premium_dispatch?: ChargeResource
        extra_packing?: ChargeResource
        insurance?: ChargeResource
        gift_message?: ChargeResource
    }
    gr_gifts: {
        is_eligible: boolean
        gifts: {
            id: number
            label: string
            selected: boolean
        }[]
        status: boolean
        meter: number[]
        is_gift_opted_out: boolean
        route_customer_update: {
            name: string
            parameters: Record<string, string | number>
        }
    }
    missed_offers: Record<string, { label: string }>
    stock_issues?: StockIssues
    pre_orders?: BasketPreOrdersData | null
    voucher: {
        id: number
        voucher_code: string
        voucher_amount: number
        status: string
        until: string
        name: string
        discount: string
    } | null
    is_basket_created: boolean
    shipping_options: {
        shipper_id: number
        name: string
        code: string
        amount: string | number
        is_tbc: boolean
        is_selected: boolean
    }[] | null
    select_shipper_route: routeType
    upload_spreadsheet?: {
        title: { label: string, information: string }
        progressDescription: string
        preview_template: { header: string[], rows: {}[] }
        upload_spreadsheet: UploadPallet
    } | null
}>()


const layout = inject('layout', retinaLayoutStructure)

onMounted(() => {
    if (window.Echo && layout.user?.customer_id && props.order?.id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`)
            .listen(".order-submitted", (eventData: { order_id: number }) => {
                if (eventData.order_id == props.order?.id) {
                    window.location.href = route("retina.ecom.orders.show", { order: (props.order as any)?.slug })
                }
            })
    }
})
onBeforeUnmount(() => {
    if (window.Echo && layout.user?.customer_id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`).stopListening(".order-submitted")
    }
})

const isLoadingSelectShipper = ref(false)
const onSelectShipper = async (shipperId: number) => {
    if (!props.select_shipper_route?.name) {
        return
    }
    isLoadingSelectShipper.value = true
    await axios.patch(
        route(props.select_shipper_route.name, props.select_shipper_route.parameters),
        { shipper_id: shipperId }
    )
        .catch((exception: any) => {
            notify({
                title: ctrans("Something went wrong"),
                text: exception.response?.data?.message ?? ctrans("Failed to change shipping method"),
                type: "error"
            })
        })
        .finally(() => {
            isLoadingSelectShipper.value = false
            router.reload({ preserveScroll: true })
        })
}
const locale = inject('locale', aikuLocaleStructure)
const screenType = inject<string>('screenType', 'desktop')
const isWhatsAppOptInShown = !!props.whatsapp_newsletter && !props.whatsapp_newsletter.is_subscribed && !!props.whatsapp_newsletter.update_route.parameters.customerComms
const isWhatsAppNotificationsOptInShown = !!props.whatsapp_notifications && !props.whatsapp_notifications.is_subscribed && !!props.whatsapp_notifications.update_route.parameters.customerComms

const isModalProductListOpen = ref(false)
const isModalUploadSpreadsheet = ref(false)
const listLoadingProducts = ref({

})
const isLoadingSubmit = ref(false)

// Teleport control with key for rerender
const isTeleportReady = ref(false)
const teleportKey = ref(0)

// Responsive slides per view

const checkTeleportTarget = () => {
    try {
        const targetElement = document.getElementById('retina-end-of-main')
        if (targetElement && targetElement.parentNode) {
            const rect = targetElement.getBoundingClientRect()
            if (rect.width > 0 || rect.height > 0 || targetElement.offsetParent !== null) {
                isTeleportReady.value = true
                teleportKey.value += 1 // Force rerender
                return true
            }
        }
    } catch (error) {
        console.warn('Error checking teleport target:', error)
    }
    return false
}

onMounted(async () => {
    await nextTick()
    
    
    // Wait a bit for layout to stabilize
    setTimeout(async () => {
        await nextTick()
        
        // Check immediately if target exists and is ready
        if (checkTeleportTarget()) {
            return
        }
        
        // If not found, use MutationObserver to watch for the element
        const observer = new MutationObserver(() => {
            if (checkTeleportTarget()) {
                observer.disconnect()
            }
        })
        
        observer.observe(document.body, {
            childList: true,
            subtree: true
        })
        
        // Fallback timeout
        setTimeout(() => {
            observer.disconnect()
            try {
                const targetElement = document.getElementById('retina-end-of-main')
                if (targetElement) {
                    isTeleportReady.value = true
                    teleportKey.value += 1 // Force rerender
                }
            } catch (error) {
                console.warn('Final teleport check failed:', error)
                isTeleportReady.value = false
            }
        }, 2000)
    }, 100)
})


// Section: Submit Note
const noteToSubmit = ref(props?.order?.customer_notes || '')
const deliveryInstructions = ref(props?.order?.shipping_notes || '')
const isDeliveryInstructionsOpen = ref(!!deliveryInstructions.value)
const isOtherInstructionsOpen = ref(!!noteToSubmit.value)
const recentlySuccessNote = ref<string[]>([])
const recentlyErrorNote = ref(false)
const isLoadingNote = ref<string[]>([])
const onSubmitNote = async (key_in_db: string, value: string) => {
    try {
        isLoadingNote.value.push(key_in_db)
        await axios.patch(route(props.routes.update_route.name, props.routes.update_route.parameters), {
            [key_in_db ?? 'customer_notes']: value
        })


        isLoadingNote.value = isLoadingNote.value.filter(item => item !== key_in_db)
        recentlySuccessNote.value.push(key_in_db)
        setTimeout(() => {
            recentlySuccessNote.value = recentlySuccessNote.value.filter(item => item !== key_in_db)
        }, 3000)
    } catch  {
        recentlyErrorNote.value = true
        setTimeout(() => {
            recentlyErrorNote.value = false
        }, 3000)

        notify({
            title: ctrans("Something went wrong"),
            text: ctrans("Failed to update the note, try again."),
            type: "error",
        })
    }
}
const debounceSubmitNote = debounce(() => onSubmitNote('customer_notes', noteToSubmit.value), 800)
const debounceDeliveryInstructions = debounce(() => onSubmitNote('shipping_notes', deliveryInstructions.value), 800)



interface Product {
    historic_asset_id: number
    id: number
    quantity_selected?: number
    transaction_id?: string
    quantity_ordered?: number
    slug?: string | null
    name?: string | null
    code?: string | null
    price?: number | string | null
    currency_code?: string | null
    family_code?: string | null
}

const pushAddToCartGtm = (product: Product, quantity: number) => {
    if (quantity <= 0) {
        return
    }

    pushGtmEvent(
        'add_to_cart',
        buildGtmProductPayload(
            {
                slug: product?.slug,
                name: product?.name,
                price: product?.price,
                currency_code: product?.currency_code ?? layout?.iris?.currency?.code ?? props.order?.currency_code ?? null,
                family_code: product?.family_code,
            },
            { quantity }
        )
    )
}

const onAddProducts = async (product: Product) => {
    const quantitySelected = Number(product.quantity_selected ?? 1)
    const quantityAdded = product?.transaction_id
        ? quantitySelected - Number(product.quantity_ordered ?? 0)
        : quantitySelected

    const storeRoute = {
        route_post: route('retina.models.product.add-to-basket', { 
            product: product.id
        }),
        method: 'post',
        body: {
            quantity: product.quantity_selected ?? 1,
        }
    }
    
    const routePost = product?.transaction_id ? {
        route_post: route('retina.models.transaction.update', {
            transaction: product.transaction_id
        }),
        method: 'patch',
        body: {
            quantity_ordered: product.quantity_selected ?? 1,
        }
    } : storeRoute

    // return

    const onlyProps = product?.transaction_id ? ['transactions', 'box_stats', 'total_products', 'balance', 'total_to_pay', 'summary'] : {}

    router[routePost.method](
        routePost.route_post,
        routePost.body,
        {
            ...onlyProps,
            onStart: () => {
                listLoadingProducts.value[`id-${product.historic_asset_id}`] = 'loading'
            },
            onBefore: () => 'isLoadingSubmit.value = true',
            onError: (error) => {
                notify({
                    title: ctrans("Something went wrong."),
                    text: error.products || error.message,
                    type: "error"
                })
                listLoadingProducts.value[`id-${product.historic_asset_id}`] = 'error'
            },
            onSuccess: () => {
                pushAddToCartGtm(product, quantityAdded)
                listLoadingProducts.value[`id-${product.historic_asset_id}`] = 'success'
                layout?.reload_handle?.()
            },
            onFinish: () => {
                isLoadingSubmit.value = false
                setTimeout(() => {
                    listLoadingProducts.value[`id-${product.historic_asset_id}`] = null
                }, 3000)
            }
        })
}

const onAddProductFromRecommender = async (productId: string, productCode: string, product: {}) => {
    // Check if product already exists in transactions
    const existingTransaction = props.transactions?.data?.find(transaction => 
        transaction.asset_code === productCode
    )

    const storeRoute = {
        route_post: route('retina.models.product.add-to-basket', {
            product: productId
        }),
        method: 'post',
        body: {
            quantity: 1,
        }
    }
    
    const routePost = existingTransaction ? {
        route_post: route('retina.models.transaction.update', {
            transaction: existingTransaction.id
        }),
        method: 'patch',
        body: {
            quantity_ordered: (parseInt(existingTransaction.quantity_ordered) + 1).toString(),
        }
    } : storeRoute

    const onlyProps = existingTransaction ? ['transactions', 'box_stats', 'total_products', 'balance', 'total_to_pay', 'summary'] : {}

    router[routePost.method](
        routePost.route_post,
        routePost.body,
        {
            preserveScroll: true,
            ...onlyProps,
            onStart: () => {
                listLoadingProducts.value[`recommender-${productId}`] = 'loading'
            },
            onBefore: () => {
                isLoadingSubmit.value = true
            },
            onError: (error) => {
                notify({
                    title: ctrans("Something went wrong."),
                    text: error.products || error.message,
                    type: "error"
                })
                listLoadingProducts.value[`recommender-${productId}`] = 'error'
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success!"),
                    text: ctrans("Product added to basket"),
                    type: "success"
                })
                
                layout?.reload_handle?.()

                listLoadingProducts.value[`recommender-${productId}`] = 'success'
            },
            onFinish: () => {
                isLoadingSubmit.value = false
                setTimeout(() => {
                    listLoadingProducts.value[`recommender-${productId}`] = null
                }, 3000)
            }
        })
}

// const blackListProductIds = computed(() => {
//     if (!props.transactions?.data) return []

//     return props.transactions.data
//         .map(transaction => transaction.id.toString())
//         .filter(Boolean)
// })

// Section: Charge Priority Dispatch
const isLoadingPriorityDispatch = ref(false)
const onChangePriorityDispatch = async (val: boolean) => {
    router.patch(
        route('retina.models.order.update_premium_dispatch', props.order.id),
        {
            is_premium_dispatch: val
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => { 
                isLoadingPriorityDispatch.value = true
            },
            onSuccess: () => {
                if (val) {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is changed to priority dispatch!"),
                        type: "success"
                    })
                } else {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is no longer on priority dispatch."),
                        type: "success"
                    })
                }
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update priority dispatch, try again."),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingPriorityDispatch.value = false
            },
        }
    )
}


// Section: Extra Packing
const isLoadingExtraPacking = ref(false)
const onChangeExtraPacking = async (val: boolean) => {
    router.patch(
        route('retina.models.order.update_extra_packing', props.order.id),
        {
            has_extra_packing: val
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingExtraPacking.value = true
            },
            onSuccess: () => {
                if (val) {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is changed to extra packing!"),
                        type: "success"
                    })
                } else {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is no longer on extra packing."),
                        type: "success"
                    })
                }
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update extra packing, try again."),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingExtraPacking.value = false
            },
        }
    )
}


// Section: Charge Gift Message
const isLoadingGiftMessage = ref(false)
const onChangeGiftMessage = async (val: boolean) => {
    router.patch(
        route('retina.models.order.update_gift_message', props.order.id),
        {
            has_gift_message: val
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingGiftMessage.value = true
            },
            onSuccess: () => {
                if (val) {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is changed to gift message!"),
                        type: "success"
                    })
                } else {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order is no longer on gift message."),
                        type: "success"
                    })
                }
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update gift message, try again."),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingGiftMessage.value = false
            },
        }
    )
}

const giftMessagePanel = ref<InstanceType<typeof GiftMessagePanel> | null>(null)
const isGiftMessageMissing = computed(() =>
    !!(props.order as any)?.has_gift_message && !!giftMessagePanel.value?.isMissing
)
const isPreOrderTermsPending = computed(() => !!props.pre_orders?.has_pre_orders && !props.pre_orders.is_accepted)


// Section: Charge Insurance
const isLoadingInsurance = ref(false)
const onChangeInsurance = async (val: boolean) => {
    router.patch(
        route('retina.models.order.update_insurance', props.order.id),
        {
            has_insurance: val
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingInsurance.value = true
            },
            onSuccess: () => {
                if (val) {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order has insurance!"),
                        type: "success"
                    })
                } else {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("The order no longer has insurance."),
                        type: "success"
                    })
                }
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to update insurance, try again."),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingInsurance.value = false
            },
        }
    )
}
</script>

<template>
    <Head :title="ctrans('Basket') + ' #' + order?.reference" />
    <PageHeading :data="pageHead">
        <template #other>
            <div v-if="screenType !== 'mobile'" class="flex items-center border border-gray-300 rounded-md divide-x divide-gray-300">
                <Button
                    v-if="upload_spreadsheet"
                    @click="() => isModalUploadSpreadsheet = true"
                    :label="ctrans('Upload products')"
                    icon="upload"
                    type="tertiary"
                    class="rounded-none border-0"
                />
                <Button
                    @click="() => isModalProductListOpen = true"
                    :label="ctrans('Add products')"
                    type="tertiary"
					icon="fas fa-plus"
					class="rounded-none border-none"
                />
			</div>

        </template>
    </PageHeading>
    <BasketDicRequest v-if="dic_request" :request="dic_request" />
    <BasketEuVatOffer v-if="eu_vat_offer" :offer="eu_vat_offer" />

    <div v-if="order?.has_insurance || order?.is_premium_dispatch || order?.has_extra_packing" class="absolute top-0 left-1/2 -translate-x-1/2 bg-yellow-500 rounded-b px-4 py-0.5 text-sm space-x-1">
        <FontAwesomeIcon v-if="order?.is_premium_dispatch" v-tooltip="ctrans('Premium dispatch')" :icon="faStar" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.has_extra_packing" v-tooltip="ctrans('Extra packing')" :icon="faBoxHeart" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.has_insurance" v-tooltip="ctrans('Insurance')" :icon="faShieldAlt" class="text-white animate-pulse" fixed-width aria-hidden="true" />
    </div>

    <EcomCheckoutSummary
        :order
        :summary
        :balance
        :address_management
        :is_forbidden_delivery
        :is_forbidden_billing
        :contact_address
        :currency_code="order?.currency_code"
        :isInBasket="true"
        :updateRoute="routes.update_route"
        :missed_offers
        :upcoming_transactions
        :bonus_stock
        :isShowAllOffersMeter="true"
    />
    
    <template v-if="order">
        <div class="mb-4 mx-4 mt-4 overflow-x-auto rounded-md border border-gray-200">
            <TableEcomBasket
                :data="transactions"
                :updateRoute="routes.update_route"
                :preOrderLines="pre_orders?.lines"
                :bonusStock="bonus_stock"
            >
                <template #gridHeaderActions>
                    <Button
                        v-if="screenType === 'mobile'"
                        @click="() => isModalProductListOpen = true"
                        :label="ctrans('Add products')"
                        type="tertiary"
                        icon="fas fa-plus"
                        size="s"
                        class="h-7 !py-0"
                    />
                </template>
            </TableEcomBasket>

            <div v-if="shipping_options" class="mx-3 md:mx-6 my-4 border border-gray-200 rounded-md p-3">
                <div class="font-medium mb-2">{{ ctrans('Shipping method') }}</div>
                <div class="space-y-1">
                    <label
                        v-for="option in shipping_options"
                        :key="option.shipper_id"
                        class="flex items-center justify-between gap-2 px-2 py-1.5 rounded border cursor-pointer"
                        :class="option.is_selected ? 'bg-indigo-50 border-indigo-300' : 'border-gray-200 hover:bg-gray-50'"
                        :aria-disabled="isLoadingSelectShipper">
                        <span class="flex items-center gap-2">
                            <input
                                type="radio"
                                name="shipping_option"
                                :checked="option.is_selected"
                                :disabled="isLoadingSelectShipper"
                                @change="() => onSelectShipper(option.shipper_id)"
                            />
                            <span>{{ option.name }}</span>
                        </span>
                        <span class="text-gray-600">
                            {{ option.is_tbc ? ctrans('To be confirmed') : locale.currencyFormat(order?.currency_code, option.amount) }}
                        </span>
                    </label>
                </div>
            </div>

            <div class="grid md:grid-cols-2 gap-x-8 py-4">
                <!-- Section: Instructions (delivery and other) -->
                <div class="w-full">
                    <div v-if="total_products > 0" class="flex flex-col md:flex-row xjustify-end px-3 md:px-6 gap-x-4">
                        <div class="grid md:grid-cols-2 gap-y-4 gap-x-4 w-full">
                            <!-- <div></div> -->
                
                            <!-- Input text: Delivery instructions -->
                            <button
                                v-if="screenType === 'mobile' && !isDeliveryInstructionsOpen"
                                type="button"
                                class="w-fit text-sm text-gray-600 hover:text-gray-800"
                                @click="isDeliveryInstructionsOpen = true"
                            >
                                <FontAwesomeIcon :icon="farPlus" fixed-width aria-hidden="true" />
                                {{ ctrans("Add delivery instructions") }}
                            </button>
                            <div v-else class="">
                                <div class="text-sm text-gray-600">
                                    <FontAwesomeIcon style="color: #93C5FD" icon="fal fa-truck" fixed-width aria-hidden="true"/>
                                    {{ ctrans("Delivery Instructions") }}
                                    :
                                </div>
                                <PureTextarea
                                    v-model="deliveryInstructions"
                                    @update:modelValue="() => debounceDeliveryInstructions()"
                                    :placeholder="ctrans('Add if needed') + ' (' + ctrans('This message will be printed in shipping label') + ')'"
                                    rows="4"
                                    :disabled="!is_in_basket"
                                    :loading="isLoadingNote.includes('shipping_notes')"
                                    :isSuccess="recentlySuccessNote.includes('shipping_notes')"
                                    :isError="recentlyErrorNote"
                                    :maxlength="35"
                                />
                            </div>
                            <!-- Input text: Other instructions -->
                            <button
                                v-if="screenType === 'mobile' && !isOtherInstructionsOpen"
                                type="button"
                                class="w-fit text-sm text-gray-600 hover:text-gray-800"
                                @click="isOtherInstructionsOpen = true"
                            >
                                <FontAwesomeIcon :icon="farPlus" fixed-width aria-hidden="true" />
                                {{ ctrans("Add other instructions") }}
                            </button>
                            <div v-else class="">
                                <div class="text-sm text-gray-600">
                                    <FontAwesomeIcon style="color: #599FF0" icon="fal fa-sticky-note" fixed-width aria-hidden="true"/>
                                    {{ ctrans("Other Instructions") }}:
                                </div>
                                <PureTextarea
                                    v-model="noteToSubmit"
                                    @update:modelValue="() => debounceSubmitNote()"
                                    :placeholder="ctrans('Add if needed')"
                                    rows="4"
                                    :loading="isLoadingNote.includes('customer_notes')"
                                    :isSuccess="recentlySuccessNote.includes('customer_notes')"
                                    :isError="recentlyErrorNote"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section: List of charges -->
                <div class="row-start-1 md:row-auto">
                    <!-- Section: Voucher Code -->
                    <InputVoucherInBasket
                        v-if="layout.retina.type == 'b2b'"
                        :voucher="voucher"
                        :order="order"
                        :routes="{
                            store: {
                                name: 'retina.models.order.store_voucher',
                                parameters: order?.id
                            },
                            remove: {
                                name: 'retina.models.order.remove_voucher',
                                parameters: order?.id
                            }
                        }"
                        :currentGrossAmount="summary.cart_gross_amount"
                    />

                    <!-- Section: Eligible Gifts -->
                    <div v-if="gr_gifts.status" class="flex justify-end px-3 md:px-6 mt-4">
                        <EligibleGift
                            :routeUpdate="{
                                name: 'retina.models.order.update_gr_gift',
                                parameters: order?.id
                            }"
                            :giftOptions="gr_gifts?.gifts"
                            :meter="gr_gifts.meter"
                            :isOptedOut="gr_gifts.is_gift_opted_out"
                            :routeOptOut="gr_gifts.route_customer_update"
                        />
                    </div>
                
                    <!-- Section: Charge Premium Dispatch -->
                    <div v-if="charges.premium_dispatch" class="flex gap-4 my-4 justify-between md:justify-end px-3 md:px-6">
                        <div class="flex items-center gap-x-1 relative" xclass="data?.data?.is_premium_dispatch ? 'text-green-500' : ''">
                            <InformationIcon v-if="charges.premium_dispatch?.description" :information="charges.premium_dispatch.description ?? ''" />
                            {{ charges.premium_dispatch?.label ? ctrans(charges.premium_dispatch.label) : ctrans(charges.premium_dispatch?.name ?? '') }}
                            <span class="text-gray-400">({{ locale.currencyFormat(charges.premium_dispatch?.currency_code, charges.premium_dispatch?.amount) }})</span>
                        </div>
                        <div class="flex justify-end items-center relative" xstyle="width: 200px;">
                            <ToggleSwitch
                                :modelValue="order?.is_premium_dispatch"
                                @update:modelValue="(e) => (onChangePriorityDispatch(e))"
                                xdisabled="isLoadingPriorityDispatch"
                            
                                :dt="{ root: { width: '2rem', height: '1.125rem', checkedBackground: '#22c55e', checkedHoverBackground: '#16a34a' }, handle: { size: '0.75rem' } }"
                            >
                                <template #handle>
                                    <LoadingIcon v-if="isLoadingPriorityDispatch" class="text-[8px] text-gray-600" />
                                </template>
                            </ToggleSwitch>
                        </div>
                    </div>
                    <!-- Section: Charge Extra Packing -->
                    <div v-if="charges.extra_packing" class="flex gap-4 my-4 justify-between md:justify-end px-3 md:px-6">
                        <div class="flex items-center gap-x-1 relative" xclass="data?.data?.has_extra_packing ? 'text-green-500' : ''">
                            <InformationIcon v-if="charges.extra_packing?.description" :information="charges.extra_packing.description ?? ''" />
                            {{ charges.extra_packing?.label ? ctrans(charges.extra_packing.label) : ctrans(charges.extra_packing?.name ?? '') }}
                            <span class="text-gray-400">({{ locale.currencyFormat(charges.extra_packing?.currency_code, charges.extra_packing?.amount) }})</span>
                        </div>
                        <div class="flex justify-end items-center relative" xstyle="width: 200px;">
                            <ToggleSwitch
                                :modelValue="order?.has_extra_packing"
                                @update:modelValue="(e) => (onChangeExtraPacking(e))"
                            
                                :dt="{ root: { width: '2rem', height: '1.125rem', checkedBackground: '#22c55e', checkedHoverBackground: '#16a34a' }, handle: { size: '0.75rem' } }"
                            >
                                <template #handle>
                                    <LoadingIcon v-if="isLoadingExtraPacking" class="text-[8px] text-gray-600" />
                                </template>
                            </ToggleSwitch>
                        </div>
                    </div>
                
                    <!-- Section: Charge Insurance -->
                    <div v-if="charges.insurance" class="flex gap-4 my-4 justify-between md:justify-end px-3 md:px-6">
                        <div class="flex items-center gap-x-1 relative">
                            <InformationIcon v-if="charges.insurance?.description" :information="charges.insurance.description ?? ''" />
                            {{ charges.insurance?.label ? ctrans(charges.insurance.label) : ctrans(charges.insurance?.name ?? '') }}
                            <span class="text-gray-400">({{ locale.currencyFormat(charges.insurance?.currency_code, charges.insurance?.amount) }})</span>
                        </div>
                        <div class="flex justify-end items-center relative" xstyle="width: 200px;">
                            <ToggleSwitch
                                :modelValue="order?.has_insurance"
                                @update:modelValue="(e) => (onChangeInsurance(e))"
                                xdisabled="isLoadingInsurance"
                            
                                :dt="{ root: { width: '2rem', height: '1.125rem', checkedBackground: '#22c55e', checkedHoverBackground: '#16a34a' }, handle: { size: '0.75rem' } }"
                            >
                                <template #handle>
                                    <LoadingIcon v-if="isLoadingInsurance" class="text-[8px] text-gray-600" />
                                </template>
                            </ToggleSwitch>
                        </div>
                    </div>

                    <!-- Section: Charge Gift Message -->
                    <div v-if="charges.gift_message" class="flex gap-4 my-4 justify-between md:justify-end px-3 md:px-6">
                        <div class="flex items-center gap-x-1 relative">
                            <InformationIcon v-if="charges.gift_message?.description" :information="charges.gift_message.description ?? ''" />
                            {{ charges.gift_message?.label ? ctrans(charges.gift_message.label) : ctrans(charges.gift_message?.name ?? '') }}
                            <span class="text-gray-400">({{ locale.currencyFormat(charges.gift_message?.currency_code, charges.gift_message?.amount) }})</span>
                        </div>
                        <div class="flex justify-end items-center relative" xstyle="width: 200px;">
                            <ToggleSwitch
                                :modelValue="order?.has_gift_message"
                                @update:modelValue="(e) => (onChangeGiftMessage(e))"
                                xdisabled="isLoadingGiftMessage"
                            
                                :dt="{ root: { width: '2rem', height: '1.125rem', checkedBackground: '#22c55e', checkedHoverBackground: '#16a34a' }, handle: { size: '0.75rem' } }"
                            >
                                <template #handle>
                                    <LoadingIcon v-if="isLoadingGiftMessage" class="text-[8px] text-gray-600" />
                                </template>
                            </ToggleSwitch>
                        </div>
                    </div>

                    <!-- Section: Gift Message panel -->
                    <div v-if="order?.has_gift_message" class="my-4 pr-2 md:pr-6">
                        <GiftMessagePanel
                            ref="giftMessagePanel"
                            :giftMessage="order?.gift_message"
                            :hasGiftMessagePdf="order?.has_gift_message_pdf"
                            :giftMessagePdfName="order?.gift_message_pdf_name"
                            :textRoute="{ name: 'retina.models.order.update', parameters: props.order.id }"
                            :pdfRoute="{ name: 'retina.models.order.update_gift_message_pdf', parameters: props.order.id }"
                            @uploaded="() => router.reload({ only: ['order'] })"
                        />
                    </div>
                </div>
            </div>

            <div v-if="stock_issues?.out_of_stock?.length || stock_issues?.low_stock?.length" class="px-4 md:px-8 pb-4 space-y-3">
                <BasketStockIssues :stock_issues />
            </div>

            <div v-if="pre_orders?.has_pre_orders" class="px-4 md:px-8 pb-4">
                <BasketPreOrders :pre_orders :orderId="order?.id" :currencyCode="order?.currency_code" />
            </div>

            <div class="border-t flex justify-end py-5 px-4 md:px-8">
                <!-- Section: button Place Order & button Checkout -->
                <div v-if="(!is_forbidden_delivery && !is_forbidden_billing) || order.is_collection" class="w-full md:w-72">
                    <!-- Place Order -->
                    <template v-if="Number(total_to_pay) === 0 && Number(balance) > 0">
                        <ButtonWithLink
                            iconRight="fas fa-arrow-right"
                            :label="ctrans('Place order')"
                            :routeTarget="routes?.pay_with_balance"
                            full
                            :size="screenType === 'mobile' ? 'xl' : undefined"
                            :key="screenType + 'pay_with_balance'"
                            :disabled="!!Object.values(listLoadingProducts || {}).filter(status => status === 'loading')?.length
                                || isGiftMessageMissing
                                || isPreOrderTermsPending"
                        >
                        </ButtonWithLink>
                        <div v-if="isPreOrderTermsPending" class="text-xs text-amber-700 mt-2 flex items-start gap-x-1">
                            <FontAwesomeIcon icon="fal fa-info-circle" class="mt-[4px]" fixed-width aria-hidden="true" />
                            <div class="leading-5">
                                {{ ctrans("Accept the pre-order terms above to place your order.") }}
                            </div>
                        </div>
                        <div class="text-xs text-gray-600 mt-2 italic flex items-start gap-x-1">
                            <FontAwesomeIcon icon="fal fa-info-circle" class="mt-[4px]" fixed-width aria-hidden="true" />
                            <div class="leading-5">
                                {{ ctrans("This is your final confirmation. You can pay totally with your current balance.") }}
                            </div>
                        </div>
                    </template>

                    <!-- Checkout -->
                    <ButtonWithLink
                        v-else
                        iconRight="fas fa-arrow-right"
                        :label="ctrans('Go to checkout')"
                        :routeTarget="{
                            name: 'retina.ecom.checkout.show',
                            parameters: {
                                order: props?.order?.slug
                            }
                        }"
                        full
                        :size="screenType === 'mobile' ? 'xl' : undefined"
                        :key="screenType + 'go_to_checkout'"
                        :disabled="!!Object.values(listLoadingProducts || {}).filter(status => status === 'loading')?.length
                            || isGiftMessageMissing"
                    />
                    <div v-if="isGiftMessageMissing" class="mt-2 flex items-start gap-x-1 text-xs text-amber-600">
                        {{ ctrans("Write a gift message or upload a PDF before checking out.") }}
                    </div>
                </div>
                <div v-else class="w-72 pt-5 text-sm">
                    <div v-if="is_forbidden_billing" class="text-red-500">*{{ ctrans("Your current billing address (:_country) is marked as forbidden, please update the address or contact support.", { _country: summary?.customer?.addresses?.billing?.country?.name }) }}</div>
                    <div v-else-if="is_forbidden_delivery" class="text-red-500">*{{ ctrans("We cannot deliver to :_country. Please update the address or contact support.", { _country: summary?.customer?.addresses?.delivery?.country?.name}) }}</div>
                </div>
            </div>
        </div>

        <WhatsAppNewsletterOptIn
            v-if="isWhatsAppOptInShown"
            :label="whatsapp_newsletter.label"
            :updateRoute="whatsapp_newsletter.update_route"
        />

        <WhatsAppNewsletterOptIn
            v-if="isWhatsAppNotificationsOptInShown && whatsapp_notifications"
            :label="whatsapp_notifications.label"
            :updateRoute="whatsapp_notifications.update_route"
            field="is_subscribed_to_whatsapp_notifications"
            :payload="{ whatsapp_notifications_subscribed_origin: 'checkout' }"
            inputId="opt_in_whatsapp_notifications_checkout"
            :subscribedText="ctrans('Done. We will send your order and membership updates to your WhatsApp.')"
        />
    </template>
    
    <div v-else class="text-center w-full">
        <EmptyState
            :data="{
                title: ctrans('Basket is empty')
            }"
        />
        <div class="mb-6 sm:hidden">
            <Button
                @click="() => isModalProductListOpen = true"
                :label="ctrans('Add products')"
                type="tertiary"
                icon="fas fa-plus"
            />
        </div>
    </div>

    <!-- Section: Recommendations -->
    <Teleport v-if="is_basket_created" xv-if="layout.app.environment !== 'production'" to="#retina-end-of-main" :disabled="!isTeleportReady" :key="teleportKey">
        <div class="w-full mt-2 pt-4 border-t border-gray-300 border-dashed"
            :class="layout.leftSidebar.show ? 'max-w-[calc(1280px-200px)]' : 'max-w-[calc(1280px-(56px-0.5rem))]'"
        >
            <BasketRecommendationsInternal
                @add-to-basket="(productId: string, productCode: string, product: {}) => onAddProductFromRecommender(productId, productCode, product)"
                :listLoadingProducts
            />
        </div>
    </Teleport>

    <!-- Modal: add products to Order -->
    <Modal :isOpen="isModalProductListOpen" @onClose="isModalProductListOpen = false" width="w-full max-w-6xl" key="">
        <ProductsSelectorAutoSelect
            :headLabel="ctrans('Add products to basket')"
            :routeFetch="props.routes.select_products"
            :isLoadingSubmit
            @submit="(products: {}) => onAddProducts(products)"
            :listLoadingProducts
            withQuantity
        >
        </ProductsSelectorAutoSelect>

        <div class="md:hidden">
            <Button
                @click="() => isModalProductListOpen = false"
                :label="ctrans('Done')"
                type="tertiary"
                full
            />
        </div>
    </Modal>

    <UploadExcel
        v-if="upload_spreadsheet"
        v-model="isModalUploadSpreadsheet"
        :title="upload_spreadsheet.title"
        :progressDescription="upload_spreadsheet.progressDescription"
        :preview_template="upload_spreadsheet.preview_template"
        :upload_spreadsheet="upload_spreadsheet.upload_spreadsheet"
        :propsRefreshAfterFinish="['transactions', 'summary', 'total_products', 'order']"
    />
</template>
