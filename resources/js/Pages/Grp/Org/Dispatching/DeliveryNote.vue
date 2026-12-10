<!--
  - Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
  - Created: Wed, 22 Feb 2023 10:36:47 Central European Standard Time, Malaga, Spain
  - Copyright (c) 2023, Inikoo LTD
  -->

<script setup lang="ts">
import { Head, router, useForm, Link } from "@inertiajs/vue3";
import { library } from "@fortawesome/fontawesome-svg-core";
import {
    faSmileWink,
    faRecycle,
    faCube,
    faChair,
    faHandPaper,
    faExternalLink,
    faFolder,
    faBoxCheck,
    faPrint,
    faExchangeAlt,
    faUserSlash,
    faTired,
    faFilePdf,
    faBoxOpen,
    faExclamationTriangle,
	faClipboardCheck,
	faClipboardListCheck,
	faExchange,
	faBarcodeRead,
} from "@fal";
import { faArrowRight, faCheck, faEye, faStar, faTimes } from "@fas";
import PageHeading from "@/Components/Headings/PageHeading.vue";
import { capitalize } from "@/Composables/capitalize";
import { PageHeadingTypes } from "@/types/PageHeading";
import { Tabs as TSTabs } from "@/types/Tabs";
import AlertMessage from "@/Components/Utils/AlertMessage.vue";
import BoxNote from "@/Components/Pallet/BoxNote.vue";
import TimelineResponsive from "@/Components/Utils/TimelineResponsive.vue";
import { Timeline as TSTimeline } from "@/types/Timeline";
import { computed, provide, ref, watch, onMounted, onUnmounted, inject } from "vue";
import type { Component } from "vue";
import { useTabChange } from "@/Composables/tab-change";
import BoxStatsDeliveryNote from "@/Components/Warehouse/DeliveryNotes/BoxStatsDeliveryNote.vue";
import MarginSummary from "@/Components/Margin/MarginSummary.vue";
import TableDeliveryNoteItems from "@/Components/Warehouse/DeliveryNotes/TableDeliveryNoteItems.vue";
import TableDeliveryNoteTariffCodes from "@/Components/Warehouse/DeliveryNotes/TableDeliveryNoteTariffCodes.vue";
import TablePickings from "@/Components/Warehouse/DeliveryNotes/TablePickings.vue";
import { routeType } from "@/types/route";
import Tabs from "@/Components/Navigation/Tabs.vue";
import type { DeliveryNote } from "@/types/warehouse";
import Button from "@/Components/Elements/Buttons/Button.vue";
import StaffChatContextButtons from "@/Components/Messaging/StaffChatContextButtons.vue";
import StaffTaskPanel from "@/Components/Tasks/StaffTaskPanel.vue"
import Modal from "@/Components/Utils/Modal.vue";
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import { notify } from "@kyvg/vue3-notification";
import { get, debounce, isEqual } from 'lodash-es';
import axios from "axios";
import PureInput from "@/Components/Pure/PureInput.vue";
import ToggleSwitch from 'primevue/toggleswitch';
import PureAddress from "@/Components/Pure/PureAddress.vue"
import Message from 'primevue/message';
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue";
import TableDispatchedEmailsInOrder from "@/Pages/Grp/Org/Ordering/TableDispatchedEmailsInOrder.vue";
import ButtonSelectTrolleys from "@/Components/DeliveryNote/ButtonSelectTrolleys.vue"
import ButtonSelectBays from "@/Components/DeliveryNote/ButtonSelectBays.vue"
import ButtonStartPacking from "@/Components/DeliveryNote/ButtonStartPacking.vue"
import ButtonPutBackIncompleteSets from "@/Components/DeliveryNote/ButtonPutBackIncompleteSets.vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import ScanToPackDeliveryNote from "@/Components/DeliveryNote/ScanToPackDeliveryNote.vue"
import ScanToPickDeliveryNote from "@/Components/DeliveryNote/ScanToPickDeliveryNote.vue"
import EmptyState from "@/Components/Utils/EmptyState.vue"
import { ctrans } from "@/Composables/useTrans"


library.add(faSmileWink, faEye, faRecycle, faTired, faFilePdf, faFolder, faBoxCheck, faPrint, faExchangeAlt, faUserSlash, faCube, faChair, faHandPaper, faExternalLink, faArrowRight, faCheck, faStar, faTimes, faClipboardCheck, faClipboardListCheck, faBarcodeRead);

const props = defineProps<{
	aurora_notice?: string | null
	read_only_notice?: string | null
	cross_dispatch_for?: { company: string, part_of: string | null } | null
    title: string,
    pageHead: PageHeadingTypes
    staff_chat?: { context_type: string; context_id: number; audiences: { key: string; label: string }[] }
    staff_task?: { model_type: 'Product' | 'Customer' | 'Order' | 'DeliveryNote'; model_id: number }
    tabs: TSTabs
    items?: {}
    picking_todo_items?: {}
    picking_done_items?: {}
    pending_items?: {}
    done_items?: {}
    tariff_codes?: {}
    tariff_codes_export?: {
        fields: { key: string; label: string }[]
        download_route: { xlsx: routeType; csv: routeType }
    }
    pickings?: {}
    warning?: {
        text: string
        picking_sessions: routeType
    }
	hasReturn?: {
		reference: string
        route: routeType
    }
    alert?: {
        status: string
        title?: string
        description?: string
    }
    delivery_note: DeliveryNote
    packaging?: {
        current: {
            id: number
            name: string
            dimensions: string | null
        } | null
        options: {
            id: number
            name: string
            dimensions: string | null
            price: number
            is_free: boolean
            family_code: string | null
            image?: any
        }[]
        update_route: routeType
    }
    inserts?: {
        leaflets: {
            id: number
            name: string
            type: string
            copies: number
            state: string
            state_label: string
            has_media: boolean
        }[]
        print_status: {
            total: number
            printed: number
            all_printed: boolean
            label: string
        }
        print_all_route: routeType
    }
    is_collection: boolean
    notes?: {
        note_list: {
            label: string
            note: string
            editable?: boolean
            bgColor?: string
            textColor?: string
            color?: string
            lockMessage?: string
            field: string  // customer_notes, public_notes, internal_notes
        }[]
        // updateRoute: routeType
    }
    timelines: {
        [key: string]: TSTimeline
    }
	allowActions: boolean
	allow_waiting: boolean
	allow_picker_set_not_picked: boolean
	can_cancel_items?: boolean
    box_stats: {}
    margin_summary?: {}
    quick_pickers: {}
    routes: {
        update: routeType
        products_list: routeType
        pickers_list: routeType
        packers_list: routeType
        set_queue: routeType
    }
    delivery_note_state: {
        label: string
        value: string
    }
    shipments: {
        submit_route: routeType
        fetch_route: routeType
    }
    address: {
        delivery: {}
    }
    warehouse: {
        slug: string
    }
	history?: {}
	dispatched_emails?: {}
	shop: {
		type: string   // 'b2b', 'dropshipping'
	}
	shop_type : string
	is_faire_order : boolean
	showChangePickerPacker: boolean
	is_editable: boolean  // To distinguish DN in Shops and DN in Wwarehouse
	order_slug?: string
	consumables?: { code: string, quantity: number }[]
	scan_to_pack?: {
		scan_route: routeType
	}
	scan_to_pick?: {
		scan_route: routeType
		toggle_route: routeType
		is_on: boolean
	}
	total_unit_counts: number
	tab_counts?: { all: number, todo: number, done: number } | null
}>();


