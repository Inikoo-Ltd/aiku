<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 22 Aug 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { useDeskSidebar } from "@/Composables/useDeskSidebar"
import { useVerbaRoom } from "@/Composables/useVerbaRoom"
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import { Head, Link, router, usePage } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArchive, faBell, faCaretDown, faCheckDouble, faColumns, faComments, faEdit, faFilter, faHashtag, faHome, faKeyboard, faLock, faPhone, faSearch, faTimes, faUser, faUsers, faTasks, faFileAlt, faArrowRight, faSmile, faChevronRight, faSirenOn, faStickyNote } from "@fal"
import Dialog from "@/Components/Utils/Dialog.vue"
import LeaveChatDialog from "@/Components/Messaging/LeaveChatDialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { faChevronLeft } from "@far"
import { faStar as faStarSolid } from "@fas"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import VerbaInstallPrompt from "@/Components/Messaging/VerbaInstallPrompt.vue"
import VerbaActivityList from "@/Components/Messaging/VerbaActivityList.vue"
import VerbaCallsList, { type CallRow } from "@/Components/Messaging/VerbaCallsList.vue"
import { chatOpenedFromCalls } from "@/Composables/useCallPhone"
import { readCachedList, readCachedSlackChannel, writeCachedList, writeCachedSlackChannel } from "@/Composables/useStaffChatCache"
import { verbaSlackOpener } from "@/Composables/useVerbaApp"
import { dismissNewCallSummary, isVerbaActivityOpen, newCallSummary, verbaActivityUnread, verbaCallsBadge } from "@/Composables/useVerbaActivity"
import { useStaffCalls } from "@/Stores/staff-calls"
import MessagingConversation from "@/Components/Messaging/MessagingConversation.vue"
import StaffTeamRoom from "@/Components/Messaging/Team/StaffTeamRoom.vue"
import StaffDeskRoom from "@/Components/Messaging/StaffDeskRoom.vue"
import StaffProfileCard from "@/Components/Messaging/StaffProfileCard.vue"
import { isStatusDialogOpen } from "@/Composables/useStaffStatus"
import { nameFor } from "@/Composables/useStaffNicknames"
import { useIdle, useIntervalFn, useNow, useOnline } from "@vueuse/core"
import { isFocusOn, isQuietAt, myStatus } from "@/Composables/useFocusMode"
import DeskSidebarRow from "@/Components/Messaging/DeskSidebarRow.vue"
import { draftChannelIds } from "@/Components/Messaging/deskDrafts"
import { listSwatch } from "@/Components/Messaging/chatWallpaper"
import DeskJumpDialog, { type DeskJumpTarget } from "@/Components/Messaging/DeskJumpDialog.vue"
import NewVerbrationDialog from "@/Components/Messaging/NewVerbrationDialog.vue"
import SlackChannelDirectoryDialog from "@/Components/Messaging/Slack/SlackChannelDirectoryDialog.vue"
import VerbaHome from "@/Components/Messaging/VerbaHome.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import VerbaJoinCard from "@/Components/Messaging/VerbaJoinCard.vue"
import { isVerbaPhoneSearchOpen } from "@/Composables/useVerbaPhone"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import SlackPrivateConsentDialog from "@/Components/Forms/Fields/SlackPrivateConsentDialog.vue"
import { canArchiveConversation, useStaffMessaging, type StaffConversation, type StaffCoworker } from "@/Stores/staff-messaging"
import { markSlackMessageUnread, SLACK_UNREAD_EVENT, type SlackUnreadDetail } from "@/Components/Messaging/Slack/slackUnread"
import { useLayoutStore } from "@/Stores/layout"
import { deskShortcutList, isMac, useDeskShortcuts } from "@/Composables/useDeskShortcuts"
import SlackChannelStream, { type SlackChannelHeader, type SlackStreamMessage } from "@/Components/Messaging/Slack/SlackChannelStream.vue"
import SlackMessageSearch from "@/Components/Messaging/Slack/SlackMessageSearch.vue"
import { FETCHED_SLACK_LIVE, fetchSlackLive, isInSlackStream, mentionsMe, reloadSlack, useSlackLive, useSlackLiveMany, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import ChatCategoryHeading from "@/Components/Messaging/ChatCategoryHeading.vue"
import NewChatCategoryDialog from "@/Components/Messaging/NewChatCategoryDialog.vue"
import { CHAT_DRAG_TYPE, chatListsError, createChatCategory, deleteChatCategory, isChatStarred, moveChatCategory, moveChatToCategory, myChatCategories, renameChatCategory, startChatLists, toggleChatStar, type ChatCategory, type ChatCategorySection } from "@/Composables/useChatCategories"
import { faBellSlash, faCheck, faEnvelope, faFolder, faFolderMinus, faFolderPlus, faSignOut, faStar } from "@fal"
import type { Image as ImageProxy } from "@/types/Image"

library.add(faSlack, faSignOut, faArchive, faBell, faCaretDown, faCheckDouble, faColumns, faComments, faEdit, faFilter, faHashtag, faHome, faKeyboard, faLock, faPhone, faSearch, faTimes, faUser, faUsers, faTasks, faFileAlt, faArrowRight, faSmile, faChevronRight, faChevronLeft, faStarSolid, faSirenOn, faCheck, faEnvelope, faFolder, faFolderMinus, faFolderPlus, faStar, faBellSlash, faStickyNote)

interface SlackChannelListItem {
    is_notes?: boolean
    is_muted?: boolean
    other_user_id?: number | null
    avatar?: ImageProxy | null
    slack_workspace?: string | null
    id: number
    slack_id: string
    name: string | null
    topic: string | null
    is_archived: boolean
    workspace?: string | null
    in_list?: boolean
    is_joined?: boolean
    can_leave_group?: boolean
    is_closed?: boolean
    is_hidden?: boolean
    last_message_at: string | null
    unread_count?: number
    unread_mentions?: number
    counts_mentions?: boolean
    last_read_ts?: string | null
}

interface SlackListedChannel {
    id: number
    name: string | null
    member_count: number
    requested: boolean
}

const props = defineProps<{
    title: string
    selected_ulid: string | null
    selected_conversation?: StaffConversation | null
    calls_enabled?: boolean
    slack_channels?: SlackChannelListItem[]
    slack_private_channels?: SlackChannelListItem[]
    slack_listed_channels?: SlackListedChannel[]
    slack_direct_channels?: SlackChannelListItem[]
    slack_live_channel?: string | null
    slack_live_team_channels?: string[]
    slack_channel?: SlackChannelHeader | null
    slack_messages?: { data: SlackStreamMessage[] } | null
    slack_thread_ts?: string | null
    slack_around_ts?: string | null
    slack_reply_ts?: string | null
    desk_starred?: string[]
    desk_muted?: number[]
    chat_categories?: ChatCategory[]
    aiku_user_id?: number | null
    is_verba_admin?: boolean
    slack_private_opt_in?: { workspace: string | null; consent_version: string; terms_version: string; start_route: { name: string; parameters?: Record<string, string> }; unavailable_reason: string | null } | null
}>()

const knownSlackChannels = ref<SlackChannelListItem[] | null>(props.slack_channels ?? null)
const knownAikuUserId = ref<number | null>(props.aiku_user_id ?? null)
watch(() => props.aiku_user_id, (userId) => {
    if (userId !== undefined) knownAikuUserId.value = userId
})
const knownSlackLiveChannel = ref<string | null>(props.slack_live_channel ?? null)
const knownTeamLiveChannels = ref<string[]>(props.slack_live_team_channels ?? [])
watch(() => props.slack_live_team_channels, (channels) => {
    if (channels !== undefined) knownTeamLiveChannels.value = channels
})
watch(() => props.slack_channels, (channels) => {
    if (channels !== undefined) knownSlackChannels.value = channels
})
const knownPrivateChannels = ref<SlackChannelListItem[]>(props.slack_private_channels ?? [])
watch(() => props.slack_private_channels, (channels) => {
    if (channels !== undefined) knownPrivateChannels.value = channels
})
const knownListedChannels = ref<SlackListedChannel[]>(props.slack_listed_channels ?? [])
watch(() => props.slack_listed_channels, (channels) => {
    if (channels !== undefined) knownListedChannels.value = channels
})
const askingToJoin = ref<number | null>(null)
const joinError = ref<string | null>(null)
const askToJoin = (channel: SlackListedChannel) => {
    router.post(route("grp.chat.staff.groups.slack.join_request.store", channel.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ["slack_listed_channels"],
        onStart: () => { askingToJoin.value = channel.id; joinError.value = null },
        onSuccess: () => { channel.requested = true },
        onError: () => { joinError.value = ctrans("Could not send the request. Try again.") },
        onFinish: () => { askingToJoin.value = null },
    })
}
interface OpenChannel {
    ulid: string
    name: string
    purpose: string | null
    member_count: number
    is_team?: boolean
}
const openChannels = ref<OpenChannel[]>([])
const joinableChannels = computed(() => openChannels.value.filter((channel) => !store.conversations.some((conversation) => conversation.ulid === channel.ulid && !conversation.my_left_at)))
const joiningUlid = ref<string | null>(null)
const openChannelError = ref<string | null>(null)
const openChannelsProblem = ref<string | null>(null)
const loadOpenChannels = async () => {
    try {
        const { data } = await axios.get(route("grp.chat.staff.open_channels.index"))
        openChannels.value = data.data
        openChannelsProblem.value = null
    } catch (error) {
        const isRefused = axios.isAxiosError(error) && error.response?.status === 403
        if (isRefused) openChannels.value = []
        openChannelsProblem.value = isRefused ? null : ctrans("The V·Desks could not be loaded. Try again.")
    }
}
const joinOpenChannel = async (channel: OpenChannel) => {
    joiningUlid.value = channel.ulid
    openChannelError.value = null
    try {
        const { data } = await axios.post(route("grp.chat.staff.conversations.join", channel.ulid))
        openChannels.value = openChannels.value.filter((open) => open.ulid !== channel.ulid)
        openNewConversation(data.data)
    } catch {
        openChannelError.value = ctrans("Could not join. Try again.")
    } finally {
        joiningUlid.value = null
    }
}
const privateChannels = computed(() => [...knownPrivateChannels.value].sort((a, b) => (a.name ?? "").localeCompare(b.name ?? "")))
const isPrivateChannel = (channelId: number) => knownPrivateChannels.value.some((channel) => channel.id === channelId)
const knownDirectChannels = ref<SlackChannelListItem[]>(props.slack_direct_channels ?? [])
watch(() => props.slack_direct_channels, (channels) => {
    if (channels !== undefined) knownDirectChannels.value = channels
})
const isDirectChannel = (channelId: number) => knownDirectChannels.value.some((channel) => channel.id === channelId)

type CachedSlackLists = { channels: SlackChannelListItem[]; privates: SlackChannelListItem[]; listed: SlackListedChannel[]; directs: SlackChannelListItem[] }
const SLACK_LISTS_CACHE = "slack-lists"
const cacheUserId = (): number | undefined => usePage().props?.auth?.user?.id
if (props.slack_direct_channels === undefined && cacheUserId()) {
    readCachedList<CachedSlackLists>(cacheUserId() as number, SLACK_LISTS_CACHE).then((cached) => {
        if (!cached || props.slack_direct_channels !== undefined) return
        knownSlackChannels.value = cached.channels
        knownPrivateChannels.value = cached.privates
        knownListedChannels.value = cached.listed
        knownDirectChannels.value = cached.directs
    })
}
watch(() => [props.slack_channels, props.slack_private_channels, props.slack_listed_channels, props.slack_direct_channels] as const, ([channels, privates, listed, directs]) => {
    const userId = cacheUserId()
    if (userId && channels && privates && listed && directs) writeCachedList(userId, SLACK_LISTS_CACHE, { channels, privates, listed, directs })
}, { immediate: true })
const channelShowRoute = (channelId: number) => route(isDirectChannel(channelId) ? "grp.chat.staff.direct.slack.show" : isPrivateChannel(channelId) ? "grp.chat.staff.groups.slack.show" : "grp.chat.staff.slack.show", channelId)
watch(() => props.slack_live_channel, (channel) => {
    if (channel !== undefined) knownSlackLiveChannel.value = channel
})
const hasSlack = computed(() => (knownSlackChannels.value?.length ?? 0) > 0)
const isSlackLoading = computed(() => knownSlackChannels.value === null)
const isSlackIndexWithoutAccess = computed(() => knownSlackChannels.value?.length === 0 && route().current("grp.chat.staff.slack.index"))
const SECTIONS_KEY = "desk.collapsed-sections"
const readCollapsed = (): string[] => {
    try {
        const stored = JSON.parse(localStorage.getItem(SECTIONS_KEY) ?? '["archived"]')
        return Array.isArray(stored) ? stored.filter((name) => typeof name === "string") : []
    } catch {
        return []
    }
}
const collapsedSections = ref<string[]>(readCollapsed())
const { isSidebarCollapsed, toggleSidebar, isJumpOpen } = useDeskSidebar()
const filterInput = ref<{ $el: HTMLInputElement } | null>(null)
const openFilter = async () => {
    if (isSidebarCollapsed.value) toggleSidebar()
    await nextTick()
    filterInput.value?.$el.focus()
}
const isCollapsed = (section: string) => collapsedSections.value.includes(section)
const toggleSection = (section: string) => {
    collapsedSections.value = isCollapsed(section) ? collapsedSections.value.filter((name) => name !== section) : [...collapsedSections.value, section]
    localStorage.setItem(SECTIONS_KEY, JSON.stringify(collapsedSections.value))
}
const openSlackChannelId = ref<number | null>(props.slack_channel?.id ?? null)
const slackChannelLinks = computed(() => Object.fromEntries((knownSlackChannels.value ?? []).map((channel) => [channel.slack_id, channel.id])))
const byName = (a: SlackChannelListItem, b: SlackChannelListItem) => (a.name ?? "").localeCompare(b.name ?? "")
const activeSlackChannels = computed(() => (knownSlackChannels.value ?? []).filter((channel) => !channel.is_archived).sort(byName))
const archivedSlackChannels = computed(() => (knownSlackChannels.value ?? []).filter((channel) => channel.is_archived).sort(byName))
const isInSidebarList = (channel: SlackChannelListItem) => channel.in_list !== false || isStarred("slack-" + channel.id) || isSelectedChannel(channel.id) || unreadOf(channel.id) > 0
const slackUnread = ref<Record<number, { count: number; mentions: number; lastReadTs: string | null; counted: string[] }>>({})
const slackReadError = ref<string | null>(null)
watch([knownSlackChannels, knownPrivateChannels, knownDirectChannels], (lists, before) => {
    const live = slackUnread.value
    slackUnread.value = Object.fromEntries(lists.flatMap((list, index) => (list ?? []).map((channel) => [
        channel.id,
        (list === before[index] && live[channel.id]) || { count: channel.unread_count ?? 0, mentions: channel.unread_mentions ?? 0, lastReadTs: channel.last_read_ts ?? null, counted: [] },
    ])))
}, { immediate: true })
const quietChannelIds = computed(() => new Set((knownSlackChannels.value ?? []).filter((channel) => channel.is_joined === false && !slackUnread.value[channel.id]?.mentions && !isChatStarred("slack-" + channel.id)).map((channel) => channel.id)))
const waitingIn = (channelId: number) => slackUnread.value[channelId]?.count ?? 0
const unreadOf = (channelId: number) => (quietChannelIds.value.has(channelId) ? 0 : Math.max(waitingIn(channelId), slackUnread.value[channelId]?.mentions ?? 0))
const mentionsOf = (channelId: number) => Math.max(slackUnread.value[channelId]?.mentions ?? 0, slackUnread.value[channelId]?.count ? store.slackDesks.find((desk) => desk.id === channelId)?.mentions ?? 0 : 0)
const isMutedChannel = (channelId: number) => [...(knownSlackChannels.value ?? []), ...knownPrivateChannels.value].some((channel) => channel.id === channelId && (channel.is_muted || channel.counts_mentions === false))
const hasSlackUnread = computed(() => [...(knownSlackChannels.value ?? []), ...knownPrivateChannels.value].some((channel) => unreadOf(channel.id) > 0))
const unreadVerbaDesks = computed(() => store.conversations.filter((conversation) => conversation.type === "group" && !conversation.context_type && !conversation.is_alerts_feed && (conversation.team || conversation.name?.trim()) && conversation.unread_count > 0))
const markAllDesksRead = () => {
    unreadVerbaDesks.value.forEach((conversation) => store.markRead(conversation.ulid))
    if (hasSlackUnread.value) markAllSlackChannelsRead()
}

const showDirectAgain = (event: SlackLiveEvent) => {
    const channel = event.kind === "new" ? knownDirectChannels.value.find((candidate) => candidate.id === event.channel_id) : null
    if (channel?.is_hidden) Object.assign(channel, { is_hidden: false, is_closed: false })
}
const onSlackLive = (event: SlackLiveEvent) => {
    showDirectAgain(event)
    const state = slackUnread.value[event.channel_id]
    const message = event.message
    if (!message) {
        if (state && event.kind === "new" && !event.in_thread && !(event.user_id != null && event.user_id === myId.value) && !(state.lastReadTs && event.ts <= state.lastReadTs) && !state.counted.includes(event.ts)) {
            state.counted.push(event.ts)
            state.count++
        }
        if (state && event.kind === "deleted" && state.counted.includes(event.ts)) {
            state.counted = state.counted.filter((ts) => ts !== event.ts)
            state.count = Math.max(0, state.count - 1)
        }
        if (showSlackChannel.value && props.slack_channel?.id === event.channel_id) {
            if (event.is_direct === false) fetchSlackLive(event)
            else reloadSlack(["slack_messages"])
        }
        return
    }
    if (!state || !isInSlackStream(message) || message.is_system) return
    if (event.kind === "deleted") {
        if (state.counted.includes(message.ts)) {
            state.counted = state.counted.filter((ts) => ts !== message.ts)
            state.count = Math.max(0, state.count - 1)
        }
        return
    }
    if (event.kind !== "new" || message.is_deleted) return
    if (message.author.user_id === myId.value || (state.lastReadTs && message.ts <= state.lastReadTs) || state.counted.includes(message.ts)) return
    state.counted.push(message.ts)
    state.count++
    if (mentionsMe(message, myId.value) && !isMutedChannel(event.channel_id)) state.mentions++
}
useSlackLiveMany(() => [knownSlackLiveChannel.value, ...knownTeamLiveChannels.value].filter((name): name is string => !!name), onSlackLive)

const onSlackChannelRead = (channelId: number, ts: string | null) => {
    const state = slackUnread.value[channelId]
    if (!state) return
    state.count = ts ? state.counted.filter((counted) => counted > ts).length : 0
    state.counted = ts ? state.counted.filter((counted) => counted > ts) : []
    state.lastReadTs = ts
    if (!state.count) {
        state.mentions = 0
        store.clearSlackDirect(channelId)
    }
    store.setSlackDeskUnread(channelId, state.count)
}

const hideDirect = (channel: SlackChannelListItem) => Object.assign(channel, { is_hidden: true, is_closed: true })
const onSlackReadElsewhere = (event: Event) => {
    const { channel_ids: channelIds, ts, is_archived: isArchived } = (event as CustomEvent<{ channel_ids: number[] | null; ts: string | null; is_archived?: boolean }>).detail
    if (isArchived) knownDirectChannels.value.filter((channel) => channelIds?.includes(channel.id)).forEach(hideDirect)
    const directIds = new Set(knownDirectChannels.value.map((channel) => channel.id))
    ;(channelIds ?? Object.keys(slackUnread.value).map(Number).filter((channelId) => !directIds.has(channelId))).forEach((channelId) => onSlackChannelRead(channelId, ts))
}
const reloadDeskCounts = () => reloadSlack(["slack_channels", "slack_private_channels"])
const onSlackMarkedUnread = (event: Event) => {
    const detail = (event as CustomEvent<SlackUnreadDetail>).detail
    const state = slackUnread.value[detail.channel_id]
    if (!state) return
    state.count = detail.unread_count
    state.mentions = detail.unread_mentions
    state.lastReadTs = detail.last_read_ts
    state.counted = []
}
onMounted(() => {
    window.addEventListener("verba:slack-read", onSlackReadElsewhere)
    window.addEventListener("verba:slack-desks-changed", reloadDeskCounts)
    window.addEventListener("verba:slack-desk-counts", reloadDeskCounts)
    window.addEventListener(SLACK_UNREAD_EVENT, onSlackMarkedUnread)
})
onUnmounted(() => {
    window.removeEventListener("verba:slack-read", onSlackReadElsewhere)
    window.removeEventListener("verba:slack-desks-changed", reloadDeskCounts)
    window.removeEventListener("verba:slack-desk-counts", reloadDeskCounts)
    window.removeEventListener(SLACK_UNREAD_EVENT, onSlackMarkedUnread)
})

const markSlackChannelRead = async (channelId: number) => {
    slackReadError.value = null
    try {
        await axios.post(route("grp.chat.staff.slack.read", { slackChannel: channelId }))
        onSlackChannelRead(channelId, null)
    } catch {
        slackReadError.value = ctrans("The channel could not be marked as read, try again")
    }
}

const markAllSlackChannelsRead = async () => {
    slackReadError.value = null
    try {
        await axios.post(route("grp.chat.staff.slack.read-all"))
        ;[...(knownSlackChannels.value ?? []), ...knownPrivateChannels.value].forEach((channel) => onSlackChannelRead(channel.id, null))
    } catch {
        slackReadError.value = ctrans("The channels could not be marked as read, try again")
    }
}

let slackConnectionDropped = false
let slackReconnectTimeout: ReturnType<typeof setTimeout> | null = null
const onSlackConnectionState = ({ previous, current }: { previous: string; current: string }) => {
    if (previous === "connected" && current !== "connected") {
        slackConnectionDropped = true
        return
    }
    if (current !== "connected" || !slackConnectionDropped || !hasSlack.value) return
    slackConnectionDropped = false
    if (slackReconnectTimeout) clearTimeout(slackReconnectTimeout)
    slackReconnectTimeout = setTimeout(() => {
        slackReconnectTimeout = null
        reloadSlack(showSlackChannel.value ? ["slack_channels", "slack_messages"] : ["slack_channels"])
    }, 2000 + Math.random() * 6000)
}

const openSlackGroup = computed(() => (shownSlack.value ? knownDirectChannels.value.find((channel) => channel.id === shownSlack.value?.channel.id && channel.can_leave_group) ?? null : null))
const isSelectedChannel = (channelId: number) => showSlackChannel.value && props.slack_channel?.id === channelId
const showArchived = computed(() => !isCollapsed("archived") || (showSlackChannel.value && !!props.slack_channel?.is_archived))

const store = useStaffMessaging()
const myId = computed(() => usePage().props?.auth?.user?.id)
const lookedUpDirects = new Set<number>()
const onSlackDirectLive = (event: SlackLiveEvent) => {
    if (event.kind === "new" && !isDirectChannel(event.channel_id) && !isPrivateChannel(event.channel_id) && !lookedUpDirects.has(event.channel_id)) {
        lookedUpDirects.add(event.channel_id)
        reloadSlack(["slack_direct_channels"])
    }
    onSlackLive(event)
}
useSlackLive(() => (myId.value ? "grp.slack-direct." + myId.value : null), onSlackDirectLive)

const selectedUlid = ref<string | null>(props.selected_ulid)
const isMobile = ref(window.innerWidth < 768)

const handleResize = () => {
    isMobile.value = window.innerWidth < 768
}

const conversationTitle = (conversation: any) =>
    conversation.name || conversation.participants.filter((p: any) => p.id !== myId.value).map((p: any) => nameFor(p.id, p.name)).join(", ")
const channelLabel = (channel: { name?: string | null; other_user_id?: number | null }) => (channel.other_user_id ? nameFor(channel.other_user_id, channel.name) : channel.name ?? "")
const conversationAvatar = (conversation: any) =>
    conversation.type === "group" ? conversation.image ?? null : conversation.participants.find((p: any) => p.id !== myId.value)?.avatar ?? null

const avatarOfUser = (userId?: number | null) => {
    if (!userId) {
        return null
    }
    for (const conversation of store.conversations) {
        const participant = conversation.participants?.find((p: any) => p.id === userId && p.avatar)
        if (participant) {
            return participant.avatar
        }
    }
    return null
}

const isTaskThread = (conversation: { context_type?: string | null }) => conversation.context_type === "StaffTask"

const isRecordChat = (conversation: { context_type?: string | null }) => !!conversation.context_type && !isTaskThread(conversation)
const messagingConversations = computed(() => store.conversations.filter((c) => !isTaskThread(c) && !isRecordChat(c) && !c.is_alerts_feed))
const alertsFeed = computed(() => store.conversations.find((c) => c.is_alerts_feed && !c.my_left_at) ?? null)
const OPS_ICONS: Record<string, string> = { Order: "fal fa-shopping-cart", DeliveryNote: "fal fa-truck", PickingSession: "fal fa-cube", ReturnDeliveryNote: "fal fa-undo-alt", ChatSession: "fal fa-comment-alt", StaffTask: "fal fa-tasks" }
const opsConversations = computed(() => store.conversations.filter((conversation) => !!conversation.context_type).sort((a, b) => Number((b.unread_count ?? 0) > 0) - Number((a.unread_count ?? 0) > 0) || (Date.parse(b.last_message_at ?? "") || 0) - (Date.parse(a.last_message_at ?? "") || 0)))
const shownOpsConversations = computed(() => (isOpsTab.value ? opsConversations.value.filter((conversation) => !isCategorized("dm-" + conversation.ulid) && (!filterText.value || matchesFilter(conversationTitle(conversation)))) : []))
type DirectRow = { type?: string; last_message_at?: string | null; unread_count?: number; participants: { id: number }[] }
const otherUserIdOf = (conversation: DirectRow) => (conversation.type === "dm" ? conversation.participants.find((participant) => participant.id !== myId.value)?.id ?? null : null)
const slackDirectByUserId = computed(() => new Map(knownDirectChannels.value.filter((channel) => channel.other_user_id).map((channel) => [channel.other_user_id as number, channel])))
const slackDirectOf = (conversation: DirectRow) => {
    const userId = otherUserIdOf(conversation)
    return userId ? slackDirectByUserId.value.get(userId) ?? null : null
}
const unreadOfConversation = (conversation: DirectRow) => (conversation.unread_count ?? 0) + (slackDirectOf(conversation) ? unreadOf(slackDirectOf(conversation)!.id) : 0)
const lastActivityOf = (conversation: DirectRow) => Math.max(Date.parse(conversation.last_message_at ?? "") || 0, Date.parse(slackDirectOf(conversation)?.last_message_at ?? "") || 0)
const peopleWithAikuChat = computed(() => new Set(messagingConversations.value.map(otherUserIdOf).filter((id): id is number => !!id)))
const keptSlackDirectUserIds = ref<number[]>([])
const separateDirectChannels = computed(() => knownDirectChannels.value.filter((channel) => !channel.is_closed || unreadOf(channel.id) > 0 || isSelectedChannel(channel.id)).filter((channel) => !channel.other_user_id || !peopleWithAikuChat.value.has(channel.other_user_id) || keptSlackDirectUserIds.value.includes(channel.other_user_id)))
const directChatWith = (userId: number) => [...messagingConversations.value, ...(selectedConversation.value ? [selectedConversation.value] : [])].find((conversation) => otherUserIdOf(conversation) === userId) ?? null
const isDirectChatOpenWith = (userId: number | null | undefined) => !!userId && !!selectedConversation.value && otherUserIdOf(selectedConversation.value) === userId
const directChannelUnread = (channel: SlackChannelListItem) => unreadOf(channel.id) + (channel.other_user_id && keptSlackDirectUserIds.value.includes(channel.other_user_id) ? directChatWith(channel.other_user_id)?.unread_count ?? 0 : 0)
const openDirect = async (channel: SlackChannelListItem) => {
    const userId = channel.other_user_id
    if (!userId) return
    if (!keptSlackDirectUserIds.value.includes(userId)) keptSlackDirectUserIds.value = [...keptSlackDirectUserIds.value, userId]
    const existing = directChatWith(userId)
    if (existing) {
        selectConversation(existing.ulid)
        return
    }
    await startChatWith({ id: userId })
}
const isVerbration = (conversation: { type?: string; context_type?: string | null; name?: string | null } | null | undefined) => !!conversation && conversation.type === "group" && !conversation.context_type && !!conversation.name
const conversationRoute = (ulid: string) => {
    const conversation = store.conversationByUlid(ulid)
    if (conversation?.context_type) return "grp.chat.staff.ops.show"
    return isVerbration(conversation) ? "grp.chat.staff.groups.show" : "grp.chat.staff.show"
}
const showSlackChannel = computed(() => !!props.slack_channel && openSlackChannelId.value === props.slack_channel.id && !selectedUlid.value)

const openSlackChannel = (channelId: number) => {
    if (openSlackChannelId.value !== channelId || selectedUlid.value) store.releaseKeptUnread()
    store.fullViewUlid = null
    selectedUlid.value = null
    openSlackChannelId.value = channelId
}

watch(() => props.slack_channel, (channel) => {
    if (!channel) return
    openSlackChannel(channel.id)
})

watch(() => props.selected_ulid, (ulid) => {
    if (!ulid || ulid === selectedUlid.value) return
    openSlackChannelId.value = null
    store.loadMessages(ulid)
    store.releaseKeptUnread()
    store.markRead(ulid)
    store.fullViewUlid = ulid
    selectedUlid.value = ulid
})

const openTaskThreadPage = (ulid: string) => {
    const conversation = store.conversationByUlid(ulid)
    if (!conversation || !isTaskThread(conversation) || !conversation.context_url || isOpsTab.value) return false
    router.visit(conversation.context_url)
    return true
}

const showConversationUrl = (ulid: string) => {
    if (!props.slack_channel) {
        const visit = isMobile.value ? router.push : router.replace
        visit.call(router, {
            url: route(conversationRoute(ulid), ulid),
            preserveState: true,
            preserveScroll: true,
            props: (current) => ({ ...current, selected_ulid: ulid }),
        })
        return
    }
    router.visit(route(conversationRoute(ulid), ulid), {
        only: ["breadcrumbs", "title", "selected_ulid", "slack_channel"],
        preserveState: true,
        preserveScroll: true,
        replace: !isMobile.value,
    })
}

const selectConversation = (ulid: string) => {
    chatOpenedFromCalls.value = null
    store.fullViewUlid = ulid
    store.loadMessages(ulid)
    store.releaseKeptUnread()
    store.markRead(ulid)
    openSlackChannelId.value = null
    selectedUlid.value = ulid
    showConversationUrl(ulid)
}

const startChatWith = async (coworker: Pick<StaffCoworker, "id">) => {
    const conversation = await store.openWithUser(coworker.id, { openWindow: false })
    if (conversation) selectConversation(conversation.ulid)
}

const closeConversation = () => {
    const isFromCalls = !!selectedUlid.value && chatOpenedFromCalls.value === selectedUlid.value
    chatOpenedFromCalls.value = null
    if (isFromCalls) {
        goToVerbaPage("grp.chat.staff.calls.index", true)
        return
    }
    store.fullViewUlid = null
    selectedUlid.value = null
    if (isActivity.value) {
        goToActivity()
        return
    }
    router.replace({
        url: route(isOpsTab.value ? "grp.chat.staff.ops.index" : isChannelsTab.value ? "grp.chat.staff.groups.index" : "grp.chat.staff.index"),
        preserveState: true,
        preserveScroll: true,
        props: (current) => ({ ...current, selected_ulid: null }),
    })
}

const selectedConversation = computed(() => {
    if (!selectedUlid.value) return null
    return store.conversationByUlid(selectedUlid.value) ?? (props.selected_conversation?.ulid === selectedUlid.value ? props.selected_conversation : null)
})
const roomKind = computed(() => (selectedConversation.value?.team ? "team" : isVerbration(selectedConversation.value) ? "desk" : null))
const rooms = { team: useVerbaRoom("team"), desk: useVerbaRoom("desk") }
const isRoomHidden = computed(() => !!roomKind.value && rooms[roomKind.value].isRoomCollapsed.value)
const toggleSelectedRoom = () => roomKind.value && rooms[roomKind.value].toggleRoom()
const openTeamRoom = (atMembers: boolean) => {
    rooms.team.isMembersRequested.value = atMembers
    rooms.team.openRoom()
}
const roomLabel = computed(() => roomKind.value === "team"
    ? (isRoomHidden.value ? ctrans("Show the team room") : ctrans("Hide the team room"))
    : (isRoomHidden.value ? ctrans("Show the side panel") : ctrans("Hide the side panel")))

watch(() => store.fullViewUlid, (ulid) => {
    if (!ulid || ulid === selectedUlid.value) {
        return
    }
    if (openTaskThreadPage(ulid)) {
        store.fullViewUlid = null
        return
    }
    selectedUlid.value = ulid
    openSlackChannelId.value = null
    store.loadMessages(ulid)
    store.releaseKeptUnread()
    store.markRead(ulid)
    showConversationUrl(ulid)
})

const isShortcutsOpen = ref(false)

const slackChannelVisit = { only: ["breadcrumbs", "title", "selected_ulid", "slack_channel", "slack_thread_ts", "slack_around_ts", "slack_reply_ts", "slack_messages"], reset: ["slack_messages"] }
type CachedSlackView = { channel: SlackChannelHeader; messages: { data: SlackStreamMessage[] } }
const SLACK_CACHED_MESSAGES = 40
const cachedSlackView = ref<CachedSlackView | null>(null)
let visitToken = 0
const startPendingRoute = (name: string | null) => {
    const token = ++visitToken
    pendingVerbaRoute.value = name
    return () => {
        if (token === visitToken) pendingVerbaRoute.value = null
    }
}
const showCachedSlack = (channelId: number) => {
    const userId = cacheUserId()
    if (!userId || props.slack_channel?.id === channelId) return
    const token = visitToken
    readCachedSlackChannel<CachedSlackView>(userId, channelId).then((cached) => {
        if (!cached || token !== visitToken || props.slack_channel?.id === channelId) return
        store.fullViewUlid = null
        selectedUlid.value = null
        cachedSlackView.value = cached
        openSlackChannelId.value = channelId
    })
}
const slackRouteName = (channelId: number) => (isDirectChannel(channelId) ? "grp.chat.staff.direct.slack.show" : isPrivateChannel(channelId) ? "grp.chat.staff.groups.slack.show" : "grp.chat.staff.slack.show")
const slackVisitFor = (channelId: number) => {
    let endPending = () => undefined as void
    return {
        ...slackChannelVisit,
        onStart: () => {
            endPending = startPendingRoute(isActivity.value ? null : slackRouteName(channelId))
            showCachedSlack(channelId)
        },
        onFinish: () => endPending(),
    }
}
const visitSlackChannel = (channelId: number, href = channelShowRoute(channelId)) => {
    router.visit(href, { preserveState: true, preserveScroll: true, ...slackVisitFor(channelId) })
}
onMounted(() => {
    verbaSlackOpener.value = visitSlackChannel
})
onUnmounted(() => {
    if (verbaSlackOpener.value === visitSlackChannel) verbaSlackOpener.value = null
})
const shownSlack = computed<{ channel: SlackChannelHeader; messages?: { data: SlackStreamMessage[] }; cached: boolean } | null>(() => {
    const cached = cachedSlackView.value
    if (showSlackChannel.value && props.slack_channel) {
        const sameCached = !props.slack_messages && cached?.channel.id === props.slack_channel.id ? cached : null
        return { channel: props.slack_channel, messages: props.slack_messages ?? sameCached?.messages, cached: !!sameCached }
    }
    if (cached && openSlackChannelId.value === cached.channel.id && !selectedUlid.value) return { ...cached, cached: true }
    return null
})
if (props.slack_channel && !props.slack_messages && cacheUserId()) {
    const channelId = props.slack_channel.id
    readCachedSlackChannel<CachedSlackView>(cacheUserId() as number, channelId).then((cached) => {
        if (cached && !props.slack_messages && props.slack_channel?.id === channelId) cachedSlackView.value = cached
    })
}
watch(() => [showSlackChannel.value ? props.slack_channel : null, props.slack_messages, props.slack_around_ts] as const, ([channel, messages, aroundTs]) => {
    const userId = cacheUserId()
    if (!userId || !channel || !messages || aroundTs) return
    writeCachedSlackChannel(userId, channel.id, { channel, messages: { data: messages.data.slice(0, SLACK_CACHED_MESSAGES) } })
}, { immediate: true })

const jumpTargets = computed<DeskJumpTarget[]>(() => [
    ...[...activeSlackChannels.value, ...archivedSlackChannels.value].map((channel) => ({
        key: "slack-" + channel.id,
        kind: "channel" as const,
        label: channelLabel(channel),
        unread: unreadOf(channel.id),
        archived: channel.is_archived,
        channelId: channel.id,
    })),
    ...messagingConversations.value.map((conversation) => ({
        key: "dm-" + conversation.ulid,
        kind: "conversation" as const,
        label: conversationTitle(conversation),
        avatar: conversationAvatar(conversation),
        isGroup: conversation.type === "group",
        unread: unreadOfConversation(conversation),
        ulid: conversation.ulid,
    })),
    ...knownDirectChannels.value.filter((channel) => channel.is_closed && !channel.other_user_id && channel.last_message_at).map((channel) => ({
        key: "slack-" + channel.id,
        kind: "conversation" as const,
        label: channel.name ?? "",
        archived: true,
        channelId: channel.id,
    })),
])

const onJump = (target: DeskJumpTarget) => {
    if (target.channelId) visitSlackChannel(target.channelId)
    else if (target.ulid) selectConversation(target.ulid)
    else if (target.coworker) startChatWith(target.coworker)
}

const sidebarFilter = ref("")
const filterText = computed(() => sidebarFilter.value.trim().toLowerCase())
const matchesFilter = (label: string | null) => (label ?? "").toLowerCase().includes(filterText.value)

const layoutStore = useLayoutStore()
const pendingVerbaRoute = ref<string | null>(null)
const currentRouteName = computed(() => pendingVerbaRoute.value ?? (usePage().url, route().current() ?? layoutStore.currentRoute ?? ""))
const isGroupsRoute = computed(() => currentRouteName.value.startsWith("grp.chat.staff.groups."))
const isChannelRoute = computed(() => currentRouteName.value.startsWith("grp.chat.staff.slack.") || isGroupsRoute.value)
const DIRECTS_ROUTES = ["grp.chat.staff.index", "grp.chat.staff.show", "grp.chat.staff.direct.slack.show"]
const isDirectsRoute = computed(() => DIRECTS_ROUTES.includes(currentRouteName.value))
const SIDEBAR_LIST_KEY = "verba-sidebar-list"
const readSidebarList = (): "desks" | "directs" => {
    try {
        return window.localStorage.getItem(SIDEBAR_LIST_KEY) === "desks" ? "desks" : "directs"
    } catch {
        return "directs"
    }
}
const sidebarList = ref<"desks" | "directs">(readSidebarList())
watch([isChannelRoute, isDirectsRoute], ([channelRoute, directsRoute]) => {
    if (!channelRoute && !directsRoute) return
    sidebarList.value = channelRoute ? "desks" : "directs"
    try {
        window.localStorage.setItem(SIDEBAR_LIST_KEY, sidebarList.value)
    } catch {
        // ponytail: not remembered means Verbs on the next visit, nothing lost
    }
}, { immediate: true })
const isOpsTab = computed(() => currentRouteName.value.startsWith("grp.chat.staff.ops."))
const isChannelsTab = computed(() => !isOpsTab.value && (isChannelRoute.value || isDirectsRoute.value ? isChannelRoute.value : sidebarList.value === "desks"))
type DeskKind = "all" | "public" | "private"
const deskKindKey = "verba-desk-kind"
const readDeskKind = (): DeskKind => {
    try {
        const stored = window.localStorage.getItem(deskKindKey)
        return stored === "public" || stored === "private" ? stored : "all"
    } catch {
        return "all"
    }
}
const deskKind = ref<DeskKind>(typeof window === "undefined" ? "all" : readDeskKind())
watch(deskKind, (kind) => {
    try {
        window.localStorage.setItem(deskKindKey, kind ?? "all")
    } catch {
        // ponytail: not remembered means All on the next visit, nothing lost
    }
})
const deskKindOptions = computed(() => [
    { label: ctrans("All"), value: "all" as DeskKind },
    { label: ctrans("Public"), value: "public" as DeskKind },
    { label: ctrans("Private"), value: "private" as DeskKind },
])
const isDesks = computed(() => isChannelsTab.value && deskKind.value !== "private")
const isGroups = computed(() => isChannelsTab.value && deskKind.value !== "public")
watch(isDesks, (desks) => {
    if (desks) loadOpenChannels()
}, { immediate: true })
const openNewConversation = (conversation: StaffConversation) => {
    store.keepConversation(conversation)
    selectConversation(conversation.ulid)
}
watch([() => (showSlackChannel.value ? props.slack_channel?.id : null), selectedUlid, () => store.conversations.length], () => {
    if (!isChannelsTab.value || deskKind.value === "all") return
    const channel = showSlackChannel.value ? props.slack_channel : null
    const conversation = selectedUlid.value ? store.conversationByUlid(selectedUlid.value) : null
    const isOpenDesk = isVerbration(conversation) && !!conversation?.is_open && !conversation.team
    const opensPublic = (!!channel && !channel.is_private && !channel.is_direct) || isOpenDesk
    const opensPrivate = (!!channel && channel.is_private && !channel.is_direct) || (isVerbration(conversation) && !isOpenDesk)
    if ((opensPublic && deskKind.value === "private") || (opensPrivate && deskKind.value === "public")) deskKind.value = "all"
}, { immediate: true })
const isActivity = computed(() => (pendingVerbaRoute.value ? pendingVerbaRoute.value === "grp.chat.staff.activity" : isVerbaActivityOpen.value) && !mustJoin.value)
const chatKey = (key: string) => (isActivity.value ? key + usePage().url : key)
const goToVerbaPage = (name: string, replace = false) => {
    store.fullViewUlid = null
    selectedUlid.value = null
    openSlackChannelId.value = null
    chatOpenedFromCalls.value = null
    const endPending = startPendingRoute(name)
    router.visit(route(name), { only: ["breadcrumbs", "title", "selected_ulid", "slack_channel"], preserveState: true, preserveScroll: true, replace, onFinish: endPending })
}
const goToActivity = () => goToVerbaPage("grp.chat.staff.activity")
const isFeed = computed(() => currentRouteName.value === "grp.chat.staff.feed")
const HOME_LANDING_ROUTES = ["grp.chat.staff.index", "grp.chat.staff.slack.index"]
const isCallsPage = computed(() => currentRouteName.value === "grp.chat.staff.calls.index")
const callStore = useStaffCalls()
const verbaPages = computed(() => [
    { key: "home", label: ctrans("Home"), icon: "fal fa-home", route: "grp.chat.staff.feed", isActive: isFeed.value || (HOME_LANDING_ROUTES.includes(currentRouteName.value ?? "") && isNothingSelected.value), unread: 0 },
    { key: "activity", label: ctrans("Activity"), icon: "fal fa-bell", route: "grp.chat.staff.activity", isActive: currentRouteName.value === "grp.chat.staff.activity", unread: verbaActivityUnread() },
    ...(props.calls_enabled || callStore.enabled ? [{ key: "calls", label: ctrans("Calls"), icon: "fal fa-phone", route: "grp.chat.staff.calls.index", isActive: isCallsPage.value, unread: verbaCallsBadge() }] : []),
])
const openCall = async (row: CallRow) => {
    const ulid = row.conversation_ulid
    if (!ulid) return
    await store.loadConversations().catch(() => undefined)
    const conversation = store.conversationByUlid(ulid)
    if (!conversation || conversation.context_type) {
        router.visit(route("grp.chat.staff.show", ulid))
        return
    }
    selectConversation(ulid)
    chatOpenedFromCalls.value = ulid
}
const { slackJoin, mustJoin } = useVerbaJoin()
const CHATS_OPEN_WITHOUT_JOINING = ["DeliveryNote", "Order", "PickingSession", "ReturnDeliveryNote", "StaffTask", "Ticket"]
const isOpenWithoutJoining = computed(() => !isFeed.value && CHATS_OPEN_WITHOUT_JOINING.includes(selectedConversation.value?.context_type ?? ""))
const isChatListChecked = ref(false)
const isSelectedChatLoading = computed(() => !isFeed.value && !!selectedUlid.value && !selectedConversation.value && !isChatListChecked.value)
const homeTab = computed(() => (isChannelsTab.value ? "desks" : "directs"))
const isNothingSelected = computed(() => !selectedUlid.value && !showSlackChannel.value)
const tabConversations = computed(() => isOpsTab.value ? [] : isChannelsTab.value
    ? messagingConversations.value.filter((conversation) => isVerbration(conversation) && !conversation.team && (conversation.is_open ? isDesks.value : isGroups.value))
    : messagingConversations.value.filter((conversation) => !isVerbration(conversation) && !keptSlackDirectUserIds.value.includes(otherUserIdOf(conversation) ?? 0)).sort((a, b) => Number(unreadOfConversation(b) > 0) - Number(unreadOfConversation(a) > 0) || lastActivityOf(b) - lastActivityOf(a)))
const teamConversations = computed(() => (isChannelsTab.value
    ? messagingConversations.value.filter((conversation) => conversation.team && !conversation.team.is_archived && !conversation.my_left_at && (!filterText.value || matchesFilter(conversationTitle(conversation))))
    : []))
const isNewVerbrationOpen = ref(false)
const directoryMode = ref<"browse" | "create" | null>(null)
const isPrivateConsentOpen = ref(false)
const filterLabel = computed(() => (isOpsTab.value ? ctrans("Filter V·Ops") : isChannelsTab.value ? ctrans("Filter V·Desks") : ctrans("Filter Verbs")))


startChatLists({ starred: props.desk_starred, categories: props.chat_categories }, cacheUserId())
watch(() => [props.desk_starred, props.chat_categories] as const, ([starred, categories]) => startChatLists({ starred, categories }, cacheUserId()))
const isStarred = isChatStarred
const toggleStar = toggleChatStar

const categorySection = computed<ChatCategorySection>(() => (isOpsTab.value ? "ops" : isChannelsTab.value ? "desks" : "verbs"))
const categorySectionLabel = computed(() => (categorySection.value === "ops" ? ctrans("V·Ops") : categorySection.value === "desks" ? ctrans("V·Desks") : ctrans("Verbs")))
const sectionCategories = computed(() => myChatCategories.value.filter((category) => category.section === categorySection.value))
const categoryIdByKey = computed(() => new Map(sectionCategories.value.flatMap((category) => category.items.map((key) => [key, category.id] as const))))
const isCategorized = (key: string) => categoryIdByKey.value.has(key)
const categoryCollapseKey = (id: string) => "category-" + id

const starredChannels = computed(() => [...activeSlackChannels.value, ...archivedSlackChannels.value].filter((channel) => isStarred("slack-" + channel.id)))
const starredConversations = computed(() => tabConversations.value.filter((conversation) => isStarred("dm-" + conversation.ulid)))
const shownStarredChannels = computed(() => starredChannels.value.filter((channel) => (filterText.value ? matchesFilter(channel.name) : !isCollapsed("starred") || isSelectedChannel(channel.id) || unreadOf(channel.id) > 0)))
const shownStarredConversations = computed(() => starredConversations.value.filter((conversation) => (filterText.value ? matchesFilter(conversationTitle(conversation)) : !isCollapsed("starred") || selectedUlid.value === conversation.ulid || unreadOfConversation(conversation) > 0)))
const starredPrivateChannels = computed(() => (isGroups.value ? privateChannels.value.filter((channel) => isStarred("slack-" + channel.id)) : []))
const shownStarredPrivateChannels = computed(() => starredPrivateChannels.value.filter((channel) => (filterText.value ? matchesFilter(channel.name) : !isCollapsed("starred") || isSelectedChannel(channel.id) || unreadOf(channel.id) > 0)))
const hasStarred = computed(() =>
    (filterText.value
        ? (isDesks.value ? shownStarredChannels.value.length : 0) + shownStarredConversations.value.length + shownStarredPrivateChannels.value.length
        : (isDesks.value ? starredChannels.value.length : 0) + starredConversations.value.length + starredPrivateChannels.value.length) > 0,
)

const isPrivateFolded = computed(() => isGroups.value && isCollapsed("private"))
const isDirectsFolded = computed(() => isDirectsTab.value && isCollapsed("directs"))
const isShownPublicChannel = (channel: SlackChannelListItem, section: string) => !isStarred("slack-" + channel.id) && !isCategorized("slack-" + channel.id) && (filterText.value ? matchesFilter(channel.name) : !isCollapsed(section) || isSelectedChannel(channel.id) || unreadOf(channel.id) > 0)
const isShownOpenDesk = (conversation: StaffConversation, section: string) => !isStarred("dm-" + conversation.ulid) && !isCategorized("dm-" + conversation.ulid) && (filterText.value ? matchesFilter(conversationTitle(conversation)) : !isCollapsed(section) || selectedUlid.value === conversation.ulid || unreadOfConversation(conversation) > 0)
type PublicEntry = { key: string; label: string; nav: SidebarNav; channel?: SlackChannelListItem; conversation?: StaffConversation }
const publicChannelBlocks = computed(() => {
    if (!isDesks.value) return []
    const listed = activeSlackChannels.value.filter(isInSidebarList)
    return [
        { key: "joined", title: ctrans("Joined channels"), channels: listed.filter((channel) => channel.is_joined), openDesks: tabConversations.value.filter((conversation) => conversation.is_open) },
        { key: "general", title: ctrans("Public channels"), channels: listed.filter((channel) => !channel.is_joined), openDesks: [] },
    ]
        .map((block) => {
            const entries: PublicEntry[] = [
                ...block.channels.filter((channel) => isShownPublicChannel(channel, block.key)).map((channel) => ({ key: "slack-" + channel.id, label: channelLabel(channel), nav: { channelId: channel.id }, channel })),
                ...block.openDesks.filter((conversation) => isShownOpenDesk(conversation, block.key)).map((conversation) => ({ key: "dm-" + conversation.ulid, label: conversationTitle(conversation), nav: { ulid: conversation.ulid }, conversation })),
            ]
            return { key: block.key, title: block.title, size: block.channels.length + block.openDesks.length, entries: block.openDesks.length ? entries.sort((a, b) => a.label.localeCompare(b.label)) : entries }
        })
        .filter((block) => (filterText.value ? block.entries.length : block.size) > 0)
})
const shownPublicEntries = computed(() => publicChannelBlocks.value.flatMap((block) => block.entries))
const shownJoinableChannels = computed(() => joinableChannels.value.filter((channel) => !filterText.value || matchesFilter(channel.name)))
const listedArchivedChannels = computed(() => archivedSlackChannels.value.filter((channel) => isInSidebarList(channel) && !isStarred("slack-" + channel.id) && !isCategorized("slack-" + channel.id)))
const shownArchivedChannels = computed(() => listedArchivedChannels.value.filter((channel) => (filterText.value ? matchesFilter(channel.name) : showArchived.value)))
const shownConversations = computed(() => tabConversations.value.filter((conversation) => !(isChannelsTab.value && conversation.is_open) && !isStarred("dm-" + conversation.ulid) && !isCategorized("dm-" + conversation.ulid) && (filterText.value ? matchesFilter(conversationTitle(conversation)) : !(isPrivateFolded.value || isDirectsFolded.value) || selectedUlid.value === conversation.ulid || unreadOfConversation(conversation) > 0)))
const shownPrivateChannels = computed(() => (isGroups.value ? privateChannels.value.filter((channel) => !isStarred("slack-" + channel.id) && !isCategorized("slack-" + channel.id) && (filterText.value ? matchesFilter(channel.name) : !isPrivateFolded.value || isSelectedChannel(channel.id) || unreadOf(channel.id) > 0)) : []))
const hasNoFilterMatch = computed(() => !!filterText.value && !hasStarred.value && !(isDesks.value && (shownPublicEntries.value.length || shownArchivedChannels.value.length || shownJoinableChannels.value.length)) && !shownConversations.value.length && !shownPrivateChannels.value.length && !shownDirectChannels.value.length && !shownOpsConversations.value.length && !categoryBlocks.value.some((block) => block.shown.length))

const compactChannels = computed(() => isDesks.value
    ? [...activeSlackChannels.value.filter(isInSidebarList), ...archivedSlackChannels.value.filter((channel) => isSelectedChannel(channel.id))].filter((channel) => !isStarred("slack-" + channel.id))
    : [])
const compactStarredChannels = computed(() => [...(isDesks.value ? starredChannels.value : []), ...starredPrivateChannels.value])
const isDirectsTab = computed(() => !isChannelsTab.value && !isOpsTab.value)
const shownDirectChannels = computed(() => (isDirectsTab.value ? separateDirectChannels.value.filter((channel) => !isCategorized("slack-" + channel.id) && (filterText.value ? matchesFilter(channel.name) : !isDirectsFolded.value || isSelectedChannel(channel.id) || isDirectChatOpenWith(channel.other_user_id) || directChannelUnread(channel) > 0)) : []))
const RAIL_KEEPS_READ_MS = 3 * 24 * 60 * 60 * 1000
const railNow = useNow({ scheduler: (tick) => useIntervalFn(tick, 60_000) })
const isRecentForRail = (lastMessageAt: number) => railNow.value.getTime() - lastMessageAt < RAIL_KEEPS_READ_MS
const compactDirectChannels = computed(() => (isDirectsTab.value ? separateDirectChannels.value.filter((channel) => directChannelUnread(channel) > 0 || isSelectedChannel(channel.id) || isRecentForRail(Date.parse(channel.last_message_at ?? "") || 0)) : []))
const compactPrivateChannels = computed(() => (isGroups.value ? privateChannels.value.filter((channel) => !isStarred("slack-" + channel.id)) : []))
const compactStarredConversations = computed(() => starredConversations.value)
const compactConversations = computed(() => tabConversations.value.filter((conversation) => !isStarred("dm-" + conversation.ulid) && (!isDirectsTab.value || unreadOfConversation(conversation) > 0 || selectedUlid.value === conversation.ulid || isRecentForRail(lastActivityOf(conversation)))))

type SidebarNav = { ulid: string } | { channelId: number }
type CategoryRow = { key: string; label: string; unread: number; isActive: boolean; canStar: boolean; nav: SidebarNav | null; bind: Record<string, unknown>; select?: () => void }
const publicChannelRow = (channel: SlackChannelListItem): CategoryRow => ({
    key: "slack-" + channel.id,
    label: channelLabel(channel),
    unread: unreadOf(channel.id),
    isActive: isSelectedChannel(channel.id),
    canStar: true,
    nav: { channelId: channel.id },
    bind: { label: channelLabel(channel), workspace: channel.workspace, href: route("grp.chat.staff.slack.show", channel.id), visit: slackVisitFor(channel.id), icon: channel.is_archived ? "fal fa-archive" : "fal fa-hashtag", unread: unreadOf(channel.id), mentions: mentionsOf(channel.id), hasDraft: draftChannelIds.value.has(channel.id), isActive: isSelectedChannel(channel.id), isMuted: channel.is_archived || channel.is_muted, hasMutedBell: channel.is_muted, isFaint: !isStarred("slack-" + channel.id) && mentionsOf(channel.id) === 0 },
})
const privateChannelRow = (channel: SlackChannelListItem): CategoryRow => ({
    key: "slack-" + channel.id,
    label: channelLabel(channel),
    unread: unreadOf(channel.id),
    isActive: isSelectedChannel(channel.id),
    canStar: true,
    nav: { channelId: channel.id },
    bind: { label: channelLabel(channel), workspace: channel.workspace, href: route("grp.chat.staff.groups.slack.show", channel.id), visit: slackVisitFor(channel.id), icon: "fal fa-lock", unread: unreadOf(channel.id), mentions: mentionsOf(channel.id), isActive: isSelectedChannel(channel.id), isMuted: channel.is_archived || channel.is_muted, hasMutedBell: channel.is_muted },
})
const homeDesks = computed(() =>
    [...activeSlackChannels.value.map((channel) => ({ channel, routeName: "grp.chat.staff.slack.show", icon: "fal fa-hashtag" })), ...privateChannels.value.filter((channel) => !channel.is_archived).map((channel) => ({ channel, routeName: "grp.chat.staff.groups.slack.show", icon: "fal fa-lock" }))]
        .map(({ channel, routeName, icon }) => ({ key: "slack-" + channel.id, label: channelLabel(channel), workspace: channel.workspace ?? null, href: route(routeName, channel.id), visit: slackVisitFor(channel.id), icon, unread: unreadOf(channel.id), mentions: mentionsOf(channel.id), isFaint: icon === "fal fa-hashtag" && !isStarred("slack-" + channel.id) && mentionsOf(channel.id) === 0 }))
        .sort((a, b) => Number(b.mentions > 0) - Number(a.mentions > 0) || Number(b.unread > 0) - Number(a.unread > 0) || a.label.localeCompare(b.label)),
)
const directChannelRow = (channel: SlackChannelListItem): CategoryRow => ({
    key: "slack-" + channel.id,
    label: channelLabel(channel),
    unread: directChannelUnread(channel),
    isActive: isSelectedChannel(channel.id) || isDirectChatOpenWith(channel.other_user_id),
    canStar: false,
    nav: null,
    bind: { label: channelLabel(channel), workspace: channel.workspace, href: channel.other_user_id ? undefined : route("grp.chat.staff.direct.slack.show", channel.id), visit: slackVisitFor(channel.id), userId: channel.other_user_id, avatar: channel.avatar ?? avatarOfUser(channel.other_user_id), slackWorkspace: channel.slack_workspace ?? null, icon: "fab fa-slack", unread: directChannelUnread(channel), mentions: channel.is_muted ? 0 : directChannelUnread(channel), isMuted: channel.is_muted, hasMutedBell: channel.is_muted, isActive: isSelectedChannel(channel.id) || isDirectChatOpenWith(channel.other_user_id) },
    select: () => openDirect(channel),
})
const conversationRow = (conversation: StaffConversation): CategoryRow => ({
    key: "dm-" + conversation.ulid,
    label: conversationTitle(conversation),
    unread: unreadOfConversation(conversation),
    isActive: selectedUlid.value === conversation.ulid,
    canStar: true,
    nav: { ulid: conversation.ulid },
    bind: { label: conversationTitle(conversation), swatch: listSwatch(conversation), avatar: conversationAvatar(conversation), groupSize: conversation.type === "group" && !conversation.image ? conversation.participants.length - 1 : undefined, userId: otherUserIdOf(conversation), unread: unreadOfConversation(conversation), mentions: store.badgeWithSlackOf(conversation), isActive: selectedUlid.value === conversation.ulid, isMuted: !!conversation.is_muted, hasMutedBell: !!conversation.is_muted },
    select: () => selectConversation(conversation.ulid),
})
const opsRow = (conversation: StaffConversation): CategoryRow => ({
    key: "dm-" + conversation.ulid,
    label: conversationTitle(conversation),
    unread: conversation.unread_count ?? 0,
    isActive: selectedUlid.value === conversation.ulid,
    canStar: false,
    nav: { ulid: conversation.ulid },
    bind: { label: conversationTitle(conversation), icon: OPS_ICONS[conversation.context_type ?? ""] ?? "fal fa-comments", unread: conversation.unread_count, mentions: store.badgeWithSlackOf(conversation), isActive: selectedUlid.value === conversation.ulid, isMuted: !!conversation.is_muted, hasMutedBell: !!conversation.is_muted },
    select: () => selectConversation(conversation.ulid),
})
const categoryCandidateRows = computed<CategoryRow[]>(() => {
    if (!sectionCategories.value.length) return []
    if (isOpsTab.value) return opsConversations.value.filter((conversation) => isCategorized("dm-" + conversation.ulid)).map(opsRow)
    const isCandidate = (key: string) => isCategorized(key) && !isStarred(key)
    if (isChannelsTab.value) {
        return [
            ...(isDesks.value ? [...activeSlackChannels.value, ...archivedSlackChannels.value].filter((channel) => isCandidate("slack-" + channel.id)).map(publicChannelRow) : []),
            ...(isGroups.value ? privateChannels.value.filter((channel) => isCandidate("slack-" + channel.id)).map(privateChannelRow) : []),
            ...tabConversations.value.filter((conversation) => isCandidate("dm-" + conversation.ulid)).map(conversationRow),
        ]
    }
    return [
        ...separateDirectChannels.value.filter((channel) => isCandidate("slack-" + channel.id)).map(directChannelRow),
        ...tabConversations.value.filter((conversation) => isCandidate("dm-" + conversation.ulid)).map(conversationRow),
    ]
})
const categoryBlocks = computed(() => sectionCategories.value.map((category, index, all) => {
    const rows = categoryCandidateRows.value.filter((row) => categoryIdByKey.value.get(row.key) === category.id)
    const isFolded = isCollapsed(categoryCollapseKey(category.id))
    return {
        category,
        rows,
        shown: rows.filter((row) => (filterText.value ? matchesFilter(row.label) : !isFolded || row.isActive || row.unread > 0)),
        unread: rows.reduce((total, row) => total + row.unread, 0),
        isFolded,
        isFirst: index === 0,
        isLast: index === all.length - 1,
    }
}))
const shownCategoryBlocks = computed(() => categoryBlocks.value.filter((block) => !filterText.value || block.shown.length))

const isNewCategoryOpen = ref(false)
const newCategoryKey = ref<string | null>(null)
const openNewCategory = (key: string | null = null) => {
    newCategoryKey.value = key
    isNewCategoryOpen.value = true
}
const createCategory = (name: string) => createChatCategory(categorySection.value, name, newCategoryKey.value)

const isChatDrag = (event: DragEvent) => !!event.dataTransfer?.types.includes(CHAT_DRAG_TYPE)
const dropOnCategory = (key: string, id: string) => {
    if (sidebarRowKeys.value.includes(key)) moveChatToCategory(key, id)
}
const uncategorizeDrop = {
    dragover: (event: DragEvent) => {
        if (isChatDrag(event)) event.preventDefault()
    },
    drop: (event: DragEvent) => {
        const key = event.dataTransfer?.getData(CHAT_DRAG_TYPE)
        if (!key) return
        event.preventDefault()
        if (isCategorized(key)) moveChatToCategory(key, null)
    },
}

const sidebarRowKeys = computed(() => [
    ...(isDesks.value ? [...activeSlackChannels.value, ...archivedSlackChannels.value].map((channel) => "slack-" + channel.id) : []),
    ...(isGroups.value ? privateChannels.value.map((channel) => "slack-" + channel.id) : []),
    ...(isDirectsTab.value ? separateDirectChannels.value.map((channel) => "slack-" + channel.id) : []),
    ...tabConversations.value.map((conversation) => "dm-" + conversation.ulid),
    ...(isOpsTab.value ? opsConversations.value.map((conversation) => "dm-" + conversation.ulid) : []),
])

const conversationOfRowKey = (key: string) => (key.startsWith("dm-") ? store.conversationByUlid(key.slice(3)) ?? null : null)
const slackChannelIdOfRowKey = (key: string) => (key.startsWith("slack-") ? Number(key.slice(6)) : null)
const rowUnread = (key: string) => {
    const conversation = conversationOfRowKey(key)
    if (conversation) return unreadOfConversation(conversation)
    const channelId = slackChannelIdOfRowKey(key)
    return channelId ? unreadOf(channelId) : 0
}
const markRowRead = (key: string) => {
    store.releaseKeptUnread()
    const conversation = conversationOfRowKey(key)
    const channelId = slackChannelIdOfRowKey(key)
    if (conversation) {
        if (conversation.unread_count) store.markRead(conversation.ulid)
        const direct = slackDirectOf(conversation)
        if (direct && unreadOf(direct.id)) markSlackChannelRead(direct.id)
    } else if (channelId) markSlackChannelRead(channelId)
}
const markRowUnread = async (key: string) => {
    slackReadError.value = null
    const conversation = conversationOfRowKey(key)
    const channelId = slackChannelIdOfRowKey(key)
    if (channelId) {
        if (!(await markSlackMessageUnread(channelId))) slackReadError.value = ctrans("Could not mark as unread, try again")
        return
    }
    if (!conversation) return
    const direct = slackDirectOf(conversation)
    const slackIsNewer = !!direct && (Date.parse(direct.last_message_at ?? "") || 0) > (Date.parse(conversation.last_message_at ?? "") || 0)
    if (!slackIsNewer && (await store.markUnread(conversation.ulid)) !== 0) return
    if (direct && !(await markSlackMessageUnread(direct.id))) slackReadError.value = ctrans("Could not mark as unread, try again")
}

watch(() => props.desk_muted, (mutedDesks) => {
    if (Array.isArray(mutedDesks)) store.knowMutedDesks(mutedDesks)
}, { immediate: true })
const deskChannelOfRowKey = (key: string) => {
    const channelId = slackChannelIdOfRowKey(key)
    return channelId ? [...(knownSlackChannels.value ?? []), ...knownPrivateChannels.value, ...knownDirectChannels.value].find((channel) => channel.id === channelId) ?? null : null
}
const archiveRow = async (key: string) => {
    slackReadError.value = null
    const conversation = conversationOfRowKey(key)
    const direct = conversation ? slackDirectOf(conversation) : knownDirectChannels.value.find((channel) => channel.id === slackChannelIdOfRowKey(key)) ?? null
    if (conversation) {
        if (conversation.ulid === selectedUlid.value) closeConversation()
        if (!(await store.closeConversation(conversation.ulid))) return
    } else if (direct) {
        try {
            await axios.post(route("grp.chat.staff.slack.archive", { slackChannel: direct.id }))
        } catch {
            slackReadError.value = ctrans("Could not save the setting. Try again.")
            return
        }
    }
    if (direct) {
        onSlackChannelRead(direct.id, null)
        hideDirect(direct)
        if (isSelectedChannel(direct.id)) router.visit(route("grp.chat.staff.index"))
    }
}
const leavingConversation = ref<StaffConversation | null>(null)
const leavingSlackChannel = ref<SlackChannelListItem | null>(null)
const isLeaveOpen = ref(false)
const askLeave = (conversation: StaffConversation) => {
    leavingConversation.value = conversation
    leavingSlackChannel.value = null
    isLeaveOpen.value = true
}
const askLeaveSlackGroup = (channel: SlackChannelListItem) => {
    leavingConversation.value = null
    leavingSlackChannel.value = channel
    isLeaveOpen.value = true
}
const onLeft = (ulid: string) => {
    if (ulid === selectedUlid.value) closeConversation()
    loadOpenChannels()
}
const onLeftSlack = (channelId: number) => {
    onSlackChannelRead(channelId, null)
    lookedUpDirects.delete(channelId)
    const index = knownDirectChannels.value.findIndex((channel) => channel.id === channelId)
    if (index >= 0) knownDirectChannels.value.splice(index, 1)
    if (isSelectedChannel(channelId)) router.visit(route("grp.chat.staff.index"))
}
const canArchiveRow = (key: string) => {
    const conversation = conversationOfRowKey(key)
    if (conversation) return canArchiveConversation(conversation)
    const channelId = slackChannelIdOfRowKey(key) ?? 0
    return isDirectChannel(channelId) && !deskChannelOfRowKey(key)?.is_notes
}
const toggleChannelMute = async (channel: SlackChannelListItem) => {
    slackReadError.value = null
    const wasMuted = !!channel.is_muted
    const mentionsBefore = slackUnread.value[channel.id]?.mentions ?? 0
    channel.is_muted = !wasMuted
    if (!wasMuted && slackUnread.value[channel.id]) slackUnread.value[channel.id].mentions = 0
    if (!(await store.setDeskMuted(channel.id, !wasMuted))) {
        channel.is_muted = wasMuted
        if (slackUnread.value[channel.id]) slackUnread.value[channel.id].mentions = mentionsBefore
        slackReadError.value = ctrans("Could not save the setting. Try again.")
        return
    }
    if (wasMuted) router.reload({ only: ["slack_channels", "slack_private_channels"] })
}

const rowMenu = ref()
const rowMenuKey = ref<string | null>(null)
const rowMenuCanStar = ref(false)
const rowMenuModel = computed(() => {
    const key = rowMenuKey.value
    if (!key) return []
    const currentId = categoryIdByKey.value.get(key) ?? null
    const deskChannel = deskChannelOfRowKey(key)
    const conversation = conversationOfRowKey(key)
    return [
        ...(quietChannelIds.value.has(slackChannelIdOfRowKey(key) ?? 0) ? [] : [rowUnread(key) > 0
            ? { key: "read", label: ctrans("Mark as read"), icon: "fal fa-check", command: () => markRowRead(key) }
            : { key: "unread", label: ctrans("Mark as unread"), icon: "fal fa-envelope", command: () => markRowUnread(key) }]),
        ...(deskChannel && !deskChannel.is_notes && store.canMuteDesk(deskChannel.id, !!deskChannel.is_muted) ? [{ key: "mute", label: deskChannel.is_muted ? ctrans("Unmute") : ctrans("Mute"), icon: deskChannel.is_muted ? "fal fa-bell" : "fal fa-bell-slash", command: () => toggleChannelMute(deskChannel) }] : []),
        ...(conversation ? [{ key: "mute", label: conversation.is_muted ? ctrans("Unmute") : ctrans("Mute"), icon: conversation.is_muted ? "fal fa-bell" : "fal fa-bell-slash", command: () => store.toggleMute(conversation.ulid) }] : []),
        ...(rowMenuCanStar.value ? [{ key: "star", label: isStarred(key) ? ctrans("Remove from Starred") : ctrans("Add to Starred"), icon: isStarred(key) ? "fas fa-star" : "fal fa-star", command: () => toggleStar(key) }] : []),
        {
            key: "move",
            label: ctrans("Move to category"),
            icon: "fal fa-folder",
            items: [
                ...sectionCategories.value.map((category) => ({ key: "category-" + category.id, label: category.name, isCurrent: category.id === currentId, command: () => moveChatToCategory(key, category.id) })),
                { separator: true },
                { key: "new", label: ctrans("New category…"), icon: "fal fa-folder-plus", command: () => setTimeout(() => openNewCategory(key)) },
                ...(currentId ? [{ key: "remove", label: ctrans("Remove from category"), icon: "fal fa-folder-minus", command: () => moveChatToCategory(key, null) }] : []),
            ],
        },
        ...(canArchiveRow(key) ? [{ key: "archive", label: ctrans("Archive"), icon: "fal fa-archive", command: () => archiveRow(key) }] : []),
        ...(conversation?.can_leave && !conversation.my_left_at ? [{ key: "leave", label: ctrans("Leave"), icon: "fal fa-sign-out", command: () => askLeave(conversation) }] : []),
        ...(!conversation && deskChannel?.can_leave_group ? [{ key: "leave", label: ctrans("Leave"), icon: "fal fa-sign-out", command: () => askLeaveSlackGroup(deskChannel) }] : []),
    ]
})
const openRowMenu = (key: string, canStar: boolean, event: MouseEvent) => {
    const target = event.currentTarget as HTMLElement | null
    rowMenu.value?.hide()
    rowMenuKey.value = key
    rowMenuCanStar.value = canStar
    nextTick(() => rowMenu.value?.show(event, target ?? undefined))
}

const sidebarOrder = computed(() => [
    ...(isDesks.value ? shownStarredChannels.value : []).map((channel) => ({ channelId: channel.id })),
    ...shownStarredConversations.value.map((conversation) => ({ ulid: conversation.ulid })),
    ...shownStarredPrivateChannels.value.map((channel) => ({ channelId: channel.id })),
    ...shownCategoryBlocks.value.flatMap((block) => block.shown.map((row) => row.nav).filter((nav): nav is SidebarNav => !!nav)),
    ...shownPrivateChannels.value.map((channel) => ({ channelId: channel.id })),
    ...shownConversations.value.map((conversation) => ({ ulid: conversation.ulid })),
    ...shownPublicEntries.value.map((entry) => entry.nav),
    ...(isDesks.value ? shownArchivedChannels.value : []).map((channel) => ({ channelId: channel.id })),
])

const moveInSidebar = (step: 1 | -1) => {
    const order = sidebarOrder.value
    if (!order.length) return
    const current = order.findIndex((item) => ("ulid" in item ? item.ulid === selectedUlid.value : isSelectedChannel(item.channelId)))
    const next = order[current === -1 ? (step === 1 ? 0 : order.length - 1) : (current + step + order.length) % order.length]
    if ("ulid" in next) selectConversation(next.ulid)
    else visitSlackChannel(next.channelId)
}

const markCurrentRead = () => {
    store.releaseKeptUnread()
    if (selectedUlid.value) {
        store.markRead(selectedUlid.value)
        const direct = selectedConversation.value ? slackDirectOf(selectedConversation.value) : null
        if (direct && unreadOf(direct.id)) markSlackChannelRead(direct.id)
    } else if (showSlackChannel.value && props.slack_channel && (waitingIn(props.slack_channel.id) || unreadOf(props.slack_channel.id))) markSlackChannelRead(props.slack_channel.id)
}

const statusNow = ref(Date.now())
let statusTicker: ReturnType<typeof setInterval> | undefined
const isBrowserOnline = useOnline()
const { idle: isIdle } = useIdle(5 * 60 * 1000)
const isLiveConnected = ref(true)
const checkLiveConnection = () => {
    const state = (window as any).Echo?.connector?.pusher?.connection?.state
    isLiveConnected.value = !state || ["connected", "connecting", "initialized"].includes(state)
}
const myReach = computed<"online" | "idle" | "offline">(() => (!isBrowserOnline.value || !isLiveConnected.value ? "offline" : isIdle.value ? "idle" : "online"))
const myReachLabel = computed(() => (myReach.value === "offline" ? ctrans("Offline, no connection") : myReach.value === "idle" ? ctrans("Idle") : ctrans("Online")))
onMounted(() => {
    isFocusOn()
    checkLiveConnection()
    statusTicker = setInterval(() => {
        statusNow.value = Date.now()
        checkLiveConnection()
    }, 10_000)
})
onUnmounted(() => clearInterval(statusTicker))

const unreadTabConversations = computed(() => {
    if (isChannelsTab.value) return unreadVerbaDesks.value
    if (isOpsTab.value) return opsConversations.value.filter((conversation) => conversation.unread_count > 0)
    return [...messagingConversations.value.filter((conversation) => !isVerbration(conversation)), ...(alertsFeed.value ? [alertsFeed.value] : [])].filter((conversation) => conversation.unread_count > 0)
})
const unreadTabDirects = computed(() => (isDirectsTab.value ? knownDirectChannels.value.filter((channel) => unreadOf(channel.id) > 0) : []))
const hasUnreadInTab = computed(() => unreadTabConversations.value.length > 0 || unreadTabDirects.value.length > 0 || (isChannelsTab.value && hasSlackUnread.value))
const markTabRead = () => {
    store.releaseKeptUnread()
    if (isChannelsTab.value) {
        markAllDesksRead()
        return
    }
    unreadTabConversations.value.forEach((conversation) => store.markRead(conversation.ulid))
    unreadTabDirects.value.forEach((channel) => markSlackChannelRead(channel.id))
}

const markEverythingRead = () => {
    store.releaseKeptUnread()
    messagingConversations.value.filter((conversation) => conversation.unread_count > 0).forEach((conversation) => store.markRead(conversation.ulid))
    if (alertsFeed.value?.unread_count) store.markRead(alertsFeed.value.ulid)
    knownDirectChannels.value.filter((channel) => unreadOf(channel.id) > 0).forEach((channel) => markSlackChannelRead(channel.id))
    if (hasSlackUnread.value) markAllSlackChannelsRead()
}

useDeskShortcuts({
    jump: () => (isJumpOpen.value = true),
    showShortcuts: () => (isShortcutsOpen.value = !isShortcutsOpen.value),
    markRead: markCurrentRead,
    markAllRead: markEverythingRead,
    move: moveInSidebar,
    isShortcutsOpen: () => isShortcutsOpen.value,
})

const shortcutList = deskShortcutList()

const footerHeight = ref(0)
const isPhoneSearchOpen = computed(() => isVerbaPhoneSearchOpen.value && hasSlack.value && !showSlackChannel.value)
let footerObserver: ResizeObserver | null = null

onMounted(async () => {
    window.addEventListener('resize', handleResize)
    const footer = document.getElementById("grp_footer")
    if (footer) {
        footerObserver = new ResizeObserver(() => { footerHeight.value = footer.getBoundingClientRect().height })
        footerObserver.observe(footer)
    }
    window.Echo?.connector?.pusher?.connection?.bind("state_change", onSlackConnectionState)
    store.releaseKeptUnread()
    const openedUlid = selectedUlid.value
    if (openedUlid) store.loadMessages(openedUlid)
    await (store.fetched ? store.fetchConversations() : store.loadConversations()).finally(() => { isChatListChecked.value = true })

    if (selectedUlid.value) {
        store.fullViewUlid = selectedUlid.value
        if (selectedUlid.value !== openedUlid) store.loadMessages(selectedUlid.value)
        store.markRead(selectedUlid.value)
    }
})

onUnmounted(() => {
    window.Echo?.connector?.pusher?.connection?.unbind("state_change", onSlackConnectionState)
    store.fullViewUlid = null
    footerObserver?.disconnect()
    window.removeEventListener('resize', handleResize)
    if (slackReconnectTimeout) clearTimeout(slackReconnectTimeout)
})
</script>

<template>
    <Head :title="title" />

    <div class="desk-palette relative flex min-h-[50vh] md:min-h-[70vh] h-[calc(100dvh_-_2.75rem_-_var(--desk-footer,0px))] lg:h-[calc(100dvh_-_2.5rem_-_var(--desk-footer,0px))] font-desk text-[15px]" :style="{ '--desk-footer': footerHeight + 'px' }">
        <div
            class="relative shrink-0 bg-[var(--desk-sidebar)] md:overflow-hidden md:transition-[width] md:duration-200 md:ease-in-out"
            :class="[mustJoin || selectedUlid || showSlackChannel || isFeed || isActivity || isCallsPage || isPhoneSearchOpen ? 'hidden md:block' : 'w-full md:block', isSidebarCollapsed ? 'md:w-14' : 'md:w-64']">
            <nav
                v-if="!mustJoin"
                class="flex h-full w-full md:w-64 flex-col bg-[var(--desk-sidebar)] text-[var(--desk-text)] md:transition-opacity md:duration-200"
                :class="isSidebarCollapsed && 'md:pointer-events-none md:opacity-0'"
                :inert="(isSidebarCollapsed && !isMobile) || undefined"
                :aria-label="ctrans('Verba')">
                <div class="shrink-0 space-y-1.5 border-b border-[var(--desk-border)] py-1.5 md:space-y-4 md:py-2">
                    <label class="mx-2 flex h-7 items-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 text-[13px] text-[var(--desk-text)] focus-within:bg-[var(--desk-chip-strong)] focus-within:ring-1 focus-within:ring-[var(--desk-text)] hover:bg-[var(--desk-chip-strong)]">
                        <FontAwesomeIcon icon="fal fa-filter" fixed-width aria-hidden="true" />
                        <InputText
                            ref="filterInput"
                            v-model="sidebarFilter"
                            unstyled
                            class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[var(--desk-strong)] shadow-none outline-none ring-0 placeholder:text-[var(--desk-text)] focus:border-0 focus:shadow-none focus:outline-none focus:ring-0"
                            :placeholder="filterLabel"
                            :aria-label="filterLabel"
                            @keydown.esc.stop="sidebarFilter = ''" />
                        <button v-if="sidebarFilter" type="button" class="flex h-5 w-5 items-center justify-center rounded-full bg-[var(--desk-strong)] text-[10px] text-[var(--desk-sidebar)]" :aria-label="ctrans('Clear filter')" @click="sidebarFilter = ''">
                            <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                        </button>
                        <button
                            v-if="!sidebarFilter"
                            type="button"
                            class="flex h-5 w-5 items-center justify-center rounded hover:bg-[var(--desk-hover)]"
                            :aria-label="ctrans('New category')"
                            v-tooltip="ctrans('New category')"
                            @click.prevent="openNewCategory()">
                            <FontAwesomeIcon icon="fal fa-folder-plus" fixed-width aria-hidden="true" />
                        </button>
                        <button
                            v-if="hasUnreadInTab && !sidebarFilter"
                            type="button"
                            class="flex h-5 w-5 items-center justify-center rounded hover:bg-[var(--desk-hover)]"
                            :aria-label="ctrans('Mark all as read')"
                            v-tooltip="ctrans('Mark all as read')"
                            @click.prevent="markTabRead">
                            <FontAwesomeIcon icon="fal fa-check-double" fixed-width aria-hidden="true" />
                        </button>
                    </label>

                    <div v-if="!sidebarFilter" class="flex flex-col">
                        <DeskSidebarRow v-for="page in verbaPages" class="max-md:hidden" :key="page.key" :label="page.label" :icon="page.icon" :unread="page.unread" :is-active="page.isActive" no-star show-count @select="goToVerbaPage(page.route)" />
                        <div v-if="newCallSummary" class="relative mx-2 mt-1.5 max-md:hidden rounded-lg border border-[var(--desk-border)] bg-[var(--desk-chip)] p-2.5 pr-8 text-[13px] text-[var(--desk-strong)] shadow-sm" role="status" aria-live="polite">
                            <span class="absolute -top-1.5 left-6 h-3 w-3 rotate-45 border-l border-t border-[var(--desk-border)] bg-[var(--desk-chip)]" aria-hidden="true" />
                            <p class="flex items-center gap-x-1.5 font-semibold">
                                <FontAwesomeIcon icon="fal fa-file-alt" fixed-width aria-hidden="true" />
                                {{ newCallSummary.failed ? ctrans("No summary for your call") : ctrans("New call summary is ready") }}
                            </p>
                            <p class="mt-0.5 truncate text-xs text-[var(--desk-text)]" :title="newCallSummary.title">{{ newCallSummary.title }}</p>
                            <button type="button" class="mt-2 flex h-7 items-center gap-x-1.5 rounded-md bg-[var(--app-accent)] px-2.5 text-xs font-semibold text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)]" @click="router.visit(route('grp.chat.staff.calls.index', { summary: newCallSummary.call_ulid }), { preserveState: true })">
                                <FontAwesomeIcon icon="fal fa-arrow-right" fixed-width aria-hidden="true" />{{ ctrans("Open summary") }}
                            </button>
                            <button type="button" class="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded text-[var(--desk-text)] hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Close')" v-tooltip="ctrans('Close')" @click="dismissNewCallSummary()">
                                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                            </button>
                        </div>
                        <a :href="route('grp.chat.staff.notes.open')" class="mx-2 my-[4px] flex h-[28px] items-center gap-x-2 rounded-md pl-4 hover:bg-[var(--desk-hover)]">
                            <FontAwesomeIcon icon="fal fa-sticky-note" class="text-[13px]" fixed-width aria-hidden="true" />
                            <span class="truncate">{{ ctrans("My notes") }}</span>
                        </a>
                    </div>

                    <SegmentedToggle v-if="isChannelsTab" v-model="deskKind" :options="deskKindOptions" soft class="desk-kind-toggle mx-2" :aria-label="ctrans('Show channels')" />
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto py-2 max-md:pt-1">
                    <VerbaInstallPrompt v-if="!filterText" />

                    <div v-if="((isDesks && hasSlack) || isGroups) && !filterText" class="mb-2 max-md:mb-0">
                        <button v-if="isDesks && hasSlack && is_verba_admin" type="button" class="mx-2 my-[4px] flex h-[28px] w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-4 text-left hover:bg-[var(--desk-hover)]" @click="directoryMode = 'create'">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-[var(--desk-chip)] text-sm">+</span>
                            <span class="truncate">{{ ctrans("New public V·Desk") }}</span>
                        </button>
                        <button v-if="isGroups && is_verba_admin" type="button" class="mx-2 my-[4px] flex h-[28px] w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-4 text-left hover:bg-[var(--desk-hover)]" @click="isNewVerbrationOpen = true">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-[var(--desk-chip)] text-sm">+</span>
                            <span class="truncate">{{ ctrans("New private V·Desk") }}</span>
                        </button>
                        <button v-if="isDesks && hasSlack" type="button" class="mx-2 my-[4px] flex h-[28px] w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-4 text-left hover:bg-[var(--desk-hover)]" @click="directoryMode = 'browse'">
                            <FontAwesomeIcon icon="fal fa-search" class="w-5 shrink-0 text-[13px]" fixed-width aria-hidden="true" />
                            <span class="truncate">{{ ctrans("Browse V·Desks") }}</span>
                        </button>
                    </div>

                    <p v-if="hasNoFilterMatch" class="px-4 py-2 text-[13px]">{{ isOpsTab ? ctrans("No work chats match “:filter”", { filter: sidebarFilter.trim() }) : isChannelsTab ? ctrans("No V·Desks match “:filter”", { filter: sidebarFilter.trim() }) : ctrans("No people match “:filter”", { filter: sidebarFilter.trim() }) }}</p>
    
                    <div v-if="slackReadError" class="px-4 py-1 text-[13px] text-red-300">{{ slackReadError }}</div>
                    <div v-if="chatListsError" class="px-4 py-1 text-[13px] text-red-300" role="alert">{{ chatListsError === "categories" ? ctrans("Your categories could not be saved. Try again.") : ctrans("Your starred chats could not be saved. Try again.") }}</div>
    
                    <div v-if="isChannelsTab && isSlackLoading" class="space-y-2 px-4 pt-3" aria-hidden="true">
                        <div class="h-3 w-20 rounded bg-[var(--desk-chip)]" />
                        <div class="h-5 rounded bg-[var(--desk-chip)]" />
                        <div class="h-5 rounded bg-[var(--desk-chip)]" />
                    </div>
                    <div v-else-if="isSlackIndexWithoutAccess" class="space-y-1 px-4 py-6 text-center text-[13px]">
                        <FontAwesomeIcon icon="fal fa-hashtag" class="text-2xl opacity-50" fixed-width aria-hidden="true" />
                        <p class="font-bold text-[var(--desk-strong)]">{{ ctrans("No Slack channels to show") }}</p>
                        <p>{{ ctrans("Public Slack channels show here once your aiku account is linked to your Slack account by the same email address.") }}</p>
                    </div>
    
                    <section v-if="!isOpsTab && alertsFeed && !filterText" class="mt-1 mb-3">
                        <DeskSidebarRow
                            :label="ctrans('Alerts')"
                            icon="fal fa-siren-on"
                            :unread="alertsFeed.is_muted ? 0 : alertsFeed.unread_count"
                            :mentions="store.badgeWithSlackOf(alertsFeed)"
                            :is-active="selectedUlid === alertsFeed.ulid"
                            :is-muted="alertsFeed.is_muted"
                            no-star
                            @select="selectConversation(alertsFeed.ulid)" />
                    </section>

                    <section v-if="teamConversations.length" class="mt-1 mb-3">
                        <div class="flex h-7 items-center pr-2">
                            <button type="button" class="flex flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed('teams')" @click="toggleSection('teams')">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed('teams') && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span>{{ ctrans("V·Teams") }}</span>
                            </button>
                        </div>
                        <DeskSidebarRow
                            v-for="conversation in teamConversations.filter((team) => !isCollapsed('teams') || selectedUlid === team.ulid || (team.unread_count > 0 && !team.is_muted))"
                            :key="'team-' + conversation.ulid"
                            :label="conversation.name ?? ''"
                            :team="conversation.team"
                            :unread="conversation.is_muted ? 0 : conversation.unread_count"
                            :mentions="store.badgeWithSlackOf(conversation)"
                            :is-active="selectedUlid === conversation.ulid"
                            :is-muted="conversation.is_muted"
                            :has-muted-bell="conversation.is_muted"
                            no-star
                            @select="selectConversation(conversation.ulid)" />
                    </section>

                    <section v-if="hasStarred" class="mt-1 mb-3">
                        <div class="flex h-7 items-center pr-2" v-on="uncategorizeDrop">
                            <button type="button" class="flex flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed('starred')" @click="toggleSection('starred')">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed('starred') && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span>{{ ctrans("Starred") }}</span>
                            </button>
                        </div>
                        <DeskSidebarRow
                            v-if="isDesks"
                            v-for="channel in shownStarredChannels"
                            :key="'starred-slack-' + channel.id"
                            :label="channelLabel(channel)"
                            :workspace="channel.workspace"
                            :href="route('grp.chat.staff.slack.show', channel.id)"
                            :visit="slackVisitFor(channel.id)"
                            :icon="channel.is_archived ? 'fal fa-archive' : 'fal fa-hashtag'"
                            :unread="unreadOf(channel.id)"
                            :mentions="mentionsOf(channel.id)"
                            :has-draft="draftChannelIds.has(channel.id)"
                            :is-active="isSelectedChannel(channel.id)"
                            :is-muted="channel.is_archived || channel.is_muted"
                            :has-muted-bell="channel.is_muted"
                            is-starred
                            has-menu
                            :drag-key="'slack-' + channel.id"
                            @menu="(event: MouseEvent) => openRowMenu('slack-' + channel.id, true, event)"
                            @toggle-star="toggleStar('slack-' + channel.id)" />
                        <DeskSidebarRow
                            v-for="channel in shownStarredPrivateChannels"
                            :key="'starred-private-' + channel.id"
                            :label="channelLabel(channel)"
                            :workspace="channel.workspace"
                            :href="route('grp.chat.staff.groups.slack.show', channel.id)"
                            :visit="slackVisitFor(channel.id)"
                            icon="fal fa-lock"
                            :unread="unreadOf(channel.id)"
                            :mentions="mentionsOf(channel.id)"
                            :is-active="isSelectedChannel(channel.id)"
                            :is-muted="channel.is_muted"
                            :has-muted-bell="channel.is_muted"
                            is-starred
                            has-menu
                            :drag-key="'slack-' + channel.id"
                            @menu="(event: MouseEvent) => openRowMenu('slack-' + channel.id, true, event)"
                            @toggle-star="toggleStar('slack-' + channel.id)" />
                        <DeskSidebarRow
                            v-for="conversation in shownStarredConversations"
                            :key="'starred-' + conversation.ulid"
                            :label="conversationTitle(conversation)"
                            :swatch="listSwatch(conversation)"
                            :avatar="conversationAvatar(conversation)"
                            :group-size="conversation.type === 'group' && !conversation.image ? conversation.participants.length - 1 : undefined"
                            :user-id="conversation.type === 'dm' ? conversation.participants.find((participant) => participant.id !== myId)?.id : null"
                            :unread="unreadOfConversation(conversation)"
                            :mentions="store.badgeWithSlackOf(conversation)"
                            :is-active="selectedUlid === conversation.ulid"
                            :is-muted="conversation.is_muted"
                            :has-muted-bell="conversation.is_muted"
                            is-starred
                            has-menu
                            :drag-key="'dm-' + conversation.ulid"
                            @menu="(event: MouseEvent) => openRowMenu('dm-' + conversation.ulid, true, event)"
                            @select="selectConversation(conversation.ulid)"
                            @toggle-star="toggleStar('dm-' + conversation.ulid)" />
                    </section>

                    <section v-for="block in shownCategoryBlocks" :key="'category-' + block.category.id" class="mt-1 mb-3">
                        <ChatCategoryHeading
                            :name="block.category.name"
                            :count="block.category.items.length"
                            :unread="block.unread"
                            :is-collapsed="block.isFolded"
                            :is-first="block.isFirst"
                            :is-last="block.isLast"
                            @toggle="toggleSection(categoryCollapseKey(block.category.id))"
                            @rename="(name: string) => renameChatCategory(block.category.id, name)"
                            @move="(step: 1 | -1) => moveChatCategory(block.category.id, step)"
                            @delete="deleteChatCategory(block.category.id)"
                            @drop-chat="(key: string) => dropOnCategory(key, block.category.id)" />
                        <DeskSidebarRow
                            v-for="row in block.shown"
                            :key="'category-row-' + row.key"
                            v-bind="row.bind"
                            :is-starred="false"
                            :no-star="!row.canStar"
                            has-menu
                            :drag-key="row.key"
                            @menu="(event: MouseEvent) => openRowMenu(row.key, row.canStar, event)"
                            @select="row.select?.()"
                            @toggle-star="toggleStar(row.key)" />
                        <p v-if="!block.category.items.length && !block.isFolded && !filterText" class="px-4 py-1 text-xs opacity-60">{{ ctrans("Drag a chat here, or move it from its menu.") }}</p>
                    </section>
    
                    <section v-if="(isGroups || isDirectsTab) && (!filterText || shownConversations.length || shownPrivateChannels.length || shownDirectChannels.length)" class="mt-1" :class="isGroups && 'mb-3'">
                        <div v-if="isGroups" class="flex h-7 items-center pr-2" v-on="uncategorizeDrop">
                            <button type="button" class="flex flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed('private')" @click="toggleSection('private')">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed('private') && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span>{{ ctrans("Private") }}</span>
                            </button>
                        </div>
                        <div v-else-if="isDirectsTab" class="flex h-7 items-center pr-2" v-on="uncategorizeDrop">
                            <button type="button" class="flex flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed('directs')" @click="toggleSection('directs')">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed('directs') && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span>{{ ctrans("Direct messages") }}</span>
                            </button>
                        </div>
                        <DeskSidebarRow
                            v-for="channel in shownDirectChannels"
                            :key="'direct-' + channel.id"
                            :label="channelLabel(channel)"
                            :workspace="channel.workspace"
                            :href="channel.other_user_id ? undefined : route('grp.chat.staff.direct.slack.show', channel.id)"
                            :visit="slackVisitFor(channel.id)"
                            @select="openDirect(channel)"
                            :user-id="channel.other_user_id"
                            :avatar="channel.avatar ?? avatarOfUser(channel.other_user_id)"
                            :slack-workspace="channel.slack_workspace ?? null"
                            icon="fab fa-slack"
                            :unread="directChannelUnread(channel)"
                            :mentions="channel.is_muted ? 0 : directChannelUnread(channel)"
                            :is-muted="channel.is_muted"
                            :has-muted-bell="channel.is_muted"
                            :is-active="isSelectedChannel(channel.id) || isDirectChatOpenWith(channel.other_user_id)"
                            :is-starred="false"
                            has-menu
                            :drag-key="'slack-' + channel.id"
                            @menu="(event: MouseEvent) => openRowMenu('slack-' + channel.id, false, event)" />
                        <DeskSidebarRow
                            v-for="channel in shownPrivateChannels"
                            :key="'private-' + channel.id"
                            :label="channelLabel(channel)"
                            :workspace="channel.workspace"
                            :href="route('grp.chat.staff.groups.slack.show', channel.id)"
                            :visit="slackVisitFor(channel.id)"
                            icon="fal fa-lock"
                            :unread="unreadOf(channel.id)"
                            :mentions="mentionsOf(channel.id)"
                            :is-active="isSelectedChannel(channel.id)"
                            :is-muted="channel.is_archived || channel.is_muted"
                            :has-muted-bell="channel.is_muted"
                            :is-starred="false"
                            has-menu
                            :drag-key="'slack-' + channel.id"
                            @menu="(event: MouseEvent) => openRowMenu('slack-' + channel.id, true, event)"
                            @toggle-star="toggleStar('slack-' + channel.id)" />
                        <DeskSidebarRow
                            v-for="conversation in shownConversations"
                            :key="conversation.ulid"
                            :label="conversationTitle(conversation)"
                            :swatch="listSwatch(conversation)"
                            :avatar="conversationAvatar(conversation)"
                            :group-size="conversation.type === 'group' && !conversation.image ? conversation.participants.length - 1 : undefined"
                            :user-id="conversation.type === 'dm' ? conversation.participants.find((participant) => participant.id !== myId)?.id : null"
                            :unread="unreadOfConversation(conversation)"
                            :mentions="store.badgeWithSlackOf(conversation)"
                            :is-active="selectedUlid === conversation.ulid"
                            :is-muted="conversation.is_muted"
                            :has-muted-bell="conversation.is_muted"
                            :is-starred="false"
                            has-menu
                            :drag-key="'dm-' + conversation.ulid"
                            @menu="(event: MouseEvent) => openRowMenu('dm-' + conversation.ulid, true, event)"
                            @select="selectConversation(conversation.ulid)"
                            @toggle-star="toggleStar('dm-' + conversation.ulid)" />
                        <template v-if="isGroups && knownListedChannels.length && !filterText && !isPrivateFolded">
                            <button type="button" class="mx-2 mt-2 flex h-7 w-[calc(100%-1rem)] items-center gap-x-1 rounded px-2 text-left text-xs opacity-70 hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed('listed')" @click="toggleSection('listed')">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="transition-transform" :class="isCollapsed('listed') && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span class="truncate">{{ ctrans("Other private channels") }}</span>
                            </button>
                            <div v-for="channel in isCollapsed('listed') ? [] : knownListedChannels" :key="'listed-' + channel.id" class="mx-2 flex h-7 items-center gap-x-2 rounded-md px-4 text-[13px] opacity-80">
                                <FontAwesomeIcon icon="fal fa-lock" class="shrink-0 text-[13px]" fixed-width aria-hidden="true" />
                                <span class="min-w-0 flex-1 truncate" v-tooltip="ctrans(':count members', { count: String(channel.member_count) })">{{ channel.name }}</span>
                                <span v-if="channel.requested" class="shrink-0 text-xs opacity-70">{{ ctrans("Asked") }}</span>
                                <button v-else type="button" class="shrink-0 rounded px-1.5 text-xs underline hover:bg-[var(--desk-hover)] disabled:opacity-50" :disabled="askingToJoin === channel.id" @click="askToJoin(channel)">{{ ctrans("Ask to join") }}</button>
                            </div>
                            <p v-if="joinError" class="px-4 py-1 text-xs text-red-300" role="alert">{{ joinError }}</p>
                        </template>
                        <button
                            v-if="!filterText && !isGroups && knownAikuUserId"
                            type="button"
                            class="mx-2 my-[4px] flex h-[28px] w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-4 text-left hover:bg-[var(--desk-hover)]"
                            @click="startChatWith({ id: knownAikuUserId })">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-[var(--desk-chip)] text-xs">@</span>
                            <span class="truncate">{{ ctrans("Ask Aiku") }}</span>
                        </button>
                        <button
                            v-if="!filterText && !isGroups"
                            type="button"
                            class="mx-2 my-[4px] flex h-[28px] w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-4 text-left hover:bg-[var(--desk-hover)]"
                            @click="isJumpOpen = true">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-[var(--desk-chip)] text-sm">+</span>
                            <span class="truncate">{{ ctrans("Add coworkers") }}</span>
                        </button>
                    </section>

                    <section v-for="block in publicChannelBlocks" :key="block.key" class="mt-1">
                        <div class="flex h-7 items-center pr-2" v-on="uncategorizeDrop">
                            <button type="button" class="flex flex-1 items-center gap-x-1 rounded px-2 py-0.5 text-left hover:bg-[var(--desk-hover)]" :aria-expanded="!isCollapsed(block.key)" @click="toggleSection(block.key)">
                                <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="isCollapsed(block.key) && '-rotate-90'" fixed-width aria-hidden="true" />
                                <span>{{ block.title }}</span>
                            </button>
                        </div>
                        <template v-for="entry in block.entries" :key="entry.key">
                            <DeskSidebarRow
                                v-if="entry.channel"
                                :label="entry.label"
                                :workspace="entry.channel.workspace"
                                :href="route('grp.chat.staff.slack.show', entry.channel.id)"
                                :visit="slackVisitFor(entry.channel.id)"
                                icon="fal fa-hashtag"
                                :unread="unreadOf(entry.channel.id)"
                                :mentions="mentionsOf(entry.channel.id)"
                                :is-faint="mentionsOf(entry.channel.id) === 0"
                                :has-draft="draftChannelIds.has(entry.channel.id)"
                                :is-active="isSelectedChannel(entry.channel.id)"
                                :is-muted="entry.channel.is_muted"
                                :has-muted-bell="entry.channel.is_muted"
                                :is-starred="false"
                                has-menu
                                :drag-key="'slack-' + entry.channel.id"
                                @menu="(event: MouseEvent) => openRowMenu('slack-' + entry.channel.id, true, event)"
                                @toggle-star="toggleStar('slack-' + entry.channel.id)" />
                            <DeskSidebarRow
                                v-else-if="entry.conversation"
                                :label="entry.label"
                                :swatch="listSwatch(entry.conversation)"
                                :avatar="conversationAvatar(entry.conversation)"
                                :group-size="entry.conversation.type === 'group' && !entry.conversation.image ? entry.conversation.participants.length - 1 : undefined"
                                :user-id="entry.conversation.type === 'dm' ? entry.conversation.participants.find((participant) => participant.id !== myId)?.id : null"
                                :unread="unreadOfConversation(entry.conversation)"
                                :mentions="store.badgeWithSlackOf(entry.conversation)"
                                :is-active="selectedUlid === entry.conversation.ulid"
                                :is-muted="entry.conversation.is_muted"
                                :has-muted-bell="entry.conversation.is_muted"
                                :is-starred="false"
                                has-menu
                                :drag-key="'dm-' + entry.conversation.ulid"
                                @menu="(event: MouseEvent) => openRowMenu('dm-' + entry.conversation.ulid, true, event)"
                                @select="selectConversation(entry.conversation.ulid)"
                                @toggle-star="toggleStar('dm-' + entry.conversation.ulid)" />
                        </template>
                    </section>
    
                    <section v-if="isDesks && (shownJoinableChannels.length || openChannelsProblem || openChannelError)" class="mt-1">
                        <p class="px-4 pb-1 pt-3 text-xs opacity-70">{{ ctrans("Open V·Desks you can join") }}</p>
                        <div v-for="channel in shownJoinableChannels" :key="'open-' + channel.ulid" class="mx-2 flex h-7 items-center gap-x-2 rounded-md px-4 text-[13px] opacity-80">
                            <FontAwesomeIcon :icon="channel.is_team ? 'fal fa-users' : 'fal fa-hashtag'" class="shrink-0 text-[13px]" fixed-width aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate" v-tooltip="channel.purpose || ctrans(':count members', { count: String(channel.member_count) })">{{ channel.name }}</span>
                            <span v-if="channel.is_team" class="shrink-0 text-xs opacity-70">{{ ctrans("V·Team") }}</span>
                            <button type="button" class="shrink-0 rounded px-1.5 text-xs underline hover:bg-[var(--desk-hover)] disabled:opacity-50" :disabled="joiningUlid === channel.ulid" @click="joinOpenChannel(channel)">{{ ctrans("Join") }}</button>
                        </div>
                        <p v-if="openChannelsProblem" class="px-4 py-1 text-xs text-red-300" role="alert">
                            {{ openChannelsProblem }}
                            <button type="button" class="ml-1 underline" @click="loadOpenChannels">{{ ctrans("Try again") }}</button>
                        </p>
                        <p v-if="openChannelError" class="px-4 py-1 text-xs text-red-300" role="alert">{{ openChannelError }}</p>
                    </section>

                    <section v-if="isDesks && hasSlack && (filterText ? shownArchivedChannels.length : listedArchivedChannels.length)" class="mt-3">
                        <button type="button" class="mx-2 flex h-7 w-[calc(100%-1rem)] items-center gap-x-1 rounded px-2 text-left hover:bg-[var(--desk-hover)]" v-if="!filterText" :aria-expanded="showArchived" v-on="uncategorizeDrop" @click="toggleSection('archived')">
                            <FontAwesomeIcon icon="fal fa-caret-down" class="text-xs transition-transform" :class="!showArchived && '-rotate-90'" fixed-width aria-hidden="true" />
                            <span>{{ ctrans("Archived (:count)", { count: String(listedArchivedChannels.length) }) }}</span>
                        </button>
                        <template v-if="shownArchivedChannels.length">
                            <DeskSidebarRow
                                v-for="channel in shownArchivedChannels"
                                :key="'slack-' + channel.id"
                                :label="channelLabel(channel)"
                                :workspace="channel.workspace"
                                :href="route('grp.chat.staff.slack.show', channel.id)"
                                :visit="slackVisitFor(channel.id)"
                                icon="fal fa-archive"
                                :unread="unreadOf(channel.id)"
                                :mentions="mentionsOf(channel.id)"
                                :is-active="isSelectedChannel(channel.id)"
                                is-muted
                                :is-starred="false"
                                has-menu
                                :drag-key="'slack-' + channel.id"
                                @menu="(event: MouseEvent) => openRowMenu('slack-' + channel.id, true, event)"
                                @toggle-star="toggleStar('slack-' + channel.id)" />
                        </template>
                    </section>
    
                    <section v-if="isOpsTab" class="mt-1" v-on="uncategorizeDrop">
                        <DeskSidebarRow
                            v-for="conversation in shownOpsConversations"
                            :key="'ops-' + conversation.ulid"
                            :label="conversationTitle(conversation)"
                            :icon="OPS_ICONS[conversation.context_type] ?? 'fal fa-comments'"
                            :unread="conversation.unread_count"
                            :mentions="store.badgeWithSlackOf(conversation)"
                            :is-active="selectedUlid === conversation.ulid"
                            :is-muted="conversation.is_muted"
                            :has-muted-bell="conversation.is_muted"
                            no-star
                            has-menu
                            :drag-key="'dm-' + conversation.ulid"
                            @menu="(event: MouseEvent) => openRowMenu('dm-' + conversation.ulid, false, event)"
                            @select="selectConversation(conversation.ulid)" />
                        <p v-if="store.fetched && !opsConversations.length" class="px-4 py-2 text-[13px]">{{ ctrans("No work chats yet. Chats about orders, deliveries, picking, customers and tasks show here.") }}</p>
                    </section>
                </div>
    
                <button
                    type="button"
                    class="flex max-md:hidden h-9 shrink-0 items-center gap-x-2 border-t border-[var(--desk-border)] px-4 text-[13px] hover:bg-[var(--desk-hover)]"
                    :aria-label="ctrans('Your status: :state. Change it', { state: myReachLabel })"
                    @click="isStatusDialogOpen = true">
                    <span class="flex w-[1.25em] shrink-0 justify-center" aria-hidden="true">
                        <span class="h-2.5 w-2.5 rounded-full" :class="myReach === 'online' ? 'bg-green-500' : myReach === 'idle' ? 'bg-amber-400' : 'bg-gray-400'" />
                    </span>
                    <span class="min-w-0 flex-1 truncate text-left">
                        {{ myReachLabel }}<template v-if="myStatus?.emoji || myStatus?.text"><span class="opacity-60"> · </span>{{ [myStatus?.emoji, myStatus?.text].filter(Boolean).join(" ") }}</template>
                    </span>
                    <FontAwesomeIcon v-if="isQuietAt(statusNow)" icon="fal fa-bell-slash" class="shrink-0 opacity-70" fixed-width v-tooltip="ctrans('Do not disturb is on')" :aria-label="ctrans('Do not disturb is on')" />
                    <FontAwesomeIcon icon="fal fa-chevron-right" class="shrink-0 text-xs opacity-70" fixed-width aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="flex max-md:hidden h-9 shrink-0 items-center gap-x-2 border-t border-[var(--desk-border)] px-4 text-[13px] hover:bg-[var(--desk-hover)]"
                    @click="isShortcutsOpen = true">
                    <FontAwesomeIcon icon="fal fa-keyboard" fixed-width aria-hidden="true" />
                    <span class="flex-1 truncate text-left">{{ ctrans("Keyboard shortcuts") }}</span>
                    <kbd class="font-sans text-xs opacity-70">{{ isMac ? "⌘/" : "Ctrl+/" }}</kbd>
                </button>
            </nav>
    
            <nav
                v-if="!mustJoin"
                class="absolute inset-y-0 left-0 hidden w-14 flex-col items-center bg-[var(--desk-sidebar)] text-[var(--desk-text)] transition-opacity duration-200 md:flex"
                :class="!isSidebarCollapsed && 'pointer-events-none opacity-0'"
                :inert="!isSidebarCollapsed || undefined"
                :aria-label="ctrans('Verba')">
                <div class="flex w-full shrink-0 flex-col items-center gap-y-3 border-b border-[var(--desk-border)] py-2">
                    <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Find a conversation…')" v-tooltip.right="ctrans('Find a conversation…')" @click="openFilter">
                        <FontAwesomeIcon icon="fal fa-filter" fixed-width aria-hidden="true" />
                    </button>
                    <DeskSidebarRow v-for="page in verbaPages" :key="'compact-' + page.key" compact icon-only :label="page.label" :icon="page.icon" :unread="page.unread" :is-active="page.isActive" no-star @select="goToVerbaPage(page.route)" />
                    <a :href="route('grp.chat.staff.notes.open')" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-[15px] hover:bg-[var(--desk-hover)]" :aria-label="ctrans('My notes')" v-tooltip.right="ctrans('My notes')">
                        <FontAwesomeIcon icon="fal fa-sticky-note" fixed-width aria-hidden="true" />
                    </a>
                </div>
                <div class="flex min-h-0 w-full flex-1 flex-col gap-y-2 overflow-y-auto py-2 [scrollbar-gutter:stable_both-edges]">
                    <template v-if="compactStarredChannels.length || compactStarredConversations.length">
                        <FontAwesomeIcon icon="fas fa-star" class="mx-auto text-[10px] opacity-60" fixed-width :aria-label="ctrans('Starred')" />
                        <DeskSidebarRow
                            v-for="channel in compactStarredChannels"
                            :key="'compact-starred-slack-' + channel.id"
                            compact
                            :label="channelLabel(channel)"
                            :href="channelShowRoute(channel.id)"
                            :visit="slackVisitFor(channel.id)"
                            :icon="isPrivateChannel(channel.id) ? 'fal fa-lock' : 'fal fa-hashtag'"
                            :unread="unreadOf(channel.id)"
                            :mentions="mentionsOf(channel.id)"
                            :has-draft="draftChannelIds.has(channel.id)"
                            :is-active="isSelectedChannel(channel.id)"
                            :is-muted="channel.is_archived || channel.is_muted"
                            :has-muted-bell="channel.is_muted" />
                        <DeskSidebarRow
                            v-for="conversation in compactStarredConversations"
                            :key="'compact-starred-' + conversation.ulid"
                            compact
                            :label="conversationTitle(conversation)"
                            :swatch="listSwatch(conversation)"
                            :avatar="conversationAvatar(conversation)"
                            :group-size="conversation.type === 'group' && !conversation.image ? conversation.participants.length - 1 : undefined"
                            :user-id="conversation.type === 'dm' ? conversation.participants.find((participant) => participant.id !== myId)?.id : null"
                            :unread="unreadOfConversation(conversation)"
                            :mentions="store.badgeWithSlackOf(conversation)"
                            :is-active="selectedUlid === conversation.ulid"
                            :is-muted="conversation.is_muted"
                            :has-muted-bell="conversation.is_muted"
                            @select="selectConversation(conversation.ulid)" />
                        <div class="mx-3 h-px shrink-0 bg-[var(--desk-border)]" />
                    </template>
                    <DeskSidebarRow
                        v-for="conversation in teamConversations"
                        :key="'compact-team-' + conversation.ulid"
                        compact
                        :label="conversation.name ?? ''"
                        :team="conversation.team"
                        :unread="conversation.is_muted ? 0 : conversation.unread_count"
                        :mentions="store.badgeWithSlackOf(conversation)"
                        :is-active="selectedUlid === conversation.ulid"
                        :is-muted="conversation.is_muted"
                        :has-muted-bell="conversation.is_muted"
                        @select="selectConversation(conversation.ulid)" />
                    <DeskSidebarRow
                        v-for="channel in compactChannels"
                        :key="'compact-slack-' + channel.id"
                        compact
                        :label="channelLabel(channel)"
                        :href="route('grp.chat.staff.slack.show', channel.id)"
                        :visit="slackVisitFor(channel.id)"
                        icon="fal fa-hashtag"
                        :unread="unreadOf(channel.id)"
                        :mentions="mentionsOf(channel.id)"
                        :is-faint="mentionsOf(channel.id) === 0"
                        :is-active="isSelectedChannel(channel.id)"
                        :is-muted="channel.is_archived || channel.is_muted"
                            :has-muted-bell="channel.is_muted" />
                    <DeskSidebarRow
                        v-for="channel in compactDirectChannels"
                        :key="'compact-direct-' + channel.id"
                        compact
                        :label="channelLabel(channel)"
                        :href="channel.other_user_id ? undefined : route('grp.chat.staff.direct.slack.show', channel.id)"
                        :visit="slackVisitFor(channel.id)"
                        @select="openDirect(channel)"
                        :user-id="channel.other_user_id"
                        :avatar="channel.avatar ?? avatarOfUser(channel.other_user_id)"
                        :slack-workspace="channel.slack_workspace ?? null"
                        icon="fab fa-slack"
                        :unread="directChannelUnread(channel)"
                        :last-at="channel.last_message_at"
                        :mentions="channel.is_muted ? 0 : directChannelUnread(channel)"
                        :is-muted="channel.is_muted"
                        :has-muted-bell="channel.is_muted"
                        :is-active="isSelectedChannel(channel.id) || isDirectChatOpenWith(channel.other_user_id)" />
                    <DeskSidebarRow
                        v-for="channel in compactPrivateChannels"
                        :key="'compact-private-' + channel.id"
                        compact
                        :label="channelLabel(channel)"
                        :href="route('grp.chat.staff.groups.slack.show', channel.id)"
                        :visit="slackVisitFor(channel.id)"
                        icon="fal fa-lock"
                        :unread="unreadOf(channel.id)"
                        :mentions="mentionsOf(channel.id)"
                        :is-active="isSelectedChannel(channel.id)"
                        :is-muted="channel.is_muted"
                        :has-muted-bell="channel.is_muted" />
                    <DeskSidebarRow
                        v-for="conversation in shownOpsConversations"
                        :key="'compact-ops-' + conversation.ulid"
                        compact
                        :label="conversationTitle(conversation)"
                        :icon="OPS_ICONS[conversation.context_type] ?? 'fal fa-comments'"
                        :unread="conversation.unread_count"
                        :mentions="store.badgeWithSlackOf(conversation)"
                        :is-active="selectedUlid === conversation.ulid"
                        :is-muted="conversation.is_muted"
                        :has-muted-bell="conversation.is_muted"
                        @select="selectConversation(conversation.ulid)" />
                    <DeskSidebarRow
                        v-for="conversation in compactConversations"
                        :key="'compact-' + conversation.ulid"
                        compact
                        :label="conversationTitle(conversation)"
                        :swatch="listSwatch(conversation)"
                        :avatar="conversationAvatar(conversation)"
                        :group-size="conversation.type === 'group' && !conversation.image ? conversation.participants.length - 1 : undefined"
                        :user-id="conversation.type === 'dm' ? conversation.participants.find((participant) => participant.id !== myId)?.id : null"
                        :unread="unreadOfConversation(conversation)"
                        :mentions="store.badgeWithSlackOf(conversation)"
                        :last-at="lastActivityOf(conversation) ? new Date(lastActivityOf(conversation)).toISOString() : null"
                        :is-active="selectedUlid === conversation.ulid"
                        :is-muted="conversation.is_muted"
                        :has-muted-bell="conversation.is_muted"
                        @select="selectConversation(conversation.ulid)" />
                </div>
                <button type="button" class="flex h-9 w-full shrink-0 items-center justify-center border-t border-[var(--desk-border)] hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Keyboard shortcuts')" v-tooltip.right="ctrans('Keyboard shortcuts')" @click="isShortcutsOpen = true">
                    <FontAwesomeIcon icon="fal fa-keyboard" fixed-width aria-hidden="true" />
                </button>
            </nav>
        </div>

        <button
            v-if="!mustJoin"
            type="button"
            class="absolute md:top-[calc(50dvh-33px)] lg:top-[calc(50dvh-2.5rem)] z-10 hidden aspect-square w-8 lg:w-5 -translate-x-1/2 -translate-y-1/2 items-center md:transition-[left] md:duration-200 md:ease-in-out justify-center rounded-full border border-gray-300 bg-[var(--desk-sidebar)] text-[var(--desk-text)] hover:text-[var(--desk-strong)] md:flex"
            :class="isSidebarCollapsed ? 'left-14' : 'left-64'"
            :aria-label="isSidebarCollapsed ? ctrans('Show the Verba sidebar') : ctrans('Hide the Verba sidebar')"
            v-tooltip="isSidebarCollapsed ? ctrans('Show the Verba sidebar') : ctrans('Hide the Verba sidebar')"
            :aria-expanded="!isSidebarCollapsed"
            @click="toggleSidebar">
            <FontAwesomeIcon icon="far fa-chevron-left" class="h-[10px] leading-none transition-transform duration-300" :class="isSidebarCollapsed && 'rotate-180'" fixed-width aria-hidden="true" />
        </button>

        <div class="flex-1 h-full min-w-0 border-t border-gray-200" :class="mustJoin || isFeed || isActivity || isCallsPage || selectedUlid || showSlackChannel || isPhoneSearchOpen ? 'flex' : 'hidden md:flex'">
            <template v-if="mustJoin && slackJoin && !isOpenWithoutJoining">
                <div v-if="isSelectedChatLoading" class="flex w-full items-center justify-center text-gray-400"><LoadingIcon /></div>
                <VerbaJoinCard v-else :join="slackJoin" />
            </template>
            <VerbaHome v-else-if="isFeed" @new-verb="isJumpOpen = true" @new-verbration="isNewVerbrationOpen = true" :can-create-public="hasSlack && !!is_verba_admin" :can-create-desks="!!is_verba_admin" @new-public-desk="directoryMode = 'create'" />
            <div v-else-if="isActivity && isNothingSelected && !isPhoneSearchOpen" class="verba-pane flex w-full">
                <VerbaActivityList />
            </div>
            <div v-else-if="isCallsPage && isNothingSelected" class="verba-pane flex w-full">
                <VerbaCallsList @open="openCall" />
            </div>
            <div v-else-if="isOpsTab && isNothingSelected && !isPhoneSearchOpen" class="flex w-full flex-col items-center justify-center gap-2 bg-white px-6 text-center text-sm text-gray-500">
                <FontAwesomeIcon :icon="'fal fa-shopping-cart'" class="text-3xl text-gray-300" fixed-width aria-hidden="true" />
                {{ ctrans("Pick something on the left to open it here") }}
            </div>
            <MessagingConversation
                v-else-if="selectedConversation"
                :key="chatKey('chat')"
                :conversation="selectedConversation"
                full-screen
                desk
                @back="closeConversation"
                @slack-read="onSlackChannelRead"
                @close="closeConversation"
                @open-room="openTeamRoom">
                <template #header-actions>
                    <button
                        v-if="roomKind"
                        type="button"
                        class="hidden h-8 w-8 shrink-0 items-center justify-center rounded-md text-[var(--vx-head-muted,#4b5563)] transition duration-200 hover:bg-black/5 lg:flex"
                        :aria-label="roomLabel"
                        v-tooltip="roomLabel"
                        :aria-expanded="!isRoomHidden"
                        @click="toggleSelectedRoom">
                        <FontAwesomeIcon icon="fal fa-columns" fixed-width aria-hidden="true" />
                    </button>
                </template>
            </MessagingConversation>
            <SlackChannelStream
                v-else-if="shownSlack?.channel.is_private"
                :key="'slack-' + shownSlack.channel.id"
                :channel="shownSlack.channel"
                :messages="shownSlack.messages"
                :cached="shownSlack.cached"
                :channel-links="slackChannelLinks"
                :thread-ts="shownSlack.cached ? null : slack_thread_ts"
                :around-ts="shownSlack.cached ? null : slack_around_ts"
                :reply-ts="shownSlack.cached ? null : slack_reply_ts"
                :live-channel="shownSlack.channel.is_direct ? null : FETCHED_SLACK_LIVE"
                :unread-mentions="slackUnread[shownSlack.channel.id]?.mentions ?? 0"
                :has-new-messages="waitingIn(shownSlack.channel.id) > 0"
                :can-leave-group="!!openSlackGroup"
                @leave="openSlackGroup && askLeaveSlackGroup(openSlackGroup)"
                @read="onSlackChannelRead(shownSlack.channel.id, $event)"
                @back="goToVerbaPage(shownSlack.channel.is_direct ? 'grp.chat.staff.index' : 'grp.chat.staff.groups.index')" />
            <SlackMessageSearch v-else-if="hasSlack && !selectedUlid" :channels="knownSlackChannels ?? []" :phone-open="isPhoneSearchOpen" @close="isVerbaPhoneSearchOpen = false">
                <SlackChannelStream
                    v-if="shownSlack"
                    :key="chatKey('slack-' + shownSlack.channel.id)"
                    :channel="shownSlack.channel"
                    :messages="shownSlack.messages"
                    :cached="shownSlack.cached"
                    :channel-links="slackChannelLinks"
                    :thread-ts="shownSlack.cached ? null : slack_thread_ts"
                    :around-ts="shownSlack.cached ? null : slack_around_ts"
                    :reply-ts="shownSlack.cached ? null : slack_reply_ts"
                    :live-channel="shownSlack.channel.live_channel ?? knownSlackLiveChannel"
                    :unread-mentions="slackUnread[shownSlack.channel.id]?.mentions ?? 0"
                    :has-new-messages="waitingIn(shownSlack.channel.id) > 0"
                    :can-leave-group="!!openSlackGroup"
                    @leave="openSlackGroup && askLeaveSlackGroup(openSlackGroup)"
                    @read="onSlackChannelRead(shownSlack.channel.id, $event)"
                    @back="isActivity ? goToActivity() : goToVerbaPage(shownSlack.channel.is_direct ? 'grp.chat.staff.index' : 'grp.chat.staff.slack.index')" />
                <VerbaHome v-else :key="homeTab" :tab="homeTab" :desks="homeTab === 'desks' ? homeDesks : []" :private-opt-in="!!slack_private_opt_in" @new-verb="isJumpOpen = true" @new-verbration="isNewVerbrationOpen = true" :can-create-public="hasSlack && !!is_verba_admin" :can-create-desks="!!is_verba_admin" @new-public-desk="directoryMode = 'create'" @private-opt-in="isPrivateConsentOpen = true" />
            </SlackMessageSearch>
            <VerbaHome v-else :key="homeTab" :tab="homeTab" :desks="homeTab === 'desks' ? homeDesks : []" :private-opt-in="!!slack_private_opt_in" @new-verb="isJumpOpen = true" @new-verbration="isNewVerbrationOpen = true" :can-create-public="hasSlack && !!is_verba_admin" :can-create-desks="!!is_verba_admin" @new-public-desk="directoryMode = 'create'" @private-opt-in="isPrivateConsentOpen = true" />
            <StaffTeamRoom v-if="!mustJoin && !isFeed && selectedConversation?.team" :conversation="selectedConversation" />
            <StaffDeskRoom v-else-if="!mustJoin && !isFeed && selectedConversation && isVerbration(selectedConversation)" :conversation="selectedConversation" />
        </div>

        <DeskJumpDialog v-model:visible="isJumpOpen" :targets="jumpTargets" @select="onJump" />
        <SlackPrivateConsentDialog
            v-if="slack_private_opt_in"
            v-model:visible="isPrivateConsentOpen"
            :consent-version="slack_private_opt_in.consent_version"
            :terms-version="slack_private_opt_in.terms_version"
            :start-route="slack_private_opt_in.start_route"
            :workspace="slack_private_opt_in.workspace"
            :unavailable-reason="slack_private_opt_in.unavailable_reason" />
        <NewVerbrationDialog v-model:visible="isNewVerbrationOpen" @conversation="openNewConversation" />
        <NewChatCategoryDialog v-model:visible="isNewCategoryOpen" :section-label="categorySectionLabel" :create="createCategory" />
        <LeaveChatDialog v-if="leavingConversation || leavingSlackChannel" v-model:visible="isLeaveOpen" :conversation="leavingConversation" :slack-channel-id="leavingSlackChannel?.id" :name="leavingConversation ? conversationTitle(leavingConversation) : leavingSlackChannel?.name ?? ''" @left="onLeft" @left-slack="onLeftSlack" />
        <FloatingMenu ref="rowMenu" :model="rowMenuModel" submenus>
            <template #item="{ item, props: itemProps, hasSubmenu }">
                <a v-bind="itemProps.action" class="flex items-center gap-x-2 text-sm">
                    <FontAwesomeIcon v-if="item.icon" :icon="(item.icon as string)" class="text-gray-500" fixed-width aria-hidden="true" />
                    <span class="flex-1 truncate" :class="item.isCurrent && 'font-semibold'">{{ item.label }}</span>
                    <FontAwesomeIcon v-if="item.isCurrent" icon="fal fa-check" class="text-[var(--app-accent)]" fixed-width :aria-label="ctrans('Current category')" />
                    <FontAwesomeIcon v-if="hasSubmenu" icon="fal fa-chevron-right" class="text-gray-400" fixed-width aria-hidden="true" />
                </a>
            </template>
        </FloatingMenu>
        <SlackChannelDirectoryDialog :can-create="!!is_verba_admin" :visible="directoryMode !== null" :start-creating="directoryMode === 'create'" @update:visible="(open) => !open && (directoryMode = null)" @created="(url) => router.visit(url)" @joined="router.reload({ only: ['slack_channel'] })" />
        <StaffProfileCard />

        <Dialog v-model:visible="isShortcutsOpen" modal dismissable-mask :header="ctrans('Keyboard shortcuts')" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }">
            <ul class="divide-y divide-gray-100 font-desk text-sm">
                <li v-for="shortcut in shortcutList" :key="shortcut.label" class="flex items-center justify-between gap-x-4 py-2">
                    <span class="text-gray-700">{{ shortcut.label }}</span>
                    <span class="flex shrink-0 gap-x-1">
                        <kbd v-for="key in shortcut.keys" :key="key" class="min-w-[1.5rem] rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 text-center font-sans text-xs font-semibold text-gray-700 shadow-[0_1px_0_rgba(0,0,0,0.15)]">{{ key }}</kbd>
                    </span>
                </li>
            </ul>
        </Dialog>
    </div>
</template>

<style scoped src="@/Components/Messaging/deskPalette.css"></style>
