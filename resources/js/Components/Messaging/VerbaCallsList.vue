<!--
  - Author Louis Perez
  - Created on 02-12-2026-17h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script lang="ts">
import type { Image as ImageProxy } from "@/types/Image"

export type CallRow = {
    ulid: string
    direction: "incoming" | "outgoing"
    who: string
    avatar: ImageProxy | null
    started_by: string | null
    kind: "voice" | "video" | "screen"
    status: "live" | "answered" | "missed" | "no_answer" | "declined" | "cancelled"
    started_at: string
    duration_seconds: number | null
    conversation_ulid: string | null
    can_call_back: boolean
    can_join: boolean
    participants: CallParticipant[]
    summary: "pending" | "unread" | "read" | null
    other_user_id?: number | null
}

export type CallParticipant = {
    id?: number | null
    name: string
    avatar: ImageProxy | null
    is_guest: boolean
}

type CallsPage = {
    data: CallRow[]
    links?: { prev: string | null; next: string | null }
    meta?: { current_page: number; last_page: number; total: number }
}

const kept: { missedOnly: boolean; search: string; page: CallsPage | null; selected: string | null; scroll: number } = { missedOnly: false, search: "", page: null, selected: null, scroll: 0 }
</script>

<script setup lang="ts">
import { usePage } from "@inertiajs/vue3"
import { computed, nextTick, onBeforeUnmount, onMounted, onUnmounted, ref, watch } from "vue"
import axios from "axios"
import InputText from "@/Components/Pure/InputText.vue"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import { isToday, isYesterday } from "date-fns"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowDown, faArrowUp, faChevronLeft, faChevronRight, faDesktop, faFileAlt, faFilter, faPhone, faPhoneSlash, faRedo, faTimes, faUser, faUsers, faVideo } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import VerbaCallSummary from "@/Components/Messaging/VerbaCallSummary.vue"
import { markCallsSeen } from "@/Composables/useVerbaActivity"
import { nameFor } from "@/Composables/useStaffNicknames"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Image from "@/Common/Components/Image.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { readCachedList, writeCachedList } from "@/Composables/useStaffChatCache"
import { useStaffCalls } from "@/Stores/staff-calls"

library.add(faArrowDown, faArrowUp, faChevronLeft, faChevronRight, faDesktop, faFileAlt, faFilter, faPhone, faPhoneSlash, faRedo, faTimes, faUser, faUsers, faVideo)

const emit = defineEmits<{ open: [row: CallRow] }>()

const callStore = useStaffCalls()
const missedOnly = ref(kept.missedOnly)
const search = ref(kept.search)
const page = ref<CallsPage | null>(kept.page)
const selected = ref<string | null>(null)
const isLoading = ref(!kept.page)
const error = ref<string | null>(null)
const scroller = ref<HTMLElement | null>(null)

const userId = (): number | undefined => usePage().props?.auth?.user?.id
const cacheName = () => (missedOnly.value ? "calls:missed" : "calls:all")
const isFirstUnfilteredPage = (url?: string) => !url && !search.value.trim()

const showCached = async () => {
    const id = userId()
    if (!id || search.value.trim()) return
    const name = cacheName()
    const cached = await readCachedList<CallsPage>(id, name)
    if (!cached || name !== cacheName() || !isLoading.value) return
    page.value = cached
    isLoading.value = false
}

let requestId = 0
const load = async (url?: string) => {
    const current = ++requestId
    error.value = null
    const filter = { ...(missedOnly.value ? { missed: 1 } : {}), ...(search.value.trim() ? { global: search.value.trim() } : {}) }
    try {
        const { data } = url
            ? await axios.get(url)
            : await axios.get(route("grp.chat.staff.calls.items"), { params: Object.keys(filter).length ? { filter } : {} })
        if (current !== requestId) return
        page.value = data
        const id = userId()
        if (id && isFirstUnfilteredPage(url)) writeCachedList(id, cacheName(), data)
        if (url) await nextTick(() => scroller.value?.scrollTo({ top: 0 }))
    } catch {
        if (current === requestId) error.value = ctrans("Your calls could not be loaded, try again")
    } finally {
        if (current === requestId) isLoading.value = false
    }
}

const showModel = computed({
    get: () => (missedOnly.value ? "missed" : "all"),
    set: (value: string) => {
        missedOnly.value = value === "missed"
        isLoading.value = true
        page.value = null
        kept.scroll = 0
        showCached()
        load()
    },
})
const showOptions = [
    { label: ctrans("All"), value: "all" },
    { label: ctrans("Missed"), value: "missed" },
]

