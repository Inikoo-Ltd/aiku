<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
import { refreshVerbaCountsSoon } from "@/Composables/useVerbaActivity"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import StaffOutsideHoursNotice from "@/Components/Messaging/StaffOutsideHoursNotice.vue"
import type { SearchMemory } from "@/Components/Messaging/ConversationSearch.vue"

const channelSearch: SearchMemory & { channelId: number | null } = { channelId: null, words: "", results: null, hasMore: false, index: -1 }
</script>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch, type FunctionalComponent } from "vue"
import axios from "axios"
import { Deferred, InfiniteScroll, router, usePage } from "@inertiajs/vue3"
import InputText from "@/Components/Pure/InputText.vue";
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import { faArchive, faArrowDown, faChevronDown, faChevronLeft, faCommentDots, faFolder, faHashtag, faLink, faLock, faPencil, faPlus, faRobot, faThumbtack, faTimes, faTrashAlt, faUsers } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { isToday, isYesterday } from "date-fns"
import { useTypeToFocus } from "@/Composables/useTypeToFocus"
import { nameWithOriginal } from "@/Composables/useStaffNicknames"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SlackNodes from "@/Components/Messaging/Slack/SlackNodes.vue"
import SlackMessageRow, { type SlackStreamMessage } from "@/Components/Messaging/Slack/SlackMessageRow.vue"
import SlackDirectGapsNotice, { type SlackDirectGaps } from "@/Components/Messaging/Slack/SlackDirectGapsNotice.vue"
import SlackThreadPanel from "@/Components/Messaging/Slack/SlackThreadPanel.vue"
import FilesAndLinksPanel, { type SharedItem } from "@/Components/Messaging/FilesAndLinksPanel.vue"
import SlackMessageComposer, { type SlackSentMessage, type SlackWriteState } from "@/Components/Messaging/Slack/SlackMessageComposer.vue"
import { isInSlackStream, myReactions, slackPlace, slackReloads, useOpenSlackPlace, useSlackLive, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import ChatWallpaperButton from "@/Components/Messaging/ChatWallpaperButton.vue"
import ChatStatsButton from "@/Components/Messaging/ChatStatsButton.vue"
import ChatSearchButton from "@/Components/Messaging/ChatSearchButton.vue"
import ConversationSearch from "@/Components/Messaging/ConversationSearch.vue"
import ChatInfoDrawer from "@/Components/Messaging/ChatInfoDrawer.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import { useIsVerbaPhone } from "@/Composables/useVerbaPhone"
import SlackChannelMenu from "@/Components/Messaging/Slack/SlackChannelMenu.vue"
import { hasWallpaper, useBubbles, wallpaperStyle, type ChatWallpaper } from "@/Components/Messaging/chatWallpaper"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { useScrollArrows } from "@/Composables/useScrollArrows"
import { useStickToBottom } from "@/Composables/useStickToBottom"
import Image from "@/Common/Components/Image.vue"
import type { Image as ImageProxy } from "@/types/Image"

export type { SlackStreamMessage }

library.add(faSlack, faArchive, faArrowDown, faChevronDown, faChevronLeft, faCommentDots, faFolder, faHashtag, faLink, faLock, faPencil, faPlus, faRobot, faThumbtack, faTimes, faTrashAlt, faUsers)

export interface SlackBookmark {
    id: number
    title: string
    url: string | null
    emoji_name: string | null
    emoji: { unicode?: string; url?: string | null } | null
}

export interface SlackChannelHeader {
    id: number
    name: string | null
    slack_name?: string | null
    topic: string | null
    purpose?: string | null
    is_archived: boolean
    is_private?: boolean
    is_direct?: boolean
    other_user_id?: number | null
    avatar?: ImageProxy | null
    slack_workspace?: string | null
    live_channel?: string | null
    brought_by?: string | null
    direct_gaps?: SlackDirectGaps | null
    is_listed?: boolean | null
    member_count?: number
    is_mine?: boolean | null
    pinned_count?: number
    bookmarks?: SlackBookmark[]
    last_read_ts?: string | null
    write?: SlackWriteState | null
    wallpaper?: ChatWallpaper | null
    wallpaper_is_set?: boolean
}

const props = defineProps<{
    channel: SlackChannelHeader
    messages?: { data: SlackStreamMessage[] }
    channelLinks: Record<string, number>
    threadTs?: string | null
    aroundTs?: string | null
    replyTs?: string | null
    liveChannel?: string | null
    cached?: boolean
    unreadMentions?: number
    hasNewMessages?: boolean
    canLeaveGroup?: boolean
}>()

const emit = defineEmits<{ (e: "back"): void; (e: "read", ts: string | null): void; (e: "leave"): void }>()

const PassThrough: FunctionalComponent<{ data?: string; reverse?: boolean; preserveUrl?: boolean }> = (_, { slots }) => slots.default?.()
PassThrough.props = ["data", "reverse", "preserveUrl"]
const messagesShell = computed(() => (props.cached ? PassThrough : Deferred))
const rowsShell = computed(() => (props.cached ? PassThrough : InfiniteScroll))

const isWallpapered = computed(() => hasWallpaper(props.channel.wallpaper))
const bubbles = useBubbles()
const bookmarkScroller = ref<HTMLElement | null>(null)
const { canScrollLeft, canScrollRight, scrollBy } = useScrollArrows(bookmarkScroller)

const onWallpaperSaved = (wallpaper: ChatWallpaper, isSet: boolean) => Object.assign(props.channel, { wallpaper, wallpaper_is_set: isSet })

const myId = computed<number | null>(() => (usePage().props as any)?.auth?.user?.id ?? null)
const live = ref<Record<string, SlackStreamMessage | null>>({})
let liveAt: Record<string, number> = {}
const newBelow = ref(0)
watch(slackReloads, () => {
    live.value = {}
    liveAt = {}
    newBelow.value = 0
})
const unreadFromTs = props.channel.last_read_ts ?? null

const GROUP_WINDOW_MS = 5 * 60 * 1000

const dayKey = (iso: string) => new Date(iso).toDateString()

const dayLabel = (iso: string) => {
    const date = new Date(iso)
    if (isToday(date)) return ctrans("Today")
    if (isYesterday(date)) return ctrans("Yesterday")
    return useFormatTime(iso, { formatTime: "EEEE, d MMMM yyyy" })
}

const rows = computed(() => {
    const base = props.messages?.data ?? []
    const newestTs = base[0]?.ts
    const loaded = new Set(base.map((message) => message.ts))
    const merged = base.map((message) => (message.ts in live.value ? live.value[message.ts] : message)).filter((message): message is SlackStreamMessage => !!message).reverse()
    const arrived = props.aroundTs
        ? []
        : Object.values(live.value)
            .filter((message): message is SlackStreamMessage => !!message && !loaded.has(message.ts) && (!newestTs || message.ts > newestTs))
            .sort((a, b) => (a.ts < b.ts ? -1 : 1))
    const ordered = [...merged, ...arrived]
    const firstUnread = unreadFromTs ? ordered.findIndex((message) => loaded.has(message.ts) && message.ts > unreadFromTs && !message.is_system && message.author.user_id !== myId.value) : -1
    return ordered.map((message, index) => {
        const previous = ordered[index - 1]
        const startsDay = !previous || dayKey(previous.sent_at) !== dayKey(message.sent_at)
        const continues = !startsDay
            && !message.is_system
            && !previous.is_system
            && !previous.reply_count
            && !message.is_deleted
            && !previous.is_deleted
            && !message.is_broadcast
            && message.author.key !== null
            && previous.author.key === message.author.key
            && new Date(message.sent_at).getTime() - new Date(previous.sent_at).getTime() < GROUP_WINDOW_MS
        return { message, startsDay, continues, startsUnread: index === firstUnread }
    })
})

useOpenSlackPlace(() => slackPlace(props.channel.id))
const openThreadTs = ref<string | null>(props.threadTs ?? null)
const focusReplyTs = ref<string | null>(props.threadTs ? props.replyTs ?? null : null)
watch(() => [props.threadTs, props.replyTs], () => {
    if (props.threadTs) {
        openThreadTs.value = props.threadTs
        focusReplyTs.value = props.replyTs ?? null
    }
})
const openThread = (ts: string, replyTs: string | null = null) => {
    openThreadTs.value = ts
    focusReplyTs.value = replyTs
}
const highlightedTs = ref<string | null>(null)
const streamEl = ref<HTMLElement | null>(null)

const showInStream = (ts: string) => {
    const element = streamEl.value?.querySelector<HTMLElement>(`[data-slack-ts="${CSS.escape(ts)}"]`)
    const container = streamEl.value
    if (!element || !container) return false
    container.scrollTop += element.getBoundingClientRect().top - container.getBoundingClientRect().top - (container.clientHeight - element.offsetHeight) / 2
    highlightedTs.value = ts
    setTimeout(() => (highlightedTs.value === ts ? (highlightedTs.value = null) : null), 2500)
    return true
}

const pendingAround = ref<string | null>(props.aroundTs ?? null)
watch(() => props.aroundTs, (ts) => (pendingAround.value = ts ?? null))
watch(() => [props.messages?.data.length, pendingAround.value], async () => {
    if (!pendingAround.value) return
    await nextTick()
    requestAnimationFrame(() => {
        if (pendingAround.value && showInStream(pendingAround.value)) pendingAround.value = null
    })
}, { immediate: true })

const bookmarks = ref<SlackBookmark[]>(props.channel.bookmarks ?? [])
watch(() => props.channel.bookmarks, (next) => (bookmarks.value = next ?? []))

const bookmarkDialog = ref(false)
const bookmarkId = ref<number | null>(null)
const bookmarkForm = ref({ title: "", link: "", emoji: "" })
const bookmarkBusy = ref(false)
const bookmarkError = ref<string | null>(null)
const bookmarkNeedsConnect = ref(false)

const openBookmark = (bookmark: SlackBookmark | null) => {
    bookmarkError.value = null
    bookmarkNeedsConnect.value = !!write.value?.reason
    if (bookmarkNeedsConnect.value) {
        bookmarkDialog.value = true
        return
    }
    bookmarkId.value = bookmark?.id ?? null
    bookmarkForm.value = { title: bookmark && bookmark.title !== bookmark.url ? bookmark.title : "", link: bookmark?.url ?? "", emoji: bookmark?.emoji_name ?? "" }
    bookmarkDialog.value = true
}

const sendBookmark = async (method: "post" | "patch" | "delete") => {
    if (bookmarkBusy.value) return
    bookmarkBusy.value = true
    bookmarkError.value = null
    const url = bookmarkId.value === null
        ? route("grp.chat.staff.slack.bookmarks.store", { slackChannel: props.channel.id })
        : route(method === "delete" ? "grp.chat.staff.slack.bookmarks.delete" : "grp.chat.staff.slack.bookmarks.update", { slackChannel: props.channel.id, bookmark: bookmarkId.value })
    try {
        const { data } = await axios.request({ method, url, data: method === "delete" ? undefined : { ...bookmarkForm.value, emoji: bookmarkForm.value.emoji || null } })
        bookmarks.value = data.bookmarks
        bookmarkDialog.value = false
    } catch (exception: any) {
        const errors = exception?.response?.data?.errors ?? {}
        bookmarkError.value = errors.slack?.[0] ?? errors.link?.[0] ?? errors.title?.[0] ?? errors.emoji?.[0]
            ?? (exception?.response?.status === 429 ? ctrans("Too many changes at once, wait a minute") : ctrans("Slack did not accept this, try again later"))
    } finally {
        bookmarkBusy.value = false
    }
}

watch(() => props.channel.pinned_count, () => (pins.value = null))

const pinsPopover = ref()
const pins = ref<SlackStreamMessage[] | null>(null)
const pinsLoading = ref(false)
const pinsError = ref<string | null>(null)

const isVerbaPhone = useIsVerbaPhone()
const canBookmark = computed(() => !!write.value?.allowed)
const isInfoOpen = ref(false)
const infoButton = ref<HTMLElement | null>(null)
const channelTitle = computed(() => (props.channel.is_direct && props.channel.other_user_id
    ? nameWithOriginal(props.channel.other_user_id, props.channel.name)
    : (props.channel.is_private ? "" : "#") + (props.channel.name ?? "")))
const channelInitials = computed(() => {
    const words = (props.channel.name ?? "").split(/[^\p{L}\p{N}]+/u).filter(Boolean)
    return (words.length > 1 ? words.slice(0, 3).map((word) => word[0]).join("") : (words[0] ?? "#").slice(0, 2)).toUpperCase()
})

const openPinsFromInfo = async (event: Event) => {
    isInfoOpen.value = false
    await nextTick()
    togglePins(event, infoButton.value)
}

const togglePins = async (event: Event, anchor?: HTMLElement | null) => {
    pinsPopover.value?.toggle(event, anchor)
    if (pins.value !== null || pinsLoading.value) return
    pinsLoading.value = true
    pinsError.value = null
    try {
        const { data } = await axios.get(route("grp.chat.staff.slack.pins", { slackChannel: props.channel.id }))
        pins.value = data
    } catch {
        pinsError.value = ctrans("The pinned messages could not be loaded, try again")
    } finally {
        pinsLoading.value = false
    }
}

type SlackChannelMemberRow = { key: string; user_id: number | null; name: string; avatar: Record<string, string> | null; is_bot: boolean }
const membersPopover = ref()
const members = ref<SlackChannelMemberRow[] | null>(null)
const membersLoading = ref(false)
const membersError = ref<string | null>(null)
watch(() => [props.channel.id, props.channel.member_count], () => (members.value = null))

const staffMessaging = useStaffMessaging()
const myUserId = computed(() => (usePage().props as { auth?: { user?: { id?: number } } }).auth?.user?.id)
const openingMemberId = ref<number | null>(null)
const canMessage = (member: SlackChannelMemberRow) => !!member.user_id && !member.is_bot && member.user_id !== myUserId.value

const messageMember = async (member: SlackChannelMemberRow) => {
    if (!member.user_id || openingMemberId.value) return
    openingMemberId.value = member.user_id
    membersError.value = null
    try {
        const conversation = await staffMessaging.openWithUser(member.user_id, { openWindow: false })
        membersPopover.value?.hide()
        if (conversation) router.visit(route("grp.chat.staff.show", conversation.ulid))
    } catch {
        membersError.value = ctrans("The chat could not be opened, try again")
    } finally {
        openingMemberId.value = null
    }
}

const toggleMembers = async (event: Event) => {
    membersPopover.value?.toggle(event)
    if (members.value !== null || membersLoading.value) return
    membersLoading.value = true
    membersError.value = null
    try {
        const { data } = await axios.get(route("grp.chat.staff.slack.members", { slackChannel: props.channel.id }))
        members.value = data
    } catch {
        membersError.value = ctrans("The members could not be loaded, try again")
    } finally {
        membersLoading.value = false
    }
}

const activeTab = ref<"messages" | "files">("messages")
const channelComposer = ref<InstanceType<typeof SlackMessageComposer> | null>(null)
useTypeToFocus(() => channelComposer.value?.focus(), () => activeTab.value === "messages" && !!write.value)
const hasOpenedFiles = ref(false)
watch(activeTab, (tab) => (hasOpenedFiles.value ||= tab === "files"))
watch(() => props.channel.id, () => (activeTab.value = "messages"))

const showSharedItem = async (item: SharedItem) => {
    activeTab.value = "messages"
    await nextTick()
    if (item.ts) jumpTo({ ts: item.ts, thread_ts: item.thread_ts ?? null, is_broadcast: !!item.is_broadcast })
}

const jumpTo = (pin: Pick<SlackStreamMessage, "ts" | "thread_ts" | "is_broadcast">) => {
    pinsPopover.value?.hide()
    if (pin.thread_ts && pin.thread_ts !== pin.ts && !pin.is_broadcast) {
        openThread(pin.thread_ts, pin.ts)
        return
    }
    if (!showInStream(pin.ts)) {
        router.visit(route("grp.chat.staff.slack.show", { slackChannel: props.channel.id, around: pin.ts }))
    }
}

const canSearch = computed(() => !props.channel.is_private && !props.channel.is_direct)
const isSearchOpen = ref(canSearch.value && !!props.aroundTs && channelSearch.channelId === props.channel.id)
const forgetSearch = () => Object.assign(channelSearch, { channelId: null, words: "", results: null, hasMore: false, index: -1 })
if (!isSearchOpen.value) forgetSearch()
const closeSearch = () => {
    isSearchOpen.value = false
    forgetSearch()
}
const toggleSearch = () => {
    if (isSearchOpen.value) {
        closeSearch()
        return
    }
    channelSearch.channelId = props.channel.id
    isSearchOpen.value = true
    activeTab.value = "messages"
}

interface FoundMessage {
    id: number
    ts: string
    thread_ts: string
    is_reply: boolean
    sent_at: string | null
    author: { name: string | null }
    segments: { text: string; hit: boolean }[]
}

const findMessages = async (words: string) => {
    const { data } = await axios.get(route("grp.chat.staff.slack.search"), { params: { q: words, channel: props.channel.id } })
    return {
        items: (data.data as FoundMessage[]).map((message) => ({ key: message.id, author: message.author.name, sent_at: message.sent_at, segments: message.segments, target: message })),
        hasMore: !!data.next_cursor,
    }
}
const jumpToFound = async (message: FoundMessage) => {
    activeTab.value = "messages"
    await nextTick()
    jumpTo({ ts: message.ts, thread_ts: message.is_reply ? message.thread_ts : null, is_broadcast: false })
    return true
}

const stick = useStickToBottom(streamEl, { threshold: 120, startPinned: !props.aroundTs })
const isNearBottom = stick.isNearBottom
const scrollToBottom = () => {
    stick.pin()
    newBelow.value = 0
}

let readUpTo = props.channel.last_read_ts ?? ""
let readTimer: ReturnType<typeof setTimeout> | null = null
const markThreadsRead = async () => {
    try {
        await axios.post(route("grp.chat.staff.slack.read", { slackChannel: props.channel.id }))
        emit("read", null)
        refreshVerbaCountsSoon()
    } catch {
        return
    }
}
const markRead = async () => {
    if (document.visibilityState !== "visible" || staffMessaging.isKeptUnread("slack-" + props.channel.id)) return
    if (props.unreadMentions && !props.hasNewMessages) {
        await markThreadsRead()
        return
    }
    const newest = rows.value[rows.value.length - 1]?.message.ts
    if (!newest || newest <= readUpTo || !isNearBottom()) return
    const previous = readUpTo
    readUpTo = newest
    try {
        await axios.post(route("grp.chat.staff.slack.read", { slackChannel: props.channel.id }), { ts: newest })
        emit("read", newest)
        refreshVerbaCountsSoon()
    } catch {
        readUpTo = previous
    }
}
const markReadSoon = () => {
    if (readTimer) clearTimeout(readTimer)
    readTimer = setTimeout(markRead, 800)
}

const onStreamScroll = () => {
    if (!isNearBottom()) return
    newBelow.value = 0
    markReadSoon()
}

watch(() => props.messages?.data.length, markReadSoon, { immediate: true })
watch(() => props.unreadMentions, (count) => count && markRead())
onMounted(() => {
    document.addEventListener("visibilitychange", markReadSoon)
    if (props.cached && !props.aroundTs) nextTick(scrollToBottom)
})
watch(() => props.cached, (isCached, wasCached) => {
    if (isCached || !wasCached || props.aroundTs) return
    const wasAtBottom = isNearBottom()
    nextTick(() => wasAtBottom && scrollToBottom())
})
onUnmounted(() => {
    document.removeEventListener("visibilitychange", markReadSoon)
    if (readTimer) clearTimeout(readTimer)
})

const isHeld = (ts: string) => ts in live.value || !!props.messages?.data.some((message) => message.ts === ts)

const applyLive = (row: SlackStreamMessage, at: number, reactors?: Record<string, number[]>) => {
    if (!isInSlackStream(row) || (liveAt[row.ts] ?? 0) > at) return
    liveAt[row.ts] = at
    const held = live.value[row.ts] ?? props.messages?.data.find((message) => message.ts === row.ts)
    const next = { ...row, my_reactions: reactors ? myReactions(reactors, myId.value) : held?.my_reactions ?? [] }
    live.value = { ...live.value, [row.ts]: row.is_deleted && !row.reply_count ? null : next }
}

useSlackLive(() => props.liveChannel, (event: SlackLiveEvent) => {
    if (event.channel_id !== props.channel.id || !event.message) return
    const atBottom = isNearBottom()
    const arrives = event.kind === "new" && isInSlackStream(event.message) && !isHeld(event.message.ts) && !props.aroundTs
    applyLive(event.message, event.at, event.reactors)
    if (event.parent) applyLive(event.parent, event.at)
    if (atBottom) {
        nextTick(() => {
            scrollToBottom()
            markReadSoon()
        })
    } else if (arrives) {
        newBelow.value++
    }
})

const write = computed(() => (props.channel.is_archived && !props.channel.is_direct ? null : props.channel.write ?? null))
const canWriteNow = computed(() => !!write.value?.allowed && !write.value.reason)

const onSent = (sent: SlackSentMessage) => {
    if (props.aroundTs) {
        router.visit(route("grp.chat.staff.slack.show", { slackChannel: props.channel.id }))
        return
    }
    if (sent.message) applyLive(sent.message, sent.at)
    if (sent.parent) applyLive(sent.parent, sent.at)
    nextTick(() => {
        scrollToBottom()
        markReadSoon()
    })
}

const onThreadSent = (sent: SlackSentMessage) => {
    if (sent.parent) applyLive(sent.parent, sent.at)
    if (sent.message && isInSlackStream(sent.message)) onSent({ ...sent, parent: null })
}

const showPurpose = computed(() => props.channel.purpose && props.channel.purpose !== props.channel.topic)

const isSavingListing = ref(false)
const updateListing = (isListed: boolean) => {
    router.patch(route("grp.chat.staff.groups.slack.listing.update", props.channel.id), { is_listed: isListed }, {
        preserveScroll: true,
        preserveState: true,
        only: ["slack_channel"],
        onStart: () => { isSavingListing.value = true },
        onFinish: () => { isSavingListing.value = false },
    })
}
</script>

<template>
    <div class="relative flex h-full w-full min-w-0 bg-white text-gray-900">
        <div class="relative flex h-full min-w-0 flex-1 flex-col" :style="wallpaperStyle(channel.wallpaper)">
            <div class="shrink-0 bg-[var(--vx-head-bg,#ffffff)]" :class="isWallpapered ? 'm-2 mb-0 overflow-hidden rounded-xl border border-[var(--vx-head-line,#dddddd)] shadow-sm' : 'border-b border-[var(--vx-head-line,#dddddd)]'">
                <div class="verba-head flex min-h-[48px] items-center gap-x-2 px-5 py-1.5">
                    <button type="button" :aria-label="ctrans('Back')" class="-ml-3 p-2 text-[var(--vx-head-muted,#4b5563)]" @click="emit('back')">
                        <FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />
                    </button>
                    <button v-if="isVerbaPhone" ref="infoButton" type="button" class="verba-head-name flex min-w-0 flex-1 items-center gap-x-1.5 text-left text-[var(--vx-head-text,#1d1c1d)]" aria-haspopup="dialog" :aria-expanded="isInfoOpen" :aria-label="ctrans('About :name', { name: channelTitle })" @click="isInfoOpen = true">
                        <FontAwesomeIcon v-if="channel.is_private" icon="fal fa-lock" class="shrink-0 text-sm" fixed-width aria-hidden="true" />
                        <span class="truncate text-[16px] font-black">{{ channelTitle }}</span>
                        <FontAwesomeIcon v-if="channel.is_archived" icon="fal fa-archive" class="shrink-0 text-xs" fixed-width :aria-label="ctrans('Archived')" />
                        <FontAwesomeIcon icon="fal fa-chevron-down" class="shrink-0 text-xs text-[var(--vx-head-muted,#616061)]" fixed-width aria-hidden="true" />
                    </button>
                    <template v-else>
                        <div class="relative h-7 w-7 shrink-0">
                            <span v-if="channel.is_direct && channel.avatar" class="block h-full w-full overflow-hidden rounded-full">
                                <Image :src="channel.avatar" :alt="channelTitle" image-cover />
                            </span>
                            <span v-else-if="channel.is_direct" class="flex h-full w-full items-center justify-center rounded-full bg-[#4A154B] text-sm text-white">
                                <FontAwesomeIcon icon="fab fa-slack" fixed-width :aria-label="ctrans('From Slack')" />
                            </span>
                            <span v-else class="flex h-full w-full items-center justify-center rounded-full bg-[var(--app-accent-soft)] text-[10px] font-bold tracking-tight text-[var(--app-accent-deep)]" aria-hidden="true">{{ channelInitials }}</span>
                            <StaffPresenceDot v-if="channel.is_direct" class="absolute bottom-0 right-0 z-[1]" :user-id="channel.other_user_id" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="flex min-w-0 items-center gap-x-1 text-sm font-medium leading-5 text-[var(--vx-head-text,#111827)]">
                                <span class="truncate">{{ channelTitle }}</span>
                                <StaffStatusEmoji v-if="channel.is_direct" class="text-sm" :user-id="channel.other_user_id" />
                                <span v-if="channel.is_archived" class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded bg-gray-100 px-1.5 text-xs text-[var(--vx-head-muted,#616061)]">
                                    <FontAwesomeIcon icon="fal fa-archive" fixed-width aria-hidden="true" />{{ ctrans("Archived") }}
                                </span>
                            </h2>
                            <div v-if="channel.is_private || channel.pinned_count || channel.topic || showPurpose" class="flex h-4 min-w-0 items-center text-xs text-[var(--vx-head-muted,#6b7280)]">
                                <span v-if="channel.is_direct" class="inline-flex shrink-0 items-center gap-1">
                                    <FontAwesomeIcon icon="fab fa-slack" fixed-width aria-hidden="true" />{{ channel.slack_workspace ? ctrans("Slack · :workspace", { workspace: channel.slack_workspace }) : ctrans("Slack") }}
                                </span>
                                <span v-else-if="channel.is_private" class="inline-flex shrink-0 items-center gap-1">
                                    <FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />{{ ctrans("Private") }}
                                </span>
                                <template v-if="channel.pinned_count">
                                    <span v-if="channel.is_private" class="mx-2 h-3 w-px shrink-0 bg-[var(--vx-head-line,#dddddd)]" />
                                    <button type="button" class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap hover:text-[var(--vx-head-text,#1d1c1d)]" :aria-label="ctrans('Pinned (:count)', { count: String(channel.pinned_count) })" v-tooltip="ctrans('Pinned messages')" @click="togglePins">
                                        <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />{{ channel.pinned_count }}
                                    </button>
                                </template>
                                <template v-if="channel.topic || showPurpose">
                                    <span v-if="channel.is_private || channel.pinned_count" class="mx-2 h-3 w-px shrink-0 bg-[var(--vx-head-line,#dddddd)]" />
                                    <span class="truncate" v-tooltip="showPurpose ? channel.purpose : undefined">{{ channel.topic || channel.purpose }}</span>
                                </template>
                            </div>
                        </div>
                    </template>
                    <button v-if="channel.member_count && !isVerbaPhone && !(channel.is_direct && channel.member_count <= 2)" type="button" class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded px-1 text-[13px] text-[var(--vx-head-muted,#616061)] hover:bg-black/5 hover:text-[var(--vx-head-text,#1d1c1d)]" :aria-label="ctrans(':count members', { count: String(channel.member_count) })" v-tooltip="ctrans('Members in Slack')" @click="toggleMembers">
                        <FontAwesomeIcon icon="fal fa-users" fixed-width aria-hidden="true" />{{ channel.member_count }}
                    </button>
                    <Button v-if="!isVerbaPhone && canBookmark" type="tertiary" size="xs" v-tooltip.bottom="ctrans('Add a bookmark')" class="[&>span]:max-lg:hidden shrink-0 whitespace-nowrap !border-[color:var(--vx-heat-2,#d1d5db)] !text-[color:var(--vx-head-text,#374151)] hover:!bg-[var(--vx-heat-1,#e5e7eb)]" :label="ctrans('Add a bookmark')" :aria-label="ctrans('Add a bookmark')" @click="openBookmark(null)">
                        <template #icon><FontAwesomeIcon icon="fal fa-plus" class="text-[color:var(--vx-head-accent,#374151)] night:text-[color:var(--vx-head-accent,var(--tone-ink-body))]" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <ChatStatsButton :url="route('grp.chat.staff.slack.stats', { slackChannel: channel.id })" :for-name="channel.is_direct || channel.is_private ? channel.name : '#' + (channel.name ?? '')" button-class="text-[var(--vx-head-muted,#616061)] hover:bg-black/5" />
                    <ChatWallpaperButton :slack-channel-id="channel.id" :for-name="channel.is_direct || channel.is_private ? channel.name : '#' + (channel.name ?? '')" :wallpaper="channel.wallpaper" :is-set="!!channel.wallpaper_is_set" @saved="onWallpaperSaved" />
                    <button
                        v-if="canLeaveGroup"
                        type="button"
                        v-tooltip="ctrans('Leave')"
                        :aria-label="ctrans('Leave')"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[var(--vx-head-muted,#4b5563)] transition duration-200 hover:bg-black/5"
                        @click="emit('leave')">
                        <FontAwesomeIcon icon="fal fa-sign-out" fixed-width aria-hidden="true" />
                    </button>
                    <SlackChannelMenu v-if="write?.allowed && !write.direct && !channel.is_private && !channel.is_archived" :channel="channel" :write="write" />
                    <span v-if="!canWriteNow" class="hidden shrink-0 whitespace-nowrap text-xs text-[var(--vx-head-muted,#616061)] sm:inline">{{ ctrans("Read only, from Slack") }}</span>
                </div>
                <div class="verba-head-bar">
                <div v-if="bookmarks.length || (isVerbaPhone && canBookmark)" class="verba-head-bookmarks flex items-center gap-x-2.5 px-3 pb-2">
                    <div v-if="bookmarks.length" class="relative isolate min-w-0">
                        <div ref="bookmarkScroller" class="flex items-center gap-x-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                            <span v-for="bookmark in bookmarks" :key="bookmark.id" class="group/bookmark relative inline-flex shrink-0 items-center overflow-hidden rounded">
                                <a
                                    v-if="bookmark.url"
                                    :href="bookmark.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex max-w-[14rem] shrink-0 items-center gap-1 rounded border border-gray-200 bg-white px-2 py-0.5 text-xs text-gray-700 hover:border-gray-300 hover:underline"
                                    v-tooltip="bookmark.url">
                                    <span v-if="bookmark.emoji?.unicode" aria-hidden="true">{{ bookmark.emoji.unicode }}</span>
                                    <img v-else-if="bookmark.emoji?.url" :src="bookmark.emoji.url" alt="" class="h-3.5 w-3.5 object-contain" loading="lazy" />
                                    <FontAwesomeIcon v-else icon="fal fa-link" class="text-gray-400" fixed-width aria-hidden="true" />
                                    <span class="truncate">{{ bookmark.title }}</span>
                                </a>
                                <span
                                    v-else
                                    class="inline-flex max-w-[14rem] shrink-0 cursor-default items-center gap-1 rounded border border-dashed border-gray-200 px-2 py-0.5 text-xs text-gray-400"
                                    v-tooltip="ctrans('Not opened from aiku: the link is not a web or email address')">
                                    <span v-if="bookmark.emoji?.unicode" aria-hidden="true">{{ bookmark.emoji.unicode }}</span>
                                    <span class="truncate">{{ bookmark.title }}</span>
                                </span>
                                <button
                                    v-if="write?.allowed && bookmark.url"
                                    type="button"
                                    class="pointer-events-none absolute inset-y-px right-px flex items-center rounded-r bg-gradient-to-l from-white from-60% to-transparent pl-5 pr-1 text-xs text-[color:var(--vx-head-muted,#6b7280)] opacity-0 transition-opacity duration-150 hover:text-[color:var(--vx-head-accent,#1f2937)] focus-visible:pointer-events-auto focus-visible:opacity-100 group-hover/bookmark:pointer-events-auto group-hover/bookmark:opacity-100"
                                    v-tooltip="ctrans('Edit bookmark')"
                                    :aria-label="ctrans('Edit bookmark')"
                                    @click="openBookmark(bookmark)">
                                    <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                                </button>
                            </span>
                        </div>
                        <ScrollFadeArrow direction="left" tone="verba" :visible="canScrollLeft" @click="scrollBy(-1)" />
                        <ScrollFadeArrow direction="right" tone="verba" :visible="canScrollRight" @click="scrollBy(1)" />
                    </div>
                    <Button v-if="isVerbaPhone && canBookmark" type="tertiary" size="xs" class="shrink-0 whitespace-nowrap !border-[color:var(--vx-heat-2,#d1d5db)] !text-[color:var(--vx-head-text,#374151)] hover:!bg-[var(--vx-heat-1,#e5e7eb)]" :label="ctrans('Add a bookmark')" :aria-label="ctrans('Add a bookmark')" @click="openBookmark(null)">
                        <template #icon><FontAwesomeIcon icon="fal fa-plus" class="text-[color:var(--vx-head-accent,#374151)] night:text-[color:var(--vx-head-accent,var(--tone-ink-body))]" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
                <div class="verba-head-tabs flex items-center gap-x-1 px-3" role="tablist" :aria-label="ctrans('Channel views')">
                    <button
                        v-for="tab in [{ key: 'messages', label: ctrans('Messages'), icon: 'fal fa-comment-dots' }, { key: 'files', label: ctrans('Files & links'), icon: 'fal fa-folder' }]"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-2.5 py-1.5 text-[13px] font-semibold transition-colors"
                        :class="activeTab === tab.key ? 'border-[var(--vx-head-accent,var(--app-accent))] text-[var(--vx-head-text,#1d1c1d)]' : 'border-transparent text-[var(--vx-head-muted,#616061)] hover:text-[var(--vx-head-text,#1d1c1d)]'"
                        @click="activeTab = tab.key as 'messages' | 'files'">
                        <FontAwesomeIcon :icon="tab.icon" fixed-width aria-hidden="true" />{{ tab.label }}
                    </button>
                    <ChatSearchButton v-if="canSearch" :label="ctrans('Search in this channel')" :is-open="isSearchOpen" @toggle="toggleSearch" />
                </div>
                </div>
            </div>

            <ConversationSearch v-if="isSearchOpen" :key="'search-' + channel.id" :find="findMessages" :jump="jumpToFound" :memory="channelSearch" :detached="isWallpapered" @close="closeSearch" />

            <div v-show="activeTab === 'messages'" ref="streamEl" class="min-h-0 flex-1 overflow-y-auto px-3 pb-3 [scrollbar-color:var(--vx-heat-2,#907390)_transparent] [scrollbar-width:thin]" @scroll.passive="onStreamScroll">
                <component :is="messagesShell" data="slack_messages">
                    <template #fallback>
                        <div class="space-y-4 py-4" :aria-label="ctrans('Loading…')" aria-busy="true">
                            <div v-for="row in 6" :key="'slack-skeleton-' + row" class="flex items-start gap-2">
                                <span class="skeleton h-9 w-9 shrink-0 rounded-full" />
                                <div class="flex-1 space-y-1.5">
                                    <span class="skeleton block h-3 w-28 rounded" />
                                    <span class="skeleton block h-3 rounded" :class="row % 2 ? 'w-2/3' : 'w-1/2'" />
                                </div>
                            </div>
                        </div>
                    </template>

                    <div v-if="!rows.length" class="flex h-full flex-col items-center justify-center gap-1 py-16 text-center text-sm text-gray-400">
                        <FontAwesomeIcon icon="fal fa-comment-dots" class="text-2xl text-gray-300" fixed-width aria-hidden="true" />
                        {{ ctrans("No messages in this channel yet") }}
                    </div>

                    <component :is="rowsShell" v-else data="slack_messages" reverse preserve-url>
                        <template #next="{ loading, hasMore }">
                            <div v-if="loading" class="flex justify-center py-3"><LoadingIcon /></div>
                            <div v-else-if="!hasMore" class="py-4 text-center text-xs text-gray-400">{{ ctrans("This is the first message of #:channel", { channel: channel.name ?? "" }) }}</div>
                        </template>
                        <template #previous="{ loading }">
                            <div v-if="loading" class="flex justify-center py-3"><LoadingIcon /></div>
                        </template>

                        <div
                            v-for="{ message, startsDay, continues, startsUnread } in rows"
                            :key="message.id"
                            :data-slack-ts="message.ts"
                            class="rounded transition-colors duration-700"
                            :class="highlightedTs === message.ts ? 'bg-amber-100/70' : ''">
                            <div v-if="startsDay" class="flex items-center gap-x-2 py-2">
                                <span class="h-px flex-1 bg-gray-200" />
                                <span class="whitespace-nowrap rounded-full border border-gray-200 bg-white px-2.5 py-0.5 text-xxs font-medium text-gray-600">{{ dayLabel(message.sent_at) }}</span>
                                <span class="h-px flex-1 bg-gray-200" />
                            </div>
                            <div v-if="startsUnread" class="relative flex items-center py-1.5" role="separator" :aria-label="ctrans('New messages')">
                                <span class="h-px flex-1 bg-[#e01e5a]" />
                                <span class="absolute right-0 rounded-r bg-white pl-1.5 pr-1 text-xs font-bold text-[#e01e5a]">{{ ctrans("New") }}</span>
                            </div>
                            <SlackMessageRow :message="message" :continues="continues" :channel-links="channelLinks" :bubble="bubbles && !message.is_system ? (message.author.user_id === myId ? 'mine' : 'theirs') : null" :on-wallpaper="isWallpapered" @open-thread="openThread($event)" />
                        </div>
                    </component>
                </component>
            </div>
            <div v-if="cached && activeTab === 'messages'" class="relative h-0">
                <span class="absolute bottom-2 right-4 flex items-center gap-1 rounded-full border border-gray-200 bg-white/90 px-2 py-0.5 text-xxs text-gray-500 shadow-sm" role="status">
                    <LoadingIcon /> {{ ctrans("Fetching new messages…") }}
                </span>
            </div>
            <FilesAndLinksPanel v-if="hasOpenedFiles" v-show="activeTab === 'files'" :url="route('grp.chat.staff.slack.files-links', { slackChannel: channel.id })" class="min-h-0 flex-1" @jump="showSharedItem" />
            <Button
                v-if="newBelow && activeTab === 'messages'"
                type="tertiary"
                size="xs"
                icon="fal fa-arrow-down"
                class="absolute bottom-4 left-1/2 z-10 -translate-x-1/2 shadow"
                :label="newBelow === 1 ? ctrans('1 new message') : ctrans(':count new messages', { count: String(newBelow) })"
                @click="scrollToBottom" />
            <SlackDirectGapsNotice v-if="channel.direct_gaps && activeTab === 'messages'" :key="channel.id" :channel-id="channel.id" :gaps="channel.direct_gaps" />
            <p v-if="channel.brought_by && activeTab === 'messages'" class="shrink-0 border-t border-[#dddddd] night:border-gray-200 px-5 py-2 text-xs text-[#616061] night:text-gray-500">{{ ctrans("This channel is now in Verba, brought by :name", { name: channel.brought_by }) }}</p>
            <div v-if="channel.is_private && !channel.is_direct && channel.is_listed !== null && channel.is_listed !== undefined && activeTab === 'messages'" class="flex shrink-0 items-center gap-x-3 border-t border-[#dddddd] night:border-gray-200 px-5 py-2 text-xs text-[#616061] night:text-gray-500">
                <ToggleSwitch input-id="slack-channel-listed" :model-value="!!channel.is_listed" :disabled="isSavingListing" class="shrink-0" @update:model-value="updateListing" />
                <label for="slack-channel-listed" class="cursor-pointer">{{ channel.is_listed ? ctrans("Shown in V·Desks: everyone can see this channel's name and ask to join. Its messages stay for members only.") : ctrans("Show this channel's name in V·Desks, so others can ask to join. Its messages stay for members only.") }}</label>
            </div>
            <p v-if="channel.is_private && !channel.is_direct && !write && !channel.is_archived && activeTab === 'messages'" class="shrink-0 border-t border-[#dddddd] night:border-gray-200 px-5 py-3 text-xs text-[#616061] night:text-gray-500">{{ ctrans("You can only read this private channel here. Reply in Slack.") }}</p>
            <StaffOutsideHoursNotice v-if="write && channel.other_user_id && activeTab === 'messages'" :user-id="channel.other_user_id" :name="channel.name ?? ''" />
            <SlackMessageComposer v-if="write" v-show="activeTab === 'messages'" ref="channelComposer" :channel-id="channel.id" :write="write" :live-channel="liveChannel" :placeholder="channel.is_private ? ctrans('Message :name', { name: channel.name ?? '' }) : ctrans('Message #:channel', { channel: channel.name ?? '' })" @sent="onSent" />
        </div>

        <SlackThreadPanel v-if="openThreadTs" :channel-id="channel.id" :live-channel="liveChannel" :ts="openThreadTs" :focus-ts="focusReplyTs" :channel-links="channelLinks" :write="write" @close="openThreadTs = null" @sent="onThreadSent" />

        <Dialog v-model:visible="bookmarkDialog" modal :header="bookmarkId === null ? ctrans('Add a bookmark') : ctrans('Edit bookmark')" :style="{ width: '24rem' }" :breakpoints="{ '640px': '92vw' }">
            <p v-if="bookmarkNeedsConnect && write?.reason" class="text-sm text-gray-700">
                {{ write.reason }}
                <a v-if="write.connect_url" :href="write.connect_url" class="ml-1 font-medium text-[var(--app-accent)] hover:underline">{{ ctrans("Connect Slack") }}</a>
            </p>
            <form v-else class="space-y-2" @submit.prevent="sendBookmark(bookmarkId === null ? 'post' : 'patch')">
                <label class="block text-xs text-gray-600">{{ ctrans("Name") }}
                    <InputText v-model="bookmarkForm.title" class="mt-0.5 w-full" maxlength="200" autofocus />
                </label>
                <label class="block text-xs text-gray-600">{{ ctrans("Link") }}
                    <InputText v-model="bookmarkForm.link" class="mt-0.5 w-full" placeholder="https://" inputmode="url" />
                </label>
                <label class="block text-xs text-gray-600">{{ ctrans("Emoji name (optional)") }}
                    <InputText v-model="bookmarkForm.emoji" class="mt-0.5 w-full" placeholder="books" />
                </label>
                <p v-if="bookmarkError" class="text-xs text-red-600">{{ bookmarkError }}</p>
                <div class="flex gap-2 pt-1">
                    <Button v-if="bookmarkId !== null" type="tertiary" class="shrink-0" :label="ctrans('Remove')" :disabled="bookmarkBusy" @click="sendBookmark('delete')">
                        <template #icon><FontAwesomeIcon icon="fal fa-trash-alt" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" full :label="ctrans('Save')" :loading="bookmarkBusy" @click="sendBookmark(bookmarkId === null ? 'post' : 'patch')" />
                </div>
            </form>
        </Dialog>

        <ChatInfoDrawer v-model:visible="isInfoOpen" :name="channelTitle" :member-count="channel.member_count">
            <p v-if="channel.is_archived" class="flex items-center gap-2"><FontAwesomeIcon icon="fal fa-archive" class="text-gray-400" fixed-width aria-hidden="true" />{{ ctrans("Archived") }}</p>
            <p v-if="!canWriteNow" class="text-gray-500">{{ ctrans("Read only, from Slack") }}</p>
            <p v-if="channel.topic" class="break-words">{{ channel.topic }}</p>
            <p v-if="showPurpose" class="break-words text-gray-500">{{ channel.purpose }}</p>
            <Button v-if="channel.pinned_count" type="tertiary" full :label="ctrans('Pinned (:count)', { count: String(channel.pinned_count) })" @click="openPinsFromInfo">
                <template #icon><FontAwesomeIcon icon="fal fa-thumbtack" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
            </Button>
        </ChatInfoDrawer>
        <Popover ref="membersPopover">
            <div class="w-[min(18rem,calc(100vw-2rem))]">
                <div class="mb-1 flex items-center gap-1 text-xs font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-users" fixed-width aria-hidden="true" />{{ ctrans(":count members", { count: String(members?.length ?? channel.member_count ?? 0) }) }}
                </div>
                <div v-if="membersLoading" class="flex justify-center py-4"><LoadingIcon /></div>
                <p v-else-if="membersError" class="py-2 text-xs text-red-600">{{ membersError }}</p>
                <ul v-if="members" class="max-h-80 overflow-y-auto">
                    <li v-for="member in members" :key="member.key">
                        <component
                            :is="canMessage(member) ? 'button' : 'div'"
                            :type="canMessage(member) ? 'button' : undefined"
                            class="flex w-full items-center gap-x-2 rounded px-1 py-1.5 text-left text-sm text-gray-800"
                            :class="canMessage(member) ? 'cursor-pointer hover:bg-[var(--app-accent-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]' : ''"
                            :disabled="canMessage(member) ? !!openingMemberId : undefined"
                            v-tooltip="canMessage(member) ? ctrans('Send a message') : undefined"
                            @click="canMessage(member) && messageMember(member)"
                        >
                            <TicketUserAvatar :name="member.name" :avatar="member.avatar" size="sm" square />
                            <span class="min-w-0 flex-1 truncate">{{ member.user_id ? nameWithOriginal(member.user_id, member.name) : member.name }}</span>
                            <LoadingIcon v-if="openingMemberId === member.user_id" class="shrink-0" />
                            <FontAwesomeIcon v-else-if="canMessage(member)" icon="fal fa-comment-dots" class="shrink-0 text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                            <FontAwesomeIcon v-else-if="member.is_bot" icon="fal fa-robot" class="shrink-0 text-gray-400" fixed-width v-tooltip="ctrans('Bot')" aria-hidden="true" />
                        </component>
                    </li>
                </ul>
            </div>
        </Popover>
        <Popover ref="pinsPopover">
            <div class="w-[min(24rem,calc(100vw-2rem))]">
                <div class="mb-1 flex items-center gap-1 text-xs font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />{{ ctrans("Pinned messages") }}
                </div>
                <div v-if="pinsLoading" class="flex justify-center py-4"><LoadingIcon /></div>
                <p v-else-if="pinsError" class="py-2 text-xs text-red-600">{{ pinsError }}</p>
                <div v-else-if="pins && !pins.length" class="py-3 text-center text-xs text-gray-400">{{ ctrans("No pinned messages") }}</div>
                <div v-else class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
                    <button v-for="pin in pins ?? []" :key="pin.id" type="button" class="block w-full px-1 py-2 text-left hover:bg-gray-50" @click="jumpTo(pin)">
                        <div class="flex items-baseline gap-x-1.5 text-xs">
                            <span class="truncate font-semibold text-gray-800">{{ pin.author.name ?? ctrans("Unknown person") }}</span>
                            <span class="shrink-0 text-xxs text-gray-400">{{ useFormatTime(pin.sent_at, { formatTime: "short-datetime" }) }}</span>
                        </div>
                        <div class="line-clamp-3 text-xs text-gray-600"><SlackNodes :nodes="pin.nodes" :channel-links="channelLinks" /></div>
                    </button>
                </div>
            </div>
        </Popover>
    </div>
</template>
