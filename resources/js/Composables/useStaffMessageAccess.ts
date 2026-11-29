/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

export type StaffMessageAccessStatus = "pending" | "approved" | "refused" | "closed" | "expired"

export type StaffMessageAccessSummary = {
    id: string
    subject: string
    requested_by: string
    approved_by: string | null
    reason: "legal_obligation" | "formal_investigation"
    period_from: string
    period_to: string
    status: StaffMessageAccessStatus
    created_at: string
}

export const accessReasonLabel = (reason: StaffMessageAccessSummary["reason"]) =>
    reason === "legal_obligation" ? ctrans("Legal obligation") : ctrans("Formal investigation")

export const accessStatus = (status: StaffMessageAccessStatus): { label: string; class: string } =>
    ({
        pending: { label: ctrans("Waiting for approval"), class: "text-amber-600" },
        approved: { label: ctrans("Open"), class: "text-green-600" },
        refused: { label: ctrans("Refused"), class: "text-red-600" },
        closed: { label: ctrans("Closed"), class: "text-gray-500" },
        expired: { label: ctrans("Expired"), class: "text-gray-500" },
    })[status]

export const accessPeriod = (request: { period_from: string; period_to: string }) =>
    `${useFormatTime(request.period_from)} - ${useFormatTime(request.period_to)}`

export const accessError = (error: any): string =>
    Object.values<string[]>(error?.response?.data?.errors ?? {})[0]?.[0] ??
    error?.response?.data?.message ??
    ctrans("Something went wrong. Try again.")
