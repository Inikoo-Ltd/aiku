<script setup lang="ts">
import { computed, provide, ref, shallowRef, useId, useSlots, watch } from "vue"
import { accordionKey, type AccordionValue } from "@/Composables/accordionContext"
import { moveFocus } from "@/Composables/rovingFocus"

const props = defineProps<{
    value?: AccordionValue
    multiple?: boolean
}>()

const emit = defineEmits<{
    "update:value": [value: AccordionValue]
}>()

const root = ref<HTMLElement | null>(null)
const openPanels = shallowRef(props.value ?? null)

watch(() => props.value, (value) => {
    openPanels.value = value ?? null
})

const open = computed({
    get: () => openPanels.value,
    set: (value) => {
        openPanels.value = value
        emit("update:value", value)
    },
})

const onKeydown = (event: KeyboardEvent) => {
    const headers = Array.from(root.value?.querySelectorAll<HTMLElement>(".app-accordionheader") ?? [])
        .filter((header) => header.closest(".app-accordion") === root.value)
    moveFocus(event, headers, { next: "ArrowDown", previous: "ArrowUp" })
}

provide(accordionKey, { id: useId(), slots: useSlots(), open, multiple: computed(() => props.multiple) })
</script>

<template>
    <div ref="root" class="app-accordion" @keydown="onKeydown">
        <slot />
    </div>
</template>

<style>
.app-accordionpanel {
    display: flex;
    flex-direction: column;
    border-style: solid;
    border-width: 0 0 1px;
    border-color: var(--tone-line, #e5e7eb);
}

.app-accordionheader {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1.125rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-faint, #6b7280);
    font-weight: 600;
    text-align: start;
    transition: background-color 0.2s, color 0.2s;
}

.app-accordionheader:where(:hover, [aria-expanded="true"]) {
    color: var(--tone-ink-body, #374151);
}

.app-accordionheader:where(:focus-visible) {
    outline: 2px solid var(--app-accent, var(--theme-color-0, #6b7280));
    outline-offset: -2px;
}

.app-accordioncontent {
    display: grid;
    grid-template-rows: 1fr;
}

.app-accordioncontent-wrapper {
    min-width: 0;
    min-height: 0;
}

.app-accordioncontent-content {
    padding: 0 1.125rem 1.125rem;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-body, #374151);
}

.app-collapsible-enter-active,
.app-collapsible-leave-active {
    transition: grid-template-rows 0.2s ease;
}

.app-collapsible-enter-active > .app-accordioncontent-wrapper,
.app-collapsible-leave-active > .app-accordioncontent-wrapper {
    overflow: hidden;
}

.app-accordioncontent.app-collapsible-enter-from,
.app-accordioncontent.app-collapsible-leave-to {
    grid-template-rows: 0fr;
}
</style>
