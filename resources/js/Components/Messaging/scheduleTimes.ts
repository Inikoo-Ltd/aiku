/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { dateLocale } from "../../Composables/dateLocale.ts"

const pad = (value: number) => String(value).padStart(2, "0")

export const wallClock = (date: Date, timeZone?: string | null): string => {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat("en-CA", { timeZone: timeZone ?? undefined, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" })
            .formatToParts(date)
            .map((part) => [part.type, part.value])
    )
    return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}`
}

export const inAnHour = (timeZone?: string | null) => wallClock(new Date(Date.now() + 3600_000), timeZone)

export const tomorrowAtNine = (timeZone?: string | null) => wallClock(new Date(Date.now() + 86_400_000), timeZone).slice(0, 10) + " 09:00"

export const nextMondayAtNine = (timeZone?: string | null, now: Date = new Date()) => {
    const today = new Date(`${wallClock(now, timeZone).slice(0, 10)}T12:00:00Z`)
    const daysUntilMonday = (8 - today.getUTCDay()) % 7 || 7
    return new Date(today.getTime() + daysUntilMonday * 86_400_000).toISOString().slice(0, 10) + " 09:00"
}

export const fromPicker = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`

export const toPicker = (local: string) => new Date(local.replace(" ", "T"))

export const wallClockLabel = (local: string) =>
    toPicker(local).toLocaleString(dateLocale(), { weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hourCycle: "h23" })