const layout = inject('layout', layoutStructure)
const currentTab = ref(props.tabs?.current);
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab);
const showDropdown = ref(false);

// A pick or pack reloads these as new objects even when nothing in them changed, and a new object
// makes the items table redraw every row (INI-176), so the table keeps the old one until it differs.
// The header, timeline, margin, box stats and tabs keep theirs the same way, so a pick that changes
// nothing they show does not redraw them.
const keptWhileEqual = <T>(source: () => T) => {
	let kept: T
	return computed(() => {
		const next = source()
		if (!isEqual(kept, next)) {
			kept = next
		}
		return kept
	})
}
const tableDeliveryNote = keptWhileEqual(() => ({ id: props.delivery_note.id, slug: props.delivery_note.slug, state: props.delivery_note.state }))
const tablePackaging = keptWhileEqual(() => props.packaging)
const tableInserts = keptWhileEqual(() => props.inserts)
const tableBoxPackingList = keptWhileEqual(() => props.box_stats?.box_packing_list)
const keptPageHead = keptWhileEqual(() => props.pageHead)
const keptTimelines = keptWhileEqual(() => props.timelines)
const keptMarginSummary = keptWhileEqual(() => props.margin_summary)
const keptBoxStats = keptWhileEqual(() => props.box_stats)
const keptDeliveryNote = keptWhileEqual(() => props.delivery_note)

const component = computed(() => {
    const components: Component = {
        items: TableDeliveryNoteItems,
        picking_todo_items: TableDeliveryNoteItems,
        picking_done_items: TableDeliveryNoteItems,
        pending_items: TableDeliveryNoteItems,
        done_items: TableDeliveryNoteItems,
        tariff_codes: TableDeliveryNoteTariffCodes,
		history: TableHistories,
		dispatched_emails: TableDispatchedEmailsInOrder,
        pickings: TablePickings
    };

    return components[currentTab.value];
});

// Section: Scan to pick
// The picker decides per delivery note whether they work it with the scanner, and that same switch
// decides whether splitting the items into what is left and what is done earns its screen space.
const PICKING_SCAN_TABS = ["picking_todo_items", "picking_done_items"] as const

// The choice is kept on the delivery note, so a refresh, or somebody taking the note over, lands on
// the screen the picker left behind. A url naming one of the scan-only tabs turns it on regardless,
// since that tab has nowhere else to live.
const isScanToPickOn = ref(
	props.scan_to_pick?.is_on
	|| PICKING_SCAN_TABS.includes(props.tabs?.current as typeof PICKING_SCAN_TABS[number])
)
const isSavingScanToPick = ref(false)

// Section: Todo/Done counts, shared by the picking tabs and the packing ones since only one pair is
// ever on screen. Kept apart from tabs.navigation because an action that picks or packs an item
// reloads this prop but not the tabs, and a scan updates it without reloading anything at all.
const tabCounts = ref<{ all: number, todo: number, done: number } | null>(props.tab_counts ?? null)

watch(
	() => props.tab_counts,
	(counts) => {
		tabCounts.value = counts ?? null
	}
)

// The switch answers immediately and is put back only if the write fails, because a picker holding a
// scanner should not wait on a round trip to start scanning.
const toggleScanToPick = async () => {
	const toggleRoute = props.scan_to_pick?.toggle_route

	if (!toggleRoute || isSavingScanToPick.value) {
		return
	}

	const wanted = !isScanToPickOn.value
	isScanToPickOn.value = wanted
	isSavingScanToPick.value = true

	try {
		await axios.patch(route(toggleRoute.name, toggleRoute.parameters), { scan_to_pick: wanted })
	} catch (error: any) {
		isScanToPickOn.value = !wanted
		notify({
			title: ctrans("Something went wrong"),
			text: error?.response?.data?.message || ctrans("Could not save the scan setting, try again"),
			type: "error",
		})
	} finally {
		isSavingScanToPick.value = false
	}
}

// Turning the scanner on means the picker is about to work off what is left, so that is the list they
// are put in front of. Turning it off takes those tabs away again, and leaving them on one would show
// a table that is no longer reachable.
watch(isScanToPickOn, (isOn) => {
	if (isOn) {
		handleTabUpdate("picking_todo_items")
		return
	}

	if (PICKING_SCAN_TABS.includes(currentTab.value as typeof PICKING_SCAN_TABS[number])) {
		handleTabUpdate("items")
	}
})

// Whichever todo/done pair the note is showing gets the counts, and the plain items tab next to them
// has to say it holds both, so "Items" on its own would not tell the picker what it is looking at.
const TODO_DONE_TAB_PAIRS = [
	["picking_todo_items", "picking_done_items"],
	["pending_items", "done_items"],
] as const

const tabsNavigation = keptWhileEqual(() => {
	const navigation = { ...(props.tabs?.navigation ?? {}) }

	if (!props.scan_to_pick || !isScanToPickOn.value) {
		for (const tabSlug of PICKING_SCAN_TABS) {
			delete navigation[tabSlug]
		}
	}

	const counts = tabCounts.value
	const pair = counts ? TODO_DONE_TAB_PAIRS.find(([todo]) => navigation[todo]) : undefined

	if (!counts || !pair) {
		return navigation
	}

	const [todoTab, doneTab] = pair

	navigation.items = { ...navigation.items, title: ctrans("All items"), number: counts.all }
	navigation[todoTab] = { ...navigation[todoTab], number: counts.todo }
	navigation[doneTab] = { ...navigation[doneTab], number: counts.done }

	return navigation
});

/*
 * Emptying the todo list is the whole point of a picking or packing round, so the tab that runs out
 * says so rather than leaving a bare table header behind, and offers the step that comes next right
 * where the operator is already looking instead of making them find it back up in the header.
 */
const TODO_TABS = ["picking_todo_items", "pending_items"] as const

