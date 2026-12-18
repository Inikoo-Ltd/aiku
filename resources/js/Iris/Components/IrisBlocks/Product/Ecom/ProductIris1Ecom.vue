<script setup lang="ts">
import { ref, inject, computed, watch, onMounted, nextTick } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCube, faLink, faHeart, faEnvelope } from "@fal"
import { faCircle, faHeart as fasHeart, faDotCircle, faPlus, faMinus, faChevronCircleLeft, faChevronCircleRight } from "@fas"
import { faEnvelopeCircleCheck } from "@fortawesome/free-solid-svg-icons"

import ImageProducts from "@/Components/Product/ImageProducts.vue"
import ProductContentsIris from "@/Components/CMS/Webpage/Product1/ProductContentIris.vue"
import InformationSideProduct from "@/Components/CMS/Webpage/Product1/InformationSideProduct.vue"

import Image from "@common/Components/Image.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import LinkIris from "@/Iris/Components/LinkIris.vue"
import EcomAddToBasketv2 from "@/Components/Iris/Products/EcomAddToBasketv2.vue"

import { ctrans } from "@/Composables/useTrans"
import StockInfoPopover from "@/Components/Iris/Products/StockInfoPopover.vue"
import ButtonOutOfStock from "@/Components/Iris/Products/ButtonOutOfStock.vue"
import PreOrderInfo from "@/Components/Iris/Products/PreOrderInfo.vue"
import { urlLoginWithRedirect } from "@/Composables/urlLoginWithRedirect"
import { pushGtmEvent, buildGtmProductPayload } from "@/Composables/useGtm"
import { getStyles } from "@/Composables/styles"
import { ulid } from "ulid"
import LabelComingSoon from "@/Components/Iris/Products/LabelComingSoon.vue"
import StepDiscountOffer from "@/Components/CMS/Webpage/Product1/StepDiscountOffer.vue"
import VariantPriceLadder from "@/Iris/Components/IrisBlocks/Product/Ecom/VariantPriceLadder.vue"
import { activeLadderOption, buildPriceLadder, type LadderOption } from "@/Composables/buildPriceLadder"
import { variantDisplayMode } from "@/Composables/variantDisplayMode"
import { Swiper, SwiperSlide } from "swiper/vue"
import "swiper/css"
import { faImage } from "@far"
import NonMemberPriceLabel from "@/Components/Utils/Iris/Family/NonMemberPriceLabel.vue"
import ProductPrices2 from "@/Components/CMS/Webpage/Product1/ProductPrices2.vue"
import { Popover } from "primevue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import MemberPriceLabel from "@/Components/Utils/Iris/Family/MemberPriceLabel.vue"
import ProfitCalculationList from "@/Components/Utils/Iris/ProfitCalculationList.vue"

import { Navigation, Thumbs } from 'swiper/modules'
// import AvailableVolOfferLabel from "@/Components/Utils/Iris/AvailableVolOfferLabel.vue"
import DiscountByType from "@/Components/Utils/Label/DiscountByType.vue"
import { getBestOffer } from "@/Composables/useOffers"
import { activeSpecialOfferPercentageOff } from "@/Composables/stepDiscountAgainstOffer"
import GRAmnestyPriceLabel from "@/Components/Utils/Iris/Family/GRAmnestyPriceLabel.vue"
import { getBestOffer as getBestOfferfromComposable } from "@/Composables/useOffers"
import ReviewsIris from "@/Iris/Components/IrisBlocks/ReviewsIris.vue"
import { Rating } from "primevue"

// Register icons
library.add(faCube, faLink, faPlus, faMinus)

interface ProductResource {
    id: number
    name: string
    code: string
    image?: { source: any }
    currency_code: string
    rpp?: number
    unit: string
    stock: number
    rating: number
    price: number
    url: string | null
    units: number
    bestseller?: boolean
    is_favourite?: boolean
    is_golden_product?: boolean
    exist_in_portfolios_channel: number[]
    is_exist_in_all_channel: boolean
}

