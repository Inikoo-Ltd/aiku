import { computed, reactive, ref } from "vue"
import { keepEncrypted, readEncrypted } from "../session/localVault"
import type { Message } from "../api/types"
import { clearMessageKeys } from "./messageKeys"

export interface HeldVoice {
    blob: Blob
    seconds: number
    url: string
    key: string
}

const SAVED_DRAFTS = "drafts"
const SAVE_AFTER_MS = 500

const texts = reactive(new Map<string, string>())
let saveTimer: ReturnType<typeof setTimeout> | undefined
let isSignedOut = false

export const areDraftsLoaded = ref(false)
export const heldVoices = reactive(new Map<string, HeldVoice>())
export const heldFiles = new Map<string, File[]>()
export const heldReplies = new Map<string, Message>()

export const draftTextOf = (chatKey: string) => texts.get(chatKey) ?? ""

const chatsWithDraft = computed(() => new Set([...texts.keys()].map((chatKey) => chatKey.split("-thread-")[0])))

export const hasDraftIn = (chatKey: string) => chatsWithDraft.value.has(chatKey)

export const hasUnsentWriting = () => !areDraftsLoaded.value || !!(texts.size || heldFiles.size || heldVoices.size || heldReplies.size)

export function keepDraftText(chatKey: string, text: string) {
    if (isSignedOut || !chatKey || text === draftTextOf(chatKey)) {
        return
    }
    if (text.trim()) {
        texts.set(chatKey, text)
    } else {
        texts.delete(chatKey)
    }
    clearTimeout(saveTimer)
    saveTimer = setTimeout(() => void keepEncrypted(SAVED_DRAFTS, Object.fromEntries(texts)).catch(() => undefined), SAVE_AFTER_MS)
}

export function moveDraftText(from: string, to: string) {
    if (draftTextOf(from) && !draftTextOf(to)) {
        keepDraftText(to, draftTextOf(from))
        keepDraftText(from, "")
    }
}

export async function loadDrafts() {
    isSignedOut = false
    const saved = await readEncrypted<Record<string, string>>(SAVED_DRAFTS).catch(() => null)
    Object.entries(saved ?? {}).forEach(([chatKey, text]) => {
        if (typeof text === "string" && !texts.has(chatKey)) {
            texts.set(chatKey, text)
        }
    })
    areDraftsLoaded.value = true
}

export function withoutSent(typed: string, sent: string): string {
    const words = sent.trim()
    return typed.trimStart().startsWith(words) ? typed.trimStart().slice(words.length).trimStart() : typed
}

export function holdFiles(chatKey: string, files: File[]) {
    if (isSignedOut) {
        return
    }
    if (files.length) {
        heldFiles.set(chatKey, [...files])
    } else {
        heldFiles.delete(chatKey)
    }
}

export function holdVoice(chatKey: string, blob: Blob, seconds: number, key: string = crypto.randomUUID()) {
    if (isSignedOut) {
        return
    }
    dropHeldVoice(chatKey)
    heldVoices.set(chatKey, { blob, seconds, url: URL.createObjectURL(blob), key })
}

export function dropHeldVoice(chatKey: string) {
    const held = heldVoices.get(chatKey)
    if (held) {
        URL.revokeObjectURL(held.url)
        heldVoices.delete(chatKey)
    }
}

export function clearDrafts() {
    isSignedOut = true
    clearTimeout(saveTimer)
    clearMessageKeys()
    texts.clear()
    heldFiles.clear()
    heldReplies.clear()
    areDraftsLoaded.value = false
    ;[...heldVoices.keys()].forEach(dropHeldVoice)
}
