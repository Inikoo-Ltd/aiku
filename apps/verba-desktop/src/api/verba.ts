import { phrase, t } from "../i18n"
import { slackNameOf } from "../state/emojiData"
import { AikuUnreachable, ApiError, UserFacingError, apiRequest } from "./http"
import { invoke } from "@tauri-apps/api/core"
import { fetch as nativeFetch } from "@tauri-apps/plugin-http"
import type {
    DirectRoutePage,
    StaffAlertSummary,
    Avatar,
    TeamRoom,
    ChatStats,
    Conversation,
    ConversationList,
    Coworker,
    FilesLinksItem,
    Gif,
    Message,
    MessageDraft,
    Profile,
    RealtimeServer,
    ScheduledMessage,
    SlackDeskMember,
    SearchHit,
    SignedInUser,
    ActivityItem,
    HomeFeed,
    SlackBookmark,
    SlackDesks,
    SlackMessage,
    SlackMessagePage,
    SlackSearchHit,
    TaskOptions,
    TicketMatch,
    VerbaSettings,
} from "./types"

export type SignInResult =
    | { kind: "signed-in", token: string, user: SignedInUser }
    | { kind: "code-needed" }
    | { kind: "two-factor-setup-needed" }
    | { kind: "app-key-rejected" }
    | { kind: "rejected", message: string }

interface LoginResponse {
    token: string
    user: { id: number, username: string, contact_name?: string | null }
}

export async function signIn(username: string, password: string, deviceName: string, oneTimePassword?: string): Promise<SignInResult> {
    try {
        const response = await apiRequest<LoginResponse>("POST", "login", {
            username,
            password,
            device_name: deviceName,
            one_time_password: oneTimePassword || undefined,
        })
        return {
            kind: "signed-in",
            token: response.token,
            user: { id: response.user.id, username: response.user.username, name: response.user.contact_name || response.user.username },
        }
    } catch (error) {
        if (!(error instanceof ApiError)) {
            throw error
        }
        if (error.status === 404) {
            return { kind: "app-key-rejected" }
        }
        if (error.body.code === "otp_required") {
            return { kind: "code-needed" }
        }
        if (error.body.code === "two_factor_setup_required") {
            return { kind: "two-factor-setup-needed" }
        }
        return { kind: "rejected", message: firstProblemOf(error) }
    }
}

export interface BrowserSignInStart {
    request_id: string
    poll_secret: string
    code: string
    approve_url: string
    expires_in: number
}

export type BrowserSignInCheck =
    | { kind: "signed-in", token: string, user: SignedInUser }
    | { kind: "pending" }
    | { kind: "expired" }

export const startBrowserSignIn = (deviceName: string) =>
    apiRequest<BrowserSignInStart>("POST", "verba/desktop-sign-in", { device_name: deviceName })

export async function checkBrowserSignIn(requestId: string, pollSecret: string): Promise<BrowserSignInCheck> {
    try {
        const response = await apiRequest<Partial<LoginResponse> & { status?: string }>("POST", "verba/desktop-sign-in/claim", { request_id: requestId, poll_secret: pollSecret })
        if (!response.token || !response.user) {
            return { kind: "pending" }
        }
        return {
            kind: "signed-in",
            token: response.token,
            user: { id: response.user.id, username: response.user.username, name: response.user.contact_name || response.user.username },
        }
    } catch (error) {
        if (error instanceof ApiError && (error.status === 410 || error.status === 404)) {
            return { kind: "expired" }
        }
        throw error
    }
}

const STATUS_PROBLEMS: Record<number, string> = {
    400: phrase("aiku could not understand that request"),
    401: phrase("Your session has ended. Sign in again"),
    403: phrase("You do not have access to this"),
    404: phrase("This no longer exists, or you cannot see it"),
    408: phrase("aiku took too long to answer. Try again"),
    409: phrase("Someone changed this at the same time. Reload and try again"),
    413: phrase("This is too big to send"),
    419: phrase("Your session expired. Try again"),
    423: phrase("This is locked right now"),
    429: phrase("Too many tries in a short time. Wait a moment and try again"),
    500: phrase("aiku had a problem. Try again in a moment"),
    502: phrase("aiku is not reachable right now. Try again in a moment"),
    503: phrase("aiku is being updated. Try again in a minute"),
    504: phrase("aiku took too long to answer. Try again"),
}

