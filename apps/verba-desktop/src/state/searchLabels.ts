import type { SlackSearchHit } from "../api/types"
import type { VerbaSearchHit } from "../api/verba"
import { allDesks, directDeskIds, verba } from "./verba"

export interface HitPlace {
    text: string
    mark: "verbs" | "ops" | "group" | "desk" | "private"
}

const escapeHtml = (text: string) => text.replace(/[&<>"']/g, (character) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" })[character] ?? character)

export function verbaHitPlace(hit: VerbaSearchHit): HitPlace {
    if (hit.is_ops) {
        return { text: hit.where, mark: "ops" }
    }
    if (hit.is_direct) {
        return { text: hit.user_id === verba.myId ? `Verbs with ${hit.where}` : "Verbs with you", mark: "verbs" }
    }
    return { text: hit.where, mark: "group" }
}

export function deskHitPlace(hit: SlackSearchHit): HitPlace {
    if (directDeskIds.value.has(hit.channel.id)) {
        const myName = (verba.settings?.chat_name ?? "").toLowerCase()
        const isMine = !!myName && (hit.author?.name ?? "").toLowerCase() === myName
        const desk = allDesks.value.find((candidate) => candidate.id === hit.channel.id)
        return { text: isMine ? `Verbs with ${desk?.name ?? hit.channel.name}` : "Verbs with you", mark: "verbs" }
    }
    const desk = allDesks.value.find((candidate) => candidate.id === hit.channel.id)
    return { text: hit.channel.name, mark: desk?.is_private ? "private" : "desk" }
}

export function wordsOf(query: string): string[] {
    return [...new Set(query.toLowerCase().split(/\s+/).filter((word) => word.length >= 2 && !word.includes(":")))]
}

export function highlighted(text: string, words: string[]): string {
    const safe = escapeHtml(text)
    if (!words.length) {
        return safe
    }
    const pattern = new RegExp(`(${words.map((word) => escapeHtml(word).replace(/[.*+?^${}()|[\]\\]/g, "\\$&")).join("|")})`, "gi")
    return safe.replace(pattern, "<mark>$1</mark>")
}

const ordinal = (day: number) => {
    const tens = day % 100
    if (tens >= 11 && tens <= 13) {
        return `${day}th`
    }
    return `${day}${({ 1: "st", 2: "nd", 3: "rd" } as Record<number, string>)[day % 10] ?? "th"}`
}

export function hitWhen(iso: string | null | undefined): string {
    if (!iso) {
        return ""
    }
    const date = new Date(iso)
    const month = date.toLocaleDateString(undefined, { month: "short" })
    const year = date.getFullYear() === new Date().getFullYear() ? "" : `, ${date.getFullYear()}`
    const time = date.toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" })
    return `${month} ${ordinal(date.getDate())}${year} at ${time}`
}
