import type { Countable } from "@/Composables/packs"

export interface DayPlanArtisan {
    id: number
    name: string
    start: number
    end: number
    capacity: number
    reason: "off" | "holiday" | "leave" | "half_day" | "no_shift" | "day_off" | null
}

export interface DayPlanEarnings {
    is_hourly: boolean
    is_agency: boolean
    bonus: number | null
    bonus_low: number | null
    bonus_high: number | null
    guru: number
    day: number
    day_low: number
    day_high: number
    estimated: number
    few_sessions: number
    not_estimated: number
    estimated_minutes: number
    planned_minutes: number
}

export interface DayPlanExclusion {
    id: number
    artisan: string
    artefact_code: string
    artefact_name: string | null
    excluded_by: string | null
    created_at: string
}

export interface DayPlanStep extends Countable {
    id: number
    employee_id: number | null
    position: number
    is_locked: boolean
    unplaced_reason: string | null
    unplaced_label: string | null
    minutes: number | null
    planned_minutes: number | null
    source: "artisan" | "target" | "team" | "so_far" | "manual" | "untimed" | null
    source_label: string | null
    step: string
    artefact_id: number | null
    artefact_code: string | null
    artefact_name: string | null
    reference: string
    job_order_slug: string
    also: string[]
    quantity: number
    now_with: string | null
    only_for: number[]
    is_excluded: boolean
    excluded_ids: number[]
    profile: null | { rate: number, low: number | null, high: number | null, sessions: number }
    is_done: boolean
    is_being_worked: boolean
    is_not_open: boolean
    needed_by: string | null
    is_late: boolean
    short_materials: string[]
    materials_unchecked: boolean
    is_first_time: boolean
    waits_for: string[]
    not_applied: string | null
    share_with: { employee_id: number, name: string, quantity: number, line_quantity: number, minutes: number }[]
}
