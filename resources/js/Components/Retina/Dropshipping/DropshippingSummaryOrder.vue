<script setup lang="ts">

import OrderSummary from "@/Components/Summary/OrderSummary.vue"
import IndicativeTotalNote from "@/Components/Retina/Dropshipping/IndicativeTotalNote.vue"
import { orderSummaryTotal } from "@/Composables/useDisplayCurrency"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { inject, onMounted, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import { AddressManagement } from "@/types/PureComponent/Address"
import Modal from "@/Components/Utils/Modal.vue"
import AddressEditModal from "@/Components/Utils/AddressEditModal.vue"
import Icon from "@/Components/Icon.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faIdCardAlt, faTruck, faWeight, faMapPin } from "@fal"
import { faStar, faFilePdf } from "@fas"
import { faCube, faFolder } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import { notify } from "@kyvg/vue3-notification"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { get } from "lodash-es"
import Toggle from "@/Components/Pure/Toggle.vue"
import Rating from "@/Components/Pure/Rating.vue"

library.add(faIdCardAlt, faWeight, faMapPin)

const props = defineProps<{
    summary: {
        net_amount: string
        gross_amount: string
        tax_amount: string
        goods_amount: string
        services_amount: string
        charges_amount: string
        order_properties: {
            weight: string
            shipments: {
                name: string
                tracking?: string
                label?: string
                label_type?: string
                combined_label_url?: string
            }[]
        }
        customer_channel: {
            status: boolean
            platform: {
                name: string
                image: string
            }
        }
        invoices: any
        delivery_notes: Array<any>
        customer?: {
            addresses?: {
                delivery?: {
                    formatted_address: string
                }
            }
        }
    }
    address_management: AddressManagement
    order: {}
    review_summary?: {
        family_review: number
        total_family_review: number
        product_review: number
        total_product_review: number
        overall_review: number
        average_review: number
    }
    is_forbidden_delivery?: boolean
    is_forbidden_billing?: boolean
}>()

const locale = inject('locale', {})
const layout = inject('layout', retinaLayoutStructure)
const isModalShippingAddress = ref(false)


const isLoadingPayWithBalance = ref(false)
const onPayWithBalance = () => {
    // Section: Submit
    router.post(
        route('retina.models.order.pay_with_balance_after_submitted', { order: props.order?.data.id }),
        {
            data: 'qqq'
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isLoadingPayWithBalance.value = true
            },
            onSuccess: () => {
            },
            onError: errors => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to pay order with customer balance"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingPayWithBalance.value = false
            },
        }
    )
}
</script>

