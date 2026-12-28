/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { ctrans } from "@/Composables/useTrans"
import { dateLocale } from "@/Composables/dateLocale"

export type Tone = "neutral" | "good" | "warn" | "bad"
export const toneColours: Record<Tone, string> = { neutral: "#94a3b8", good: "#10b981", warn: "#f59e0b", bad: "#e11d48" }
export const toneText: Record<Tone, string> = { neutral: "", good: "", warn: "text-amber-600", bad: "text-rose-600" }

export type Count = { key: string, label: string, tone: Tone }
export type SectionKey = "dashboard" | "requests" | "jobs" | "commands" | "scheduledTasks" | "exceptions" | "queries" | "notifications" | "mail" | "cache" | "outgoing" | "users" | "logs"
export type TraceKind = "request" | "job" | "command"
export type SectionDefinition = {
    key: SectionKey
    title: string
    icon: string
    rail: "main" | "activity" | "monitoring"
    noun: string
    chart: Count[]
    columns: Count[]
    hasTotal: boolean
    hasTiming: boolean
    hasDurationChart: boolean
    canDrill: boolean
    trace?: TraceKind
    defaultSort: string
}

export type Point = { bucket_start: string, [value: string]: number | string | null }
export type Row = { group_hash: string, label: string | null, [value: string]: number | string | null }
export type Run = { id?: number, created_at: string, duration?: number | null, execution_id?: string | null, execution_source?: string | null, [value: string]: number | string | boolean | null | undefined }
export type SectionData = { section: SectionKey, range: string, limit: number, series: Point[], rows: Row[], slow?: Run[], guests?: number }
export type GroupData = { section: SectionKey, hash: string, range: string, order: "latest" | "slowest", label: string | null, series: Point[], runs: Run[] }

const statusCounts = (): Count[] => [
    { key: "ok", label: "1/2/3xx", tone: "neutral" },
    { key: "client_errors", label: "4xx", tone: "warn" },
    { key: "server_errors", label: "5xx", tone: "bad" },
]
const sendCounts = (): Count[] => [
    { key: "sent", label: ctrans("Sent"), tone: "neutral" },
    { key: "failed", label: ctrans("Failed"), tone: "bad" },
]

