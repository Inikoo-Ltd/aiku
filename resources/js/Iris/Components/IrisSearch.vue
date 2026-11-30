<script setup lang="ts">
import AssistantIcon from "@/Iris/Components/AssistantIcon.vue"
import { ref, computed, watch, onBeforeMount, defineAsyncComponent, nextTick, inject } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import { debounce } from "lodash-es"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faSearch } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import Popover from "primevue/popover"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { searchRoute } from "@/Iris/Composables/useSearchRoute"
import { useSearchFeaturedItems } from "@/Iris/Composables/useSearchFeaturedItems"
import { useShoppingAssistant } from "@/Iris/Composables/useShoppingAssistant"
library.add(faSearch)

const SearchResultCatalogue = defineAsyncComponent(() => import("@/Iris/Components/SearchResultCatalogue.vue"))
const SearchFeatured = defineAsyncComponent(() => import("@/Iris/Components/SearchFeatured.vue"))

const props = defineProps<{
    id: string
    fieldValueSearch?: {
        placeholder?: string
    }
}>()

const layout = inject('layout', retinaLayoutStructure)

const inputValue = ref('')

const { assistant, askLabel, offerLabel, looksLikeANeed, openAssistant } = useShoppingAssistant()

const askAssistant = () => {
    closePopover()
    openAssistant(inputValue.value)
}

onBeforeMount(() => {
    const params = new URLSearchParams(window.location.search)
    const q = params.get('q')
    if (q) inputValue.value = q
})

const internalResults = ref<any>(null)
const searchLogUlid = ref<string | null>(null)
const isInternalLoading = ref(false)
const showDropdown = ref(false)
const inputRef = ref<HTMLInputElement | null>(null)
const popoverRef = ref<InstanceType<typeof Popover> | null>(null)
const isPopoverVisible = ref(false)
let internalAbort: AbortController | null = null

// Same client-side cache as the staff SearchBar: repeated queries within the TTL
// (backspacing, retyping) render instantly without hitting the server
const CACHE_TTL_MS = 30_000
const CACHE_MAX_ENTRIES = 50
const responseCache = new Map<string, { data: any, expiresAt: number }>()

const cacheResponse = (query: string, data: any) => {
    if (responseCache.size >= CACHE_MAX_ENTRIES) {
        responseCache.delete(responseCache.keys().next().value as string)
    }
    responseCache.set(query, { data, expiresAt: Date.now() + CACHE_TTL_MS })
}

const getCachedResponse = (query: string): any | null => {
    const entry = responseCache.get(query)
    if (!entry) return null
    if (entry.expiresAt < Date.now()) {
        responseCache.delete(query)
        return null
    }
    return entry.data
}

const openPopover = () => {
    if (isPopoverVisible.value || !inputRef.value) {
        return
    }
    popoverRef.value?.show({ currentTarget: inputRef.value } as any)
}

const closePopover = () => {
    popoverRef.value?.hide()
}

// Point the popover caret at the horizontal center of the input, even though the
// panel itself spans the full viewport width (PrimeVue can no longer shift it to align)
const updateCaretPosition = () => {
    if (!inputRef.value) {
        return
    }
    const rect = inputRef.value.getBoundingClientRect()
    const panel = document.querySelector('.iris-search-popover') as HTMLElement | null
    panel?.style.setProperty('--caret-left', `${rect.left + rect.width / 2}px`)
}

const onPopoverShow = () => {
    isPopoverVisible.value = true
    showDropdown.value = true
    nextTick(updateCaretPosition)
    window.addEventListener('resize', updateCaretPosition)
    window.addEventListener('scroll', updateCaretPosition, true)
}

const onPopoverHide = () => {
    isPopoverVisible.value = false
    showDropdown.value = false
    window.removeEventListener('resize', updateCaretPosition)
    window.removeEventListener('scroll', updateCaretPosition, true)
}

// A slow typist starts a search per letter; aborting the previous one meant nothing showed
// until typing stopped (HELP-5006). Every answer is shown unless a newer one already is.
let internalRequestId = 0
let lastShownRequestId = 0

const fetchResults = debounce(async (query: string) => {
    const requestId = ++internalRequestId
    if (!internalAbort || internalAbort.signal.aborted) {
        internalAbort = new AbortController()
    }
    isInternalLoading.value = true
    try {
        const { data } = await axios.get(
            route(searchRoute('catalogue'), { q: query, source: 'desktop_bar', ...(assistant.value ? { assistant: 1 } : {}) }),
            { signal: internalAbort.signal }
        )
        cacheResponse(query, data)
        if (requestId < lastShownRequestId) {
            return
        }
        lastShownRequestId = requestId
        internalResults.value = data.results ?? null
        searchLogUlid.value = data.search_log_ulid ?? null
    } catch (error) {
        if (axios.isCancel(error) || requestId !== internalRequestId) {
            return
        }
        console.error('Iris catalogue search failed', error)
        internalResults.value = null
    } finally {
        if (requestId === internalRequestId) {
            isInternalLoading.value = false
        }
    }
}, 250)

