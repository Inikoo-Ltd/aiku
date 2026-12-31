<!--
    -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
    -  Created on: 26-08-2024, Bali, Indonesia
    -  Github: https://github.com/aqordeon
    -  Copyright: 2024
-->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import RetinaPreOrderPanel, { PreOrderShowcase } from "@/Components/Retina/PreOrder/RetinaPreOrderPanel.vue"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { capitalize } from "@/Composables/capitalize"
import Tabs from "@/Components/Navigation/Tabs.vue"
import { computed, inject, ref } from "vue"
import type { Component } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import "@vuepic/vue-datepicker/dist/main.css"
import "@/Composables/Icon/PalletDeliveryStateEnum"
import EcomTableOrderTransactions from "@/Components/Retina/Ecom/EcomTableOrderTransactions.vue"
import { AddressManagement } from "@/types/PureComponent/Address"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faExclamationTriangle as fadExclamationTriangle } from "@fad"
import { faExclamationTriangle, faExclamation, faBoxHeart, faShieldAlt } from "@fas"
import { faDollarSign, faIdCardAlt, faShippingFast,   faIdCard, faEnvelope, faPhone, faWeight, faStickyNote, faTruck, faFilePdf, faPaperclip, faTimes, faInfoCircle, faStar, faStars } from "@fal"
import { Currency } from "@/types/LayoutRules"
import { faSpinnerThird } from "@far"
import Timeline from "@/Components/Utils/Timeline.vue"
import Message from "@/Components/Pure/Message.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { debounce } from "lodash-es"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import EcomCheckoutSummary from "@/Components/Retina/Ecom/EcomCheckoutSummary.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { notify } from "@kyvg/vue3-notification"
import axios from "axios"
import ListReviews from "@/Components/ListReviews.vue"
import ReportOrderProblem from "@/Components/Retina/ReportOrderProblem.vue"
import ReturnOrder from "@/Components/Retina/ReturnOrder.vue"


library.add(faStars, fadExclamationTriangle, faExclamationTriangle, faDollarSign, faIdCardAlt, faShippingFast, faIdCard, faEnvelope, faPhone, faWeight, faStickyNote, faExclamation, faTruck, faFilePdf, faPaperclip, faTimes, faInfoCircle, faSpinnerThird)