<template>

    <div class="py-4 grid grid-cols-2 md:grid-cols-7 px-4 gap-x-4 divide-y divide-gray-200 md:divide-y-0 md:divide-x">
        <div class="col-span-4 grid grid-cols-2 gap-y-4">
            <div class="col-span-1 mb-4 md:mb-0 border-r pr-3">
            <!-- Field: Platform -->
            <div v-if="summary?.customer_channel?.status" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Platform')" class="flex-none">
                    <FontAwesomeIcon icon="fal fa-parachute-box" class="text-gray-400" fixed-width />
                </div>
                <div class="flex items-center gap-x-2">
                    <img v-tooltip="summary?.customer_channel?.platform?.name"
                        :src="summary?.customer_channel?.platform?.image" alt="" class="h-6">
                </div>
            </div>

            <!-- Field: Reference Number -->

            <Link v-if="summary?.customer_client?.ulid" as="a" v-tooltip="ctrans('Client')"
                :href="route('retina.dropshipping.customer_sales_channels.client.show', [summary.customer_channel?.slug, summary?.customer_client.ulid])"
                class="pl-1 flex items-center w-fit flex-none gap-x-2 cursor-pointer primaryLink">
            <div class="flex-none">
                <FontAwesomeIcon icon='fal fa-user' class='text-gray-400' fixed-width aria-hidden='true' />
            </div>
            <dd class="text-sm text-gray-500">
                #{{ summary?.customer_client.reference ?? summary?.customer_client?.name }}
            </dd>
            </Link>

            <!-- Field: Contact name -->
            <div v-if="summary?.customer_client?.contact_name" v-tooltip="ctrans('Contact name')"
                class="pl-1 flex items-center w-fit flex-none gap-x-2">
                <div class="flex-none">
                    <FontAwesomeIcon icon='fal fa-id-card-alt' class='text-gray-400' fixed-width aria-hidden='true' />
                </div>
                <dd class="text-sm text-gray-500">{{ summary?.customer_client.contact_name }}</dd>
            </div>

			<!-- Field: Recipient name -->
            <div v-if="summary?.customer_channel?.platform?.name === 'Woo Commerce'" v-tooltip="ctrans('Recipient name')"
                class="pl-1 flex items-center w-fit flex-none gap-x-2">
                <div class="flex-none">
                    <FontAwesomeIcon icon='fal fa-truck' class='text-gray-400' fixed-width aria-hidden='true' />
                </div>
                <dd class="text-sm text-gray-500">{{ summary?.customer_client?.recipient_name }}</dd>
            </div>

            <!-- Field: Company name -->
            <div v-if="summary?.customer_client?.company_name" v-tooltip="ctrans('Company name')"
                class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div class="flex-none">
                    <FontAwesomeIcon icon='fal fa-building' class='text-gray-400' fixed-width aria-hidden='true' />
                </div>
                <dd class="text-sm text-gray-500">{{ summary?.customer_client.company_name }}</dd>
            </div>

            <!-- Field: Email -->
            <div v-if="summary?.customer_client?.email" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Email')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-envelope' class='text-gray-400' fixed-width aria-hidden='true' />
                </div>
                <a :href="`mailto:${summary?.customer_client.email}`" v-tooltip="ctrans('Click to send email')"
                    class="text-sm text-gray-500 hover:text-gray-700 truncate">{{ summary?.customer_client.email }}</a>
            </div>

            <!-- Field: Phone -->
            <div v-if="summary?.customer_client?.phone" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Phone')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-phone' class='text-gray-400' fixed-width aria-hidden='true' />
                </div>
                <a :href="`tel:${summary?.customer_client.phone}`" v-tooltip="ctrans('Click to make a phone call')"
                    class="text-sm text-gray-500 hover:text-gray-700">{{ summary?.customer_client.phone }}</a>
            </div>
        </div>

        <div class="col-span-1 mb-2 md:mb-0 pl-1.5 md:pl-3 ">

            <!-- Field: Weight -->
            <dl class="mt-1 flex items-center w-full flex-none gap-x-1.5">
                <dt v-tooltip="ctrans('Weight')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-weight' fixed-width aria-hidden='true' class="text-gray-400" />
                </dt>

                <dd class="xtext-gray-500" v-tooltip="ctrans('Estimated weight of all products')">
                    {{ summary.order_properties?.weight ?? '-' }}
                </dd>
            </dl>

            <!-- Field: Collection Toggle -->
            <div v-if="get(props.order.data, ['is_collection'], false)" class="bg-gray-50 w-full text-center px-2 py-1 border border-gray-300 rounded text-sm mt-2">
                <FontAwesomeIcon :icon="faMapPin" class="text-gray-500" fixed-width aria-hidden="true"/>
                {{ ctrans("This order is for collection only") }}.
            </div>

            <!-- Collection Options -->
            <div v-else class="mt-2 pl-1 flex items w-full flex-none gap-x-2">
                <div class="w-full text-xs text-gray-500">
                    <dd
                        class="w-full text-gray-500 text-xs relative px-2.5 py-2 ring-1 ring-gray-300 rounded bg-gray-50">
                        <div v-html="summary?.customer?.addresses?.delivery?.formatted_address"></div>
                    </dd>
                </div>
            </div>

            <!-- Section: pay with balance (if order Submit without paid) -->
            <div v-if="
                summary.products.payment.pay_amount > 0
                && summary.products.payment.pay_amount <= summary?.customer?.balance
                && (props.order?.data?.state === 'submitted' || props.order?.data?.state === 'handling')
                && (!props.is_forbidden_billing && !props.is_forbidden_delivery)
            " class="mt-1 text-xs py-2 border border-yellow-500 bg-yellow-200 rounded px-2">
                <div class="text-yellow-700">
                    <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="" fixed-width aria-hidden="true" />
                    {{ ctrans("Order :xorder is not paid yet", { xorder: order?.data?.reference }) }}
                </div>
                <div class="mt-2 whitespace-nowrap text-xs xtext-center">{{ ctrans("Your balance") }}: <span translate="no" class="font-bold text-xs">{{ locale.currencyFormat(layout.iris?.currency?.code, Number(summary?.customer?.balance)) }}</span></div>
                <div class="mt-1">
                    <Button @click="() => onPayWithBalance()" :label="ctrans('Pay :xbalance with balance', { xbalance: locale.currencyFormat(layout.iris?.currency?.code, Number(summary.products.payment.pay_amount)) })" size="xs" type="primary" :loading="isLoadingPayWithBalance" />
                </div>

                <div v-if="isLoadingPayWithBalance" class="z-10 absolute inset-0 bg-black/50 flex items-center justify-center text-white text-3xl rounded">
                    <LoadingIcon />
                </div>
            </div>

            <div v-if="props.is_forbidden_billing || props.is_forbidden_delivery" class="w-72 pt-5 text-sm">
                <div v-if="is_forbidden_billing" class="text-red-500">*{{ ctrans("Your current billing address (:_country) is marked as forbidden, please update the address or contact support.", { _country: summary?.customer?.addresses?.billing?.country?.name }) }}</div>
                <div v-else-if="is_forbidden_delivery" class="text-red-500">*{{ ctrans("We cannot deliver to :_country. Please update the address or contact support.", { _country: summary?.customer?.addresses?.delivery?.country?.name}) }}</div>
            </div>


            <div v-if="summary?.delivery_notes?.length" class="mt-4 border rounded-lg p-4 pt-3 bg-white shadow-sm">
                <!-- Section Title -->
                <div class="flex items-center gap-2 border-b border-gray-200 pb-2 mb-3">
                    <FontAwesomeIcon :icon="faTruck" class="text-blue-500" fixed-width />
                    <div class="text-sm font-semibold text-gray-800">
                        {{ ctrans('Delivery Notes') }}
                    </div>
                </div>

                <!-- Delivery Note Items -->
                <div v-for="(note, index) in summary.delivery_notes" :key="index"
                    class="mb-3 pb-3 border-b border-dashed last:border-0 last:mb-0 last:pb-0">

                    <div class="flex items-center gap-2 text-sm text-gray-700 mb-1">
                        <span>{{ note?.reference }}</span>
                        <a :href="route(note?.routes?.download?.name, note?.routes?.download.parameters)"
                            target="_blank"
                            class="text-sm p-0.5 bg-red-100 text-red-600 rounded cursor-pointer"
                            v-tooltip="ctrans('Download Picking List')">
                            <FontAwesomeIcon :icon="faFilePdf" fixed-width aria-hidden="true" />
                        </a>
                        <span class="ml-auto text-xs px-2 py-0.5 bg-gray-100 text-gray-600 rounded">
                            <Icon :data="note?.state" />
                        </span>
                    </div>

                    <!-- Shipments -->
                    <div v-if="note?.shipments?.length > 0" class="mt-1 text-xs text-gray-600">
                        <p class="text-gray-700 font-medium mb-1">{{ ctrans('Shipments') }}:</p>
                        <ul class="pl-4 space-y-1">
                            <li v-for="(shipment, i) in note.shipments" :key="i">
                                <template v-if="shipment?.formatted_tracking_urls?.length">
                                    <div v-for="trackingData in shipment.formatted_tracking_urls">

                                        {{ shipment.name }}
                                        <a :href="trackingData.url" target="_blank" rel="noopener noreferrer"
                                            class="secondaryLink" v-tooltip="ctrans('Click to track shipment')">
                                            {{ trackingData.tracking }}
                                        </a>
                                    </div>
                                </template>
                                <template v-else>
                                    <div class="text-gray-400 ">
                                        {{ shipment.name == 'GSL' ? 'GLS' : shipment.name  }}: {{ shipment.tracking }}
                                    </div>
                                    <a class="secondaryLink" target="_parent" v-if="shipment.shipper_url"
                                        :href="shipment.shipper_url">{{ ctrans('Tracking url') }} </a>

                                </template>
                                <div v-if="shipment.delivered_at" class="text-green-600">
                                    {{ ctrans('Delivered :date', { date: useFormatTime(shipment.delivered_at, { formatTime: 'short-datetime' }) }) }}
                                </div>
                            </li>

                        </ul>
                    </div>

                    <div v-else class="mt-1 text-xs italic text-gray-400">
                        {{ ctrans('No shipments') }}
                    </div>
                </div>
            </div>

            <div v-if="summary?.invoices?.length > 0" class="mt-4 border rounded-lg p-4 pt-3 bg-white shadow-sm">
                <!-- Section Title -->
                <div class="flex items-center gap-2 border-b border-gray-200 pb-2 mb-3">
                    <FontAwesomeIcon :icon="faFilePdf" class="text-red-500" fixed-width aria-hidden="true" />
                    <div class="text-sm font-semibold text-gray-800">
                        {{ ctrans('Invoices') }}
                    </div>
                </div>

                <!-- Delivery Note Items -->
                <div v-for="(invoice, index) in summary.invoices" :key="index"
                    class="mb-3 pb-3 border-b border-dashed last:border-0 last:mb-0 last:pb-0">

                    <div class="flex items-center gap-2 text-sm text-gray-700 mb-1">
                        <Link :href="route(invoice?.routes?.show?.name, invoice?.routes?.show.parameters)"
                            class="flex items-center gap-3 gap-x-1.5 primaryLink cursor-pointer">
                        <div class="text-gray-500 " v-tooltip="ctrans('Invoice')">
                            {{ invoice?.reference }}
                        </div>
                        </Link>
                        <a :href="route(invoice?.routes?.download?.name, invoice?.routes?.download?.parameters)"
                            target="_blank" class="ml-auto text-sm p-1 bg-red-100 text-red-600 rounded cursor-pointer"
                            v-tooltip="ctrans('Download invoice')">
                            <FontAwesomeIcon :icon="faFilePdf" fixed-width aria-hidden="true" />
                        </a>
                    </div>
                </div>
            </div>
        </div>

        
            <div  v-if="review_summary" class="col-span-2 relative overflow-hidden rounded-xl border border-amber-100 bg-gradient-to-r from-amber-50 via-white to-sky-50 p-3 shadow-sm">
                <div class="absolute -right-10 -top-10 h-24 w-24 rounded-full bg-amber-200/20 blur-2xl"></div>

                <div class="relative flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">
                            {{ ctrans("Review Summary") }}
                        </h2>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <div
                                class="flex items-center gap-1 rounded-md border border-amber-200 bg-white/70 px-2 py-1 text-[11px] font-medium text-amber-700"
                                v-tooltip="ctrans('overall review')">
                                <FontAwesomeIcon :icon="faStar" class="text-[10px]" fixed-width />
                                <span>{{ review_summary?.overall_review }}/1</span>
                            </div>

                            <div
                                class="flex items-center gap-1 rounded-md border border-blue-200 bg-white/70 px-2 py-1 text-[11px] font-medium text-blue-700"
                                v-tooltip="ctrans('family review')">
                                <FontAwesomeIcon :icon="faFolder" class="text-[10px]" fixed-width />
                                <span>
                                    {{ review_summary?.family_review }}/{{
                                        review_summary?.total_family_review
                                    }}
                                </span>
                            </div>

                            <div
                                class="flex items-center gap-1 rounded-md border border-emerald-200 bg-white/70 px-2 py-1 text-[11px] font-medium text-emerald-700"
                                v-tooltip="ctrans('product review')">
                                <FontAwesomeIcon :icon="faCube" class="text-[10px]" fixed-width />
                                <span>
                                    {{ review_summary?.product_review }}/{{
                                        review_summary?.total_product_review
                                    }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 rounded-lg border border-white/60 bg-white/80 px-3 py-2 shadow-sm backdrop-blur">
                        <div class="text-center">
                            <div class="bg-gradient-to-r from-amber-500 to-orange-500 bg-clip-text text-xl font-bold leading-none text-transparent">
                                {{ review_summary?.average_review?.toFixed(1) ?? "0.0" }}
                            </div>

                            <div class="mt-0.5 text-[10px] text-gray-500">
                                {{ ctrans("Avg Rating") }}
                            </div>
                        </div>

                        <Rating
                            :modelValue="review_summary?.average_review ?? 0"
                            :readonly="true"
                            :disabled="true"
                            class="scale-75 origin-right rating" />
                    </div>
                </div>
            </div>
        </div>

        <div class="col-span-2 md:col-span-3 pt-3 md:pt-0 md:pl-3">
            <div class="p-2 rounded">
                <OrderSummary :order_summary="summary.order_summary"
                    :currency_code="summary.order_summary?.currency?.data?.code" />
                <IndicativeTotalNote v-if="props.order?.data?.state !== 'cancelled'" placed :currency="summary.order_summary?.currency?.data?.code"
                    :total="orderSummaryTotal(summary.order_summary)" />
            </div>
        </div>


        <!-- Section: Delivery address -->
        <Modal v-if="address_management" :isOpen="isModalShippingAddress"
            @onClose="() => (isModalShippingAddress = false)" width="w-full max-w-lg" closeButton>
            <AddressEditModal :addresses="address_management.addresses"
                :address="summary?.customer?.addresses?.delivery" :updateRoute="address_management.address_update_route"
                @submitted="() => (isModalShippingAddress = false)" />
        </Modal>
    </div>
</template>
