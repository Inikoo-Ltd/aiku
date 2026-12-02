import { ref } from "vue"
import { useMediaQuery } from "@vueuse/core"
import { usePage } from "@inertiajs/vue3"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import type { StaffCall } from "@/Stores/staff-calls"

export const useIsCallPhone = () => useMediaQuery("(max-width: 767px), (max-height: 500px) and (pointer: coarse)")

export const callPartner = (call: StaffCall) => {
    if (call.conversation_type !== "dm" || !call.conversation_ulid) return null
    const myId = usePage().props?.auth?.user?.id
    return useStaffMessaging().conversationByUlid(call.conversation_ulid)?.participants.find((participant) => participant.id !== myId) ?? null
}

export const chatOpenedFromCalls = ref<string | null>(null)
