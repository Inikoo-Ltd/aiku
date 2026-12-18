<!--
  -  Author: Vika Aqordi <aqordivika@yahoo.co.id>
  -  Created: Mon, 17 Oct 2022 17:33:07 British Summer Time, Sheffield, UK
  -  Copyright (c) 2022, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import PalletReturnRecipient from "@/Components/Fulfilment/PalletReturns/PalletReturnRecipient.vue"
import JsBarcode from "jsbarcode"
import { computed, onMounted, onUnmounted, ref, inject, toRaw } from "vue"
import { capitalize } from "@/Composables/capitalize"
import CustomerAddressManagementModal from "@/Components/Utils/CustomerAddressManagementModal.vue"
import { PalletReturn, BoxStats } from "@/types/Pallet"
import { cloneDeep, set } from "lodash-es"
import { Link, router, useForm } from "@inertiajs/vue3"
import BoxStatPallet from "@/Components/Pallet/BoxStatPallet.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import DatePicker from '@vuepic/vue-datepicker'
import Modal from "@/Components/Utils/Modal.vue"
import { routeType } from "@/types/route"
import OrderSummary from "@/Components/Summary/OrderSummary.vue"
import ToggleSwitch from "primevue/toggleswitch"
import RadioButton from "primevue/radiobutton"
import Popover from '@/Components/Popover.vue'
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faQuestionCircle, faPencil, faPenSquare, faCalendarDay, faExternalLink, faExchange, faHashtag, faShippingFast, faGift, faPrint, faBrowser, faCheck, faHourglassHalf } from "@fal"
import { faCubes } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import DeliveryAddressManagementModal from "@/Components/Utils/DeliveryAddressManagementModal.vue"
import PalletEditCustomerReference from "@/Components/Pallet/PalletEditCustomerReference.vue"
import { notify } from "@kyvg/vue3-notification"
import Textarea from "primevue/textarea"

import jsPDF from 'jspdf'
import html2canvas from 'html2canvas'

import InputNumber from "primevue/inputnumber"
import Select from "primevue/select"
import Fieldset from "primevue/fieldset"
import { retinaUseDaysLeftFromToday, useFormatTime } from "@/Composables/useFormatTime"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { AddressManagement } from "@/types/PureComponent/Address";
import { useTruncate } from "@/Composables/useTruncate"
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue"
import axios from "axios"
import { printPdfInBrowser } from "@/Composables/printPdfInBrowser"
library.add(faQuestionCircle, faPencil, faPenSquare, faCalendarDay, faExternalLink, faCubes, faExchange, faHashtag, faShippingFast, faGift, faPrint, faBrowser, faCheck, faHourglassHalf)

const props = defineProps<{

	dataPalletReturn: PalletReturn
	boxStats: BoxStats
	address_management:{
		updateRoute: routeType
		addresses: AddressManagement
		address_update_route: routeType
		address_modal_title: string
	},
	shipments: {
		delete_route: routeType
	},
	picker_packer_routes?: {
		pickers_list: routeType
		packers_list: routeType
		update: routeType
	}

}>()

// Section: Customer inserts
const isLeafletPrinted = (leaflet: { state: string }) => leaflet.state === "printed" || leaflet.state === "included"

const printingLeafletId = ref<number | null>(null)
const onPrintLeaflet = (leaflet: { id: number }) => {
	router.post(
		route("grp.models.pallet_return_leaflet.print", { palletReturnLeaflet: leaflet.id }),
		{},
		{
			preserveScroll: true,
			onStart: () => (printingLeafletId.value = leaflet.id),
			onFinish: () => (printingLeafletId.value = null),
			onError: (errors) => notify({ title: ctrans("Something went wrong"), text: errors?.messages ?? ctrans("Failed to print insert"), type: "error" }),
		}
	)
}

const onPrintLeafletInBrowser = async (leaflet: { id: number }) => {
	try {
		printingLeafletId.value = leaflet.id
		const response = await axios.post(
			route("grp.models.pallet_return_leaflet.print_in_browser", { palletReturnLeaflet: leaflet.id }),
			{},
			{ responseType: "blob" }
		)
		printPdfInBrowser(response.data)
		router.reload({ only: ["box_stats", "pageHead"] })
	} catch (error: any) {
		const message = error?.response?.data instanceof Blob
			? JSON.parse(await error.response.data.text())?.message
			: null
		notify({ title: ctrans("Something went wrong"), text: message ?? ctrans("Failed to print insert"), type: "error" })
	} finally {
		printingLeafletId.value = null
	}
}

const isPrintingAll = ref(false)
const onPrintAll = () => {
	if (!props.boxStats.print_all_route) {
		return
	}

	router.post(
		route(props.boxStats.print_all_route.name, props.boxStats.print_all_route.parameters),
		{},
		{
			preserveScroll: true,
			onStart: () => (isPrintingAll.value = true),
			onFinish: () => (isPrintingAll.value = false),
			onError: (errors) => notify({ title: ctrans("Something went wrong"), text: errors?.messages ?? ctrans("Failed to print the documents"), type: "error" }),
		}
	)
}

// Section: Box Stats loading state
const isBoxStatsLoading = ref(false)
let removeStartListener: (() => void) | null = null
let removeFinishListener: (() => void) | null = null
onMounted(() => {
	removeStartListener = router.on('start', (event) => {
		if (event.detail.visit.only?.includes('box_stats')) {
			isBoxStatsLoading.value = true
		}
	})
	removeFinishListener = router.on('finish', () => {
		isBoxStatsLoading.value = false
	})
})

onUnmounted(() => {
	removeStartListener?.()
	removeFinishListener?.()
})

onMounted(() => {
	JsBarcode("#palletReturnBarcode", route().routeParams.palletReturn, {
		lineColor: "rgb(41 37 36)",
		width: 2,
		height: 50,
		displayValue: false,
	})
})