const FIELD_NOUNS: Record<string, { noun: string, thing: string }> = {
    user_ids: { noun: phrase("at least one person"), thing: phrase("The person") },
    member_ids: { noun: phrase("at least one person"), thing: phrase("The person") },
    users: { noun: phrase("at least one person"), thing: phrase("The person") },
    user_id: { noun: phrase("a person"), thing: phrase("The person") },
    participants: { noun: phrase("at least one person"), thing: phrase("The person") },
    body: { noun: phrase("a message"), thing: phrase("The message") },
    text: { noun: phrase("a message"), thing: phrase("The message") },
    message: { noun: phrase("a message"), thing: phrase("The message") },
    name: { noun: phrase("a name"), thing: phrase("The name") },
    title: { noun: phrase("a name"), thing: phrase("The name") },
    topic: { noun: phrase("a topic"), thing: phrase("The topic") },
    description: { noun: phrase("a description"), thing: phrase("The description") },
    purpose: { noun: phrase("a description"), thing: phrase("The description") },
    attachments: { noun: phrase("a file"), thing: phrase("The file") },
    files: { noun: phrase("a file"), thing: phrase("The file") },
    file: { noun: phrase("a file"), thing: phrase("The file") },
    voice: { noun: phrase("a voice note"), thing: phrase("The voice note") },
    email: { noun: phrase("an email address"), thing: phrase("The email address") },
    password: { noun: phrase("your password"), thing: phrase("Your password") },
    username: { noun: phrase("your username"), thing: phrase("Your username") },
    code: { noun: phrase("the code"), thing: phrase("The code") },
    otp: { noun: phrase("the code"), thing: phrase("The code") },
    send_at: { noun: phrase("a time"), thing: phrase("The time") },
    remind_at: { noun: phrase("a time"), thing: phrase("The time") },
    at: { noun: phrase("a time"), thing: phrase("The time") },
    until: { noun: phrase("an end time"), thing: phrase("The end time") },
    emoji: { noun: phrase("an emoji"), thing: phrase("The emoji") },
    link: { noun: phrase("a link"), thing: phrase("The link") },
    url: { noun: phrase("a link"), thing: phrase("The link") },
    reason: { noun: phrase("a reason"), thing: phrase("The reason") },
    q: { noun: phrase("something to search for"), thing: phrase("The search") },
    query: { noun: phrase("something to search for"), thing: phrase("The search") },
    key: { noun: phrase("an item"), thing: phrase("The item") },
}

const PERSON_FIELDS = new Set(["user_ids", "member_ids", "users", "user_id", "participants"])

function nounsForField(field: string): { noun: string, thing: string } {
    const base = field.split(".")[0]
    const known = FIELD_NOUNS[base]
    if (known) {
        return { noun: t(known.noun), thing: t(known.thing) }
    }
    const name = base.replace(/_ids?$/, "").replace(/_/g, " ")
    return { noun: t("the :name", { name }), thing: t("The :name", { name }) }
}

function plainFieldProblem(field: string, message: string): string {
    const { noun, thing } = nounsForField(field)
    const isPerson = PERSON_FIELDS.has(field.split(".")[0])
    let match: RegExpMatchArray | null
    if (/field is required|must be present|must not be empty/i.test(message)) {
        return t("Please add :thing first.", { thing: noun })
    }
    if (/selected .* is invalid|is invalid/i.test(message)) {
        return isPerson ? t("One of the people you picked cannot be added. Remove them and try again.") : t(":thing cannot be used. Pick another and try again.", { thing })
    }
    if ((match = message.match(/must be at least (\d+) characters/i))) {
        return t(":thing needs at least :count characters.", { thing, count: match[1] })
    }
    if ((match = message.match(/(?:not be greater than|not exceed|may not be greater than) (\d+) characters/i))) {
        return t(":thing is too long. Keep it under :count characters.", { thing, count: match[1] })
    }
    if ((match = message.match(/(?:not have more than|at most) (\d+) items/i))) {
        return isPerson ? t("Too many people. Pick up to :count.", { count: match[1] }) : t("Too many picked. Choose up to :count.", { count: match[1] })
    }
    if ((match = message.match(/must have at least (\d+) items/i))) {
        return isPerson ? t("Pick at least :count people.", { count: match[1] }) : t("Pick at least :count.", { count: match[1] })
    }
    if (/kilobytes/i.test(message)) {
        return t("That file is too big to send.")
    }
    if (/must be a file|must be an image|must be a file of type|mimes|mimetypes/i.test(message)) {
        return t("That kind of file cannot be sent here.")
    }
    if (/valid email/i.test(message)) {
        return t("That email address does not look right.")
    }
    if (/valid URL/i.test(message)) {
        return t("That link does not look right. Check it starts with https://")
    }
    if (/has already been taken/i.test(message)) {
        return t(":thing is already in use. Try another.", { thing })
    }
    if (/must be a date after|after or equal to now|after now/i.test(message)) {
        return t("Pick a time in the future.")
    }
    if (/must be a (valid )?date/i.test(message)) {
        return t("That date or time does not look right.")
    }
    if (/^The .+ (field|must|may)/i.test(message)) {
        return t(":thing is not right. Check it and try again.", { thing })
    }
    return message
}

const TECHNICAL_TEXT = /SQLSTATE|Exception|member function|on null|Undefined (array key|variable|index|offset|property)|Attempt to read property|Class "|Stack trace|Connection:|SQL:|\.php\b|vendor\/|\b(select|insert into|update|delete from)\b .+\b(from|set|where|values)\b|\bline \d+\b|#\d+ \//i
const GENERIC_SERVER_TEXT = /^(Server Error|Unauthenticated\.|Forbidden|Not Found|Too Many Attempts\.)$/i

export const isPlainForPeople = (text: string) => text.length <= 240 && !TECHNICAL_TEXT.test(text)

