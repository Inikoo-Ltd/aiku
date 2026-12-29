<script setup lang="ts">
import { ref, inject, computed, watch, onMounted, nextTick } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

import {
    faCube,
    faLink,
    faHeart,
    faEnvelope,
    faFileCheck,
    faFilePdf,
    faFileWord,
    faChevronLeft,
    faChevronRight,
    faPlusCircle,
    faCheckCircle,
    faChevronDown
} from "@fal"

import {
    faHeart as fasHeart,
    faPlus,
    faMinus,
    faArrowToBottom,
    faMapMarkerAlt,
    faCircle,
    faDotCircle
} from "@fas"

import { faEnvelopeCircleCheck } from "@fortawesome/free-solid-svg-icons"
import { faImage } from "@far"

import { Swiper, SwiperSlide } from "swiper/vue"
import "swiper/css"
import "swiper/css/navigation"
import { Navigation } from "swiper/modules"

import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import LinkIris from "@/Iris/Components/LinkIris.vue"
import ProductComponentsList from "@/Components/CMS/Webpage/Product1/ProductComponentsList.vue"
import EcomAddToBasketv2 from "@/Components/Iris/Products/EcomAddToBasketv2.vue"
import Product2Image from "@/Components/CMS/Webpage/Product2/Product2Image.vue"
import GoldenProductBadge from "@/Components/CMS/Webpage/Products/GoldenProductBadge.vue"
import Image from "@common/Components/Image.vue"

import { useLocaleStore } from "@/Stores/locale"
import { ctrans } from "@/Composables/useTrans"
import StockInfoPopover from "@/Components/Iris/Products/StockInfoPopover.vue"
import ButtonOutOfStock from "@/Components/Iris/Products/ButtonOutOfStock.vue"
import PreOrderInfo from "@/Components/Iris/Products/PreOrderInfo.vue"
import { PreOrder } from "@/types/Iris/Products"
import { urlLoginWithRedirect } from "@/Composables/urlLoginWithRedirect"
import { getStyles } from "@/Composables/styles"
import { ulid } from "ulid"
import DiscountByType from "@/Components/Utils/Label/DiscountByType.vue"
import MemberPriceLabel from "@/Components/Utils/Iris/Family/MemberPriceLabel.vue"
import NonMemberPriceLabel from "@/Components/Utils/Iris/Family/NonMemberPriceLabel.vue"
import InformationSideProduct from "@/Components/CMS/Webpage/Product1/InformationSideProduct.vue"
import GRAmnestyPriceLabel from "@/Components/Utils/Iris/Family/GRAmnestyPriceLabel.vue"
import ProfitCalculationList from "@/Components/Utils/Iris/ProfitCalculationList.vue"
import StepDiscountOffer from "@/Components/CMS/Webpage/Product1/StepDiscountOffer.vue"
import VariantPriceLadder from "@/Iris/Components/IrisBlocks/Product/Ecom/VariantPriceLadder.vue"
import { activeLadderOption, buildPriceLadder, type LadderOption } from "@/Composables/buildPriceLadder"
import { variantDisplayMode } from "@/Composables/variantDisplayMode"
import VariantSizeOrderingTable from "@/Iris/Components/IrisBlocks/Product/Ecom/VariantSizeOrderingTable.vue"
import { getBestOffer } from "@/Composables/useOffers"
import { activeSpecialOfferPercentageOff } from "@/Composables/stepDiscountAgainstOffer"
import { getOfferTextColorClass } from "@/Composables/offerColors"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import ProductDescriptionUseTab from "@/Iris/Components/BlocksUtils/ProductDescription/ProductDescriptionUseTab.vue"

library.add(
    faCube,
    faLink,
    faPlus,
    faMinus,
    faCircle,
    faCheckCircle,
    faFileCheck,
    faFilePdf,
    faFileWord,
    faArrowToBottom,
    faMapMarkerAlt,
    faImage,
    faChevronLeft,
    faChevronRight,
    faPlusCircle
)

interface ProductTag {
    id: number
    slug: string
    name: string
    label?: string
    image?: any
}

interface ProductAttachment {
    label: string
    caption: string
    url: string
    mime_type: string
}

interface ProductResource {
    id: number
    name: string
    code: string
    slug?: string
    family_id?: number | null
    image?: { source: any }

    price: number
    price_per_unit?: number
    rrp_per_unit?: number
    profit?: number
    margin?: string

    discounted_price?: number
    discounted_price_per_unit?: number
    discounted_profit?: number
    discounted_profit_per_unit?: number
    discounted_margin?: string
    offers_data?: any
    step_discount?: {
        label?: string
        steps: any[]
        unit?: string
        units?: number
    }
    is_coming_soon?: boolean

    currency_code: string
    unit: string
    units: number
    stock: number
    pre_order?: PreOrder | null

    rating?: number
    url?: string | null

    bestseller?: boolean
    is_favourite?: boolean
    is_back_in_stock?: boolean
    is_golden_product?: boolean

    description?: string
    description_extra?: string

    web_images?: any
    variant_label?: string

    tags?: ProductTag[]
    attachments?: ProductAttachment[]
    specifications?: any
}

const props = withDefaults(
    defineProps<{
        fieldValue: any
        webpageData?: any
        blockData?: object
        screenType: "mobile" | "tablet" | "desktop"
        validImages: object
        customerData: any
        product: ProductResource
        isLoadingRemindBackInStock: boolean
        isLoadingFavourite: boolean
        videoSetup: { url: string }
        listProducts: ProductResource[]
        indexBlock?: number
        isWorkshop?: boolean
    }>(),
    {
        indexBlock: 0
    }
)

const emit = defineEmits<{
    (e: "setFavorite", value: ProductResource): void
    (e: "unsetFavorite", value: ProductResource): void
    (e: "setBackInStock", value: ProductResource): void
    (e: "unsetBackInStock", value: ProductResource): void
    (e: "selectProduct", value: ProductResource): void
}>()

