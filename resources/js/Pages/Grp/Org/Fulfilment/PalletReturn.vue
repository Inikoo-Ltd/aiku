<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Mon, 17 Oct 2022 17:33:07 British Summer Time, Sheffield, UK
  -  Copyright (c) 2022, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router, useForm, Link } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { capitalize } from "@/Composables/capitalize"
import Tabs from "@/Components/Navigation/Tabs.vue"
import type { Component } from "vue"
import { set } from "lodash-es"
import { computed, inject, provide, ref, watch } from "vue"
import { useTabChange } from "@/Composables/tab-change"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import Timeline from "@/Components/Utils/Timeline.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import BoxNote from "@/Components/Pallet/BoxNote.vue"
import AuraOrderEmail from "@/Components/Pallet/AuraOrderEmail.vue"
import TablePalletReturnPallets from "@/Components/Tables/Grp/Org/Fulfilment/TablePalletReturnPallets.vue"
import { routeType } from "@/types/route"
import { PageHeadingTypes } from "@/types/PageHeading"
import { BoxStats, PalletReturn, PDRNotes, UploadPallet } from "@/types/Pallet"
import BoxStatsPalletReturn from "@/Pages/Grp/Org/Fulfilment/Return/BoxStatsPalletReturn.vue"
import ScanToPickPalletReturn from "@/Components/Fulfilment/ScanToPickPalletReturn.vue"
import UploadExcel from "@/Components/Upload/UploadExcel.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { ctrans } from "@/Composables/useTrans"
import TableStoredItemReturnStoredItems from "@/Components/Tables/Grp/Org/Fulfilment/TableStoredItemReturnStoredItems.vue"
import { get } from 'lodash-es'
import PureInput from "@/Components/Pure/PureInput.vue"
import { Tabs as TSTabs } from "@/types/Tabs"
import { Action } from "@/types/Action"
import axios from "axios"
import TableFulfilmentTransactions from "@/Components/Tables/Grp/Org/Fulfilment/TableFulfilmentTransactions.vue"
import { notify } from "@kyvg/vue3-notification"
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue"
import ModalBulkAddTransactions from "@/Components/Fulfilment/ModalBulkAddTransactions.vue"
import TableAttachments from "@/Components/Tables/Grp/Helpers/TableAttachments.vue"
import UploadAttachment from "@/Components/Upload/UploadAttachment.vue"
import { Table as TableTS } from "@/types/Table"
import Message from "@/Components/Pure/Message.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
	faBuilding,
	faEnvelope,
	faIdCardAlt,
	faMapMarkerAlt,
	faNarwhal,
	faPaperclip,
	faPhone,
	faUndo,
	faUndoAlt,
	faUser,
	faArrowAltRight,
	faArrowAltLeft,
    faTrashAlt,
	faShippingFast,
	faWeight,
	faPrint,
	faAlignSlash,
	faExclamationTriangle,
} from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { AddressManagement } from "@/types/PureComponent/Address"
import ModalAfterConfirmationDelete from "@/Components/Utils/ModalAfterConfirmationDelete.vue"
import ModalSupervisorList from "@/Components/Utils/ModalSupervisorList.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Fieldset from "primevue/fieldset"
import Icon from "@/Components/Icon.vue"

library.add(
	faIdCardAlt,
	faUser,
	faPaperclip,
	faBuilding,
	faEnvelope,
	faPhone,
	faMapMarkerAlt,
	faNarwhal,
	faUndo,
	faUndoAlt,
	faArrowAltRight,
	faArrowAltLeft,
    faTrashAlt,
	faShippingFast,
	faWeight,
	faPrint,
	faAlignSlash,
	faExclamationTriangle,
)

const props = defineProps<{
	title: string
	tabs: TSTabs
	pallets?: {}
	stored_items?: {}
	services?: {}
	service_list_route: routeType
	physical_goods?: {}
	attachments?: TableTS
	attachmentRoutes: {
		attachRoute: routeType
		detachRoute: routeType
	}
	physical_good_list_route: routeType
	data: {
		data: PalletReturn
	}
	history?: {}
	pageHead: PageHeadingTypes
	updateRoute: routeType

	interest: {
		pallets_storage: boolean
		items_storage: boolean
		dropshipping: boolean
	}

	upload_spreadsheet?: UploadPallet
	can_edit_transactions: boolean
	box_stats: BoxStats
	notes_data: PDRNotes[]
	aura_email?: InstanceType<typeof AuraOrderEmail>["$props"]["aura"] | null
	route_check_stored_items: routeType
	routeStorePallet: routeType

	address_management: {
		can_open_address_management: boolean
		updateRoute: routeType
		addresses: AddressManagement
		address_update_route: routeType
		address_modal_title: string
	}

	option_attach_file?: {
		name: string
		code: string
	}[]
	stored_items_count?: number
	shipments: {
		button_label?: string
		fetch_route: routeType
		submit_route: routeType
		delete_route: routeType
	}
	picker_packer_routes?: {
		pickers_list: routeType
		packers_list: routeType
		update: routeType
	}
	warning?: {
		text: string
		picking_sessions: {
			reference: string
			route: routeType
		}[]
	}
	scan_to_pick?: {
		scan_route: routeType
	}
	requireShipping?: boolean
}>()

