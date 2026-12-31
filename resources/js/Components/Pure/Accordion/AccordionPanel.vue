<script setup lang="ts">
import { computed, provide } from "vue"
import { accordionKey, accordionPanelKey, isPanelOpen, toggledPanels, type PanelValue } from "@/Composables/accordionContext"
import { injectRequired } from "@/Composables/injectRequired"

const props = defineProps<{
    value: PanelValue
}>()

const accordion = injectRequired(accordionKey)

const isOpen = computed(() => isPanelOpen(accordion.open.value, props.value))

provide(accordionPanelKey, {
    isOpen,
    headerId: computed(() => `${accordion.id}-header-${props.value}`),
    contentId: computed(() => `${accordion.id}-content-${props.value}`),
    toggle: () => {
        accordion.open.value = toggledPanels(accordion.open.value, props.value, accordion.multiple.value)
    },
})
</script>

<template>
    <div class="app-accordionpanel" :class="{ 'app-accordionpanel-active': isOpen }">
        <slot />
    </div>
</template>
