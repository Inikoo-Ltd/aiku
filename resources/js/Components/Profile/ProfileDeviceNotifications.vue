<!--
  - Author Louis Perez
  - Created on 24-11-2026-17h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed } from "vue"
import { usePage } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBell, faBellSlash } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

const { permission, endpoint, checked, busy, failed, silenced, enable, disable } = useWebPushDevice()

const canPush = computed(() => isPushSupported && !!(usePage().props.auth as { user?: { webpush_public_key?: string | null } } | undefined)?.user?.webpush_public_key)

const isOn = computed(() => canPush.value ? !!endpoint.value : permission.value === "granted" && !silenced.value)

const blockedReason = computed((): string | null => {
    if (isIosDevice && !isStandaloneApp) {
        return ctrans("On iPhone or iPad, add Aiku to your home screen (Share → Add to Home Screen) and open it from there")
    }
    if (permission.value === "unsupported") {
        return ctrans("This browser does not support notifications")
    }
    return permission.value === "denied" ? ctrans("Notifications are blocked in this browser. Allow them in the browser settings") : null
})
</script>

<template>
    <div class="flex items-start gap-x-3 rounded-xl bg-gray-50 px-4 py-3 ring-1 ring-inset ring-gray-100">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-[color:var(--profile-accent)] ring-1 ring-gray-200">
            <FontAwesomeIcon :icon="isOn && !blockedReason ? faBell : faBellSlash" fixed-width aria-hidden="true" />
        </div>
        <div class="min-w-0 flex-1">
            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Notifications") }}</dt>
            <dd class="text-sm font-medium text-gray-900">
                <span v-if="blockedReason" class="font-normal text-gray-500">{{ blockedReason }}</span>
                <span v-else-if="!checked" class="skeleton block h-5 w-40 rounded" />
                <template v-else>{{ isOn ? ctrans("Notifications are on for this device") : ctrans("Notifications are off for this device") }}</template>
            </dd>
            <p v-if="failed" role="alert" class="mt-1 text-xs text-red-600">{{ ctrans("Could not change notifications on this device") }}</p>
        </div>
        <Button v-if="checked && !blockedReason" type="tertiary" size="xs" class="shrink-0 self-center" :label="isOn ? ctrans('Turn off') : ctrans('Turn on')" :loading="busy" @click="isOn ? disable() : enable()">
            <template #icon>
                <FontAwesomeIcon :icon="isOn ? faBellSlash : faBell" :class="isOn ? 'text-amber-500' : 'text-green-600'" fixed-width aria-hidden="true" />
            </template>
        </Button>
    </div>
</template>