const layout = inject<any>("layout", {})
const locale = useLocaleStore()
const keyCustomer = ref(ulid())

const expanded = ref(false)
const product = ref<ProductResource>(props.product)

watch(
    () => props.product,
    value => (product.value = value),
    { deep: true }
)

const currency = computed(() => layout?.iris?.currency)

const resolveRoute = inject<((name: string, params?: object) => string) | null>("route", null)



const productTags = computed<ProductTag[]>(() =>
    (product.value?.tags || []).filter(tag => tag?.name)
)

const documentations = computed<ProductAttachment[]>(() => product.value?.attachments || [])

const countriesOfOrigin = computed(() =>
    (product.value?.specifications?.countries_of_origin || []).filter((country: any) => country?.code)
)

const specificationRows = computed(() => {
    const specifications = product.value?.specifications || {}

    return [
        {
            key: "marketing_weight",
            label: ctrans("Net Weight"),
            value: specifications.marketing_weight
                ? `${specifications.marketing_weight} g/${specifications.unit ?? product.value?.unit ?? ""}`.trim()
                : null
        },
        {
            key: "gross_weight",
            label: ctrans("Shipping Weight"),
            value: specifications.gross_weight ? `${specifications.gross_weight} g` : null
        },
        {
            key: "dimensions",
            label: ctrans("Dimensions"),
            value: specifications.dimensions || null
        },
        {
            key: "ingredients",
            label: ctrans("Materials/Ingredients"),
            value: specifications.ingredients || null
        },
        {
            key: "barcode",
            label: ctrans("Barcode"),
            value: specifications.barcode || null
        },
        {
            key: "cpnp",
            label: ctrans("cpnp"),
            value: specifications.cpnp || null
        },
        {
            key: "origin",
            label: ctrans("Origin"),
            value: specifications.origin || null
        }
    ].filter(row => row.value)
})

const hasSpecifications = computed(() =>
    Boolean(specificationRows.value.length || countriesOfOrigin.value.length || product.value?.components?.length)
)

const offersData = computed(() => product.value?.offers_data || props.customerData?.offers_data || null)

const bestOffer = computed(() => getBestOffer(offersData.value))

const isGoldRewardCustomer = computed(() =>
    Boolean(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty)
)

const familyId = computed<number | null>(() => product.value?.family_id ?? props.fieldValue?.product?.family_id ?? null)

const familyQuantityOrdered = computed<number>(() => {
    if (familyId.value == null) {
        return 0
    }

    return Number(layout?.family_quantity_ordered?.[familyId.value] ?? 0)
})

const familyHasGoldenProductInBasket = computed<boolean>(() => {
    if (familyId.value == null) {
        return false
    }

    return Boolean(layout?.family_has_golden_product?.[familyId.value])
})

const isMemberPriceActive = computed<boolean>(() => {
    if (isGoldRewardCustomer.value || product.value?.is_golden_product || familyHasGoldenProductInBasket.value) {
        return true
    }

    const trigger = bestOffer.value?.category_qty_trigger

    return trigger != null && Number(trigger) <= familyQuantityOrdered.value
})

const specialOfferPercentageOff = computed<number>(() =>
    activeSpecialOfferPercentageOff(bestOffer.value, offersData.value, isMemberPriceActive.value)
)

const isPurchasable = computed(() => Boolean(product.value?.stock && !product.value?.is_coming_soon))

const showDiscount = computed(() =>
    isPurchasable.value
    && !isMemberPriceActive.value
    && bestOffer.value?.type === "Category Quantity Ordered Order Interval"
)

const displayedProfit = computed(() =>
    isMemberPriceActive.value && props.fieldValue?.product?.discounted_profit != null
        ? props.fieldValue.product.discounted_profit
        : product.value?.profit
)

const displayedMargin = computed(() =>
    isMemberPriceActive.value && props.fieldValue?.product?.discounted_margin != null
        ? props.fieldValue.product.discounted_margin
        : product.value?.margin
)

const isDiscountedPriceActive = computed<boolean>(() => {
    if (!bestOffer.value) {
        return false
    }

    if (bestOffer.value.type === "Category Quantity Ordered Order Interval") {
        return isMemberPriceActive.value
    }

    return true
})

const discountColorClass = computed(() => isDiscountedPriceActive.value ? getOfferTextColorClass(bestOffer.value) : null)

const discountedPriceColorClass = computed(() => discountColorClass.value ?? "text-gray-400")

const orderedQuantity = computed<number>(() =>
    Number(props.customerData?.quantity_ordered_new ?? props.customerData?.quantity_ordered ?? 0)
)

const variantAxisLabel = computed(() =>
    (props.fieldValue?.variant?.data?.variants || [])
        .map((variant: any) => variant?.label)
        .filter(Boolean)
        .join(" / ")
)

const patchVariantCustomerData = inject<((productId: number, patch: Record<string, any>) => void) | null>("patchVariantCustomerData", null)

const ladderOptions = computed<LadderOption[]>(() => buildPriceLadder(
    (props.listProducts ?? []) as any[],
    (item: any) => activeSpecialOfferPercentageOff(getBestOffer(item.offers_data), item.offers_data, isMemberPriceActive.value)
))

const displayMode = computed(() => variantDisplayMode(props.fieldValue?.setting, {
    sizesTable: (props.listProducts?.length ?? 0) > 1 && (props.fieldValue?.variant?.data?.variants?.length ?? 0) === 1,
    priceLadder: Boolean(layout?.iris?.is_logged_in) && ladderOptions.value.some((option) => option.productId === product.value.id),
}))

const currentSizeLabel = computed<string | null>(() => {
    const listed = (props.listProducts ?? []).find((item: any) => item.id === product.value.id) as any

    return listed?.size_resolved ? listed.size_label : null
})

const showPriceLadder = computed<boolean>(() => displayMode.value === "price_ladder")

