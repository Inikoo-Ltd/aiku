<script setup lang="ts">
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@common/Components/Image.vue"
import NumberWithButtonSave from "@/Components/NumberWithButtonSave.vue"
import Table from "@/Components/Table/Table.vue"
import Tag from "@/Components/Tag.vue"
import ConditionIcon from "@/Components/Utils/ConditionIcon.vue"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { routeType } from "@/types/route"
import { Table as TableTS } from "@/types/Table"
import { Link, router } from "@inertiajs/vue3"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from '@/Composables/useTrans'
import { basketSizeSuffix } from "@/Composables/useBasketSizeSuffix"
import { debounce, get, memoize, set } from "lodash-es"
import { computed, inject, reactive, ref } from "vue"
import { useLayoutStore } from "@/Stores/retinaLayout"
import LinkIris from "@/Iris/Components/LinkIris.vue"
import Discount from "@/Components/Utils/Label/Discount.vue"
import GridProducts from "@/Components/Product/GridProducts/GridProducts.vue"
import { pushGtmEvent, buildGtmProductPayload } from "@/Composables/useGtm"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faGift, faInfoCircle, faTrashAlt } from "@fal"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { BasketBonusStock } from "@/types/Iris/BasketBonusStock"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faInfoCircle)

const props = defineProps<{
    data: any[] | TableTS
    tab?: string
    updateRoute: routeType
    state?: string
    readonly?: boolean
    preOrderLines?: Record<string, { basket_label: string, in_stock_quantity: number, pre_order_quantity: number }>
    bonusStock?: BasketBonusStock[]
}>()

const layout = inject("layout", {})
const locale = inject("locale", retinaLayoutStructure)

const bonusStockRows = computed(() => (props.bonusStock || [])
    .filter(bonusStock => bonusStock.is_reached && !bonusStock.is_in_basket)
    .flatMap(bonusStock => bonusStock.products.map(product => ({
        id: `bonus-stock-${bonusStock.offer_id}-${product.id}`,
        is_bonus_stock: true,
        bonus_stock_label: bonusStock.label,
        is_same_product: bonusStock.is_same_product,
        asset_code: product.code,
        asset_name: product.name,
        units: product.units,
        image: product.web_image_thumbnail ? { source: product.web_image_thumbnail } : null,
        webpage_url: product.canonical_url ? `/${product.canonical_url}` : null,
        price: 0,
        quantity_ordered: product.quantity,
        gross_amount: 0,
        net_amount: 0,
        currency_code: layout?.iris?.currency?.code,
    }))))

const resourceWithBonusStock = computed(() => {
    const resource: any = props.data
    const rows = Array.isArray(resource) ? resource : resource?.data
    const isLastPage = !resource?.meta || resource.meta.current_page >= resource.meta.last_page
    if (!rows?.length || !bonusStockRows.value.length || !isLastPage) {
        return resource
    }

    const rowsWithBonusStock = [...rows, ...bonusStockRows.value]

    return Array.isArray(resource) ? rowsWithBonusStock : { ...resource, data: rowsWithBonusStock }
})

const bonusStockRowColor = (item: any) => item.is_bonus_stock ? 'bg-green-50' : ''

const outOfStockTooltip = (item: { held_quantity: number | string }) => ctrans(
    'This item went out of stock, so its quantity is set to 0 and it is not charged. If it is back in stock before you place the order, your :count is put back automatically.',
    { count: locale.number(Number(item.held_quantity)) }
)

const lowStockTooltip = (item: { quantity_ordered: number | string, available_quantity: number | string }) => ctrans(
    'Only :available showing in stock. We will do our best to send all :ordered. If we cannot, we will try to contact you first to offer a suitable replacement. Anything still missing is credited to your account balance.',
    { available: locale.number(Number(item.available_quantity)), ordered: locale.number(Number(item.quantity_ordered)) }
)


// Section: Quantity
const listState = ref({})
const isLoading = ref<string | boolean>(false)
const isRemoving = computed(() => typeof isLoading.value === "string" && isLoading.value.startsWith("unselect"))

