<!--
    -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
    -  Github: aqordeon
    -  Created: Mon, 13 September 2024 11:24:07 Bali, Indonesia
    -  Copyright (c) 2024, Vika Aqordi
-->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import type { Table as TableTS } from "@/types/Table"
import Icon from "@/Components/Icon.vue"
import NumberWithButtonSave from "@/Components/NumberWithButtonSave.vue"
import { get, intersection, set } from "lodash-es"
import { routeType } from "@/types/route"
import { ref, onMounted, reactive, inject, onUnmounted, watch, computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowDown, faDebug, faClipboardListCheck, faUndoAlt, faHandHoldingBox, faListOl, faHandPaper, faChair, faBoxCheck, faCheckDouble, faTimes, faHourglassHalf, faBox, faBarcodeRead } from "@fal"
import { faSkull, faStickyNote, faPeopleArrows} from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import axios from "axios"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import Modal from "@/Components/Utils/Modal.vue"
import { RadioButton, Tab } from "primevue";
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue"
import { faAnalytics, faPencil } from "@far"
import MiniDeliveryNote from "@/Components/MiniDeliveryNote.vue"
import { twBreakPoint } from "@/Composables/useWindowSize"
import { DeliveryNoteItem } from "@/types/delivery-note-item"
import { RouteParams } from "@/types/route-params"
import NotesDisplay from "@/Components/NotesDisplay.vue"
import SelectPickingLocation from "../DeliveryNotes/SelectPickingLocation.vue"
import LabelPickingLocation from "../DeliveryNotes/LabelPickingLocation.vue"
import LabelItemsWaitingForWarehouse from "../DeliveryNotes/LabelItemsWaitingForWarehouse.vue"
import LabelItemsWaitingForCrm from "../DeliveryNotes/LabelItemsWaitingForCrm.vue"
import ButtonNotPickedOrWaiting from "../DeliveryNotes/ButtonNotPickedOrWaiting.vue"
import ButtonPutBackIncompleteSets from "@/Components/DeliveryNote/ButtonPutBackIncompleteSets.vue"
import IndivisibleSetIcon from "@/Components/Catalogue/IndivisibleSetIcon.vue"
import { useStringToHex } from "@/Composables/useStringToHex"
import { useIndivisibleSetMismatches } from "@/Composables/useIndivisibleSetMismatches"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import Image from "@common/Components/Image.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"
import { printPdfInBrowser } from "@/Composables/printPdfInBrowser"
import HelpArticles from "@/Components/Utils/HelpArticles.vue"
import ChangePackagingSelect from "@/Components/Warehouse/PickingSessions/ChangePackagingSelect.vue"
import OrgStockHandlingNotes from "@/Components/Warehouse/DeliveryNotes/OrgStockHandlingNotes.vue"
import { faPrint, faRedo, faFileAlt, faBoxOpen, faExclamationCircle, faCloudDownload, faEye, faInfoCircle, faBrowser } from "@fal"

const screenType = inject('screenType', ref('desktop'))

library.add(faSkull, faStickyNote, faArrowDown, faDebug, faClipboardListCheck, faUndoAlt, faHandHoldingBox, faListOl, faHandPaper, faChair, faBoxCheck, faCheckDouble, faTimes, faPeopleArrows, faHourglassHalf, faBox, faPrint, faRedo, faFileAlt, faBoxOpen, faExclamationCircle, faBarcodeRead, faCloudDownload, faEye, faInfoCircle, faBrowser)

// Section: Packaging & leaflet inserts (warehouse)
const changingPackagingId = ref<number | null>(null)
const onChangePackaging = (deliveryNoteId: number, packagingId: number) => {
    router.patch(
        route("grp.models.delivery_note.update_packaging", { deliveryNote: deliveryNoteId }),
        { packaging_id: packagingId },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => changingPackagingId.value = deliveryNoteId,
            onSuccess: () => router.reload({ only: [props.tab] }),
            onFinish: () => changingPackagingId.value = null,
        }
    )
}

const browserPrintingLeafletId = ref<number | null>(null)
const onPrintLeafletInBrowser = async (leaflet: { id: number, state: string }) => {
    try {
        browserPrintingLeafletId.value = leaflet.id
        const response = await axios.post(
            route("grp.models.delivery_note_leaflet.print_in_browser", { deliveryNoteLeaflet: leaflet.id }),
            {},
            { responseType: "blob" }
        )
        printPdfInBrowser(response.data)
        leaflet.state = "printed"
        router.reload({ only: [props.tab] })
    } catch (error: any) {
        const message = error?.response?.data instanceof Blob
            ? JSON.parse(await error.response.data.text())?.message
            : null
        notify({ title: ctrans("Something went wrong"), text: message ?? ctrans("Failed to print insert"), type: "error" })
    } finally {
        browserPrintingLeafletId.value = null
    }
}

const pullingMediaLeafletId = ref<number | null>(null)
const onPullLeafletMedia = (leaflet: { id: number }) => {
    router.patch(
        route("grp.models.delivery_note_leaflet.pull_media", { deliveryNoteLeaflet: leaflet.id }),
        {},
        {
            preserveScroll: true,
            onStart: () => pullingMediaLeafletId.value = leaflet.id,
            onSuccess: () => router.reload({ only: [props.tab] }),
            onFinish: () => pullingMediaLeafletId.value = null,
        }
    )
}

const messagePopover = ref()
const shownLeafletMessage = ref("")
const showLeafletMessage = (event: Event, message: string) => {
    shownLeafletMessage.value = message
    messagePopover.value?.toggle(event)
}

const isLeafletPrinted = (leaflet: { state: string }) => leaflet.state === "printed" || leaflet.state === "included"

const printingLeafletId = ref<number | null>(null)
const onPrintLeaflet = async (leaflet: { id: number, state: string }) => {
    try {
        printingLeafletId.value = leaflet.id
        const response = await axios.post(
            route("grp.models.delivery_note_leaflet.print", { deliveryNoteLeaflet: leaflet.id })
        )
        if (response.data?.state === "error") {
            notify({ title: ctrans("Something went wrong"), text: ctrans("Failed to print insert"), type: "error" })
        } else {
            leaflet.state = "printed"
            notify({ title: ctrans("Sent to printer"), text: ctrans("Insert sent to your printer"), type: "success" })
            router.reload({ only: [props.tab] })
        }
    } catch (error: any) {
        notify({ title: ctrans("Something went wrong"), text: error?.response?.data?.message ?? ctrans("Failed to print insert"), type: "error" })
    } finally {
        printingLeafletId.value = null
    }
}

const printingAllId = ref<number | null>(null)
const onPrintAllLeaflets = (deliveryNoteId: number) => {
    router.post(
        route("grp.models.delivery_note.leaflets.print", { deliveryNote: deliveryNoteId }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => printingAllId.value = deliveryNoteId,
            onSuccess: () => router.reload({ only: [props.tab] }),
            onFinish: () => printingAllId.value = null,
        }
    )
}


const props = defineProps<{
    data: TableTS
    tab?: string
    pickingSession: {
        id: number
        state: string
        [key: string]: any
    }
    allowWaiting?: boolean
    allowPickerSetNotPicked?: boolean
    incompleteSets?: { delivery_note_reference: string, action: any }[]
}>()

