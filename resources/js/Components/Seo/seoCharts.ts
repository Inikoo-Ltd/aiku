/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

export type DailySearch = {
    day: string
    clicks: number
    impressions: number
}

export type SearchSummary = {
    days_with_data: number
    first_day: string | null
    last_day: string | null
    clicks: number
    impressions: number
    ctr: number
    position: number | null
    daily: DailySearch[]
}

export type SearchPerformance = SearchSummary & {
    is_connected: boolean
    site_url: string | null
    service_account_email: string | null
    latest_stored_day: string | null
    comparison: (SearchSummary & { from: string, to: string, label: string | null }) | null
}

export type DeviceVitals = { lcp: number | null, inp: number | null, cls: number | null, samples?: number } | null

export type PageSpeedSummary = {
    crux: { period_start: string | null, period_end: string | null, devices: Record<"phone" | "desktop", DeviceVitals> } | null
    visitors: { days: number, devices: Record<"phone" | "desktop", DeviceVitals> } | null
}

/* Daily line charts of the SEO pages: the SEO dashboard and the Search Console tab of an SEO site (INI-715) */

export const formatDay = (day: string, pattern: string) => useFormatTime(`${day}T00:00:00`, { formatTime: pattern })

export const comparedWithText = (compared: { label: string | null, from: string, to: string } | null | undefined) => compared
    ? ctrans("Compared with :period, :from to :to", {
        period: (compared.label ?? "").toLowerCase(),
        from: formatDay(compared.from, "mdy"),
        to: formatDay(compared.to, "mdy"),
    })
    : ""

export const accentColor = () => getComputedStyle(document.documentElement).getPropertyValue("--app-accent").trim() || "#4f46e5"

const toDayKey = (date: Date) => [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, "0"),
    String(date.getDate()).padStart(2, "0"),
].join("-")

export const fillCalendar = <Key extends string>(records: Array<{ day: string } & Record<Key, number>>, keys: Key[]) => {
    const toCalendarDay = (day: string, record?: Record<Key, number>) => ({
        day,
        ...Object.fromEntries(keys.map((key) => [key, record?.[key] ?? null])),
    }) as { day: string } & Record<Key, number | null>

    if (records.length < 2) {
        return records.map((record) => toCalendarDay(record.day, record))
    }

    const recordsByDay = new Map(records.map((record) => [record.day, record]))
    const calendar = []
    const cursor = new Date(`${records[0].day}T00:00:00`)
    const lastDay = new Date(`${records[records.length - 1].day}T00:00:00`)

    while (cursor <= lastDay) {
        const day = toDayKey(cursor)

        calendar.push(toCalendarDay(day, recordsByDay.get(day)))
        cursor.setDate(cursor.getDate() + 1)
    }

    return calendar
}

/**
 * The compared period's values of one figure on the days of the chart: the backend has already
 * moved each compared day onto the matching day of the period.
 */
export const comparedSeries = <Row extends { day: string }>(days: { day: string }[], compared: Row[] | undefined, value: (record: Row) => number) => {
    const byDay = new Map((compared ?? []).map((record) => [record.day, value(record)]))

    return days.map((record) => byDay.get(record.day) ?? null)
}

export const comparedDataset = (figure: string, period: string | null | undefined, data: (number | null)[], extra: Record<string, unknown> = {}) => ({
    label: ctrans(":figure, :period", { figure, period: (period ?? "").toLowerCase() }),
    data,
    spanGaps: false,
    borderColor: accentColor(),
    backgroundColor: accentColor(),
    borderWidth: 1.5,
    borderDash: [2, 3],
    pointRadius: 0,
    tension: 0.25,
    ...extra,
})

export const dailyChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: { position: "bottom", align: "start", labels: { boxWidth: 12, boxHeight: 2, color: "#4b5563" } },
    },
    scales: {
        x: { grid: { display: false }, ticks: { color: "#6b7280", maxTicksLimit: 8, maxRotation: 0 } },
        y: { beginAtZero: true, border: { display: false }, grid: { color: "#f3f4f6" }, ticks: { color: "#6b7280", precision: 0, maxTicksLimit: 5 } },
    },
}
