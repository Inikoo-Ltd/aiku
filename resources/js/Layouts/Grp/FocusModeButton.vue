<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from "vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSmile } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { FOCUS_MINUTES, UNTIL_TURNED_OFF, focusUntil, isFocusOn, isQuietAt, isUntilTurnedOff, quietHours, setFocus } from "@/Composables/useFocusMode"
import { isStatusDialogOpen } from "@/Composables/useStaffStatus"
import { leaveUntilOf, statusOf } from "@/Composables/useStaffPresence"
import { useLayoutStore } from "@/Stores/layout"
import { lazyComponent } from "@/Composables/lazyComponent"

library.add(faSmile)

const StaffStatusDialog = lazyComponent(() => import("@/Components/Messaging/StaffStatusDialog.vue"))
const isStatusDialogNeeded = ref(isStatusDialogOpen.value)
watch(isStatusDialogOpen, (open) => { if (open) isStatusDialogNeeded.value = true })

const menu = ref()
const now = ref(Date.now())
const errorMessage = ref("")
let ticker: ReturnType<typeof setInterval> | undefined

onMounted(() => {
    isFocusOn()
    ticker = setInterval(() => (now.value = Date.now()), 30_000)
})
onUnmounted(() => clearInterval(ticker))

const hasFocus = computed(() => !!focusUntil.value && Date.parse(focusUntil.value) > now.value)
const isOn = computed(() => isQuietAt(now.value))
const endsAt = computed(() => {
    if (!hasFocus.value) return isOn.value ? quietHours.value?.to ?? "" : ""
    return isUntilTurnedOff(focusUntil.value) ? "" : new Date(focusUntil.value!).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })
})
const onLabel = computed(() => (endsAt.value ? ctrans("Do not disturb until :time", { time: endsAt.value }) : ctrans("Do not disturb")))

const myId = computed(() => useLayoutStore().user?.id)
const leaveLabel = computed(() => (myId.value && leaveUntilOf(myId.value) ? statusOf(myId.value)?.label ?? "" : ""))
const buttonLabel = computed(() => [leaveLabel.value, isOn.value ? onLabel.value : ""].filter(Boolean).join(" · ") || ctrans("Status and do not disturb"))

const durationLabel = (minutes: number) =>
    minutes < 60 ? ctrans(":minutes minutes", { minutes: String(minutes) }) : ctrans(":hours h", { hours: String(minutes / 60) })

const choose = async (minutes: number) => {
    errorMessage.value = ""
    try {
        await setFocus(minutes)
        now.value = Date.now()
    } catch {
        errorMessage.value = ctrans("Do not disturb could not be changed")
    }
}

const items = computed(() => [
    {
        label: isOn.value ? onLabel.value : ctrans("Do not disturb: no pop-ups, sounds, Slack or phone alerts"),
        items: [
            ...FOCUS_MINUTES.map((minutes) => ({ label: durationLabel(minutes), command: () => choose(minutes) })),
            { label: ctrans("Until I turn it off"), command: () => choose(UNTIL_TURNED_OFF) },
            ...(hasFocus.value ? [{ label: ctrans("Turn off"), command: () => choose(0) }] : []),
            { separator: true },
            { label: ctrans("Set a status or quiet hours"), command: () => (isStatusDialogOpen.value = true) },
        ],
    },
])
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="h-7 flex items-center gap-x-1.5 rounded-md px-2 text-xs ring-1 focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)]"
            :class="isOn ? 'ring-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]' : 'ring-gray-300 text-gray-500 hover:bg-gray-200'"
            :title="errorMessage || buttonLabel"
            aria-haspopup="true"
            @click="(event) => menu.toggle(event)">
            <span v-if="leaveLabel || isOn" class="text-sm leading-none" aria-hidden="true">{{ leaveLabel ? "🌴" : "🧘" }}</span>
            <FontAwesomeIcon v-else icon="fal fa-smile" fixed-width aria-hidden="true" />
            <span v-if="isOn && endsAt" class="whitespace-nowrap" aria-hidden="true">{{ endsAt }}</span>
            <span class="sr-only">{{ buttonLabel }}</span>
        </button>
        <FloatingMenu ref="menu" :model="items" />
        <StaffStatusDialog v-if="isStatusDialogNeeded" />
        <p v-if="errorMessage" class="absolute right-0 top-full mt-1 whitespace-nowrap text-xs text-red-600">{{ errorMessage }}</p>
    </div>
</template>
