<script setup lang="ts">
import { computed, inject, provide } from "vue"
import { accordionKey, accordionPanelKey, type PanelValue } from "@/Composables/accordionContext"

const props = defineProps<{
    value: PanelValue
}>()

const accordion = inject(accordionKey)!

const isOpen = computed(() => accordion.isOpen(props.value))

provide(accordionPanelKey, {
    isOpen,
    headerId: computed(() => `${accordion.id}-header-${props.value}`),
    contentId: computed(() => `${accordion.id}-content-${props.value}`),
    toggle: () => accordion.toggle(props.value),
})
</script>

<template>
    <div class="app-accordionpanel" :class="{ 'app-accordionpanel-active': isOpen }">
        <slot />
    </div>
</template>
