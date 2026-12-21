import { computed, ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import { clearMessageKeys } from "@/Components/Messaging/messageKeys"

const PREFIX = "desk-draft:"

const ownPrefix = (kind: "slack" | "verba" = "slack") => `${PREFIX}${kind}:${usePage().props?.auth?.user?.id ?? "none"}:`

const keys = ref<string[]>([])

export interface UnsentVoice {
    file: File
    key: string
    channelId: number
    threadTs: string | null
}

export const unsentVoices = ref<UnsentVoice[]>([])

export interface UnsentChatVoice {
    ulid: string
    file: File
    durationSeconds: number
    parentId: number | null
    key: string
    problem: string
}

export const unsentChatVoices = ref<UnsentChatVoice[]>([])

/** The idempotency key of a Slack message whose answer was lost, so sending the same words again never posts them twice. */
export const unansweredSendKeys = new Map<string, string>()
export const sendClaim = (channelId: number, threadTs: string | null, alsoToChannel: boolean, text: string) => [channelId, threadTs ?? "", alsoToChannel, text.trim()].join(":")

/** What was typed after a message left the box stays; only the sent words go. */
export const withoutSent = (typed: string, sent: string): string => {
    const words = sent.trim()
    return typed.trimStart().startsWith(words) ? typed.trimStart().slice(words.length).trimStart() : typed
}

const storage = (): Storage | null => {
    try {
        return window.localStorage
    } catch {
        return null
    }
}

const keyOf = (channelId: number, threadTs?: string | null) => `${ownPrefix()}${channelId}:${threadTs ?? ""}`

const scan = () => {
    try {
        const found: string[] = []
        const held = storage()
        for (let index = 0; held && index < held.length; index++) {
            const key = held.key(index)
            if (key?.startsWith(PREFIX) && held.getItem(key)) found.push(key)
        }
        keys.value = found
    } catch {
        keys.value = []
    }
}

if (typeof window !== "undefined") {
    scan()
    window.addEventListener("storage", (event) => {
        if (!event.key || event.key.startsWith(PREFIX)) scan()
    })
}

const read = (key: string): string => {
    try {
        return storage()?.getItem(key) ?? ""
    } catch {
        return ""
    }
}

export const loadDraft = (channelId: number, threadTs?: string | null): string => read(keyOf(channelId, threadTs))

const write = (key: string, text: string) => {
    try {
        if (text.trim()) storage()?.setItem(key, text)
        else storage()?.removeItem(key)
    } catch {
        return
    }
    keys.value = text.trim() ? [...new Set([...keys.value, key])] : keys.value.filter((held) => held !== key)
}

export const saveDraft = (channelId: number, threadTs: string | null | undefined, text: string) => write(keyOf(channelId, threadTs), text)

/** The text typed in a chat kept in Verba, so it survives a reload as a V·Desk's does. */
export const loadChatDraft = (ulid: string): string => read(ownPrefix("verba") + ulid)

export const saveChatDraft = (ulid: string, text: string) => write(ownPrefix("verba") + ulid, text)

/** Channels with an unsent message, in the channel box or in one of its threads. */
export const draftChannelIds = computed(() => {
    const own = ownPrefix()
    return new Set(keys.value.filter((key) => key.startsWith(own)).map((key) => Number(key.slice(own.length).split(":")[0])))
})

/** Files waiting in a Slack box when its chat was left, kept in memory only. Slack drops an upload never sent after an hour. */
export const UPLOADED_FILE_KEPT_MS = 50 * 60 * 1000
export const heldFiles = new Map<string, { file: File; fileId: string | null; heldAt: number }[]>()

/** On a shared machine nobody inherits the last person's unsent messages. */
export const clearAllDrafts = () => {
    try {
        const held = storage()
        for (const key of keys.value) held?.removeItem(key)
        keys.value = []
        heldFiles.clear()
        unsentVoices.value = []
        unsentChatVoices.value = []
        unansweredSendKeys.clear()
        clearMessageKeys()
    } catch {
        return
    }
}