const onSelectLadderOption = async (option: LadderOption, selectQuantity: (quantity: number) => Promise<void>) => {
    if (option.productId !== product.value.id) {
        const nextProduct = props.listProducts.find((item) => item.id === option.productId)

        if (nextProduct) {
            patchVariantCustomerData?.(option.productId, { quantity_ordered_new: option.minQuantity })
            onSelectProduct(nextProduct)
        }

        return
    }

    if (activeLadderOption(ladderOptions.value, product.value.id, orderedQuantity.value)?.key === option.key && orderedQuantity.value > 0) {
        return
    }

    await selectQuantity(option.minQuantity)
}

const showSizesTable = computed<boolean>(() => displayMode.value === "sizes_table")

const selectedVariantLabel = computed(() =>
    props.listProducts?.find(item => item.code === product.value.code)?.variant_label
    || product.value.variant_label
    || ""
)

const toggleExpanded = () => {
    expanded.value = !expanded.value
}

const showSecurePayments = computed(() =>
    Boolean(props.fieldValue?.setting?.payments_and_policy && props.fieldValue?.paymentData?.length)
)

const isSecurePaymentsOpen = ref(false)

const toggleSecurePayments = () => {
    isSecurePaymentsOpen.value = !isSecurePaymentsOpen.value
}

const onAddFavourite = (value: ProductResource) => {
    emit("setFavorite", value)
}

const onUnselectFavourite = (value: ProductResource) => {
    emit("unsetFavorite", value)
}

const onAddBackInStock = (value: ProductResource) => {
    emit("setBackInStock", value)
}

const onUnselectBackInStock = (value: ProductResource) => {
    emit("unsetBackInStock", value)
}

const onSelectProduct = (value: ProductResource) => {
    emit("selectProduct", value)
}

const extractFileType = (mime = "") =>
    mime.split("/")[1]?.split("+")[0]?.toLowerCase() || ""

const getIcon = (type: string) => {
    if (type === "pdf") return faFilePdf
    if (["doc", "docx", "msword", "vnd.openxmlformats-officedocument.wordprocessingml.document"].includes(type)) return faFileWord
    return faFileCheck
}

const _popoverProfit = ref(null)
const _popoverProfitMobile = ref(null)

const _desktopAddToBasket = ref<InstanceType<typeof EcomAddToBasketv2> | null>(null)
const _mobileAddToBasket = ref<InstanceType<typeof EcomAddToBasketv2> | null>(null)

const isDesktopStepSyncing = ref(false)
const isMobileStepSyncing = ref(false)

const onSelectStepQuantityDesktop = async (quantity: number) => {
    if (isDesktopStepSyncing.value) {
        return
    }

    isDesktopStepSyncing.value = true
    try {
        await _desktopAddToBasket.value?.selectQuantity(quantity)
    } finally {
        isDesktopStepSyncing.value = false
    }
}

const onSelectStepQuantityMobile = async (quantity: number) => {
    if (isMobileStepSyncing.value) {
        return
    }

    isMobileStepSyncing.value = true
    try {
        await _mobileAddToBasket.value?.selectQuantity(quantity)
    } finally {
        isMobileStepSyncing.value = false
    }
}

const variantPrevEl = ref<HTMLElement | null>(null)
const variantNextEl = ref<HTMLElement | null>(null)
const variantNavigation = ref<{ prevEl: HTMLElement | null; nextEl: HTMLElement | null }>({
    prevEl: null,
    nextEl: null
})

const isVariantSwiperLocked = ref(true)

const syncVariantNavigationState = (swiper: any) => {
    isVariantSwiperLocked.value = swiper.isLocked ?? (swiper.isBeginning && swiper.isEnd)
}

onMounted(async () => {
    await nextTick()
    variantNavigation.value.prevEl = variantPrevEl.value
    variantNavigation.value.nextEl = variantNextEl.value
})
</script>