const isTodoTabCleared = computed(() => {
	if (!TODO_TABS.includes(currentTab.value as typeof TODO_TABS[number])) {
		return false
	}

	const rows = (props[currentTab.value as keyof typeof props] as { data?: any[] } | undefined)?.data

	return Array.isArray(rows) && rows.length === 0
})

const clearedTodoTabTitle = computed(() =>
	currentTab.value === "pending_items" ? ctrans("Everything is packed") : ctrans("Everything is picked")
)

/*
 * Read off the page head rather than rebuilt here, so the empty state offers whatever the note's own
 * state allows and nothing else: "Set as packed" while packing, "Finalise and Dispatch" once packed.
 */
const clearedTodoTabAction = computed(() =>
	props.pageHead?.actions?.find((action: any) => action?.style === "save" && action?.route)
)

// Finishing a pick is a bay selection rather than a plain link, so the header's own component is the
// one repeated here instead of a button built out of a route the action does not carry.
const hasClearedTodoTabBaySelector = computed(() =>
	props.shop?.type !== "dropshipping"
	&& !!props.pageHead?.actions?.some((action: any) => action?.key === "trigger-set-as-picked-or-packed")
)

// Cancelling leaves the picked goods on the trolley, so the put-away worklist is the default.
const createReturnOnCancel = ref(true)

// Section: To Queue
const isModalToQueue = ref(false);

// Section: Picker
const selectedPicker = ref(props.picker);
const disable = ref(props.box_stats.state);
const isLoading = ref<{ [key: string]: boolean }>({});
const isLoadingToQueue = ref(false);

// ActionButton${button.label}${button.style}

const onUpdatePicker = () => {
    const isUnassigned = props.delivery_note.state == 'unassigned';

    const routeName = isUnassigned ? props.routes.set_queue.name : props.routes.update.name;
    const routeParams = {
        ...props.routes[isUnassigned ? 'set_queue' : 'update'].parameters,
        ...(isUnassigned ? {user: selectedPicker.value.id} : {})
    };
    const payload = isUnassigned ? {} : {picker_user_id: selectedPicker.value.id};

    router.patch(
        route(routeName, routeParams),
        payload,
        {
            onError: (error) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: error.message,
                    type: "error"
                });
            },
            onSuccess: () => {
                isModalToQueue.value = false;
            },
            onStart: () => isLoadingToQueue.value = true,
            onFinish: () => isLoadingToQueue.value = false,
            preserveScroll: true
        }
    );
};

// Section: Shipment
const isLoadingButton = ref<string | boolean>(false);
const isLoadingData = ref<string | boolean>(false);
const formTrackingNumber = useForm({shipping_id: "", tracking_number: ""});
const isModalShipment = ref(false);
const optionShippingList = ref([]);

const onSubmitShipment = () => {
    formTrackingNumber
        .transform((data) => ({
            shipper_id: data.shipping_id?.id,
            tracking: data.shipping_id?.api_shipper ? undefined : data.tracking_number
        }))
        .post(route(props.shipments.submit_route.name, {...props.shipments.submit_route.parameters}), {
            preserveScroll: true,
            onStart: () => {
                isLoadingButton.value = "addTrackingNumber";
            },
            onSuccess: () => {
                isModalShipment.value = false;
                formTrackingNumber.reset();
            },
            onError: (errors) => {
                // TODO: Make condition if the error related to delivery address then set to true
                // set(listError.value, 'box_stats_delivery_address', true) // To make the Box stats delivery address error
                notify({
                    title: ctrans("Something went wrong."),
                    text: errors.message,
                    type: "error"
                });
            },
            onFinish: () => {
                isLoadingButton.value = false;
            }
        });
}

const onSaveAddress = (submitShipment: Function) => {
    const filterDataAddress = {...xxxCopyAddress.value}
    delete filterDataAddress.formatted_address
    delete filterDataAddress.country
    delete filterDataAddress.country_code
    delete filterDataAddress.id
    delete filterDataAddress.can_edit
    delete filterDataAddress.can_delete

    const updateRoute = {
        name: 'grp.models.delivery_note.update_shipping_fields_retry_store_shipping',
        parameters: {deliveryNote: props.delivery_note.id}
    }
    router.patch(
        route(updateRoute.name, updateRoute.parameters),
        {
            address: filterDataAddress
        },
        {
            preserveScroll: true,
            onStart: () => isLoadingButton.value = true,
            onFinish: () => {
                isLoadingButton.value = false

            },
            onSuccess: () => {
                submitShipment()
            },
            onError: () => notify({
                title: ctrans("Something went wrong"),
                text: ctrans("Failed to update the address, try again."),
                type: "error"
            })
        }
    )
}


const onSubmitAddressThenShipment = () => {
    onSaveAddress(onSubmitShipment)
}


const listError = ref({
    box_stats_parcel: false
});
provide("listError", listError.value);

// Section: to show Modal 'Add Shipment' if failed Dispatch (because no shipment yet)
const openModalAddShipment = ref(false);
provide("openModalAddShipment", openModalAddShipment);

// Method: display error depends on the response on button Finalise and Dispatch
const handleFinaliseError = (e: unknown) => {
    if (typeof e === 'string') {
        notify({ title: ctrans('Something went wrong'), text: e, type: 'error' })
        return
    }

    const errors = (e as Record<string, unknown>) || {}
    const keys = Object.keys(errors)

	if (keys.includes('shipment')) {
		openModalAddShipment.value = true
	}

    if (keys.length === 0) {
        notify({
            title: ctrans('Something went wrong'),
            text: (e as { message?: string })?.message || 'Please try again later or contact administrator.',
            type: 'error',
        })
        return
    }

    if (keys.length === 1) {
        const value = errors[keys[0]]
        notify({
            title: ctrans('Something went wrong'),
            text: Array.isArray(value) ? (value as string[]).join(', ') : String(value),
            type: 'error',
        })
        return
    }

    Object.entries(errors).forEach(([field, value]) => {
        notify({
            title: field,
            text: Array.isArray(value) ? (value as string[]).join(', ') : String(value),
            type: 'error',
        })
    })
}

// const isModalEditAddress = ref(false)
const xxxCopyAddress = ref({...props.address.delivery})

// ✅ Toggle for picking view — with localStorage persistence
const pickingView = ref(props.box_stats?.is_replacement ? true : false);

// ✅ Get initial value from localStorage
const storedPickingView = localStorage.getItem('delivery-note:pickingView');
if (storedPickingView !== null) {
    pickingView.value = storedPickingView === 'true';
}

// ✅ Watch and persist to localStorage
watch(pickingView, (val) => {
    localStorage.setItem('delivery-note:pickingView', String(val));
});

const isWorkerViewToggleAvailable = computed(() =>
    !props.box_stats?.is_replacement
    && props.delivery_note_state.value !== 'dispatched'
    && props.delivery_note_state.value !== 'cancelled'
);