function logHiddenProblem(error: unknown) {
    const detail = error instanceof ApiError ? `${error.status} ${String(error.body.message ?? "")}` : `${(error as Error)?.name ?? "Error"}: ${(error as Error)?.message ?? String(error)}`
    void invoke("report_problem", { message: `[hidden from the user] ${detail}`.slice(0, 2000) }).catch(() => undefined)
}

export function firstProblemOf(error: unknown): string {
    if (error instanceof UserFacingError) {
        return error.message
    }
    if (error instanceof AikuUnreachable) {
        return t("aiku cannot be reached. Check your connection")
    }
    if (error instanceof ApiError) {
        const fieldErrors = error.body.errors as Record<string, string[]> | undefined
        const firstField = fieldErrors ? Object.entries(fieldErrors).find(([, messages]) => messages?.length) : undefined
        if (firstField && isPlainForPeople(firstField[1][0])) {
            return plainFieldProblem(firstField[0], firstField[1][0])
        }
        const message = typeof error.body.message === "string" ? error.body.message : ""
        const serverMessage = error.status >= 400 && error.status < 500 && message && !GENERIC_SERVER_TEXT.test(message) && isPlainForPeople(message) ? message : null
        if (!serverMessage) {
            logHiddenProblem(error)
        }
        const knownProblem = STATUS_PROBLEMS[error.status] ?? (error.status >= 500 ? STATUS_PROBLEMS[500] : null)
        const known = knownProblem ? t(knownProblem) : null
        return t(":message (error :status)", { message: serverMessage ?? known ?? t("Something went wrong"), status: error.status })
    }
    logHiddenProblem(error)
    return t("Something went wrong")
}

export const signOut = () => apiRequest<unknown>("POST", "logout", {})

export const loadProfile = () => apiRequest<{ data: Profile }>("GET", "profile").then((response) => response.data)

export const loadRealtimeServer = () => apiRequest<{ data: RealtimeServer | null }>("GET", "realtime").then((response) => response.data)

export const authorizeChannel = (socketId: string, channelName: string) =>
    apiRequest<{ auth: string }>("POST", "broadcasting/auth", { socket_id: socketId, channel_name: channelName }).then((response) => response.auth)

export const loadVerbaSettings = () => apiRequest<{ data: VerbaSettings }>("GET", "verba/settings").then((response) => response.data)

export const updateVerbaSettings = (changes: Record<string, unknown>) =>
    apiRequest<{ data: VerbaSettings }>("PATCH", "verba/settings", changes).then((response) => response.data)

export const loadConversations = () => apiRequest<ConversationList>("GET", "verba/conversations")

export const loadMessages = (ulid: string, options: { beforeId?: number, marksRead: boolean }) =>
    apiRequest<{ data: Message[] }>("GET", `verba/conversations/${ulid}/messages?mark_read=${options.marksRead ? 1 : 0}${options.beforeId ? `&before_id=${options.beforeId}` : ""}`).then((response) => response.data)

export const reportVoicePlayed = (messageId: number) => apiRequest<unknown>("POST", `verba/messages/${messageId}/voice/listened`)

export const reportSlackVoicePlayed = (messageId: number) => apiRequest<unknown>("POST", `verba/slack/messages/${messageId}/voice/listened`)

export const loadDirectRoutePage = (ulid: string) => apiRequest<DirectRoutePage>("GET", `verba/conversations/${ulid}/slack-messages`)

export const openSlackDirect = (ulid: string) => apiRequest<DirectRoutePage>("POST", `verba/conversations/${ulid}/slack-direct`, {})

export interface OutgoingMessage {
    body?: string
    parentId?: number | null
    files?: File[]
    voice?: { file: Blob, seconds: number } | null
    threadTs?: string | null
    alsoToChannel?: boolean
    notifyEveryone?: boolean
    key?: string
}

export function sendMessage(ulid: string, outgoing: OutgoingMessage) {
    const fields = new FormData()
    if (outgoing.key) {
        fields.append("idempotency_key", outgoing.key)
    }
    if (outgoing.body?.trim()) {
        fields.append("body", outgoing.body.trim())
    }
    if (outgoing.parentId) {
        fields.append("parent_id", String(outgoing.parentId))
    }
    outgoing.files?.forEach((file) => fields.append("attachments[]", file, file.name))
    if (outgoing.voice) {
        fields.append("voice", outgoing.voice.file, "voice-note.webm")
        fields.append("voice_duration", String(Math.round(outgoing.voice.seconds)))
    }
    return apiRequest<{ data: Message }>("POST", `verba/conversations/${ulid}/messages`, fields).then((response) => response.data)
}

export const startConversation = (userIds: number[], name?: string) =>
    apiRequest<{ data: Conversation }>("POST", "verba/conversations", { user_ids: userIds, name: name || undefined }).then((response) => response.data)

const deskOf = (response: { data: Conversation }) => response.data

export const inviteToDesk = (ulid: string, userIds: number[]) =>
    apiRequest<{ data: Conversation, not_invited?: string | null }>("POST", `verba/conversations/${ulid}/members`, { user_ids: userIds })

export const removeFromDesk = (ulid: string, userId: number) => apiRequest<{ data: Conversation }>("DELETE", `verba/conversations/${ulid}/members/${userId}`).then(deskOf)

