<!--
  - Author Louis Perez
  - Created on 24-11-2026-17h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed } from "vue"
import { usePage } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faDesktop, faMobile } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

withDefaults(defineProps<{ compact?: boolean }>(), { compact: false })

const { permission, endpoint, checked, busy, failed, silenced, enable, disable } = useWebPushDevice()

const isTouchDevice = useMediaQuery("(pointer: coarse)")

const icon = computed(() => isTouchDevice.value ? faMobile : faDesktop)

const canPush = computed(() => isPushSupported && !!(usePage().props.auth as { user?: { webpush_public_key?: string | null } } | undefined)?.user?.webpush_public_key)

const state = computed(() => {
    if (isIosDevice && !isStandaloneApp) {
        return "home_screen"
    }
    if (permission.value === "denied" || permission.value === "unsupported") {
        return permission.value
    }
    if (failed.value) {
        return "failed"
    }
    const isOn = canPush.value ? !!endpoint.value : permission.value === "granted" && !silenced.value

    return isOn ? "on" : "off"
})

const looks = {
    on: "text-green-400 bg-green-400/15 ring-1 ring-green-400/60 shadow-[0_0_10px_rgba(74,222,128,0.45)]",
    off: "text-[var(--chat-muted)] ring-1 ring-[var(--chat-line)] hover:text-[var(--chat-text)]",
    denied: "text-[var(--chat-muted)] ring-1 ring-[var(--chat-line)] cursor-help",
    unsupported: "text-[var(--chat-muted)] ring-1 ring-[var(--chat-line)] cursor-help",
    home_screen: "text-[var(--chat-muted)] ring-1 ring-[var(--chat-line)] cursor-help",
    failed: "text-red-400 ring-1 ring-red-400/60",
}

const tooltip = computed(() => ({
    on: ctrans("Notifications are on for this device. Click to turn them off"),
    off: ctrans("Turn on notifications on this device"),
    denied: ctrans("Notifications are blocked in this browser. Allow them in the browser settings"),
    unsupported: ctrans("This browser does not support notifications"),
    home_screen: ctrans("On iPhone or iPad, add Aiku to your home screen (Share → Add to Home Screen) and open it from there"),
    failed: ctrans("Could not change notifications on this device. Click to try again"),
}[state.value]))

const onClick = () => {
    if (busy.value || !["on", "off", "failed"].includes(state.value)) {
        return
    }

    const isRegistered = endpoint.value !== null || state.value === "on"
    isRegistered ? disable() : enable()
}
</script>

<template>
    <button
        v-if="!compact || (checked && state !== 'on')"
        v-tooltip="tooltip"
        type="button"
        data-rail="desktop_alerts"
        :aria-label="tooltip"
        :aria-pressed="state === 'on'"
        :aria-busy="busy || !checked"
        class="relative flex shrink-0 items-center justify-center rounded-full transition-colors"
        :class="[looks[state], compact ? 'h-6 w-6 text-[11px]' : 'h-7 w-7 text-xs']"
        @click="onClick">
        <LoadingIcon v-if="busy" />
        <FontAwesomeIcon v-else :icon="icon" fixed-width aria-hidden="true" />
        <span v-if="state === 'denied' || state === 'unsupported'" class="absolute h-px w-4 rotate-45 bg-current" aria-hidden="true" />
    </button>
</template>
