import { ref } from "vue"
import { localeTag } from "../i18n"

const pad = (value: number) => String(value).padStart(2, "0")

const accountZone = ref<string | undefined>()

export function useAccountZone(zone: string | null | undefined) {
    try {
        accountZone.value = zone ? new Intl.DateTimeFormat("en", { timeZone: zone }).resolvedOptions().timeZone : undefined
    } catch {
        accountZone.value = undefined
    }
}

function wallClockOf(date: Date) {
    const parts = new Intl.DateTimeFormat("en-GB", { timeZone: accountZone.value, hourCycle: "h23", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit" }).formatToParts(date)
    const read = (type: string) => Number(parts.find((part) => part.type === type)?.value)
    return { year: read("year"), month: read("month"), day: read("day"), hour: read("hour"), minute: read("minute") }
}

const asUtc = ({ year, month, day, hour, minute }: ReturnType<typeof wallClockOf>) => Date.UTC(year, month - 1, day, hour, minute)

function instantOf(wallClock: ReturnType<typeof wallClockOf>): Date {
    const wanted = asUtc(wallClock)
    const firstGuess = wanted - (asUtc(wallClockOf(new Date(wanted))) - wanted)
    return new Date(firstGuess + wanted - asUtc(wallClockOf(new Date(firstGuess))))
}

export function dateFromInput(value: string): Date | null {
    const [, year, month, day, hour, minute] = (/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(value) ?? []).map(Number)
    return year ? instantOf({ year, month, day, hour, minute }) : null
}

export function accountClock(date = new Date()): string {
    const { hour, minute } = wallClockOf(date)
    return `${pad(hour)}:${pad(minute)}`
}

export function serverDateTime(date: Date): string {
    const { year, month, day, hour, minute } = wallClockOf(date)
    return `${year}-${pad(month)}-${pad(day)} ${pad(hour)}:${pad(minute)}`
}

export function inputDateTime(date: Date): string {
    return serverDateTime(date).replace(" ", "T")
}

export function inAnHour(): Date {
    const date = new Date(Date.now() + 60 * 60 * 1000)
    date.setSeconds(0, 0)
    return date
}

export function tomorrowAtNine(): Date {
    const { year, month, day } = wallClockOf(new Date())
    const tomorrow = new Date(Date.UTC(year, month - 1, day + 1))
    return instantOf({ year: tomorrow.getUTCFullYear(), month: tomorrow.getUTCMonth() + 1, day: tomorrow.getUTCDate(), hour: 9, minute: 0 })
}

export const describeHour = (date: Date) => new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit", timeZone: accountZone.value }).format(date)
export const describeDay = (date: Date) => new Intl.DateTimeFormat(localeTag(), { weekday: "short", timeZone: accountZone.value }).format(date)
