/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 22 Aug 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import type { SlackMessageFile } from "@/Components/Messaging/Slack/SlackMessageFiles.vue"
import type { SlackNode } from "@/Components/Messaging/Slack/SlackNodes.vue"
import { defineStore, getActivePinia } from "pinia"
import { markRaw } from "vue"
import axios from "axios"
import { router, usePage } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { nicknameOf } from "@/Composables/useStaffNicknames"
import { notify } from "@kyvg/vue3-notification"
import { alertOnce, alertWayIsOn, chosenAlertSound, isOpenInFront, showVerbaPopup } from "@/Composables/useNotificationSound"
import { refreshVerbaCountsSoon } from "@/Composables/useVerbaActivity"
import { isChatStarred } from "@/Composables/useChatCategories"
import { applyMute, badgeOf, countsEveryMessage, isWorkThread, mentionsOf } from "@/Components/Messaging/chatBadge"
import { slackCatchUps, slackPlace } from "@/Components/Messaging/Slack/slackLive"
import { pruneCachedChats, readCachedChat, removeCachedChat, writeCachedChat } from "@/Composables/useStaffChatCache"

export interface StaffMessageReactions {
    [emoji: string]: number[]
}

export interface StaffAlert {
    id: number
    status: "open" | "acknowledged" | "resolved"
    occurrences: number
    last_seen_at: string
    acknowledged_by: string | null
    acknowledged_at: string | null
    resolved_by: string | null
    resolved_at: string | null
    resolution_message_id: number | null
    resolution_note: string | null
}

export interface StaffMessage {
    id: number
    conversation_ulid: string
    user_id: number | null
    user_name: string
    author_key?: string
    user_avatar?: string | null
    parent_id: number | null
    is_important?: boolean
    is_pinned?: boolean
    is_forwarded?: boolean
    is_edited?: boolean
    body: string
    nodes?: SlackNode[]
    plain?: string
    translation_nodes?: Record<string, SlackNode[]>
    mentions?: number[]
    mentioned_me?: boolean
    language_id: number | null
    translations: Record<string, string>
    reactions: StaffMessageReactions
    image: any
    file?: SlackMessageFile | null
    reply_to?: { id: number; user_id: number; user_name: string | null; text: string } | null
    attachments?: SlackMessageFile[]
    gif_url?: string | null
    voice?: { url: string; duration: number | null; status: "transcribing" | "transcribed" | "not_transcribed" | null; listened_by: number[] } | null
    call?: { ulid: string; kind?: "voice" | "video" | "screen"; outcome: "answered" | "declined" | "missed" | "cancelled" | null; started_by_user_id: number; duration_seconds: number | null; joined: string[] } | null
    question?: { route: "own_assistant" | "api" | "aiku_routine" | "agent"; status: "waiting" | "working" | "answered" | "limited" | "failed" | "skipped"; is_private: boolean; is_shared: boolean; asker: string; agent?: string | null } | null
    assistant?: { of: string | null; agent?: string | null; share: string | null } | null
    approval?: { ulid: string; status: "pending" | "approved" | "declined" | "expired"; tool: string; details: string | null } | null
    alert?: StaffAlert | null
    is_alert_note?: boolean
    created_at: string
    client_status?: "sending" | "failed"
    client_files?: File[]
    client_key?: string
}

export interface StaffMemberEvent {
    user_id: number | null
    name: string | null
    kind: "created" | "invited" | "joined" | "left" | "removed" | "kicked" | "opened" | "made_private" | "members_invite" | "creator_invites" | "photo_changed" | "photo_removed"
    at: string
    subject_id?: number | null
    subject_name?: string | null
}

export const memberEventText = (event: StaffMemberEvent, nameOf: (userId: number | null, name: string | null) => string = (_, name) => name ?? ctrans("Someone")) => {
    const name = nameOf(event.user_id, event.name)
    switch (event.kind) {
        case "created": return ctrans(":name created this V·Desk", { name })
        case "invited": return ctrans(":name invited :person", { name, person: nameOf(event.subject_id ?? null, event.subject_name ?? null) })
        case "joined": return ctrans(":name joined", { name })
        case "left": return ctrans(":name left", { name })
        case "removed": return ctrans(":name removed :person, who no longer works here", { name, person: nameOf(event.subject_id ?? null, event.subject_name ?? null) })
        case "opened": return ctrans(":name made this V·Desk open: anyone in aiku can join", { name })
        case "made_private": return ctrans(":name made this V·Desk private", { name })
        case "kicked": return ctrans(":name removed :person", { name, person: nameOf(event.subject_id ?? null, event.subject_name ?? null) })
        case "members_invite": return ctrans(":name let every member invite people", { name })
        case "creator_invites": return ctrans(":name let only the creator invite people", { name })
        case "photo_changed": return ctrans(":name changed the photo of this V·Desk", { name })
        case "photo_removed": return ctrans(":name removed the photo of this V·Desk", { name })
    }
}

export interface StaffParticipant {
    id: number
    name: string
    handle: string | null
    avatar: any
    last_seen_at?: string | null
    last_read_at?: string | null
    last_delivered_at?: string | null
}

export type TickState = "sent" | "received" | "read"

const timeOf = (value?: string | null) => (value ? Date.parse(value) : 0)

export const deliveredAtOf = (participant: StaffParticipant) =>
    Math.max(timeOf(participant.last_delivered_at), timeOf(participant.last_read_at), participant.last_delivered_at ? 0 : timeOf(participant.last_seen_at))

export const tickStateOf = (others: StaffParticipant[], sentAt: string): TickState => {
    const sent = Date.parse(sentAt)
    if (!others.length) return "sent"
    if (others.every((participant) => timeOf(participant.last_read_at) >= sent)) return "read"
    if (others.every((participant) => deliveredAtOf(participant) >= sent)) return "received"
    return "sent"
}

const TYPING_SEND_EVERY_MS = 3000
const TYPING_SHOWN_FOR_MS = 5000
const DELIVERED_FLUSH_MS = 1500
const lastTypingSentAt: Record<string, number> = {}
const deliveredQueue = new Set<string>()
let deliveredTimer: ReturnType<typeof setTimeout> | null = null

const GIF_URL = /^https:\/\/\S+\.(gif|webp)$/i

export const callEntryText = (call: NonNullable<StaffMessage["call"]>, myId?: number): string => {
    const isScreen = call.kind === "screen"
    if (call.outcome === "missed") return call.started_by_user_id === myId ? ctrans("No answer") : isScreen ? ctrans("Missed screen share") : ctrans("Missed call")
    if (call.outcome === "declined") return isScreen ? ctrans("Screen share declined") : ctrans("Call declined")
    if (call.outcome === "cancelled") return isScreen ? ctrans("Screen share cancelled") : ctrans("Call cancelled")
    const seconds = call.duration_seconds ?? 0
    const duration = seconds < 60 ? ctrans(":seconds s", { seconds: String(seconds) }) : ctrans(":minutes min", { minutes: String(Math.round(seconds / 60)) })
    return isScreen ? ctrans("Screen share, :duration", { duration }) : ctrans("Call, :duration", { duration })
}

const previewOf = (message: StaffMessage): string => message.call ? callEntryText(message.call, usePage().props?.auth?.user?.id) : message.plain ?? message.body

export interface StaffConversation {
    ulid: string
    type: "dm" | "group"
    name: string | null
    purpose?: string | null
    is_open?: boolean
    is_alerts_feed?: boolean
    participants: StaffParticipant[]
    last_message_at: string | null
    last_message: string | null
    last_message_is_voice?: boolean
    unread_count: number
    has_mention: boolean
    context_type?: string | null
    context_label?: string | null
    context_url?: string | null
    task?: StaffConversationTask | null
    my_left_at?: string | null
    can_leave?: boolean
    is_watching?: boolean
    can_call?: boolean
    can_get_help?: boolean
    can_ask_aiku?: boolean
    last_message_user_id?: number | null
    wallpaper?: { pattern: string | null; colour: string | null } | null
    wallpaper_is_set?: boolean
    slack_direct_url?: string | null
    slack_attached?: boolean
    pinned_count?: number | null
    member_events?: StaffMemberEvent[]
    can_attach_slack?: boolean
    can_invite?: boolean
    can_manage?: boolean
    creator_id?: number | null
    members_can_invite?: boolean | null
    image?: object | null
    is_muted?: boolean
    badge_count?: number | null
    mention_count?: number | null
    team?: { region: string | null; crest: { colour?: string; icon?: string | null; initials?: string | null }; logo: object | null; is_archived: boolean } | null
}

