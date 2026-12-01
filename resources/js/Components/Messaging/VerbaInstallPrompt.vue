<!--
  - Author Louis Perez
  - Created on 01-12-2026-16h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faDownload, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useVerbaInstall } from "@/Composables/useVerbaApp"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

library.add(faBell, faDownload, faTimes)

const DISMISSED_KEY = "verba-install-prompt-dismissed"

const readDismissed = () => {
    try {
        return localStorage.getItem(DISMISSED_KEY) === "1"
    } catch {
        return false
    }
}

const dismissed = ref(readDismissed())
const { permission, endpoint, checked, busy, failed, enable } = useWebPushDevice()
const { installPrompt, install } = useVerbaInstall()

const needsHomeScreen = isIosDevice && !isStandaloneApp
const canPush = computed(() => isPushSupported && !!(usePage().props.auth as { user?: { webpush_public_key?: string | null } } | undefined)?.user?.webpush_public_key)
const offersPush = computed(() => canPush.value && checked.value && !endpoint.value && permission.value !== "denied" && !needsHomeScreen)
const visible = computed(() => !dismissed.value && (needsHomeScreen || offersPush.value || !!installPrompt.value))

const dismiss = () => {
    dismissed.value = true
    try {
        localStorage.setItem(DISMISSED_KEY, "1")
    } catch {
        return
    }
}
</script>

<template>
    <section v-if="visible" class="mx-2 my-2 rounded-lg bg-[var(--desk-chip)] px-3 py-2.5 text-[13px] text-[var(--desk-text)]" :aria-label="ctrans('Get Verba on this device')">
        <div class="flex items-start gap-2">
            <DeskIcon class="mt-0.5 text-lg" />
            <p class="min-w-0 flex-1 font-bold text-[var(--desk-strong)]">{{ ctrans("Get Verba on this device") }}</p>
            <button type="button" class="shrink-0 rounded p-0.5 hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Not now')" v-tooltip="ctrans('Not now')" @click="dismiss">
                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
            </button>
        </div>
        <p class="mt-1">
            {{ needsHomeScreen
                ? ctrans("Add Verba to your Home Screen (Share → Add to Home Screen), open it from there, and turn notifications on.")
                : ctrans("Messages reach you here even when Aiku is closed.") }}
        </p>
        <div v-if="!needsHomeScreen" class="mt-2 flex flex-wrap gap-2">
            <Button v-if="installPrompt" type="tertiary" size="xs" class="!border-transparent !bg-[var(--desk-strong)] !text-[var(--desk-sidebar)]" :label="ctrans('Install Verba')" @click="install">
                <template #icon><FontAwesomeIcon icon="fal fa-download" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
            <Button v-if="offersPush" type="tertiary" size="xs" class="!border-transparent !bg-[var(--desk-strong)] !text-[var(--desk-sidebar)]" :label="ctrans('Turn on notifications')" :loading="busy" @click="enable()">
                <template #icon><FontAwesomeIcon icon="fal fa-bell" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>
        <p v-if="failed" class="mt-1 text-xs text-red-300">{{ ctrans("Could not change notifications on this device") }}</p>
    </section>
</template>