export const leaveDesk = (ulid: string) => apiRequest<{ ok: boolean }>("POST", `verba/conversations/${ulid}/leave`, {})

export const saveDeskSettings = (ulid: string, membersCanInvite: boolean) =>
    apiRequest<{ data: Conversation }>("PATCH", `verba/conversations/${ulid}/settings`, { members_can_invite: membersCanInvite }).then(deskOf)

export function saveDeskPhoto(ulid: string, photo: File) {
    const fields = new FormData()
    fields.append("image", photo, photo.name)
    return apiRequest<{ data: Conversation }>("POST", `verba/conversations/${ulid}/image`, fields).then(deskOf)
}

export const removeDeskPhoto = (ulid: string) => apiRequest<{ data: Conversation }>("DELETE", `verba/conversations/${ulid}/image`).then(deskOf)

export const markConversationRead = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/read`, {})

export const markConversationUnread = (ulid: string, messageId: number | null = null) =>
    apiRequest<{ unread_count: number, has_mention: boolean }>("POST", `verba/conversations/${ulid}/unread`, { message_id: messageId })

export const markMessagesDelivered = () => apiRequest<unknown>("POST", "verba/delivered", {})

export const sendTyping = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/typing`, {})

export const setWatching = (ulid: string, isWatching: boolean) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/watch`, { is_watching: isWatching })

export const setMuted = (ulid: string, isMuted: boolean) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/mute`, { is_muted: isMuted })

