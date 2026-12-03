<script setup lang="ts">
import EcomCheckoutSummary from "@/Components/Retina/Ecom/EcomCheckoutSummary.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import BasketStockIssues, { StockIssues } from "@/Components/Retina/Basket/BasketStockIssues.vue"
import BasketPreOrders, { BasketPreOrders as BasketPreOrdersData } from "@/Components/Retina/Basket/BasketPreOrders.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { computed, inject, onMounted, onUnmounted, ref } from "vue"
import type { Component } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ctrans } from "@/Composables/useTrans"
import CheckoutPaymentBankTransfer from "@/Components/Retina/Ecom/CheckoutPaymentBankTransfer.vue"
import CheckoutPaymentCard from "@/Components/Retina/Ecom/CheckoutPaymentCard.vue"
import { isCardPaymentInFlight } from "@/Composables/useCheckoutComFlow"
import { faArrowLeft, faCreditCardFront, faUniversity } from "@fal"
import { faExclamationTriangle, faStar, faBoxHeart, faShieldAlt } from "@fas"
import { Head } from "@inertiajs/vue3"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import EmptyState from "@/Components/Utils/EmptyState.vue"
import CheckoutPaymentCashOnDelivery from "@/Components/Retina/Ecom/CheckoutPaymentCashOnDelivery.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { Select } from "primevue"
import CheckoutPaymentPastpay from "@/Components/Retina/Ecom/CheckoutPaymentPastpay.vue"

library.add(faCreditCardFront, faUniversity, faExclamationTriangle)

const props = defineProps<{
    pageHead: PageHeadingTypes
    order: {},
    paymentMethods: []
    summary: {
        net_amount: string
        gross_amount: string
        tax_amount: string
        goods_amount: string
        services_amount: string
        charges_amount: string
    }
    balance: string
    on_account?: { available_credit: number } | null
    total_amount: string
    routes: {
        back_to_basket: routeType
    }
    to_pay_data: {
        by_balance: number
        by_other: number
        total: number
    },
    currency_code: string
    stock_issues?: StockIssues
    pre_orders?: BasketPreOrdersData
    is_gift_message_missing?: boolean
    earlier_delivery_address?: { previous_address: string, previous_address_line: string, previous_order_reference: string, current_address_line: string, confirmed: boolean, actions: { confirm_route: routeType, use_previous_route: routeType } | null } | null
}>()

const currentTab = ref({
    index: 0,
    key: props.paymentMethods?.[0]?.key
})

const layout = inject("layout", retinaLayoutStructure)

const component = computed(() => {
    const components: Component = {
        credit_card: CheckoutPaymentCard,
        bank_transfer: CheckoutPaymentBankTransfer,
        cash_on_delivery: CheckoutPaymentCashOnDelivery,
        pastpay: CheckoutPaymentPastpay

    }

    return components[currentTab.value.key]
})


onMounted(() => {
    layout.root_active = "retina.ecom.basket."
    window.scrollTo(0, 0)

    if (window.Echo && layout.user?.customer_id && (props.order as any)?.id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`)
            .listen(".order-submitted", (eventData: { order_id: number }) => {
                if (eventData.order_id == (props.order as any)?.id) {
                    window.location.href = route("retina.ecom.orders.show", { order: (props.order as any)?.slug })
                }
            })
            .listen(".basket-changed", (eventData: { order_id: number }) => {
                if (eventData.order_id == (props.order as any)?.id && !isCardPaymentInFlight.value) {
                    window.location.reload()
                }
            })
    }
})
onUnmounted(() => {
    layout.root_active = ""
    if (window.Echo && layout.user?.customer_id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`).stopListening(".order-submitted").stopListening(".basket-changed")
    }
})

const locale = inject("locale", aikuLocaleStructure)

</script>

