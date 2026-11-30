<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { computed, onUnmounted, ref, watch } from "vue"
import { InputText } from "primevue"
import { isToday, isYesterday } from "date-fns"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPhone, faPhoneSlash, faVideo, faDesktop, faArrowDown, faArrowUp, faUser, faUsers, faSearch, faTimes, faCommentDots, faChevronLeft, faChevronRight } from "@fal"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@/Common/Components/Image.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useStaffCalls } from "@/Stores/staff-calls"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faPhone, faPhoneSlash, faVideo, faDesktop, faArrowDown, faArrowUp, faUser, faUsers, faSearch, faTimes, faCommentDots, faChevronLeft, faChevronRight)

type CallRow = {
    ulid: string
    direction: "incoming" | "outgoing"
    who: string
    avatar: Record<string, string> | null
    started_by: string | null
    kind: "voice" | "video" | "screen"
    status: "live" | "answered" | "missed" | "no_answer" | "declined" | "cancelled"
    started_at: string
    duration_seconds: number | null
    conversation_ulid: string | null
    can_call_back: boolean
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    missedOnly: boolean
    calls: {
        data: CallRow[]
        links?: { prev: string | null; next: string | null }
        meta?: { current_page: number; last_page: number; total: number }
    }
}>()

const callStore = useStaffCalls()

const calledBackRow = ref<string | null>(null)
const callBack = (row: CallRow) => {
    if (!row.conversation_ulid || callStore.active || callStore.joining) {
        return
    }
    calledBackRow.value = row.ulid
    callStore.start(row.conversation_ulid, "voice")
}

const search = ref(new URLSearchParams(window.location.search).get("calls_filter[global]") ?? "")
const visit = (missed: boolean) => {
    const filter = { ...(missed ? { missed: 1 } : {}), ...(search.value.trim() ? { global: search.value.trim() } : {}) }
    router.get(route("grp.chat.staff.calls.index"), Object.keys(filter).length ? { calls_filter: filter } : {}, { preserveState: true, preserveScroll: true, replace: true })
}

const showModel = computed({
    get: () => (props.missedOnly ? "missed" : "all"),
    set: (value: string) => visit(value === "missed"),
})
const showOptions = [
    { label: ctrans("All"), value: "all" },
    { label: ctrans("Missed"), value: "missed", tone: "red" as const },
]

let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(search, () => {
    if (searchTimeout) clearTimeout(searchTimeout)
    searchTimeout = setTimeout(() => visit(props.missedOnly), 350)
})
onUnmounted(() => searchTimeout && clearTimeout(searchTimeout))

const statusLabel: Record<CallRow["status"], string> = {
    live: ctrans("On now"),
    answered: ctrans("Answered"),
    missed: ctrans("Missed"),
    no_answer: ctrans("No answer"),
    declined: ctrans("Declined"),
    cancelled: ctrans("Cancelled"),
}
const isBad = (row: CallRow) => ["missed", "no_answer", "declined"].includes(row.status)
const statusClass = (row: CallRow) => (isBad(row) ? "text-red-600" : row.status === "live" ? "text-amber-600" : "text-gray-500")
const kindIcon = { voice: "fal fa-phone", video: "fal fa-video", screen: "fal fa-desktop" }
const kindLabel = { voice: ctrans("Voice"), video: ctrans("Video"), screen: ctrans("Screen") }

const dayLabel = (iso: string) => {
    const date = new Date(iso)
    if (isToday(date)) return ctrans("Today")
    if (isYesterday(date)) return ctrans("Yesterday")
    return useFormatTime(iso, { formatTime: "EEEE, d MMMM yyyy" })
}

const days = computed(() => {
    const groups: { key: string; label: string; rows: CallRow[] }[] = []
    for (const row of props.calls.data) {
        const key = new Date(row.started_at).toDateString()
        const last = groups[groups.length - 1]
        if (last?.key === key) last.rows.push(row)
        else groups.push({ key, label: dayLabel(row.started_at), rows: [row] })
    }
    return groups
})

