import { localeTag, t } from "../i18n"
import type { SlackSearchHit } from "../api/types"
import type { VerbaSearchHit } from "../api/verba"
import { allDesks, directDeskIds, personName, verba } from "./verba"

export interface HitPlace {
    text: string
    mark: "verbs" | "ops" | "group" | "desk" | "private"
}

const escapeHtml = (text: string) => text.replace(/[&<>"']/g, (character) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" })[character] ?? character)

function nameOfOther(hit: VerbaSearchHit): string {
    const other = verba.conversations.find((conversation) => conversation.ulid === hit.conversation_ulid)?.participants.find((participant) => participant.id !== verba.myId)
    return other ? personName(other.id, hit.where) : hit.where
}

export function verbaHitPlace(hit: VerbaSearchHit): HitPlace {
    if (hit.is_ops) {
        return { text: hit.where, mark: "ops" }
    }
    if (hit.is_direct) {
        return { text: hit.user_id === verba.myId ? t("Verbs with :name", { name: nameOfOther(hit) }) : t("Verbs with you"), mark: "verbs" }
    }
    return { text: hit.where, mark: "group" }
}

export function deskHitPlace(hit: SlackSearchHit): HitPlace {
    if (directDeskIds.value.has(hit.channel.id)) {
        const myName = (verba.settings?.chat_name ?? "").toLowerCase()
        const isMine = !!myName && (hit.author?.name ?? "").toLowerCase() === myName
        const desk = allDesks.value.find((candidate) => candidate.id === hit.channel.id)
        return { text: isMine ? t("Verbs with :name", { name: desk?.name ?? hit.channel.name }) : t("Verbs with you"), mark: "verbs" }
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

export function hitWhen(iso: string | null | undefined): string {
    if (!iso) {
        return ""
    }
    const date = new Date(iso)
    const isThisYear = date.getFullYear() === new Date().getFullYear()
    const day = date.toLocaleDateString(localeTag(), isThisYear ? { month: "short", day: "numeric" } : { month: "short", day: "numeric", year: "numeric" })
    const time = date.toLocaleTimeString(localeTag(), { hour: "numeric", minute: "2-digit" })
    return t(":day at :time", { day, time })
}
