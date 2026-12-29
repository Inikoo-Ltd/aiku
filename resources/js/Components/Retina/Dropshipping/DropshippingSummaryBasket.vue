<script setup lang="ts">

import OrderSummary from "@/Components/Summary/OrderSummary.vue"
import IndicativeTotalNote from "@/Components/Retina/Dropshipping/IndicativeTotalNote.vue"
import { ctrans } from "@/Composables/useTrans"
import { inject, onMounted, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import { AddressManagement } from "@/types/PureComponent/Address"
import Modal from "@/Components/Utils/Modal.vue"
import AddressEditModal from "@/Components/Utils/AddressEditModal.vue"
import Icon from "@/Components/Icon.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faIdCardAlt, faTruck, faWeight, faMapPin, faReceipt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import ToggleSwitch from 'primevue/toggleswitch';
import { notify } from "@kyvg/vue3-notification"
import { routeType } from "@/types/route"
import { faCheckCircle, faExclamationCircle, faFilePdf } from "@fas"
import axios from "axios"
import LoadingOverlay from "@/Components/Utils/LoadingOverlay.vue"
import InformationIcon from "@/Components/Utils/InformationIcon.vue"
import { get, set } from "lodash-es"
import Toggle from "@/Components/Pure/Toggle.vue"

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
    balance?: string
    address_management: AddressManagement
    dataPalletReturn?: {
        is_collection: boolean
    }
    boxStats?: {
        fulfilment_customer?: {
            address?: {
                value?: {
                    formatted_address: string
                }
            }
        }
    }
    listError?: {
        box_stats_delivery_address?: boolean
    }
    updateOrderRoute: routeType
    isCollection?: boolean
    is_forbidden_delivery?: boolean
    is_forbidden_billing?: boolean
    order: {

    }
}>()

const locale = inject('locale', {})

const isModalShippingAddress = ref(false)

// Collection feature reactive variables
const isCollection = ref(false)

const isLoading = ref(false);

// Collection feature methods
const isLoadingCollection = ref(false)
const updateCollection = async (value: boolean) => {
    const payload = {
        collection_address_id: value ? props.address_management?.addresses?.current_selected_address_id : null
    }
    router.patch(route(props.updateOrderRoute?.name, props.updateOrderRoute.parameters), {
        ...payload
    }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            isLoadingCollection.value = true
        },
        onFinish: () => {
            isLoadingCollection.value = false
        },
        onError: (error) => {
            console.error(error)
            notify({
                title: ctrans("Something went wrong."),
                text: ctrans("Failed to update to collection"),
                type: "error",
            })
        },
    })
}

const validateTaxNum = async () => {
    // Todo add loading indicator on page
    isLoading.value = true;
    await axios.patch(route("retina.dropshipping.customer_sales_channels.basket.vatCheck", route().params))
        .then((orderSummary: any) => {
            // Todo finish loading indicator on page
            isLoading.value = false;
            router.visit(route(route().current(), route().params))
            let text;
            if(orderSummary.data.data.customer.tax_number.valid) {
                text = ctrans('Your tax number is valid. Order Tax Category has been updated');
            }else{
                text = ctrans('Failed to validate your tax number (Please make sure to use your correct tax number)');
            }
            notify({
                text: text,
                type: orderSummary.data.data.customer.tax_number.valid ? "success" : "error",
            })
        })
}


onMounted(() => {
    isCollection.value = props.isCollection
});

</script>

