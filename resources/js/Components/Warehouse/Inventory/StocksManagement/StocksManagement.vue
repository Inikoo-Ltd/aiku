<script setup lang="ts">
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { ctrans } from '@/Composables/useTrans'
import { inject, onMounted, onBeforeUnmount, nextTick, computed, watch } from 'vue'
import formatDistanceStrict from 'date-fns/formatDistanceStrict'

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faForklift, faInventory, faBoxOpen, faClipboardCheck, faQuestionSquare, faDotCircle, faClock, faDollyFlatbedEmpty as faDollyFlatbedEmptyFal } from "@fal"
import { faShoppingBasket, faStickyNote, faShoppingCart, faPlusCircle, faBox, faBan, faDollyFlatbedEmpty as faDollyFlatbedEmptyFas } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ref } from 'vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { InputNumber, Popover, Dialog } from 'primevue'
import StockCheck from './StockCheck.vue'
import MoveStock from './MoveStock.vue'
import { Icon as IconTS } from '@/types/Utils/Icon'
import Icon from '@/Components/Icon.vue'
import { routeType } from '@/types/route'
import PureTextarea from '@/Components/Pure/PureTextarea.vue'
import { StockLocation, StocksManagementTS } from '@/types/Inventory/StocksManagement'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { notify } from '@kyvg/vue3-notification'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import AddLocations from './AddLocations.vue'
import EditLocations from './EditLocations.vue'
import InternalConsumption from './InternalConsumption.vue'
import { WINDOW } from '@sentry/vue'
import FractionDisplay from '@/Components/DataDisplay/FractionDisplay.vue'
import ProductDialogHeader from '@/Components/Product/ProductDialogHeader.vue'
import StockCoverLabel from '@/Components/Procurement/StockCoverLabel.vue'
import { useLowStockAuditBroadcast, LowStockAuditedEvent } from '@/Composables/useLowStockAuditBroadcast'
import { debounce } from 'lodash-es'
library.add(faForklift, faInventory, faBoxOpen, faClipboardCheck, faQuestionSquare, faDotCircle, faClock, faDollyFlatbedEmptyFal, faShoppingBasket, faStickyNote, faShoppingCart, faDollyFlatbedEmptyFas)

const props = defineProps<{
    stocks_management: StocksManagementTS
    trade_units: any
    data: {
        is_quantity_excess: boolean
        currency_code: string
    }
    actions?: ('stock_check' | 'move_stock' | 'internal_consumption' | 'edit_location' | 'add_location')[]
    header_title?: string
    reasons?: {
        increase: [],
        decrease: [],
        transfer: [],
    }
    org_stock_id: number
}>()

function summaryLink(key: string | number, item: { value?: number | string }): string | undefined {
    const waitingRoute = props.stocks_management.waiting_delivery_notes_route
    if (key !== "quantity_to_be_picked" || !waitingRoute || !Number(item.value)) {
        return undefined
    }
    return route(waitingRoute.name, waitingRoute.parameters)
}


const layout = inject('layout', layoutStructure)

const reloadStocksManagement = debounce(() => router.reload({ only: ['showcase'] }), 600)

const { lockedLocationIds, announceLock } = useLowStockAuditBroadcast({
    // Someone started counting this SKO elsewhere: whatever is half typed in the modal is about
    // to be written over, so it is closed rather than left to overwrite the count coming in
    onAuditStart: (event: LowStockAuditedEvent) => {
        if (event.org_stock_id !== props.org_stock_id) {
            return
        }

        if (isStockCheckModalOpen.value) {
            isStockCheckModalOpen.value = false

            notify({
                title: ctrans('Audit in progress'),
                text: ctrans('Location :location is being audited somewhere else', {
                    location: event.location_code ?? '',
                }),
                type: 'warning',
            })
        }
    },
    onAudited: (event: LowStockAuditedEvent) => {
        if (event.org_stock_id !== props.org_stock_id) {
            return
        }

        const location = props.stocks_management.locations?.find(
            (location: StockLocation) => location.id === event.location_org_stock_id
        )

        if (location) {
            location.quantity = event.quantity ?? location.quantity
            location.audited_at = event.audited_at ?? location.audited_at
        }

        reloadStocksManagement()
    },
})

// Any location of this SKO being counted elsewhere holds the whole audit shut
const isAuditLocked = computed(() =>
    (props.stocks_management.locations ?? []).some((location: StockLocation) =>
        lockedLocationIds.value.includes(location.id)
    )
)

// Having the modal open is the intent to count the whole SKO, so the list is held while it is
const announceAuditModalLock = (isLocking: boolean) =>
    announceLock({
        org_stock_id: props.org_stock_id,
        is_locked: isLocking,
        source: 'detail',
    })

onBeforeUnmount(() => {
    if (isStockCheckModalOpen.value) {
        announceAuditModalLock(false)
    }
})
const locale = inject('locale', aikuLocaleStructure)
const screenType = inject('screenType', ref('desktop'))
// Active picking location state
const activePickingLocationWholesale = ref<number | null>(null)
const isLoadingActiveLocationWholesale = ref<number | null>(null)
const activePickingLocationDropshipping = ref<number | null>(null)
const isLoadingActiveLocationDropshipping = ref<number | null>(null)

