<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 29 Aug 2026 Malaga, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { ref, watch } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Image from "@common/Components/Image.vue"
import { capitalize } from "@/Composables/capitalize"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { usePartnerProductionStages, type PartnerProductionStage } from "@/Composables/usePartnerProductionStages"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faHistory, faExclamationTriangle } from "@fal"
library.add(faHistory, faExclamationTriangle)
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"

type CategoryCard = { id: number, slug: string, code: string, name: string, image: object | null, number_current_products?: number, type?: string }
type OrderHistoryLine = { id: number, state: "open" | "ordered", stage: PartnerProductionStage, quantity: number, date: string }
type ProductCard = { id: number, slug: string, code: string, name: string, image: object | null, price: number | null, available_quantity: number, units: number, org_stock_slug: string | null, org_stock_id: number | null, our_stock: number | null, our_quarterly_usage: number | null, our_days_of_cover: number | null, recommended_quantity: number | null, shopping_list_item_id: number | null, ordered_quantity: number, order_history: OrderHistoryLine[], order_history_count: number, order_quantum: number }
import PartnerMiniShoppingList from "@/Components/Procurement/PartnerMiniShoppingList.vue"
import NumberWithButtonSave from "@/Components/NumberWithButtonSave.vue"

type MiniCartItem = { id: number, quantity: number, org_stock_code: string | null, org_stock_name: string | null, family_name: string | null, created_at?: string }
type MiniCart = { partner_name: string, title?: string, list_label?: string, count: number, total: number, currency: string, items: MiniCartItem[], listRoute: { name: string, parameters: (string | number)[] }, ordered?: { count: number, total: number, items: MiniCartItem[], listRoute: { name: string, parameters: (string | number)[] } } }

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    orgPartner: { id: number, slug: string, currency: string }
    addRoute: { name: string, parameters: (string | number)[] }
    miniCart: MiniCart
    filters: { q?: string, department?: string, sub_department?: string, family?: string, collection?: string }
    filterNames: Record<string, string>
    level: "root" | "department" | "sub_department" | "family" | "collection" | "search" | "cover"
    coverLabel?: string
    categories: CategoryCard[]
    collections: CategoryCard[]
    products: { data: ProductCard[], links: object, meta: object } | null
    browseStats: { products: number, in_stock: number, departments: number, collections: number }
}>()

const browseUrl = () =>
    route("grp.org.procurement.org_partners.show.browse.index", {
        organisation: route().params["organisation"],
        orgPartner: route().params["orgPartner"],
    })

const searchTerm = ref(props.filters.q ?? "")
let searchTimeout: ReturnType<typeof setTimeout> | null = null

watch(searchTerm, (value) => {
    if (searchTimeout) {
        clearTimeout(searchTimeout)
    }

    searchTimeout = setTimeout(() => {
        router.get(browseUrl(), { q: value || undefined }, { only: ["level", "categories", "collections", "products", "filters", "filterNames", "miniCart"], preserveState: true, replace: true })
    }, 350)
})

function drillInto(category: { slug: string, type?: string }) {
    if (category.type === "department") {
        return goTo({ department: category.slug })
    }
    if (category.type === "family") {
        return goTo({
            ...(props.filters.department ? { department: props.filters.department } : {}),
            ...(props.filters.sub_department ? { sub_department: props.filters.sub_department } : {}),
            family: category.slug,
        })
    }
    return goTo({
        ...(props.filters.department ? { department: props.filters.department } : {}),
        sub_department: category.slug,
    })
}

function goTo(params: Record<string, string | number>) {
    router.get(browseUrl(), params, { only: ["level", "categories", "collections", "products", "filters", "filterNames", "miniCart"], preserveState: true })
}

const browseTab = ref<"categories" | "collections">("categories")

const quantities = ref<Record<number, number>>({})
const quantityErrors = ref<Record<number, string>>({})
const sendingQuantities: Record<number, number> = {}
const commitTimers: Record<number, ReturnType<typeof setTimeout>> = {}

const HISTORY_PREVIEW = 2

const historyStages = usePartnerProductionStages(props.miniCart.partner_name)
const expandedHistory = ref<Record<number, boolean>>({})

const visibleHistory = (product: ProductCard) =>
    expandedHistory.value[product.id] ? product.order_history : product.order_history.slice(0, HISTORY_PREVIEW)

function quantityFor(product: ProductCard): number {
    return quantities.value[product.id] ?? product.ordered_quantity ?? 0
}

function setQuantity(product: ProductCard, quantity: number) {
    if (Math.max(0, quantity) === quantityFor(product)) {
        return
    }
    quantities.value[product.id] = Math.max(0, quantity)
    delete quantityErrors.value[product.id]
    if (commitTimers[product.id]) {
        clearTimeout(commitTimers[product.id])
    }
    commitTimers[product.id] = setTimeout(() => commitQuantity(product), 600)
}

