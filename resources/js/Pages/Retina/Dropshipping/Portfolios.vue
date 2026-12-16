<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { capitalize } from "@/Composables/capitalize"
import { computed, reactive, ref, watch, onMounted, onBeforeUnmount, inject, provide } from "vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import RetinaTablePortfoliosManual from "@/Components/Tables/Retina/RetinaTablePortfoliosManual.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import Modal from "@/Components/Utils/Modal.vue"
import AddPortfoliosWithUpload from "@/Components/Dropshipping/AddPortfoliosWithUpload.vue"
import AddPortfolios from "@/Components/Dropshipping/AddPortfolios.vue"
import AddBundles from "@/Components/Dropshipping/AddBundles.vue"
import { InputNumber, Message, Popover } from "primevue"
import Checkbox from "primevue/checkbox"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faSyncAlt } from "@fas"
import { useTimeCountdown } from "@/Composables/useFormatTime"
import { addDays } from "date-fns"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import {
	faFileExcel,
	faImage,
	faArrowLeft,
	faArrowRight,
	faUpload,
	faBox,
	faEllipsisV,
	faDownload,
	faTimes,
	faPencilAlt,
	faTag,
	faLanguage,
	faExclamationTriangle,
	faSave
} from "@fal"
import { faCheck } from "@fas"
import axios from "axios"
import { Table as TableTS } from "@/types/Table"
import { CustomerSalesChannel } from "@/types/customer-sales-channel"
import RetinaTablePortfoliosPlatform from "@/Components/Tables/Retina/RetinaTablePortfoliosPlatform.vue"
import RetinaTablePortfoliosShopify from "@/Components/Tables/Retina/RetinaTablePortfoliosShopify.vue"
import { ulid } from "ulid"
import PlatformWarningNotConnected from "@/Components/Retina/Platform/PlatformWarningNotConnected.vue"
import PlatformWarningNotConnectedShopify from "@/Components/Retina/Platform/PlatformWarningNotConnectedShopify.vue"
import { useTruncate } from "@/Composables/useTruncate"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import { useTabChange } from "@/Composables/tab-change"
import TableRetinaPlatformPortfolioLogs from "@/Components/Tables/Retina/TableRetinaPlatformPortfolioLogs.vue"
import { useEchoRetinaPersonal } from "@/Stores/echo-retina-personal"
import PureProgressBar from "@/Components/PureProgressBar.vue"
import UploadExcel from "@/Components/Upload/UploadExcel.vue"
import { UploadPallet } from "@/types/Pallet"
import RetinaTablePortfoliosBundles from "@/Components/Tables/Retina/RetinaTablePortfoliosBundles.vue"

interface UploadSection {
	title: {
		label: string
		information: string
	}
	progressDescription: string
	upload_spreadsheet: UploadPallet
	preview_template: {
		header: string[]
		rows: {}[]
	}
}

library.add(
	faFileExcel,
	faCheck,
	faSyncAlt,
	faImage,
	faSyncAlt,
	faBox,
	faArrowLeft,
	faArrowRight,
	faUpload,
	faPencilAlt,
	faTag
)

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	tabs: TSTabs
	download_route: any
	is_closed: boolean
	product_texts_language?: {
		name: string
		can_change: boolean
		change_route: routeType
	}
	content?: {
		portfolio_empty?: {
			title?: string
			description?: string
			separation?: string
			sync_button?: string
			add_button?: string
		}
	}
	bulk_import_product: UploadSection
	products?: TableTS
	bundles?: TableTS
	logs?: {}
	routes: {
		batch_all: routeType
		batch_match: routeType
		shopify_price_management: routeType | false
		syncAllRoute: routeType
		addPortfolioRoute: routeType
		bulk_upload: routeType
		bulk_unlink: routeType
		bulk_unlink_only: routeType
		bulk_retranslate: (routeType & { language: string; max: number }) | false
		batch_all_dimensions_update: routeType
		itemRoute: routeType
		updatePortfolioRoute: routeType
		batchDeletePortfolioRoute: routeType
		clonePortfolioRoute: routeType
		single_match: routeType
		single_create_new: routeType
		fetch_products: routeType
	}
	platform_user_id: number
	step: {
		current: number
	}
	platform_data: {
		id: number
		code: string // 'manual' | 'shopify' | 'ebay' | 'amazon'
		name: string
		type: string
	}
	is_platform_connected: boolean
	customer_sales_channel: CustomerSalesChannel
	channels: object
	count_product_not_synced: number

	// inactive: {}
	product_count: number
	download_portfolio_customer_sales_channel_url: string | null
	last_created_at_download_portfolio_customer_sales_channel: string | null
	ebay_warehouse_policy_msg: {
		show_msg: boolean
		customer_country: string
	}
	bundle_routes: any
	shop_data: {
        currency_code: string
		currency_symbol: string
    }
}>()

const step = ref(props.step)
const isPlatformManual = computed(() => props.platform_data.type === "manual")
const bulkDeleteListingOutcome = computed(() => {
	switch (props.platform_data.type) {
		case "woocommerce":
		case "magento":
		case "wix":
		case "amazon":
			return ctrans("The products are also deleted from your store.")
		case "ebay":
			return ctrans("Their eBay listings are ended.")
		case "shopify":
			return ctrans("The products stay in your Shopify store, but we stop stocking them there. Delete them in Shopify if you no longer want them.")
		default:
			return ctrans("The listings stay in your store, so delete them there if you no longer want them.")
	}
})
const isOpenModalPortfolios = ref(false)
const isOpenModalCreateBundle = ref(false)
const isOpenModalCloneProgress = ref(false)
const isOpenModalFetchProgress = ref(false)
const isOpenModalUploadProgress = ref(false)
const cloneProgressData = ref({
	data: {
		number_success: 0,
		number_fails: 0,
	},
	done: 0,
	total: 0,
})

const uploadProgressData = ref({
	data: {
		number_success: 0,
		number_fails: 0,
	},
	done: 0,
	total: 0,
})

const cloneSourceChannelName = ref("")
const isLoadingUpload = ref(false)
const isLoadingClone = ref(false)
const selectedData = reactive({
	products: [] as number[],
})
const isHiddenBulkButton = ref(false)

const showBulkButton = () => {
	isHiddenBulkButton.value = false
}

const hideBulkButton = () => {
	isHiddenBulkButton.value = true
}

const onUploadToShopify = () => {
	if (!props.routes.bulk_upload?.name) {
		notify({
			title: ctrans("No route defined"),
			type: "error",
		})
		return
	}

	router.post(
		route(props.routes.bulk_upload.name, props.routes.bulk_upload.parameters),
		{
			portfolios: selectedData.products,
		},
		{
			preserveScroll: true,
			onBefore: () => (isLoadingUpload.value = true),
			onError: (error) => {
				notify({
					title: ctrans("Something went wrong"),
					text: "",
					type: "error",
				})
			},
			onSuccess: () => {
				selectedData.products = []
				router.reload({ only: ["pageHead", "products"] })
				notify({
					title: ctrans("Success!"),
					text: `Portfolios successfully uploaded to ${props.platform_data.name}`,
					type: "success",
				})
				props.step.current = 1
			},
			onFinish: () => {
				isLoadingUpload.value = false
			},
		}
	)
}

const downloadUrl = (type: string, extraParams: Record<string, unknown> = {}) => {
	if (props.download_route?.[type]?.name) {
		return route(props.download_route[type].name, {
			...props.download_route[type].parameters,
			...extraParams,
		})
	} else {
		return ""
	}
}

const _popover = ref()
const _clone_popover = ref()
const _import_modal = ref(false)
const _export_popover = ref()

// Method: Platform reconnect
const onClickReconnect = async (customerSalesChannel: CustomerSalesChannel) => {
	try {
		const response = await axios[customerSalesChannel.reconnect_route.method || "get"](
			route(
				customerSalesChannel.reconnect_route.name,
				customerSalesChannel.reconnect_route.parameters
			)
		)
		if (response.status !== 200) {
			throw new Error("Something went wrong. Try again later.")
		} else {
			window.location.href = response.data
		}
	} catch (error: any) {
		notify({
			title: "Something went wrong",
			text: error.message || "Please try again later.",
			type: "error",
		})
	}
}

// Method: Clone manual portfolios
const cloneSimulationInterval = ref<number | null>(null)

const onCloneManualPortfolio = async (
	sourceCustomerSalesChannelId: string | number,
	sourceChannelName?: string,
	totalPortfolios?: number
) => {
	cloneSourceChannelName.value = sourceChannelName || ""

	const total = totalPortfolios || 0
	cloneProgressData.value = {
		data: {
			number_success: 0,
			number_fails: 0,
		},
		done: 0,
		total: total,
	}

	router.post(
		route(props.routes.clonePortfolioRoute.name, {
			...props.routes.clonePortfolioRoute.parameters,
			customerSalesChannel: sourceCustomerSalesChannelId,
		}),
		{},
		{
			onBefore: () => {
				isLoadingClone.value = true
				isOpenModalCloneProgress.value = true
				_clone_popover.value?.hide()
			},
			onError: (error) => {
				notify({
					title: ctrans("Something went wrong"),
					text: "",
					type: "error",
				})
				isOpenModalCloneProgress.value = false
				if (cloneSimulationInterval.value) {
					clearInterval(cloneSimulationInterval.value)
					cloneSimulationInterval.value = null
				}
			},
			onSuccess: () => {
				selectedData.products = []
				notify({
					title: ctrans("Success!"),
					text: ctrans(`Portfolios cloning started in background.`),
					type: "success",
				})
				props.step.current = 1

				setTimeout(() => {
					if (cloneProgressData.value.done === 0 && cloneProgressData.value.total > 0) {
						startProgressSimulation()
					}
				}, 2000)
			},
			onFinish: () => {
				isLoadingClone.value = false
			},
		}
	)
}

const startProgressSimulation = () => {
	if (cloneSimulationInterval.value) return

	const total = cloneProgressData.value.total
	if (total === 0) return

	const intervalMs = Math.max(100, Math.min(500, 10000 / total))

	cloneSimulationInterval.value = window.setInterval(() => {
		if (cloneProgressData.value.done >= cloneProgressData.value.total) {
			if (cloneSimulationInterval.value) {
				clearInterval(cloneSimulationInterval.value)
				cloneSimulationInterval.value = null
			}

			setTimeout(() => {
				isOpenModalCloneProgress.value = false
				router.reload({ only: ["pageHead", "products"] })
				notify({
					title: ctrans("Cloning Complete!"),
					text: ctrans(":total products cloned.", {
						total: cloneProgressData.value.total,
					}),
					type: "success",
				})
			}, 1000)
			return
		}

		cloneProgressData.value = {
			...cloneProgressData.value,
			done: cloneProgressData.value.done + 1,
			data: {
				...cloneProgressData.value.data,
				number_success: cloneProgressData.value.data.number_success + 1,
			},
		}
	}, intervalMs)
}