const total = computed(() => props.calls.meta?.total ?? props.calls.data.length)
const emptyText = computed(() => {
    if (search.value.trim()) return ctrans("No calls match “:words”", { words: search.value.trim() })
    return props.missedOnly ? ctrans("No missed calls") : ctrans("No calls yet")
})

const duration = (seconds: number | null) => {
    if (!seconds) {
        return ""
    }
    const minutes = Math.floor(seconds / 60)
    return minutes >= 60 ? `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, "0")}:${String(seconds % 60).padStart(2, "0")}` : `${minutes}:${String(seconds % 60).padStart(2, "0")}`
}

const iconButtonClass = "flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-gray-100 hover:text-[var(--app-accent)] max-md:h-11 max-md:w-11"
</script>

<template>
    <div class="min-h-[calc(100dvh_-_4rem)] md:-mb-6 max-md:min-h-[calc(100dvh_-_97px)] bg-[var(--vx-soft,#f5f3f5)] font-desk">
        <Head :title="capitalize(title)" />

        <div class="mx-auto w-full max-w-3xl px-3 pb-6 pt-3 md:px-6 md:pb-10 md:pt-8">
            <header class="flex items-baseline justify-between gap-3">
                <h1 class="text-lg font-semibold text-gray-900 md:text-2xl">{{ pageHead.title }}</h1>
                <span class="text-xs tabular-nums text-gray-500">{{ total === 1 ? ctrans("1 call") : ctrans(":count calls", { count: String(total) }) }}</span>
            </header>

            <div class="mt-2 flex items-center gap-2 max-[379px]:flex-wrap md:mt-4">
                <span class="relative min-w-0 flex-1 max-[379px]:basis-full">
                    <FontAwesomeIcon icon="fal fa-search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400" fixed-width aria-hidden="true" />
                    <InputText v-model="search" class="h-10 w-full !rounded-lg !pl-9 !pr-9" size="small" maxlength="100" :placeholder="ctrans('Search a name')" :aria-label="ctrans('Search a name')" />
                    <button v-if="search" type="button" class="absolute right-0 top-0 flex h-10 w-10 items-center justify-center text-gray-400 hover:text-gray-700" :aria-label="ctrans('Clear search')" @click="search = ''">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                </span>
                <SegmentedToggle v-model="showModel" :options="showOptions" class="shrink-0" :aria-label="ctrans('Show')" />
            </div>

            <div v-if="!days.length" class="mt-4 flex flex-col items-center gap-2 rounded-xl border border-dashed border-gray-300 bg-white px-4 py-12 text-center text-sm text-gray-500">
                <FontAwesomeIcon icon="fal fa-phone" class="text-2xl text-gray-300" fixed-width aria-hidden="true" />
                {{ emptyText }}
            </div>

            <section v-for="day in days" :key="day.key" class="mt-3 md:mt-5">
                <h2 class="px-1 pb-1.5 text-xs font-semibold text-gray-500">{{ day.label }}</h2>
                <ul class="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <li v-for="row in day.rows" :key="row.ulid" class="px-3 py-2 md:px-4 md:py-2.5">
                        <div class="flex items-center gap-3">
                            <span class="relative h-10 w-10 shrink-0">
                                <span class="flex h-full w-full items-center justify-center overflow-hidden rounded-full bg-gray-100 text-gray-400">
                                    <Image v-if="row.avatar" :src="row.avatar" :alt="row.who" image-cover />
                                    <FontAwesomeIcon v-else :icon="row.can_call_back ? 'fal fa-user' : 'fal fa-users'" fixed-width aria-hidden="true" />
                                </span>
                                <span class="absolute -bottom-0.5 -right-0.5 flex h-[18px] w-[18px] items-center justify-center rounded-full bg-white text-[9px] shadow ring-1 ring-gray-200" :class="statusClass(row)" v-tooltip="kindLabel[row.kind]">
                                    <FontAwesomeIcon :icon="isBad(row) && row.kind === 'voice' ? 'fal fa-phone-slash' : kindIcon[row.kind]" fixed-width aria-hidden="true" />
                                </span>
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline gap-2">
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium" :class="isBad(row) && row.direction === 'incoming' ? 'text-red-600' : 'text-gray-900'">{{ row.who }}</span>
                                    <time :datetime="row.started_at" class="shrink-0 text-xs tabular-nums text-gray-500 md:hidden">{{ useFormatTime(row.started_at, { formatTime: "HH:mm" }) }}</time>
                                </div>
                                <div class="flex min-w-0 items-center gap-x-1.5 whitespace-nowrap text-xs text-gray-500">
                                    <span class="inline-flex shrink-0 items-center gap-x-1" :class="statusClass(row)">
                                        <FontAwesomeIcon :icon="row.direction === 'incoming' ? 'fal fa-arrow-down' : 'fal fa-arrow-up'" transform="rotate-45" fixed-width :title="row.direction === 'incoming' ? ctrans('Called you') : ctrans('You called')" />
                                        {{ statusLabel[row.status] }}
                                    </span>
                                    <span class="hidden sm:inline">· {{ kindLabel[row.kind] }}</span>
                                    <span v-if="duration(row.duration_seconds)" class="tabular-nums">· {{ duration(row.duration_seconds) }}</span>
                                </div>
                            </div>

                            <time :datetime="row.started_at" class="hidden shrink-0 text-xs tabular-nums text-gray-500 md:block" v-tooltip="useFormatTime(row.started_at, { formatTime: 'short-datetime' })">{{ useFormatTime(row.started_at, { formatTime: "HH:mm" }) }}</time>

                            <div class="-mr-1 flex shrink-0 items-center md:w-[10.5rem] md:justify-end md:gap-x-1" :class="!row.can_call_back && 'max-md:hidden'">
                                <template v-if="row.can_call_back && row.conversation_ulid">
                                    <Link :href="route('grp.chat.staff.show', row.conversation_ulid)" :class="iconButtonClass" class="max-md:hidden" :aria-label="ctrans('Message :name', { name: row.who })" v-tooltip="ctrans('Message :name', { name: row.who })">
                                        <FontAwesomeIcon icon="fal fa-comment-dots" fixed-width aria-hidden="true" />
                                    </Link>
                                    <Button type="tertiary" size="xs" class="bg-white max-md:hidden" :label="ctrans('Call back')" :disabled="!!callStore.active || !!callStore.joining" @click="callBack(row)">
                                        <template #icon><FontAwesomeIcon icon="fal fa-phone" class="text-green-600" fixed-width aria-hidden="true" /></template>
                                    </Button>
                                    <button type="button" :class="iconButtonClass" class="disabled:opacity-40 md:hidden" :aria-label="ctrans('Call :name', { name: row.who })" :disabled="!!callStore.active || !!callStore.joining" @click="callBack(row)">
                                        <FontAwesomeIcon icon="fal fa-phone" class="text-lg text-green-600" fixed-width aria-hidden="true" />
                                    </button>
                                </template>
                            </div>
                        </div>
                        <p v-if="calledBackRow === row.ulid && callStore.error?.conversationUlid === row.conversation_ulid" class="mt-1 pl-[3.25rem] text-xs text-red-600" role="alert">{{ callStore.error?.text }}</p>
                    </li>
                </ul>
            </section>

            <nav v-if="(calls.meta?.last_page ?? 1) > 1" class="mt-4 flex items-center justify-between gap-3" :aria-label="ctrans('Pages')">
                <Button type="tertiary" class="bg-white" :label="ctrans('Newer')" :disabled="!calls.links?.prev" @click="calls.links?.prev && router.visit(calls.links.prev)">
                    <template #icon><FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" /></template>
                </Button>
                <span class="text-xs tabular-nums text-gray-500">{{ calls.meta?.current_page }} / {{ calls.meta?.last_page }}</span>
                <Button type="tertiary" class="bg-white" :label="ctrans('Older')" :disabled="!calls.links?.next" @click="calls.links?.next && router.visit(calls.links.next)">
                    <template #icon><FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" /></template>
                </Button>
            </nav>
        </div>
    </div>
</template>