const props = withDefaults(
    defineProps<{
        fieldValue: {
            product: {   // WebBlockProductResource
                discounted_price: number
                discounted_price_per_unit: number
                discounted_profit: number
                discounted_profit_per_unit: number
                discounted_margin: number
                is_single_trade_unit : boolean
                offers_data: {
                    number_offers: 1
                    offers: {
                        state: string
                        type: string
                        label: string
                        allowances: {
                            class: string
                            type: string
                            label: string
                            percentage_off: string
                        }[]
                        triggers_labels: string[]
                        max_percentage_discount: string
                    }[]
                    best_percentage_off: {
                        percentage_off: string
                        offer_id: number
                    }
                }
            }
            paymentData: {
                name: string
                image: string
                value: string
            }[]
        }
        webpageData?: any
        blockData?: object
        screenType: "mobile" | "tablet" | "desktop"
        validImages: object
        customerData: any
        product: ProductResource  // Catalogue\GetProductDetail (no cache)
        isLoadingRemindBackInStock: boolean
        isLoadingFavourite: boolean
        videoSetup: { url: string }
        listProducts: ProductResource[]
        indexBlock:number
        theme?: string[]
    }>(),
    {}
)
const locale = inject('locale', aikuLocaleStructure)

const emits = defineEmits<{
    (e: "setFavorite", value: any[]): void
    (e: "unsetFavorite", value: any[]): void
    (e: "setBackInStock", value: any[]): void
    (e: "unsetBackInStock", value: any[]): void
    (e: "selectProduct", value: any[]): void
}>()

const product = ref(props.product)
const layout = inject("layout", {})
const webpage_id = inject<number | null>("webpage_id", null)
const isPriceVisible = computed(() =>
    Boolean(layout?.iris?.is_logged_in)
)
const expanded = ref(false)
const keyCustomer = ref(ulid())

const toggleExpanded = () => (expanded.value = !expanded.value)

const onAddFavourite = (p: ProductResource) => emits("setFavorite", p)
const onUnselectFavourite = (p: ProductResource) => emits("unsetFavorite", p)
const onAddBackInStock = (p: ProductResource) => emits("setBackInStock", p)
const onUnselectBackInStock = (p: ProductResource) => emits("unsetBackInStock", p)
const onSelectProduct = (p: ProductResource) => emits("selectProduct", p)


watch(
    () => props.product,
    (newProduct) => {
       product.value = newProduct
    },
    { deep: true }
)


const _popoverProfit = ref(null)
const bestOffer = computed(() => {
  return getBestOffer(props.product?.offers_data)
})

const specialOfferPercentageOff = computed<number>(() =>
    activeSpecialOfferPercentageOff(
        bestOffer.value,
        props.product?.offers_data,
        Boolean(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty)
    )
)

const _desktopAddToBasket = ref<InstanceType<typeof EcomAddToBasketv2> | null>(null)
const _mobileAddToBasket = ref<InstanceType<typeof EcomAddToBasketv2> | null>(null)

const orderedQuantity = computed<number>(() =>
    Number(props.customerData?.quantity_ordered_new ?? props.customerData?.quantity_ordered ?? 0)
)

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

const patchVariantCustomerData = inject<((productId: number, patch: Record<string, any>) => void) | null>("patchVariantCustomerData", null)

const ladderOptions = computed<LadderOption[]>(() => buildPriceLadder(
    (props.listProducts ?? []) as any[],
    (item: any) => activeSpecialOfferPercentageOff(
        getBestOffer(item.offers_data),
        item.offers_data,
        Boolean(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty)
    )
))

const currentSizeLabel = computed<string | null>(() => {
    const listed = (props.listProducts ?? []).find((item: any) => item.id === product.value.id) as any

    return listed?.size_resolved ? listed.size_label : null
})

const showPriceLadder = computed<boolean>(() => variantDisplayMode(props.fieldValue?.setting, {
    sizesTable: false,
    priceLadder: Boolean(layout?.iris?.is_logged_in) && ladderOptions.value.some((option) => option.productId === product.value.id),
}) === "price_ladder")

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

const variantPrevEl = ref<HTMLElement | null>(null)
const variantNextEl = ref<HTMLElement | null>(null)

const varinatNavigation = ref({
  prevEl: null as HTMLElement | null,
  nextEl: null as HTMLElement | null,
})

const isVariantSwiperLocked = ref(true)

const syncVariantNavigationState = (swiper: any) => {
  isVariantSwiperLocked.value = swiper.isLocked ?? (swiper.isBeginning && swiper.isEnd)
}

const showDiscount = computed(() => {
    return (
        product.value?.stock &&
        !product.value?.is_coming_soon &&
        !(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty) &&
        bestOffer.value?.type === 'Category Quantity Ordered Order Interval'
    )
})


watch([variantPrevEl, variantNextEl], () => {
  if (variantPrevEl.value && variantNextEl.value) {
    varinatNavigation.value = {
      prevEl: variantPrevEl.value,
      nextEl: variantNextEl.value,
    }
  }
})

