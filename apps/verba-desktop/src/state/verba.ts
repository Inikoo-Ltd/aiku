import { t } from "../i18n"
import { markCallsSeen } from "../api/calls"
import { ApiError, UserFacingError } from "../api/http"
import { computed, reactive, ref, toRaw, watch } from "vue"
import type { DirectRoutePage, Avatar, Conversation, Coworker, MembersChange, Message, SlackChannelHeader, SlackDesk, SlackDesks, SlackMessage, VerbaSettings, ChatCategory, ChatCategorySection } from "../api/types"
import {
    archiveConversation,
    archiveSlackDirect,
    firstProblemOf,
    forwardMessage,
    changeDesk,
    leaveDesk,
    joinOpenDesk,
    leaveSlackGroup,
    markActivitySeen,
    forwardSlackMessage,
    loadConversations,
    loadActivityUnread,
    loadMyPresence,
    updatePresence,
    type MyPresence,
    loadCoworkers,
    loadMessages,
    loadSlackPage,
    loadSlackDesks,
    loadSlackMessages,
    loadVerbaSettings,
    markAllSlackRead,
    markConversationRead,
    markConversationUnread,
    markMessagesDelivered,
    markSlackRead,
    markSlackUnread,
    remindAbout,
    remindAboutSlack,
    sendMessage,
    postSlackMessage,
    sendSlackFiles,
    transcribeVoice,
    uploadSlackFile,
    sendTyping,
    setMuted,
    setWatching,
    startConversation,
    toggleReaction,
    updateVerbaSettings,
    type OutgoingMessage,
    askToJoinSlackChannel,
    loadDirectRoutePage,
    asksAboutEveryone,
    nowGoesToSlack,
    openSlackDirect,
    reportVoicePlayed,
    reportSlackVoicePlayed,
} from "../api/verba"
import { forgetLoadedMedia } from "../api/media"
import { EveryoneConfirmNeeded, MENTION_MARK } from "./slackMentions"
import { accountClock, useAccountZone } from "./localTime"
import {
    channelIdOf,
    deskKeyOf,
    eraseLocalStore,
    forgetStoredChatsExcept,
    localStoreUser,
    markStoredChatOpened,
    openLocalStore,
    readPreference,
    readStoredDesk,
    readStoredMessages,
    slackOrderOf,
    storeDeskMessages,
    storeMessages,
    storeNewestDeskMessages,
    storeNewestMessages,
    writePreference,
} from "./localStore"
import { checkForUpdatesNow } from "../desktop/updates"
import { isWindowFocused, showPopup, showUnreadCount } from "../desktop/desktop"
import { forwardToNotes } from "../desktop/notesView"
import { connectLive, liveState, type LiveConnection } from "../live/liveConnection"
import { keepEncrypted, readEncrypted } from "../session/localVault"
import { applySidebarTheme } from "../theme/themes"
import type { StaffCall } from "../api/calls"
import { nameChatsWith, receiveCallEvent, resetCalls, catchUpCalls } from "./calls"
import { callsEveryoneIn, mentionsIn, setPersonNamer, slackNodesText } from "./mrkdwn"
import { clearDrafts, heldReplies, loadDrafts } from "./drafts"
import { showNotice } from "./notice"
import { session } from "../session/session"
import { notificationTextOf, plainTextOf } from "./messageText"

export type ChatSection = "verbs" | "ops" | "desks" | "alerts"
export type Section = ChatSection | "home" | "activity" | "search" | "calls" | "notes" | "settings"

export const isChatSection = (section: Section): section is ChatSection => section === "verbs" || section === "ops" || section === "desks" || section === "alerts"
export type ChatTarget = { kind: "verba", ulid: string } | { kind: "slack", id: number }

export interface DirectRoute {
    sendsTo: "slack" | "aiku"
    channelId: number | null
    canSend: boolean
    blockedReason: string | null
    slackIds: Record<number, string>
    memberCount: number | null
    maxFileBytes: number | null
    channels: { id: string, label: string }[]
}

interface Typist {
    userId: number
    name: string
    until: number
}

const TYPING_SHOWN_MS = 6000
const TYPING_SENT_EVERY_MS = 4000
const PRESENCE_EVERY_MS = 60000
const ONLINE_WINDOW_SECONDS = 15 * 60
const MAX_PAGES_WHEN_JUMPING = 40

export const verba = reactive({
    myId: 0,
    settings: null as VerbaSettings | null,
    categories: [] as ChatCategory[],
    conversations: [] as Conversation[],
    avatars: {} as Record<string, Avatar | null>,
    desks: null as SlackDesks | null,
    coworkers: [] as Coworker[],
    section: "verbs" as Section,
    filter: "",
    active: null as ChatTarget | null,
    messages: {} as Record<string, Message[]>,
    hasOlder: {} as Record<string, boolean>,
    savedOnly: {} as Record<string, boolean>,
    slackMessages: {} as Record<number, SlackMessage[]>,
    slackCursor: {} as Record<number, string | null>,
    slackHeaders: {} as Record<number, SlackChannelHeader>,
    directRoutes: {} as Record<string, DirectRoute>,
    typing: {} as Record<string, Typist[]>,
    replyTo: null as Message | null,
    highlightedMessageId: null as number | null,
    highlightedSlackTs: null as string | null,
    slackReplyToOpen: null as { channelId: number, threadTs: string, ts: string } | null,
    activityUnread: 0,
    missedCalls: 0,
    myStatusEmoji: null as string | null,
    myPresence: null as MyPresence | null,
    isStatusDialogOpen: false,
    hasLoadedConversations: false,
    chatsLoading: {} as Record<string, number>,
    unreachableChats: {} as Record<string, boolean>,
    failedChats: {} as Record<string, string>,
    fetchingNewer: {} as Record<string, number>,
    loadError: null as string | null,
})

const INITIAL_STATE = JSON.stringify(verba)
let sessionRun = 0
let hasBeenConnected = false
const loadingChats = new Set<string>()
const earlyMessages: Record<string, Message[]> = {}
const removedIds: Record<string, Set<number>> = {}
const loadingDesks = new Set<number>()
const desksMissedWhileLoading = new Set<number>()
export const SAVED_DESK_CURSOR = "saved"
const pairedDeskLoads = new Map<number, Promise<void>>()
const deskReachesBackTo: Record<number, number> = {}
const removedSlackMessages = new Set<string>()
const savedOlderMessages = new WeakMap<Message[], Message[]>()
const savedCopyIds = new Map<string, Set<number>>()

watch(() => verba.settings?.timezone, useAccountZone, { immediate: true })

watch(() => verba.settings, (settings) => {
    if (settings && verba.myId) {
        void keepEncrypted("settings", settings).catch(() => undefined)
    }
})

let live: LiveConnection | null = null
let conversationReloadTimer: ReturnType<typeof setTimeout> | undefined
let deskReloadTimer: ReturnType<typeof setTimeout> | undefined
let presenceTimer: ReturnType<typeof setInterval> | undefined
let callCheckTimer: ReturnType<typeof setInterval> | undefined

const CALL_CHECK_EVERY_MS = 4000

let isCheckingCalls = false

function checkCallsWhileOffline() {
    if (liveState.value === "connected" || !verba.myId || isCheckingCalls) {
        return
    }
    isCheckingCalls = true
    void catchUpCalls().finally(() => (isCheckingCalls = false))
}
let lastTypingSentAt = 0

export const activeConversation = computed(() => {
    const target = verba.active
    return target?.kind === "verba" ? verba.conversations.find((conversation) => conversation.ulid === target.ulid) ?? null : null
})

export const allDesks = computed<SlackDesk[]>(() => {
    const desks = verba.desks
    if (!desks) {
        return []
    }
    const byId = new Map<number, SlackDesk>()
    ;[...desks.slack_channels, ...desks.slack_private_channels, ...desks.slack_direct_channels].forEach((desk) => byId.set(desk.id, desk))
    return [...byId.values()]
})

export const listedDesks = computed<SlackDesk[]>(() => {
    const open = new Set(allDesks.value.map((desk) => desk.id))
    return (verba.desks?.slack_listed_channels ?? []).filter((desk) => !open.has(desk.id) && !desk.is_archived)
})

export async function askToJoinDesk(desk: SlackDesk) {
    await askToJoinSlackChannel(desk.id)
    desk.requested = true
}

export const directDeskIds = computed(() => new Set((verba.desks?.slack_direct_channels ?? []).map((desk) => desk.id)))

export const activeDesk = computed(() => {
    const target = verba.active
    return target?.kind === "slack" ? allDesks.value.find((desk) => desk.id === target.id) ?? null : null
})

export const isNamedDesk = (conversation: Conversation) => conversation.type === "group" && !conversation.context_type && !conversation.is_alerts_feed && (!!conversation.team || !!conversation.name?.trim())

export const sectionOfConversation = (conversation: Conversation): ChatSection => (conversation.is_alerts_feed ? "alerts" : isOpsConversation(conversation) ? "ops" : isNamedDesk(conversation) ? "desks" : "verbs")

export const countsEveryMessage = (conversation: Conversation) => !conversation.context_type && !conversation.is_alerts_feed && !conversation.team && !isNamedDesk(conversation)

export function badgeOf(conversation: Conversation): number {
    if (conversation.is_muted || conversation.my_left_at || !conversation.unread_count) {
        return 0
    }
    return conversation.badge_count ?? (countsEveryMessage(conversation) ? conversation.unread_count : Number(conversation.has_mention))
}

const conversationByDesk = computed(() => new Map(verba.conversations.flatMap((conversation) => {
    const desk = directDeskOf(conversation)
    return desk ? [[desk.id, conversation] as const] : []
})))

const mutedDeskIds = computed(() => new Set(verba.settings?.muted_desks ?? []))

export const isDeskMuted = (desk: SlackDesk) => conversationByDesk.value.get(desk.id)?.is_muted ?? (!!desk.is_muted || mutedDeskIds.value.has(desk.id))

export const isQuietDesk = (desk: SlackDesk) => desk.is_joined === false && desk.unread_mentions === 0 && !isStarred({ kind: "slack", id: desk.id })

export const badgeOfDesk = (desk: SlackDesk) => (isDeskMuted(desk) || isQuietDesk(desk) ? 0 : directDeskIds.value.has(desk.id) ? desk.unread_count : desk.unread_mentions)

function clearUnread(conversation: Conversation) {
    conversation.unread_count = 0
    conversation.has_mention = false
    conversation.badge_count = 0
}

export const totalUnread = computed(() =>
    verba.conversations.reduce((total, conversation) => total + badgeOf(conversation), 0) + allDesks.value.reduce((total, desk) => total + badgeOfDesk(desk), 0),
)

watch(totalUnread, (count) => void showUnreadCount(count), { immediate: true })

export function coworkerById(userId: number | null | undefined): Coworker | undefined {
    return userId ? verba.coworkers.find((coworker) => coworker.id === userId) : undefined
}

export function avatarUrlOf(userId: number | null | undefined): string | null {
    if (!userId) {
        return null
    }
    const avatar = coworkerById(userId)?.avatar
        ?? verba.avatars[String(userId)]
        ?? verba.conversations.flatMap((conversation) => conversation.participants).find((participant) => participant.id === userId)?.avatar
    const url = avatar?.original_2x ?? avatar?.original ?? null
    if (userId === verba.myId) {
        return url ?? localStorage.getItem(MY_AVATAR_KEY)
    }
    return url
}

const MY_AVATAR_KEY = "verba.my-avatar"

watch(() => (verba.myId ? coworkerById(verba.myId)?.avatar ?? verba.avatars[String(verba.myId)] ?? verba.conversations.flatMap((conversation) => conversation.participants).find((participant) => participant.id === verba.myId)?.avatar : null), (avatar) => {
    const url = avatar?.original_2x ?? avatar?.original
    if (url) {
        localStorage.setItem(MY_AVATAR_KEY, url)
    }
})

export function isOnline(userId: number | null | undefined): boolean {
    const coworker = coworkerById(userId)
    return !!coworker && isCoworkerOnline(coworker)
}

export function isQuiet(userId: number | null | undefined, now = Date.now()): boolean {
    const until = userId === verba.myId ? null : coworkerById(userId)?.quiet_until
    return userId === verba.myId ? isKeepingQuiet() : !!until && new Date(until).getTime() > now
}

export const presenceClass = (userId: number | null | undefined) => ({ online: isOnline(userId), quiet: isQuiet(userId) })

export function isCoworkerOnline(coworker: Coworker, now = Date.now()): boolean {
    return !!coworker.slack_active || (!!coworker.last_active_at && now / 1000 - coworker.last_active_at < ONLINE_WINDOW_SECONDS)
}

export function nicknameOf(userId: number, fallback: string): string {
    return verba.settings?.nicknames?.[String(userId)] || fallback
}

export function personName(userId: number | string | null | undefined, name: string): string {
    const id = Number(userId)
    return Number.isInteger(id) && id > 0 ? nicknameOf(id, name) : name
}

setPersonNamer(personName)

export function otherParticipant(conversation: Conversation) {
    return conversation.participants.find((participant) => participant.id !== verba.myId)
}

export function directDeskOf(conversation: Conversation | null | undefined): SlackDesk | undefined {
    if (!conversation || conversation.type !== "dm" || conversation.team || conversation.is_alerts_feed) {
        return undefined
    }
    const other = otherParticipant(conversation)
    return other ? (verba.desks?.slack_direct_channels ?? []).find((desk) => desk.other_user_id === other.id) : undefined
}

