<script setup lang="ts">

import SupplierProductsShowcaseBox from "@/Components/SupplyChain/SupplierProductsShowcaseBox.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { computed, defineAsyncComponent, inject, ref, useTemplateRef } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
	faTrash as falTrash,
	faEdit,
	faExternalLink,
	faPuzzlePiece,
	faShieldAlt,
	faInfoCircle,
	faChevronDown,
	faLock,
	faChevronUp,
	faBox,
	faVideo,
	faTimesCircle,
	faCheckCircle,
	faBalanceScale
} from "@fal"
import { faCircle, faPlay, faTrash, faPlus, faBarcode, faThumbtack } from "@fas"
import { faStarfighter, faStarshipFreighter } from "@far"
import ImagePrime from "primevue/image"
import ProductCategoryCard from "@/Components/ProductCategoryCard.vue"
import SummaryCard from "@/Components/Goods/SummaryCard.vue"
import { routeType } from "@/types/route"
import { ProductResource } from "@/types/Iris/Products"
import { Image as ImageTS } from "@/types/Image"
import ProductUnitLabel from "@/Components/Utils/Label/ProductUnitLabel.vue"
import TradeUnitMasterProductSummary from "@/Components/Goods/TradeUnitMasterProductSummary.vue"
import AttachmentCard from "@/Components/AttachmentCard.vue"
import { ctrans } from "@/Composables/useTrans"
import Modal from "@/Components/Utils/Modal.vue"
import Popover from "primevue/popover"
import { Link, router } from "@inertiajs/vue3"
import axios from "axios"
import { useLayoutStore } from "@/Stores/layout"
import { useLocaleStore } from "@/Stores/locale"
import { provide } from "vue"
import FractionDisplay from '@/Components/DataDisplay/FractionDisplay.vue'
import SalesAnalyticsCompact from '@/Components/Product/SalesAnalyticsCompact.vue'
import SalesAnalysisTeaser from '@/Components/SalesAnalysis/SalesAnalysisTeaser.vue'
import SalesAnalysisMovers from '@/Components/SalesAnalysis/SalesAnalysisMovers.vue'
import LabelSKU from '@/Components/Utils/Product/LabelSKU.vue'
import CompositionTriangle from '@/Components/Goods/CompositionTriangle.vue'
import { faWarning } from "@fortawesome/free-solid-svg-icons"
import AromaPricingCards from "@/Components/Masters/AromaPricingCards.vue"
import EffectiveCostBreakdown, { type CostFixTask } from "@/Components/Masters/EffectiveCostBreakdown.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { createReusableTemplate, useLocalStorage } from "@vueuse/core"
import { Disclosure, DisclosureButton } from "@headlessui/vue"


library.add(
	faCircle,
	faTrash,
	falTrash,
	faEdit,
	faExternalLink,
	faPlay,
	faPlus,
	faBarcode,
	faPuzzlePiece,
	faShieldAlt,
	faInfoCircle,
	faChevronDown,
	faLock,
	faChevronUp,
	faBox,
	faVideo,
    faThumbtack
)

provide("layout", useLayoutStore())
const layout = useLayoutStore()

const props = defineProps<{
	currency: string,
	handleTabUpdate: Function
	salesData?: any
	salesAnalysisTeaser?: object
	anomalies?: {
		items: {
			issues: string[]
			ignored_issues: string[]
		}[]
	} | null
	data: {
		rebel_prices  : {},
        rebel_rrp : {}
		majorCurrencies?: string[]
		pricingCosts?: Record<string, number | null> | null
		costBreakdown?: { breakdown: any, currency_code: string, price: number | string | null, product_code: string }
		competitorActions?: {
			can_edit: boolean
			search_route: routeType
			automatic_competitors: number
			competitors: { id: number, name: string, currency_code: string, prices_by_hand: boolean, price_check_route: routeType }[]
		} | null
		editPricingRoute?: routeType | null
		materialCost?: {
			source: 'recipe' | 'stock' | 'none'
			organisation_code: string
			currency_code: string
			effective_cost: number | null
			materials_total: number
			rest: number
			materials: {
				code: string
				name: string
				quantity: number
				unit_cost: number
				cost: number
				share: number
				next_delivery: { eta: string | null, is_estimate: boolean, is_overdue: boolean, reference: string | null, supplier: string | null, quantity: number } | null
			}[]
		} | null
		partnerPricing?: {
			partner_discount: number
			sibling: {
				code: string
				master_shop: string
				currencies: { currency_code: string, is_major: boolean, price: number | null, price_margin: number | null, rrp: number | null, rrp_margin: number | null }[]
			} | null
			partners: { code: string, currency_code: string, price: number, margin: number | null, is_custom: boolean }[]
		} | null
		competitors?: {
			to_review: number
			prices: { competitor_slug: string, competitor: string, price: number | null, difference: number | null, currency_code: string }[]
		} | null
		availability_status: {
			is_for_sale: boolean
			product: {}[]
			total_product_for_sale: number
			from_trade_unit: boolean
		}
		masterProduct: {
			stockImagesRoute: routeType
			uploadImageRoute: routeType
			attachImageRoute: routeType
			deleteImageRoute: routeType
			imagesUploadedRoutes: routeType
			master_prices : any
			master_rrp : any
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
			stats: {
				amount: number | null
				amount_ly: number | null
				name: string
				percentage: number | null
			}[] | null
			trade_units: {
				brand: {}
				brand_routes: {
					index_brand: routeType
					store_brand: routeType
					update_brand: routeType
					delete_brand: routeType
					attach_brand: routeType
					detach_brand: routeType
				}
				tag_routes: {
					index_tag: routeType
					store_tag: routeType
					update_tag: routeType
					delete_tag: routeType
					attach_tag: routeType
					detach_tag: routeType
				}
				tags: {}[]
				tags_selected_id: number[]
			}[],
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
			images: any
			main_image: ImageTS
			supplier_products?: InstanceType<typeof SupplierProductsShowcaseBox>["$props"]["supplierProducts"]

		}

	}
}>()

