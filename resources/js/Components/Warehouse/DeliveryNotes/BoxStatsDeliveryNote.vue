<script setup lang="ts">
import BoxStatPallet from "@/Components/Pallet/BoxStatPallet.vue"
import CustomsExportLink from "@/Components/Warehouse/DeliveryNotes/CustomsExportLink.vue"
import { ctrans } from "@/Composables/useTrans"
import { parcelPresetsOf, findParcelPreset, applyParcelPreset } from "@/Composables/useParcelPresets"
import { Address, AddressOptions } from "@/types/PureComponent/Address"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faIdCardAlt, faEnvelope, faPhone, faGift, faBoxFull, faWeight, faCube, faBarcodeRead, faMapMarkerAlt, faTruck, faExchange, faFilePdf, faHandHoldingBox, faShippingFast } from "@fal"
import { faCubes } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Link, router } from "@inertiajs/vue3"
import { computed, inject, ref, toRaw, defineAsyncComponent } from "vue"
import { routeType } from "@/types/route"
import { set } from 'lodash-es'
import { usePageMessages } from "@/Composables/usePageMessages"
import axios from "axios"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import { Fieldset, InputNumber, ToggleSwitch } from "primevue"
import { faMoneyBill1Wave } from "@fortawesome/free-solid-svg-icons"
import ChangePickedBays from "@/Components/DeliveryNote/ChangePickedBays.vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import ManageTrolleysInDeliveryNote from "@/Components/DeliveryNote/ManageTrolleysInDeliveryNote.vue"
import Select from 'primevue/select';
import Dialog from "primevue/dialog"
import Popover from "primevue/popover"
import PureAddress from "@/Components/Pure/PureAddress.vue"
import { faExchangeAlt, faLock , faLockOpen} from "@far"
import { faVideo, faInfoCircle, faCheck, faThumbsUp } from "@fal"
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue";
import CopyButton from "@/Components/Utils/CopyButton.vue"

const ShipmentSection = defineAsyncComponent(() => import("@/Components/Warehouse/DeliveryNotes/ShipmentSection.vue"))

const { reportError } = usePageMessages()

library.add(faIdCardAlt, faEnvelope, faPhone, faGift, faBoxFull, faWeight, faCube, faCubes, faBarcodeRead, faMapMarkerAlt, faFilePdf, faInfoCircle, faCheck, faThumbsUp)

const packingTargetPopover = ref()
const parcelsVsTarget = computed(() => {
    const target = props.boxStats?.products?.packing_target?.boxes
    const parcels = props.boxStats?.parcels?.length ?? 0
    return target && parcels > 0 ? parcels - target : null
})
const showPackingTarget = (event: MouseEvent) => packingTargetPopover.value?.show(event)
const hidePackingTarget = () => packingTargetPopover.value?.hide()
const togglePackingTarget = (event: MouseEvent) => packingTargetPopover.value?.toggle(event)

const props = withDefaults(defineProps<{
    boxStats: {
        customer: {
            reference: string
            company_name: string
            contact_name: string
            email: string
            phone: string
            address: Address
        }
        is_collection?: boolean
        collection_option?: {
            can_set: boolean
            can_unset: boolean
            order_keeps_amounts: boolean
            route: routeType
        } | null
        is_replacement?: boolean
        is_create_replacement?: boolean
        currency_code: string
        external_shop: {

        } | null
        delivery_note: {
            reference?: string
            route: routeType
        },
        customer_client?: {
            name: string
            contact_name?: string
            email?: string
            phone?: string
        }
        delivery_address: Address,
        delivery_address_update_route?: routeType | null
        is_forbidden_delivery?: boolean
        products: {
            estimated_weight: number
            packing_target?: {
                boxes: number
                max_weight: number
                box_size: string
                heavy_items: string[]
                bulky_items: string[]
                unknown_items?: string[]
                first_boxes: number | null
            } | null
            number_items?: number
            number_skos?: number
            number_units?: number
            estimated_picking_minutes?: number | null
            estimated_packing_minutes?: number | null
        }
        packer: {
            id: number
            username: string
        }
        picker: {
            id: number
            username: string
            contact_name: string
        }
        order?: {
            reference: string
            route: routeType
        }
        state: string
        parcels: {
            weight: number
            dimensions: [number, number, number]
        }[]
        customs_export?: {
            formats: { value: string, label: string }[]
            preview_route: routeType
            download_route: routeType
        } | null
        box_packing_list?: {
            number_boxes: number
            missing_message: string | null
            pdf_route: routeType
            skip_route: routeType | null
        } | null
        shipments: {
            id: number
            name: string
            tracking: string
            label?: string
            label_type?: string
            combined_label_url?: string
            is_printable?: boolean
            formatted_tracking_urls: {
                url: string
                tracking: string
            }[]
        }[]
        platform?: {
            logo: string
            name: string
        }
        address: {
            delivery: Address
            options: AddressOptions
        }
        shipments_routes: {
            submit_route: routeType
            fetch_route: routeType
        }
        shop_type: string  // 'dropshipping', 'b2b'
        shipping_notes?: string
        shipping_fields: {
            company_name: string
            contact_name: string
            phone: string
            email: string
            address: {
                delivery: Address
                options?: AddressOptions
            }
        }
        shipping_fields_update_route: routeType
        trolleys?: {
            id: number
            name: string
            slug: string
        }[]
        parentDeliveryNote?: {
            reference: string
            slug: string
            id: number
        }
        return_dn?: {
            reference: string
            slug: string
            id: number
        }
    }
    routes: {
        pickers_list: routeType
        packers_list: routeType
        update: routeType
        assignSelfTemporarily: routeType
    }
    deliveryNote: {
        state: string
        id: number
    }
    updateRoute: routeType
    replaceAllTrigger?: number
    warehouse: {
        slug: string
    }
    allowActions: boolean
    quick_pickers : any
    showChangePickerPacker: boolean
    isEditable: boolean
    isShowButtonReplaceAll?: boolean
    return_dn?: {}
}>(), {
    isEditable: true
})

const emit = defineEmits<{
    'replace-all': []
}>()

const layout = inject('layout', layoutStructure)
const locale = inject('locale', aikuLocaleStructure)

// Section: Replace All functionality
const onReplaceAll = () => {
    emit('replace-all')
}


const isModalAddress = ref(false)
const addressDraft = ref<Address | null>(null)
const addressError = ref<string | null>(null)
const isSavingAddress = ref(false)
const openAddressEditor = () => {
    addressDraft.value = { ...props.boxStats.delivery_address }
    addressError.value = null
    isModalAddress.value = true
}
const onSaveAddress = () => {
    const route_ = props.boxStats.delivery_address_update_route
    if (!route_) return
    router.patch(route(route_.name, route_.parameters), { address: addressDraft.value }, {
        preserveScroll: true,
        onStart: () => isSavingAddress.value = true,
        onFinish: () => isSavingAddress.value = false,
        onSuccess: () => isModalAddress.value = false,
        onError: (errors) => addressError.value = Object.values(errors).join(' '),
    })
}