const locale = inject("locale", aikuLocaleStructure)

const itemizedRows = () => props.tab === 'itemized' ? Object.values(props.data?.data ?? {}) : []
const { quantityToPutBack, incompleteSetFor } = useIndivisibleSetMismatches(itemizedRows)
const hasIndivisibleSetRows = computed(() => itemizedRows().some((row: any) => row.indivisible_set))
const roundQuantity = (quantity: number) => Math.round(quantity * 100) / 100

const explainPutBack = (transactionId?: number) => {
    const incompleteSet = incompleteSetFor(transactionId)

    return incompleteSet
        ? ctrans(':product is sold only as a complete set. Another part is short, so only :complete of :ordered sets can be sent and the rest of this part has to go back on the shelf.', {
            product: incompleteSet.product.code,
            complete: incompleteSet.completeSets,
            ordered: roundQuantity(incompleteSet.setsOrdered),
        })
        : ''
}

const describePartsToPutBack = (parts: { code: string | null, quantity: number }[]) =>
    parts.map((part) => `${roundQuantity(part.quantity)} × ${part.code}`).join(', ')

const modalDetail = ref(false)


const currentRouteParams = route().params as RouteParams

const waitingItemsUrl = (waitingFor: 'warehouse' | 'crm', shopType?: string, deliveryNoteState?: string) => {
    if (!currentRouteParams.organisation || !currentRouteParams.warehouse || !shopType) {
        return undefined
    }

    const isStillPicking = deliveryNoteState === 'handling'
    const routeName = waitingFor === 'warehouse'
        ? (isStillPicking ? 'grp.org.warehouses.show.dispatching.waiting_items_still_picking.shop' : 'grp.org.warehouses.show.dispatching.waiting_items.shop')
        : (isStillPicking ? 'grp.org.warehouses.show.dispatching.waiting_crm_items_still_picking.shop' : 'grp.org.warehouses.show.dispatching.waiting_crm_items.shop')

    return route(routeName, {
        organisation: currentRouteParams.organisation,
        warehouse: currentRouteParams.warehouse,
        shopType,
    })
}

const orgStockRouteCache = new Map<string, string>()
function showOrgStockRoute(deliveryNoteItem: DeliveryNoteItem) {
    if (!deliveryNoteItem.org_stock_slug) {
        return ''
    }

    if (!orgStockRouteCache.has(deliveryNoteItem.org_stock_slug)) {
        orgStockRouteCache.set(
            deliveryNoteItem.org_stock_slug,
            route(
                "grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show",
                [currentRouteParams.organisation, currentRouteParams.warehouse, deliveryNoteItem.org_stock_slug]
            )
        )
    }

    return orgStockRouteCache.get(deliveryNoteItem.org_stock_slug)!
}

const deliveryNoteRouteCache = new Map<string, string>()
function showDeliveryNoteRoute(deliveryNoteItem: DeliveryNoteItem) {
    if (!deliveryNoteItem.delivery_note_slug) {
        return ''
    }

    if (!deliveryNoteRouteCache.has(deliveryNoteItem.delivery_note_slug)) {
        deliveryNoteRouteCache.set(
            deliveryNoteItem.delivery_note_slug,
            route(
                "grp.org.warehouses.show.dispatching.delivery_notes.show",
                [currentRouteParams.organisation, currentRouteParams.warehouse, deliveryNoteItem.delivery_note_slug]
            )
        )
    }

    return deliveryNoteRouteCache.get(deliveryNoteItem.delivery_note_slug)!
}

const isMounted = ref(false)
onMounted(() => {
    isMounted.value = true
})

const locationRouteCache = new Map<string, string>()
const generateLocationRoute = (location: any) => {
    if (!location.location_slug) {
        return "#"
    }

    if (!locationRouteCache.has(location.location_slug)) {
        locationRouteCache.set(
            location.location_slug,
            route(
                "grp.org.warehouses.show.infrastructure.locations.show",
                [currentRouteParams.organisation, currentRouteParams.warehouse, location.location_slug]
            )
        )
    }

    return locationRouteCache.get(location.location_slug)!
}


// Button: undo pick
const isLoadingUndoPick = reactive({})
const onUndoPick = async (routeTarget: routeType, pallet_stored_item: any, loadingKey: string) => {
    try {
        pallet_stored_item.isLoadingUndo = true
        set(isLoadingUndoPick, loadingKey, true)
        await axios[routeTarget.method || "get"](
            route(routeTarget.name, routeTarget.parameters)
        )
        pallet_stored_item.state = "picking"

    } catch (error) {
        console.error("error A:", error)

    } finally {
        set(isLoadingUndoPick, loadingKey, false)
    }
}

// Section: Modal for a location list
const isModalLocation = ref(false)
const selectedItemValue = ref()
const selectedItemProxy = ref()
const onCloseModal = () => {
    isModalLocation.value = false

    setTimeout(() => {
        selectedItemValue.value = null
    }, 300)
}

// Method: to find the location that Alt ed, fallback is index 0
const selectedLocationCode = reactive({})
const findLocation = (locationsList: { location_code: string }[], locationCode: string) => {
    return locationsList.find(x => x.location_code == locationCode) || locationsList[0]
}

const DeliveryNoteInModal = ref(null)

const onCloseModalDetail = () => {
    modalDetail.value = false
    DeliveryNoteInModal.value = null
    router.reload()
}

const onOpenModalDetail = (deliveryNote) => {
    modalDetail.value = true
    DeliveryNoteInModal.value = deliveryNote
}

const innerWidth = ref(0)
onMounted(() => {
    innerWidth.value = window.innerWidth
})

const GetQuantityToPickFractional = (item) => {
    if(item.delivery_note_shop_type == 'dropshipping'){
        return item.quantity_to_pick_fractional_ds
    }else return item.quantity_to_pick_fractional
}

const GetWaitingWarehouseFractional = (item) => {
    if (item?.delivery_note_shop_type == 'dropshipping') {
        return item?.quantity_waiting_warehouse_fractional_ds
    }
    return null
}

const GetWaitingCrmFractional = (item) => {
    if (item?.delivery_note_shop_type == 'dropshipping') {
        return item?.quantity_waiting_crm_fractional_ds
    }
    return null
}

// Section: Set delivery note item as waiting for warehouse
const dataToSendAsWaiting = ref({
    note: ''
})
const isOpenModalSetAsWaiting = ref(false)
const selectedItemToSetAsWaiting = ref(null)
const isLoadingSetAsWaiting = ref(false)
const isLoadingImage = ref(false)

const onOpenModalSetAsWaiting = (item: any) => {
    selectedItemToSetAsWaiting.value = item
    dataToSendAsWaiting.value.note = item.notes
    isOpenModalSetAsWaiting.value = true
}