export function sharesSlack(conversation: Conversation | null | undefined): boolean {
    return !!conversation && (conversation.type === "dm" || !!conversation.slack_attached) && !conversation.context_type && !conversation.my_left_at && !conversation.is_alerts_feed
}

export function slackChannelOf(conversation: Conversation | null | undefined): number | undefined {
    if (!conversation) {
        return undefined
    }
    return verba.directRoutes[conversation.ulid]?.channelId ?? directDeskOf(conversation)?.id
}

function slackHalfOf(conversation: Conversation | null | undefined): SlackDesk | undefined {
    const channelId = slackChannelOf(conversation)
    return channelId === undefined ? undefined : allDesks.value.find((desk) => desk.id === channelId)
}

export function goesToSlack(conversation: Conversation | null | undefined): boolean {
    return sharesSlack(conversation) && verba.directRoutes[conversation!.ulid]?.sendsTo === "slack"
}

function keepDirectRoute(ulid: string, page: DirectRoutePage): DirectRoute {
    const write = page.channel?.write
    const route: DirectRoute = {
        sendsTo: page.sends_to,
        channelId: page.channel?.id ?? null,
        canSend: !!write?.allowed && (!write.reason || !!write.stand_in),
        blockedReason: write?.reason ?? null,
        memberCount: write?.member_count ?? null,
        maxFileBytes: write?.max_file_bytes ? Math.max(write.max_file_bytes, write.max_large_file_bytes ?? 0) : null,
        slackIds: Object.fromEntries((write?.people ?? []).filter((person) => person.user_id).map((person) => [person.user_id, person.id])),
        channels: write?.channels ?? [],
    }
    verba.directRoutes[ulid] = route
    return route
}

const refreshDirectRoute = async (ulid: string) => keepDirectRoute(ulid, await loadDirectRoutePage(ulid))

export async function slackChannelForSending(ulid: string): Promise<number | null> {
    if (!sharesSlack(findConversation(ulid))) {
        return null
    }
    let route = verba.directRoutes[ulid] ?? await refreshDirectRoute(ulid)
    if (route.sendsTo === "aiku") {
        return null
    }
    if (route.channelId === null) {
        route = keepDirectRoute(ulid, await openSlackDirect(ulid))
    }
    if (route.channelId !== null && !route.canSend) {
        route = await refreshDirectRoute(ulid)
    }
    if (route.sendsTo !== "slack" || route.channelId === null || !route.canSend) {
        throw new UserFacingError(route.blockedReason ?? t("Slack could not open this conversation. Try again in a moment."))
    }
    return route.channelId
}

const CHANNEL_TOKEN = new RegExp(`${MENTION_MARK}#([A-Z0-9]+)${MENTION_MARK}`, "g")

export const withChannelNames = (text: string, channels: { id: string, label: string }[] = []) => text.replace(CHANNEL_TOKEN, (_token, id: string) => `#${channels.find((channel) => channel.id === id)?.label ?? allDesks.value.find((desk) => desk.slack_id === id)?.name ?? id}`)