const isModalToQueue = ref(false);
const selectedPicker = ref(props.boxStats.picker);
const disable = ref(props.boxStats.state);
const isLoading = ref<{ [key: string]: boolean }>({});
const isLoadingToQueue = ref(false);



const onUpdatePicker = () => {
    const state = props.deliveryNote?.state;
    const pickerId = selectedPicker.value?.id;

    if (!pickerId) {
        reportError(ctrans("Picker is not selected"));
        return;
    }

    const isUnassigned = state === 'unassigned';

    const routeConfig = props.routes[isUnassigned ? 'set_queue' : 'update'];

    const routeName = routeConfig.name;
    const routeParams = {
        ...routeConfig.parameters,
        ...(isUnassigned ? { user: pickerId } : {})
    };

    let payload = {};
    if (!isUnassigned) {
        payload = ['packing', 'packed'].includes(props.deliveryNote?.state)
            ? { packer_user_id: pickerId }
            : { picker_user_id: pickerId };
    }

    router.patch(route(routeName, routeParams), payload, {
        onError: (error) => {
            reportError(error?.message ?? ctrans("Unknown error"));
        },
        onSuccess: () => {
            isModalToQueue.value = false;
        },
        onStart: () => {
            isLoadingToQueue.value = true;
        },
        onFinish: () => {
            isLoadingToQueue.value = false;
        },
        preserveScroll: true
    });
};

const isLoadingSelfTemporarily = ref(false)
const assignSelfTemporarily = () => {
    
    const routeName = props.routes.assignSelfTemporarily.name;
    const routeParams = {
        ...props.routes.assignSelfTemporarily.parameters,
    };
    const payload = {picker_user_id: selectedPicker.value.id};

    router.patch(
        route(routeName, routeParams),
        payload,
        {
            onError: (error) => {
                reportError(error.message);
            },
            onSuccess: () => {
                isModalToQueue.value = false;
            },
            onStart: () => isLoadingSelfTemporarily.value = true,
            onFinish: () => isLoadingSelfTemporarily.value = false,
            preserveScroll: true
        }
    );
}


// Section: Packing list by box
const isSkippingBoxPackingList = ref(false)
const onSkipBoxPackingList = async () => {
    const skipRoute = props.boxStats?.box_packing_list?.skip_route
    if (!skipRoute) {
        return
    }

    isSkippingBoxPackingList.value = true
    try {
        await axios.patch(route(skipRoute.name, skipRoute.parameters))
        router.reload({ only: ['box_stats', 'pageHead'], onFinish: () => isSkippingBoxPackingList.value = false })
    } catch (error: any) {
        isSkippingBoxPackingList.value = false
        reportError(error?.response?.data?.message ?? '')
    }
}

// Section: Parcels
const isLoadingSubmitParcels = ref(false)
const isModalParcels = ref(false)
const parcelsCopy = ref([...toRaw(props.boxStats?.parcels || [])])
const onDeleteParcel = (index: number) => {
    parcelsCopy.value.splice(index, 1)
}
const palletTypes = computed<{ id: number; code: string; name: string }[]>(() => props.boxStats?.pallet_types ?? [])
const palletCode = (id: number | null | undefined) => palletTypes.value.find((type) => type.id === id)?.code
const newParcel = () => (props.boxStats?.shop_type === 'dropshipping'
    ? { weight: null, dimensions: [5, 5, 5] }
    : { weight: null, dimensions: [null, null, null] })

const isDimensionsRequired = computed(() => props.boxStats?.shop_type !== 'dropshipping')
const isDimensionMissing = (dimension) => isDimensionsRequired.value && !(Number(dimension) > 0)
const isParcelMissingDimensions = (parcel) => [0, 1, 2].some(index => isDimensionMissing(parcel.dimensions?.[index]))
const hasMissingDimensions = computed(() => parcelsCopy.value.some(isParcelMissingDimensions))
const isParcelsMissingForPacking = computed(() => isDimensionsRequired.value
    && ['handling', 'picked', 'packing'].includes(props.deliveryNote?.state)
    && !(props.boxStats?.parcels?.length))

const onSubmitParcels = () => {
    router.patch(route(props.updateRoute.name, props.updateRoute.parameters),
        {
            parcels: parcelsCopy.value,
            // parcels: [{
            // 	weight: 1,
            // 	dimensions: [5, 5, 5],
            // }],
        },
        {
            preserveScroll: true,
            onStart: () => {
                isLoadingSubmitParcels.value = true
            },
            onSuccess: () => {
                isModalParcels.value = false
                set(listError, 'box_stats_parcel', false)
            },
            onError: (errors) => {
                reportError(ctrans("Failed to add Shipment. Please try again or contact administrator."))
            },
            onFinish: () => {
                isLoadingSubmitParcels.value = false
            },
        })
}

const listError = inject('listError', {})

const isUnsettingCollection = ref(false)
const unsetCollectionError = ref<string | null>(null)
const onShipInsteadOfCollection = () => {
    const collectionRoute = props.boxStats?.collection_option?.route
    if (!collectionRoute?.name) {
        return
    }
    unsetCollectionError.value = null
    router.patch(
        route(collectionRoute.name, collectionRoute.parameters),
        { for_collection: false },
        {
            preserveScroll: true,
            onStart: () => (isUnsettingCollection.value = true),
            onError: (errors) => (unsetCollectionError.value = errors.collection ?? Object.values(errors)[0] ?? ctrans("Could not change the delivery note back to shipping")),
            onFinish: () => (isUnsettingCollection.value = false),
        }
    )
}

// Section: Collection toggle feature
const isCollection = ref<boolean>(props.boxStats?.is_collection || false)

const updateCollection = async (e: Event) => {
    const target = e.target as HTMLInputElement
    const payload = {
        collection_address_id: target.checked ? props.boxStats.customer.address.id : null
    }
    try {
        router.patch(route(props.routes.update.name, props.routes.update.parameters), {
            ...payload
        }, {
            preserveScroll: true,
            onSuccess: () => {
            },
            onError: () => {
                reportError(ctrans("Failed to update collection status"))
            }
        })
    } catch (error) {
        console.error(error)
        reportError(ctrans("Failed to update to collection"))
    }
}

const showLockButton = () => {
    let handlerId = props.boxStats?.picker?.id;
    if (['packed', 'packing'].includes(props.deliveryNote?.state)) {
        handlerId = props.boxStats?.packer?.id
    }
    return handlerId != layout?.user?.id && ['queued', 'packed', 'handling', 'packing'].includes(props.deliveryNote?.state)
}


function returnNoteRoute(returnDeliveryNote) {
	switch(route().current()) {
		case "grp.org.warehouses.show.dispatching.delivery_notes.show":
			return route('grp.org.warehouses.show.incoming.return_delivery_notes.show', [
				route().params["organisation"],
				route().params["warehouse"],
				returnDeliveryNote.slug,
			])
		case "grp.org.shops.show.ordering.delivery-notes.show":
			return route("grp.org.shops.show.ordering.return_delivery_notes.show", [
				route().params["organisation"],
				route().params["shop"],
				returnDeliveryNote.slug,

			])
		default:
			return route("grp.majordomo.redirect_return_notes", returnDeliveryNote.id)
	}
}
</script>

