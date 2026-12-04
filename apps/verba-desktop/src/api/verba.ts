import { ApiError, apiRequest } from "./http"
import type {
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
    SearchHit,
    SignedInUser,
    SlackDesks,
    SlackMessage,
    SlackMessagePage,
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

export function firstProblemOf(error: unknown): string {
    if (error instanceof ApiError) {
        const fieldErrors = error.body.errors as Record<string, string[]> | undefined
        return (fieldErrors ? Object.values(fieldErrors).flat()[0] : undefined) || error.message
    }
    return (error as Error)?.message ?? "Something went wrong"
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

export const loadMessages = (ulid: string, beforeId?: number) =>
    apiRequest<{ data: Message[] }>("GET", `verba/conversations/${ulid}/messages${beforeId ? `?before_id=${beforeId}` : ""}`).then((response) => response.data)

export interface OutgoingMessage {
    body?: string
    parentId?: number | null
    files?: File[]
    voice?: { file: Blob, seconds: number } | null
}

export function sendMessage(ulid: string, outgoing: OutgoingMessage) {
    const fields = new FormData()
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

export const markConversationRead = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/read`, {})

export const markMessagesDelivered = () => apiRequest<unknown>("POST", "verba/delivered", {})

export const sendTyping = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/typing`, {})

export const setWatching = (ulid: string, isWatching: boolean) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/watch`, { is_watching: isWatching })

export const setMuted = (ulid: string, isMuted: boolean) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/mute`, { is_muted: isMuted })

export const archiveConversation = (ulid: string) => apiRequest<unknown>("POST", `verba/conversations/${ulid}/archive`, {})

export const toggleReaction = (messageId: number, emoji: string) =>
    apiRequest<{ data: Message }>("POST", `verba/messages/${messageId}/reactions`, { emoji }).then((response) => response.data)

export const forwardMessage = (messageId: number, conversationUlid: string) =>
    apiRequest<{ data: Message }>("POST", `verba/messages/${messageId}/forward`, { conversation: conversationUlid }).then((response) => response.data)

export const remindAbout = (messageId: number, remindAt: string) => apiRequest<{ remind_at: string }>("POST", `verba/messages/${messageId}/reminders`, { remind_at: remindAt })

export function transcribeVoice(voice: Blob) {
    const fields = new FormData()
    fields.append("voice", voice, "voice-note.webm")
    return apiRequest<{ text: string }>("POST", "verba/voice/transcribe", fields).then((response) => response.text)
}

export const searchConversation = (ulid: string, query: string) =>
    apiRequest<{ items: SearchHit[], has_more: boolean }>("GET", `verba/conversations/${ulid}/search?q=${encodeURIComponent(query)}`)

export function loadFilesAndLinks(ulid: string, kind: string, sort: string, query: string, cursor?: number | null) {
    const parameters = new URLSearchParams({ kind, sort })
    if (query) {
        parameters.set("q", query)
    }
    if (cursor) {
        parameters.set("cursor", String(cursor))
    }
    return apiRequest<{ items: FilesLinksItem[], next_cursor: number | null }>("GET", `verba/conversations/${ulid}/files-links?${parameters}`)
}

export const loadChatStats = (ulid: string, range: string) => apiRequest<ChatStats>("GET", `verba/conversations/${ulid}/stats?range=${range}`)

export const loadScheduled = () => apiRequest<{ data: ScheduledMessage[] }>("GET", "verba/scheduled").then((response) => response.data)

export const scheduleMessage = (ulid: string, text: string, sendAt: string, parentId?: number | null) =>
    apiRequest<{ data: ScheduledMessage }>("POST", `verba/conversations/${ulid}/scheduled`, { text, send_at: sendAt, parent_id: parentId || undefined }).then((response) => response.data)

export const rescheduleMessage = (id: number, sendAt: string, text?: string) =>
    apiRequest<{ data: ScheduledMessage }>("PATCH", `verba/scheduled/${id}`, { send_at: sendAt, text }).then((response) => response.data)

export const cancelScheduled = (id: number) => apiRequest<unknown>("DELETE", `verba/scheduled/${id}`)

export const sendScheduledNow = (id: number) => apiRequest<unknown>("POST", `verba/scheduled/${id}/send`, {})

export const searchGifs = (query: string, page?: number | null) =>
    apiRequest<{ data: Gif[], next: number | null }>("GET", `verba/gifs?q=${encodeURIComponent(query)}${page ? `&page=${page}` : ""}`)

export const loadCoworkers = () => apiRequest<{ data: Coworker[] }>("GET", "verba/coworkers").then((response) => response.data)

export const polishText = (text: string) => apiRequest<{ status: "polished" | "unchanged" | "kept", text: string }>("POST", "verba/polish", { text, channel: "verba" })

export const loadMessageDraft = (messageId: number) => apiRequest<MessageDraft>("GET", `verba/message-records/verba/${messageId}/draft`)

export const raiseTicketFromMessage = (messageId: number, fields: { subject: string, description: string, priority?: string, module?: string }) =>
    apiRequest<{ reference: string }>("POST", `verba/message-records/verba/${messageId}/ticket`, { ...fields, confirm_copy: 1 })

export const addMessageToTicket = (messageId: number, ticketReference: string) =>
    apiRequest<{ reference: string }>("POST", `verba/message-records/verba/${messageId}/ticket-comment`, { ticket: ticketReference, confirm_copy: 1 })

export const searchTickets = (query: string) => apiRequest<TicketMatch[]>("GET", `verba/tickets/search?search=${encodeURIComponent(query)}`)

export const loadTaskOptions = () => apiRequest<TaskOptions>("GET", "verba/tasks/options")

export const createTaskFromMessage = (messageId: number, fields: { subject: string, description: string, assignee_id?: number | null, department?: string | null, priority?: string, due_at?: string | null }) =>
    apiRequest<{ data: { reference: string } }>("POST", "verba/tasks", { ...fields, source_message_id: messageId, confirm_copy: 1 }).then((response) => response.data)

export const loadSlackDesks = () => apiRequest<{ data: SlackDesks }>("GET", "verba/slack-desks").then((response) => response.data)

export const loadSlackMessages = (channelId: number, cursor?: string | null) =>
    apiRequest<SlackMessagePage>("GET", `verba/slack/${channelId}/messages${cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""}`)

export const sendSlackMessage = (channelId: number, text: string) =>
    apiRequest<{ ts: string, message: SlackMessage | null }>("POST", `verba/slack/${channelId}/messages`, { text, idempotency_key: crypto.randomUUID() })

export const markSlackRead = (channelId: number) => apiRequest<unknown>("POST", `verba/slack/${channelId}/read`, {})

export const markAllSlackRead = () => apiRequest<unknown>("POST", "verba/slack-read-all", {})
