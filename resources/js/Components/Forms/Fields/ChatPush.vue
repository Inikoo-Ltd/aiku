<!--
  - Author Louis Perez
  - Created on 01-12-2026-16h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed } from "vue"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faAt, faBell, faBellSlash, faComment, faUsers } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

library.add(faAt, faBell, faBellSlash, faComment, faUsers)

type Kind = "direct" | "group" | "mention"

const props = defineProps<{
    form: any
    fieldName: string
    options?: any
    fieldData: object
}>()

const { permission, endpoint, busy, failed, enable, disable } = useWebPushDevice()

const kinds: { key: Kind, label: string, hint: string, icon: string }[] = [
    { key: "direct", label: ctrans("Direct messages"), hint: ctrans("A colleague writes to you alone"), icon: "fal fa-comment" },
    { key: "group", label: ctrans("Group chats"), hint: ctrans("Every message of the groups and teams you are in, except the ones you muted"), icon: "fal fa-users" },
    { key: "mention", label: ctrans("Mentions"), hint: ctrans("Somebody writes @ and your name, in any chat"), icon: "fal fa-at" },
]

const isOn = (kind: Kind) => props.form[props.fieldName]?.[kind] !== false

const setOn = (kind: Kind, on: boolean) => {
    props.form[props.fieldName] = { ...Object.fromEntries(kinds.map(({ key }) => [key, isOn(key)])), [kind]: on }
}

const blockedReason = computed((): string | null => {
    if (isIosDevice && !isStandaloneApp) {
        return ctrans("On iPhone or iPad, add Aiku to your home screen (Share → Add to Home Screen) and open it from there")
    }
    if (!isPushSupported) {
        return ctrans("This browser does not support notifications")
    }
    return permission.value === "denied" ? ctrans("Notifications are blocked in this browser. Allow them in the browser settings") : null
})
</script>

<template>
    <div class="w-full text-sm">
        <div class="divide-y divide-gray-100 rounded-lg border border-gray-200">
            <label v-for="kind in kinds" :key="kind.key" class="flex cursor-pointer items-center gap-3 px-4 py-3">
                <FontAwesomeIcon :icon="kind.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                <span class="min-w-0 flex-1">
                    <span class="block font-medium text-gray-900">{{ kind.label }}</span>
                    <span class="block text-xs text-gray-400">{{ kind.hint }}</span>
                </span>
                <ToggleSwitch
                    :inputId="`chat-push-${kind.key}`"
                    :aria-label="kind.label"
                    :modelValue="isOn(kind.key)"
                    class="chat-push-toggle shrink-0"
                    @update:modelValue="(on: boolean) => setOn(kind.key, on)" />
            </label>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
            <span v-if="blockedReason" class="text-gray-500">{{ blockedReason }}</span>
            <template v-else>
                <span class="text-gray-600">{{ endpoint ? ctrans("Notifications are on for this device") : ctrans("Notifications are off for this device") }}</span>
                <Button type="tertiary" size="xs" :label="endpoint ? ctrans('Turn off') : ctrans('Turn on')" :loading="busy" @click.prevent="endpoint ? disable() : enable()">
                    <template #icon>
                        <FontAwesomeIcon :icon="endpoint ? 'fal fa-bell-slash' : 'fal fa-bell'" :class="endpoint ? 'text-amber-500' : 'text-green-600'" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </template>
            <span v-if="failed" class="text-xs text-red-600">{{ ctrans("Could not change notifications on this device") }}</span>
        </div>
    </div>
</template>

<style scoped>
.chat-push-toggle.p-toggleswitch-checked :deep(.p-toggleswitch-slider) {
    background: var(--app-accent);
}

.chat-push-toggle.p-toggleswitch-checked:hover :deep(.p-toggleswitch-slider) {
    background: var(--app-accent-strong);
}
</style>