export function slackTextOf(ulid: string, text: string): string {
    const slackIds = verba.directRoutes[ulid]?.slackIds ?? {}
    return text
        .replace(/<@(\d{1,10})>/g, (_token, id: string) => {
            const slackId = slackIds[Number(id)]
            if (slackId) {
                return `${MENTION_MARK}@${slackId}${MENTION_MARK}`
            }
            const person = coworkerById(Number(id)) ?? findConversation(ulid)?.participants.find((participant) => participant.id === Number(id))
            return person ? `@${person.name}` : ""
        })
        .replace(/<@(here|channel)>/g, (_token, code: string) => `${MENTION_MARK}!${code}${MENTION_MARK}`)
        .replace(/\[([^[\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/g, "$1 ($2)")
}

export function verbaDmForDesk(channelId: number): Conversation | undefined {
    const desk = (verba.desks?.slack_direct_channels ?? []).find((candidate) => candidate.id === channelId)
    if (!desk?.other_user_id) {
        return undefined
    }
    return verba.conversations.find((conversation) => directDeskOf(conversation)?.id === channelId)
}

nameChatsWith((conversationUlid) => {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === conversationUlid)
    if (!conversation) {
        return null
    }
    const other = conversation.type === "dm" && !conversation.team ? otherParticipant(conversation) : undefined
    return { name: conversationTitle(conversation), userId: other?.id ?? null }
})

export function conversationTitle(conversation: Conversation): string {
    if (conversation.context_label) {
        return conversation.context_label
    }
    if (conversation.name) {
        return conversation.name
    }
    const others = conversation.participants.filter((participant) => participant.id !== verba.myId)
    return others.map((participant) => nicknameOf(participant.id, participant.name)).join(", ") || t("Just you")
}

export function deskTitle(desk: SlackDesk): string {
    if (desk.is_notes) {
        return t("Personal notes")
    }
    if (directDeskIds.value.has(desk.id)) {
        const coworker = coworkerById(desk.other_user_id)
        return coworker ? nicknameOf(coworker.id, coworker.name) : desk.name || "Verbs"
    }
    return desk.name || "channel"
}

export const isOpsConversation = (conversation: Conversation) => !!conversation.context_type

export const isAikuDesk = (conversation: Conversation) => conversation.members_can_invite !== undefined && conversation.members_can_invite !== null

export const starKeyOf = (target: ChatTarget) => (target.kind === "verba" ? `dm-${target.ulid}` : `slack-${target.id}`)

export const isStarred = (target: ChatTarget) => !!verba.settings?.starred?.includes(starKeyOf(target))

export const isSameTarget = (first: ChatTarget | null, second: ChatTarget | null) =>
    !!first && !!second && first.kind === second.kind && (first.kind === "verba" ? first.ulid === (second as { ulid: string }).ulid : first.id === (second as { id: number }).id)

function sortNewestFirst() {
    verba.conversations.sort((first, second) => (second.last_message_at ?? "").localeCompare(first.last_message_at ?? ""))
}

const LISTED_CHATS_LIMIT = 100

function forgetChatsNotIn(listed: Conversation[]) {
    if (!Array.isArray(listed)) {
        return
    }
    const left = new Set(listed.filter((conversation) => conversation.my_left_at).map((conversation) => conversation.ulid))
    const mine = new Set(listed.map((conversation) => conversation.ulid).filter((ulid) => !left.has(ulid)))
    const times = listed.map((conversation) => Date.parse(conversation.last_message_at ?? "")).filter((time) => time > 0)
    const isCutShort = listed.length >= LISTED_CHATS_LIMIT
    void forgetStoredChatsExcept((chat) => !left.has(chat))
    void forgetStoredChatsExcept((chat) => channelIdOf(chat) !== null || mine.has(chat), isCutShort ? Math.min(...times) : null)
}

function forgetDesksNotIn(desks: SlackDesks) {
    const lists = [desks.slack_channels, desks.slack_private_channels, desks.slack_direct_channels]
    if (!lists.every(Array.isArray)) {
        return
    }
    const readable = new Set(lists.flat().map((desk) => desk.id))
    void forgetStoredChatsExcept((chat) => {
        const channelId = channelIdOf(chat)
        return channelId === null || readable.has(channelId)
    })
}

async function reloadConversations() {
    const run = sessionRun
    const list = await loadConversations()
    if (run !== sessionRun) {
        return
    }
    verba.conversations = list.data
    verba.avatars = list.avatars ?? {}
    verba.hasLoadedConversations = true
    verba.loadError = null
    sortNewestFirst()
    forgetChatsNotIn(list.data)
    await keepEncrypted("conversations", { data: verba.conversations, avatars: verba.avatars })
}

const whileSignedIn = <T>(load: Promise<T>, use: (value: T) => void) => {
    const run = sessionRun
    return load.then((value) => {
        if (run === sessionRun) {
            use(value)
        }
    })
}

async function reloadDesks() {
    const run = sessionRun
    const desks = await loadSlackDesks()
    if (run !== sessionRun) {
        return
    }
    verba.desks = desks
    ;[verba.desks.slack_live_channel, ...verba.desks.slack_live_team_channels].filter((channel): channel is string => !!channel).forEach((channel) => live?.listen(channel))
    forgetDesksNotIn(desks)
    await keepEncrypted("desks", desks)
}

export async function reloadCoworkers() {
    const changesAtStart = myPresenceChanges
    await whileSignedIn(loadCoworkers(), ({ data, me }) => {
        verba.coworkers = data
        rememberUnlessChangedSince(changesAtStart, me)
    })
}

let myPresenceChanges = 0

export function rememberMyPresence(presence: MyPresence) {
    myPresenceChanges++
    verba.myPresence = presence
    verba.myStatusEmoji = presence.staff_status?.emoji ?? null
}

function rememberUnlessChangedSince(changesAtStart: number, presence: MyPresence) {
    if (changesAtStart === myPresenceChanges) {
        rememberMyPresence(presence)
    }
}

export async function reloadMyPresence() {
    const changesAtStart = myPresenceChanges
    await whileSignedIn(loadMyPresence(), (presence) => rememberUnlessChangedSince(changesAtStart, presence))
}

export const isStillAhead = (iso: string | null | undefined) => !!iso && new Date(iso).getTime() > Date.now()

export function myLiveStatus() {
    const status = verba.myPresence?.staff_status
    return status && (!status.until || isStillAhead(status.until)) ? status : null
}

function dropEndedStatus() {
    if (verba.myPresence?.staff_status && !myLiveStatus()) {
        rememberMyPresence({ ...verba.myPresence, staff_status: null })
    }
}

export const isDoNotDisturb = computed(() => !!verba.myPresence?.focus_until && new Date(verba.myPresence.focus_until).getTime() > Date.now())

export function isKeepingQuiet(now = new Date()): boolean {
    if (verba.myPresence?.focus_until && new Date(verba.myPresence.focus_until) > now) {
        return true
    }
    const { from, to } = verba.myPresence?.quiet_hours ?? {}
    if (!from || !to || from === to) {
        return false
    }
    const clock = accountClock(now)
    return from < to ? clock >= from && clock < to : clock >= from || clock < to
}

const wantsPopup = (kind: "direct" | "group" | "mention") => !isKeepingQuiet() && verba.settings?.chat_push?.[kind] !== false

export async function saveMyPresence(changes: Parameters<typeof updatePresence>[0]) {
    rememberMyPresence(await updatePresence(changes))
}

export async function refreshActivityUnread() {
    await whileSignedIn(loadActivityUnread(), (counts) => {
        verba.activityUnread = counts.unread
        verba.missedCalls = counts.missed_calls
    })
}

let activityRefreshTimer: ReturnType<typeof setTimeout> | undefined

function refreshActivityUnreadSoon() {
    clearTimeout(activityRefreshTimer)
    activityRefreshTimer = setTimeout(() => void refreshActivityUnread().catch(() => undefined), 500)
}

let isRefreshingPeriodically = false

async function refreshPeriodically() {
    if (isRefreshingPeriodically) {
        return
    }
    isRefreshingPeriodically = true
    try {
        await refreshPeriodicallyNow()
    } finally {
        isRefreshingPeriodically = false
    }
}

async function refreshPeriodicallyNow() {
    dropEndedStatus()
    const isLive = liveState.value === "connected"
    await Promise.all([reloadCoworkers(), refreshActivityUnread(), ...(isLive ? [] : [reloadConversations(), reloadDesks(), catchUpActiveChat()])])
}

const STORE_AFTER_MS = 600
const MESSAGES_PER_PAGE = 50
const storeTimers = new Map<string, ReturnType<typeof setTimeout>>()

const mayKeepChat = (ulid: string) => verba.conversations.some((conversation) => conversation.ulid === ulid && !conversation.my_left_at)

const mayKeepDesk = (channelId: number) => allDesks.value.some((desk) => desk.id === channelId)

function storeDeskSoon(channelId: number) {
    const key = deskKeyOf(channelId)
    clearTimeout(storeTimers.get(key))
    storeTimers.set(key, setTimeout(() => {
        storeTimers.delete(key)
        const reachesBackTo = deskReachesBackTo[channelId]
        if (reachesBackTo === undefined || verba.slackCursor[channelId] === SAVED_DESK_CURSOR || !verba.slackMessages[channelId] || !mayKeepDesk(channelId)) {
            return
        }
        const loaded = verba.slackMessages[channelId].filter((message) => slackOrderOf(message.ts) >= reachesBackTo)
        void storeDeskMessages(channelId, loaded, { forgetBetween: [reachesBackTo, Number.MAX_SAFE_INTEGER] })
    }, STORE_AFTER_MS))
}

function chatIsCaughtUp(ulid: string) {
    savedCopyIds.delete(ulid)
    delete verba.savedOnly[ulid]
}

function storeChatSoon(ulid: string) {
    clearTimeout(storeTimers.get(ulid))
    storeTimers.set(ulid, setTimeout(() => {
        storeTimers.delete(ulid)
        if (savedCopyIds.has(ulid)) {
            return
        }
        const loaded = (verba.messages[ulid] ?? []).filter((message) => message.id > 0 && !message.local_state)
        if (!loaded.length || !mayKeepChat(ulid)) {
            return
        }
        const ids = loaded.map((message) => message.id)
        void storeMessages(ulid, loaded, { forgetBetween: [Math.min(...ids), Math.max(...ids)] })
    }, STORE_AFTER_MS))
}

function dropMissingFromPage(ulid: string, page: Message[]) {
    const loaded = verba.messages[ulid]
    const pageIds = page.map((message) => message.id).filter((id) => id > 0)
    if (!loaded || !pageIds.length) {
        return
    }
    const from = Math.min(...pageIds)
    const to = Math.max(...pageIds)
    const present = new Set(pageIds)
    const kept = loaded.filter((message) => message.id < from || message.id > to || message.id < 0 || present.has(message.id))
    if (kept.length < loaded.length) {
        verba.messages[ulid] = kept
    }
}

async function whileFetchingNewer<T>(ulid: string, work: () => Promise<T>): Promise<T> {
    verba.fetchingNewer[ulid] = (verba.fetchingNewer[ulid] ?? 0) + 1
    try {
        return await work()
    } finally {
        const left = (verba.fetchingNewer[ulid] ?? 1) - 1
        if (left > 0) {
            verba.fetchingNewer[ulid] = left
        } else {
            delete verba.fetchingNewer[ulid]
        }
    }
}

const isRefused = (error: unknown) => error instanceof ApiError && [403, 404].includes(error.status) && "message" in error.body

const lostChatText = () => t("This chat could not be opened. It may have been archived, or you are no longer in it.")

async function unlessRefused<T>(target: ChatTarget, request: Promise<T>): Promise<T> {
    const run = sessionRun
    try {
        return await request
    } catch (error) {
        if (run === sessionRun && isRefused(error)) {
            forgetRefusedChat(target)
        }
        throw error
    }
}

function forgetRefusedChat(target: ChatTarget) {
    const key = target.kind === "verba" ? target.ulid : deskKeyOf(target.id)
    clearTimeout(storeTimers.get(key))
    storeTimers.delete(key)
    readyChats.delete(key)
    delete verba.savedOnly[key]
    if (target.kind === "verba") {
        savedCopyIds.delete(target.ulid)
        delete verba.messages[target.ulid]
        delete verba.hasOlder[target.ulid]
        reloadConversationsSoon()
    } else {
        delete verba.slackMessages[target.id]
        delete verba.slackCursor[target.id]
        delete deskReachesBackTo[target.id]
        reloadDesksSoon()
    }
    void forgetStoredChatsExcept((chat) => chat !== key)
    if (isSameTarget(verba.active, target)) {
        verba.active = null
        showNotice(lostChatText(), true)
    }
}

async function catchUpSavedChat(ulid: string) {
    return whileFetchingNewer(ulid, () => catchUpSavedChatNow(ulid))
}

async function catchUpSavedChatNow(ulid: string) {
    const run = sessionRun
    const shownBefore = new Set((verba.messages[ulid] ?? []).map((message) => message.id))
    try {
        const page = await unlessRefused({ kind: "verba", ulid }, loadMessages(ulid, { marksRead: isReading({ kind: "verba", ulid }) }))
        if (run !== sessionRun) {
            return
        }
        const savedIds = savedCopyIds.get(ulid)
        if (savedIds) {
            replaceSavedMessages(ulid, page, savedIds, shownBefore)
        } else if (verba.messages[ulid]) {
            page.forEach(mergeMessage)
        }
        chatIsCaughtUp(ulid)
        if (isReading({ kind: "verba", ulid })) {
            markVisibleChatRead()
        }
    } catch (error) {
        if (run === sessionRun && !isRefused(error) && savedCopyIds.has(ulid)) {
            verba.savedOnly[ulid] = true
        }
    }
}

function replaceSavedMessages(ulid: string, page: Message[], savedIds: Set<number>, shownBefore: Set<number>) {
    const shown = verba.messages[ulid]
    if (!shown) {
        return
    }
    const pageIds = new Set(page.map((message) => message.id))
    const oldest = Math.min(...pageIds)
    const arrivedMeanwhile = shown.filter((message) => message.id < 0 || (message.id > oldest && !shownBefore.has(message.id) && !pageIds.has(message.id)))
    const isWholeChat = page.length < MESSAGES_PER_PAGE
    const isJoined = shown.some((message) => savedIds.has(message.id) && pageIds.has(message.id))
    const savedOlder = isJoined && !isWholeChat ? shown.filter((message) => savedIds.has(message.id) && message.id < oldest) : []
    verba.messages[ulid] = withoutRemoved(ulid, [...page, ...arrivedMeanwhile]).sort(byIdWithLocalLast)
    savedOlderMessages.set(toRaw(verba.messages[ulid]), savedOlder)
    verba.hasOlder[ulid] = !isWholeChat
    if (mayKeepChat(ulid)) {
        void storeNewestMessages(ulid, verba.messages[ulid], isWholeChat)
    }
}

async function refreshNewestVerbaPage(ulid: string) {
    if (!verba.messages[ulid]) {
        return
    }
    if (savedCopyIds.has(ulid)) {
        await catchUpSavedChat(ulid)
        return
    }
    await whileFetchingNewer(ulid, () => refreshNewestVerbaPageNow(ulid))
}

async function refreshNewestVerbaPageNow(ulid: string) {
    const run = sessionRun
    const newestBefore = Math.max(0, ...(verba.messages[ulid] ?? []).map((message) => message.id))
    const page = (await unlessRefused({ kind: "verba", ulid }, loadMessages(ulid, { marksRead: isReading({ kind: "verba", ulid }) }))).sort((first, second) => first.id - second.id)
    const loaded = verba.messages[ulid]
    if (!loaded || run !== sessionRun) {
        return
    }
    const connects = page.length < MESSAGES_PER_PAGE || page.some((message) => message.id <= newestBefore)
    if (!connects) {
        const newestInPage = page[page.length - 1].id
        verba.messages[ulid] = withoutRemoved(ulid, [...page, ...loaded.filter((message) => message.id < 0 || message.id > newestInPage)]).sort(byIdWithLocalLast)
        verba.hasOlder[ulid] = true
        if (mayKeepChat(ulid)) {
            void storeMessages(ulid, verba.messages[ulid], { forgetAll: true })
        }
        return
    }
    page.forEach(mergeMessage)
    dropMissingFromPage(ulid, page)
    storeChatSoon(ulid)
}

async function catchUpActiveChat() {
    const target = verba.active
    if (target?.kind === "verba") {
        const pairedChannelId = slackChannelOf(verba.conversations.find((conversation) => conversation.ulid === target.ulid))
        if (pairedChannelId && verba.slackMessages[pairedChannelId]) {
            void refreshNewestSlackPage(pairedChannelId).catch(() => undefined)
        }
        if (verba.savedOnly[target.ulid]) {
            await catchUpSavedChat(target.ulid)
        } else {
            await refreshNewestVerbaPage(target.ulid)
        }
    } else if (target?.kind === "slack") {
        await refreshNewestSlackPage(target.id)
    }
}

function forgetMessagesOutsideActiveChat() {
    readyRun++
    readyChats.clear()
    const active = verba.active
    Object.keys(verba.messages).filter((ulid) => !(active?.kind === "verba" && active.ulid === ulid)).forEach((ulid) => {
        chatIsCaughtUp(ulid)
        delete verba.messages[ulid]
    })
    const pairedDeskId = active?.kind === "verba" ? slackChannelOf(verba.conversations.find((conversation) => conversation.ulid === active.ulid)) : undefined
    Object.keys(verba.slackMessages).map(Number).filter((channelId) => !(active?.kind === "slack" && active.id === channelId) && channelId !== pairedDeskId).forEach((channelId) => delete verba.slackMessages[channelId])
}

watch(liveState, (state) => {
    if (state === "connected") {
        forwardToNotes({ resync: true })
    }
})

watch(liveState, (state, previous) => {
    if (state !== "connected" || !verba.myId) {
        return
    }
    if (hasBeenConnected && previous !== "connected") {
        forgetMessagesOutsideActiveChat()
        void Promise.all([
            reloadConversations().catch(() => reloadConversationsSoon()),
            reloadDesksOnce().then(markShownChatReadUnlessKept).catch(() => reloadDesksSoon()),
        ]).then(() => fetchRecentChatsSoon(FETCH_RECENT_AFTER_MS + Math.random() * SPREAD_RECONNECTS_MS))
        void catchUpActiveChat().catch(() => undefined)
        void catchUpCalls()
        void markMessagesDelivered().catch(() => undefined)
    }
    hasBeenConnected = true
})

watch(liveState, (state) => {
    const target = verba.active
    if (state === "connected" && target?.kind === "verba" && verba.savedOnly[target.ulid]) {
        void catchUpSavedChat(target.ulid)
    }
    if (state === "connected" && target?.kind === "verba" && !verba.messages[target.ulid]) {
        void loadFirstPage(target.ulid).catch(() => undefined)
    }
    const deskId = target?.kind === "slack" ? target.id : slackChannelOf(activeConversation.value)
    if (state === "connected" && deskId && verba.savedOnly[deskKeyOf(deskId)]) {
        void refreshNewestSlackPage(deskId).catch(() => undefined)
    }
})

const RECENT_CHATS = 20
const FETCHED_AT_ONCE = 2
const FETCH_RECENT_AFTER_MS = 3000
const FETCH_AGAIN_AFTER_MS = 5000
const SPREAD_RECONNECTS_MS = 5000
const RETRY_RECENT_AFTER_MS = [30_000, 60_000, 120_000, 300_000]
const readyChats = new Map<string, number>()
const changedWhileFetching = new Set<string>()
let readyRun = 0
let recentChatsTimer: ReturnType<typeof setTimeout> | undefined

function keepReady(chat: string, order: number, store: (options: { onlyIfStored: boolean }) => Promise<void>) {
    changedWhileFetching.add(chat)
    void store({ onlyIfStored: order < (readyChats.get(chat) ?? Infinity) })
}

function fetchReadyChatSoon(chat: string) {
    clearTimeout(storeTimers.get(chat))
    storeTimers.set(chat, setTimeout(() => {
        storeTimers.delete(chat)
        void fetchReadyChat(chat).catch((error) => {
            readyChats.delete(chat)
            if (!isRefused(error) && recentChatsTimer === undefined) {
                fetchRecentChatsSoon(RETRY_RECENT_AFTER_MS[0], 1)
            }
        })
    }, FETCH_AGAIN_AFTER_MS))
}

function fetchRecentChatsSoon(afterMs = FETCH_RECENT_AFTER_MS, attempt = 0) {
    clearTimeout(recentChatsTimer)
    recentChatsTimer = setTimeout(() => {
        recentChatsTimer = undefined
        void fetchRecentChats(attempt)
    }, afterMs)
}

const isDeskKeptReady = (desk: Parameters<typeof isQuietDesk>[0]) => !desk.is_archived && !desk.is_closed && (desk.in_list !== false || ((desk.unread_count > 0 || desk.unread_mentions > 0) && !isQuietDesk(desk)))

async function fetchRecentChats(attempt: number) {
    const session = sessionRun
    const run = readyRun
    if (!localStoreUser()) {
        return
    }
    const waiting = [
        ...verba.conversations.filter((conversation) => !conversation.my_left_at).map((conversation) => ({ chat: conversation.ulid, at: Date.parse(conversation.last_message_at ?? "") || 0 })),
        ...allDesks.value.filter(isDeskKeptReady).map((desk) => ({ chat: deskKeyOf(desk.id), at: Date.parse(desk.last_message_at ?? "") || 0 })),
    ].filter(({ at }) => at > 0).sort((first, second) => second.at - first.at).slice(0, RECENT_CHATS).filter(({ chat }) => !readyChats.has(chat))
    let hasFailed = false
    const isCurrentRun = () => session === sessionRun && run === readyRun
    const fetchNext = async (): Promise<void> => {
        const next = waiting.shift()
        if (!next || !isCurrentRun()) {
            return
        }
        try {
            await fetchReadyChat(next.chat)
        } catch (error) {
            if (!isRefused(error)) {
                hasFailed = true
            }
            if (!(error instanceof ApiError)) {
                waiting.length = 0
            }
        }
        return fetchNext()
    }
    await Promise.all(Array.from({ length: FETCHED_AT_ONCE }, fetchNext))
    const retryAfterMs = RETRY_RECENT_AFTER_MS[attempt]
    if (hasFailed && isCurrentRun() && retryAfterMs) {
        fetchRecentChatsSoon(retryAfterMs, attempt + 1)
    }
}

const isChatLoaded = (chat: string) => {
    const channelId = channelIdOf(chat)
    return channelId === null ? !!verba.messages[chat] : !!verba.slackMessages[channelId]
}

async function fetchReadyChat(chat: string) {
    if (isChatLoaded(chat)) {
        return
    }
    const session = sessionRun
    const run = readyRun
    const channelId = channelIdOf(chat)
    changedWhileFetching.delete(chat)
    const isStillWanted = () => {
        if (session !== sessionRun || run !== readyRun || isChatLoaded(chat)) {
            return false
        }
        if (changedWhileFetching.has(chat)) {
            fetchReadyChatSoon(chat)
            return false
        }
        return true
    }
    if (channelId === null) {
        const page = await unlessRefused({ kind: "verba", ulid: chat }, loadMessages(chat, { marksRead: false }))
        if (isStillWanted() && mayKeepChat(chat)) {
            readyChats.set(chat, page.length ? Math.min(...page.map((message) => message.id)) : 0)
            await storeNewestMessages(chat, withoutRemoved(chat, page), page.length < MESSAGES_PER_PAGE)
        }
        return
    }
    const page = await unlessRefused({ kind: "slack", id: channelId }, loadSlackMessages(channelId))
    if (isStillWanted() && mayKeepDesk(channelId)) {
        readyChats.set(chat, page.data.length ? Math.min(...page.data.map((message) => slackOrderOf(message.ts))) : 0)
        await storeNewestDeskMessages(channelId, withoutRemovedSlack(channelId, page.data), !page.next_cursor)
    }
}

const isChatVisible = () => isWindowFocused.value && document.visibilityState === "visible" && isChatSection(verba.section)

function markVisibleChatRead() {
    const target = verba.active
    if (!target || !verba.myId || !isChatVisible() || (target.kind === "verba" ? savedCopyIds.has(target.ulid) : verba.savedOnly[deskKeyOf(target.id)])) {
        return
    }
    if (target.kind === "verba") {
        const conversation = verba.conversations.find((candidate) => candidate.ulid === target.ulid)
        const desk = slackHalfOf(conversation)
        if (conversation && (conversation.unread_count > 0 || conversation.has_mention || (desk?.unread_count ?? 0) > 0 || (desk?.unread_mentions ?? 0) > 0)) {
            markTargetRead(target)
        }
    } else {
        const desk = allDesks.value.find((candidate) => candidate.id === target.id)
        if (desk && (desk.unread_count > 0 || desk.unread_mentions > 0)) {
            markTargetRead(target)
        }
    }
}

function markShownChatReadUnlessKept() {
    if (verba.active && isReading(verba.active)) {
        markVisibleChatRead()
    }
}

watch(isWindowFocused, (focused) => {
    if (!focused || !verba.myId) {
        return
    }
    markVisibleChatRead()
    if (verba.settings?.join?.dm || verba.settings?.join?.ops) {
        void refreshJoin().catch(() => undefined)
    }
    if (liveState.value !== "connected") {
        void catchUpActiveChat().catch(() => undefined)
    }
})

watch(() => verba.section, () => markVisibleChatRead())

export function takeMembersChange(change: MembersChange) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === change.conversation_ulid)
    const isIn = change.participants.some((participant) => participant.id === verba.myId)
    if (!conversation) {
        if (isIn) {
            reloadConversationsSoon()
        }
        return
    }
    const wasIn = conversation.participants.some((participant) => participant.id === verba.myId)
    conversation.is_open = change.is_open
    conversation.participants = change.participants
    conversation.member_events = change.member_events
    if (change.members_can_invite !== undefined) {
        const isCreator = !!verba.myId && change.creator_id === verba.myId
        conversation.creator_id = change.creator_id ?? null
        conversation.members_can_invite = change.members_can_invite
        conversation.image = change.image ?? null
        conversation.can_manage = isIn && isCreator
        conversation.can_invite = isIn && change.members_can_invite !== null && (isCreator || !!change.members_can_invite)
    }
    if (wasIn && !isIn && !conversation.my_left_at) {
        conversation.my_left_at = new Date().toISOString()
        reloadConversationsSoon()
    } else if (isIn && conversation.my_left_at) {
        conversation.my_left_at = null
    }
}

export function takeDeskUpdate(updated: Conversation) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === updated.ulid)
    if (!conversation) {
        return
    }
    conversation.is_open = updated.is_open
    conversation.participants = updated.participants
    conversation.member_events = updated.member_events
    conversation.can_invite = updated.can_invite
    conversation.can_manage = updated.can_manage
    conversation.creator_id = updated.creator_id
    conversation.members_can_invite = updated.members_can_invite
    conversation.image = updated.image ?? null
}