const locale = inject("locale", aikuLocaleStructure)
const layout = inject('layout', layoutStructure)
const parsed_stored_items_count = ref(props.stored_items_count || 0)
const showWarningMessage = ref(true)

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)
const timeline = ref({ ...props.data?.data })
const openModal = ref(false)
const isLoadingButton = ref<string | boolean>(false)
const isLoadingData = ref<string | boolean>(false)
const isModalUploadOpen = ref(false)
const numberUploads = ref(0)
const isStoredItemUpload = computed(() => props.data?.data?.type === 'stored_item')

const isFulfilmentOperationsPalletReturnPage = computed(() => {
    return route().current('grp.org.fulfilments.show.operations.pallet-returns.show')
        || route().current('grp.org.fulfilments.show.operations.pallet-return-with-stored-items.show')
        || route().current('grp.org.fulfilments.show.crm.customers.show.pallet_returns.show')
        || route().current('grp.org.fulfilments.show.crm.customers.show.pallet_returns.with_stored_items.show')
})
const component = computed(() => {
	const components: Component = {
		pallets: TablePalletReturnPallets,
		stored_items: TableStoredItemReturnStoredItems,
		services: TableFulfilmentTransactions,
		physical_goods: TableFulfilmentTransactions,
		history: TableHistories,
		attachments: TableAttachments,
	}
	return components[currentTab.value]
})

watch(
	props,
	(newValue) => {
		timeline.value = newValue.data.data
	},
	{ deep: true }
)

// Tabs: Services and Physical Goods
const bulkAddRoute = ref<routeType | null>(null)
const bulkAddTab = ref<"services" | "physical_goods">("services")
const isModalBulkAddOpen = ref(false)
const onOpenBulkAdd = (action: { route: routeType }, tab: "services" | "physical_goods") => {
	bulkAddRoute.value = action.route
	bulkAddTab.value = tab
	isModalBulkAddOpen.value = true
}

const isModalUploadFileOpen = ref(false)

