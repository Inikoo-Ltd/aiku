/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { ctrans } from "@/Composables/useTrans"
import type { UsageColumn } from "@/Components/DevOps/UsageTable.vue"

export type Totals = { users: number, seconds: number, views: number, clicks: number, busiest_module?: string | null, days?: number }
export type Daily = { date: string, users: number, seconds: number, clicks: number }
export type UsageModule = { module: string, users: number, seconds: number, views: number, clicks: number, previous_seconds?: number | null }
export type UsagePage = { route: string, module: string, users: number, views: number, seconds: number, clicks: number, p95?: number | null, avg?: number | null }
export type Person = { user_id: number, name: string, username?: string | null, top_module?: string | null, department?: string | null, seconds: number, views: number, clicks: number, pages?: number, days: number }
export type UsageElement = { element: string, clicks: number, users: number, pages: number }
export type ComparedPerson = { user_id: number, name: string, seconds: number, views: number, clicks: number, days: number, modules: { module: string, seconds: number }[], pages: { route: string, seconds: number, views: number, clicks: number }[] }
export type HourCells = { timezone: string, since: string | null, cells: { day: number, hour: number, seconds: number, users: number, clicks: number }[] }
export type UsageZone = "local" | "utc"
export type DetailKind = "module" | "page" | "person" | "element"
export type UsageDetailData = {
    kind: DetailKind
    key: string
    days: number
    name: string
    totals: Totals
    daily: Daily[]
    modules?: UsageModule[]
    pages?: UsagePage[]
    people?: Person[]
    elements?: UsageElement[]
    hours?: HourCells
    hoursUtc?: HourCells | null
}
export type Usage = {
    days: number
    hoursUtc: HourCells | null
    from: string
    to: string
    dataSince: string | null
    totals: Totals
    previous: Totals
    modules: UsageModule[]
    daily: Daily[]
    pages: UsagePage[]
    people: Person[]
    elements: UsageElement[]
    compare: ComparedPerson[] | null
    calendar: { from: string, to: string, since: string | null, days: { date: string, users: number, seconds: number, clicks: number }[] }
    hours: HourCells
}
export type HeatMetric = "seconds" | "users" | "clicks"

export const hours = (seconds: number | null | undefined) => (Number(seconds ?? 0) / 3600).toFixed(1)
export const number = (value: number | null | undefined) => Intl.NumberFormat().format(Number(value ?? 0))
export const pageName = (route: string) => {
    const segments = route.replace(/^grp\.(org\.)?/, "").split(".")
    return segments.filter((segment, index) => index === segments.length - 1 ? segment !== "index" : segment !== "show").join(" › ")
}
export const elementName = (element: string) => {
    const [kind, ...rest] = element.split(":")
    const target = rest.join(":")
    return { kind, target: ["nav", "top"].includes(kind) ? pageName(target) : target }
}
export const change = (current: number, previous: number | null | undefined) => previous ? Math.round((current - previous) / previous * 100) : null

export const heatZero = "var(--tone-fill-strong, #e5e7eb)"
export const heatRamp = ["#ccfbf1", "#5eead4", "#14b8a6", "#0f766e", "#134e4a"]
export const heatColour = (value: number, max: number) => value > 0 && max > 0 ? heatRamp[Math.max(0, Math.min(4, Math.ceil(value / max * 5) - 1))] : heatZero
export const emptyCell = { boxShadow: `inset 0 0 0 1px ${heatZero}` }

export const usageColumns = (): Record<"modules" | "pages" | "people" | "elements", UsageColumn[]> => ({
    modules: [{ key: "users", label: ctrans("Users") }, { key: "seconds", label: ctrans("Hours"), format: "hours" }, { key: "views", label: ctrans("Views") }, { key: "clicks", label: ctrans("Clicks") }],
    pages: [{ key: "users", label: ctrans("Users") }, { key: "views", label: ctrans("Views") }, { key: "seconds", label: ctrans("Hours"), format: "hours" }, { key: "clicks", label: ctrans("Clicks") }],
    people: [{ key: "seconds", label: ctrans("Hours"), format: "hours" }, { key: "days", label: ctrans("Days") }, { key: "views", label: ctrans("Views") }, { key: "clicks", label: ctrans("Clicks") }],
    elements: [{ key: "clicks", label: ctrans("Clicks") }, { key: "users", label: ctrans("Users") }, { key: "pages", label: ctrans("Pages") }],
})