function reloadConversationsSoon() {
    clearTimeout(conversationReloadTimer)
    conversationReloadTimer = setTimeout(() => void reloadConversations().catch(() => undefined), 400)
}

let desksReloading: Promise<void> | null = null

function reloadDesksOnce(): Promise<void> {
    desksReloading ??= reloadDesks().finally(() => (desksReloading = null))
    return desksReloading
}

function reloadDesksSoon() {
    clearTimeout(deskReloadTimer)
    deskReloadTimer = setTimeout(() => void reloadDesks().catch(() => undefined), 400)
}

const byIdWithLocalLast = (first: Message, second: Message) => {
    if (first.id < 0 && second.id < 0) return 0
    if (first.id < 0) return 1
    if (second.id < 0) return -1
    return first.id - second.id
}

function mergeMessage(incoming: Message) {
    if (removedIds[incoming.conversation_ulid]?.has(incoming.id)) {
        return
    }
    const message = withoutRemoved(incoming.conversation_ulid, [incoming])[0]
    const loaded = verba.messages[message.conversation_ulid]
    if (!loaded) {
        if (loadingChats.has(message.conversation_ulid)) {
            (earlyMessages[message.conversation_ulid] ??= []).push(message)
        }
        keepReady(message.conversation_ulid, message.id, (options) => storeMessages(message.conversation_ulid, [message], options))
        if (message.id > 0 && !readyChats.has(message.conversation_ulid)) {
            fetchReadyChatSoon(message.conversation_ulid)
        }
        return
    }
    const position = loaded.findIndex((existing) => existing.id === message.id)
    if (position >= 0) {
        loaded.splice(position, 1, message)
    } else {
        loaded.push(message)
        loaded.sort(byIdWithLocalLast)
    }
    if (message.id > 0) {
        if (savedCopyIds.has(message.conversation_ulid)) {
            void storeMessages(message.conversation_ulid, [message], { onlyIfStored: true })
        }
        storeChatSoon(message.conversation_ulid)
    }
}

function withoutMessage(messages: Message[], id: number) {
    return messages.filter((message) => message.id !== id).map((message) => (message.reply_to?.id === id ? { ...message, reply_to: null } : message))
}

function withoutRemoved(ulid: string, messages: Message[]) {
    return [...(removedIds[ulid] ?? [])].reduce(withoutMessage, messages)
}

async function forgetStoredMessage(ulid: string, id: number) {
    await storeMessages(ulid, [], { forgetBetween: [id, id] })
    const quoting = (await readStoredMessages(ulid)).filter((message) => message.reply_to?.id === id)
    if (quoting.length) {
        await storeMessages(ulid, withoutMessage(quoting, id))
    }
}

export function removeMessage(payload: Record<string, unknown>) {
    const ulid = typeof payload.conversation_ulid === "string" ? payload.conversation_ulid : ""
    const id = Number(payload.id)
    if (!ulid || !(id > 0)) {
        return
    }
    (removedIds[ulid] ??= new Set()).add(id)
    reloadConversationsSoon()
    if (verba.replyTo?.id === id) {
        verba.replyTo = null
    }
    if (earlyMessages[ulid]) {
        earlyMessages[ulid] = withoutMessage(earlyMessages[ulid], id)
    }
    changedWhileFetching.add(ulid)
    const loaded = verba.messages[ulid]
    if (!loaded) {
        void forgetStoredMessage(ulid, id)
        return
    }
    verba.messages[ulid] = withoutMessage(loaded, id)
    if (savedCopyIds.has(ulid)) {
        void forgetStoredMessage(ulid, id)
        return
    }
    void storeMessages(ulid, [], { forgetBetween: [id, id] })
    storeChatSoon(ulid)
}

const keptUnread = reactive(new Set<string>())
const keptUnreadKey = (target: ChatTarget) => (target.kind === "verba" ? `v:${target.ulid}` : `s:${target.id}`)
const isKeptUnread = (target: ChatTarget) => {
    if (keptUnread.has(keptUnreadKey(target))) {
        return true
    }
    const pairedDesk = target.kind === "verba" ? slackHalfOf(findConversation(target.ulid)) : undefined
    return !!pairedDesk && keptUnread.has(`s:${pairedDesk.id}`)
}
const isReading = (target: ChatTarget) => isChatVisible() && isSameTarget(verba.active, target) && !isKeptUnread(target)

export async function markConversationUnreadFrom(ulid: string, messageId: number | null = null): Promise<number> {
    const counts = await markConversationUnread(ulid, messageId)
    const conversation = findConversation(ulid)
    if (conversation) {
        conversation.unread_count = counts.unread_count
        conversation.has_mention = counts.has_mention
        conversation.badge_count = null
    }
    if (counts.unread_count > 0) {
        keptUnread.add(`v:${ulid}`)
    }
    refreshActivityUnreadSoon()
    return counts.unread_count
}

export async function markSlackUnreadFrom(channelId: number, ts: string | null = null): Promise<number> {
    const counts = await markSlackUnread(channelId, ts)
    const desk = allDesks.value.find((candidate) => candidate.id === channelId)
    if (desk) {
        desk.unread_count = counts.unread_count
        desk.unread_mentions = counts.unread_mentions
    }
    if (counts.unread_count > 0) {
        keptUnread.add(`s:${channelId}`)
    }
    refreshActivityUnreadSoon()
    return counts.unread_count
}

export async function markTargetUnread(target: ChatTarget) {
    if (target.kind === "slack") {
        await markSlackUnreadFrom(target.id)
        return
    }
    const conversation = findConversation(target.ulid)
    const pairedDesk = directDeskOf(conversation)
    const isSlackNewer = !!pairedDesk && (Date.parse(pairedDesk.last_message_at ?? "") || 0) > (Date.parse(conversation?.last_message_at ?? "") || 0)
    if (!isSlackNewer && (await markConversationUnreadFrom(target.ulid)) > 0) {
        return
    }
    if (pairedDesk) {
        await markSlackUnreadFrom(pairedDesk.id)
    }
}

function previewOf(message: Message): string {
    if (message.voice) {
        return t("Voice note")
    }
    if (message.gif_url) {
        return "GIF"
    }
    return (message.plain ?? plainTextOf(message.body)) || (message.attachments?.length || message.file || message.image ? t("Sent a file") : "")
}

function receiveMessage(message: Message) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === message.conversation_ulid)
    if (!conversation) {
        reloadConversationsSoon()
        return
    }
    mergeMessage(message)
    verba.typing[conversation.ulid] = (verba.typing[conversation.ulid] ?? []).filter((typist) => typist.userId !== message.user_id)
    conversation.last_message = previewOf(message)
    conversation.last_message_at = message.created_at ?? new Date().toISOString()
    conversation.last_message_user_id = message.user_id
    sortNewestFirst()

    if (message.user_id === verba.myId) {
        return
    }
    if (isReading({ kind: "verba", ulid: conversation.ulid })) {
        void markConversationRead(conversation.ulid).then(refreshActivityUnreadSoon).catch(() => undefined)
        return
    }
    if (message.call && (message.call as { outcome?: string }).outcome !== "missed") {
        return
    }
    const isMention = !!verba.myId && !!message.mentions?.includes(verba.myId)
    if (countsEveryMessage(conversation) || isMention) {
        conversation.badge_count = badgeOf(conversation) + 1
    }
    conversation.unread_count += 1
    if (isMention) {
        conversation.has_mention = true
    }
    const isWanted = (isMention && wantsPopup("mention")) || (!conversation.context_type && wantsPopup(conversation.type === "dm" ? "direct" : "group"))
    if (!conversation.is_muted && isWanted) {
        const sender = nicknameOf(message.user_id, message.user_name)
        const title = conversation.type === "dm" ? sender : t(":sender in :chat", { sender, chat: conversationTitle(conversation) })
        void showPopup(title, notificationTextOf(previewOf(message)) || t("New message"), { kind: "verba", ulid: conversation.ulid })
    }
}

function receiveTyping(payload: Record<string, unknown>) {
    const ulid = String(payload.conversation_ulid ?? "")
    const userId = Number(payload.user_id)
    if (!ulid || userId === verba.myId) {
        return
    }
    const until = Date.now() + TYPING_SHOWN_MS
    verba.typing[ulid] = [...(verba.typing[ulid] ?? []).filter((typist) => typist.userId !== userId), { userId, name: String(payload.user_name ?? ""), until }]
    setTimeout(() => {
        verba.typing[ulid] = (verba.typing[ulid] ?? []).filter((typist) => typist.until > Date.now())
    }, TYPING_SHOWN_MS + 100)
}

function receiveReadOrDelivered(payload: Record<string, unknown>, field: "last_read_at" | "last_delivered_at", timeKey: string) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === payload.conversation_ulid)
    const participant = conversation?.participants.find((candidate) => candidate.id === Number(payload.user_id))
    if (participant) {
        participant[field] = String(payload[timeKey] ?? new Date().toISOString())
    }
    if (conversation?.unread_count && Number(payload.user_id) === verba.myId && field === "last_read_at" && !keptUnread.has(`v:${conversation.ulid}`)) {
        if (new Date(conversation.last_message_at ?? 0) > new Date(String(payload[timeKey]))) {
            reloadConversationsSoon()
        } else {
            clearUnread(conversation)
        }
    }
}

const bySlackTime = (first: SlackMessage, second: SlackMessage) => slackOrderOf(first.ts) - slackOrderOf(second.ts)

const withoutRemovedSlack = (channelId: number, messages: SlackMessage[]) => messages.filter((message) => message.is_deleted || !removedSlackMessages.has(`${channelId}:${message.ts}`))