<template>

    <Head title="Checkout" />
    <PageHeading
        :data="pageHead"
    />

    <div v-if="order?.has_insurance || order?.is_premium_dispatch || order?.has_extra_packing" class="absolute top-0 left-1/2 -translate-x-1/2 bg-yellow-500 rounded-b px-4 py-0.5 text-sm space-x-1">
        <FontAwesomeIcon v-if="order?.is_premium_dispatch" v-tooltip="ctrans('Premium dispatch')" :icon="faStar" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.has_extra_packing" v-tooltip="ctrans('Extra packing')" :icon="faBoxHeart" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.has_insurance" v-tooltip="ctrans('Insurance')" :icon="faShieldAlt" class="text-white animate-pulse" fixed-width aria-hidden="true" />
    </div>

    <div v-if="!summary" class="text-center text-gray-500 text-2xl pt-6">
        {{ ctrans("Your basket is empty") }}
    </div>

    <div v-else class="w-full px-4 xmt-8">

        <div v-if="stock_issues?.out_of_stock?.length" class="md:px-4 mb-4 space-y-3">
            <BasketStockIssues :stock_issues="{ ...stock_issues, low_stock: [] }" />
        </div>

        <div v-if="pre_orders?.has_pre_orders && pre_orders.is_accepted" class="md:px-4 mb-4 mt-4">
            <BasketPreOrders :pre_orders :orderId="(order as any)?.id" :currencyCode="currency_code" isInCheckout />
        </div>

        <EcomCheckoutSummary
            :summary
            :balance
            :order="order"
            :earlier_delivery_address="earlier_delivery_address"
            :changeAddressRoute="routes?.back_to_basket"
            xisInBasket
            isInCheckout
            class="md:px-4 !px-0"
        />

        <div v-if="is_gift_message_missing" class="mt-10 md:mx-10 flex flex-col items-center gap-y-3 border border-amber-300 bg-amber-50 text-amber-700 rounded px-4 py-5 text-center">
            <div class="flex items-start gap-x-2">
                <FontAwesomeIcon :icon="faExclamationTriangle" class="mt-1" fixed-width aria-hidden="true" />
                <span>{{ ctrans("Write a gift message or upload a PDF before placing the order.") }}</span>
            </div>
            <ButtonWithLink
                :icon="faArrowLeft"
                :label="ctrans('Back to basket')"
                :routeTarget="routes.back_to_basket"
            />
        </div>

        <div v-else-if="pre_orders?.has_pre_orders && !pre_orders.is_accepted" class="mt-10 md:mx-10">
            <BasketPreOrders :pre_orders :orderId="(order as any)?.id" :currencyCode="currency_code" isInCheckout />
        </div>

        <div v-else-if="to_pay_data.total <= 0 && Number(total_amount) > 0" class="ml-10 mr-4 py-5 flex items-center flex-col gap-y-2 border border-gray-300 rounded">
            <div class="w-64">
                <ButtonWithLink
                    iconRight="fas fa-arrow-right"
                    :label="ctrans('Place order')"
                    :routeTarget="routes?.pay_with_balance"
                    full
                />
            </div>
            <div class="text-xs text-gray-500 italic text-center w-80">
                {{ ctrans("This order is already paid. This is your final confirmation.") }}
            </div>
        </div>

        <!-- If 'Total' is 0 or less -->
        <div v-else-if="to_pay_data.total <= 0">
            <EmptyState
                :data="{
                    title: ctrans('No item to checkout')
                }"
            />
        </div>

        <!-- If balance can't cover -->
        <div v-else-if="to_pay_data.by_other > 0" class="mt-10 md:mx-10 ">
            <div v-if="to_pay_data.by_balance > 0" class="mx-auto text-center text-lg border border-gray-300 py-4 rounded">

                <div>
                    <span class="font-bold bg-yellow-300 px-1 py-0.5">{{ locale?.currencyFormat(currency_code, to_pay_data.by_balance) }}  {{ ctrans("of") }} {{ locale?.currencyFormat(currency_code, to_pay_data.total) }}</span>
                    {{ ctrans("will be paid with balance") }}
                </div>

                <div class="text-gray-500 text-sm mt-1">
                    {{ ctrans("Please paid the rest with your preferred method below:") }}
                </div>
            </div>

            <div class="mt-5 sm:border border-gray-300">
                <div v-if="props.paymentMethods?.length > 1" class="xmax-w-lg w-fit">
                    <div class="grid grid-cols-1 sm:hidden">
                        <Select
                            v-model="currentTab.key"
                            @update:modelValue="(val) => {
                                const idx = paymentMethods.findIndex(pm => pm.key === val)
                                if (idx !== -1) currentTab.index = idx
                            }"
                            :options="paymentMethods"
                            optionLabel="label"
                            optionValue="key"
                            placeholder="Select a City"
                            class="w-full"
                        />
                    </div>

                    <div class="hidden sm:block">
                        <nav class="isolate flex divide-x divide-gray-200 rounded-b-lg shadow" aria-label="Tabs">
                            <div
                                v-for="(tab, tabIdx) in props.paymentMethods"
                                @click="currentTab.index = tabIdx, currentTab.key = tab.key"
                                :key="tabIdx"
                                :class="[currentTab.index === tabIdx ? '' : 'text-gray-500 hover:text-gray-700', tabIdx === 0 ? 'rounded-bl-lg' : '', tabIdx === props.paymentMethods?.length - 1 ? 'rounded-br-lg' : '']"
                                class="whitespace-nowrap cursor-pointer group relative min-w-0 flex items-center overflow-hidden bg-white px-8 py-4 text-center text-sm font-medium hover:bg-gray-100 focus:z-10"
                            >
                                <FontAwesomeIcon v-if="tab.icon" :icon="tab.icon" class="mr-1" fixed-width aria-hidden="true" />
                                <span>{{ tab.label }}</span>
                                <span aria-hidden="true" :class="[currentTab.index === tabIdx ? 'bg-[--app-accent]' : 'bg-transparent', 'absolute inset-x-0 bottom-0 h-0.5']" />
                            </div>
                        </nav>
                    </div>
                </div>

                <!-- <KeepAlive> -->
                    <component
                        :is="component"
                        :data="paymentMethods[currentTab.index]"
                        :needToPay="to_pay_data.by_other"
                        :currency_code
                        :order="order"
                    />
                <!-- </KeepAlive> -->
            </div>
        </div>

        <!-- If balance can cover totally -->
        <div v-else-if="(to_pay_data.by_balance > 0) && (to_pay_data.by_balance >= to_pay_data.total)" class="ml-10 mr-4 py-5 flex items-center flex-col gap-y-2 border border-gray-300 rounded">
            <div class="w-64">
                <ButtonWithLink
                    iconRight="fas fa-arrow-right"
                    :label="on_account ? ctrans('Place order on account') : ctrans('Place order')"
                    :routeTarget="routes?.pay_with_balance"
                    full
                >
                </ButtonWithLink>
            </div>

            <div class="text-xs text-gray-500 xmt-2 italic text-center gap-x-1 w-80 justify-center">
                <FontAwesomeIcon icon="fal fa-info-circle" xclass="mt-[4px]" fixed-width aria-hidden="true" />
                <div class="leading-5 text-center inline">
                    <template v-if="on_account">
                        {{ ctrans("This is your final confirmation. The order will be charged to your account, available credit :amount.", { amount: locale?.currencyFormat(currency_code, on_account.available_credit) }) }}
                    </template>
                    <template v-else>
                        {{ ctrans("This is your final confirmation. You can pay totally with your current balance.") }}
                    </template>
                </div>
            </div>
        </div>


        <div class="gap-x-4 mt-4 md:px-10">
            <ButtonWithLink
                :icon="faArrowLeft"
                type="tertiary"
                :label="ctrans('Back to basket')"
                :routeTarget="routes.back_to_basket"
            />
        </div>


    </div>
</template>