const showWorkerView = computed(() => pickingView.value || !isWorkerViewToggleAvailable.value);

const showWarningMessage = ref(true);

// Section: Warehouse note from customer service, raised once so the picker/packer cannot miss it
const PICKING_PACKING_STATES = ["handling", "handling_blocked", "picked", "packing"]

const warehouseNote = computed(() => {
	const note = props.notes?.note_list?.find(item => item.field === "private_warehouse_note")

	return note?.note?.trim() ? note : null
})

const isModalWarehouseNote = ref(false)

// Only pressing "Understood" retires the note, so a picker who closes the modal without reading it
// gets it back on the next refresh. The note is fingerprinted rather than stored whole, so a note
// the customer service rewrites afterwards is raised again without keeping 4000 characters around.
const ACKNOWLEDGED_WAREHOUSE_NOTES_KEY = "delivery-note:warehouse-note-acknowledged"
const ACKNOWLEDGED_WAREHOUSE_NOTES_LIMIT = 100

const fingerprintNote = (note: string) => {
	let hash = 5381

	for (let index = 0; index < note.length; index++) {
		hash = ((hash * 33) ^ note.charCodeAt(index)) >>> 0
	}

	return `${note.length}.${hash.toString(36)}`
}

const readAcknowledgedWarehouseNotes = (): Record<string, string> => {
	try {
		return JSON.parse(localStorage.getItem(ACKNOWLEDGED_WAREHOUSE_NOTES_KEY) ?? "{}")
	} catch {
		return {}
	}
}

const rememberWarehouseNote = (note: string) => {
	const acknowledged = readAcknowledgedWarehouseNotes()
	acknowledged[props.delivery_note.id] = fingerprintNote(note)

	// Delivery note ids are numeric, so the browser keeps them in ascending order and trimming from
	// the front drops the oldest delivery notes the picker worked on.
	const kept = Object.entries(acknowledged).slice(-ACKNOWLEDGED_WAREHOUSE_NOTES_LIMIT)

	localStorage.setItem(ACKNOWLEDGED_WAREHOUSE_NOTES_KEY, JSON.stringify(Object.fromEntries(kept)))
}

const acknowledgeWarehouseNote = () => {
	isModalWarehouseNote.value = false

	if (warehouseNote.value) {
		rememberWarehouseNote(warehouseNote.value.note)
	}
}

// Nobody needs the note read back to them right after they wrote it, so a warehouse note saved from
// this page counts as read the moment it is sent, before the reload brings the new text in.
const onNoteSubmitted = ({ field, note }: { field: string, note: string }) => {
	if (field !== "private_warehouse_note") {
		return
	}

	rememberWarehouseNote(note)
}

watch(
	() => [props.delivery_note.state, warehouseNote.value?.note],
	(e) => {
		if (!props.is_editable || !warehouseNote.value) {
			return
		}

		if (!PICKING_PACKING_STATES.includes(props.delivery_note.state)) {
			return
		}

		const acknowledged = readAcknowledgedWarehouseNotes()

		if (acknowledged[props.delivery_note.id] === fingerprintNote(warehouseNote.value.note)) {
			return
		}

		isModalWarehouseNote.value = true
	},
	{ immediate: true }
);


const debReloadPage = debounce(() => {
    router.reload({
        except: ['auth', 'breadcrumbs', 'flash', 'layout', 'localeData', 'pageHead', 'ziggy']
    })
}, 1200)

/*
 * The note moving on swaps the header actions as much as it swaps the rows: packing the last item
 * retires "Set as packed" in favour of "Finalise and Dispatch". Keeping pageHead out of the reload,
 * as the version above does, would leave the packer looking at a button they have already used with
 * no way forward until they refresh the page themselves.
 *
 * Not debounced, unlike the reloads that fire on every scan: this one only fires on the scan that
 * empties the list, so there is no burst to absorb and no reason to make the packer wait for the
 * button that lets them carry on.
 */
const reloadPageAndHead = () => {
    router.reload({
        except: ['auth', 'breadcrumbs', 'flash', 'layout', 'localeData', 'ziggy']
    })
}

// Only the header actions change when the last item leaves the shelf, so nothing else is asked for
// and the picker keeps the table rows and scroll position the scans just built up. Fires once, on the
// scan that empties the list, so it is not debounced either.
const reloadPageHead = () => {
	router.reload({
		only: ['pageHead']
	})
}

type ScanOutcome = {
	status: string
	item?: { id: number } | null
	row?: Record<string, any> | null
	delivery_note_state?: string
	remaining_to_pick?: number
	counts?: { all: number, todo: number, done: number }
}

// A scan touches one item, so only the scanned row and the counters change. Patching that row in
// place keeps the operator on the same scroll position instead of re-rendering the whole page.
const patchRowScannedBy = (outcome: ScanOutcome, successStatus: string) => {
	if (outcome.status !== successStatus || !outcome.item?.id) {
		return
	}

	const tableData = props[currentTab.value as keyof typeof props] as { data: any[], meta?: { total?: number } } | undefined
	const rows = tableData?.data
	const rowIndex = rows?.findIndex((row: any) => row.id === outcome.item?.id) ?? -1

	if (rows && rowIndex > -1) {
		if (outcome.row) {
			Object.assign(rows[rowIndex], outcome.row)
		} else {
			rows.splice(rowIndex, 1)

			if (tableData?.meta && typeof tableData.meta.total === 'number') {
				tableData.meta.total = Math.max(0, tableData.meta.total - 1)
			}
		}

		router.replace({ preserveScroll: true, preserveState: true })
	}
}

const onItemPackedByScan = (outcome: ScanOutcome) => {
	patchRowScannedBy(outcome, 'packed')

	if (outcome.counts) {
		tabCounts.value = { ...outcome.counts }
	}

	// The backend sets the note as packed by itself once the last item is done, but an item written
	// off as not picked can empty the todo list without triggering that, so both are worth reloading on.
	if (outcome.delivery_note_state === 'packed' || outcome.counts?.todo === 0) {
		reloadPageAndHead()
	}
}

// Finishing the picking does not move the delivery note on its own, the picker still presses
// "Finish picking" for that, and that button only exists once nothing is left to pick. The scan that
// empties the note has to bring the header back or the picker would be stuck on a page with no way
// forward until they refresh it themselves.
const onItemPickedByScan = (outcome: ScanOutcome) => {
	patchRowScannedBy(outcome, 'picked')

	if (outcome.counts) {
		tabCounts.value = { ...outcome.counts }
	}

	if (outcome.remaining_to_pick === 0) {
		reloadPageHead()
	}
}

const selectSocketBasedPlatform = (porto) => {
    return {
        event: `grp.dn.${porto.id}`,
        action: '.dn-note-update'
    }
}