async function refreshNewestSlackPage(channelId: number) {
    const run = sessionRun
    const alreadyShown = new Set((verba.slackMessages[channelId] ?? []).map((message) => message.ts))
    const page = await unlessRefused({ kind: "slack", id: channelId }, loadSlackMessages(channelId))
    if (run !== sessionRun) {
        return
    }
    const newest = withoutRemovedSlack(channelId, page.data)
    const orders = newest.map((message) => slackOrderOf(message.ts))
    const oldestOrder = Math.min(...orders)
    const newestOrder = Math.max(...orders)
    const loaded = verba.slackMessages[channelId] ?? []
    const unsent = loaded.filter((message) => message.local_state)
    const received = loaded.filter((message) => !message.local_state)
    const wasCaughtUp = deskReachesBackTo[channelId] !== undefined && verba.slackCursor[channelId] !== SAVED_DESK_CURSOR
    const isJoined = wasCaughtUp && received.some((message) => alreadyShown.has(message.ts) && slackOrderOf(message.ts) >= oldestOrder)
    const arrivedMeanwhile = received.filter((message) => slackOrderOf(message.ts) > newestOrder && !alreadyShown.has(message.ts))
    const hasNewer = loaded.length > 0 && newest.some((message) => !alreadyShown.has(message.ts) && received.every((shown) => !alreadyShown.has(shown.ts) || bySlackTime(shown, message) < 0))
    if (isJoined) {
        const known = new Map(received.filter((message) => slackOrderOf(message.ts) < oldestOrder || (slackOrderOf(message.ts) > newestOrder && !alreadyShown.has(message.ts))).map((message) => [message.ts, message]))
        newest.forEach((message) => known.set(message.ts, message))
        verba.slackMessages[channelId] = [...known.values(), ...unsent].sort(bySlackTime)
        storeDeskSoon(channelId)
    } else {
        verba.slackMessages[channelId] = [...newest, ...arrivedMeanwhile, ...unsent].sort(bySlackTime)
        verba.slackCursor[channelId] = page.next_cursor ?? null
        deskReachesBackTo[channelId] = newest.length ? oldestOrder : 0
        if (mayKeepDesk(channelId)) {
            void storeNewestDeskMessages(channelId, [...newest, ...arrivedMeanwhile], !page.next_cursor || (wasCaughtUp && received.length > 0))
        }
    }
    const wasSavedOnly = verba.savedOnly[deskKeyOf(channelId)]
    delete verba.savedOnly[deskKeyOf(channelId)]
    if ((wasSavedOnly || hasNewer) && isReadingSlack(channelId, { kind: "slack", id: channelId })) {
        markDeskRead(channelId)
    }
    if (page.channel) {
        verba.slackHeaders[channelId] = page.channel
        if (page.channel.live_channel) {
            live?.listen(page.channel.live_channel)
        }
    }
}

function markDeskRead(channelId: number) {
    const desk = allDesks.value.find((candidate) => candidate.id === channelId)
    if (desk) {
        desk.unread_count = 0
        desk.unread_mentions = 0
    }
    void markSlackRead(channelId).then(() => {
        refreshActivityUnreadSoon()
        reloadDesksSoon()
    }).catch(() => undefined)
}

function removeSlackMessage(channelId: number, ts: string) {
    removedSlackMessages.add(`${channelId}:${ts}`)
    changedWhileFetching.add(deskKeyOf(channelId))
    const loaded = verba.slackMessages[channelId]
    if (loaded) {
        verba.slackMessages[channelId] = loaded.filter((message) => message.ts !== ts)
    }
    const order = slackOrderOf(ts)
    void storeDeskMessages(channelId, [], { forgetBetween: [order, order] })
}

const isInSlackStream = (message: SlackMessage) => !message.thread_ts || message.thread_ts === message.ts || !!message.is_broadcast

function keepSlackDeskReady(channelId: number, payload: Record<string, unknown>) {
    const key = deskKeyOf(channelId)
    changedWhileFetching.add(key)
    const isReady = readyChats.has(key)
    if (payload.kind === "deleted") {
        return
    }
    if (payload.kind === "new" && !isReady) {
        const desk = allDesks.value.find((candidate) => candidate.id === channelId)
        if (!payload.in_thread && (!desk || isDeskKeptReady(desk))) {
            fetchReadyChatSoon(key)
        }
        return
    }
    const message = payload.message as SlackMessage | null
    if (!message) {
        if (isReady) {
            fetchReadyChatSoon(key)
        }
        return
    }
    const reactors = (payload.reactors ?? {}) as Record<string, number[]>
    const mine = Object.keys(reactors).filter((name) => reactors[name].includes(verba.myId))
    const changed = [{ ...message, my_reactions: mine }, payload.parent as SlackMessage | null].filter((row): row is SlackMessage => !!row && isInSlackStream(row))
    changed.forEach((row) => keepReady(key, slackOrderOf(row.ts), (options) => storeDeskMessages(channelId, [row], options)))
}

function isReadingSlack(channelId: number, target: ChatTarget): boolean {
    const active = verba.active
    const isConnectedChat = active?.kind === "verba" && slackChannelOf(verba.conversations.find((conversation) => conversation.ulid === active.ulid)) === channelId
    return isReading(target) || (isConnectedChat && isReading(active))
}

export const slackLiveTicks = reactive<Record<number, number>>({})

function receiveSlackMessage(payload: Record<string, unknown>, isCountedByLoad = false) {
    const channelId = Number(payload.channel_id)
    if (!isCountedByLoad) {
        slackLiveTicks[channelId] = (slackLiveTicks[channelId] ?? 0) + 1
    }
    const desk = allDesks.value.find((candidate) => candidate.id === channelId)
    const pairedChat = verbaDmForDesk(channelId)
    const target: ChatTarget = pairedChat ? { kind: "verba", ulid: pairedChat.ulid } : { kind: "slack", id: channelId }
    if (!isCountedByLoad && payload.kind === "deleted" && typeof payload.ts === "string") {
        removeSlackMessage(channelId, payload.ts)
    }
    if (!isCountedByLoad && !verba.slackMessages[channelId]) {
        keepSlackDeskReady(channelId, payload)
    }
    if (!isCountedByLoad && verba.slackMessages[channelId]) {
        void refreshNewestSlackPage(channelId).catch(() => undefined)
    } else if (!isCountedByLoad && loadingDesks.has(channelId)) {
        desksMissedWhileLoading.add(channelId)
    }
    if (!desk) {
        if (payload.kind === "new" && !isCountedByLoad) {
            void reloadDesksOnce().then(() => receiveSlackMessage(payload, true)).catch(() => undefined)
        }
        return
    }
    if (payload.kind !== "new" || payload.in_thread) {
        return
    }
    const message = payload.message as SlackMessage | null
    const authorId = message?.author?.user_id ?? (payload.user_id as number | undefined)
    const isInStream = !message || ((!message.thread_ts || message.thread_ts === message.ts || !!message.is_broadcast) && !message.is_system && !message.is_deleted)
    if (isInStream && !isCountedByLoad) {
        desk.last_message_at = String(payload.at ?? new Date().toISOString())
        if (desk.is_hidden) {
            desk.is_hidden = false
            desk.is_closed = false
        }
    }
    if (authorId === verba.myId || message?.is_system || message?.is_deleted) {
        return
    }
    if (isInStream && isReadingSlack(channelId, target)) {
        void markSlackRead(channelId).then(refreshActivityUnreadSoon).catch(() => undefined)
        return
    }
    const isDirect = directDeskIds.value.has(channelId)
    const mentionsMe = !!message && mentionsIn(message.nodes).some((mention) => mention.userId === verba.myId)
    if (isInStream && !isCountedByLoad) {
        desk.unread_count += 1
        if (!isDeskMuted(desk) && desk.counts_mentions !== false && (mentionsMe || callsEveryoneIn(message?.nodes))) {
            desk.unread_mentions += 1
        }
    }
    if (!message && !isDirect && !isCountedByLoad) {
        reloadDesksSoon()
    }
    const isGroupDirect = isDirect && !desk.other_user_id
    const isWanted = (mentionsMe && wantsPopup("mention")) || (isDirect && wantsPopup(isGroupDirect ? "group" : "direct"))
    const isThreadOnScreen = !isInStream && isSlackThreadOpen(channelId, message?.thread_ts)
    if (isWanted && !isThreadOnScreen && !isDeskMuted(desk)) {
        const sender = message?.author?.name ? personName(message.author.user_id, message.author.name) : deskTitle(desk)
        void showPopup(sender, message ? notificationTextOf(slackNodesText(message.nodes)) || t("New message") : t("New message"), target)
    }
}

export const openSlackThread = ref<{ channelId: number, ts: string } | null>(null)

const isSlackThreadOpen = (channelId: number, threadTs: string | null | undefined) => isChatVisible() && openSlackThread.value?.channelId === channelId && openSlackThread.value.ts === threadTs

function receiveSlackNotice(notice: { channel_id: number, conversation_ulid?: string | null, kind?: "direct" | "group" | "mention", is_direct: boolean, is_private: boolean, thread_ts?: string | null, is_reply?: boolean, title: string, body: string }) {
    const isShownElsewhere = notice.is_direct ? !notice.thread_ts : !notice.is_private && !notice.is_reply
    if (isShownElsewhere || !wantsPopup(notice.kind ?? "mention")) {
        return
    }
    const target: ChatTarget = notice.conversation_ulid && findConversation(notice.conversation_ulid) ? { kind: "verba", ulid: notice.conversation_ulid } : { kind: "slack", id: Number(notice.channel_id) }
    const isOnScreen = notice.thread_ts ? isSlackThreadOpen(Number(notice.channel_id), notice.thread_ts) : isReadingSlack(Number(notice.channel_id), target)
    if (!isOnScreen) {
        void showPopup(notice.title, notice.body, target)
    }
}

function receiveDeskCounts(channelId: number) {
    if (!verba.savedOnly[deskKeyOf(channelId)] && isReadingSlack(channelId, { kind: "slack", id: channelId })) {
        markDeskRead(channelId)
        return
    }
    reloadDesksSoon()
    refreshActivityUnreadSoon()
}

function onLiveEvent(event: string, payload: Record<string, unknown>) {
    switch (event) {
        case "staff-message":
            receiveMessage(payload as unknown as Message)
            void markMessagesDelivered().catch(() => undefined)
            break
        case "staff-message-updated":
        case "staff-message-reaction":
        case "staff-message-translated":
            mergeMessage(payload as unknown as Message)
            break
        case "staff-message-deleted":
            removeMessage(payload)
            break
        case "staff-notes-changed":
            forwardToNotes({ note_id: payload.note_id, version: payload.version, key_changed: payload.key_changed, plain: payload.plain, categories: payload.categories })
            break
        case "staff-typing":
            receiveTyping(payload)
            break
        case "staff-conversation-read":
            receiveReadOrDelivered(payload, "last_read_at", "last_read_at")
            break
        case "staff-conversation-delivered":
            receiveReadOrDelivered(payload, "last_delivered_at", "last_delivered_at")
            break
        case "staff-conversation-archived":
            reloadConversationsSoon()
            break
        case "staff-conversation-members":
            takeMembersChange(payload as unknown as MembersChange)
            break
        case "slack-message":
            receiveSlackMessage(payload)
            break
        case "slack-notice":
            receiveSlackNotice(payload as unknown as Parameters<typeof receiveSlackNotice>[0])
            break
        case "slack-desk-counts":
            receiveDeskCounts(Number(payload.channel_id))
            break
        case "slack-channel-read":
            reloadDesksSoon()
            break
        case "staff-call":
            receiveCallEvent(payload as unknown as StaffCall)
            break
        case "my-presence":
            rememberMyPresence(payload as MyPresence)
            break
        case "my-chat-lists":
            receiveChatLists(payload)
            break
        case "verba-desktop-minimum-version":
            void checkForUpdatesNow()
            break
    }
}

async function loadSettingsIntoState() {
    await whileSignedIn(loadVerbaSettings(), (settings) => {
        verba.settings = settings
        if (Array.isArray(settings.categories)) {
            acceptServerCategories(settings.categories)
        }
        applySidebarTheme(settings.chat_theme)
    })
}

export async function refreshReaderLanguage() {
    await whileSignedIn(loadVerbaSettings(), (settings) => {
        if (verba.settings) {
            verba.settings.language_id = settings.language_id
        }
    })
}

async function refreshJoin() {
    await whileSignedIn(loadVerbaSettings(), (settings) => {
        if (!verba.settings) {
            return
        }
        const hasJustJoined = !!verba.settings.join?.dm && !settings.join?.dm
        verba.settings = { ...verba.settings, join: settings.join }
        if (!hasJustJoined) {
            return
        }
        verba.directRoutes = {}
        const conversation = activeConversation.value
        if (conversation && sharesSlack(conversation)) {
            void refreshDirectRoute(conversation.ulid).catch(() => undefined)
        }
    })
}

export async function startVerba(myId: number) {
    const run = ++sessionRun
    const isCurrent = () => run === sessionRun
    verba.myId = myId
    resetCalls(myId)
    await openLocalStore(myId)
    const cached = await readEncrypted<{ data: Conversation[], avatars: Record<string, Avatar | null> }>("conversations")
    if (!isCurrent()) {
        return
    }
    if (cached) {
        verba.conversations = cached.data
        verba.avatars = cached.avatars
    }
    const cachedDesks = await readEncrypted<SlackDesks>("desks")
    if (!isCurrent()) {
        return
    }
    if (cachedDesks && !verba.desks) {
        verba.desks = cachedDesks
    }
    await restoreCategories()
    if (!isCurrent()) {
        return
    }
    const cachedSettings = await readEncrypted<VerbaSettings>("settings")
    if (!isCurrent()) {
        return
    }
    await loadDrafts()
    if (!isCurrent()) {
        return
    }
    if (cachedSettings && !verba.settings) {
        verba.settings = cachedSettings
    }
    const connection = await connectLive(onLiveEvent).catch(() => null)
    if (!isCurrent()) {
        connection?.disconnect()
        return
    }
    live = connection
    live?.listen(`grp.personal.${myId}`)
    live?.listen(`grp.slack-direct.${myId}`)
    try {
        await Promise.all([loadSettingsIntoState(), reloadConversations(), reloadCoworkers()])
        verba.loadError = null
        void markMessagesDelivered().catch(() => undefined)
    } catch (error) {
        verba.loadError = firstProblemOf(error)
    }
    void reloadDesks().catch(() => undefined).then(() => isCurrent() && fetchRecentChatsSoon())
    void refreshActivityUnread().catch(() => undefined)
    if (!isCurrent()) {
        return
    }
    clearInterval(presenceTimer)
    clearInterval(callCheckTimer)
    presenceTimer = setInterval(() => void refreshPeriodically().catch(() => undefined), PRESENCE_EVERY_MS)
    callCheckTimer = setInterval(checkCallsWhileOffline, CALL_CHECK_EVERY_MS)
}

