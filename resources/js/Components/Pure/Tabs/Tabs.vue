<script setup lang="ts">
import { computed, provide, ref, useId, watch } from "vue"
import { tabsKey, type SelectedTab } from "@/Composables/tabsContext"

const props = defineProps<{
    value?: SelectedTab
    lazy?: boolean
}>()

const emit = defineEmits<{
    "update:value": [value: SelectedTab]
}>()

const selected = ref(props.value ?? null)

watch(() => props.value, (value) => {
    selected.value = value ?? null
})

const current = computed({
    get: () => selected.value,
    set: (value) => {
        if (selected.value !== value) {
            selected.value = value
            emit("update:value", value)
        }
    },
})

provide(tabsKey, { id: useId(), current, lazy: computed(() => props.lazy) })
</script>

<template>
    <div class="app-tabs">
        <slot />
    </div>
</template>

<style>
.app-tabs {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.app-tablist {
    position: relative;
    overflow: hidden;
    background: var(--tone-canvas, #ffffff);
}

.app-tablist-content {
    overflow-x: auto;
    overflow-y: hidden;
    overscroll-behavior: contain auto;
    scrollbar-width: none;
}

.app-tablist-content::-webkit-scrollbar {
    display: none;
}

.app-tablist-tab-list {
    display: flex;
    min-width: min-content;
    border-bottom: 1px solid var(--tone-line, #e5e7eb);
}

.app-tablist-nav-button {
    position: absolute;
    inset-block: 0;
    z-index: 2;
    display: flex;
    width: 2.5rem;
    align-items: center;
    justify-content: center;
    background: var(--tone-canvas, #ffffff);
    color: var(--tone-ink-faint, #6b7280);
}

.app-tablist-prev-button {
    inset-inline-start: 0;
}

.app-tablist-next-button {
    inset-inline-end: 0;
}

.app-tablist-nav-button:where(:dir(rtl)) {
    transform: scaleX(-1);
}

.app-tab {
    flex-shrink: 0;
    margin-bottom: -1px;
    border-bottom: 2px solid transparent;
    padding: 1rem 1.125rem;
    color: var(--tone-ink-faint, #6b7280);
    font-weight: 600;
    white-space: nowrap;
    transition: color 0.2s, border-color 0.2s, background-color 0.2s;
}

.app-tab:where(:hover) {
    color: var(--tone-ink-body, #374151);
}

.app-tab:where(:focus-visible) {
    outline: 2px solid var(--app-accent, var(--theme-color-0, #6b7280));
    outline-offset: -2px;
}

.app-tab:where(:disabled) {
    cursor: not-allowed;
    opacity: 0.6;
}

.app-tab:where(.app-tab-active) {
    border-color: var(--app-accent, var(--theme-color-0, #6b7280));
    color: var(--app-accent, var(--theme-color-0, #6b7280));
}

.app-tabpanels {
    padding: 0.875rem 1.125rem 1.125rem;
    background: var(--tone-canvas, #ffffff);
}
</style>
