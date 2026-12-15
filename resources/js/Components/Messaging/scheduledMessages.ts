/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { computed, inject, ref } from "vue"
import axios from "axios"
import { layoutStructure } from "@/Composables/useLayoutStructure"

export interface StaffMessageSchedule {
    id: number
    state: "pending" | "sending" | "sent" | "failed" | "cancelled"
    text: string
    has_mentions: boolean
    is_reply: boolean
    send_at: string
    send_at_local: string
    timezone: string
    failure_reason: string | null
    target: { kind: "slack" | "verba"; id: number; name: string; url: string }
}

export { fromPicker, inAnHour, nextMondayAtNine, toPicker, tomorrowAtNine, wallClock, wallClockLabel } from "@/Components/Messaging/scheduleTimes"

export const useUserTimezone = () => {
    const layout = inject("layout", layoutStructure)
    return computed(() => layout?.user?.timezone ?? Intl.DateTimeFormat().resolvedOptions().timeZone)
}

const schedules = ref<StaffMessageSchedule[]>([])
let loading: Promise<void> | null = null

export const useScheduledMessages = () => {
    const load = () => {
        loading ??= axios.get(route("grp.chat.staff.scheduled.index"))
            .then(({ data }) => {
                schedules.value = data.data
            })
            .catch(() => undefined)
            .finally(() => {
                loading = null
            })
        return loading
    }
    const waiting = computed(() => schedules.value.filter((schedule) => schedule.state === "pending" || schedule.state === "sending").length)
    const failed = computed(() => schedules.value.filter((schedule) => schedule.state === "failed").length)
    return { schedules, load, waiting, failed }
}

export const errorOf = (exception: any, fallback: string): string => {
    const errors = exception?.response?.data?.errors
    return (errors && (Object.values(errors)[0] as string[] | undefined)?.[0]) ?? exception?.response?.data?.message ?? fallback
}
