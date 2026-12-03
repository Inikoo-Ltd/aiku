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

export const verbaCallSummariesUnread = () => Number((useLayoutStore() as unknown as Record<string, unknown>).verba_call_summaries_unread ?? 0)

export const applyCallSummariesUpdate = (update: { call_summaries_unread: number; activity_unread: number }) => {
    setVerbaCallSummariesUnread(update.call_summaries_unread)
    if (currentRoute() !== ACTIVITY_ROUTE) setUnread(update.activity_unread)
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
            const { data } = await axios.get(route("grp.chat.staff.activity.unread"), { headers: { "X-Background-Request": "1" } })
            setUnread(data.unread)
            setVerbaCallSummariesUnread(data.call_summaries ?? 0)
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
