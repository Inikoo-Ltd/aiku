import { localeTag, t, tp } from "../i18n"
export type Workplace = { name: string, locality: string | null, area: string | null, country_code: string | null }

const ownTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone

function offsetMinutesOf(timezone: string, at = new Date()): number | null {
    try {
        const label = new Intl.DateTimeFormat("en", { timeZone: timezone, timeZoneName: "shortOffset" }).formatToParts(at).find((part) => part.type === "timeZoneName")?.value ?? ""
        const match = label.match(/GMT(?:([+-])(\d{1,2})(?::(\d{2}))?)?/)
        if (!match) {
            return null
        }
        if (!match[1]) {
            return 0
        }
        const minutes = Number(match[2]) * 60 + Number(match[3] ?? 0)
        return match[1] === "-" ? -minutes : minutes
    } catch {
        return null
    }
}

export function utcOffsetOf(timezone: string): string | null {
    const minutes = offsetMinutesOf(timezone)
    if (minutes === null) {
        return null
    }
    if (minutes === 0) {
        return "UTC"
    }
    const hours = Math.floor(Math.abs(minutes) / 60)
    const rest = Math.abs(minutes) % 60
    return `UTC${minutes > 0 ? "+" : "-"}${hours}${rest ? `:${String(rest).padStart(2, "0")}` : ""}`
}

export function timeApartFromMe(timezone: string): string | null {
    const theirs = offsetMinutesOf(timezone)
    const mine = offsetMinutesOf(ownTimezone)
    if (theirs === null || mine === null || theirs === mine) {
        return null
    }
    const difference = Math.abs(theirs - mine)
    const hours = difference / 60
    const isAhead = theirs > mine
    if (Number.isInteger(hours)) {
        return isAhead ? tp("1 hour ahead of you", ":count hours ahead of you", hours) : tp("1 hour behind you", ":count hours behind you", hours)
    }
    const amount = t(":hours h :minutes m", { hours: Math.floor(hours), minutes: difference % 60 })
    return isAhead ? t(":amount ahead of you", { amount }) : t(":amount behind you", { amount })
}

export function placeOf(workplace: Workplace): string {
    let country: string | null = null
    try {
        country = workplace.country_code ? new Intl.DisplayNames([localeTag()], { type: "region" }).of(workplace.country_code) ?? null : null
    } catch {
        country = null
    }
    if (country === "United Kingdom") {
        country = "UK"
    }
    return [workplace.locality, workplace.area, country].filter((part, index, parts) => part && parts.indexOf(part) === index).join(", ")
}

export function shortPlaceOf(workplace: Workplace): string {
    return workplace.area || workplace.locality || workplace.name
}
