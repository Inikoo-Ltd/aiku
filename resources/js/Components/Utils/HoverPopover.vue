<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { onBeforeUnmount, ref } from "vue"
import Popover from "@/Components/Utils/AnchoredPopover.vue"

// A white box for figures on a table row (HELP-5221): opens after the mouse rests on the trigger, so passing over a
// column does not flash it, and a click pins it open for its buttons. Moving into the box keeps it open to copy figures.
const props = withDefaults(defineProps<{
    enabled?: boolean
    openDelay?: number
}>(), {
    enabled: true,
    openDelay: 1000,
})

const HIDE_DELAY_IN_MS = 300

const _popover = ref()
const _trigger = ref<HTMLElement | null>(null)
const isPinned = ref(false)
let openTimeout: ReturnType<typeof setTimeout> | undefined
let hideTimeout: ReturnType<typeof setTimeout> | undefined

const clearTimers = () => {
    clearTimeout(openTimeout)
    clearTimeout(hideTimeout)
}
const show = () => {
    if (!_popover.value?.visible) {
        _popover.value?.show({ currentTarget: _trigger.value }, _trigger.value)
    }
}
const hide = () => _popover.value?.hide()
const onTriggerEnter = () => {
    clearTimers()
    openTimeout = setTimeout(show, props.openDelay)
}
const scheduleHide = () => {
    clearTimers()
    if (!isPinned.value) {
        hideTimeout = setTimeout(hide, HIDE_DELAY_IN_MS)
    }
}
const onTriggerClick = () => {
    clearTimers()
    if (isPinned.value) {
        hide()
        return
    }
    isPinned.value = true
    show()
}
const onPopoverHide = () => {
    clearTimers()
    isPinned.value = false
}

onBeforeUnmount(clearTimers)

defineExpose({ hide })
</script>

<template>
    <span
        ref="_trigger"
        :class="enabled ? 'cursor-pointer' : ''"
        :role="enabled ? 'button' : undefined"
        :tabindex="enabled ? 0 : undefined"
        @mouseenter="enabled && onTriggerEnter()"
        @mouseleave="enabled && scheduleHide()"
        @click="enabled && onTriggerClick()"
        @keydown.enter="enabled && onTriggerClick()"
    >
        <slot />

        <Popover v-if="enabled" ref="_popover" class="max-w-[95vw]" @hide="onPopoverHide">
            <div @mouseenter="clearTimers" @mouseleave="scheduleHide">
                <slot name="content" />
            </div>
        </Popover>
    </span>
</template>
