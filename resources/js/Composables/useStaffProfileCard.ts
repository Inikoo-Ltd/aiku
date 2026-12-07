import { reactive } from "vue"
import axios from "axios"
import { rememberStaffPresence } from "@/Composables/useStaffPresence"

export interface StaffProfileCardData {
    id: number
    name: string
    is_me: boolean
    avatar: { original: string; [size: string]: string } | null
    organisations: { slug: string; code: string; name: string }[]
    last_active_at: number | null
    timezone: string
    is_outside_hours: boolean | null
}

const OPEN_DELAY_MS = 350
const CLOSE_DELAY_MS = 200
const KEEP_MS = 60_000

export const staffProfileCard = reactive<{ userId: number | null; anchor: DOMRect | null; pinned: boolean }>({ userId: null, anchor: null, pinned: false })

const loaded = new Map<number, { at: number; request: Promise<StaffProfileCardData> }>()
let openTimer: ReturnType<typeof setTimeout> | undefined
let closeTimer: ReturnType<typeof setTimeout> | undefined

export const loadStaffProfileCard = (userId: number): Promise<StaffProfileCardData> => {
    const known = loaded.get(userId)
    if (known && Date.now() - known.at < KEEP_MS) return known.request

    const request = axios.get(route("grp.chat.staff.people.show", userId)).then(({ data }) => {
        rememberStaffPresence([data.data])
        return data.data as StaffProfileCardData
    })
    request.catch(() => loaded.delete(userId))
    loaded.set(userId, { at: Date.now(), request })

    return request
}

export const hoverStaffProfile = (userId: number, target: HTMLElement) => {
    clearTimeout(closeTimer)
    clearTimeout(openTimer)
    loadStaffProfileCard(userId).catch(() => null)
    openTimer = setTimeout(() => {
        staffProfileCard.userId = userId
        staffProfileCard.anchor = target.getBoundingClientRect()
    }, OPEN_DELAY_MS)
}

export const pinStaffProfile = (userId: number, target: HTMLElement) => {
    clearTimeout(closeTimer)
    clearTimeout(openTimer)
    loadStaffProfileCard(userId).catch(() => null)
    staffProfileCard.userId = userId
    staffProfileCard.anchor = target.getBoundingClientRect()
    staffProfileCard.pinned = true
}

export const leaveStaffProfile = () => {
    clearTimeout(openTimer)
    if (staffProfileCard.pinned) return
    closeTimer = setTimeout(closeStaffProfile, CLOSE_DELAY_MS)
}

export const keepStaffProfile = () => clearTimeout(closeTimer)

export const closeStaffProfile = () => {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    staffProfileCard.userId = null
    staffProfileCard.anchor = null
    staffProfileCard.pinned = false
}