// Notes state - dummy data structure
const locationNotes = ref<Record<number, string>>({
    // Example: location id as key, note as value
})

// Popover states
const notePopovers = ref<Record<number, string>>({})
const tempNotes = ref<Record<number, string>>({})

const isStockCheck = ref(false)
const isMoveStock = ref(false)
const isEditLocations = ref(false)

// Functions
const canEditStock = computed(() => props.stocks_management?.can_edit !== false)

const setActivePickingLocation = (location: StockLocation, scope: string) => {
    if (!canEditStock.value) return
    // Leave it disabled for now. Always have active location. Checked through DB & Logic across actions. Need to ask Raul next
    // activePickingLocationWholesale.value = activePickingLocationWholesale.value === location.id ? null : location.id;
    if (scope == 'wholesale') {
        if (activePickingLocationWholesale.value === location.id) return;
        activePickingLocationWholesale.value = location.id;

        updateStockLocation(location, {
            set_as_priority_wholesale: true
        });
    }else {

        if (activePickingLocationDropshipping.value === location.id) return;
        activePickingLocationDropshipping.value = location.id;

        updateStockLocation(location, {
            set_as_priority_dropshipping: true
        });
    }
}

const questionPopoverRefs = ref<Record<number, any>>({})
const locationMinMaxStock = ref<Record<number, { min_stock: number | null, max_stock: number | null, replenishment_stock: number | null }>>({})
const questionPopovers = ref<Record<number, boolean>>({})
const tempMinMaxStock = ref<Record<number, { min_stock: number | null, max_stock: number | null, replenishment_stock: number | null }>>({})


// const setPopoverRef = (el: any, locationId: number) => {
//     if (el) {
//         popoverRefs.value[locationId] = el
//     }
// }

const setQuestionPopoverRef = (el: any, locationId: number) => {
    if (el) {
        questionPopoverRefs.value[locationId] = el
    }
}


const toggleQuestionPopover = async (locationId: number, event: Event) => {
    if (!canEditStock.value) return
    event.stopPropagation()

    // Initialize tempMinMaxStock for this location if not exists
    if (!tempMinMaxStock.value[locationId]) {
        tempMinMaxStock.value[locationId] = { min: null, max: null, replenishment: null }
    }

    // Close all other question popovers first
    Object.keys(questionPopoverRefs.value).forEach(key => {
        const keyNum = parseInt(key)
        if (keyNum !== locationId && questionPopoverRefs.value[keyNum]) {
            questionPopoverRefs.value[keyNum].hide()
        }
    })

    // Initialize temp min/max
    if (!questionPopovers.value[locationId]) {
        tempMinMaxStock.value[locationId] = {
            min_stock: locationMinMaxStock.value[locationId]?.min_stock || null,
            max_stock: locationMinMaxStock.value[locationId]?.max_stock || null,
            replenishment_stock: locationMinMaxStock.value[locationId]?.replenishment_stock || null
        }
    }

    // Toggle current popover
    if (questionPopoverRefs.value[locationId]) {
        questionPopoverRefs.value[locationId].toggle(event)
        questionPopovers.value[locationId] = !questionPopovers.value[locationId]

        const key = isActivePickingLocation(locationId)
            ? `min-${locationId}`
            : `replenish-${locationId}`

        focusWithRetry(key)
    }
}

const saveMinMaxStock = (location: StockLocation) => {
    // Initialize if not exists
    const locationId = location.id;

    if (!tempMinMaxStock.value[locationId]) {
        tempMinMaxStock.value[locationId] = { min_stock: null, max_stock: null, replenishment_stock: null }
    }

    // Validation: min should not be greater than max
    const min = tempMinMaxStock.value[locationId]?.min_stock
    const max = tempMinMaxStock.value[locationId]?.max_stock

    if (min !== null && max !== null && min > max) {
        alert(ctrans('Minimum stock cannot be greater than maximum stock'))
        return
    }

    locationMinMaxStock.value[locationId] = {
        min_stock: tempMinMaxStock.value[locationId]?.min_stock || null,
        max_stock: tempMinMaxStock.value[locationId]?.max_stock || null,
        replenishment_stock: tempMinMaxStock.value[locationId]?.replenishment_stock || null
    }
    questionPopovers.value[locationId] = false
    if (questionPopoverRefs.value[locationId]) {
        questionPopoverRefs.value[locationId].hide()
    }

    updateStockLocation(location, {
        ...locationMinMaxStock.value[locationId]
    })
}

const cancelMinMaxStock = (locationId: number) => {
    questionPopovers.value[locationId] = false
    if (tempMinMaxStock.value[locationId]) {

        let currLocSetting = props.stocks_management.locations.find((data) => data.id == locationId)?.settings ?? null;

        tempMinMaxStock.value[locationId] = {
            min_stock: currLocSetting?.min_stock ?? null,
            max_stock: currLocSetting?.max_stock ?? null,
            replenishment_stock: currLocSetting?.replenishment_stock ?? null
        }
    }

    if (questionPopoverRefs.value[locationId]) {
        questionPopoverRefs.value[locationId].hide()
    }
}