const StaffTaskDialog = defineAsyncComponent(() => import("@/Components/Tasks/StaffTaskDialog.vue"))
const costFixTask = ref<CostFixTask | null>(null);
const isCostBreakdownOpen = ref(false)

// The composition triangle folds into one line of its numbers; whether it is open is remembered in this browser
const isCompositionOpen = useLocalStorage("master-product-composition-open", false)
const compositionNumbers = computed(() => {
	const tradeUnit = props.data?.trade_units?.[0] ?? {}
	const perOuter = Number(tradeUnit.quantity) || null
	const orgPacking = [...new Set((tradeUnit.packed_in_by_org ?? []).map((org: { packed_in: number }) => Number(org.packed_in)))]
	const perSko = (orgPacking.length === 1 && orgPacking[0]) ? orgPacking[0] : (Number(tradeUnit.packed_in) || null)
	const packs = perOuter && perSko ? perOuter / perSko : null
	return { perSko, perOuter, skoPerOuter: packs === null ? null : (Number.isInteger(packs) ? packs : packs.toFixed(2)) }
})

// HELP-5221: getting competitor prices from the product itself: search the competitors read automatically, or add one seen by hand
const CompetitorPriceCheckDialog = defineAsyncComponent(() => import("@/Components/Masters/CompetitorPriceCheckDialog.vue"))
const competitorPicker = ref()
const priceCheckCompetitor = ref<any | null>(null)
const isPriceCheckOpen = ref(false)
const isSearchingCompetitors = ref(false)
const competitorSearchMessage = ref<string | null>(null)

const toggleCompetitorPicker = (event: Event) => competitorPicker.value?.toggle(event)
const openPriceCheck = (competitor: any) => {
	competitorPicker.value?.hide()
	priceCheckCompetitor.value = competitor
	isPriceCheckOpen.value = true
}
const searchCompetitors = async () => {
	const searchRoute = props.data.competitorActions?.search_route
	if (!searchRoute) return
	isSearchingCompetitors.value = true
	try {
		const { data: result } = await axios.post(route(searchRoute.name, searchRoute.parameters))
		competitorSearchMessage.value = result.already_searching
			? ctrans('Already searching, started in the last hour')
			: ctrans('Searching :count competitors: what they find shows here to review in a few minutes', { count: result.competitors })
	} catch {
		competitorSearchMessage.value = ctrans('Could not start the search')
	} finally {
		isSearchingCompetitors.value = false
	}
}

/* const tradeUnitTags = computed(() => {
	const list = props.data?.masterProduct.trade_units ?? []
	const tags = list.flatMap(item => item.tags ?? [])
	const unique = new Map(tags.map(tag => [tag.id, tag]))
	return [...unique.values()]
}) */
const locale = inject('locale', aikuLocaleStructure)
const localeStore = useLocaleStore()

const rebelPricePopover = useTemplateRef('rebelPricePopover')
type RebelPrice = {
	id: number
	shop_id: number
	shop_code: string
	currency_code: string
	value: number | null
	currency_symbol: string
}
const rebelPriceList = computed<RebelPrice[]>(() => Object.values(props.data?.rebel_prices ?? {}))

const toggleRebelPrice = (event: Event) => {
	rebelPricePopover.value?.toggle(event)
}

const rebelRrpPopover = useTemplateRef('rebelRrpPopover')
const rebelRrpList = computed<RebelPrice[]>(() => Object.values(props.data?.rebel_rrp ?? {}))

const toggleRebelRrp = (event: Event) => {
	rebelRrpPopover.value?.toggle(event)
}

type MasterPrices = Record<string, { value: string | number | null; independent?: boolean }>