onMounted(() => {
    initSocketListener();
})

onUnmounted(() => {
    stopSocketListener();
})


watch(
	(item) => props.tabs,
	(item: TSTabs) => {
		if (item.current !== currentTab.value) currentTab.value = item.current;
	},
	{ immediate: true }
);

let socketChannel: any = null
let socketChannelTwo: any = null
let socketChannelTwoEvent: string | null = null

const initSocketListener = () => {
	const socketConfig = selectSocketBasedPlatform(props.delivery_note)

    if (!socketConfig) {
        console.warn('Socket config not found for platform:', props.delivery_note.id)
    }

    if (['finalised', 'dispatched', 'cancelled'].includes(props.delivery_note.state)) return; // No need initiate listener if finished

    if (props.order_slug) {
        socketChannel = window.Echo
            .private(`grp.${props.order_slug}.transaction_update`)
            .listen(".transaction_update", async (eventData: any) => {
                notify({
                    title: eventData.title,
                    text: eventData.body,
                    type: 'warn'
                })
                debReloadPage()
            });
    }

	if (socketConfig) {
		socketChannelTwoEvent = socketConfig.event
		socketChannelTwo = window.Echo
		.private(socketConfig.event)
		.listen(socketConfig.action, (eventData: any) => {
            debReloadPage()
        });
	}
}

const stopSocketListener = () => {
    if (socketChannel) {
        socketChannel.stopListening(".transaction_update");
		window.Echo.leave(`grp.${props.order_slug}.transaction_update`);
		socketChannel = null;
	}

	if (socketChannelTwo && socketChannelTwoEvent) {
		window.Echo.leave(socketChannelTwoEvent);
		socketChannelTwo = null;
		socketChannelTwoEvent = null;
	}
}

