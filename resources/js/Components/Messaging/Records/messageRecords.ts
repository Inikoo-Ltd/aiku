import { reactive } from "vue"
import axios from "axios"

export type MessageSource = "verba" | "slack"
export type MessageRecordAction = "ticket" | "task" | "add"

export interface MessageRecordLink {
    reference: string
    status_label: string
    status_icon: { icon: string; class?: string; tooltip?: string }
    subject: string | null
    url: string | null
    is_ticket: boolean
}

const MAX_IDS = 200
const links = reactive<Record<string, MessageRecordLink[]>>({})
const shown = new Map<string, number>()
const waiting: Record<MessageSource, Set<number>> = { verba: new Set(), slack: new Set() }
let timer: ReturnType<typeof setTimeout> | null = null

const keyOf = (source: MessageSource, id: number) => `${source}:${id}`

const load = async (source: MessageSource) => {
    const ids = [...waiting[source]]
    waiting[source].clear()
    for (let start = 0; start < ids.length; start += MAX_IDS) {
        const batch = ids.slice(start, start + MAX_IDS)
        try {
            const { data } = await axios.post(route("grp.chat.staff.message-records.links", { source }), { ids: batch })
            batch.forEach((id) => (links[keyOf(source, id)] = data.links[id] ?? []))
        } catch {
            return
        }
    }
}

export const refreshMessageLinks = (source: MessageSource, id: number) => {
    if (!Number.isInteger(id) || id <= 0) return
    waiting[source].add(id)
    timer ??= setTimeout(() => {
        timer = null
        load("verba")
        load("slack")
    }, 100)
}

export const messageLinks = (source: MessageSource, id: number) => links[keyOf(source, id)] ?? []

export const showMessageLinks = (source: MessageSource, id: number) => {
    const key = keyOf(source, id)
    shown.set(key, (shown.get(key) ?? 0) + 1)
    refreshMessageLinks(source, id)
}

export const hideMessageLinks = (source: MessageSource, id: number) => {
    const key = keyOf(source, id)
    const left = (shown.get(key) ?? 1) - 1
    if (left > 0) shown.set(key, left)
    else {
        shown.delete(key)
        delete links[key]
    }
}

document.addEventListener("visibilitychange", () => {
    if (document.hidden) return
    shown.forEach((_, key) => {
        const [source, id] = key.split(":")
        refreshMessageLinks(source as MessageSource, Number(id))
    })
})

const REFERENCE = /(^|[^\p{L}\p{N}_/-])((HELP|INI|CUS|PRE|MER|TASK)-\d{1,7})(?![\p{L}\p{N}_]|-[\p{L}\p{N}])/gu

export const splitReferences = (text: string): { text: string; url: string | null }[] => {
    const parts: { text: string; url: string | null }[] = []
    let last = 0
    for (const match of text.matchAll(REFERENCE)) {
        const start = match.index + match[1].length
        if (start > last) parts.push({ text: text.slice(last, start), url: null })
        parts.push({ text: match[2], url: route(match[3] === "TASK" ? "grp.tasks.show" : "grp.tickets.show", match[2]) })
        last = start + match[2].length
    }
    if (last < text.length) parts.push({ text: text.slice(last), url: null })
    return parts
}

export const linkReferences = (html: string, cls: string) =>
    splitReferences(html).map((part) => (part.url ? `<a href="${part.url}" target="_blank" rel="noopener noreferrer" class="whitespace-nowrap ${cls}">${part.text}</a>` : part.text)).join("")

// Live record cards (INI-732): the links this screen already shows are sent for this reader; the server answers
// only for records the reader may open, so a missing card says nothing about the record.
export interface MessageRecordCard {
    url: string
    kind: "order" | "customer" | "product" | "org_stock" | "purchase_order" | "ticket" | "task"
    title: string | null
    subtitle?: string | null
    context?: string | null
    status?: string | null
    amount?: { value: number; currency: string | null } | null
    date?: string | null
    figures?: { label: string; value: number | null }[]
    actions?: MessageRecordCardAction[]
}

export type MessageRecordCardAction =
    | { key: "ask"; audience: "warehouse" | "crm"; context_type: string; context_id: number }
    | { key: "claim"; reference: string }
    | { key: "assign_me"; ticket_id: number; user_id: number }

export const MAX_CARDS_PER_MESSAGE = 3
const MAX_CARD_URLS = 20
const cards = reactive<Record<string, MessageRecordCard | null>>({})
const cardsShown = new Map<string, number>()
const cardsWaiting = new Set<string>()
let cardsTimer: ReturnType<typeof setTimeout> | null = null

const loadCards = async () => {
    const urls = [...cardsWaiting]
    cardsWaiting.clear()
    for (let start = 0; start < urls.length; start += MAX_CARD_URLS) {
        const batch = urls.slice(start, start + MAX_CARD_URLS)
        try {
            const { data } = await axios.post(route("grp.chat.staff.record-cards"), { urls: batch })
            batch.forEach((url) => (cards[url] = data.cards[url] ?? null))
        } catch {
            return
        }
    }
}

const queueCard = (url: string) => {
    cardsWaiting.add(url)
    cardsTimer ??= setTimeout(() => {
        cardsTimer = null
        loadCards()
    }, 100)
}

export const recordCard = (url: string) => cards[url] ?? null

export const refreshRecordCard = (url: string) => queueCard(url)

export const showRecordCards = (urls: string[]) => urls.forEach((url) => {
    cardsShown.set(url, (cardsShown.get(url) ?? 0) + 1)
    if (!(url in cards)) queueCard(url)
})

export const hideRecordCards = (urls: string[]) => urls.forEach((url) => {
    const left = (cardsShown.get(url) ?? 1) - 1
    if (left > 0) cardsShown.set(url, left)
    else {
        cardsShown.delete(url)
        delete cards[url]
    }
})

document.addEventListener("visibilitychange", () => {
    if (!document.hidden) cardsShown.forEach((_, url) => queueCard(url))
})

const URL_IN_TEXT = /https?:\/\/[^\s<>"'`|]+/gi

const isAikuUrl = (value: string) => {
    try {
        const url = new URL(value)
        return url.host === window.location.host && url.pathname.length > 1
    } catch {
        return false
    }
}

const collectStrings = (value: unknown, into: string[], depth = 0) => {
    if (depth > 12 || value == null) return
    if (typeof value === "string") into.push(value)
    else if (Array.isArray(value)) value.forEach((item) => collectStrings(item, into, depth + 1))
    else if (typeof value === "object") Object.values(value as Record<string, unknown>).forEach((item) => collectStrings(item, into, depth + 1))
}

/** aiku links and HELP/TASK-style references in what a message shows, in order, without repeats. */
export const recordCardUrls = (content: unknown): string[] => {
    const texts: string[] = []
    collectStrings(content, texts)
    const found: string[] = []
    for (const text of texts) {
        for (const match of text.matchAll(URL_IN_TEXT)) found.push(match[0].replace(/[.,;:!?)\]}>*_~]+$/, ""))
        splitReferences(text).forEach((part) => part.url && found.push(part.url))
    }
    return [...new Set(found.filter(isAikuUrl))]
}
