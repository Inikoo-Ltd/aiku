<script setup lang="ts">
import SupplierProductsShowcaseBox from "@/Components/SupplyChain/SupplierProductsShowcaseBox.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@common/Components/Image.vue"
import PreviewableImage from "@/Components/Utils/PreviewableImage.vue"
import Message from "@/Components/Pure/Message.vue"
import ProductCategoryCard from "@/Components/ProductCategoryCard.vue"
import { ref, computed, inject } from "vue"
import { faTrash as falTrash, faEdit, faExternalLink, faPuzzlePiece, faShieldAlt, faInfoCircle, faChevronDown, faChevronUp, faBox, faVideo} from "@fal"
import { faCircle, faPlay, faTrash, faPlus, faBarcode, faCheckCircle, faTimesCircle } from "@fas"
import { faExternalLink as farExternalLink } from "@far"
import { ctrans } from "@/Composables/useTrans"
import { useProductAvailabilityLive } from "@/Composables/useProductAvailabilityLive"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { routeType } from "@/types/route"
import { Images } from "@/types/Images"
import ImageProducts from "@/Components/Product/ImageProducts.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import ProductSummary from "@/Components/Product/ProductSummary.vue"
import SummaryCard from "@/Components/Goods/SummaryCard.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import ReviewContent from "@/Components/ReviewContent.vue"
import AttachmentCard from "@/Components/AttachmentCard.vue"
import ProductPriceGrp from "@/Components/Product/ProductPriceGrp.vue"
import { ProductResource } from "@/types/Iris/Products"
import { Image as ImageTS } from "@/types/Image"
import ProductUnitLabel from "@/Components/Utils/Label/ProductUnitLabel.vue"
import { Link, router } from "@inertiajs/vue3"
import FractionDisplay from "@/Components/DataDisplay/FractionDisplay.vue"
import Modal from "@/Components/Utils/Modal.vue"
import LabelSKU from '@/Components/Utils/Product/LabelSKU.vue'
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue'
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue'
import SearchInWebsiteAvailabilityChecklist from '@/Components/Utils/SearchInWebsiteAvailabilityChecklist.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import ProductCompleteness, { type ProductCompletenessData } from "@/Components/Catalogue/ProductCompleteness.vue"
import AromaPricingCards, { type AromaMaterialCost, type AromaPartnerPricing } from "@/Components/Masters/AromaPricingCards.vue"
import { faBalanceScale } from "@fal"

const locale = inject('locale', aikuLocaleStructure)

const aromaMargin = (price: number | null, cost: number | null | undefined): string => {
	if (!price || cost === null || cost === undefined) {
		return ''
	}

	return Math.round(((price - cost) / price) * 100) + '%'
}


library.add(faCircle, faTrash, falTrash, faEdit, faExternalLink, faPlay, faPlus, faBarcode, faPuzzlePiece, faShieldAlt, faInfoCircle, faChevronDown, faChevronUp, faBox, faVideo)

const props = defineProps<{
	data: {
		stockImagesRoute: routeType
		uploadImageRoute: routeType
		attachImageRoute: routeType
		deleteImageRoute: routeType
		imagesUploadedRoutes: routeType
		webpage_url: string
		attachment_box?: {}
		translation_box: {
			title: string
			languages: Record<string, string>
			save_route: routeType
		}
		product: {
			data: ProductResource
		}
		aromaPricing?: {
			majorCurrencies: string[]
			pricingCosts: Record<string, number | null> | null
			partnerPricing: AromaPartnerPricing | null
			materialCost: AromaMaterialCost | null
			competitors: {
				to_review: number
				prices: { competitor_slug: string, competitor: string, price: number | null, difference: number | null, currency_code: string }[]
			} | null
			editPricingRoute: routeType | null
			competitorsRoute: routeType
			product: { currency_code: string, price: number | null, rrp: number | null, units: number }
		} | null
        is_external: boolean
        is_dropship?: boolean
        completeness?: ProductCompletenessData | null
		stats: {
			amount: number | null
			amount_ly: number | null
			name: string
			percentage: number | null
		}[] | null
		org_stocks: {
			id: number
			code: string
			quantity: string | null
			quantity_available: string | null
		}[]
		stock_locations?: {
			location_code: string
			warehouse_code: string
			org_stock_code: string
			quantity: number
		}[]
		stock_by_warehouse?: {
			name: string
			is_home: boolean
			quantity: number | null
			safety_margin: number
		}[]
		incoming_stock?: {
			type: string
			reference: string
			org_stock_code: string
			state_label: string
			quantity: number
			eta: string | null
			is_estimate: boolean
		}[]
		brands: {}[]
		tags: {}[]
		gpsr: {
			acute_toxicity: boolean
			corrosive: boolean
			eu_responsible: string | null
			explosive: boolean
			flammable: boolean
			gas_under_pressure: boolean
			gpsr_class_category_danger: string | null
			hazard_environment: boolean
			health_hazard: boolean | null
			how_to_use: string
			manufacturer: null | string
			oxidising: boolean
			product_languages: string | null
			warnings: string | null
		}
		availability_status?: {
			from_master: boolean
			from_trade_unit: boolean
			is_for_sale: boolean
			product_state: string
			product_state_icon: []
			parentLink?: []
		}
		images: any
		main_image: ImageTS
		supplier_products?: InstanceType<typeof SupplierProductsShowcaseBox>["$props"]["supplierProducts"]
	}
	tab?: string
	handleTabUpdate?: Function
	salesData?: object
	salesAnalysisTeaser?: object
	showSalesAnalysis?: boolean
}>()