// Section: Notes
const _popoverNotes = ref<Record<number, any>>({})
const tempLocToEdit = ref<StockLocation | null>(null)
const onNotePopoverShow = () => {
    focusWithRetry('note')
}
const toggleNotePopover = async(event: Event, loc: StockLocation) => {
    if (!canEditStock.value) return
    if(isLoadingNoteUpdate.value === loc.id) return;

    event.stopPropagation()

    tempLocToEdit.value = {...loc}

    _popoverNotes.value?.toggle(event)

}
const onSaveNote = (editedLoc: StockLocation) => {
    // locationNotes.value[locationId] = tempNotes.value[locationId] || ''
    // notePopovers.value[locationId] = false
    if (_popoverNotes.value) {
        _popoverNotes.value.hide()
    }

    updateStockLocation(editedLoc, {
        notes: editedLoc.notes
    })
}

// const cancelNote = (locationId: number) => {
//     notePopovers.value[locationId] = false
//     tempNotes.value[locationId] = ''
//     if (_popoverNotes.value[locationId]) {
//         _popoverNotes.value[locationId].hide()
//     }
// }

// const hasNote = (locationId: number) => {
//     return locationNotes.value[locationId] && locationNotes.value[locationId].trim().length > 0
// }

// const hasMinMaxStock = (locationId: number) => {
//     return locationMinMaxStock.value[locationId] &&
//         (locationMinMaxStock.value[locationId].min !== null || locationMinMaxStock.value[locationId].max !== null)
// }

const getQuestionTooltip = (locationId: number) => {
    if (isActivePickingLocation(locationId)) {
        return ctrans('Recommended min/max stock')
    } else {
        return ctrans('Recommended replenishment quantity')
    }
}

onMounted(() => {
    // Initialize activePickingLocationWholesale
    activePickingLocationWholesale.value = props.stocks_management.locations.find((data) => data.default_wholesale_picking_location == true)?.id ?? null;
    activePickingLocationDropshipping.value = props.stocks_management.locations.find((data) => data.default_dropshipping_picking_location == true)?.id ?? null;

    // Initialize Min/Max or Replenishment values
    tempMinMaxStock.value = Object.fromEntries(
        props.stocks_management.locations.map((data) => [
            data.id,
            {
                min_stock: data.settings.min_stock ?? null,
                max_stock: data.settings.max_stock ?? null,
                replenishment_stock: data.settings.replenishment_stock ?? null,
            }
        ])
    )

    // Initialize notePopovers values
    notePopovers.value = Object.fromEntries(
        props.stocks_management.locations.map((data) => [
            data.id,
            data.notes ?? ""
        ])
    )
})

const isLoadingNoteUpdate = ref<Number|null>(null)
const isLoadingQtyUpdate = ref<Number|null>(null)

const updateStockLocation = async (stockLoc: StockLocation, body: {}) => {
    console.info(Object.keys(body));
    let successMsg = `Successfully modified ${stockLoc.code} data`
    let failMsg = `Failed to modify ${stockLoc.code} data`

    if (Object.keys(body).includes('notes')) {
        successMsg = `Successfully updated '${stockLoc.code}' Note`
        failMsg = `There was an error updating ${stockLoc.code} Note`
        isLoadingNoteUpdate.value = stockLoc.id;
    } else if (Object.keys(body).find(key =>
        ['min_stock', 'max_stock', 'replenishment_stock'].includes(key)
    )) {
        isLoadingQtyUpdate.value = stockLoc.id;
    } else if (Object.keys(body).includes('set_as_priority_wholesale')) {
        isLoadingActiveLocationWholesale.value = stockLoc.id;
    } else if (Object.keys(body).includes('set_as_priority_dropshipping')) {
        isLoadingActiveLocationDropshipping.value = stockLoc.id;
    }


    router.patch(route('grp.models.location_org_stock.update', {
        locationOrgStock: stockLoc.id
    }), body,
    {
        preserveScroll: true,
        onSuccess: () => {
            notify({
                title: "Success",
                text: successMsg,
                type: "success"
            })
        },
        onError: (err) => {
            notify({
                title: "Failed",
                text: failMsg,
                type: "error"
            })
        },
        onFinish: () => {
            isLoadingNoteUpdate.value = null;
            isLoadingQtyUpdate.value = null;
            isLoadingActiveLocationWholesale.value = null;
            isLoadingActiveLocationDropshipping.value = null;
        }
    })
}

const isActivePickingLocation = (stockLocId: number) => {
    return activePickingLocationDropshipping.value === stockLocId || activePickingLocationWholesale.value === stockLocId;
}

const activeModal = ref<string | null>(null)

const MODALS = {
    STOCK_CHECK: 'stock_check',
    MOVE_STOCK: 'move_stock',
    INTERNAL_CONSUMPTION: 'internal_consumption',
    EDIT_LOCATION: 'edit_location',
    ADD_LOCATION: 'add_location'
}

const visibleActions = computed(() => canEditStock.value ? (props.actions ?? Object.values(MODALS)) : [])
const showAction = (action: string) => visibleActions.value.includes(action)
const locationCount = computed(() => props.stocks_management.locations.length)
const hasStockToConsume = computed(() => props.stocks_management.locations.some(location => Number(location.quantity) > 0))
const isStockCheckModalOpen = ref(false)