export async function reloadEverything() {
    verba.loadError = null
    try {
        await Promise.all([loadSettingsIntoState(), reloadConversations(), reloadCoworkers()])
        void reloadDesks().catch(() => undefined)
    } catch (error) {
        verba.loadError = firstProblemOf(error)
    }
}

export function stopVerba() {
    const signedOutId = verba.myId
    storeTimers.forEach((timer) => clearTimeout(timer))
    storeTimers.clear()
    clearTimeout(recentChatsTimer)
    recentChatsTimer = undefined
    readyChats.clear()
    savedCopyIds.clear()
    changedWhileFetching.clear()
    removedSlackMessages.clear()
    Object.keys(deskReachesBackTo).forEach((channelId) => delete deskReachesBackTo[Number(channelId)])
    const isErased = eraseLocalStore(signedOutId)
    sessionRun++
    hasBeenConnected = false
    live?.disconnect()
    live = null
    clearInterval(presenceTimer)
    clearInterval(callCheckTimer)
    clearTimeout(conversationReloadTimer)
    clearTimeout(deskReloadTimer)
    clearTimeout(activityRefreshTimer)
    pendingSends.clear()
    pendingSlackSends.clear()
    loadingChats.clear()
    loadingDesks.clear()
    desksMissedWhileLoading.clear()
    pairedDeskLoads.clear()
    Object.keys(earlyMessages).forEach((ulid) => delete earlyMessages[ulid])
    Object.keys(removedIds).forEach((ulid) => delete removedIds[ulid])
    localStorage.removeItem(MY_AVATAR_KEY)
    clearDrafts()
    forgetLoadedMedia()
    resetCalls(0)
    Object.assign(verba, JSON.parse(INITIAL_STATE))
    return isErased
}

export async function openTarget(requested: ChatTarget) {
    const pairedChat = requested.kind === "slack" ? verbaDmForDesk(requested.id) : undefined
    const target: ChatTarget = pairedChat ? { kind: "verba", ulid: pairedChat.ulid } : requested
    if (!isSameTarget(verba.active, target) || isKeptUnread(target)) {
        keptUnread.clear()
    }
    if (verba.active?.kind === "verba") {
        if (verba.replyTo) {
            heldReplies.set(verba.active.ulid, verba.replyTo)
        } else {
            heldReplies.delete(verba.active.ulid)
        }
    }
    verba.active = target
    verba.replyTo = (target.kind === "verba" && heldReplies.get(target.ulid)) || null
    verba.highlightedMessageId = null
    if (target.kind === "verba") {
        await openConversation(target.ulid)
    } else {
        await openDesk(target.id)
    }
}

const findConversation = (ulid: string) => verba.conversations.find((candidate) => candidate.ulid.toLowerCase() === ulid.toLowerCase())

async function openConversation(requestedUlid: string) {
    let conversation = findConversation(requestedUlid)
    if (!conversation) {
        await reloadConversations().catch(() => undefined)
        conversation = findConversation(requestedUlid)
    }
    if (!conversation) {
        verba.active = null
        throw new UserFacingError(lostChatText())
    }
    const ulid = conversation.ulid
    verba.active = { kind: "verba", ulid }
    verba.section = sectionOfConversation(conversation)
    void markStoredChatOpened(ulid)
    const pairedDesk = directDeskOf(conversation)
    if (pairedDesk) {
        await showStoredDesk(pairedDesk.id)
    }
    let isShowingStored = false
    if (!verba.messages[ulid]) {
        const stored = await readStoredMessages(ulid)
        if (stored.length && !verba.messages[ulid] && verba.active?.kind === "verba" && verba.active.ulid === ulid) {
            verba.messages[ulid] = withoutRemoved(ulid, stored)
            savedCopyIds.set(ulid, new Set(stored.map((message) => message.id)))
            verba.hasOlder[ulid] = true
            isShowingStored = true
        }
    }
    if (isShowingStored) {
        await catchUpSavedChat(ulid)
    } else if (!verba.messages[ulid]) {
        if (liveState.value === "offline") {
            verba.unreachableChats[ulid] = true
            void loadFirstPage(ulid).catch(() => undefined)
        } else {
            await loadFirstPage(ulid)
        }
    } else {
        void refreshNewestVerbaPage(ulid).catch(() => undefined)
    }
    if (!savedCopyIds.has(ulid) && verba.messages[ulid] && !keptUnread.has(`v:${ulid}`) && (conversation.unread_count > 0 || conversation.has_mention)) {
        clearUnread(conversation)
        void markConversationRead(ulid).then(refreshActivityUnreadSoon).catch(() => undefined)
    }
    if (pairedDesk) {
        void loadPairedDesk(pairedDesk.id)
    }
    if (sharesSlack(conversation)) {
        void refreshDirectRoute(ulid).then((route) => {
            if (route.channelId !== null && route.channelId !== pairedDesk?.id) {
                return loadPairedDesk(route.channelId)
            }
        }).catch(() => undefined)
    }
}

export function retryChat(ulid: string) {
    return loadFirstPage(ulid)
}

async function loadFirstPage(ulid: string) {
    if (loadingChats.has(ulid)) {
        return
    }
    const run = sessionRun
    loadingChats.add(ulid)
    verba.chatsLoading[`v:${ulid}`] = Date.now()
    delete verba.failedChats[ulid]
    try {
        const page = await loadMessages(ulid, { marksRead: isReading({ kind: "verba", ulid }) })
        if (run !== sessionRun) {
            return
        }
        const waiting = [...((verba.messages[ulid] as Message[] | undefined) ?? []).filter((message: Message) => message.id < 0), ...(earlyMessages[ulid] ?? [])]
        verba.messages[ulid] = withoutRemoved(ulid, page.sort((first, second) => first.id - second.id))
        verba.hasOlder[ulid] = page.length >= MESSAGES_PER_PAGE
        chatIsCaughtUp(ulid)
        waiting.forEach(mergeMessage)
        delete verba.unreachableChats[ulid]
        storeChatSoon(ulid)
    } catch (error) {
        if (liveState.value === "connected") {
            verba.failedChats[ulid] = firstProblemOf(error)
        } else {
            verba.unreachableChats[ulid] = true
        }
    } finally {
        loadingChats.delete(ulid)
        delete earlyMessages[ulid]
        delete verba.chatsLoading[`v:${ulid}`]
    }
}

async function openDesk(channelId: number) {
    verba.section = directDeskIds.value.has(channelId) ? "verbs" : "desks"
    await loadDesk(channelId, true)
}

async function showStoredDesk(channelId: number) {
    void markStoredChatOpened(deskKeyOf(channelId))
    if (verba.slackMessages[channelId]) {
        return
    }
    const run = sessionRun
    const stored = await readStoredDesk(channelId)
    if (stored.length && run === sessionRun && !verba.slackMessages[channelId]) {
        verba.slackMessages[channelId] = withoutRemovedSlack(channelId, stored).sort(bySlackTime)
        verba.slackCursor[channelId] = SAVED_DESK_CURSOR
    }
}

function loadPairedDesk(channelId: number): Promise<void> {
    const load = loadDesk(channelId, false).catch(() => undefined).finally(() => pairedDeskLoads.get(channelId) === load && pairedDeskLoads.delete(channelId))
    pairedDeskLoads.set(channelId, load)
    return load
}

async function loadDesk(channelId: number, isWholeChat: boolean) {
    const desk = allDesks.value.find((candidate) => candidate.id === channelId)
    await showStoredDesk(channelId)
    const isShowingStored = verba.slackCursor[channelId] === SAVED_DESK_CURSOR && !!verba.slackMessages[channelId]
    if (!verba.slackMessages[channelId] || isShowingStored) {
        if (loadingDesks.has(channelId)) {
            return
        }
        if (isWholeChat && !isShowingStored) {
            verba.chatsLoading[`s:${channelId}`] = Date.now()
        }
        loadingDesks.add(channelId)
        try {
            await whileFetchingNewer(deskKeyOf(channelId), () => refreshNewestSlackPage(channelId))
        } catch (error) {
            if (!isShowingStored || isRefused(error)) {
                throw error
            }
            verba.savedOnly[deskKeyOf(channelId)] = true
            return
        } finally {
            loadingDesks.delete(channelId)
            delete verba.chatsLoading[`s:${channelId}`]
        }
        if (desksMissedWhileLoading.delete(channelId)) {
            void refreshNewestSlackPage(channelId).catch(() => undefined)
        }
    } else {
        void refreshNewestSlackPage(channelId).catch(() => undefined)
    }
    if (desk && !keptUnread.has(`s:${channelId}`) && (desk.unread_count > 0 || desk.unread_mentions > 0)) {
        desk.unread_count = 0
        desk.unread_mentions = 0
        void markSlackRead(channelId).then(refreshActivityUnreadSoon).catch(() => undefined)
    }
}

export async function loadOlderMessages(): Promise<boolean> {
    const target = verba.active
    if (!target) {
        return false
    }
    if (target.kind === "verba") {
        const loaded = verba.messages[target.ulid]
        const pairedChannelId = slackChannelOf(verba.conversations.find((conversation) => conversation.ulid === target.ulid))
        const keptCursor = pairedChannelId ? verba.slackCursor[pairedChannelId] : null
        const slackCursor = keptCursor === SAVED_DESK_CURSOR ? null : keptCursor
        const verbaHasOlder = !!loaded?.length && verba.hasOlder[target.ulid] !== false
        if (pairedChannelId && slackCursor) {
            const oldestSlack = verba.slackMessages[pairedChannelId]?.[0]
            const oldestSlackAt = oldestSlack ? Number(oldestSlack.ts) * 1000 : Infinity
            const oldestVerbaAt = loaded?.length ? new Date(loaded[0].created_at ?? 0).getTime() : -Infinity
            if (!verbaHasOlder || oldestSlackAt >= oldestVerbaAt) {
                return loadOlderSlack(pairedChannelId, slackCursor)
            }
        }
        if (!loaded?.length || !verbaHasOlder) {
            return false
        }
        const before = loaded[0].id
        const request = loadMessages(target.ulid, { beforeId: before, marksRead: isReading(target) })
        const saved = (savedOlderMessages.get(toRaw(loaded)) ?? []).filter((message) => message.id < before).slice(-MESSAGES_PER_PAGE)
        if (saved.length) {
            loaded.unshift(...withoutRemoved(target.ulid, saved))
            void request.then((page) => replaceSavedOlder(target.ulid, loaded, page, before)).catch(() => undefined)
            return true
        }
        const older = await request
        verba.hasOlder[target.ulid] = older.length >= 50
        const known = new Set(loaded.map((message) => message.id))
        loaded.unshift(...withoutRemoved(target.ulid, older).filter((message) => !known.has(message.id)).sort((first, second) => first.id - second.id))
        storeChatSoon(target.ulid)
        return older.length > 0
    }
    const cursor = verba.slackCursor[target.id]
    if (!cursor || cursor === SAVED_DESK_CURSOR) {
        return false
    }
    return loadOlderSlack(target.id, cursor)
}

function replaceSavedOlder(ulid: string, shown: Message[], page: Message[], before: number) {
    if (toRaw(verba.messages[ulid]) !== toRaw(shown)) {
        return
    }
    const isStartOfChat = page.length < MESSAGES_PER_PAGE
    const oldest = isStartOfChat ? 0 : Math.min(...page.map((message) => message.id))
    const kept = shown.filter((message) => message.id < oldest || message.id >= before || message.id < 0)
    shown.splice(0, shown.length, ...withoutRemoved(ulid, [...kept, ...page]).sort(byIdWithLocalLast))
    if (isStartOfChat) {
        verba.hasOlder[ulid] = false
    }
    storeChatSoon(ulid)
}

async function loadOlderSlack(channelId: number, cursor: string) {
    const page = await loadSlackMessages(channelId, cursor)
    verba.slackCursor[channelId] = page.next_cursor ?? null
    const known = new Set((verba.slackMessages[channelId] ?? []).map((message) => message.ts))
    verba.slackMessages[channelId] = [...withoutRemovedSlack(channelId, page.data).filter((message) => !known.has(message.ts)), ...(verba.slackMessages[channelId] ?? [])].sort(bySlackTime)
    deskReachesBackTo[channelId] = Math.min(deskReachesBackTo[channelId] ?? Infinity, ...page.data.map((message) => slackOrderOf(message.ts)))
    storeDeskSoon(channelId)
    return page.data.length > 0
}

