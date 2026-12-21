<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPhone, faPhoneSlash, faVideo, faTimes } from "@fal"
import Image from "@/Common/Components/Image.vue"
import StaffCallCameraCheck from "@/Components/Messaging/Call/StaffCallCameraCheck.vue"
import { callPartner, useIsCallPhone } from "@/Composables/useCallPhone"
import { useStaffCalls, type StaffCall } from "@/Stores/staff-calls"
import { nameFor } from "@/Composables/useStaffNicknames"
import { alertOnce, alertWayIsOn, chosenAlertSound, playChosenSound, soundBlocked } from "@/Composables/useNotificationSound"
import { isFocusOn, isQuietAt } from "@/Composables/useFocusMode"

library.add(faPhone, faPhoneSlash, faVideo, faTimes)

const StaffCallPanel = defineAsyncComponent(() => import("@/Components/Messaging/Call/StaffCallPanel.vue"))
const StaffCallPageMarks = defineAsyncComponent(() => import("@/Components/Messaging/Call/StaffCallPageMarks.vue"))

const store = useStaffCalls()
const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | null = null
let ringSoundTimer: ReturnType<typeof setInterval> | null = null
let titleTimer: ReturnType<typeof setInterval> | null = null
let originalTitle: string | null = null

const isInvited = (call: StaffCall) => !!store.myInvite(call)
const callerOf = (call: StaffCall) => {
    const invite = store.myInvite(call)
    return invite ? nameFor(invite.invited_by_id, invite.invited_by_name ?? call.started_by_name) : nameFor(call.started_by_user_id, call.started_by_name)
}
const ringsSince = (call: StaffCall) => {
    const invite = store.myInvite(call)
    return (invite ? store.invitesSeenAt[`${call.ulid}:${invite.rung_at}`] : call.local_started_at) ?? now.value
}
const isRingTimeLeft = (call: StaffCall) => (!isInvited(call) && call.conversation_type !== "dm") || now.value - ringsSince(call) < store.ringSeconds * 1000

const isSilenced = (call: StaffCall) => isQuietAt(now.value) || !!call.silenced_user_ids?.includes(store.myId as number)

const incoming = computed(() => Object.values(store.calls).filter((call) => store.isRingingMe(call) && !isSilenced(call) && isRingTimeLeft(call) && store.active?.call.ulid !== call.ulid))
const ringing = computed(() => incoming.value.filter((call) => (call.conversation_type === "dm" || isInvited(call)) && !store.active))

const isPhone = useIsCallPhone()
const ringingText = (call: StaffCall) => (call.kind === "screen" ? ctrans(":name wants to share their screen", { name: call.started_by_name }) : call.kind === "video" ? ctrans("Video call") : ctrans("Voice call"))
const fullScreenRing = computed(() => (isPhone.value ? ringing.value[0] ?? null : null))
const cards = computed(() => incoming.value.filter((call) => call.ulid !== fullScreenRing.value?.ulid))

const wantsCallPush = () => (usePage().props.auth as { user?: { settings?: { chat_push?: { direct: boolean } } } } | undefined)?.user?.settings?.chat_push?.direct === true

const stopRingAlerts = () => {
    if (ringSoundTimer) clearInterval(ringSoundTimer)
    if (titleTimer) clearInterval(titleTimer)
    ringSoundTimer = titleTimer = null
    if (originalTitle !== null) document.title = originalTitle
    originalTitle = null
}

watch(() => ringing.value.map((call) => call.ulid).join(","), (ulids) => {
    stopRingAlerts()
    const call = ringing.value[0]
    if (!ulids || !call) return
    const callingTitle = (call.kind === "screen" ? ctrans(":name wants to share their screen", { name: call.started_by_name }) : ctrans(":name is calling you", { name: callerOf(call) }))
    alertOnce({
        event: "colleague",
        key: `staff-call:${call.ulid}:${store.myInvite(call)?.rung_at ?? ""}`,
        title: callingTitle,
        body: ctrans("Open aiku to answer"),
        tag: `staff-call-${call.ulid}`,
        sound: chosenAlertSound("colleague"),
        isPushed: wantsCallPush(),
    })
    ringSoundTimer = setInterval(() => {
        if (document.visibilityState === "visible" && alertWayIsOn("colleague", "sound") && !isFocusOn()) {
            playChosenSound(chosenAlertSound("colleague"))
        }
    }, 3000)
    originalTitle = document.title
    titleTimer = setInterval(() => (document.title = document.title === callingTitle ? originalTitle! : callingTitle), 1000)
})

onMounted(() => {
    isFocusOn()
    store.init()
    clock = setInterval(() => (now.value = Date.now()), 1000)
})

onBeforeUnmount(() => {
    if (clock) clearInterval(clock)
    stopRingAlerts()
})
</script>