// Majors come from the master shop's price_exchanges config (same as the pricing
// table); minors the user detached from the exchange rate are shown alongside them
const majorCodes = computed<string[]>(() => props.data?.majorCurrencies ?? ['EUR', 'GBP'])

const priceEntries = (prices?: MasterPrices) =>
	Object.entries(prices ?? {})
		.filter(([, entry]) => entry?.value != null && Number(entry.value) !== 0)
		.map(([code, entry]) => ({ code, value: entry.value, independent: !!entry.independent }))

const topPrices = (prices?: MasterPrices) => {
	const entries = priceEntries(prices)
	return majorCodes.value
		.map(code => entries.find(entry => entry.code === code))
		.filter((entry): entry is { code: string; value: string | number | null; independent: boolean } => Boolean(entry))
}

const independentMinorPrices = (prices?: MasterPrices) =>
	priceEntries(prices).filter(entry => !majorCodes.value.includes(entry.code) && entry.independent)

const restPrices = (prices?: MasterPrices) =>
	priceEntries(prices).filter(entry => !majorCodes.value.includes(entry.code) && !entry.independent)

const hasPrices = (prices?: MasterPrices) => priceEntries(prices).length > 0

const [DefineMasterPriceBlock, ReuseMasterPriceBlock] = createReusableTemplate<{
	title: string
	prices?: MasterPrices
	rebelList: RebelPrice[]
	toggleRebel: (event: Event) => void
	emptyTooltip: string
	perUnits?: number
	costs?: Record<string, number | null> | null
	counterpart?: MasterPrices
	unitHint?: number
}>()

// RRP is stored per outer but displayed per unit, same as the pricing table
// HELP-5221: every price card ends with the same per-unit column, so cost, price and RRP line up for the eye
const formatPerUnit = (currencyCode: string, value: number) =>
	new Intl.NumberFormat(undefined, { style: "currency", currency: currencyCode, minimumFractionDigits: 4, maximumFractionDigits: 4 }).format(value)

const perUnitValue = (value: string | number | null, perUnits?: number, unitHint?: number) =>
	perUnits && perUnits > 0 ? Number(value) / perUnits : Number(value) / (unitHint || 1)

const formatBlockValue = (code: string, value: string | number | null, perUnits?: number) =>
	locale.currencyFormat(code, perUnits && perUnits > 0 ? Number(value) / perUnits : Number(value))

// Same margins as the pricing table: price margin vs effective cost when `costs`
// is set, retail margin vs the price record when `counterpart` is set
const blockMarginPct = (
	code: string,
	value: string | number | null,
	costs?: Record<string, number | null> | null,
	counterpart?: MasterPrices
): string | null => {
	const amount = Number(value)
	if (!amount) {
		return null
	}

	const base = costs ? (costs[code] ?? null) : Number(counterpart?.[code]?.value ?? 0) || null
	if (!base) {
		return null
	}

	return Math.round(((amount - base) / amount) * 100) + '%'
}

const tradeUnitTags = computed(() => {
	const list = props.data?.trade_units ?? []
	const tags = list.flatMap(item => item.tags ?? [])
	const unique = new Map(tags.map(tag => [tag.id, tag]))
	return [...unique.values()]
})

const tradeUnitBrands = computed(() => {
  return (props.data?.trade_units ?? [])
    .flatMap(unit => unit?.brand ?? [])
})

// Same triangle as the composition page, read-only here: anomalies make the eye cry,
// ignored ones only make it angry.
const triangleMood = computed(() => {
	const items = props.anomalies?.items ?? []
	if (items.some(item => item.issues.length)) return 'crying'
	if (items.some(item => item.ignored_issues.length)) return 'angry'
	return null
})

function productRoute(product: any, openEdit = false) {
    if (!product?.slug) return "";

    const base = "grp.org.shops.show.catalogue.products.current_products.";
    const action = openEdit ? "edit" : "show";

    return route(`${base}${action}`, {
        organisation: product.organisation.slug,
        shop: product.shop.slug,
        product: product.slug,
        ...(openEdit && { section: 4 })
    });
}

const getTooltips = () => {
	let tooltipText = props.data.availability_status.is_for_sale ? ctrans('Master product is currently for sale and available to be purchased') : ctrans('Master product is currently not for sale and unavailable to be purchased');
	if (props.data.availability_status.from_trade_unit) {
		tooltipText = ctrans('This master product For Sale status has been modified from the Trade Unit level')
	}

	return tooltipText;
}

const editRoute = () => {
	let url = route(route().current().replace(/show$/, 'edit'), {
			...route().params,
			section: 4
	});
	if(props.data.availability_status?.from_trade_unit && props.data.availability_status?.parentLink){
		url = route(props.data.availability_status?.parentLink['url'], {
			...props.data.availability_status?.parentLink['params'],
			section: 8
		});
	}

	router.visit(url);
}