const submitItemAsWaiting = () => {
    router.post(
        route('grp.models.delivery_note_item.set_as_waiting_warehouse', {
            deliveryNoteItem: selectedItemToSetAsWaiting.value?.id
        }),
        {
            ...dataToSendAsWaiting.value,
            quantity: Number(selectedItemToSetAsWaiting.value?.quantity_to_pick ?? 0) + Number(selectedItemToSetAsWaiting.value?.quantity_waiting_warehouse || 0)
        },
        {
            preserveScroll: true,
            onStart: () => {
                isLoadingSetAsWaiting.value = true
            },
            onSuccess: () => {
                notify({
                    title: ctrans("Success"),
                    text: ctrans("Successfully set item as waiting"),
                    type: "success"
                })
                dataToSendAsWaiting.value.note = ''
                isOpenModalSetAsWaiting.value = false
            },
            onError: () => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: ctrans("Failed to set item as waiting. Try again"),
                    type: "error"
                })
            },
            onFinish: () => {
                isLoadingSetAsWaiting.value = false
            },
        }
    )
}

const fetchImage = async (deliveryNoteItemId: number) => {
    if (!deliveryNoteItemId) {
        return null
    }

    const response = await axios.get(route('grp.json.fetch_single_delivery_note_item.image', {
        deliveryNoteItem: deliveryNoteItemId,
    }))

    isLoadingImage.value = false

    return response.data ?? null
}

watch(
    () => isOpenModalSetAsWaiting.value,
    async (isOpened) => {
        if (isOpened) {
            isLoadingImage.value = true
            const imageData = await fetchImage(selectedItemToSetAsWaiting.value?.id)
            if (imageData && selectedItemToSetAsWaiting.value) {
                selectedItemToSetAsWaiting.value.org_stock_image_thumbnail = imageData
            }
        }
    }
)

const returnStoredItemsRouteCache = new Map<string, string>()
const showReturnStoredItemsRoute = (item: any) => {
    if (!item?.slug) {
        return "#"
    }

    const cacheKey = `${item?.type}-${item.slug}`
    if (!returnStoredItemsRouteCache.has(cacheKey)) {
        const routeName = item?.type === 'pallet'
            ? "grp.org.warehouses.show.dispatching.pallet-returns.show"
            : "grp.org.warehouses.show.dispatching.pallet-return-with-stored-items.show"

        returnStoredItemsRouteCache.set(
            cacheKey,
            route(routeName, [currentRouteParams.organisation, currentRouteParams.warehouse, item.slug])
        )
    }

    return returnStoredItemsRouteCache.get(cacheKey)!
}

let socketChannel: any = null

const initSocketListener = () => {
    const socketEvent = `grp.${route().params['organisation']}.stock_movement`;

    if (props.pickingSession.state == 'packing_finished') return; // No need initiate listener if packing finished

    socketChannel = window.Echo.private(socketEvent).listen(".stock_update", async (eventData: any) => {

        if (!['handling', 'handling_blocked'].includes(props.pickingSession.state)) return

        const affectedData  = eventData.affected_data;
        let itemToSet       = null;
        let shouldRefetch   = false;

        if (props.tab == 'itemized') {
            itemToSet = props.data.data.find(
                item => item.org_stock_id === affectedData.org_stock_id
            );

            if (!itemToSet) {
                return;
            }

            let locationOrgStock = itemToSet.locations.find(
                item => item.location_id === affectedData.location_id
            )

            const remainingItem =
                parseFloat(itemToSet.quantity_required) -
                (parseFloat(itemToSet.quantity_not_picked ?? 0) +
                parseFloat(itemToSet.quantity_picked ?? 0));

            shouldRefetch = (remainingItem > 0) && (locationOrgStock.quantity != affectedData.new_quantity)
        } else if (props.tab == 'grouped') {
            itemToSet = props.data.data.find(deliveryNote =>
                deliveryNote.items?.some(child => child.org_stock_id === affectedData.org_stock_id)
            );

            if (!itemToSet) {
                return;
            }

            let targetOrgStock = itemToSet.items.find(
                item => item.org_stock_id === affectedData.org_stock_id
            )

            let targetLocationStock = targetOrgStock.locations.find(
                item => item.location_id === affectedData.location_id
            )

            const remainingItem =
                parseFloat(targetOrgStock.quantity_required) -
                (parseFloat(targetOrgStock.quantity_not_picked ?? 0) +
                parseFloat(targetOrgStock.quantity_picked ?? 0));

            shouldRefetch = (remainingItem > 0) && (targetLocationStock.quantity != affectedData.new_quantity)
        }

        if (shouldRefetch && itemToSet) {
            const response = await axios.get(
                route('grp.json.picking_session_item_row', {
                    pickingSession: props.pickingSession.id,
                    tab: props.tab,
                    row_id: itemToSet.id,
                })
            );
            Object.assign(itemToSet, response.data.data);
        }
    })

}

const stopSocketListener = () => {
    if (socketChannel) {
        socketChannel.stopListening(".stock_update");
        window.Echo.leave(`private-grp.${route().params['organisation']}.stock_movement`);
        socketChannel = null;
    }
}

onMounted(() => {
    initSocketListener();
});

onUnmounted(() => {
    stopSocketListener();
})

</script>

