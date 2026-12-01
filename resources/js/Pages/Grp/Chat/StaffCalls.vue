<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router, usePage } from "@inertiajs/vue3"
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import { InputText } from "primevue"
import { isToday, isYesterday } from "date-fns"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPhone, faPhoneSlash, faVideo, faDesktop, faArrowDown, faArrowUp, faUser, faUsers, faFilter, faTimes, faChevronLeft, faChevronRight } from "@fal"
import { faChevronLeft as farChevronLeft } from "@far"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import DeskSidebarRow from "@/Components/Messaging/DeskSidebarRow.vue"
import DeskJumpDialog, { type DeskJumpTarget } from "@/Components/Messaging/DeskJumpDialog.vue"
import MessagingConversation from "@/Components/Messaging/MessagingConversation.vue"
import NewVerbrationDialog from "@/Components/Messaging/NewVerbrationDialog.vue"
import VerbaHome from "@/Components/Messaging/VerbaHome.vue"
import Image from "@/Common/Components/Image.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { chatOpenedFromCalls } from "@/Composables/useCallPhone"
import { useMediaQuery } from "@vueuse/core"
import { useDeskSidebar } from "@/Composables/useDeskSidebar"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faPhone, faPhoneSlash, faVideo, faDesktop, faArrowDown, faArrowUp, faUser, faUsers, faFilter, faTimes, faChevronLeft, faChevronRight, farChevronLeft)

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
    { label: ctrans("Missed"), value: "missed" },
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

const store = useStaffMessaging()
const { isSidebarCollapsed, toggleSidebar, isJumpOpen } = useDeskSidebar()
const { mustJoin } = useVerbaJoin()
const isPhone = useMediaQuery("(max-width: 767px)")
const isNewVerbrationOpen = ref(false)
const selectedCall = ref<string | null>(null)
const selectedUlid = ref<string | null>(null)
const selectedConversation = computed(() => (selectedUlid.value ? store.conversationByUlid(selectedUlid.value) : null))

const visitChat = (ulid: string) => router.visit(route("grp.chat.staff.show", ulid))

const closeChat = () => {
    store.fullViewUlid = null
    selectedUlid.value = null
    selectedCall.value = null
}

const openChat = async (row: CallRow) => {
    const ulid = row.conversation_ulid
    if (!ulid) return
    await store.loadConversations().catch(() => undefined)
    const conversation = store.conversationByUlid(ulid)
    if (isPhone.value || mustJoin.value || !conversation || conversation.context_type) {
        chatOpenedFromCalls.value = ulid
        visitChat(ulid)
        return
    }
    selectedCall.value = row.ulid
    selectedUlid.value = ulid
    store.fullViewUlid = ulid
    store.loadMessages(ulid)
    store.markRead(ulid)
}

const jumpTargets = computed<DeskJumpTarget[]>(() => store.conversations.filter((conversation) => !conversation.context_type).map((conversation) => {
    const others = conversation.participants.filter((participant) => participant.id !== usePage().props.auth?.user?.id)
    return {
        key: "dm-" + conversation.ulid,
        kind: "conversation" as const,
        label: conversation.name ?? others.map((participant) => participant.name).join(", "),
        avatar: conversation.type === "dm" ? (others[0]?.avatar ?? null) : null,
        isGroup: conversation.type === "group",
        unread: conversation.unread_count ?? 0,
        ulid: conversation.ulid,
    }
}))
const onJump = async (target: DeskJumpTarget) => {
    const ulid = target.ulid ?? (target.coworker ? (await store.openWithUser(target.coworker.id, { openWindow: false }))?.ulid : null)
    if (ulid) visitChat(ulid)
}

const scroller = ref<HTMLElement | null>(null)
const goToPage = (url: string | null | undefined) => url && router.visit(url, { preserveState: true, preserveScroll: true })
watch(() => props.calls.meta?.current_page, () => nextTick(() => scroller.value?.scrollTo({ top: 0 })))

const footerHeight = ref(0)
let footerObserver: ResizeObserver | null = null
onMounted(() => {
    store.loadConversations().catch(() => undefined)
    const footer = document.getElementById("grp_footer")
    if (!footer) return
    footerObserver = new ResizeObserver(() => (footerHeight.value = footer.getBoundingClientRect().height))
    footerObserver.observe(footer)
})
onUnmounted(() => {
    store.fullViewUlid = null
    footerObserver?.disconnect()
})

const pagerClass = "flex h-7 items-center gap-x-1 rounded-md px-2 hover:bg-[var(--desk-hover)] disabled:opacity-40"
</script>

