<script setup lang="ts">
import { t } from "../i18n"
import { resetZoom, zoomIn, zoomJustChanged, zoomLevel, zoomOut } from "../desktop/zoom"
</script>

<template>
    <Transition name="zoom-bubble">
        <div v-if="zoomJustChanged" class="zoom-bubble" role="status" @mouseenter="zoomJustChanged = true">
            <button type="button" :aria-label="t('Zoom out')" :title="t('Zoom out (Ctrl+-)')" @click="zoomOut">−</button>
            <strong>{{ Math.round(zoomLevel * 100) }}%</strong>
            <button type="button" :aria-label="t('Zoom in')" :title="t('Zoom in (Ctrl+=)')" @click="zoomIn">+</button>
            <button type="button" class="reset" @click="resetZoom">{{ t("Reset") }}</button>
        </div>
    </Transition>
</template>

<style scoped>
.zoom-bubble {
    position: fixed;
    top: 48px;
    left: 50%;
    z-index: 95;
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px 6px;
    transform: translateX(-50%);
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: var(--shadow-pop);
    font-size: 13px;
}

.zoom-bubble strong {
    min-width: 48px;
    text-align: center;
    font-variant-numeric: tabular-nums;
}

.zoom-bubble button {
    min-width: 28px;
    height: 28px;
    padding: 0 8px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: inherit;
    font-size: 16px;
    line-height: 1;
}

.zoom-bubble button.reset {
    font-size: 12.5px;
    font-weight: 700;
    color: var(--desk-accent);
}

.zoom-bubble button:hover {
    background: var(--surface-soft);
}

.zoom-bubble-enter-active,
.zoom-bubble-leave-active {
    transition: opacity 0.18s var(--ease-out), transform 0.18s var(--ease-out);
}

.zoom-bubble-enter-from,
.zoom-bubble-leave-to {
    opacity: 0;
    transform: translate(-50%, -6px);
}
</style>
