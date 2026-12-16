<!--
    -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
    -  Created on: 26-08-2024, Bali, Indonesia
    -  Github: https://github.com/aqordeon
    -  Copyright: 2024
-->

<script setup lang="ts">
import RetinaPreOrderPanel, { PreOrderShowcase } from "@/Components/Retina/PreOrder/RetinaPreOrderPanel.vue"
import {Head, router} from '@inertiajs/vue3'
import PageHeading from '@/Components/Headings/PageHeadingPublic.vue'
import {capitalize} from "@/Composables/capitalize"
import Tabs from "@/Components/Navigation/Tabs.vue"
import {computed, inject, ref} from 'vue'
import type {Component} from 'vue'
import {useTabChange} from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import {routeType} from '@/types/route'
import {PageHeadingTypes} from '@/types/PageHeading'
import {Tabs as TSTabs} from '@/types/Tabs'
import '@vuepic/vue-datepicker/dist/main.css'
import '@/Composables/Icon/PalletDeliveryStateEnum'
import TableDeliveryNotes from "@/Components/Tables/Grp/Org/Dispatching/TableDeliveryNotes.vue"
import DropshippingTableOrderTransactions from '@/Components/Retina/Dropshipping/DropshippingTableOrderTransactions.vue'
import {Address, AddressManagement} from "@/types/PureComponent/Address"
import {library} from "@fortawesome/fontawesome-svg-core"
import TableAttachments from "@/Components/Tables/Grp/Helpers/TableAttachments.vue"
import {faExclamationTriangle as fadExclamationTriangle} from '@fad'
import {faExclamationTriangle, faExclamation, faShieldAlt, faStar, faBoxHeart } from '@fas'
import {
    faDollarSign,
    faIdCardAlt,
    faShippingFast,
    faIdCard,
    faEnvelope,
    faPhone,
    faWeight,
    faStickyNote,
    faTruck,
    faFilePdf,
    faPaperclip,
    faTimes,
    faInfoCircle,
    faSync,
    faStars
} from '@fal'
import {Currency} from '@/types/LayoutRules'
import TableInvoices from '@/Components/Tables/Grp/Org/Accounting/TableInvoices.vue'
import TableProductList from '@/Components/Tables/Grp/Helpers/TableProductList.vue'
import {faSpinnerThird} from '@far'
import DropshippingSummaryOrder from '@/Components/Retina/Dropshipping/DropshippingSummaryOrder.vue'
import Timeline from '@/Components/Utils/Timeline.vue'
import {Message} from 'primevue'
import {FontAwesomeIcon} from '@fortawesome/vue-fontawesome'
import {aikuLocaleStructure} from '@/Composables/useLocaleStructure'
import {debounce} from 'lodash-es'
import PureTextarea from '@/Components/Pure/PureTextarea.vue'
import { notify } from '@kyvg/vue3-notification'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import ListReviews from '@/Components/ListReviews.vue'
import ReportOrderProblem from '@/Components/Retina/ReportOrderProblem.vue'
import ReturnOrder from "@/Components/Retina/ReturnOrder.vue"

library.add(fadExclamationTriangle,faStars, faExclamationTriangle, faDollarSign, faIdCardAlt, faShippingFast, faIdCard, faEnvelope, faPhone, faWeight, faStickyNote, faExclamation, faTruck, faFilePdf, faPaperclip, faTimes, faInfoCircle, faShieldAlt, faSpinnerThird)


