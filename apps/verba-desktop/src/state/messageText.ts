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

const timeFormat = new Intl.DateTimeFormat(undefined, { hour: "2-digit", minute: "2-digit" })
const dayFormat = new Intl.DateTimeFormat(undefined, { weekday: "long", day: "numeric", month: "long" })

export function timeOf(isoDate: string | null | undefined): string {
    return isoDate ? timeFormat.format(new Date(isoDate)) : ""
}

export function dayOf(isoDate: string | null | undefined): string {
    if (!isoDate) {
        return ""
    }
    const date = new Date(isoDate)
    const today = new Date()
    if (date.toDateString() === today.toDateString()) {
        return "Today"
    }
    const yesterday = new Date(today)
    yesterday.setDate(today.getDate() - 1)
    return date.toDateString() === yesterday.toDateString() ? "Yesterday" : dayFormat.format(date)
}
