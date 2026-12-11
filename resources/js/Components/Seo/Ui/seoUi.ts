/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

/* Shared look of the SEO menu (INI-731): score bands, their colours and number helpers */

export type Band = "excellent" | "good" | "fair" | "weak"

/** Text, stroke and soft background classes of a score band; the band name is always shown too, never the colour alone */
export const bandStyles: Record<Band | "none", { text: string, stroke: string, soft: string, bar: string }> = {
    excellent: { text: "text-green-700", stroke: "stroke-green-600", soft: "bg-green-50 text-green-800 ring-green-600/20", bar: "bg-green-500" },
    good: { text: "text-green-700", stroke: "stroke-green-500", soft: "bg-green-50 text-green-800 ring-green-600/20", bar: "bg-green-400" },
    fair: { text: "text-amber-700", stroke: "stroke-amber-500", soft: "bg-amber-50 text-amber-800 ring-amber-600/20", bar: "bg-amber-400" },
    weak: { text: "text-red-700", stroke: "stroke-red-500", soft: "bg-red-50 text-red-800 ring-red-600/20", bar: "bg-red-400" },
    none: { text: "text-gray-500", stroke: "stroke-gray-300", soft: "bg-gray-50 text-gray-700 ring-gray-500/20", bar: "bg-gray-300" },
}

export const bandOf = (band: string | null | undefined) => bandStyles[(band ?? "none") as Band] ?? bandStyles.none

/** The band of a 0-100 score without one from the backend (PageSpeed, site health): 90+ excellent, 70+ good, 50+ fair */
export const bandFor = (score: number | null | undefined): Band | "none" => score === null || score === undefined ? "none" : score >= 90 ? "excellent" : score >= 70 ? "good" : score >= 50 ? "fair" : "weak"

/** 1,234 · 12.3K · 4.5M: the short form SEO tools use for big counts, no decimals from 100 */
export const compact = (value: number | null | undefined, locale?: string) => value === null || value === undefined || Number.isNaN(value)
    ? "-"
    : new Intl.NumberFormat(locale, { notation: Math.abs(value) >= 10000 ? "compact" : "standard", maximumFractionDigits: Math.abs(value) >= 10000 ? 1 : Math.abs(value) >= 100 ? 0 : 2 }).format(value)

/** Google position badge: top 3 green, top 10 accent, the rest grey */
export const positionClass = (position: number | null | undefined) => position === null || position === undefined
    ? "bg-gray-50 text-gray-500"
    : position <= 3 ? "bg-green-50 text-green-800" : position <= 10 ? "bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]" : "bg-gray-100 text-gray-700"

/** Small "You" tag marking our own domain in a comparison */
export const youTag = "ml-1.5 rounded bg-[var(--app-accent)] px-1.5 py-0.5 text-[10px] font-semibold uppercase text-[var(--app-accent-text)]"