const props = defineProps<{
    claim?: { order_id: number, open: boolean } | null
    customer_return?: InstanceType<typeof ReturnOrder>["$props"]["customerReturn"] | null
    pre_order?: PreOrderShowcase | null
    title: string
    tabs: TSTabs
    pageHead: PageHeadingTypes
    order: {
        data: {
            is_fully_paid: boolean
            unpaid_amount: number
            has_insurance: boolean
            is_premium_dispatch: boolean
            has_extra_packing: boolean
            route_to_pay_unpaid?: routeType
            state: string
            state_label: string
            state_icon: string
            public_notes?: string
            customer_notes?: string
            shipping_notes?: string
        }
    }


    routes: {
        update_route: routeType
        submit_route: routeType
        route_to_pay_unpaid: routeType
        updateOrderRoute: routeType
    }
    timelines: {}
    is_notes_editable: boolean

    box_stats: {
        customer: {
            reference: string
            contact_name: string
            company_name: string
            email: string
            phone: string
            addresses: {
                delivery: Address
                billing: Address
            }
        }
        customer_channel: {
            status: boolean
            platform: {
                name: string
                image: string
            }
        }
        products: {
            payment: {
                routes?: {
                    fetch_payment_accounts: routeType
                    submit_payment: routeType
                }
                total_amount: number
                paid_amount: number
                pay_amount: number
            }
            estimated_weight: number
        }
        order_summary: {}
    }
    currency: Currency
    data?: {
        data: {
            is_fully_paid: boolean
            unpaid_amount: number
            route_to_pay_unpaid?: routeType
            state: string
            state_label: string
            state_icon: string
            public_notes?: string
            customer_notes?: string
            shipping_notes?: string
        }
    }

    address_management: AddressManagement

    transactions?: {}
    invoices?: {}
    delivery_notes?: {
        data: Array<any>
    }
    reviews? : any
    attachments?: {}
    review_settings : any

    is_forbidden_delivery?: boolean
    is_forbidden_billing?: boolean

}>()


const isModalUploadOpen = ref(false)

