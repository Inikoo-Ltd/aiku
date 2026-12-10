<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { Product } from "@/types/product"
import { library } from "@fortawesome/fontawesome-svg-core"
import { inject, ref, computed, watch, nextTick, onBeforeUnmount } from "vue"
import { ctrans } from "@/Composables/useTrans"
import Tag from "@/Components/Tag.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome"
import Image from "@common/Components/Image.vue"
import { debounce, get, set } from "lodash-es"
import PureProgressBar from "@/Components/PureProgressBar.vue"
import {
	faConciergeBell,
	faGarage,
	faExclamationTriangle,
	faSyncAlt,
	faPencil,
	faSearch,
	faThLarge,
	faListUl,
	faStar as falStar,
	faTrashAlt,
	faExclamationCircle,
	faClone,
	faLink,
	faScrewdriver,
	faTools,
	faRecycle,
	faHandPointer,
	faHandshakeSlash,
	faHandshake,
	faTimes,
	faSkullCrossbones,
	faBan,
	faDollarSign,
	faCube,
	faUnlink,
	faPlus,
} from "@fal"
import { faStar, faFilter, faImages, faSparkles } from "@fas"
import { faExclamationTriangle as fadExclamationTriangle } from "@fad"
import { faCheck, faCross } from "@far"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PlatformLogResponse from "@/Components/Dropshipping/PlatformLogResponse.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { notify } from "@kyvg/vue3-notification"
import Modal from "@/Components/Utils/Modal.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import axios from "axios"
import { routeType } from "@/types/route"
import { InputText, InputNumber, Message, Dialog, Textarea, Checkbox, Select } from "primevue"
import QuantitySelector from "@/Components/Dropshipping/QuantitySelector.vue"
import { EditorContent } from "@tiptap/vue-3"
import Editor2 from "@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue"
import { useBundle } from "@/Composables/useBundle"
import { useGenerateAIImages } from "@/Composables/useGenerateAIImages"
import BundlesSelector from "@/Components/Dropshipping/BundlesSelector.vue"
import { useFormatTime } from "@/Composables/useFormatTime"

library.add(
	faPlus,
	faUnlink,
	faSparkles,
	faImages,
	faHandshake,
	faHandshakeSlash,
	faHandPointer,
	fadExclamationTriangle,
	faSyncAlt,
	faConciergeBell,
	faGarage,
	faExclamationTriangle,
	faPencil,
	faSearch,
	faThLarge,
	faListUl,
	faStar,
	faFilter,
	falStar,
	faTrashAlt,
	faCheck,
	faExclamationCircle,
	faClone,
	faLink,
	faScrewdriver,
	faTools,
	faCross
)

interface PlatformData {
	id: number
	code: string
	name: string
	type: string
}

interface PlatformProduct {
	id: string // "gid://shopify/Product/12148498727252"
	name: string // "Aarhus Atomiser - Classic Pod - USB - Colour Change - Timer"
	slug: string // "aarhus-atomiser-classic-pod-usb-colour-change-timer"
	vendor: string // "AW-Dropship"
	images: {
		src: string
	}[] // []
}

const props = defineProps<{
	data: {}
	tab?: string
	selectedData: {
		products: number[]
	}
	routes: {
		fetch_products: routeType
		single_create_new: routeType
		single_match: routeType
		itemRoute: routeType
	}
	bundle_routes: {
		update: routeType
		delete: routeType
		duplicate: routeType
		copy_to_channels?: { id: number, name: string, platform: string | null }[]
		calculate: routeType
		images: routeType
		ai: any
	}
	platform_data: PlatformData
	platform_user_id: number
	is_platform_connected: boolean
	route_match: routeType
	route_create_new: routeType
	progressToUploadToShopify: {}
	isPlatformManual?: boolean
	customerSalesChannel: {}
	useCheckBox?: boolean
	progressToUploadToEcom: {}
	count_product_not_synced: number
	disabled?: boolean
}>()

const emits = defineEmits<{
	(e: 'showBulkButton'): void
	(e: 'hideBulkButton'): void
}>()

const errorBluk = ref([])
const _table = ref(null)
function portfolioRoute(product: Product) {
	if (product.type == "StoredItem") {
		return route("retina.fulfilment.itemised_storage.stored_items.show", [product.slug])
	}

	return route("retina.dropshipping.customer_sales_channels.portfolios.show", [
		route().params["customerSalesChannel"],
		product.id,
	])
}

const locale = inject("locale", aikuLocaleStructure)
const layout = inject("layout", retinaLayoutStructure)
const uploadingPortfolioIds = inject("uploadingPortfolioIds", ref<number[]>([]))
const isEbay = computed(() => props.platform_data?.type === "ebay")
const selectedProducts = defineModel<number[]>("selectedProducts")
// Table: Filter out-of-stock and discontinued
const compTableFilterStatus = computed(() => {
	return layout.currentQuery?.[`${props.tab}_filter`]?.status
})
const isLoadingTable = ref<null | string>(null)
const onClickFilterOutOfStock = (query: string) => {
	let xx: string | null = ""
	if (compTableFilterStatus.value === query) {
		xx = null
	} else {
		xx = query
	}

	router.reload({
		data: { [`${props.tab}_filter[status]`]: xx }, // Sent to url parameter (?tab=showcase, ?tab=menu)
		// only: [tabSlug],  // Only reload the props with dynamic name tabSlug (i.e props.showcase, props.menu)
		onStart: () => {
			isLoadingTable.value = query || null
		},
		onSuccess: () => { },
		onFinish: (e) => {
			isLoadingTable.value = null
		},
		onError: (e) => { },
	})
}

// Section: Modal Shopify select variant
const isOpenModal = ref(false)
const selectedPortfolio = ref(null)
const isLoadingSubmit = ref(false)
const querySearchPortfolios = ref("")
const filteredPortfolios = computed(() => {
	if (!querySearchPortfolios.value) {
		return selectedPortfolio.value?.platform_possible_matches
	}
	return selectedPortfolio.value?.platform_possible_matches.filter((portfolio) => {
		return (
			portfolio.name.toLowerCase().includes(querySearchPortfolios.value.toLowerCase()) ||
			portfolio.code.toLowerCase().includes(querySearchPortfolios.value.toLowerCase())
		)
	})
})
const selectedVariant = ref<Product | null>(null)
const onSubmitVariant = () => {
	/* selectedVariant.value = null
	selectedPortfolio.value = null */

	/* Section: Submit */
	router.post(
		route(props.routes.single_match.name, {
			portfolio: selectedPortfolio.value?.id,
			platform_product_id: selectedVariant.value?.id,
		}),
		{
			// data: 'qqq'
		},
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				isLoadingSubmit.value = true
			},
			onSuccess: () => {
				notify({
					title: ctrans("Success"),
					text: ctrans("Successfully match the product"),
					type: "success",
				})

				isOpenModal.value = false
				setTimeout(() => {
					selectedVariant.value = null
					selectedPortfolio.value = null
				}, 700)
			},
			onError: (errors) => {
				notify({
					title: ctrans("Something went wrong"),
					text: errors.message ?? ctrans("Failed to match the product to platform"),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingSubmit.value = false
			},
		}
	)
}

const resultOfFetchPlatformProduct = ref<PlatformProduct[]>([])
const isLoadingFetchPlatformProduct = ref(false)
const isCatalogueLoading = ref(false)

const normalizeFetchedProducts = (data) =>
	Array.isArray(data) ? data : (data?.products ?? [])

const fetchRoute = async () => {
	isLoadingFetchPlatformProduct.value = true
	currentOffset.value = 0
	hasMore.value = true
	try {
		const www = await axios.get(
			route(props.routes.fetch_products.name, {
				customerSalesChannel: props.customerSalesChannel?.id,
				query: querySearchPortfolios.value,
			})
		)
		isCatalogueLoading.value = www.headers?.["x-catalogue-loading"] === "1"

		const products = normalizeFetchedProducts(www.data)

		if (products.length < 50) {
			hasMore.value = false
		}

		resultOfFetchPlatformProduct.value = products
		// console.log('qweqw', www)
	} catch (e) {
		console.error("Error processing products", e)
	}
	isLoadingFetchPlatformProduct.value = false
}

const debounceGetPortfoliosList = debounce(() => fetchRoute(), 700)


const onChangeCheked = (checked: boolean, item: DeliveryNote) => {
	if (!selectedProducts.value) return

	if (checked) {
		if (!selectedProducts.value.includes(item.id)) {
			selectedProducts.value.push(item.id)
		}
	} else {
		selectedProducts.value = selectedProducts.value.filter((id) => id != item.id)
	}
}