/** A Slack message that is for you: a mention in a V·Desk, or a Slack chat without a Verba one. It names who wrote, never what. */
export interface SlackNotice {
    channel_id: number
    conversation_ulid: string | null
    ts: string
    kind: "direct" | "group" | "mention"
    is_direct: boolean
    is_private: boolean
    in_thread: boolean
    thread_ts: string | null
    title: string
    body: string
    url: string
    tag: string
}

export interface SlackDesk {
    id: number
    name: string | null
    is_private: boolean
    is_starred: boolean
    is_muted?: boolean
    unread: number
    mentions: number
}

export interface StaffConversationTask {
    reference: string
    is_open: boolean
    status?: string
    status_label?: string
    status_icon?: { icon: string; class: string; tooltip?: string; color?: string } | null
    requester_id: number
    assignee_id: number | null
    collaborator_ids: number[]
    subtasks: { title: string; status: "todo" | "in_progress" | "done" }[]
    description?: string | null
    model_label?: string | null
    model_url?: string | null
    is_partial?: boolean
}

export interface StaffCoworker {
    id: number
    name: string
    avatar: any
    is_close: boolean
    organisation_ids?: number[]
    in_team: boolean
    last_active_at?: number | null
    on_call?: boolean
    on_call_since?: string | null
}

interface WindowState {
    ulid: string
    minimised: boolean
    pinned?: boolean
}

interface SavedTab {
    ulid: string
    pinned: boolean
}

const tabsKey = (tabs: SavedTab[]) => tabs.map((tab) => `${tab.ulid}:${tab.pinned}`).join()

interface ArchivedNote {
    id: string
    text: string
    created_at: string
}

