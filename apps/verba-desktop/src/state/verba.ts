import { computed, reactive, watch } from "vue"
import type { Avatar, Conversation, Message, VerbaSettings } from "../api/types"
import { loadConversations, loadMessages, loadVerbaSettings, markConversationRead, markMessagesDelivered, sendMessage } from "../api/verba"
import { isWindowFocused, showPopup, showUnreadCount } from "../desktop/desktop"
import { connectLive } from "../live/liveConnection"
import { keepEncrypted, readEncrypted } from "../session/localVault"
import { applySidebarTheme } from "../theme/themes"
import { plainTextOf } from "./messageText"

export type Section = "verbs" | "ops"

const LIVE_MESSAGE = "staff-message"
const LIVE_MESSAGE_CHANGES = ["staff-message-updated", "staff-message-reaction", "staff-message-translated"]
const LIVE_LIST_CHANGES = ["staff-conversation-read", "staff-conversation-archived"]

export const verba = reactive({
    myId: 0,
    settings: null as VerbaSettings | null,
    conversations: [] as Conversation[],
    avatars: {} as Record<string, Avatar | null>,
    section: "verbs" as Section,
    filter: "",
    activeUlid: null as string | null,
    messages: {} as Record<string, Message[]>,
    isLoadingMessages: false,
    loadError: null as string | null,
})

let disconnectLive: () => void = () => undefined
let listReloadTimer: ReturnType<typeof setTimeout> | undefined

export const activeConversation = computed(() => verba.conversations.find((conversation) => conversation.ulid === verba.activeUlid) ?? null)

export const totalUnread = computed(() =>
    verba.conversations.filter((conversation) => !conversation.is_muted).reduce((total, conversation) => total + conversation.unread_count, 0),
)

watch(totalUnread, (count) => void showUnreadCount(count), { immediate: true })

export function conversationTitle(conversation: Conversation): string {
    if (conversation.context_label) {
        return conversation.context_label
    }
    if (conversation.name) {
        return conversation.name
    }
    const others = conversation.participants.filter((participant) => participant.id !== verba.myId)
    return others.map((participant) => participant.name).join(", ") || "Just you"
}

export function isOpsConversation(conversation: Conversation) {
    return !!conversation.context_type
}

function sortNewestFirst() {
    verba.conversations.sort((first, second) => (second.last_message_at ?? "").localeCompare(first.last_message_at ?? ""))
}

async function reloadConversations() {
    const list = await loadConversations()
    verba.conversations = list.data
    verba.avatars = list.avatars ?? {}
    sortNewestFirst()
    await keepEncrypted("conversations", { data: verba.conversations, avatars: verba.avatars })
}

function reloadConversationsSoon() {
    clearTimeout(listReloadTimer)
    listReloadTimer = setTimeout(() => void reloadConversations().catch(() => undefined), 400)
}

function mergeMessage(message: Message) {
    const loaded = verba.messages[message.conversation_ulid]
    if (!loaded) {
        return
    }
    const position = loaded.findIndex((existing) => existing.id === message.id)
    if (position >= 0) {
        loaded.splice(position, 1, message)
    } else {
        loaded.push(message)
    }
}

function isReadingConversation(ulid: string) {
    return isWindowFocused.value && verba.activeUlid === ulid
}

function receiveMessage(message: Message) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === message.conversation_ulid)
    if (!conversation) {
        reloadConversationsSoon()
        return
    }
    mergeMessage(message)
    conversation.last_message = plainTextOf(message.body)
    conversation.last_message_at = message.created_at ?? new Date().toISOString()
    conversation.last_message_user_id = message.user_id
    sortNewestFirst()

    if (message.user_id === verba.myId) {
        return
    }
    if (isReadingConversation(conversation.ulid)) {
        void markConversationRead(conversation).catch(() => undefined)
        return
    }
    conversation.unread_count += 1
    if (message.mentioned_me) {
        conversation.has_mention = true
    }
    if (!conversation.is_muted) {
        const isGroup = conversation.type !== "dm"
        const title = isGroup ? `${message.user_name} in ${conversationTitle(conversation)}` : message.user_name
        void showPopup(title, plainTextOf(message.body) || "Sent an attachment", conversation.ulid)
    }
}

function onLiveEvent(event: string, payload: Record<string, unknown>) {
    if (event === LIVE_MESSAGE) {
        receiveMessage(payload as unknown as Message)
        void markMessagesDelivered().catch(() => undefined)
    } else if (LIVE_MESSAGE_CHANGES.includes(event)) {
        mergeMessage(payload as unknown as Message)
    } else if (LIVE_LIST_CHANGES.includes(event)) {
        reloadConversationsSoon()
    }
}

export async function startVerba(myId: number) {
    verba.myId = myId
    const cached = await readEncrypted<{ data: Conversation[], avatars: Record<string, Avatar | null> }>("conversations")
    if (cached) {
        verba.conversations = cached.data
        verba.avatars = cached.avatars
    }
    try {
        const [settings] = await Promise.all([loadVerbaSettings(), reloadConversations()])
        verba.settings = settings
        applySidebarTheme(settings.chat_theme)
        verba.loadError = null
        void markMessagesDelivered().catch(() => undefined)
    } catch (error) {
        verba.loadError = (error as Error).message
    }
    disconnectLive = await connectLive(myId, onLiveEvent).catch(() => () => undefined)
}

export function stopVerba() {
    disconnectLive()
    verba.conversations = []
    verba.messages = {}
    verba.activeUlid = null
    verba.settings = null
}

export async function openConversation(ulid: string) {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === ulid)
    if (!conversation) {
        return
    }
    verba.activeUlid = ulid
    verba.section = isOpsConversation(conversation) ? "ops" : "verbs"
    if (!verba.messages[ulid]) {
        verba.isLoadingMessages = true
        try {
            verba.messages[ulid] = (await loadMessages(conversation)).sort((first, second) => first.id - second.id)
        } finally {
            verba.isLoadingMessages = false
        }
    }
    if (conversation.unread_count > 0 || conversation.has_mention) {
        conversation.unread_count = 0
        conversation.has_mention = false
        void markConversationRead(conversation).catch(() => undefined)
    }
}

export async function sendToActiveConversation(text: string) {
    const conversation = activeConversation.value
    if (!conversation || !text.trim()) {
        return
    }
    const sent = await sendMessage(conversation, text.trim())
    receiveMessage(sent)
}
