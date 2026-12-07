<script setup lang="ts">
import { getCurrentWindow } from "@tauri-apps/api/window"
import VerbaLogo from "./VerbaLogo.vue"

defineProps<{ hasUnread: boolean, compact?: boolean }>()

const appWindow = getCurrentWindow()
</script>

<template>
    <header class="title-bar" :class="{ compact }" data-tauri-drag-region>
        <template v-if="!compact">
            <VerbaLogo :has-unread="hasUnread" class="title-logo" />
            <strong data-tauri-drag-region>Verba</strong>
        </template>
        <span class="spacer" data-tauri-drag-region />
        <button type="button" class="window-button" aria-label="Minimise" @click="appWindow.minimize()">
            <svg viewBox="0 0 12 12" aria-hidden="true"><path d="M2 6h8" /></svg>
        </button>
        <button v-if="!compact" type="button" class="window-button" aria-label="Maximise" @click="appWindow.toggleMaximize()">
            <svg viewBox="0 0 12 12" aria-hidden="true"><rect x="2.5" y="2.5" width="7" height="7" /></svg>
        </button>
        <button type="button" class="window-button close" aria-label="Close to the tray" title="Verba keeps running in the tray" @click="appWindow.hide()">
            <svg viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 2.5l7 7M9.5 2.5l-7 7" /></svg>
        </button>
    </header>
</template>

<style scoped>
.title-bar {
    height: 36px;
    flex: none;
    display: flex;
    align-items: center;
    gap: 8px;
    padding-left: 12px;
    background: var(--desk-rail);
    color: var(--desk-strong);
    font-size: 13px;
    user-select: none;
}

.title-bar.compact {
    position: absolute;
    inset: 0 0 auto 0;
    background: transparent;
    color: var(--chat-muted);
    z-index: 5;
}

.title-logo {
    font-size: 18px;
}

.spacer {
    flex: 1;
    align-self: stretch;
}

.window-button {
    width: 46px;
    height: 36px;
    border: 0;
    background: transparent;
    color: var(--desk-text);
    display: grid;
    place-items: center;
}

.compact .window-button {
    color: var(--chat-muted);
}

.window-button:hover {
    background: var(--desk-hover);
    color: var(--desk-strong);
}

.compact .window-button:hover {
    background: rgba(17, 24, 39, 0.06);
    color: var(--chat-text);
}

.window-button.close:hover {
    background: #e01e5a;
    color: #ffffff;
}

.window-button svg {
    width: 12px;
    height: 12px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.2;
}
</style>