let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(search, () => {
    if (searchTimeout) clearTimeout(searchTimeout)
    searchTimeout = setTimeout(() => load(), 350)
})

const rememberScroll = () => {
    if (scroller.value?.clientHeight) kept.scroll = scroller.value.scrollTop
}
watch([missedOnly, search, page, selected], () => Object.assign(kept, { missedOnly: missedOnly.value, search: search.value, page: page.value, selected: selected.value }), { flush: "sync" })

onMounted(async () => {
    markCallsSeen()
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = kept.scroll
    if (!page.value) await showCached()
    if (!page.value?.meta || page.value.meta.current_page === 1) await load()
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = kept.scroll
})
onBeforeUnmount(rememberScroll)
onUnmounted(() => {
    keepParticipants()
    requestId++
    if (searchTimeout) clearTimeout(searchTimeout)
})

const calledBackRow = ref<string | null>(null)
const callBack = (row: CallRow) => {
    if (!row.conversation_ulid || callStore.active || callStore.joining) {
        return
    }
    calledBackRow.value = row.ulid
    callStore.start(row.conversation_ulid, "voice")
}

const rejoiningRow = ref<string | null>(null)
const rejoinError = ref<{ ulid: string; text: string } | null>(null)
const isLive = (row: CallRow) => row.status === "live" && !callStore.calls[row.ulid]?.ended_at
const rejoin = async (row: CallRow) => {
    rejoiningRow.value = row.ulid
    rejoinError.value = null
    const text = await callStore.rejoin(row.ulid, row.kind === "video")
    if (text) rejoinError.value = { ulid: row.ulid, text }
    rejoiningRow.value = null
}

watch(
    () => (page.value?.data ?? []).some((row) => row.status === "live" && !!callStore.calls[row.ulid]?.ended_at),
    (someLiveCallEnded) => {
        if (someLiveCallEnded && (page.value?.meta?.current_page ?? 1) === 1) load()
    },
)

const participantsPopover = ref<InstanceType<typeof Popover> | null>(null)
const hoveredParticipants = ref<CallParticipant[]>([])
const participantsSummary = (participants: CallParticipant[]) => {
    const names = participants.map((participant) => nameFor(participant.id, participant.name))
    if (names.length === 1) return names[0]
    if (names.length === 2) return ctrans(":first & :second", { first: names[0], second: names[1] })
    if (names.length === 3) return ctrans(":first, :second & :third", { first: names[0], second: names[1], third: names[2] })
    return ctrans(":first, :second & :count others", { first: names[0], second: names[1], count: String(names.length - 2) })
}
let hideParticipantsTimer: ReturnType<typeof setTimeout> | null = null
const keepParticipants = () => {
    if (hideParticipantsTimer) clearTimeout(hideParticipantsTimer)
    hideParticipantsTimer = null
}
const showParticipants = (event: MouseEvent, row: CallRow) => {
    keepParticipants()
    hoveredParticipants.value = row.participants
    participantsPopover.value?.show(event, event.currentTarget as HTMLElement)
}
const hideParticipants = () => {
    keepParticipants()
    hideParticipantsTimer = setTimeout(() => participantsPopover.value?.hide(), 250)
}
const participantsPopoverPt = { root: { onMouseenter: keepParticipants, onMouseleave: hideParticipants } }

const summaryUlid = ref<string | null>(null)
const summaryFromUrl = () => new URLSearchParams(window.location.search).get("summary")
const openSummary = (callUlid: string) => {
    rememberScroll()
    selected.value = callUlid
    summaryUlid.value = callUlid
}
const markSummaryRead = () => {
    const row = page.value?.data.find((candidate) => candidate.ulid === summaryUlid.value)
    if (row?.summary === "unread") row.summary = "read"
}
const closeSummary = async () => {
    summaryUlid.value = null
    selected.value = null
    if (summaryFromUrl()) {
        const url = new URL(window.location.href)
        url.searchParams.delete("summary")
        window.history.replaceState(window.history.state, "", url.toString())
    }
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = kept.scroll
}
watch(() => usePage().url, () => {
    const fromUrl = summaryFromUrl()
    if (fromUrl) summaryUlid.value = fromUrl
}, { immediate: true })

const open = (row: CallRow) => {
    if (row.summary) {
        openSummary(row.ulid)
        return
    }
    if (!row.conversation_ulid) return
    rememberScroll()
    selected.value = row.ulid
    emit("open", row)
}

