<script setup lang="ts">
import { productNameWithPackAndSize } from "@/Composables/useBasketSizeSuffix"
import { computed, inject } from 'vue'
import Skeleton from '@/Components/Pure/Skeleton.vue'
import Image from '@common/Components/Image.vue'
import LinkIris from '@/Iris/Components/LinkIris.vue'
import { useLocaleStore } from '@/Stores/locale'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { Image as ImgTS } from '@/types/Image'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { searchRoute, searchTooLong } from '@/Iris/Composables/useSearchRoute'
import SearchTooLongWarning from '@/Iris/Components/SearchTooLongWarning.vue'
import { useFormatTime } from '@/Composables/useFormatTime'
import GoldenProductBadge from '@/Components/CMS/Webpage/Products/GoldenProductBadge.vue'

// Mobile twin of SearchResultCatalogue: one thumb-friendly scrolling list instead of
// desktop's three columns. Chips for categories/collections, large tappable product rows.

const model = defineModel<boolean>('open')

const props = defineProps<{
    results: {
        products: {
            id: number
            code: string
            name: string
            image: ImgTS
            price?: number | string | null
            stock?: number | null
            is_pre_order?: boolean
            units?: number | string | null
            unit?: string | null
            is_golden_product?: boolean
            url?: string
            matches_name?: boolean
            description_snippet?: string | null
        }[]
        product_categories: {
            id: number
            code: string
            name: string
            type?: string
            image: ImgTS
            url?: string
        }[]
        collections: {
            id: number
            code: string
            name: string
            image: ImgTS
            url?: string
        }[]
        best_match?: {
            type: string
            id: number
            code: string
            name: string
            image: ImgTS
            url?: string
        } | null
        orders?: {
            id: number
            code: string
            customer_reference?: string | null
            state: string
            state_label?: string | null
            state_icon?: { icon?: string; color?: string; tooltip?: string } | null
            date?: string
            total_amount?: number | string | null
            url: string
        }[]
        invoices?: {
            id: number
            code: string
            type: string
            date?: string
            total_amount?: number | string | null
            url: string
        }[]
    } | null
    isLoading: boolean
    query: string
    searchLogUlid?: string | null
}>()

// keepalive fetch survives the navigation the click triggers
const recordClick = (url?: string | null) => {
    if (!props.searchLogUlid || !url) return
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    fetch(route(searchRoute('click')), {
        method: 'POST',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': token },
        body: JSON.stringify({ ulid: props.searchLogUlid, url }),
    }).catch(() => {})
}

const layout = inject('layout', retinaLayoutStructure)
const locale = useLocaleStore()
const currency = layout?.iris?.currency

const formatPrice = (price?: number | string | null) => {
    if (price === null || price === undefined || price === '') return null
    return locale.currencyFormat(currency?.code, Number(price))
}

// A family sent as best_match leads the list as a spotlight card; otherwise the first product whose
// name or code holds every searched word leads it, and the rest render small
const bestFamily = computed(() => props.results?.best_match?.type === 'product_category' ? props.results.best_match : null)
const bestProduct = computed(() => bestFamily.value ? null : props.results?.products?.find(product => product.matches_name !== false) ?? null)
const products = computed(() => {
    const others = props.results?.products?.filter(product => product !== bestProduct.value) ?? []
    return bestProduct.value ? [bestProduct.value, ...others.slice(0, 10)] : others.slice(0, 10)
})
const isSpotlight = (index: number): boolean => index === 0 && !!bestProduct.value

// Only sent by SearchIrisCatalogue when a customer is signed in, and only their own documents
const orders = computed(() => props.results?.orders ?? [])
const invoices = computed(() => props.results?.invoices ?? [])

// Categories and collections share one chip strip, capped to keep it scannable
const chips = computed(() => [
    ...(props.results?.product_categories ?? []).slice(0, 6).map((item) => ({ ...item, key: `category-${item.id}` })),
    ...(props.results?.collections ?? []).slice(0, 4).map((item) => ({ ...item, key: `collection-${item.id}` })),
])

const viewAllUrl = computed(() => `/search?q=${encodeURIComponent(props.query ?? '')}`)