const missingDescriptions = computed(() => {
	const product = props.data.product?.data

	return [
		!product?.description && ctrans("Description is missing"),
		!product?.description_extra && ctrans("Extra description is missing"),
	].filter((text): text is string => !!text)
})

const showLocations = ref(false)

const partsOutOfStock = computed(() =>
	(props.data.org_stocks ?? []).filter((part) => Number(part.quantity_available ?? 0) < Number(part.quantity ?? 1))
)

const shelfQuantity = computed(() => {
	const quantities = (props.data.org_stocks ?? [])
		.filter((part) => Number(part.quantity) > 0)
		.map((part) => Math.floor(Number(part.quantity_available ?? 0) / Number(part.quantity)))

	return quantities.length ? Math.max(0, Math.min(...quantities)) : 0
})

const { pendingProductIds } = useProductAvailabilityLive((update) => {
	const product = props.data?.product?.data
	if (product && product.id === update.product_id) {
		Object.assign(product, { stock: update.available_quantity, is_on_demand: update.is_on_demand })
	}
})

const stockStatus = computed(() => {
	const product = props.data?.product?.data

	if (product?.state === 'discontinued') {
		return { isAvailable: false, label: ctrans("Discontinued"), detail: null }
	}

	if (product?.is_on_demand) {
		if (!props.data?.availability_status?.is_for_sale) {
			return { isAvailable: false, label: ctrans("Not for sale"), detail: ctrans("Made on demand") }
		}

		return {
			isAvailable: true,
			label: ctrans("Always available"),
			detail: ctrans(":quantity on the shelf, made on demand", { quantity: locale.number(shelfQuantity.value) }),
		}
	}

	if (product?.stock > 0) {
		return { isAvailable: true, label: ctrans("In stock"), detail: `${locale.number(product.stock)} ${ctrans("available")}` }
	}

	return { isAvailable: false, label: ctrans("Out Of Stock"), detail: null }
})

const editIsForSale = () => {
	let url = route('grp.org.shops.show.catalogue.products.all_products.edit', {
			...route().params,
			section: 4
	});
	if(props.data.availability_status?.from_master && props.data.availability_status?.parentLink){
		url = route(props.data.availability_status?.parentLink['url'], {
			...props.data.availability_status?.parentLink['params'],
			section: 6
		});
	}
	if(props.data.availability_status?.from_trade_unit && props.data.availability_status?.parentLink){
		url = route(props.data.availability_status?.parentLink['url'], {
			...props.data.availability_status?.parentLink['params'],
			section: 8
		});
	}

    router.visit(url)
}

const getTooltips = () => {
	let tooltipText = props.data.availability_status?.is_for_sale ? ctrans('Product is currently for sale and available to be purchased') : ctrans('Product is currently not for sale and unavailable to be purchased')

	if(props.data.availability_status?.from_master || props.data.availability_status?.parentLink){
		tooltipText = props.data.availability_status?.from_master ? ctrans('This product For Sale status has been modified from the Master Product level') : ctrans('This product For Sale status has been modified from the Trade Unit level')
	}

	return tooltipText;
}