const props = defineProps<{
    claim?: { order_id: number, open: boolean } | null
    customer_return?: InstanceType<typeof ReturnOrder>["$props"]["customerReturn"] | null
    pre_order?: PreOrderShowcase | null
    split_pre_order?: { reference: string, slug: string } | null
    title: string
    tabs: TSTabs
    pageHead: PageHeadingTypes
    reviews? : any
    routes: {
        update_route: routeType
        submit_route: routeType
        route_to_pay_unpaid: routeType
        updateOrderRoute: routeType
    }
    timelines: {}
    is_notes_editable: boolean
    summary: {
        order_summary: {
            net_amount: string
            gross_amount: string
            tax_amount: string
            goods_amount: string
            services_amount: string
            charges_amount: string
        }
        order_properties: {
            weight: number
            customer_order_number: number
            customer_order_ordinal: string
            customer_order_ordinal_tooltip: string
        }
        delivery_notes: { slug: string, reference: string, has_packing_list: boolean }[]
    }
    balance: string
    address_management: AddressManagement
    currency: Currency
    review_settings : any
    data?: {
        data: {
            slug: string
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
    transactions?: {} // TransactionsResource
    invoices?: {}
    delivery_notes: {
        data: Array<any>
    }
    attachments?: {}

}>()

const isModalUploadOpen = ref(false)

const currentTab = ref(props.tabs?.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const component = computed(() => {
    const components: Component = {
        transactions: EcomTableOrderTransactions,
        reviews : ListReviews
    }

    return components[currentTab.value]
})

const locale = inject("locale", aikuLocaleStructure)


const noteToSubmit = ref(props?.data?.data?.customer_notes || "")
const deliveryInstructions = ref(props?.data?.data?.shipping_notes || "")
const recentlySuccessNote = ref<string[]>([])
const recentlyErrorNote = ref(false)
const isLoadingNote = ref<string[]>([])
const onSubmitNote = async (key_in_db: string, value: string) => {
    try {
        isLoadingNote.value.push(key_in_db)
        await axios.patch(route(props.routes.update_route.name, props.routes.update_route.parameters), {
            [key_in_db ?? "customer_notes"]: value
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
            type: "error"
        })
    }
}
const debounceSubmitNote = debounce(() => onSubmitNote("customer_notes", noteToSubmit.value), 800)
const debounceDeliveryInstructions = debounce(() => onSubmitNote("shipping_notes", deliveryInstructions.value), 800)

</script>

<template>
    <Head :title="capitalize(title)" />

    <PageHeading :data="pageHead">
        <template #other>
            <ReportOrderProblem v-if="claim" :claim="claim" />
            <ReturnOrder v-if="customer_return" :customer-return="customer_return" />
            <a v-if="['submitted', 'in_warehouse', 'handling', 'handling_blocked', 'picked', 'packing', 'packed'].includes(props.data?.data?.state || 'vcxzvcx')"
               :href="route('retina.ecom.orders.proforma_invoice.download', {
                    order: props.data?.data?.slug
                })"
               target="_blank"
               rel="noopener noreferrer"
               class="inline-block"
            >
                <Button

                    type="tertiary"
                    :label="ctrans('Proforma Invoice')"
                    icon="fal fa-file-pdf"
                />
            </a>
            <template v-for="deliveryNote in props.summary?.delivery_notes" :key="deliveryNote.slug">
                <a v-if="deliveryNote.has_packing_list"
                   :href="route('retina.ecom.packing_lists.pdf', { deliveryNote: deliveryNote.slug })"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-block"
                >
                    <Button
                        type="tertiary"
                        :label="props.summary.delivery_notes.length > 1 ? ctrans('Packing list :reference', { reference: deliveryNote.reference }) : ctrans('Packing list')"
                        icon="fal fa-file-pdf"
                    />
                </a>
            </template>
        </template>
    </PageHeading>

    <div v-if="data?.data?.has_insurance || data?.data?.is_premium_dispatch || data?.data?.has_extra_packing" class="absolute top-0 left-1/2 -translate-x-1/2 bg-yellow-500 rounded-b px-4 py-0.5 text-sm space-x-1">
        <FontAwesomeIcon v-if="data?.data?.is_premium_dispatch" v-tooltip="ctrans('Premium dispatch')" :icon="faStar" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="data?.data?.has_extra_packing" v-tooltip="ctrans('Extra packing')" :icon="faBoxHeart" class="text-white animate-pulse" fixed-width aria-hidden="true" />
        <FontAwesomeIcon v-if="data?.data?.has_insurance" v-tooltip="ctrans('Insurance')" :icon="faShieldAlt" class="text-white animate-pulse" fixed-width aria-hidden="true" />
    </div>

    <!-- Section: Timelines -->
    <div v-if="timelines" class="mt-4 py-3 sm:mt-0 border-b border-gray-200 w-full">
        <div class="max-w-5xl mx-auto">
            <Timeline :options="timelines" :state="props.data?.data?.state" :slidesPerView="6" />
        </div>
    </div>

    <!-- Section: Alert if unpaid -->
    <Message v-if="false" severity="error" class="mx-4 mt-4 ">
        <template #icon>
            <FontAwesomeIcon :icon="fadExclamationTriangle" class="text-xl" fixed-width aria-hidden="true" />
        </template>

        <div class="ml-2 font-normal flex justify-between w-full">
            <div class="flex items-center gap-x-2">
                {{ ctrans("You have unpaid amount of the order") }}: <span class="font-bold">{{ locale.currencyFormat(locale.currencyInertia?.code, data?.data.unpaid_amount) }}</span>
            </div>
            <ButtonWithLink
                :routeTarget="routes.route_to_pay_unpaid"
                :label="ctrans('Click to pay')"
                type="positive"
                class="bg-green-100"
            />
        </div>
    </Message>

    <div v-if="pre_order" class="mx-4 mt-4">
        <RetinaPreOrderPanel :pre_order :orderId="data?.data?.id" :orderSlug="data?.data?.slug" showPayButton />
    </div>

    <div v-if="split_pre_order" class="mx-4 mt-4 rounded border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        {{ ctrans("The pre-order items of this order are in order :reference, sent when they arrive.", { reference: split_pre_order.reference }) }}
        <Link :href="route('retina.ecom.orders.show', { order: split_pre_order.slug })" class="underline">{{ ctrans("View") }}</Link>
    </div>

    <EcomCheckoutSummary
        :summary
        :balance
        :address_management
        :order="data?.data"
    />

    <Tabs v-if="currentTab != 'products'" :current="currentTab" :navigation="tabs?.navigation"
          @update:tab="handleTabUpdate" />

        <component :is="component" :data="props[currentTab as keyof typeof props]" :tab="currentTab"
                   :updateRoute="routes?.updateOrderRoute" :state="data?.data?.state" :modalOpen="isModalUploadOpen"
                   @update:tab="handleTabUpdate" :review_settings />


    <div class="flex justify-end px-4 sm:px-6 gap-x-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-x-4 gap-y-4 w-full ">
            <!-- Input text: notes from staff -->
            <div class="">
                <div class="mb-2 text-sm text-gray-500">
                    <FontAwesomeIcon style="color: #AAAAAA" icon="fal fa-sticky-note" class="xopacity-70" fixed-width aria-hidden="true" />
                    {{ ctrans("Notes from Staff") }}
                    :
                </div>
                <PureTextarea
                    :modelValue="props.data?.data?.public_notes || ''"
                    @update:modelValue="() => debounceDeliveryInstructions()"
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