export async function jumpToMessage(messageId: number) {
    const target = verba.active
    if (target?.kind !== "verba") {
        return
    }
    const pairedChannelId = slackChannelOf(activeConversation.value)
    if (pairedChannelId) {
        await pairedDeskLoads.get(pairedChannelId)
    }
    let pages = 0
    while (!verba.messages[target.ulid]?.some((message) => message.id === messageId) && pages < MAX_PAGES_WHEN_JUMPING) {
        pages += 1
        if (!(await loadOlderMessages())) {
            break
        }
    }
    verba.highlightedMessageId = messageId
}

export async function jumpToSlackReply(channelId: number, threadTs: string, ts: string) {
    await jumpToSlackMessage(channelId, threadTs)
    verba.slackReplyToOpen = { channelId, threadTs, ts }
}

export async function jumpToSlackMessage(channelId: number, ts: string) {
    await openTarget({ kind: "slack", id: channelId })
    if (!verba.slackMessages[channelId]?.some((message) => message.ts === ts)) {
        const page = await loadSlackPage(channelId, { around: ts })
        const known = new Map((verba.slackMessages[channelId] ?? []).map((message) => [message.ts, message]))
        page.data.forEach((message) => known.set(message.ts, message))
        verba.slackMessages[channelId] = [...known.values()].sort((first, second) => Number(first.ts) - Number(second.ts))
    }
    verba.highlightedSlackTs = ts
}

export function replaceSlackMessage(channelId: number, message: SlackMessage) {
    const loaded = verba.slackMessages[channelId]
    const position = loaded?.findIndex((existing) => existing.ts === message.ts) ?? -1
    if (loaded && position >= 0) {
        loaded.splice(position, 1, message)
        storeDeskSoon(channelId)
    }
}

export const refreshSlackChannel = (channelId: number) => refreshNewestSlackPage(channelId)

export const refreshDesks = () => reloadDesks()

export async function sendToActiveChat(outgoing: OutgoingMessage) {
    const target = verba.active
    if (!target) {
        return
    }
    if (target.kind === "slack") {
        await sendToSlackChannel(target.id, outgoing)
        return
    }
    const replyTo = verba.replyTo
    verba.replyTo = null
    const route = verba.directRoutes[target.ulid]
    if (!replyTo && goesToSlack(activeConversation.value) && route?.channelId && route.canSend) {
        await sendToSlackChannel(route.channelId, { ...outgoing, body: slackTextOf(target.ulid, outgoing.body ?? "") })
        return
    }
    nextLocalId -= 1
    const local: Message = {
        id: nextLocalId,
        conversation_ulid: target.ulid,
        user_id: verba.myId,
        user_name: verba.settings?.chat_name ?? session.user?.name ?? "",
        body: withChannelNames(outgoing.body?.trim() ?? "", verba.directRoutes[target.ulid]?.channels),
        reply_to: replyTo ? { id: replyTo.id, user_id: replyTo.user_id, user_name: replyTo.user_name, text: replyTo.body ?? "" } : null,
        created_at: new Date().toISOString(),
        local_state: "sending",
        local_files: localFilesOf(outgoing),
        local_voice: outgoing.voice ? { url: URL.createObjectURL(outgoing.voice.file), seconds: outgoing.voice.seconds } : null,
    }
    verba.messages[target.ulid] ??= []
    verba.messages[target.ulid].push(local)
    pendingSends.set(local.id, { ulid: target.ulid, outgoing: { ...outgoing, parentId: replyTo?.id ?? null, key: outgoing.key ?? crypto.randomUUID() } })
    await deliverLocal(local.id)
}

let nextLocalId = 0
const pendingSends = new Map<number, { ulid: string, outgoing: OutgoingMessage }>()
const pendingSlackSends = new Map<number, { channelId: number, outgoing: OutgoingMessage }>()

function localFilesOf(outgoing: OutgoingMessage) {
    return (outgoing.files ?? []).map((file) => {
        const kind: "image" | "video" | "file" = file.type.startsWith("image/") ? "image" : file.type.startsWith("video/") ? "video" : "file"
        return { name: file.name, kind, url: kind === "file" ? null : URL.createObjectURL(file), size: file.size }
    })
}

function voiceFileName(): string {
    const pad = (value: number) => String(value).padStart(2, "0")
    const now = new Date()
    return `voice-message-${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}-${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}.webm`
}

export async function postToSlackChannel(channelId: number, outgoing: OutgoingMessage) {
    const text = outgoing.body?.trim() ?? ""
    const { notifyEveryone, threadTs, alsoToChannel, key } = outgoing
    if (outgoing.voice) {
        const [fileId, transcript] = await Promise.all([
            uploadSlackFile(channelId, outgoing.voice.file, voiceFileName()),
            transcribeVoice(outgoing.voice.file).catch(() => ""),
        ])
        await sendSlackFiles(channelId, { fileIds: [fileId], text: `🎤 ${transcript?.trim() || t("Voice message")}`, threadTs, key })
    } else if (outgoing.files?.length) {
        const fileIds = await Promise.all(outgoing.files.map((file) => uploadSlackFile(channelId, file)))
        await sendSlackFiles(channelId, { fileIds, text, notifyEveryone, threadTs, key })
    } else if (text) {
        await postSlackMessage(channelId, text, { notifyEveryone, threadTs, alsoToChannel, key })
    }
}

async function sendToSlackChannel(channelId: number, outgoing: OutgoingMessage, isRetry = false) {
    if (!outgoing.voice && !outgoing.files?.length && !outgoing.body?.trim()) {
        return
    }
    nextLocalId -= 1
    const local: SlackMessage = {
        id: nextLocalId,
        ts: (Date.now() / 1000).toFixed(6),
        sent_at: new Date().toISOString(),
        author: { user_id: verba.myId, name: verba.settings?.chat_name ?? session.user?.name ?? "", avatar: avatarUrlOf(verba.myId) },
        text: outgoing.voice ? `🎤 ${t("Voice message")}` : withChannelNames(outgoing.body?.trim() ?? "", verba.slackHeaders[channelId]?.write?.channels),
        local_state: "sending",
        local_files: localFilesOf(outgoing),
    }
    verba.slackMessages[channelId] = [...(verba.slackMessages[channelId] ?? []), local]
    pendingSlackSends.set(local.id, { channelId, outgoing: { ...outgoing, key: outgoing.key ?? crypto.randomUUID() } })
    await deliverSlackLocal(local.id, isRetry)
}

function slackLocalMessage(localId: number, channelId: number) {
    return verba.slackMessages[channelId]?.find((message) => message.id === localId)
}

function dropSlackLocal(localId: number, channelId: number) {
    const loaded = verba.slackMessages[channelId]
    if (loaded) {
        verba.slackMessages[channelId] = loaded.filter((message) => message.id !== localId)
    }
}

async function deliverSlackLocal(localId: number, isRetry = false, notifyEveryone = false) {
    const pending = pendingSlackSends.get(localId)
    if (!pending) {
        return
    }
    if (notifyEveryone) {
        pending.outgoing.notifyEveryone = true
    }
    const local = slackLocalMessage(localId, pending.channelId)
    if (local) {
        local.local_state = "sending"
        local.local_error = null
        local.local_asks_everyone = false
    }
    try {
        await postToSlackChannel(pending.channelId, pending.outgoing)
        pendingSlackSends.delete(localId)
        await refreshNewestSlackPage(pending.channelId).catch(() => undefined)
        dropSlackLocal(localId, pending.channelId)
        local?.local_files?.forEach((file) => file.url && setTimeout(() => URL.revokeObjectURL(file.url!), 5000))
    } catch (error) {
        if (asksAboutEveryone(error) && !isRetry) {
            pendingSlackSends.delete(localId)
            dropSlackLocal(localId, pending.channelId)
            throw new EveryoneConfirmNeeded()
        }
        const failed = slackLocalMessage(localId, pending.channelId)
        if (failed) {
            failed.local_state = "failed"
            failed.local_error = firstProblemOf(error)
            failed.local_asks_everyone = asksAboutEveryone(error)
        }
    }
}

export const retrySlackLocalMessage = (localId: number, notifyEveryone = false) => deliverSlackLocal(localId, true, notifyEveryone)

export function discardSlackLocalMessage(channelId: number, message: SlackMessage) {
    pendingSlackSends.delete(message.id)
    message.local_files?.forEach((file) => file.url && URL.revokeObjectURL(file.url))
    dropSlackLocal(message.id, channelId)
}

function localMessage(localId: number, ulid: string) {
    return verba.messages[ulid]?.find((message) => message.id === localId)
}

function dropLocal(localId: number, ulid: string) {
    const loaded = verba.messages[ulid]
    const position = loaded?.findIndex((message) => message.id === localId) ?? -1
    if (position >= 0) {
        loaded.splice(position, 1)
    }
}

async function deliverLocal(localId: number, isRetry = false) {
    const pending = pendingSends.get(localId)
    if (!pending) {
        return
    }
    const local = localMessage(localId, pending.ulid)
    if (local) {
        local.local_state = "sending"
        local.local_error = null
    }
    try {
        const slackChannelId = pending.outgoing.parentId ? null : await slackChannelForSending(pending.ulid)
        if (slackChannelId !== null) {
            pendingSends.delete(localId)
            dropLocal(localId, pending.ulid)
            void loadDesk(slackChannelId, false).catch(() => undefined)
            await sendToSlackChannel(slackChannelId, { ...pending.outgoing, body: slackTextOf(pending.ulid, pending.outgoing.body ?? "") }, isRetry)
            return
        }
        const sent = await sendMessage(pending.ulid, { ...pending.outgoing, body: withChannelNames(pending.outgoing.body ?? "", verba.directRoutes[pending.ulid]?.channels).replace(/<@(here|channel)>/g, "@$1") })
        pendingSends.delete(localId)
        dropLocal(localId, pending.ulid)
        receiveMessage(sent)
        local?.local_files?.forEach((file) => file.url && setTimeout(() => URL.revokeObjectURL(file.url!), 5000))
    } catch (error) {
        if (error instanceof EveryoneConfirmNeeded) {
            throw error
        }
        if (error instanceof ApiError && error.status === 403) {
            void refreshJoin().catch(() => undefined)
        }
        if (nowGoesToSlack(error)) {
            delete verba.directRoutes[pending.ulid]
            void refreshDirectRoute(pending.ulid).catch(() => undefined)
        }
        const failed = localMessage(localId, pending.ulid)
        if (failed) {
            failed.local_state = "failed"
            failed.local_error = firstProblemOf(error)
        }
    }
}

export const retryLocalMessage = (localId: number) => deliverLocal(localId, true)

export function replaceMessage(message: Message) {
    mergeMessage(message)
}

export function discardLocalMessage(message: Message) {
    pendingSends.delete(message.id)
    message.local_files?.forEach((file) => file.url && URL.revokeObjectURL(file.url))
    const loaded = verba.messages[message.conversation_ulid]
    if (loaded) {
        verba.messages[message.conversation_ulid] = loaded.filter((candidate) => candidate.id !== message.id)
    }
}

export function announceTyping() {
    const conversation = activeConversation.value
    if (!conversation || Date.now() - lastTypingSentAt < TYPING_SENT_EVERY_MS) {
        return
    }
    lastTypingSentAt = Date.now()
    void sendTyping(conversation.ulid).catch(() => undefined)
}

export async function markVoicePlayed(message: Message) {
    const voice = message.voice
    if (!voice || message.user_id === verba.myId || voice.listened_by?.includes(verba.myId)) {
        return
    }
    voice.listened_by = [...(voice.listened_by ?? []), verba.myId]
    await reportVoicePlayed(message.id).catch(() => (voice.listened_by = voice.listened_by?.filter((userId) => userId !== verba.myId)))
}

export async function markSlackVoicePlayed(message: SlackMessage) {
    if (message.author?.user_id === verba.myId || message.voice_listened_by?.includes(verba.myId)) {
        return
    }
    message.voice_listened_by = [...(message.voice_listened_by ?? []), verba.myId]
    await reportSlackVoicePlayed(message.id).catch(() => (message.voice_listened_by = message.voice_listened_by?.filter((userId) => userId !== verba.myId)))
}

export async function react(message: Message, emoji: string) {
    mergeMessage(await toggleReaction(message.id, emoji))
}

export async function forward(message: Message, conversationUlid: string, key: string) {
    const answer = await forwardMessage(message.id, conversationUlid, key)
    if (answer.sends_to !== "slack") {
        receiveMessage(answer.data)
    }
}

export async function forwardSlack(channelId: number, ts: string, conversationUlid: string, key: string) {
    const answer = await forwardSlackMessage(channelId, ts, conversationUlid, key)
    if (answer.sends_to !== "slack" && answer.message) {
        receiveMessage(answer.message)
    }
}

export type ReminderTarget = { kind: "verba", messageId: number } | { kind: "slack", channelId: number, ts: string }

export const remind = (target: ReminderTarget, remindAt: string) => target.kind === "slack" ? remindAboutSlack(target.channelId, target.ts, remindAt) : remindAbout(target.messageId, remindAt)

export async function startChatWith(userIds: number[], name?: string): Promise<string> {
    const conversation = await startConversation(userIds, name)
    if (!verba.conversations.some((candidate) => candidate.ulid === conversation.ulid)) {
        verba.conversations.unshift(conversation)
    }
    await openTarget({ kind: "verba", ulid: conversation.ulid })
    return conversation.ulid
}

export async function joinOpenChat(ulid: string) {
    const conversation = await joinOpenDesk(ulid)
    verba.conversations = [conversation, ...verba.conversations.filter((candidate) => candidate.ulid !== ulid)]
    await openTarget({ kind: "verba", ulid })
}