const onCheckedAll = ({ data, allChecked }) => {
	if (!selectedProducts.value) return

	if (allChecked) {
		const newIds = data.map((row) => row.id)
		selectedProducts.value = Array.from(new Set([...selectedProducts.value, ...newIds]))
	} else {
		const uncheckIds = data.map((row) => row.id)
		selectedProducts.value = selectedProducts.value.filter((id) => !uncheckIds.includes(id))
	}
}

const onDisableCheckbox = (item) => {
	if (disableButtons(item)) {
		return true
	}

	if (
		!isEbay.value &&
		item.platform_status &&
		item.exist_in_platform &&
		item.has_valid_platform_product_id
	) {
		return true
	}
	return false
}

const disableCreateNew = (item) => {
	if (disableButtons(item)) {
		return true
	}

	if (
		item.platform_status &&
		item.exist_in_platform &&
		item.has_valid_platform_product_id
	) {
		return true
	}
	return false
}

const disableButtons = (item) => {
	return item.product_state == "discontinued" || !item.is_for_sale
}

const hasSelectedProductToCreate = computed(() =>
	(props.data?.data ?? []).some(
		(row) => selectedProducts.value?.includes(row.id) && !disableCreateNew(row)
	)
)

watch(
	hasSelectedProductToCreate,
	(canCreate) => emits(canCreate ? "showBulkButton" : "hideBulkButton"),
	{ immediate: true }
)


// Section: Modal Error Product (i.e Ebay title too long)
const selectedEditProduct = ref<any>(null)
const isOpenModalEditProduct = ref(false)
const isLoadingSubmitErrorTitle = ref(false)

const calculateAdjustedPrice = (
	basePrice: number,
	adjustment: number,
	type: "percent" | "fixed"
): number => {
	if (type === "percent") {
		return basePrice * (1 + adjustment / 100)
	}

	return basePrice * 1 + adjustment
}

const submitUpdateAndUploadProduct = (sel, state: "draft" | "publish") => {
	// Section: Submit
	router.post(
		route(`retina.models.portfolio.update_new_product.${state}`, {
			portfolio: sel.id,
		}),
		{
			title: sel.name,
			price: sel.customer_price,
			description: sel.description,
		},
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				isLoadingSubmitErrorTitle.value = true
			},
			onSuccess: () => {
				notify({
					title: ctrans("Success"),
					text: ctrans("Successfully submit the data"),
					type: "success",
				})
				isOpenModalEditProduct.value = false
			},
			onError: (errors) => {
				notify({
					title: ctrans("Something went wrong"),
					text: ctrans("Try again or contact administrator"),
					type: "error",
				})
			},
			onFinish: () => {
				isLoadingSubmitErrorTitle.value = false
			},
		}
	)
}

const calculateVat = (price: number) => {
	return price * 1 + price * props.customerSalesChannel.vat_rate
}

let observer = null
const sentinel = ref(null)
const currentOffset = ref(0)
const hasMore = ref(true)
const isLoadingMore = ref(false)

watch(sentinel, async (element) => {
	if (!element) return
	await nextTick()
	observer = new IntersectionObserver(([entry]) => {
		if (entry.isIntersecting && hasMore) {
			loadMore()
		}
	})
	observer.observe(element)
})

const loadMore = async () => {
	if (resultOfFetchPlatformProduct.value.length < 50 || !hasMore.value) {
		hasMore.value = false
		return
	}
	currentOffset.value += 50
	isLoadingMore.value = true
	try {
		const www = await axios.get(
			route(props.routes.fetch_products.name, {
				customerSalesChannel: props.customerSalesChannel?.id,
				query: querySearchPortfolios.value,
				offset: currentOffset.value,
			})
		)
		const products = normalizeFetchedProducts(www.data)

		if (products.length < 50) {
			hasMore.value = false
		}
		isLoadingMore.value = false
		resultOfFetchPlatformProduct.value = [
			...resultOfFetchPlatformProduct.value,
			...products,
		]
	} catch (e) {
		console.error("Error processing products", e)
		isLoadingMore.value = false
	}
}

const onClickFilterForSale = (query: string) => {
	let xx: string | null = "true"
	if (compTableFilterForSale.value === query) {
		xx = null
	} else {
		xx = query
	}

	router.reload({
		data: { [`${props.tab}_filter[is_for_sale]`]: xx }, // Sent to url parameter (?tab=showcase, ?tab=menu)
		// only: [tabSlug],  // Only reload the props with dynamic name tabSlug (i.e props.showcase, props.menu)
		onStart: () => {
			isLoadingTable.value = query || null
		},
		onSuccess: () => { },
		onFinish: (e) => {
			isLoadingTable.value = null
		},
		onError: (e) => { },
	})
}

const compTableFilterForSale = computed(() => {
	return layout.currentQuery?.[`${props.tab}_filter`]?.is_for_sale
})

// action bundle edit
const openEditModal = (item: any) => {
	copyTargetChannelId.value = null
	copiedToChannelName.value = null
	isOpenModalEditProduct.value = true
	selectedEditProduct.value = {
		...item,
		basePrice: item?.customer_price,
	}
	submitError.value = null
	bundleSnapshotOnLoad.value = null
	selectedMedia.value = []
	selectedMediaIds.value = []
	selectedMediaForAI.value = []
	selectedMediaAIIds.value = []
	bundleItems.value = []
	bundleRrp.value = null
	componentsLocked.value = false
	resetBundleSummary()
	fetchEditMediaGallery()
}

const isLoadingMedia = ref(false)
const showMediaModal = ref(false)
const selectedMedia = ref<any[]>([])
const selectedMediaIds = ref<number[]>([])
const mediaGallery = ref<string[]>([])
const editMediaGallery = ref<string[]>([])
const showGenerateModal = ref(false)
const isSubmitBundle = ref(false)
const aiPrompt = ref('')
const selectedMediaForAI = ref<any[]>([])
const selectedMediaAIIds = ref<any[]>([])
const bundleItems = ref<any[]>([])
const bundleRrp = ref<number | null>(null)
const isSummaryLoading = ref(false)
const showProductSelector = ref(false)
const productSelectorPreselected = ref<any[]>([])
const pendingSyncBundleIds = ref<number[]>([])
const componentsLocked = ref(false)
const isDuplicatingBundle = ref(false)
const copyTargetChannelId = ref<number | null>(null)
const isCopyingBundle = ref(false)
const copiedToChannelName = ref<string | null>(null)
const copyTargetChannels = computed(() =>
	(props.bundle_routes.copy_to_channels ?? []).map(channel => ({
		id: channel.id,
		label: channel.platform ? `${channel.name} (${channel.platform})` : channel.name,
	}))
)

const emptyBundleSummary = () => ({
	total_price: 0,
	total_bundle_price: 0,
	total_rrp: 0,
	profit: 0,
	profit_percentage: 0,
})

const bundleSummary = ref(emptyBundleSummary())

const resetBundleSummary = () => {
	bundleSummary.value = emptyBundleSummary()
}

const fetchEditMediaGallery = async () => {
	try {
		isLoadingMedia.value = true

		const routeParams = {
			...props.bundle_routes.images.edit.parameters,
			bundle: [selectedEditProduct.value.bundle_id]
		}
		const url = route(
			props.bundle_routes.images.edit.name,
			routeParams
		)
		const response = await axios.get(url)
		const data = response.data.data || {}

		editMediaGallery.value = data

		if (data.current_images) {
			const mainImageId = data.main_image_id ? Number(data.main_image_id) : null

			selectedMedia.value = Object.entries(data.current_images).map(
				([image_id, img]: any) => ({
					key: String(image_id),
					image_id: Number(image_id),
					image: img,
					url: img.original,
					is_main: mainImageId === Number(image_id)
				})
			)

			if (selectedMedia.value.length && !selectedMedia.value.some(m => m.is_main)) {
				selectedMedia.value[0].is_main = true
			}

			selectedMediaIds.value = selectedMedia.value.map(m => m.image_id)
		}
		if (data.items) {
			bundleItems.value = data.items.map((i: any) => ({
				id: i.item.id,
				bundle_item_id: i.bundle_item_id,
				quantity: i.quantity,
				quantity_selected: i.quantity,
				product_id: i.item.id,
				name: i.item.name,
				code: i.item.code,
				price: Number(i.item.price ?? 0),
				rrp: Number(i.item.rrp ?? 0),
				currency_code: i.item.currency_code,
				image: i.item.image_thumbnail || i.item.images?.[0]?.thumbnail || null,
				raw: i
			}))
		}

		bundleRrp.value = data.rrp === null || data.rrp === undefined ? null : Number(data.rrp)
		componentsLocked.value = !!data.components_locked

		await recalculateBundle()

		bundleSnapshotOnLoad.value = JSON.stringify(bundlePayload.value)
	} catch (e) {
		console.error(e)

		notify({
			title: ctrans('Error'),
			text: ctrans('Failed to load media'),
			type: 'error'
		})
	} finally {
		isLoadingMedia.value = false
	}
}