function commitQuantity(product: ProductCard) {
    const quantity = quantityFor(product)
    if (quantity === (product.ordered_quantity ?? 0) || quantity === sendingQuantities[product.id] || !product.org_stock_slug) {
        return
    }

    const reloadOptions = {
        preserveScroll: true,
        preserveState: true,
        only: ["miniCart", "products"],
        onSuccess: () => { delete quantities.value[product.id] },
        onError: (errors: Record<string, string>) => {
            delete quantities.value[product.id]
            quantityErrors.value[product.id] = Object.values(errors)[0] ?? ctrans("Could not save this quantity")
        },
        onFinish: () => { if (sendingQuantities[product.id] === quantity) { delete sendingQuantities[product.id] } },
    }
    sendingQuantities[product.id] = quantity

    const organisation = route().params["organisation"]

    if (product.shopping_list_item_id) {
        if (quantity <= 0) {
            router.delete(
                route("grp.org.procurement.org_partners.show.shopping_list.destroy", [organisation, props.orgPartner.id, product.shopping_list_item_id]),
                reloadOptions
            )
        } else {
            router.patch(
                route("grp.org.procurement.org_partners.show.shopping_list.update", [organisation, props.orgPartner.id, product.shopping_list_item_id]),
                { quantity, break_batch: true },
                reloadOptions
            )
        }
    } else if (quantity > 0) {
        router.post(
            route(props.addRoute.name, [...props.addRoute.parameters, product.org_stock_id]),
            { quantity, break_batch: true },
            reloadOptions
        )
    }
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="flex items-start gap-6 p-6">
        <div class="min-w-0 flex-1 space-y-6">
        <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm text-gray-500">
            <span><b class="font-semibold text-gray-800 tabular-nums">{{ useLocaleStore().number(browseStats.products) }}</b> {{ ctrans("products") }}</span>
            <span><b class="font-semibold text-gray-800 tabular-nums">{{ useLocaleStore().number(browseStats.in_stock) }}</b> {{ ctrans("in stock") }}</span>
            <span><b class="font-semibold text-gray-800 tabular-nums">{{ browseStats.departments }}</b> {{ ctrans("departments") }}</span>
            <span><b class="font-semibold text-gray-800 tabular-nums">{{ browseStats.collections }}</b> {{ ctrans("collections") }}</span>
        </div>
        <div class="max-w-md w-full">
            <input
                v-model="searchTerm"
                type="text"
                :placeholder="ctrans('Search products')"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-[var(--app-accent)] focus:ring-[var(--app-accent)]"
            />
        </div>

        <nav v-if="level !== 'search' && level !== 'cover'" class="flex flex-wrap items-center gap-2 text-sm">
            <button class="rounded-full px-3 py-1" :class="level === 'root' ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]' : 'text-gray-500 hover:bg-gray-100'" @click="goTo({})">
                {{ ctrans("All") }} · {{ useLocaleStore().number(browseStats.products) }}
            </button>
            <template v-if="filters.department">
                <span class="text-gray-300">/</span>
                <button class="rounded-full px-3 py-1" :class="!filters.sub_department && !filters.family ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]' : 'text-gray-500 hover:bg-gray-100'" @click="goTo({ department: filters.department })">
                    {{ filterNames.department ?? filters.department }}
                </button>
            </template>
            <template v-if="filters.sub_department">
                <span class="text-gray-300">/</span>
                <button class="rounded-full px-3 py-1 bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]" @click="goTo({ sub_department: filters.sub_department })">
                    {{ filterNames.sub_department ?? filters.sub_department }}
                </button>
            </template>
            <template v-if="filters.family && level === 'family'">
                <span class="text-gray-300">/</span>
                <span class="rounded-full px-3 py-1 bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]">{{ filterNames.family ?? filters.family }}</span>
            </template>
            <template v-if="filters.collection && level === 'collection'">
                <span class="text-gray-300">/</span>
                <span class="rounded-full px-3 py-1 bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]">{{ filterNames.collection ?? filters.collection }}</span>
            </template>
        </nav>

        <div v-if="collections.length && categories.length" class="border-b border-gray-200">
            <nav class="-mb-px flex gap-6 text-sm">
                <button
                    class="border-b-2 px-1 pb-2 font-medium"
                    :class="browseTab === 'categories' ? 'border-[var(--app-accent)] text-[var(--app-accent)]' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    @click="browseTab = 'categories'"
                >
                    {{ level === "root" ? ctrans("Departments") : ctrans("Categories") }}
                </button>
                <button
                    class="border-b-2 px-1 pb-2 font-medium"
                    :class="browseTab === 'collections' ? 'border-[var(--app-accent)] text-[var(--app-accent)]' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    @click="browseTab = 'collections'"
                >
                    {{ ctrans("Collections") }}
                </button>
            </nav>
        </div>

        <div v-if="collections.length && (!categories.length || browseTab === 'collections')" class="space-y-3">
            <h3 v-if="!categories.length" class="text-sm font-medium text-gray-500">{{ ctrans("Collections") }}</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                <button
                    v-for="collection in collections"
                    :key="'collection-' + collection.id"
                    class="group flex flex-col overflow-hidden rounded-lg border border-gray-200 text-left hover:shadow-md"
                    @click="goTo({ collection: collection.slug })"
                >
                    <div class="aspect-square w-full bg-gray-50">
                        <Image :src="collection.image" imageCover />
                    </div>
                    <div class="p-2">
                        <p class="truncate text-sm font-medium text-gray-800">{{ collection.name }}</p>
                    </div>
                </button>
            </div>
        </div>

        <div v-if="categories.length && (!collections.length || browseTab === 'categories')" class="space-y-3">
            <h3 v-if="!collections.length" class="text-sm font-medium text-gray-500">{{ ctrans("Categories") }}</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                <button
                    v-for="category in categories"
                    :key="'category-' + category.id"
                    class="group flex flex-col overflow-hidden rounded-lg border border-gray-200 text-left hover:shadow-md"
                    @click="drillInto(category)"
                >
                    <div class="aspect-square w-full bg-gray-50">
                        <Image :src="category.image" imageCover />
                    </div>
                    <div class="p-2">
                        <p class="truncate text-sm font-medium text-gray-800">{{ category.name }}</p>
                        <p v-if="category.number_current_products !== undefined" class="text-xs text-gray-400">
                            {{ category.number_current_products }} {{ ctrans("products") }}
                        </p>
                    </div>
                </button>
            </div>
        </div>

        <div v-if="products" class="space-y-3">
            <h3 v-if="level === 'search'" class="text-sm font-medium text-gray-500">{{ ctrans("Search results") }}</h3>
            <h3 v-else-if="level === 'cover'" class="text-sm font-medium text-gray-500">{{ coverLabel }}</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                <div v-for="product in products.data" :key="product.id" class="flex flex-col overflow-hidden rounded-lg border border-gray-200">
                    <div class="aspect-square w-full bg-gray-50">
                        <Image :src="product.image" imageCover />
                    </div>
                    <div class="flex flex-1 flex-col gap-1 p-2">
                        <p class="truncate text-sm font-medium text-gray-800">{{ product.name }}</p>
                        <p class="text-xs text-gray-400">{{ product.code }}</p>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-gray-900">
                                {{ product.price !== null ? useLocaleStore().currencyFormat(orgPartner.currency, product.price) : "-" }}
                            </span>
                            <span class="whitespace-nowrap rounded border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-xs text-gray-500">
                                {{ ctrans("Their stock") }}: <b class="font-medium text-gray-700 tabular-nums">{{ useLocaleStore().number(product.available_quantity) }}</b>
                            </span>
                        </div>
                        <div class="grid grid-cols-[auto_1fr] gap-x-3 text-xs leading-5">
                            <template v-if="product.our_stock === null && product.their_daily_usage">
                                <span class="text-gray-400">{{ ctrans("They sell") }}</span>
                                <span class="text-right font-medium tabular-nums">~{{ useLocaleStore().number(Math.round(product.their_daily_usage * 91)) }} / {{ ctrans("quarter") }}</span>
                            </template>
                            <template v-if="product.our_stock === null">
                                <span class="text-gray-400">{{ ctrans("Our stock") }}</span>
                                <span class="text-right font-medium text-violet-600">{{ ctrans("never stocked") }}</span>
                            </template>
                            <template v-if="product.our_stock !== null">
                                <span class="text-gray-400">{{ ctrans("Our stock") }}</span>
                                <span class="text-right font-medium tabular-nums">{{ useLocaleStore().number(Math.floor(product.our_stock)) }}</span>
                            </template>
                            <template v-if="product.our_quarterly_usage">
                                <span class="text-gray-400">{{ ctrans("Our sales / quarter") }}</span>
                                <span class="text-right font-medium tabular-nums">~{{ useLocaleStore().number(Math.round(product.our_quarterly_usage)) }}</span>
                            </template>
                            <template v-if="product.our_days_of_cover !== null">
                                <span class="text-gray-400">{{ ctrans("Estimated: Would run out in") }}</span>
                                <span
                                    class="text-right font-medium tabular-nums"
                                    :class="{ 'text-red-600': product.our_days_of_cover <= 14, 'text-amber-600': product.our_days_of_cover > 14 && product.our_days_of_cover <= 30 }"
                                >
                                    {{ product.our_days_of_cover === 0 ? ctrans("now") : `~${product.our_days_of_cover} ${ctrans("days")}` }}
                                </span>
                            </template>
                        </div>

                        <div v-if="product.org_stock_slug" class="mt-auto flex items-center gap-2 pt-2">
                            <NumberWithButtonSave
                                :modelValue="quantityFor(product)"
                                :bindToTarget="{ min: 0 }"
                                allowZero
                                isWithRefreshModel
                                noUndoButton
                                noSaveButton
                                @update:modelValue="(value: number) => setQuantity(product, value)"
                            />
                            <span
                                v-if="product.order_quantum > 1 && quantityFor(product) % product.order_quantum"
                                v-tooltip="ctrans('Not a whole batch: the hub makes :quantum SKOs at a time, so a part batch can take longer to be made', { quantum: product.order_quantum })"
                                class="cursor-help whitespace-nowrap text-xs font-medium text-amber-600"
                            ><FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" /> {{ ctrans("Part batch") }}</span>
                            <span
                                v-else-if="product.order_quantum > 1"
                                v-tooltip="ctrans('Made in batches of :quantum SKOs', { quantum: product.order_quantum })"
                                class="cursor-help text-xs tabular-nums text-gray-400"
                            >×{{ product.order_quantum }}</span>
                            <button
                                type="button"
                                class="cursor-pointer rounded-md border border-dashed px-2 py-1 text-xs font-medium tabular-nums"
                                :class="product.recommended_quantity ? 'border-[var(--app-accent-muted)] text-[var(--app-accent)] hover:bg-[var(--app-accent-soft)]' : 'border-gray-200 text-gray-400 hover:bg-gray-50'"
                                :title="ctrans('Suggested order, click to fill')"
                                @click="setQuantity(product, product.recommended_quantity ?? 0)"
                            >
                                {{ useLocaleStore().number(product.recommended_quantity ?? 0) }}
                                <span class="ml-0.5 font-normal text-gray-400">{{ ctrans("suggested") }}</span>
                            </button>
                        </div>
                        <p v-if="quantityErrors[product.id]" role="alert" class="text-xs text-red-600">{{ quantityErrors[product.id] }}</p>

                        <div v-if="product.order_history_count" class="mt-2 rounded border border-gray-200 text-xs">
                            <div class="flex items-center justify-between gap-2 border-b border-gray-100 bg-gray-50 px-2 py-1 text-gray-500">
                                <span class="flex items-center gap-1.5">
                                    <FontAwesomeIcon icon="fal fa-history" fixed-width aria-hidden="true" />
                                    {{ ctrans("Ordered before") }}
                                </span>
                                <span class="tabular-nums">{{ ctrans(":count times", { count: product.order_history_count }) }}</span>
                            </div>
                            <ul class="divide-y divide-gray-100">
                                <li
                                    v-for="line in visibleHistory(product)"
                                    :key="line.id"
                                    class="flex items-center gap-2 px-2 py-1"
                                >
                                    <span class="tabular-nums text-gray-700">{{ useFormatTime(line.date, { formatTime: "d MMM yyyy" }) }}</span>
                                    <b class="font-medium tabular-nums text-gray-900">{{ useLocaleStore().number(line.quantity) }}</b>
                                    <span
                                        v-tooltip="historyStages[line.stage].tooltip"
                                        class="ml-auto cursor-help whitespace-nowrap rounded px-1.5 text-[11px]"
                                        :class="historyStages[line.stage].class"
                                    >
                                        {{ historyStages[line.stage].label }}
                                    </span>
                                </li>
                                <li
                                    v-if="expandedHistory[product.id] && product.order_history_count > product.order_history.length"
                                    class="px-2 py-1 text-gray-400"
                                >
                                    {{ ctrans("… and :count older", { count: product.order_history_count - product.order_history.length }) }}
                                </li>
                            </ul>
                            <button
                                v-if="product.order_history.length > HISTORY_PREVIEW"
                                type="button"
                                class="w-full border-t border-gray-100 px-2 py-1 text-left text-[var(--app-accent)] hover:bg-[var(--app-accent-soft)]"
                                @click="expandedHistory[product.id] = !expandedHistory[product.id]"
                            >
                                {{ expandedHistory[product.id]
                                    ? ctrans("Show less")
                                    : ctrans("Show :count more", { count: product.order_history.length - HISTORY_PREVIEW }) }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p v-if="!products.data.length" class="py-10 text-center text-sm text-gray-400">
                {{ ctrans("No products found") }}
            </p>
        </div>
        </div>

        <aside class="sticky top-4 hidden w-80 shrink-0 lg:block xl:w-96">
            <PartnerMiniShoppingList :miniCart="miniCart" />
        </aside>
    </div>
</template>