<template>
    <LoadingOverlay :is-loading="isLoading"/>
    <div class="py-4 grid grid-cols-2 md:grid-cols-7 px-4 gap-x-4 divide-y divide-gray-200 md:divide-y-0 md:divide-x">
        <div class="col-span-2 mb-4 md:mb-0">
            <!-- Field: Platform -->
            <div v-if="summary?.customer_channel?.status" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Platform')" class="flex-none">
                    <FontAwesomeIcon icon="fal fa-parachute-box" class="text-gray-400" fixed-width/>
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
                    <FontAwesomeIcon icon='fal fa-user' class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <dd class="text-sm text-gray-500">
                    #{{ summary?.customer_client.reference ?? summary?.customer_client?.name }}
                </dd>
            </Link>

            <!-- Field: Contact name -->
            <div v-if="summary?.customer_client?.contact_name" v-tooltip="ctrans('Contact name')"
                 class="pl-1 flex items-center w-fit flex-none gap-x-2">
                <div class="flex-none">
                    <FontAwesomeIcon icon='fal fa-id-card-alt' class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <dd class="text-sm text-gray-500">{{ summary?.customer_client.contact_name }}</dd>
            </div>

            <!-- Field: Company name -->
            <div v-if="summary?.customer_client?.company_name" v-tooltip="ctrans('Company name')"
                 class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div class="flex-none">
                    <FontAwesomeIcon icon='fal fa-building' class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <dd class="text-sm text-gray-500">{{ summary?.customer_client.company_name }}</dd>
            </div>

            <!-- Field: Email -->
            <div v-if="summary?.customer_client?.email" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Email')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-envelope' class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <a :href="`mailto:${summary?.customer_client.email}`" v-tooltip="ctrans('Click to send email')"
                    class="text-sm text-gray-500 hover:text-gray-700 truncate">{{ summary?.customer_client.email }}</a>
            </div>

            <!-- Field: Phone -->
            <div v-if="summary?.customer_client?.phone" class="pl-1 flex items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Phone')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-phone' class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <a :href="`tel:${summary?.customer_client.phone}`" v-tooltip="ctrans('Click to make a phone call')"
                    class="text-sm text-gray-500 hover:text-gray-700">{{ summary?.customer_client.phone }}</a>
            </div>

            <div v-if="summary?.customer.tax_number.number" class="pl-1 flex flex-wrap items-center w-full flex-none gap-x-2">
                <div v-tooltip="ctrans('Tax Number')" class="flex-none mb-auto mt-0">
                    <FontAwesomeIcon :icon="faReceipt" class='text-gray-400' fixed-width aria-hidden='true'/>
                </div>
                <div class="grow text-sm text-gray-500">    
                    <div class="flex align-center items-center min-h-6">    
                        {{summary?.customer.tax_number.number }} 
                        <FontAwesomeIcon v-if="summary?.customer.tax_number.valid" :icon="faCheckCircle" v-tooltip="ctrans('Tax number is valid')"  class='text-green-400 ms-1' fixed-width aria-hidden='true'/>
                        <FontAwesomeIcon v-else :icon="faExclamationCircle" v-tooltip="ctrans('Tax number is invalid')" class='text-red-400 ms-1' fixed-width aria-hidden='true'/>
                    </div>
                    <div v-if="!summary?.customer.tax_number.valid" class="w-full text-xs text-gray-500 hover:text-gray-700 hover:cursor-pointer">
                        <span v-tooltip="ctrans('Click here to revalidate your tax number.')" v-on:click="validateTaxNum">
                            ({{ ctrans('Click to revalidate') }})
                        </span>
                    </div>
                </div>
            </div>

            <div v-if="is_forbidden_billing" class="text-red-500 mt-3 text-xs">
                <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="mr-1" fixed-width aria-hidden="true" />{{ ctrans("Your current billing address (:_country) is marked as forbidden, please update the address or contact support.", { _country: summary?.customer?.addresses?.billing?.country?.name }) }}
            </div>
        </div>

        <div class="col-span-2 mb-2 md:mb-0 pl-1.5 md:pl-3">
            <!-- Field: Weight -->
            <dl class="mt-1 flex items-center w-full flex-none gap-x-1.5">
                <dt v-tooltip="ctrans('Weight')" class="flex-none">
                    <FontAwesomeIcon icon='fal fa-weight' fixed-width aria-hidden='true' class="text-gray-400"/>
                </dt>

                <dd class="xtext-gray-500" v-tooltip="ctrans('Estimated weight of all products')">
                    {{ summary.order_properties?.weight ?? '-' }}
                </dd>
            </dl>

            
            <!-- Collection Toggle -->
            <div class="mt-2 flex items-center w-full flex-none gap-x-2">
                <FontAwesomeIcon icon='fal fa-map-pin' class='text-gray-400' fixed-width aria-hidden='true'/>
                <Toggle
                    :modelValue="get(props.order, ['new_is_collection'], get(props.order, ['is_collection'], false))"
                    @update:model-value="(e) => (set(props.order, ['new_is_collection'], e), updateCollection(e))"
                    :loading="isLoadingCollection"
                    :disabled="props.order?.state !== 'creating'"
                />
                <span class="text-sm text-gray-500">
                    {{ ctrans("For collection") }}
                    <InformationIcon :information="ctrans('Select this option if you would like to collect the order yourself or arrange your courier company to collect from our premises')" class="align-middle" />
                </span>
            </div>

            <!-- Collection Options -->
            <div v-if="!get(props.order, ['is_collection'], false)" class="mt-2 pl-1 flex items w-full flex-none gap-x-2">
                <div class="w-full text-xs text-gray-500"
                    :class="listError?.box_stats_delivery_address ? 'errorShake' : ''">
                    <dd
                        class="w-full text-gray-500 text-xs relative px-2.5 py-2 ring-1 ring-gray-300 rounded bg-gray-50">
                        <div v-html="summary?.customer?.addresses?.delivery?.formatted_address"></div>
                        <div v-if="address_management?.address_update_route" @click="isModalShippingAddress = true"
                            class="underline cursor-pointer hover:text-gray-700">
                            {{ ctrans("Edit") }}
                            <FontAwesomeIcon icon="fal fa-pencil" class="" fixed-width aria-hidden="true"/>
                        </div>
                    </dd>
                    <div v-if="is_forbidden_delivery" class="text-red-500 mt-2 text-xs">
                        <FontAwesomeIcon icon="fas fa-exclamation-triangle" class="mr-1" fixed-width aria-hidden="true" />{{ ctrans("We cannot deliver to :_country, please update the address or contact support.", { _country: summary?.customer?.addresses?.delivery?.country?.name }) }}
                    </div>
                </div>
            </div>

            <div v-if="summary?.delivery_notes?.length" class="mt-4 border rounded-lg p-4 pt-3 bg-white shadow-sm">
                <!-- Section Title -->
                <div class="flex items-center gap-2 border-b border-gray-200 pb-2 mb-3">
                    <FontAwesomeIcon :icon="faTruck" class="text-blue-500" fixed-width/>
                    <div class="text-sm font-semibold text-gray-800">
                        {{ ctrans('Delivery Notes') }}
                    </div>
                </div>

                <!-- Delivery Note Items -->
                <div v-for="(note, index) in summary.delivery_notes" :key="index"
                     class="mb-3 pb-3 border-b border-dashed last:border-0 last:mb-0 last:pb-0">

                    <div class="flex items-center gap-2 text-sm text-gray-700 mb-1">
                        <span>{{ note?.reference }}</span>
                        <span class="ml-auto text-xs px-2 py-0.5 bg-gray-100 text-gray-600 rounded">
                            <Icon :data="note?.state"/>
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
                                        {{ shipment.name }}: {{ shipment.tracking }}
                                    </div>
                                    <a class="secondaryLink" target="_parent" v-if="shipment.shipper_url"
                                       :href="shipment.shipper_url">{{ ctrans('Tracking url') }} </a>

                                </template>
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
                    <FontAwesomeIcon :icon="faFilePdf" class="text-red-500" fixed-width aria-hidden="true"/>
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
                            <FontAwesomeIcon :icon="faFilePdf" fixed-width aria-hidden="true"/>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Section: Shipment -->
            <!--  <div v-if="summary.order_properties?.shipments?.length" class="flex itemcen gap-x-1 py-0.5">
                <FontAwesomeIcon v-tooltip="ctrans('Shipments')" icon='fal fa-shipping-fast' class='text-gray-400 mt-1'
                    fixed-width aria-hidden='true' />
                <div class="group w-full overflow-x-auto border border-gray-200 rounded">

                    <table class="min-w-full divide-y divide-gray-200 ">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col"
                                    class="px-2.5 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    {{ ctrans("Shipper") }}
                                </th>
                                <th scope="col"
                                    class="px-2.5 py-1.5 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    {{ ctrans("Tracking Number") }}
                                </th>
                            </tr>
                        </thead>

                        <tbody class="bg-white divide-y divide-gray-200">
                            <tr v-for="(shipment, shipmentIdx) in summary.order_properties?.shipments"
                                :key="shipmentIdx">
                                <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500">
                                    {{ shipment.name }}
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500">
                                    <div v-if="shipment.tracking_urls && shipment.tracking_urls.length > 0">
                                        <div v-for="(trackingItem, trackingIdx) in shipment.tracking_urls"
                                            :key="trackingIdx" class="mb-1 last:mb-0">
                                            <a :href="trackingItem.url" target="_blank"
                                                class="cursor-pointer text-blue-600 hover:text-blue-800 hover:underline"
                                                v-tooltip="ctrans('Click to track shipment')">
                                                {{ trackingItem.tracking }}
                                            </a>
                                        </div>
                                    </div>
                                    <div v-else-if="shipment.tracking">
                                        {{ shipment.tracking }}
                                    </div>
                                    <div v-else>
                                        {{ ctrans("No tracking information") }}
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
 -->
        </div>

        <div class="col-span-2 md:col-span-3 pt-3 md:pt-0 md:pl-3">
            <div v-if="balance"
                 class="border-b border-gray-200 pb-0.5 flex justify-between pl-1.5 pr-4 mb-1.5 xtext-amber-600">
                <div class="">{{ ctrans("Current balance") }}:</div>
                <div class="">
                    {{ locale.currencyFormat(summary.order_summary?.currency?.data?.code, balance ?? 0) }}
                </div>
            </div>

            <div class="border border-gray-200 p-2 rounded">
                <OrderSummary indicative :order_summary="summary.order_summary"
                              :currency_code="summary.order_summary?.currency?.data?.code"/>
                <IndicativeTotalNote :currency="summary.order_summary?.currency?.data?.code"
                                     :total="Object.values(summary.order_summary ?? {}).filter(Array.isArray).at(-1)?.[0]?.price_total"/>
            </div>
        </div>


        <!-- Section: Delivery address -->
        <Modal v-if="address_management" :isOpen="isModalShippingAddress"
            @onClose="() => (isModalShippingAddress = false)"
            width="w-full max-w-lg"
            closeButton
        >
            <AddressEditModal :addresses="address_management.addresses"
                :address="summary?.customer?.addresses?.delivery"
                :updateRoute="address_management.address_update_route"
                @submitted="() => (isModalShippingAddress = false)"
            />
        </Modal>
    </div>
</template>