<template>
    <section v-if="fullScreenRing" class="fixed inset-0 z-[86] flex h-[100dvh] flex-col bg-gray-900 pb-[calc(2rem+env(safe-area-inset-bottom))] pt-[calc(2rem+env(safe-area-inset-top))] font-desk text-white landscape:py-4" role="alert" :aria-label="ctrans('Incoming call')">
        <div class="flex min-h-0 flex-1 flex-col items-center justify-center gap-3 px-6 text-center landscape:gap-1">
            <span class="flex h-32 w-32 animate-pulse items-center justify-center overflow-hidden rounded-full bg-gray-700 text-5xl font-semibold landscape:h-16 landscape:w-16 landscape:text-2xl">
                <Image v-if="callPartner(fullScreenRing)?.avatar" :src="callPartner(fullScreenRing)?.avatar" :alt="fullScreenRing.started_by_name" image-cover />
                <template v-else>{{ fullScreenRing.started_by_name.charAt(0).toUpperCase() }}</template>
            </span>
            <p class="max-w-full truncate text-2xl font-semibold">{{ callerOf(fullScreenRing) }}</p>
            <p class="text-gray-300">{{ ringingText(fullScreenRing) }}</p>
            <p v-if="soundBlocked" class="text-xs text-gray-400">{{ ctrans("Click anywhere in aiku once to hear the ring.") }}</p>
            <p v-if="store.error?.conversationUlid === fullScreenRing.conversation_ulid" class="text-sm text-red-300">{{ store.error?.text }}</p>
        </div>
        <div class="flex shrink-0 items-start justify-evenly px-2 text-xs">
            <button type="button" class="flex w-24 flex-col items-center gap-2" @click="store.decline(fullScreenRing)">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-red-600 text-2xl"><FontAwesomeIcon icon="fal fa-phone-slash" fixed-width aria-hidden="true" /></span>{{ ctrans("Decline") }}
            </button>
            <button type="button" class="flex w-24 flex-col items-center gap-2 disabled:opacity-50" :disabled="!!store.joining" @click="store.accept(fullScreenRing, true)">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-green-600 text-2xl"><FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" /></span>{{ ctrans("Answer with camera on") }}
            </button>
            <button type="button" class="flex w-24 flex-col items-center gap-2 disabled:opacity-50" :disabled="!!store.joining" @click="store.accept(fullScreenRing, false)">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-green-600 text-2xl"><FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" /></span>{{ ctrans("Accept") }}
            </button>
        </div>
    </section>

    <div v-if="cards.length" class="fixed flex flex-col" :class="isPhone ? 'inset-x-0 top-0 z-[87] max-h-[60dvh] overflow-y-auto bg-white pt-[env(safe-area-inset-top)] shadow-md' : 'right-3 top-14 z-[80] w-[calc(100vw-1.5rem)] max-w-xs gap-2'">
        <div
            v-for="call in cards"
            :key="call.ulid"
            class="bg-white p-3 text-sm text-gray-900"
            :class="isPhone ? 'border-b border-gray-200 [&_button]:min-h-[44px]' : ['rounded-lg shadow-xl ring-1 ring-gray-200', call.conversation_type === 'dm' && !store.active && 'ring-2 ring-[var(--app-accent)]']"
            :role="isPhone ? 'alert' : 'alertdialog'"
            :aria-label="ctrans('Incoming call')">
            <div class="flex items-start gap-2">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]" :class="call.conversation_type === 'dm' && !store.active && 'animate-pulse'">
                    <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ store.myInvite(call) ? ctrans(":name is calling you into a meeting", { name: nameFor(store.myInvite(call)?.invited_by_id, store.myInvite(call)?.invited_by_name ?? call.started_by_name) }) : call.conversation_type === "dm" ? (call.kind === "screen" ? ctrans(":name wants to share their screen", { name: call.started_by_name }) : ctrans(":name is calling you", { name: nameFor(call.started_by_user_id, call.started_by_name) })) : ctrans(":name started a call", { name: call.started_by_name }) }}
                    </p>
                    <p v-if="call.conversation_type !== 'dm' && call.conversation_name" class="truncate text-xs text-gray-500">{{ call.conversation_name }}</p>
                    <p v-if="store.active" class="text-xs text-gray-500">{{ ctrans("Answering leaves your current call.") }}</p>
                    <p v-else-if="soundBlocked && call.conversation_type === 'dm'" class="text-xs text-gray-500">{{ ctrans("Click anywhere in aiku once to hear the ring.") }}</p>
                </div>
                <button v-if="call.conversation_type !== 'dm'" type="button" :aria-label="ctrans('Dismiss')" class="flex h-7 w-7 items-center justify-center rounded text-gray-400 hover:bg-gray-100" @click="store.decline(call)">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                </button>
            </div>
            <p v-if="store.error && store.error.conversationUlid === call.conversation_ulid" class="mt-2 text-xs text-red-600">{{ store.error.text }}</p>
            <div class="mt-3 flex gap-2">
                <button
                    v-if="call.conversation_type === 'dm'"
                    type="button"
                    class="flex flex-1 items-center justify-center gap-1.5 rounded-md bg-red-600 px-3 py-1.5 font-medium text-white transition duration-200 hover:bg-red-700"
                    @click="store.decline(call)">
                    <FontAwesomeIcon icon="fal fa-phone-slash" fixed-width aria-hidden="true" />
                    {{ ctrans("Decline") }}
                </button>
                <button
                    type="button"
                    class="flex flex-1 items-center justify-center gap-1.5 rounded-md bg-green-600 px-3 py-1.5 font-medium text-white transition duration-200 hover:bg-green-700 disabled:opacity-50"
                    :disabled="!!store.joining"
                    @click="store.accept(call, false)">
                    <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                    {{ call.conversation_type === "dm" ? ctrans("Accept") : ctrans("Join") }}
                </button>
                <button
                    type="button"
                    v-tooltip="ctrans('Answer with camera on')"
                    :aria-label="ctrans('Answer with camera on')"
                    class="flex items-center justify-center rounded-md bg-green-600 px-3 py-1.5 text-white transition duration-200 hover:bg-green-700 disabled:opacity-50"
                    :disabled="!!store.joining"
                    @click="store.accept(call, true)">
                    <FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>

    <StaffCallPanel v-if="store.active" :key="store.active.token" :join="store.active" />
    <StaffCallPageMarks />
    <StaffCallCameraCheck />
</template>
