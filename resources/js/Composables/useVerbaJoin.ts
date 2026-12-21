/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { computed, ref } from "vue"
import axios from "axios"
import { useLayoutStore } from "@/Stores/layout"

const joinPreview = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("join_preview") : null
const opsPreview = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("ops_preview") : null

export const isJoinLaterToday = ref(false)

export const joinLater = () => {
    isJoinLaterToday.value = true
    axios.patch(route("grp.models.profile.update"), { verba_join_later: true }).catch(() => {
        // ponytail: not saved means the page asks again on the next visit, nothing lost
    })
}

export const isOpsNotNowToday = ref(false)

export const opsNotNow = () => {
    isOpsNotNowToday.value = true
    axios.patch(route("grp.models.profile.update"), { verba_ops_not_now: true }).catch(() => {
        // ponytail: not saved means the window shows again on the next visit, nothing lost
    })
}

export const OPS_CONTEXTS = ["StaffTask", "Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote", "Ticket"]

export type VerbaSlackJoin = {
    linked: boolean
    workspace: string | null
    returning: boolean
    company: string
    consent_version: string
    terms_version: string
    start_route: { name: string, parameters?: Record<string, string> }
}

export const useVerbaJoin = () => {
    const layout = useLayoutStore()
    const preview = layout.app?.environment === "local" ? joinPreview : null

    const slackJoin = computed<VerbaSlackJoin | null>(() => isJoinLaterToday.value ? null : layout.user?.verba_slack_join
        ?? (preview ? { linked: preview !== "unlinked", workspace: preview === "other" ? "AW Advantage" : null, returning: true, company: "AW", consent_version: "preview", terms_version: "preview", start_route: { name: "grp.chat.staff.slack.connect.private.start" } } : null))
    const mustJoin = computed(() => (layout.currentRoute ?? "").startsWith("grp.chat.staff.") && !!slackJoin.value)

    return { slackJoin, mustJoin }
}

export type VerbaOpsJoin = VerbaSlackJoin & { closed: boolean, deadline?: string | null, failure?: { at: string, reason: string } | null, rehearsal?: boolean, ask_today: boolean }

export const useVerbaOpsJoin = () => {
    const layout = useLayoutStore()
    const preview = layout.app?.environment === "local" ? opsPreview : null
    const opsJoin = computed<VerbaOpsJoin | null>(() => (layout.user as { verba_ops_join?: VerbaOpsJoin | null } | undefined)?.verba_ops_join
        ?? (preview ? { linked: true, workspace: null, returning: true, company: "AW", consent_version: "preview", terms_version: "preview", start_route: { name: "grp.chat.staff.slack.connect.private.start" }, closed: preview === "closed", deadline: preview === "closed" ? null : "2026-12-14T12:00:00+00:00", rehearsal: preview === "rehearsal", ask_today: preview !== "closed" } : null))
    const opsClosed = computed(() => !!opsJoin.value?.closed)
    const opsAskToday = computed(() => !!opsJoin.value && !opsJoin.value.closed && opsJoin.value.ask_today && !isOpsNotNowToday.value)

    return { opsJoin, opsClosed, opsAskToday }
}

export const recordVerbaJoin = (event: string) => axios.post(route("grp.chat.staff.slack.connect.event"), { event }).catch(() => {
    // ponytail: analytics only, a lost row changes nothing for the person
})