// Section: GTM / dataLayer - view_item
const pushViewItem = () => {
    if (!product.value?.code) {
        return
    }

    pushGtmEvent("view_item", buildGtmProductPayload(product.value as any, {
        currencyCode: (layout as any)?.iris?.currency?.code,
    }))
}

onMounted(async () => {
  await nextTick()
  varinatNavigation.value.prevEl = variantPrevEl.value
  varinatNavigation.value.nextEl = variantNextEl.value
  pushViewItem()
})

</script>


<template>
    <!-- DESKTOP -->
    <div :id="fieldValue?.id ? fieldValue?.id  : 'product-ecom-1'+indexBlock"  component="product-ecom-1"
        class="mx-auto max-w-7xl py-8 text-gray-800 overflow-hidden px-6 hidden sm:block mt-4 rating" :style="{
            ...getStyles(layout?.app?.webpage_layout?.container?.properties, screenType),
            marginLeft: 'auto',
            marginRight: 'auto'
        }">
        <div class="grid grid-cols-12 gap-x-10 mb-2">
            <!-- LEFT: Images -->
            <div class="col-span-7 bg-white" >
                <div class="py-1 w-full relative">
                    <ImageProducts :key="product.code" :images="validImages" :video="videoSetup?.url" :audio="product.audio" />
                </div>

                <!-- TAGS -->
                <div v-if="props?.fieldValue?.product?.is_single_trade_unit" class="flex gap-x-10 text-gray-400 text-xs mb-6 mt-4">
                    <div v-for="(tag, index) in product.tags" :key="index" class="flex items-center gap-1">
                        <FontAwesomeIcon v-if="!tag.image" :icon="faDotCircle" class="text-sm" fixed-width />
                        <Image v-else :src="tag.image" :alt="`Thumbnail tag ${index}`"
                            class="w-[15px] h-[15px] object-cover" />
                        <span>{{ ctrans(tag?.label) || tag?.label }}</span>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Product Info -->
            <div class="col-span-5 self-start">
      
                <div class="relative flex justify-between items-start mb-4 gap-x-3">
                    <div class="w-full">

                        <h1 class="text-3xl font-bold">
                            <span v-if="product.units > 1">{{ product.units }}x</span>
                            {{ product.name }}
                        </h1>

                        <div class="text-sm font-medium text-gray-600 mt-2 mb-1">
                            <div class="flex items-center justify-between">

                                <div>
                                    {{ ctrans("Product code") }}: {{ product.code }}
                                </div>

                                <div class="relative rating" v-if="fieldValue?.reviews?.review_summary > 0">
                                    <Rating :modelValue="parseInt(fieldValue?.reviews?.review_summary)" readonly :cancel="false"
                                        class="review-rating-small absolute -right-9 top-0" />
                                </div>

                                <!-- <span v-if="!layout?.iris?.is_logged_in" class="text-primary font-semibold">
                                    RRP : {{ locale.currencyFormatRrp(layout?.iris?.currency?.code, product?.rrp_per_unit) }} / {{ product.unit }}
                                </span> -->

                            </div>
                        </div>
                        

                        <!-- STOCK SECTION -->
                        <div v-if="layout?.iris?.is_logged_in" class="flex justify-between items-center">
                            <!-- Stock info -->
                            <LabelComingSoon v-if="product.status === 'coming-soon' && !product.pre_order" :product="product" />
                            <div v-else class="flex items-center gap-2 text-sm">
                                <StockInfoPopover :product="product">
                                    <FontAwesomeIcon :icon="faCircle" class="text-[10px]"
                                        :class="product.stock ? 'text-green-600' : (product.pre_order ? 'text-amber-500' : 'text-red-600')" fixed-width />
                                    <span>
                                        {{ product?.stock >= 250
                                            ? ctrans("Unlimited quantity available")
                                            : (product.stock > 0 ? ctrans("In stock") : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock")))
                                        }}
                                    </span>
                                </StockInfoPopover>
                            </div>

                            <!-- REMIND ME -->
                            <button v-if="!product.stock && !product.pre_order && layout?.outboxes?.oos_notification?.state == 'active'"
                                v-tooltip="customerData?.back_in_stock ? ctrans('You will be notify via email when the product back in stock') : ctrans('Click to be notified via email when the product back in stock')"
                                @click="() => customerData?.back_in_stock ? onUnselectBackInStock(product) : onAddBackInStock(product)"
                                class="absolute right-0 bottom-0 inline-flex items-center gap-2 rounded-full border border-gray-300 bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm transition hover:bg-gray-200 hover:border-gray-400">
                                <LoadingIcon v-if="isLoadingRemindBackInStock" />
                                <FontAwesomeIcon v-else
                                    :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope"
                                    :class="[customerData?.back_in_stock ? 'text-green-600' : 'text-gray-600']" fixed-width />
                                <span>{{ customerData?.back_in_stock ? ctrans("Notified") : ctrans("Remind me") }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- FAVOURITE -->
                    <div v-if="layout?.iris?.is_logged_in">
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

                <!-- PRICE -->
                <ProductPrices2
                    v-if="isPriceVisible"
                    :field-value="fieldValue"
                    :product="product"
                    :key="product.code"
                />

                <!-- Section: Member/Non Member label, Profit -->

                <div class="flex justify-between mt-1" v-if="layout?.iris?.is_logged_in">
                    <template v-if="product.offers_data?.number_offers > 0">
                        <div class="flex flex-col  offers">
                            <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                                <GRAmnestyPriceLabel v-if="layout?.user?.gr_data?.amnesty" :offer="bestOffer" />
                                <MemberPriceLabel v-else-if="(layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty)" :offer="bestOffer" />
                                <NonMemberPriceLabel v-else :product />
                            </template>


                            <DiscountByType  v-if="(product.stock  && !product.is_coming_soon && bestOffer?.type == 'Category Quantity Ordered Order Interval') && showDiscount" :offers_data="product?.offers_data" template="products_triggers_label" :isGoldenProduct="product?.is_golden_product" />

                            <DiscountByType
                                v-if="showDiscount && bestOffer.type == 'Category Ordered'"
                                :template="'products_triggers_label'"
                                :offers_data="product?.offers_data"
                            />

                             <DiscountByType
                                v-if="showDiscount && bestOffer.type == 'First Order Bonus'"
                                :template="'first-order'"
                                :offers_data="product?.offers_data"
                            />

                            <DiscountByType
                                v-if="(product.stock  && !product.is_coming_soon && bestOffer?.type != 'Category Quantity Ordered Order Interval')"
                                :template="'max_discount'"
                                :offers_data="product?.offers_data"
                            />
                        </div>
                        <div />
                    </template>
                </div>

                <div class="flex justify-between mt-1" v-if="layout?.iris?.is_logged_in"><div/>

                    
                    <!-- Section: Profit and the popover -->
                    <div v-if="product.rrp_per_unit > 0" class="flex justify-between items-end">
                        <span @click="_popoverProfit?.toggle">{{ ctrans("Profit") }}</span>:
                        <span class="text-green-500 ml-1 font-bold">
                            {{( layout?.user?.gr_data?.customer_is_gr ||  layout?.user?.gr_data?.amnesty) ? fieldValue.product?.discounted_margin : fieldValue.product?.margin }}
                        </span>
                        <span @click="_popoverProfit?.toggle" @mouseenter="_popoverProfit?.show" @mouseleave="_popoverProfit?.hide"
                            class="ml-1 cursor-pointer opacity-60 hover:opacity-100"
                        >
                            <FontAwesomeIcon icon="fal fa-plus-circle" class="" fixed-width aria-hidden="true" />
                        </span>

                        <!-- Popover: Question circle GR member -->
                        <Popover ref="_popoverProfit" class="max-w-[90vw] md:max-w-none sm:min-w-[350px]">
                            <ProfitCalculationList :product="fieldValue.product" />
                        </Popover>
                    </div>

                </div>

                <!-- Section: Step discount (buy more, save more) -->
                <VariantPriceLadder
                    v-if="showPriceLadder"
                    class="mt-3"
                    :options="ladderOptions"
                    :productId="product.id"
                    :quantity="orderedQuantity"
                    :currencyCode="product.currency_code ?? layout?.iris?.currency?.code"
                    :isSubmitting="isDesktopStepSyncing"
                    @selectOption="(option) => onSelectLadderOption(option, onSelectStepQuantityDesktop)"
                />

                <StepDiscountOffer
                    v-else-if="layout?.iris?.is_logged_in && product.stock && !product.is_coming_soon && product.step_discount?.steps?.length"
                    class="mt-3"
                    :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff"
                    :currencyCode="product.currency_code ?? layout?.iris?.currency?.code"
                    :originalPrice="product.price"
                    :unit="product.unit" :units="product.units"
                    :quantity="orderedQuantity"
                    :isSubmitting="isDesktopStepSyncing"
                    @selectQuantity="onSelectStepQuantityDesktop"
                />

                <PreOrderInfo v-if="product.pre_order && !(product.stock > 0) && layout?.iris?.is_logged_in" class="mt-3" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />

                <!-- Section: ADD TO CART -->
                <div class="mt-4 flex gap-2 mb-6">
                    <!-- ONLY show when NOT coming soon -->
                    <div v-if="(product.status !== 'coming-soon' || product.pre_order) && layout?.iris?.is_logged_in" class="w-full">
                        <EcomAddToBasketv2 v-if="product.stock || product.pre_order" ref="_desktopAddToBasket" v-model:product="product" :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff"
                            :key="keyCustomer" :holdQuantity="showPriceLadder" :sizeLabel="currentSizeLabel" :buttonStyle="getStyles(fieldValue?.button?.properties, screenType)" />

                        <div v-else>
                            <ButtonOutOfStock :customerData="customerData" :product="product" :label="product.status_label" />
                        </div>
                    </div>

                    <!-- LOGIN BUTTON (only if not coming soon) -->
                    <LinkIris v-else-if="product.status !== 'coming-soon' || product.pre_order" :href="urlLoginWithRedirect()"
                        class="block w-full text-center border border-gray-400 bg-gray rounded px-3 py-2 text-sm text-gray-600"
                        :style="getStyles(fieldValue?.buttonLogin?.properties, screenType)">
                        {{ ctrans("Login or Register for Wholesale Prices") }}
                    </LinkIris>

                </div>

                
                <div v-if="!showPriceLadder && listProducts && listProducts.length > 0" class="group bg-white shadow-sm p-0.5 rounded-md mb-4">
                    <Swiper :modules="[Navigation]" :navigation="varinatNavigation" :space-between="6"
                        :slides-per-view="3.2" :grab-cursor="true" :breakpoints="{
                            640: { slidesPerView: 4.5 },
                            1024: { slidesPerView: 4 }
                        }"
                        @swiper="syncVariantNavigationState" @resize="syncVariantNavigationState"
                        @breakpoint="syncVariantNavigationState" @lock="syncVariantNavigationState"
                        @unlock="syncVariantNavigationState">

                        <div v-show="!isVariantSwiperLocked"
                            class="absolute inset-0 pointer-events-none z-50 opacity-0 group-hover:opacity-100 transition-opacity">
                            <div ref="variantPrevEl"
                                class="absolute left-2 top-1/2 -translate-y-1/2 text-3xl cursor-pointer opacity-60 hover:opacity-100 pointer-events-auto">
                                <FontAwesomeIcon :icon="faChevronCircleLeft" fixed-width />
                            </div>

                            <div ref="variantNextEl"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-3xl cursor-pointer opacity-60 hover:opacity-100 pointer-events-auto">
                                <FontAwesomeIcon :icon="faChevronCircleRight" fixed-width />
                            </div>
                        </div>

                        <SwiperSlide v-for="item in listProducts" :key="item.id">
                            <button @click="onSelectProduct(item)" :disabled="item.code === product.code" :class="[
                                'relative w-full rounded-lg border transition overflow-hidden flex flex-col',
                                item.code === product.code
                                    ? 'ring-1 primary'
                                    : 'border-gray-200 hover:border-gray-300'
                            ]">
                                <!-- IMAGE FULL AREA -->
                                <div class="relative w-full aspect-square bg-gray-50">
                                    <Image v-if="item?.web_images?.main?.original" :src="item.web_images.main.original"
                                        :alt="item.code" class="absolute inset-0 w-full h-full object-contain" />
                                    <FontAwesomeIcon v-else :icon="faImage"
                                        class="absolute inset-0 m-auto text-gray-300 text-xl" fixed-width />
                                </div>

                                <!-- VARIANT LABEL -->
                                <div class="p-1">
                                    <span :class="[
                                        'block text-[11px] font-medium px-2 py-0.5 rounded text-center truncate bg-gray-100 text-gray-700'
                                    ]">
                                        {{ item.variant_label }}
                                    </span>
                                </div>
                            </button>
                        </SwiperSlide>
                    </Swiper>
                </div>

                <!-- DESCRIPTION -->
                <div class="text-xs font-medium text-gray-800">
                    <div v-html="product.description" />

                    <div v-if="expanded" class="text-xs text-gray-700 my-1">
                        <div class="prose prose-sm text-gray-700 max-w-none" v-html="product.description_extra" />
                    </div>

                    <button v-if="product.description_extra" @click="toggleExpanded" class="mt-1 text-xs underline">
                        {{ expanded ? ctrans("Show Less") : ctrans("Read More") }}
                    </button>
                </div>

                <!-- PRODUCT CONTENTS -->
                <ProductContentsIris class="mt-6" :product="product" :setting="fieldValue.setting"
                    :styleData="fieldValue?.information_style" fullWidth />

                <!-- INFORMATION + PAYMENTS -->
                <div v-if="fieldValue.setting?.information" class="mt-2">
                    <InformationSideProduct v-if="fieldValue?.information?.length"
                        :informations="fieldValue.information" :styleData="fieldValue?.information_style" />

                    <h2 v-if="fieldValue?.paymentData?.length" class="text-base font-semibold text-gray-800">
                        {{ ctrans("Secure Payments") }}:
                    </h2>

                    <div class="flex flex-wrap items-center gap-6 py-2">
                        <template v-for="logo in fieldValue.paymentData" :key="logo.value">
                            <img :src="logo.image"
                                class="h-4 px-1"
                                :alt="ctrans('Logo of :paymentLabel', { paymentLabel: logo.name })"
                                loading="lazy"
                                decoding="async"
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MOBILE -->
    <div class="block sm:hidden px-4 py-6 text-gray-800">

        <!-- TITLE -->
        <div class="mb-3">
            
            <p class="text-xl font-bold">
                <span v-if="product.units > 1">{{ product.units }}x</span>
                {{ product.name }}
            </p>
        </div>

        <!-- MEDIA -->
        <div class="relative">
            <ImageProducts :images="validImages" :video="videoSetup?.url" :audio="product.audio" />
        </div>
        

        <!-- STOCK + FAVOURITE -->
        <div v-if="layout?.iris?.is_logged_in" class="flex items-center justify-between mt-4">
            <LabelComingSoon
                v-if="product.status === 'coming-soon'"
                :product="product"
                class="w-full text-center"
            />

            <div v-else class="flex items-center gap-2 text-sm">
                <StockInfoPopover :product="product">
                    <FontAwesomeIcon
                        :icon="faCircle"
                        class="text-[10px]"
                        :class="product.stock ? 'text-green-600' : (product.pre_order ? 'text-amber-500' : 'text-red-600')" fixed-width
                    />
                    <span>
                        {{
                            product.stock >= 250
                                ? ctrans("Unlimited quantity available")
                                : product.stock > 0
                                    ? `${ctrans("In stock")} (${product.stock} ${ctrans("available")})`
                                    : (product.pre_order ? `${product.pre_order.available_label} · ${product.pre_order.dispatch_label}` : ctrans("Out of stock"))
                        }}
                    </span>
                </StockInfoPopover>
            </div>

            <FontAwesomeIcon
                v-if="layout?.retina?.type !== 'dropshipping'"
                :icon="product?.is_favourite ? fasHeart : faHeart"
                class="text-xl cursor-pointer transition-colors"
                :class="product?.is_favourite
                    ? 'text-red-500'
                    : 'text-gray-400 hover:text-red-500'"
                @click="
                    product?.is_favourite
                        ? onUnselectFavourite(product)
                        : onAddFavourite(product)
                " fixed-width
            />
        </div>

        <!-- PRICE / OFFERS / PROFIT -->
        <div class="mt-3 space-y-2">

            <ProductPrices2   
                v-if="isPriceVisible"             
                :field-value="fieldValue"
                :product="product"
                :key="product.code"
            />

            <div v-if="layout?.iris?.is_logged_in"  class="flex justify-between items-start">

                <!-- OFFERS -->
                <div v-if="product.offers_data?.number_offers > 0" class="flex flex-col gap-1 offers">
                    <template v-if="bestOffer?.type === 'Category Quantity Ordered Order Interval'">
                        <MemberPriceLabel
                            v-if="layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty"
                            :offer="bestOffer"
                        />
                        <NonMemberPriceLabel v-else :product />
                    </template>

                    <DiscountByType
                        v-if="showDiscount"
                        template="products_triggers_label"
                        :offers_data="product?.offers_data"
                        :isGoldenProduct="product?.is_golden_product"
                    />

                    <DiscountByType
                        v-if="
                            product.stock &&
                            !product.is_coming_soon &&
                            bestOffer?.type !== 'Category Quantity Ordered Order Interval'
                        "
                        template="max_discount"
                        :offers_data="product?.offers_data"
                    />
                </div>

                <!-- PROFIT -->
                <div v-if="product.rrp_per_unit > 0" class="flex items-end text-sm">
                    <span @click="_popoverProfit?.toggle">
                        {{ ctrans("Profit") }}
                    </span>:
                    <span class="ml-1 font-bold text-green-500">
                    {{ (layout?.user?.gr_data?.customer_is_gr || layout?.user?.gr_data?.amnesty) ? fieldValue.product?.discounted_margin : fieldValue.product?.margin }}
                    </span>

                    <span
                        class="ml-1 cursor-pointer opacity-60 hover:opacity-100"
                        @mouseenter="_popoverProfit?.show"
                        @mouseleave="_popoverProfit?.hide"
                    >
                        <FontAwesomeIcon icon="fal fa-plus-circle" fixed-width />
                    </span>

                    <Popover ref="_popoverProfit" class="max-w-[90vw] md:max-w-none sm:min-w-[350px]">
                        <ProfitCalculationList :product="fieldValue.product" />
                    </Popover>
                </div>

            </div>
        </div>

        <!-- TAGS -->
        <div v-if="props?.fieldValue?.product?.is_single_trade_unit" class="flex flex-wrap gap-2 mt-4 text-xs text-gray-500">
            <div
                v-for="(tag, index) in product.tags"
                :key="index"
                class="flex items-center gap-1"
            >
                <FontAwesomeIcon v-if="!tag.image" :icon="faDotCircle" fixed-width />
                <Image
                    v-else
                    :src="tag.image"
                    :alt="`Tag ${index}`"
                    class="w-[15px] h-[15px] object-cover"
                />
                <span>{{ tag.name }}</span>
            </div>
        </div>

         <div class="text-sm font-medium text-gray-600 mt-4 mb-1 ">
            <div class="flex items-center justify-between">

                <span>
                    {{ product.code }}
                </span>

                <span v-if="!layout?.iris?.is_logged_in && product.rrp_per_unit > 0" class="text-primary font-semibold">
                    RRP : {{ locale.currencyFormatRrp(layout?.iris?.currency?.code, product?.rrp_per_unit) }} / {{
                    product.unit }}
                </span>

            </div>
        </div>

        <!-- BACK IN STOCK -->
        <button
            v-if="!product.stock && !product.pre_order && layout?.outboxes?.oos_notification?.state === 'active'"
            class="mt-3 inline-flex items-center gap-2 rounded-full border bg-gray-100 px-3 py-1.5 text-sm"
            @click="
                customerData?.back_in_stock
                    ? onUnselectBackInStock(product)
                    : onAddBackInStock(product)
            "
        >
            <LoadingIcon v-if="isLoadingRemindBackInStock" />
            <FontAwesomeIcon
                v-else
                :icon="customerData?.back_in_stock ? faEnvelopeCircleCheck : faEnvelope"
                :class="customerData?.back_in_stock ? 'text-green-600' : 'text-gray-600'" fixed-width
            />
            <span>
                {{ customerData?.back_in_stock ? ctrans("Notified") : ctrans("Remind me") }}
            </span>
        </button>

        <!-- Section: Step discount (buy more, save more) -->
        <VariantPriceLadder
            v-if="showPriceLadder"
            class="mt-4"
            :options="ladderOptions"
            :productId="product.id"
            :quantity="orderedQuantity"
            :currencyCode="product.currency_code ?? layout?.iris?.currency?.code"
            :isSubmitting="isMobileStepSyncing"
            @selectOption="(option) => onSelectLadderOption(option, onSelectStepQuantityMobile)"
        />

        <StepDiscountOffer
            v-else-if="layout?.iris?.is_logged_in && product.stock && !product.is_coming_soon && product.step_discount?.steps?.length"
            class="mt-4"
            :stepDiscount="product.step_discount" :specialOfferPercentageOff="specialOfferPercentageOff"
            :currencyCode="product.currency_code ?? layout?.iris?.currency?.code"
            :originalPrice="product.price"
            :unit="product.unit" :units="product.units"
            :quantity="orderedQuantity"
            :isSubmitting="isMobileStepSyncing"
            @selectQuantity="onSelectStepQuantityMobile"
        />
        
        <!-- ADD TO CART -->
        <div class="mt-5 space-y-2">
            <PreOrderInfo v-if="product.pre_order && !(product.stock > 0) && layout?.iris?.is_logged_in" :preOrder="customerData?.pre_order ?? product.pre_order" :stock="product.stock" />

            <EcomAddToBasketv2
                v-if="layout?.iris?.is_logged_in && ((product.stock && product.status !== 'coming-soon') || product.pre_order)"
                ref="_mobileAddToBasket"
                v-model:product="product"
                :customerData="customerData" :specialOfferPercentageOff="specialOfferPercentageOff"
                :holdQuantity="showPriceLadder" :sizeLabel="currentSizeLabel"
                :buttonStyle="getStyles(fieldValue?.button?.properties, screenType)"
            />

            <ButtonOutOfStock :customerData="customerData"
                v-else-if="layout?.iris?.is_logged_in"
                :product="product"
                :label="product.status_label" />

            <LinkIris
                v-else
                :href="urlLoginWithRedirect()"
                class="block w-full text-center border border-gray-400 bg-gray rounded px-3 py-2 text-sm text-gray-600"
            >
                {{ ctrans("Login or Register for Wholesale Prices") }}
            </LinkIris>
        </div>

        <!-- VARIANTS -->
        <div v-if="!showPriceLadder && listProducts?.length" class="bg-white shadow-sm p-1 rounded-md my-5">
            <Swiper
                :modules="[Navigation]"
                :navigation="varinatNavigation"
                :slides-per-view="3.2"
                :space-between="6"
            >
                <SwiperSlide v-for="item in listProducts" :key="item.id">
                    <button
                        @click="onSelectProduct(item)"
                        :disabled="item.code === product.code"
                        class="w-full rounded-lg border overflow-hidden"
                        :class="item.code === product.code
                            ? 'ring-1 primary'
                            : 'border-gray-200'"
                    >
                        <div class="aspect-square bg-gray-50 relative">
                            <Image
                                v-if="item?.web_images?.main?.original"
                                :src="item.web_images.main.original"
                                class="absolute inset-0 object-contain"
                            />
                            <FontAwesomeIcon
                                v-else
                                :icon="faImage"
                                class="absolute inset-0 m-auto text-gray-300" fixed-width
                            />
                        </div>

                        <div class="p-1">
                            <span class="block text-[11px] bg-gray-100 rounded px-2 py-0.5 truncate">
                                {{ item.variant_label }}
                            </span>
                        </div>
                    </button>
                </SwiperSlide>
            </Swiper>
        </div>

        <!-- DESCRIPTION -->
        <div class="mt-4 text-xs">
            <div v-html="product.description" />
            <div v-html="product.description_extra" class="prose prose-sm mt-2" />
        </div>

        <!-- CONTENT + PAYMENT -->
        <div class="mt-5 space-y-4">
            <ProductContentsIris
                :product="product"
                :setting="fieldValue.setting"
                :styleData="fieldValue?.information_style"
            />

            <InformationSideProduct
                v-if="fieldValue?.information?.length"
                :informations="fieldValue.information"
                :styleData="fieldValue?.information_style"
            />

            <div v-if="fieldValue.paymentData?.length">
                <h2 class="text-base font-semibold mb-2">
                    {{ ctrans("Secure Payments") }}:
                </h2>
                <div class="flex flex-wrap gap-4">
                    <img
                        v-for="logo in fieldValue.paymentData"
                        :key="logo.value"
                        :src="logo.image"
                        :alt="ctrans('Logo of :paymentLabel', { paymentLabel: logo.name })"
                        class="h-4"
                        loading="lazy"
                        decoding="async"
                    />
                </div>
            </div>
        </div>

    </div>

    <ReviewsIris  :webpage_id="webpage_id"/>