const cancelPendingSearch = () => {
    fetchResults.cancel()
    internalAbort?.abort()
    internalAbort = null
    isInternalLoading.value = false
}

// An empty field shows what the shop merchandises instead of nothing at all. The popover
// only opens once there is something to put in it, so a shop without featured items keeps
// the plain focus behaviour.
const { featuredResults, isFeaturedLoading, hasFeaturedResults, fetchFeaturedResults } = useSearchFeaturedItems()

const isShowingFeatured = computed(() => !inputValue.value.trim() && (isFeaturedLoading.value || hasFeaturedResults.value))

let isInputFocused = false

const showFeaturedOrClose = async () => {
    await fetchFeaturedResults()

    if (!isInputFocused || inputValue.value.trim()) {
        return
    }

    if (hasFeaturedResults.value) {
        openPopover()
    } else {
        closePopover()
    }
}

// On the results page the box is pre-filled from ?q=, so typing without selecting first
// prepends to the old term and searches the concatenation ("incensesalt lampssoap loaves").
// Selecting on focus makes the next keystroke replace it, while still allowing edits.
let isFocusSelection = false

const onFocus = (event: FocusEvent) => {
    isFocusSelection = true
    isInputFocused = true;
    (event.target as HTMLInputElement)?.select()

    if (inputValue.value.trim()) {
        openPopover()
        return
    }

    showFeaturedOrClose()
}

// The mouseup of the click that focused the field would otherwise collapse that selection
const onMouseUp = (event: MouseEvent) => {
    if (isFocusSelection) {
        event.preventDefault()
        isFocusSelection = false
    }
}

const onBlur = () => {
    isFocusSelection = false
    isInputFocused = false
}

const onSearchInput = (event: Event) => {
    inputValue.value = (event.target as HTMLInputElement)?.value ?? ''

    if (!inputValue.value.trim()) {
        cancelPendingSearch()
        internalResults.value = null
        showFeaturedOrClose()
        return
    }

    openPopover()

    const cached = getCachedResponse(inputValue.value)
    if (cached) {
        cancelPendingSearch()
        internalResults.value = cached.results ?? null
        searchLogUlid.value = cached.search_log_ulid ?? null
        return
    }

    isInternalLoading.value = true
    fetchResults(inputValue.value)
}

// SearchResultCatalogue sets open=false when a result is clicked
watch(showDropdown, (open) => {
    if (!open) {
        closePopover()
    }
})

const visitSearchPage = () => {
    if (!inputValue.value) {
        return
    }
    if (route().current()?.startsWith('iris.')) {
        router.get(`/search?q=${encodeURIComponent(inputValue.value)}`)
    } else {
        window.location.href = `/search?q=${encodeURIComponent(inputValue.value)}`
    }
}
</script>

<template>
    <div class="iris-search-box flex w-full min-w-28 items-center gap-1 md:min-w-0">
        <div class="group relative flex h-12 min-w-0 flex-1 items-center rounded-full border border-[#d1d5db] bg-white focus-within:border-transparent focus-within:ring-2 focus-within:ring-gray-700">
            <input
                ref="inputRef"
                :value="inputValue"
                @input="onSearchInput"
                @focus="onFocus"
                @mouseup="onMouseUp"
                @blur="onBlur"
                class="h-full min-w-0 flex-1 rounded-full border-0 bg-transparent pl-10 pr-3 focus:border-0 focus:ring-0 disabled:cursor-not-allowed disabled:bg-gray-200"
                :id="id || 'inputIrisSearch'"
                :placeholder="fieldValueSearch?.placeholder ?? ctrans('Search')"
                @keydown.enter="() => visitSearchPage()"
            />
            <FontAwesomeIcon icon="far fa-search" class="group-focus-within:text-gray-700 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" fixed-width aria-hidden="true" />
        </div>
        <Button
            v-if="assistant"
            :label="askLabel"
            :title="askLabel"
            :aria-label="askLabel"
            type="tertiary"
            class="iris-search-ask !h-12 shrink-0 !gap-1.5 !rounded-full !border-transparent !bg-transparent !px-4 !py-0 text-sm font-medium"
            @click="askAssistant"
        >
            <template #icon>
                <AssistantIcon themed class="iris-search-ask-icon" />
            </template>
        </Button>

        <!-- Catalogue results in a centered popover with an arrow to the input -->
        <Popover
            ref="popoverRef"
            appendTo="body"
            :dismissable="true"
            class="iris-search-popover !w-[90vw] -translate-x-1/2"
            style="left: 50%"
            @show="onPopoverShow"
            @hide="onPopoverHide"
        >
            <div v-if="isShowingFeatured" class="max-h-[70vh] overflow-y-auto">
                <SearchFeatured
                    v-model:open="showDropdown"
                    :results="featuredResults"
                    :is-loading="isFeaturedLoading"
                />
            </div>
            <template v-else>
                <button
                    v-if="assistant && looksLikeANeed(inputValue)"
                    type="button"
                    class="flex w-full items-center gap-3 border-b border-gray-200 px-4 pb-3 pt-4 text-left text-sm hover:bg-gray-50"
                    @click="askAssistant"
                >
                    <AssistantIcon themed />
                    <span class="min-w-0 flex-1 truncate">
                        <span class="font-semibold">{{ offerLabel }}</span>
                        <span class="text-gray-500"> &ldquo;{{ inputValue.trim() }}&rdquo;</span>
                    </span>
                </button>
                <div class="h-[70vh] max-h-[550px] overflow-hidden">
                    <SearchResultCatalogue
                        v-model:open="showDropdown"
                        :results="internalResults"
                        :is-loading="isInternalLoading && !internalResults"
                        :query="inputValue"
                        :search-log-ulid="searchLogUlid"
                    />
                </div>
            </template>
        </Popover>
    </div>