<template>
    <Table :resource="data" class="mt-5" rowAlignTop :name="tab" xisUseVMemo
        tableClass="max-lg:min-w-[max(100%,64rem)]"
        withScrollArrows
        :rowColorFunction="(row) => quantityToPutBack(row.id) > 0 ? '!bg-red-50' : ''">
        <template #before-table>
            <div v-if="tab === 'itemized' && incompleteSets?.length" class="mx-3 mb-3 space-y-2 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <div v-for="incompleteSet in incompleteSets" :key="incompleteSet.delivery_note_reference" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <div class="flex items-start gap-x-2">
                        <FontAwesomeIcon :icon="faExclamationCircle" class="mt-0.5 text-amber-600" fixed-width aria-hidden="true" />
                        <span>
                            <span class="font-semibold">{{ incompleteSet.delivery_note_reference }}</span>:
                            {{ ctrans('a set sold only complete has a part that was not found. Put back :parts, then confirm.', { parts: describePartsToPutBack(incompleteSet.action.parts) }) }}
                        </span>
                    </div>
                    <ButtonPutBackIncompleteSets :action="incompleteSet.action" size="sm" />
                </div>
            </div>
        </template>

        <!-- Column: state -->
        <template #cell(state)="{ item }">
            <Icon :data="item.state_icon" />
        </template>

        <template #cell(delivery_note_state)="{ item }">
            <Icon :data="item.delivery_note_state_icon" />
        </template>

        <template #cell(org_stock_code)="{ item }">
            <span v-if="hasIndivisibleSetRows" class="mr-1 inline-flex w-5 justify-center align-middle">
                <IndivisibleSetIcon
                    v-if="item.indivisible_set"
                    :set="item.indivisible_set"
                    :color="useStringToHex(item.indivisible_set.product.code)" />
            </span>
            <Link :href="showOrgStockRoute(item)" class="secondaryLink">
            {{ item.org_stock_code }}
            </Link>
            <FontAwesomeIcon
                v-if="item.barcode"
                v-tooltip="item.barcode"
                :icon="faBarcodeRead"
                class="ml-1 text-gray-500"
                fixed-width
                aria-hidden="true" />
            <div v-if="quantityToPutBack(item.id) > 0" class="mt-1 inline-flex items-center gap-x-1 whitespace-nowrap text-xs font-semibold text-red-600" :class="hasIndivisibleSetRows ? 'ml-6' : ''">
                {{ ctrans('Put back :quantity', { quantity: roundQuantity(quantityToPutBack(item.id)) }) }}
                <FontAwesomeIcon
                    v-tooltip="explainPutBack(item.indivisible_set?.transaction_id)"
                    icon="fal fa-info-circle"
                    class="cursor-help text-red-400"
                    fixed-width
                    aria-hidden="true" />
            </div>
        </template>

        <template #cell(org_stock_name)="{ item: deliveryNoteItem }">
            <div>{{ deliveryNoteItem.org_stock_name }} <span class="italic opacity-80">{{deliveryNoteItem.packed_in_message}}</span>
                <span v-if="deliveryNoteItem.replacement_reason_label" class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800">{{ deliveryNoteItem.replacement_reason_label }}</span>
            </div>
            <OrgStockHandlingNotes :noteToPickers="deliveryNoteItem.note_to_pickers" :noteToPackers="deliveryNoteItem.note_to_packers" />
            <div class="mb-2">
                <!-- Helper to make the row's height consistent -->
            </div>
        </template>

        <template #cell(delivery_note_reference)="{ item }">
            <div class="flex gap-2 flex-wrap items-center">
                <Link :href="showDeliveryNoteRoute(item)" class="primaryLink">
                {{ item?.delivery_note_reference }}
                </Link>
                <FontAwesomeIcon v-if="item.delivery_note_is_premium_dispatch" v-tooltip="ctrans('Priority dispatch')" icon="fas fa-star" class="text-yellow-500 animate-bounce" fixed-width aria-hidden="true" />
                <FontAwesomeIcon v-if="item.delivery_note_has_extra_packing" v-tooltip="ctrans('Extra packing')" icon="fas fa-box-heart" class="text-yellow-500 animate-bounce" fixed-width aria-hidden="true" />
                <FontAwesomeIcon v-if="item.delivery_note_is_for_collection" v-tooltip="ctrans('For Collection')" icon="fas fa-people-arrows" class="text-purple-500 animate-bounce" fixed-width aria-hidden="true" />
                <NotesDisplay reference-field="delivery_note_reference" :item="item" :note-fields="{
                    shipping: 'delivery_note_shipping_notes',
                    customer: 'delivery_note_customer_notes',
                    warehouse: 'delivery_note_private_warehouse_note',
                    public: 'delivery_note_public_notes'
                }" />
            </div>
            <div
                v-if="item.delivery_note_private_warehouse_note?.trim()"
                class="mt-1 max-w-64 whitespace-pre-line break-words line-clamp-[10] rounded-md border border-amber-300 bg-amber-50 px-2 py-1 text-sm text-gray-800">{{ item.delivery_note_private_warehouse_note.trim() }}</div>
        </template>

        <template #cell(reference)="{ item }">
            <Link :href="showReturnStoredItemsRoute(item)" class="primaryLink">
                {{ item?.reference }}
            </Link>
        </template>


        <!-- Column: Quantity Required -->
        <template #cell(quantity_required)="{ item }">
            <span v-tooltip="item.quantity_required">
                <FractionDisplay v-if="item.quantity_required_fractional"
                    :fractionData="item.quantity_required_fractional" />
                <span v-else>{{ item.quantity_required }}</span>

            </span>

            <template v-if="pickingSession.state === 'handling'">
                <span v-if="item.quantity_to_pick > 0" class="whitespace-nowrap space-x-2">
                    <ButtonNotPickedOrWaiting
                        :item="item"
                        :allowWaiting="allowWaiting"
                        :allowPickerSetNotPicked="allowPickerSetNotPicked"
                        :fractionData="GetQuantityToPickFractional(item)"
                        size="xs"
                        @setAsWaiting="onOpenModalSetAsWaiting"
                    />
                </span>

                <div v-else v-tooltip="ctrans('Quantity not gonna be picked')" class="text-red-500 w-fit ml-auto">
                    <FontAwesomeIcon icon="fas fa-skull" class="" fixed-width aria-hidden="true" />
                    {{ item.quantity_not_picked }}
                </div>
            </template>

        </template>

        <template #cell(quantity_picked)="{ item: item, proxyItem }">
            <FractionDisplay v-if="item.quantity_picked_fractional" :fractionData="item.quantity_picked_fractional" />
            <span v-else>{{ item.quantity_picked }}</span>
        </template>


        <template #cell(quantity_to_pick)="{ item: item }">
            {{ item.quantity_to_pick }}
        </template>


        <!-- Column: Pickings -->
        <template #cell(pickings)="{ item }">
            <div v-if="item.pickings?.length" class="space-y-1">
                <div v-for="picking in item.pickings" :key="picking.id" class="flex gap-x-2 w-fit">
                    <div v-if="picking.type === 'pick'" class="flex gap-x-2 items-center">
                        <Link :href="generateLocationRoute(picking)" class="secondaryLink">
                        {{ picking.location_code }}
                        </Link>

                        <div v-tooltip="ctrans('Total picked quantity in this location')"
                            class="text-gray-500 whitespace-nowrap">
                            <FontAwesomeIcon icon="fal fa-hand-holding-box" class="mr text-gray-500" fixed-width
                                aria-hidden="true" />
                            <FractionDisplay v-if="picking.quantity_picked_fractional"
                                :fractionData="picking.quantity_picked_fractional" />
                            <span v-else>
                                {{ picking.quantity_picked }}
                            </span>
                        </div>
                    </div>

                    <div v-if="picking.type === 'not-pick'" v-tooltip="ctrans('Quantity not gonna be picked')"
                        class="text-red-500 w-fit mr-auto whitespace-nowrap">
                        <FontAwesomeIcon icon="fas fa-skull" class="" fixed-width aria-hidden="true" />
                        <FractionDisplay v-if="picking.quantity_picked_fractional"
                            :fractionData="picking.quantity_picked_fractional" />
                        <span v-else>
                            {{ picking.quantity_picked }}
                        </span>
                    </div>

                    <!-- Button: Undo -->
                    <ButtonWithLink v-if="!item.is_packed && pickingSession.state == 'handling'"
                        v-tooltip="ctrans('Undo')"
                        type="negative"
                        :size="twBreakPoint().includes('lg') ? 'xxs' : 'sm'"
                        icon="fal fa-undo-alt"
                        :routeTarget="picking.undo_picking_route"
                        :bindToLink="{ preserveScroll: true }"
                        @click="onUndoPick(picking.undo_picking_route, item, `undo-pick-${picking.id}`)"
                        :loading="get(isLoadingUndoPick, `undo-pick-${picking.id}`, false)"
                    />
                </div>

            </div>

            <div v-else class="text-xs text-gray-400 italic">
                {{ ctrans("No item picked yet") }}
            </div>
        </template>

        <template #cell(items)="{ item: itemValue, proxyItem }">
            <div v-if="itemValue.items.length" v-for="(deliveryItem, index) in itemValue.items"
                :key="deliveryItem.id || index" class="space-y-2 border-b border-gray-100 py-1.5 last:border-0">

                <div class="flex justify-between items-center gap-x-3">
                    <div class="space-x-1">
                        <span v-if="itemValue.items.some((groupItem) => groupItem.indivisible_set)" class="inline-flex w-5 justify-center align-middle">
                            <IndivisibleSetIcon
                                v-if="deliveryItem.indivisible_set"
                                :set="deliveryItem.indivisible_set"
                                :color="useStringToHex(deliveryItem.indivisible_set.product.code)" />
                        </span>
                        <Link :href="showOrgStockRoute(deliveryItem)" class="secondaryLink">
                        {{ deliveryItem.org_stock_code }}
                        </Link>
                        <span class="opacity-70">
                            {{ deliveryItem.org_stock_name}}
                            <span class="italic">{{ deliveryItem.packed_in_message}}</span>
                            <FontAwesomeIcon
                                v-if="deliveryItem.barcode"
                                v-tooltip="deliveryItem.barcode"
                                :icon="faBarcodeRead"
                                class="ml-2 text-gray-500"
                                fixed-width
                                aria-hidden="true" />
                        </span>
                        
                    </div>

                    <template v-if="deliveryItem.quantity_to_pick > 0 && deliveryItem.state == 'handling'">
                        <div v-if="findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null))"
                            class="rounded p-1 flex flex-col justify-between gap-x-6 items-center">
                            <div class="xmb-3 w-full flex justify-between gap-x-6 items-center">
                                <!-- Section: Locations -->
                                <LabelPickingLocation
                                    :locations="deliveryItem.locations"
                                    :selectedOrgStockId="get(selectedLocationCode, [deliveryItem.id], null)"
                                    :warehouseArea="deliveryItem.warehouse_area"
                                    @openLocationModal="() => { isModalLocation = true; selectedItemValue = deliveryItem; selectedItemProxy = proxyItem; }"
                                />

                                <!-- Quantity Picker -->
                                <div class="flex items-center flex-nowrap gap-x-2">
                                    <NumberWithButtonSave
                                        v-if="!deliveryItem.is_handled && findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).quantity > 0"
                                        :key="findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).location_code"
                                        noUndoButton
                                        @onError="(error: any) => proxyItem.errors = Object.values(error || {})"
                                        :modelValue="findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).quantity_picked"
                                        @update:modelValue="() => proxyItem.errors ? proxyItem.errors = null : undefined"
                                        saveOnForm
                                        :routeSubmit="{
                                            name: deliveryItem.upsert_picking_route.name,
                                            parameters: deliveryItem.upsert_picking_route.parameters
                                        }"
                                        :bindToTarget="{
                                            step: 1,
                                            min: 0,
                                            max: Math.min(
                                                findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).quantity,
                                                deliveryItem.quantity_required,
                                                deliveryItem.quantity_to_pick + findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).quantity_picked
                                            )
                                        }"
                                        :additionalData="{
                                            location_org_stock_id: findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).id,
                                            picking_id: deliveryItem.pickings.find(p => p.location_id === findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).location_id)?.id
                                        }"
                                        autoSave xxisWithRefreshModel
                                        :readonly="deliveryItem.is_handled || deliveryItem.quantity_required === deliveryItem.quantity_picked">
                                        <template #save="{ isProcessing }">
                                            <ButtonWithLink
                                                v-tooltip="ctrans('Pick all required quantity in this location')"
                                                icon="fal fa-clipboard-list-check"
                                                :disabled="deliveryItem.is_handled || deliveryItem.quantity_required === deliveryItem.quantity_picked"
                                                size="xs" type="secondary"
                                                :loading="isProcessing"
                                                :routeTarget="deliveryItem.picking_all_route"
                                                :bind-to-link="{
                                                    preserveScroll: true,
                                                    preserveState: true
                                                }"
                                                :body="{
                                                    location_org_stock_id: findLocation(deliveryItem.locations, get(selectedLocationCode, [deliveryItem.id], null)).id
                                                }"
                                                isWithError
                                            >
                                                <template #label>
                                                    <FractionDisplay v-if="GetQuantityToPickFractional(deliveryItem)"
                                                        :fractionData="GetQuantityToPickFractional(deliveryItem)" />
                                                    <span v-else>{{ locale.number(deliveryItem.quantity_to_pick ?? 0)
                                                        }}</span>
                                                </template>
                                            </ButtonWithLink>
                                        </template>
                                    </NumberWithButtonSave>

                                    <!-- Button: Not Picked || Set as Waiting -->
                                    <ButtonNotPickedOrWaiting
                                        :item="deliveryItem"
                                        :allowWaiting="allowWaiting"
                                        :allowPickerSetNotPicked="allowPickerSetNotPicked"
                                        :fractionData="GetQuantityToPickFractional(deliveryItem)"
                                        size="xs"
                                        @setAsWaiting="onOpenModalSetAsWaiting"
                                    />
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Section: items are waiting -->
                    <div v-if="Number(deliveryItem.quantity_waiting_warehouse) > 0 || Number(deliveryItem.quantity_waiting_crm) > 0" class="my-1 flex items-center gap-x-2">
                        <LabelItemsWaitingForWarehouse
                            v-if="Number(deliveryItem.quantity_waiting_warehouse) > 0"
                            :qty_waiting_warehouse="Number(deliveryItem.quantity_waiting_warehouse)"
                            :fractionData="GetWaitingWarehouseFractional(deliveryItem)"
                            :href="waitingItemsUrl('warehouse', deliveryItem.delivery_note_shop_type, itemValue.delivery_note_state)"
                        />
                        <ButtonWithLink
                            v-if="Number(deliveryItem.quantity_waiting_warehouse) > 0 && (pickingSession.state == 'handling' || pickingSession.state == 'handling_blocked')"
                            v-tooltip="ctrans('Reset :qtyWaiting waiting items for warehouse', { qtyWaiting: Number(deliveryItem.quantity_waiting_warehouse).toString() })"
                            type="negative"
                            size="xxs"
                            icon="fal fa-undo-alt"
                            :routeTarget="{
                                name: 'grp.models.delivery_note_item.undo_set_as_waiting_warehouse',
                                parameters: { deliveryNoteItem: deliveryItem.id },
                                method: 'post'
                            }"
                            :bindToLink="{ preserveScroll: true }"
                        />
                        <LabelItemsWaitingForCrm
                            v-if="Number(deliveryItem.quantity_waiting_crm) > 0"
                            :qty_waiting_crm="Number(deliveryItem.quantity_waiting_crm)"
                            :fractionData="GetWaitingCrmFractional(deliveryItem)"
                            :href="waitingItemsUrl('crm', deliveryItem.delivery_note_shop_type, itemValue.delivery_note_state)"
                        />
                    </div>

                    <Button
                        v-if="
                            (pickingSession.state === 'picking_finished' || (pickingSession.state === 'handling_blocked'))
                            && ['handling', 'picked'].includes(deliveryItem.delivery_note_state)
                            && !deliveryItem.delivery_note_has_waiting_items
                        "
                        type="save"
                        :label="ctrans('Set as packed')"
                        size="sm"
                        @click="onOpenModalDetail(deliveryItem)"
                    />

                    <div v-if="deliveryItem.pickings?.length && ['handling', 'picked'].includes(deliveryItem.state)" class="space-y-1">
                        <div v-for="picking in deliveryItem.pickings" :key="picking.id" class="flex gap-x-2 w-fit">
                            <div v-if="picking.type === 'pick'" class="flex gap-x-2 items-center">
                                <Link :href="generateLocationRoute(picking)" class="secondaryLink">
                                {{ picking.location_code }}
                                </Link>

                                <div v-tooltip="ctrans('Total picked quantity in this location')"
                                    class="text-gray-500 whitespace-nowrap">
                                    <FontAwesomeIcon icon="fal fa-hand-holding-box" class="mr text-gray-500" fixed-width
                                        aria-hidden="true" />
                                    <FractionDisplay v-if="picking.quantity_picked_fractional"
                                        :fractionData="picking.quantity_picked_fractional" />
                                    <span v-else>
                                        {{ picking.quantity_picked }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="picking.type === 'not-pick'" v-tooltip="ctrans('Quantity not gonna be picked')"
                                class="text-red-500 w-fit mr-auto">
                                <FontAwesomeIcon icon="fas fa-skull" class="" fixed-width aria-hidden="true" />
                                <FractionDisplay v-if="picking.quantity_picked_fractional"
                                    :fractionData="picking.quantity_picked_fractional" />
                                <span v-else>
                                    {{ picking.quantity_picked }}
                                </span>
                            </div>

                            <ButtonWithLink
                                v-if="!deliveryItem.is_packed && ['handling', 'picked'].includes(deliveryItem.state)"
                                v-tooltip="ctrans('Undo')"
                                type="negative"
                                size="xxs"
                                icon="fal fa-undo-alt"
                                :routeTarget="picking.undo_picking_route"
                                :bindToLink="{ preserveScroll: true }"
                                @click="onUndoPick(picking.undo_picking_route, deliveryItem, `undo-pick-${picking.id}`)"
                                :loading="get(isLoadingUndoPick, `undo-pick-${picking.id}`, false)"
                            />
                        </div>

                    </div>

                </div>
            </div>

            <div v-else>
                <div class="text-xs text-gray-400 italic">{{ ctrans("No items") }}</div>
            </div>

        </template>


        <!-- Column: actions -->
        <template #cell(picking_position)="{ item: itemValue, proxyItem }">
            <!-- Section: items are waiting for warehouse -->
            <div v-if="Number(itemValue.quantity_waiting_warehouse) > 0" class="mb-1 w-fit ml-auto flex items-center gap-x-2">
                <LabelItemsWaitingForWarehouse
                    :qty_waiting_warehouse="Number(itemValue.quantity_waiting_warehouse)"
                    :fractionData="GetWaitingWarehouseFractional(itemValue)"
                    :href="waitingItemsUrl('warehouse', itemValue.delivery_note_shop_type, itemValue.delivery_note_state)"
                />
                <ButtonWithLink
                    v-if="pickingSession.state == 'handling'"
                    v-tooltip="ctrans('Reset :qtyWaiting waiting items for warehouse', { qtyWaiting: Number(itemValue.quantity_waiting_warehouse).toString() })"
                    type="negative"
                    size="xxs"
                    icon="fal fa-undo-alt"
                    :routeTarget="{
                        name: 'grp.models.delivery_note_item.undo_set_as_waiting_warehouse',
                        parameters: { deliveryNoteItem: itemValue.id },
                        method: 'post'
                    }"
                    :bindToLink="{ preserveScroll: true }"
                />
            </div>

            <!-- Section: items are waiting for CRM -->
            <div v-if="Number(itemValue.quantity_waiting_crm) > 0" class="mb-1 w-fit ml-auto">
                <LabelItemsWaitingForCrm
                    :qty_waiting_crm="Number(itemValue.quantity_waiting_crm)"
                    :fractionData="GetWaitingCrmFractional(itemValue)"
                    :href="waitingItemsUrl('crm', itemValue.delivery_note_shop_type, itemValue.delivery_note_state)"
                />
            </div>

            <div v-if="itemValue.quantity_to_pick > 0 && pickingSession.state == 'handling'">
                <div v-if="findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null))"
                    class="rounded xp-1 flex flex-col justify-between gap-x-6 items-center even:bg-black/5">
                    <!-- Action: decrease and increase quantity -->
                    <div class="xmb-3 w-full flex justify-between gap-x-6 items-center">
                        <!-- Section: Location list and their stocks -->
                        <LabelPickingLocation
                            :locations="itemValue.locations"
                            :selectedOrgStockId="get(selectedLocationCode, [itemValue.id], null)"
                            :warehouseArea="itemValue.warehouse_area"
                            @openLocationModal="() => { isModalLocation = true; selectedItemValue = itemValue; selectedItemProxy = proxyItem; }"
                        />

                        <div>
                            <div class="flex items-center flex-nowrap gap-x-2">
                                <NumberWithButtonSave
                                    v-if="!itemValue.is_handled && findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).quantity > 0"
                                    :key="findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).location_code" noUndoButton
                                    @onError="(error: any) => {
                                        proxyItem.errors = Object.values(error || {})
                                    }"
                                    :modelValue="findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).quantity_picked"
                                    @update:modelValue="() => proxyItem.errors ? proxyItem.errors = null : undefined"
                                    saveOnForm
                                    :routeSubmit="{
                                        name: itemValue.upsert_picking_route.name,
                                        parameters: itemValue.upsert_picking_route.parameters,
                                    }" :bindToTarget="{
                                        class: proxyItem.errors?.length ? 'errorShake' : undefined,
                                        step: 1,
                                        min: 0,
                                        max: Math.min(findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).quantity, itemValue.quantity_required, (itemValue.quantity_to_pick + findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).quantity_picked))
                                    }" :additionalData="{
                                        location_org_stock_id: findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).id,
                                        picking_id: itemValue.pickings.find(picking => picking.location_id == findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).location_id)?.id,
                                    }" autoSave xxisWithRefreshModel
                                    :readonly="itemValue.is_handled || itemValue.quantity_required == itemValue.quantity_picked">
                                    <template #save="{ isProcessing, isDirty, onSaveViaForm }">
                                        <div class="hidden lg:flex gap-x-8 w-fit">
                                            <ButtonWithLink
                                                v-tooltip="ctrans('Pick all required quantity in this location')"
                                                icon="fal fa-clipboard-list-check"
                                                :disabled="itemValue.is_handled || itemValue.quantity_required == itemValue.quantity_picked"
                                                size="xs" type="secondary"
                                                :loading="isProcessing"
                                                class="py-0"
                                                :routeTarget="itemValue.picking_all_route"
                                                :bind-to-link="{
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                }"
                                                :body="{
                                                    location_org_stock_id: findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).id
                                                }"
                                                isWithError>
                                                <template #label>
                                                    <div>
                                                        <FractionDisplay v-if="GetQuantityToPickFractional(itemValue)"
                                                            :fractionData="GetQuantityToPickFractional(itemValue)" />
                                                        <span v-else>{{ locale.number(itemValue.quantity_to_pick ?? 0)
                                                            }}</span>
                                                    </div>
                                                </template>
                                            </ButtonWithLink>
                                        </div>
                                        <div class="lg:hidden space-y-1">
                                            <ButtonWithLink
                                                v-tooltip="ctrans('Pick all required quantity in this location')"
                                                icon="fal fa-clipboard-list-check"
                                                :disabled="itemValue.is_handled || itemValue.quantity_required == itemValue.quantity_picked"
                                                type="secondary"
                                                :loading="isProcessing"
                                                class="py-0"
                                                :routeTarget="itemValue.picking_all_route"
                                                :bind-to-link="{
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                }"
                                                :body="{
                                                    location_org_stock_id: findLocation(itemValue.locations, get(selectedLocationCode, [itemValue.id], null)).id
                                                }"
                                                isWithError
                                                full
                                            >
                                                <template #label>
                                                    <div>
                                                        <FractionDisplay v-if="GetQuantityToPickFractional(itemValue)"
                                                            :fractionData="GetQuantityToPickFractional(itemValue)" />
                                                        <span v-else>{{ locale.number(itemValue.quantity_to_pick ?? 0)
                                                            }}</span>
                                                    </div>
                                                </template>
                                            </ButtonWithLink>
                                        </div>
                                    </template>
                                </NumberWithButtonSave>

                                <div class="md:hidden">
                                    <ButtonNotPickedOrWaiting
                                        :item="itemValue"
                                        :allowWaiting="allowWaiting"
                                        :allowPickerSetNotPicked="allowPickerSetNotPicked"
                                        :fractionData="GetQuantityToPickFractional(itemValue)"
                                        size="lg"
                                        @setAsWaiting="onOpenModalSetAsWaiting"
                                    />
                                </div>
                                <div class="hidden md:block">
                                    <ButtonNotPickedOrWaiting
                                        :item="itemValue"
                                        :allowWaiting="allowWaiting"
                                        :allowPickerSetNotPicked="allowPickerSetNotPicked"
                                        :fractionData="GetQuantityToPickFractional(itemValue)"
                                        @setAsWaiting="onOpenModalSetAsWaiting"
                                    />
                                </div>
                            </div>

                            <!-- Section: Errors list -->
                            <div v-if="proxyItem.errors?.length">
                                <p v-for="error in proxyItem.errors" class="text-xs text-red-500 italic">
                                    *{{ error }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="!itemValue.locations.every(location => { return location.quantity > 0 })" class="">
                </div>
            </div>

            <div v-else-if="pickingSession.state == 'handling'">
                <ButtonWithLink v-if="!itemValue.is_handled"
                    type="negative"
                    v-tooltip="ctrans('Set as not picked')"
                    icon="fal fa-debug"
                    :size="innerWidth > 768 ? undefined : 'lg'"
                    :routeTarget="itemValue.not_picking_route"
                    :bindToLink="{ preserveScroll: true }"
                />
            </div>

            <ButtonPutBackIncompleteSets
                v-if="itemValue.put_back_incomplete_sets"
                :action="itemValue.put_back_incomplete_sets"
                size="sm" />

            <Button
                v-else-if="
                    (pickingSession.state === 'picking_finished' || (pickingSession.state === 'handling_blocked'))
                    && (
                        itemValue.delivery_note_state === 'handling'
                        || itemValue.delivery_note_state === 'picked'
                        || itemValue.delivery_note_state === 'packing'
                    )
                    && !itemValue.delivery_note_has_waiting_items
                    "
                type="save"
                :label="ctrans('Set as packed')"
                size="sm"
                @click="onOpenModalDetail(itemValue)"
            />
            <div v-else-if="itemValue.delivery_note_state === 'dispatched'" class="italic text-xs opacity-60">
                {{ ctrans("Nothing to do. Delivery was dispatched.") }}
            </div>


            <Button
                v-if="itemValue.delivery_note_state == 'packed'"
                :icon="faPencil"
                :label="ctrans('Edit Detail')"
                type="tertiary"
                size="sm"
                @click="onOpenModalDetail(itemValue)"
            />
            <div>
                <!-- Empty div to avoid print unexpected from BE -->
            </div>
        </template>

        <!-- Column: Packaging -->
        <template #cell(packaging)="{ item }">
            <div v-if="item.packaging || item.packaging_options?.length" class="min-w-[190px]">
                <div class="flex items-center gap-2 text-sm">
                    <FontAwesomeIcon :icon="['fal', 'box-open']" class="text-gray-400" fixed-width aria-hidden="true" />
                    <span v-if="item.packaging" class="font-medium">{{ item.packaging.name }}</span>
                    <span v-else class="text-gray-400 italic">{{ ctrans('No packaging') }}</span>
                </div>
                <div v-if="item.packaging?.dimensions" class="text-xs text-gray-400 pl-6">{{ item.packaging.dimensions }}</div>
                <ChangePackagingSelect
                    v-if="item.packaging_options?.length && ['handling', 'picked'].includes(item.delivery_note_state)"
                    class="mt-1"
                    :options="item.packaging_options"
                    :selectedId="item.packaging?.id ?? null"
                    :loading="changingPackagingId === item.delivery_note_id"
                    @change="(packagingId) => onChangePackaging(item.delivery_note_id, packagingId)"
                />
            </div>
            <span v-else class="text-gray-400">-</span>
        </template>

        <!-- Column: Inserts to print -->
        <template #cell(leaflets)="{ item }">
            <div v-if="item.leaflets?.length" class="space-y-1 min-w-[210px]">
                <div v-for="leaflet in item.leaflets" :key="leaflet.id" class="flex items-center gap-2 text-sm">
                    <FontAwesomeIcon :icon="['fal', 'file-alt']" class="text-gray-500" fixed-width aria-hidden="true" />
                    <span class="flex-1 truncate">{{ leaflet.name }}</span>
                    <span class="text-xs text-gray-400">x{{ leaflet.copies }}</span>
                    <button
                        v-if="leaflet.type === 'personalised_message' && leaflet.message"
                        type="button"
                        class="p-1 text-gray-400 hover:text-gray-600"
                        v-tooltip="ctrans('View message')"
                        @click="showLeafletMessage($event, leaflet.message)"
                    >
                        <FontAwesomeIcon :icon="['fal', 'eye']" fixed-width aria-hidden="true" />
                    </button>
                    <button
                        v-if="leaflet.has_media || leaflet.message"
                        type="button"
                        class="p-1 text-gray-400 hover:text-gray-600 disabled:text-gray-300"
                        :disabled="browserPrintingLeafletId === leaflet.id"
                        v-tooltip="ctrans('Print from this browser (the paper set on this computer, no PrintNode)')"
                        @click="onPrintLeafletInBrowser(leaflet)"
                    >
                        <FontAwesomeIcon :icon="['fal', 'browser']" fixed-width aria-hidden="true" />
                    </button>
                    <button
                        v-if="leaflet.has_media"
                        type="button"
                        class="p-1 disabled:text-gray-300"
                        :class="isLeafletPrinted(leaflet) ? 'text-gray-400 hover:text-gray-600' : 'text-orange-500 hover:text-orange-600'"
                        :disabled="printingLeafletId === leaflet.id"
                        v-tooltip="isLeafletPrinted(leaflet) ? ctrans('Reprint') : ctrans('Print')"
                        @click="onPrintLeaflet(leaflet)"
                    >
                        <FontAwesomeIcon :icon="['fal', isLeafletPrinted(leaflet) ? 'redo' : 'print']" fixed-width aria-hidden="true" />
                    </button>

                    <button
                        v-else-if="leaflet.can_pull_media"
                        type="button"
                        class="p-1 text-blue-500 hover:text-blue-600 disabled:text-gray-300"
                        :disabled="pullingMediaLeafletId === leaflet.id"
                        v-tooltip="ctrans('The customer uploaded a file after this order — take it')"
                        @click="onPullLeafletMedia(leaflet)"
                    >
                        <FontAwesomeIcon :icon="['fal', 'cloud-download']" fixed-width aria-hidden="true" />
                    </button>
                    <FontAwesomeIcon
                        v-else
                        :icon="['fal', 'exclamation-circle']"
                        class="text-amber-500"
                        v-tooltip="ctrans('No file uploaded')"
                        fixed-width
                        aria-hidden="true"
                    />
                </div>
            </div>
            <span v-else class="text-gray-400 italic text-sm">{{ ctrans('No inserts to print') }}</span>
        </template>

        <!-- Column: Print all inserts -->
        <template #cell(print_status)="{ item }">
            <div v-if="item.print_status?.total > 0" class="space-y-1 min-w-[150px]">
                <Button
                    type="tertiary"
                    size="xs"
                    icon="fal fa-print"
                    :label="ctrans('Print all (:n)', { n: item.print_status.total })"
                    :loading="printingAllId === item.delivery_note_id"
                    @click="onPrintAllLeaflets(item.delivery_note_id)"
                />
                <div class="text-xs">
                    <span class="text-gray-500">{{ ctrans('Print status') }}: </span>
                    <span
                        class="inline-flex rounded-full px-2 py-0.5 font-medium"
                        :class="item.print_status.all_printed ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'"
                    >
                        {{ item.print_status.label }}
                    </span>
                </div>
            </div>
            <span v-else class="text-gray-400">—</span>
        </template>
    </Table>

    <!-- Modal: Location list (PrimeVue Dialog so the nested Stock Management dialog doesn't fight a Headless UI focus trap) -->
    <Dialog
        v-model:visible="isModalLocation"
        modal
        :draggable="false"
        :dismissableMask="screenType === 'desktop'"
        :style="{ width: '42rem' }"
        :breakpoints="{ '1280px': '65vw', '992px': '80vw', '768px': '90vw', '576px': '95vw' }"
        :contentStyle="{ maxHeight: '80vh', overflow: 'auto' }"
        @hide="onCloseModal"
        :header="ctrans('Location list for :itemCode', { itemCode: selectedItemValue?.org_stock_code ?? '' })"
    >
        <SelectPickingLocation
            :item="selectedItemValue"
            :selectedLocationCode="get(selectedLocationCode, [selectedItemValue?.id], null)"
            @select="(code) => { set(selectedLocationCode, [selectedItemValue?.id], code); isModalLocation = false; }"
        />
    </Dialog>

    <Modal :isOpen="modalDetail" @onClose="() => onCloseModalDetail()" width="w-full max-w-4xl" closeButton>
        <MiniDeliveryNote :deliveryNote="DeliveryNoteInModal"
                          @SuccsesUpdateState="() => { onCloseModalDetail() }" />
    </Modal>

    <!-- Modal: Set item as Waiting -->
    <Modal :isOpen="isOpenModalSetAsWaiting" width="w-full max-w-lg" @close="isOpenModalSetAsWaiting = false">
        <div class="font-semibold text-center text-2xl mb-8">
            {{ ctrans("Set item as waiting") }}
        </div>

        <div class="flex items-center gap-4 mb-2">
            <div
                class="shrink-0 size-16 rounded-lg overflow-hidden bg-gray-100 border border-gray-200 flex items-center justify-center"
                :class="[selectedItemToSetAsWaiting?.org_stock_image_thumbnail ? '' : 'grid']"
            >
                <Image
                    v-if="selectedItemToSetAsWaiting?.org_stock_image_thumbnail"
                    :src="selectedItemToSetAsWaiting.org_stock_image_thumbnail"
                    :alt="selectedItemToSetAsWaiting.org_stock_name"
                />
                <FontAwesomeIcon
                    v-else
                    icon="fal fa-box"
                    class="text-2xl text-gray-400"
                    fixed-width aria-hidden="true"
                />
                <LoadingIcon v-if="isLoadingImage" class="text-xs justify-self-center" />
            </div>

            <div class="min-w-0">
                <div class="text-xl leading-tight">
                    {{ selectedItemToSetAsWaiting?.org_stock_name ?? '-' }}
                </div>
                <div class="text-sm opacity-75 italic">
                    {{ selectedItemToSetAsWaiting?.org_stock_code }}
                </div>
            </div>
        </div>

        <!-- Section: Quantity badge -->
        <div class="flex items-center gap-2 mb-6 p-3 rounded-lg bg-amber-50 border border-amber-200">
            <FontAwesomeIcon icon="fal fa-hourglass-half" class="text-amber-500" fixed-width aria-hidden="true" />
            <span class="text-sm text-amber-700">
                {{ ctrans('Quantity to set as waiting') }}:
            </span>
            <span class="font-bold text-amber-800">
                <FractionDisplay
                    v-if="GetQuantityToPickFractional(selectedItemToSetAsWaiting)"
                    :fractionData="GetQuantityToPickFractional(selectedItemToSetAsWaiting)"
                />
                <template v-else>
                    {{ locale.number(Number(selectedItemToSetAsWaiting?.quantity_to_pick ?? 0) + Number(selectedItemToSetAsWaiting?.quantity_waiting_warehouse || 0)) }}
                </template>
            </span>
        </div>

        <!-- Section: Note -->
        <div>
            <label class="font-medium mb-1 flex items-center gap-x-1 text-sm">
                {{ ctrans('Note') }}:
            </label>
            <PureTextarea v-model="dataToSendAsWaiting.note" :rows="4" />
        </div>

        <div class="flex gap-2 mt-6">
            <Button
                @click="() => isOpenModalSetAsWaiting = false"
                :label="ctrans('Cancel')"
                type="negative"
            />
            <Button
                @click="() => submitItemAsWaiting()"
                :label="ctrans('Set as waiting')"
                full
                iconRight="far fa-arrow-right"
                :loading="isLoadingSetAsWaiting"
            />
        </div>
    </Modal>


    <Popover ref="messagePopover">
        <div class="max-w-xs">
            <div class="mb-1 text-xs font-semibold text-gray-500">{{ ctrans("Personalised Message") }}</div>
            <p class="whitespace-pre-line break-words text-sm text-gray-800">{{ shownLeafletMessage }}</p>
        </div>
    </Popover>
</template>