<template>
  <div>
    <div :id="fieldValue?.id ? fieldValue?.id : 'product-iris-3-ecom' + indexBlock" component="product-iris-3-ecom"
        class="mx-auto max-w-7xl py-8 text-gray-800 overflow-hidden px-6 hidden sm:block" :style="{
            ...getStyles(layout?.app?.webpage_layout?.container?.properties, screenType),
            marginLeft: 'auto',
            marginRight: 'auto'
        }">
        <div class="grid grid-cols-12 gap-x-10">
            <div class="col-span-7">
                <Product2Image :images="validImages" :video="videoSetup?.url" />

                <div v-if="productTags.length" class="mt-4 mb-6 flex flex-wrap gap-x-10 gap-y-3 text-xs text-gray-400">
                    <div v-for="tag in productTags" :key="tag.id" class="flex items-center gap-1">
                        <Image v-if="tag.image" :src="tag.image" :alt="tag.name" class="h-[15px] w-[15px] object-cover" />
                        <FontAwesomeIcon v-else :icon="faDotCircle" class="text-sm" fixed-width />
                        <span>{{ tag.label || tag.name }}</span>
                    </div>
                </div>
            </div>

            <div class="col-span-5 self-start">
                <div class="relative mb-4 flex items-start justify-between gap-x-3">
                    <div class="w-full">
                        <GoldenProductBadge v-if="product.is_golden_product" class="mb-2" />

                        <h1 class="!text-2xl font-bold">
                            <span v-if="product.units > 1">{{ product.units }}x</span>
                            {{ product.name }}
                        </h1>

                        <div class="mt-2 mb-1 text-sm font-medium text-gray-600">
                            {{ ctrans("Product code") }}: {{ product.code }}
                        </div>

                        <div v-if="layout?.iris?.is_logged_in" class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-sm">
                                <StockInfoPopover :product="product">
                                    <FontAwesomeIcon :icon="faCircle" class="text-[10px]"
                                        :class="product.stock > 0 ? 'text-green-600' : (product.pre_order ? 'text-amber-600' : 'text-red-600')" fixed-width />
                                    <span>{{ product.stock > 0 ? ctrans("In stock") : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock")) }}</span>
                                </StockInfoPopover>
                            </div>

                            <button v-if="product.stock <= 0 && !product.pre_order && layout?.outboxes?.oos_notification?.state == 'active'"
                                @click="customerData?.back_in_stock ? onUnselectBackInStock(product) : onAddBackInStock(product)"
                                class="inline-flex items-center gap-2 rounded-full border border-gray-300 bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm transition hover:border-gray-400 hover:bg-gray-200">
                                <LoadingIcon v-if="isLoadingRemindBackInStock" />
                                <FontAwesomeIcon v-else :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope"
                                    :class="customerData?.back_in_stock ? 'text-green-600' : 'text-gray-600'" fixed-width />
                                <span>{{ customerData?.back_in_stock ? ctrans("Notified") : ctrans("Remind me") }}</span>
                            </button>
                        </div>
                    </div>

                    <div v-if="layout?.retina?.type !== 'dropshipping' && layout?.iris?.is_logged_in">
                        <LoadingIcon v-if="isLoadingFavourite" class="text-2xl text-gray-500" />
                        <div v-else class="cursor-pointer text-2xl"
                            @click="customerData?.is_favourite ? onUnselectFavourite(product) : onAddFavourite(product)">
                            <FontAwesomeIcon v-if="customerData?.is_favourite" :icon="fasHeart" class="text-pink-500" fixed-width />
                            <FontAwesomeIcon v-else :icon="faHeart" class="text-pink-300 hover:text-pink-400" fixed-width />
                        </div>
                    </div>
                </div>

                <template v-if="layout?.iris?.is_logged_in">
                    <div class="grid grid-cols-5">
                        <div class="col-span-3 flex items-end">
                            <div class="w-full border-b border-gray-300 pb-1">{{ ctrans("Price") }} ({{ ctrans("Excl. Tax") }})</div>
                        </div>

                        <div v-if="product.rrp_per_unit > 0" class="col-span-2 text-right">
                            <div class="border-b border-gray-300 pb-1">
                                <span v-tooltip="ctrans('Recommended Retail Price')">{{ ctrans("RRP") }}</span>
                            </div>
                        </div>

                        <div class="col-span-3 space-y-1.5 pt-1.5">
                            <div>
                                <span class="font-bold">{{ locale.currencyFormat(currency?.code, product.price || 0) }}</span>
                                <template v-if="product.units > 0 && product.units != 1">
                                    ({{ locale.currencyFormat(currency?.code, product.price_per_unit || 0) }}/{{ product.unit }})
                                </template>
                                <template v-else>/{{ product.unit }}</template>
                            </div>

                            <div v-if="bestOffer" :class="discountedPriceColorClass">
                                <span class="font-bold">{{ locale.currencyFormat(currency?.code, product.discounted_price || 0) }}</span>
                                <template v-if="product.units > 0 && product.units != 1">
                                    ({{ locale.currencyFormat(currency?.code, product.discounted_price_per_unit || 0) }}/{{ product.unit }})
                                </template>
                                <template v-else>/{{ product.unit }}</template>
                            </div>
                        </div>

                        <div v-if="product.rrp_per_unit > 0" class="col-span-2 pt-1.5 text-right">
                            {{ locale.currencyFormatRrp(currency?.code, product.rrp_per_unit || 0) }}/{{ product.unit }}
                        </div>
                    </div>

                    <div v-if="offersData?.number_offers > 0" class="offers mt-1 flex flex-col items-start gap-1">
                        <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                            <GRAmnestyPriceLabel v-if="layout?.user?.gr_data?.amnesty" :offer="bestOffer" />
                            <MemberPriceLabel v-else-if="isMemberPriceActive" :offer="bestOffer" />
                            <NonMemberPriceLabel v-else :product="product" />
                        </template>

                        <DiscountByType v-if="showDiscount" template="products_triggers_label" :offers_data="offersData" :isGoldenProduct="product?.is_golden_product" />

                        <DiscountByType
                            v-if="isPurchasable && bestOffer?.type !== 'Category Quantity Ordered Order Interval'"
                            template="max_discount" :offers_data="offersData" />
                    </div>

                    <div v-if="product.rrp_per_unit > 0" class="mt-1 flex justify-end">
                        <div class="flex items-end">
                            <span @click="_popoverProfit?.toggle">{{ ctrans("Profit") }}</span>:
                            <span class="ml-1 font-bold text-green-500">
                                {{ locale.currencyFormat(currency?.code, displayedProfit || 0) }} ({{ displayedMargin }})
                            </span>
                            <span class="ml-1 cursor-pointer opacity-60 hover:opacity-100" @click="_popoverProfit?.toggle"
                                @mouseenter="_popoverProfit?.show" @mouseleave="_popoverProfit?.hide">
                                <FontAwesomeIcon :icon="faPlusCircle" fixed-width aria-hidden="true" />
                            </span>

                            <Popover ref="_popoverProfit" class="max-w-[90vw] md:max-w-none sm:min-w-[350px]">
                                <ProfitCalculationList :product="fieldValue.product" />
                            </Popover>
                        </div>
                    </div>
                </template>

                <VariantPriceLadder
                    v-if="showPriceLadder"
                    class="mt-3"
                    :options="ladderOptions"
                    :productId="product.id"
                    :quantity="orderedQuantity"
                    :currencyCode="product.currency_code ?? currency?.code"
                    :isSubmitting="isDesktopStepSyncing"
                    @selectOption="(option) => onSelectLadderOption(option, onSelectStepQuantityDesktop)" />

                <StepDiscountOffer
                    class="mt-3"
                    v-else-if="!showSizesTable && layout?.iris?.is_logged_in && isPurchasable && product.step_discount?.steps?.length"
                    :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff" :currencyCode="product.currency_code ?? currency?.code"
                    :originalPrice="product.price" :unit="product.unit" :units="product.units"
                    :quantity="orderedQuantity" :isSubmitting="isDesktopStepSyncing"
                    @selectQuantity="onSelectStepQuantityDesktop" />

                <div v-if="!showSizesTable || (layout?.iris?.is_logged_in && !(product.stock > 0))" class="mt-4 mb-4 flex gap-2">
                    <div v-if="layout?.iris?.is_logged_in" class="w-full">
                        <PreOrderInfo v-if="layout?.iris?.is_logged_in && product.pre_order && !(product.stock > 0)" class="mb-3" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />
                        <EcomAddToBasketv2 v-if="!showSizesTable && (product.stock > 0 || product.pre_order)" ref="_desktopAddToBasket" v-model:product="product"
                            :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff" :key="keyCustomer" :holdQuantity="showPriceLadder" :sizeLabel="currentSizeLabel"
                            :buttonStyle="getStyles(fieldValue?.button?.properties, screenType)" class="button-basket" />
                        <ButtonOutOfStock :customerData="customerData" v-else-if="!(product.stock > 0 || product.pre_order)" :product="product" />
                    </div>

                    <LinkIris v-else-if="!showSizesTable" :href="urlLoginWithRedirect()"
                        class="block w-full rounded border px-3 py-2 text-center text-sm text-gray-600"
                        :style="getStyles(fieldValue?.buttonLogin?.properties, screenType)">
                        {{ ctrans("Login or Register for Wholesale Prices") }}
                    </LinkIris>
                </div>

                <LinkIris v-if="layout?.iris?.is_logged_in && fieldValue?.setting?.appointment && fieldValue?.appointment_data?.link?.href"
                    :href="fieldValue?.appointment_data?.link?.href" :type="fieldValue?.appointment_data?.link?.type" :target="fieldValue?.appointment_data?.link?.target">
                    <div class="group my-2 flex w-full items-center gap-3 rounded-lg border border-gray-200 bg-[#F4F4F4] px-4 py-2 transition hover:border-gray-300 hover:bg-gray-100">
                        <FontAwesomeIcon :icon="faMapMarkerAlt" class="shrink-0 text-gray-600 transition group-hover:text-gray-800" fixed-width />
                        <span class="max-w-[420px] truncate text-sm font-medium text-gray-800 underline">
                            <div v-html="fieldValue?.appointment_data?.text" />
                        </span>
                    </div>
                </LinkIris>

                <VariantSizeOrderingTable v-if="showSizesTable" :listProducts="listProducts" :axisLabel="variantAxisLabel"
                    :productName="product.name" :isLoggedIn="Boolean(layout?.iris?.is_logged_in)" />

                <div v-else-if="!showPriceLadder && listProducts && listProducts.length > 0" class="mt-5">
                    <div v-if="selectedVariantLabel" class="mb-1 text-sm">
                        <span v-if="variantAxisLabel" class="font-semibold">{{ variantAxisLabel }}:</span>
                        <span class="ml-1">{{ selectedVariantLabel }}</span>
                    </div>

                    <div class="group/variants relative px-5">
                        <button v-show="!isVariantSwiperLocked" ref="variantPrevEl" type="button"
                            class="absolute left-0 top-1/2 z-10 -translate-y-1/2 text-gray-500 hover:text-gray-800 opacity-0 group-hover/variants:opacity-100 transition-opacity">
                            <FontAwesomeIcon :icon="faChevronLeft" class="text-sm" fixed-width />
                        </button>

                        <button v-show="!isVariantSwiperLocked" ref="variantNextEl" type="button"
                            class="absolute right-0 top-1/2 z-10 -translate-y-1/2 text-gray-500 hover:text-gray-800 opacity-0 group-hover/variants:opacity-100 transition-opacity">
                            <FontAwesomeIcon :icon="faChevronRight" class="text-sm" fixed-width />
                        </button>

                        <Swiper :modules="[Navigation]" :navigation="variantNavigation" :space-between="8"
                            :slides-per-view="4" :grab-cursor="true"
                            @swiper="syncVariantNavigationState" @resize="syncVariantNavigationState"
                            @breakpoint="syncVariantNavigationState" @lock="syncVariantNavigationState"
                            @unlock="syncVariantNavigationState">
                            <SwiperSlide v-for="item in listProducts" :key="item.id">
                                <button @click="onSelectProduct(item)" :disabled="item.code === product.code"
                                    class="group relative flex w-full flex-col overflow-hidden rounded-lg border bg-[#F4F4F4] transition"
                                    :class="item.code === product.code ? 'ring-1 primary' : 'border-gray-200 hover:border-gray-300'">
                                    <div class="relative aspect-square w-full overflow-hidden bg-gray-50">
                                        <Image v-if="item?.web_images?.main?.original" :src="item.web_images.main.original"
                                            :alt="item.code" loading="lazy"
                                            class="absolute inset-0 h-full w-full object-contain transition-transform duration-300 ease-out group-hover:scale-110" />

                                        <FontAwesomeIcon v-else :icon="faImage"
                                            class="absolute inset-0 m-auto text-xl text-gray-300" fixed-width />
                                    </div>

                                    <div v-if="item.variant_label" class="p-1">
                                        <span class="block text-[11px] font-medium px-2 py-0.5 rounded text-center truncate bg-gray-100 text-gray-700">
                                            {{ item.variant_label }}
                                        </span>
                                    </div>
                                </button>
                            </SwiperSlide>
                        </Swiper>
                    </div>
                </div>

                <div v-if="layout?.iris?.is_logged_in && fieldValue?.delivery_info?.text" class="mt-4 text-sm font-medium">
                    <div v-html="fieldValue?.delivery_info?.text" />
                </div>

                <div v-if="fieldValue?.setting?.product_specs && hasSpecifications" class="spec-card mt-2">
                    <div class="spec-card-header">{{ ctrans("Product Specification") }}</div>

                    <div class="spec-card-body">
                        <div v-for="row in specificationRows" :key="row.key" class="spec-row">
                            <div class="spec-label">{{ row.label }}</div>
                            <div class="spec-value">{{ row.value }}</div>
                        </div>

                        <div v-if="product?.components?.length" class="py-1">
                            <div class="spec-label mb-1">{{ ctrans("Contents") }}</div>
                            <ProductComponentsList :components="product.components" class="text-xs text-gray-600" />
                        </div>

                        <div v-if="countriesOfOrigin.length" class="spec-row">
                            <div class="spec-label">{{ ctrans('Origin Country') }}</div>
                            <div class="spec-value flex  gap-1 justify-end align-end">
                                <div v-for="country in countriesOfOrigin" :key="country.code" class="flex items-center gap-2">
                                    <img :src="'/flags/' + country.code.toLowerCase() + '.png'" :alt="country.name"
                                        :title="country.name" loading="lazy" decoding="async" class="h-4 w-auto" />
                                    <span>{{ country.name }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="fieldValue?.setting?.product_specs && documentations.length" class="spec-card mt-2">
                    <div class="spec-card-header">{{ ctrans("Product Documentations") }}</div>

                    <div class="spec-card-body">
                        <div v-for="item in documentations" :key="`${item.label}-${item.caption}`" class="spec-row">
                            <div class="spec-label">{{ item.label }}</div>
                            <div class="spec-value flex items-center justify-end gap-2">
                                <a :href="item.url" target="_blank" download class="doc-download">
                                    {{ ctrans("Download File") }}
                                    <FontAwesomeIcon :icon="getIcon(extractFileType(item.mime_type))" fixed-width />
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-2 space-y-3">
                    <InformationSideProduct v-if="fieldValue?.setting?.information && fieldValue?.information?.length"
                        :informations="fieldValue.information" :styleData="fieldValue?.information_style" />

                    <div v-if="showSecurePayments">
                        <button type="button" @click="toggleSecurePayments"
                            class="mb-1 flex w-full items-center justify-between border-b border-gray-400 py-1 font-bold text-[#1F2937]"
                            :aria-expanded="isSecurePaymentsOpen"
                            :style="getStyles(fieldValue?.information_style?.title)">
                            <h2 class="!text-base">{{ ctrans("Secure Payments") }}</h2>
                            <FontAwesomeIcon :icon="faChevronDown" class="text-sm text-gray-500 transition-transform duration-200"
                                :class="{ 'rotate-180': isSecurePaymentsOpen }" fixed-width />
                        </button>

                        <div v-if="isSecurePaymentsOpen" class="flex flex-wrap items-center justify-center gap-6 px-4 py-3">
                            <img v-for="logo in fieldValue.paymentData" :key="logo.value ?? logo.code" :src="logo.image"
                                :alt="ctrans('Logo of :paymentLabel', { paymentLabel: logo.name })"
                                loading="lazy" decoding="async" class="h-4 px-1" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div class="bg-white sm:hidden">
        <Product2Image :images="validImages" :video="videoSetup?.url" />

        <div class="space-y-5 px-4 py-4">
            <div>
                <GoldenProductBadge v-if="product.is_golden_product" class="mb-2" />

                <div class="flex items-start justify-between gap-x-3">
                    <p class="text-xl font-bold">
                        <span v-if="product.units > 1">{{ product.units }}x</span>
                        {{ product.name }}
                    </p>

                    <div v-if="layout?.retina?.type !== 'dropshipping' && layout?.iris?.is_logged_in">
                        <LoadingIcon v-if="isLoadingFavourite" class="text-gray-400" />
                        <FontAwesomeIcon v-else :icon="customerData?.is_favourite ? fasHeart : faHeart"
                            class="cursor-pointer text-xl transition"
                            :class="customerData?.is_favourite ? 'text-pink-500' : 'text-pink-300 hover:text-pink-400'"
                            @click="customerData?.is_favourite ? onUnselectFavourite(product) : onAddFavourite(product)" fixed-width />
                    </div>
                </div>

                <div class="mt-2 mb-1 text-sm font-medium text-gray-600">
                    {{ ctrans("Product code") }}: {{ product.code }}
                </div>

                <div v-if="layout?.iris?.is_logged_in" class="flex items-center gap-2 text-sm">
                    <StockInfoPopover :product="product">
                        <FontAwesomeIcon :icon="faCircle" class="text-[10px]"
                            :class="product.stock > 0 ? 'text-green-600' : (product.pre_order ? 'text-amber-600' : 'text-red-600')" fixed-width />
                        <span>{{ product.stock > 0 ? ctrans("In stock") : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock")) }}</span>
                    </StockInfoPopover>
                </div>
            </div>

            <template v-if="layout?.iris?.is_logged_in">
                <div class="grid grid-cols-5 text-sm">
                    <div class="col-span-3 flex items-end">
                        <div class="w-full border-b border-gray-300 pb-1">{{ ctrans("Price") }} ({{ ctrans("Excl. Tax") }})</div>
                    </div>

                    <div v-if="product.rrp_per_unit > 0" class="col-span-2 text-right">
                        <div class="border-b border-gray-300 pb-1">{{ ctrans("RRP") }}</div>
                    </div>

                    <div class="col-span-3 space-y-1.5 pt-1.5">
                        <div>
                            <span class="font-bold">{{ locale.currencyFormat(currency?.code, product.price || 0) }}</span>
                            <template v-if="product.units > 0 && product.units != 1">
                                ({{ locale.currencyFormat(currency?.code, product.price_per_unit || 0) }}/{{ product.unit }})
                            </template>
                            <template v-else>/{{ product.unit }}</template>
                        </div>

                        <div v-if="bestOffer" :class="discountedPriceColorClass">
                            <span class="font-bold">{{ locale.currencyFormat(currency?.code, product.discounted_price || 0) }}</span>
                            <template v-if="product.units > 0 && product.units != 1">
                                ({{ locale.currencyFormat(currency?.code, product.discounted_price_per_unit || 0) }}/{{ product.unit }})
                            </template>
                            <template v-else>/{{ product.unit }}</template>
                        </div>
                    </div>

                    <div v-if="product.rrp_per_unit > 0" class="col-span-2 pt-1.5 text-right">
                        {{ locale.currencyFormatRrp(currency?.code, product.rrp_per_unit || 0) }}/{{ product.unit }}
                    </div>
                </div>

                <div class="flex items-start justify-between">
                    <div v-if="offersData?.number_offers > 0" class="offers flex flex-col items-start gap-1">
                        <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                            <GRAmnestyPriceLabel v-if="layout?.user?.gr_data?.amnesty" :offer="bestOffer" />
                            <MemberPriceLabel v-else-if="isMemberPriceActive" :offer="bestOffer" />
                            <NonMemberPriceLabel v-else :product="product" />
                        </template>

                        <DiscountByType v-if="showDiscount" template="products_triggers_label" :offers_data="offersData" :isGoldenProduct="product?.is_golden_product" />

                        <DiscountByType v-if="isPurchasable && bestOffer?.type !== 'Category Quantity Ordered Order Interval'"
                            template="max_discount" :offers_data="offersData" />
                    </div>

                    <div v-if="product.rrp_per_unit > 0" class="ml-auto flex items-end text-sm">
                        <span @click="_popoverProfitMobile?.toggle">{{ ctrans("Profit") }}</span>:
                        <span class="ml-1 font-bold text-green-500">
                            {{ locale.currencyFormat(currency?.code, displayedProfit || 0) }} ({{ displayedMargin }})
                        </span>
                        <span class="ml-1 cursor-pointer opacity-60 hover:opacity-100" @click="_popoverProfitMobile?.toggle">
                            <FontAwesomeIcon :icon="faPlusCircle" fixed-width aria-hidden="true" />
                        </span>

                        <Popover ref="_popoverProfitMobile" class="max-w-[90vw]">
                            <ProfitCalculationList :product="fieldValue.product" />
                        </Popover>
                    </div>
                </div>
            </template>

            <VariantPriceLadder
                v-if="showPriceLadder"
                :options="ladderOptions"
                :productId="product.id"
                :quantity="orderedQuantity"
                :currencyCode="product.currency_code ?? currency?.code"
                :isSubmitting="isMobileStepSyncing"
                @selectOption="(option) => onSelectLadderOption(option, onSelectStepQuantityMobile)" />

            <StepDiscountOffer
                v-else-if="!showSizesTable && layout?.iris?.is_logged_in && isPurchasable && product.step_discount?.steps?.length"
                :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff" :currencyCode="product.currency_code ?? currency?.code"
                :originalPrice="product.price" :unit="product.unit" :units="product.units"
                :quantity="orderedQuantity" :isSubmitting="isMobileStepSyncing"
                @selectQuantity="onSelectStepQuantityMobile" />

            <button v-if="layout?.iris?.is_logged_in && product.stock <= 0 && !product.pre_order && layout?.outboxes?.oos_notification?.state === 'active'"
                @click="customerData?.back_in_stock ? onUnselectBackInStock(product) : onAddBackInStock(product)"
                class="inline-flex items-center gap-2 rounded-full border bg-gray-100 px-3 py-1.5 text-sm">
                <LoadingIcon v-if="isLoadingRemindBackInStock" />
                <FontAwesomeIcon v-else :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope"
                    :class="customerData?.back_in_stock ? 'text-green-600' : 'text-gray-600'" fixed-width />
                <span>{{ customerData?.back_in_stock ? ctrans("Notified") : ctrans("Remind me") }}</span>
            </button>

            <VariantSizeOrderingTable v-if="showSizesTable" :listProducts="listProducts" :axisLabel="variantAxisLabel"
                :productName="product.name" :isLoggedIn="Boolean(layout?.iris?.is_logged_in)" />

            <template v-if="layout?.iris?.is_logged_in">
                <PreOrderInfo v-if="layout?.iris?.is_logged_in && product.pre_order && !(product.stock > 0)" class="mb-3" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />
                <EcomAddToBasketv2 v-if="!showSizesTable && (product.stock > 0 || product.pre_order)" ref="_mobileAddToBasket" v-model:product="product"
                    :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff" :key="keyCustomer" :holdQuantity="showPriceLadder" :sizeLabel="currentSizeLabel"
                    :buttonStyle="getStyles(fieldValue?.button?.properties, screenType)" class="button-basket w-full" />
                <ButtonOutOfStock :customerData="customerData" v-else-if="!(product.stock > 0 || product.pre_order)" :product="product" />
            </template>

            <LinkIris v-else-if="!showSizesTable" :href="urlLoginWithRedirect()"
                class="block w-full rounded border px-3 py-2 text-center text-sm text-gray-600">
                {{ ctrans("Login or Register for Wholesale Prices") }}
            </LinkIris>

            <div v-if="!showPriceLadder && !showSizesTable && listProducts?.length && selectedVariantLabel" class="text-sm">
                <span v-if="variantAxisLabel" class="font-semibold">{{ variantAxisLabel }}:</span>
                <span class="ml-1">{{ selectedVariantLabel }}</span>
            </div>

            <Swiper v-if="!showPriceLadder && !showSizesTable && listProducts?.length" :slides-per-view="2.4" :space-between="12">
                <SwiperSlide v-for="item in listProducts" :key="item.id">
                    <button @click="onSelectProduct(item)" :disabled="item.code === product.code"
                        class="w-full overflow-hidden rounded-xl border">
                        <div class="relative aspect-square bg-gray-50">
                            <Image v-if="item?.web_images?.main?.original" :src="item.web_images.main.original"
                                class="absolute inset-0 h-full w-full object-contain" />
                        </div>
                        <div class="truncate p-1 text-center text-xs">
                            {{ item.variant_label }}
                        </div>
                    </button>
                </SwiperSlide>
            </Swiper>

            <div v-if="productTags.length" class="flex flex-wrap gap-2 text-xs text-gray-500">
                <div v-for="tag in productTags" :key="tag.id" class="flex items-center gap-1">
                    <Image v-if="tag.image" :src="tag.image" :alt="tag.name" class="h-[15px] w-[15px] object-cover" />
                    <FontAwesomeIcon v-else :icon="faDotCircle" fixed-width />
                    <span>{{ tag.label || tag.name }}</span>
                </div>
            </div>

            <div class="mt-2">
                <LinkIris v-if="layout?.iris?.is_logged_in && fieldValue?.setting?.appointment && fieldValue?.appointment_data?.link?.href"
                    :href="fieldValue?.appointment_data?.link?.href" :type="fieldValue?.appointment_data?.link?.type" :target="fieldValue?.appointment_data?.link?.target">
                    <div class="flex items-center gap-3 rounded-lg border border-gray-200 bg-[#F4F4F4] px-4 py-2">
                        <FontAwesomeIcon :icon="faMapMarkerAlt" fixed-width />
                        <div v-html="fieldValue?.appointment_data?.text" class="text-sm underline" />
                    </div>
                </LinkIris>
            </div>

            <div v-if="layout?.iris?.is_logged_in && fieldValue?.delivery_info?.text"
                v-html="fieldValue.delivery_info.text" class="text-sm" />

            <div v-if="fieldValue?.setting?.product_specs && hasSpecifications" class="spec-card">
                <div class="spec-card-header">{{ ctrans("Product Specification") }}</div>

                <div class="spec-card-body">
                    <div v-for="row in specificationRows" :key="row.key" class="spec-row">
                        <div class="spec-label">{{ row.label }}</div>
                        <div class="spec-value">{{ row.value }}</div>
                    </div>

                    <div v-if="product?.components?.length" class="py-1">
                        <div class="spec-label mb-1">{{ ctrans("Contents") }}</div>
                        <ProductComponentsList :components="product.components" class="text-xs text-gray-600" />
                    </div>

                    <div v-if="countriesOfOrigin.length" class="spec-row">
                        <div class="spec-label">{{ ctrans('Origin Country') }}</div>
                        <div class="spec-value flex flex-col gap-1 justify-end align-end">
                            <div v-for="country in countriesOfOrigin" :key="country.code" class="flex items-center gap-2 ">
                                <img :src="'/flags/' + country.code.toLowerCase() + '.png'" :alt="country.name"
                                    :title="country.name" loading="lazy" decoding="async" class="h-4 w-auto" />
                                <span>{{ country.name }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="fieldValue?.setting?.product_specs && documentations.length" class="spec-card">
                <div class="spec-card-header">{{ ctrans("Product Documentations") }}</div>

                <div class="spec-card-body">
                    <div v-for="item in documentations" :key="`${item.label}-${item.caption}`" class="spec-row">
                        <div class="spec-label">{{ item.label }}</div>
                        <div class="spec-value flex flex-wrap items-center justify-end gap-2">
                            <a :href="item.url" target="_blank" download class="doc-download">
                                {{ ctrans("Download File") }}
                                <FontAwesomeIcon :icon="getIcon(extractFileType(item.mime_type))" fixed-width />
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="space-y-3">
                <InformationSideProduct v-if="fieldValue?.setting?.information && fieldValue?.information?.length"
                    :informations="fieldValue.information" :styleData="fieldValue?.information_style" />

                <div v-if="showSecurePayments">
                    <button type="button" @click="toggleSecurePayments"
                        class="mb-1 flex w-full items-center justify-between border-b border-gray-400 py-1 font-bold text-[#1F2937]"
                        :aria-expanded="isSecurePaymentsOpen"
                        :style="getStyles(fieldValue?.information_style?.title)">
                        <h2 class="!text-base">{{ ctrans("Secure Payments") }}</h2>
                        <FontAwesomeIcon :icon="faChevronDown" class="text-sm text-gray-500 transition-transform duration-200"
                            :class="{ 'rotate-180': isSecurePaymentsOpen }" fixed-width />
                    </button>

                    <div v-if="isSecurePaymentsOpen" class="flex flex-wrap items-center justify-center gap-4 rounded  px-3 py-3">
                        <img v-for="logo in fieldValue.paymentData" :key="logo.value ?? logo.code" :src="logo.image"
                            :alt="ctrans('Logo of :paymentLabel', { paymentLabel: logo.name })"
                            loading="lazy" decoding="async" class="h-4" />
                    </div>
                </div>
            </div>
        </div>
    </div>

  </div>
    <ProductDescriptionUseTab
        :fieldValue
        :screenType
        :indexBlock
        :isWorkshop
        hideAppointment
    />
</template>

<style scoped>
.button-basket :deep(.qty-price-new) {
  @apply font-semibold text-black text-base sm:text-lg md:text-xl;
}

.spec-card {
  @apply rounded-lg border border-gray-200 bg-[#F4F4F4] overflow-hidden;
}

.spec-card-header {
  @apply px-4 pt-3 pb-1 text-sm font-semibold text-black  border-gray-200;
}

.spec-card-body {
  @apply px-4 py-2;
}

.spec-row {
  @apply grid grid-cols-[40%_60%] items-center gap-2  border-gray-200 py-1 ;
}

.spec-label {
  @apply text-xs font-medium text-gray-700;
}

.spec-value {
  @apply text-right text-xs font-light leading-snug text-gray-500;
}

.doc-download {
  @apply inline-flex items-center gap-1.5 rounded-md bg-gray-800 px-2.5 py-1 text-[11px] font-medium text-white transition hover:bg-black;
}

:deep(.swiper-button-disabled) {
  @apply opacity-30 cursor-default;
}

.offers :deep(.offer-max-discount) {
  @apply bg-[#A80000] border border-red-900 text-gray-100 w-fit flex items-center
    rounded-sm px-1 py-0.5 text-sm
    sm:px-1.5 sm:py-1 sm:text-sm
    md:px-2 md:py-1;
}

.offers :deep(.offer-trigger-label) {
  @apply bg-gray-50 border border-b-4 rounded-md px-2 py-1 leading-3 text-xxs md:text-xs;
  border-color: var(--theme-color-4);
  color: var(--theme-color-4);
}

.offers :deep(.member-badge) {
  @apply bg-gray-400 rounded px-2 py-0.5 text-xs md:text-sm text-white w-fit;
}
</style>