</template>

<style lang="scss" scoped>
.primary {
  color: var(--theme-color-4) !important;
  border: 2px solid color-mix(in srgb, var(--theme-color-4) 80%, black);
}

.offers :deep(.offer-max-discount) {
  @apply bg-[#A80000] border border-red-900 text-gray-100 w-fit flex items-center
    rounded-sm px-1 py-0.5 text-sm
    sm:px-1.5 sm:py-1 sm:text-sm
    md:px-2 md:py-1;
}

.offers :deep(.offer-trigger-label) {
  @apply bg-gray-50 border border-b-4 rounded-md px-2 py-1 leading-3 text-xxs md:text-xs;
  border-color:var(--theme-color-4);
  color: var(--theme-color-4);
}

.offers :deep(.member-badge) {
    @apply bg-gray-400 rounded px-2 py-0.5 text-xs md:text-sm text-white w-fit;
}

:deep(.review-rating .p-rating) {
    gap: 2px;
}

:deep(.review-rating-small .p-rating) {
    gap: 2px;
}

:deep(.review-rating .p-rating-item-icon) {
    color: #f59e0b;
    font-size: 1rem;
}

:deep(.review-rating-small .p-rating-item-icon) {
    color: #f59e0b;
    font-size: 0.8rem;
}

:deep(.p-rating-item) {
    margin-right: 1px;
}

:deep(.rating .p-rating-option-active .p-rating-icon) {
    color: #f59e0b !important;
}
</style>
