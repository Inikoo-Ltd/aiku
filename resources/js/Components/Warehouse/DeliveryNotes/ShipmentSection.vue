<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 19 Jul 2025 11:19:28 British Summer Time, Trnava, Slovakia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, inject, nextTick, ref, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { router, useForm } from "@inertiajs/vue3"
import { notify } from "@kyvg/vue3-notification"
import { useTruncate } from "@/Composables/useTruncate"
import { useFormatTime } from "@/Composables/useFormatTime"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route"
import axios from "axios"
import PureAddress from "@/Components/Pure/PureAddress.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureMultiselectInfiniteScroll from "@/Components/Pure/PureMultiselectInfiniteScroll.vue"
import Modal from "@/Components/Utils/Modal.vue"
import { get, set } from "lodash"
import ConfirmDialog from "primevue/confirmdialog"
import { faExclamationCircle } from "@fal"
import { useConfirm } from "primevue/useconfirm"
import { twBreakPoint } from "@/Composables/useWindowSize"
import { InputNumber } from "primevue"
import { Address, AddressOptions } from "@/types/PureComponent/Address"
import InformationIcon from "@/Components/Utils/InformationIcon.vue"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { useStaffMessaging } from "@/Stores/staff-messaging"

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faBarcodeRead, faPrint, faChevronDown, faLock, faExclamationTriangle, faHandHoldingBox } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
import { useLocaleStore } from "@/Stores/locale"
library.add(faBarcodeRead, faPrint, faExclamationTriangle)

const locale = useLocaleStore()

const props = withDefaults(defineProps<{
	shipments: {
		id: number
		name: string
		tracking: string
		label?: string
		label_type?: string
		combined_label_url?: string
		is_printable?: boolean
		carrier_status?: string | null
		delivered_at?: string | null
		carrier_cost?: string | null
		carrier_cost_currency?: string | null
		formatted_tracking_urls: {
			url: string
			tracking: string
		}[]
	}[]
	shipments_routes: {
		get_external_shipment_route: routeType
		submit_route: routeType
		fetch_route: routeType
		can_work?: boolean
	}
	shipper_directive?: {
		locked_shipper_id: number | null
		preferred_shipper_id: number | null
		locked_by?: string | null
		locked_scope?: string | null
		can_override_lock?: boolean
		unconfirmed_shipping_order?: string | null
		shipments_locked?: boolean
		tracking_channel?: string | null
		preferred_shipper?: {
			id: number
			name: string
			trade_as: string | null
			slug: string
			api_shipper: string | null
		} | null
	} | null
	address: {
		delivery: Address
		options: AddressOptions
	}
	shipping_fields?: {
		company_name: string
		contact_name: string
		phone: string
		email: string
		address: {
			delivery: Address
			options: AddressOptions
		}
	}
	shipping_fields_update_route: routeType
	customer?: {
		contact_name: string
		company_name: string
		phone: string
		email: string
		address: Address
	}
	currencyCode?: string
	external_shop?: {
		engine_value: string
	} | null
	collection_option?: {
		can_set: boolean
		can_unset: boolean
		order_keeps_amounts: boolean
		route: routeType
	} | null
	isEditable?: boolean
}>(), {
	isEditable: true
})

const emits = defineEmits<{
	(e: "addSuccsess", value: string | number): void
	(e: "deleteSuccsess", value: string | number): void
	(e: "editAddressSuccsess", value: string | number): void
}>()

const openModalAddShipment = inject<ReturnType<typeof ref<boolean>>>("openModalAddShipment")
if (openModalAddShipment) {
	watch(openModalAddShipment, async (val) => {
		if (val && unconfirmedShippingOrder.value) {
			openModalAddShipment.value = false
		} else if (val) {
			isModalShipment.value = true
			await onOpenModalTrackingNumber()
			nextTick(() => {
				openModalAddShipment.value = false
			})
		}
	})
}

// Shipment deletion
const isDeleteShipment = ref<number | null>(null)

// PDF conversion
const base64ToPdf = (base: string) => {
	// Convert base64 to byte array
	const byteCharacters = atob(base)
	const byteNumbers = Array.from(byteCharacters, (char) => char.charCodeAt(0))
	const byteArray = new Uint8Array(byteNumbers)

	// Create a Blob and generate object URL
	const blob = new Blob([byteArray], { type: "application/pdf" })
	const blobUrl = URL.createObjectURL(blob)

	// Create a temporary link to trigger download
	const link = document.createElement("a")
	link.href = blobUrl
	link.download = "file.pdf"
	link.click()

	// Clean up the object URL
	URL.revokeObjectURL(blobUrl)
}

// Print shipment
const isLoadingPrint = ref(false)
const onPrintShipment = async (ship: (typeof props.shipments)[number]) => {
	isLoadingPrint.value = true
	try {
		const response = await axios.post(
			route("grp.models.printing.shipment.label", {
				shipment: ship.id,
			})
		)

		if (response.data.state === "queued") {
			notify({
				title: ctrans("Got it!"),
				text: ctrans("Your shipment label is queued for printing."),
				type: "info",
			})
		} else if (response.data.state === "error") {
			throw new Error(response.data.message || "Failed to print shipment label.")
		}
	} catch (error) {
		notify({
			title: ctrans("Something went wrong."),
			text:
				error?.response?.data?.errors?.messages?.[0] ||
				error?.response?.data?.message ||
				error?.message ||
				ctrans("Failed to print shipment label. Please try again or contact administrator."),
			type: "error",
		})
	} finally {
		isLoadingPrint.value = false
	}
}

// ----------------------------------------------------------------------

// Section: Shipment
const isLoadingButton = ref<string | boolean>(false)
const isLoadingData = ref<string | boolean>(false)
const formTrackingNumber = useForm({ shipping_id: "", tracking_number: "", cost: null, sender_name: "" })
const isModalShipment = ref(false)