const currentTab = ref(props.tabs?.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const component = computed(() => {
    const components: Component = {
        transactions: DropshippingTableOrderTransactions,
        delivery_notes: TableDeliveryNotes,
        attachments: TableAttachments,
        invoices: TableInvoices,
        products: TableProductList,
        reviews : ListReviews
    }

    return components[currentTab.value]
})

const locale = inject('locale', aikuLocaleStructure)


const noteToSubmit = ref(props?.order?.data?.customer_notes || '')
const deliveryInstructions = ref(props?.order?.data?.shipping_notes || '')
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
    } catch {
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
const hasModified = props.transactions?.data.some(item => 
  item.quantity_ordered !== item.quantity_dispatched
);

const isLoadingSyncStatus = ref(false)
const syncOutcome = ref<{ type: 'success' | 'error', text: string } | null>(null)
const syncOrderCancellationShopify = async (order) => {
    router.patch(
        route('retina.dropshipping.platform.shopify_user.order.sync-cancellation', { order: order.data.id}), {},
        {
            preserveScroll: true,
            onStart: () => {
                isLoadingSyncStatus.value = true
                syncOutcome.value = null
            },
            onSuccess: () => {
                syncOutcome.value = {
                    type: 'success',
                    text: ctrans("Shopify knows we will not send this order. To refund your customer, open the order in Shopify and choose More actions → Cancel order."),
                }
            },
            onError: (errors) => {
                syncOutcome.value = {
                    type: 'error',
                    text: errors.messages ?? Object.values(errors)[0],
                }
            },
            onFinish: () => { 
                isLoadingSyncStatus.value = false 
            },
        }
    )
}

</script>

<template>

    <Head :title="capitalize(title)"/>

    <PageHeading :data="pageHead">
        <template v-if="['unpaid', 'paid'].includes(box_stats.products.payment.pay_status) && !(order.data.state === 'cancelled' || order.data.state === 'creating')" #afterTitle2>
            <div v-if="box_stats.products.payment.pay_status === 'paid'" class="border border-green-400 bg-green-200/70 px-1.5 py-0.5 font-normal text-sm text-green-700 rounded-sm">
                {{ ctrans("Paid") }}
            </div>
            <div v-else class="border border-red-400 bg-red-200/70 px-1.5 py-0.5 font-normal text-sm text-red-600 rounded-sm">
                {{ ctrans("Unpaid") }}
            </div>
        </template>
        <template #other>
            <ReportOrderProblem v-if="claim" :claim="claim" />
            <ReturnOrder v-if="customer_return" :customer-return="customer_return" />
            <span 
                v-if="order?.data.state == 'cancelled' && box_stats.customer_channel.platform.name == 'Shopify'" 
                v-tooltip="ctrans('Sync order state')"
                @click="syncOrderCancellationShopify(order)"
                class="py-2 px-3 border border-solid border-gray-500 rounded-md cursor-pointer font-medium" 
            >
                <LoadingIcon v-if="isLoadingSyncStatus" />
                <FontAwesomeIcon v-else :icon="faSync" fixed-width />
            </span>
            <span v-if="syncOutcome" class="text-xs max-w-xs" :class="syncOutcome.type == 'error' ? 'text-red-600' : 'text-gray-600'">
                {{ syncOutcome.text }}
            </span>
            <span v-if="order?.data.state == 'cancelled'" :class="order?.data.state_icon.class" class="py-2 px-3 border border-solid border-red-500 rounded-md cursor-default font-medium" v-tooltip="ctrans('Order is cancelled')">
                <FontAwesomeIcon :icon="order?.data.state_icon.icon" fixed-width/>
                {{ order?.data.state_label }}
            </span>
            <!-- To display if order have missing items / items that are not picked -->
            <span v-if="order?.data.state == 'dispatched' && hasModified" class="py-2 px-3 border border-solid text-purple-500 border-purple-500 rounded-md cursor-default font-medium" v-tooltip="ctrans('Some items are not being sent. Excessed payments have been refunded automatically')">
                <FontAwesomeIcon :icon="order?.data.state_icon.icon" fixed-width/>
                {{ order?.data.state_label }} | Modified
            </span>
        </template>
    </PageHeading>

    <div v-if="order?.data?.has_insurance || order?.data?.is_premium_dispatch || order?.data?.has_extra_packing" class="absolute top-0 left-1/2 -translate-x-1/2 bg-yellow-500 rounded-b px-4 py-0.5 text-sm space-x-1">
        <FontAwesomeIcon v-if="order?.data?.is_premium_dispatch" v-tooltip="ctrans('Premium dispatch')" :icon="faStar" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.data?.has_extra_packing" v-tooltip="ctrans('Extra packing')" :icon="faBoxHeart" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="order?.data?.has_insurance" v-tooltip="ctrans('Insurance')" :icon="faShieldAlt" class="text-white animate-pulse" fixed-width aria-hidden="true" />
    </div>

    <div class="mt-4 sm:mt-0 border-b border-gray-200 pb-2 max-w-5xl">
        <Timeline v-if="timelines" :options="timelines" :state="props.order?.data?.state" :slidesPerView="6"/>
    </div>
    
    <!-- Section: Alert why the order was cancelled -->
    <Message v-if="order?.data?.state === 'cancelled' && (order?.data?.cancellation?.label || order?.data?.cancellation?.notes)" severity="error" class="mx-4 mt-4">
        <template #icon>
            <FontAwesomeIcon :icon="fadExclamationTriangle" class="text-xl" fixed-width aria-hidden="true"/>
        </template>

        <div class="ml-2 font-normal text-sm">
            <span class="font-bold">{{ ctrans("Order cancelled") }}:</span>
            <span v-if="order?.data?.cancellation?.label">{{ order.data.cancellation.label }}</span>
            <span v-if="order?.data?.cancellation?.notes" class="italic">{{ order.data.cancellation.notes }}</span>
        </div>
    </Message>

    <!-- Section: Alert if unpaid -->
    <Message v-if="box_stats.products.payment.pay_status === 'unpaid' && !(order.data.state === 'cancelled' || order.data.state === 'creating') && (!is_forbidden_delivery && !is_forbidden_billing)" severity="warn" class="mx-4 mt-4 ">
        <template #icon>
            <FontAwesomeIcon :icon="fadExclamationTriangle" class="text-xl" fixed-width aria-hidden="true"/>
        </template>

        <div class="ml-2 font-normal flex justify-between w-full">
            <div class="flex items-center gap-x-2 text-sm">
                <!-- {{ ctrans("You have unpaid amount of the order") }}: <span class="font-bold">{{
                    locale.currencyFormat(locale.currencyInertia?.code, order?.data.unpaid_amount)
                }}</span> -->
                {{ ctrans("If your order is marked as unpaid, please add the required funds to your account balance. Once done, return back to orders and click to complete the payment by balance. Your order will then be automatically sent to the warehouse for fulfilment") }}.
            </div>
            <!-- <ButtonWithLink
                :routeTarget="routes.route_to_pay_unpaid"
                :label="ctrans('Click to pay')"
                type="positive"
                class="bg-green-100"
            /> -->
        </div>
    </Message>

    <div v-if="pre_order" class="mx-4 mt-4">
        <RetinaPreOrderPanel :pre_order :orderId="order?.data?.id" :orderSlug="order?.data?.slug" />
    </div>

    <DropshippingSummaryOrder
        :address_management
        :summary="box_stats"
        :order
        :is_forbidden_delivery 
        :is_forbidden_billing
    />

    <Tabs v-if="currentTab != 'products'" :current="currentTab" :navigation="tabs?.navigation"
          @update:tab="handleTabUpdate"/>

    <div class="mb-12 mx-4 mt-4 rounded-md border border-gray-200 overflow-x-auto">
        <component :is="component" :data="props[currentTab as keyof typeof props]" :tab="currentTab"
                   :updateRoute="routes?.updateOrderRoute" :state="order?.data?.state" :modalOpen="isModalUploadOpen"
                   @update:tab="handleTabUpdate" :review_settings/>
    </div>

    <div class="flex justify-end px-6 gap-x-4">
        <div class="grid grid-cols-3 gap-x-4 w-full">
            <!-- Input text: notes from staff -->
            <div class="">
                <div class="mb-2 text-sm text-gray-500">
                    <FontAwesomeIcon style="color: #AAAAAA" icon="fal fa-sticky-note" class="xopacity-70"
                                     fixed-width aria-hidden="true"/>
                    {{ ctrans("Notes from Staff") }}
                    :
                </div>
                <PureTextarea
                    :modelValue="props.order?.data?.public_notes || ''"
                    :placeholder="ctrans('No notes from staff')"
                    rows="4"
                    disabled
                    xloading="isLoadingNote.includes('shipping_notes')"
                    xisSuccess="recentlySuccessNote.includes('shipping_notes')"
                    xisError="recentlyErrorNote"
                />
            </div>

            <!-- Input text: Delivery instructions -->
            <div class="">
                <div class="mb-2 text-sm text-gray-500">
                    <FontAwesomeIcon style="color: #93C5FD" icon="fal fa-truck" fixed-width aria-hidden="true"/>
                    {{ ctrans("Delivery Instructions") }}
                    :
                </div>
                <PureTextarea
                    v-model="deliveryInstructions"
                    @update:modelValue="() => debounceDeliveryInstructions()"
                    :placeholder="(is_notes_editable ? ctrans('Add if needed') : '-') + ' (' + ctrans('This message will be printed in shipping label') + ')'"
                    rows="4"
                    :disabled="!is_notes_editable"
                    :loading="isLoadingNote.includes('shipping_notes')"
                    :isSuccess="recentlySuccessNote.includes('shipping_notes')"
                    :isError="recentlyErrorNote"
                />
            </div>

            <!-- Input text: Other instructions -->
            <div class="">
                <div class="mb-2 text-sm text-gray-500">
                    <FontAwesomeIcon style="color: #599FF0" icon="fal fa-sticky-note" fixed-width aria-hidden="true"/>
                    {{ ctrans("Other Instructions") }}:
                </div>
                <PureTextarea
                    v-model="noteToSubmit"
                    @update:modelValue="() => debounceSubmitNote()"
                    :placeholder="is_notes_editable ? ctrans('Add if needed') : ctrans('-')"
                    rows="4"
                    :disabled="!is_notes_editable"
                    :loading="isLoadingNote.includes('customer_notes')"
                    :isSuccess="recentlySuccessNote.includes('customer_notes')"
                    :isError="recentlyErrorNote"
                />
            </div>
        </div>
    </div>

</template>
