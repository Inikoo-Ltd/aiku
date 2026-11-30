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