export const archiveConversation = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/archive`, {})

export type LeaverWithChats = { id: number, name: string, username: string, direct_chats: number, group_chats: number }

export const loadLeaversWithChats = () => apiRequest<{ data: LeaverWithChats[] }>("GET", "verba/leavers").then((response) => response.data)

export const archiveLeaverChats = (userId: number) =>
    apiRequest<{ direct_chats: number, group_chats: number }>("POST", `verba/leavers/${userId}/archive-chats`, {})

export const toggleReaction = (messageId: number, emoji: string) =>
    apiRequest<{ data: Message }>("POST", `verba/messages/${messageId}/reactions`, { emoji }).then((response) => response.data)

export const askToJoinSlackChannel = (channelId: number) => apiRequest<{ requested: boolean }>("POST", `verba/groups/slack/${channelId}/join-request`)

export const editStaffMessage = (messageId: number, body: string) =>
    apiRequest<{ data: Message }>("PATCH", `verba/messages/${messageId}`, { body }).then((response) => response.data)

export const deleteStaffMessage = (messageId: number) => apiRequest<unknown>("DELETE", `verba/messages/${messageId}`)

export const forwardSlackMessage = (channelId: number, ts: string, conversationUlid: string, key: string) =>
    apiRequest<{ message: Message | null, sends_to?: "slack" | "aiku" }>("POST", `verba/slack/${channelId}/forward`, { ts, conversation: conversationUlid, idempotency_key: key })
export const forwardMessage = (messageId: number, conversationUlid: string, key: string) =>
    apiRequest<{ data: Message, sends_to?: "slack" | "aiku" }>("POST", `verba/messages/${messageId}/forward`, { conversation: conversationUlid, idempotency_key: key })

export const remindAbout = (messageId: number, remindAt: string) => apiRequest<{ remind_at: string }>("POST", `verba/messages/${messageId}/reminders`, { remind_at: remindAt })

export function transcribeVoice(voice: Blob) {
    const fields = new FormData()
    fields.append("voice", voice, "voice-note.webm")
    return apiRequest<{ text: string }>("POST", "verba/voice/transcribe", fields).then((response) => response.text)
}

export const searchConversation = (ulid: string, query: string) =>
    apiRequest<{ items: SearchHit[], has_more: boolean }>("GET", `verba/conversations/${ulid}/search?q=${encodeURIComponent(query)}`)

export type ChatPlace = { kind: "verba", ulid: string } | { kind: "slack", id: number }

export const chatPathOf = (place: ChatPlace) => (place.kind === "verba" ? `conversations/${place.ulid}` : `slack/${place.id}`)

export function loadFilesAndLinks(place: ChatPlace, kind: string, sort: string, query: string, cursor?: number | null) {
    const parameters = new URLSearchParams({ kind, sort })
    if (query) {
        parameters.set("q", query)
    }
    if (cursor) {
        parameters.set("cursor", String(cursor))
    }
    return apiRequest<{ items: FilesLinksItem[], next_cursor: number | null }>("GET", `verba/${chatPathOf(place)}/files-links?${parameters}`)
}

export const loadChatStats = (place: ChatPlace, range: string) => apiRequest<ChatStats>("GET", `verba/${chatPathOf(place)}/stats?range=${range}`)

export const loadScheduled = () => apiRequest<{ data: ScheduledMessage[] }>("GET", "verba/scheduled").then((response) => response.data)

export const scheduleMessage = (ulid: string, text: string, sendAt: string, parentId: number | null | undefined, key: string) =>
    apiRequest<{ data: ScheduledMessage }>("POST", `verba/conversations/${ulid}/scheduled`, { text, send_at: sendAt, parent_id: parentId || undefined, idempotency_key: key }).then((response) => response.data)

export const loadSlackMembers = (channelId: number) => apiRequest<SlackDeskMember[]>("GET", `verba/slack/${channelId}/members`)

export const scheduleSlackMessage = (channelId: number, text: string, sendAt: string, options: { notifyEveryone?: boolean, threadTs?: string | null, alsoToChannel?: boolean, key: string }) =>
    apiRequest<{ data: ScheduledMessage }>("POST", `verba/slack/${channelId}/scheduled`, { text, send_at: sendAt, notify_everyone: options.notifyEveryone || undefined, thread_ts: options.threadTs || undefined, also_to_channel: options.alsoToChannel || undefined, idempotency_key: options.key }).then((response) => response.data)

export const rescheduleMessage = (id: number, sendAt: string, text?: string) =>
    apiRequest<{ data: ScheduledMessage }>("PATCH", `verba/scheduled/${id}`, { send_at: sendAt, text }).then((response) => response.data)

export const cancelScheduled = (id: number) => apiRequest<unknown>("DELETE", `verba/scheduled/${id}`)

export const sendScheduledNow = (id: number) => apiRequest<unknown>("POST", `verba/scheduled/${id}/send`, {})

export const searchGifs = (query: string, page?: number | null) =>
    apiRequest<{ data: Gif[], next: number | null }>("GET", `verba/gifs?q=${encodeURIComponent(query)}${page ? `&page=${page}` : ""}`)

export const loadCoworkers = () => apiRequest<{ data: Coworker[], me: MyPresence }>("GET", "verba/coworkers")

export const polishText = (text: string) => apiRequest<{ status: "polished" | "unchanged" | "kept", text: string }>("POST", "verba/polish", { text, channel: "verba" })

export type MessageSource = "verba" | "slack"

export const remindAboutSlack = (channelId: number, ts: string, remindAt: string) => apiRequest<{ remind_at: string }>("POST", `verba/slack/${channelId}/reminders`, { ts, remind_at: remindAt })

export const loadMessageDraft = (source: MessageSource, messageId: number) => apiRequest<MessageDraft>("GET", `verba/message-records/${source}/${messageId}/draft`)

export interface TicketFields {
    subject: string
    description: string
    priority: string
    type: string
    kind: string
    module: string
    referenceUrl: string
    isMutedForMe: boolean
    pictures: File[]
}

export function raiseTicketFromMessage(source: MessageSource, messageId: number, fields: TicketFields, isCopyConfirmed: boolean) {
    const form = new FormData()
    const values = { subject: fields.subject, description: fields.description, priority: fields.priority, type: fields.type, kind: fields.kind, module: fields.module, reference_url: fields.referenceUrl, reporter_muted: fields.isMutedForMe ? "1" : "", confirm_copy: isCopyConfirmed ? "1" : "" }
    Object.entries(values).forEach(([key, value]) => value && form.append(key, value))
    fields.pictures.forEach((picture) => form.append("images[]", picture, picture.name))
    return apiRequest<{ reference: string }>("POST", `verba/message-records/${source}/${messageId}/ticket`, form)
}

export const addMessageToTicket = (source: MessageSource, messageId: number, ticketReference: string, isWholeThread: boolean, isCopyConfirmed: boolean) =>
    apiRequest<{ reference: string }>("POST", `verba/message-records/${source}/${messageId}/ticket-comment`, { ticket: ticketReference, whole_thread: isWholeThread || undefined, confirm_copy: isCopyConfirmed || undefined })

export const searchTickets = (query: string) => apiRequest<TicketMatch[]>("GET", `verba/tickets/search?search=${encodeURIComponent(query)}`)

export const loadTaskOptions = () => apiRequest<TaskOptions>("GET", "verba/tasks/options")

export const createTaskFromMessage = (source: MessageSource, messageId: number, fields: { subject: string, description: string, assignee_id?: number | null, department?: string | null, priority?: string, due_at?: string | null }, isCopyConfirmed: boolean) =>
    apiRequest<{ data: { reference: string } }>("POST", "verba/tasks", { ...fields, [source === "slack" ? "source_slack_message_id" : "source_message_id"]: messageId, confirm_copy: isCopyConfirmed || undefined }).then((response) => response.data)

export const loadSlackDesks = () => apiRequest<{ data: SlackDesks }>("GET", "verba/slack-desks").then((response) => response.data)

export const loadSlackMessages = (channelId: number, cursor?: string | null) =>
    apiRequest<SlackMessagePage>("GET", `verba/slack/${channelId}/messages${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""}`)

export interface MyPresence {
    focus_until?: string | null
    quiet_hours?: { from: string, to: string } | null
    staff_status?: { emoji?: string | null, text?: string | null, until?: string | null, clear_after?: string | null } | null
}

export const loadMyPresence = () => apiRequest<{ me: MyPresence }>("GET", "verba/coworkers?presence=1").then((response) => response.me)

export const updatePresence = (changes: { staff_status?: MyPresence["staff_status"], focus_minutes?: number, quiet_hours?: MyPresence["quiet_hours"] }) =>
    apiRequest<{ data: MyPresence }>("PATCH", "verba/presence", changes).then((response) => response.data)

export interface PersonCard {
    id: number
    name: string
    is_me: boolean
    avatar?: Avatar | null
    organisations?: { slug: string, code: string, name: string }[]
    last_active_at?: number | null
    slack_active?: boolean
    status?: { emoji?: string | null, text?: string | null } | null
    quiet_until?: string | null
    leave_until?: string | null
    timezone?: string | null
    workplace?: { name: string, locality: string | null, area: string | null, country_code: string | null } | null
    is_outside_hours?: boolean
}

export const loadPersonCard = (userId: number) => apiRequest<{ data: PersonCard }>("GET", `verba/people/${userId}`).then((response) => response.data)

export const setNickname = (userId: number, nickname: string | null) =>
    apiRequest<{ nicknames: Record<string, string> }>("POST", `verba/people/${userId}/nickname`, { nickname }).then((response) => response.nicknames)

export const setChatWallpaper = (target: { conversation_ulid?: string, slack_channel_id?: number }, pattern: string | null, colour: string | null) =>
    apiRequest<{ wallpaper: unknown, is_set: boolean }>("POST", "verba/wallpaper", { ...target, pattern, colour })

export const loadTeamRoom = (ulid: string) => apiRequest<TeamRoom>("GET", `verba/conversations/${ulid}/team-room`)

export type TeamVoteKind = "name" | "crest" | "independence"

export type TeamVoteOption = { name: string } | { region: string } | { crest: { colour: string, icon: string | null, initials: string | null }, logo: File | null }

function teamVoteBody(option: TeamVoteOption, extra: Record<string, string | number | undefined> = {}) {
    if (!("crest" in option) || !option.logo) {
        return { ...extra, ...("crest" in option ? { crest: option.crest } : option) }
    }
    const form = new FormData()
    const values = { ...extra, "crest[colour]": option.crest.colour, "crest[icon]": option.crest.icon, "crest[initials]": option.crest.initials }
    Object.entries(values).forEach(([key, value]) => value && form.append(key, String(value)))
    form.append("logo", option.logo, option.logo.name)
    return form
}

export const proposeTeamVote = (ulid: string, kind: TeamVoteKind, option: TeamVoteOption, organisationId?: number) =>
    apiRequest<unknown>("POST", `verba/conversations/${ulid}/team-votes`, teamVoteBody(option, { kind, organisation_id: organisationId }))

export const addTeamVoteOption = (referendumId: number, option: TeamVoteOption) => apiRequest<unknown>("POST", `verba/team-votes/${referendumId}/options`, teamVoteBody(option))

export const castTeamVote = (referendumId: number, optionId: number) => apiRequest<unknown>("POST", `verba/team-votes/${referendumId}/vote`, { option_id: optionId })

export const decideApproval = (approvalUlid: string, approve: boolean) => apiRequest<{ status: string }>("POST", `verba/approvals/${approvalUlid}`, { approve })

export const shareAnswer = (questionUlid: string) => apiRequest<{ shared: boolean }>("POST", `verba/questions/${questionUlid}/share`, {})

export const loadHome = () => apiRequest<HomeFeed>("GET", "verba/home")

export const loadActivity = (kind: string, before?: string | null) =>
    apiRequest<{ items: ActivityItem[], next_before: string | null }>("GET", `verba/activity/items?kind=${kind}${before ? `&before=${encodeURIComponent(before)}` : ""}`)

export const loadActivityUnread = () => apiRequest<{ unread: number, call_summaries: number, missed_calls: number }>("GET", "verba/activity/unread")

export const markActivitySeen = () => apiRequest<unknown>("POST", "verba/activity/seen", {})

export const markActivityRead = (key: string) => apiRequest<unknown>("POST", "verba/activity/read", { key })

export const loadSlackPage = (channelId: number, options: { cursor?: string | null, around?: string | null } = {}) => {
    const parameters = new URLSearchParams()
    if (options.cursor) {
        parameters.set("cursor", options.cursor)
    } else if (options.around) {
        parameters.set("around", options.around)
    }
    return apiRequest<SlackMessagePage>("GET", `verba/slack/${channelId}/messages${parameters.size ? `?${parameters}` : ""}`)
}

export const loadSlackThread = (channelId: number, ts: string, cursor?: string | null) =>
    apiRequest<{ parent?: SlackMessage | null, replies: SlackMessage[], next_cursor: string | null }>("GET", `verba/slack/${channelId}/thread?ts=${ts}${cursor ? `&cursor=${encodeURIComponent(cursor)}` : ""}`)

export const loadSlackPins = (channelId: number) => apiRequest<SlackMessage[] | { data: SlackMessage[] }>("GET", `verba/slack/${channelId}/pins`).then((response) => (Array.isArray(response) ? response : response.data))

export const loadSlackVersions = (channelId: number, ts: string) => apiRequest<{ versions: { id: number, replaced_at: string, nodes: unknown[] }[] }>("GET", `verba/slack/${channelId}/versions?ts=${ts}`).then((response) => response.versions)

export const loadOwnSlackText = (channelId: number, ts: string) => apiRequest<{ text: string }>("GET", `verba/slack/${channelId}/messages/own-text?ts=${ts}`).then((response) => response.text)

export const postSlackMessage = (channelId: number, text: string, options: { threadTs?: string | null, alsoToChannel?: boolean, notifyEveryone?: boolean, key?: string } = {}) =>
    apiRequest<{ ts: string, message: SlackMessage | null }>("POST", `verba/slack/${channelId}/messages`, {
        text,
        idempotency_key: options.key ?? crypto.randomUUID(),
        thread_ts: options.threadTs || undefined,
        also_to_channel: options.alsoToChannel || undefined,
        notify_everyone: options.notifyEveryone || undefined,
    })

export const editSlackMessage = (channelId: number, ts: string, text: string, notifyEveryone = false) =>
    apiRequest<{ message: SlackMessage }>("PATCH", `verba/slack/${channelId}/messages`, { ts, text, notify_everyone: notifyEveryone || undefined, format: "readable" }).then((response) => response.message)

export const deleteSlackMessage = (channelId: number, ts: string) => apiRequest<{ message: SlackMessage }>("DELETE", `verba/slack/${channelId}/messages`, { ts }).then((response) => response.message)

export const reactOnSlack = (channelId: number, ts: string, emoji: string, add: boolean) =>
    apiRequest<{ message: SlackMessage }>("POST", `verba/slack/${channelId}/reactions`, { ts, add, ...(slackNameOf(emoji) ? { name: slackNameOf(emoji) } : { emoji }) }).then((response) => response.message)

export const pinOnSlack = (channelId: number, ts: string, pinned: boolean) =>
    apiRequest<{ message: SlackMessage, pinned_count: number }>("POST", `verba/slack/${channelId}/pin`, { ts, pinned })

export const saveSlackBookmark = (channelId: number, bookmark: { title: string, link: string }, bookmarkId?: string | number) =>
    apiRequest<{ bookmarks: SlackBookmark[] }>(bookmarkId ? "PATCH" : "POST", `verba/slack/${channelId}/bookmarks${bookmarkId ? `/${bookmarkId}` : ""}`, bookmark).then((response) => response.bookmarks)

export const deleteSlackBookmark = (channelId: number, bookmarkId: string | number) =>
    apiRequest<{ bookmarks: SlackBookmark[] }>("DELETE", `verba/slack/${channelId}/bookmarks/${bookmarkId}`).then((response) => response.bookmarks)

export function searchSlack(filters: { q: string, channel?: number | null, person?: string | null, from?: string | null, to?: string | null, hasFile?: boolean, cursor?: string | null }) {
    const parameters = new URLSearchParams({ q: filters.q })
    if (filters.channel) parameters.set("channel", String(filters.channel))
    if (filters.person) parameters.set("person", filters.person)
    if (filters.from) parameters.set("from", filters.from)
    if (filters.to) parameters.set("to", filters.to)
    if (filters.hasFile) parameters.set("has_file", "1")
    if (filters.cursor) parameters.set("cursor", filters.cursor)
    return apiRequest<{ data: SlackSearchHit[], next_cursor: string | null, too_short?: boolean }>("GET", `verba/slack-search?${parameters}`)
}

export const searchSlackPeople = (query: string) => apiRequest<{ slack_id: string, name: string, user_id?: number | null }[]>("GET", `verba/slack-search/people?q=${encodeURIComponent(query)}`)

export const loadDeskDirectory = () => apiRequest<{ data: { id: number, name: string, topic?: string | null, member_count?: number | null, is_mine: boolean }[] }>("GET", "verba/slack-channels").then((response) => response.data)

export const createPublicDesk = (name: string, description?: string) => apiRequest<{ id: number, warning?: string | null }>("POST", "verba/slack-channels", { name, description: description || undefined })

export const changeDesk = (channelId: number, operation: "join" | "leave" | "rename" | "topic" | "purpose" | "archive", value?: string) =>
    apiRequest<{ ok: boolean, member_count?: number }>("PATCH", `verba/slack/${channelId}/channel`, { operation, name: operation === "rename" ? value : undefined, text: operation === "topic" || operation === "purpose" ? value : undefined })

export const addPeopleToDesk = (channelId: number, slackUserIds: string[]) =>
    apiRequest<{ ok: boolean, member_count?: number }>("PATCH", `verba/slack/${channelId}/channel`, { operation: "invite", slack_user_ids: slackUserIds })

export const markSlackRead = (channelId: number) => apiRequest<unknown>("POST", `verba/slack/${channelId}/read`, {})

export const markSlackUnread = (channelId: number, ts: string | null = null) =>
    apiRequest<{ unread_count: number, unread_mentions: number, last_read_ts: string | null }>("POST", `verba/slack/${channelId}/unread`, { ts })

export const leaveSlackGroup = (channelId: number) => apiRequest<{ ok: boolean }>("POST", `verba/slack/${channelId}/leave`, {})

export type OpenDesk = { ulid: string, name: string, purpose: string | null, member_count: number, is_team?: boolean }

export const loadOpenDesks = () => apiRequest<{ data: OpenDesk[] }>("GET", "verba/open-channels").then((response) => response.data)

export const joinOpenDesk = (ulid: string) => apiRequest<{ data: Conversation }>("POST", `verba/conversations/${ulid}/join`, {}).then((response) => response.data)

export const archiveSlackDirect = (channelId: number) => apiRequest<unknown>("POST", `verba/slack/${channelId}/archive`, {})

export const markAllSlackRead = () => apiRequest<unknown>("POST", "verba/slack-read-all", {})

export const acknowledgeAlert = (alertId: number) => apiRequest<StaffAlertSummary>("POST", `verba/alerts/${alertId}/acknowledge`, {})

export const resolveAlert = (alertId: number) => apiRequest<StaffAlertSummary>("POST", `verba/alerts/${alertId}/resolve`, {})

export interface VerbaSearchHit {
    message_id: number
    conversation_ulid: string
    where: string
    is_ops: boolean
    is_direct: boolean
    user_id: number | null
    author: string | null
    sent_at: string | null
    text: string
}

export interface VerbaSearchFilters {
    q: string
    fromMe?: boolean
    from?: number | null
    mentions?: number | null
    hasFile?: boolean
    hasLink?: boolean
    before?: string | null
    after?: string | null
    conversation?: string | null
}

export function searchVerba(filters: VerbaSearchFilters) {
    const parameters = new URLSearchParams()
    if (filters.q) parameters.set("q", filters.q)
    if (filters.from) parameters.set("from", String(filters.from))
    if (filters.mentions) parameters.set("mentions", String(filters.mentions))
    if (filters.hasLink) parameters.set("has_link", "1")
    if (filters.before) parameters.set("before", filters.before)
    if (filters.after) parameters.set("after", filters.after)
    if (filters.fromMe) parameters.set("from_me", "1")
    if (filters.hasFile) parameters.set("has_file", "1")
    if (filters.conversation) parameters.set("conversation", filters.conversation)
    return apiRequest<{ items: VerbaSearchHit[], has_more: boolean }>("GET", `verba/search?${parameters}`)
}

const LARGE_SLACK_FILE_BYTES = 25 * 1024 * 1024
const LARGE_FILE_WAIT_MS = 35 * 60 * 1000
const LARGE_FILE_POLL_MS = 2000

interface LargeSlackFile {
    state: "uploading" | "relaying" | "done" | "failed"
    file_id: string | null
    error: string | null
}

async function uploadLargeSlackFile(channelId: number, file: File | Blob, name: string): Promise<string> {
    const plan = await apiRequest<{ upload: string, part_bytes: number, urls: string[] }>("POST", `verba/slack/${channelId}/large-files`, { name, size: file.size, mime_type: file.type || "application/octet-stream" })
    const parts: { part: number, etag: string }[] = []
    for (const [index, url] of plan.urls.entries()) {
        const start = index * plan.part_bytes
        const answer = await nativeFetch(url, { method: "PUT", body: await file.slice(start, start + plan.part_bytes).arrayBuffer() }).catch(() => null)
        const etag = answer?.ok ? answer.headers.get("etag") : null
        if (!etag) {
            throw new UserFacingError(t("The file did not arrive complete. Try again."))
        }
        parts.push({ part: index + 1, etag })
    }
    let upload = await apiRequest<LargeSlackFile>("POST", `verba/slack/${channelId}/large-files/${plan.upload}/complete`, { parts })
    const giveUpAt = Date.now() + LARGE_FILE_WAIT_MS
    while (upload.state === "relaying" && Date.now() < giveUpAt) {
        await new Promise((resolve) => setTimeout(resolve, LARGE_FILE_POLL_MS))
        upload = await apiRequest<LargeSlackFile>("GET", `verba/slack/${channelId}/large-files/${plan.upload}`)
    }
    if (upload.state !== "done" || !upload.file_id) {
        throw new UserFacingError(upload.error ?? t("The file did not arrive complete. Try again."))
    }
    return upload.file_id
}

export async function uploadSlackFile(channelId: number, file: File | Blob, name?: string): Promise<string> {
    const fileName = name ?? (file instanceof File ? file.name : "file")
    if (file.size > LARGE_SLACK_FILE_BYTES) {
        return uploadLargeSlackFile(channelId, file, fileName)
    }
    const fields = new FormData()
    fields.append("file", file, fileName)
    return apiRequest<{ file_id: string }>("POST", `verba/slack/${channelId}/files`, fields).then((response) => response.file_id)
}

export const nowGoesToSlack = (error: unknown) => error instanceof ApiError && error.status === 422 && !!(error.body.errors as Record<string, unknown> | undefined)?.slack

export const asksAboutEveryone =(error: unknown) => error instanceof ApiError && error.status === 422 && !!(error.body.errors as Record<string, unknown> | undefined)?.notify_everyone

export const sendSlackFiles = (channelId: number, fields: { fileIds: string[], text: string, notifyEveryone?: boolean, threadTs?: string | null, key?: string }) =>
    apiRequest<{ file_ids: string[] }>("POST", `verba/slack/${channelId}/files/send`, {
        file_ids: fields.fileIds,
        text: fields.text,
        thread_ts: fields.threadTs ?? null,
        idempotency_key: fields.key ?? crypto.randomUUID(),
        notify_everyone: !!fields.notifyEveryone,
    })
