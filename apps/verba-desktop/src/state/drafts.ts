import { reactive } from "vue"

export interface HeldVoice {
    blob: Blob
    seconds: number
    url: string
}

export const drafts = new Map<string, string>()
export const heldVoices = reactive(new Map<string, HeldVoice>())

export function holdVoice(chatKey: string, blob: Blob, seconds: number) {
    dropHeldVoice(chatKey)
    heldVoices.set(chatKey, { blob, seconds, url: URL.createObjectURL(blob) })
}

export function dropHeldVoice(chatKey: string) {
    const held = heldVoices.get(chatKey)
    if (held) {
        URL.revokeObjectURL(held.url)
        heldVoices.delete(chatKey)
    }
}

export function clearDrafts() {
    drafts.clear()
    ;[...heldVoices.keys()].forEach(dropHeldVoice)
}