onBeforeUnmount(() => {
	if (cloneSimulationInterval.value) {
		clearInterval(cloneSimulationInterval.value)
	}
})

const echoRetinaPersonal = useEchoRetinaPersonal()

watch(
	() => echoRetinaPersonal.progressBars?.ClonePortfolio,
	(newProgress) => {
		if (!newProgress) return

		const progressForChannel = newProgress[props.customer_sales_channel.id]
		if (progressForChannel) {
			cloneProgressData.value = {
				data: progressForChannel.data,
				done: progressForChannel.done,
				total: progressForChannel.total,
			}

			if (
				progressForChannel.done >= progressForChannel.total &&
				progressForChannel.total > 0
			) {
				setTimeout(() => {
					isOpenModalCloneProgress.value = false
					router.reload({ only: ["pageHead", "products"] })
					notify({
						title: ctrans("Cloning Complete!"),
						text: ctrans(":success products cloned successfully, :fails failed.", {
							success: progressForChannel.data.number_success,
							fails: progressForChannel.data.number_fails,
						}),
						type: progressForChannel.data.number_fails > 0 ? "warn" : "success",
					})
				}, 1500)
			}
		}
	},
	{ deep: true }
)

watch(
	() => echoRetinaPersonal.progressBars?.CheckPortfolios?.[props.customer_sales_channel.id],
	(progress) => {
		if (progress && progress.total > 0) {
			router.reload({ only: ["pageHead", "products"] })
		}
	},
	{ deep: true }
)

// Section: Bulk upload to Shopify/Ebay/etc
const isLoadingBulkDeleteUpload = ref(false)
// const selectedPortfoliosToSync = ref([])
const bulkUpload = () => {
	router[props.routes.bulk_upload.method || "post"](
		route(props.routes.bulk_upload.name, props.routes.bulk_upload.parameters),
		{
			portfolios: null,
		},
		{
			preserveScroll: true,
			// onBefore: () => isLoadingUpload.value = true,
			onStart: () => {
				isLoadingBulkDeleteUpload.value = true
			},
			onSuccess: () => {
				// set(progressToUploadToShopify.value, [product.id], 'loading')
			},
			onFinish: () => {
				isLoadingBulkDeleteUpload.value = false
			},
			onError: (error) => {
				notify({
					title: ctrans("Something went wrong"),
					text: error.message || ctrans("An error occurred while uploading portfolios"),
					type: "error",
				})
			},
		}
	)
}

const progressToUploadToShopify = ref<{ [key: number]: string }>({})
const selectedProducts = ref<number[]>([])

const loadingAction = ref([])
const modalBulkEditPrice = ref(false)
const selectedEditProduct = ref([])

const openBulkEditModal = () => {
	bulkEditPriceErrors.value = []
	bulkEditPricePartlySaved.value = false
	bulkEditPriceQueued.value = 0
	modalBulkEditPrice.value = true
}

const progessbar = ref({
	data: {
		number_success: 0,
		number_fails: 0,
	},
	done: true,
	total: selectedProducts.value.length,
})

const debReloadPage = () => {
	router.reload({
		except: ["auth", "breadcrumbs", "flash", "layout", "localeData", "pageHead", "ziggy"],
	})
}

const onSuccessEditCheckmark = () => {
	selectedProducts.value = []

	progessbar.value = { ...progessbar.value, done: false, total: selectedProducts.value.length }
}

const onFailedEditCheckmark = (error: any) => {
	notify({
		title: ctrans("Something went wrong."),
		text: error?.response?.data?.products || ctrans("An error occurred."),
		type: "error",
	})
}

const onSuccessBulkMatch = () => {
	selectedProducts.value = []

	notify({
		title: ctrans("Matching started"),
		text: ctrans("Your products are being matched with the listings already on your shop."),
		type: "success",
	})

	debReloadPage()
}

const managePriceOnMatch = ref(false)
const matchPriceData = computed(() =>
	props.platform_data.type === 'shopify' ? { manage_price: managePriceOnMatch.value } : {}
)

const isOpenBulkPriceManagement = ref(false)
const bulkPriceManagedByUs = ref<"shopify" | "us">("shopify")
const submitBulkPriceManagement = () => {
	isOpenBulkPriceManagement.value = false
	if (!props.routes.shopify_price_management) {
		return
	}
	submitPortfolioAction({
		label: "bulk-price-management",
		name: props.routes.shopify_price_management.name,
		parameters: props.routes.shopify_price_management.parameters,
		method: "post",
		data: { managed_by_us: bulkPriceManagedByUs.value === "us" },
	})
}

const pendingBulkAction = ref<any>(null)

const isOpenRetranslate = ref(false)
const isRetranslating = ref(false)
const retranslateCount = ref(0)
const retranslateResult = ref<{ in_store: number; only_my_products: number; refused: string[] } | null>(null)
const retranslateError = ref<string | null>(null)

const openRetranslate = () => {
	retranslateCount.value = selectedProducts.value.length
	retranslateResult.value = null
	retranslateError.value = null
	isOpenRetranslate.value = true
}

const closeRetranslate = () => {
	isOpenRetranslate.value = false
	if (retranslateResult.value) {
		selectedProducts.value = []
		debReloadPage()
	}
}

const submitRetranslate = async () => {
	if (!props.routes.bulk_retranslate) return
	isRetranslating.value = true
	retranslateError.value = null
	try {
		const response = await axios.post(
			route(props.routes.bulk_retranslate.name, props.routes.bulk_retranslate.parameters),
			{ portfolios: selectedProducts.value }
		)
		retranslateResult.value = response.data
	} catch (error: any) {
		const errors = error?.response?.data?.errors
		retranslateError.value = errors ? String(Object.values(errors).flat()[0]) : ctrans("Something went wrong part way. Some products may already have their new texts: reload the page to check before trying again.")
	} finally {
		isRetranslating.value = false
	}
}
const confirmPendingBulkAction = () => {
	const action = pendingBulkAction.value
	pendingBulkAction.value = null
	if (action) {
		submitPortfolioAction(action)
	}
}

const submitPortfolioAction = async (action: any) => {
	loadingAction.value.push(action.label)
	try {
		const method = action?.method?.toLowerCase() || "get"
		const url = route(action.name, action?.parameters)
		const data = { portfolios: selectedProducts.value, ...(action?.data ?? {}) }

		const response = await axios({
			method,
			url,
			data: method === "get" ? undefined : data,
			params: method === "get" ? data : undefined,
		})

		if (action.label === "bulk-create") {
			isOpenModalUploadProgress.value = true
		}

		if (action.label === "bulk-match") {
			onSuccessBulkMatch()

			return
		}

		if (action.label === "bulk-price-management") {
			selectedProducts.value = []
			notify({
				title: ctrans("Saved"),
				text: response.data?.queued > 0
					? ctrans("The price of :count products is being sent to your Shopify in the background, about one per second.", { count: response.data.queued })
					: ctrans(":count products changed. Products we created in your Shopify always take the price you set here.", { count: response.data?.changed ?? 0 }),
				type: "success",
			})
			debReloadPage()

			return
		}

		if (action.label === "bulk-unlink" && response.data?.queued > 0) {
			selectedProducts.value = []
			notify({
				title: ctrans("Removing :count products", { count: response.data.queued }),
				text: ctrans("They are removed in the background, about one per second. Refresh the page in a few minutes to see the list without them."),
				type: "success",
			})
			debReloadPage()

			return
		}

		debReloadPage()
		onSuccessEditCheckmark()
	} catch (error: any) {
		onFailedEditCheckmark(error)
	} finally {
		loadingAction.value = []
	}
}

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const key = ref(ulid())

// ========= handle upload to R2 and get download link
const codeString = ref<string | null>(null)
const isSocketActive = ref(false)

let channel: any = null
let fetchChannel: any = null
const isModalReadyDownloadImages = ref(false)
const isModalDownloadImages = ref(false)
const stateDownloadImagesReady = ref<string | null>(null)
const linkDownloadImages = ref(null)
const initSocketListener = () => {
	if (!window.Echo || !codeString.value) return

	isSocketActive.value = true
	stateDownloadImagesReady.value = "loading"
	isModalDownloadImages.value = true

	const socketEvent = `upload-portfolio-to-r2.${codeString.value}`
	const socketAction = ".upload-portfolio-to-r2"

	if (channel) {
		channel.stopListening(socketAction)
	}

	if (fetchChannel) {
		fetchChannel.stopListening(socketAction)
	}

	channel = window.Echo.private(socketEvent).listen(socketAction, (eventData: any) => {
		stateDownloadImagesReady.value = "success"
		linkDownloadImages.value = "https://" + eventData.download_url
		isModalDownloadImages.value = false
		isModalReadyDownloadImages.value = true

		notify({
			title: "Your download images is ready",
			text: "Click download button to get your files.",
			type: "success",
		})

		sessionStorage.removeItem("download_code")
		codeString.value = null
		// stop listening after this event
		channel.stopListening(socketAction)
		isSocketActive.value = false
	})
}

const initSocketFetchListener = () => {
	fetchChannel = window.Echo.private(`platform.${props.platform_user_id}.fetch-product`).listen(
		".platform-fetch-progress",
		(eventData: any) => {
			cloneProgressData.value = {
				data: eventData,
				done: eventData.number_success,
				total: eventData.number_total,
			}

			isSocketActive.value = false
			if (eventData.number_success + eventData.number_fails == eventData.number_total) {
				setTimeout(() => {
					isOpenModalFetchProgress.value = false
					window.location.reload()
				}, 1000)
			}
		}
	)
}

const uploadingPortfolioIds = ref<number[]>([])
provide("uploadingPortfolioIds", uploadingPortfolioIds)

const onSingleUploadFinished = (portfolioId: number) => {
	router.reload({
		onFinish: () => {
			uploadingPortfolioIds.value = uploadingPortfolioIds.value.filter((id) => id !== portfolioId)
		},
	})
}

const initSocketUploadListener = () => {
	fetchChannel = window.Echo.private(
		`channel.${props.customer_sales_channel?.id}.upload-product`
	).listen(".channel-upload-progress", (eventData: any) => {
		if (eventData.statistics?.total === 1 && !isOpenModalUploadProgress.value) {
			onSingleUploadFinished(eventData.portfolio?.id)
			return
		}

		isOpenModalUploadProgress.value = true
		uploadProgressData.value = {
			done: eventData.statistics?.success,
			total: eventData.statistics?.total,
			data: {
				number_fails: eventData.statistics?.fail,
				number_success: eventData.statistics?.success,
			},
		}

		isSocketActive.value = false
		if (
			eventData.statistics?.success + eventData.statistics?.fail ==
			eventData.statistics?.total
		) {
			setTimeout(() => {
				isOpenModalUploadProgress.value = false
				window.location.reload()
			}, 1000)
		}
	})
}