const buildGtmBasketPayload = (item: any, quantity: number) => {
    return buildGtmProductPayload(
        {
            slug: item.product_slug,
            name: item.asset_name,
            price: item.price,
            currency_code: item.currency_code,
            family_code: item?.family_code,
        },
        { quantity }
    )
}

const pushBasketQuantityChange = (item: any, quantityDelta: number) => {
    if (!quantityDelta) {
        return
    }

    pushGtmEvent(
        quantityDelta > 0 ? "add_to_cart" : "remove_from_cart",
        buildGtmBasketPayload(item, Math.abs(quantityDelta))
    )
}

const pushRemoveFromBasket = (item: any) => {
    pushBasketQuantityChange(item, -(Number(item.quantity_ordered) || 0))
}

const refusedQuantityCount = reactive<Record<number, number>>({})

const basketProps = ["transactions", "summary", "total_to_pay", "balance", "iris", "gr_gifts", "missed_offers", "pre_orders", "stock_issues", "bonus_stock"]

const onConnectionLost = (item: any): boolean => {
    refusedQuantityCount[item.id] = (refusedQuantityCount[item.id] ?? 0) + 1
    set(listState.value, [item.id, "quantity"], "error")
    setTimeout(() => {
        set(listState.value, [item.id, "quantity"], null)
    }, 3000)
    router.reload({ only: basketProps, onNetworkError: () => false })

    return false
}

const onUpdateQuantity = (item: any, value: number) => {
    const routeUpdate: routeType = item.updateRoute
    const idTransaction = item.id
    const previousQuantity = Number(item.quantity_ordered) || 0
    const nextQuantity = Number(value) || 0

    router.patch(
        route(routeUpdate.name, routeUpdate.parameters),
        {
            quantity_ordered: Number(value)
        },
        {
            onError: (e: any) => {
                refusedQuantityCount[idTransaction] = (refusedQuantityCount[idTransaction] ?? 0) + 1
                notify({
                    title: ctrans("Something went wrong"),
                    text: e.message || e.quantity_ordered,
                    type: "error"
                })
            },
            onNetworkError: () => onConnectionLost(item),
            onStart: () => {
                set(listState.value, [idTransaction, "quantity"], "loading"),
                    isLoading.value = "quantity" + idTransaction
            },
            onSuccess: () => {
                set(listState.value, [idTransaction, "quantity"], "success")
                pushBasketQuantityChange(item, nextQuantity - previousQuantity)
                layout.reload_handle()
            },
            onFinish: () => {
                isLoading.value = false,
                    setTimeout(() => {
                        set(listState.value, [idTransaction, "quantity"], null)
                    }, 3000)
            },
            only: basketProps,
            preserveScroll: true
        }
    )
}

const quantityUpdaterOfLine = memoize((_lineId: number) => debounce(
    (item: any, value: number) => {
        if (!Number.isInteger(value) || value < 0 || value === Number(item.quantity_ordered)) {
            return
        }
        onUpdateQuantity(item, value)
    },
    500
))

const debounceUpdateQuantity = (item: any, value: number) => quantityUpdaterOfLine(item.id)(item, value)

const isOffersData = (offersData: any): boolean => {
    if (!offersData) return false
    const parsed = typeof offersData === 'string' ? JSON.parse(offersData) : offersData
    return Object.keys(parsed || {}).length > 0
}

</script>