const tradeUnitRoute = (tradeUnit: TradeUnit) => {
    return route(
        "grp.trade_units.units.show",
        [tradeUnit.slug])
}

const isModalProductForSale = ref(false)

</script>


<template>
	<DefineMasterPriceBlock v-slot="{ title, prices, rebelList, toggleRebel, emptyTooltip, perUnits, costs, counterpart, unitHint }">
		<Disclosure as="div" v-slot="{ open }" class="w-full">
			<div
				class="border border-solid rounded-md w-full px-3 py-1.5"
				:class="hasPrices(prices) ? 'border-gray-300' : 'border-red-700 text-red-500 animate-pulse'"
				v-tooltip="hasPrices(prices) ? '' : emptyTooltip"
			>
				<div class="flex items-start justify-between gap-3">
					<div class="flex items-center gap-2 pt-0.5 text-xs font-semibold text-gray-500">
						<span>{{ title }}</span>
						<FontAwesomeIcon v-if="!hasPrices(prices)" :icon="faWarning" fixed-width />
						<span
							v-if="rebelList.length > 0"
							class="inline-flex items-center gap-1 text-yellow-500 hover:text-yellow-600 cursor-pointer"
							v-tooltip="ctrans('Show rebel prices (products not following master pricing)')"
							@click.stop="toggleRebel"
						>
							<FontAwesomeIcon :icon="faStarfighter" fixed-width />
							<span class="text-xs font-bold">{{ rebelList.length }}</span>
						</span>
					</div>
					<div class="grid justify-end gap-x-2 gap-y-0.5 tabular-nums text-sm font-medium text-gray-700" :class="unitHint ? 'grid-cols-[auto_auto_auto]' : 'grid-cols-[auto_auto]'">
					<template v-for="price in topPrices(prices)" :key="price.code">
						<span v-if="!unitHint" class="self-center text-right text-xs font-normal text-gray-400" v-tooltip="costs ? ctrans('Margin vs effective cost') : ctrans('Retail margin vs price')">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
						<span class="text-right"><span v-if="unitHint" class="mr-1 text-xs font-normal text-gray-400">{{ perUnits && perUnits > 0 ? ctrans('unit') : ctrans('outer') }}</span>{{ formatBlockValue(price.code, price.value, perUnits) }}</span>
						<template v-if="unitHint">
							<span class="w-12 self-center border-l border-gray-200 pl-2 text-right text-xs font-normal text-gray-400" v-tooltip="costs ? ctrans('Margin vs effective cost') : ctrans('Retail margin vs price')">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
							<span class="w-24 self-center text-right font-mono text-[13px] font-normal text-gray-700">{{ formatPerUnit(price.code, perUnitValue(price.value, perUnits, unitHint)) }}<span class="ml-0.5 font-sans text-xs text-gray-400">/{{ ctrans('u') }}</span></span>
						</template>
					</template>
					<template v-for="price in independentMinorPrices(prices)" :key="price.code">
						<span v-if="!unitHint" class="self-center text-right text-xs font-normal text-gray-400" v-tooltip="costs ? ctrans('Margin vs effective cost') : ctrans('Retail margin vs price')">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
						<span class="text-right text-green-600" v-tooltip="ctrans('Independent price')"><span v-if="unitHint" class="mr-1 text-xs font-normal text-gray-400">{{ perUnits && perUnits > 0 ? ctrans('unit') : ctrans('outer') }}</span>{{ formatBlockValue(price.code, price.value, perUnits) }}</span>
						<template v-if="unitHint">
							<span class="w-12 self-center border-l border-gray-200 pl-2 text-right text-xs font-normal text-gray-400" v-tooltip="costs ? ctrans('Margin vs effective cost') : ctrans('Retail margin vs price')">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
							<span class="w-24 self-center text-right font-mono text-[13px] font-normal text-gray-700">{{ formatPerUnit(price.code, perUnitValue(price.value, perUnits, unitHint)) }}<span class="ml-0.5 font-sans text-xs text-gray-400">/{{ ctrans('u') }}</span></span>
						</template>
					</template>
					<DisclosureButton
						v-if="restPrices(prices).length > 0"
						class="text-right text-xs font-normal text-gray-400 hover:text-gray-600"
						:class="unitHint ? 'col-span-3' : 'col-span-2'"
					>
						{{ ctrans('Minor currencies') }} ({{ restPrices(prices).length }})
						<FontAwesomeIcon
							:icon="faChevronDown"
							class="text-xs transition-transform duration-200"
							:class="{ '-rotate-90': !open }" fixed-width
						/>
					</DisclosureButton>
					<template v-if="open">
						<template v-for="price in restPrices(prices)" :key="price.code">
							<span v-if="!unitHint" class="self-center text-right text-xs font-normal text-gray-400">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
							<span class="text-right text-sm font-normal text-gray-500"><span v-if="unitHint" class="mr-1 text-xs font-normal text-gray-400">{{ perUnits && perUnits > 0 ? ctrans('unit') : ctrans('outer') }}</span>{{ formatBlockValue(price.code, price.value, perUnits) }}</span>
							<template v-if="unitHint">
								<span class="w-12 self-center border-l border-gray-200 pl-2 text-right text-xs font-normal text-gray-400">{{ blockMarginPct(price.code, price.value, costs, counterpart) ?? '' }}</span>
								<span class="w-24 self-center text-right font-mono text-[13px] font-normal text-gray-500">{{ formatPerUnit(price.code, perUnitValue(price.value, perUnits, unitHint)) }}<span class="ml-0.5 font-sans text-xs text-gray-400">/{{ ctrans('u') }}</span></span>
							</template>
						</template>
					</template>
					</div>
				</div>
			</div>
		</Disclosure>
	</DefineMasterPriceBlock>

	<div class="w-full pl-4 pr-3 py-3 mb-3 shadow-sm grid grid-cols-2">
		<div class="text-xl font-semibold text-gray-800 whitespace-pre-wrap justify-self-start">
			<ProductUnitLabel v-if="data.masterProduct?.units" :units="data.masterProduct?.units"
				:unit="data.masterProduct?.unit" class="mr-2" />
			<span class="align-middle">
				{{ data.masterProduct.name }}
			</span>
		</div>

		<div v-if="data.availability_status || data.trade_units.length > 0" class="text-md text-gray-800 whitespace-pre-wrap justify-self-end self-center items-center flex">
			<LabelSKU
				:product="data.masterProduct"
				:trade_units="data.trade_units"
				:routeFunction="tradeUnitRoute"
			/>
			<span v-if="data.availability_status"
				v-on:click="isModalProductForSale = true"
				v-tooltip="getTooltips()"
				class="border border-solid hover:opacity-80 py-1 px-3 rounded-md hover:cursor-pointer "
				:class="data.availability_status.status ? 'border-green-500' : 'border-red-500'"
			>
				{{ data.availability_status.status ? ctrans('For Sale') : ctrans('Not For Sale') }}
				(<span class="font-semibold" :class='data.availability_status.total_product_for_sale != data.availability_status.total_products ? "opacity-80" : ""'>
					{{ `${data.availability_status.total_product_for_sale}/${data.availability_status.total_products}` }}
				</span>)
				<FontAwesomeIcon
					v-if="!data.availability_status.is_for_sale"
					icon="fas fa-thumbtack"
					:class="'text-red-500 ms-2 hover:cursor-pointer'" fixed-width
				/>
			</span>
		</div>
	</div>

	<!-- Content area 8/12, right sidebar (prices, analytics) 4/12 but never under 385px;
	     the image sits beside the summary only when there is room -->
	<div class="grid grid-cols-1 gap-4 mx-3 mt-2 lg:mr-0 lg:ml-5 lg:grid-cols-[minmax(0,15fr)_minmax(400px,9fr)]">
		<!-- Content: image + summary. The image column has its own cap; the summary takes the rest -->
		<div class="flex min-w-0 flex-col gap-4 xl:flex-row xl:gap-8">
			<div class="shrink-0 space-y-4 xl:w-80 2xl:w-[420px]">
				<!-- Image Preview & Thumbnails -->
				<ProductCategoryCard subtle :data="data.masterProduct">
					<template v-if="tradeUnitTags?.length" #beforeImage>
						<div class="font-medium flex flex-wrap gap-1 mb-4">
							<span v-for="tag in tradeUnitTags" :key="tag.id" v-tooltip="'tag'"
								class="px-2 py-0.5 rounded-full text-xs bg-green-50 border border-blue-100">
								{{ tag.name }}
							</span>
						</div>
					</template>
					<template v-if="props.data?.main_image?.webp" #image>
						<ImagePrime :src="props.data?.main_image.webp" :alt="props?.data?.masterProduct?.name" preview
							class="block w-full" imageClass="w-full aspect-square object-contain" />
					</template>
				</ProductCategoryCard>
			</div>

			<!-- Product Summary -->
			<div class="min-w-0 flex-1">
				<div v-if="data.trade_units?.length" class="mb-4 rounded-md border border-solid border-gray-200">
					<button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left text-sm hover:bg-gray-50" @click="isCompositionOpen = !isCompositionOpen">
						<span class="text-xs font-semibold text-gray-500">{{ ctrans('Composition') }}</span>
						<span class="flex flex-1 flex-wrap items-baseline gap-x-3 tabular-nums text-gray-700">
							<span><span class="text-xs text-gray-400">{{ ctrans('TU/SKO') }}</span> {{ compositionNumbers.perSko ?? '-' }}</span>
							<span><span class="text-xs text-gray-400">{{ ctrans('TU/outer') }}</span> {{ compositionNumbers.perOuter ?? '-' }}</span>
							<span><span class="text-xs text-gray-400">{{ ctrans('SKO/outer') }}</span> {{ compositionNumbers.skoPerOuter ?? '-' }}</span>
						</span>
						<FontAwesomeIcon v-if="triangleMood" :icon="faWarning" :class="triangleMood === 'crying' ? 'text-red-500' : 'text-amber-500'" fixed-width aria-hidden="true" />
						<FontAwesomeIcon :icon="faChevronDown" class="text-xs text-gray-400 transition-transform duration-200" :class="{ '-rotate-90': !isCompositionOpen }" fixed-width />
					</button>
					<div v-if="isCompositionOpen" class="border-t border-gray-100 px-3 pb-3 pt-2">
						<CompositionTriangle
							:tradeUnits="data.trade_units"
							:productsCount="data.availability_status?.total_products"
							:mood="triangleMood"
						/>
						<SupplierProductsShowcaseBox v-if="data.supplier_products?.length" discreet :supplierProducts="data.supplier_products" class="mt-3 px-2 text-center" />
					</div>
				</div>
				<SupplierProductsShowcaseBox v-else-if="data.supplier_products?.length" discreet :supplierProducts="data.supplier_products" class="mb-4 px-2 text-center" />
				<SummaryCard>
					<TradeUnitMasterProductSummary
						:data="{...data.masterProduct, tags : tradeUnitTags, brands : tradeUnitBrands}"
						:gpsr="data.gpsr"
						:properties="data.properties"
						:attachments="data.attachment_box"
						:labelInfo="data.label_info"
					/>
				</SummaryCard>
			</div>
		</div>

        <!-- Sales Analytics - right sidebar -->
        <div class="min-w-0 h-fit ml-4 mr-2">
			<div class="grid justify-items-end pr-3 pb-2 gap-2">
				<AromaPricingCards :data="data" :majorCodes="majorCodes" @openCostBreakdown="isCostBreakdownOpen = true">
					<template #prices>
						<ReuseMasterPriceBlock
							:title="Number(data.masterProduct?.units) > 1 ? ctrans('Price') : ctrans('Price / Outer')"
							:prices="data.masterProduct.master_prices"
							:rebelList="rebelPriceList"
							:toggleRebel="toggleRebelPrice"
							:emptyTooltip="ctrans('Price is not set up for this master product')"
							:costs="data.pricingCosts"
							:unitHint="Number(data.masterProduct?.units) > 1 ? Number(data.masterProduct.units) : undefined"
						/>

						<Popover ref="rebelPricePopover">
							<div class="min-w-[20rem]">
								<div class="mb-2 text-xs font-semibold text-gray-700">
									{{ ctrans('Rebel Prices') }}
									<span class="text-gray-400">({{ ctrans('not following master pricing') }})</span>
								</div>

								<div class="overflow-x-auto">
									<table class="w-full border-collapse text-xs">
										<thead>
											<tr class="bg-gray-100 text-left text-gray-600">
												<th class="border px-3 py-1.5">{{ ctrans('Shop') }}</th>
												<th class="border px-3 py-1.5 text-right">{{ ctrans('Price') }}</th>
											</tr>
										</thead>
										<tbody>
											<tr v-for="rebel in rebelPriceList" :key="rebel.shop_id" class="hover:bg-gray-50">
												<td class="border px-3 py-1.5 font-medium text-gray-700">{{ rebel.shop_code }}</td>
												<td class="border px-3 py-1.5 text-right">
													{{ locale.currencyFormat(rebel.currency_code, rebel.value ?? 0) }}
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</Popover>
						<ReuseMasterPriceBlock
							:title="Number(data.masterProduct?.units) > 1 ? ctrans('RRP') : (data.is_dropship ? ctrans('RRP / Outer') : ctrans('RRP / Unit'))"
							:prices="data.masterProduct.master_rrp"
							:rebelList="rebelRrpList"
							:toggleRebel="toggleRebelRrp"
							:emptyTooltip="ctrans('RRP is not set up for this master product')"
							:perUnits="data.is_dropship ? 0 : Number(data.masterProduct?.units) || 0"
							:unitHint="Number(data.masterProduct?.units) > 1 ? Number(data.masterProduct.units) : undefined"
							:counterpart="data.masterProduct.master_prices"
						/>

						<Popover ref="rebelRrpPopover">
							<div class="min-w-[20rem]">
								<div class="mb-2 text-xs font-semibold text-gray-700">
									{{ ctrans('Rebel RRP') }}
									<span class="text-gray-400">({{ ctrans('not following master pricing') }})</span>
								</div>

								<div class="overflow-x-auto">
									<table class="w-full border-collapse text-xs">
										<thead>
											<tr class="bg-gray-100 text-left text-gray-600">
												<th class="border px-3 py-1.5">{{ ctrans('Shop') }}</th>
												<th class="border px-3 py-1.5 text-right">{{ ctrans('RRP') }}</th>
											</tr>
										</thead>
										<tbody>
											<tr v-for="rebel in rebelRrpList" :key="rebel.shop_id" class="hover:bg-gray-50">
												<td class="border px-3 py-1.5 font-medium text-gray-700">{{ rebel.shop_code }}</td>
												<td class="border px-3 py-1.5 text-right">
													{{ locale.currencyFormat(rebel.currency_code, rebel.value ?? 0) }}
												</td>
											</tr>
										</tbody>
									</table>
								</div>
							</div>
						</Popover>
					</template>
					<template #after>
						<div v-if="data.competitors || data.competitorActions" class="w-full rounded-md border border-solid border-gray-300 px-3 py-1.5">
							<div class="flex items-center justify-between gap-3 text-xs font-semibold text-gray-500">
								<span class="flex min-w-0 items-center gap-2">
									<FontAwesomeIcon :icon="faBalanceScale" fixed-width />
									<span class="truncate">{{ Number(data.masterProduct?.units) > 1 ? ctrans('Competitors') : ctrans('Competitors / Unit') }}</span>
								</span>
								<button v-if="data.competitors" type="button" class="whitespace-nowrap font-normal text-gray-400 hover:text-gray-600" @click="handleTabUpdate('competitors')">
									<span v-if="data.competitors.to_review" class="mr-1 text-amber-600">{{ ctrans(':count to review', { count: data.competitors.to_review }) }}</span>
									{{ ctrans('See all') }}
								</button>
							</div>
							<div v-if="data.competitors?.prices.length" class="mt-1 grid grid-cols-[minmax(0,1fr)_auto_auto] items-baseline gap-x-2 gap-y-0.5 tabular-nums text-sm">
								<template v-for="(competitor, index) in data.competitors.prices" :key="index">
									<Link :href="route('grp.masters.competitors.show', { competitor: competitor.competitor_slug })" class="truncate text-gray-600 hover:underline">{{ competitor.competitor }}</Link>
									<span class="w-12 border-l border-gray-200 pl-2 text-right text-xs" :class="(competitor.difference ?? 0) < 0 ? 'text-red-500' : 'text-green-600'">
										<template v-if="competitor.difference !== null">{{ competitor.difference > 0 ? '+' : '' }}{{ competitor.difference }}%</template>
									</span>
									<span class="w-24 text-right font-mono text-[13px] font-normal text-gray-700"><template v-if="competitor.price !== null">{{ formatPerUnit(competitor.currency_code, competitor.price) }}<span class="ml-0.5 font-sans text-xs text-gray-400">/{{ ctrans('u') }}</span></template></span>
								</template>
							</div>
							<div v-else class="mt-1 text-xs text-gray-400">{{ ctrans('No confirmed competitor prices yet') }}</div>
							<div v-if="data.competitorActions?.can_edit" class="mt-1.5 flex flex-wrap items-center justify-end gap-x-3 gap-y-1 border-t border-gray-100 pt-1.5 text-xs">
								<span v-if="competitorSearchMessage" class="mr-auto text-gray-500">{{ competitorSearchMessage }}</span>
								<button
									v-if="data.competitorActions.automatic_competitors && !competitorSearchMessage"
									type="button"
									class="text-gray-500 underline decoration-dotted underline-offset-2 hover:text-gray-700 disabled:opacity-50"
									:disabled="isSearchingCompetitors"
									@click="searchCompetitors"
								>
									{{ ctrans('Search :count competitors', { count: data.competitorActions.automatic_competitors }) }}
								</button>
								<button type="button" class="text-gray-500 underline decoration-dotted underline-offset-2 hover:text-gray-700" @click="toggleCompetitorPicker">
									{{ ctrans('Add a price by hand') }}
								</button>
								<Popover ref="competitorPicker">
									<div class="min-w-[14rem] text-sm">
										<div class="mb-1 text-xs font-semibold text-gray-500">{{ ctrans('Which competitor?') }}</div>
										<div class="max-h-72 overflow-y-auto">
										<button
											v-for="competitor in data.competitorActions.competitors"
											:key="competitor.id"
											type="button"
											class="flex w-full items-center justify-between gap-3 rounded px-2 py-1 text-left text-gray-700 hover:bg-gray-100"
											@click="openPriceCheck(competitor)"
										>
											<span class="truncate">{{ competitor.name }}</span>
											<span class="text-xs text-gray-400">{{ competitor.currency_code }}</span>
										</button>
										</div>
									</div>
								</Popover>
							</div>
						</div>
					</template>
				</AromaPricingCards>
			</div>
			<div class="mr-3">
				<SalesAnalysisTeaser :teaser="salesAnalysisTeaser" class="mb-4" />
				<SalesAnalysisMovers :teaser="salesAnalysisTeaser" class="mb-4" />
				<SalesAnalyticsCompact  v-if="salesData" :salesData="salesData" />
			</div>


        </div>

		<!-- <div>
			<pre>{{ data.attachment_box }}</pre>
			<AttachmentCard :private="data.attachment_box?.private" />
		</div> -->
	</div>


	<CompetitorPriceCheckDialog
		v-if="priceCheckCompetitor"
		v-model:visible="isPriceCheckOpen"
		:route="priceCheckCompetitor.price_check_route"
		:competitorName="priceCheckCompetitor.name"
		:currencyCode="priceCheckCompetitor.currency_code"
		:pricesByHand="priceCheckCompetitor.prices_by_hand"
		:masterAssetCode="data.masterProduct?.code"
	/>

	<!-- HELP-5221: where the cost price comes from, opened from the cost box above the price -->
	<Modal v-if="data.costBreakdown?.breakdown" :isOpen="isCostBreakdownOpen" @onClose="isCostBreakdownOpen = false" width="w-fit max-w-[95vw]">
		<div class="overflow-x-auto">
			<EffectiveCostBreakdown
				:breakdown="data.costBreakdown.breakdown"
				:rate="1"
				:currency-code="data.costBreakdown.currency_code"
				:price="data.costBreakdown.price"
				:product-code="data.costBreakdown.product_code"
				@ask-to-fix="task => { isCostBreakdownOpen = false; costFixTask = task }"
			/>
		</div>
	</Modal>
	<StaffTaskDialog
		v-if="costFixTask"
		:is-open="Boolean(costFixTask)"
		:subject="costFixTask.subject"
		:description="costFixTask.description"
		:department="costFixTask.department"
		:assignee="costFixTask.assignee"
		model-type="OrgStock"
		:model-id="costFixTask.orgStockId"
		@close="costFixTask = null"
		@created="costFixTask = null"
	/>

	<Modal :isOpen="isModalProductForSale" @onClose="isModalProductForSale = false" width="w-full max-w-lg">
		<div class="grid grid-cols-2 font-bold mb-4">
			<div class="text-left text-lg">
				{{ ctrans('Product For Sale Statuses') }}
			</div>
			<div class="justify-self-end text-lg">
				<FontAwesomeIcon
					icon="fal fa-edit"
					class="hover:cursor-pointer hover:opacity-80"
					style="color: var(--theme-color-0);"
					v-tooltip="ctrans('Click to edit For Sale status')"
					v-on:click="editRoute()" fixed-width
				/>
				<FontAwesomeIcon
					v-if="data.availability_status?.from_trade_unit"
					v-tooltip="getTooltips()"
					icon="fal fa-atom"
					:class="'ms-2 hover:cursor-pointer'" fixed-width
				/>
			</div>
        </div>
		<div class="grid grid-cols-3 mt-3 text-sm font-bold">
			<div class="text-left">
				Shop
			</div>
			<div class="text-left">
				Code
			</div>
			<div class="text-right">
			</div>
		</div>
		<div v-for="item in data.availability_status.product" :key="item.id" class="grid grid-cols-3 mt-3 text-sm min-h-8">
			<div class="text-left">
				{{ item.shop.code }}
			</div>
			<div class="text-left">
				<Link :href="productRoute(item)" class="primaryLinkxx">
					{{ item.code }}
				</Link>
			</div>
			<div class="text-right min-h-max" :class="item.is_for_sale ? 'text-green-600' : 'text-red-600'">
				<span
				v-on:click="router.visit(productRoute(item, true))"
				v-tooltip="item.is_for_sale ? ctrans('Product is currently for sale and available to be purchased') : ctrans('Product is currently not for sale and unavailable to be purchased')"
				class="border border-solid hover:opacity-80 py-1 px-3 rounded-md hover:cursor-pointer"
				:class="item.is_for_sale ? 'border-green-500' : 'border-red-500'">
					{{ item.is_for_sale ? ctrans('For Sale') : ctrans('Not For Sale') }}
					<FontAwesomeIcon :icon="item.is_for_sale ? faCheckCircle : faTimesCircle" :class="item.is_for_sale ? 'text-green-500' : 'text-red-500'" fixed-width/>
				</span>
			</div>
		</div>
	</Modal>
</template>

<style lang="scss">
    .primaryLinkxx {
        background: linear-gradient(to top, var(--theme-color-3), var(--theme-color-3));

        &:hover {
            color: v-bind('`${layout.app.theme[7]}`');
        }

        @apply focus:ring-0 focus:outline-none focus:border-none bg-no-repeat [background-position:0%_100%] transition-all [background-size:100%_0.2em] motion-safe:transition-all motion-safe:duration-200 hover:[background-size:100%_100%] focus:[background-size:100%_100%] px-1 py-1 lg:py-0.5
    }
</style>
