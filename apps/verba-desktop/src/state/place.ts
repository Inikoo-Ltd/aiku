export type Workplace = { name: string, locality: string | null, area: string | null, country_code: string | null }

const ownTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone
const countryNames = new Intl.DisplayNames(["en"], { type: "region" })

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
    const amount = Number.isInteger(hours) ? `${hours} ${hours === 1 ? "hour" : "hours"}` : `${Math.floor(hours)}h ${difference % 60}m`
    return `${amount} ${theirs > mine ? "ahead of" : "behind"} you`
}

export function placeOf(workplace: Workplace): string {
    let country: string | null = null
    try {
        country = workplace.country_code ? countryNames.of(workplace.country_code) ?? null : null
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