const statusLabel: Record<CallRow["status"], string> = {
    live: ctrans("On now"),
    answered: ctrans("Answered"),
    missed: ctrans("Missed"),
    no_answer: ctrans("No answer"),
    declined: ctrans("Declined"),
    cancelled: ctrans("Cancelled"),
}
const summaryLabel = { pending: ctrans("Summary being written"), unread: ctrans("New call summary"), read: ctrans("Call summary") }
const isBad = (row: CallRow) => ["missed", "no_answer", "declined"].includes(row.status)
const kindIcon = { voice: "fal fa-phone", video: "fal fa-video", screen: "fal fa-desktop" }
const kindLabel = { voice: ctrans("Voice"), video: ctrans("Video"), screen: ctrans("Screen") }

const dayLabel = (iso: string) => {
    const date = new Date(iso)
    if (isToday(date)) return ctrans("Today")
    if (isYesterday(date)) return ctrans("Yesterday")
    return useFormatTime(iso, { formatTime: "EEE, d MMM yyyy" })
}

const days = computed(() => {
    const groups: { key: string; label: string; rows: CallRow[] }[] = []
    for (const row of page.value?.data ?? []) {
        const key = new Date(row.started_at).toDateString()
        const last = groups[groups.length - 1]
        if (last?.key === key) last.rows.push(row)
        else groups.push({ key, label: dayLabel(row.started_at), rows: [row] })
    }
    return groups
})

const total = computed(() => page.value?.meta?.total ?? page.value?.data.length ?? 0)
const emptyText = computed(() => {
    if (search.value.trim()) return ctrans("No calls match “:words”", { words: search.value.trim() })
    return missedOnly.value ? ctrans("No missed calls") : ctrans("No calls yet")
})

const duration = (seconds: number | null) => {
    if (!seconds) {
        return ""
    }
    const minutes = Math.floor(seconds / 60)
    return minutes >= 60 ? `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, "0")}:${String(seconds % 60).padStart(2, "0")}` : `${minutes}:${String(seconds % 60).padStart(2, "0")}`
}

const pagerClass = "flex h-7 items-center gap-x-1 rounded-md px-2 hover:bg-[var(--desk-hover)] disabled:opacity-40"
</script>

