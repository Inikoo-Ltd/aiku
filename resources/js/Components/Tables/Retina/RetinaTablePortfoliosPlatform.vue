<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import IndicativePrice from "@/Components/Utils/IndicativePrice.vue"
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { Product } from "@/types/product"
import { library } from "@fortawesome/fontawesome-svg-core"
import { inject, onMounted, ref, computed, watch, nextTick } from "vue"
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
	faInfoCircle,
} from "@fal"
import { faStar, faFilter } from "@fas"
import { faExclamationTriangle as fadExclamationTriangle } from "@fad"
import { faCheck } from "@far"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PlatformLogResponse from "@/Components/Dropshipping/PlatformLogResponse.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { notify } from "@kyvg/vue3-notification"
import Modal from "@/Components/Utils/Modal.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import axios from "axios"
import { routeType } from "@/types/route"
import { InputNumber, InputText, Message } from "primevue"
import { EditorContent } from "@tiptap/vue-3"
import Editor2 from "@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue"
import RetinaMatchStoredItemPicker from "@/Components/Tables/Retina/RetinaMatchStoredItemPicker.vue"

library.add(
	faInfoCircle,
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
	faTools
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

	const customerSalesChannelId = route().params["customerSalesChannel"] || props.customerSalesChannel?.slug

	if (!customerSalesChannelId) {
		console.warn("customerSalesChannel ID is missing")
		return "#"
	}

	return route("retina.dropshipping.customer_sales_channels.portfolios.show", [
		customerSalesChannelId,
		product.id,
	])
}

const locale = inject("locale", aikuLocaleStructure)
const layout = inject("layout", retinaLayoutStructure)
const uploadingPortfolioIds = inject("uploadingPortfolioIds", ref<number[]>([]))
const isEbay = computed(() => props.platform_data?.type === "ebay")
const selectedProducts = defineModel<number[]>("selectedProducts")

const onUnchecked = (itemId: number) => {
	props.selectedData.products = props.selectedData.products.filter(
		(product) => product !== itemId
	)
}

const selectSocketiBasedPlatform = (porto: { id: number }) => {
	if (props.platform_data.type === "shopify") {
		return {
			event: `shopify.${props.platform_user_id}.upload-product.${porto.id}`,
			action: ".shopify-upload-progress",
		}
	} else if (props.platform_data.type === "woocommerce") {
		return {
			event: `woo.${props.platform_user_id}.upload-product.${porto.id}`,
			action: ".woo-upload-progress",
		}
	} else if (props.platform_data.type === "ebay") {
		return {
			event: `ebay.${props.platform_user_id}.upload-product.${porto.id}`,
			action: ".ebay-upload-progress",
		}
	} else {
		return {
			event: `channel.${props.customerSalesChannel?.id}.upload-product.${porto.id}`,
			action: ".channel-upload-progress",
		}
	}
}

const ebayCalculator = () => {
	//
}

const debReloadPage = debounce(() => {
	router.reload({
		except: ["auth", "breadcrumbs", "flash", "layout", "localeData", "pageHead", "ziggy"],
	})
}, 1200)

// Table: Filter out-of-stock and discontinued
const compTableFilterStatus = computed(() => {
	return layout.currentQuery?.[`${props.tab}_filter`]?.status
})
const isLoadingTable = ref<null | string>(null)