const updateItemQty = (id: number, qty: number) => {
	bundleItems.value = bundleItems.value.map(item =>
		item.id === id
			? { ...item, quantity: qty, quantity_selected: qty }
			: item
	)
	debouncedRecalculateBundle()
}

const removeBundleItem = (id: number) => {
	bundleItems.value = bundleItems.value.filter(item => item.id !== id)
	debouncedRecalculateBundle()
}

const openProductSelector = () => {
	productSelectorPreselected.value = bundleItems.value.map(item => ({
		...item,
		quantity_selected: item.quantity,
	}))
	showProductSelector.value = true
}

const onUpdateBundleProducts = (products: any[]) => {
	bundleItems.value = products.map(product => {
		const existing = bundleItems.value.find(item => item.id === product.id)
		const quantity = product.quantity_selected ?? existing?.quantity ?? 1

		return {
			...existing,
			...product,
			id: product.id,
			product_id: product.id,
			bundle_item_id: existing?.bundle_item_id ?? null,
			image: product.image ?? existing?.image ?? null,
			quantity,
			quantity_selected: quantity,
		}
	})
	debouncedRecalculateBundle()
}

const recalculateBundle = async () => {
	if (!bundleItems.value.length) {
		resetBundleSummary()
		return
	}

	try {
		isSummaryLoading.value = true

		const { data } = await axios.post(
			route(props.bundle_routes.calculate.name, props.bundle_routes.calculate.parameters),
			{
				products: bundleItems.value.map(item => ({
					product_id: item.product_id,
					quantity: item.quantity || 1,
				})),
			}
		)

		bundleSummary.value = data
	} catch (e) {
		console.error('[RetinaTablePortfoliosBundles] recalculateBundle failed', e)
	} finally {
		isSummaryLoading.value = false
	}
}

const debouncedRecalculateBundle = debounce(recalculateBundle, 400)

const fetchMediaGallery = async () => {
	try {
		isLoadingMedia.value = true

		const url = route(
			props.bundle_routes.images.get.name,
			{
				product_ids: [selectedEditProduct.value.product_id]
			}
		)
		const response = await axios.get(url)
		mediaGallery.value = response.data.data || []
	} catch (e) {
		console.error(e)

		notify({
			title: ctrans('Error'),
			text: ctrans('Failed to load media'),
			type: 'error'
		})
	} finally {
		isLoadingMedia.value = false
	}
}

const flatMediaGallery = computed(() => {

	const result: any[] = []

	mediaGallery.value.forEach(product => {

		if (!product.image) return

		Object.entries(product.image).forEach(([imageId, imageData]: any) => {

			result.push({
				product_id: product.id,
				image_id: Number(imageId),
				key: `${product.id}-${imageId}`,
				url: imageData.original,
				image: imageData
			})

		})

	})
	return result
})

const toggleSelect = (img: any) => {

	const index = selectedMediaIds.value.indexOf(img.key)

	if (index !== -1) {

		selectedMediaIds.value.splice(index, 1)

		selectedMedia.value =
			selectedMedia.value.filter(m => m.key !== img.key)

	} else {

		selectedMediaIds.value.push(img.key)

		selectedMedia.value.push({
			key: img.key,
			image_id: img.image_id,
			product_id: img.product_id,
			url: img.url,
			image: img.image,
			is_main: false
		})

	}
}

const aiTitleError = ref<string | null>(null)
const aiDescError = ref<string | null>(null)
const generateAITitle = async () => {
	try {
		isGeneratingAI.value = true
		aiTitleError.value = null
		const { data } = await axios.post(
			route(
				props.bundle_routes.ai.generate_title.name
			),
			{
				products: bundleItems.value.map(item => item.product_id)
			}
		)
		selectedEditProduct.value.name = data
		notify({
			title: ctrans('Success'),
			text: ctrans('Success generate AI'),
			type: 'success'
		})
	} catch (e: any) {
		aiTitleError.value =
			e?.response?.data?.message
			|| ctrans('The OpenAI service is currently unreachable, please try again later.')
		// notify({
		// 	title: ctrans('Error'),
		// 	text: ctrans('Failed to generate AI'),
		// 	type: 'error'
		// })
	} finally {
		isGeneratingAI.value = false
	}
}

const editorKey = ref(0)

const generateAIDescription = async () => {
	try {
		isGeneratingAI.value = true
		aiDescError.value = null
		const { data } = await axios.post(
			route(
				props.bundle_routes.ai.generate_description.name
			),
			{
				products: bundleItems.value.map(item => item.product_id)
			}
		)
		const html = data
					.split('\n')
					.map(line => `<p>${line}</p>`)
					.join('')
		
		selectedEditProduct.value.description = html

		editorKey.value++ 
		await nextTick()
		
		notify({
			title: ctrans('Success'),
			text: ctrans('Success generate AI'),
			type: 'success'
		})
	} catch (e: any) {
		aiDescError.value =
			e?.response?.data?.message
			|| ctrans('The OpenAI service is currently unreachable, please try again later.')
		notify({
			title: ctrans('Error'),
			text: aiDescError.value,
			type: 'error'
		})
	} finally {
		isGeneratingAI.value = false
	}
}

const openExistingMedia = async () => {
	showMediaModal.value = true
	fetchMediaGallery()
}

const setMainImage = (imageId: number) => {
	selectedMedia.value = selectedMedia.value.map(img => ({
		...img,
		is_main: img.image_id === imageId
	}))
}

const removeMedia = (media: any) => {
	selectedMedia.value =
		selectedMedia.value.filter(m => m.image_id !== media.image_id)
}

const toggleSelectAI = (media: any) => {

	const index = selectedMediaAIIds.value.indexOf(media.key)

	if (index !== -1) {

		selectedMediaAIIds.value.splice(index, 1)

		selectedMediaForAI.value =
			selectedMediaForAI.value.filter(
				m => m.key !== media.key
			)

	} else {

		selectedMediaAIIds.value.push(media.key)

		selectedMediaForAI.value.push(media)

	}
}

const isGeneratingAI = ref(false)
const { isGeneratingAI: isGeneratingAIImages, aiGenerateImagesError, showGenerateProgressModal, stopEchoListener, generateAIImages } = useGenerateAIImages({
	customerId: () => layout.user?.customer_id ?? null,
	onImageGenerated: (media) => {
		selectedMedia.value.push({
			id: media.id,
			image_id: media.id,
			url: media.source?.original || media.thumbnail?.original,
			image: media.thumbnail || media.source,
			is_ai: true,
			is_main: false
		})
		showGenerateModal.value = false
		aiPrompt.value = ''
		selectedMediaForAI.value = []
	}
})

const handleGenerateAIImages = () => {
	generateAIImages({
		routeName: props.bundle_routes.ai.generate_images.name,
		routeParams: {
			...props.bundle_routes.ai.generate_images.parameters,
			product: selectedEditProduct.value.product_id
		},
		images: selectedMediaForAI.value.map(m => m.image_id),
		prompt: aiPrompt.value
	})
}

const bundleSnapshotOnLoad = ref<string | null>(null)

const hasBundleChanges = computed(
	() => bundleSnapshotOnLoad.value !== null
		&& JSON.stringify(bundlePayload.value) !== bundleSnapshotOnLoad.value
)

const isBundleFilled = computed(
	() => !!bundlePayload.value.name
		&& !!bundlePayload.value.description.length
		&& !!bundlePayload.value.images.length
		&& !!bundlePayload.value.products.length
)

const canSubmitBundle = computed(
	() => isBundleFilled.value
		&& hasBundleChanges.value
		&& !isLoadingMedia.value
		&& !isSubmitBundle.value
)

const bundle = useBundle(props.bundle_routes)
const submitError = ref<string | null>(null)

const bundlePayload = computed(() => ({
	name: selectedEditProduct.value?.name?.trim() ?? '',
	description: selectedEditProduct.value?.description ?? '',
	rrp: bundleRrp.value,
	images: selectedMedia.value
		.map(img => ({ id: img.image_id, is_main: !!img.is_main }))
		.sort((a, b) => a.id - b.id),
	products: bundleItems.value
		.map(item => ({ product_id: item.product_id, quantity: item.quantity }))
		.sort((a, b) => a.product_id - b.product_id),
}))

const isPlatformLinked = computed(
	() => !props.isPlatformManual
		&& !!selectedEditProduct.value?.customer_sales_channel_platform_status
		&& !!selectedEditProduct.value?.platform_status
		&& !!selectedEditProduct.value?.has_valid_platform_product_id
)

