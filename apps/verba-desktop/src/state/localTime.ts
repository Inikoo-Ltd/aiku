import { localeTag } from "../i18n"
const pad = (value: number) => String(value).padStart(2, "0")

export function serverDateTime(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`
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
    const date = new Date()
    date.setDate(date.getDate() + 1)
    date.setHours(9, 0, 0, 0)
    return date
}

export const describeHour = (date: Date) => new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" }).format(date)
export const describeDay = (date: Date) => new Intl.DateTimeFormat(localeTag(), { weekday: "short" }).format(date)
