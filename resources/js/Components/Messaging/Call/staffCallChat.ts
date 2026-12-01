/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

export const CHAT_TOPIC = "meeting-chat"
export const MAX_CHAT_LENGTH = 1000
export const MAX_CHAT_MESSAGES = 300

/** What one browser may send, and the looser limit for what it shows from one person: messages that a poor line holds back arrive together. */
export const CHAT_SEND_LIMIT = { perSecond: 1, burst: 5 }
export const CHAT_RECEIVE_LIMIT = { perSecond: 2, burst: 20 }

const MAX_PAYLOAD_BYTES = 8192

export interface CallChatMessage {
    id: number
    name: string
    isMine: boolean
    isGuest: boolean
    text: string
    at: Date
}

/** Line breaks stay; other control characters and the marks that reorder text on screen go. */
export const cleanChatText = (text: string): string =>
    text.replace(/\r\n?/g, "\n").replace(/[\u0000-\u0009\u000b-\u001f\u007f-\u009f‎‏‪-‮⁦-⁩]/g, " ").replace(/\n{3,}/g, "\n\n").trim()

export const encodeChat = (text: string): Uint8Array<ArrayBuffer> => new TextEncoder().encode(JSON.stringify({ m: text }))

/** Like every call data message it is untrusted: one short text, nothing else. Who sent it comes from the connection. */
export const readChat = (payload: Uint8Array): string | null => {
    if (payload.byteLength > MAX_PAYLOAD_BYTES) return null
    try {
        const text = JSON.parse(new TextDecoder().decode(payload))?.m
        if (typeof text !== "string" || text.length > MAX_CHAT_LENGTH) return null
        return cleanChatText(text) || null
    } catch {
        return null
    }
}

const isUrl = (link: string): boolean => {
    try {
        return !!new URL(link)
    } catch {
        return false
    }
}

/** Splits a message into plain text and web links. Only http and https ever become a link. */
export const chatParts = (text: string): { text: string; href: string | null }[] =>
    text.split(/(https?:\/\/[^\s<>"']+)/i).filter(Boolean).flatMap((part) => {
        if (!/^https?:\/\//i.test(part)) return [{ text: part, href: null }]
        const link = part.replace(/[.,;:!?)\]]+$/, "")
        const rest = part.slice(link.length)
        return [{ text: link, href: isUrl(link) ? link : null }, ...(rest ? [{ text: rest, href: null }] : [])]
    })