watch(
	() => props.download_portfolio_customer_sales_channel_url,
	() => {
		if (props.download_portfolio_customer_sales_channel_url) {
			sessionStorage.removeItem("download_code")
			linkDownloadImages.value =
				"https://" + props.download_portfolio_customer_sales_channel_url
		} else {
			linkDownloadImages.value = null
		}
	},
	{
		immediate: true,
	}
)

// === STORAGE & SOCKET SYNC ===
onMounted(() => {
	initSocketFetchListener()
	initSocketUploadListener()

	const storedCode = sessionStorage.getItem("download_code")
	if (storedCode) {
		codeString.value = storedCode
		initSocketListener()
	}

	watch(codeString, (newCode) => {
		if (newCode) {
			sessionStorage.setItem("download_code", newCode)
			initSocketListener()
		}
	})

	if (window.Echo && layout.user?.customer_id) {
		window.Echo.private(`retina.${layout.user.customer_id}.customer`).listen(".bulk-match-finished", onBulkMatchFinished)
	}

	onBeforeUnmount(() => {
		if (channel) channel.stopListening(".upload-portfolio-to-r2")
		linkDownloadImages.value = null
		if (window.Echo && layout.user?.customer_id) {
			window.Echo.private(`retina.${layout.user.customer_id}.customer`).stopListening(".bulk-match-finished")
		}
	})
})

const onBulkMatchFinished = (eventData: { customer_sales_channel_id: number, matched: number, ignored: number }) => {
	if (eventData.customer_sales_channel_id != props.customer_sales_channel?.id) {
		return
	}

	notify({
		title: ctrans("Matching finished"),
		text: eventData.matched
			? ctrans(":matched products found on your shop are being linked. :ignored were not found by SKU.", { matched: eventData.matched, ignored: eventData.ignored })
			: ctrans("None of the products were found on your shop by SKU. Check that the SKUs on your shop match the product codes here."),
		type: eventData.matched ? "success" : "warning",
	})

	debReloadPage()
}

const handleDownloadClick = async (type: string, event: Event) => {
	event.preventDefault()
	const url = downloadUrl(type)

	if (!url) {
		console.error("No valid URL found for download")
		return
	}
	// Convert URL to string if it's a Router object
	const urlString = typeof url === "string" ? url : url.toString()

	try {
		const response = await axios.get(urlString, {})
		if (response.status !== 200) {
			notify({
				title: "Something went wrong.",
				text: "An error occurred.",
				type: "error",
			})
			return
		}

		if (response.data) {
			codeString.value = response.data
			initSocketListener()
		}
	} catch (error) {
		console.error("Download failed:", error)
		notify({
			title: "Something went wrong.",
			text: "An error occurred.",
			type: "error",
		})
	}
}

// Time countdown for download link expiration
const timeCountdown = ref("")
const countdownInterval = ref<number | null>(null)

// Set countdown for download link expiration
const setCountdown = (expiryDate: Date) => {
	clearInterval(countdownInterval.value!)

	// Initial update
	timeCountdown.value = useTimeCountdown(expiryDate.toISOString(), { human: true })

	// Update every second
	countdownInterval.value = window.setInterval(() => {
		const countdown = useTimeCountdown(expiryDate.toISOString(), { human: true })
		timeCountdown.value = countdown

		// Clear interval when countdown is done
		if (!countdown) {
			if (countdownInterval.value !== null) {
				clearInterval(countdownInterval.value)
			}
			timeCountdown.value = "Expired"
		}
	}, 1000)
}

// Update the time left
const updateTimeLeft = () => {
	if (!props.last_created_at_download_portfolio_customer_sales_channel) {
		timeCountdown.value = "Download link is ready"
		return
	}

	const expiryDate = addDays(
		new Date(props.last_created_at_download_portfolio_customer_sales_channel),
		1
	)
	const now = new Date()

	if (now > expiryDate) {
		timeCountdown.value = "Expired"
		return
	}

	setCountdown(expiryDate)
}

const bulkUpdatePriceData = ref({ pricing_type: "percent", pricing_value: 0 })

const switchBulkPricingMode = (mode) => {
	if (bulkUpdatePriceData.value.pricing_type === mode) return
	bulkUpdatePriceData.value = { pricing_type: mode, pricing_value: 0 }
}

const bulkEditPriceErrors = ref<string[]>([])
const bulkEditPricePartlySaved = ref(false)
const bulkEditPriceQueued = ref(0)

const submitBulkEditPrice = async (type) => {
	loadingAction.value.push("bulk-edit")
	bulkEditPriceErrors.value = []
	bulkEditPricePartlySaved.value = false

	try {
		const response = await axios.post(route(`retina.models.portfolios.update_new_product_price.${type}`), {
			items: selectedProducts.value,
			...bulkUpdatePriceData.value,
		})

		debReloadPage()
		onSuccessEditCheckmark()
		bulkUpdatePriceData.value = { pricing_type: "percent", pricing_value: 0 }

		if (response.data?.queued > 0) {
			bulkEditPriceQueued.value = response.data.queued
			return
		}

		modalBulkEditPrice.value = false
	} catch (error: any) {
		const errors = error?.response?.data?.errors
		bulkEditPriceErrors.value = errors
			? Object.values(errors).flat() as string[]
			: [ctrans("Something went wrong. Please try again.")]

		if (errors?.products) {
			bulkEditPricePartlySaved.value = true
			debReloadPage()
		}
	} finally {
		loadingAction.value = []
	}
}

// Watch for changes to the creation date
watch(() => props.last_created_at_download_portfolio_customer_sales_channel, updateTimeLeft, {
	immediate: true,
})

// Clean up interval when component is unmounted
onBeforeUnmount(() => {
	if (countdownInterval.value) {
		clearInterval(countdownInterval.value)
	}
})

const productAvailibility = [
	{
		key: "exclude_not_for_sale",
		label: ctrans("Exclude products that are not for sale"),
	},
	{
		key: "exclude_out_of_stocks",
		label: ctrans("Exclude products that are out of stock"),
	},
	{
		key: "only_not_for_sale",
		label: ctrans("Only products that are not for sale"),
	},
]

// add the Extended Properties for Products
const productStates = [
	{
		key: "active",
		label: "Active",
	},
	{
		key: "discontinuing",
		label: "Discontinuing",
	},
	{
		key: "discontinued",
		label: "Discontinued",
	},
]

const showExtendedPicker = ref(false)
const isDownloadingExtendedProperties = ref(false)
const extendedColumns = [
	{ key: "product_code", label: "Product code" },
	{ key: "product_user_reference", label: "Product user reference" },
	{ key: "department_code", label: "Department code" },
	{ key: "department_name", label: "Department name" },
	{ key: "subdepartment_code", label: "Sub Department code" },
	{ key: "subdepartment_name", label: "Sub Department name" },
	{ key: "family_code", label: "Family code" },
	{ key: "family_name", label: "Family name" },
	{ key: "product_name", label: "Product name" },
	{ key: "barcode", label: "Barcode (EAN/GTIN)" },
	{ key: "materials_ingredients", label: "Materials/Ingredients" },
	{ key: "unit_dimensions", label: "Unit dimensions" },
	{ key: "unit_net_weight", label: "Unit net weight" },
	{ key: "package_weight_shipping", label: "Package weight (shipping)" },
	{ key: "country_of_origin", label: "Country of origin" },
	{ key: "tariff_code", label: "Tariff code" },
	{ key: "duty_rate", label: "Duty rate" },
	{ key: "hts_us", label: "HTS US" },
	{ key: "available_quantity", label: "Stock" },
	{ key: "status", label: "Status" },
	{ key: "for_sale", label: "For sale" },
	{ key: "data_updated", label: "Data updated" },
]

const selectedExtendedColumns = ref<string[]>(extendedColumns.map((c) => c.key))

const selectedProductStates = ref<string[]>(["active"])
const selectedProductAvailibility = ref<string[]>([])
const includeBundles = ref(false)
const csvDownloadUrl = computed(
	() => downloadUrl("csv", { include_bundles: includeBundles.value ? 1 : 0 }) as string
)
const excludedColumns = computed(() => {
	return extendedColumns.filter((col) => !selectedExtendedColumns.value.includes(col.key))
})
const allSelected = computed(() => {
	return selectedExtendedColumns.value.length === extendedColumns.length
})

function toggleSelectAll() {
	if (allSelected.value) {
		selectedExtendedColumns.value = []
	} else {
		selectedExtendedColumns.value = extendedColumns.map((c) => c.key)
	}
}

const onDownloadExtendedProperties = () => {
	if (!selectedExtendedColumns.value.length) {
		notify({
			title: ctrans("Select at least one column"),
			type: "warn",
		})
		return
	}

	const url = downloadUrl("extended_properties", {
		columns: selectedExtendedColumns.value,
		product_states: selectedProductStates.value,
		product_availability: selectedProductAvailibility.value,
		include_bundles: includeBundles.value ? 1 : 0,
	})

	if (!url) {
		notify({
			title: ctrans("No route defined"),
			type: "error",
		})
		return
	}

	const urlString = typeof url === "string" ? url : url.toString()
	isDownloadingExtendedProperties.value = true
	window.open(urlString, "_blank", "noopener")
	setTimeout(() => {
		isDownloadingExtendedProperties.value = false
	}, 400)
}

const modalUpdateDimension = ref(false)
const isLoadingUpdateDimension = ref(false)
const totalProductsForDimensionUpdate = computed(
	() => props.products?.meta?.total ?? props.products?.data?.length ?? 0
)

const openUpdateDimension = () => {
	modalUpdateDimension.value = true
}

