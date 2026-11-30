import axios from "axios"
import { ref } from "vue"
import { useLayoutStore } from "@/Stores/layout"
import { useLiveUsers } from "@/Stores/active-users"
import { rememberStaffPresence, type StaffPresenceRow, type StaffStatus } from "@/Composables/useStaffPresence"

export const FOCUS_MINUTES = [30, 60, 240, 480] as const

export const UNTIL_TURNED_OFF = -1

export interface QuietHours {
    from: string
    to: string
}

export interface MyPresence {
    focus_until: string | null
    quiet_hours: QuietHours | null
    staff_status: StaffStatus | null
    row: StaffPresenceRow
}

export const isUntilTurnedOff = (until?: string | null): boolean => !!until && new Date(until).getUTCFullYear() >= 2099

export const isFocusingUntil = (until?: string | null, now = Date.now()): boolean => !!until && Date.parse(until) > now

export const focusUntil = ref<string | null>(null)
export const quietHours = ref<QuietHours | null>(null)
export const myStatus = ref<StaffStatus | null>(null)

let isSeeded = false
let changedAt = 0

/**
 * Seeded once from the page, then only the server's answers move it: the minute refresh, and the event every tab and
 * device of this person gets when it changes. A later page is never read again, as Back brings an old one.
 */
const seed = () => {
    const user = useLayoutStore().user
    if (isSeeded || !user?.id) return
    isSeeded = true
    focusUntil.value = user.settings?.focus_until ?? null
    quietHours.value = user.settings?.quiet_hours ?? null
    myStatus.value = user.settings?.staff_status ?? null
}

/** An answer asked for before the last change is older than it, so it is dropped. */
export const applyMyPresence = (mine: MyPresence | null | undefined, askedAt = Date.now()) => {
    if (!mine || askedAt < changedAt) return
    isSeeded = true
    focusUntil.value = mine.focus_until
    quietHours.value = mine.quiet_hours
    myStatus.value = mine.staff_status
    rememberStaffPresence([mine.row])
}

export const saveMyPresence = async (changes: { focus_minutes?: number; staff_status?: StaffStatus | null; quiet_hours?: QuietHours | null }) => {
    await axios.patch(route("grp.models.profile.update"), changes)
    changedAt = Date.now()
    seed()
    if (changes.staff_status !== undefined) myStatus.value = changes.staff_status
    if (changes.quiet_hours !== undefined) quietHours.value = changes.quiet_hours
    if (changes.focus_minutes !== undefined) {
        const minutes = changes.focus_minutes
        focusUntil.value = minutes === UNTIL_TURNED_OFF ? "2099-12-31T00:00:00.000Z" : minutes ? new Date(Date.now() + minutes * 60_000).toISOString() : null
    }
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { presence: 1 } }).catch(() => ({ data: null }))
    applyMyPresence(data?.me)
}

const isInQuietHours = (now: number): boolean => {
    const { from, to } = quietHours.value ?? {}
    if (!from || !to || from === to) return false
    const timeZone = useLayoutStore().user?.timezone ?? undefined
    const time = new Intl.DateTimeFormat("en-GB", { timeZone, hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).format(now)
    return from < to ? time >= from && time < to : time >= from || time < to
}

export const isQuietAt = (now: number): boolean => isFocusingUntil(focusUntil.value, now) || isInQuietHours(now)

export const isFocusOn = (): boolean => {
    seed()
    return isQuietAt(Date.now())
}

export const setFocus = async (minutes: number) => {
    await saveMyPresence({ focus_minutes: minutes })

    const me = useLiveUsers().liveUsers[useLayoutStore().user?.id ?? 0]
    if (me) {
        me.focus_until = focusUntil.value
        window.Echo?.join("grp.live.users").whisper("otherIsNavigating", { ...me, focus_changed: true })
    }
}
