<script setup lang="ts">
import { provide, ref, shallowRef, useId, useSlots, watch } from "vue"
import { accordionKey, isPanelOpen, toggledPanels, type AccordionValue, type PanelValue } from "@/Composables/accordionContext"
import { moveFocus } from "@/Composables/rovingFocus"

const props = defineProps<{
    value?: AccordionValue
    multiple?: boolean
}>()

const emit = defineEmits<{
    "update:value": [value: AccordionValue]
}>()

const root = ref<HTMLElement | null>(null)
const open = shallowRef(props.value)

watch(() => props.value, (value) => {
    open.value = value
})

const toggle = (value: PanelValue) => {
    open.value = toggledPanels(open.value, value, props.multiple)
    emit("update:value", open.value)
}

const onKeydown = (event: KeyboardEvent) => {
    const headers = Array.from(root.value?.querySelectorAll<HTMLElement>(".app-accordionheader") ?? [])
        .filter((header) => header.closest(".app-accordion") === root.value)
    moveFocus(event, headers, { next: "ArrowDown", previous: "ArrowUp" })
}

provide(accordionKey, { id: useId(), slots: useSlots(), isOpen: (value) => isPanelOpen(open.value, value), toggle })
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