export async function toggleStar(target: ChatTarget) {
    if (!verba.settings) {
        return
    }
    const key = starKeyOf(target)
    const starred = verba.settings.starred.includes(key) ? verba.settings.starred.filter((existing) => existing !== key) : [...verba.settings.starred, key]
    verba.settings.starred = starred
    verba.settings = await updateVerbaSettings({ desk_starred: starred })
}

export async function toggleDeskMute(desk: SlackDesk) {
    if (!verba.settings) {
        return
    }
    const isMuting = !isDeskMuted(desk)
    const pairedConversation = conversationByDesk.value.get(desk.id)
    if (pairedConversation) {
        await toggleMute(pairedConversation)
        return
    }
    const mutedDesks = verba.settings.muted_desks ?? []
    const muted = isMuting ? [...mutedDesks.filter((id) => id !== desk.id), desk.id] : mutedDesks.filter((id) => id !== desk.id)
    verba.settings.muted_desks = muted
    desk.is_muted = isMuting
    if (isMuting) {
        desk.unread_mentions = 0
    }
    verba.settings = await updateVerbaSettings({ desk_muted: muted })
    reloadDesksSoon()
    refreshActivityUnreadSoon()
}

const CATEGORIES_PREFERENCE = "chat-categories.v1"
export const CATEGORY_SECTIONS: ChatCategorySection[] = ["verbs", "desks", "ops"]
export const CATEGORIES_PER_SECTION = 30
const CATEGORY_NAME_LENGTH = 40

export const withinCategoryLimit = (name: string) => [...name].slice(0, CATEGORY_NAME_LENGTH).join("")

function cleanCategories(value: unknown): ChatCategory[] {
    if (!Array.isArray(value)) {
        return []
    }
    const placed = new Set<string>()
    return value.flatMap((entry) => {
        const candidate = entry as Partial<ChatCategory> | null
        if (!candidate || typeof candidate.id !== "string" || typeof candidate.name !== "string" || !CATEGORY_SECTIONS.includes(candidate.section as ChatCategorySection)) {
            return []
        }
        const items = (Array.isArray(candidate.items) ? candidate.items : []).filter((item): item is string => typeof item === "string" && !placed.has(item))
        items.forEach((item) => placed.add(item))
        return [{ id: candidate.id, section: candidate.section as ChatCategorySection, name: candidate.name, items }]
    })
}

let confirmedCategories: ChatCategory[] = []
let waitingCategories: ChatCategory[] | null = null
let categorySaving: Promise<void> | null = null

function applyCategories(categories: unknown) {
    verba.categories = cleanCategories(categories)
    void writePreference(CATEGORIES_PREFERENCE, JSON.stringify(verba.categories))
}

function acceptServerCategories(categories: unknown) {
    confirmedCategories = cleanCategories(categories)
    if (!waitingCategories && !categorySaving) {
        applyCategories(confirmedCategories)
    }
}

async function restoreCategories() {
    const stored = await readPreference(CATEGORIES_PREFERENCE)
    if (stored === null) {
        return
    }
    try {
        verba.categories = cleanCategories(JSON.parse(stored))
        confirmedCategories = verba.categories
    } catch {
        verba.categories = []
    }
}

function receiveChatLists(payload: Record<string, unknown>) {
    if (verba.settings && Array.isArray(payload.starred)) {
        verba.settings.starred = payload.starred.filter((key): key is string => typeof key === "string")
    }
    if (verba.settings && Array.isArray(payload.muted)) {
        verba.settings.muted_desks = payload.muted.filter((id): id is number => typeof id === "number")
        reloadDesksSoon()
    }
    if (Array.isArray(payload.categories)) {
        acceptServerCategories(payload.categories)
    }
}

async function sendWaitingCategories() {
    try {
        while (waitingCategories) {
            const sending = waitingCategories
            waitingCategories = null
            try {
                const settings = await updateVerbaSettings({ chat_categories: sending })
                verba.settings = settings
                confirmedCategories = Array.isArray(settings.categories) ? cleanCategories(settings.categories) : sending
            } catch (error) {
                if (!waitingCategories) {
                    applyCategories(confirmedCategories)
                    throw error
                }
            }
        }
        applyCategories(confirmedCategories)
    } finally {
        categorySaving = null
    }
}

function saveCategories(next: ChatCategory[]): Promise<void> {
    applyCategories(next)
    waitingCategories = verba.categories
    categorySaving ??= sendWaitingCategories()
    return categorySaving
}

export const categoriesIn = (section: ChatCategorySection) => verba.categories.filter((category) => category.section === section)

export const categoryOf = (target: ChatTarget) => verba.categories.find((category) => category.items.includes(starKeyOf(target)))

export const canAddCategory = (section: ChatCategorySection) => categoriesIn(section).length < CATEGORIES_PER_SECTION

function newCategoryId() {
    return `c${Date.now().toString(36)}${Math.random().toString(36).slice(2, 8)}`
}

export function createCategory(section: ChatCategorySection, name: string, target?: ChatTarget) {
    const trimmed = [...name.trim()].slice(0, CATEGORY_NAME_LENGTH).join("").trim()
    if (!trimmed || !canAddCategory(section)) {
        return Promise.resolve()
    }
    const key = target ? starKeyOf(target) : null
    const others = verba.categories.map((category) => ({ ...category, items: category.items.filter((item) => item !== key) }))
    return saveCategories([...others, { id: newCategoryId(), section, name: trimmed, items: key ? [key] : [] }])
}

export function renameCategory(id: string, name: string) {
    const trimmed = [...name.trim()].slice(0, CATEGORY_NAME_LENGTH).join("").trim()
    if (!trimmed) {
        return Promise.resolve()
    }
    return saveCategories(verba.categories.map((category) => (category.id === id ? { ...category, name: trimmed } : category)))
}

export function moveCategory(id: string, step: -1 | 1) {
    const category = verba.categories.find((candidate) => candidate.id === id)
    if (!category) {
        return Promise.resolve()
    }
    const sameSection = categoriesIn(category.section)
    const swapWith = sameSection[sameSection.indexOf(category) + step]
    if (!swapWith) {
        return Promise.resolve()
    }
    const order = [...verba.categories]
    const from = order.indexOf(category)
    const to = order.indexOf(swapWith)
    order[from] = swapWith
    order[to] = category
    return saveCategories(order)
}

export function deleteCategory(id: string) {
    return saveCategories(verba.categories.filter((category) => category.id !== id))
}

export function moveToCategory(target: ChatTarget, categoryId: string | null) {
    const key = starKeyOf(target)
    return saveCategories(verba.categories.map((category) => {
        const items = category.items.filter((item) => item !== key)
        return category.id === categoryId ? { ...category, items: [...items, key] } : { ...category, items }
    }))
}

export async function toggleMute(conversation: Conversation) {
    conversation.is_muted = !conversation.is_muted
    await setMuted(conversation.ulid, conversation.is_muted)
    if (conversation.slack_attached) {
        reloadDesksSoon()
    }
    refreshActivityUnreadSoon()
}

export async function toggleWatch(conversation: Conversation) {
    conversation.is_watching = !conversation.is_watching
    await setWatching(conversation.ulid, !!conversation.is_watching)
}

export async function leaveChat(conversation: Conversation) {
    await leaveDesk(conversation.ulid)
    dropConversation(conversation)
    void forgetStoredChatsExcept((chat) => chat !== conversation.ulid)
}

export async function leaveSlackDesk(desk: SlackDesk) {
    if (desk.can_leave_group) {
        await leaveSlackGroup(desk.id)
        hideDesk(desk)
        void forgetStoredChatsExcept((chat) => chat !== deskKeyOf(desk.id))
        if (isSameTarget(verba.active, { kind: "slack", id: desk.id })) {
            verba.active = null
        }
    } else {
        await changeDesk(desk.id, "leave")
    }
    await reloadDesks().catch(() => reloadDesksSoon())
}

export async function archive(conversation: Conversation) {
    const pairedDesk = directDeskOf(conversation)
    await archiveConversation(conversation.ulid)
    if (pairedDesk) {
        hideDesk(pairedDesk)
    }
    dropConversation(conversation)
}

export const isDirectDesk = (desk: SlackDesk) => directDeskIds.value.has(desk.id)

export async function archiveDirectDesk(desk: SlackDesk) {
    await archiveSlackDirect(desk.id)
    hideDesk(desk)
    if (isSameTarget(verba.active, { kind: "slack", id: desk.id })) {
        verba.active = null
    }
}

function hideDesk(desk: SlackDesk) {
    desk.unread_count = 0
    desk.unread_mentions = 0
    desk.is_hidden = true
    desk.is_closed = true
}

function dropConversation(conversation: Conversation) {
    verba.conversations = verba.conversations.filter((candidate) => candidate.ulid !== conversation.ulid)
    if (isSameTarget(verba.active, { kind: "verba", ulid: conversation.ulid })) {
        verba.active = null
    }
}

export function markTargetRead(target: ChatTarget | null) {
    keptUnread.clear()
    if (target?.kind === "verba") {
        const conversation = verba.conversations.find((candidate) => candidate.ulid === target.ulid)
        if (conversation) {
            clearUnread(conversation)
        }
        void markConversationRead(target.ulid).then(refreshActivityUnreadSoon).catch(() => undefined)
        const pairedDesk = slackHalfOf(conversation)
        if (pairedDesk && (pairedDesk.unread_count > 0 || pairedDesk.unread_mentions > 0)) {
            pairedDesk.unread_count = 0
            pairedDesk.unread_mentions = 0
            void markSlackRead(pairedDesk.id).then(refreshActivityUnreadSoon).catch(() => undefined)
        }
    } else if (target?.kind === "slack") {
        const desk = allDesks.value.find((candidate) => candidate.id === target.id)
        if (desk) {
            desk.unread_count = 0
            desk.unread_mentions = 0
        }
        void markSlackRead(target.id).then(refreshActivityUnreadSoon).catch(() => undefined)
    }
}

export const markActiveRead = () => {
    if (isChatSection(verba.section)) {
        markTargetRead(verba.active)
    }
}

export function hasSomethingUnreadIn(section: "ops" | "verbs" | "desks"): boolean {
    return verba.conversations.some((conversation) => sectionOfConversation(conversation) === section && (conversation.unread_count > 0 || conversation.has_mention))
        || (section !== "ops" && allDesks.value.some((desk) => directDeskIds.value.has(desk.id) === (section === "verbs") && !isQuietDesk(desk) && (desk.unread_count > 0 || desk.unread_mentions > 0)))
}

export type ReadableSection = "ops" | "verbs" | "desks" | "activity" | "calls"

export async function markSectionRead(section: ReadableSection) {
    if (section === "activity") {
        verba.activityUnread = 0
        await markActivitySeen().catch(() => undefined)
        await refreshActivityUnread().catch(() => undefined)
        return
    }
    if (section === "calls") {
        verba.missedCalls = 0
        await markCallsSeen().catch(() => undefined)
        await refreshActivityUnread().catch(() => undefined)
        return
    }
    const unreadConversations = verba.conversations.filter((conversation) => sectionOfConversation(conversation) === section && (conversation.unread_count > 0 || conversation.has_mention))
    unreadConversations.forEach((conversation) => {
        keptUnread.delete(keptUnreadKey({ kind: "verba", ulid: conversation.ulid }))
        clearUnread(conversation)
    })
    const isDirectSection = section === "verbs"
    const desks = section === "ops" ? [] : allDesks.value.filter((desk) => directDeskIds.value.has(desk.id) === isDirectSection && (desk.unread_count > 0 || desk.unread_mentions > 0))
    desks.forEach((desk) => {
        keptUnread.delete(keptUnreadKey({ kind: "slack", id: desk.id }))
        desk.unread_count = 0
        desk.unread_mentions = 0
    })
    let failed = false
    const noteFailure = () => { failed = true }
    await Promise.all([
        ...unreadConversations.map((conversation) => markConversationRead(conversation.ulid).then(refreshActivityUnreadSoon).catch(noteFailure)),
        ...(isDirectSection ? desks.map((desk) => markSlackRead(desk.id).then(refreshActivityUnreadSoon).catch(noteFailure)) : []),
        section === "desks" && desks.length ? markAllSlackRead().catch(noteFailure) : Promise.resolve(),
    ])
    if (failed) {
        reloadConversationsSoon()
        reloadDesksSoon()
    }
}

export async function markEverythingRead() {
    keptUnread.clear()
    const unreadConversations = verba.conversations.filter((conversation) => conversation.unread_count > 0 || conversation.has_mention)
    unreadConversations.forEach(clearUnread)
    const unreadDirect = allDesks.value.filter((desk) => directDeskIds.value.has(desk.id) && desk.unread_count > 0)
    const anyDeskUnread = allDesks.value.some((desk) => !directDeskIds.value.has(desk.id) && (desk.unread_count > 0 || desk.unread_mentions > 0))
    allDesks.value.forEach((desk) => {
        desk.unread_count = 0
        desk.unread_mentions = 0
    })
    await Promise.all([
        ...unreadConversations.map((conversation) => markConversationRead(conversation.ulid).then(refreshActivityUnreadSoon).catch(() => undefined)),
        ...unreadDirect.map((desk) => markSlackRead(desk.id).then(refreshActivityUnreadSoon).catch(() => undefined)),
        anyDeskUnread ? markAllSlackRead().catch(() => undefined) : Promise.resolve(),
    ])
}