<template>
    <div class="flex h-full w-full">
    <VerbaCallSummary v-if="summaryUlid" :call-ulid="summaryUlid" @back="closeSummary" @read="markSummaryRead" />
    <section v-show="!summaryUlid" class="verba-calls flex h-full w-full flex-col bg-[var(--desk-sidebar)] text-[var(--desk-text)]" :aria-label="ctrans('Calls')">
        <div class="mx-auto flex h-full w-full max-w-2xl flex-col">
            <div class="shrink-0 space-y-2 border-b border-[var(--desk-border)] px-2 pb-2 pt-3">
                <h1 class="px-2 text-lg font-semibold text-[var(--desk-strong)]">{{ ctrans("Calls") }}</h1>
                <label class="mx-2 flex h-8 items-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 text-[13px] text-[var(--desk-text)] focus-within:bg-[var(--desk-chip-strong)] focus-within:ring-1 focus-within:ring-[var(--desk-text)] hover:bg-[var(--desk-chip-strong)]">
                    <FontAwesomeIcon icon="fal fa-filter" fixed-width aria-hidden="true" />
                    <InputText
                        v-model="search"
                        unstyled
                        maxlength="100"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[var(--desk-strong)] shadow-none outline-none ring-0 placeholder:text-[var(--desk-text)] focus:border-0 focus:shadow-none focus:outline-none focus:ring-0"
                        :placeholder="ctrans('Filter calls')"
                        :aria-label="ctrans('Filter calls')"
                        @keydown.esc.stop="search = ''" />
                    <button v-if="search" type="button" class="flex h-5 w-5 items-center justify-center rounded-full bg-[var(--desk-strong)] text-[10px] text-[var(--desk-sidebar)]" :aria-label="ctrans('Clear filter')" @click="search = ''">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                </label>
                <SegmentedToggle v-model="showModel" :options="showOptions" soft class="desk-kind-toggle mx-2" :aria-label="ctrans('Show')" />
            </div>

            <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto py-2">
                <div v-if="isLoading" class="space-y-3 px-4 pt-3" :aria-label="ctrans('Loading…')" aria-busy="true">
                    <div v-for="row in 8" :key="row" class="skeleton h-9 rounded" />
                </div>

                <template v-else>
                    <p v-if="!days.length && !error" class="flex flex-col items-center gap-2 px-4 py-8 text-center text-[13px]">
                        <FontAwesomeIcon icon="fal fa-phone" class="text-2xl opacity-50" fixed-width aria-hidden="true" />{{ emptyText }}
                    </p>

                    <section v-for="day in days" :key="day.key" class="mt-1 mb-3">
                        <h2 class="flex h-7 items-center px-4 text-[13px] font-semibold">{{ day.label }}</h2>
                        <div v-for="row in day.rows" :key="row.ulid" class="mx-2 mb-1">
                            <div class="flex items-center rounded-md" :class="selected === row.ulid ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : row.status === 'missed' ? 'text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]' : 'hover:bg-[var(--desk-hover)]'">
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center gap-x-2 rounded-md py-1 pl-2 text-left outline-none max-md:!min-h-[44px] focus-visible:ring-1 focus-visible:ring-[var(--desk-strong)]"
                                    :class="!row.conversation_ulid && !row.summary && 'cursor-default'"
                                    :aria-disabled="!row.conversation_ulid && !row.summary"
                                    :aria-current="selected === row.ulid ? 'true' : undefined"
                                    @click="open(row)">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded bg-[var(--desk-chip-strong)] text-xs max-md:h-9 max-md:w-9">
                                        <Image v-if="row.avatar" :src="row.avatar" :alt="row.who" image-cover />
                                        <FontAwesomeIcon v-else :icon="row.can_call_back ? 'fal fa-user' : 'fal fa-users'" fixed-width aria-hidden="true" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-baseline gap-x-2">
                                            <span class="min-w-0 truncate leading-5" :class="[row.status === 'missed' && 'font-bold', !row.participants?.length && 'flex-1']" :title="row.who">{{ nameFor(row.other_user_id, row.who) }}</span>
                                            <span
                                                v-if="row.participants?.length"
                                                class="min-w-0 flex-1 truncate text-xs opacity-70"
                                                @mouseenter="showParticipants($event, row)"
                                                @mouseleave="hideParticipants">{{ participantsSummary(row.participants) }}</span>
                                            <time :datetime="row.started_at" class="shrink-0 text-xs tabular-nums opacity-70" :title="useFormatTime(row.started_at, { formatTime: 'short-datetime' })">{{ useFormatTime(row.started_at, { formatTime: "HH:mm" }) }}</time>
                                        </span>
                                        <span class="flex items-center gap-x-1 text-xs leading-4" :class="selected === row.ulid ? '' : row.status === 'live' ? 'text-amber-600' : isBad(row) ? 'text-red-600' : 'opacity-70'">
                                            <FontAwesomeIcon :icon="row.direction === 'incoming' ? 'fal fa-arrow-down' : 'fal fa-arrow-up'" transform="rotate-45" class="shrink-0" fixed-width :title="row.direction === 'incoming' ? ctrans('Called you') : ctrans('You called')" />
                                            <span class="truncate">{{ [statusLabel[row.status], duration(row.duration_seconds)].filter(Boolean).join(" · ") }}</span>
                                            <span
                                                v-if="row.summary"
                                                class="relative ml-auto shrink-0"
                                                :class="row.summary === 'pending' && 'opacity-50'"
                                                v-tooltip="summaryLabel[row.summary]">
                                                <FontAwesomeIcon icon="fal fa-file-alt" fixed-width :aria-label="summaryLabel[row.summary]" />
                                                <span v-if="row.summary === 'unread'" class="absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-[var(--app-accent)] ring-2 ring-[var(--desk-sidebar)]" aria-hidden="true" />
                                            </span>
                                            <FontAwesomeIcon :icon="isBad(row) && row.kind === 'voice' ? 'fal fa-phone-slash' : kindIcon[row.kind]" class="shrink-0" :class="[!row.summary && 'ml-auto', isLive(row) && 'animate-pulse text-green-600']" fixed-width :title="isLive(row) ? ctrans('On now') : kindLabel[row.kind]" />
                                        </span>
                                    </span>
                                </button>
                                <button
                                    v-if="isLive(row) && row.can_join"
                                    type="button"
                                    class="ml-2 mr-1.5 inline-flex h-7 shrink-0 items-center gap-x-1.5 rounded-full bg-green-600 pl-2.5 pr-3 text-xs font-semibold text-white shadow-sm transition hover:bg-green-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-green-600 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50 max-md:h-9"
                                    :aria-label="ctrans('Rejoin the call with :name', { name: row.who })"
                                    :disabled="!!callStore.active || !!callStore.joining"
                                    v-tooltip="callStore.active ? ctrans('Leave your current call first') : undefined"
                                    @click="rejoin(row)">
                                    <LoadingIcon v-if="rejoiningRow === row.ulid" class="text-white" />
                                    <FontAwesomeIcon v-else icon="fal fa-phone" fixed-width aria-hidden="true" />
                                    {{ ctrans("Rejoin") }}
                                </button>
                                <button
                                    v-else-if="row.can_call_back && row.conversation_ulid"
                                    type="button"
                                    class="mx-1 flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-green-600 hover:bg-[var(--desk-chip-strong)] disabled:opacity-40 max-md:!h-11 max-md:w-11"
                                    :aria-label="ctrans('Call :name', { name: row.who })"
                                    v-tooltip="ctrans('Call back')"
                                    :disabled="!!callStore.active || !!callStore.joining"
                                    @click="callBack(row)">
                                    <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                                </button>
                                <span v-else class="w-9 shrink-0 max-md:w-[3.25rem]" aria-hidden="true" />
                            </div>
                            <p v-if="calledBackRow === row.ulid && callStore.error?.conversationUlid === row.conversation_ulid" class="px-2 py-1 text-xs text-red-600" role="alert">{{ callStore.error?.text }}</p>
                            <p v-if="rejoinError?.ulid === row.ulid" class="px-2 py-1 text-xs text-red-600" role="alert">{{ rejoinError.text }}</p>
                        </div>
                    </section>

                    <div v-if="error" class="px-4 py-2 text-[13px]" role="alert">
                        <p class="text-red-600">{{ error }}</p>
                        <button type="button" class="mt-1 flex h-7 items-center gap-x-2 rounded-md px-2 text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]" @click="load()">
                            <FontAwesomeIcon icon="fal fa-redo" fixed-width aria-hidden="true" />{{ ctrans("Retry") }}
                        </button>
                    </div>
                </template>
            </div>

            <div v-if="(page?.meta?.last_page ?? 1) > 1" class="flex shrink-0 items-center justify-between border-t border-[var(--desk-border)] px-2 py-1 text-[13px]" role="group" :aria-label="ctrans('Pages')">
                <button type="button" :class="pagerClass" :disabled="!page?.links?.prev" @click="load(page?.links?.prev ?? undefined)"><FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />{{ ctrans("Newer") }}</button>
                <span class="text-xs tabular-nums" v-tooltip="total === 1 ? ctrans('1 call') : ctrans(':count calls', { count: String(total) })">{{ page?.meta?.current_page }} / {{ page?.meta?.last_page }}</span>
                <button type="button" :class="pagerClass" :disabled="!page?.links?.next" @click="load(page?.links?.next ?? undefined)">{{ ctrans("Older") }}<FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" /></button>
            </div>
        </div>

        <Popover ref="participantsPopover" :pt="participantsPopoverPt">
            <ul class="max-h-64 min-w-40 space-y-1 overflow-y-auto text-[13px]" :aria-label="ctrans('Who joined')">
                <li v-for="(participant, index) in hoveredParticipants" :key="index" class="flex items-center gap-x-2">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center overflow-hidden rounded bg-gray-100 text-xs text-gray-500">
                        <Image v-if="participant.avatar" :src="participant.avatar" :alt="participant.name" image-cover />
                        <FontAwesomeIcon v-else icon="fal fa-user" fixed-width aria-hidden="true" />
                    </span>
                    <span class="truncate">{{ nameFor(participant.id, participant.name) }}</span>
                    <span v-if="participant.is_guest" class="shrink-0 text-xs text-gray-500">{{ ctrans("Guest") }}</span>
                </li>
            </ul>
        </Popover>
    </section>
    </div>
</template>

<style scoped>
.desk-kind-toggle {
    display: flex;
    background-color: var(--desk-chip);
}

.desk-kind-toggle :deep(.p-togglebutton) {
    flex: 1 1 auto;
    color: var(--desk-text);
}

.desk-kind-toggle :deep(.p-togglebutton-content) {
    justify-content: center;
    padding: 0.125rem 0.25rem;
}

.desk-kind-toggle :deep(.p-togglebutton:not(.p-togglebutton-checked):hover) {
    background-color: var(--desk-chip-strong);
    color: var(--desk-strong);
}

.desk-kind-toggle :deep(.p-togglebutton-checked .p-togglebutton-content) {
    background-color: var(--desk-active);
    color: var(--desk-active-text);
    box-shadow: none;
}
</style>