watch(isStockCheckModalOpen, (isOpen) => {
    if (!isOpen) {
        announceAuditModalLock(false)
    }
})
const isMoveStockModalOpen = ref(false)
const isInternalConsumptionModalOpen = ref(false)
const isEditLocationModalOpen = ref(false)
const isAddLocationModalOpen = ref(false)

const lostAndFoundSide = ref<'found' | 'lost' | null>(null)
const lostAndFoundMovements = computed(() =>
    (props.stocks_management.lost_and_found?.movements ?? []).filter(movement =>
        lostAndFoundSide.value === 'found' ? Number(movement.quantity) > 0 : Number(movement.quantity) < 0
    )
)
const selectedLocationId = ref<number | null>(null)
const openModal = async (type: string, payload: number | null = null) => {
    if (type === MODALS.STOCK_CHECK) {
        if (isAuditLocked.value) {
            return
        }

        if (!(await announceAuditModalLock(true))) {
            notify({
                title: ctrans('Being audited somewhere else'),
                text: ctrans('This stock is already being counted'),
                type: 'warning',
            })

            return
        }
    }

    activeModal.value = type

    if (type === MODALS.STOCK_CHECK) {
        selectedLocationId.value = null
        nextTick(() => {
            selectedLocationId.value = payload
        })
        isStockCheckModalOpen.value = true
        return
    }

    selectedLocationId.value = payload

    switch(type) {
        case MODALS.MOVE_STOCK:
            isMoveStockModalOpen.value = true
            break
        case MODALS.INTERNAL_CONSUMPTION:
            isInternalConsumptionModalOpen.value = true
            break
        case MODALS.EDIT_LOCATION:
            isEditLocationModalOpen.value = true
            break
        case MODALS.ADD_LOCATION:
            isAddLocationModalOpen.value = true
            break
    }
}
const inputRefs = ref<Record<string | number, any>>({})

const setInputRef = (el: any, id: string | number) => {
    if (el) inputRefs.value[id] = el
}

const focusWithRetry = async (key: string, attempt = 0) => {
    await nextTick()

    requestAnimationFrame(() => {
        const comp = inputRefs.value[key]
        const el =
            comp?.$el?.querySelector?.('input, textarea') ??
            comp?.$el ??
            comp

        if (el?.focus) {
            el.focus()
            el.select?.()

            if (document.activeElement === el || attempt >= 10) return
        }

        if (attempt < 10) {
            setTimeout(() => focusWithRetry(key, attempt + 1), 80)
        }
    })
}

const addLocationRef = ref()

const onAddLocationShow = () => {
    nextTick(() => {
        addLocationRef.value?.focusLocationSelect()
    })
}
</script>

