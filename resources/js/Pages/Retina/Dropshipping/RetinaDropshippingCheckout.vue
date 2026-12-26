<script setup lang="ts">
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import BasketStockIssues, { StockIssues } from "@/Components/Retina/Basket/BasketStockIssues.vue"
import BasketPreOrders, { BasketPreOrders as BasketPreOrdersData } from "@/Components/Retina/Basket/BasketPreOrders.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { computed, inject, onMounted, onUnmounted, ref } from "vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import type { Component } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core";
import { ctrans } from "@/Composables/useTrans"
import CheckoutPaymentBankTransfer from "@/Components/Retina/Ecom/CheckoutPaymentBankTransfer.vue"
import CheckoutPaymentCard from "@/Components/Retina/Ecom/CheckoutPaymentCard.vue"
import { isCardPaymentInFlight } from "@/Composables/useCheckoutComFlow"
import { faArrowLeft, faCreditCardFront, faUniversity, faInfoCircle } from "@fal"
import { faExclamationTriangle } from "@fas"
import { Head } from "@inertiajs/vue3"
import { routeType } from "@/types/route"
import DropshippingSummaryCheckout from "@/Components/Retina/Dropshipping/DropshippingSummaryCheckout.vue"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import EmptyState from "@/Components/Utils/EmptyState.vue"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faCreditCardFront, faUniversity, faInfoCircle, faExclamationTriangle)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    order: {},
    stock_issues?: StockIssues
    pre_orders?: BasketPreOrdersData
    paymentMethods: []
    box_stats: {
        net_amount: string
        gross_amount: string
        tax_amount: string
        goods_amount: string
        services_amount: string
        charges_amount: string
        customer_channel: {
            status: boolean
            platform: {
                name: string
                image: string
            }
        }
    }
    balance: string
    total_amount: string
    routes: {
        pay_with_balance: routeType
        back_to_basket: routeType
    }
    to_pay_data: {
        by_balance: number
        by_other: number
        total: number
    }
    currency_code: string
}>()


const currentTab = ref({
    index: 0,
    key: props.paymentMethods?.[0]?.key
})

const locale = inject('locale', {})

const layout = inject("layout", retinaLayoutStructure)

