<script lang="ts">
export interface SearchResult<T = unknown> {
    key: string | number
    author: string | null
    user_id?: number | null
    sent_at: string | null
    segments: { text: string; hit: boolean }[]
    target: T
}

export interface SearchMemory {
    words: string
    results: SearchResult[] | null
    hasMore: boolean
    index: number
}
</script>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import InputText from "@/Components/Pure/InputText.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChevronDown, faChevronUp, faSearch, faTimes } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { nameFor } from "@/Composables/useStaffNicknames"
import { useFormatTime } from "@/Composables/useFormatTime"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"

const MIN_LETTERS = 2

const props = defineProps<{
    find: (words: string) => Promise<{ items: SearchResult[]; hasMore: boolean }>
    jump: (target: any) => Promise<boolean>
    memory?: SearchMemory
    detached?: boolean
}>()
const emit = defineEmits<{ (e: "close"): void }>()

const root = ref<HTMLElement | null>(null)
const query = ref(props.memory?.words ?? "")
const results = ref<SearchResult[] | null>(props.memory?.results ?? null)
const hasMore = ref(props.memory?.hasMore ?? false)
const isLoading = ref(false)
const isListOpen = ref(!props.memory?.results)
const error = ref<string | null>(null)
const index = ref(props.memory?.index ?? -1)
const isJumping = ref(false)

const words = computed(() => query.value.trim())
const total = computed(() => results.value?.length ?? 0)
const canSearch = computed(() => words.value.length >= MIN_LETTERS)

let requestId = 0
const load = async () => {
    const current = ++requestId
    if (!canSearch.value) {
        results.value = null
        isLoading.value = false
        return
    }
    isLoading.value = true
    error.value = null
    try {
        const found = await props.find(words.value)
        if (current !== requestId) return
        results.value = found.items
        hasMore.value = found.hasMore
        index.value = -1
    } catch {
        if (current !== requestId) return
        results.value = null
        error.value = ctrans("The search did not work, try again")
    } finally {
        if (current === requestId) isLoading.value = false
    }
}

let timeout: ReturnType<typeof setTimeout> | null = null
watch(words, () => {
    if (timeout) clearTimeout(timeout)
    requestId++
    error.value = null
    isListOpen.value = true
    timeout = setTimeout(load, 300)
})

const remember = () => {
    if (props.memory) Object.assign(props.memory, { words: words.value, results: results.value, hasMore: hasMore.value, index: index.value })
}

const show = async (position: number) => {
    const result = results.value?.[position]
    if (!result || isJumping.value) return
    index.value = position
    remember()
    isListOpen.value = false
    isJumping.value = true
    error.value = null
    try {
        if (!(await props.jump(result.target))) error.value = ctrans("That message is too far back to show here")
    } catch {
        error.value = ctrans("The messages could not be loaded, try again")
    } finally {
        isJumping.value = false
    }
}
const step = (by: 1 | -1) => total.value && show((index.value + by + total.value) % total.value)

const onEnter = (event: KeyboardEvent) => {
    if (event.isComposing) return
    if (index.value < 0) show(0)
    else step(event.shiftKey ? -1 : 1)
}

onMounted(() => {
    if (!props.memory?.results) nextTick(() => root.value?.querySelector("input")?.focus())
})
onUnmounted(() => {
    requestId++
    if (timeout) clearTimeout(timeout)
})

const buttonClass = "flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5 disabled:opacity-40"
</script>

<template>
    <div ref="root" class="verba-search relative z-20 shrink-0 border-[var(--vx-head-line,#e5e7eb)] bg-[var(--vx-head-bg,#ffffff)]" :class="detached ? 'm-2 mb-0 rounded-xl border shadow-sm' : 'border-b'" role="search" :aria-label="ctrans('Search in this chat')" @keydown.esc.prevent.stop="emit('close')">
        <div class="flex items-center gap-x-1 px-3 py-1.5">
            <span class="relative min-w-0 flex-1">
                <FontAwesomeIcon icon="fal fa-search" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-gray-400" fixed-width aria-hidden="true" />
                <InputText v-model="query" class="w-full !pl-8" size="small" maxlength="200" :placeholder="ctrans('Search in this chat')" :aria-label="ctrans('Search in this chat')" @focus="isListOpen = true" @keydown.enter.prevent="onEnter" />
            </span>
            <span v-if="isLoading || isJumping" class="flex w-8 shrink-0 justify-center"><LoadingIcon /></span>
            <span v-else-if="index >= 0" class="shrink-0 px-1 text-xs tabular-nums text-[var(--vx-head-muted,#4b5563)]" aria-live="polite">{{ index + 1 }}/{{ total }}</span>
            <button type="button" :class="buttonClass" :disabled="!total || isJumping" :aria-label="ctrans('Older result')" v-tooltip.bottom="ctrans('Older result')" @click="step(1)">
                <FontAwesomeIcon icon="fal fa-chevron-up" fixed-width aria-hidden="true" />
            </button>
            <button type="button" :class="buttonClass" :disabled="!total || isJumping" :aria-label="ctrans('Newer result')" v-tooltip.bottom="ctrans('Newer result')" @click="step(-1)">
                <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width aria-hidden="true" />
            </button>
            <button type="button" :class="buttonClass" :aria-label="ctrans('Close the search')" @click="emit('close')">
                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
            </button>
        </div>
        <p v-if="error" class="px-4 pb-2 text-xs text-red-600" role="alert">{{ error }}</p>

        <div v-if="isListOpen && canSearch && results && !error" class="absolute inset-x-0 top-full max-h-[min(24rem,50dvh)] overflow-y-auto border-gray-200 bg-white shadow-lg" :class="detached ? 'mt-1 rounded-xl border' : 'border-b'">
            <p v-if="!total && !isLoading" class="px-4 py-3 text-sm text-gray-500">{{ ctrans("No messages match “:words”", { words }) }}</p>
            <ul v-else class="divide-y divide-gray-100">
                <li v-for="(result, position) in results" :key="result.key">
                    <button type="button" class="block w-full px-4 py-2 text-left hover:bg-gray-50" :class="position === index && 'bg-[var(--app-accent-soft)]'" @click="show(position)">
                        <span class="flex items-baseline gap-x-2">
                            <span class="truncate text-sm font-semibold text-gray-900">{{ result.author ? nameFor(result.user_id, result.author) : ctrans("Unknown person") }}</span>
                            <span v-if="result.sent_at" class="shrink-0 text-xs text-gray-500">{{ useFormatTime(result.sent_at, { formatTime: "hm" }) }}</span>
                        </span>
                        <span class="line-clamp-2 break-words text-sm text-gray-600"><template v-for="(segment, part) in result.segments" :key="part"><mark v-if="segment.hit" class="rounded bg-amber-200 text-gray-900">{{ segment.text }}</mark><template v-else>{{ segment.text }}</template></template></span>
                    </button>
                </li>
            </ul>
            <p v-if="hasMore" class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ ctrans("Only the newest :count are shown. Add more words to find older ones.", { count: String(total) }) }}</p>
        </div>
    </div>
</template>