<template>
    <div class="mx-auto bg-white shadow-md rounded-lg p-4 space-y-4">

        <!-- Header Section -->
        <div class="flex items-center justify-between">
            <span>
                <h2 v-if="header_title" class="text-xs font-medium uppercase tracking-wide text-gray-400 flex items-center gap-2">
                    {{ header_title }}
                    <!-- <FontAwesomeIcon :icon="faBox"></FontAwesomeIcon> Active -->
                </h2>
            </span>
            <div v-if="data.is_quantity_excess" v-tooltip="ctrans('Excess stock')" class="text-gray-500 hover:text-gray-700">
                <FontAwesomeIcon :icon="faPlusCircle" class="text-xl" fixed-width></FontAwesomeIcon>
            </div>
        </div>

        <!-- Section: Summary Stats -->
        <div class="grid grid-cols-7 gap-1 py-2">
            <div class="grid grid-cols-3 gap-2 text-center col-span-6">
                <component :is="summaryLink(key, item) ? Link : 'div'" v-for="(item, key) in stocks_management.summary" :key="key" :href="summaryLink(key, item)"
                    class="bg-gray-100 p-2 rounded" :class="{ 'hover:bg-[var(--app-accent-soft)]': summaryLink(key, item) }"
                    v-tooltip="summaryLink(key, item) ? ctrans('Parts to be picked: see the delivery notes waiting for them') : item.icon_state.tooltip">
                    <span>
                        <Icon :data="{...item.icon_state, tooltip : null}" />
                    </span>
                    <span class="ml-2 text-lg font-bold inline-flex align-middle" :class="{ 'underline decoration-gray-400 underline-offset-4': summaryLink(key, item) }">
                        <FractionDisplay v-if="item.value_fractional" :fractionData="item.value_fractional" />
                        <template v-else>{{ locale.number(item.value ?? 0) }}</template>
                    </span>
                </component>
            </div>

            <div class="grid align-item-middle border-l">
                <span class="my-auto text-lg text-center font-semibold mx-1 px-4 py-2 border border-green-200 bg-green-100 rounded tabular-nums flex items-center justify-center" v-tooltip="ctrans('Stock in Location')">
                    <FractionDisplay v-if="stocks_management.qty_in_location_fractional" :fractionData="stocks_management.qty_in_location_fractional" />
                    <template v-else>{{ locale.number(stocks_management.qty_in_location ?? 0) }}</template>
                </span>
            </div>
        </div>

        <!-- Section: Stock cover -->
        <div v-if="stocks_management.cover" class="flex flex-wrap items-baseline gap-x-2 text-sm text-gray-500">
            <FontAwesomeIcon :icon="faClock" class="text-gray-400" fixed-width aria-hidden="true" />
            <StockCoverLabel :days="stocks_management.cover.days" />
            <span v-if="stocks_management.cover.out_at" class="text-xs text-gray-400">
                ({{ ctrans("empty on") }} {{ useFormatTime(stocks_management.cover.out_at) }})
            </span>
            <span v-if="stocks_management.cover.daily_usage" class="text-xs text-gray-400"
                v-tooltip="ctrans('Forecast usage per day, seasonally adjusted, counting only days the SKO was on the shelf')">
                &middot; {{ stocks_management.cover.daily_usage }} {{ ctrans("a day") }}
            </span>
        </div>

        <!-- Section: Location Grid -->
        <div class="border-t pt-2 gap-2 items-center text-gray-700">

            <Dialog
                v-model:visible="isStockCheckModalOpen"
                :header="`${ctrans('Audit Stock')} - ${props.trade_units[0]?.code}`"
                modal
                :dismissableMask="screenType === 'desktop'"
                :closeOnEscape="true"
                :focusOnShow="false"
                :style="{ width: '60vw' }"
                :breakpoints="{
                    '1200px': '80vw',
                    '992px': '80vw',
                    '768px': '90vw',
                    '576px': '95vw'
                }"
                :contentStyle="{ overflow: 'visible' }"
            >
                <StockCheck
                    :selectedLocationId="selectedLocationId"
                    :locations="props.stocks_management.locations"
                    @close="isStockCheckModalOpen = false"
                    :auditRoute="props.stocks_management?.routes?.audit_route"
                    :bulkAuditRoute="props.stocks_management?.routes?.bulk_audit_route"
                    :lockedLocationIds
                    :reasons
                    :org_stock_id
                />
            </Dialog>

            <Dialog v-model:visible="isMoveStockModalOpen" modal :header="ctrans('Move Stock')"
                :style="{ width: '50vw' }"
                :dismissableMask="screenType === 'desktop'"
                :closeOnEscape="true"
                :breakpoints="{
                    '1200px': '75vw',
                    '992px': '80vw',
                    '768px': '90vw',
                    '576px': '95vw'
                }"
                :contentStyle="{ overflow: 'visible' }">
                <MoveStock
                    :part_locations="props.stocks_management.locations"
                    :replenishment_data="tempMinMaxStock"
                    @close="isMoveStockModalOpen = false"
                    :reasons
                />
            </Dialog>

            <Dialog v-model:visible="isInternalConsumptionModalOpen" modal
                :header="`${ctrans('Internal Consumption')} - ${props.trade_units[0]?.code ?? ''}`"
                :style="{ width: '28rem' }"
                :dismissableMask="screenType === 'desktop'"
                :closeOnEscape="true"
                :breakpoints="{ '576px': '95vw' }"
                :contentStyle="{ overflow: 'visible' }">
                <InternalConsumption
                    :locations="props.stocks_management.locations"
                    @close="isInternalConsumptionModalOpen = false"
                />
            </Dialog>

            <Dialog v-model:visible="isEditLocationModalOpen" modal :header="ctrans('Remove Locations')"
                :dismissableMask="screenType === 'desktop'"
                :style="{ width: '50vw' }"
                :closeOnEscape="true"
                :breakpoints="{
                    '1200px': '76vw',
                    '992px': '80vw',
                    '768px': '90vw',
                    '576px': '95vw'
                }"
                >
                <EditLocations
                    :locations="props.stocks_management.locations"
                    :routes="props.stocks_management.routes"
                    @close="isEditLocationModalOpen = false"
                />
            </Dialog>

            <Dialog v-model:visible="isAddLocationModalOpen" modal :header="ctrans('Add Location')"
                @show="onAddLocationShow"
                :style="{ width: '50vw' }"
                :dismissableMask="screenType === 'desktop'"
                :closeOnEscape="true"
                :breakpoints="{
                    '1200px': '75vw',
                    '992px': '80vw',
                    '768px': '90vw',
                    '576px': '95vw'
                }"
                :contentStyle="{ overflow: 'visible' }">
                    <AddLocations
                    ref="addLocationRef"
                    :locations="props.stocks_management.locations"
                    @close="isAddLocationModalOpen = false"
                    :routes="props.stocks_management?.routes"
                />
            </Dialog>

            <div class="max-h-[40vh] overflow-y-auto overflow-x-hidden">
                <template v-if="props.stocks_management.locations?.length">
                    <div v-for="(loc, idx) in props.stocks_management.locations" :key="loc.id"
                            class="grid grid-cols-7 gap-x-3 items-center gap-2 p-2 rounded transition-colors duration-200 mb-1"
                            :class="{
                                'bg-blue-50 border border-blue-200': activePickingLocationDropshipping === loc.id && activePickingLocationWholesale !== loc.id,
                                'bg-orange-50 border border-orange-200': activePickingLocationDropshipping !== loc.id && activePickingLocationWholesale === loc.id,
                                'bg-purple-50 border border-purple-200': activePickingLocationDropshipping === loc.id && activePickingLocationWholesale === loc.id,
                                'hover:bg-gray-50': activePickingLocationDropshipping !== loc.id && activePickingLocationWholesale !== loc.id,
                            }">
                            <div class="col-span-4 flex items-center gap-x-3">
                                <!-- Note Icon with Popover -->
                                <div v-if="canEditStock || loc.notes" class="relative">
                                    <div @click="(event) => toggleNotePopover(event, loc)"
                                        v-tooltip="canEditStock ? ctrans(`Add part's location note`) : loc.notes"
                                        class="transition-colors duration-200"
                                        :class="[canEditStock && 'cursor-pointer', loc.notes ? 'text-orange-600' : 'text-gray-400 hover:text-gray-700']"
                                    >
                                        <LoadingIcon v-if="isLoadingNoteUpdate === loc.id"/>
                                        <FontAwesomeIcon v-else :icon="loc.notes ? 'fas fa-sticky-note' : 'fal fa-sticky-note'" class="" fixed-width aria-hidden="true" />
                                    </div>
                                </div>
                                <!-- Wholesale Icon -->
                                <div v-if="canEditStock || activePickingLocationWholesale === loc.id" @click="() => setActivePickingLocation(loc, 'wholesale')"
                                    v-tooltip="canEditStock ? ctrans('Set as active picking location [Wholesale]') : ctrans('Active picking location [Wholesale]')"
                                    class="transition-colors duration-200" :class="{
                                        'cursor-pointer': canEditStock,
                                        'text-orange-500': activePickingLocationWholesale === loc.id,
                                        'text-gray-600 hover:text-orange-400 opacity-30 hover:opacity-60': activePickingLocationWholesale !== loc.id
                                    }">
                                    <LoadingIcon v-if="isLoadingActiveLocationWholesale === loc.id" />
                                    <FontAwesomeIcon v-else :icon="activePickingLocationWholesale === loc.id ? 'fas fa-dolly-flatbed-empty' : 'fal fa-dolly-flatbed-empty'"
                                        class="" fixed-width aria-hidden="true" />
                                </div>
                                <div v-if="canEditStock || activePickingLocationDropshipping === loc.id" @click="() => setActivePickingLocation(loc, 'dropshipping')"
                                    v-tooltip="canEditStock ? ctrans('Set as active picking location [Dropshipping]') : ctrans('Active picking location [Dropshipping]')"
                                    class="transition-colors duration-200" :class="{
                                        'cursor-pointer': canEditStock,
                                        'text-gray-400': activePickingLocationDropshipping !== loc.id,
                                        'text-gray-600  opacity-30 hover:opacity-60': activePickingLocationDropshipping !== loc.id,
                                        'text-blue-700': activePickingLocationDropshipping === loc.id,
                                        'hover:text-blue-500': activePickingLocationDropshipping !== loc.id
                                    }">
                                    <LoadingIcon v-if="isLoadingActiveLocationDropshipping === loc.id" />
                                    <FontAwesomeIcon v-else :icon="activePickingLocationDropshipping === loc.id ? 'fas fa-shopping-basket' : 'fal fa-shopping-basket'"
                                        class="" fixed-width aria-hidden="true" />
                                </div>
                                <span class="font-medium">
                                    <Link :href="route('grp.org.warehouses.show.infrastructure.locations.show', {
                                        organisation: loc.location.organisation_slug,
                                        warehouse: loc.location.warehouse_slug,
                                        location: loc.location.slug,
                                    })" :class="'primaryLink'">
                                        {{ loc.code }}
                                    </Link>
                                </span>
                                <!-- Question Icon(s) -->
                                <div @click="(event) => toggleQuestionPopover(loc.id, event)"
                                    v-tooltip="getQuestionTooltip(loc.id)"
                                    class="text-gray-400 flex gap-1" :class="[canEditStock && 'cursor-pointer hover:text-gray-700']">
                                    <LoadingIcon v-if="isLoadingQtyUpdate === loc.id"/>
                                    <span v-else-if="(tempMinMaxStock[loc?.id]?.min_stock || tempMinMaxStock[loc?.id]?.max_stock) && isActivePickingLocation(loc.id)">( {{ tempMinMaxStock[loc?.id]?.min_stock }}, {{ tempMinMaxStock[loc?.id]?.max_stock }}
                                        )</span>
                                    <span v-else-if="tempMinMaxStock[loc?.id]?.replenishment_stock && !isActivePickingLocation(loc.id)">( {{ tempMinMaxStock[loc?.id]?.replenishment_stock }} )</span>
                                    <div v-else-if="canEditStock">
                                        <FontAwesomeIcon icon="fal fa-question-square" class="" fixed-width
                                            aria-hidden="true" />
                                        <!-- Show second question icon only when location is active -->
                                        <FontAwesomeIcon v-if="isActivePickingLocation(loc.id)"
                                            icon="fal fa-question-square" class="" fixed-width aria-hidden="true" />
                                    </div>
                                </div>
                                <!-- Question Popover -->
                                <Popover :ref="(el) => setQuestionPopoverRef(el, loc.id)">
                                    <div class="w-80 p-2">
                                        <div class="mb-3">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                                {{ isActivePickingLocation(loc.id) ? ctrans('Min/Max Stock') :
                                                ctrans('Replenishment Quantity') }} - {{ loc.code }}
                                            </label>
                                            <!-- Show Min/Max inputs when location is active -->
                                            <div v-if="isActivePickingLocation(loc.id)" class="space-y-3">
                                                <div>
                                                    <label class="block text-xs font-medium text-gray-600 mb-1">
                                                        {{ ctrans('Min') }}
                                                    </label>
                                                    <InputNumber :modelValue="tempMinMaxStock[loc.id]?.min_stock || null"
                                                        :ref="(el) => setInputRef(el, `min-${loc.id}`)"
                                                        @update:modelValue="(val) => {
                                                            if (!tempMinMaxStock[loc.id]) tempMinMaxStock[loc.id] = { min_stock: null, max_stock: null }
                                                            tempMinMaxStock[loc.id].min_stock = val
                                                        }" class="w-full" :placeholder="ctrans('Enter minimum stock')"
                                                        :min="0" autofocus/>
                                                </div>
                                                <div>
                                                    <label class="block text-xs font-medium text-gray-600 mb-1">
                                                        {{ ctrans('Max') }}
                                                    </label>
                                                    <InputNumber :modelValue="tempMinMaxStock[loc.id]?.max_stock || null"
                                                        @update:modelValue="(val) => {
                                                            if (!tempMinMaxStock[loc.id]) tempMinMaxStock[loc.id] = { min_stock: null, max_stock: null }
                                                            tempMinMaxStock[loc.id].max_stock = val
                                                        }" class="w-full" :placeholder="ctrans('Enter maximum stock')"
                                                        :min="0" />
                                                </div>
                                            </div>
                                            <!-- Show Replenishment input when location is not active -->
                                            <div v-else>
                                                <InputNumber :ref="(el) => setInputRef(el, `replenish-${loc.id}`)" autofocus :modelValue="tempMinMaxStock[loc.id]?.replenishment_stock || null"
                                                    @update:modelValue="(val) => {
                                                    if (!tempMinMaxStock[loc.id]) tempMinMaxStock[loc.id] = { min_stock: null, max_stock: null, replenishment_stock: null }
                                                    tempMinMaxStock[loc.id].replenishment_stock = val
                                                    }" class="w-full" :placeholder="ctrans('Enter replenishment quantity')"
                                                    :min="0" />
                                            </div>
                                        </div>
                                        <div class="flex justify-end gap-2">
                                            <button @click="() => cancelMinMaxStock(loc.id)"
                                                class="px-3 py-2 text-sm font-medium text-gray-700 bg-gray-100 border border-gray-300 rounded-md hover:bg-gray-200 focus:outline-none focus:ring-2 focus:ring-gray-500">
                                                {{ ctrans('Cancel') }}
                                            </button>
                                            <button @click="() => saveMinMaxStock(loc)"
                                                class="px-3 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                {{ ctrans('Save') }}
                                            </button>
                                        </div>
                                    </div>
                                </Popover>
                            </div>
                            <div v-if="loc.audited_at"
                                v-tooltip="ctrans('Last audit :xdate', { xdate: useFormatTime(new Date(loc.audited_at)) })"
                                class="col-span-2 text-center text-sm whitespace-nowrap">
                                {{ formatDistanceStrict(new Date(loc.audited_at), new Date()) }}
                                <FontAwesomeIcon icon="fal fa-clock" class="text-gray-400 ml-1" fixed-width aria-hidden="true" />
                            </div>
                            <div v-else
                                class="col-span-2 text-center text-sm italic opacity-60 whitespace-nowrap">
                                {{ ctrans("Never audited") }}
                            </div>
                            <div class="text-center font-semibold border-l">
                                <span
                                    v-tooltip="ctrans('Stock quantity')"
                                    class="cursor-pointer hover:text-blue-500 transition tabular-nums"
                                    @dblclick="!isAuditLocked && openModal(MODALS.STOCK_CHECK, loc.id)"
                                >
                                    <FractionDisplay v-if="loc.quantity_fractional" :fractionData="loc.quantity_fractional"/>
                                    <span v-else>
                                        {{ Number(loc.quantity) }}
                                    </span>
                                </span>
                            </div>
                    </div>
                </template>
                <div v-else class="text-gray-500 text-center italic">
                    {{ ctrans("No locations") }}
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div v-if="visibleActions.length" class="flex flex-wrap border-t pt-3 gap-2">
            <Button v-if="showAction(MODALS.STOCK_CHECK)" @click="openModal(MODALS.STOCK_CHECK)" :disabled="locationCount === 0 || isAuditLocked" :tooltip="locationCount === 0 ? ctrans('No location to audit') : (isAuditLocked ? ctrans('This stock is being audited somewhere else') : undefined)" iconRight="fal fa-clipboard-check" :label="ctrans('Audit Stock')" size="sm" type="tertiary" class="flex-auto justify-center whitespace-nowrap" />
            <Button v-if="showAction(MODALS.MOVE_STOCK)" @click="openModal(MODALS.MOVE_STOCK)" :disabled="locationCount < 2" :tooltip="locationCount < 2 ? ctrans('Requires at least 2 locations') : undefined" iconRight="fal fa-forklift" :label="ctrans('Move Stock')" size="sm" type="tertiary" class="flex-auto justify-center whitespace-nowrap" />
            <Button v-if="showAction(MODALS.INTERNAL_CONSUMPTION)" @click="openModal(MODALS.INTERNAL_CONSUMPTION)" :disabled="!hasStockToConsume" :tooltip="hasStockToConsume ? ctrans('Take off stock used for packing and warehouse operations') : ctrans('No stock to consume')" iconRight="fal fa-box-open" :label="ctrans('Internal Consumption')" size="sm" type="tertiary" class="flex-auto justify-center whitespace-nowrap" />
            <Button v-if="showAction(MODALS.EDIT_LOCATION)" @click="openModal(MODALS.EDIT_LOCATION)" :disabled="locationCount === 0" :tooltip="locationCount === 0 ? ctrans('No location to edit') : undefined" iconRight="fal fa-edit" :label="ctrans('Remove Locations')" size="sm" type="tertiary" class="flex-auto justify-center whitespace-nowrap" />
            <Button v-if="showAction(MODALS.ADD_LOCATION)" @click="openModal(MODALS.ADD_LOCATION)" iconRight="fal fa-plus" :label="ctrans('Add Location')" size="sm" type="tertiary" class="flex-auto justify-center whitespace-nowrap" />
        </div>

        <div v-if="stocks_management.lost_and_found" class="grid grid-cols-2 gap-2 border-t pt-3 mt-3">
            <button type="button" @click="lostAndFoundSide = 'found'" class="flex items-center justify-between rounded border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">
                <span>{{ ctrans('Found') }}</span>
                <span class="font-semibold text-green-600 tabular-nums">+{{ stocks_management.lost_and_found.found }}</span>
            </button>
            <button type="button" @click="lostAndFoundSide = 'lost'" class="flex items-center justify-between rounded border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">
                <span>{{ ctrans('Lost') }}</span>
                <span class="font-semibold text-red-600 tabular-nums">-{{ stocks_management.lost_and_found.lost }}</span>
            </button>
        </div>

        <Dialog
            :visible="lostAndFoundSide !== null"
            @update:visible="(visible: boolean) => { if (!visible) lostAndFoundSide = null }"
            modal
            dismissableMask
            :header="lostAndFoundSide === 'found' ? ctrans('Found') : ctrans('Lost')"
            :style="{ width: '48rem' }"
            :breakpoints="{ '768px': '95vw' }"
        >
            <ProductDialogHeader :code="trade_units[0]?.code" :name="trade_units[0]?.name" :image="trade_units[0]?.images?.[0]?.thumbnail" class="mb-3" />
            <div v-if="!lostAndFoundMovements.length" class="py-6 text-center text-sm italic text-gray-500">
                {{ ctrans('Nothing recorded') }}
            </div>
            <div v-else class="max-h-[60vh] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-white text-left text-xs text-gray-500 whitespace-nowrap">
                        <tr>
                            <th class="py-1.5 pr-3 font-medium">{{ ctrans('Date') }}</th>
                            <th class="py-1.5 pr-3 font-medium">{{ ctrans('Location') }}</th>
                            <th class="py-1.5 pr-3 font-medium">{{ ctrans('Reason') }}</th>
                            <th class="py-1.5 pr-3 font-medium">{{ ctrans('Auditor') }}</th>
                            <th class="py-1.5 text-right font-medium">{{ ctrans('Quantity') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="movement in lostAndFoundMovements" :key="movement.id" class="align-top">
                            <td class="py-1.5 pr-3 whitespace-nowrap text-gray-600">{{ useFormatTime(movement.date) }}</td>
                            <td class="py-1.5 pr-3 whitespace-nowrap">{{ movement.location_code ?? '-' }}</td>
                            <td class="py-1.5 pr-3">
                                <div>{{ movement.reason_label ?? ctrans('No reason recorded') }}</div>
                                <div v-if="movement.note" class="text-xs text-gray-500 whitespace-pre-line">{{ movement.note }}</div>
                            </td>
                            <td class="py-1.5 pr-3 whitespace-nowrap text-gray-600">{{ movement.user_name ?? '-' }}</td>
                            <td class="py-1.5 text-right tabular-nums font-semibold" :class="Number(movement.quantity) > 0 ? 'text-green-600' : 'text-red-600'">
                                {{ Number(movement.quantity) > 0 ? '+' : '' }}{{ movement.quantity }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Dialog>

        <!-- Popover: Notes -->
        <Popover ref="_popoverNotes" @show="onNotePopoverShow">
            <div class="w-80 p-2">
                <div class="mb-3">
                    <label class="block text-sm mb-2">
                        {{ ctrans('Location Note') }} - <span class="font-bold">{{ tempLocToEdit?.code }}</span>
                    </label>

                    <PureTextarea
                        :ref="(el) => setInputRef(el, 'note')"
                        :modelValue="tempLocToEdit?.notes || ''"
                        @update:modelValue="(val) => {
                            if (tempLocToEdit) {
                                tempLocToEdit.notes = val
                            }
                        }"
                        autofocus
                        :placeholder="ctrans('Enter note for this location...')"
                        class="resize-none"
                        rows="4"
                    />
                </div>

                <div class="flex justify-end gap-2">
                    <Button
                        @click="() => _popoverNotes?.hide()"
                        type="tertiary"
                        label="Cancel"
                    />
                    <Button
                        @click="() => onSaveNote(tempLocToEdit)"
                        label="Save"
                        full
                    />
                </div>
            </div>
        </Popover>
    </div>
</template>