<template>
    <div class="desk-palette relative flex min-h-[50vh] md:min-h-[70vh] h-[calc(100dvh_-_2.75rem_-_var(--desk-footer,0px))] lg:h-[calc(100dvh_-_2.5rem_-_var(--desk-footer,0px))] font-desk text-[15px]" :style="{ '--desk-footer': footerHeight + 'px' }">
        <Head :title="capitalize(title)" />

        <div class="relative shrink-0 bg-[var(--desk-sidebar)] md:overflow-hidden md:transition-[width] md:duration-200 md:ease-in-out" :class="[selectedUlid ? 'hidden md:block' : 'w-full md:block', isSidebarCollapsed ? 'md:w-14' : 'md:w-64']">
            <nav class="verba-calls relative h-full text-[var(--desk-text)]" :aria-label="pageHead.title">
                <div class="flex h-full w-full flex-col md:w-64 md:transition-opacity md:duration-200" :class="isSidebarCollapsed && 'md:pointer-events-none md:opacity-0'" :inert="(isSidebarCollapsed && !isPhone) || undefined">
                    <div class="shrink-0 space-y-1.5 border-b border-[var(--desk-border)] py-1.5 md:space-y-4 md:py-2">
                        <label class="mx-2 flex h-7 items-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 text-[13px] text-[var(--desk-text)] focus-within:bg-[var(--desk-chip-strong)] focus-within:ring-1 focus-within:ring-[var(--desk-text)] hover:bg-[var(--desk-chip-strong)]">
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

                    <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto py-2 max-md:pt-1">
                        <p v-if="!days.length" class="flex flex-col items-center gap-2 px-4 py-8 text-center text-[13px]">
                            <FontAwesomeIcon icon="fal fa-phone" class="text-2xl opacity-50" fixed-width aria-hidden="true" />{{ emptyText }}
                        </p>

                        <section v-for="day in days" :key="day.key" class="mt-1 mb-3">
                            <h2 class="flex h-7 items-center px-4">{{ day.label }}</h2>
                            <div v-for="row in day.rows" :key="row.ulid" class="mx-2">
                                <div class="flex items-center rounded-md" :class="selectedCall === row.ulid ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : row.status === 'missed' ? 'text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]' : 'hover:bg-[var(--desk-hover)]'">
                                    <button
                                        type="button"
                                        class="verba-call-row flex min-w-0 flex-1 items-center gap-x-2 rounded-md py-1 pl-2 text-left outline-none max-md:!min-h-[44px] focus-visible:ring-1 focus-visible:ring-[var(--desk-strong)]"
                                        :disabled="!row.conversation_ulid"
                                        :aria-current="selectedCall === row.ulid ? 'true' : undefined"
                                        @click="openChat(row)">
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded bg-[var(--desk-chip-strong)] text-xs max-md:h-9 max-md:w-9">
                                            <Image v-if="row.avatar" :src="row.avatar" :alt="row.who" image-cover />
                                            <FontAwesomeIcon v-else :icon="row.can_call_back ? 'fal fa-user' : 'fal fa-users'" fixed-width aria-hidden="true" />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <span class="flex items-baseline gap-x-2">
                                                <span class="min-w-0 flex-1 truncate leading-5" :class="row.status === 'missed' && 'font-bold'" :title="row.who">{{ row.who }}</span>
                                                <time :datetime="row.started_at" class="shrink-0 text-xs tabular-nums opacity-70" :title="useFormatTime(row.started_at, { formatTime: 'short-datetime' })">{{ useFormatTime(row.started_at, { formatTime: "HH:mm" }) }}</time>
                                            </span>
                                            <span class="flex items-center gap-x-1 text-xs leading-4" :class="selectedCall === row.ulid ? '' : row.status === 'live' ? 'text-amber-400' : isBad(row) ? 'verba-call-bad' : 'opacity-70'">
                                                <FontAwesomeIcon :icon="row.direction === 'incoming' ? 'fal fa-arrow-down' : 'fal fa-arrow-up'" transform="rotate-45" class="shrink-0" fixed-width :title="row.direction === 'incoming' ? ctrans('Called you') : ctrans('You called')" />
                                                <span class="truncate">{{ [statusLabel[row.status], duration(row.duration_seconds)].filter(Boolean).join(" · ") }}</span>
                                                <FontAwesomeIcon :icon="isBad(row) && row.kind === 'voice' ? 'fal fa-phone-slash' : kindIcon[row.kind]" class="ml-auto shrink-0" fixed-width :title="kindLabel[row.kind]" />
                                            </span>
                                        </span>
                                    </button>
                                    <button
                                        v-if="row.can_call_back && row.conversation_ulid"
                                        type="button"
                                        class="mx-1 flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-green-500 hover:bg-[var(--desk-chip-strong)] disabled:opacity-40 max-md:!h-11 max-md:w-11"
                                        :aria-label="ctrans('Call :name', { name: row.who })"
                                        v-tooltip="ctrans('Call back')"
                                        :disabled="!!callStore.active || !!callStore.joining"
                                        @click="callBack(row)">
                                        <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                                    </button>
                                    <span v-else class="w-9 shrink-0 max-md:w-[3.25rem]" aria-hidden="true" />
                                </div>
                                <p v-if="calledBackRow === row.ulid && callStore.error?.conversationUlid === row.conversation_ulid" class="verba-call-bad px-2 py-1 text-xs" role="alert">{{ callStore.error?.text }}</p>
                            </div>
                        </section>
                    </div>

                    <div v-if="(calls.meta?.last_page ?? 1) > 1" class="flex shrink-0 items-center justify-between border-t border-[var(--desk-border)] px-2 py-1 text-[13px]" role="group" :aria-label="ctrans('Pages')">
                        <button type="button" :class="pagerClass" :disabled="!calls.links?.prev" @click="goToPage(calls.links?.prev)"><FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />{{ ctrans("Newer") }}</button>
                        <span class="text-xs tabular-nums" v-tooltip="total === 1 ? ctrans('1 call') : ctrans(':count calls', { count: String(total) })">{{ calls.meta?.current_page }} / {{ calls.meta?.last_page }}</span>
                        <button type="button" :class="pagerClass" :disabled="!calls.links?.next" @click="goToPage(calls.links?.next)">{{ ctrans("Older") }}<FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" /></button>
                    </div>
                </div>

                <div v-if="isSidebarCollapsed && !isPhone" class="absolute inset-y-0 left-0 flex w-14 flex-col gap-y-2 overflow-y-auto py-3 [scrollbar-width:none]">
                    <DeskSidebarRow v-for="row in calls.data" :key="row.ulid" compact :label="row.who + ' · ' + statusLabel[row.status]" :avatar="row.avatar as any" :is-active="selectedCall === row.ulid" @select="openChat(row)" />
                </div>
            </nav>
        </div>

        <button
            type="button"
            class="absolute md:top-[calc(50dvh-33px)] lg:top-[calc(50dvh-2.5rem)] z-10 hidden aspect-square w-8 lg:w-5 -translate-x-1/2 -translate-y-1/2 items-center md:transition-[left] md:duration-200 md:ease-in-out justify-center rounded-full border border-gray-300 bg-[var(--desk-sidebar)] text-[var(--desk-text)] hover:text-[var(--desk-strong)] md:flex"
            :class="isSidebarCollapsed ? 'left-14' : 'left-64'"
            :aria-label="isSidebarCollapsed ? ctrans('Show the Verba sidebar') : ctrans('Hide the Verba sidebar')"
            v-tooltip="isSidebarCollapsed ? ctrans('Show the Verba sidebar') : ctrans('Hide the Verba sidebar')"
            :aria-expanded="!isSidebarCollapsed"
            @click="toggleSidebar">
            <FontAwesomeIcon icon="far fa-chevron-left" class="h-[10px] leading-none transition-transform duration-300" :class="isSidebarCollapsed && 'rotate-180'" fixed-width aria-hidden="true" />
        </button>

        <div class="h-full min-w-0 flex-1 border-t border-gray-200" :class="selectedUlid ? 'flex' : 'hidden md:flex'">
            <MessagingConversation v-if="selectedConversation" :key="selectedConversation.ulid" :conversation="selectedConversation" full-screen desk @back="closeChat" @close="closeChat" @open-room="visitChat(selectedConversation.ulid)" />
            <VerbaHome v-else tab="calls" @new-verb="isJumpOpen = true" @new-verbration="isNewVerbrationOpen = true" />
        </div>

        <DeskJumpDialog v-model:visible="isJumpOpen" :targets="jumpTargets" @select="onJump" />
        <NewVerbrationDialog v-model:visible="isNewVerbrationOpen" @created="(url) => router.visit(url)" />
    </div>
</template>

<style scoped src="@/Components/Messaging/deskPalette.css"></style>

<style scoped>
.verba-call-bad {
    color: color-mix(in srgb, #ef4444 55%, var(--desk-strong));
}
</style>