const MAX_BUBBLES = 12
const tabUsedAt = new Map<string, number>()
let areTabsUnsaved = false
let tabsSave: Promise<void> = Promise.resolve()
const isVerbaPage = () => /^\/vx(?:[/?#]|$)/.test(usePage().url)
export const isVerbaDesktopOpen = () => !!(usePage().props?.auth?.user as { verba_desktop_open?: boolean } | undefined)?.verba_desktop_open

const CACHE_WRITE_DELAY_MS = 400
const cacheWriteTimers = new Map<string, ReturnType<typeof setTimeout>>()
let isCachePruned = false

let firstConversationsLoad: Promise<void> | null = null

/** Slack DMs the list was reloaded for once: a Slack message never creates a Verba chat, so group DMs and people with no Verba chat no longer reload the list in every tab on each message. */
const slackDirectsLookedUp = new Set<number>()
const SLACK_COUNTS_WAIT_MS = 1000
let slackCountsTimer: ReturnType<typeof setTimeout> | null = null
const MEMBERS_WAIT_MS = 1000
let membersTimer: ReturnType<typeof setTimeout> | null = null
let deskCountsTimer: ReturnType<typeof setTimeout> | null = null
const desksToCount = new Set<number>()

const currentUserId = (): number | undefined => usePage().props?.auth?.user?.id

export const windowsStorageKey = (usesTabs: boolean) => `${usesTabs ? "staff-chat-tabs" : "staff-chat-bubbles"}:${usePage().props?.auth?.user?.id ?? "guest"}`

const readStoredWindows = (usesTabs: boolean): WindowState[] => {
    try {
        const stored = JSON.parse(localStorage.getItem(windowsStorageKey(usesTabs)) ?? "[]")
        if (!Array.isArray(stored)) return []

        return stored
            .map((entry) => (typeof entry === "string" ? { ulid: entry, minimised: true } : entry))
            .filter((entry): entry is WindowState => typeof entry?.ulid === "string")
            .map((entry) => ({ ulid: entry.ulid, minimised: entry.minimised !== false, pinned: !!entry.pinned }))
    } catch {
        return []
    }
}

export const canArchiveConversation = (conversation: StaffConversation | null | undefined) => !conversation?.task?.is_open && !conversation?.team && !conversation?.is_alerts_feed

export const isHiddenChat = (conversation: StaffConversation) => isWorkThread(conversation) && !conversation.is_watching

const SHOW_HIDDEN_CHATS_KEY = "staff-messaging-show-hidden-chats"

const readShowHiddenChats = () => {
    try {
        return localStorage.getItem(SHOW_HIDDEN_CHATS_KEY) === "1"
    } catch {
        return false
    }
}

const isOrdinaryDirect = (conversation: StaffConversation | undefined) => conversation?.type === "dm" && !isWorkThread(conversation)

const pushChoices = () => (usePage().props.auth as { user?: { settings?: { chat_push?: { direct: boolean, group: boolean, mention: boolean } } } }).user?.settings?.chat_push
const hasPushChoices = () => !!pushChoices()

const isPushedToMe = (message: StaffMessage, conversation: StaffConversation | undefined) => {
    const { user } = usePage().props.auth as { user?: { id: number, settings?: { chat_push?: { direct: boolean, group: boolean, mention: boolean } } } }
    const wants = user?.settings?.chat_push
    if (!wants || !conversation || message.call || message.assistant) return false
    if (wants.mention && message.mentions?.includes(user.id)) return true
    return !isWorkThread(conversation) && (conversation.type === "dm" ? wants.direct : wants.group)
}

export { badgeOf, countsEveryMessage, isWorkThread }

/** The pop-ups follow the same choices as the pushes (L10). */
const popsUp = (message: StaffMessage, conversation: StaffConversation) => !conversation.is_muted && (hasPushChoices() ? isPushedToMe(message, conversation) || !!message.assistant && isAlerting(conversation) : isAlerting(conversation))

export const isAlerting = (conversation: StaffConversation) => !conversation.is_muted && (conversation.has_mention || isOrdinaryDirect(conversation))

const QUIET_TAB_MS = 4 * 60 * 60 * 1000


export const CHUNKED_VIDEO_EXTENSIONS = ["mp4", "m4v", "mov", "webm"]
const VIDEO_CHUNK_BYTES = 8 * 1024 * 1024

const isChunkedVideo = (file: File) => CHUNKED_VIDEO_EXTENSIONS.includes((file.name.split(".").pop() ?? "").toLowerCase())

const videoUploadIds = new WeakMap<File, string>()

const uploadVideoInChunks = async (ulid: string, file: File): Promise<string> => {
    const uploadId = videoUploadIds.get(file) ?? crypto.randomUUID()
    videoUploadIds.set(file, uploadId)
    for (let offset = 0; offset < file.size; offset += VIDEO_CHUNK_BYTES) {
        const form = new FormData()
        form.append("upload_id", uploadId)
        form.append("offset", String(offset))
        form.append("chunk", file.slice(offset, offset + VIDEO_CHUNK_BYTES), file.name)
        await axios.post(route("grp.chat.staff.conversations.video-chunks.store", ulid), form, { headers: { "Content-Type": "multipart/form-data" } })
    }
    videoUploadIds.delete(file)
    return uploadId
}

export const useStaffMessaging = defineStore("staff-messaging", {
    state: () => ({
        aikuImportantArrived: 0,
        newMessageRequested: 0,
        typingByUlid: {} as Record<string, Record<number, { name: string; until: number }>>,
        conversations: [] as StaffConversation[],
        visitingConversations: [] as StaffConversation[],
        messagesByUlid: {} as Record<string, StaffMessage[]>,
        failedMessages: {} as Record<string, boolean>,
        notesByUlid: {} as Record<string, ArchivedNote[]>,
        openWindows: [] as WindowState[],
        fullViewUlid: null as string | null,
        loadingMessages: {} as Record<string, boolean>,
        showingCachedMessages: {} as Record<string, boolean>,
        fetched: false,
        maxVisible: 1,
        instantlyMinimised: [] as string[],
        showHiddenChats: readShowHiddenChats(),
        draftByUlid: {} as Record<string, { text: string; files: File[]; parent: StaffMessage | null }>,
        outsideVerbaUrl: null as string | null,
        usesTabs: false,
        savedTabs: [] as SavedTab[],
        tabCentres: {} as Record<string, number>,
        slackDirects: {} as Record<string, { channel_id: number; count: number }>,
        slackOtherDirects: [] as { channel_id: number; count: number }[],
        slackDesks: [] as SlackDesk[],
        slackDesksFetched: false,
        slackDeskLive: { channel: null as string | null, teams: [] as string[] },
        slackDeskCounted: {} as Record<number, string[]>,
        slackMutedDesks: [] as number[],
        slackMutedDesksKnown: false,
        slackDeskMuteSaves: 0,
        slackDeskMuteFailed: null as number | null,
        keptUnread: {} as Record<string, true>,
    }),

    getters: {
        totalUnread(): number {
            return this.directsUnread + this.opsUnread + this.desksUnread
        },
        directsUnread(): number {
            return this.conversations.reduce((sum, c) => sum + (countsEveryMessage(c) ? badgeOf(c) : 0), 0) + this.slackUnread
        },
        opsUnread: (state) => state.conversations.reduce((sum, c) => sum + (isWorkThread(c) ? badgeOf(c) : 0), 0),
        desksUnread: (state) => state.conversations.reduce((sum, c) => sum + (isWorkThread(c) || countsEveryMessage(c) ? 0 : badgeOf(c)), 0) + state.slackDesks.reduce((sum, desk) => sum + desk.mentions, 0),
        desksWithNew: (state) => state.conversations.filter((c) => !isWorkThread(c) && !countsEveryMessage(c) && !c.is_alerts_feed && !c.team?.is_archived && !c.is_muted && !c.my_left_at && c.unread_count > 0).length + state.slackDesks.filter((desk) => !desk.is_muted && desk.unread > 0 && (desk.is_private || desk.is_starred || isChatStarred("slack-" + desk.id))).length,
        alertingUnread: (state) => state.conversations.reduce((sum, c) => sum + badgeOf(c), 0),
        openWindowsVisible: (state) => state.openWindows.filter((w) => !w.minimised),
        slackDirectOf: (state) => (conversation: StaffConversation | null | undefined) => {
            if (conversation?.type !== "dm" || conversation.context_type) return null
            const other = conversation.participants.find((participant) => participant.id !== currentUserId())
            return other ? state.slackDirects[other.id] ?? null : null
        },
        unreadOf(): (conversation: StaffConversation | null | undefined) => number {
            return (conversation) => (conversation?.unread_count ?? 0) + (this.slackDirectOf(conversation)?.count ?? 0)
        },
        slackUnread(): number {
            const sharingRow = new Set(this.conversations.map((conversation) => this.slackDirectOf(conversation)?.channel_id))
            const muted = new Set([
                ...this.conversations.filter((conversation) => conversation.is_muted).map((conversation) => this.slackDirectOf(conversation)?.channel_id),
                ...this.slackMutedDesks.filter((channelId) => !sharingRow.has(channelId)),
            ])
            return [...Object.values(this.slackDirects), ...this.slackOtherDirects].reduce((sum, direct) => sum + (muted.has(direct.channel_id) ? 0 : direct.count), 0)
        },
        badgeWithSlackOf(): (conversation: StaffConversation | null | undefined) => number {
            return (conversation) => (!conversation || conversation.is_muted ? 0 : badgeOf(conversation) + (this.slackDirectOf(conversation)?.count ?? 0))
        },
        openWindowsMinimised: (state) => state.openWindows.filter((w) => w.minimised),
        conversationByUlid: (state) => (ulid: string) => state.conversations.find((c) => c.ulid === ulid) ?? state.visitingConversations.find((c) => c.ulid === ulid),
    },

    actions: {
        async fetchConversations() {
            const { data } = await axios.get(route("grp.chat.staff.conversations.index"))
            if (!Array.isArray(data?.data)) return

            const avatars: Record<number, StaffParticipant["avatar"]> = data.avatars ?? {}
            for (const conversation of data.data as StaffConversation[]) {
                for (const participant of conversation.participants) participant.avatar = avatars[participant.id] ?? null
            }
            const isOpenHere = (ulid: string) => ulid === this.fullViewUlid || this.openWindows.some((w) => w.ulid === ulid)
            const openButUnlisted = this.conversations.filter((conversation) => isOpenHere(conversation.ulid) && !data.data.some((listed: StaffConversation) => listed.ulid === conversation.ulid))
            this.conversations = [...openButUnlisted, ...data.data]
            if (!this.fetched) this.savedTabs = data.tabs ?? []
            this.fetched = true
            this.conversations.filter((conversation) => conversation.unread_count > 0).forEach((conversation) => this.queueDelivered(conversation.ulid))

            const userId = currentUserId()
            if (userId && !isCachePruned) {
                isCachePruned = true
                pruneCachedChats(userId)
            }
        },

        /** The rail and the dock both need the list when the app starts: one request serves both. */
        loadConversations(): Promise<void> {
            if (this.fetched) return Promise.resolve()
            firstConversationsLoad ??= this.fetchConversations().finally(() => { firstConversationsLoad = null })

            return firstConversationsLoad
        },

        cacheChatSoon(ulid: string) {
            const userId = currentUserId()
            if (!userId) return

            const pending = cacheWriteTimers.get(ulid)
            if (pending) clearTimeout(pending)

            cacheWriteTimers.set(ulid, setTimeout(() => {
                cacheWriteTimers.delete(ulid)
                const messages = this.messagesByUlid[ulid]
                if (messages) writeCachedChat(userId, ulid, messages)
            }, CACHE_WRITE_DELAY_MS))
        },

        keepConversation(conversation: StaffConversation) {
            const existingIndex = this.conversations.findIndex((c) => c.ulid === conversation.ulid)
            if (existingIndex === -1) {
                this.conversations.unshift(conversation)
            } else {
                this.conversations[existingIndex] = conversation
            }
        },

        async openWithUser(userId: number, { openWindow = true }: { openWindow?: boolean } = {}): Promise<StaffConversation> {
            const { data } = await axios.post(route("grp.chat.staff.conversations.store"), { user_ids: [userId] })
            const conversation: StaffConversation = data.data
            const existingIndex = this.conversations.findIndex((c) => c.ulid === conversation.ulid)
            if (existingIndex === -1) {
                this.conversations.unshift(conversation)
            } else {
                this.conversations[existingIndex] = conversation
            }
            if (openWindow) this.openConversation(conversation.ulid)
            return conversation
        },

        async openContext(contextType: string, contextId: number, audience: string, message?: string) {
            const { data } = await axios.post(route("grp.chat.staff.context.open"), { context_type: contextType, context_id: contextId, audience })
            const conversation: StaffConversation = data.data
            const myId = usePage().props?.auth?.user?.id
            if (!conversation.participants.some((p) => p.id !== myId)) {
                notify({
                    title: ctrans("Nobody to ask"),
                    text: audience === "crm"
                        ? ctrans("No customer service colleague is set up for this shop. Tell a supervisor.")
                        : ctrans("No warehouse colleague is set up here. Tell a supervisor."),
                    type: "warning",
                })
                return
            }
            const existingIndex = this.conversations.findIndex((c) => c.ulid === conversation.ulid)
            if (existingIndex === -1) {
                this.conversations.unshift(conversation)
            } else {
                this.conversations[existingIndex] = conversation
            }
            this.openConversation(conversation.ulid)
            if (message) {
                await this.send(conversation.ulid, message)
            }
            return conversation
        },

        async openTaskThread(task: { reference: string; conversation_ulid: string | null }) {
            if (!task.conversation_ulid) return
            if (!this.fetched) await this.fetchConversations()
            if (!this.conversationByUlid(task.conversation_ulid)) {
                const { data } = await axios.get(route("grp.tasks.conversation", task.reference))
                this.visitingConversations.push(data.data)
            }
            this.openConversation(task.conversation_ulid)
        },

        makeRoomForWindow(ulid: string) {
            const visible = this.openWindows.filter((w) => !w.minimised && w.ulid !== ulid)
            const overflow = visible.length - this.maxVisible + 1
            if (overflow <= 0) return

            const makingRoom = [...visible].sort((a, b) => (tabUsedAt.get(a.ulid) ?? 0) - (tabUsedAt.get(b.ulid) ?? 0)).slice(0, overflow)
            this.instantlyMinimised = makingRoom.map((w) => w.ulid)
            makingRoom.forEach((w) => (w.minimised = true))
        },

        async loadSlackDirects() {
            try {
                const { data } = await axios.get(route("grp.chat.staff.slack.direct-unread"), { headers: { "X-Background-Request": "1" } })
                this.slackDirects = data.people ?? {}
                this.slackOtherDirects = data.others ?? []
            } catch { }
            this.tabUnreadVerbs()
        },

        async loadSlackDesks() {
            try {
                const { data } = await axios.get(route("grp.chat.staff.slack.desk-unread"), { headers: { "X-Background-Request": "1" } })
                this.slackDesks = data.desks ?? []
                if (Array.isArray(data.muted_desks) && !this.slackDeskMuteSaves) this.knowMutedDesks(data.muted_desks)
                this.slackDeskLive = { channel: data.live_channel ?? null, teams: data.live_team_channels ?? [] }
                this.slackDeskCounted = {}
            } catch { } finally {
                this.slackDesksFetched = true
            }
        },

        slackNoticed(notice: SlackNotice) {
            if (isVerbaDesktopOpen() || !(pushChoices()?.[notice.kind] ?? true)) return
            const isOnScreen = isOpenInFront(slackPlace(notice.channel_id, notice.thread_ts)) || (!notice.in_thread && !!notice.conversation_ulid && isOpenInFront(notice.conversation_ulid))
            if (isOnScreen) return
            if (document.hasFocus() && alertWayIsOn("colleague", "popup")) showVerbaPopup(notice.title, notice.body, notice.url)
            alertOnce({
                event: "colleague",
                key: `slack:${notice.channel_id}:${notice.ts}`,
                title: notice.title,
                body: notice.body,
                tag: notice.tag,
                sound: chosenAlertSound("colleague"),
                spoken: notice.title,
                url: notice.url,
                isPushed: !!pushChoices()?.[notice.kind],
            })
        },
        countSlackDesk(channelId: number, ts: string, kind: string, isMention = false) {
            const desk = this.slackDesks.find((candidate) => candidate.id === channelId)
            if (!desk) return
            const counted = this.slackDeskCounted[channelId] ?? []
            if (kind === "new" && !counted.includes(ts)) {
                this.slackDeskCounted[channelId] = [...counted, ts]
                desk.unread++
                if (isMention && !desk.is_muted) desk.mentions++
            } else if (kind === "deleted" && counted.includes(ts)) {
                this.slackDeskCounted[channelId] = counted.filter((countedTs) => countedTs !== ts)
                desk.unread = Math.max(0, desk.unread - 1)
            }
        },

        clearSlackDirect(channelId: number) {
            const direct = [...Object.values(this.slackDirects), ...this.slackOtherDirects].find((candidate) => candidate.channel_id === channelId)
            if (!direct?.count) return
            direct.count = 0
            this.tabUnreadVerbs()
        },

        slackReadElsewhere(channelIds: number[] | null) {
            if (!this.fetched) return
            channelIds?.forEach((channelId) => {
                this.clearSlackDirect(channelId)
                this.setSlackDeskUnread(channelId, 0)
            })
            if (slackCountsTimer) clearTimeout(slackCountsTimer)
            slackCountsTimer = setTimeout(() => {
                this.loadSlackDirects()
                if (this.slackDesksFetched) this.loadSlackDesks()
            }, SLACK_COUNTS_WAIT_MS)
        },

        slackDeskCountsChanged(channelId: number) {
            desksToCount.add(channelId)
            if (deskCountsTimer) clearTimeout(deskCountsTimer)
            deskCountsTimer = setTimeout(() => {
                window.dispatchEvent(new CustomEvent("verba:slack-desk-counts", { detail: { channel_ids: [...desksToCount] } }))
                desksToCount.clear()
                if (this.slackDesksFetched) this.loadSlackDesks()
                refreshVerbaCountsSoon()
            }, SLACK_COUNTS_WAIT_MS)
        },

        fetchConversationsSoon() {
            if (membersTimer) clearTimeout(membersTimer)
            membersTimer = setTimeout(() => this.fetchConversations().catch(() => undefined), MEMBERS_WAIT_MS)
        },

        knowMutedDesks(mutedDesks: number[]) {
            this.slackMutedDesks = mutedDesks
            this.slackMutedDesksKnown = true
        },

        canMuteDesk(channelId: number, isMutedNow: boolean) {
            return this.slackMutedDesksKnown && (!isMutedNow || this.slackMutedDesks.includes(channelId))
        },

        canToggleDeskMute(desk: SlackDesk) {
            return this.canMuteDesk(desk.id, !!desk.is_muted)
        },

        async setDeskMuted(channelId: number, isMuting: boolean): Promise<boolean> {
            if (!this.slackMutedDesksKnown) return false
            const mutedBefore = this.slackMutedDesks
            const desk = this.slackDesks.find((candidate) => candidate.id === channelId)
            const deskBefore = desk ? { is_muted: desk.is_muted, mentions: desk.mentions } : null
            const others = mutedBefore.filter((id) => id !== channelId)
            this.slackMutedDesks = isMuting ? [...others, channelId] : others
            this.slackDeskMuteFailed = null
            this.slackDeskMuteSaves++
            if (desk) {
                desk.is_muted = isMuting
                if (isMuting) desk.mentions = 0
            }
            try {
                await axios.patch(route("grp.models.profile.update"), { desk_muted: this.slackMutedDesks })
                this.slackDeskMuteSaves--
                if (this.slackDesksFetched) this.loadSlackDesks()
                refreshVerbaCountsSoon()
                return true
            } catch {
                this.slackDeskMuteSaves--
                this.slackMutedDesks = mutedBefore
                if (desk && deskBefore) Object.assign(desk, deskBefore)
                this.slackDeskMuteFailed = channelId
                return false
            }
        },

        toggleDeskMute(desk: SlackDesk) {
            return this.setDeskMuted(desk.id, !desk.is_muted)
        },

        applyMutedDesks(mutedDesks: number[]) {
            if (this.slackDeskMuteSaves) return
            this.knowMutedDesks(mutedDesks)
            if (this.slackDesksFetched) this.loadSlackDesks()
        },

        setSlackDeskUnread(channelId: number, unread: number) {
            const desk = this.slackDesks.find((candidate) => candidate.id === channelId)
            if (desk) desk.unread = unread
            if (desk && !unread) desk.mentions = 0
            if (!unread) this.slackDeskCounted[channelId] = []
        },

        reorderTabs(ulids: string[]) {
            this.openWindows = [...this.openWindows].sort((a, b) => Number(!!b.pinned) - Number(!!a.pinned) || ulids.indexOf(a.ulid) - ulids.indexOf(b.ulid))
        },

        togglePinnedTab(ulid: string) {
            const tab = this.openWindows.find((w) => w.ulid === ulid)
            if (!tab) return
            tab.pinned = !tab.pinned
            this.reorderTabs(this.openWindows.map((w) => w.ulid))
        },

        putDownExtraWindows() {
            const up = this.openWindows.filter((w) => !w.minimised).sort((a, b) => (tabUsedAt.get(b.ulid) ?? 0) - (tabUsedAt.get(a.ulid) ?? 0))
            up.slice(this.maxVisible).forEach((w) => (w.minimised = true))
        },

        openConversation(ulid: string) {
            if (this.usesTabs && isVerbaPage()) {
                const conversation = this.conversationByUlid(ulid)
                if (this.fullViewUlid !== ulid) router.visit(conversation?.context_type === "StaffTask" && conversation.context_url ? conversation.context_url : route("grp.chat.staff.show", ulid))
                return
            }
            tabUsedAt.set(ulid, Date.now())
            this.makeRoomForWindow(ulid)

            delete this.keptUnread["dm-" + ulid]
            const existing = this.openWindows.find((w) => w.ulid === ulid)
            if (existing) {
                existing.minimised = false
                this.loadMessages(ulid)
                this.markRead(ulid)
                return
            }

            this.openWindows.push({ ulid, minimised: false })
            this.loadMessages(ulid)
            this.markRead(ulid)
        },

        forgetCachedChat(ulid: string) {
            const pending = cacheWriteTimers.get(ulid)
            if (pending) clearTimeout(pending)
            cacheWriteTimers.delete(ulid)

            const userId = currentUserId()
            if (userId) removeCachedChat(userId, ulid)
        },

        dismissWindow(ulid: string) {
            if (this.usesTabs && this.openWindows.some((w) => w.ulid === ulid && w.pinned)) {
                this.minimiseConversation(ulid, true)
                return
            }
            this.openWindows = this.openWindows.filter((w) => w.ulid !== ulid)
            this.forgetCachedChat(ulid)
        },

        handleMembers(e: { conversation_ulid: string; is_open: boolean; participants: StaffParticipant[]; member_events: StaffMemberEvent[]; creator_id?: number | null; members_can_invite?: boolean | null; image?: object | null }) {
            const conversation = this.conversations.find((candidate) => candidate.ulid === e.conversation_ulid)
            const myId = usePage().props?.auth?.user?.id
            if (!conversation) {
                if (e.participants.some((participant) => participant.id === myId)) this.fetchConversationsSoon()
                return
            }
            const wasIn = conversation.participants.some((participant) => participant.id === myId)
            const isIn = e.participants.some((participant) => participant.id === myId)
            conversation.is_open = e.is_open
            conversation.participants = e.participants
            conversation.member_events = e.member_events
            if (e.members_can_invite !== undefined) {
                conversation.creator_id = e.creator_id ?? null
                conversation.members_can_invite = e.members_can_invite
                conversation.image = e.image ?? null
                const isCreator = !!myId && e.creator_id === myId
                conversation.can_manage = isIn && isCreator
                conversation.can_invite = isIn && e.members_can_invite !== null && (isCreator || !!e.members_can_invite)
            }
            if (wasIn && !isIn && !conversation.my_left_at) {
                conversation.my_left_at = new Date().toISOString()
                this.fetchConversations()
            }
        },

        handleArchived(e: { conversation_ulid: string; user_id: number }) {
            const myId = usePage().props?.auth?.user?.id
            if (e.user_id !== myId) return
            this.openWindows = this.openWindows.filter((w) => w.ulid !== e.conversation_ulid)
            const index = this.conversations.findIndex((c) => c.ulid === e.conversation_ulid)
            if (index !== -1) {
                this.conversations.splice(index, 1)
            }
        },

        toggleShowHiddenChats() {
            this.showHiddenChats = !this.showHiddenChats
            try {
                localStorage.setItem(SHOW_HIDDEN_CHATS_KEY, this.showHiddenChats ? "1" : "0")
            } catch { }
        },

        async toggleWatch(ulid: string) {
            const conversation = this.conversationByUlid(ulid)
            if (!conversation) return

            const isWatching = !conversation.is_watching
            conversation.is_watching = isWatching
            try {
                await axios.post(route("grp.chat.staff.conversations.watch", ulid), { is_watching: isWatching })
            } catch {
                conversation.is_watching = !isWatching
            }
        },

        dropConversation(ulid: string) {
            this.openWindows = this.openWindows.filter((w) => w.ulid !== ulid)
            this.forgetCachedChat(ulid)
            this.conversations = this.conversations.filter((c) => c.ulid !== ulid)
            delete this.messagesByUlid[ulid]
        },

        async closeConversation(ulid: string): Promise<boolean> {
            const conversation = this.conversationByUlid(ulid)
            if (!canArchiveConversation(conversation)) return false
            const index = this.conversations.findIndex((c) => c.ulid === ulid)
            this.dropConversation(ulid)
            try {
                await axios.post(route("grp.chat.staff.conversations.archive", ulid))
                return true
            } catch (error: any) {
                if (conversation && index !== -1 && !this.conversations.some((c) => c.ulid === ulid)) this.conversations.splice(index, 0, conversation)
                const reason = error?.response?.status === 422 ? Object.values((error.response.data?.errors ?? {}) as Record<string, string[]>)[0]?.[0] : null
                notify({ title: reason ?? ctrans("Could not archive the chat. Try again."), type: "error" })
                return false
            }
        },

        tabUnreadVerbs() {
            if (!this.usesTabs || isVerbaDesktopOpen()) return
            const aikuUlid = (usePage().props.aiku_dock as { ulid: string } | null)?.ulid
            this.conversations
                .filter((conversation) => !conversation.context_type && conversation.ulid !== aikuUlid && this.unreadOf(conversation) > 0 && !this.openWindows.some((w) => w.ulid === conversation.ulid))
                .forEach((conversation) => this.openWindows.push({ ulid: conversation.ulid, minimised: true }))
        },

        closeQuietTabs() {
            if (!this.usesTabs) return
            const since = Date.now() - QUIET_TAB_MS
            const myId = usePage().props?.auth?.user?.id
            const isQuiet = (w: WindowState) => {
                const conversation = this.conversationByUlid(w.ulid)
                return !!conversation && !w.pinned && w.minimised && this.unreadOf(conversation) === 0 && conversation.last_message_user_id !== myId && (Date.parse(conversation.last_message_at ?? "") || 0) < since
            }
            const quiet = this.openWindows.filter(isQuiet)
            if (!quiet.length) return
            this.openWindows = this.openWindows.filter((w) => !isQuiet(w))
            quiet.forEach((w) => this.forgetCachedChat(w.ulid))
        },

        persistBubbles() {
            try {
                localStorage.setItem(windowsStorageKey(this.usesTabs), JSON.stringify(this.openWindows.map((w) => ({ ulid: w.ulid, minimised: w.minimised, pinned: !!w.pinned }))))
            } catch { }
            const tabs = this.openWindows.map((w) => ({ ulid: w.ulid, pinned: !!w.pinned }))
            if (!this.usesTabs || tabsKey(tabs) === tabsKey(this.savedTabs)) return
            this.savedTabs = tabs
            this.saveTabs()
        },

        /** One save at a time, so an older list never lands after a newer one. A failed save is tried again by syncTabs. */
        saveTabs() {
            areTabsUnsaved = true
            tabsSave = tabsSave.then(async () => {
                const tabs = this.savedTabs
                await axios.post(route("grp.chat.staff.tabs.update"), { tabs })
                if (tabs === this.savedTabs) areTabsUnsaved = false
            }).catch(() => { })
        },

        /** Tabs opened or closed in another browser. True when the list here has changed. */
        async syncTabs(): Promise<boolean> {
            if (!this.usesTabs || !this.fetched) return false
            if (areTabsUnsaved) {
                this.saveTabs()
                return false
            }
            const before = this.savedTabs
            try {
                const { data } = await axios.get(route("grp.chat.staff.tabs.show"), { headers: { "X-Background-Request": "1" } })
                if (areTabsUnsaved || this.savedTabs !== before || tabsKey(data.tabs) === tabsKey(before)) return false
                this.savedTabs = data.tabs
                return true
            } catch {
                return false
            }
        },

        /** Another tab of this browser changed the list and has already saved it. */
        followStoredTabs() {
            if (this.usesTabs) this.savedTabs = readStoredWindows(true).map((entry) => ({ ulid: entry.ulid, pinned: !!entry.pinned }))
        },

        restoreBubbles({ reopenWindows = false }: { reopenWindows?: boolean } = {}) {
            const inBrowser = readStoredWindows(this.usesTabs)
            const listed = this.usesTabs ? this.savedTabs.map(({ ulid, pinned }) => ({ ulid, pinned, minimised: inBrowser.find((entry) => entry.ulid === ulid)?.minimised ?? true })) : inBrowser
            const stored = listed.filter((entry) => !!this.conversationByUlid(entry.ulid))
            const openHere = this.openWindows.filter((w) => !w.minimised)
            const openUlids = new Set(openHere.map((w) => w.ulid))

            const reopened = reopenWindows
                ? stored.filter((entry) => !entry.minimised && !openUlids.has(entry.ulid)).slice(-Math.max(0, this.maxVisible - openHere.length))
                : []
            const reopenedUlids = new Set(reopened.map((entry) => entry.ulid))

            const bubbles = stored
                .filter((entry) => !openUlids.has(entry.ulid) && !reopenedUlids.has(entry.ulid))
                .slice(-MAX_BUBBLES)
                .map((entry) => ({ ulid: entry.ulid, minimised: true }))

            const restored = [...openHere, ...reopened.map((entry) => ({ ulid: entry.ulid, minimised: false })), ...bubbles]
            if (this.usesTabs) {
                const up = new Set([...openUlids, ...reopenedUlids])
                const order = [...stored.map((entry) => entry.ulid), ...openHere.map((w) => w.ulid)].filter((ulid, index, all) => all.indexOf(ulid) === index)
                this.openWindows = order.map((ulid) => ({ ulid, minimised: !up.has(ulid), pinned: !!this.savedTabs.find((tab) => tab.ulid === ulid)?.pinned }))
            } else {
                this.openWindows = restored
            }
            reopened.forEach((entry) => this.loadMessages(entry.ulid))
        },

        showAsBubble(ulid: string) {
            if (this.usesTabs || this.openWindows.some((w) => w.ulid === ulid) || this.fullViewUlid === ulid) return
            if (isVerbaDesktopOpen() && !this.conversationByUlid(ulid)?.context_type) return

            const bubbles = this.openWindows.filter((w) => w.minimised)
            if (bubbles.length >= MAX_BUBBLES) {
                const quietest = bubbles.find((w) => !(this.conversationByUlid(w.ulid)?.unread_count ?? 0)) ?? bubbles[0]
                this.openWindows = this.openWindows.filter((w) => w !== quietest)
            }

            this.openWindows.push({ ulid, minimised: true })
        },

        minimiseConversation(ulid: string, minimised: boolean) {
            const w = this.openWindows.find((w) => w.ulid === ulid)
            if (!w) return

            if (!minimised) {
                tabUsedAt.set(ulid, Date.now())
                this.makeRoomForWindow(ulid)
            }
            w.minimised = minimised
            if (!minimised) {
                delete this.keptUnread["dm-" + ulid]
                this.markRead(ulid)
            }
        },

        async loadMessages(ulid: string, beforeId?: number) {
            if (this.loadingMessages[ulid]) return
            this.loadingMessages[ulid] = true
            this.failedMessages[ulid] = false
            if (!beforeId && this.messagesByUlid[ulid]) this.showingCachedMessages[ulid] = true

            const request = axios.get(route("grp.chat.staff.conversations.messages.index", ulid), {
                params: beforeId ? { before_id: beforeId } : {},
            })

            const userId = currentUserId()
            if (!beforeId && !this.messagesByUlid[ulid] && userId) {
                readCachedChat(userId, ulid).then((cached) => {
                    if (!cached || !this.loadingMessages[ulid] || this.messagesByUlid[ulid]) return
                    this.messagesByUlid[ulid] = cached
                    this.showingCachedMessages[ulid] = true
                })
            }

            try {
                const { data } = await request
                const incoming: StaffMessage[] = data.data
                const current = this.messagesByUlid[ulid] ?? []
                this.messagesByUlid[ulid] = beforeId ? [...incoming, ...current] : [...incoming, ...current.filter((m) => !!m.client_status)]
                if (!beforeId) this.cacheChatSoon(ulid)
            } catch (error) {
                this.failedMessages[ulid] = true
                throw error
            } finally {
                this.loadingMessages[ulid] = false
                this.showingCachedMessages[ulid] = false
            }
        },

        messageListOf(ulid: string): StaffMessage[] {
            if (!this.messagesByUlid[ulid]) this.messagesByUlid[ulid] = []

            return this.messagesByUlid[ulid]
        },

        async send(ulid: string, body: string, parentId?: number | null, files: File[] = []) {
            return this.sendOptimistically(ulid, body, parentId ?? null, undefined, files)
        },

        async sendVoice(ulid: string, voice: File, durationSeconds: number, parentId: number | null, idempotencyKey: string) {
            const form = new FormData()
            form.append("idempotency_key", idempotencyKey)
            form.append("voice", voice)
            form.append("voice_duration", String(durationSeconds))
            if (parentId) form.append("parent_id", String(parentId))

            const { data } = await axios.post(route("grp.chat.staff.conversations.messages.store", ulid), form, { headers: { "Content-Type": "multipart/form-data" } })
            const message: StaffMessage = data.data
            const list = this.messageListOf(ulid)
            if (!list.some((m) => m.id === message.id)) list.push(message)
            this.bumpConversation(ulid, message)
            return message
        },

        async markVoiceListened(message: StaffMessage, userId: number) {
            if (!message.voice || message.user_id === userId || message.voice.listened_by.includes(userId)) return
            message.voice.listened_by = [...message.voice.listened_by, userId]
            try {
                await axios.post(route("grp.chat.staff.messages.voice.listened", { staffMessage: message.id }))
            } catch { }
        },

        async sendOptimistically(ulid: string, body: string, parentId: number | null, retryKey?: string, files: File[] = []) {
            const me = usePage().props?.auth?.user
            const list = this.messageListOf(ulid)
            const clientKey = retryKey ?? `pending-${Date.now()}-${Math.random().toString(36).slice(2)}`
            const isGif = GIF_URL.test(body)

            const pending: StaffMessage = {
                id: -Date.now(),
                conversation_ulid: ulid,
                user_id: me?.id,
                user_name: me?.nickname || me?.contact_name || me?.username || "",
                parent_id: parentId,
                body,
                mentions: [],
                language_id: null,
                translations: {},
                reactions: {},
                image: null,
                attachments: files.map((file, index) => {
                    const url = URL.createObjectURL(file)
                    const isImage = file.type.startsWith("image/")
                    return { id: `${clientKey}-${index}`, name: file.name, type: (file.name.split(".").pop() ?? "").toUpperCase() || null, size: file.size, state: "ready" as const, note: null, is_image: isImage, opens_in_tab: file.type === "application/pdf", url, thumbnail_url: isImage ? url : null, external_url: null }
                }),
                gif_url: isGif ? body : null,
                created_at: new Date().toISOString(),
                client_status: "sending",
                client_key: clientKey,
                client_files: files.length ? markRaw(files) : undefined,
            }

            const existingIndex = list.findIndex((m) => m.client_key === clientKey)
            if (existingIndex === -1) {
                list.push(pending)
            } else {
                list[existingIndex] = pending
            }
            this.bumpConversation(ulid, pending)

            try {
                let message: StaffMessage
                if (files.length) {
                    const form = new FormData()
                    form.append("idempotency_key", clientKey)
                    if (body) form.append("body", body)
                    if (parentId) form.append("parent_id", String(parentId))
                    let videoIndex = 0
                    for (const file of files) {
                        if (!isChunkedVideo(file)) {
                            form.append("attachments[]", file)
                            continue
                        }
                        form.append(`uploaded_videos[${videoIndex}][upload_id]`, await uploadVideoInChunks(ulid, file))
                        form.append(`uploaded_videos[${videoIndex}][name]`, file.name)
                        videoIndex++
                    }
                    const { data } = await axios.post(route("grp.chat.staff.conversations.messages.store", ulid), form, { headers: { "Content-Type": "multipart/form-data" } })
                    message = data.data
                } else {
                    const { data } = await axios.post(route("grp.chat.staff.conversations.messages.store", ulid), { body, parent_id: parentId ?? undefined, idempotency_key: clientKey })
                    message = data.data
                }
                const current = this.messageListOf(ulid)
                const pendingIndex = current.findIndex((m) => m.client_key === clientKey)
                const alreadyListed = current.some((m) => m.id === message.id)

                pending.attachments?.forEach((attachment) => attachment.url?.startsWith("blob:") && URL.revokeObjectURL(attachment.url))
                if (pendingIndex !== -1) {
                    if (alreadyListed) {
                        current.splice(pendingIndex, 1)
                    } else {
                        current[pendingIndex] = message
                    }
                } else if (!alreadyListed) {
                    current.push(message)
                }
                this.bumpConversation(ulid, message)
                this.cacheChatSoon(ulid)

                return message
            } catch (error: any) {
                const current = this.messageListOf(ulid)
                const failedIndex = current.findIndex((m) => m.client_key === clientKey)
                if (error?.response?.status === 422 && error?.response?.data?.errors?.slack) window.dispatchEvent(new CustomEvent("verba-route-changed", { detail: ulid }))
                if (files.length && error?.response?.status === 422 && !retryKey) {
                    if (failedIndex !== -1) current.splice(failedIndex, 1)
                    pending.attachments?.forEach((attachment) => attachment.url?.startsWith("blob:") && URL.revokeObjectURL(attachment.url))
                    throw error
                }
                if (failedIndex !== -1) current[failedIndex] = { ...current[failedIndex], client_status: "failed" }
                if (error?.response?.status === 403) router.reload({ only: ["auth"] })
                const reason = Object.values((error?.response?.data?.errors ?? {}) as Record<string, string[]>)[0]?.[0]
                if (error?.response?.status === 422 && reason) notify({ title: reason, type: "error" })

                return null
            }
        },

        retrySend(message: StaffMessage) {
            if (message.client_status !== "failed" || !message.client_key) return

            return this.sendOptimistically(message.conversation_ulid, message.body, message.parent_id, message.client_key, message.client_files ?? [])
        },

        discardFailed(message: StaffMessage) {
            const list = this.messagesByUlid[message.conversation_ulid]
            if (!list) return
            this.messagesByUlid[message.conversation_ulid] = list.filter((m) => m.client_key !== message.client_key)
        },

        mergeConversation(fresh: StaffConversation) {
            const existing = this.conversationByUlid(fresh.ulid)
            if (!existing) return
            Object.assign(existing, { participants: fresh.participants, my_left_at: fresh.my_left_at ?? null, task: fresh.task ?? existing.task, name: fresh.name })
        },

        typingText(ulid: string): string | null {
            const now = Date.now()
            const names = Object.entries(this.typingByUlid[ulid] ?? {}).filter(([, typist]) => typist.until > now).map(([userId, typist]) => nicknameOf(Number(userId)) ?? typist.name.split(/\s+/)[0])
            if (!names.length) return null
            if (names.length === 1) return ctrans(":name is typing", { name: names[0] })
            if (names.length === 2) return ctrans(":first and :second are typing", { first: names[0], second: names[1] })
            return ctrans("Several people are typing")
        },

        handleTyping(e: { conversation_ulid: string; user_id: number; user_name: string }) {
            if (e.user_id === currentUserId()) return
            const typists = { ...(this.typingByUlid[e.conversation_ulid] ?? {}) }
            typists[e.user_id] = { name: e.user_name, until: Date.now() + TYPING_SHOWN_FOR_MS }
            this.typingByUlid[e.conversation_ulid] = typists
            setTimeout(() => this.forgetTyping(e.conversation_ulid, e.user_id, true), TYPING_SHOWN_FOR_MS + 100)
        },

        forgetTyping(ulid: string, userId: number, onlyIfExpired = false) {
            const typist = this.typingByUlid[ulid]?.[userId]
            if (!typist || (onlyIfExpired && typist.until > Date.now())) return
            const typists = { ...this.typingByUlid[ulid] }
            delete typists[userId]
            this.typingByUlid[ulid] = typists
        },

        sendTyping(ulid: string) {
            const now = Date.now()
            if (now - (lastTypingSentAt[ulid] ?? 0) < TYPING_SEND_EVERY_MS) return
            lastTypingSentAt[ulid] = now
            axios.post(route("grp.chat.staff.conversations.typing", ulid), {}, { headers: { "X-Background-Request": "1" } }).catch(() => { })
        },

        queueDelivered(ulid: string) {
            deliveredQueue.add(ulid)
            if (deliveredTimer) return
            deliveredTimer = setTimeout(() => {
                deliveredTimer = null
                const ulids = [...deliveredQueue].slice(0, 50)
                ulids.forEach((queued) => deliveredQueue.delete(queued))
                if (!ulids.length) return
                axios.post(route("grp.chat.staff.conversations.delivered"), { conversation_ulids: ulids }, { headers: { "X-Background-Request": "1" } }).catch(() => { })
                if (deliveredQueue.size) this.queueDelivered([...deliveredQueue][0])
            }, DELIVERED_FLUSH_MS)
        },

        handleDelivered(e: { conversation_ulid: string; user_id: number; last_delivered_at: string }) {
            const participant = this.conversationByUlid(e.conversation_ulid)?.participants.find((p) => p.id === e.user_id)
            if (participant) participant.last_delivered_at = e.last_delivered_at
        },

        handleRead(e: { conversation_ulid: string; user_id: number; last_read_at: string }) {
            const participant = this.conversationByUlid(e.conversation_ulid)?.participants.find((p) => p.id === e.user_id)
            if (participant) participant.last_read_at = e.last_read_at
            if (e.user_id === currentUserId()) this.readElsewhere(e.conversation_ulid, e.last_read_at)
        },

        /** Read on another device or tab of mine: cleared here too, unless something newer came since or I kept it unread here. */
        readElsewhere(ulid: string, readAt: string) {
            const conversation = this.conversationByUlid(ulid)
            if (!conversation?.unread_count || this.keptUnread["dm-" + ulid]) return
            if (conversation.last_message_at && Date.parse(conversation.last_message_at) > Date.parse(readAt)) {
                this.fetchConversations().catch(() => { })
                return
            }
            this.clearUnread(conversation)
        },

        clearUnread(conversation: StaffConversation) {
            conversation.unread_count = 0
            conversation.has_mention = false
            conversation.badge_count = 0
            conversation.mention_count = 0
        },

        openUlids(): string[] {
            const windows = this.usesTabs && isVerbaPage() ? [] : this.openWindows.filter((w) => !w.minimised).map((w) => w.ulid)
            return [...new Set([...windows, ...(this.fullViewUlid ? [this.fullViewUlid] : [])])]
        },

        readOnReturn() {
            this.openUlids().filter((ulid) => (this.conversationByUlid(ulid)?.unread_count ?? 0) > 0).forEach((ulid) => this.markRead(ulid))
        },

        async catchUp() {
            if (!this.fetched) return
            slackCatchUps.value++
            this.loadSlackDirects()
            if (this.slackDesksFetched) this.loadSlackDesks()
            await this.fetchConversations().catch(() => { })
            await Promise.all(this.openUlids().map((ulid) => this.catchUpChat(ulid).catch(() => { })))
            if (document.hasFocus()) this.readOnReturn()
        },

        async catchUpChat(ulid: string) {
            const newest = (this.messagesByUlid[ulid] ?? []).reduce((id, message) => Math.max(id, message.id), 0)
            if (!newest) return
            const { data } = await axios.get(route("grp.chat.staff.conversations.messages.index", ulid), { params: { after_id: newest } })
            const missed: StaffMessage[] = data.data
            if (missed.length >= 100) {
                const { data: page } = await axios.get(route("grp.chat.staff.conversations.messages.index", ulid), { params: { mark_read: 0 } })
                this.messagesByUlid[ulid] = [...page.data, ...(this.messagesByUlid[ulid] ?? []).filter((m) => !!m.client_status)]
            } else {
                const list = this.messageListOf(ulid)
                missed.filter((message) => !list.some((m) => m.id === message.id)).forEach((message) => list.push(message))
            }
            this.cacheChatSoon(ulid)
        },

        async toggleReaction(message: StaffMessage, emoji: string, userId: number) {
            const isAdding = !(message.reactions?.[emoji] ?? []).includes(userId)
            this.setOwnReaction(message.conversation_ulid, message.id, emoji, userId, isAdding)

            try {
                await axios.post(route("grp.chat.staff.messages.reactions.toggle", message.id), { emoji })
            } catch {
                this.setOwnReaction(message.conversation_ulid, message.id, emoji, userId, !isAdding)
                notify({ title: isAdding ? ctrans("Could not add reaction") : ctrans("Could not remove reaction"), type: "error" })
            }
        },

        setOwnReaction(ulid: string, messageId: number, emoji: string, userId: number, isPresent: boolean) {
            const message = this.messageListOf(ulid).find((m) => m.id === messageId)
            if (!message) return

            const reactors = (message.reactions?.[emoji] ?? []).filter((id) => id !== userId)
            const reactions = { ...(message.reactions ?? {}), [emoji]: isPresent ? [...reactors, userId] : reactors }
            if (!reactions[emoji].length) delete reactions[emoji]
            message.reactions = reactions
        },

        applyReactionBroadcast(incoming: StaffMessage) {
            const userId = currentUserId()
            const local = this.messagesByUlid[incoming.conversation_ulid]?.find((m) => m.id === incoming.id)
            if (!local || !userId) {
                this.replaceMessage(incoming)
                return
            }

            const emojis = new Set([...Object.keys(local.reactions ?? {}), ...Object.keys(incoming.reactions ?? {})])
            const reactions: StaffMessageReactions = {}
            emojis.forEach((emoji) => {
                const others = (incoming.reactions?.[emoji] ?? []).filter((id) => id !== userId)
                const reactors = (local.reactions?.[emoji] ?? []).includes(userId) ? [...others, userId] : others
                if (reactors.length) reactions[emoji] = reactors
            })

            this.replaceMessage({ ...incoming, reactions })
        },

        keepUnread(key: string) {
            this.keptUnread[key] = true
        },

        releaseKeptUnread() {
            this.keptUnread = {}
        },

        isKeptUnread(key: string): boolean {
            return !!this.keptUnread[key]
        },

        async markUnread(ulid: string, messageId: number | null = null): Promise<number | null> {
            try {
                const { data } = await axios.post(route("grp.chat.staff.conversations.unread", ulid), { message_id: messageId })
                const conversation = this.conversationByUlid(ulid)
                if (conversation) {
                    conversation.unread_count = data.unread_count
                    conversation.has_mention = data.has_mention
                    conversation.badge_count = null
                    conversation.mention_count = null
                }
                if (data.unread_count > 0) this.keepUnread("dm-" + ulid)
                refreshVerbaCountsSoon()
                return data.unread_count
            } catch {
                notify({ title: ctrans("Could not mark as unread, try again"), type: "error" })
                return null
            }
        },

        async markRead(ulid: string) {
            if (this.keptUnread["dm-" + ulid]) return
            const conversation = this.conversationByUlid(ulid)
            if (conversation) this.clearUnread(conversation)
            try {
                await axios.post(route("grp.chat.staff.conversations.read", ulid))
                refreshVerbaCountsSoon()
            } catch { }
        },

        bumpConversation(ulid: string, message: StaffMessage) {
            const conversation = this.conversationByUlid(ulid)
            if (!conversation) return
            conversation.last_message_at = message.created_at
            conversation.last_message = previewOf(message)
            conversation.last_message_is_voice = Boolean(message.voice)
            conversation.last_message_user_id = message.user_id
            const index = this.conversations.indexOf(conversation)
            if (index > 0) {
                this.conversations.splice(index, 1)
                this.conversations.unshift(conversation)
            }
        },

        replaceMessage(message: StaffMessage) {
            const list = this.messagesByUlid[message.conversation_ulid]
            if (!list) {
                const conversation = this.conversationByUlid(message.conversation_ulid)
                if (conversation && conversation.last_message_at === message.created_at) conversation.last_message = previewOf(message)
                return
            }
            list.forEach((m) => {
                if (m.reply_to?.id === message.id) m.reply_to = { ...m.reply_to, text: message.body.slice(0, 140) }
            })
            const index = list.findIndex((m) => m.id === message.id)
            if (index !== -1) {
                list[index] = message
                this.cacheChatSoon(message.conversation_ulid)
                const conversation = this.conversationByUlid(message.conversation_ulid)
                if (conversation && index === list.length - 1) conversation.last_message = previewOf(message)
            }
        },

        removeMessage(ulid: string, id: number) {
            const list = this.messagesByUlid[ulid]
            if (!list) {
                this.fetchConversations().catch(() => {})
                return
            }
            list.forEach((m) => {
                if (m.reply_to?.id === id) m.reply_to = null
            })
            const index = list.findIndex((m) => m.id === id)
            if (index === -1) return
            list.splice(index, 1)
            this.cacheChatSoon(ulid)
            const conversation = this.conversationByUlid(ulid)
            if (conversation && index === list.length) conversation.last_message = list.length ? previewOf(list[list.length - 1]) : null
        },

        handleIncoming(message: StaffMessage) {
            const ulid = message.conversation_ulid
            const showsWindows = !(this.usesTabs && isVerbaPage())
            const isOpen = (showsWindows && this.openWindows.some((w) => w.ulid === ulid && !w.minimised)) || this.fullViewUlid === ulid
            const myId = usePage().props?.auth?.user?.id
            if (message.is_important && message.user_id !== myId) this.aikuImportantArrived++

            const alertMessage = () => (isVerbaDesktopOpen() && !this.conversationByUlid(ulid)?.context_type) || alertOnce({
                event: "colleague",
                key: `staff:${message.id}`,
                title: nicknameOf(message.user_id) ?? message.user_name,
                body: message.voice ? `🎤 ${message.body || ctrans("Voice message")}` : previewOf(message) ?? "",
                tag: `staff-${ulid}`,
                sound: chosenAlertSound("colleague"),
                spoken: ctrans("You have a message from :name", { name: nicknameOf(message.user_id) ?? message.user_name }),
                url: route("grp.chat.staff.show", ulid),
                isPushed: isPushedToMe(message, this.conversationByUlid(ulid)),
                quietForMs: 5 * 60_000,
                onOpen: () => this.openConversation(ulid),
            })

            let conversation = this.conversationByUlid(ulid)
            if (!conversation) {
                this.fetchConversations().then(() => {
                    const fetched = this.conversationByUlid(ulid)
                    if (fetched && message.user_id !== myId) {
                        this.tabUnreadVerbs()
                        if (alertWayIsOn("colleague", "popup") && !fetched.is_muted) this.showAsBubble(ulid)
                        if (popsUp(message, fetched)) alertMessage()
                    }
                })
                return
            }

            if (isHiddenChat(conversation) && message.user_id !== myId) {
                this.fetchConversations().catch(() => { })
            }

            const list = this.messagesByUlid[ulid]
            if (list && !list.some((m) => m.id === message.id)) {
                const pendingIndex = message.user_id === myId
                    ? list.findIndex((m) => m.client_status === "sending" && m.body === message.body)
                    : -1

                if (pendingIndex === -1) {
                    list.push(message)
                } else {
                    list[pendingIndex] = message
                }
                this.cacheChatSoon(ulid)
            }

            const wasWaitingForReply = conversation.last_message_user_id === myId
            this.bumpConversation(ulid, message)

            if (message.user_id !== myId && wasWaitingForReply && this.usesTabs && !(isVerbaDesktopOpen() && !conversation.context_type) && !this.openWindows.some((w) => w.ulid === ulid)) {
                this.openWindows.push({ ulid, minimised: true })
            }

            if (message.user_id !== myId && isOpen && document.hasFocus()) {
                this.markRead(ulid)
            }

            if (message.user_id !== myId) {
                this.forgetTyping(ulid, message.user_id)
                if (!(isOpen && document.hasFocus())) this.queueDelivered(ulid)
                const isMentioned = !!message.mentions?.includes(myId)
                const isQuietCallEntry = !!message.call && message.call.outcome !== "missed"

                if (!(isOpen && document.hasFocus()) && !isQuietCallEntry) {
                    if (countsEveryMessage(conversation) || isMentioned) conversation.badge_count = badgeOf(conversation) + 1
                    if (isMentioned) conversation.mention_count = mentionsOf(conversation) + 1
                    conversation.unread_count = (conversation.unread_count || 0) + 1
                }
                if (!isOpen && !isQuietCallEntry) {
                    this.tabUnreadVerbs()
                    if (alertWayIsOn("colleague", "popup") && !conversation.is_muted) this.showAsBubble(ulid)
                }
                if (isMentioned) {
                    conversation.has_mention = true
                }

                const isSeen = (isOpen && document.hasFocus()) || isOpenInFront(ulid)
                if (popsUp(message, conversation) && !isSeen && !isQuietCallEntry) {
                    alertMessage()
                }
            }
        },

        slackDirectConversation(channelId: number): StaffConversation | undefined {
            const otherId = Object.entries(this.slackDirects).find(([, direct]) => direct.channel_id === channelId)?.[0]
            const myId = currentUserId()
            return otherId === undefined ? undefined : this.conversations.find((c) => c.type === "dm" && !c.context_type && c.participants.some((p) => String(p.id) === otherId) && c.participants.some((p) => p.id === myId))
        },

        async slackDirectArrived(channelId: number, ts: string, authorId: number | null | undefined) {
            const myId = currentUserId()
            await this.loadSlackDirects()
            let conversation = this.slackDirectConversation(channelId)
            const isWithColleague = Object.values(this.slackDirects).some((direct) => direct.channel_id === channelId)
            if (!conversation && isWithColleague && !slackDirectsLookedUp.has(channelId)) {
                await this.fetchConversations()
                slackDirectsLookedUp.add(channelId)
                conversation = this.slackDirectConversation(channelId)
            }
            if (!conversation) return

            const ulid = conversation.ulid
            conversation.last_message_at = new Date().toISOString()
            conversation.last_message_user_id = authorId ?? null
            const index = this.conversations.indexOf(conversation)
            if (index > 0) {
                this.conversations.splice(index, 1)
                this.conversations.unshift(conversation)
            }
            if (!authorId || authorId === myId) return

            const showsWindows = !(this.usesTabs && isVerbaPage())
            const isOpen = (showsWindows && this.openWindows.some((w) => w.ulid === ulid && !w.minimised)) || this.fullViewUlid === ulid
            if (!isOpen && alertWayIsOn("colleague", "popup") && !conversation.is_muted) this.showAsBubble(ulid)

            const isSeen = (isOpen && document.hasFocus()) || isOpenInFront(ulid)
            const wantsDirect = pushChoices()?.direct ?? true
            if (!isAlerting(conversation) || !wantsDirect || isSeen || (isVerbaDesktopOpen() && !conversation.context_type)) return
            const name = nicknameOf(authorId) ?? conversation.participants.find((p) => p.id === authorId)?.name ?? conversation.name ?? ""
            alertOnce({
                event: "colleague",
                key: `slack:${channelId}:${ts}`,
                title: name,
                body: ctrans("New message"),
                tag: `staff-${ulid}`,
                sound: chosenAlertSound("colleague"),
                spoken: ctrans("You have a message from :name", { name }),
                url: route("grp.chat.staff.show", ulid),
                isPushed: !!pushChoices()?.direct,
                quietForMs: 5 * 60_000,
                onOpen: () => this.openConversation(ulid),
            })
        },

        async toggleMute(ulid: string) {
            const conversation = this.conversationByUlid(ulid)
            if (!conversation) return
            const isMuted = !conversation.is_muted
            applyMute(conversation, isMuted)
            try {
                await axios.post(route("grp.chat.staff.conversations.mute", ulid), { is_muted: isMuted })
                if (conversation.slack_attached) window.dispatchEvent(new CustomEvent("verba:slack-desks-changed"))
                if (conversation.slack_attached && this.slackDesksFetched) this.loadSlackDesks()
                refreshVerbaCountsSoon()
            } catch {
                applyMute(conversation, !isMuted)
            }
        },

        handleArchivedByOther(e: { conversation_ulid: string; user_id: number; user_name: string }) {
            const note: ArchivedNote = {
                id: 'note-' + Date.now(),
                text: e.user_name + ' ' + ctrans('has closed the chat for now'),
                created_at: new Date().toISOString(),
            }
            if (!this.notesByUlid[e.conversation_ulid]) {
                this.notesByUlid[e.conversation_ulid] = []
            }
            this.notesByUlid[e.conversation_ulid].push(note)
        },
    },
})

if (typeof window !== "undefined") {
    window.addEventListener("focus", () => getActivePinia() && useStaffMessaging().readOnReturn())
}
