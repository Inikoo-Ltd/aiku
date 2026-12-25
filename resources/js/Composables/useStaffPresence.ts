/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { reactive, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { isFocusingUntil, isUntilTurnedOff } from "@/Composables/useFocusMode"
import { useLayoutStore } from "@/Stores/layout"
import { useLiveUsers } from "@/Stores/active-users"
import { dateLocale } from "@/Composables/dateLocale"

export interface StaffStatus {
    emoji: string | null
    text: string | null
    until: string | null
    clear_after?: string | null
}

export interface StaffPresenceRow {
    id: number
    last_active_at?: number | null
    slack_active?: boolean
    status?: StaffStatus | null
    quiet_until?: string | null
    leave_until?: string | null
}

export type StaffPresence = "online" | "idle" | "focus" | "offline"

const ACTIVE_WINDOW_SECONDS = 15 * 60

const rows = reactive<Record<number, StaffPresenceRow>>({})

/** Read by everything below, so dots and statuses change when their time comes without asking the server. */
const now = ref(Date.now())
if (typeof window !== "undefined") setInterval(() => (now.value = Date.now()), 15_000)

export const rememberStaffPresence = (people: StaffPresenceRow[]) => {
    for (const { id, last_active_at, slack_active, status, quiet_until, leave_until } of people) {
        rows[id] = { id, last_active_at, slack_active, status, quiet_until, leave_until }
    }
}

const isRecentlyActive = (id: number) => {
    const at = rows[id]?.last_active_at
    return !!at && now.value / 1000 - at < ACTIVE_WINDOW_SECONDS
}

/** A colleague's browser says it turned do not disturb on or off, ahead of the next minute refresh. */
export const rememberQuietUntil = (id: number, until: string | null) => {
    if (rows[id]) rows[id].quiet_until = until
}

/** Online: an aiku tab or the app in use in the last 15 minutes, or active in Slack. Idle: a tab is open, nobody is at it. */
export const reachOf = (id: number): "online" | "idle" | "offline" => {
    if (id === useLayoutStore().user?.id) return "online"
    const hasTab = useLiveUsers().liveUsers[id]?.action === "navigate"
    if (isRecentlyActive(id) || rows[id]?.slack_active) return "online"
    // ponytail: until the first presence answer a connected person counts as online
    if (hasTab) return rows[id] ? "idle" : "online"
    return "offline"
}

export const quietUntilOf = (id: number): string | null =>
    [rows[id] ? rows[id].quiet_until : useLiveUsers().liveUsers[id]?.focus_until].find((until) => isFocusingUntil(until, now.value)) ?? null

export const presenceOf = (id: number | null | undefined): StaffPresence => {
    if (!id) return "offline"
    return quietUntilOf(id) ? "focus" : reachOf(id)
}

const leaveEnd = (until: string) => (until.length === 10 ? Date.parse(`${until}T23:59:59`) : Date.parse(until))

export const leaveUntilOf = (id: number): string | null => {
    const until = rows[id]?.leave_until
    return until && leaveEnd(until) >= now.value ? until : null
}

const leaveLabel = (until: string) => {
    const ends = new Date(leaveEnd(until))
    const isPartOfDay = until.length !== 10 && ends.getUTCSeconds() === 0
    return isPartOfDay
        ? ctrans("On leave until :time", { time: ends.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) })
        : ctrans("On leave until :date", { date: (until.length === 10 ? new Date(`${until}T12:00:00`) : ends).toLocaleDateString(dateLocale(), { weekday: "short", day: "numeric", month: "short" }) })
}

const timeLabel = (iso: string) =>
    new Date(iso).toDateString() === new Date(now.value).toDateString()
        ? new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })
        : new Date(iso).toLocaleString(dateLocale(), { weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })

/** Leave comes first: aiku knows it, and a status is what somebody forgot to clear. */
export const statusOf = (id: number | null | undefined): { emoji: string; label: string } | null => {
    if (!id) return null
    const leave = leaveUntilOf(id)
    if (leave) {
        return { emoji: "🌴", label: leaveLabel(leave) }
    }
    const status = rows[id]?.status
    if (!status || (status.until && Date.parse(status.until) <= now.value)) return null
    return {
        emoji: status.emoji ?? "💬",
        label: [status.text, status.until ? ctrans("until :time", { time: timeLabel(status.until) }) : null].filter(Boolean).join(" · "),
    }
}

export const presenceLabel = (id: number): string => {
    const quiet = quietUntilOf(id)
    if (quiet) return isUntilTurnedOff(quiet) ? ctrans("Do not disturb") : ctrans("Do not disturb until :time", { time: timeLabel(quiet) })
    const reach = reachOf(id)
    return reach === "online" ? ctrans("Active") : reach === "idle" ? ctrans("Away") : ctrans("Offline")
}
