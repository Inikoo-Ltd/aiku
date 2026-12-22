import type { Message } from "../api/types"
import { localeTag, t } from "../i18n"

const LINE_BREAKING = "pre, code"

export function withLineBreaks(root: ParentNode, isBreakingWhitespace: (text: Text) => boolean) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT)
    const texts: Text[] = []
    while (walker.nextNode()) {
        const text = walker.currentNode as Text
        if (text.data.includes("\n") && !text.parentElement?.closest(LINE_BREAKING) && isBreakingWhitespace(text)) {
            texts.push(text)
        }
    }
    for (const text of texts) {
        const parts = text.data.split("\n")
        const pieces = parts.flatMap((part, index) => (index ? [document.createElement("br"), document.createTextNode(part)] : [document.createTextNode(part)]))
        text.replaceWith(...pieces)
    }
}

export function shownMessageHtml(element: HTMLElement): string {
    const copy = element.cloneNode(true) as HTMLElement
    copy.querySelectorAll("img[alt]").forEach((image) => image.replaceWith(document.createTextNode(image.getAttribute("alt") ?? "")))
    copy.querySelectorAll("button, [aria-hidden='true']").forEach((node) => node.remove())
    if (/^(pre|break-spaces)/.test(getComputedStyle(element).whiteSpace)) {
        withLineBreaks(copy, () => true)
    }
    return copy.innerHTML
}

export async function copyShownMessage(element: HTMLElement | null | undefined, fallback: string) {
    const plain = element?.innerText.trim() || fallback
    if (element && typeof ClipboardItem !== "undefined") {
        try {
            await navigator.clipboard.write([new ClipboardItem({
                "text/plain": new Blob([plain], { type: "text/plain" }),
                "text/html": new Blob([shownMessageHtml(element)], { type: "text/html" }),
            })])
            return
        } catch {
            await navigator.clipboard.writeText(plain)
            return
        }
    }
    await navigator.clipboard.writeText(plain)
}

export function plainTextOf(body: string | null | undefined): string {
    return body ?? ""
}

export function translationInto(readerLanguageId: number | null | undefined, message: Pick<Message, "body" | "translations">): string | null {
    const translations = message.translations
    if (!readerLanguageId || !translations || Array.isArray(translations)) {
        return null
    }
    const text = translations[String(readerLanguageId)]
    return text && text !== message.body ? text : null
}

export function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? "")
        .join("")
}

const avatarColours = ["#7aa6d8", "#b07cc6", "#6aa57c", "#d97757", "#c9a227", "#5b8def", "#d0688f", "#4fa3a5"]

export function avatarColourFor(id: number): string {
    return avatarColours[Math.abs(id) % avatarColours.length]
}

export function timeOf(isoDate: string | null | undefined): string {
    return isoDate ? new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" }).format(new Date(isoDate)) : ""
}

export function dayOf(isoDate: string | null | undefined): string {
    if (!isoDate) {
        return ""
    }
    const date = new Date(isoDate)
    const today = new Date()
    if (date.toDateString() === today.toDateString()) {
        return t("Today")
    }
    const yesterday = new Date(today)
    yesterday.setDate(today.getDate() - 1)
    if (date.toDateString() === yesterday.toDateString()) {
        return t("Yesterday")
    }
    const isThisYear = date.getFullYear() === today.getFullYear()
    return new Intl.DateTimeFormat(localeTag(), { weekday: "long", day: "numeric", month: "long", ...(isThisYear ? {} : { year: "numeric" }) }).format(date)
}

export function relativeAgo(epochSeconds: number): string {
    const minutes = Math.round((Date.now() / 1000 - epochSeconds) / 60)
    if (minutes < 60) {
        return t(":minutes min ago", { minutes: Math.max(1, minutes) })
    }
    const hours = Math.round(minutes / 60)
    if (hours < 24) {
        return t(":hours h ago", { hours })
    }
    return dayOf(new Date(epochSeconds * 1000).toISOString())
}

const NOTIFICATION_LENGTH = 160

export function notificationTextOf(text: string | null | undefined): string {
    const plain = plainTextOf(text)
        .replace(/```[a-z0-9_-]*\n?/gi, "")
        .replace(/`([^`]*)`/g, "$1")
        .replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, "$1")
        .replace(/^\s{0,3}#{1,6}\s+/gm, "")
        .replace(/^\s{0,3}([-*_])(\s*\1){2,}\s*$/gm, "")
        .replace(/^\s{0,3}>\s?/gm, "")
        .replace(/^\s*(?:[-*•]|\d+[.)])\s+/gm, "")
        .replace(/(^|[\s(])[*_~]+([^*_~\n]+?)[*_~]+(?=[\s).,!?:;]|$)/g, "$1$2")
        .replace(/\s+/g, " ")
        .trim()
    return plain.length > NOTIFICATION_LENGTH ? `${plain.slice(0, NOTIFICATION_LENGTH - 1).trimEnd()}…` : plain
}