<template>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 border-b border-gray-200">
        <!-- Box: Order -->
        <BoxStatPallet v-once class="min-w-0 py-2 px-3" icon="fal fa-user">
            <div class="text-xs md:text-sm">
                <div class="font-semibold xmb-2 text-base">
                    {{ ctrans("Order") }}
                </div>

                <div class="space-y-0.5 pl-1">
                    <!-- Field: Order reference -->
                    <div v-if="boxStats?.order" class="flex items-center gap-x-1">
                        <component :is="boxStats?.order?.route ? Link : 'div'"
                            :href="boxStats?.order?.route ? route(boxStats.order.route.name, boxStats.order.route.parameters) : undefined"
                            class="w-fit flex items-center gap-3 gap-x-1.5" :class="boxStats?.order?.route ? 'primaryLink cursor-pointer' : ''">
                        <dt class="flex-none">
                            <FontAwesomeIcon icon='fal fa-shopping-cart' fixed-width aria-hidden='true'
                                class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500 " v-tooltip="ctrans('Order')">
                            {{ boxStats?.order?.reference }}
                        </dd>
                        </component>
                        <CopyButton :text="boxStats?.order?.reference" />
                    </div>
                    <!-- Field: Reference Number -->
                    <div v-if="boxStats?.customer.reference" class="flex items-center gap-x-1">
                        <component :is="boxStats?.customer.route ? Link : 'div'" :as="boxStats?.customer.route ? 'a' : undefined"
                            :href="boxStats?.customer.route ? route(boxStats.customer.route.name, boxStats.customer.route.parameters) : undefined"
                            class="pl-1 flex items-center w-fit flex-none gap-x-2" :class="boxStats?.customer.route ? 'cursor-pointer secondaryLink' : ''">
                        <dt v-tooltip="'Company name'" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-id-card-alt" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <dd class="text-gray-500" v-tooltip="ctrans('Customer')">
                             {{ boxStats?.customer.name }} ({{ boxStats?.customer.reference }})
                        </dd>
                        </component>
                        <CopyButton :text="`${boxStats?.customer.name} (${boxStats?.customer.reference})`" />
                    </div>
                    <!-- Field: Contact name -->
                    <div v-if="boxStats?.customer.contact_name" class="pl-1 flex items-center w-full flex-none gap-x-2">
                        <dt v-tooltip="ctrans('Contact name')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-user" class="text-gray-400" fixed-width aria-hidden="true" />
                        </dt>
                        <dd class="text-gray-500">{{ boxStats?.customer.contact_name }}</dd>
                        <CopyButton :text="boxStats?.customer.contact_name" />
                    </div>
                    <!-- Field: Company name -->
                    <div v-if="boxStats?.customer.company_name && boxStats?.customer.company_name!=boxStats?.customer.name " class="pl-1 flex items-center w-full flex-none gap-x-2"
                        v-tooltip="ctrans('Company name')">
                        <dt class="flex-none">
                            <FontAwesomeIcon icon="fal fa-building" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <dd class="text-gray-500">{{ boxStats?.customer.company_name }}</dd>
                        <CopyButton :text="boxStats?.customer.company_name" />
                    </div>
                    <!-- Field: Email -->
                    <div v-if="boxStats?.customer.email" class="pl-1 flex items-center w-full flex-none gap-x-2">
                        <dt v-tooltip="ctrans('Email')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-envelope" class="text-gray-400" fixed-width
                                aria-hidden="true" />
                        </dt>
                        <a :href="`mailto:${boxStats?.customer.email}`" v-tooltip="ctrans('Click to send email')"
                            class="text-gray-500 hover:text-gray-700 truncate">{{ boxStats?.customer.email }}</a>
                        <CopyButton :text="boxStats?.customer.email" />
                    </div>
                    <!-- Field: Phone -->
                    <div v-if="boxStats?.customer.phone" class="pl-1 flex items-center w-full flex-none gap-x-2">
                        <dt v-tooltip="ctrans('Phone')" class="flex-none">
                            <FontAwesomeIcon icon="fal fa-phone" class="text-gray-400" fixed-width aria-hidden="true" />
                        </dt>
                        <a :href="`tel:${boxStats?.customer.phone}`" v-tooltip="ctrans('Click to make a phone call')"
                            class="text-gray-500 hover:text-gray-700">{{ boxStats?.customer.phone }}</a>
                        <CopyButton :text="boxStats?.customer.phone" />
                    </div>
                    <!-- Field: Channel -->
                    <dl v-if="boxStats?.platform?.name" class="pl-1 flex items-center w-full gap-x-2">
                        <dt class="flex-none">
                            <div class="block w-full rounded h-[18px]">
                                <img :src="boxStats?.platform?.logo" :alt="boxStats?.platform?.name"
                                    class="w-full h-full object-contain rounded" />
                            </div>
                        </dt>
                        <dt class="text-gray-500 hover:text-gray-700">
                            {{ boxStats?.platform?.name }}
                        </dt>
                    </dl>
                    <!-- Section: Collection Toggle -->
                    <div v-if="boxStats.is_replacement && boxStats?.state !== 'dispatched'"
                        class="!mt-2 flex items w-full flex-none gap-x-2 items-center pl-1">
                        <FontAwesomeIcon icon='fal fa-map-marker-alt' class='text-gray-400' fixed-width
                            aria-hidden='true' />
                        <ToggleSwitch v-model="isCollection" @change="updateCollection" />
                        <span class="text-sm text-gray-500">Collection</span>
                    </div>
                </div>
            </div>
        </BoxStatPallet>

        <!-- Box: Shipping -->
        <BoxStatPallet v-once class="min-w-0 py-2 px-3 border-t border-gray-200 md:border-t-0 md:border-l" icon="fal fa-user">
            <div class="text-xs md:text-sm">


                <template v-if="!boxStats?.is_collection">
                    <div class="font-semibold xmb-2 text-base">
                        {{ ctrans("Shipping") }}
                    </div>

                    <div v-if="boxStats?.delivery_address" class="space-y-0.5 pl-2">
                        <div class="relative border p-4 rounded-lg"
                            :class="boxStats?.is_forbidden_delivery ? 'border-red-500 bg-red-50' : 'border-gray-300'">
                            <div v-if="boxStats?.is_forbidden_delivery" v-tooltip="ctrans('Delivery to this address was banned (listed in Shop settings)')" class="absolute top-2 right-2">
                                <FontAwesomeIcon icon='fal fa-exclamation-triangle' class='text-red-500' fixed-width aria-hidden='true' />
                            </div>
                            <div v-if="boxStats.customer_client" class="mb-3">
                                <div class="xtext-xs text-gray-600 leading-snug">
                                    <div>
                                        <strong>{{ ctrans("Name") }}:</strong>
                                        {{ boxStats.shipping_fields?.contact_name || boxStats.customer_client?.company_name }}
                                    </div>
                                    <div v-if="boxStats.customer_client.email">
                                        <strong>{{ ctrans("Email") }}:</strong> {{ boxStats.shipping_fields?.email }}
                                    </div>
                                    <div v-if="boxStats.customer_client.phone">
                                        <strong>{{ ctrans("Phone") }}:</strong> {{ boxStats.shipping_fields?.phone }}
                                    </div>
                                </div>
                            </div>
                            <div v-html="boxStats.delivery_address.formatted_address"
                                class="xtext-xs text-gray-600 leading-snug">
                            </div>
                            <button v-if="boxStats.delivery_address_update_route" type="button" @click="openAddressEditor"
                                class="mt-2 text-xs text-gray-500 hover:text-gray-700 underline">
                                {{ ctrans("Edit delivery address") }}
                            </button>
                        </div>
                    </div>

                    <div v-else class="text-gray-500 italic pl-2">
                        {{ ctrans("No shipping information available.") }}
                    </div>


                </template>
                <div v-else class="font-semibold xmb-2 text-base"> {{ ctrans("For collection") }}</div>

                <div v-if="deliveryNote?.is_cash_on_delivery" class="m-2 inline-flex items-center gap-2 px-2.5 py-1 text-xs font-semibold bg-gray-200 border border-gray-300 rounded-md">
                    <FontAwesomeIcon :icon="faMoneyBill1Wave" class="text-[12px] text-emerald-600" fixed-width />
                    {{ ctrans('Cash on Delivery') }}
                </div>

                
                <div v-if="boxStats?.return_dn?.data?.length > 0" class="font-semibold mt-2 text-base">
                    {{ ctrans("Returns") }}
                </div>
                <div v-if="boxStats?.return_dn?.data?.length > 0" class="flex flex-col pl-2">
                    <span v-for="returnData in boxStats?.return_dn.data" :key="returnData.id ?? returnData.reference" v-tooltip="ctrans('Return Delivery Note')" class="w-max">
                        <FontAwesomeIcon :icon="faExchange" class="pr-1" fixed-width/>
                        <Link class="primaryLink" :href="returnNoteRoute(returnData)">
                            {{ returnData.reference }}
                        </Link>
                    </span>
                </div>

            </div>
        </BoxStatPallet>

        <!-- Box: Delivery Note -->
        <BoxStatPallet class="min-w-0 py-2.5 pl-2.5 pr-3 border-t border-gray-200 md:col-span-2 lg:col-span-1 lg:border-t-0 lg:border-l" icon="fal fa-user">
            <div class="text-xs md:text-sm">
                <div class="font-semibold xmb-2 text-base">
                    {{ ctrans("Delivery Note") }}
                    <Link class="primaryLink font-normal ml-1 text-gray-500 text-sm" v-if="boxStats.parentDeliveryNote?.slug" :href="route('grp.majordomo.redirect_delivery_notes', [boxStats.parentDeliveryNote.id])">
                        <FontAwesomeIcon :icon="faTruck" fixed-width/>
                        {{ boxStats.parentDeliveryNote?.reference }}
                    </Link>
                </div>

                <div class="space-y-0.5 pl-2" v-if="!boxStats?.is_create_replacement">
                    <!-- Section: Picker name -->
                    <div class="flex gap-x-4 items-center">
                        <div v-if="boxStats?.picker?.contact_name">
                            <dl class=" border-l-4 border-gray-300 bg-gray-50 pl-1 flex items-center w-fit pr-3 flex-none gap-x-1.5">
                                <dt class="flex-none">
                                    {{ ctrans("Picker") }}:
                                </dt>
                                <dd class="text-gray-500">
                                    {{ boxStats?.picker?.contact_name }}
                                </dd>
                            </dl>
                        </div>

                        <template v-if="isEditable && ['handling'].includes(deliveryNote?.state) && showChangePickerPacker">
                            <div v-if="showLockButton()" @click="assignSelfTemporarily()">
                                <LoadingIcon v-if="isLoadingSelfTemporarily" />
                                <FontAwesomeIcon
                                    v-else
                                    v-tooltip="allowActions
                                        ? ctrans('You can work on this delivery note. Click again if your access runs out')
                                        : ctrans('Assigned to somebody else. Click to take it over so you can pick and pack it')"
                                    class="cursor-pointer focus:outline-none"
                                    :icon="allowActions ? faLockOpen : faLock"
                                    :class="allowActions ? 'text-green-500' : 'text-red-500'"
                                    fixed-width aria-hidden="true"
                                />
                            </div>
                            <Button @click="isModalToQueue = true" :label="ctrans('Change Picker')"  :icon="faExchangeAlt" type="tertiary" size="xs" />
                        </template>
                    </div>

                    <!-- Section: Packer name -->
                    <div class="flex gap-x-4 items-center">
                        <div v-if="boxStats?.packer?.contact_name">
                            <dl v-tooltip="ctrans('Packer name')"
                                class=" border-l-4 border-gray-300 bg-gray-50 pl-1 flex items-center w-fit pr-3 flex-none gap-x-1.5">
                                <dt class="flex-none">
                                    {{ ctrans("Packer") }}:
                                </dt>
                                <dd class="text-gray-500">
                                    {{ boxStats?.packer?.contact_name }}
                                </dd>
                            </dl>
                        </div>

                        <template v-if="isEditable && ['packing', 'packed'].includes(deliveryNote?.state) && showChangePickerPacker">
                            <div v-if="showLockButton()" @click="assignSelfTemporarily()">
                                <LoadingIcon v-if="isLoadingSelfTemporarily" />
                                <FontAwesomeIcon
                                    v-else
                                    v-tooltip="allowActions
                                        ? ctrans('You can work on this delivery note. Click again if your access runs out')
                                        : ctrans('Assigned to somebody else. Click to take it over so you can pick and pack it')"
                                    class="cursor-pointer focus:outline-none"
                                    :icon="allowActions ? faLockOpen : faLock"
                                    :class="allowActions ? 'text-green-500' : 'text-red-500'"
                                    fixed-width aria-hidden="true"
                                />
                            </div>
                            <Button @click="isModalToQueue = true" :label="ctrans('Change Packer')" :icon="faExchangeAlt" type="tertiary" size="xs" />
                        </template>
                    </div>

                    <!-- Section: Trolleys -->
                    <ManageTrolleysInDeliveryNote
                        v-if="!(['unassigned', 'queued', 'dispatched', 'packed'].includes(deliveryNote.state)) && (boxStats?.shop_type !== 'dropshipping' || boxStats?.trolleys?.length)"
                        :deliveryNote
                        :trolleys="boxStats.trolleys"
                        :warehouse
                        :isEditable="isEditable && boxStats?.shop_type !== 'dropshipping'"
                    />
                    
                    <!-- Section: Picked Bays -->
                    <div v-if="['picked', 'handling_blocked'].includes(deliveryNote.state) || boxStats?.picked_bays?.length" class="!mt-1.5 flex gap-x-2 items-center">
                        <dl class=" border-l-4 border-gray-300 bg-gray-50 pl-1 flex items-center w-fit pr-3 flex-none gap-x-1.5">
                            <dt class="flex-none">
                                {{ ctrans("Picked bays") }}:
                            </dt>
                            <dd v-if="boxStats?.picked_bays?.length" class="font-bold xtext-gray-500">
                                <span
                                    v-for="bay in boxStats?.picked_bays"
                                    :key="bay.id"
                                    :to="`/bays/${bay.id}`"
                                    xclass="underline opacity-70 hover:opacity-100"
                                >
                                    {{ bay?.name ?? '-' }}
                                </span>
                            </dd>
                            <dd v-else class="text-gray-500">
                                -
                            </dd>
                        </dl>

                        <ChangePickedBays
                            v-if="isEditable && ['picked', 'handling_blocked'].includes(deliveryNote.state)"
                            :warehouse="warehouse"
                            :deliveryNote="deliveryNote"
                            :pickedBays="boxStats?.picked_bays"
                        />
                    </div>
                    
                    <!-- Section: Packing bench -->
                    <dl v-if="boxStats?.packing_bench" v-tooltip="ctrans('Bench the order was packed on, check its camera for claims')"
                        class="!mt-1.5 border-l-4 border-gray-300 bg-gray-100 pl-1 flex items-center w-fit pr-3 flex-none gap-x-1.5">
                        <dt class="flex-none">
                            <FontAwesomeIcon :icon="faVideo" fixed-width aria-hidden="true" class="text-gray-500" />
                            {{ ctrans("Packing bench") }}:
                        </dt>
                        <dd class="font-bold whitespace-nowrap">
                            {{ boxStats.packing_bench }}
                        </dd>
                    </dl>

                    <div class="!mt-2 border-t border-gray-300 w-full" />


                    <!-- Total Items -->
                    <dl class="flex items-center w-fit pr-3 flex-none gap-x-1.5">
                        <dt class="flex-none">
                            <FontAwesomeIcon v-tooltip="ctrans('Total items')" icon="fal fa-cube" fixed-width
                                aria-hidden="true" class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500">
                            {{ locale.number(boxStats.products?.number_items || 0) }} items <span v-if="Number(boxStats.products?.number_skos ?? 0) > 0">({{ locale.number(boxStats.products?.number_skos || 0) }} SKOs<span v-if="Number(boxStats.products?.number_units ?? 0) > 0">, {{ locale.number(boxStats.products?.number_units || 0) }} units</span>)</span>
                        </dd>
                    </dl>

                    <!-- Estimated handling time -->
                    <dl v-if="boxStats.products?.estimated_picking_minutes || boxStats.products?.estimated_packing_minutes"
                        class="flex items-center w-fit pr-3 flex-none gap-x-1.5">
                        <dt class="flex-none">
                            <FontAwesomeIcon v-tooltip="ctrans('Typical time for an order this size in this warehouse, from its own recent history')"
                                icon="fal fa-stopwatch" fixed-width aria-hidden="true" class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500">
                            <span v-if="boxStats.products?.estimated_picking_minutes">~{{ boxStats.products.estimated_picking_minutes }} min {{ ctrans('picking') }}</span><span v-if="boxStats.products?.estimated_picking_minutes && boxStats.products?.estimated_packing_minutes">, </span><span v-if="boxStats.products?.estimated_packing_minutes">~{{ boxStats.products.estimated_packing_minutes }} min {{ ctrans('packing') }}</span>
                        </dd>
                    </dl>

                    <!-- Weight -->
                    <dl class="flex items-center w-fit pr-3 flex-none gap-x-1.5">
                        <dt class="flex-none">
                            <FontAwesomeIcon v-tooltip="ctrans('Estimated weight of all items')" icon="fal fa-weight"
                                fixed-width aria-hidden="true" class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500">
                            {{ boxStats?.products.estimated_weight ? locale.number(Math.round(boxStats.products.estimated_weight * 10) / 10) : '-' }} {{ ctrans("kg") }}
                        </dd>
                    </dl>


                    <slot name="margin" />

                    <!-- Section: Parcels -->
                    <div v-if="['packing', 'packed', 'dispatched', 'finalised'].includes(deliveryNote?.state)"
                        class="flex gap-x-1 pb-0.5" :class="listError.box_stats_parcel ? 'errorShake' : ''">
                        <FontAwesomeIcon v-tooltip="ctrans('Parcels')" icon='fas fa-cubes' class='text-base mt-1 text-gray-400'
                            fixed-width aria-hidden='true' />
                        <div class=" group w-full pl-px">
                            <div class="leading-4 xtext-base flex justify-between w-full py-1">
                                <div class="flex items-start gap-x-2 text-gray-500">
                                    <span>{{ ctrans("Parcels") }} ({{ boxStats?.parcels?.length ?? 0 }})</span>
                                    <div v-if="boxStats?.products?.packing_target" class="mt-px text-xs italic text-gray-400">
                                        <div class="flex items-center gap-x-1">
                                            <span>{{ ctrans("target") }}: {{ boxStats.products.packing_target.boxes }} {{ boxStats.products.packing_target.boxes === 1 ? ctrans("box") : ctrans("boxes") }}</span>
                                            <FontAwesomeIcon v-if="parcelsVsTarget === 0" v-tooltip="ctrans('Matches the target')" icon="fal fa-check" fixed-width aria-hidden="true" class="text-green-500" />
                                            <FontAwesomeIcon v-else-if="parcelsVsTarget !== null && parcelsVsTarget < 0" v-tooltip="ctrans(':count under target', { count: -parcelsVsTarget })" icon="fal fa-thumbs-up" fixed-width aria-hidden="true" class="text-green-500" />
                                            <button v-if="parcelsVsTarget === null" type="button" class="cursor-help not-italic text-gray-400 hover:text-gray-600"
                                                :aria-label="ctrans('Packing target details')"
                                                @mouseenter="showPackingTarget" @mouseleave="hidePackingTarget" @click="togglePackingTarget">
                                                <FontAwesomeIcon icon="fal fa-info-circle" fixed-width aria-hidden="true" />
                                            </button>
                                        </div>
                                        <div v-if="parcelsVsTarget !== null && parcelsVsTarget > 0" class="not-italic text-red-500">
                                            {{ ctrans(":count over target", { count: parcelsVsTarget }) }}
                                        </div>
                                        <Popover ref="packingTargetPopover">
                                            <div class="w-72 p-1 text-xs text-gray-600 space-y-1.5">
                                                <div class="text-sm font-semibold text-gray-800">{{ ctrans("Packing target") }}</div>
                                                <div>{{ boxStats.products.packing_target.box_size }} cm · {{ ctrans(":weight kg max per box", { weight: locale.number(boxStats.products.packing_target.max_weight) }) }}</div>
                                                <div class="text-gray-500">{{ ctrans("Worked out from what similar orders were packed in") }}</div>
                                                <div v-if="boxStats.products.packing_target.first_boxes && boxStats.products.packing_target.first_boxes !== boxStats.products.packing_target.boxes">
                                                    {{ ctrans("First estimate: :boxes", { boxes: boxStats.products.packing_target.first_boxes }) }}
                                                </div>
                                                <div v-if="boxStats.products.packing_target.unknown_items?.length">
                                                    {{ ctrans("No weight or packing history") }}: <span class="whitespace-nowrap">{{ boxStats.products.packing_target.unknown_items.join(", ") }}</span>
                                                </div>
                                                <div v-if="boxStats.products.packing_target.heavy_items?.length">
                                                    {{ ctrans("Over the box weight limit on its own") }}: <span class="whitespace-nowrap">{{ boxStats.products.packing_target.heavy_items.join(", ") }}</span>
                                                </div>
                                                <div v-if="boxStats.products.packing_target.bulky_items?.length">
                                                    {{ ctrans("Needs its own box") }}: <span class="whitespace-nowrap">{{ boxStats.products.packing_target.bulky_items.join(", ") }}</span>
                                                </div>
                                            </div>
                                        </Popover>
                                    </div>
                                </div>

                                <template v-if="isEditable">
                                    <!-- Can't edit Parcels if Shipment has set AND already dispatched-->
                                    <template v-if="!(boxStats?.shipments?.length >= 1) && (deliveryNote?.state === 'packed' || deliveryNote?.state === 'packing'  || deliveryNote?.state === 'handling')">
                                        <div v-if="boxStats?.parcels?.length"
                                            @click="async () => (isModalParcels = true, parcelsCopy = [...props.boxStats?.parcels || []])"
                                            class="cursor-pointer text-gray-400 hover:text-gray-600">
                                            {{ ctrans("Edit") }}
                                            <FontAwesomeIcon icon="fal fa-pencil" size="sm" class="text-gray-400"
                                                fixed-width aria-hidden="true" />
                                        </div>
                                        <div v-else-if="!isLoadingSubmitParcels"
                                            @click="async () => boxStats?.shop_type === 'dropshipping' ? (parcelsCopy = [newParcel()], onSubmitParcels()) : (parcelsCopy = [newParcel()], isModalParcels = true)"
                                            class="cursor-pointer text-gray-400 hover:text-gray-600">
                                            {{ ctrans("Add") }}
                                            <FontAwesomeIcon icon="fas fa-plus" size="sm" class="text-gray-400" fixed-width
                                                aria-hidden="true" />
                                        </div>
                                        <div v-else>
                                            <LoadingIcon />
                                        </div>
                                    </template>
                                    <div v-else-if="deliveryNote?.state === 'packed'" class="text-xs text-gray-400 italic" v-tooltip="ctrans('Remove shipment to edit parcels')">
                                        {{ ctrans("Not editable") }}
                                    </div>
                                </template>
                            </div>

                            <ul v-if="boxStats?.parcels?.length" class="list-disc pl-4 ">
                                <li v-for="(parcel, parcelIdx) in boxStats?.parcels" :key="parcelIdx"
                                    class="xtabular-nums">
                                    <span class="truncate">
                                        {{ parcel.weight ? `${parcel.weight} kg` : ctrans('not weighed') }}
                                    </span>

                                    <span v-if="isParcelMissingDimensions(parcel)" class="text-red-500">
                                        ({{ ctrans("dimensions missing") }})
                                    </span>
                                    <span v-else class="text-gray-500 truncate">
                                        ({{ parcel.dimensions?.[0] }}x{{
                                        parcel.dimensions?.[1]
                                        }}x{{ parcel.dimensions?.[2] }}
                                        cm)
                                    </span>
                                    <span v-if="parcel.boxes" class="text-gray-500">
                                        · {{ ctrans(':count boxes', { count: parcel.boxes }) }}
                                    </span>
                                    <span v-if="palletCode(parcel.pallet_org_stock_id)" class="text-gray-500 whitespace-nowrap">
                                        · {{ ctrans("Pallet") }} {{ palletCode(parcel.pallet_org_stock_id) }}
                                    </span>
                                </li>
                            </ul>
                            <div v-else-if="isParcelsMissingForPacking" class="text-xs text-red-500">
                                {{ ctrans("Add parcels with their dimensions before setting as packed") }}
                            </div>

                            <div v-if="boxStats?.box_packing_list" class="mt-1 text-xs">
                                <a
                                    :href="route(boxStats.box_packing_list.pdf_route.name, boxStats.box_packing_list.pdf_route.parameters)"
                                    target="_blank"
                                    class="primaryLink"
                                >
                                    <FontAwesomeIcon icon="fas fa-file-pdf" class="text-red-500" fixed-width aria-hidden="true" />
                                    {{ ctrans("Packing list by box") }}
                                </a>
                                <template v-if="boxStats.box_packing_list.missing_message && ['packing', 'packed'].includes(deliveryNote?.state)">
                                    <div class="mt-0.5 text-red-500">
                                        {{ boxStats.box_packing_list.missing_message }}
                                    </div>
                                    <ModalConfirmation
                                        v-if="boxStats.box_packing_list.skip_route"
                                        :title="ctrans('Let this delivery note be packed without a packing list by box?')">
                                        <template #default="{ changeModel }">
                                            <Button
                                                :label="ctrans('Pack without packing list')"
                                                type="tertiary"
                                                size="xs"
                                                class="mt-1"
                                                :loading="isSkippingBoxPackingList"
                                                @click="changeModel"
                                            />
                                        </template>
                                        <template #btn-yes="{ closeModal }">
                                            <Button
                                                :label="ctrans('Pack without packing list')"
                                                type="tertiary"
                                                @click="() => { closeModal(); onSkipBoxPackingList() }"
                                            />
                                        </template>
                                    </ModalConfirmation>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Section: Shipments -->
                    <dl v-if="['packed', 'finalised', 'dispatched'].includes(deliveryNote?.state) && !boxStats?.is_collection && boxStats.shipments"
                        class="flex items-xcenter w-full pr-3 flex-none gap-x-1.5">
                        <dt class="flex-none mt-1">
                            <FontAwesomeIcon v-tooltip="ctrans('Shipment')" icon="fal fa-shipping-fast" fixed-width
                                aria-hidden="true" class="text-gray-500" />
                        </dt>
                        <dd class="text-gray-500 w-full">
                            <ShipmentSection
                                :shipping_fields="boxStats.shipping_fields"
                                :shipping_fields_update_route="boxStats.shipping_fields_update_route"
                                :shipments="boxStats.shipments"
                                :shipments_routes="boxStats.shipments_routes"
                                :shipper_directive="boxStats.shipper_directive"
                                :address="boxStats.address"
                                :customer="boxStats?.shop_type === 'dropshipping' ? boxStats.customer : undefined"
                                :currencyCode="boxStats?.currency_code"
                                :external_shop="boxStats?.external_shop"
                                :collection_option="boxStats?.collection_option"
                                :isEditable
                            />
                        </dd>
                    </dl>

                    <!-- Section: For collection -->
                    <div v-if="boxStats?.is_collection && !boxStats?.is_replacement" class="flex w-full pr-3 gap-x-1.5">
                        <div class="flex-none mt-1">
                            <FontAwesomeIcon v-tooltip="ctrans('For collection')" :icon="faHandHoldingBox" fixed-width aria-hidden="true" class="text-gray-500" />
                        </div>
                        <div class="w-full text-gray-500">
                            <div>{{ ctrans("For collection: the customer collects this order at the warehouse.") }}</div>
                            <div v-if="boxStats?.collection_option?.can_unset && isEditable" class="mt-1 flex items-center gap-x-2">
                                <Button
                                    type="tertiary"
                                    size="xs"
                                    data-track="action:delivery_note.collection.unset"
                                    :label="ctrans('Ship it instead')"
                                    :loading="isUnsettingCollection"
                                    @click="onShipInsteadOfCollection">
                                    <template #icon>
                                        <FontAwesomeIcon :icon="faShippingFast" class="text-gray-500" fixed-width aria-hidden="true" />
                                    </template>
                                </Button>
                                <FontAwesomeIcon
                                    v-if="boxStats.collection_option.order_keeps_amounts"
                                    v-tooltip="ctrans('This order is already invoiced. Shipping it instead does not change the invoice: its shipping, charges and tax stay as they are. Ask the accounting team if the invoice needs to be corrected.')"
                                    icon="fal fa-exclamation-triangle"
                                    class="text-amber-500 cursor-help"
                                    fixed-width
                                    aria-hidden="true" />
                            </div>
                            <p v-if="unsetCollectionError" class="mt-1 text-xs text-red-600">{{ unsetCollectionError }}</p>
                        </div>
                    </div>

                    <!-- Section: Customs items file -->
                    <div v-if="['packed', 'finalised', 'dispatched'].includes(deliveryNote?.state) && !boxStats?.is_collection && boxStats.shipments" class="pl-6 mt-1">
                        <CustomsExportLink :customsExport="boxStats.customs_export" />
                    </div>

                </div>
                <div v-else class="space-y-0.5 pl-1">
                    <!-- Field: Delivery notes reference -->
                    <Link v-if="boxStats?.order && boxStats?.delivery_note"
                        :href="route(boxStats?.delivery_note?.route?.name, boxStats?.delivery_note?.route?.parameters)"
                        class="w-fit flex items-center gap-3 gap-x-1.5 primaryLink cursor-pointer">
                    <dt class="flex-none">
                        <FontAwesomeIcon icon='fal fa-truck' fixed-width aria-hidden='true' class="text-gray-500" />
                    </dt>
                    <dd class="text-gray-500 " v-tooltip="ctrans('Delivery Note')">
                        {{ boxStats?.delivery_note?.reference }}
                    </dd>
                    </Link>
                </div>

                <!-- Replace All Button for Replacement -->
                <div v-if="boxStats?.is_replacement && isShowButtonReplaceAll" class="mt-3 pl-2">
                    <Button v-tooltip="ctrans('Set qty resend to same as qty dispatched')" type="secondary" label="Replace All" @click="onReplaceAll" />
                </div>
            </div>
        </BoxStatPallet>

        <!-- Modal: Parcels -->
        <Modal v-if="true" :isOpen="isModalParcels" @onClose="isModalParcels = false" width="w-full max-w-2xl">
            <div class="text-center font-bold mb-4">
                {{ ctrans('Add shipment') }}
            </div>

            <div>
                <Fieldset :legend="`${ctrans('Parcels')} (${parcelsCopy?.length})`">
                    <!-- Header Row -->
                    <div class="grid grid-cols-12 items-center gap-x-1 mb-2">
                        <div></div>

                        <div class="col-span-1 flex justify-center items-center space-x-1">
                            <FontAwesomeIcon icon="fal fa-weight" class="" fixed-width aria-hidden="true" />
                            <span>kg</span>
                        </div>
                        <div class="col-span-6 sm:col-span-5 flex justify-center items-center space-x-1">
                            <FontAwesomeIcon icon="fal fa-ruler-triangle" class="" fixed-width aria-hidden="true" />
                            <span>cm</span>
                        </div>
                        <div class="col-span-1 flex justify-center items-center whitespace-nowrap"
                            v-tooltip="ctrans('Boxes on this pallet, leave empty for a single parcel')">
                            {{ ctrans('Boxes') }}
                        </div>
                    </div>

                    <!-- Field: row parcels -->
                    <div class="grid gap-y-1 max-h-64 overflow-y-auto">
                        <TransitionGroup v-if="parcelsCopy?.length" name="list">
                            <div v-for="(parcel, parcelIndex) in parcelsCopy" :key="parcelIndex"
                                class="grid grid-cols-12 items-center gap-x-1">
                                <div @click="() => onDeleteParcel(parcelIndex)" class="col-span-1 flex justify-center pr-2">
                                    <FontAwesomeIcon icon="fal fa-trash-alt"
                                        class="text-red-400 hover:text-red-600 cursor-pointer" fixed-width
                                        aria-hidden="true" />
                                </div>
                               
                                <div class="col-span-1 flex justify-center">
                                    <InputNumber
                                        v-model="parcel.weight"
                                        :min="0.001"
                                        inputClass="!text-xs !w-6 sm:!w-12 sm:!text-sm !py-3 sm:!py-2 !px-1.5 !text-center"
                                        size="small"
                                        placeholder="0"
                                        :locale="locale.locale_iso"
                                        :max-fraction-digits="3"
                                    />
                                </div>

                                <div class="col-span-6 sm:col-span-5 flex justify-center items-center gap-x-1 sm:gap-x-2 font-light ml-1 sm:ml-2">
                                    <InputNumber
                                        :min="0.001"
                                        v-model="parcel.dimensions[0]"
                                        :invalid="isDimensionMissing(parcel.dimensions[0])"
                                        class="!w-14 !text-xs sm:!text-sm [&_.p-inputnumber-input]:text-center"
                                        size="small"
                                        placeholder="0"
                                        fluid
                                        :locale="locale.locale_iso"
                                        :max-fraction-digits="1"
                                    />
                                    <div class="text-gray-400">x</div>
                                    <InputNumber
                                        :min="0.001"
                                        v-model="parcel.dimensions[1]"
                                        :invalid="isDimensionMissing(parcel.dimensions[1])"
                                        class="!w-14 !text-xs sm:!text-sm [&_.p-inputnumber-input]:text-center"
                                        size="small"
                                        placeholder="0"
                                        fluid
                                        :locale="locale.locale_iso"
                                        :max-fraction-digits="1"
                                    />
                                    <div class="text-gray-400">x</div>
                                    <InputNumber
                                        :min="0.001"
                                        v-model="parcel.dimensions[2]"
                                        :invalid="isDimensionMissing(parcel.dimensions[2])"
                                        class="!w-14 !text-xs sm:!text-sm [&_.p-inputnumber-input]:text-center"
                                        size="small"
                                        placeholder="0"
                                        fluid
                                        :locale="locale.locale_iso"
                                        :max-fraction-digits="1"
                                    />
                                    <!-- <button class="text-gray-600">≡</button> -->

                                    <!-- <Popover>
                                        <template #button="{ open }">
                                            <Button
                                                @click="() => (open ? false : onOpenModalAddService())"
                                                :style="action.style"
                                                :label="action.label"
                                                :icon="action.icon"
                                                :key="`ActionButton${action.label}${action.style}`"
                                                :tooltip="action.tooltip" />
                                        </template>

                                        <template #content="{ close: closed }">
                                            <div class="w-[350px]">

                                            </div>
                                        </template>
                                    </Popover> -->
                                </div>

                                <div class="col-span-1 flex justify-center">
                                    <InputNumber
                                        v-model="parcel.boxes"
                                        :min="1"
                                        :useGrouping="false"
                                        inputClass="!text-xs !w-8 sm:!w-12 sm:!text-sm !py-3 sm:!py-2 !px-1.5 !text-center"
                                        size="small"
                                        placeholder="-"
                                    />
                                </div>

                                <div class="col-span-3 sm:col-span-4 pl-1 sm:pl-0">
                                    <Select
                                        :modelValue="findParcelPreset(parcel.dimensions, parcelPresetsOf(boxStats?.parcel_presets))"
                                        :options="parcelPresetsOf(boxStats?.parcel_presets)"
                                        optionLabel="label"
                                        :placeholder="ctrans('Preset size')"
                                        class="w-20 sm:w-full text-xs sm:text-sm"
                                        @change="(e)=>applyParcelPreset(parcel,e.value)"
                                    />
                                </div>
                                <div v-if="palletTypes.length" class="col-span-12 flex items-center gap-x-2 pt-1 pl-6">
                                <span class="text-xs text-gray-500">{{ ctrans("Pallet") }}</span>
                                <Select
                                :modelValue="parcel.pallet_org_stock_id ?? null"
                                :options="palletTypes"
                                optionLabel="code"
                                optionValue="id"
                                showClear
                                :placeholder="ctrans('Not a pallet')"
                                class="w-40 text-xs sm:text-sm"
                                @update:modelValue="(value) => (parcel.pallet_org_stock_id = value ?? null)"
                                />
                                </div>
                            </div>
                        </TransitionGroup>
                        <div v-else class="text-center text-gray-400">
                            {{ ctrans('No parcels') }}
                        </div>
                    </div>

                    <!-- Repeat for more rows -->
                    <div class=" grid grid-cols-12 mt-2">
                        <div></div>
                        <div @click="() => parcelsCopy.push(newParcel())"
                            class="hover:bg-gray-200 cursor-pointer border border-dashed border-gray-400 col-span-11 text-center py-1.5 text-xs rounded">
                            <FontAwesomeIcon icon="fas fa-plus" class="text-gray-500" fixed-width aria-hidden="true" />
                            {{ ctrans("Add another parcel") }}
                        </div>
                    </div>
                </Fieldset>

                <div v-if="hasMissingDimensions" class="mt-3 text-xs text-red-500">
                    {{ ctrans("Enter length, width and height of every parcel, they are needed to set as packed") }}
                </div>
                <div class="flex justify-end mt-3">
                    <Button :style="'save'" :loading="isLoadingSubmitParcels" :label="'save'" xdisabled="
							!formTrackingNumber.shipping_id || !(formTrackingNumber.shipping_id.api_shipper ? true : formTrackingNumber.tracking_number)
						" full @click="() => onSubmitParcels()" />
                </div>
            </div>
        </Modal>

        <!-- Modal: change trolley -->
    </div>


    <Modal :isOpen="isModalToQueue" @onClose="isModalToQueue = false" width="w-full max-w-lg">
		<div class="mt-1 flex flex-col items-start w-full pr-3 gap-y-1.5">
			<div class="mx-auto font-semibold text-lg">
				{{ ['packing', 'packed'].includes(deliveryNote?.state) ? ctrans("Select packer") : ctrans("Select picker") }} 
			</div>
			<div class="mt-4 flex items-center w-full gap-x-1.5">
				<dd class="flex-1">
					<!-- Label for Picker -->
					<div class="flex justify-between text-sm font-medium py-2">
						{{ ['packing', 'packed'].includes(deliveryNote?.state) ? ctrans("Select packer") : ctrans("Select picker") }} 
                        <Button  v-if="boxStats?.picker?.id != layout?.user?.id" :loading="isLoadingToQueue" :label="ctrans('I will do the picking myself')" type="tertiary" size="xs" @click="()=>{selectedPicker = { id: layout.user.id}, onUpdatePicker()}"></Button>
					</div>
					<PureMultiselectInfiniteScroll
						v-model="selectedPicker"
						required
						:fetchRoute="routes.pickers_list"
						:placeholder="ctrans('Select picker')"
						labelProp="contact_name"
						valueProp="id"
						object
						clearOnBlur
						:loading="isLoading['picker' + selectedPicker?.id]"
						:disabled="
							disable == 'picker_assigned' ||
							disable == 'packing' ||
							disable == 'packed' ||
							disable == 'finalised' ||
							disable == 'settled' ||
                            isLoadingToQueue
						">
						<template #singlelabel="{ value }">
							<div
								class="w-full text-left pl-3 pr-2 text-sm whitespace-nowrap truncate">
								{{ value.contact_name }}
							</div>
						</template>
						<template #option="{ option, isSelected, isPointed }">
							<div class="w-full text-left text-sm whitespace-nowrap truncate">
								{{ option.contact_name }}
							</div>
						</template>
					</PureMultiselectInfiniteScroll>

					<!-- Quick Pickers -->
					<div v-if="quick_pickers && quick_pickers.length > 0" class="mt-3">
						<div class="flex flex-wrap justify-center gap-2">
							<button
								v-for="picker in quick_pickers"
								:key="picker.id"
								@click="()=>{selectedPicker = picker, onUpdatePicker()}"
								class="px-3 py-1.5 text-sm rounded-md border transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-gray-400"
								:class="selectedPicker?.id === picker.id ? 'bg-gray-800 border-gray-800 text-white' : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50'">
								{{ picker.contact_name }}
							</button>
						</div>
					</div>
				</dd>
			</div>
			<div class="w-full mt-2">
				<Button
					@click="onUpdatePicker()"
					:label="
						delivery_note_state === 'queued'
							? ctrans('Change picker')
							: ctrans('Set Picker')
					"
					:iconRight="['fas', 'fa-arrow-right']"
					full
					:loading="isLoadingToQueue"
					:disabled="!selectedPicker"
					v-tooltip="selectedPicker ? '' : ctrans('Select picker before set to queue')">
				</Button>
			</div>
		</div>
	</Modal>
    <Dialog v-model:visible="isModalAddress" modal :header="ctrans('Delivery address')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '92vw' }">
        <PureAddress v-if="addressDraft" v-model="addressDraft" :options="{}" />
        <p v-if="addressError" class="mt-2 text-sm text-red-600">{{ addressError }}</p>
        <div class="mt-4 flex justify-end">
            <Button :label="ctrans('Save')" :loading="isSavingAddress" @click="onSaveAddress" />
        </div>
    </Dialog>
</template>

<style scoped>
.p-toggleswitch {
    --p-toggleswitch-checked-background: #374151;
}
</style>