const isSettingCollection = ref(false)
const collectionError = ref<string | null>(null)
const onSetForCollection = () => {
	if (!props.collection_option?.route?.name) {
		return
	}
	collectionError.value = null
	router.patch(
		route(props.collection_option.route.name, props.collection_option.route.parameters),
		{ for_collection: true },
		{
			preserveScroll: true,
			onStart: () => (isSettingCollection.value = true),
			onSuccess: () => (isModalShipment.value = false),
			onError: (errors) => (collectionError.value = errors.collection ?? Object.values(errors)[0] ?? ctrans("Could not set the delivery note for collection")),
			onFinish: () => (isSettingCollection.value = false),
		}
	)
}
const optionShippingList = ref([])
const optionsCreateLabel = ref([])
const onOpenModalTrackingNumber = async () => {
	isLoadingData.value = "addTrackingNumber"
	try {
		const xxx = await axios.get(
			route(
				props.shipments_routes.fetch_route.name,
				props.shipments_routes.fetch_route.parameters
			)
		)
		optionShippingList.value = xxx?.data?.data || []
		optionsCreateLabel.value = xxx?.data?.data?.filter((shipment) => shipment.api_shipper)

		if (preferredShipper.value) {
			selectedShipment.value = 'preferred_shipping'
		} else if (optionShippingList.value?.filter((shipment) => shipment.api_shipper ).length < 1) {
			selectedShipment.value	= 'other_options'
		} else {
			selectedShipment.value = 'create_label'
		}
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
			cost: data.cost,
			sender_name: isPacketaShipper(data.shipping_id) ? data.sender_name?.trim() || undefined : undefined,
		}))
		.post(
			route(props.shipments_routes.submit_route.name, {
				...props.shipments_routes.submit_route.parameters,
			}),
			{
				preserveScroll: true,
				onStart: () => {
					isLoadingButton.value = "addTrackingNumber"
				},
				onSuccess: (q) => {
					// // Section: Notify if Faire Shipment is have error
					// const getNewShipmentData = get(q, 'props.box_stats.shipments', [])[q.props?.box_stats?.shipments?.length - 1]
					// if (getNewShipmentData?.data.faire_feedback.status !== 'success') {
					// 	notify({
					// 		title: ctrans("Something went wrong"),
					// 		text: getNewShipmentData?.data.faire_feedback.msg,
					// 		type: "error",
					// 	})
					// }

					apiShipmentError.value = null
					packetaRejectedSenderShipper.value = null
					emits("addSuccsess", null)
					isModalShipment.value = false
					isModalErrorShipment.value = false // Close the error modal
					formTrackingNumber.reset()
					preferredTrackingNumber.value = ""
				},
				onError: (errors) => {
					apiShipmentError.value = formTrackingNumber.shipping_id?.api_shipper
						? [errors.message, errors.shipper, errors.address].filter(Boolean).join(" ")
						: null

					packetaRejectedSenderShipper.value = errors.sender && isPacketaShipper(formTrackingNumber.shipping_id)
						? formTrackingNumber.shipping_id
						: null

					// TODO: Make condition if the error related to delivery address then set to true
					// set(listError.value, 'box_stats_address', true) // To make the Box stats delivery address error
					if (errors.address) {
						shipmentErrorMessage.value = errors.address
						isModalShipment.value = false
						isModalErrorShipment.value = true // Open the modal if the error related to address
					}

					notify({
						title: ctrans("Something went wrong."),
						text: errors.message,
						type: "error",
					})
				},
				onFinish: () => {
					isLoadingButton.value = false
				},
			}
		)
}

const onSaveAddress = (submitShipment: Function) => {
	if (!props.shipping_fields_update_route?.name) return

	const filterDataAddress = { ...copyDeliveryAddress.value }
	delete filterDataAddress.formatted_address
	delete filterDataAddress.country
	delete filterDataAddress.country_code
	delete filterDataAddress.id
	delete filterDataAddress.can_edit
	delete filterDataAddress.can_delete
	// filterDataAddress.shipper_id = formTrackingNumber.shipping_id?.id

	// console.log('filterDataAddress', props.shipping_fields_update_route)
	router.patch(
		route(props.shipping_fields_update_route.name, {
			...props.shipping_fields_update_route.parameters,
			shipper: formTrackingNumber.shipping_id?.id,
		}),
		filterDataAddress,
		{
			preserveScroll: true,
			onStart: () => (isLoadingButton.value = true),
			onFinish: () => {
				isLoadingButton.value = false
			},
			onSuccess: () => {
				emits("editAddressSuccsess", { ...copyDeliveryAddress.value })
				// submitShipment()
				isModalShipment.value = false
				isModalErrorShipment.value = false // Close the error modal
				formTrackingNumber.reset()
			},
			onError: (e) => {
				if (e) {
					const zzz = Object.values(e || {})[0]
					if (zzz) {
						shipmentErrorMessage.value = zzz
					}
				}
				notify({
					title: ctrans("Something went wrong"),
					text:
						Object.values(e || {})[0] ||
						ctrans("Failed to update the address, try again."),
					type: "error",
				})
			},
		}
	)
}

const onSubmitAddressThenShipment = () => {
	onSaveAddress(onSubmitShipment)
}

// const DeleteShipment = (index) => {
//     isModalShipment.value = false  // ✅ Close the modal after delete
//     emits('deleteSuccsess', index)
// }

const confirm = useConfirm("confirm-delete")

const confirmdelete = (event: MouseEvent, shipment: (typeof props.shipments)[number]) => {
	confirm.require({
		target: event.currentTarget,
		group: "confirm-delete",
		message: ctrans("Are you sure you want to delete this shipment (:ship)?", {
			ship: shipment.name,
		}),
		header: ctrans("Confirm Delete"),
		icon: "pi pi-exclamation-triangle",
		rejectProps: {
			label: ctrans("Cancel"),
			severity: "secondary",
			outlined: true,
		},
		acceptProps: {
			label: ctrans("Yes, delete it"),
			severity: "danger",
		},
		accept: () => {
			// Call your delete logic here
			router.delete(
				route("grp.models.shipment.delete", {
					shipment: shipment.id,
				}),
				{
					preserveScroll: true,
					onStart: () => {
						isDeleteShipment.value = shipment.id
					},
					onSuccess: () => {
						notify({
							title: ctrans("Success!"),
							text: ctrans("Shipment has been deleted."),
							type: "success",
						})
						emits("deleteSuccsess", shipment.id)
					},
					onError: () => {
						notify({
							title: ctrans("Something went wrong."),
							text: ctrans(
								"Failed to delete shipment. Please try again or contact administrator."
							),
							type: "error",
						})
					},
					onFinish: () => {
						isDeleteShipment.value = null
					},
				}
			)
		},
	})
}