// Section: Shipment
const isTiktokShipment = computed(() => {
	return props.shipments?.submit_route?.name === "grp.models.pallet-return.shipment_from_tiktok.store"
})
const shipmentButtonLabel = computed(() => {
	return props.shipments?.button_label ?? (isTiktokShipment.value ? ctrans("Get shipment from Tiktok") : ctrans("Shipment"))
})
const shipmentButtonTooltip = computed(() => {
	return props.box_stats.parcels?.length ? "" : ctrans("Please add at least one parcel")
})
const onGetShipmentFromTiktok = () => {
	isLoadingButton.value = "getShipmentFromTiktok"
	router.post(
		route(props.shipments.submit_route.name, props.shipments.submit_route.parameters),
		{},
		{
			preserveScroll: true,
			onError: () => {
				notify({
					title: ctrans("Something went wrong."),
					text: ctrans("Failed to get Shipment from Tiktok. Please try again."),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingButton.value = false
			},
		}
	)
}
const onClickShipmentButton = () => {
	if (!props.box_stats.parcels?.length) {
		set(listError.value, "box_stats_parcel", true)
		return
	}

	if (isTiktokShipment.value) {
		onGetShipmentFromTiktok()
		return
	}

	isModalShipment.value = true
	onOpenModalTrackingNumber()
}
const formTrackingNumber = useForm({ shipping_id: "", tracking_number: "" })
const isModalShipment = ref(false)
const optionShippingList = ref([])
const onOpenModalTrackingNumber = async () => {
	isLoadingData.value = "addTrackingNumber"
	try {
		const xxx = await axios.get(
			route(props.shipments.fetch_route.name, props.shipments.fetch_route.parameters)
		)
		optionShippingList.value = xxx?.data?.data || []
	} catch (error) {
		console.error(error)
		notify({
			title: ctrans("Something went wrong."),
			text: ctrans("Failed to retrieve shipper list"),
			type: "error",
		})
	}
	isLoadingData.value = false
}
const onSubmitShipment = () => {

	formTrackingNumber
		.transform((data) => ({
			shipper_id: data.shipping_id?.id,
			tracking: data.shipping_id?.api_shipper ? undefined : data.tracking_number,
		}))
		.post(route(props.shipments.submit_route.name, { ...props.shipments.submit_route.parameters }), {
			preserveScroll: true,
			onStart: () => {
				isLoadingButton.value = "addTrackingNumber"
			},
			onSuccess: () => {
				isModalShipment.value = false
				formTrackingNumber.reset()
			},
			onError: (errors) => {
				// TODO: Make condition if the error related to delivery address then set to true
				// set(listError.value, 'box_stats_delivery_address', true) // To make the Box stats delivery address error
				notify({
					title: ctrans("Something went wrong."),
					text: ctrans("Failed to add Shipment. Please try again."),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingButton.value = false
			},
		})
}

const listError = ref({
	box_stats_parcel: false
})
provide("listError", listError.value)

</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead">
		<template v-if="timeline.state === 'picked' && (box_stats?.shipments?.length < 1)" #otherBefore>
			<Button
				v-if="!data.data?.is_collection && !isFulfilmentOperationsPalletReturnPage"
				@click="onClickShipmentButton"
				v-tooltip="shipmentButtonTooltip"
				:label="shipmentButtonLabel"
				:loading="isLoadingButton == 'getShipmentFromTiktok'"
				icon="fal fa-shipping-fast"
				type="tertiary"
			/>
		</template>

		<!-- Button: Upload -->
		<template #button-upload="{ action }">
			<Button
				v-if="currentTab === 'pallets' || currentTab === 'stored_items'"
				@click="() => (isModalUploadOpen = true)"
				:style="action.style"
				:icon="action.icon"
				v-tooltip="action.tooltip" />
			<div v-else></div>
		</template>

		<!-- Button: Upload -->
		<template #button-pdf="{ action }">
			<a
				:style="action.style"
				:href="route(action.route.name, action.route.parameters)"
				target="_blank"
				v-tooltip="action.tooltip"
			>
				<Button
					:label="action.label"
					:icon="action.icon"
					xkey="`ActionButton${action.label}${action.style}`"
					type="tertiary"
				/>
			</a>
		</template>

		<!-- Button: delete Return -->
		<template #button-delete-return="{ action }">
			<div>
				<ModalConfirmationDelete :routeDelete="action.route" isFullLoading isWithMessage keyMessage="deleted_note">
					<template #default="{ isOpenModal, changeModel }">
						<Button
							@click="() => changeModel()"
							:style="action.style"
							:label="action.label"
							:icon="action.icon"
							:iconRight="action.iconRight"
							:key="`ActionButton${action.label}${action.style}`"
							:tooltip="action.tooltip" />
					</template>
				</ModalConfirmationDelete>
			</div>
		</template>

		<template #button-delete-dispatched="{ action }">
			<div>
				<template v-if="action.supervisor">
					<ModalAfterConfirmationDelete
						:routeDelete="action.route"
						:data="data?.data"
						isFullLoading
						isWithMessage>
						<template #default="{ isOpenModal, changeModel }">
							<Button
								@click="() => changeModel()"
								:style="action.style"
								:label="action.label"
								:icon="action.icon"
								:iconRight="action.iconRight"
								:key="`ActionButton${action.label}${action.style}`"
								:tooltip="action.tooltip" />
						</template>
					</ModalAfterConfirmationDelete>
				</template>
				<template v-else>
					<ModalSupervisorList
						:routeDelete="action.route"
						:routeSupervisor="action.supervisors_route"
						isFullLoading
						isWithMessage>
						<template #default="{ isOpenModal, changeModel }">
							<Button
								@click="() => changeModel()"
								:style="action.style"
								:label="action.label"
								:icon="action.icon"
								:iconRight="action.iconRight"
								:key="`ActionButton${action.label}${action.style}`"
								:tooltip="action.tooltip" />
						</template>
					</ModalSupervisorList>
				</template>
			</div>
		</template>

		<!-- Button: Add Pallet -->
		<template #button-group-add-pallet="{ action }">
			<Button
				v-if="currentTab === 'pallets'"
				:style="action.style"
				:label="action.label"
				:icon="action.icon"
				:iconRight="action.iconRight"
				:key="`ActionButton${action.label}${action.style}`"
				:tooltip="action.tooltip"
				@click="() => (openModal = true)" />
			<div v-else />
		</template>

		<!-- Button: Add services -->
		<template #button-group-add-service="{ action }">
			<Button
				:style="action.style"
				:label="action.label"
				:icon="action.icon"
				:key="`ActionButton${action.label}${action.style}`"
				:tooltip="action.tooltip"
				@click="() => onOpenBulkAdd(action, 'services')" />
		</template>

		<!-- Button: Add physical goods -->
		<template #button-group-add-physical-good="{ action }">
			<div class="relative ml-2">
				<Button
					:style="action.style"
					:label="action.label"
					:icon="action.icon"
					:key="`ActionButton${action.label}${action.style}`"
					:tooltip="action.tooltip"
					@click="() => onOpenBulkAdd(action, 'physical_goods')" />
			</div>
		</template>

		<template #button-submit-stored-items="{ action }">
			<ButtonWithLink
				:routeTarget="action.route"
				:label="`${ctrans('Submit')} (${parsed_stored_items_count})`"
				:icon="action.icon"
				:iconRight="action.iconRight"
				:style="action.style"
				:tooltip="parsed_stored_items_count ? '' : action.tooltip"
				:disabled="
					action.disabled // Need to improve
				" />
		</template>

		<template #other>
			<Button
				v-if="currentTab === 'attachments'"
				@click="() => (isModalUploadFileOpen = true)"
				:label="ctrans('Attach file')"
				icon="fal fa-upload"
				type="secondary" />
		</template>

		<template #afterTitle2>
			<Icon :data="data.data.state_icon"/>
		</template>
	</PageHeading>

	<div v-if="warning && showWarningMessage" class="p-1">
		<Message
			severity="warn"
			class="p-1 rounded-md border-l-4 border-yellow-500 bg-yellow-50 text-yellow-800"
			:closable="true"
			@close="showWarningMessage = false">
			<div class="flex items-start gap-3">
				<FontAwesomeIcon
					:icon="faExclamationTriangle"
					class="text-yellow-500 w-4 h-4 flex-shrink-0" fixed-width />

				<div class="flex gap-2 flex-wrap items-center">
					<div class="text-sm font-medium">
						{{ warning?.text }}
					</div>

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

	<!-- Section: Note -->
	<div class="h-fit lg:max-h-64 w-full flex lg:justify-center border-b border-gray-300">
		<BoxNote
			v-for="(note, index) in notes_data"
			:key="index + note.label"
			:noteData="note"
			:updateRoute="updateRoute" />
	</div>

	<div :class="aura_email ? 'grid lg:grid-cols-3' : ''">
	<div :class="aura_email ? 'min-w-0 lg:col-span-2' : ''">
	<!-- Section: Timeline -->
	<div class="border-b border-gray-200">
		<Timeline
			:options="timeline.timeline"
			:state="timeline.state"
			:slidesPerView="Object.entries(timeline.timeline).length" />
	</div>

	<!-- Section: Box Stats -->
	<BoxStatsPalletReturn :dataPalletReturn="data.data" :boxStats="box_stats" :address_management :shipments :picker_packer_routes="picker_packer_routes" />

	<Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />

	<ScanToPickPalletReturn
		v-if="scan_to_pick && (currentTab === 'pallets' || currentTab === 'stored_items')"
		:scanRoute="scan_to_pick.scan_route"
		:reloadProps="[currentTab, 'box_stats', 'pageHead', 'data']" />

	<component
		:is="component"
		:data="props[currentTab]"
		:state="timeline.state"
		:key="`${timeline.state}-${numberUploads}`"
		:tab="currentTab"
		:can_edit_transactions="can_edit_transactions"
		:route_checkmark="currentTab == 'pallets' ? routeStorePallet : route_check_stored_items"
		:palletReturn="data?.data"
		:detachRoute="attachmentRoutes?.detachRoute"
		@isStoredItemAdded="(e: boolean) => e ? parsed_stored_items_count++ : parsed_stored_items_count--">
		<template #button-empty-state-attachments="{ action }">
			<Button
				v-if="currentTab === 'attachments'"
				@click="() => (isModalUploadFileOpen = true)"
				:label="ctrans('Attach file')"
				icon="fal fa-upload"
				type="secondary" />
		</template>
	</component>
	</div>
	<AuraOrderEmail v-if="aura_email" :aura="aura_email" />
	</div>

	<UploadExcel
		v-if="upload_spreadsheet"
		v-model="isModalUploadOpen"
		:title="{
			label: isStoredItemUpload ? ctrans('Upload SKOs') : ctrans('Upload storing pallet'),
			information: isStoredItemUpload
				? ctrans('The list of column file: reference, quantity')
				: ctrans('The list of column file: reference'),
		}"
		:progressDescription="isStoredItemUpload ? ctrans('Adding SKOs to the Return') : ctrans('Adding pallets to the Return')"
		:upload_spreadsheet
		:additionalDataToSend="interest.pallets_storage ? ['stored_items'] : undefined"
		:propsRefreshAfterFinish="['pallets', 'stored_items', 'pageHead', 'tabs', 'box_stats', 'data', 'queryBuilderProps']"
		@refreshed="numberUploads++" />

	<UploadAttachment
		v-model="isModalUploadFileOpen"
		scope="attachment"
		:title="{
			label: 'Upload your file',
			information: 'The list of column file: customer_reference, notes, stored_items',
		}"
		progressDescription="Adding Pallet Deliveries"
		:attachmentRoutes
		:options="props.option_attach_file" />

	<ModalBulkAddTransactions
		v-if="bulkAddRoute"
		v-model="isModalBulkAddOpen"
		:title="bulkAddTab === 'services' ? ctrans('Add services') : ctrans('Add physical goods')"
		:fetchRoute="bulkAddTab === 'services' ? service_list_route : physical_good_list_route"
		:submitRoute="bulkAddRoute"
		:isService="bulkAddTab === 'services'"
		@success="handleTabUpdate(bulkAddTab)" />

	<!-- Modal: Shipment -->
	<Modal
		v-if="!data.data?.is_collection"
		:isOpen="isModalShipment"
		@onClose="isModalShipment = false"
		width="w-full max-w-2xl"
	>
		<div class="text-center font-bold mb-4">
			{{ ctrans('Add shipment') }}
		</div>

		<div class="w-full mt-3">
			<span class="text-xs px-1 my-2">{{ ctrans("Shipping options") }}: </span>

			<div class="grid grid-cols-3 gap-x-2 gap-y-2 mb-2">
				<div v-if="isLoadingData === 'addTrackingNumber'"
					v-for="sip in 3"
					class="skeleton w-full max-w-52 h-20 rounded"
				>
				</div>
				<div v-else
					v-for="(shipment, index) in optionShippingList.filter(shipment => shipment.api_shipper)"
					@click="() => formTrackingNumber.shipping_id = shipment"
					class="relative w-full max-w-52 h-20 border rounded-md px-5 py-3 cursor-pointer"
					:class="[
						formTrackingNumber.shipping_id?.id == shipment.id
							? 'bg-indigo-200 border-indigo-300'
							: 'hover:bg-gray-100 border-gray-300',
					]"

				>
					<div class="font-bold tesm">{{ shipment.name }}</div>
					<div class="text-xs text-gray-500 italic">
						{{ shipment.phone }}
					</div>
					<div class="text-xs text-gray-500 italic">
						{{ shipment.tracking_url }}
					</div>
					<FontAwesomeIcon v-tooltip="ctrans('Barcode print')" icon="fal fa-print" class="text-gray-500 absolute top-3 right-3" fixed-width aria-hidden="true" />
				</div>

			</div>

			<div class="">
				<PureMultiselectInfiniteScroll
					v-model="formTrackingNumber.shipping_id"
					:fetchRoute="shipments.fetch_route"
					required
					:placeholder="ctrans('Select shipping')"
					object
					@optionsList="(e) => optionShippingList = e"
				>
					<template #singlelabel="{ value }">
						<div class="w-full text-left pl-4">
							{{ value.name }}
							<span class="text-sm text-gray-400">({{ value.code }})</span>
						</div>
					</template>

					<template #option="{ option, isSelected, isPointed }">
						<div class="">
							{{ option.name }}
							<span class="text-sm text-gray-400">({{ option.code }})</span >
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
			<div v-if="formTrackingNumber.shipping_id && !formTrackingNumber.shipping_id?.api_shipper" class="mt-3">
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

			<!-- TODO: show the list of the error from delivery address -->
			<div
				v-if="Object.keys(get(formTrackingNumber, ['errors'], {}))?.length"
				class="mt-2 text-sm text-red-600">
				<p v-for="errorx in formTrackingNumber?.errors?.address">
					{{ errorx }}
				</p>
			</div>

			<div class="flex justify-end mt-3">
				<Button
					:style="'save'"
					:loading="isLoadingButton == 'addTrackingNumber'"
					:label="'save'"
					:disabled="
						!formTrackingNumber.shipping_id || !(formTrackingNumber.shipping_id?.api_shipper ? true : formTrackingNumber.tracking_number)
					"
					full
					@click="() => onSubmitShipment()" />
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
	</Modal>
</template>
