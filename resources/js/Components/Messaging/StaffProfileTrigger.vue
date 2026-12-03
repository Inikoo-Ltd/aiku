<script setup lang="ts">
import { hoverStaffProfile, leaveStaffProfile, pinStaffProfile } from "@/Composables/useStaffProfileCard"

const props = defineProps<{
    userId?: number | null
}>()

const onEnter = (event: Event) => {
    if (props.userId) hoverStaffProfile(props.userId, event.currentTarget as HTMLElement)
}

const onClick = (event: MouseEvent) => {
    if (props.userId) pinStaffProfile(props.userId, event.currentTarget as HTMLElement)
}
</script>

<template>
    <span class="inline-flex max-w-full" :class="userId ? 'cursor-pointer' : ''" @mouseenter="onEnter" @mouseleave="leaveStaffProfile" @click="onClick" @focusin="onEnter" @focusout="leaveStaffProfile">
        <slot />
    </span>
</template>