<template>
    <Table :resource="resourceWithBonusStock" :name="tab" :rowColorFunction="bonusStockRowColor" class="hidden md:block">
        <template #tableExtraAction>
            <slot name="tableHeaderActions" />
        </template>

        <!-- Column: Image -->
        <template #cell(image)="{ item }">
            <div class="flex relative w-20 aspect-square overflow-hidden">
                <Image :src="item.image?.source" class="w-full h-full object-contain" />
            </div>
        </template>

        <!-- Column: Net Amount -->
        <template #cell(net_amount)="{ item }">
            <div class="text-right">
                <p class="" :class="item.gross_amount != item.net_amount ? 'text-green-500' : ''">
                    <span v-if="item.gross_amount != item.net_amount"
                        class="text-gray-600 line-through mr-1 opacity-70">{{ locale.currencyFormat(item.currency_code,
                        item.gross_amount) }}</span>
                    <span>{{ locale.currencyFormat(item.currency_code || '', item.net_amount) }}</span>
                </p>
            </div>
        </template>

        <!-- Column: Name -->
        <template #cell(asset_name)="{ item }">
            <div>
                <a v-if="item.webpage_url" :href="item.webpage_url" class="primaryLink -ml-1 italic text-xs">
                    {{ item.asset_code }}
                </a>
                <span v-else>
                    {{ item.asset_code }}
                </span>
                <div class="text-base"><span v-if="Number(item.units) > 1" class="mr-1">{{ Number(item.units)
                        }}x</span>{{ item.asset_name }}{{ basketSizeSuffix(item.asset_name, item.size_label) }}</div>
                <div v-if="item.is_bonus_stock" v-tooltip="item.bonus_stock_label"
                    class="mt-1 inline-flex items-center gap-x-1 rounded px-2 py-0.5 text-xs font-medium bg-[color-mix(in_srgb,var(--theme-color-0)_12%,white)] text-[var(--theme-color-0)]">
                    <FontAwesomeIcon :icon="faGift" fixed-width aria-hidden="true" />
                    {{ item.is_same_product ? ctrans(':quantity x Free', { quantity: locale.number(item.quantity_ordered) }) : ctrans(':quantity x Bonus Stock', { quantity: locale.number(item.quantity_ordered) }) }}
                </div>
                <div v-else-if="preOrderLines?.[item.id]" class="text-xs text-amber-800">
                    {{ preOrderLines[item.id].basket_label }}
                </div>
                <div v-else-if="!item.available_quantity">
                    <Tag :label="ctrans('Out of stock')" no-hover-color :theme="7" size="xxs" />
                    <span v-if="Number(item.held_quantity) > 0" v-tooltip="outOfStockTooltip(item)" class="text-xs text-gray-600 italic ml-1">{{ ctrans(':count kept, restored when back in stock', { count: locale.number(Number(item.held_quantity)) }) }}</span>
                </div>
                <div v-else-if="Number(item.quantity_ordered) > Number(item.available_quantity)" v-tooltip="lowStockTooltip(item)">
                    <Tag :label="ctrans('Only :count in stock', { count: locale.number(item.available_quantity) })" no-hover-color :theme="8" size="xxs" />
                    <FontAwesomeIcon icon="fal fa-info-circle" class="text-amber-500 ml-1 text-xs" fixed-width aria-hidden="true" />
                </div>
                <div v-else class="text-gray-400 italic text-xs">
                    {{ ctrans('Stock') }}  {{ locale.number(item.available_quantity || 0) }} {{ ctrans('available') }}
                </div>

                <Discount v-if="isOffersData(item.offers_data)" :offers_data="item.offers_data" />
            </div>
        </template>

        <!-- Column: Quantity -->
        <template #cell(quantity_ordered)="{ item }">
            <div v-if="item.is_bonus_stock" v-tooltip="ctrans('Free quantity, set by the offer')" class="px-2 text-right w-full tabular-nums text-gray-600">
                {{ locale.number(item.quantity_ordered) }}
            </div>
            <div v-else class="px-2 relative text-right w-full">
                <div class="w-fit ml-auto flex items-stretch">
                    <Link
                        :href="item.deleteRoute?.name ? route(item.deleteRoute.name, item.deleteRoute.parameters) : '#'"
                        as="button" :method="item.deleteRoute.method"
                        :aria-label="ctrans('Remove from basket')"
                        class="-mr-1.5 flex items-center justify-start self-stretch w-10 pl-2.5 rounded-l-md border border-r-0 border-gray-200 bg-white text-gray-400 opacity-60 transition hover:opacity-100 hover:text-red-500 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-white disabled:hover:text-gray-400"
                        :disabled="isRemoving"
                        @start="() => isLoading = 'unselect' + item.id"
                        @finish="() => isLoading = false"
                        @success="() => { pushRemoveFromBasket(item); layout.reload_handle() }"
                        :onNetworkError="() => onConnectionLost(item)"
                        v-tooltip="ctrans('Remove from basket')" :preserveScroll="true">
                        <LoadingIcon v-if="isLoading === 'unselect' + item.id" />
                        <FontAwesomeIcon v-else :icon="faTrashAlt" fixed-width aria-hidden="true" />
                    </Link>
                    <NumberWithButtonSave
                        :key="`${item.id}-${refusedQuantityCount[item.id] ?? 0}`"
                        :modelValue="item.quantity_ordered"
                        @update:modelValue="(value: number) => debounceUpdateQuantity(item, value)"
                        :routeSubmit="item.updateRoute"
                        key-submit="quantity_ordered"
                        isWithRefreshModel
                        noSaveButton
                        noUndoButton
                        :min="0"
                        :denominator="item.quantity_ordered % 1 !== 0 ? Number(item.units) : undefined"
                        :disableInput="item.quantity_ordered % 1 !== 0"
                    />
                </div>

                <ConditionIcon class="absolute ml-2 top-1/2 -translate-y-1/2 text-base"
                    :state="get(listState, [item.id, 'quantity'], null)" />
            </div>
        </template>

    </Table>


    <GridProducts :resource="resourceWithBonusStock" :showHeader="false" :preserve-scroll="true" class="mt-5 block md:hidden"
        gridClass="lg:grid-cols-1 xl:grid-cols-1 grid grid-cols-1">

        <template #headerActions>
            <slot name="gridHeaderActions" />
        </template>

        <template #card="{ item }">
            <li class="flex py-1 relative border-b" :class="item.is_bonus_stock ? 'bg-green-50' : ''">
                <div v-if="item?.isLoadingRemove" class="inset-0 bg-gray-500/20 absolute z-10" />

                <div class="flex flex-col items-center">
                    <div class="relative group">
                        <div :href="item.canonical_url"
                            class="flex justify-center items-center font-medium hover:underline min-w-14 min-h-14 size-14 shrink-0 overflow-hidden rounded-md border border-gray-200"
                            :class="item.image?.source ? '' : 'opacity-20'">
                            <Image :src="item.image?.source"
                                class="size-14 flex justify-center items-center group-hover:scale-110 transition-all" />
                        </div>
                    </div>
                </div>

                <div class="ml-3 flex justify-between gap-x-4 w-full text-sm">
                    <div class="flex flex-1 flex-col">
                        <Discount v-if="isOffersData(item.offers_data)" :offers_data="item.offers_data"
                            class="text-xxs" />

                        <div class="flex justify-between font-medium">
                            <div v-tooltip="item.asset_code" class="">
                                <a :href="item.webpage_url" class="font-medium hover:underline block line-clamp-2">
                                    <span v-if="item.units > 1" class="mr-1">
                                        {{ Number(item.units) }}x
                                    </span>
                                    {{ item.asset_name }}{{ basketSizeSuffix(item.asset_name, item.size_label) }}
                                </a>
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <div class="text-xs text-gray-400">{{ item.asset_code }}</div>
                                    <div v-if="item.is_bonus_stock" v-tooltip="item.bonus_stock_label"
                                        class="inline-flex items-center gap-x-1 rounded px-2 py-0.5 text-xs font-medium bg-[color-mix(in_srgb,var(--theme-color-0)_12%,white)] text-[var(--theme-color-0)]">
                                        <FontAwesomeIcon :icon="faGift" fixed-width aria-hidden="true" />
                                        {{ item.is_same_product ? ctrans(':quantity x Free', { quantity: locale.number(item.quantity_ordered) }) : ctrans(':quantity x Bonus Stock', { quantity: locale.number(item.quantity_ordered) }) }}
                                    </div>
                                    <div v-else-if="preOrderLines?.[item.id]" class="text-xs text-amber-800">
                                        {{ preOrderLines[item.id].basket_label }}
                                    </div>
                                    <div v-else-if="!item.available_quantity">
                                        <Tag :label="ctrans('Out of stock')" no-hover-color :theme="7" size="xxs" />
                        <span v-if="Number(item.held_quantity) > 0" v-tooltip="outOfStockTooltip(item)" class="text-xs text-gray-600 italic ml-1">{{ ctrans(':count kept, restored when back in stock', { count: locale.number(Number(item.held_quantity)) }) }}</span>
                                    </div>
                                    <div v-else-if="Number(item.quantity_ordered) > Number(item.available_quantity)" v-tooltip="lowStockTooltip(item)">
                                        <Tag :label="ctrans('Only :count in stock', { count: locale.number(item.available_quantity) })" no-hover-color :theme="8" size="xxs" />
                                        <FontAwesomeIcon icon="fal fa-info-circle" class="text-amber-500 ml-1 text-xs" fixed-width aria-hidden="true" />
                                    </div>
                                    <div v-else class="text-gray-400 italic text-xs">
                                         {{ ctrans('Stock') }}  {{ locale.number(item.available_quantity || 0) }} {{ ctrans('available') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-x-3 pt-2">
                            <div v-if="!item.is_bonus_stock" class="flex gap-x-2 h-fit items-center">
                                <div class="flex items-stretch -ml-[4.25rem]">
                                    <Link
                                        :href="item.deleteRoute?.name ? route(item.deleteRoute.name, item.deleteRoute.parameters) : '#'"
                                        as="button" :method="item.deleteRoute.method"
                                        :aria-label="ctrans('Remove from basket')"
                                        class="-mr-1.5 flex items-center justify-start self-stretch w-[4.625rem] pl-[1.125rem] rounded-l-md border border-r-0 border-gray-200 bg-white text-gray-400 opacity-60 transition hover:opacity-100 hover:text-red-500 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-white disabled:hover:text-gray-400"
                        :disabled="isRemoving"
                                        @start="() => isLoading = 'unselect' + item.id"
                                        @finish="() => isLoading = false"
                                        @success="() => { pushRemoveFromBasket(item); layout.reload_handle() }"
                                        :onNetworkError="() => onConnectionLost(item)"
                                        v-tooltip="ctrans('Remove from basket')" :preserveScroll="true">
                                        <LoadingIcon v-if="isLoading === 'unselect' + item.id" />
                                        <FontAwesomeIcon v-else :icon="faTrashAlt" fixed-width aria-hidden="true" />
                                    </Link>
                                    <div>
                                        <div class="w-fit ml-auto">
                                            <NumberWithButtonSave :key="`${item.id}-${refusedQuantityCount[item.id] ?? 0}`" :modelValue="item.quantity_ordered" @update:modelValue="(value: number) => debounceUpdateQuantity(item, value)" :routeSubmit="item.updateRoute" key-submit="quantity_ordered"
                                                isWithRefreshModel noSaveButton noUndoButton :min="1"
                                                :denominator="item.quantity_ordered % 1 !== 0 ? Number(item.units) : undefined"
                                                :disableInput="item.quantity_ordered % 1 !== 0" />
                                        </div>

                                        <ConditionIcon class="absolute ml-1 top-[65%] right-[40%] -translate-y-1/2 text-base"
                                            :state="get(listState, [item.id, 'quantity'], null)" />
                                    </div>
                                </div>
                            </div>
                            <div class="ml-auto text-right">
                                <p class="flex flex-col items-end whitespace-nowrap leading-tight text-base font-medium" :class="item.gross_amount != item.net_amount ? 'text-green-600' : ''">
                                    <span v-if="item.gross_amount != item.net_amount"
                                        class="text-xs font-normal text-gray-400 line-through">{{
                                            locale.currencyFormat(item.currency_code, item.gross_amount) }}</span>
                                    <span>{{ locale.currencyFormat(item.currency_code || '', item.net_amount) }}</span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </li>
        </template>
    </GridProducts>

</template>