const deliveryListError = inject('deliveryListError', [])
const pickingTitle = computed(() => props.dataPalletReturn?.type === 'stored_item' ? ctrans("Return Customer's SKOs") : ctrans('Return Whole pallets'))
const hasPickingUsers = computed(() => Boolean(props.dataPalletReturn?.picker_user?.contact_name || props.dataPalletReturn?.packer_user?.contact_name))
const canUpdatePickingUsers = computed(() => Boolean(props.picker_packer_routes?.update?.name))
const isWarehouseDispatchingPalletReturnPage = computed(() =>
	route().current('grp.org.warehouses.show.dispatching.pallet-returns.show')
	|| route().current('grp.org.warehouses.show.dispatching.pallet-return-with-stored-items.show')
)
const isStoredItemReturn = computed(() => props.dataPalletReturn?.type === 'stored_item')
const isPickingState = computed(() => props.dataPalletReturn?.state === 'picking')
const isPickedState = computed(() => props.dataPalletReturn?.state === 'picked')
const showPickerInfo = computed(() => ['picking', 'picked', 'dispatched', 'cancel'].includes(props.dataPalletReturn?.state || ''))
const showPackerInfo = computed(() => isStoredItemReturn.value && ['picked', 'dispatched', 'cancel'].includes(props.dataPalletReturn?.state || ''))
const canChangePicker = computed(() => canUpdatePickingUsers.value && isPickingState.value)
const canChangePacker = computed(() => canUpdatePickingUsers.value && isPickedState.value && isStoredItemReturn.value)
const changePickingUsersLabel = computed(() => {
	if (canChangePicker.value) {
		return ctrans('Change picker')
	}
	if (canChangePacker.value) {
		return ctrans('Change packer')
	}
	return ctrans('Change picker / packer')
})
const pickersListRoute = computed(() => props.picker_packer_routes?.pickers_list)
const packersListRoute = computed(() => props.picker_packer_routes?.packers_list)
const isModalPickingUsers = ref(false)
const isLoadingPickingUsers = ref(false)
const selectedPicker = ref<{ id: number; contact_name?: string | null } | null>(props.dataPalletReturn?.picker_user ?? null)
const selectedPacker = ref<{ id: number; contact_name?: string | null } | null>(props.dataPalletReturn?.packer_user ?? null)

const onOpenModalPickingUsers = () => {
	selectedPicker.value = props.dataPalletReturn?.picker_user ?? null
	selectedPacker.value = props.dataPalletReturn?.packer_user ?? null
	isModalPickingUsers.value = true
}