const submitBatchAllDimensionsUpdate = () => {
	if (!props.routes.batch_all_dimensions_update?.name) {
		notify({
			title: ctrans("No route defined"),
			type: "error",
		})
		return
	}

	router.post(
		route(
			props.routes.batch_all_dimensions_update.name,
			props.routes.batch_all_dimensions_update.parameters
		),
		{},
		{
			preserveScroll: true,
			onBefore: () => {
				isLoadingUpdateDimension.value = true
			},
			onSuccess: () => {
				modalUpdateDimension.value = false
				notify({
					title: ctrans("Success!"),
					text: ctrans("Products dimensions update has been started."),
					type: "success",
				})
			},
			onError: () => {
				notify({
					title: ctrans("Something went wrong"),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingUpdateDimension.value = false
			},
		}
	)
}

const layout = inject("layout", layoutStructure)
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead">
		<template #button-upload-to-shopify="{ action }">
			<Button
				@click="onUploadToShopify()"
				:style="action.style"
				:label="action.label"
				:loading="isLoadingUpload"
				:disabled="!selectedData.products.length"
				v-tooltip="
					!selectedData.products.length
						? ctrans('Select at least one product to upload')
						: ''
				" />
		</template>

		<template v-if="props.product_texts_language" #afterTitle2>
			<span class="inline-flex items-center gap-x-1.5 rounded-md border border-gray-200 bg-gray-50 px-2 py-0.5 text-sm font-normal text-gray-600">
				<FontAwesomeIcon :icon="faLanguage" class="text-gray-400" fixed-width aria-hidden="true" />
				{{ ctrans("Product texts in :language", { language: props.product_texts_language.name }) }}
				<Link
					v-if="props.product_texts_language.can_change && !props.is_closed"
					:href="route(props.product_texts_language.change_route.name, props.product_texts_language.change_route.parameters)"
					class="text-gray-500 underline hover:text-gray-800">
					{{ ctrans("Change language") }}
				</Link>
			</span>
		</template>

		<template v-if="!props.is_closed && currentTab !== 'bundles'" #other>
			<div
				class="inline-flex items-center rounded-md border overflow-hidden"
				v-if="props.product_count">
				<a :href="csvDownloadUrl" target="_blank" rel="noopener">
					<Button
						:icon="faDownload"
						label="CSV"
						type="tertiary"
						class="h-9 px-3 py-0 border-0 rounded-none border-r" />
				</a>
				<Button
					@click="(e: MouseEvent) => _export_popover?.toggle(e)"
					v-tooltip="ctrans('Other Export Options')"
					:icon="faEllipsisV"
					class="h-9 px-2 py-0 border-0 rounded-none border-r"
					type="tertiary" />
				<Popover ref="_export_popover">
					<div class="w-72 flex flex-col max-h-[75vh] bg-white rounded-md shadow-lg">
						<div
							class="px-4 py-3 border-b bg-gray-50 flex justify-between items-center sticky top-0 z-10">
							<span class="font-semibold text-sm text-gray-700">{{
								ctrans("Export Options")
							}}</span>
							<button
								@click="toggleSelectAll"
								class="text-xs text-[var(--app-accent)] hover:underline font-medium">
								{{ allSelected ? ctrans("Deselect All") : ctrans("Select All") }}
							</button>
						</div>

						<div class="p-4 overflow-y-auto space-y-5 text-sm">
							<div>
								<div class="font-medium text-gray-800 mb-2">
									{{ ctrans("Bundles") }}
								</div>
								<label
									class="flex items-center gap-2 cursor-pointer hover:bg-gray-50 p-1 rounded">
									<input
										type="checkbox"
										v-model="includeBundles"
										class="rounded border-gray-300 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
									<span>{{ ctrans("Include bundles") }}</span>
								</label>
								<div class="mt-1 pl-1 text-xs text-gray-500">
									{{ ctrans("Applies to both CSV exports. Off by default.") }}
								</div>
							</div>

							<div class="border-t pt-4">
								<div class="font-medium text-gray-800 mb-2">
									{{ ctrans("Columns to Export") }}
								</div>
								<div class="space-y-2">
									<label
										v-for="col in extendedColumns"
										:key="col.key"
										class="flex items-center gap-2 cursor-pointer hover:bg-gray-50 p-1 rounded">
										<input
											type="checkbox"
											:value="col.key"
											v-model="selectedExtendedColumns"
											class="rounded border-gray-300 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
										<span
											:class="{
												'opacity-60': !selectedExtendedColumns.includes(
													col.key
												),
											}">
											{{ ctrans(col.label) }}
										</span>
									</label>
								</div>
							</div>

							<div class="border-t pt-4">
								<div class="font-medium text-gray-800 mb-2">
									{{ ctrans("Product State") }}
								</div>
								<div class="space-y-2">
									<label
										v-for="state in productStates"
										:key="state.key"
										class="flex items-center gap-2 cursor-pointer hover:bg-gray-50 p-1 rounded">
										<input
											type="checkbox"
											:value="state.key"
											v-model="selectedProductStates"
											class="rounded border-gray-300 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
										<span>{{ ctrans(state.label) }}</span>
									</label>
								</div>
							</div>

							<div class="border-t pt-4">
								<div class="font-medium text-gray-800 mb-2">
									{{ ctrans("Product Sale Status") }}
								</div>
								<div class="space-y-2">
									<label
										v-for="availibility in productAvailibility"
										:key="availibility.key"
										class="flex items-center gap-2 cursor-pointer hover:bg-gray-50 p-1 rounded">
										<input
											type="checkbox"
											:value="availibility.key"
											v-model="selectedProductAvailibility"
											class="rounded border-gray-300 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
										<span>{{ ctrans(availibility.label) }}</span>
									</label>
								</div>
							</div>
						</div>

						<div class="p-3 border-t bg-white sticky bottom-0 z-10">
							<Button
								:loading="isDownloadingExtendedProperties"
								:disabled="isDownloadingExtendedProperties"
								type="primary"
								class="w-full !px-3 !py-2 !justify-center"
								@click="onDownloadExtendedProperties"
								:label="ctrans('Export Extended Properties')" />
						</div>
					</div>
				</Popover>

				<a
					v-if="!linkDownloadImages"
					href="#"
					@click.prevent="!isSocketActive && handleDownloadClick('images', $event)">
					<Button
						:icon="faImage"
						type="tertiary"
						class="h-9 px-3 py-0 border-0 rounded-none"
						:disabled="isSocketActive">
						<template #label>
							<LoadingIcon v-if="stateDownloadImagesReady === 'loading'" />
							<span v-else>
								{{ ctrans("Images") }}
							</span>
						</template>
					</Button>
				</a>

				<VTooltip v-else class="w-fit inline">
					<a :href="linkDownloadImages" target="_blank" rel="noopener" download>
						<Button
							:icon="faDownload"
							:label="ctrans('Download images')"
							type="secondary"
							class="border-l-0 rounded-l-none"
							:disabled="isSocketActive">
						</Button>
					</a>
					<template #popper>
						<div class="text-xs tabular-nums">
							{{
								ctrans(":timeCountdown left before link expires", {
									timeCountdown: timeCountdown,
								})
							}}.
						</div>
					</template>
				</VTooltip>
			</div>

			<Button
				@click="(e) => (_import_modal = true)"
				v-tooltip="ctrans('Import from xlsx file')"
				:icon="faUpload"
				xloading="!!isLoadingSpecificChannel.length"
				class="!px-2 h-full"
				type="tertiary"
				key=""
				v-if="!customer_sales_channel?.ban_stock_update_until && !routes?.syncAllRoute" />

			<Button
				@click="() => (isOpenModalPortfolios = true)"
				:label="ctrans('Add products')"
				:icon="'fas fa-plus'"
				v-if="!customer_sales_channel?.ban_stock_update_until && !routes?.syncAllRoute" />
			<ButtonWithLink
				v-if="routes?.syncAllRoute && !customer_sales_channel?.ban_stock_update_until"
				:routeTarget="routes?.syncAllRoute"
				@success="
					() => {
						isOpenModalFetchProgress = true
						notify({
							title: ctrans(
								'Your product was successfully fetched and still processed in background.'
							),
							text: ctrans('Please wait for a few minutes to the products added'),
							type: 'success',
						})
					}
				"
				isWithError
				:label="'Fetch Products'"
				icon="fas fa-sync-alt"
				type="tertiary" />
			<div class="rounded-md" v-if="channels?.data?.length">
				<!-- Section: Download button -->
				<Button
					@click="(e) => _clone_popover?.toggle(e)"
					v-tooltip="ctrans('Open another options')"
					:icon="faEllipsisV"
					xloading="!!isLoadingSpecificChannel.length"
					class="!px-2 h-full"
					type="tertiary"
					key=""
					v-if="!customer_sales_channel?.ban_stock_update_until" />

				<Popover ref="_clone_popover">
					<div class="w-64 relative">
						<div class="text-sm mb-2">
							{{ ctrans("Clone portfolio from channel:") }}
						</div>

						<div
							v-for="(manual_channel, index) in channels?.data"
							:key="index"
							class="flex flex-col gap-y-2 mb-1.5">
							<Button
								:loading="isLoadingClone"
								@click="
									() =>
										onCloneManualPortfolio(
											manual_channel.id,
											manual_channel.name || manual_channel.slug,
											manual_channel.number_portfolios
										)
								"
								:label="
									(manual_channel.name || manual_channel.slug) +
									' (' +
									manual_channel.number_portfolios +
									')'
								"
								full
								:style="'tertiary'">
								<template #default="{ loading }">
									<div class="flex gap-x-2 justify-start items-center w-full">
										<LoadingIcon
											v-if="loading"
											class="h-5"
											v-tooltip="ctrans('Processing...')" />
										<img
											v-else
											:src="`/assets/channel_logo/${manual_channel.platform_code}.svg`"
											class="h-5"
											:alt="manual_channel.platform_code"
											v-tooltip="manual_channel.platform_name" />
										<div>
											{{
												useTruncate(
													manual_channel.name || manual_channel.slug,
													20
												) +
												" (" +
												manual_channel.number_portfolios +
												")"
											}}
										</div>
									</div>
								</template>
							</Button>
						</div>
					</div>
				</Popover>
			</div>
		</template>
		<template v-if="!props.is_closed && currentTab === 'bundles'" #other>
			<Button
				@click="() => (isOpenModalCreateBundle = true)"
				:label="ctrans('Create bundle')"
				:icon="'fas fa-plus'"
				 />
		</template>
	</PageHeading>
	<Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />

	<div v-if="!is_platform_connected && !isPlatformManual" class="mb-10">
		<div v-if="platform_data.type === 'shopify'" class="px-2 md:px-6">
			<PlatformWarningNotConnectedShopify :customer_sales_channel="customer_sales_channel" />
		</div>

		<PlatformWarningNotConnected v-else :customer_sales_channel="customer_sales_channel" />
	</div>
	<Message v-if="customer_sales_channel?.stock_management_off" severity="warn" class="m-4">
	<div class="ml-2 font-normal text-sm">
	    <div class="font-bold">{{ ctrans("Your store is ignoring the stock we send") }}</div>
	    <div class="mt-1">
	        {{ ctrans("Stock management is switched off in your WooCommerce store, so your products stay in stock there whatever we have. Switch it on in WooCommerce > Settings > Products > Inventory > Enable stock management.") }}
	    </div>
	</div>
	</Message>
	<div v-if="ebay_warehouse_policy_msg?.show_msg" class="flex justify-between mt-5 m-4">
		<div class="w-full border-2 border-red-500 rounded-lg p-4 bg-red-50">
			<div class="flex flex-col sm:flex-row sm:items-start">
				<div class="flex items-center mb-2 sm:mb-0 sm:flex-shrink-0">
					<svg
						class="h-5 w-5 text-red-500 mr-2 sm:mr-0 sm:mt-0.5"
						fill="currentColor"
						viewBox="0 0 20 20">
						<path
							fill-rule="evenodd"
							d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
							clip-rule="evenodd"></path>
					</svg>
					<strong class="text-sm text-red-700 sm:hidden">{{
						ctrans("Important Notice:")
					}}</strong>
				</div>
				<div class="sm:ml-3">
					<p class="text-sm text-red-700">
						<strong class="hidden sm:inline">{{ ctrans("Important Notice:") }}</strong>
						{{ ctrans("We noticed your account is registered in") }}
						<strong> {{ ebay_warehouse_policy_msg?.customer_country + "." }} </strong>
						{{
							ctrans(
								"In accordance to eBay’s Overseas Warehouse Block Policy, listings from this region may be blocked when the item is stored overseas."
							)
						}}
						<a
							href="https://export.ebay.com/en/fees-regulations-policies/ebay-policies/overseas-warehouse-block-policy-authorization-requirements-for-forward-deployed-inventory/"
							target="_blank"
							class="underline text-red-800 hover:text-red-900">
							[eBay Overseas Warehouse Block Policy]
						</a>
						<br />
						<br />
						{{
							ctrans(
								"If this happens, please contact eBay Support to request approval or further assistance:"
							)
						}}
						<a
							href="https://www.ebay.com/help/contact_us?id=4105&st=10"
							target="_blank"
							class="underline text-red-800 hover:text-red-900">
							eBay Customer Support
						</a>
					</p>
				</div>
			</div>
		</div>
	</div>
	<!-- Section: Alert if there is product not synced -->
	<div v-if="selectedProducts.length > 0" class="px-4 pt-4 grid justify-items-end">
		<div class="gap-x-3 flex">
			<Button
				v-if="selectedProducts.length > 0 && !customer_sales_channel?.do_not_update_prices"
				v-tooltip="ctrans('Edit Product :platform', { platform: props.platform_data?.name })"
				:type="'tertiary'"
				:label="ctrans('Edit Price (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-edit')"
				@click="openBulkEditModal()"
				:icon="['fal', 'fa-pencil']"
				size="xs" />

			<Button
				v-if="selectedProducts.length > 0"
				v-tooltip="
					ctrans('Unlink & Delete Product :platform', {
						platform: props.platform_data?.name,
					})
				"
				:type="'delete'"
				:label="ctrans('Unlink & Delete (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-unlink')"
				@click="
					() =>
						(pendingBulkAction = {
							label: 'bulk-unlink',
							name: props.routes.bulk_unlink.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
						})
				"
				size="xs" />

			<Button
				v-if="selectedProducts.length > 0"
				v-tooltip="
					ctrans('Unlink Product :platform', {
						platform: props.platform_data?.name,
					})
				"
				:type="'tertiary'"
				:label="ctrans('Unlink (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-unlink-only')"
				@click="
					() =>
						(pendingBulkAction = {
							label: 'bulk-unlink-only',
							name: props.routes.bulk_unlink_only.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
						})
				"
				size="xs" />

			<Button
				v-if="selectedProducts.length > 0 && props.routes.bulk_retranslate"
				type="tertiary"
				:label="ctrans('Re-translate (:_count)', { _count: selectedProducts.length })"
				:disabled="selectedProducts.length > props.routes.bulk_retranslate.max"
				v-tooltip="selectedProducts.length > props.routes.bulk_retranslate.max ? ctrans('Select up to :max products', { max: props.routes.bulk_retranslate.max }) : ctrans('Replace the name and description with ours in :language', { language: props.routes.bulk_retranslate.language })"
				@click="openRetranslate"
				size="xs">
				<template #icon>
					<FontAwesomeIcon :icon="faLanguage" fixed-width aria-hidden="true" />
				</template>
			</Button>

			<Button
				v-if="selectedProducts.length > 0 && !isHiddenBulkButton"
				v-tooltip="
					ctrans('Upload as new product to the :platform', {
						platform: props.platform_data?.name,
					})
				"
				:type="'create'"
				:label="ctrans('Create New (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-create')"
				@click="
					() =>
						submitPortfolioAction({
							label: 'bulk-create',
							name: props.routes.bulk_upload.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
						})
				"
				size="xs" />

			<Button
				v-if="selectedProducts.length > 0 && props.routes.batch_match"
				v-tooltip="
					ctrans('Match the selected products with the ones already listed on :platform', {
						platform: props.platform_data?.name,
					})
				"
				:type="'tertiary'"
				:label="ctrans('Match (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-match')"
				@click="
					() =>
						submitPortfolioAction({
							label: 'bulk-match',
							name: props.routes.batch_match.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
							data: matchPriceData,
						})
				"
				:icon="['fal', 'fa-link']"
				size="xs" />

			<div
				v-if="selectedProducts.length > 0 && props.routes.batch_match && platform_data.type === 'shopify'"
				class="flex items-center gap-x-2 text-xs text-gray-600">
				<Checkbox v-model="managePriceOnMatch" binary inputId="manage-price-on-match" />
				<label for="manage-price-on-match">{{ ctrans("Let us manage the price of these products") }}</label>
			</div>

			<Button
				v-if="selectedProducts.length > 0 && props.routes.shopify_price_management"
				v-tooltip="ctrans('Choose who manages the price of the selected products in your Shopify')"
				:type="'tertiary'"
				:label="ctrans('Price (:_count)', { _count: selectedProducts?.length })"
				:loading="loadingAction.includes('bulk-price-management')"
				@click="isOpenBulkPriceManagement = true"
				:icon="['fal', 'fa-tag']"
				size="xs" />
		</div>
	</div>
	<div v-if="platform_data.type === 'shopify' && currentTab === 'products'" class="pt-2 grid justify-items-end mr-4">
		<div class="gap-x-3 flex">
			<Button
				v-tooltip="ctrans('Update all dimensions ')"
				:type="'tertiary'"
				:label="ctrans('Update all dimensions')"
				@click="openUpdateDimension()"
				:icon="['fal', 'fa-pencil-alt']"
				size="xs" />
		</div>
	</div>
	<Message
		v-if="
			is_platform_connected &&
			count_product_not_synced > 0 &&
			!isPlatformManual &&
			currentTab === 'products'
		"
		severity="warn"
		class="m-4">
		<div class="ml-2 font-normal flex flex-col items-center sm:flex-row justify-between w-full">
			<div>
				<FontAwesomeIcon
					icon="fad fa-exclamation-triangle"
					class="text-xl"
					fixed-width
					aria-hidden="true" />
				<div class="inline items-center gap-x-2">
					{{
						ctrans("You have :products products not synced yet", {
							products: `${count_product_not_synced}`,
						})
					}}
				</div>
			</div>

			<div class="w-full sm:w-fit h-fit space-x-2 flex justify-end">

				<div>
					<ButtonWithLink
						v-if="
							customer_sales_channel.type !== 'ebay' &&
							!customer_sales_channel.ban_stock_update_until
						"
						label="Upload all as new product"
						size="xs"
						:routeTarget="{
							name: props.routes.batch_all.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
						}"
						@success="
							() => {
								isOpenModalUploadProgress = true
								;((progessbar = {
									...progessbar,
									done: false,
									total: count_product_not_synced,
								}),
									(selectedProducts = []))
							}
						" />
				</div>

				<div v-if="props.routes.batch_match">
					<ButtonWithLink
						:tooltip="
							ctrans(
								'Link your products to the ones already listed on :platform, matched by SKU',
								{ platform: props.platform_data?.name }
							)
						"
						:label="ctrans('Match all with default product')"
						type="tertiary"
						icon="fal fa-link"
						size="xs"
						:routeTarget="{
							name: props.routes.batch_match.name,
							parameters: { customerSalesChannel: customer_sales_channel.id },
							method: 'post',
						}"
						:body="matchPriceData"
						isWithError
						@success="onSuccessBulkMatch()" />
				</div>
				<div v-if="props.routes.batch_match && platform_data.type === 'shopify'" class="flex items-center gap-x-2 text-xs">
					<Checkbox v-model="managePriceOnMatch" binary inputId="manage-price-on-match-all" />
					<label for="manage-price-on-match-all">{{ ctrans("Let us manage the price of these products") }}</label>
				</div>
			</div>
		</div>
	</Message>
	<div v-if="(is_platform_connected || isPlatformManual) && currentTab === 'products'">
		<div
			v-if="props.product_count < 1"
			class="relative mx-auto flex max-w-3xl flex-col items-center px-6 text-center pt-20 lg:px-0">
			<h1 class="text-4xl font-bold tracking-tight lg:text-6xl">
				{{ content?.portfolio_empty?.title || ctrans(`You don't have a single portfolios`) }}
			</h1>
			<p class="mt-4 text-xl">
				{{
					content?.portfolio_empty?.description ||
					ctrans(
						"To get started, add products to your shop. You can sync from your inventory or create a new one."
					)
				}}
			</p>
			<div class="mt-6 space-y-4">
				<ButtonWithLink
					v-if="routes?.syncAllRoute"
					:routeTarget="routes?.syncAllRoute"
					isWithError
					:label="content?.portfolio_empty?.sync_button"
					icon="fas fa-sync-alt"
					xtype="tertiary"
					size="xl" />
				<div v-if="routes?.syncAllRoute && routes?.addPortfolioRoute" class="text-gray-500">
					{{ content?.portfolio_empty?.separation || ctrans("or") }}
				</div>
				<Button
					v-if="routes?.addPortfolioRoute"
					@click="isOpenModalPortfolios = true"
					:label="content?.portfolio_empty?.add_button || ctrans('Add products')"
					icon="fas fa-plus"
					size="xl" />
			</div>
		</div>
		<div v-else class="overflow-x-auto">
			<RetinaTablePortfoliosManual
				v-if="isPlatformManual"
				:data="props.products"
				:tab="'products'"
				:selectedData
				:platform_data
				:platform_user_id
				:is_platform_connected
				:progressToUploadToShopify
				:isPlatformManual
				:useCheckBox="
					is_platform_connected && count_product_not_synced > 0 && !isPlatformManual
				" />
			<RetinaTablePortfoliosShopify
				v-else-if="platform_data.type === 'shopify'"
				@showBulkButton="showBulkButton()"
				@hideBulkButton="hideBulkButton()"
				:data="props.products"
				:tab="'products'"
				:selectedData
				:platform_data
				:platform_user_id
				:is_platform_connected
				:progressToUploadToShopifyAll="progessbar"
				:progressToUploadToShopify
				:customerSalesChannel="customer_sales_channel"
				v-model:selectedProducts="selectedProducts"
				:key="key"
				:count_product_not_synced="count_product_not_synced" />
			<RetinaTablePortfoliosPlatform
				v-else
				@showBulkButton="showBulkButton()"
				@hideBulkButton="hideBulkButton()"
				:data="props.products"
				:tab="'products'"
				:selectedData
				:platform_data
				:platform_user_id
				:is_platform_connected
				:progressToUploadToShopify
				:customerSalesChannel="customer_sales_channel"
				:progressToUploadToEcom="progessbar"
				v-model:selectedProducts="selectedProducts"
				:key="key + 'table-products'"
				:routes="props.routes"
				:count_product_not_synced="count_product_not_synced" />
		</div>
	</div>
	<div v-else-if="currentTab === 'logs'" class="overflow-x-auto overflow-y-hidden">
		<TableRetinaPlatformPortfolioLogs :data="logs" :tab="currentTab" />
	</div>
	<div v-else-if="currentTab === 'bundles'">
		<div
			v-if="props.product_count < 1"
			class="relative mx-auto flex max-w-3xl flex-col items-center px-6 text-center pt-20 lg:px-0">
			<h1 class="text-4xl font-bold tracking-tight lg:text-6xl">
				{{ content?.portfolio_empty?.title || ctrans(`You don't have a single bundles`) }}
			</h1>
			<p class="mt-4 text-xl">
				{{
					content?.portfolio_empty?.description ||
					ctrans(
						"To get started, add bundles to your shop. You can sync from your inventory or create a new one."
					)
				}}
			</p>
			<div class="mt-6 space-y-4">
				<ButtonWithLink
					v-if="routes?.syncAllRoute"
					:routeTarget="routes?.syncAllRoute"
					isWithError
					:label="content?.portfolio_empty?.sync_button"
					icon="fas fa-sync-alt"
					xtype="tertiary"
					size="xl" />
				<div v-if="routes?.syncAllRoute && routes?.addPortfolioRoute" class="text-gray-500">
					{{ content?.portfolio_empty?.separation || ctrans("or") }}
				</div>
				<Button
					v-if="routes?.addPortfolioRoute"
					@click="isOpenModalPortfolios = true"
					:label="content?.portfolio_empty?.add_button || ctrans('Add products')"
					icon="fas fa-plus"
					size="xl" />
			</div>
		</div>

		<div v-else class="overflow-x-auto overflow-y-hidden">
			<RetinaTablePortfoliosBundles
				@showBulkButton="showBulkButton()"
				@hideBulkButton="hideBulkButton()"
				:data="props.bundles"
				:bundle_routes="props.bundle_routes"
				:disabled="props.is_closed"
				:tab="'bundles'"
				:selectedData
				:platform_data
				:platform_user_id
				:is_platform_connected
				:progressToUploadToShopify
				:customerSalesChannel="customer_sales_channel"
				:progressToUploadToEcom="progessbar"
				v-model:selectedProducts="selectedProducts"
				:key="key + 'table-bundles'"
				:routes="props.routes"
				:count_product_not_synced="count_product_not_synced" />
		</div>
	</div>

	<Modal :isOpen="isOpenBulkPriceManagement" @onClose="isOpenBulkPriceManagement = false" width="w-full max-w-lg">
		<div class="p-2">
			<h3 class="text-lg font-semibold text-gray-900">
				{{ ctrans("Who manages the price of these :count products?", { count: selectedProducts.length }) }}
			</h3>
			<div class="mt-4">
				<SegmentedToggle
					v-model="bulkPriceManagedByUs"
					:ariaLabel="ctrans('Who manages the price')"
					:options="[
						{ label: ctrans('Price managed in your Shopify'), value: 'shopify' },
						{ label: ctrans('Price managed by us'), value: 'us' },
					]" />
			</div>
			<p class="mt-3 text-sm text-gray-600">
				{{
					bulkPriceManagedByUs === "us"
						? ctrans("We will send the price you set here to these products in your Shopify now, replacing the prices they have there. After that, every price change you make here is sent to your Shopify.")
						: ctrans("We stop sending prices to these products. The last price stays in your Shopify and you change it there.")
				}}
			</p>
			<p class="mt-2 text-xs text-gray-500">
				{{ ctrans("This only changes products linked to a listing you already had in your Shopify. Products we created in your Shopify always take the price you set here.") }}
			</p>
			<div class="mt-6 flex justify-end gap-x-3">
				<Button type="tertiary" :label="ctrans('Cancel')" @click="isOpenBulkPriceManagement = false" />
				<Button type="primary" :label="ctrans('Save')" @click="submitBulkPriceManagement" />
			</div>
		</div>
	</Modal>

	<Modal :isOpen="!!pendingBulkAction" @onClose="pendingBulkAction = null" width="w-full max-w-lg">
		<div class="p-2">
			<h3 class="text-lg font-semibold text-gray-900">
				{{
					pendingBulkAction?.label === "bulk-unlink"
						? ctrans("Remove :count products from My Products?", { count: selectedProducts.length })
						: ctrans("Unlink :count products from your store?", { count: selectedProducts.length })
				}}
			</h3>
			<p class="mt-3 text-sm text-gray-600">
				{{
					pendingBulkAction?.label === "bulk-unlink"
						? ctrans("Please take a moment before you continue: this cannot be undone. The products will be unlinked from your store and removed from My Products, together with the names, prices and descriptions you set for them. We cannot bring them back for you, so if you change your mind you will need to add them again yourself.") + " " + bulkDeleteListingOutcome
						: ctrans("They stay in My Products, but they will no longer be linked to the listings in your store. We cannot undo this for you, so please make sure these are the products you mean. The listings stay in your store with their current price and stock, and we will no longer update them. To take them off your store, delete them there.")
				}}
			</p>
			<div class="mt-6 flex justify-end gap-x-3">
				<Button type="tertiary" :label="ctrans('Cancel')" @click="pendingBulkAction = null" />
				<Button
					:type="pendingBulkAction?.label === 'bulk-unlink' ? 'delete' : 'secondary'"
					:label="
						pendingBulkAction?.label === 'bulk-unlink'
							? ctrans('Yes, remove :count products', { count: selectedProducts.length })
							: ctrans('Yes, unlink :count products', { count: selectedProducts.length })
					"
					@click="confirmPendingBulkAction" />
			</div>
		</div>
	</Modal>

	<Modal v-if="props.routes.bulk_retranslate" :isOpen="isOpenRetranslate" @onClose="closeRetranslate" width="w-full max-w-lg">
		<div class="p-2">
			<h3 class="text-sm font-semibold text-gray-700">
				{{ ctrans("Re-translate :count products into :language?", { count: retranslateCount, language: props.routes.bulk_retranslate.language }) }}
			</h3>
			<template v-if="!retranslateResult">
				<p class="mt-3 text-sm text-gray-600">
					{{ ctrans("The name and description you have for these products will be replaced by ours in :language, where we have a translation. Any changes you made to them will be lost, and we cannot bring them back for you. For products already in your store, the new name and description are sent there too, keeping their web address: on eBay only the title, never the description, and on other platforms they change in My Products only. Prices are not sent.", { language: props.routes.bulk_retranslate.language }) }}
				</p>
				<p v-if="retranslateError" class="mt-3 text-xs text-red-600">{{ retranslateError }}</p>
				<div class="mt-6 flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="closeRetranslate">
						<template #icon>
							<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
					<Button type="tertiary" full :label="ctrans('Yes, replace my texts')" :loading="isRetranslating" @click="submitRetranslate">
						<template #icon>
							<FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
			<template v-else>
				<p class="mt-3 text-sm text-gray-600">
					{{ ctrans(":count products were updated in your store.", { count: retranslateResult.in_store }) }}
					{{ ctrans(":count products were changed in My Products only: they are not in your store yet, the listing is your own, or we do not send text changes to this platform.", { count: retranslateResult.only_my_products }) }}
					{{ ctrans("Products we have no :language translation for kept their texts.", { language: props.routes.bulk_retranslate.language }) }}
				</p>
				<p v-if="retranslateResult.refused.length" class="mt-3 text-xs text-red-600">{{ ctrans("Your store did not take these, so they kept their texts:") }}</p>
				<ul v-if="retranslateResult.refused.length" class="mt-1 list-disc pl-5 text-xs text-red-600">
					<li v-for="message in retranslateResult.refused" :key="message">{{ message }}</li>
				</ul>
				<div class="mt-6 flex w-full gap-2">
					<Button type="primary" full :label="ctrans('Close')" @click="closeRetranslate">
						<template #icon>
							<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
		</div>
	</Modal>

	<Modal
		:isOpen="isOpenModalPortfolios"
		@onClose="isOpenModalPortfolios = false"
		width="w-full max-w-7xl max-h-[600px] md:max-h-[85vh] overflow-y-auto">
		<AddPortfolios
			v-if="platform_data?.type === 'manual'"
			:step="step"
			:routes="props.routes"
			:productTextsLanguage="props.product_texts_language?.name"
			:platform_data
			@onDone="isOpenModalPortfolios = false"
			:platform_user_id />

		<AddPortfoliosWithUpload
			v-else
			:step="step"
			:routes="props.routes"
			:productTextsLanguage="props.product_texts_language?.name"
			:platform_data
			@onDone="
				() => {
					;((isOpenModalPortfolios = false), (key = ulid()))
				}
			"
			:platform_user_id
			:is_platform_connected
			:customerSalesChannel="customer_sales_channel"
			:onClickReconnect />
	</Modal>

	<Modal
		:isOpen="isOpenModalCreateBundle"
		@onClose="isOpenModalCreateBundle = false"
		:isClosableInBackground="step.current !== 1"
		width="w-full max-w-7xl max-h-[600px] md:max-h-[85vh] overflow-y-auto">
		<AddBundles
			:step="step"
			:customer_id="layout.user.customer_id"
			:routes="props.routes"
			:bundle_routes="props.bundle_routes"
			:platform_data
			:shop_data="props.shop_data"
			@onClose="isOpenModalCreateBundle = false"
			@onDone="
				() => {
					;((isOpenModalCreateBundle = false), (key = ulid()))
				}
			"
			:platform_user_id
			:is_platform_connected
			:customerSalesChannel="customer_sales_channel"
			:onClickReconnect />
	</Modal>

	<Modal
		:isOpen="isModalDownloadImages"
		@onClose="isModalDownloadImages = false"
		width="w-full max-w-lg">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full"
				xclass="getTextColorDependsOnStatus(selectedModal?.status)">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full bg-gray-100"
						xclass="getBgColorDependsOnStatus(selectedModal?.status)">
						<FontAwesomeIcon
							icon="fas fa-spinner"
							class="text-gray-500 text-2xl animate-spin"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-2xl">
							Your download images request is being processed.
						</div>

						<div xv-if="selectedModal?.description" class="mt-2 text-sm opacity-75">
							This may take around 10 seconds. You'll receive a notification once it's
							ready.
						</div>
					</div>
				</div>

				<a v-if="linkDownloadImages" :href="linkDownloadImages" class="mt-5 sm:mt-6">
					<Button :label="ctrans('Download')" full />
				</a>
			</div>
		</div>
	</Modal>

	<Modal
		:isOpen="isModalReadyDownloadImages"
		@onClose="isModalReadyDownloadImages = false"
		width="w-full max-w-lg">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full"
				xclass="getTextColorDependsOnStatus(selectedModal?.status)">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full bg-gray-100"
						xclass="getBgColorDependsOnStatus(selectedModal?.status)">
						<FontAwesomeIcon
							icon="fal fa-check"
							class="text-green-500 text-2xl"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-2xl">
							Your images are ready for download.
						</div>

						<div xv-if="selectedModal?.description" class="mt-2 text-sm opacity-75">
							Click the button below to retrieve your files.
						</div>
					</div>
				</div>

				<a
					v-if="linkDownloadImages"
					:href="linkDownloadImages"
					target="_blank"
					download
					class="mt-5 sm:mt-6 block">
					<Button :label="ctrans('Download')" full />
				</a>
			</div>
		</div>
	</Modal>

	<!-- Modal: Bulk Edit Price -->
	<Modal
		:isOpen="modalBulkEditPrice"
		width="w-full max-w-2xl h-full max-h-[570px]"
		@close="modalBulkEditPrice = false">
		<div class="text-xl font-semibold text-center">
			{{ ctrans("Edit Product Price") }}
		</div>

		<div class="mb-3">
			<label class="block text-sm font-semibold">{{
				ctrans("Price Mapping")
			}}</label>
			<div class="mt-2 flex flex-row flex-wrap items-center gap-2">
				<Button
					:key="'bulk-percent-' + bulkUpdatePriceData.pricing_type"
					:label="ctrans('± % over live RRP')"
					size="xs"
					:type="bulkUpdatePriceData.pricing_type === 'percent' ? 'primary' : 'tertiary'"
					:style="bulkUpdatePriceData.pricing_type === 'percent' ? undefined : 'white-w-outline'"
					@click="switchBulkPricingMode('percent')" />
				<Button
					:key="'bulk-fixed-' + bulkUpdatePriceData.pricing_type"
					:label="ctrans('± :currency over live RRP', { currency: layout?.iris?.currency?.symbol || layout?.iris?.currency?.code || '£' })"
					size="xs"
					:type="bulkUpdatePriceData.pricing_type === 'fixed' ? 'primary' : 'tertiary'"
					:style="bulkUpdatePriceData.pricing_type === 'fixed' ? undefined : 'white-w-outline'"
					@click="switchBulkPricingMode('fixed')" />
				<Button
					:key="'bulk-notfollow-' + bulkUpdatePriceData.pricing_type"
					:label="ctrans('Not follow')"
					size="xs"
					:type="bulkUpdatePriceData.pricing_type === 'not_follow' ? 'primary' : 'tertiary'"
					:style="bulkUpdatePriceData.pricing_type === 'not_follow' ? undefined : 'white-w-outline'"
					@click="switchBulkPricingMode('not_follow')" />
			</div>
			<div v-if="bulkUpdatePriceData.pricing_type !== 'not_follow'" class="mt-3 min-h-[44px] flex flex-row items-center gap-4">
				<InputNumber
					@update:modelValue="(value) => (bulkUpdatePriceData.pricing_value = value)"
					@input="(event) => (bulkUpdatePriceData.pricing_value = event.value)"
					highlightOnFocus
					:modelValue="bulkUpdatePriceData.pricing_value"
					:inputClass="'xxs w-[100px]'"
					:min="-100"
					:max="900"
					:minFractionDigits="0"
					:maxFractionDigits="2"
					:allowEmpty="false"
					:suffix="bulkUpdatePriceData.pricing_type === 'percent' ? '%' : undefined"
					:prefix="bulkUpdatePriceData.pricing_type === 'fixed' ? (layout?.iris?.currency?.symbol || layout?.iris?.currency?.code || '£') : (bulkUpdatePriceData.pricing_value > 0 ? '+' : undefined)"
					size="small" />
				<div class="text-sm text-gray-500">
					{{ ctrans("Each of the :count selected products is priced from its own live RRP.", { count: selectedProducts.length }) }}
				</div>
			</div>
			<div v-else class="mt-3 min-h-[44px] flex items-center text-sm text-gray-500">
				{{ ctrans("The selected products keep their :platform price as it is. We will not update them, even when the RRP changes.", { platform: props.platform_data?.name }) }}
			</div>
		</div>

		<div v-if="bulkEditPriceErrors.length" role="alert" class="mt-3 text-xs text-red-500">
			<div v-if="bulkEditPricePartlySaved && bulkEditPriceErrors.length < selectedProducts.length" class="font-semibold">
				{{ ctrans("These products had a problem. The other selected products were saved.") }}
			</div>
			<ul class="mt-1 max-h-48 space-y-1 overflow-y-auto">
				<li v-for="message in bulkEditPriceErrors" :key="message">{{ message }}</li>
			</ul>
		</div>

		<div v-if="bulkEditPriceQueued > 0" role="status" class="mt-3 text-sm text-green-700">
			{{ ctrans(":count products are being updated in the background, about one per second. Each new price shows in My Products as soon as it is done.", { count: bulkEditPriceQueued }) }}
		</div>

		<div v-if="bulkEditPriceQueued > 0" class="mt-3 flex w-full gap-2">
			<Button
				type="primary"
				full
				:label="ctrans('Close')"
				@click="modalBulkEditPrice = false">
				<template #icon>
					<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
				</template>
			</Button>
		</div>
		<div v-else class="mt-3 flex w-full gap-2">
			<Button
				v-if="props.platform_data?.type === 'ebay'"
				type="tertiary"
				@click="() => submitBulkEditPrice('draft')"
				:label="ctrans('Save as Draft')"
				full
				:loading="loadingAction.includes('bulk-edit')">
				<template #icon>
					<FontAwesomeIcon :icon="faSave" fixed-width aria-hidden="true" />
				</template>
			</Button>
			<Button
				type="primary"
				@click="() => submitBulkEditPrice('publish')"
				:label="ctrans('Save & Publish')"
				full
				:loading="loadingAction.includes('bulk-edit')">
				<template #icon>
					<FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
				</template>
			</Button>
		</div>
	</Modal>

	<!-- Modal: Clone Progress -->
	<Modal
		:isOpen="isOpenModalCloneProgress"
		@onClose="
			cloneProgressData.done >= cloneProgressData.total && cloneProgressData.total > 0
				? (isOpenModalCloneProgress = false)
				: null
		"
		width="w-full max-w-md">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full"
						:class="
							cloneProgressData.done >= cloneProgressData.total &&
							cloneProgressData.total > 0
								? cloneProgressData.data.number_fails > 0
									? 'bg-yellow-100'
									: 'bg-green-100'
								: 'bg-gray-100'
						">
						<FontAwesomeIcon
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							:icon="
								cloneProgressData.data.number_fails > 0
									? 'fas fa-exclamation-triangle'
									: 'fas fa-check'
							"
							:class="
								cloneProgressData.data.number_fails > 0
									? 'text-yellow-500'
									: 'text-green-500'
							"
							class="text-2xl"
							fixed-width
							aria-hidden="true" />
						<FontAwesomeIcon
							v-else
							icon="fas fa-spinner"
							class="text-gray-500 text-2xl animate-spin"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-xl">
							<template
								v-if="
									cloneProgressData.done >= cloneProgressData.total &&
									cloneProgressData.total > 0
								">
								{{ ctrans("Cloning Complete!") }}
							</template>
							<template v-else>
								{{ ctrans("Cloning Portfolios...") }}
							</template>
						</div>

						<div class="mt-2 text-sm text-gray-500">
							<template v-if="cloneSourceChannelName">
								{{
									ctrans("From channel: :channel", {
										channel: cloneSourceChannelName,
									})
								}}
							</template>
						</div>

						<!-- Percentage Display -->
						<div v-if="cloneProgressData.total > 0" class="mt-4">
							<div
								class="text-4xl font-bold tabular-nums transition-all duration-300"
								:class="
									cloneProgressData.done >= cloneProgressData.total
										? cloneProgressData.data.number_fails > 0
											? 'text-yellow-500'
											: 'text-green-500'
										: 'text-gray-700'
								">
								{{
									Math.round(
										(cloneProgressData.done / cloneProgressData.total) * 100
									)
								}}%
							</div>
							<div class="text-sm text-gray-500 mt-1">
								{{ cloneProgressData.done }} / {{ cloneProgressData.total }}
								{{ ctrans("products") }}
							</div>
						</div>

						<!-- Progress Bar -->
						<div class="mt-4 px-4">
							<PureProgressBar
								v-if="cloneProgressData.total > 0"
								:progressBars="cloneProgressData" />
							<div
								v-else
								class="flex items-center justify-center gap-2 text-gray-500">
								<FontAwesomeIcon
									icon="fas fa-spinner"
									class="animate-spin"
									fixed-width aria-hidden="true" />
								<span>{{ ctrans("Preparing...") }}</span>
							</div>
						</div>

						<div
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							class="mt-4 text-sm text-gray-600">
							{{ ctrans("Page will reload automatically...") }}
						</div>
					</div>
				</div>
			</div>
		</div>
	</Modal>

	<!-- Modal: Clone Progress -->
	<Modal
		:isOpen="isOpenModalCloneProgress"
		@onClose="
			cloneProgressData.done >= cloneProgressData.total && cloneProgressData.total > 0
				? (isOpenModalCloneProgress = false)
				: null
		"
		width="w-full max-w-md">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full"
						:class="
							cloneProgressData.done >= cloneProgressData.total &&
							cloneProgressData.total > 0
								? cloneProgressData.data.number_fails > 0
									? 'bg-yellow-100'
									: 'bg-green-100'
								: 'bg-gray-100'
						">
						<FontAwesomeIcon
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							:icon="
								cloneProgressData.data.number_fails > 0
									? 'fas fa-exclamation-triangle'
									: 'fas fa-check'
							"
							:class="
								cloneProgressData.data.number_fails > 0
									? 'text-yellow-500'
									: 'text-green-500'
							"
							class="text-2xl"
							fixed-width
							aria-hidden="true" />
						<FontAwesomeIcon
							v-else
							icon="fas fa-spinner"
							class="text-gray-500 text-2xl animate-spin"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-xl">
							<template
								v-if="
									cloneProgressData.done >= cloneProgressData.total &&
									cloneProgressData.total > 0
								">
								{{ ctrans("Cloning Complete!") }}
							</template>
							<template v-else>
								{{ ctrans("Cloning Portfolios...") }}
							</template>
						</div>

						<div class="mt-2 text-sm text-gray-500">
							<template v-if="cloneSourceChannelName">
								{{
									ctrans("From channel: :channel", {
										channel: cloneSourceChannelName,
									})
								}}
							</template>
						</div>

						<!-- Percentage Display -->
						<div v-if="cloneProgressData.total > 0" class="mt-4">
							<div
								class="text-4xl font-bold tabular-nums transition-all duration-300"
								:class="
									cloneProgressData.done >= cloneProgressData.total
										? cloneProgressData.data.number_fails > 0
											? 'text-yellow-500'
											: 'text-green-500'
										: 'text-gray-700'
								">
								{{
									Math.round(
										(cloneProgressData.done / cloneProgressData.total) * 100
									)
								}}%
							</div>
							<div class="text-sm text-gray-500 mt-1">
								{{ cloneProgressData.done }} / {{ cloneProgressData.total }}
								{{ ctrans("products") }}
							</div>
						</div>

						<!-- Progress Bar -->
						<div class="mt-4 px-4">
							<PureProgressBar
								v-if="cloneProgressData.total > 0"
								:progressBars="cloneProgressData" />
							<div
								v-else
								class="flex items-center justify-center gap-2 text-gray-500">
								<FontAwesomeIcon
									icon="fas fa-spinner"
									class="animate-spin"
									fixed-width aria-hidden="true" />
								<span>{{ ctrans("Preparing...") }}</span>
							</div>
						</div>

						<div
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							class="mt-4 text-sm text-gray-600">
							{{ ctrans("Page will reload automatically...") }}
						</div>
					</div>
				</div>
			</div>
		</div>
	</Modal>

	<!-- Modal: Clone Progress -->
	<Modal
		:isOpen="isOpenModalFetchProgress"
		@onClose="
			cloneProgressData.done >= cloneProgressData.total && cloneProgressData.total > 0
				? (isOpenModalFetchProgress = false)
				: null
		"
		width="w-full max-w-md">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full"
						:class="
							cloneProgressData.done >= cloneProgressData.total &&
							cloneProgressData.total > 0
								? cloneProgressData.data.number_fails > 0
									? 'bg-yellow-100'
									: 'bg-green-100'
								: 'bg-gray-100'
						">
						<FontAwesomeIcon
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							:icon="
								cloneProgressData.data.number_fails > 0
									? 'fas fa-exclamation-triangle'
									: 'fas fa-check'
							"
							:class="
								cloneProgressData.data.number_fails > 0
									? 'text-yellow-500'
									: 'text-green-500'
							"
							class="text-2xl"
							fixed-width
							aria-hidden="true" />
						<FontAwesomeIcon
							v-else
							icon="fas fa-spinner"
							class="text-gray-500 text-2xl animate-spin"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-xl">
							<template
								v-if="
									cloneProgressData.done >= cloneProgressData.total &&
									cloneProgressData.total > 0
								">
								{{ ctrans("Fetching Complete!") }}
							</template>
							<template v-else>
								{{ ctrans("Fetching Portfolios...") }}
							</template>
						</div>

						<!-- Percentage Display -->
						<div v-if="cloneProgressData.total > 0" class="mt-4">
							<div
								class="text-4xl font-bold tabular-nums transition-all duration-300"
								:class="
									cloneProgressData.done >= cloneProgressData.total
										? cloneProgressData.data.number_fails > 0
											? 'text-yellow-500'
											: 'text-green-500'
										: 'text-gray-700'
								">
								{{
									Math.round(
										(cloneProgressData.done / cloneProgressData.total) * 100
									)
								}}%
							</div>
							<div class="text-sm text-gray-500 mt-1">
								{{ cloneProgressData.done }} / {{ cloneProgressData.total }}
								{{ ctrans("products") }}
							</div>
						</div>

						<!-- Progress Bar -->
						<div class="mt-4 px-4">
							<PureProgressBar
								v-if="cloneProgressData.total > 0"
								:progressBars="cloneProgressData" />
							<div
								v-else
								class="flex items-center justify-center gap-2 text-gray-500">
								<FontAwesomeIcon
									icon="fas fa-spinner"
									class="animate-spin"
									fixed-width aria-hidden="true" />
								<span>{{ ctrans("Preparing...") }}</span>
							</div>
						</div>

						<div
							v-if="
								cloneProgressData.done >= cloneProgressData.total &&
								cloneProgressData.total > 0
							"
							class="mt-4 text-sm text-gray-600">
							{{ ctrans("Page will reload automatically...") }}
						</div>
					</div>
				</div>
			</div>
		</div>
	</Modal>

	<!-- Modal: Upload Progress -->
	<Modal
		:isOpen="isOpenModalUploadProgress"
		@onClose="
			uploadProgressData.done >= uploadProgressData.total && uploadProgressData.total > 0
				? (isOpenModalUploadProgress = false)
				: null
		"
		width="w-full max-w-md">
		<div class="flex min-h-full items-end justify-center text-center sm:items-center px-2 py-3">
			<div
				class="relative transform overflow-hidden rounded-lg bg-white text-left transition-all w-full">
				<div>
					<div
						class="mx-auto flex size-12 items-center justify-center rounded-full"
						:class="
							uploadProgressData.done >= uploadProgressData.total &&
							uploadProgressData.total > 0
								? uploadProgressData.data.number_fails > 0
									? 'bg-yellow-100'
									: 'bg-green-100'
								: 'bg-gray-100'
						">
						<FontAwesomeIcon
							v-if="
								uploadProgressData.done >= uploadProgressData.total &&
								uploadProgressData.total > 0
							"
							:icon="
								uploadProgressData.data.number_fails > 0
									? 'fas fa-exclamation-triangle'
									: 'fas fa-check'
							"
							:class="
								uploadProgressData.data.number_fails > 0
									? 'text-yellow-500'
									: 'text-green-500'
							"
							class="text-2xl"
							fixed-width
							aria-hidden="true" />
						<FontAwesomeIcon
							v-else
							icon="fas fa-spinner"
							class="text-gray-500 text-2xl animate-spin"
							fixed-width
							aria-hidden="true" />
					</div>

					<div class="mt-3 text-center sm:mt-5">
						<div as="h3" class="font-semibold text-xl">
							<template
								v-if="
									uploadProgressData.done >= uploadProgressData.total &&
									uploadProgressData.total > 0
								">
								{{ ctrans("Uploading Complete!") }}
							</template>
							<template v-else>
								{{ ctrans("Uploading Portfolios...") }}
							</template>
						</div>

						<!-- Percentage Display -->
						<div v-if="uploadProgressData.total > 0" class="mt-4">
							<div
								class="text-4xl font-bold tabular-nums transition-all duration-300"
								:class="
									uploadProgressData.done >= uploadProgressData.total
										? uploadProgressData.data.number_fails > 0
											? 'text-yellow-500'
											: 'text-green-500'
										: 'text-gray-700'
								">
								{{
									Math.round(
										(uploadProgressData.done /
											uploadProgressData.total) *
											100
									)
								}}%
							</div>
						</div>

						<div class="mt-4 px-4" v-if="uploadProgressData.total > 0">
							<div class="flex justify-center text-xs gap-4">
								<span class="flex items-center gap-1 text-lime-600">
									<FontAwesomeIcon
										:icon="faCheck"
										class="w-3.5 h-3.5"
										v-tooltip="'success to upload'" fixed-width />
									{{ uploadProgressData.done }}
								</span>
								<span class="flex items-center gap-1 text-red-500">
									<FontAwesomeIcon
										:icon="faTimes"
										class="w-3.5 h-3.5"
										v-tooltip="'failed to upload'" fixed-width />
									{{ uploadProgressData.data.number_fails }}
								</span>
							</div>
						</div>

						<!-- Progress Bar -->
						<!--						<div class="mt-4 px-4">
							<PureProgressBar
								v-if="uploadProgressData.total > 0"
								:progressBars="uploadProgressData" />
							<div
								v-else
								class="flex items-center justify-center gap-2 text-gray-500">
								<FontAwesomeIcon
									icon="fas fa-spinner"
									class="animate-spin"
									aria-hidden="true" />
								<span>{{ ctrans("Preparing...") }}</span>
							</div>
						</div>-->

						<div
							v-if="
								uploadProgressData.done >= uploadProgressData.total &&
								uploadProgressData.total > 0
							"
							class="mt-4 text-sm text-gray-600">
							{{ ctrans("Page will reload automatically...") }}
						</div>
					</div>
				</div>
			</div>
		</div>
	</Modal>
	<UploadExcel
		v-if="bulk_import_product"
		v-model="_import_modal"
		:title="bulk_import_product.title"
		:progressDescription="bulk_import_product.progressDescription"
		:preview_template="bulk_import_product.preview_template"
		:upload_spreadsheet="bulk_import_product.upload_spreadsheet" />

	<!-- Modal: Update All Dimension Shopify -->
	<Modal
		:isOpen="modalUpdateDimension"
		width="w-full max-w-md"
		@onClose="modalUpdateDimension = false">
		<div class="text-xl font-semibold text-center">
			{{ ctrans("Update All Dimension") }}
		</div>

		<div class="mt-4 text-center text-sm text-gray-600">
			{{
				ctrans("This will overwrite :count products dimensions, are you sure want to continue ?", { count: totalProductsForDimensionUpdate })
			}}
		</div>

		<div class="mt-6 flex gap-2">
			<Button
				type="tertiary"
				@click="modalUpdateDimension = false"
				:label="ctrans('Close')"
				full
				:disabled="isLoadingUpdateDimension" />
			<Button
				@click="submitBatchAllDimensionsUpdate()"
				:label="ctrans('Submit')"
				full
				:disabled="totalProductsForDimensionUpdate === 0 || isLoadingUpdateDimension"
				:loading="isLoadingUpdateDimension" />
		</div>
	</Modal>
</template>