const syncStatusLabel = computed(() => {
	if (props.isPlatformManual) {
		return ctrans('Not connected to an external sales channel')
	}

	if (!selectedEditProduct.value?.customer_sales_channel_platform_status) {
		return ctrans('Sales channel disconnected')
	}

	return isPlatformLinked.value
		? ctrans('Synchronised with :platform', { platform: props.platform_data?.name })
		: ctrans('Not synchronised yet')
})

const isPendingSync = computed(
	() => isPlatformLinked.value
		&& pendingSyncBundleIds.value.includes(selectedEditProduct.value?.bundle_id)
)

const hasUnsyncedChanges = computed(
	() => isPlatformLinked.value && (hasBundleChanges.value || isPendingSync.value)
)

const markPendingSync = (bundleId: number) => {
	if (!pendingSyncBundleIds.value.includes(bundleId)) {
		pendingSyncBundleIds.value.push(bundleId)
	}
}

const clearPendingSync = (bundleId: number) => {
	pendingSyncBundleIds.value = pendingSyncBundleIds.value.filter(id => id !== bundleId)
}

const syncBundleToPlatform = (payload: any) => {
	const portfolioId = selectedEditProduct.value?.id
	const bundleId = selectedEditProduct.value?.bundle_id

	router.post(
		route('retina.models.portfolio.update_new_product.publish', { portfolio: portfolioId }),
		{
			title: payload.name,
			description: payload.description,
			price: payload.rrp,
		},
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				isSubmitBundle.value = true
			},
			onSuccess: () => {
				clearPendingSync(bundleId)
				notify({
					title: ctrans('Success'),
					text: ctrans('Bundle saved and synchronised with :platform', { platform: props.platform_data?.name }),
					type: 'success'
				})
				isOpenModalEditProduct.value = false
				bundle.resetBundle()
			},
			onError: errors => {
				markPendingSync(bundleId)
				submitError.value =
					Object.values(errors)[0] ||
					ctrans("Failed to synchronise the bundle, please try again")

				notify({
					title: ctrans("Something went wrong"),
					text: submitError.value,
					type: "error"
				})
			},
			onFinish: () => {
				isSubmitBundle.value = false
			},
		}
	)
}

const submitBundle = (withSync = false) => {
	if (!canSubmitBundle.value) {
		return
	}

	const payload = bundlePayload.value
	const bundleId = selectedEditProduct.value?.bundle_id
	const routeParams = {
		...props.bundle_routes.update.parameters,
		bundle: bundleId
	}

	router.patch(
		route(props.bundle_routes.update.name, routeParams),
		payload,
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				isSubmitBundle.value = true
				submitError.value = null
			},
			onSuccess: () => {
				bundleSnapshotOnLoad.value = JSON.stringify(payload)

				if (withSync) {
					syncBundleToPlatform(payload)
					return
				}

				if (isPlatformLinked.value) {
					markPendingSync(bundleId)
				}

				notify({
					title: ctrans('Success'),
					text: ctrans('Success edit bundle'),
					type: 'success'
				})
				isOpenModalEditProduct.value = false
				bundle.resetBundle()
			},
			onError: errors => {
				submitError.value =
					errors.name ||
					errors.description ||
					errors.rrp ||
					errors.images ||
					errors.products ||
					Object.values(errors)[0] ||
					ctrans("Failed to submit the data, please try again")

				notify({
					title: ctrans("Something went wrong"),
					text: submitError.value,
					type: "error"
				})
			},
			onFinish: () => {
				isSubmitBundle.value = false
			},
		}
	)
}
const copyBundleToChannel = () => {
	if (!copyTargetChannelId.value) {
		return
	}
	const target = copyTargetChannels.value.find(channel => channel.id === copyTargetChannelId.value)
	router.post(
		route(props.bundle_routes.duplicate.name, {
			...props.bundle_routes.duplicate.parameters,
			bundle: selectedEditProduct.value?.bundle_id
		}),
		{ customer_sales_channel_id: copyTargetChannelId.value },
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				isCopyingBundle.value = true
				submitError.value = null
				copiedToChannelName.value = null
			},
			onSuccess: () => {
				copiedToChannelName.value = target?.label ?? null
				copyTargetChannelId.value = null
			},
			onError: errors => {
				submitError.value = Object.values(errors)[0] || ctrans("Failed to copy the bundle, please try again")
			},
			onFinish: () => {
				isCopyingBundle.value = false
			},
		}
	)
}
const duplicateBundle = () => {
	router.post(
		route(props.bundle_routes.duplicate.name, {
			...props.bundle_routes.duplicate.parameters,
			bundle: selectedEditProduct.value?.bundle_id
		}),
		{},
		{
			preserveScroll: true,
			onStart: () => {
				isDuplicatingBundle.value = true
				submitError.value = null
			},
			onSuccess: () => {
				isOpenModalEditProduct.value = false
				bundle.resetBundle()
			},
			onError: errors => {
				submitError.value = Object.values(errors)[0] || ctrans("Failed to duplicate the bundle, please try again")
			},
			onFinish: () => {
				isDuplicatingBundle.value = false
			},
		}
	)
}

onBeforeUnmount(() => {
    stopEchoListener()
})
</script>