</template>

<style lang="scss">
.iris-search-box {
    container-type: inline-size;
}

.iris-search-box .iris-search-ask {
    position: relative;
    overflow: hidden;
    color: var(--theme-color-4) !important;
    transition: background-color 0.25s ease, transform 0.25s ease, box-shadow 0.25s ease;
}

.iris-search-box .iris-search-ask .iris-search-ask-icon,
.iris-search-box .iris-search-ask > span {
    color: var(--theme-color-4) !important;
}

.iris-search-box .iris-search-ask .iris-search-ask-icon {
    transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.iris-search-box .iris-search-ask::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(110deg, transparent 30%, rgba(255, 255, 255, 0.85) 50%, transparent 70%);
    transform: translateX(-120%);
    pointer-events: none;
}

.iris-search-box .iris-search-ask:hover {
    background-color: color-mix(in srgb, var(--theme-color-4) 12%, white) !important;
    box-shadow: 0 4px 12px -4px color-mix(in srgb, var(--theme-color-4) 45%, transparent);
    transform: translateY(-1px);
}

.iris-search-box .iris-search-ask:hover .iris-search-ask-icon {
    transform: rotate(20deg) scale(1.2);
    animation: iris-search-ask-twinkle 1.2s ease-in-out 0.4s infinite;
}

.iris-search-box .iris-search-ask .little-bird-icon {
    width: 2.5rem;
    height: 2.5rem;
}

.iris-search-box .iris-search-ask:hover .little-bird-icon {
    transform: none;
    animation: none;
}

.iris-search-box .iris-search-ask:hover::after {
    transform: translateX(120%);
    transition: transform 0.7s ease;
}

.iris-search-box .iris-search-ask:active {
    transform: translateY(0) scale(0.97);
}

@keyframes iris-search-ask-twinkle {
    0%, 100% {
        transform: rotate(20deg) scale(1.2);
        opacity: 1;
    }

    50% {
        transform: rotate(-10deg) scale(1);
        opacity: 0.7;
    }
}

@media (prefers-reduced-motion: reduce) {
    .iris-search-box .iris-search-ask,
    .iris-search-box .iris-search-ask .iris-search-ask-icon {
        transition: background-color 0.15s;
        animation: none !important;
        transform: none !important;
    }

    .iris-search-box .iris-search-ask::after {
        display: none;
    }
}

.iris-search-box .iris-search-ask:focus-visible {
    outline: 2px solid var(--theme-color-4);
    outline-offset: 2px;
}

.iris-search-box .iris-search-ask > span {
    max-width: 10rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

@container (max-width: 26rem) {
    .iris-search-box .iris-search-ask > span {
        display: none;
    }

    .iris-search-box .iris-search-ask {
        width: 3rem;
        justify-content: center;
        padding-inline: 0 !important;
    }
}

/* Search popover: full-width panel pinned to the viewport */
.iris-search-popover.p-popover {
    max-width: none !important;
}

/* Caret: an accent diamond aimed at the input center (--caret-left is set in JS on show) */
.iris-search-popover.p-popover::before {
    display: none !important;
}

.iris-search-popover.p-popover::after {
    content: "" !important;
    position: absolute !important;
    top: -5px !important;
    left: var(--caret-left, 50%) !important;
    width: 12px !important;
    height: 12px !important;
    margin-left: -6px !important;
    background: var(--theme-color-0) !important;
    border: none !important;
    border-radius: 2px 0 0 0 !important;
    box-shadow: none !important;
    transform: rotate(45deg) !important;
}

.iris-search-popover .p-popover-content {
    padding: 0 !important;
    overflow: hidden !important;
    border-radius: inherit;
}
</style>