export const sectionDefinitions = (): SectionDefinition[] => {
    const timed = { hasTotal: true, hasTiming: true, hasDurationChart: true, defaultSort: "total_duration" }
    const jobCounts: Count[] = [
        { key: "processed", label: ctrans("Processed"), tone: "neutral" },
        { key: "released", label: ctrans("Released"), tone: "warn" },
        { key: "failed", label: ctrans("Failed"), tone: "bad" },
    ]
    const taskCounts: Count[] = [
        { key: "processed", label: ctrans("Processed"), tone: "neutral" },
        { key: "skipped", label: ctrans("Skipped"), tone: "warn" },
        { key: "failed", label: ctrans("Failed"), tone: "bad" },
    ]
    const commandCounts: Count[] = [
        { key: "ok", label: ctrans("Successful"), tone: "neutral" },
        { key: "failed", label: ctrans("Failed"), tone: "bad" },
    ]
    const exceptionCounts: Count[] = [
        { key: "handled", label: ctrans("Handled"), tone: "good" },
        { key: "unhandled", label: ctrans("Unhandled"), tone: "bad" },
    ]
    const cacheCounts: Count[] = [
        { key: "hits", label: ctrans("Hits"), tone: "good" },
        { key: "misses", label: ctrans("Misses"), tone: "warn" },
        { key: "writes", label: ctrans("Writes"), tone: "neutral" },
        { key: "fails", label: ctrans("Failures"), tone: "bad" },
    ]

    return [
        { key: "dashboard", title: ctrans("Dashboard"), icon: "fal fa-th-large", rail: "main", noun: "", chart: [], columns: [], hasTotal: false, hasTiming: false, hasDurationChart: false, canDrill: false, defaultSort: "" },
        { key: "requests", title: ctrans("Requests"), icon: "fal fa-globe", rail: "activity", noun: ctrans("Routes"), chart: statusCounts(), columns: statusCounts(), canDrill: true, trace: "request", ...timed },
        { key: "jobs", title: ctrans("Queue jobs"), icon: "fal fa-briefcase", rail: "activity", noun: ctrans("Queue jobs"), chart: jobCounts, columns: [{ key: "queued", label: ctrans("Queued"), tone: "neutral" }, ...jobCounts], canDrill: true, trace: "job", ...timed },
        { key: "commands", title: ctrans("Commands"), icon: "fal fa-terminal", rail: "activity", noun: ctrans("Commands"), chart: commandCounts, columns: commandCounts, canDrill: true, trace: "command", ...timed },
        { key: "scheduledTasks", title: ctrans("Scheduled tasks"), icon: "fal fa-clock", rail: "activity", noun: ctrans("Scheduled tasks"), chart: taskCounts, columns: taskCounts, canDrill: true, ...timed },
        { key: "exceptions", title: ctrans("Exceptions"), icon: "fal fa-exclamation-triangle", rail: "activity", noun: ctrans("Exceptions"), chart: exceptionCounts, columns: [...exceptionCounts, { key: "users_count", label: ctrans("Users"), tone: "neutral" }], hasTotal: true, hasTiming: false, hasDurationChart: false, canDrill: false, defaultSort: "occurrences" },
        { key: "queries", title: ctrans("Queries"), icon: "fal fa-database", rail: "activity", noun: ctrans("Queries"), chart: [{ key: "executed", label: ctrans("Executed"), tone: "neutral" }], columns: [], canDrill: true, ...timed },
        { key: "notifications", title: ctrans("Notifications"), icon: "fal fa-bell", rail: "activity", noun: ctrans("Notifications"), chart: sendCounts(), columns: [{ key: "queued", label: ctrans("Queued"), tone: "neutral" }, { key: "failed", label: ctrans("Failed"), tone: "bad" }], canDrill: true, ...timed },
        { key: "mail", title: ctrans("Mail"), icon: "fal fa-envelope", rail: "activity", noun: ctrans("Mailables"), chart: sendCounts(), columns: [{ key: "queued", label: ctrans("Queued"), tone: "neutral" }, { key: "failed", label: ctrans("Failed"), tone: "bad" }], canDrill: true, ...timed },
        { key: "cache", title: ctrans("Cache"), icon: "fal fa-hdd", rail: "activity", noun: ctrans("Keys"), chart: cacheCounts, columns: cacheCounts, hasTotal: true, hasTiming: true, hasDurationChart: true, canDrill: false, defaultSort: "calls" },
        { key: "outgoing", title: ctrans("Outgoing requests"), icon: "fal fa-paper-plane", rail: "activity", noun: ctrans("Hosts"), chart: statusCounts(), columns: statusCounts(), canDrill: true, ...timed },
        { key: "users", title: ctrans("Users"), icon: "fal fa-users", rail: "monitoring", noun: ctrans("Users"), chart: [], columns: [
            { key: "client_errors", label: "4xx", tone: "warn" },
            { key: "server_errors", label: "5xx", tone: "bad" },
            { key: "exceptions", label: ctrans("Exceptions"), tone: "bad" },
            { key: "jobs", label: ctrans("Queue jobs"), tone: "neutral" },
        ], hasTotal: true, hasTiming: false, hasDurationChart: false, canDrill: false, defaultSort: "calls" },
        { key: "logs", title: ctrans("Logs"), icon: "fal fa-stream", rail: "monitoring", noun: "", chart: [], columns: [], hasTotal: false, hasTiming: false, hasDurationChart: false, canDrill: false, defaultSort: "" },
    ]
}

export const compact = (value: number | string | null | undefined) => Intl.NumberFormat(undefined, { notation: "compact", maximumFractionDigits: 1 }).format(Number(value ?? 0))
export const whole = (value: number | string | null | undefined) => Intl.NumberFormat().format(Number(value ?? 0))
export const sum = (points: Record<string, unknown>[], key: string) => points.reduce((total, point) => total + Number(point[key] ?? 0), 0)

export const utcDate = (value: string) => new Date(value.replace(" ", "T") + "Z")
export const localTime = (value: string) => utcDate(value).toLocaleString(dateLocale(), { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", second: "2-digit" })
export const bucketLabel = (bucket: string, range: string) => {
    const date = utcDate(bucket)
    return range === "7d" ? date.toLocaleString(dateLocale(), { weekday: "short", hour: "2-digit", minute: "2-digit" }) : date.toLocaleTimeString(undefined, { hour: "2-digit", minute: "2-digit" })
}

export const countChart = (points: Record<string, unknown>[], counts: Count[], range: string) => ({
    labels: points.map(point => bucketLabel(String(point.bucket_start), range)),
    datasets: counts.map(count => ({ label: count.label, data: points.map(point => Number(point[count.key] ?? 0)), colour: toneColours[count.tone] })),
    legend: counts.map(count => ({ label: count.label, value: compact(sum(points, count.key)), colour: toneColours[count.tone] })),
})

export const routeParts = (label: string | null) => {
    const match = (label ?? "").match(/^\[([^\]]*)\]\s*(.*)$/)
    return match ? { methods: match[1].replace(/"/g, "").split(",").join("|"), path: match[2] } : { methods: "", path: label ?? "" }
}