function handleShipmentClick(shipment: number) {
	if (isLoadingButton.value === "addTrackingNumber") return

	formTrackingNumber.shipping_id = shipment

	if (formTrackingNumber?.errors?.address) {
		onSubmitAddressThenShipment()
	} else {
		onSubmitShipment()
	}
}

const selectedShipment = ref("create_label")

const otherShippers = computed(() => optionShippingList.value.filter((shipper) => !shipper.api_shipper))

const isLockOverridden = ref(false)
const isSectionLocked = computed(() => !!lockedShipper.value && !isLockOverridden.value)

const toggleSection = (section: string) => {
	if (lockedShipper.value && !isLockOverridden.value) {
		if (canOverrideLock.value) {
			confirmUnlockShipper(section)
		}

		return
	}

	selectedShipment.value = selectedShipment.value === section ? "" : section
}

const confirmUnlockShipper = (section: string) => {
	confirm.require({
		group: "confirm-delete",
		message: ctrans(
			"This shipper is locked by :reason. Overriding it can send the parcel with the wrong carrier, and the customer may be charged the wrong price. Only continue if you are sure.",
			{ reason: lockedByCustomer.value ? ctrans("the customer") : ctrans("the shipping rules") }
		),
		header: ctrans("Override the locked shipper?"),
		icon: "pi pi-exclamation-triangle",
		rejectProps: {
			label: ctrans("Keep the locked shipper"),
			severity: "secondary",
			outlined: true,
		},
		acceptProps: {
			label: ctrans("Yes, override it"),
			severity: "danger",
		},
		accept: () => {
			isLockOverridden.value = true
			selectedShipment.value = section
		},
	})
}

// Own field so typing here does not mirror into the other-shippers tracking input
const preferredTrackingNumber = ref("")

const onSavePreferredShipment = () => {
	if (!preferredTrackingNumber.value) return

	set(formTrackingNumber, ["errors", "address"], null)
	formTrackingNumber.shipping_id = preferredShipper.value
	formTrackingNumber.tracking_number = preferredTrackingNumber.value
	onSubmitShipment()
}

const lockedShipper = computed(() => {
	if (!props.shipper_directive?.locked_shipper_id) return null
	return optionShippingList.value.find((shipment) => shipment.id === props.shipper_directive.locked_shipper_id) || null
})

const lockedByCustomer = computed(() => props.shipper_directive?.locked_by === "customer")

const isShipperLocked = computed(() => !!props.shipper_directive?.locked_shipper_id)
const canOverrideLock = computed(() => !!props.shipper_directive?.can_override_lock)

// One tap creates the label; only API shippers can skip the tracking number
const oneTapShipper = computed(() => {
	const shipper = props.shipper_directive?.preferred_shipper
	return shipper?.api_shipper ? shipper : null
})

const canChooseOtherShipper = computed(() => !isShipperLocked.value || canOverrideLock.value)

const onCreateOneTapShipment = () => {
	formTrackingNumber.shipping_id = { ...oneTapShipper.value }
	onSubmitShipment()
}

const isOtherShipperMenuOpen = ref(false)
const onChooseOtherShipper = () => {
	isOtherShipperMenuOpen.value = false
	isModalShipment.value = true
	onOpenModalTrackingNumber()
}

const preferredShipper = computed(() => {
	if (lockedShipper.value) return lockedShipper.value
	if (!props.shipper_directive?.preferred_shipper_id) return null
	return optionShippingList.value.find((shipment) => shipment.id === props.shipper_directive.preferred_shipper_id) || null
})

// Section: Shipment Error
const staffMessaging = useStaffMessaging()
const apiShipmentError = ref<string | null>(null)

const isPacketaShipper = (shipper: { api_shipper?: string | null } | null | undefined) => !!shipper?.api_shipper?.startsWith("packeta")
const packetaRejectedSenderShipper = ref<{ id: number; api_shipper: string } | null>(null)

const onRetryPacketaWithSender = () => {
	if (!packetaRejectedSenderShipper.value || !formTrackingNumber.sender_name?.trim()) return

	handleShipmentClick(packetaRejectedSenderShipper.value)
}

const isAskingCrm = ref(false)
const canWork = computed(() => props.isEditable && props.shipments_routes?.can_work !== false)
// PRE-73: the channel got the tracking at dispatch, so a dispatched note keeps its shipment (labels still print)
const canChangeShipments = computed(() => canWork.value && !props.shipper_directive?.shipments_locked)
const trackingChannel = computed(() => props.shipper_directive?.tracking_channel ?? null)
const unconfirmedShippingOrder = computed(() => props.shipper_directive?.unconfirmed_shipping_order ?? null)

const deliveryNoteId = computed(() => props.shipments_routes?.submit_route?.parameters?.deliveryNote ?? null)

const askCrmAboutShipment = async () => {
	if (!deliveryNoteId.value) return
	isAskingCrm.value = true
	try {
		await staffMessaging.openContext(
			"DeliveryNote",
			Number(deliveryNoteId.value),
			"crm",
			ctrans("Label could not be created with :shipper. The carrier answered: :error. Please advise.", {
				shipper: formTrackingNumber.shipping_id?.name ?? "",
				error: apiShipmentError.value ?? "",
			})
		)
		isModalShipment.value = false
	} finally {
		isAskingCrm.value = false
	}
}

const isModalErrorShipment = ref(false)
const shipmentErrorMessage = ref("")
const addressOptions = props.shipping_fields?.address?.options || props.address?.options
const copyDeliveryAddress = ref(
	props.shipping_fields
		? {
				company_name: props.shipping_fields.company_name || "",
				contact_name: props.shipping_fields.contact_name || "",
				phone: props.shipping_fields.phone || "",
				email: props.shipping_fields.email || "",
				address: props.shipping_fields.address.delivery,
		  }
		: {
				address: { ...props.address.delivery },
		  }
)