const onClickFilterOutOfStock = (query: string) => {
	let xx: string | null = query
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
		onSuccess: () => {},
		onFinish: (e) => {
			isLoadingTable.value = null
		},
		onError: (e) => {},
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

const openEditModal = (item) => {
	isOpenModalEditProduct.value = true
	selectedEditProduct.value = {
		...item,
		basePrice: item?.product_rrp,
		pricing_type: item?.price_rule?.type ?? "percent",
		pricing_value: item?.price_rule?.value ?? 0,
		price: Number(item?.customer_price) || null,
	}
}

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

const isPageAllSelected = computed(() => {
	const rows = props.data?.data ?? []
	return rows.length > 0 && rows.every((row) => selectedProducts.value?.includes(row.id))
})

const togglePageSelection = () => {
	onCheckedAll({ data: props.data?.data ?? [], allChecked: !isPageAllSelected.value })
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
const selectedEditProduct = ref(null)
const isOpenModalEditProduct = ref(false)
const isLoadingSubmitErrorTitle = ref(false)

const calculateAdjustedPrice = (
	basePrice: number,
	adjustment: number,
	type: "percent" | "fixed"
): number => {
	if (type === "percent") {
		return Math.round(basePrice * (1 + adjustment / 100) * 100) / 100
	}

	return Math.round((basePrice * 1 + adjustment) * 100) / 100
}


const editProductComputedPrice = computed(() =>
	calculateAdjustedPrice(
		selectedEditProduct.value?.product_rrp || 0,
		selectedEditProduct.value?.pricing_value || 0,
		selectedEditProduct.value?.pricing_type || "percent"
	)
)
const isEditProductOnEbay = computed(() =>
	!!selectedEditProduct.value?.platform_product_id &&
	(!!selectedEditProduct.value?.platform_status || !!selectedEditProduct.value?.is_platform_draft))
const editsDraftOwnPrice = computed(() =>
	!!selectedEditProduct.value?.is_platform_draft &&
	(!!props.customerSalesChannel?.do_not_update_prices || selectedEditProduct.value?.pricing_type === "not_follow"))
const isEditProductPriceInvalid = computed(() =>
	editsDraftOwnPrice.value
		? !(selectedEditProduct.value?.price > 0)
		: !props.customerSalesChannel?.do_not_update_prices && selectedEditProduct.value?.pricing_type !== "not_follow" && editProductComputedPrice.value <= 0)
const editProductPriceColor = computed(() => {
	if (isEditProductPriceInvalid.value) return "text-red-600"
	const rrp = selectedEditProduct.value?.product_rrp || 0
	if (!rrp) return "text-emerald-700"
	const diff = ((editProductComputedPrice.value - rrp) / rrp) * 100
	if (diff > 20 || diff < -20) return "text-red-600"
	if (diff > 15 || diff < -15) return "text-orange-500"
	if (diff > 10 || diff < -10) return "text-yellow-600"
	return "text-emerald-700"
})

const switchPricingMode = (mode: "percent" | "fixed" | "not_follow") => {
	const sel = selectedEditProduct.value
	if (!sel || sel.pricing_type === mode) return
	if (mode === "not_follow" || sel.pricing_type === "not_follow") {
		sel.pricing_value = 0
		sel.pricing_type = mode
		return
	}
	const rrp = sel.product_rrp || 0
	const value = sel.pricing_value || 0
	if (mode === "fixed") {
		sel.pricing_value = Math.round(rrp * value) / 100
	} else {
		sel.pricing_value = rrp ? Math.round((value / rrp) * 10000) / 100 : 0
	}
	sel.pricing_type = mode
}

const submitUpdateAndUploadProduct = (sel, state: "draft" | "publish") => {
	// Section: Submit
	router.post(
		route(`retina.models.portfolio.update_new_product.${state}`, {
			portfolio: sel.id,
		}),
		{
			title: sel.name,
			...(props.customerSalesChannel?.do_not_update_prices
				? {}
				: { pricing_type: sel.pricing_type, pricing_value: sel.pricing_value }),
			...(editsDraftOwnPrice.value && sel.price !== (Number(sel.customer_price) || null) ? { price: sel.price } : {}),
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
					text: isEditProductOnEbay.value
						? ctrans("Successfully submit the data")
						: ctrans("Saved. This product is not on eBay yet: press Create new product to list it."),
					type: "success",
				})
				isOpenModalEditProduct.value = false
			},
			onError: (errors) => {
				notify({
					title: ctrans("Something went wrong"),
					text: Object.values(errors)[0] || ctrans("Try again or contact administrator"),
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
		onSuccess: () => {},
		onFinish: (e) => {
			isLoadingTable.value = null
		},
		onError: (e) => {},
	})
}

const compTableFilterForSale = computed(() => {
	return layout.currentQuery?.[`${props.tab}_filter`]?.is_for_sale
})


</script>

<template>
	<Message
		v-if="errorBluk.length > 0 && progressToUploadToEcom.total == 0"
		severity="error"
		class="relative m-4 pr-10">
		<!-- Close Button -->
		<button
			@click="errorBluk = []"
			class="absolute top-0 right-2 text-red-400 hover:text-red-600 transition"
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
	<Table
		:resource="data"
		:name="tab"
		class="mt-5"
		:isCheckBox="true"
		@onChecked="(item) => onChangeCheked(true, item)"
		@onUnchecked="(item) => onChangeCheked(false, item)"
		@onCheckedAll="(data) => onCheckedAll(data)"
		checkboxKey="id"
		:isChecked="(item) => selectedProducts.includes(item.id)"
		:rowColorFunction="
			(item) => {
				if (disableButtons(item)) {
					return item.product_state == 'discontinued' ? 'bg-red-100' : 'bg-red-50'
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
		"
		:isParentLoading="!!isLoadingTable">
		<template #header-checkbox>
			<div
				@click="togglePageSelection"
				v-tooltip="ctrans('Select all on this page')"
				class="py-1.5 cursor-pointer">
				<FontAwesomeIcon
					:icon="isPageAllSelected ? 'fas fa-check-square' : 'fal fa-square'"
					:class="isPageAllSelected ? 'text-green-500' : 'text-gray-500 hover:text-gray-700'"
					class="mx-auto block text-lg"
					fixed-width
					aria-hidden="true" />
			</div>
		</template>

		<template #disable-checkbox>
			<div></div>
		</template>

		<template #checkbox="{ checked, data }">
			<!-- Spinner ketika sedang upload -->
			<FontAwesomeIcon
				v-if="progressToUploadToEcom.total !== 0 && selectedProducts.includes(data.id)"
				icon="fad fa-spinner-third"
				class="animate-spin text-blue-500 p-2 text-lg mx-auto block"
				fixed-width
				aria-hidden="true" />

			<!-- Checkbox aktif -->
			<FontAwesomeIcon
				v-else-if="selectedProducts.includes(data.id)"
				@click="() => onChangeCheked(false, data)"
				icon="fas fa-check-square"
				class="text-green-500 p-2 cursor-pointer text-lg mx-auto block"
				fixed-width
				aria-hidden="true" />

			<!-- Checkbox kosong -->
			<FontAwesomeIcon
				v-else
				@click="() => onChangeCheked(true, data)"
				icon="fal fa-square"
				class="text-gray-500 hover:text-gray-700 p-2 cursor-pointer text-lg mx-auto block"
				fixed-width
				aria-hidden="true" />
		</template>

		<template #add-on-button-in-before>
			<div class="border-r px-4">
				<PureProgressBar
					v-if="progressToUploadToEcom.total != 0"
					:progressBars="progressToUploadToEcom" />
			</div>
		</template>

		<template #add-on-button>
			<Button
				@click="onClickFilterForSale('true')"
				v-tooltip="ctrans('Only show products that are for sale')"
				:label="ctrans('Only For Sale')"
				size="xs"
				class="whitespace-nowrap"
				:key="compTableFilterForSale"
				:type="compTableFilterForSale === 'true' ? 'secondary' : 'tertiary'"
				:icon="compTableFilterForSale === 'true' ? 'fas fa-filter' : 'fal fa-filter'"
				iconRight="fal fa-times"
				:loading="isLoadingTable == 'discontinued'" />
			<Button
                @click="onClickFilterForSale('false')"
                v-tooltip="ctrans('Only show products that are not for sale')"
                :label="ctrans('Not For Sale')"
                size="xs"
                class="whitespace-nowrap"
                :key="compTableFilterForSale + 'not'"
                :type="compTableFilterForSale === 'false' ? 'secondary' : 'tertiary'"
                :icon="compTableFilterForSale === 'false' ? 'fas fa-filter' : 'fal fa-filter'"
                iconRight="fal fa-times"
                :loading="isLoadingTable == 'not-for-sale'"
            />
			<Button
				@click="onClickFilterOutOfStock('discontinued')"
				v-tooltip="ctrans('Filter the product that discontinued')"
				label="Discontinued"
				size="xs"
				class="whitespace-nowrap"
				:key="compTableFilterStatus"
				:type="compTableFilterStatus === 'discontinued' ? 'secondary' : 'tertiary'"
				:icon="compTableFilterStatus === 'discontinued' ? 'fas fa-filter' : 'fal fa-filter'"
				iconRight="fal fa-times"
				:loading="isLoadingTable == 'discontinued'" />
			<Button
				@click="onClickFilterOutOfStock('out-of-stock')"
				v-tooltip="ctrans('Filter the product that out of stock')"
				label="Out of stock"
				size="xs"
				class="whitespace-nowrap"
				:key="compTableFilterStatus"
				:type="compTableFilterStatus === 'out-of-stock' ? 'secondary' : 'tertiary'"
				:icon="compTableFilterStatus === 'out-of-stock' ? 'fas fa-filter' : 'fal fa-filter'"
				iconRight="fal fa-exclamation-triangle"
				:loading="isLoadingTable == 'out-of-stock'" />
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
							<Image
								:src="product.full_size_image || product.image"
								:alt="product.name"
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
                    }}Kg</span> / <span
                    v-tooltip="ctrans('Weight including packing')">{{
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
				<div v-if="customerSalesChannel?.include_vat">
					{{ ctrans("Price (include VAT):") }}
					<IndicativePrice :currency="product.currency_code" :amount="calculateVat(product.price)" />
				</div>
				<div v-else>
					{{ ctrans("Price:") }}
					<IndicativePrice :currency="product.currency_code" :amount="product.price" />
				</div>
				<div v-if="customerSalesChannel?.include_vat">
					{{ ctrans("RRP (include VAT):") }}
					<IndicativePrice :currency="product.currency_code" :amount="product.customer_price" />
				</div>
				<div v-else>
					{{ ctrans("RRP:") }}
					<IndicativePrice :currency="product.currency_code" :amount="product.customer_price" />
				</div>
				<!-- <div v-else-if="platform_data.type === 'ebay'">
					{{ ctrans("RRP:") }}
					<IndicativePrice :currency="product.currency_code" :amount="product.customer_price * 0.8" />
				</div>
				<div v-else>
					{{ ctrans("RRP:") }}
					<IndicativePrice :currency="product.currency_code" :amount="product.customer_price" />
				</div> -->
			</div>

		</template>

		<!-- Column: Status (repair) -->
		<template #cell(status)="{ item }">
			<div class="whitespace-nowrap">
				<FontAwesomeIcon
					v-if="item.has_valid_platform_product_id"
					v-tooltip="ctrans('Has valid platform product id')"
					icon="fal fa-check"
					class="text-green-500"
					fixed-width
					aria-hidden="true" />
				<FontAwesomeIcon
					v-else
					v-tooltip="ctrans('Has valid platform product id')"
					icon="fal fa-times"
					class="text-red-500"
					fixed-width
					aria-hidden="true" />
				<FontAwesomeIcon
					v-if="item.exist_in_platform"
					v-tooltip="ctrans('Exist in platform')"
					icon="fal fa-check"
					class="text-green-500"
					fixed-width
					aria-hidden="true" />
				<FontAwesomeIcon
					v-else
					v-tooltip="ctrans('Exist in platform')"
					icon="fal fa-times"
					class="text-red-500"
					fixed-width
					aria-hidden="true" />
				<FontAwesomeIcon
					v-if="item.platform_status"
					v-tooltip="ctrans('Platform status')"
					icon="fal fa-check"
					class="text-green-500"
					fixed-width
					aria-hidden="true" />
				<FontAwesomeIcon
					v-else
					v-tooltip="ctrans('Platform status')"
					icon="fal fa-times"
					class="text-red-500"
					fixed-width
					aria-hidden="true" />
			</div>
		</template>

		<template #cell(message)="{ item }">
			<div
				class="whitespace min-w-[50px] text-left font-medium italic whitespace-break-spaces text-red-500"
				v-if="disableButtons(item)">
				<FontAwesomeLayers
					v-if="item.product_state == 'discontinued'"
					v-tooltip="
						ctrans('This product line has been discontinued. Please remove this item')
					"
					class="flex h-full w-full">
					<FontAwesomeIcon :icon="faBan" class="text-2xl" fixed-width />
					<FontAwesomeIcon :icon="faCube" class="text-md text-center" fixed-width />
				</FontAwesomeLayers>
				<FontAwesomeLayers
					v-else
					v-tooltip="ctrans('This product line is currently not for sale')"
					class="flex h-full w-full">
					<FontAwesomeIcon :icon="faBan" class="text-2xl" fixed-width />
					<FontAwesomeIcon :icon="faDollarSign" class="text-lg text-center" fixed-width />
				</FontAwesomeLayers>
			</div>
			<div
				class="whitespace min-w-[50px] font-medium whitespace-break-spaces flex items-center text-center w-full"
				v-else-if="item.message === 'OK'">
				<FontAwesomeIcon
					v-tooltip="item.message"
					icon="fal fa-check-circle"
					class="text-green-500 text-xl"
					style="width: 100% !important"
					fixed-width
					aria-hidden="true" />
			</div>
			<PlatformLogResponse
				v-else-if="item.message || item.message_hint"
				:message="item.message"
				:hint="item.message_hint"
				status="fail"
				:platformName="item.platform"
				:itemCode="item.code" />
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
					<div
						v-if="item.platform_possible_matches?.number_matches"
						class="border rounded p-1"
						:class="
							selectedProducts?.includes(item.id)
								? 'bg-green-200 border-green-400'
								: 'border-gray-300'
						">
						<div class="flex gap-x-2 items-center border border-gray-300 rounded p-1">
							<div
								v-if="
									item.platform_possible_matches?.raw_data?.[0]?.images?.[0]?.src
								"
								class="min-h-5 h-auto max-h-9 min-w-9 w-auto max-w-9 shadow border border-gray-300 rounded">
								<img
									:src="
										item.platform_possible_matches?.raw_data?.[0]?.images?.[0]
											?.src
									" loading="lazy" decoding="async" />
							</div>
							<div>
								<span class="mr-1">{{
									item.platform_possible_matches?.matches_labels[0]
								}}</span>
							</div>
						</div>
						<ButtonWithLink
							v-if="
								item.platform_possible_matches?.number_matches &&
								!disabled &&
								item.is_for_sale
							"
							v-tooltip="
								item.is_for_sale
									? ctrans('Match to existing :platform product', {
											platform: platform_data?.name || 'Platform',
										})
									: ctrans('This product line is currently not for sale')
							"
							:routeTarget="
								item.is_for_sale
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
							"
							:bindToLink="{ preserveScroll: true }"
							type="primary"
							:label="ctrans('Match with this product')"
							size="xxs"
							icon="fal fa-hand-pointer"
							:disabled="disableButtons(item)" />
					</div>

					<div v-if="!disabled">
						<Button
							v-if="item.platform_possible_matches?.number_matches"
							@click="
								() => {
									if (item.is_for_sale) {
										fetchRoute()
										isOpenModal = true
										selectedPortfolio = item
									}
								}
							"
							v-tooltip="
								item.is_for_sale
									? ctrans('Choose another product from your shop')
									: ctrans('This product line is currently not for sale')
							"
							:label="ctrans('Choose another product from your shop')"
							:capitalize="false"
							size="xxs"
							type="tertiary"
							:style="'white-w-outline'"
							:disabled="disableButtons(item)" />
						<Button
							v-else
							@click="
								() => {
									if (item.is_for_sale) {
										fetchRoute()
										isOpenModal = true
										selectedPortfolio = item
									}
								}
							"
							v-tooltip="
								item.is_for_sale
									? ctrans('Match it with an existing product in your shop')
									: ctrans('This product line is currently not for sale')
							"
							:label="ctrans('Match it with an existing product in your shop')"
							:capitalize="false"
							size="xxs"
							type="tertiary"
							:style="'white-w-outline'"
							:disabled="disableButtons(item)" />
					</div>
				</template>

				<template v-else>
					<template v-if="item.platform_product_data?.name">
						<div class="flex gap-x-2 items-center">
							<div
								v-if="item.platform_product_data?.images?.[0]?.src"
								class="min-h-5 h-auto max-h-9 min-w-9 w-auto max-w-9 shadow border border-gray-300 rounded">
								<img :src="item.platform_product_data?.images?.[0]?.src" loading="lazy" decoding="async" />
							</div>

							<div>
								<span class="mr-1">{{ item.platform_product_data?.name }}</span>
							</div>
						</div>
					</template>
					<Button
						v-if="!disabled"
						class="mt-2"
						@click="
							() => {
								if (item.is_for_sale) {
									fetchRoute()
									isOpenModal = true
									selectedPortfolio = item
								}
							}
						"
						v-tooltip="
							item.is_for_sale
								? ctrans('Link this product to a different listing on :platform', { platform: props.platform_data.name })
								: ctrans('This product line is currently not for sale')
						"
						:label="ctrans('Change linked listing')"
						:capitalize="false"
						:icon="faRecycle"
						size="xxs"
						type="tertiary"
						:style="'white-w-outline'"
						:disabled="disableButtons(item)" />
				</template>
			</template>

			<!--  <div class="mx-auto flex flex-wrap justify-center gap-2">

                <ButtonWithLink
					v-if="
						!item.has_valid_platform_product_id &&
						!item.exist_in_platform &&
						!item.platform_status &&
						(get(progressToUploadToShopify, [item.id], undefined) != 'success' && get(progressToUploadToShopify, [item.id], undefined) != 'loading')
					"
                    :routeTarget="item.platform_upload_portfolio"
                    :label="ctrans('Connect')"
                    icon="fal fa-upload"
                    type="positive"
                    size="xs"
                    :bindToLink="{
						preserveScroll: true,
					}"
                    @success="() => set(progressToUploadToShopify, [item.id], 'loading')"
                    :disabled="get(progressToUploadToShopify, [item.id], null)"
                />

                <template v-else>
                    <div v-if="item.platform_possible_matches?.number_matches && (!item.has_valid_platform_product_id || !item.exist_in_platform || !item.platform_status)" class="w-full flex gap-2 items-center">
                        <div class="min-h-5 h-auto max-h-9 min-w-9 w-auto max-w-9 shadow overflow-hidden">
                            <img :src="item.platform_possible_matches?.raw_data?.[0]?.images?.[0]?.src" :alt="item.platform_possible_matches?.matches_labels[0]" />
                        </div>

                        <div>
                            <span class="mr-1">{{ item.platform_possible_matches?.matches_labels[0] }}</span>
                            <ButtonWithLink
                                v-if="item.platform_possible_matches?.number_matches === 1"
                                v-tooltip="ctrans('Upload product to :platform (matching)', {platform: props.platform_data.name})"
                                :routeTarget="{
                                method: 'post',
                                    name: 'retina.models.portfolio.match_to_existing_shopify_product',
                                    parameters: {
                                        portfolio: item.id,
                                        shopify_product_id: item.platform_possible_matches.raw_data?.[0]?.id
                                    }
                                }"
                                :bindToLink="{
                                    preserveScroll: true,
                                }"
                                type="tertiary"
                                :style="'white-w-outline'"
                                :label="ctrans('Repair')"
                                size="xxs"
                                icon="fal fa-tools"
                            />

                            <Button
                                v-else
                                @click="() => (isOpenModal = true, selectedPortfolio = item)"
                                :label="ctrans('Open match list')"
                                size="xxs"
                                type="tertiary"
                                :style="'white-w-outline'"
                            />
                        </div>
                    </div>
				</template>


            </div> -->
		</template>

		<!-- Column: Actions 2 (Modal shopify) -->
		<template #cell(create_new)="{ item }" v-if="!disabled">
			<!-- {{ item.customer_sales_channel_platform_status }} --- {{ !item.platform_status }} -->
			<div
				v-if="item.customer_sales_channel_platform_status && !item.platform_status && !item.is_platform_draft"
				class="flex gap-x-2 items-center">
				<ButtonWithLink
					v-tooltip="
						item.is_for_sale
							? ctrans('Will create new product in :platform', {
									platform: props.platform_data.name,
								})
							: ctrans('This product line is currently not for sale')
					"
					:routeTarget="
						item.is_for_sale
							? {
									method: 'post',
									name: props.routes.single_create_new.name,
									parameters: {
										portfolio: item.id,
									},
								}
							: {}
					"
					isWithError
					icon=""
					:label="
						uploadingPortfolioIds.includes(item.id)
							? ctrans('Uploading…')
							: ctrans('Create new product')
					"
					:loading="uploadingPortfolioIds.includes(item.id)"
					size="xxs"
					type="tertiary"
					:style="'white-w-outline'"
					:bindToLink="{
						preserveScroll: true,
					}"
					@success="() => uploadingPortfolioIds.push(item.id)"
					:disabled="disableButtons(item) || uploadingPortfolioIds.includes(item.id)" />
			</div>
		</template>

		<!-- Column: Actions (fulfilment portfolios) -->
		<template #cell(actions)="{ item }" v-if="!disabled">
			<div class="mx-auto flex flex-wrap justify-center gap-2">
				<RetinaMatchStoredItemPicker
					v-if="(item as any).type === 'StoredItem'"
					:portfolioId="item.id"
					:currentItemId="(item as any).item_id"
					:currentItemData="(item as any).item_id ? { id: (item as any).item_id, reference: item.code, name: item.name, total_quantity: item.quantity_left ?? 0 } : null" />
			</div>
		</template>

		<!-- Column: Platform SKU (TikTok only) -->
		<template #cell(platform_sku)="{ item }">
			<span v-if="item.platform_sku" class="text-sm font-mono text-gray-700">{{ item.platform_sku }}</span>
			<span v-else class="text-sm text-gray-400 italic">—</span>
		</template>

		<!-- Column: Actions 3 -->
		<template #cell(delete)="{ item }" v-if="!disabled">
			<div class="flex gap-2">
				<Button
					v-if="isEbay && !disableButtons(item)"
					v-tooltip="ctrans('Edit detail of the product')"
					type="tertiary"
					:style="'white-w-outline'"
					size="xs"
					icon="fal fa-pencil"
					@click="openEditModal(item)" />
				<ModalConfirmationDelete
					:routeDelete="item.delete_portfolio"
					:title="ctrans('Remove :product from :platform?', { product: item.name, platform: props.platform_data.name })"
					:description="ctrans('The product will be unselected from this channel.')"
					isFullLoading>
					<template #default="{ changeModel }">
						<Button
							v-tooltip="
								ctrans('Unselect product. This will remove the product from :platform', {
									platform: props.platform_data.name,
								})
							"
							type="negative"
							icon="fal fa-skull"
							@click="changeModel"
							size="xs"
							:style="'white-r-outline'" />
					</template>
				</ModalConfirmationDelete>
			</div>
		</template>
	</Table>

	<!-- <pre>{{ data.data[0] }}</pre> -->

	<Modal
		:isOpen="isOpenModal"
		width="w-full max-w-2xl h-full min-h-fit"
		@close="
			() => {
				isOpenModal = false
				selectedVariant = null
				resultOfFetchPlatformProduct = []
				currentOffset = 0
				hasMore = true
			}
		">
		<div class="relative isolate">
			<div
				v-if="isLoadingSubmit || isLoadingMore"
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
				<PureInput
					v-model="querySearchPortfolios"
					@update:modelValue="() => debounceGetPortfoliosList()"
					:placeholder="ctrans('Search in :platform', { platform: platform_data.name })"
					:disabled="isLoadingFetchPlatformProduct" />
				<div
					v-if="isLoadingFetchPlatformProduct"
					class="absolute right-2 text-xl top-1/2 -translate-y-1/2">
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
					<div
						class="h-full md:h-[400px] overflow-x-clip overflow-y-scroll py-2 relative"
						style="scrollbar-width: thin; scrollbar-gutter: stable">
						<!-- Products list -->
						<div
							class="min-h-24 relative mb-4 pb-4 p-2 xborder-b xborder-indigo-300 grid grid-cols-2 gap-3 pr-2">
							<div
								v-if="isLoadingFetchPlatformProduct"
								class="text-center text-gray-500 col-span-3">
								<LoadingIcon class="ml-1" />
								{{
									ctrans("Fetching your :_storetype product list", {
										_storetype: platform_data.name,
									})
								}}
							</div>
							<template
								ref="list"
								v-else-if="resultOfFetchPlatformProduct?.length > 0">
								<div
									v-for="(item, index) in resultOfFetchPlatformProduct"
									:key="index"
									@click="
										() => {
											selectedVariant = item
										}
									"
									class="relative h-fit rounded cursor-pointer p-2 flex flex-col md:flex-row gap-x-2 border"
									:class="[
										selectedVariant?.id === item.id
											? 'bg-green-100 border-green-400'
											: '',
									]">
									<Transition name="slide-to-right">
										<FontAwesomeIcon
											v-if="selectedVariant?.id === item.id"
											icon="fas fa-check-circle"
											class="-top-2 -right-2 absolute text-green-500"
											fixed-width
											aria-hidden="true" />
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
												<div
													v-tooltip="ctrans('Name')"
													class="w-fit font-semibold leading-none mb-1">
													{{ item.name || "no name" }}
												</div>
												<div
													v-if="!item.no_code"
													v-tooltip="ctrans('Code')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.code || "no code" }}
												</div>
												<div
													v-if="item.reference"
													v-tooltip="ctrans('Reference')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.reference || "no reference" }}
												</div>
												<div
													v-if="item.gross_weight"
													v-tooltip="ctrans('Weight')"
													class="w-fit text-xs text-gray-400 italic">
													{{ item.gross_weight }}
												</div>
											</div>
											<div
												v-if="!item.no_price && item.price"
												xclick="() => selectProduct(item)"
												v-tooltip="ctrans('Price')"
												class="w-fit text-xs text-gray-x500">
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
								<div
									ref="sentinel"
									class="col-span-2 justify-items-center flex mx-auto">
									<LoadingIcon v-if="hasMore" />
								</div>
								<div
									v-if="!hasMore"
									class="col-span-2 text-center">
									{{ isCatalogueLoading ? ctrans("Still loading your store's products. Try again in a minute.") : ctrans("You've reached the end of item list") }}
								</div>
							</template>
							<div v-else class="text-center text-gray-500 col-span-3">
								{{ isCatalogueLoading ? ctrans("Still loading your store's products. Try again in a minute.") : ctrans("No products found") }}
							</div>
						</div>
					</div>
					<div class="mt-4">
						<Button
							@click="() => onSubmitVariant()"
							:disabled="!selectedVariant?.id"
							v-tooltip="
								!selectedVariant?.id
									? ctrans('Select at least one product on your platform')
									: ''
							"
							:label="
								ctrans('Link :_productcode to selected item on your platform', {
									_productcode: selectedPortfolio?.code ?? 'it',
								})
							"
							type="primary"
							full
							xicon="fas fa-plus"
							:loading="isLoadingSubmit" />
					</div>
				</div>
			</div>
		</div>
	</Modal>

	<Modal
		:isOpen="isOpenModalEditProduct"
		width="w-full max-w-2xl h-full"
		closeButton
		@close="isOpenModalEditProduct = false">
		<div class="max-h-[570px] flex flex-col">
			<div class="text-xl font-semibold text-center">
				{{ ctrans("Edit Product") }}
			</div>
			<div class="flex-1 min-h-0 overflow-auto">

			<div class="mb-3">
				<label for="edit-product-title" class="block text-sm font-semibold">{{
					ctrans("Title")
				}}</label>
				<InputText
					v-model="selectedEditProduct.name"
					fluid
					inputId="edit-product-title"
					size="small"
					:disabled="isLoadingSubmitErrorTitle" />
			</div>

			<div v-if="customerSalesChannel?.do_not_update_prices" class="mb-3 text-sm text-gray-500">
				{{ ctrans("This channel does not follow our prices: you manage prices directly on eBay. The title is still updated there when you save, the description is not.") }}
			</div>
			<div v-else class="mb-3">
				<label class="block text-sm font-semibold">
					{{ ctrans("Price Mapping") }}
					<FontAwesomeIcon
						:icon="['fal', 'info-circle']"
						class="text-gray-400 cursor-help"
						v-tooltip="ctrans('Your eBay price is set relative to the base price (RRP): a percentage or an amount, up or down. When the base price changes, your eBay price follows this rule.')" fixed-width />
				</label>
				<div class="flex flex-row flex-wrap items-center gap-2">
					<Button
						:key="'mode-percent-' + selectedEditProduct.pricing_type"
						:label="ctrans('± % over live RRP')"
						size="xs"
						:type="selectedEditProduct.pricing_type === 'percent' ? 'primary' : 'tertiary'"
						:style="selectedEditProduct.pricing_type === 'percent' ? undefined : 'white-w-outline'"
						@click="switchPricingMode('percent')" />
					<Button
						:key="'mode-fixed-' + selectedEditProduct.pricing_type"
						:label="ctrans('± :currency over live RRP', { currency: layout?.iris?.currency?.symbol || layout?.iris?.currency?.code || '£' })"
						size="xs"
						:type="selectedEditProduct.pricing_type === 'fixed' ? 'primary' : 'tertiary'"
						:style="selectedEditProduct.pricing_type === 'fixed' ? undefined : 'white-w-outline'"
						@click="switchPricingMode('fixed')" />
					<Button
						:key="'mode-notfollow-' + selectedEditProduct.pricing_type"
						:label="ctrans('Not follow')"
						size="xs"
						:type="selectedEditProduct.pricing_type === 'not_follow' ? 'primary' : 'tertiary'"
						:style="selectedEditProduct.pricing_type === 'not_follow' ? undefined : 'white-w-outline'"
						@click="switchPricingMode('not_follow')" />
				</div>
				<div v-if="selectedEditProduct.pricing_type !== 'not_follow'" class="mt-3 min-h-[56px] flex flex-row items-center gap-4">
					<InputNumber
						@update:modelValue="(value) => selectedEditProduct.pricing_value = value"
						@input="(event) => selectedEditProduct.pricing_value = event.value"
						highlightOnFocus
						:modelValue="selectedEditProduct?.pricing_value"
						:inputClass="'xxs w-[100px]'"
						:min="-100"
						:max="900"
						:minFractionDigits="0"
						:maxFractionDigits="2"
						:allowEmpty="false"
						:suffix="selectedEditProduct.pricing_type === 'percent' ? '%' : undefined"
						:prefix="selectedEditProduct.pricing_type === 'fixed' ? (layout?.iris?.currency?.symbol || layout?.iris?.currency?.code || '£') : (selectedEditProduct.pricing_value > 0 ? '+' : undefined)"
						size="small" />
					<div class="flex flex-row items-center gap-3 whitespace-nowrap">
						<div>
							<div class="text-[10px] uppercase tracking-wide text-gray-400">{{ ctrans("Live RRP") }}</div>
							<div class="text-base text-gray-500">{{ locale.currencyFormat(layout?.iris?.currency?.code, selectedEditProduct?.product_rrp || 0) }}</div>
						</div>
						<div class="text-gray-400">→</div>
						<div>
							<div class="text-[10px] uppercase tracking-wide" :class="editProductPriceColor">{{ ctrans("Your eBay price") }}</div>
							<div class="text-base font-semibold" :class="editProductPriceColor">{{ locale.currencyFormat(layout?.iris?.currency?.code, editProductComputedPrice) }}</div>
						</div>
					</div>
				</div>
				<div v-else class="mt-3 min-h-[56px] flex items-center text-sm text-gray-500">
					{{ ctrans("This product's eBay price stays as it is. We will not update it, even when the RRP changes.") }}
				</div>
				<div v-if="isEditProductPriceInvalid && !editsDraftOwnPrice" class="mt-1 text-sm text-red-600">
					{{ ctrans("This adjustment takes the price to zero or below. Your eBay price must be greater than zero.") }}
				</div>
			</div>

			<div v-if="editsDraftOwnPrice" class="mb-3">
				<label for="edit-product-price" class="block text-sm font-semibold">{{ ctrans("Draft price") }}</label>
				<InputNumber
					v-model="selectedEditProduct.price"
					inputId="edit-product-price"
					mode="currency"
					:currency="layout?.iris?.currency?.code || 'GBP'"
					:min="0"
					:minFractionDigits="2"
					:maxFractionDigits="2"
					size="small" />
				<div class="mt-1 text-sm text-gray-500">
					{{ ctrans("Drafts do not show in eBay Seller Hub, so set the price here. It is sent to eBay when you publish; after that you manage it on eBay.") }}
				</div>
			</div>

			<!--            <div v-if="platform_data.type === 'ebay'">
                <div class="mb-3" v-for="(aspect, key) in selectedEditProduct.portfolio_data?.product?.aspects">
                    <label :for="'edit-product-'+key" class="block text-sm font-semibold">{{ ctrans(key) }}</label>
                    <InputText
                        type="text"
                        :modelValue="aspect?.[0]"
                        @update:modelValue="(value) => set(selectedEditProduct, ['new_name'], value)"
                        fluid
                        :inputId="'edit-product-'+key"
                        size="small"
                        :disabled="isLoadingSubmitErrorTitle"
                    />
                </div>
            </div>-->
			<div class="mb-3">
				<label for="edit-product-description" class="block text-sm font-semibold">{{
					ctrans("Description")
				}}</label>
				<div v-if="isEditProductOnEbay" class="mb-1 text-sm text-gray-500">
					{{ ctrans("Used only when the product is created on eBay. We never change the description of a product already on eBay: once it is published, edit it on eBay.") }}
				</div>
				<Editor2
					v-model="selectedEditProduct.description"
					class="w-full"
					:placeholder="ctrans('Enter text')"
					:toggle="[
						'heading1',
						'heading2',
						'heading3',
						'fontSize',
						'bold',
						'italic',
						'underline',
						'bulletList',
						'query',
						'fontFamily',
						'orderedList',
						'blockquote',
						'divider',
						'alignLeft',
						'alignRight',
						'link',
						'alignCenter',
						'undo',
						'redo',
						'highlight',
						'color',
						'clear',
						'video',
						'table',
					]">
					<template #editor-content="{ editor }">
						<div
							class="editor-wrapper border border-gray-300 rounded-lg px-3 py-2 shadow-sm focus-within:border-gray-400">
							<EditorContent :editor="editor" class="focus:outline-none" />
						</div>
					</template>
				</Editor2>
			</div>
			</div>
			<div v-if="!isEditProductOnEbay" class="mt-3 text-sm text-gray-500 flex-shrink-0">
				{{ ctrans("This product is not on eBay yet. Save keeps your changes in My Products; press Create new product to list it on eBay.") }}
			</div>
			<div class="mt-3 pt-3 border-t border-gray-200 flex gap-2 flex-shrink-0">
				<template v-if="isEditProductOnEbay">
					<Button
						type="tertiary"
						:style="'white-w-outline'"
						@click="() => submitUpdateAndUploadProduct(selectedEditProduct, 'draft')"
						:label="ctrans('Save as Draft')"
						full
						:disabled="isEditProductPriceInvalid"
						:loading="isLoadingSubmitErrorTitle" />
					<Button
						@click="() => submitUpdateAndUploadProduct(selectedEditProduct, 'publish')"
						:label="ctrans('Save & Publish')"
						full
						:disabled="isEditProductPriceInvalid"
						:loading="isLoadingSubmitErrorTitle" />
				</template>
				<Button
					v-else
					@click="() => submitUpdateAndUploadProduct(selectedEditProduct, 'draft')"
					:label="ctrans('Save')"
					full
					:disabled="isEditProductPriceInvalid"
					:loading="isLoadingSubmitErrorTitle" />
			</div>
		</div>
	</Modal>
</template>