<template>
	<Message v-if="errorBluk.length > 0 && progressToUploadToEcom.total == 0" severity="error"
		class="relative m-4 pr-10">
		<!-- Close Button -->
		<button @click="errorBluk = []" class="absolute top-0 right-2 text-red-400 hover:text-red-600 transition"
			aria-label="Close">
			<FontAwesomeIcon :icon="faTimes" class="w-4 h-4" fixed-width />
		</button>

		<!-- Message Content -->
		<h3 class="font-semibold mb-2 text-red-700">Upload Error(s):</h3>
		<ul class="list-disc list-inside text-sm text-red-800">
			<li v-for="(item, index) in errorBluk" :key="index">
				{{
					`Error when uploading item with code: ${item.item_code} - ${item.upload_warning}`
				}}
			</li>
		</ul>
	</Message>
	<Table :resource="data" :name="tab" class="mt-5" :isCheckBox="true"
		@onChecked="(item) => onChangeCheked(true, item)" @onUnchecked="(item) => onChangeCheked(false, item)"
		@onCheckedAll="(data) => onCheckedAll(data)" checkboxKey="id"
		:isChecked="(item) => selectedProducts.includes(item.id)" :rowColorFunction="(item) => {
			if (disableButtons(item)) {
				// return item.product_state == 'discontinued' ? 'bg-red-100' : 'bg-red-50'
				return item.platform_status === true ? 'bg-green-50' : 'bg-red-50'
			} else if (
				!isPlatformManual &&
				is_platform_connected &&
				!item.platform_product_id &&
				get(progressToUploadToShopify, [item.id], undefined) != 'success'
			) {
				return 'bg-yellow-50'
			} else {
				return ''
			}
		}
			" :isParentLoading="!!isLoadingTable">

		<template #add-on-button-in-before>
			<div class="border-r px-4">
				<PureProgressBar v-if="progressToUploadToEcom.total != 0" :progressBars="progressToUploadToEcom" />
			</div>
		</template>

		<template #add-on-button>
			<Button @click="onClickFilterForSale('true')" v-tooltip="ctrans('Only show products that are for sale')"
				:label="ctrans('Only For Sale')" size="xs" class="whitespace-nowrap" :key="compTableFilterForSale"
				:type="compTableFilterForSale ? 'secondary' : 'tertiary'"
				:icon="compTableFilterForSale ? 'fas fa-filter' : 'fal fa-filter'" iconRight="fal fa-times"
				:loading="isLoadingTable == 'discontinued'" />
			<Button @click="onClickFilterOutOfStock('discontinued')"
				v-tooltip="ctrans('Filter the product that discontinued')" label="Discontinued" size="xs"
				class="whitespace-nowrap" :key="compTableFilterStatus"
				:type="compTableFilterStatus === 'discontinued' ? 'secondary' : 'tertiary'"
				:icon="compTableFilterStatus === 'discontinued' ? 'fas fa-filter' : 'fal fa-filter'"
				iconRight="fal fa-times" :loading="isLoadingTable == 'discontinued'" />
			<Button @click="onClickFilterOutOfStock('out-of-stock')"
				v-tooltip="ctrans('Filter the product that out of stock')" label="Out of stock" size="xs"
				class="whitespace-nowrap" :key="compTableFilterStatus"
				:type="compTableFilterStatus === 'out-of-stock' ? 'secondary' : 'tertiary'"
				:icon="compTableFilterStatus === 'out-of-stock' ? 'fas fa-filter' : 'fal fa-filter'"
				iconRight="fal fa-exclamation-triangle" :loading="isLoadingTable == 'out-of-stock'" />
		</template>

		<template #cell(image)="{ item: product }">
			<div class="relative group">
				<div class="relative overflow-hidden w-10 h-10">
					<Image :src="product.image" :alt="product.name" />
				</div>
				<!-- Popover with larger image -->
				<div
					class="absolute left-full top-0 ml-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50 pointer-events-none">
					<div class="bg-white border border-gray-200 rounded-lg shadow-lg p-2">
						<div class="w-64 h-64 overflow-hidden rounded">
							<Image :src="product.full_size_image || product.image" :alt="product.name"
								class="w-full h-full object-cover" />
						</div>
					</div>
				</div>
			</div>
		</template>

		<template #cell(name)="{ item: product }">
			<Link :href="portfolioRoute(product)" class="primaryLink whitespace-nowrap">
				{{ product["code"] }}
			</Link>
			<Tag v-if="product.is_exclusive" :label="ctrans('Exclusive to you')" v-tooltip="ctrans('Only you can see and order this product')" :theme="5" noHoverColor class="ml-1" />
			<div class="text-base font-semibold">
				{{ product["name"] }}
			</div>
			<div class="text-sm text-gray-500 italic flex gap-x-10 gap-y-2">
				<div>{{ ctrans("Stocks:") }} {{ locale.number(product.quantity_left) }}</div>
			</div>

			<div class="text-sm text-gray-500 italic flex gap-x-10 gap-y-2">
				<div>
					{{ ctrans("Weight:") }} <span v-tooltip="ctrans('Marketing weight')">{{
						locale.number(product.marketing_weight / 1000)
					}}Kg</span> / <span v-tooltip="ctrans('Weight including packing')">{{
							locale.number(product.weight / 1000)
						}}Kg</span>
				</div>
			</div>

			<div class="text-sm text-gray-500 italic flex gap-x-10 gap-y-2">
				<div>
					{{ ctrans("Dimension:") }}
					{{ product.dimension }}
				</div>
			</div>

			<div class="text-sm text-gray-500 italic flex gap-x-10 gap-y-2">
				<div v-if="customerSalesChannel.include_vat">
					{{ ctrans("Price (include VAT):") }}
					{{ locale.currencyFormat(product.currency_code, calculateVat(product.price)) }}
				</div>
				<div v-else>
					{{ ctrans("Price:") }}
					{{ locale.currencyFormat(product.currency_code, product.price) }}
				</div>
				<div v-if="customerSalesChannel.include_vat">
					{{ ctrans("RRP (include VAT):") }}
					{{ locale.currencyFormat(product.currency_code, product.customer_price) }}
				</div>
				<div v-else-if="platform_data.type === 'ebay'">
					{{ ctrans("RRP:") }}
					{{ locale.currencyFormat(product.currency_code, product.customer_price * 0.8) }}
				</div>
				<div v-else>
					{{ ctrans("RRP:") }}
					{{ locale.currencyFormat(product.currency_code, product.customer_price) }}
				</div>
			</div>
		</template>

		<!-- Column: Status (repair) -->
		<template #cell(status)="{ item }">
			<div class="whitespace-nowrap">
				<FontAwesomeIcon v-if="item.has_valid_platform_product_id"
					v-tooltip="ctrans('Has valid platform product id')" icon="fal fa-check" class="text-green-500"
					fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-else v-tooltip="ctrans('Has valid platform product id')" icon="fal fa-times"
					class="text-red-500" fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-if="item.exist_in_platform" v-tooltip="ctrans('Exist in platform')"
					icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-else v-tooltip="ctrans('Exist in platform')" icon="fal fa-times" class="text-red-500"
					fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-if="item.platform_status" v-tooltip="ctrans('Platform status')" icon="fal fa-check"
					class="text-green-500" fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-else v-tooltip="ctrans('Platform status')" icon="fal fa-times" class="text-red-500"
					fixed-width aria-hidden="true" />
				<FontAwesomeIcon v-if="pendingSyncBundleIds.includes(item.bundle_id)"
					v-tooltip="ctrans('Saved changes have not been pushed to :platform yet', { platform: platform_data?.name })"
					icon="fal fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" />
			</div>
		</template>

		<template #cell(message)="{ item }">
			<div class="whitespace min-w-[50px] text-left font-medium italic whitespace-break-spaces text-red-500"
				v-if="disableButtons(item)">
				<FontAwesomeLayers v-if="item.product_state == 'discontinued'" v-tooltip="ctrans('This product line has been discontinued. Please remove this item')
					" class="flex h-full w-full">
					<FontAwesomeIcon :icon="faBan" class="text-2xl" fixed-width />
					<FontAwesomeIcon :icon="faCube" class="text-md text-center" fixed-width />
				</FontAwesomeLayers>
				<FontAwesomeLayers v-else v-tooltip="ctrans('This product line is currently not for sale')"
					class="flex h-full w-full">
					<FontAwesomeIcon :icon="faBan" class="text-2xl" fixed-width />
					<FontAwesomeIcon :icon="faDollarSign" class="text-lg text-center" fixed-width />
				</FontAwesomeLayers>
			</div>
			<div class="whitespace min-w-[50px] font-medium whitespace-break-spaces flex items-center text-center w-full"
				v-else-if="item.message === 'OK'">
				<FontAwesomeIcon v-tooltip="item.message" icon="fal fa-check-circle"
					class="text-green-500 text-xl" style="width: 100% !important" fixed-width aria-hidden="true" />
			</div>
			<PlatformLogResponse v-else-if="item.message || item.message_hint" :message="item.message"
				:hint="item.message_hint" status="fail" :platformName="item.platform" :itemCode="item.code" />
			<div v-else />
		</template>

		<!-- Column: Actions (connect) -->
		<template #cell(matches)="{ item }">
			<template v-if="item.customer_sales_channel_platform_status">
				<template v-if="item.is_platform_draft">
					<div v-if="!disabled" class="flex flex-col items-center gap-y-0.5">
						<ButtonWithLink
							:routeTarget="{
								method: 'post',
								name: 'retina.models.portfolio.publish_ebay_product',
								parameters: {
									portfolio: item.id,
								},
							}"
							:bindToLink="{ preserveScroll: true }"
							type="primary"
							:label="ctrans('Publish on eBay')"
							size="xxs"
							icon="fal fa-upload"
							:disabled="disableButtons(item)" />
						<span class="text-[10px] leading-tight text-gray-500 italic text-center">
							{{ ctrans('Draft: uploaded to eBay but not published yet') }}
						</span>
						<span class="text-[10px] leading-tight text-gray-400 italic text-center">
							{{ ctrans('Not shown in eBay Seller Hub until published') }}
						</span>
					</div>
				</template>
				<template v-else-if="!item.platform_status">
					<div v-if="item.platform_possible_matches?.number_matches" class="border rounded p-1" :class="selectedProducts?.includes(item.id)
						? 'bg-green-200 border-green-400'
						: 'border-gray-300'
						">
						<div class="flex gap-x-2 items-center border border-gray-300 rounded p-1">
							<div v-if="
								item.platform_possible_matches?.raw_data?.[0]?.images?.[0]?.src
							" class="min-h-5 h-auto max-h-9 min-w-9 w-auto max-w-9 shadow border border-gray-300 rounded">
								<img :src="item.platform_possible_matches?.raw_data?.[0]?.images?.[0]
									?.src
									" loading="lazy" decoding="async" />
							</div>
							<div>
								<span class="mr-1">{{
									item.platform_possible_matches?.matches_labels[0]
								}}</span>
							</div>
						</div>
						<ButtonWithLink v-if="
							item.platform_possible_matches?.number_matches &&
							!disabled &&
							item.is_for_sale
						" v-tooltip="item.is_for_sale
							? ctrans('Match to existing :platform product', {
								platform: platform_data?.name || 'Platform',
							})
							: ctrans('This product line is currently not for sale')
							" :routeTarget="item.is_for_sale
								? {
									method: 'post',
									name: props.routes.single_match.name,
									parameters: {
										portfolio: item.id,
										platform_product_id:
											item.platform_possible_matches.raw_data?.[0]
												?.id,
									},
								}
								: {}
								" :bindToLink="{ preserveScroll: true }" type="primary" :label="ctrans('Match with this product')" size="xxs"
							icon="fal fa-hand-pointer" :disabled="disableButtons(item)" />
					</div>

					<div v-if="!disabled">
						<Button v-if="item.platform_possible_matches?.number_matches" @click="
							() => {
								if (item.is_for_sale) {
									fetchRoute()
									isOpenModal = true
									selectedPortfolio = item
								}
							}
						" v-tooltip="item.is_for_sale
							? ctrans('Choose another product from your shop')
							: ctrans('This product line is currently not for sale')
							" :label="ctrans('Choose another product from your shop')" :capitalize="false" size="xxs" type="tertiary"
							:style="'white-w-outline'" :disabled="disableButtons(item)" />
						<Button v-else @click="
							() => {
								if (item.is_for_sale) {
									fetchRoute()
									isOpenModal = true
									selectedPortfolio = item
								}
							}
						" v-tooltip="item.is_for_sale
							? ctrans('Match it with an existing product in your shop')
							: ctrans('This product line is currently not for sale')
							" :label="ctrans('Match it with an existing product in your shop')" :capitalize="false" size="xxs"
							type="tertiary" :style="'white-w-outline'" :disabled="disableButtons(item)" />
					</div>
				</template>

				<template v-else>
					<template v-if="item.platform_product_data?.name">
						<div class="flex gap-x-2 items-center">
							<div v-if="item.platform_product_data?.images?.[0]?.src"
								class="min-h-5 h-auto max-h-9 min-w-9 w-auto max-w-9 shadow border border-gray-300 rounded">
								<img :src="item.platform_product_data?.images?.[0]?.src" loading="lazy" decoding="async" />
							</div>

							<div>
								<span class="mr-1">{{ item.platform_product_data?.name }}</span>
							</div>
						</div>
					</template>
					<Button v-if="!disabled" class="mt-2" @click="
						() => {
							if (item.is_for_sale) {
								fetchRoute()
								isOpenModal = true
								selectedPortfolio = item
							}
						}
					" v-tooltip="item.is_for_sale
						? ctrans('Connect with other product')
						: ctrans('This product line is currently not for sale')
						" :label="ctrans('Connect with other product')" :capitalize="false" :icon="faRecycle" size="xxs" type="tertiary"
						:style="'white-w-outline'" :disabled="disableButtons(item)" />
				</template>
			</template>
		</template>

		<!-- Column: Actions 2 (Modal shopify) -->
		<template #cell(create_new)="{ item }" v-if="!disabled">
			<!-- {{ item.customer_sales_channel_platform_status }} --- {{ !item.platform_status }} -->
			<div v-if="item.customer_sales_channel_platform_status && !item.platform_status && !item.is_platform_draft"
				class="flex gap-x-2 items-center">
				<ButtonWithLink v-tooltip="item.is_for_sale
					? ctrans('Will create new product in :platform', {
						platform: props.platform_data.name,
					})
					: ctrans('This product line is currently not for sale')
					" :routeTarget="item.is_for_sale
						? {
							method: 'post',
							name: props.routes.single_create_new.name,
							parameters: {
								portfolio: item.id,
							},
						}
						: {}
						" isWithError icon=""
					:label="uploadingPortfolioIds.includes(item.id) ? ctrans('Uploading…') : ctrans('Create new product')"
					:loading="uploadingPortfolioIds.includes(item.id)" size="xxs" type="tertiary" :style="'white-w-outline'"
					:bindToLink="{
						preserveScroll: true,
					}" @success="() => uploadingPortfolioIds.push(item.id)"
					:disabled="disableButtons(item) || uploadingPortfolioIds.includes(item.id)" />
			</div>
		</template>

		<!-- Column: Actions 3 -->
		<template #cell(delete)="{ item }" v-if="!disabled">
			
			<div class="flex gap-2">
				<Button v-tooltip="ctrans('Edit Bundle')" type="tertiary" :style="'white-w-outline'" size="xs"
				icon="fal fa-pencil" @click="openEditModal(item)" />
				<ButtonWithLink v-tooltip="ctrans('Unlink Bundle', {
					platform: props.platform_data.name,
				})" type="negative" icon="fal fa-unlink" size="xs" :style="'white-r-outline'" :method="'delete'"
					:bindToLink="{ preserveScroll: true }" :routeTarget="{
						...props.bundle_routes.delete,
						parameters: {
							...props.bundle_routes.delete.parameters,
							bundle: item.bundle_id
						}
					}" />
			</div>
		</template>
	</Table>

	<Modal :isOpen="isOpenModal" width="w-full max-w-2xl h-full min-h-fit" @close="
		() => {
			isOpenModal = false
			selectedVariant = null
			resultOfFetchPlatformProduct = []
			currentOffset = 0
			hasMore = true
		}
	">
		<div class="relative isolate">
			<div v-if="isLoadingSubmit || isLoadingMore"
				class="flex justify-center items-center text-7xl text-white absolute z-10 inset-0 bg-black/40">
				<LoadingIcon />
			</div>

			<div class="mb-2">
				<strong>
					{{
						ctrans("List of Products under your :_storetype Store", {
							_storetype: platform_data.name,
						})
					}}
				</strong>
			</div>

			<div class="mb-2 relative">
				<PureInput v-model="querySearchPortfolios" @update:modelValue="() => debounceGetPortfoliosList()"
					:placeholder="ctrans('Search in :platform', { platform: platform_data.name })"
					:disabled="isLoadingFetchPlatformProduct" />
				<div v-if="isLoadingFetchPlatformProduct" class="absolute right-2 text-xl top-1/2 -translate-y-1/2">
					<LoadingIcon />
				</div>
				<slot name="afterInput"> </slot>
			</div>

			<div class="xh-full xmd:h-[570px] text-base font-normal">
				<div class="col-span-4 pb-8 md:pb-2 h-fit overflow-auto flex flex-col">
					<div class="flex justify-between items-center">
						<!-- <div class="font-semibold text-lg py-1">{{ ctrans("Result") }} ({{ locale?.number(portfoliosMeta?.total || 0) }})</div> -->
					</div>
					<div class="border-t border-gray-300 mb-1"></div>
					<div class="h-full md:h-[400px] overflow-x-clip overflow-y-scroll py-2 relative"
						style="scrollbar-width: thin; scrollbar-gutter: stable">
						<!-- Products list -->
						<div
							class="min-h-24 relative mb-4 pb-4 p-2 xborder-b xborder-indigo-300 grid grid-cols-2 gap-3 pr-2">
							<div v-if="isLoadingFetchPlatformProduct" class="text-center text-gray-500 col-span-3">
								<LoadingIcon class="ml-1" />
								{{
									ctrans("Fetching your :_storetype product list", {
										_storetype: platform_data.name,
									})
								}}
							</div>
							<template ref="list" v-else-if="resultOfFetchPlatformProduct?.length > 0">
								<div v-for="(item, index) in resultOfFetchPlatformProduct" :key="index" @click="
									() => {
										selectedVariant = item
									}
								" class="relative h-fit rounded cursor-pointer p-2 flex flex-col md:flex-row gap-x-2 border" :class="[
									selectedVariant?.id === item.id
										? 'bg-green-100 border-green-400'
										: '',
								]">
									<Transition name="slide-to-right">
										<FontAwesomeIcon v-if="selectedVariant?.id === item.id"
											icon="fas fa-check-circle" class="-top-2 -right-2 absolute text-green-500"
											fixed-width aria-hidden="true" />
									</Transition>
									<slot name="product" :item="item">
										<!--                                        <Image v-if="item.images?.src" :src="item.images?.src"
                                               class="w-16 h-16 overflow-hidden mx-auto md:mx-0 mb-4 md:mb-0" imageCover
                                               :alt="item.name"/>-->
										<div
											class="min-h-3 h-auto max-h-9 min-w-9 w-auto max-w-9 border border-gray-300 rounded">
											<img :src="item.images?.[0]?.src" class="shadow" loading="lazy" decoding="async" />
										</div>
										<div class="flex flex-col justify-between">
											<div class="w-fit" xclick="() => selectProduct(item)">
												<div v-tooltip="ctrans('Name')"
													class="w-fit font-semibold leading-none mb-1">
													{{ item.name || "no name" }}
												</div>
												<div v-if="item.code" v-tooltip="ctrans('Code')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.code }}
												</div>
												<div v-if="item.reference" v-tooltip="ctrans('Reference')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.reference || "no reference" }}
												</div>
												<div v-if="item.gross_weight" v-tooltip="ctrans('Weight')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.gross_weight }}
												</div>
											</div>
											<div v-if="!item.no_price && item.price" xclick="() => selectProduct(item)"
												v-tooltip="ctrans('Price')" class="w-fit text-xs text-gray-x500">
												{{
													locale?.currencyFormat(
														item.currency_code || "usd",
														item.price || 0
													)
												}}
											</div>
										</div>
									</slot>
								</div>
								<div ref="sentinel" class="col-span-2 justify-items-center flex mx-auto">
									<LoadingIcon v-if="hasMore" />
								</div>
								<div v-if="!hasMore" class="col-span-2 text-center">
									{{ isCatalogueLoading ? ctrans("Still loading your store's products. Try again in a minute.") : ctrans("You've reached the end of item list") }}
								</div>
							</template>
							<div v-else class="text-center text-gray-500 col-span-3">
								{{ isCatalogueLoading ? ctrans("Still loading your store's products. Try again in a minute.") : ctrans("No products found") }}
							</div>
						</div>
					</div>
					<div class="mt-4">
						<Button @click="() => onSubmitVariant()" :disabled="!selectedVariant?.id" v-tooltip="!selectedVariant?.id
							? ctrans('Select at least one product on your platform')
							: ''
							" :label="ctrans('Link :_productcode to selected item on your platform', {
								_productcode: selectedPortfolio?.code ?? 'it',
							})
								" type="primary" full xicon="fas fa-plus" :loading="isLoadingSubmit" />
					</div>
				</div>
			</div>
		</div>
	</Modal>

	<Modal :isOpen="isOpenModalEditProduct" width="w-full max-w-3xl h-full" @close="isOpenModalEditProduct = false">
		<div class="overflow-auto">
			<div class="text-xl font-semibold text-center">
				{{ ctrans("Edit Bundle") }}
			</div>

			<div class="my-3 rounded-lg border bg-gray-50 px-3 py-2 text-sm">
				<div class="flex flex-wrap gap-x-6 gap-y-1">
					<div>
						<span class="text-gray-500">{{ ctrans("Last modified") }}:</span>
						{{ useFormatTime(selectedEditProduct?.updated_at, { formatTime: "hm" }) }}
					</div>
					<div class="flex items-center gap-2">
						<span class="text-gray-500">{{ ctrans("Synchronisation") }}:</span>
						<FontAwesomeIcon
							:icon="isPlatformLinked ? 'fal fa-check' : 'fal fa-times'"
							:class="isPlatformLinked ? 'text-green-500' : 'text-red-500'"
							fixed-width
							aria-hidden="true" />
						{{ syncStatusLabel }}
					</div>
				</div>
			</div>

			<div
				v-if="hasUnsyncedChanges"
				class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
				<FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mr-1" fixed-width aria-hidden="true" />
				{{
					ctrans("This bundle has changes that have not been pushed to :platform yet. Use Save & Sync to update the external product.", {
						platform: platform_data?.name,
					})
				}}
			</div>

			<div class="mb-3 relative">
				<label for="edit-product-title" class="block text-sm font-semibold">{{
					ctrans("Title")
				}} <span class="text-red-500">*</span></label>
				<InputText v-model="selectedEditProduct.name" fluid inputId="edit-product-title" size="small"
					:disabled="isLoadingSubmitErrorTitle" />
					 <div v-if="aiTitleError" class="text-xs text-red-500 mt-1">
                        {{ aiTitleError }}
                    </div>
				<Button icon="fal fa-sparkles" type="button" @click="generateAITitle" :loading="isGeneratingAI" :disabled="isGeneratingAI"
					v-tooltip="ctrans('Generate AI')"
					class="absolute right-2 top-10 -translate-y-1/2 h-7 w-7 flex items-center justify-center rounded-md border bg-white hover:bg-gray-100 transition shadow-sm" />

			</div>

			<div class="mb-3 space-y-2">
				<label for="edit-product-description" class="block text-sm font-semibold">{{
					ctrans("Description")
				}} <span class="text-red-500">*</span></label>
				<div v-if="isEbay && selectedEditProduct.platform_product_id && (selectedEditProduct.platform_status || selectedEditProduct.is_platform_draft)" class="text-sm text-gray-500">
					{{ ctrans("Used only when the product is created on eBay. We never change the description of a product already on eBay: once it is published, edit it on eBay.") }}
				</div>
				<Editor2
					:key="editorKey"
					v-model="selectedEditProduct.description"
					class="w-full"
					:placeholder="ctrans('Input your description')"
					:toggle="[
					'heading1',
					'heading2',
					'heading3',
					'fontSize',
					'bold',
					'italic',
					'underline',
					'bulletList',
					'orderedList',
					'blockquote',
					'alignLeft',
					'alignCenter',
					'alignRight',
					'link',
					'undo',
					'redo',
					'color',
					'highlight',
					'clear'
					]"
				>
					<template #editor-content="{ editor }">
					<div class="editor-wrapper border border-gray-300 rounded-lg px-3 py-2 shadow-sm focus-within:border-gray-400">
						<EditorContent :editor="editor" class="focus:outline-none min-h-[120px]" />
					</div>
					</template>
				</Editor2>
				 <div v-if="aiDescError" class="text-xs text-red-500 mt-1">
                        {{ aiDescError }}
                    </div>
				<Button icon="fal fa-sparkles" @click="generateAIDescription" :loading="isGeneratingAI" type="primary"
				:label="ctrans('Generate with AI')"
			:disabled="!selectedEditProduct?.description?.length" />
			</div>

			<div class="mb-5">
				<label class="text-sm font-semibold">
					{{ ctrans('Bundle media') }}
				</label>

				<div class="bg-gray-100 rounded-xl p-4 mt-2 grid grid-cols-2 md:grid-cols-3 gap-4 min-h-[140px]">
					<div v-if="isLoadingMedia" class="col-span-full flex items-center justify-center min-h-[140px]">
						<LoadingIcon />
					</div>
					<div
						v-else-if="selectedMedia.length === 0"
						class="col-span-full flex flex-col items-center justify-center text-center text-gray-400"
					>
						<FontAwesomeIcon icon="fal fa-image" class="text-3xl mb-2 opacity-60" fixed-width />
						<p class="text-sm font-medium">
							{{ ctrans('No media added yet') }}
						</p>
						<p class="text-xs">
							{{ ctrans('select existing media') }}
						</p>
					</div>
					<div v-else v-for="img in selectedMedia" class="relative group rounded-xl border bg-white flex items-center justify-center h-36 md:h-44">
						<Image :key="img.id" :src="img.image"  class="h-36 md:h-40 object-contain rounded-xl" />
						<input type="radio" name="main_image" :checked="img.is_main"
							@change="setMainImage(img.image_id)" class="absolute top-2 left-2 z-20" />
						<div v-if="img.is_main"
							class="absolute bottom-1 left-1 text-[10px] bg-black/70 text-white px-1 rounded">
							MAIN IMAGE
						</div>
						<button
							class="absolute top-1 right-1 bg-black/70 text-white text-xs px-1 rounded opacity-0 group-hover:opacity-100"
							@click="removeMedia(img)">
							<FontAwesomeIcon icon="fal fa-times" class="text-lg text-red-500" fixed-width />
						</button>
					</div>
				</div>
			</div>

			<div v-if="copyTargetChannels.length && selectedEditProduct?.bundle_id" class="mb-5">
				<label class="text-sm font-semibold">
					{{ ctrans("Copy to another channel") }}
				</label>
				<div class="mt-2 flex items-center gap-2">
					<Select
						v-model="copyTargetChannelId"
						:options="copyTargetChannels"
						optionLabel="label"
						optionValue="id"
						:placeholder="ctrans('Select a channel')"
						class="flex-1"
						size="small" />
					<Button
						@click="copyBundleToChannel"
						type="tertiary"
						size="xs"
						icon="fal fa-clone"
						:label="ctrans('Copy bundle')"
						:loading="isCopyingBundle"
						:disabled="!copyTargetChannelId || isCopyingBundle || isSubmitBundle" />
				</div>
				<p v-if="copiedToChannelName" class="mt-2 text-sm text-green-700">
					{{ ctrans("Copied to :channel. Open that channel's Bundles to publish it.", { channel: copiedToChannelName }) }}
				</p>
			</div>

			<div class="mb-5">
				<div class="flex items-center justify-between">
					<label class="text-sm font-semibold">
						{{ ctrans("Bundle Items") }}
					</label>

					<Button
						v-if="!componentsLocked"
						@click="openProductSelector"
						type="secondary"
						size="xs"
						icon="fal fa-plus"
						:label="ctrans('Add or remove products')" />
				</div>

				<div v-if="componentsLocked" class="mt-2 flex items-center justify-between gap-3 rounded-lg border bg-gray-50 px-3 py-2 text-sm text-gray-600">
					<span>
						{{ ctrans("This bundle is already in your store or has been ordered, so its products cannot change. Duplicate it, change the copy and publish that instead.") }}
					</span>
					<Button
						@click="duplicateBundle"
						type="tertiary"
						size="xs"
						icon="fal fa-clone"
						:label="ctrans('Duplicate bundle')"
						:loading="isDuplicatingBundle"
						:disabled="isDuplicatingBundle || isSubmitBundle" />
				</div>

				<div class="mt-2 space-y-2">
					<div v-for="item in bundleItems" :key="item.id"
						class="flex items-center gap-3 p-2 border rounded-lg bg-white">
						<!-- IMAGE -->
						<Image :src="item.image" class="w-12 h-12 rounded bg-gray-100" imageCover />

						<!-- INFO -->
						<div class="flex-1 text-sm font-medium line-clamp-2">
							{{ item.name }}
						</div>

						<!-- QUANTITY -->
						<div v-if="componentsLocked" class="text-sm text-gray-600 whitespace-nowrap">× {{ item.quantity }}</div>
						<QuantitySelector v-else :modelValue="item.quantity"
							@update:modelValue="(val) => updateItemQty(item.id, val)" />

						<button
							v-if="!componentsLocked"
							v-tooltip="ctrans('Remove from bundle')"
							class="text-red-500 hover:text-red-600"
							@click="removeBundleItem(item.id)">
							<FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
						</button>
					</div>

					<div v-if="!bundleItems.length" class="text-center text-sm text-gray-400 py-6 border rounded-lg">
						{{ ctrans("A bundle needs at least one product") }}
					</div>
				</div>
			</div>

			<div class="mb-5">
				<label for="edit-bundle-rrp" class="block text-sm font-semibold">
					{{ ctrans("RRP") }}
				</label>

				<InputNumber
					v-model="bundleRrp"
					inputId="edit-bundle-rrp"
					fluid
					size="small"
					mode="currency"
					:currency="selectedEditProduct?.currency_code?.toUpperCase() ?? 'USD'"
					:minFractionDigits="2"
					:min="0" />

				<div class="mt-2 space-y-1 text-sm">
					<div class="flex justify-between">
						<span class="text-gray-500">{{ ctrans("Cost Price (Individual Purchase)") }}</span>
						<span v-if="isSummaryLoading" class="text-gray-400">…</span>
						<span v-else>
							{{ locale.currencyFormat(selectedEditProduct?.currency_code ?? "usd", bundleSummary.total_price ?? 0) }}
						</span>
					</div>
					<div class="flex justify-between">
						<span class="text-gray-500">{{ ctrans("Bundle Price") }}</span>
						<span v-if="isSummaryLoading" class="text-gray-400">…</span>
						<span v-else>
							{{ locale.currencyFormat(selectedEditProduct?.currency_code ?? "usd", bundleSummary.total_bundle_price ?? 0) }}
						</span>
					</div>
					<div class="flex justify-between">
						<span class="text-gray-500">{{ ctrans("Suggested RRP") }}</span>
						<span v-if="isSummaryLoading" class="text-gray-400">…</span>
						<span class="flex items-center gap-2" v-else>
							{{ locale.currencyFormat(selectedEditProduct?.currency_code ?? "usd", bundleSummary.total_rrp ?? 0) }}
							<button
								v-if="bundleSummary.total_rrp"
								class="text-xs text-gray-700 hover:underline"
								@click="bundleRrp = Number(bundleSummary.total_rrp)">
								{{ ctrans("Use") }}
							</button>
						</span>
					</div>
				</div>
			</div>
			<div class="mb-3">
				<div class="flex gap-2 mt-3">
					<Button @click="openExistingMedia" type="secondary">
						<FontAwesomeIcon :icon="faImages" class="mr-2" fixed-width />
						Select existing media
					</Button>

					<Button @click="showGenerateModal = true" type="primary" icon="fal fa-arrow-left"
						:disabled="!selectedMedia.length">
						<FontAwesomeIcon :icon="faSparkles" class="mr-2" fixed-width />
						Generate Image AI
					</Button>
				</div>
			</div>
			<div v-if="submitError" class="text-md text-red-500 mb-2 italic">
                {{ submitError }}
            </div>
			<div class="mt-3 flex gap-2">
				<Button
					@click="submitBundle(false)"
					:label="isSubmitBundle ? ctrans('Loading') : ctrans('Save')"
					full
					icon="fad fa-save"
					:type="isPlatformLinked ? 'tertiary' : 'primary'"
					:loading="isSubmitBundle"
					:disabled="!canSubmitBundle"
					v-tooltip="isBundleFilled && !hasBundleChanges ? ctrans('No changes to save') : ''"
				/>
				<Button
					v-if="isPlatformLinked"
					@click="submitBundle(true)"
					:label="ctrans('Save & Sync')"
					full
					icon="fal fa-sync-alt"
					type="primary"
					:loading="isSubmitBundle"
					:disabled="!canSubmitBundle"
					v-tooltip="ctrans('Save and update the product on :platform', { platform: platform_data?.name })"
				/>
			</div>
		</div>
	</Modal>

	<Dialog
		v-model:visible="showProductSelector"
		modal
		:header="ctrans('Bundle products')"
		:style="{ width: '900px' }"
		:breakpoints="{ '1024px': '90vw', '576px': '95vw' }">
		<BundlesSelector
			:route-fetch="props.routes.itemRoute"
			:preselected="productSelectorPreselected"
			:label_result="ctrans('Products')"
			withQuantity
			@update:selected="onUpdateBundleProducts" />

		<template #footer>
			<Button @click="showProductSelector = false" type="primary" :label="ctrans('Done')" />
		</template>
	</Dialog>

	<Dialog v-model:visible="showMediaModal" modal header="Select Images" :style="{ width: '600px' }">
		<div v-if="isLoadingMedia" class="py-10 text-center">
			<LoadingIcon />
		</div>
		<div v-else class="grid grid-cols-4 gap-3">
			<template v-if="flatMediaGallery.length">
				<div v-for="img in flatMediaGallery" :key="img.key"
					class="relative aspect-square rounded-xl overflow-hidden border cursor-pointer group"
					@click="toggleSelect(img)">

					<div class="absolute inset-0 z-0">
						<Image :src="img.image" class="w-full h-full" imageCover />
					</div>

					<div v-if="selectedMediaIds.includes(img.key)" class="absolute inset-0 bg-black/40 z-10" />

					<Checkbox :modelValue="selectedMediaIds.includes(img.key)" binary
						class="absolute top-2 left-2 z-20 bg-white rounded shadow pointer-events-none" />

					<div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition z-5" />

				</div>
			</template>
			<template v-else>
				<div class="col-span-4 text-center text-gray-400 py-6">
					No images yet
				</div>
			</template>
		</div>

		<template #footer>
			<Button @click="showMediaModal = false" type="primary">
				Done
			</Button>
		</template>

	</Dialog>

	<Dialog v-model:visible="showGenerateModal" header="Generate AI Image" modal :style="{ width: '600px' }">

		<div class="mb-4">
			<div class="text-sm font-semibold mb-2">
				Select images of products you want to include in generated image
			</div>

			<div class="grid grid-cols-4 gap-3">

				<div v-for="media in selectedMedia" :key="media.key"
					class="relative aspect-square rounded-xl overflow-hidden border cursor-pointer group"
					@click="toggleSelectAI(media)">


					<!-- IMAGE -->
					<div class="absolute inset-0 z-0">
						<Image :src="media.image" class="w-full h-full" imageCover />
					</div>

					<!-- DARK OVERLAY -->
					<div v-if="selectedMediaAIIds.includes(media.key)" class="absolute inset-0 bg-black/40 z-10" />

					<!-- CHECKBOX (visual only) -->
					<Checkbox :modelValue="selectedMediaAIIds.includes(media.key)" binary
						class="absolute top-2 left-2 z-20 bg-white rounded shadow pointer-events-none" />

					<!-- HOVER -->
					<div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition" />

				</div>

			</div>
		</div>

		<div class="mb-4">
			<div class="text-sm font-semibold mb-1">
				Describe your image <span class="text-red-500">*</span>
			</div>

			<Textarea v-model="aiPrompt" rows="3" class="w-full" placeholder="Input description" />
		</div>

		 <div v-if="aiGenerateImagesError" class="text-xs text-red-500 mt-1">
                        {{ aiGenerateImagesError }}
                    </div>
		<template #footer>
			<Button label="Generate" @click="handleGenerateAIImages" :loading="isGeneratingAIImages"
				:disabled="!selectedMediaForAI.length || !aiPrompt" />
		</template>

	</Dialog>
	<Dialog
		v-model:visible="showGenerateProgressModal"
		:header="ctrans('Generating AI Image')"
		modal
		:closable="false"
		:closeOnEscape="false"
		:dismissableMask="false"
		:style="{ width: '420px' }"
	>
		<div class="py-6 flex flex-col items-center text-center">
			<LoadingIcon class="mb-4" />
			<div class="text-sm font-semibold text-gray-800">
				{{ ctrans('Generating your image...') }}
			</div>
			<div class="text-xs text-gray-500 mt-2">
				{{ ctrans('Please wait while we process your prompt and listen for the result.') }}
			</div>
		</div>
	</Dialog>
</template>