</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="keptPageHead" isButtonGroupWithBorder>
		<template #afterTitle2>
			<div v-if="hasReturn?.reference"
				v-tooltip="ctrans('Go to Return')"
				@click="() => {
					router.visit(route(hasReturn.route.name, hasReturn.route.parameters))
				}"
				class="hover:underline cursor-pointer"
			>
				<FontAwesomeIcon :icon="faExchange" class="opacity-75" fixed-width />
				<span class="ml-2 font-normal text-lg leading-none text-gray-500">
					{{ ctrans("Returned") }}
				</span>
			</div>
			<FontAwesomeIcon
				v-if="delivery_note.is_premium_dispatch"
				v-tooltip="ctrans('Priority dispatch')"
				icon="fas fa-star"
				class="text-yellow-500 animate-bounce"
				fixed-width
				aria-hidden="true" />
			<FontAwesomeIcon
				v-if="delivery_note.has_extra_packing"
				v-tooltip="ctrans('Extra packing')"
				icon="fas fa-box-heart"
				class="text-yellow-500 animate-bounce"
				fixed-width
				aria-hidden="true" />
			<FontAwesomeIcon
				v-if="delivery_note.has_gift_message"
				v-tooltip="ctrans('Gift message')"
				icon="fas fa-gift"
				class="text-yellow-500 animate-bounce"
				fixed-width
				aria-hidden="true" />
			<a
				v-if="delivery_note.has_gift_message && delivery_note.gift_message_print_route"
				:href="route(delivery_note.gift_message_print_route.name, delivery_note.gift_message_print_route.parameters)"
				target="_blank"
				v-tooltip="ctrans('Print gift message')"
				class="ml-2 text-sm font-medium text-gray-700 hover:underline"
			>
				{{ ctrans('Print gift message') }}
			</a>
		</template>
		
		<template #button-finalise-and-dispatch="{ action }">
			<ButtonWithLink
				:label="action.label"
				:style="action.style"
				v-tooltip="action.tooltip"
				:routeTarget="action.route"
				@error="handleFinaliseError"
			/>
		</template>

		<template #wrapped-return="{ action }">
			<ButtonWithLink
				type="tertiary"
				v-tooltip="ctrans('Process the return if the product is sent back to the warehouse due to failed delivery or other reasons')"
				icon="fal fa-exchange"
				:routeTarget="{
					name: 'grp.models.delivery_note.return.process',
					parameters: {
						deliveryNote: props.delivery_note.id
					},
					method: 'patch'
				}"
				@error="(e) => {
					notify({
						title: ctrans('Failed to set return'),
						text: e?.delivery_note || e?.message || ctrans('Please try again later or contact administrator'),
						type: 'error',
					})
				}"
				@success="() => {
					notify({ 
						title: ctrans('Updated'), 
						text: ctrans('Successfully created return'), 
						type: 'success' 
					})
				}"
			>
				<template #label>
					<span class="whitespace-nowrap">{{ ctrans('Create return') }}</span>
				</template>
			</ButtonWithLink>
		</template>

		<template #otherBefore v-if="!box_stats.is_replacement">
			<!-- toggle picking view -->
			<div
				v-if="isWorkerViewToggleAvailable"
				class="flex items-center gap-3 bg-gray-50 border border-gray-200 px-4 py-2 rounded-md">
				<FontAwesomeIcon :icon="faBoxOpen" class="text-gray-400" fixed-width />
				<div class="flex items-center justify-between w-full">
					<span class="text-sm text-gray-700 font-medium mx-2">
						{{ ctrans("Worker View") }}
					</span>
					<ToggleSwitch v-model="pickingView">
						<template #handle="{ checked }">
							<FontAwesomeIcon
								:icon="checked ? faCheck : faTimes"
								:class="checked ? '' : 'text-red-500'"
								class="text-xs"
								fixed-width />
						</template>
					</ToggleSwitch>
				</div>
			</div>
			<a v-if="route().params.deliveryNote"
				:href="route('grp.pdfs.packing-lists', { deliveryNote: route().params.deliveryNote })"
				target="_blank"
				rel="noopener noreferrer"
				v-tooltip="ctrans('Download the packing list')">
				<Button :label="ctrans('Packing list')" icon="fal fa-file-pdf" type="tertiary" />
			</a>
		</template>

		<template #other>
			<StaffTaskPanel v-if="staff_task" :model-type="staff_task.model_type" :model-id="staff_task.model_id" :joined="!!(staff_chat?.audiences?.length || staff_chat?.chats?.length)" class="mr-2">
				<StaffChatContextButtons v-if="staff_chat" :context="staff_chat" vops joined />
			</StaffTaskPanel>
			<StaffChatContextButtons v-else-if="staff_chat" :context="staff_chat" vops />
		</template>

		<template #button-to-queue="{ action }">
			<Button
				@click="isModalToQueue = true"
				:label="action.label"
				:icon="action.icon"
				:iconRight="action.iconRight"
				:type="action.type" />
		</template>

		<template #button-group-change-picker="{ action }">
			<Button
				@click="isModalToQueue = true"
				:label="action.label"
				:icon="action.icon"
				type="tertiary"
				class="border-transparent rounded-l-none" />
		</template>

		<template #wrapped-change-picker="{ action }">
			<Button
				@click="isModalToQueue = true"
				:label="action.label"
				:icon="action.icon"
				type="primary" />
		</template>

		<template #wrapped-cancel="{ action }">
			<ModalConfirmationDelete
				:routeDelete="action.route"
				:title="ctrans('Are you sure you want to cancel the delivery?')"
				:description="
					ctrans(
						'This will rollback the Order to submitted state as well as cancelling this Delivery Note. This action cannot be undone.'
					)
				"
				isFullLoading
				:extraBody="{ create_return: createReturnOnCancel }"
				:noLabel="ctrans('Yes, cancel delivery')"
				noIcon="x"
				:cancelLabel="ctrans('No, keep delivery')">
				<template #warning>
					<label class="mt-4 flex items-start gap-x-2 cursor-pointer">
						<PureCheckbox v-model="createReturnOnCancel" class="mt-0.5" />
						<span class="text-sm text-gray-700">
							{{ ctrans("Create Return") }}
							<span class="block text-xs text-gray-500">
								{{
									ctrans(
										"Picked goods stay off the shelf until someone walks them back. Untick to send them back to their locations straight away."
									)
								}}
							</span>
						</span>
					</label>
				</template>

				<template #default="{ isOpenModal, changeModel }">
					<Button
						@click="changeModel"
						:label="action.label"
						:type="action.style"
						class="whitespace-nowrap" />
				</template>
			</ModalConfirmationDelete>
		</template>

		<template #wrapped-undo-waiting="{ action }">
			<ModalConfirmation
				:routeYes="action.route"
				:body="{}"
				:title="ctrans('Send this delivery note back to picking?')"
				:description="
					ctrans(
						'Items waiting for the warehouse go back to the picker to be picked. Items waiting for customer services stay with them.'
					)
				"
				:noLabel="ctrans('No, keep waiting')">
				<template #default="{ changeModel }">
					<Button
						@click="changeModel"
						:label="action.label"
						:icon="action.icon"
						:type="action.style"
						class="whitespace-nowrap" />
				</template>
			</ModalConfirmation>
		</template>

		<template #button-start-packing="{ action }">
			<ButtonStartPacking :action="action" />
		</template>

		<template #button-put-back-incomplete-sets="{ action }">
			<ButtonPutBackIncompleteSets :action="action" />
		</template>

		<!-- Button: Select trolley (only for Ecom) -->
		<template v-if="props.shop.type !== 'dropshipping'"  #button-start-picking="{ action }">
			<ButtonSelectTrolleys
				:warehouse="warehouse"
				:deliveryNote="delivery_note"
			>

			</ButtonSelectTrolleys>
		</template>

		<!-- Button: Select picked bays (only for Ecom) -->
		<template v-if="props.shop.type !== 'dropshipping'"  #button-trigger-set-as-picked-or-packed="{ action }">
			<ButtonSelectBays
				:warehouse="warehouse"
				:deliveryNote="delivery_note"
			>

			</ButtonSelectBays>
		</template>

	</PageHeading>

	<div v-if="delivery_note_state.value === 'cancelled' && $page.props.errors?.message" role="alert" class="mx-4 mt-3 text-sm text-red-600">{{ $page.props.errors.message }}</div>

    <div v-if="aurora_notice" class="m-3 flex items-center gap-4 rounded-lg border-4 border-red-600 bg-red-50 p-4 text-red-800">
        <FontAwesomeIcon :icon="faExclamationTriangle" class="text-4xl text-red-600" fixed-width aria-hidden="true" />
        <div>
            <div class="text-xl font-bold uppercase">{{ ctrans("Process in Aurora") }}</div>
            <div class="text-base">{{ aurora_notice }}</div>
        </div>
    </div>

    <div v-if="cross_dispatch_for" class="mx-3 mt-3 flex items-center gap-x-2 rounded-md border border-sky-300 bg-sky-50 px-3 py-2 text-sm font-semibold text-sky-900">
        <FontAwesomeIcon icon="fal fa-exchange-alt" fixed-width aria-hidden="true" />
        {{ cross_dispatch_for.part_of
            ? ctrans("Shipped for :company, part of their order :reference", { company: cross_dispatch_for.company, reference: cross_dispatch_for.part_of })
            : ctrans("Shipped for :company", { company: cross_dispatch_for.company }) }}
    </div>

    <div v-if="read_only_notice" class="mx-3 mt-3 flex items-center gap-x-2 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600">
        <FontAwesomeIcon :icon="faEye" class="text-gray-400" fixed-width aria-hidden="true" />
        {{ read_only_notice }}
    </div>

	<!-- Section: Consumables the packer must add to the box -->
	<div v-if="consumables?.length" class="p-2 pb-0">
		<div class="inline-flex flex-wrap items-center gap-x-4 gap-y-2 rounded-md border-2 border-amber-500 bg-amber-300 px-4 py-3 shadow-sm">
			<div class="flex items-center gap-2">
				<FontAwesomeIcon :icon="faBoxOpen" class="text-xl text-amber-900" fixed-width aria-hidden="true" />
				<span class="text-sm font-bold uppercase tracking-wider text-amber-900">{{ ctrans("Packer must add") }}</span>
			</div>
			<span v-for="consumable in consumables" :key="consumable.code"
				class="flex items-center gap-2 rounded bg-amber-950 px-3 py-1 text-amber-50">
				<span class="text-2xl font-bold leading-none tabular-nums">{{ consumable.quantity }}</span>
				<span class="text-base font-semibold leading-none">&times; {{ consumable.code }}</span>
			</span>
		</div>
	</div>

	<!-- Section: Pallet Warning -->
	<div v-if="alert?.status" class="p-2 pb-0">
		<AlertMessage :alert />
	</div>

	<div v-if="warning && showWarningMessage" class="p-1">
		<Message
			severity="warn"
			class="p-1 rounded-md border-l-4 border-yellow-500 bg-yellow-50 text-yellow-800"
			:closable="true"
			@close="showWarningMessage = false">
			<div class="flex items-start gap-3">
				<!-- Icon -->
				<FontAwesomeIcon
					:icon="faExclamationTriangle"
					class="text-yellow-500 w-4 h-4 flex-shrink-0" fixed-width />

				<!-- Main Content -->
				<div class="flex gap-2 flex-wrap items-center">
					<!-- Warning Text -->
					<div class="text-sm font-medium">
						{{ warning?.text }}
					</div>

					<!-- Session Links in One Line -->
					<div class="flex flex-wrap items-center gap-2 font-bold underline">
						<template v-for="(item, idx) in warning?.picking_sessions" :key="idx">
							<Link
								:href="route(item.route.name, item.route.parameters)"
								class="text-sm hover:underline">
								{{ item.reference }}
							</Link>
						</template>
					</div>
				</div>
			</div>
		</Message>
	</div>

	<!-- Section: Box Note -->
	<div
		v-if="showWorkerView"
		class="relative">
		<Transition name="headlessui">
			<div
				xv-if="notes?.note_list?.some(item => !!(item?.note?.trim()))"
				class="p-2 grid grid-cols-2 sm:grid-cols-3 gap-y-2 gap-x-2 h-fit lg:max-h-64 w-full lg:justify-center border-b border-gray-300">
				<BoxNote
					v-for="(note, index) in notes.note_list"
					:key="index + note.label"
					:noteData="note"
					:updateRoute="routes.update"
					@submitted="onNoteSubmitted"
				/>
			</div>
		</Transition>
	</div>

	<!-- Section: Timeline -->
	<div v-if="timelines" class="mt-4 sm:mt-1 border-b border-gray-200 pb-2">
		<TimelineResponsive
			:options="keptTimelines"
			:state="delivery_note.state"
			:slidesPerView="6"
			:format-time="'MMMM d yyyy, HH:mm'" />
	</div>

	<!-- Section: Box Stats -->
	<MarginSummary v-if="margin_summary && !(box_stats && showWorkerView)" :summary="keptMarginSummary" class="mx-4 my-2" />
	<BoxStatsDeliveryNote
		v-if="box_stats && showWorkerView"
		:showChangePickerPacker="showChangePickerPacker"
		:allowActions="allowActions"
		:boxStats="keptBoxStats"
		:routes
		:deliveryNote="keptDeliveryNote"
		:updateRoute="routes.update"
		:is_external_order
		:shipments
		:warehouse
		:quick_pickers
		:isEditable="is_editable"
	>
		<template #margin>
			<MarginSummary v-if="margin_summary" :summary="keptMarginSummary" inline />
		</template>
	</BoxStatsDeliveryNote>

	<!-- Section: Pick this delivery note with a scanner instead of the table buttons -->
	<div v-if="scan_to_pick" class="px-2 pt-2 flex justify-end">
		<button
			type="button"
			class="inline-flex items-center gap-x-2 rounded-md border px-3 py-1.5 text-sm font-semibold transition-colors disabled:opacity-60"
			:class="isScanToPickOn
				? 'border-emerald-500 bg-emerald-600 text-white hover:bg-emerald-700'
				: 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50'"
			:disabled="isSavingScanToPick"
			v-tooltip="isScanToPickOn ? ctrans('Stop picking by scanner') : ctrans('Pick this delivery note by scanning the items')"
			@click="toggleScanToPick">
			<FontAwesomeIcon icon="fal fa-barcode-read" fixed-width aria-hidden="true" />
			{{ isScanToPickOn ? ctrans("Scan to pick: on") : ctrans("Scan to pick: off") }}
		</button>
	</div>

	<ScanToPickDeliveryNote
		v-if="scan_to_pick && isScanToPickOn"
		:scanRoute="scan_to_pick.scan_route"
		:tab="currentTab"
		@scanned="onItemPickedByScan"
	/>

	<!-- Section: Scan a barcode to pack the matching item straight away -->
	<ScanToPackDeliveryNote
		v-if="scan_to_pack"
		:scanRoute="scan_to_pack.scan_route"
		:tab="currentTab"
		@scanned="onItemPackedByScan"
	/>

	<Tabs :current="currentTab" :navigation="tabsNavigation" @update:tab="handleTabUpdate" />

	<div class="pb-12">
		<EmptyState
			v-if="isTodoTabCleared"
			:data="{ title: clearedTodoTabTitle }">
			<template #button-empty-state>
				<div v-if="clearedTodoTabAction || hasClearedTodoTabBaySelector" class="mt-4 flex justify-center">
					<ButtonWithLink
						v-if="clearedTodoTabAction"
						:label="clearedTodoTabAction.label"
						:style="clearedTodoTabAction.style"
						v-tooltip="clearedTodoTabAction.tooltip"
						:routeTarget="clearedTodoTabAction.route"
						@error="handleFinaliseError" />
					<ButtonSelectBays
						v-else
						:warehouse="warehouse"
						:deliveryNote="delivery_note" />
				</div>
			</template>
		</EmptyState>

		<component
			v-else
			:is="component"
			:data="props[currentTab as keyof typeof props]"
			:tab="currentTab"
			scrollOnMobile
			:isEditable="is_editable"
			:tariffCodesExport="tariff_codes_export"
			:routes
			:packaging="tablePackaging"
			:inserts="tableInserts"
			:state="delivery_note.state"
			:shop_type="shop_type"
			:allowWaiting="allow_waiting"
			:allowPickerSetNotPicked="allow_picker_set_not_picked"
			:canCancelItems="can_cancel_items"
			:order_slug="order_slug"
			:warehouse
			:deliveryNote="tableDeliveryNote"
			:boxPackingList="tableBoxPackingList"
			:total_unit_counts="total_unit_counts"
			@update:quantity-to-resend="handleQuantityToResendUpdate"
			@validation-error="handleValidationError"
			@open-tab="handleTabUpdate" />
	</div>

	<!-- Modal: Warehouse note from customer service -->
	<Modal
		:isOpen="isModalWarehouseNote"
		@onClose="isModalWarehouseNote = false"
		width="w-full max-w-lg">
		<div class="flex flex-col gap-y-4">
			<div class="flex items-center gap-x-3">
				<FontAwesomeIcon
					:icon="faExclamationTriangle"
					class="text-xl text-amber-500"
					fixed-width
					aria-hidden="true" />
				<div class="text-lg font-semibold">
					{{ ctrans("Note from customer service") }}
				</div>
			</div>

			<div
				class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-base text-gray-800 whitespace-pre-line break-words max-h-72 overflow-y-auto">
				{{ warehouseNote?.note }}
			</div>

			<div class="flex justify-end mt-4">
				<Button
					:label="ctrans('Understood')"
					icon="fas fa-check"
					full
					size="lg"
					@click="acknowledgeWarehouseNote" />
			</div>
		</div>
	</Modal>

	<!-- Modal: Select picker -->
	<Modal :isOpen="isModalToQueue" @close="isModalToQueue = false" width="w-full max-w-lg" :title>
		<div class="mt-1 flex flex-col items-start w-full pr-3 gap-y-1.5">
			<div class="mx-auto font-semibold text-lg">
				{{ ctrans("Select Picker") }}
			</div>
			<div class="mt-4 flex items-center w-full gap-x-1.5">
				<dd class="flex-1">
					<!-- Label for Picker -->
					<div class="text-sm font-medium">
						{{ ctrans("Select picker") }}
					</div>
					<PureMultiselectInfiniteScroll
						v-model="selectedPicker"
						xxxupdate:modelValue="
                            (selectedPicker) => onSubmitPickerPacker(selectedPicker, 'picker')
                        "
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
							disable == 'settled'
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
							<Button
								v-for="picker in quick_pickers"
								:key="picker.id"
								@click="selectedPicker = picker"
								class="px-3 py-1.5 bg-blue-100 hover:bg-blue-200 text-blue-800 text-sm rounded-md border border-blue-300 transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500"
								:class="{
									'bg-blue-500 text-white': selectedPicker?.id === picker.id,
								}">
								{{ picker.contact_name }}
							</Button>
						</div>
					</div>
				</dd>
			</div>
			<div class="w-full mt-2">
				<Button
					@click="onUpdatePicker()"
					:label="
						delivery_note_state.value === 'queued'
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

	<!-- Modal: Shipment -->
	<Modal
		v-if="['packed', 'finalised', 'dispatched'].includes(delivery_note_state.value)"
		:isOpen="isModalShipment"
		@onClose="isModalShipment = false"
		width="w-full max-w-2xl">
		<div>
			<div class="text-center font-bold mb-4">
				{{ ctrans("Add shipment") }}
			</div>

			<div class="w-full mt-3">
				<span class="text-xs px-1 my-2">{{ ctrans("Shipping options") }}: </span>
				<div class="grid grid-cols-3 gap-x-2 gap-y-2 mb-2">
					<div
						v-if="isLoadingData === 'addTrackingNumber'"
						v-for="sip in 3"
						class="skeleton w-full max-w-52 h-20 rounded"></div>
					<div
						v-else
						v-for="(shipment, index) in optionShippingList.filter(
							(shipment) => shipment.api_shipper
						)"
						@click="
							() =>
								isLoadingButton == 'addTrackingNumber'
									? null
									: (formTrackingNumber.shipping_id = shipment)
						"
						class="relative isolate w-full max-w-52 h-20 border rounded-md px-5 py-3 cursor-pointer"
						:class="[
							formTrackingNumber.shipping_id?.id == shipment.id
								? 'bg-gray-200 border-gray-300'
								: 'hover:bg-gray-100 border-gray-300',
						]">
						<div class="font-bold tesm">{{ shipment.name }}</div>
						<div class="text-xs text-gray-500 italic">
							{{ shipment.phone }}
						</div>
						<div class="text-xs text-gray-500 italic">
							{{ shipment.tracking_url }}
						</div>
						<FontAwesomeIcon
							v-tooltip="ctrans('Barcode print')"
							icon="fal fa-print"
							class="text-gray-500 absolute top-3 right-3"
							fixed-width
							aria-hidden="true" />
						<div
							v-if="isLoadingButton == 'addTrackingNumber'"
							class="bg-black/40 rounded-md absolute inset-0 z-10"></div>
					</div>
				</div>

				<div class="">
					<PureMultiselectInfiniteScroll
						v-if="shipments?.fetch_route"
						v-model="formTrackingNumber.shipping_id"
						:fetchRoute="shipments?.fetch_route"
						required
						:disabled="isLoadingButton == 'addTrackingNumber'"
						:placeholder="ctrans('Select shipping')"
						object
						@optionsList="(e) => (optionShippingList = e)">
						<template #singlelabel="{ value }">
							<div class="w-full text-left pl-4">
								{{ value.name }}
								<span class="text-sm text-gray-400">({{ value.code }})</span>
							</div>
						</template>
						<template #option="{ option, isSelected, isPointed }">
							<div class="">
								{{ option.name }}
								<span class="text-sm text-gray-400">({{ option.code }})</span>
							</div>
						</template>
					</PureMultiselectInfiniteScroll>

					<p
						v-if="get(formTrackingNumber, ['errors', 'shipping_id'])"
						class="mt-2 text-sm text-red-500">
						{{ formTrackingNumber.errors.shipping_id }}
					</p>
				</div>

				<!-- Tracking number -->
				<div
					v-if="
						formTrackingNumber.shipping_id &&
						!formTrackingNumber.shipping_id?.api_shipper
					"
					class="mt-3">
					<span class="text-xs px-1 my-2">{{ ctrans("Tracking number") }} <span class="text-red-500">*</span>: </span>
					<PureInput
						v-model="formTrackingNumber.tracking_number"
						placeholder="ABC-DE-1234567"
						xxkeydown.enter="() => onSubmitAddService(action, closed)" />
					<p
						v-if="get(formTrackingNumber, ['errors', 'tracking_number'])"
						class="mt-2 text-sm text-red-600">
						{{ formTrackingNumber.errors.tracking_number }}
					</p>
				</div>

				<!-- Section: error -->
				<div
					v-if="Object.keys(get(formTrackingNumber, ['errors'], {}))?.length"
					class="mt-2 text-sm text-red-600">
					<p
						v-if="typeof formTrackingNumber?.errors?.address === 'string'"
						class="italic">
						*{{ formTrackingNumber?.errors?.address }}
					</p>
					<p v-else v-for="errorx in formTrackingNumber?.errors?.address">
						{{ errorx }}
					</p>
				</div>

				<!-- Field: Address -->
				<div
					v-if="formTrackingNumber?.errors?.address"
					class="my-3 p-2 rounded bg-gray-100"
					:class="formTrackingNumber?.errors?.address ? 'errorShake' : ''">
					<PureAddress v-model="xxxCopyAddress" :options="box_stats.address.options" xfieldLabel />
				</div>

				<!-- Button: Save -->
				<div class="flex justify-end mt-3">
					<Button
						:style="'save'"
						:loading="isLoadingButton == 'addTrackingNumber'"
						:label="'save'"
						:disabled="
							!formTrackingNumber.shipping_id ||
							!(formTrackingNumber.shipping_id?.api_shipper
								? true
								: formTrackingNumber.tracking_number)
						"
						full
						@click="
							() =>
								formTrackingNumber?.errors?.address
									? onSubmitAddressThenShipment()
									: onSubmitShipment()
						" />
				</div>

				<!-- Loading: fetching service list -->
				<div
					v-if="isLoadingData === 'addTrackingNumber'"
					class="bg-white/50 absolute inset-0 flex place-content-center items-center">
					<FontAwesomeIcon
						icon="fad fa-spinner-third"
						class="animate-spin text-5xl"
						fixed-width
						aria-hidden="true" />
				</div>
			</div>
		</div>
	</Modal>
</template>

<style scoped>
.p-toggleswitch {
	--p-toggleswitch-checked-background: #10b981;
	--p-toggleswitch-checked-hover-background: #059669;
}
</style>
