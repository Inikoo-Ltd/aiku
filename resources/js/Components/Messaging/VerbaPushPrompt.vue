<script setup lang="ts">
import { computed, ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faTimes } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { claimThisDevice, isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"
import { ctrans } from "@/Composables/useTrans"

library.add(faBell, faTimes)

const DISMISSED_KEY = "verba-push-prompt-dismissed"

const readDismissed = () => {
    try {
        return localStorage.getItem(DISMISSED_KEY) === "1"
    } catch {
        return false
    }
}

const publicKey = computed(() => (usePage().props as { web_push_key?: string | null }).web_push_key ?? null)
const { permission, endpoint, checked, busy, failed, enable } = useWebPushDevice()
const isDismissed = ref(readDismissed())
const needsHomeScreen = isIosDevice && !isStandaloneApp
const isShown = computed(() => !!publicKey.value && !isDismissed.value && (needsHomeScreen || (isPushSupported && checked.value && !endpoint.value)))
const text = computed(() => {
    if (needsHomeScreen) return ctrans("For messages and calls on this iPhone: Share → Add to Home Screen, then open Verba from there.")
    if (permission.value === "denied") return ctrans("Notifications are blocked. Allow them for this site in the browser settings.")
    return failed.value ? ctrans("Could not turn on notifications on this device") : ctrans("Get messages and calls on this phone")
})

const dismiss = () => {
    isDismissed.value = true
    try {
        localStorage.setItem(DISMISSED_KEY, "1")
    } catch {
        return
    }
}

const turnOn = async () => {
    if (!publicKey.value) return
    await enable(publicKey.value)
    const userId = (usePage().props as { auth?: { user?: { id?: number } } }).auth?.user?.id
    if (endpoint.value && userId) claimThisDevice(userId).catch(() => undefined)
}
</script>

<template>
    <section v-if="isShown" class="verba-push mt-2 flex items-center gap-2 rounded-xl border border-gray-200 bg-white py-1 pl-3 pr-1 text-[13px] leading-4 text-gray-700">
        <FontAwesomeIcon icon="fal fa-bell" class="shrink-0 text-[var(--app-accent)]" fixed-width aria-hidden="true" />
        <span class="min-w-0 flex-1" :class="failed && 'text-red-600'">{{ text }}</span>
        <Button v-if="!needsHomeScreen && permission !== 'denied'" type="tertiary" size="xs" class="shrink-0 bg-white" :label="ctrans('Turn on')" :loading="busy" @click="turnOn">
            <template #icon><FontAwesomeIcon icon="fal fa-bell" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
        </Button>
        <button type="button" class="flex h-11 w-10 shrink-0 items-center justify-center text-gray-400" :aria-label="ctrans('Not now')" @click="dismiss">
            <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
        </button>
    </section>
</template>