const onCopyDataCustomer = (field: string) => {
	if (field === "contact_name" && props.customer?.contact_name) {
		copyDeliveryAddress.value.contact_name = props.customer.contact_name
	}
	if (field === "company_name" && props.customer?.company_name) {
		copyDeliveryAddress.value.company_name = props.customer.company_name
	}
	if (field === "phone" && props.customer?.phone) {
		copyDeliveryAddress.value.phone = props.customer.phone
	}
	if (field === "email" && props.customer?.email) {
		copyDeliveryAddress.value.email = props.customer.email
	}
}


// Section: Shipment Platform (external (faire) or platform (tiktok))
const isLoadingAddShipmentPlatform = ref(false)
const onClickButtonShipmentPlatform = () => {
	router.post(
		route(props.shipments_routes?.get_external_shipment_route?.name, props.shipments_routes?.get_external_shipment_route?.parameters),
		{
			
		},
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => { 
				isLoadingAddShipmentPlatform.value = true
			},
			onSuccess: () => {
				notify({
					title: ctrans("Success"),
					text: ctrans("Successfully submit the data"),
					type: "success"
				})
				emits("addSuccsess", null)
			},
			onError: errors => {
				notify({
					title: ctrans("Something went wrong"),
					text: Object.values(errors)[0] || ctrans("Failed to get the shipment"),
					type: "error"
				})
			},
			onFinish: () => {
				isLoadingAddShipmentPlatform.value = false
			},
		}
	)
}
</script>

