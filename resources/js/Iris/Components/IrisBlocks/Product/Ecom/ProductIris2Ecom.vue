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
    faPlusCircle
} from "@fal"

import {
    faHeart as fasHeart,
    faPlus,
    faMinus,
    faArrowToBottom,
    faMapMarkerAlt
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
import { Link } from "@inertiajs/vue3"
import Discount from "@/Components/Utils/Label/Discount.vue"
import DiscountByType from "@/Components/Utils/Label/DiscountByType.vue"
import MemberPriceLabel from "@/Components/Utils/Iris/Family/MemberPriceLabel.vue"
import NonMemberPriceLabel from "@/Components/Utils/Iris/Family/NonMemberPriceLabel.vue"
import GRAmnestyPriceLabel from "@/Components/Utils/Iris/Family/GRAmnestyPriceLabel.vue"
import ProfitCalculationList from "@/Components/Utils/Iris/ProfitCalculationList.vue"
import StepDiscountOffer from "@/Components/CMS/Webpage/Product1/StepDiscountOffer.vue"
import { getBestOffer } from "@/Composables/useOffers"
import { activeSpecialOfferPercentageOff } from "@/Composables/stepDiscountAgainstOffer"
import { Popover } from "primevue"

library.add(
    faCube,
    faLink,
    faPlus,
    faMinus,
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

/* ================= TYPES ================= */

interface ProductResource {
    id: number
    name: string
    code: string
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

    attachments?: any[]
    specifications?: any
}

/* ================= PROPS / EMITS ================= */

const props = defineProps<{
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
    indexBlock:number
}>()

const emit = defineEmits<{
    (e: "setFavorite", value: ProductResource): void
    (e: "unsetFavorite", value: ProductResource): void
    (e: "setBackInStock", value: ProductResource): void
    (e: "unsetBackInStock", value: ProductResource): void
    (e: "selectProduct", value: ProductResource): void
}>()

/* ================= STATE ================= */

const layout = inject<any>("layout", {})
const locale = useLocaleStore()
const keyCustomer = ref(ulid())

const expanded = ref(false)
const product = ref<ProductResource>(props.product)

watch(
    () => props.product,
    v => (product.value = v),
    { deep: true }
)

const currency = computed(() => layout?.iris?.currency)

const resolveRoute = inject<((name: string, params?: object) => string) | null>("route", null)

const marketingMaterialUrl = computed(() => {
    if (!product.value?.slug || !resolveRoute) {
        return "#"
    }

    try {
        return resolveRoute("iris.catalogue.feeds.product.download_img", { product: product.value.slug })
    } catch {
        return "#"
    }
})

/* ================= LOGIC ================= */

const groupedAttachments = computed(() => {
    if (!product.value.attachments?.length) return {}
    return product.value.attachments.reduce((acc: any, file: any) => {
        acc[file.label] ??= []
        acc[file.label].push(file)
        return acc
    }, {})
})

const countriesOfOrigin = computed(() =>
    (product.value?.specifications?.countries_of_origin || []).filter((country: any) => country?.code)
)

const offersData = computed(() => product.value?.offers_data || props.customerData?.offers_data || null)

const bestOffer = computed(() => getBestOffer(offersData.value))

const isGoldRewardCustomer = computed(() =>
    Boolean(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty)
)

const specialOfferPercentageOff = computed<number>(() =>
    activeSpecialOfferPercentageOff(bestOffer.value, offersData.value, isGoldRewardCustomer.value)
)

const isPurchasable = computed(() => Boolean(product.value?.stock && !product.value?.is_coming_soon))

const showDiscount = computed(() =>
    isPurchasable.value
    && !isGoldRewardCustomer.value
    && bestOffer.value?.type === "Category Quantity Ordered Order Interval"
)

const displayedProfit = computed(() =>
    isGoldRewardCustomer.value && props.fieldValue?.product?.discounted_profit != null
        ? props.fieldValue.product.discounted_profit
        : product.value?.profit
)

const displayedMargin = computed(() =>
    isGoldRewardCustomer.value && props.fieldValue?.product?.discounted_margin != null
        ? props.fieldValue.product.discounted_margin
        : product.value?.margin
)

const orderedQuantity = computed<number>(() =>
    Number(props.customerData?.quantity_ordered_new ?? props.customerData?.quantity_ordered ?? 0)
)

const variantAxisLabel = computed(() =>
    (props.fieldValue?.variant?.data?.variants || [])
        .map((variant: any) => variant?.label)
        .filter(Boolean)
        .join(" / ")
)

const selectedVariantLabel = computed(() =>
    props.listProducts?.find(item => item.code === product.value.code)?.variant_label
    || product.value.variant_label
    || ""
)

const toggleExpanded = () => {
    expanded.value = !expanded.value
}

/* ===== FIXED HANDLERS ===== */

const onAddFavourite = (p: ProductResource) => {
    emit("setFavorite", p)
}

const onUnselectFavourite = (p: ProductResource) => {
    emit("unsetFavorite", p)
}

const onAddBackInStock = (p: ProductResource) => {
    emit("setBackInStock", p)
}

const onUnselectBackInStock = (p: ProductResource) => {
    emit("unsetBackInStock", p)
}

const onSelectProduct = (p: ProductResource) => {
    emit("selectProduct", p)
}

const extractFileType = (mime = "") =>
    mime.split("/")[1]?.split("+")[0]?.toLowerCase() || ""

const getIcon = (type: string) => {
    if (type === "pdf") return faFilePdf
    if (["doc", "docx", "msword"].includes(type)) return faFileWord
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
    <!-- DESKTOP -->
    <div :id="fieldValue?.id ? fieldValue?.id  : 'product-iris-2-ecom'+indexBlock"  component="product-iris-2-ecom"
        class="mx-auto max-w-7xl py-8 text-gray-800 overflow-hidden px-6 hidden sm:block" :style="{
            ...getStyles(layout?.app?.webpage_layout?.container?.properties, screenType),
            marginLeft: 'auto',
            marginRight: 'auto'
        }">
        <div class="grid grid-cols-12 gap-x-10 mb-2">
            <!-- LEFT: Images -->
            <div class="col-span-7">
                <div class="py-1 w-full">
                    <Product2Image :images="validImages" :video="videoSetup?.url" />

                    <a :href="marketingMaterialUrl"
                        rel="nofollow"
                        class="
                        group
                        flex items-center gap-3
                        py-2 px-4 mt-4 w-fit
                        border rounded-lg bg-[#f9f8f5]
                        transition
                        hover:bg-gray-100 hover:border-gray-300
                    ">
                        <FontAwesomeIcon :icon="faArrowToBottom"
                            class="text-gray-600 transition group-hover:text-gray-800 shrink-0" fixed-width />

                        <span class="
                            font-medium text-sm text-gray-800
                            truncate max-w-[420px]
                        " :title="`${ctrans('Download Marketing Materials for')} ${product.name}`">
                            {{ ctrans('Download Marketing Materials for') }} {{ product.name }}
                        </span>
                    </a>
                </div>
            </div>

            <!-- RIGHT: Product Info -->
            <div class="col-span-5 self-start">
                <div class="relative flex justify-between items-start mb-4">
                    <div class="w-full">

                        <div class="text-xl text-black font-bold w-[80%]">
                            <span v-if="product.units > 1">{{ product.units }}x</span> {{ product.name }}
                        </div>


                        <!-- STOCK SECTION -->
                        <div v-if="layout?.iris?.is_logged_in" class="flex justify-between items-center mt-2">
                            <div class="flex items-center gap-2 text-sm">
                                <StockInfoPopover :product="product">
                                    <span :class="product.stock > 0 ? 'text-green-600' : (product.pre_order ? 'text-amber-600' : 'text-red-600')">
                                        {{
                                            product.stock > 0
                                                ? `${ctrans("In stock")}`
                                                : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock"))
                                        }}
                                    </span>
                                </StockInfoPopover>
                            </div>

                            <!-- REMIND ME -->
                            <button v-if="product.stock <= 0 && !product.pre_order && layout?.outboxes?.oos_notification?.state == 'active'"
                                @click="
                                    customerData?.back_in_stock
                                        ? onUnselectBackInStock(product)
                                        : onAddBackInStock(product)
                                    "
                                class="absolute right-0 bottom-2 flex items-center gap-2 px-3 py-1.5 text-sm rounded-full border bg-gray-100 hover:bg-gray-200">
                                <LoadingIcon v-if="isLoadingRemindBackInStock" />
                                <FontAwesomeIcon v-else
                                    :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope"
                                    :class="customerData?.back_in_stock ? 'text-green-600' : 'text-gray-600'" fixed-width />
                                <span>
                                    {{
                                        customerData?.back_in_stock
                                            ? ctrans("will be notified when in Stock")
                                            : ctrans("Remind me")
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- FAVOURITE -->
                    <div v-if="layout?.retina?.type !== 'dropshipping' && layout?.iris?.is_logged_in">
                        <LoadingIcon v-if="isLoadingFavourite" class="text-gray-500 text-2xl" />
                        <div v-else class="cursor-pointer text-2xl" @click="
                            customerData?.is_favourite
                                ? onUnselectFavourite(product)
                                : onAddFavourite(product)
                            ">
                            <FontAwesomeIcon v-if="customerData?.is_favourite" :icon="fasHeart" class="text-pink-500" fixed-width />
                            <FontAwesomeIcon v-else :icon="faHeart" class="text-pink-300 hover:text-pink-400" fixed-width />
                        </div>
                    </div>
                </div>

                <!-- Section: Discounts -->
                <div v-if="Object.keys(customerData?.offers_data || {})?.length" class="w-full my-2">
                   <!--  <Discount :offers_data="customerData?.offers_data" class="justify-center" template="agnes_and_cat" /> -->
                </div>


                <div class="flex justify-between items-start gap-4">
                    <!-- Section: Price -->
                    <div>
                        <div class="text-2xl font-bold leading-tight text-black"
                            :class="bestOffer ? 'line-through !text-xl font-semibold' : ''">
                            {{ locale.currencyFormat(currency?.code, product.price || 0) }}
                        </div>

                        <!-- Section: Discounted price -->
                        <div v-if="bestOffer" class="text-2xl font-bold leading-tight text-black">
                            {{ locale.currencyFormat(currency?.code, product.discounted_price || 0) }}
                        </div>

                        <div class="text-sm text-black">
                            ({{ locale.currencyFormat(currency?.code, (bestOffer ? product.discounted_price_per_unit :
                                product.price_per_unit) || 0) }}/{{ product.unit }})
                        </div>
                    </div>

                    <!-- Section: RRP -->
                    <div class="text-right">
                        <template v-if="product.rrp_per_unit > 0">
                            <p class="text-xs text-black leading-tight">{{ ctrans("Retail Price") }}:</p>
                            <p class="text-xs text-black leading-tight font-semibold">
                                {{ locale.currencyFormatRrp(currency?.code, product.rrp_per_unit || 0) }}/{{ product.unit }}
                            </p>
                        </template>

                        <p v-if="product.rrp_per_unit > 0" class="mt-2 text-xs text-black leading-tight">{{ ctrans("Profit") }}:</p>
                        <div v-if="product.rrp_per_unit > 0" class="flex items-baseline justify-end gap-1 text-black">
                            <span class="text-xs font-semibold">
                                {{ locale.currencyFormat(currency?.code, displayedProfit || 0) }}
                            </span>
                            <span class="text-xs">({{ displayedMargin }})</span>

                            <span v-if="layout?.iris?.is_logged_in" class="cursor-pointer opacity-60 hover:opacity-100"
                                @click="_popoverProfit?.toggle" @mouseenter="_popoverProfit?.show"
                                @mouseleave="_popoverProfit?.hide">
                                <FontAwesomeIcon :icon="faPlusCircle" fixed-width aria-hidden="true" />
                            </span>

                            <Popover ref="_popoverProfit" class="max-w-[90vw] md:max-w-none sm:min-w-[350px]">
                                <ProfitCalculationList :product="fieldValue.product" />
                            </Popover>
                        </div>
                    </div>
                </div>

                <!-- Section: Member/Non member price, offer labels -->
                <div v-if="layout?.iris?.is_logged_in && offersData?.number_offers > 0"
                    class="offers flex flex-col items-start gap-1 mt-2">
                    <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                        <GRAmnestyPriceLabel v-if="layout?.user?.gr_data?.amnesty" :offer="bestOffer" />
                        <MemberPriceLabel v-else-if="isGoldRewardCustomer" :offer="bestOffer" />
                        <NonMemberPriceLabel v-else :product="product" />
                    </template>

                    <DiscountByType v-if="showDiscount" template="products_triggers_label" :offers_data="offersData" :isGoldenProduct="product?.is_golden_product" />

                    <DiscountByType
                        v-if="isPurchasable && bestOffer?.type !== 'Category Quantity Ordered Order Interval'"
                        template="max_discount" :offers_data="offersData" />
                </div>

                <!-- Section: Step discount (buy more, save more) -->
                <StepDiscountOffer
                    v-if="layout?.iris?.is_logged_in && isPurchasable && product.step_discount?.steps?.length"
                    class="mt-3" :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff"
                    :currencyCode="product.currency_code ?? currency?.code" :originalPrice="product.price"
                    :unit="product.unit" :units="product.units" :quantity="orderedQuantity" :isSubmitting="isDesktopStepSyncing"
                    @selectQuantity="onSelectStepQuantityDesktop" />


                <!-- ADD TO CART -->
                <div class="flex gap-2 mt-4 mb-4">
                    <div v-if="layout?.iris?.is_logged_in" class="w-full">
                        <PreOrderInfo v-if="layout?.iris?.is_logged_in && product.pre_order && !(product.stock > 0)" class="mb-3" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />
                        <EcomAddToBasketv2 v-if="product.stock > 0 || product.pre_order" ref="_desktopAddToBasket" v-model:product="product" :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff" :key="keyCustomer" :buttonStyle="getStyles(fieldValue?.button?.properties, screenType)"  class="button-basket"/>
                        <ButtonOutOfStock :customerData="customerData" v-else :product="product" />
                    </div>

                    <LinkIris v-else :href="urlLoginWithRedirect()"
                        class="w-full block text-center border text-sm px-3 py-2 rounded text-gray-600"
                        :style="getStyles(fieldValue?.buttonLogin?.properties, screenType)">
                        {{ ctrans("Login or Register for Wholesale Prices") }}
                    </LinkIris>
                </div>


                <div v-if="listProducts && listProducts.length > 0" class="mb-4">
                    <div v-if="selectedVariantLabel" class="text-sm mb-1">
                        <span v-if="variantAxisLabel" class="font-semibold">{{ variantAxisLabel }}:</span>
                        <span class="ml-1">{{ selectedVariantLabel }}</span>
                    </div>

                    <div class="group/variants relative px-5">
                        <button v-show="!isVariantSwiperLocked" ref="variantPrevEl" type="button"
                            class="absolute left-0 top-1/2 -translate-y-1/2 z-10 text-gray-500 hover:text-gray-800 opacity-0 group-hover/variants:opacity-100 transition-opacity">
                            <FontAwesomeIcon :icon="faChevronLeft" class="text-sm" fixed-width />
                        </button>

                        <button v-show="!isVariantSwiperLocked" ref="variantNextEl" type="button"
                            class="absolute right-0 top-1/2 -translate-y-1/2 z-10 text-gray-500 hover:text-gray-800 opacity-0 group-hover/variants:opacity-100 transition-opacity">
                            <FontAwesomeIcon :icon="faChevronRight" class="text-sm" fixed-width />
                        </button>

                        <Swiper :modules="[Navigation]" :navigation="variantNavigation" :space-between="8"
                            :slides-per-view="4" :grab-cursor="true" :breakpoints="{
                            640: { slidesPerView: 4 },
                            768: { slidesPerView: 4 },
                            1024: { slidesPerView: 4 }
                        }"
                            @swiper="syncVariantNavigationState" @resize="syncVariantNavigationState"
                            @breakpoint="syncVariantNavigationState" @lock="syncVariantNavigationState"
                            @unlock="syncVariantNavigationState">
                            <SwiperSlide v-for="item in listProducts" :key="item.id">
                                <button @click="onSelectProduct(item)" :disabled="item.code === product.code" class="group relative w-full rounded-lg border bg-white
                     overflow-hidden transition flex flex-col" :class="item.code === product.code
                        ? 'ring-1 primary'
                        : 'border-gray-200 hover:border-gray-300'">
                                    <!-- IMAGE AREA -->
                                    <div class="relative w-full aspect-square bg-gray-50 overflow-hidden">
                                        <Image v-if="item?.web_images?.main?.original" :src="item.web_images.main.original"
                                            :alt="item.code" loading="lazy" class="absolute inset-0 w-full h-full object-contain
                         transition-transform duration-300 ease-out
                         group-hover:scale-110" />

                                        <FontAwesomeIcon v-else :icon="faImage"
                                            class="absolute inset-0 m-auto text-gray-300 text-xl" fixed-width />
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



                <LinkIris v-if="layout?.iris?.is_logged_in && fieldValue?.setting?.appointment && fieldValue?.appointment_data?.link?.href"
                    :href="fieldValue?.appointment_data?.link?.href" :type="fieldValue?.appointment_data?.link?.type"
                    class="">
                    <div
                        class="group flex items-center gap-3 py-2 px-4 mt-4 w-full border rounded-lg bg-[#f9f8f5] transition hover:bg-gray-100 hover:border-gray-300  my-2">
                        <FontAwesomeIcon :icon="faMapMarkerAlt"
                            class="text-gray-600 transition group-hover:text-gray-800 shrink-0" fixed-width />

                        <span class="
                             font-medium text-sm underline text-gray-800
                            truncate max-w-[420px]
                        " :title="`${ctrans('Download Marketing Materials for')} ${product.name}`">
                            <div v-html="fieldValue?.appointment_data?.text"></div>
                        </span>
                    </div>
                </LinkIris>

                


                <div v-if="layout?.iris?.is_logged_in && fieldValue?.delivery_info?.text" class="text-sm font-medium">
                    <div v-html="fieldValue?.delivery_info?.text"></div>
                </div>


                <div v-if="fieldValue.setting?.payments_and_policy && fieldValue.paymentData" class="my-2">
                    <div class="flex flex-wrap items-center gap-6 py-2">
                        <img v-for="logo in fieldValue.paymentData" :key="logo.code" :src="logo.image" :alt="logo.code"
                            loading="lazy" decoding="async"
                            class="h-4 px-1" />
                    </div>
                </div>

                <div v-if="fieldValue?.setting?.product_specs" class="my-2">
                    <div class="border rounded-lg bg-[#f9f8f5] p-4">
                        <div class="font-semibold text-base mb-2 text-black">{{ ctrans("Product Specification") }}</div>

                        <div class="w-full">

                            <!-- Origin -->
                            <div v-if="product?.specifications?.origin" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Origin') }}</div>
                                <div class="spec-cell">{{ product.specifications.origin }}</div>
                            </div>

                            <!-- Net Weight -->
                            <div v-if="product?.specifications?.marketing_weight" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Net Weight') }}</div>
                                <div class="spec-cell">
                                    {{ product.specifications.marketing_weight }} g/{{ product.specifications.unit }}
                                </div>
                            </div>

                            <!-- Shipping Weight -->
                            <div v-if="product?.specifications?.gross_weight" class="spec-row">
                                <div class="spec-cell">{{ ctrans("Shipping Weight") }}</div>
                                <div class="spec-cell">{{ product.specifications.gross_weight }} g</div>
                            </div>

                            <!-- Dimensions -->
                            <div v-if="product?.specifications?.dimensions" class="spec-row">
                                <div class="spec-cell">{{ ctrans("Dimensions") }}</div>
                                <div class="spec-cell">{{ product.specifications.dimensions }}</div>
                            </div>

                            <!-- Ingredients -->
                            <div v-if="product?.specifications?.ingredients" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Materials/Ingredients') }}</div>
                                <div class="spec-cell">{{ product.specifications.ingredients }}</div>
                            </div>

                            <div v-if="product?.components?.length" class="py-2">
                                <div class="spec-cell mb-1">{{ ctrans("Contents") }}</div>
                                <ProductComponentsList :components="product.components" class="px-2 text-xs" />
                            </div>

                            <!-- Barcode -->
                            <div v-if="product?.specifications?.barcode" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Barcode') }}</div>
                                <div class="spec-cell">{{ product.specifications.barcode }}</div>
                            </div>

                            <!-- CPNP -->
                            <div v-if="product?.specifications?.cpnp" class="spec-row">
                                <div class="spec-cell">{{ ctrans('cpnp') }}</div>
                                <div class="spec-cell">{{ product.specifications.cpnp }}</div>
                            </div>

                            <!-- Origin Country -->
                            <div v-if="countriesOfOrigin.length" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Origin Country') }}</div>

                                <div class="spec-cell flex flex-col gap-1">
                                    <div v-for="country in countriesOfOrigin" :key="country.code"
                                        class="flex items-center gap-2">
                                        <img :src="'/flags/' + country.code.toLowerCase() + '.png'"
                                            :alt="country.name" :title="country.name" loading="lazy" decoding="async"
                                            class="h-4 w-auto" />
                                        <span>{{ country.name }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Attachments -->
                            <div v-for="(items, label) in groupedAttachments" :key="label" class="spec-row">
                                <div class="spec-cell">{{ label }}</div>

                                <div class="spec-cell space-y-1">
                                    <div v-for="item in items" :key="item.caption"
                                        class="text-xs font-thin text-blue-600 underline cursor-pointer flex items-center">
                                        <a :href="item.url" target="_blank" class="flex items-center">
                                            <FontAwesomeIcon :icon="getIcon(extractFileType(item.mime_type))"
                                                class="mr-1" fixed-width />
                                            {{ item.caption }}.{{ extractFileType(item.mime_type) }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- DESCRIPTION -->
        <div class="mt-6 text-sm text-gray-800">
            <div v-html="product.description" />

            <div v-if="expanded" class="text-sm text-gray-700 my-1">
                <div class="prose prose-sm text-gray-700 max-w-none" v-html="product.description_extra" />
            </div>

            <button v-if="product.description_extra" @click="toggleExpanded" class="mt-2 text-sm underline">
                {{ expanded ? ctrans("Show Less") : ctrans("Read More") }}
            </button>
        </div>
    </div>


    <!-- ================= MOBILE ================= -->
    <div class="sm:hidden bg-white">

        <!-- IMAGES -->
        <Product2Image :images="validImages" :video="videoSetup?.url" />

        <div class="px-4 py-4 space-y-5">

            <h1 class="!text-xl font-bold leading-tight">
                <span v-if="product.units > 1">{{ product.units }}x</span>
                {{ product.name }}
            </h1>

            <div v-if="layout?.iris?.is_logged_in" class="flex items-center justify-between mt-1">
                <!-- STOCK -->
                <StockInfoPopover :product="product">
                    <span class="text-sm font-medium" :class="product.stock > 0 ? 'text-green-600' : (product.pre_order ? 'text-amber-600' : 'text-red-600')">
                        {{
                            product.stock > 0
                                ? `${ctrans('In stock')}`
                                : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock"))
                        }}
                    </span>
                </StockInfoPopover>

                <!-- FAVOURITE -->
                <div v-if="layout?.retina?.type !== 'dropshipping'">
                    <LoadingIcon v-if="isLoadingFavourite" class="text-gray-400" />
                    <FontAwesomeIcon v-else :icon="customerData?.is_favourite ? fasHeart : faHeart"
                        class="text-xl cursor-pointer transition" :class="customerData?.is_favourite
                            ? 'text-pink-500'
                            : 'text-pink-300 hover:text-pink-400'" @click="
                                customerData?.is_favourite
                                    ? onUnselectFavourite(product)
                                    : onAddFavourite(product)
                                " fixed-width />
                </div>
            </div>

            <!-- PRICE -->
            <!-- PRICE + UNIT -->
            <div class="flex justify-between items-start gap-4">
                <div>
                    <div class="text-2xl font-bold leading-tight text-black"
                        :class="bestOffer ? 'line-through !text-xl font-semibold' : ''">
                        {{ locale.currencyFormat(currency?.code, product.price || 0) }}
                    </div>

                    <!-- Section: Discounted price -->
                    <div v-if="bestOffer" class="text-2xl font-bold leading-tight text-black">
                        {{ locale.currencyFormat(currency?.code, product.discounted_price || 0) }}
                    </div>

                    <div class="text-sm text-black">
                        ({{ locale.currencyFormat(currency?.code, (bestOffer ? product.discounted_price_per_unit :
                            product.price_per_unit) || 0) }}/{{ product.unit }})
                    </div>
                </div>

                <div class="text-right">
                    <template v-if="product.rrp_per_unit > 0">
                        <p class="text-xs text-black leading-tight">{{ ctrans("Retail Price") }}:</p>
                        <p class="text-xs text-black leading-tight font-semibold">
                            {{ locale.currencyFormatRrp(currency?.code, product.rrp_per_unit || 0) }}/{{ product.unit }}
                        </p>
                    </template>

                    <p v-if="product.rrp_per_unit > 0" class="mt-2 text-xs text-black leading-tight">{{ ctrans("Profit") }}:</p>
                    <div v-if="product.rrp_per_unit > 0" class="flex items-baseline justify-end gap-1 text-black">
                        <span class="text-xs font-semibold">
                            {{ locale.currencyFormat(currency?.code, displayedProfit || 0) }}
                        </span>
                        <span class="text-xs">({{ displayedMargin }})</span>

                        <span v-if="layout?.iris?.is_logged_in" class="cursor-pointer opacity-60 hover:opacity-100"
                            @click="_popoverProfitMobile?.toggle">
                            <FontAwesomeIcon :icon="faPlusCircle" fixed-width aria-hidden="true" />
                        </span>

                        <Popover ref="_popoverProfitMobile" class="max-w-[90vw]">
                            <ProfitCalculationList :product="fieldValue.product" />
                        </Popover>
                    </div>
                </div>
            </div>

            <!-- Section: Discounts -->
            <div v-if="Object.keys(customerData?.offers_data || {})?.length" class="w-full">
                <Discount :offers_data="customerData?.offers_data" class="justify-center" template="agnes_and_cat" />
            </div>

            <!-- Section: Member/Non member price, offer labels -->
            <div v-if="layout?.iris?.is_logged_in && offersData?.number_offers > 0"
                class="offers flex flex-col items-start gap-1">
                <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                    <GRAmnestyPriceLabel v-if="layout?.user?.gr_data?.amnesty" :offer="bestOffer" />
                    <MemberPriceLabel v-else-if="isGoldRewardCustomer" :offer="bestOffer" />
                    <NonMemberPriceLabel v-else :product="product" />
                </template>

                <DiscountByType v-if="showDiscount" template="products_triggers_label" :offers_data="offersData" :isGoldenProduct="product?.is_golden_product" />

                <DiscountByType v-if="isPurchasable && bestOffer?.type !== 'Category Quantity Ordered Order Interval'"
                    template="max_discount" :offers_data="offersData" />
            </div>

            <!-- Section: Step discount (buy more, save more) -->
            <StepDiscountOffer
                v-if="layout?.iris?.is_logged_in && isPurchasable && product.step_discount?.steps?.length"
                :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff" :currencyCode="product.currency_code ?? currency?.code"
                :originalPrice="product.price" :unit="product.unit" :units="product.units" :quantity="orderedQuantity"
                :isSubmitting="isMobileStepSyncing" @selectQuantity="onSelectStepQuantityMobile" />

            <!-- STOCK + FAVOURITE -->



            <!-- REMIND ME -->
            <button v-if="product.stock <= 0 && !product.pre_order && layout?.outboxes?.oos_notification?.state === 'active'" @click="
                customerData?.back_in_stock
                    ? onUnselectBackInStock(product)
                    : onAddBackInStock(product)
                " class="flex items-center gap-2 px-3 py-2 rounded-full border bg-gray-100 text-sm">
                <LoadingIcon v-if="isLoadingRemindBackInStock" />
                <FontAwesomeIcon v-else :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope" fixed-width />
                <span>
                    {{
                        customerData?.back_in_stock
                            ? ctrans('will be notified when in Stock')
                            : ctrans('Remind me')
                    }}
                </span>
            </button>

            <!-- ADD TO CART -->
            <PreOrderInfo v-if="layout?.iris?.is_logged_in && product.pre_order && !(product.stock > 0)" class="mb-3" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />
            <EcomAddToBasketv2 v-if="product.stock > 0 || (product.pre_order && layout?.iris?.is_logged_in)" ref="_mobileAddToBasket" v-model:product="product" :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff" :key="keyCustomer" class="w-full button-basket" />
            <ButtonOutOfStock :customerData="customerData" v-else :product="product" />

            <!-- DOWNLOAD -->
            <a :href="marketingMaterialUrl"
                rel="nofollow"
                class="flex items-center gap-3 px-4 py-2 rounded-lg border bg-[#f9f8f5] ">
                <FontAwesomeIcon :icon="faArrowToBottom" fixed-width />
                <span class="text-sm font-medium truncate">
                    {{ ctrans('Download Marketing Materials for') }} {{ product.name }}
                </span>
            </a>

            <!-- VARIANTS -->
            <div v-if="listProducts?.length && selectedVariantLabel" class="text-sm">
                <span v-if="variantAxisLabel" class="font-semibold">{{ variantAxisLabel }}:</span>
                <span class="ml-1">{{ selectedVariantLabel }}</span>
            </div>

            <Swiper v-if="listProducts?.length" :slides-per-view="2.4" :space-between="12">
                <SwiperSlide v-for="item in listProducts" :key="item.id">
                    <button @click="onSelectProduct(item)" :disabled="item.code === product.code"
                        class="rounded-xl border overflow-hidden w-full">
                        <div class="aspect-square bg-gray-50 relative">
                            <Image v-if="item?.web_images?.main?.original" :src="item.web_images.main.original"
                                class="absolute inset-0 w-full h-full object-contain" />
                        </div>
                        <div class="p-1 text-xs truncate text-center">
                            {{ item.variant_label }}
                        </div>
                    </button>
                </SwiperSlide>
            </Swiper>

            <!-- APPOINTMENT -->
            <LinkIris v-if="layout?.iris?.is_logged_in && fieldValue?.setting?.appointment && fieldValue?.appointment_data?.link?.href"
                :href="fieldValue?.appointment_data?.link?.href" :type="fieldValue?.appointment_data?.link?.type">
                <div class="flex gap-3 items-center px-4 py-2 border rounded-lg bg-[#f9f8f5]">
                    <FontAwesomeIcon :icon="faMapMarkerAlt" fixed-width />
                    <div v-html="fieldValue?.appointment_data?.text" class="text-sm underline" />
                </div>
            </LinkIris>

            <!-- DELIVERY -->
            <div v-if="layout?.iris?.is_logged_in && fieldValue?.delivery_info?.text"
                v-html="fieldValue.delivery_info.text" class="text-sm" />

            <!-- PAYMENTS -->
            <div v-if="fieldValue?.setting?.payments_and_policy && fieldValue.paymentData">
                <div class="flex flex-wrap gap-4">
                    <img v-for="logo in fieldValue.paymentData" :key="logo.code" :src="logo.image" loading="lazy" decoding="async" class="h-4" />
                </div>
            </div>

            <!-- PRODUCT SPECS -->
                <div v-if="fieldValue?.setting?.product_specs">
                    <div class="border rounded-lg bg-[#f9f8f5] p-4">
                        <div class="font-semibold text-base mb-2">{{ ctrans("Product Specification") }}</div>

                        <div class="w-full">

                            <!-- Origin -->
                            <div v-if="product?.specifications?.origin" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Origin') }}</div>
                                <div class="spec-cell">{{ product.specifications.origin }}</div>
                            </div>

                            <!-- Net Weight -->
                            <div v-if="product?.specifications?.marketing_weight" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Net Weight') }}</div>
                                <div class="spec-cell">
                                    {{ product.specifications.marketing_weight }} g/{{ product.specifications.unit }}
                                </div>
                            </div>

                            <!-- Shipping Weight -->
                            <div v-if="product?.specifications?.gross_weight" class="spec-row">
                                <div class="spec-cell">{{ ctrans("Shipping Weight") }}</div>
                                <div class="spec-cell">{{ product.specifications.gross_weight }} g</div>
                            </div>

                            <!-- Dimensions -->
                            <div v-if="product?.specifications?.dimensions" class="spec-row">
                                <div class="spec-cell">{{ ctrans("Dimensions") }}</div>
                                <div class="spec-cell">{{ product.specifications.dimensions }}</div>
                            </div>

                            <!-- Ingredients -->
                            <div v-if="product?.specifications?.ingredients" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Materials/Ingredients') }}</div>
                                <div class="spec-cell">{{ product.specifications.ingredients }}</div>
                            </div>

                            <div v-if="product?.components?.length" class="py-2">
                                <div class="spec-cell mb-1">{{ ctrans("Contents") }}</div>
                                <ProductComponentsList :components="product.components" class="px-2 text-xs" />
                            </div>

                            <!-- Barcode -->
                            <div v-if="product?.specifications?.barcode" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Barcode') }}</div>
                                <div class="spec-cell">{{ product.specifications.barcode }}</div>
                            </div>

                            <!-- CPNP -->
                            <div v-if="product?.specifications?.cpnp" class="spec-row">
                                <div class="spec-cell">{{ ctrans('cpnp') }}</div>
                                <div class="spec-cell">{{ product.specifications.cpnp }}</div>
                            </div>

                            <!-- Origin Country -->
                            <div v-if="countriesOfOrigin.length" class="spec-row">
                                <div class="spec-cell">{{ ctrans('Origin Country') }}</div>

                                <div class="spec-cell flex flex-col gap-1">
                                    <div v-for="country in countriesOfOrigin" :key="country.code"
                                        class="flex items-center gap-2">
                                        <img :src="'/flags/' + country.code.toLowerCase() + '.png'"
                                            :alt="country.name" :title="country.name" loading="lazy" decoding="async"
                                            class="h-4 w-auto" />
                                        <span>{{ country.name }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Attachments -->
                            <div v-for="(items, label) in groupedAttachments" :key="label" class="spec-row">
                                <div class="spec-cell">{{ label }}</div>

                                <div class="spec-cell space-y-1">
                                    <div v-for="item in items" :key="item.caption"
                                        class="text-xs font-thin text-blue-600 underline cursor-pointer flex items-center">
                                        <a :href="item.url" target="_blank" class="flex items-center">
                                            <FontAwesomeIcon :icon="getIcon(extractFileType(item.mime_type))"
                                                class="mr-1" fixed-width />
                                            {{ item.caption }}.{{ extractFileType(item.mime_type) }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- DESCRIPTION -->
            <div class="text-sm text-gray-800">
                <div v-html="product.description" />
                <div v-if="expanded" v-html="product.description_extra" class="mt-2" />
                <button v-if="product.description_extra" @click="toggleExpanded" class="underline text-sm mt-2">
                    {{ expanded ? ctrans('Show Less') : ctrans('Read More') }}
                </button>
            </div>
        </div>
    </div>
</template>


<style scoped>
.button-basket :deep(.qty-price-new) {
  @apply font-semibold text-black text-base sm:text-lg md:text-xl;
}

.spec-row {
  @apply grid grid-cols-[42%_58%] items-start;
}

.spec-cell {
  @apply px-2 py-1 text-xs font-light leading-snug text-black;
}

.spec-row > .spec-cell:first-child {
  @apply text-black ;
}

:deep(.swiper-button-disabled) {
  @apply opacity-30 cursor-default;
}

.text-by-offer {
  @apply text-red-600;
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