onMounted(() => {
    if (window.Echo && layout.user?.customer_id && (props.order as any)?.id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`)
            .listen(".order-submitted", (eventData: { order_id: number }) => {
                if (eventData.order_id == (props.order as any)?.id) {
                    window.location.href = route("retina.dropshipping.customer_sales_channels.orders.show", {
                        customerSalesChannel: props.routes.back_to_basket?.parameters?.customerSalesChannel,
                        order: (props.order as any)?.slug
                    })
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
    if (window.Echo && layout.user?.customer_id) {
        window.Echo.private(`retina.${layout.user.customer_id}.customer`).stopListening(".order-submitted").stopListening(".basket-changed")
    }
})


const component = computed(() => {
    const components: Component = {
        bank_transfer: CheckoutPaymentBankTransfer,
        credit_card: CheckoutPaymentCard,

    };

    return components[currentTab.value.key];
})


</script>

<template>
    <Head :title />

    <PageHeading :data="pageHead"> </PageHeading>
    
    <div class="qwezxc hidden">
        <pre>{{ paymentMethods }}</pre>
    </div>

    <div class="xflex xjustify-end gap-x-4 mt-4 px-4">
        <ButtonWithLink
            :icon="faArrowLeft"
            type="tertiary"
            :label="ctrans('Back to basket')"
            :routeTarget="routes.back_to_basket"
        />
    </div>

    <div v-if="!box_stats" class="text-center text-gray-500 text-2xl pt-6">
        {{ ctrans("Your basket is empty") }}
    </div>

    <div v-else class="w-full px-4 mt-8">
        <div v-if="stock_issues?.out_of_stock?.length || stock_issues?.low_stock?.length" class="px-4 mb-4 space-y-3">
            <BasketStockIssues :stock_issues />
        </div>
        <div class="px-4 text-xl">
            <span class="text-gray-500">{{ ctrans("Order number") }}</span> <span class="font-bold">#{{ order.reference }}</span>
        </div>
        
        <DropshippingSummaryCheckout
            :summary="box_stats"
            :balance
            :order="order"
        />

        <div v-if="pre_orders?.has_pre_orders" class="mt-6 md:mx-10">
            <BasketPreOrders :pre_orders :orderId="order.id" :currencyCode="currency_code" isInCheckout />
        </div>

        <div v-if="pre_orders?.has_pre_orders && !pre_orders.is_accepted" />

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
                    <span class="font-bold bg-yellow-300 px-1 py-0.5">{{ locale.currencyFormat(currency_code, to_pay_data.by_balance) }} of {{ locale.currencyFormat(currency_code, to_pay_data.total) }}</span>
                    will paid with balance
                </div>
                
                <div class="text-gray-500 text-sm mt-1">
                    {{ ctrans("Please paid the rest with your preferred method below:") }}
                </div>
            </div>

            <div class="mt-5 border border-gray-300">
                <div v-if="props.paymentMethods?.length > 1" class="max-w-lg">
                    <div class="grid grid-cols-1 sm:hidden">
                        <!-- Use an "onChange" listener to redirect the user to the selected tab URL. -->
                        <select :aria-label="ctrans('Select a tab')" class="col-start-1 row-start-1 w-full appearance-none rounded-md bg-white py-2 pl-3 pr-8 text-base  outline outline-1 -outline-offset-1 outline-gray-300 focus:outline focus:outline-2 focus:-outline-offset-2 focus:outline-indigo-600">
                            <option v-for="(tab, tabIdx) in paymentMethods" :key="tabIdx" :selected="currentTab === tabIdx">
                                <FontAwesomeIcon :icon="tab.icon" class="" fixed-width aria-hidden="true" />
                                {{ tab.label }}
                            </option>
                        </select>
                    </div>
            
                    <div class="hidden sm:block">
                        <nav class="isolate flex divide-x divide-gray-200 rounded-lg shadow" :aria-label="ctrans('Tabs')">
                            <div
                                v-for="(tab, tabIdx) in props.paymentMethods"
                                @click="currentTab.index = tabIdx, currentTab.key = tab.key"
                                :key="tabIdx"
                                :class="[currentTab.index === tabIdx ? '' : 'text-gray-500 hover:text-gray-700', tabIdx === 0 ? 'rounded-l-lg' : '', tabIdx === props.paymentMethods?.length - 1 ? 'rounded-r-lg' : '']"
                                class="cursor-pointer group relative min-w-0 flex-1 overflow-hidden bg-white px-4 py-4 text-center text-sm font-medium hover:bg-gray-100 focus:z-10"
                            >
                                <FontAwesomeIcon v-if="tab.icon" :icon="tab.icon" class="mr-1" fixed-width aria-hidden="true" />
                                <span>{{ tab.label }}</span>
                                <span aria-hidden="true" :class="[currentTab.index === tabIdx ? 'bg-indigo-500' : 'bg-transparent', 'absolute inset-x-0 bottom-0 h-0.5']" />
                            </div>
                        </nav>
                    </div>
                </div>

                <KeepAlive>
                    <component
                        :is="component"
                        :data="paymentMethods[currentTab.index]"
                        :needToPay="to_pay_data.by_other"
                        :currency_code
                        :order="order"
                    />
                </KeepAlive>
            </div>
        </div>

        <!-- If balance can cover totally -->
        <div v-else-if="(to_pay_data.by_balance > 0) && (to_pay_data.by_balance >= to_pay_data.total)" class="ml-10 mr-4 py-5 flex items-center flex-col gap-y-2 border border-gray-300 rounded">
            <div class="w-64">
                <ButtonWithLink
                    iconRight="fas fa-arrow-right"
                    :label="ctrans('Place order')"
                    :routeTarget="routes?.pay_with_balance"
                    full
                >
                </ButtonWithLink>
            </div>

            <div class="text-xs text-gray-500 xmt-2 italic text-center gap-x-1 w-80 justify-center">
                <FontAwesomeIcon icon="fal fa-info-circle" xclass="mt-[4px]" fixed-width aria-hidden="true" />
                <div class="leading-5 text-center inline">
                    {{ ctrans("This is your final confirmation. You can pay totally with your current balance.") }}
                </div>
            </div>
        </div>


        <div class="xflex xjustify-end gap-x-4 mt-4 md:px-10">
            <ButtonWithLink
                :icon="faArrowLeft"
                type="tertiary"
                :label="ctrans('Back to basket')"
                :routeTarget="routes.back_to_basket"
            />
        </div>


    </div>
</template>