const onUpdatePickingUsers = () => {
	if (!props.picker_packer_routes?.update?.name) {
		return
	}

	const payload: Record<string, number | null> = {}

	if (canChangePicker.value) {
		payload.picker_user_id = selectedPicker.value?.id ?? null
	}

	if (canChangePacker.value) {
		payload.packer_user_id = selectedPacker.value?.id ?? null
	}

	if (!Object.keys(payload).length) {
		return
	}

	router.patch(
		route(props.picker_packer_routes.update.name, props.picker_packer_routes.update.parameters),
		payload,
		{
			preserveScroll: true,
			onStart: () => {
				isLoadingPickingUsers.value = true
			},
			onSuccess: () => {
				isModalPickingUsers.value = false
				notify({
					title: ctrans("Success"),
					text: canChangePicker.value ? ctrans("Picker updated successfully") : ctrans("Packer updated successfully"),
					type: "success",
				})
			},
			onError: () => {
				notify({
					title: ctrans("Something went wrong"),
					text: ctrans("Failed to update picker and packer"),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingPickingUsers.value = false
			},
		}
	)
}

// Method: Create new address
const isModalAddress = ref(false)
const isDeliveryAddressManagementModal = ref(false)
const enabled = ref(props.dataPalletReturn?.is_collection || false)
const isLoading = ref<string | boolean>(false)
const textValue = ref(props.boxStats?.collection_notes)
const isLoadingSetEstimatedDate = ref<string | boolean>(false)

// ✅ Auto-select collectionBy based on existing notes
const collectionBy = ref(props.boxStats?.collection_notes ? 'thirdParty' : 'myself')

// Computed property to intercept changes via v-model
const computedEnabled = computed({
	get() {
		return enabled.value
	},
	set(newValue: boolean) {
		const addressID = props.boxStats.fulfilment_customer.address?.address_customer?.value.id
		const address = props.boxStats.fulfilment_customer.address?.address_customer?.value

		if (!newValue) {
			// Prepare the address data for creating a new record.
			const filterDataAddress = { ...address }
			delete filterDataAddress.formatted_address
			delete filterDataAddress.country
			delete filterDataAddress.id // Remove id to create a new one

			router[
				props.boxStats.fulfilment_customer.address.routes_address.store.method || "post"
			](
				route(
					props.boxStats.fulfilment_customer.address.routes_address.store.name,
					props.boxStats.fulfilment_customer.address.routes_address.store.parameters
				),
				{
					delivery_address_id: props.address_management.addresses?.current_selected_address_id || props.address_management.addresses?.pinned_address_id || props.address_management.addresses?.home_address_id,
				},
				{
					preserveScroll: true,
					onFinish: () => {},
					onSuccess: () => {
						notify({
							title: ctrans("Success"),
							text: ctrans("Set the address to selected address."),
							type: "success",
						})
					},
					onError: () =>
						notify({
							title: ctrans("Something went wrong"),
							text: ctrans("Failed to submit the address, try again"),
							type: "error",
						}),
				}
			)
		} else {
			try {
				router.delete(
					route(props.boxStats.fulfilment_customer.address.routes_address.delete.name, {
						...props.boxStats.fulfilment_customer.address.routes_address.delete
							.parameters,
					}),
					{
						preserveScroll: true,
						onStart: () => (isLoading.value = "onDelete" + addressID),
						onFinish: () => {
							isLoading.value = false
						},
					}
				)
				notify({
					title: ctrans("Success"),
					text: ctrans("Set the address to follow collection."),
					type: "success",
				})
			} catch (error) {
				console.error("Error disabling collection:", error)
				notify({
					title: ctrans("Something went wrong"),
					text: ctrans("Failed to disable collection."),
					type: "error",
				})
			}
		}
		// Finally, update the ref value.
		enabled.value = newValue
	},
})

// Update collection type (myself or thirdParty)
function updateCollectionType() {
	const payload: Record<string, any> = {
		collection_by: collectionBy.value,
	}

	if (collectionBy.value === 'myself') {
		payload.collection_notes = null
		textValue.value = null // also clear in frontend
	}

	router.patch(
		route(props.address_management.updateRoute.name, props.address_management.updateRoute.parameters),
		payload,
		{
			preserveScroll: true,
			onSuccess: () => {
				notify({
					title: ctrans("Success"),
					text: ctrans("Collection type updated successfully"),
					type: "success",
				})
			},
			onError: () => {
				notify({
					title: ctrans("Something went wrong"),
					text: ctrans("Failed to update collection type"),
					type: "error",
				})
			},
		}
	)
}

function updateCollectionNotes() {
	router.patch(
		route(props.address_management.updateRoute.name, props.address_management.updateRoute.parameters),
		{ collection_notes: textValue.value },
		{
			preserveScroll: true,
			onSuccess: () => {
				notify({
					title: ctrans("Success"),
					text: ctrans("Text updated successfully"),
					type: "success",
				})
			},
			onError: () => {
				notify({
					title: ctrans("Something went wrong"),
					text: ctrans("Failed to update text"),
					type: "error",
				})
			},
		}
	)
}

const onChangeEstimateDate = async (close: Function) => {
	try {
		router.patch(
			route(props.address_management.updateRoute.name, props.address_management.updateRoute.parameters),
			{
				estimated_delivery_date: props.dataPalletReturn.estimated_delivery_date
			},
			{
				onStart: () => isLoadingSetEstimatedDate.value = true,
				onError: () => {
					notify({
						title: "Failed",
						text: "Failed to update the Delivery date, try again.",
						type: "error",
					})
				},
				onSuccess: () => {
					const index = deliveryListError?.indexOf('estimated_delivery_date')
					if (index > -1) {
						deliveryListError?.splice(index, 1)
					}
					close()
				},
				onFinish: () => isLoadingSetEstimatedDate.value = false,
			}
		)
	} catch (error) {
		notify({
			title: "Failed",
			text: "Failed to update the Delivery date, try again.",
			type: "error",
		})
	}
}

// Disable selecting past dates
const disableBeforeToday = (date: Date) => {
	const today = new Date()
	today.setHours(0, 0, 0, 0)
	return date < today
}

// Section: Parcels
const isLoadingSubmitParcels = ref(false)
const isModalParcels = ref(false)
const parcelsCopy = ref([...toRaw(props.boxStats?.parcels || [])])
const palletTypes = computed<{ id: number; code: string; name: string }[]>(() => props.boxStats?.pallet_types ?? [])
const palletCode = (id: number | null | undefined) => palletTypes.value.find((type) => type.id === id)?.code
const newParcel = () => ({ weight: null, dimensions: [...(props.boxStats?.usual_parcel_dimensions ?? [5, 5, 5])] })
const onDeleteParcel = (index: number) => {
	parcelsCopy.value.splice(index, 1)
}
const onSubmitParcels = () => {
	router.patch(route(props.address_management.updateRoute.name, { ...props.address_management.updateRoute.parameters }),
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
				notify({
					title: ctrans("Something went wrong."),
					text: ctrans("Failed to add Shipment. Please try again or contact administrator."),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingSubmitParcels.value = false
			},
		})
}

// Section: Shipment
const isDeleteShipment = ref<number | null>(null)
const onDeleteShipment = (idShipment: number) => {
	router.delete(route(props.shipments.delete_route.name, {
		...props.shipments.delete_route.parameters,
		shipment: idShipment,
	}),
	{
		preserveScroll: true,
		onStart: () => {
			isDeleteShipment.value = idShipment
		},
		onSuccess: () => {
			notify({
				title: ctrans("Success!"),
				text: ctrans("Shipment has deleted."),
				type: "success",
			})
		},
		onError: (errors) => {
			notify({
				title: ctrans("Something went wrong."),
				text: ctrans("Failed to delete shipment. Please try again or contact administrator."),
				type: "error",
			})
		},
		onFinish: () => {
			isDeleteShipment.value = null
			isLoadingSubmitParcels.value = false
		},
	})
}

const listError = inject('listError', {})

const base64ToPdf = (base: string) => {
	// Convert base64 to byte array
	const byteCharacters = atob(base);
	const byteNumbers = Array.from(byteCharacters, char => char.charCodeAt(0));
	const byteArray = new Uint8Array(byteNumbers);

	// Create a Blob and generate object URL
	const blob = new Blob([byteArray], { type: 'application/pdf' });
	const blobUrl = URL.createObjectURL(blob);

	// Create a temporary link to trigger download
	const link = document.createElement('a');
	link.href = blobUrl;
	link.download = 'file.pdf';
	link.click();

	// Clean up the object URL
	URL.revokeObjectURL(blobUrl);
}

const isLoadingBarcodeHtml = ref(null)
const base64HtmlToPdf = async (base64: string, index) => {
	isLoadingBarcodeHtml.value = index;

	// Decode the Base64 HTML
	const htmlContent = atob(base64);

	// console.log("HTML Content:", htmlContent);

	// Create a hidden container to render the HTML
	const container = document.createElement('div');
	container.innerHTML = htmlContent;
	container.style.position = 'fixed';
	container.style.left = '-9999px';
	container.style.marginTop = '0';
	container.style.top = '0';
	container.style.width = '794px'; // A4 width at 96dpi
	container.style.background = 'white';
	container.style.padding = '0';
	document.body.appendChild(container);

	await new Promise(resolve => setTimeout(resolve, 100)); // Wait for styles to render

	// Render the HTML to canvas
	const canvas = await html2canvas(container, { scale: 2, backgroundColor: null, useCORS: true });

	// Create PDF from canvas image
	const imgData = canvas.toDataURL('image/png');
	const pdf = new jsPDF('p', 'px', 'a4');

	const pageWidth = pdf.internal.pageSize.getWidth();
	const imgWidth = pageWidth;
	const imgHeight = (canvas.height * imgWidth) / canvas.width;

	pdf.addImage(imgData, 'PNG', 0, 0, imgWidth, imgHeight);

	// Output the PDF as blob URL and open in new tab
	const blob = pdf.output('blob');
	const blobUrl = URL.createObjectURL(blob);
	window.open(blobUrl, '_blank');

	// Clean up the hidden container
	document.body.removeChild(container);
	isLoadingBarcodeHtml.value = null;
}
</script>

<template>
	<div class="relative">
	<Transition name="fade">
		<div v-if="isBoxStatsLoading" class="absolute inset-0 bg-white/60 dark:bg-gray-900/60 flex items-center justify-center z-10 pointer-events-none">
			<FontAwesomeIcon icon="fad fa-spinner-third" class="animate-spin text-2xl text-gray-400" fixed-width aria-hidden="true" />
		</div>
	</Transition>
	<div
		:class="[
			'h-min grid sm:grid-cols-2 border-t border-b border-gray-200 divide-x divide-gray-300',
			isWarehouseDispatchingPalletReturnPage ? 'lg:grid-cols-3' : 'lg:grid-cols-4',
		]">
		<!-- Box: Customer -->
		<BoxStatPallet :class="[
			'py-1 sm:py-2 px-3',
		]">
			<!-- Field: Platform -->
			<div v-if="boxStats?.platform" class="pl-0.5 flex items-center w-full flex-none gap-x-2">
				<div v-tooltip="ctrans('Platform')" class="flex-none">
					<FontAwesomeIcon
						icon="fal fa-parachute-box"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</div>
				<div class="flex items-center gap-x-2">
					{{ boxStats.platform.name }}
					<img v-if="boxStats.platform.code === 'tiktok'" v-tooltip="boxStats.platform.name" src="https://cdn-icons-png.flaticon.com/512/3046/3046126.png" alt="" class="h-6">
					<img v-if="boxStats.platform.code === 'shopify'" v-tooltip="boxStats.platform.name" src="https://cdn-icons-png.flaticon.com/256/5968/5968919.png" alt="" class="h-6">
					<img v-if="boxStats.platform.code === 'woocommerce'" v-tooltip="boxStats.platform.name" src="https://e7.pngegg.com/pngimages/490/140/png-clipart-computer-icons-e-commerce-woocommerce-wordpress-social-media-icon-bar-link-purple-violet-thumbnail.png" alt="" class="h-12">
				</div>
			</div>


			<!-- Field: Reference -->
			<Link
				as="a"
				v-if="boxStats.is_platform ? boxStats.platform_customer?.id : boxStats?.fulfilment_customer?.customer?.reference"
				:href="
					route('grp.org.fulfilments.show.crm.customers.show', [
						route().params.organisation,
						boxStats.fulfilment_customer.fulfilment.slug,
						boxStats.fulfilment_customer.slug,
					])
				"
				class="flex items-center w-fit flex-none gap-x-2 cursor-pointer secondaryLink">
				<dt v-tooltip="ctrans('Customer Reference')" class="flex-none">
					<span class="sr-only">Reference</span>
					<FontAwesomeIcon
						icon="fal fa-id-card-alt"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</dt>
				<dd v-if="boxStats.is_platform">{{ boxStats.platform_customer?.id }}</dd>
				<dd v-else>{{ boxStats.fulfilment_customer.customer.reference }}</dd>
			</Link>

			<!-- Field: Contact name -->
			<div
				v-if="boxStats.is_platform ? (boxStats.platform_customer?.first_name || boxStats.platform_customer?.last_name) : boxStats?.fulfilment_customer?.customer?.contact_name"
				class="flex items-center w-full flex-none gap-x-2">
				<dt v-tooltip="ctrans('Contact name')" class="flex-none">
					<span class="sr-only">Contact name</span>
					<FontAwesomeIcon
						icon="fal fa-user"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</dt>
				<dd v-if="boxStats.is_platform">{{ boxStats.platform_customer?.first_name + ' ' + boxStats.platform_customer?.last_name }}</dd>
				<dd v-else>{{ boxStats.fulfilment_customer.customer.contact_name }}</dd>
			</div>

			<!-- Field: Company name -->
			<div
				v-if="boxStats?.fulfilment_customer?.customer?.company_name && !boxStats.is_platform"
				class="flex items-center w-full flex-none gap-x-2">
				<dt v-tooltip="ctrans('Company name')" class="flex-none">
					<span class="sr-only">Company name</span>
					<FontAwesomeIcon
						icon="fal fa-building"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</dt>
				<dd>{{ boxStats.fulfilment_customer.customer.company_name }}</dd>
			</div>

			<!-- Field: Email -->
			<div
				v-if="(boxStats.is_platform ? boxStats.platform_customer?.email : boxStats?.fulfilment_customer?.customer.email) && !isWarehouseDispatchingPalletReturnPage"
				class="flex items-center w-full flex-none gap-x-2">
				<dt v-tooltip="ctrans('Email')" class="flex-none">
					<span class="sr-only">Email</span>
					<FontAwesomeIcon
						icon="fal fa-envelope"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</dt>
				<a
                    v-if="boxStats.is_platform"
					:href="`mailto:${boxStats.platform_customer?.email}`"
					class="hover:underline w-full pr-4 break-words leading-none">
					{{ boxStats.platform_customer?.email }}
				</a>
                <a
                    v-else
					:href="`mailto:${boxStats.fulfilment_customer?.customer.email}`"
					class="hover:underline w-full pr-4 break-words leading-none">
					{{ boxStats.fulfilment_customer?.customer.email }}
				</a>
			</div>

			<!-- Field: Phone -->
			<div
				v-if="(boxStats?.is_platform ? boxStats?.platform_customer?.phone : boxStats?.fulfilment_customer?.customer?.phone) && !isWarehouseDispatchingPalletReturnPage"
				class="flex items-center w-full flex-none gap-x-2">
				<dt v-tooltip="ctrans('Phone')" class="flex-none">
					<span class="sr-only">Phone</span>
					<FontAwesomeIcon
						icon="fal fa-phone"
						size="xs"
						class="text-gray-400"
						fixed-width
						aria-hidden="true" />
				</dt>
				<a v-if="boxStats?.is_platform">{{ boxStats?.platform_customer?.phone }}</a>
				<a v-else>{{ boxStats?.fulfilment_customer?.customer.phone }}</a>
			</div>

			<!-- Field: Estimated delivery date -->
			<div v-if="!boxStats?.is_platform" class="flex items-center w-full flex-none gap-x-2" :class="deliveryListError.includes('estimated_delivery_date') ? 'errorShake' : ''">
				<dt v-tooltip="ctrans('Estimated delivery date')" class="flex-none">
					<span class="sr-only">{{ boxStats?.delivery_state?.tooltip }}</span>
					<FontAwesomeIcon :icon="['fal', 'calendar-day']" class="text-gray-400" :class="boxStats?.delivery_status?.class" fixed-width aria-hidden="true" size="xs" />
				</dt>
				<Popover v-if="dataPalletReturn.state === 'in_process'" position="">
					<template #button>
						<div v-if="dataPalletReturn?.estimated_delivery_date"
							v-tooltip="retinaUseDaysLeftFromToday(dataPalletReturn?.estimated_delivery_date)"
							class="group ">
							{{ useFormatTime(dataPalletReturn?.estimated_delivery_date) }}
							<FontAwesomeIcon icon="fal fa-pencil" size="sm" class="text-gray-400 group-hover:text-gray-600" fixed-width aria-hidden="true" />
						</div>
						<div v-else class=" hover:text-gray-600 underline">
							{{ ctrans('Set estimated delivery') }}
						</div>
					</template>
					<template #content="{ close }">
						<DatePicker v-model="dataPalletReturn.estimated_delivery_date"
							@update:modelValue="() => onChangeEstimateDate(close)" inline auto-apply
							:xdisabled-dates="disableBeforeToday" :enable-time-picker="false" />
						<div v-if="isLoadingSetEstimatedDate" class="absolute inset-0 bg-white/70 flex items-center justify-center">
							<LoadingIcon class="text-5xl" />
						</div>
					</template>
				</Popover>
				<div v-else>
					<dd :class="dataPalletReturn?.estimated_delivery_date ? '' : 'text-gray-400'">
						{{ dataPalletReturn?.estimated_delivery_date ? useFormatTime(dataPalletReturn?.estimated_delivery_date) : ctrans('(Not Set)') }}
					</dd>
				</div>
			</div>

			<!-- Delivery Address / Collection by Section -->
			<div class="flex flex-col w-full gap-y-2 mb-1">
				<!-- Top Row: Icon dan Switch -->
				<div v-if="!boxStats?.is_platform" class="flex items-center gap-x-2">
					<dt v-tooltip="ctrans(`Pallet Return's address`)" class="flex-none">
						<span class="sr-only">Delivery address</span>
						<FontAwesomeIcon icon="fal fa-map-marker-alt" size="xs" class="text-gray-400" fixed-width aria-hidden="true" />
					</dt>
					<div v-if="!isWarehouseDispatchingPalletReturnPage" class="flex items-center">
						<ToggleSwitch v-model="computedEnabled" inputId="return-for-collection" class="return-toggle" />
						<label for="return-for-collection" class="ml-3 cursor-pointer">
							{{ ctrans("For collection") }}
						</label>
					</div>
					<div v-else class="border-l-4 border-[--app-accent-muted] bg-[--app-accent-soft] px-2 py-0.5">
						{{ ctrans("For Collection") }}: {{ dataPalletReturn.is_collection ? ctrans("Yes") : ctrans("No") }}
					</div>
				</div>

				<div v-if="dataPalletReturn.is_collection" class="w-full">
					<div v-if="!isWarehouseDispatchingPalletReturnPage" class="flex flex-col gap-y-2">
						<span>{{ ctrans("Collection by:") }}</span>
						<div class="flex gap-x-4">
							<div class="inline-flex items-center">
								<RadioButton v-model="collectionBy" inputId="collection-by-myself" value="myself" class="return-radio" @change="updateCollectionType" />
								<label for="collection-by-myself" class="ml-2 cursor-pointer">{{ ctrans("My Self") }}</label>
							</div>
							<div class="inline-flex items-center">
								<RadioButton v-model="collectionBy" inputId="collection-by-third-party" value="thirdParty" class="return-radio" @change="updateCollectionType" />
								<label for="collection-by-third-party" class="ml-2 cursor-pointer">{{ ctrans("Third Party") }}</label>
							</div>
						</div>
					</div>

					<div v-if="collectionBy === 'thirdParty' && !isWarehouseDispatchingPalletReturnPage" class="mt-3">
						<Textarea
							v-model="textValue"
							@blur="updateCollectionNotes"
							autoResize
							rows="5"
							class="w-full"
							cols="30"
							placeholder="Type additional notes..."
						/>
					</div>
					<div v-else-if="collectionBy === 'thirdParty' && isWarehouseDispatchingPalletReturnPage" class="mt-3">
						<div class="w-full rounded bg-gray-50 px-2.5 py-2 text-xs text-gray-600 ring-1 ring-gray-300">
							{{ textValue || '-' }}
						</div>
					</div>
				</div>

				<div v-else class="w-full text-xs text-gray-500" :class="listError.box_stats_delivery_address ? 'errorShake' : ''">
					Send to:
					<div class="relative px-2.5 py-2 ring-1 ring-gray-300 rounded bg-gray-50">
						<span v-html="boxStats?.fulfilment_customer?.address?.value?.formatted_address" />
						<div
							v-if="!isWarehouseDispatchingPalletReturnPage"
							@click="() => (isDeliveryAddressManagementModal = true)"
							class="whitespace-nowrap select-none text-gray-500 hover:text-[--app-accent] underline cursor-pointer">
              <span>{{ctrans('Edit')}}</span>
						</div>
					</div>
					<PalletReturnRecipient
						v-if="boxStats.recipient"
						class="mt-2"
						:recipient="{ ...boxStats.recipient, is_editable: boxStats.recipient.is_editable && !isWarehouseDispatchingPalletReturnPage && !!address_management?.updateRoute }"
						:updateRoute="address_management?.updateRoute" />
				</div>
			</div>
		</BoxStatPallet>

		<!-- Box Stats: 2 -->
		<BoxStatPallet
			:class="[
				'py-1 sm:py-2 px-3 mr-3 z-10',
                isWarehouseDispatchingPalletReturnPage ? 'border-gray-900' : '',
			]"
            :style="isWarehouseDispatchingPalletReturnPage ? 'border-right-width:1px !important' : ''"
			:label="capitalize(dataPalletReturn?.state)"
			icon="fal fa-truck-couch">

			<!-- Section: Parcels -->
			<div v-if="dataPalletReturn?.state === 'picked' || dataPalletReturn?.state === 'dispatched'" class="flex gap-x-1 py-0.5" :class="listError.box_stats_parcel ? 'errorShake' : ''">
				<FontAwesomeIcon v-tooltip="ctrans('Parcels')" icon='fas fa-cubes' class='text-gray-400' fixed-width aria-hidden='true' />
				<div class="group w-full">
					<div class="leading-4 text-base flex justify-between w-full py-1">
						<div>{{ ctrans("Parcels") }} ({{ boxStats?.parcels?.length ?? 0 }})</div>

						<!-- Can't edit Parcels if Shipment has set AND already dispatched-->
						<template v-if="(boxStats?.shipments?.length < 1) && dataPalletReturn?.state === 'picked'">
							<div v-if="boxStats?.parcels?.length" @click="async () => (isModalParcels = true, parcelsCopy = [...props.boxStats?.parcels || []])" class="cursor-pointer text-gray-400 hover:text-gray-600">
								{{ ctrans("Edit") }}
								<FontAwesomeIcon icon="fal fa-pencil" size="sm" class="text-gray-400" fixed-width aria-hidden="true" />
							</div>
							<div v-else @click="async () => (parcelsCopy = [newParcel()], onSubmitParcels())" class="cursor-pointer text-gray-400 hover:text-gray-600">
								{{ ctrans("Add") }}
								<FontAwesomeIcon icon="fas fa-plus" size="sm" class="text-gray-400" fixed-width aria-hidden="true" />
							</div>
						</template>
					</div>

					<ul v-if="boxStats?.parcels?.length" class="list-disc pl-4">
						<li v-for="(parcel, parcelIdx) in boxStats?.parcels" :key="parcelIdx" class="text-sm tabular-nums">
							<span class="truncate">
								{{ parcel.weight ? `${parcel.weight} kg` : ctrans('not weighed') }}
							</span>

							<span class="text-gray-500 truncate">
								({{ parcel.dimensions?.[0] }}x{{ parcel.dimensions?.[1] }}x{{ parcel.dimensions?.[2] }} cm)
							</span>
							<span v-if="palletCode(parcel.pallet_org_stock_id)" class="text-gray-500 whitespace-nowrap">
								· {{ ctrans("Pallet") }} {{ palletCode(parcel.pallet_org_stock_id) }}
							</span>
						</li>
					</ul>
				</div>
			</div>

			<!-- Section: Print all -->
			<div v-if="boxStats.print_all_route" class="flex justify-end py-0.5">
				<Button
					:label="ctrans('Print all')"
					type="tertiary"
					size="xs"
					:loading="isPrintingAll"
					v-tooltip="ctrans('Shipping label, invoice, delivery note and manuals to your printer, inserts to your leaflet printer')"
					@click="onPrintAll">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-print" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>

			<!-- Section: Customer's courier and shipping label -->
			<div v-if="!dataPalletReturn.is_collection && (boxStats.customer_shipping?.courier || boxStats.customer_shipping?.shipping_label)" class="flex gap-x-1 py-0.5">
				<FontAwesomeIcon v-tooltip="ctrans('Customer shipping')" icon="fal fa-shipping-fast" class="text-gray-400" fixed-width aria-hidden="true" />
				<div class="w-full text-sm">
					<div>
						{{ ctrans("Courier") }}: {{ boxStats.customer_shipping.courier_label || ctrans("Not set") }}
					</div>
					<div v-if="boxStats.customer_shipping.shipping_label">
						{{ ctrans("Customer's label") }}:
						<a
							:href="route(boxStats.customer_shipping.shipping_label.download_route.name, boxStats.customer_shipping.shipping_label.download_route.parameters)"
							target="_blank"
							class="text-gray-500 underline hover:text-[--app-accent]">
							{{ boxStats.customer_shipping.shipping_label.name }}
						</a>
					</div>
				</div>
			</div>

			<!-- Section: Customer inserts -->
			<div v-if="boxStats.leaflets?.items?.length" class="flex gap-x-1 py-0.5">
				<FontAwesomeIcon v-tooltip="ctrans('Customer inserts')" icon="fal fa-gift" class="text-gray-400" fixed-width aria-hidden="true" />
				<div class="w-full text-sm">
					<div>{{ ctrans("Inserts") }} ({{ boxStats.leaflets.items.length }})</div>
					<ul class="mt-1 space-y-1">
						<li v-for="leaflet in boxStats.leaflets.items" :key="leaflet.id" class="flex items-center justify-between gap-x-2">
							<span class="truncate" v-tooltip="leaflet.type_label">
								<FontAwesomeIcon
									:icon="isLeafletPrinted(leaflet) ? 'fal fa-check' : 'fal fa-hourglass-half'"
									:class="isLeafletPrinted(leaflet) ? 'text-green-600' : 'text-amber-500'"
									fixed-width
									aria-hidden="true" />
								{{ leaflet.name }}
							</span>
							<span v-if="leaflet.printable" class="flex shrink-0 gap-x-1">
								<button
									type="button"
									class="p-0.5 text-gray-400 hover:text-[--app-accent] disabled:text-gray-300"
									v-tooltip="ctrans('Print by PrintNode')"
									:disabled="printingLeafletId === leaflet.id"
									@click="onPrintLeaflet(leaflet)">
									<FontAwesomeIcon icon="fal fa-print" fixed-width aria-hidden="true" />
								</button>
								<button
									type="button"
									class="p-0.5 text-gray-400 hover:text-[--app-accent] disabled:text-gray-300"
									v-tooltip="ctrans('Print in browser')"
									:disabled="printingLeafletId === leaflet.id"
									@click="onPrintLeafletInBrowser(leaflet)">
									<FontAwesomeIcon icon="fal fa-browser" fixed-width aria-hidden="true" />
								</button>
							</span>
							<span v-else class="shrink-0 text-xs text-gray-400">{{ ctrans("No file") }}</span>
						</li>
					</ul>
				</div>
			</div>

			<!-- Section: Shipments -->
			<div v-if="!dataPalletReturn.is_collection && boxStats.shipments.length" class="flex gap-x-1 py-0.5" xxclass="listError.box_stats_parcel ? 'errorShake' : ''">
				<FontAwesomeIcon v-tooltip="ctrans('Shipments')" icon='fal fa-shipping-fast' class='text-gray-400' fixed-width aria-hidden='true' />
				<div class="group w-full">
					<div class="leading-4 text-base flex justify-between w-full py-1">
						<div>{{ ctrans("Shipments") }} ({{ boxStats.shipments.length ?? 0 }})</div>

					</div>

					<ul v-if="boxStats.shipments" class="list-disc pl-4">
						<li v-for="(sments, shipmentIdx) in boxStats.shipments" :key="shipmentIdx" class="hover:bg-gray-100 text-sm tabular-nums relative">
							<div class="flex justify-between">
								<div v-if="sments.combined_label_url">
									{{ sments.name }}

									<a v-tooltip="ctrans('Click to open file')" target="_blank" :href="sments.combined_label_url" class="w-fit cursor-pointer text-gray-400 hover:text-gray-600 hover:underline">
										<span class="">Open barcode</span>
										<FontAwesomeIcon icon="fal fa-external-link" class="ml-1" fixed-width aria-hidden="true" />
									</a>
								</div>

								<!-- Type PDF -->
								<div v-else-if="sments.label && sments.label_type === 'pdf'" class="group">
									<span class="truncate">
										{{ sments.name }}
									</span>
									<span v-if="sments.tracking" class="text-gray-400">
										({{ useTruncate(sments.tracking, 14) }})
									</span>

									<div @click="base64ToPdf(sments.label)" v-tooltip="ctrans('Click to download file')" class="w-fit cursor-pointer text-gray-400 hover:text-gray-600 hover:underline">
										<span class="">Open barcode</span>
										<FontAwesomeIcon icon="fal fa-external-link" class="ml-1" fixed-width aria-hidden="true" />
									</div>
								</div>

								<!-- Type HTML -->
								<div v-else-if="sments.label && sments.label_type === 'html'" class="group">
									<span class="truncate">
										{{ sments.name }}
									</span>
									<span v-if="sments.tracking" class="text-gray-400">
										({{ useTruncate(sments.tracking, 14) }})
									</span>

									<div @click="() => base64HtmlToPdf(sments.label, shipmentIdx)" v-tooltip="ctrans('Click to download file')" class="w-fit cursor-pointer text-gray-400 hover:text-gray-600 hover:underline">
										<span class="">Open barcode</span>
										<FontAwesomeIcon icon="fal fa-external-link" class="ml-1" fixed-width aria-hidden="true" />
									</div>

									<div
										v-if="isLoadingBarcodeHtml === shipmentIdx"
										class="bg-black/20 text-black text-2xl inset-0 absolute flex items-center justify-center"
									>
										<LoadingIcon />
									</div>
								</div>

								<div v-else>
									<span class="truncate">
										{{ sments.name }}
									</span>
									<span v-if="sments.tracking" class="text-gray-400">
										({{ useTruncate(sments.tracking, 14) }})
									</span>
								</div>

								<div v-if="isDeleteShipment === sments.id" class="px-1">
									<LoadingIcon />
								</div>
								<div v-else @click="() => onDeleteShipment(sments.id)" v-tooltip="ctrans('Remove shipment')" class="cursor-pointer px-1">
									<FontAwesomeIcon icon="fal fa-times" class="text-red-400 hover:text-red-600" fixed-width aria-hidden="true" />
								</div>
							</div>
						</li>
					</ul>
				</div>
			</div>

			<!-- Customer reference -->
			<div class="mb-1" v-if="address_management && !boxStats.is_platform">
				<PalletEditCustomerReference
					v-if="!isWarehouseDispatchingPalletReturnPage"
					:dataPalletDelivery="dataPalletReturn"
					:updateRoute="address_management.updateRoute"
				/>
				<div v-else>
                    <FontAwesomeIcon v-tooltip="ctrans('Customer Reference')" :icon="faHashtag" class='text-gray-400'
                        fixed-width aria-hidden='true' />
					<span :class="dataPalletReturn?.customer_reference ? '' : 'text-gray-400'">
						{{ dataPalletReturn?.customer_reference || ctrans('No customer reference') }}
					</span>
				</div>
			</div>

			<!-- Barcode -->
			<div
				class="mb-4 h-full w-full lg:max-w-72 mx-auto py-1 px-2 flex flex-col bg-gray-100 ring-1 ring-gray-300 rounded items-center">
				<svg id="palletReturnBarcode" class="w-full h-full"></svg>
				<div class="text-xs text-gray-500">
					{{ route().params.palletReturn }}
				</div>
			</div>

            <div v-if="hasPickingUsers || canChangePicker || canChangePacker" class="mb-1 border-t border-gray-300 pt-1">
				<div class="text-sm font-semibold text-gray-600">{{ pickingTitle }}</div>
				<div class="flex flex-wrap gap-2 text-sm">
					<div v-if="showPickerInfo" class="border-l-4 border-[--app-accent-muted] bg-[--app-accent-soft] px-2 py-0.5">
						<span class="font-semibold text-gray-700">{{ ctrans('Picker') }}:</span> {{ dataPalletReturn?.picker_user?.contact_name || '-' }}
					</div>
					<div v-if="showPackerInfo" class=" border-l-4 border-[--app-accent-muted] bg-[--app-accent-soft] px-2 py-0.5">
						<span class="font-semibold text-gray-700">{{ ctrans('Packer') }}:</span> {{ dataPalletReturn?.packer_user?.contact_name || '-' }}
					</div>
					<Button
						v-if="(canChangePicker || canChangePacker) && isWarehouseDispatchingPalletReturnPage"
						@click="onOpenModalPickingUsers"
                        :icon="faExchange"
						type="tertiary"
						size="xs"
						:label="changePickingUsersLabel" />
				</div>
			</div>

			<div v-if="boxStats?.delivery_state" class="border-t border-gray-300 pt-1.5">
				<div
					class="flex items-center flex-none gap-x-2 w-fit"
					:class="boxStats?.delivery_state.class"
					v-tooltip="ctrans('Delivery status')">
					<dt class="flex-none">
						<span class="sr-only">{{ boxStats.delivery_state.tooltip }}</span>
						<FontAwesomeIcon
							:icon="boxStats.delivery_state.icon"
							fixed-width
							aria-hidden="true" />
					</dt>
					<dd class="text-xs">{{ boxStats.delivery_state.tooltip }}</dd>
				</div>
			</div>

		</BoxStatPallet>

		<!-- Box: Order summary -->
		<BoxStatPallet
			v-if="boxStats?.order_summary && !isWarehouseDispatchingPalletReturnPage"
			class="sm:col-span-2 border-t sm:border-t-0 border-gray-300">
			<section
				aria-labelledby="summary-heading"
				class="lg:max-w-xl rounded-lg px-4 py-4 sm:px-6 lg:mt-0">
				<!-- <h2 id="summary-heading" class="text-lg font-medium">Order summary</h2> -->
				<div v-if="boxStats?.invoice" class="mb-1 text-sm text-gray-500 ">
					<FontAwesomeIcon
						icon="fal fa-file-invoice"
						size="xs"
						fixed-width
						class="text-gray-400"
						:tooltip="'invoice'"
						aria-hidden="true" />
					<Link
						:href="
							route(
								boxStats?.invoice?.route?.name,
								boxStats?.invoice?.route?.parameters
							)
						"
						method="get"
						v-tooltip="'Invoice'"
						class="primaryLink">
						{{ boxStats?.invoice?.reference }}
					</Link>
				</div>
				<div class="text-gray-500 mb-2" v-if="boxStats?.recurring_bill">
					<Link
						:href="
							route(
								boxStats?.recurring_bill?.route?.name,
								boxStats?.recurring_bill?.route?.parameters
							)
						"
						method="get"
						v-tooltip="'Recurring Bill'"
						class="primaryLink">
						{{ boxStats?.recurring_bill?.reference }}
					</Link>
				</div>
				<OrderSummary
					:order_summary="boxStats.order_summary"
					:currency_code="boxStats.order_summary.currency.data.code" />
			</section>
		</BoxStatPallet>
	</div>
	<Modal :isOpen="isModalAddress" @onClose="() => (isModalAddress = false)">
		<CustomerAddressManagementModal
      :addresses="boxStats.fulfilment_customer.address"
      :updateRoute="address_management.updateRoute"
    />
	</Modal>
	<Modal :isOpen="isDeliveryAddressManagementModal" @onClose="() => (isDeliveryAddressManagementModal = false)" width="w-full max-w-4xl">
		<DeliveryAddressManagementModal
			:address_modal_title="address_management.address_modal_title"
			:addresses="address_management.addresses"
			:updateRoute="address_management.address_update_route"
			@onDone="() => (isDeliveryAddressManagementModal = false)"
			@onHasChange="() => listError.box_stats_delivery_address = false"
		/>
	</Modal>
	<Modal :isOpen="isModalPickingUsers" @onClose="() => (isModalPickingUsers = false)" width="w-full max-w-xl">
		<div class="flex flex-col gap-4">
			<div class="text-center text-lg font-semibold">{{ pickingTitle }}</div>
			<div v-if="canChangePicker" class="flex flex-col gap-2">
				<div class="text-sm font-medium">{{ ctrans('Picker') }}</div>
				<PureMultiselectInfiniteScroll
					v-if="pickersListRoute"
					v-model="selectedPicker"
					:fetchRoute="pickersListRoute"
					placeholder="Select picker"
					labelProp="contact_name"
					valueProp="id"
					object
					clearOnBlur
					:disabled="isLoadingPickingUsers">
					<template #singlelabel="{ value }">
						<div class="w-full text-left pl-3 pr-2 text-sm whitespace-nowrap truncate">
							{{ value.contact_name }}
						</div>
					</template>
					<template #option="{ option }">
						<div class="w-full text-left text-sm whitespace-nowrap truncate">
							{{ option.contact_name }}
						</div>
					</template>
				</PureMultiselectInfiniteScroll>
				<div v-else class="text-xs text-gray-500">{{ ctrans('Picker list route is not available') }}</div>
			</div>
			<div v-if="canChangePacker" class="flex flex-col gap-2">
				<div class="text-sm font-medium">{{ ctrans('Packer') }}</div>
				<PureMultiselectInfiniteScroll
					v-if="packersListRoute"
					v-model="selectedPacker"
					:fetchRoute="packersListRoute"
					placeholder="Select packer"
					labelProp="contact_name"
					valueProp="id"
					object
					clearOnBlur
					:disabled="isLoadingPickingUsers">
					<template #singlelabel="{ value }">
						<div class="w-full text-left pl-3 pr-2 text-sm whitespace-nowrap truncate">
							{{ value.contact_name }}
						</div>
					</template>
					<template #option="{ option }">
						<div class="w-full text-left text-sm whitespace-nowrap truncate">
							{{ option.contact_name }}
						</div>
					</template>
				</PureMultiselectInfiniteScroll>
				<div v-else class="text-xs text-gray-500">{{ ctrans('Packer list route is not available') }}</div>
			</div>
			<Button
				@click="onUpdatePickingUsers"
				:label="ctrans('Save')"
				type="save"
				full
				:loading="isLoadingPickingUsers" />
		</div>
	</Modal>

	<!-- Modal: Shipment -->
	<Modal
		v-if="true"
		:isOpen="isModalParcels"
		@onClose="isModalParcels = false"
		width="w-full max-w-lg"
	>
		<div class="text-center font-bold mb-4">
			{{ ctrans('Add shipment') }}
		</div>

		<div>
			<Fieldset :legend="`${ctrans('Parcels')} (${parcelsCopy?.length})`">
				<!-- Header Row -->
				<div class="grid grid-cols-12 items-center gap-x-6 mb-2">
					<div class="flex justify-center">
						<!-- <FontAwesomeIcon icon="fas fa-plus" class="" fixed-width aria-hidden="true" /> -->
					</div>

					<div class="col-span-2 flex items-center space-x-1">
						<FontAwesomeIcon icon="fal fa-weight" class="" fixed-width aria-hidden="true" />
						<span>kg</span>
					</div>
					<div class="col-span-9 flex items-center space-x-1">
						<FontAwesomeIcon icon="fal fa-ruler-triangle" class="" fixed-width aria-hidden="true" />
						<span>cm</span>
					</div>
				</div>

				<!--  -->
				<div class="grid gap-y-1 max-h-64 overflow-y-auto pr-2">
					<!-- {{parcelsCopy.length}} xx {{ boxStats.parcels.length }} -->
					<TransitionGroup v-if="parcelsCopy?.length" name="list">
						<div v-for="(parcel, parcelIndex) in parcelsCopy" :key="parcelIndex" class="grid grid-cols-12 items-center gap-x-6">
							<div @click="() => onDeleteParcel(parcelIndex)" class="flex justify-center">
								<FontAwesomeIcon icon="fal fa-trash-alt" class="text-red-400 hover:text-red-600 cursor-pointer" fixed-width aria-hidden="true" />
							</div>
							<div class="col-span-2 flex items-center space-x-2">
								<InputNumber :min="0.001" v-model="parcel.weight" class="w-16" size="small" placeholder="0" fluid />
							</div>
							<div class="col-span-9 flex items-center gap-x-1 font-light">
								<InputNumber :min="0.001" v-model="parcel.dimensions[0]" class="w-16" size="small" placeholder="0" fluid />
								<div class="text-gray-400">x</div>
								<InputNumber :min="0.001" v-model="parcel.dimensions[1]" class="w-16" size="small" placeholder="0" fluid />
								<div class="text-gray-400">x</div>
								<InputNumber :min="0.001" v-model="parcel.dimensions[2]" class="w-16" size="small" placeholder="0" fluid />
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
					<div @click="() => parcelsCopy.push(newParcel())" class="hover:bg-gray-200 cursor-pointer border border-dashed border-gray-400 col-span-11 text-center py-1.5 text-xs rounded">
						<FontAwesomeIcon icon="fas fa-plus" class="text-gray-500" fixed-width aria-hidden="true" />
						{{ ctrans("Add another parcel") }}
					</div>
				</div>
			</Fieldset>

			<div class="flex justify-end mt-3">
				<Button
					:style="'save'"
					:loading="isLoadingSubmitParcels"
					:label="'save'"
					xdisabled="
						!formTrackingNumber.shipping_id || !(formTrackingNumber.shipping_id.api_shipper ? true : formTrackingNumber.tracking_number)
					"
					full
					@click="() => onSubmitParcels()" />
			</div>
		</div>
	</Modal>
	</div>
</template>

<style scoped lang="scss">
:deep(.country) {
	@apply font-medium text-sm;
}

:deep(.return-toggle) {
	--p-toggleswitch-checked-background: var(--app-accent);
	--p-toggleswitch-checked-hover-background: var(--app-accent-strong);
	--p-toggleswitch-focus-ring-color: var(--app-accent);
}

:deep(.return-radio) {
	--p-radiobutton-checked-background: var(--app-accent);
	--p-radiobutton-checked-border-color: var(--app-accent);
	--p-radiobutton-checked-hover-background: var(--app-accent-strong);
	--p-radiobutton-checked-hover-border-color: var(--app-accent-strong);
	--p-radiobutton-icon-checked-color: var(--app-accent-text);
	--p-radiobutton-focus-ring-color: var(--app-accent);
}
</style>