</script>

<template>
	<div v-if="data.completeness && data.webpage_url" class="w-full border border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] px-4 py-3 shadow-sm">
		<div class="flex items-center gap-2 text-sm text-[var(--app-accent-strong)]">
			<FontAwesomeIcon :icon="farExternalLink" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
			<a :href="data.webpage_url" target="_blank" rel="noopener noreferrer" class="break-all font-medium transition-colors duration-200 hover:text-[var(--app-accent-deep)] hover:underline">
				{{ data.webpage_url }}
			</a>
		</div>
	</div>

	<div v-if="data.completeness" class="mx-3 mt-4 space-y-4 lg:ml-5">
		<Message v-if="missingDescriptions.length" severity="error" closable>
			<template #icon>
				<FontAwesomeIcon :icon="faInfoCircle" fixed-width aria-hidden="true" />
			</template>
			<div class="ml-2">
				<div class="flex flex-wrap gap-2">
					<span v-for="missingDescription in missingDescriptions" :key="missingDescription">{{ missingDescription }}.</span>
				</div>
				{{ ctrans("Please") }}
				<Link :href="route(data.completeness.setting_route.name, data.completeness.setting_route.parameters)" class="font-bold underline">
					{{ ctrans("add missing description fields") }}
				</Link>.
			</div>
		</Message>

		<ProductCompleteness :completeness="data.completeness" />
	</div>

	<div class="w-full px-4 py-3 mb-3 shadow-sm grid grid-cols-2">
		<div class="text-xl font-semibold text-gray-800 whitespace-pre-wrap justify-self-start">
			<!-- Units box -->
			<ProductUnitLabel
				v-if="data.product?.data?.units"
				:units="data.product?.data?.units"
				:unit="data.product?.data?.unit"
				class="mr-2"
			/>

			<!-- Product name -->
			<span class="align-middle">
				{{ data.product.data.name }}
			</span>
		</div>

		<div v-if="data.availability_status" class="text-md text-gray-800 whitespace-pre-wrap justify-self-end self-center flex gap-y-2 flex-wrap justify-end">
			<LabelSKU
				v-if="data.product.data.picking_factor"
				:product="data.product.data"
				:trade_units="data.product.data.picking_factor"
				xrouteFunction="tradeUnitRoute"
				keyPicking="picking_factor"
                :hideUnit="data.is_external"
			>
				<template #col_code="{ data }">
					{{ data.org_stock_code }}
				</template>

				<template #col_name="{ data }">
					<p>{{ data.org_stock_name }} <span class="text-orange-500">{{ ctrans('Units/SKO')}}:{{ data.units_per_sku }}</span></p>
				</template>
			</LabelSKU>

			<span
				class="border border-solid hover:opacity-80 py-1 px-3 rounded-md hover:cursor-help"
				:class="data.availability_status.product_state_icon['class'].replace('text', 'border').replace('500', '300')">
                <span class="opacity-50"> {{ctrans('Procurement')}}:</span>	 {{ data.availability_status.product_state}}
				<FontAwesomeIcon :icon="data.availability_status.product_state_icon['icon']" :class="data.availability_status.product_state_icon['class']" fixed-width/>
			</span>

			<span
                v-if="data.product.data.state!='discontinued' && !data.is_external  "
				v-tooltip="getTooltips()"
				class="border border-solid hover:opacity-80 py-1 px-3 rounded-md hover:cursor-pointer mx-2"
				v-on:click="editIsForSale"
				:class="data.availability_status.is_for_sale ? 'border-green-500' : 'border-red-500'"
			>
			{{ data.availability_status.is_for_sale ? ctrans('For Sale') : ctrans('Not For Sale') }}
				<FontAwesomeIcon :icon="data.availability_status.is_for_sale ? faCheckCircle : faTimesCircle" :class="data.availability_status.is_for_sale ? 'text-green-500' : 'text-red-500'" fixed-width/>
				<FontAwesomeIcon
					v-if="data.availability_status?.from_master"
					icon="fab fa-octopus-deploy"
					:class="'ms-1'"
					color="#4B0082" fixed-width
				/>
				<FontAwesomeIcon
					v-if="data.availability_status?.from_trade_unit"
					icon="fal fa-atom"
					:class="'ms-1'" fixed-width
				/>
			</span>
		</div>
	</div>

	<!-- Content area 8/12, right sidebar (prices, analytics) 4/12 but never under 385px;
	     the image sits beside the summary only when there is room -->
	<div class="grid grid-cols-1 gap-4 mx-3 mt-2 lg:mr-0 lg:ml-5 lg:grid-cols-[minmax(0,8fr)_minmax(385px,4fr)]">
		<!-- Content: image + summary. The image column has its own cap; the summary takes the rest -->
		<div class="flex min-w-0 flex-col gap-4 xl:flex-row xl:gap-8">
			<div class="shrink-0 space-y-4 xl:w-96 2xl:w-[550px]" v-if="data?.product?.data?.picking_factor?.length">
				<!-- Product Tags -->

				<!-- Image Preview & Thumbnails -->
				<ProductCategoryCard subtle :data="data.product.data">
					<template v-if="props.data?.main_image?.webp" #image>
						<PreviewableImage :src="props.data?.main_image.webp" :alt="props?.data?.product?.data?.name"
							class="block w-full" imageClass="w-full aspect-square object-contain" />
					</template>
				</ProductCategoryCard>
			</div>

			<!-- Product Summary -->
			<div class="min-w-0 flex-1">
				<SummaryCard>
					<ProductSummary
						:noTradeUnit="!data?.product?.data?.picking_factor?.length"
						:data="{...data.product.data, tags: data.tags, brands: data.brands}"
						:properties="data.properties"
						:parts="data.org_stocks"
						:public-attachment="data.attachment_box.public"
						:gpsr="data.gpsr"
						:attachments="data.attachment_box"
						:labelInfo="data.label_info"
					/>
				</SummaryCard>
			</div>
		</div>

		<div class="min-w-0 h-fit mx-4">
			<div v-if="data.aromaPricing" class="mb-4 grid justify-items-end gap-2 px-2">
				<AromaPricingCards :data="data.aromaPricing" :majorCodes="data.aromaPricing.majorCurrencies">
					<template #prices>
						<div class="w-full rounded-md border border-solid border-gray-300 px-3 py-1.5">
							<div class="flex items-start justify-between gap-3">
								<span class="pt-0.5 text-xs font-semibold text-gray-500">{{ ctrans('Price / Outer') }}</span>
								<span class="flex items-baseline gap-x-2 tabular-nums text-sm font-medium text-gray-700">
									<span class="text-xs font-normal text-gray-400" v-tooltip="ctrans('Margin vs effective cost')">{{ aromaMargin(data.aromaPricing.product.price, data.aromaPricing.pricingCosts?.[data.aromaPricing.product.currency_code]) }}</span>
									<span>{{ data.aromaPricing.product.price !== null ? locale.currencyFormat(data.aromaPricing.product.currency_code, data.aromaPricing.product.price) : '-' }}</span>
								</span>
							</div>
						</div>
						<div class="w-full rounded-md border border-solid border-gray-300 px-3 py-1.5">
							<div class="flex items-start justify-between gap-3">
								<span class="pt-0.5 text-xs font-semibold text-gray-500">{{ ctrans('RRP / Unit') }}</span>
								<span class="flex items-baseline gap-x-2 tabular-nums text-sm font-medium text-gray-700">
									<span class="text-xs font-normal text-gray-400" v-tooltip="ctrans('Retail margin vs price')">{{ aromaMargin(data.aromaPricing.product.rrp, data.aromaPricing.product.price) }}</span>
									<span>{{ data.aromaPricing.product.rrp !== null ? locale.currencyFormat(data.aromaPricing.product.currency_code, data.aromaPricing.product.rrp / (data.aromaPricing.product.units || 1)) : '-' }}</span>
								</span>
							</div>
						</div>
					</template>
					<template #after>
						<div v-if="data.aromaPricing.competitors" class="w-full rounded-md border border-solid border-gray-300 px-3 py-1.5">
							<div class="flex items-center justify-between gap-3 text-xs font-semibold text-gray-500">
								<span class="flex min-w-0 items-center gap-2">
									<FontAwesomeIcon :icon="faBalanceScale" fixed-width />
									<span class="truncate">{{ ctrans('Competitors / Unit') }}</span>
								</span>
								<Link :href="route(data.aromaPricing.competitorsRoute.name, data.aromaPricing.competitorsRoute.parameters)" class="whitespace-nowrap font-normal text-gray-400 hover:text-gray-600">
									<span v-if="data.aromaPricing.competitors.to_review" class="mr-1 text-amber-600">{{ ctrans(':count to review', { count: data.aromaPricing.competitors.to_review }) }}</span>
									{{ ctrans('See all') }}
								</Link>
							</div>
							<div v-if="data.aromaPricing.competitors.prices.length" class="mt-1 grid grid-cols-[minmax(0,1fr)_auto_auto] items-baseline gap-x-2 gap-y-0.5 tabular-nums text-sm">
								<template v-for="(competitor, index) in data.aromaPricing.competitors.prices" :key="index">
									<Link :href="route('grp.masters.competitors.show', { competitor: competitor.competitor_slug })" class="truncate text-gray-600 hover:underline">{{ competitor.competitor }}</Link>
									<span class="text-right text-xs" :class="(competitor.difference ?? 0) < 0 ? 'text-red-500' : 'text-green-600'">
										<template v-if="competitor.difference !== null">{{ competitor.difference > 0 ? '+' : '' }}{{ competitor.difference }}%</template>
									</span>
									<span class="text-right font-medium text-gray-700">{{ competitor.price === null ? '' : locale.currencyFormat(competitor.currency_code, competitor.price) }}</span>
								</template>
							</div>
							<div v-else class="mt-1 text-xs text-gray-400">{{ ctrans('No confirmed competitor prices yet') }}</div>
						</div>
					</template>
				</AromaPricingCards>
			</div>
			<div class="mb-4 flex items-center gap-3 px-2">
				<span class="relative flex h-3 w-3 shrink-0">
					<span class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-60"
						:class="stockStatus.isAvailable ? 'bg-green-400' : 'bg-red-400'" />
					<span class="relative inline-flex h-3 w-3 rounded-full"
						:class="stockStatus.isAvailable ? 'bg-green-500' : 'bg-red-500'" />
				</span>
				<span class="flex flex-wrap items-baseline gap-x-2">
					<span class="text-xl font-semibold text-gray-800">{{ stockStatus.label }}</span>
					<span v-if="stockStatus.detail" class="text-sm tabular-nums text-gray-500">{{ stockStatus.detail }}</span>
					<LoadingIcon v-if="pendingProductIds.has(data.product?.data?.id)" v-tooltip="ctrans('Recalculating availability')" class="text-sm text-gray-400" />
				</span>
			</div>

			<div v-if="!(data?.product?.data?.stock > 0) && partsOutOfStock.length" class="mb-4 mx-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2">
				<div class="text-xs font-semibold uppercase tracking-wide text-red-700 mb-1">{{ ctrans("Not enough stock of") }}</div>
				<table class="w-full text-sm">
					<tr v-for="part in partsOutOfStock" :key="part.id" class="border-b border-red-100 last:border-0">
						<td class="py-1 font-medium text-red-600">{{ part.code }}</td>
						<td class="py-1 text-right tabular-nums text-red-600">{{ locale.number(Number(part.quantity_available ?? 0)) }}</td>
					</tr>
				</table>
			</div>

			<!-- Section: Warehouses it sells from -->
			<div v-if="data.stock_by_warehouse?.length" class="mb-4 px-2">
				<div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1" v-tooltip="ctrans('An order line ships whole from one warehouse, so the available figure is the best of these, never their sum')">{{ ctrans("Sells from") }}</div>
				<table class="w-full text-sm">
					<tr v-for="warehouse in data.stock_by_warehouse" :key="warehouse.name" class="border-b border-gray-100 last:border-0">
						<td class="py-1 font-medium">{{ warehouse.name }}</td>
						<td class="py-1 text-gray-500">{{ warehouse.is_home ? ctrans("Home") : (warehouse.safety_margin ? ctrans("after keeping :margin back", { margin: locale.number(warehouse.safety_margin) }) : "") }}</td>
						<td v-if="warehouse.quantity === null" class="py-1 text-right text-gray-400" v-tooltip="warehouse.is_home ? ctrans('Not counted yet') : ctrans('This warehouse has no same pack of this product to ship')">—</td>
						<td v-else class="py-1 text-right tabular-nums">{{ locale.number(warehouse.quantity) }}</td>
					</tr>
				</table>
			</div>

			<!-- Section: Where the stock sits -->
			<div v-if="data.stock_locations?.length" class="mb-4 px-2">
				<button type="button" @click="showLocations = !showLocations" class="flex w-full items-center gap-1 text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1 hover:text-gray-700">
					{{ ctrans("Locations") }} ({{ data.stock_locations.length }})
					<FontAwesomeIcon :icon="faChevronDown" class="ml-auto transition-transform" :class="{ 'rotate-180': showLocations }" fixed-width />
				</button>
				<table v-if="showLocations" class="w-full text-sm">
					<tr v-for="location in data.stock_locations" :key="location.location_code + location.org_stock_code" class="border-b border-gray-100 last:border-0">
						<td class="py-1 font-medium">{{ location.location_code }}</td>
						<td class="py-1 text-gray-500">{{ location.org_stock_code }}</td>
						<td class="py-1 text-right tabular-nums">{{ locale.number(location.quantity) }}</td>
					</tr>
				</table>
			</div>

			<!-- Section: On its way -->
			<div class="mb-4 px-2">
				<div class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">{{ ctrans("On its way") }}</div>
				<table class="w-full text-sm">
					<tr v-for="incoming in data.incoming_stock" :key="incoming.type + incoming.reference + incoming.org_stock_code + incoming.state_label" class="border-b border-gray-100 last:border-0">
						<td class="py-1 font-medium" v-tooltip="{ purchase_order: ctrans('Purchase order'), stock_delivery: ctrans('Stock delivery') }[incoming.type] ?? ctrans('Partner request')">{{ incoming.reference }}</td>
						<td class="py-1 text-gray-500">{{ incoming.state_label }}</td>
						<td class="py-1 text-right tabular-nums">{{ locale.number(incoming.quantity) }}</td>
						<td class="py-1 text-right text-gray-500 whitespace-nowrap" v-tooltip="incoming.is_estimate ? ctrans('Estimated from how far it got and past lead times') : undefined">{{ incoming.eta ? (incoming.is_estimate ? "~ " : "") + useFormatTime(incoming.eta, { formatTime: "mdy" }) : "—" }}</td>
					</tr>
				</table>
				<div v-if="!data.incoming_stock?.length" class="text-sm text-gray-500">{{ ctrans("Nothing on order") }}</div>
			</div>

			<!-- Section: Price -->
			<ProductPriceGrp :product="data?.product?.data" :currency_code="data.product.data?.currency_code" :perOuter="data.is_dropship" />

			<SalesAnalysisTeaser v-if="showSalesAnalysis" :teaser="salesAnalysisTeaser" class="mb-4" />

			<!-- Sales Analytics Compact -->
			<div v-if="salesData && !(data?.product?.data?.state == 'in_process')">
				<SalesAnalyticsCompact :salesData="salesData" />
			</div>

			<!-- Internal Search Availability Checklist -->
			<div v-if="data.search_in_website_availability" class="mt-4 border-t border-gray-200 pt-4 px-2">
				<SearchInWebsiteAvailabilityChecklist :availability="data.search_in_website_availability" />
			</div>

			<SupplierProductsShowcaseBox v-if="data.supplier_products?.length" discreet :supplierProducts="data.supplier_products" class="mt-4 px-2" />
		</div>

	</div>
</template>

<style scoped>
/* Add custom styles if needed for better text readability */
.whitespace-pre-wrap {
	white-space: pre-wrap;
	word-wrap: break-word;
}

/* Remove all padding from accordion */
:deep(.p-accordion) {
	padding: 0;
}

:deep(.p-accordion-panel) {
	border: none;
}

:deep(.p-accordionheader) {
	padding: 10px 0;
	background: theme('backgroundColor.slate.50');
	border-radius: 0.5rem;
	border: none;
	background-color: var(--tone-canvas, #ffffff);
}

:deep(.p-accordionheader:hover) {
	background: theme('backgroundColor.slate.200');
}

:deep(.p-accordioncontent-content) {
	padding: 0 !important;
	border: none;
}

:deep(.p-accordionheader-text) {
	padding: 0.75rem 1rem;
	width: 100%;
}
</style>
