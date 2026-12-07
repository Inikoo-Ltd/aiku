import { computed, onMounted, onUnmounted, ref, watch, type Ref } from "vue"
import { router, usePage } from "@inertiajs/vue3"
import axios from "axios"
import { useLayoutStore } from "@/Stores/layout"

const REFRESH_MS = 60_000

const ACTIVITY_ROUTE = "grp.chat.staff.activity"
const OPEN_CHAT_ROUTES = ["grp.chat.staff.show", "grp.chat.staff.groups.show", "grp.chat.staff.slack.show"]

const cameFromActivity = ref(false)
const currentRoute = () => (usePage().url, route().current() ?? "")

export const isVerbaActivityOpen = computed(() => currentRoute() === ACTIVITY_ROUTE || (cameFromActivity.value && OPEN_CHAT_ROUTES.includes(currentRoute())))

const followRoute = () => {
    const name = currentRoute()
    if (name === ACTIVITY_ROUTE) cameFromActivity.value = true
    else if (!OPEN_CHAT_ROUTES.includes(name)) cameFromActivity.value = false
}

let lastLoaded = 0

const setUnread = (count: number) => {
    (useLayoutStore() as unknown as Record<string, unknown>).verba_activity_unread = count
}

export const verbaActivityUnread = () => Number((useLayoutStore() as unknown as Record<string, unknown>).verba_activity_unread ?? 0)

export const setVerbaCallSummariesUnread = (count: number) => {
    (useLayoutStore() as unknown as Record<string, unknown>).verba_call_summaries_unread = count
}

export const setVerbaMissedCalls = (count: number) => {
    (useLayoutStore() as unknown as Record<string, unknown>).verba_missed_calls = count
}

export const verbaMissedCalls = () => Number((useLayoutStore() as unknown as Record<string, unknown>).verba_missed_calls ?? 0)

export const verbaCallsBadge = () => verbaMissedCalls() + verbaCallSummariesUnread()

export const markCallsSeen = async () => {
    setVerbaMissedCalls(0)
    setVerbaCallSummariesUnread(0)
    try {
        await axios.post(route("grp.chat.staff.calls.seen"), {}, { headers: { "X-Background-Request": "1" } })
    } catch {
        return
    }
}

const fetchVerbaCounts = async () => {
    const { data } = await axios.get(route("grp.chat.staff.activity.unread"), { headers: { "X-Background-Request": "1" } })
    setUnread(data.unread)
    setVerbaCallSummariesUnread(data.call_summaries ?? 0)
    setVerbaMissedCalls(route().current("grp.chat.staff.calls.index") ? 0 : data.missed_calls ?? 0)
}

export const refreshVerbaCounts = async () => {
    try {
        await fetchVerbaCounts()
    } catch {
        return
    }
}

let countsTimer: ReturnType<typeof setTimeout> | null = null

export const refreshVerbaCountsSoon = () => {
    if (countsTimer) clearTimeout(countsTimer)
    countsTimer = setTimeout(() => void refreshVerbaCounts(), 500)
}

export const verbaCallSummariesUnread = () => Number((useLayoutStore() as unknown as Record<string, unknown>).verba_call_summaries_unread ?? 0)

export type NewCallSummary = { call_ulid: string; title: string; failed: boolean }

const NEW_SUMMARY_KEY = "verba:new-call-summary"
const readNewSummary = (): NewCallSummary | null => {
    try {
        const saved = localStorage.getItem(NEW_SUMMARY_KEY)
        return saved ? (JSON.parse(saved) as NewCallSummary) : null
    } catch {
        return null
    }
}

export const newCallSummary = ref<NewCallSummary | null>(readNewSummary())

const keepNewSummary = (summary: NewCallSummary | null) => {
    newCallSummary.value = summary
    try {
        if (summary) localStorage.setItem(NEW_SUMMARY_KEY, JSON.stringify(summary))
        else localStorage.removeItem(NEW_SUMMARY_KEY)
    } catch {
        return
    }
}

export const dismissNewCallSummary = (callUlid?: string) => {
    if (!callUlid || newCallSummary.value?.call_ulid === callUlid) keepNewSummary(null)
}

export const applyCallSummariesUpdate = (update: { call_summaries_unread: number; activity_unread: number; new_summary?: NewCallSummary | null }) => {
    setVerbaCallSummariesUnread(update.call_summaries_unread)
    setUnread(update.activity_unread)
    if (update.new_summary) keepNewSummary(update.new_summary)
    if (update.call_summaries_unread === 0) keepNewSummary(null)
}

export const markVerbaActivityRead = async (key: string) => {
    setUnread(Math.max(0, verbaActivityUnread() - 1))
    try {
        await axios.post(route("grp.chat.staff.activity.read"), { key }, { headers: { "X-Background-Request": "1" } })
    } catch {
        return
    }
}

export const markVerbaActivitySeen = async () => {
    await axios.post(route("grp.chat.staff.activity.seen"), {}, { headers: { "X-Background-Request": "1" } })
    lastLoaded = Date.now()
    setUnread(0)
}

export function useVerbaActivity(isVerba: Ref<boolean>) {
    const load = async () => {
        if (!isVerba.value || document.visibilityState !== "visible" || Date.now() - lastLoaded < REFRESH_MS) return
        lastLoaded = Date.now()
        try {
            await fetchVerbaCounts()
        } catch {
            return
        }
    }

    let stopListening: (() => void) | null = null
    onMounted(() => {
        followRoute()
        load()
        stopListening = router.on("navigate", () => {
            followRoute()
            load()
        })
        document.addEventListener("visibilitychange", load)
    })
    watch(isVerba, load)
    onUnmounted(() => {
        stopListening?.()
        document.removeEventListener("visibilitychange", load)
    })
}
