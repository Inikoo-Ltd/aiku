import { localeTag, t } from "../i18n"
const lineBreakTags = /<\s*(br|\/p|\/div|\/li|\/blockquote|\/pre)\s*\/?>/gi

export function plainTextOf(body: string | null | undefined): string {
    if (!body) {
        return ""
    }
    if (!body.includes("<")) {
        return body
    }
    const withLineBreaks = body.replace(lineBreakTags, (tag) => `${tag}\n`)
    const parsed = new DOMParser().parseFromString(withLineBreaks, "text/html")
    return (parsed.body.textContent ?? "").replace(/\n{3,}/g, "\n\n").trim()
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
        .replace(/^\s{0,3}>\s?/gm, "")
        .replace(/^\s*(?:[-*•]|\d+[.)])\s+/gm, "")
        .replace(/(^|[\s(])[*_~]+([^*_~\n]+?)[*_~]+(?=[\s).,!?:;]|$)/g, "$1$2")
        .replace(/\s+/g, " ")
        .trim()
    return plain.length > NOTIFICATION_LENGTH ? `${plain.slice(0, NOTIFICATION_LENGTH - 1).trimEnd()}…` : plain
}
