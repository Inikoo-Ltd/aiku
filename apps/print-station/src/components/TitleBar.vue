<script setup lang="ts">
import { appWindow, isMac, isMaximized } from "../desktop/desktop"
import { t } from "../i18n"
import TintaLogo from "./TintaLogo.vue"
</script>

<template>
    <header class="title-bar" :class="{ mac: isMac }" data-tauri-drag-region>
        <TintaLogo class="logo" />
        <span class="name" data-tauri-drag-region>{{ t("Tinta") }}</span>
        <template v-if="!isMac">
            <button type="button" :aria-label="t('Minimise')" :title="t('Minimise')" @click="appWindow?.minimize()">
                <svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.5 5h9" /></svg>
            </button>
            <button type="button" :aria-label="isMaximized ? t('Restore') : t('Maximise')" :title="isMaximized ? t('Restore') : t('Maximise')" @click="appWindow?.toggleMaximize()">
                <svg v-if="isMaximized" viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="2.5" width="7" height="7" rx="1" /><path d="M2.5 2.5v-1a1 1 0 0 1 1-1h5a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1h-1" /></svg>
                <svg v-else viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="0.5" width="9" height="9" rx="1.2" /></svg>
            </button>
            <button type="button" class="close" :aria-label="t('Close')" :title="t('Close (labels keep printing)')" @click="appWindow?.hide()">
                <svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg>
            </button>
        </template>
    </header>
</template>

<style scoped>
.title-bar {
    flex: none;
    height: 40px;
    display: flex;
    align-items: center;
    padding-left: 14px;
    background: var(--rail);
    color: #ffffff;
    font-size: 14px;
    font-weight: 700;
    user-select: none;
}

.title-bar.mac {
    padding-left: 84px;
}

.logo {
    margin-right: 9px;
    font-size: 22px;
    pointer-events: none;
}

.name {
    flex: 1;
}

button {
    width: 46px;
    height: 100%;
    padding: 0;
    border: 0;
    background: transparent;
    display: grid;
    place-items: center;
}

button:hover {
    background: rgba(255, 255, 255, 0.12);
}

button.close:hover {
    background: #c42b1c;
}

button:focus-visible {
    outline-color: #ffffff;
    outline-offset: -3px;
}

button svg {
    width: 10px;
    height: 10px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1;
}
</style>