const escapeHtml = (value: string): string =>
    value.replace(/[&<>"']/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[char] as string))

const escapeRegExp = (value: string): string => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

// Each searched word is marked where a word of the text starts with it, as the search matches it
const highlightMatch = (text?: string | null): string => {
    const safe = escapeHtml(text ?? '')
    const words = (props.query ?? '').toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean)
    if (!words.length) {
        return safe
    }
    const alternatives = words.map(word => escapeRegExp(escapeHtml(word))).sort((a, b) => b.length - a.length).join('|')
    const pattern = new RegExp(`(?<![\\p{L}\\p{N}&#])(${alternatives})`, 'giu')
    return safe.replace(pattern, '<mark class="lb-search-highlight">$1</mark>')
}

const getProductName = productNameWithPackAndSize

// Price sent from the backend is for the whole pack of `units`; show the per-unit price too
const getProductPrice = (product: { price?: number | string | null; unit?: string | null; units?: number | string | null }): string | null => {
    if (product.price === null || product.price === undefined || product.price === '') {
        return null
    }

    const units = Number(product.units) || 1
    const price = formatPrice(Number(product.price) / units)
    if (!price) return null
    if (product.unit) {
        return `${price}/${product.unit}`
    }
    return `${price}`
}
</script>

<template>
    <div class="h-full min-h-0 w-full flex flex-col overflow-y-auto overscroll-contain">
        <template v-if="isLoading">
            <div class="shrink-0 flex gap-2 px-4 pt-4 pb-2 overflow-hidden">
                <Skeleton v-for="i in 4" :key="i" width="6rem" height="2rem" border-radius="9999px" class="shrink-0" />
            </div>
            <div class="px-4 py-2 space-y-4">
                <div v-for="i in 6" :key="i" class="flex items-center gap-3">
                    <Skeleton width="3.5rem" height="3.5rem" />
                    <div class="flex-1">
                        <Skeleton width="85%" height="0.875rem" class="mb-2" />
                        <Skeleton width="40%" height="0.875rem" />
                    </div>
                </div>
            </div>
        </template>

        <template v-else>
            <!-- Your orders: only present for a signed in customer -->
            <div v-if="orders.length" class="px-4 pt-4 space-y-2">
                <p class="text-base font-bold text-[var(--theme-color-0)]">{{ ctrans('Your orders') }}</p>
                <LinkIris
                    v-for="order in orders"
                    :key="order.id"
                    :href="order.url"
                    class="block rounded-md border border-gray-200 bg-white px-3 py-2.5"
                    @click="() => { recordClick(order.url); model = false }"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-800 truncate" v-html="highlightMatch(order.code)" />
                        <span v-if="order.state_label" class="text-xs text-gray-500 whitespace-nowrap">{{ order.state_label }}</span>
                    </div>
                    <div class="mt-0.5 flex items-center justify-between gap-2 text-xs text-gray-500">
                        <span class="truncate" v-html="order.customer_reference ? highlightMatch(order.customer_reference) : useFormatTime(order.date, { formatTime: 'mdy' })" />
                        <span v-if="formatPrice(order.total_amount)" class="whitespace-nowrap font-semibold text-[var(--theme-color-0)]">{{ formatPrice(order.total_amount) }}</span>
                    </div>
                </LinkIris>
            </div>

            <!-- Your invoices: only present for a signed in customer -->
            <div v-if="invoices.length" class="px-4 pt-4 space-y-2">
                <p class="text-base font-bold text-[var(--theme-color-0)]">{{ ctrans('Your invoices') }}</p>
                <LinkIris
                    v-for="invoice in invoices"
                    :key="invoice.id"
                    :href="invoice.url"
                    class="block rounded-md border border-gray-200 bg-white px-3 py-2.5"
                    @click="() => { recordClick(invoice.url); model = false }"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-800 truncate" v-html="highlightMatch(invoice.code)" />
                        <span v-if="formatPrice(invoice.total_amount)" class="whitespace-nowrap text-xs font-semibold text-[var(--theme-color-0)]">{{ formatPrice(invoice.total_amount) }}</span>
                    </div>
                    <div class="mt-0.5 text-xs text-gray-500">{{ useFormatTime(invoice.date, { formatTime: 'mdy' }) }}</div>
                </LinkIris>
            </div>

            <!-- Categories & collections as a horizontally scrollable chip strip -->
            <div v-if="chips.length" class="shrink-0 flex gap-2 px-4 pt-4 pb-2 overflow-x-auto no-scrollbar">
                <LinkIris
                    v-for="chip in chips"
                    :key="chip.key"
                    :href="chip.url"
                    class="shrink-0 max-w-[60vw] truncate rounded-full border border-[var(--theme-color-0)] text-[var(--theme-color-0)] text-sm px-4 py-1.5 active:bg-[color-mix(in_srgb,var(--theme-color-0)_15%,transparent)]"
                    @click="() => recordClick(chip.url)"
                    @success="() => model = false"
                >
                    <span class="mr-1" v-html="highlightMatch(chip.name)" />
                    <span class="text-xs opacity-60" v-html="highlightMatch(chip.code)" />
                </LinkIris>
            </div>

            <!-- Products: large tappable rows, best match leads -->
            <div v-if="bestFamily || products.length" class="px-2 py-1">
                <LinkIris
                    v-if="bestFamily"
                    :href="bestFamily.url"
                    class="group flex items-center gap-3 min-w-0 rounded-md px-2 py-2.5 active:bg-[color-mix(in_srgb,var(--theme-color-0)_10%,var(--theme-color-1))]"
                    @click="() => recordClick(bestFamily.url)"
                    @success="() => model = false"
                >
                    <div class="w-20 h-20 bg-gray-50 overflow-hidden flex-shrink-0 flex items-center justify-center">
                        <Image v-if="bestFamily.image" :src="bestFamily.image" class="w-full h-full object-cover" />
                        <span v-else class="text-[10px] text-gray-300 font-bold uppercase">{{ bestFamily.code?.slice(0, 3) }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-base font-semibold text-slate-800 leading-snug line-clamp-2" v-html="highlightMatch(bestFamily.name)" />
                        <p class="text-sm mt-0.5"><span class="text-xs text-gray-400" v-html="highlightMatch(bestFamily.code)" /></p>
                    </div>
                </LinkIris>
                <LinkIris
                    v-for="(product, index) in products"
                    :key="product.id"
                    :href="product.url"
                    class="group flex items-center gap-3 min-w-0 rounded-md px-2 py-2.5 active:bg-[color-mix(in_srgb,var(--theme-color-0)_10%,var(--theme-color-1))]"
                    @click="() => recordClick(product.url)"
                    @success="() => model = false"
                >
                    <div
                        class="relative bg-gray-50 overflow-hidden flex-shrink-0 flex items-center justify-center"
                        :class="isSpotlight(index) ? 'w-20 h-20' : 'w-14 h-14'"
                    >
                        <Image v-if="product.image" :src="product.image" class="w-full h-full object-cover" :class="{ 'grayscale opacity-60': product.stock === 0 && !product.is_pre_order }" />
                        <span v-else class="text-[10px] text-gray-300 font-bold uppercase">{{ product.code?.slice(0, 3) }}</span>
                        <GoldenProductBadge v-if="product.is_golden_product" class="absolute left-0.5 top-0.5 z-10 origin-top-left scale-[0.62]" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p
                            class="text-slate-800 leading-snug line-clamp-2"
                            :class="isSpotlight(index) ? 'text-base font-semibold' : 'text-sm font-medium'"
                            v-html="highlightMatch(getProductName(product))"
                        />
                        <p class="text-sm mt-0.5 truncate">
                            <span class="text-xs text-gray-400 mr-1" v-html="highlightMatch(product.code)" />
                            <span v-if="getProductPrice(product)" class="font-bold text-[var(--theme-color-0)]">
                                {{ formatPrice(Number(product.price)) }} <span v-if="Number(product.units) !== 1" class="font-normal opacity-80">({{ getProductPrice(product) }})</span>
                            </span>
                        </p>
                        <p
                            v-if="product.description_snippet"
                            class="text-xs text-gray-500 mt-0.5 line-clamp-2 leading-snug"
                            v-html="highlightMatch(product.description_snippet)"
                        />
                    </div>
                </LinkIris>

                <LinkIris
                    :href="viewAllUrl"
                    class="block px-2 py-3"
                    @success="() => model = false"
                >
                    <Button
                        type="tertiary"
                        :label="ctrans('View all results')"
                        full
                    />
                </LinkIris>
            </div>
            <SearchTooLongWarning v-else-if="searchTooLong(query)" :query="query" class="m-4" />
            <div v-else class="flex-1 flex items-center justify-center text-gray-400 text-sm py-16">
                {{ ctrans('No products found') }}
            </div>
        </template>
    </div>
</template>

<style scoped>
:deep(.lb-search-highlight) {
    background: color-mix(in srgb, var(--theme-color-0) 90%, transparent);
    color: var(--theme-color-1);
    font-weight: normal;
    border-radius: 2px;
    padding: 0 2px;
}

.no-scrollbar {
    scrollbar-width: none;
}
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
</style>