<template>
	<div class="flex gap-x-1 py-0.5">
		<div class="w-full">
			<div
				v-if="props.shipments_routes?.submit_route?.name"
				class="leading-4 xtext-base flex justify-between w-full py-1">
				<div>{{ ctrans("Shipments") }}</div>
			</div>

			<ul v-if="shipments.length" class="list-none">
				<li
					v-for="(shipment, shipmentIdx) in shipments"
					:key="shipmentIdx"
					class="px-2.5 py-2 rounded bg-gray-50 border border-gray-200 tabular-nums">
					<div class="flex flex-col justify-between gap-x-2 relative">
						<!-- <pre>{{ shipment }}</pre> -->
						<div class="font-semibold text-sm flex items-center gap-2">
							<img v-if="shipment.shipper_slug"
								:src="
									shipment.shipper_slug
										? `/assets/shipper_logo/${shipment.shipper_slug}.png`
										: null
								"
								:alt="shipment.name"
								class="h-4 w-4 object-contain"
								:title="shipment.name"
								v-tooltip="shipment.name"
								loading="lazy" decoding="async"
							/>
							<span v-tooltip="shipment.name" class="max-w-52 truncate">{{ shipment.name }}</span>
							
							<template v-if="external_shop?.engine_value === 'faire'">
								<div v-if="shipment?.data?.faire_feedback?.status === 'success'" v-tooltip="shipment.data.faire_feedback.msg" class="text-green-500">
									<FontAwesomeIcon icon="fas fa-check-circle" class="" fixed-width aria-hidden="true" />
								</div>
							</template>
						</div>
						<!-- <div class="font-semibold text-sm">{{ shipment.name }}</div> -->
						<div v-if="shipment.delivered_at" class="text-xs text-green-600">
							<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
							{{ ctrans("Delivered :date", { date: useFormatTime(shipment.delivered_at, { formatTime: "short-datetime" }) }) }}
						</div>
						<div v-else-if="shipment.carrier_status" class="text-xs text-gray-500">
							{{ shipment.carrier_status }}
						</div>
						<div v-if="shipment.carrier_cost !== null && shipment.carrier_cost !== undefined && shipment.carrier_cost_currency" class="text-xs text-gray-500">
							{{ ctrans("Billed by the carrier: :amount", { amount: locale.currencyFormat(shipment.carrier_cost_currency, Number(shipment.carrier_cost)) }) }}
						</div>
						<div
							v-if="
								shipment.formatted_tracking_urls &&
								shipment.formatted_tracking_urls.length > 0
							">
							<div
								v-for="(
									trackingItem, trackingIndex
								) in shipment.formatted_tracking_urls"
								:key="trackingIndex"
								class="text-sm">
								<a
									v-tooltip="ctrans('Open tracking in new tab')"
									:href="trackingItem.url"
									target="_blank"
									class="-ml-1 secondaryLink">
									{{ trackingItem.tracking }}
									<FontAwesomeIcon
										icon="fal fa-external-link"
										class="opacity-70"
										fixed-width
										aria-hidden="true" />
								</a>
							</div>
						</div>

						<a
							v-if="shipment.combined_label_url"
							v-tooltip="ctrans('Click to open file')"
							target="_blank"
							:href="shipment.combined_label_url"
							class="w-fit text-gray-400 hover:text-[var(--app-accent)]">
							<FontAwesomeIcon
								icon="fal fa-barcode-read"
								class=""
								fixed-width
								aria-hidden="true" />
						</a>

						<div
							v-else-if="shipment.label && shipment.label_type === 'pdf'"
							v-tooltip="ctrans('Click to download file')"
							@click="base64ToPdf(shipment.label)"
							class="group cursor-pointer hover:underline w-fit">
							<span v-if="shipment.tracking" class="text-gray-400">
								({{ useTruncate(shipment.tracking, 18) }})
							</span>
							<FontAwesomeIcon
								icon="fal fa-external-link"
								class="text-gray-400 group-hover:text-gray-700"
								fixed-width
								aria-hidden="true" />
						</div>

						<div v-if="shipment.tracking" class="text-gray-400 text-base">
							{{ shipment.tracking }}
						</div>
						<div
							v-if="isDeleteShipment === shipment.id"
							class="px-1 absolute top-0 right-0">
							<LoadingIcon />
						</div>


						<div
							v-else-if="canChangeShipments"
							class="cursor-pointer px-2 py-1 lg:py-0 lg:px-1 absolute top-0 right-0 text-red-400 hover:text-red-700"
							v-tooltip="ctrans('Remove shipment')"
							@click="(e) => confirmdelete(e, shipment)">
							<FontAwesomeIcon
								icon="fal fa-trash-alt"
								class=" "
								fixed-width
								aria-hidden="true" />
						</div>
					</div>

					<Button
						v-if="shipment.is_printable && canWork"
						@click="(e) => onPrintShipment(shipment)"
						:size="twBreakPoint().includes('lg') ? 'xs' : undefined"
						icon="fal fa-print"
						:label="ctrans('Print label')"
						type="tertiary"
						:loading="isLoadingPrint"
					/>
				</li>
			</ul>

			<div v-if="canChangeShipments" class="gap-2 mb-2 flex">
				<!-- Button: Shipment -->
				<Button
					v-if="!shipments.length && props.shipments_routes?.get_external_shipment_route?.name"
					@click="() => onClickButtonShipmentPlatform()"
					:loading="isLoadingAddShipmentPlatform"
					:disabled="!props.shipments_routes?.get_external_shipment_route?.name"
					:label="props.shipments_routes?.get_external_shipment_route?.label"
					icon="fas fa-plus"
					type="dashed"
					:size="twBreakPoint().includes('lg') ? 'xs' : undefined"
				/>
				<!-- Preferred API shipper: one tap creates the label, caret escapes to the modal -->
				<div
					v-if="!shipments.length && props.shipments_routes?.submit_route?.name && unconfirmedShippingOrder"
					class="px-2.5 py-2 rounded border border-amber-300 bg-amber-50 text-sm text-amber-800">
					<FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mr-1" fixed-width aria-hidden="true" />
					{{ ctrans("Shipping cost of :order is to be confirmed. Customer services must agree it with the customer and enter it on the order before the label can be created.", { order: unconfirmedShippingOrder }) }}
				</div>
				<div
					v-else-if="!shipments.length && props.shipments_routes?.submit_route?.name && oneTapShipper"
					class="relative flex items-stretch">
					<Button
						@click="() => onCreateOneTapShipment()"
						:loading="isLoadingButton == 'addTrackingNumber'"
						:label="ctrans('Create :shipper shipping', { shipper: oneTapShipper.trade_as || oneTapShipper.name })"
						icon="fal fa-print"
						:size="twBreakPoint().includes('lg') ? 'xs' : undefined"
					/>
					<button
						v-if="canChooseOtherShipper"
						type="button"
						class="ml-px px-2 rounded bg-[var(--app-accent)] hover:bg-[var(--app-accent-strong)] text-[var(--app-accent-text)] cursor-pointer"
						v-tooltip="ctrans('More shipping options')"
						@click="isOtherShipperMenuOpen = !isOtherShipperMenuOpen">
						<FontAwesomeIcon :icon="faChevronDown" fixed-width aria-hidden="true" />
					</button>

					<div
						v-if="isOtherShipperMenuOpen"
						class="absolute top-full left-0 mt-1 z-20 w-56 bg-white border border-gray-200 rounded-md shadow-lg py-1">
						<button
							type="button"
							class="w-full text-left px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer"
							@click="() => onChooseOtherShipper()">
							{{ ctrans("Choose other shipper") }}
						</button>
					</div>
				</div>
				<Button
					v-else-if="!shipments.length && props.shipments_routes?.submit_route?.name"
					:disabled="!props.shipments_routes?.submit_route?.name"
					@click="() => ((isModalShipment = true), onOpenModalTrackingNumber())"
					:label="ctrans('Shipment')"
					icon="fas fa-plus"
					type="dashed"
					:size="twBreakPoint().includes('lg') ? 'xs' : undefined"
				/>
			</div>
			<div v-else-if="!shipments.length" class="italic opacity-70">
				({{ ctrans("No shipment set yet") }})
			</div>

		</div>

		<!-- Modal: Shipment -->
		<Modal
			xv-if="['packed', 'finalised', 'dispatched'].includes(delivery_note_state.value)"
			:isOpen="isModalShipment"
			@onClose="!isModalErrorShipment ? (isModalShipment = false) : null"
			width="w-full max-w-2xl">
			<div>
				<div v-if="apiShipmentError && deliveryNoteId" class="mb-3 rounded-md bg-red-50 border border-red-200 p-3">
					<div class="text-sm text-red-700">{{ apiShipmentError }}</div>

					<div v-if="packetaRejectedSenderShipper" class="mt-3">
						<label for="packeta-sender-name" class="block text-sm text-gray-700">
							{{ ctrans("Sender name, exactly as its Indication in the Packeta portal") }} <span class="text-red-500">*</span>
						</label>
						<div class="mt-1 flex items-start gap-2">
							<PureInput
								v-model="formTrackingNumber.sender_name"
								inputName="packeta-sender-name"
								class="flex-1"
								autofocus
								@onEnter="() => onRetryPacketaWithSender()" />
							<Button
								type="save"
								:label="ctrans('Create label with this sender')"
								:loading="isLoadingButton == 'addTrackingNumber'"
								:disabled="!formTrackingNumber.sender_name?.trim()"
								@click="() => onRetryPacketaWithSender()" />
						</div>
					</div>

					<Button
						class="mt-2"
						type="tertiary"
						icon="fal fa-comments"
						:label="ctrans('Ask CRM about this')"
						:loading="isAskingCrm"
						@click="askCrmAboutShipment()"
					/>
				</div>

				<!-- Shipment Cost -->
				<div v-if="external_shop?.engine_value === 'faire'" class="mt-3">
					<span class="text-xs px-1 my-2">{{ ctrans("Shipment cost") }}: </span>
					<InputNumber
						v-model="formTrackingNumber.cost"
						@input="(e) => formTrackingNumber.cost = e?.value || 0"
						inputId="currency-input"
						mode="currency"
						:currency="currencyCode"
						:maxFractionDigits="2"
						locale="en-US"
						:min="0"
						fluid
					/>
					<p v-if="get(formTrackingNumber, ['errors', 'cost'])"
						class="mt-2 text-sm text-red-600">
						{{ formTrackingNumber.errors.cost }}
					</p>
				</div>

				<!-- Section: Preferred shipping -->
				<div v-if="preferredShipper" class="mt-3">
				<div v-if="lockedShipper" class="text-xs pb-2 italic text-gray-500">
					{{ lockedByCustomer
						? (shipper_directive?.locked_scope
							? ctrans("Customer chose :point — contact customer services to change", { point: shipper_directive.locked_scope })
							: ctrans("Shipper chosen by customer — contact customer services to change"))
						: ctrans("Locked by shipping rules for :scope", { scope: shipper_directive?.locked_scope ?? "" }) }}
				</div>

				<div class="grid grid-cols-2 gap-3">
					<div
						@click="
							() => (
								set(formTrackingNumber, ['errors', 'address'], null),
								preferredShipper.api_shipper
									? handleShipmentClick(preferredShipper)
									: (formTrackingNumber.shipping_id = preferredShipper)
							)
						"
						class="relative isolate w-full min-h-28 border-2 rounded-lg px-5 py-4 transition-colors flex items-start gap-5"
						:class="[
							preferredShipper.api_shipper ? 'cursor-pointer' : 'col-span-2',
							formTrackingNumber.shipping_id?.id == preferredShipper.id
								? 'bg-[var(--app-accent-muted)] border-[var(--app-accent)]'
								: 'hover:bg-gray-100 border-gray-300',
						]">
						<div class="min-w-0">
							<div v-tooltip="preferredShipper.name" class="font-bold text-lg">
								{{ preferredShipper.trade_as || preferredShipper.name }}
							</div>
							<div class="text-sm text-gray-500 italic">
								{{ preferredShipper.code }}
							</div>
						</div>

						<!-- Manual shipper: tracking number is required before saving -->
						<div v-if="!preferredShipper.api_shipper" class="ml-auto w-1/2 shrink-0" @click.stop>
							<span class="text-xs">
								<FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500" fixed-width aria-hidden="true" />
								{{ ctrans("Tracking number") }}:
							</span>
							<PureInput
								v-model="preferredTrackingNumber"
								placeholder="ABC-DE-1234567"
								@keydown.enter="() => onSavePreferredShipment()" />
							<p v-if="trackingChannel" class="mt-2 text-sm text-amber-700">
								<FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
								{{ ctrans("This order is from the customer's :channel store. The tracking number you type here is sent to :channel when you dispatch and cannot be changed afterwards. Make sure it is the real tracking number.", { channel: trackingChannel }) }}
							</p>
							<p
								v-if="get(formTrackingNumber, ['errors', 'tracking_number'])"
								class="mt-2 text-sm text-red-600">
								{{ formTrackingNumber.errors.tracking_number }}
							</p>

							<div
								v-if="Object.keys(get(formTrackingNumber, ['errors'], {}))?.length"
								class="mt-2 text-sm text-red-600">
								<p
									v-if="typeof formTrackingNumber?.errors?.address === 'string'"
									class="italic">
									*{{ formTrackingNumber?.errors?.address }}
								</p>
								<p v-else v-for="(errorx, errorIdx) in formTrackingNumber?.errors?.address" :key="errorIdx">
									{{ errorx }}
								</p>
							</div>

							<div class="mt-3">
								<Button
									:style="'save'"
									:loading="isLoadingButton == 'addTrackingNumber'"
									:label="ctrans('Save Shipping')"
									:disabled="!preferredTrackingNumber"
									full
									@click="() => onSavePreferredShipment()" />
							</div>
						</div>

						<LoadingIcon
							v-if="
								formTrackingNumber.shipping_id?.id == preferredShipper.id &&
								isLoadingButton == 'addTrackingNumber'
							"
							class="text-gray-500 absolute top-4 right-4 text-lg" />
						<div
							v-if="isLoadingButton == 'addTrackingNumber'"
							class="bg-black/40 rounded-md absolute inset-0 z-10"></div>
					</div>
				</div>
				</div>

				<!-- Section: Create label -->
				<div v-if="optionsCreateLabel.length" class="w-full border border-gray-200 rounded-md mt-3">
					<button
						type="button"
						class="w-full flex items-center justify-between px-3 py-2.5 text-sm font-medium text-left transition-colors"
						:class="isSectionLocked ? 'text-gray-400 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50'"
						:disabled="isSectionLocked && !canOverrideLock"
						v-tooltip="isSectionLocked ? (lockedByCustomer ? ctrans('Shipper locked by the customer') : ctrans('Locked by shipping rules for :scope', { scope: shipper_directive?.locked_scope ?? '' })) : ''"
						@click="toggleSection('create_label')">
						<span class="flex items-center gap-2">
							{{ ctrans("API powered Shippers") }}
							<span v-if="selectedShipment !== 'create_label'" class="flex items-center gap-1">
								<img
									v-for="shipper in optionsCreateLabel"
									:key="shipper.id"
									:src="`/assets/shipper_logo/${shipper.slug}.png`"
									:alt="shipper.name"
									v-tooltip="shipper.name"
									class="h-4 w-4 object-contain"
									@error="(e) => ((e.target as HTMLImageElement).style.display = 'none')"
									loading="lazy" decoding="async"
								/>
							</span>
						</span>
						<FontAwesomeIcon
							:icon="isSectionLocked ? faLock : faChevronDown"
							class="text-gray-400 transition-transform"
							:class="!isSectionLocked && selectedShipment === 'create_label' ? 'rotate-180' : ''"
							fixed-width
							aria-hidden="true" />
					</button>

					<div v-if="selectedShipment === 'create_label'" class="px-3 pb-3 relative">
						<div class="grid grid-cols-2 gap-3 mb-2">
							<div
								v-if="isLoadingData === 'addTrackingNumber'"
								v-for="sip in 2"
								class="skeleton w-full min-h-28 rounded-lg"></div>
							<div
								v-else
								v-for="(shipment, index) in optionsCreateLabel"
								@click="
									() => (
										set(formTrackingNumber, ['errors', 'address'], null),
										handleShipmentClick(shipment)
									)
								"
								class="relative isolate w-full min-h-28 border-2 rounded-lg px-5 py-4 cursor-pointer transition-colors"
								:class="[
									formTrackingNumber.shipping_id?.id == shipment.id
										? 'bg-[var(--app-accent-muted)] border-[var(--app-accent)]'
										: 'hover:bg-gray-100 border-gray-300',
								]">
								<div v-tooltip="shipment.name" class="font-bold text-lg">
									{{ shipment.trade_as }}
								</div>
								<div class="text-sm text-gray-500 italic">
									{{ shipment.code }}
									<!-- {{ shipment.phone }} -->
								</div>
								<!-- <div class="text-xs text-gray-500 italic">
                                    {{ shipment.tracking_url }}
                                </div> -->
								<LoadingIcon
									v-if="
										formTrackingNumber.shipping_id?.id == shipment.id &&
										isLoadingButton == 'addTrackingNumber'
									"
									class="text-gray-500 absolute top-4 right-4 text-lg" />
								<FontAwesomeIcon
									v-else
									v-tooltip="ctrans('Barcode print')"
									icon="fal fa-print"
									class="text-gray-500 absolute top-4 right-4 text-lg"
									fixed-width
									aria-hidden="true" />
								<div
									v-if="isLoadingButton == 'addTrackingNumber'"
									class="bg-black/40 rounded-md absolute inset-0 z-10"></div>
							</div>
						</div>

						<!-- Field: Address -->
						<!-- <template v-if="formTrackingNumber?.errors?.address">
                            <div class="relative my-3 p-2 rounded bg-gray-100"
                                :class="formTrackingNumber?.errors?.address ? 'errorShake' : ''">
                                <PureAddress v-model="copyDeliveryAddress" :options="address?.options" xfieldLabel />
                                <div v-if="isLoadingButton"
                                    class="absolute inset-0 bg-black/40 text-white flex place-content-center items-center text-4xl">
                                    <LoadingIcon />
                                </div>
                            </div>

                            <div class="flex justify-end mt-3">
                                <Button :style="'save'" :loading="isLoadingButton == 'addTrackingNumber'" :label="'save'"
                                    :disabled="!formTrackingNumber.shipping_id || !(formTrackingNumber.shipping_id?.api_shipper ? true : formTrackingNumber.tracking_number)
                                        " full
                                    @click="() => onSubmitAddressThenShipment()" />
                            </div>
                        </template> -->
					</div>
				</div>

				<!-- Section: Other options -->
				<div class="border border-gray-200 rounded-md mt-3">
				<button
					type="button"
					class="w-full flex items-center justify-between px-3 py-2.5 text-sm font-medium text-left transition-colors"
					:class="isSectionLocked ? 'text-gray-400 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50'"
					:disabled="isSectionLocked && !canOverrideLock"
					v-tooltip="isSectionLocked ? (lockedByCustomer ? ctrans('Shipper locked by the customer') : ctrans('Locked by shipping rules for :scope', { scope: shipper_directive?.locked_scope ?? '' })) : ''"
					@click="toggleSection('other_options')">
					<span class="flex items-baseline gap-2 min-w-0">
						{{ ctrans("Other shippers") }} ({{ otherShippers.length }})
						<span v-if="otherShippers.length && selectedShipment !== 'other_options'" class="text-xs text-gray-400 font-normal truncate">
							{{ otherShippers.slice(0, 4).map((shipper) => shipper.code || shipper.name).join(", ") }}<template v-if="otherShippers.length > 4">…</template>
						</span>
					</span>
					<FontAwesomeIcon
						:icon="isSectionLocked ? faLock : faChevronDown"
						class="text-gray-400 transition-transform"
						:class="!isSectionLocked && selectedShipment === 'other_options' ? 'rotate-180' : ''"
						fixed-width
						aria-hidden="true" />
				</button>

				<div v-if="selectedShipment === 'other_options'" class="px-3 pb-3">
					<!-- Section: Select shipping -->
					<div class="">
						<PureMultiselectInfiniteScroll
							v-model="formTrackingNumber.shipping_id"
							@update:modelValue="
								() => set(formTrackingNumber, ['errors', 'address'], null)
							"
							:fetchRoute="shipments_routes.fetch_route"
							required
							:disabled="isLoadingButton == 'addTrackingNumber'"
							:placeholder="ctrans('Select shipping')"
							object
							@optionsList="(e) => (optionShippingList = e)"
							:optionFunc="(option) => !option.api_shipper"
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
									<span class="text-sm text-gray-400">({{ option.code }})</span>
								</div>
							</template>
						</PureMultiselectInfiniteScroll>
						<p
							v-if="get(formTrackingNumber, ['errors', 'shipping_id'])"
							class="mt-2 text-sm text-red-500">
							{{ formTrackingNumber.errors.shipping_id }}
						</p>
						<p
							v-if="get(formTrackingNumber, ['errors', 'shipper']) && !formTrackingNumber.shipping_id?.api_shipper"
							class="mt-2 text-sm text-red-500">
							{{ formTrackingNumber.errors.shipper }}
						</p>
					</div>

					<!-- Tracking number -->
					<div
						v-if="
							formTrackingNumber.shipping_id &&
							!formTrackingNumber.shipping_id?.api_shipper
						"
						class="mt-3">
						<span class="text-xs xpx-1 my-2">
							<FontAwesomeIcon icon="fas fa-asterisk" class="text-red-500" fixed-width aria-hidden="true" />
							{{ ctrans("Tracking number") }}:
						</span>
						<PureInput
							v-model="formTrackingNumber.tracking_number"
							placeholder="ABC-DE-1234567"
							xxkeydown.enter="() => onSubmitAddService(action, closed)" />
						<p v-if="trackingChannel" class="mt-2 text-sm text-amber-700">
							<FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
							{{ ctrans("This order is from the customer's :channel store. The tracking number you type here is sent to :channel when you dispatch and cannot be changed afterwards. Make sure it is the real tracking number.", { channel: trackingChannel }) }}
						</p>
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

					<div class="flex justify-end mt-3">
						<Button
							:style="'save'"
							:loading="isLoadingButton == 'addTrackingNumber'"
							:label="ctrans('Save')"
							:disabled="
								!formTrackingNumber.shipping_id ||
								!(formTrackingNumber.shipping_id?.api_shipper
									? true
									: formTrackingNumber.tracking_number)
							"
							full
							@click="() => onSubmitShipment()" />
					</div>
				</div>
				</div>

				<!-- Section: Customer collects -->
				<div v-if="collection_option?.can_set" class="border border-gray-200 rounded-md mt-3 px-3 py-2.5">
					<div class="flex items-center justify-between gap-3">
						<div class="min-w-0">
							<div class="text-sm font-medium">{{ ctrans("Customer collects") }}</div>
							<div class="text-xs text-gray-500">
								{{ ctrans("No carrier and no tracking number: the customer picks the order up at the warehouse.") }}
							</div>
						</div>
						<div class="shrink-0 flex items-center gap-x-2">
							<FontAwesomeIcon
								v-if="collection_option.order_keeps_amounts"
								v-tooltip="ctrans('This order is already invoiced. Setting it for collection does not change the invoice: its shipping, charges and tax stay as they are. Ask the accounting team if the invoice needs to be corrected.')"
								icon="fal fa-exclamation-triangle"
								class="text-amber-500 cursor-help"
								fixed-width
								aria-hidden="true" />
							<Button
								type="tertiary"
								data-track="action:delivery_note.collection.set"
								:label="ctrans('Set for collection')"
								:loading="isSettingCollection"
								@click="onSetForCollection">
								<template #icon>
									<FontAwesomeIcon :icon="faHandHoldingBox" class="text-green-600" fixed-width aria-hidden="true" />
								</template>
							</Button>
						</div>
					</div>
					<p v-if="!collection_option.order_keeps_amounts" class="mt-2 text-xs text-gray-500">
						{{ ctrans("The order follows: shipping is removed and the collection charge and tax are recalculated.") }}
					</p>
					<p v-if="collectionError" class="mt-2 text-xs text-red-600">{{ collectionError }}</p>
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
	</div>

	<!-- Modal: Error Modal edit address -->
	<Modal
		:isOpen="isModalErrorShipment"
		@onClose="() => (isModalErrorShipment = false)"
		width="w-full max-w-xl"
		closeButton>
		<div>
			<div class="text-center font-bold mb-4 text-xl text-red-600">
				{{ ctrans("Error on save create label") }}
			</div>

			<div
				v-if="shipmentErrorMessage"
				class="bg-red-100 border border-red-300 text-red-500 rounded px-4 py-2">
				{{ shipmentErrorMessage }}
			</div>

			<!-- Section: Create label -->
			<div class="w-full mt-3">
				<!-- Field: Address -->
				<div
					class="relative my-3 p-2 pr-4 rounded bg-gray-100 max-h-[450px] overflow-y-auto"
					:class="formTrackingNumber?.errors?.address ? 'errorShake' : ''">
					<!-- <div class="flex justify-center mb-2">
                        <Button @click="() => onCopyDataCustomer()" type="tertiary" size="xxs" key="1" icon="fal fa-user" :label="'Use customer data'">
                        </Button>
                    </div> -->

					<!-- Field Address: Company Name -->
					<div v-if="shipping_fields" class="col-span-2 mb-2">
						<div class="flex justify-between items-center">
							<label for="selectCountry" class="mb-1 block text-xs font-medium">
								{{ ctrans("Company") }}
							</label>

							<div
								v-if="customer?.company_name"
								@click="() => onCopyDataCustomer('company_name')"
								class="text-xxs underline cursor-pointer text-gray-500 hover:text-gray-700">
								{{ ctrans("Copy customer's Company") }}
								<InformationIcon
									:information="customer?.company_name"
									class="opacity-100" />
							</div>
						</div>
						<PureInput
							v-model="copyDeliveryAddress.company_name"
							placeholder="Enter company name" />
					</div>

					<!-- Field Address: Contact Name -->
					<div v-if="shipping_fields" class="col-span-2 mb-2">
						<div class="flex justify-between items-center">
							<label for="selectCountry" class="mb-1 block text-xs font-medium">
								{{ ctrans("Contact Name") }}
							</label>

							<div
								v-if="customer?.contact_name"
								@click="() => onCopyDataCustomer('contact_name')"
								class="text-xxs underline cursor-pointer text-gray-500 hover:text-gray-700">
								{{ ctrans("Copy customer's contact name") }}
								<InformationIcon
									:information="customer?.contact_name"
									class="opacity-100" />
							</div>
						</div>
						<PureInput
							v-model="copyDeliveryAddress.contact_name"
							placeholder="Enter phone number" />
					</div>

					<!-- Field Address: Phone -->
					<div v-if="shipping_fields" class="col-span-2 mb-2">
						<div class="flex justify-between items-center">
							<label for="selectCountry" class="mb-1 block text-xs font-medium">
								{{ ctrans("Phone") }}
							</label>

							<div
								v-if="customer?.phone"
								@click="() => onCopyDataCustomer('phone')"
								class="text-xxs underline cursor-pointer text-gray-500 hover:text-gray-700">
								{{ ctrans("Copy customer's phone") }}
								<InformationIcon
									:information="customer?.phone"
									class="opacity-100" />
							</div>
						</div>
						<PureInput
							v-model="copyDeliveryAddress.phone"
							placeholder="Enter phone number" />
					</div>

					<!-- Field Address: Email -->
					<div v-if="shipping_fields" class="col-span-2 mb-2">
						<div class="flex justify-between items-center">
							<label for="selectCountry" class="mb-1 block text-xs font-medium">
								{{ ctrans("Email") }}
							</label>

							<div
								v-if="customer?.email"
								@click="() => onCopyDataCustomer('email')"
								class="text-xxs underline cursor-pointer text-gray-500 hover:text-gray-700">
								{{ ctrans("Copy customer's email") }}
								<InformationIcon
									:information="customer?.email"
									class="opacity-100" />
							</div>
						</div>
						<PureInput
							v-model="copyDeliveryAddress.email"
							placeholder="Enter email address" />
					</div>

					<PureAddress v-model="copyDeliveryAddress.address" :options="addressOptions" />
					<div
						v-if="isLoadingButton"
						class="absolute inset-0 bg-black/40 text-white flex place-content-center items-center text-4xl">
						<LoadingIcon />
					</div>
				</div>

				<!-- Button: Save -->
				<div class="flex justify-end mt-3">
					<Button
						:style="'save'"
						:loading="isLoadingButton == 'addTrackingNumber'"
						:label="'try again'"
						:disabled="
							isLoadingButton ||
							!formTrackingNumber.shipping_id ||
							!(formTrackingNumber.shipping_id?.api_shipper
								? true
								: formTrackingNumber.tracking_number)
						"
						full
						@click="() => onSubmitAddressThenShipment()" />
				</div>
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

	<ConfirmDialog :group="'confirm-delete'">
		<template #icon>
			<FontAwesomeIcon :icon="faExclamationCircle" class="text-yellow-500" fixed-width />
		</template>
	</ConfirmDialog>
</template>
