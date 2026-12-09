<script setup lang="ts">
import { getCurrentWindow } from "@tauri-apps/api/window"
import { onBeforeUnmount, onMounted, ref, watch } from "vue"
import { faArrowLeft, faArrowRight, faHistory, faSearch } from "../icons"
import { t } from "../i18n"
import { canGoBack, canGoForward, goBack, goForward, recentPlaces, revisit, type Place } from "../state/navigation"
import { loadOnlinePanel, onlinePanel, onlinePeople, setOnlinePanelOpen } from "../state/onlinePeople"
import { ui } from "../state/ui"
import { verba } from "../state/verba"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

defineProps<{ hasUnread: boolean, compact?: boolean }>()

const appWindow = getCurrentWindow()
const isMaximized = ref(false)
const isHistoryOpen = ref(false)
const historyButton = ref<HTMLElement | null>(null)
let stopWatchingSize: (() => void) | undefined

async function readMaximized() {
    isMaximized.value = await appWindow.isMaximized().catch(() => false)
}

onMounted(async () => {
    await readMaximized()
    stopWatchingSize = await appWindow.onResized(() => void readMaximized()).catch(() => undefined)
})

onBeforeUnmount(() => stopWatchingSize?.())

watch(() => verba.coworkers.length > 0, (loaded) => loaded && void loadOnlinePanel(), { immediate: true })

function openPlace(place: Place) {
    isHistoryOpen.value = false
    void revisit(place)
}
</script>

<template>
    <header class="title-bar" :class="{ compact }" data-tauri-drag-region>
        <div class="brand" data-tauri-drag-region>
            <template v-if="!compact">
                <VerbaLogo :has-unread="hasUnread" class="title-logo" />
                <span class="wordmark" data-tauri-drag-region>Verba</span>
            </template>
        </div>

        <div v-if="!compact" class="centre">
            <div class="nav">
                <button type="button" class="nav-button" :disabled="!canGoBack" :title="t('Back (Alt+←)')" :aria-label="t('Back')" @click="goBack()"><Icon :icon="faArrowLeft" /></button>
                <button type="button" class="nav-button" :disabled="!canGoForward" :title="t('Forward (Alt+→)')" :aria-label="t('Forward')" @click="goForward()"><Icon :icon="faArrowRight" /></button>
                <button ref="historyButton" type="button" class="nav-button" :class="{ open: isHistoryOpen }" :title="t('Recent')" :aria-label="t('Recent places')" :disabled="!recentPlaces.length" @click="isHistoryOpen = true"><Icon :icon="faHistory" /></button>
            </div>
            <button type="button" class="search" :title="t('Search people, chats and messages (Ctrl+J)')" @click="ui.isJumpOpen = true">
                <Icon :icon="faSearch" />
                <span class="search-text">{{ t("Search Verba") }}</span>
                <kbd>Ctrl J</kbd>
            </button>
            <button type="button" class="online" :class="{ open: onlinePanel.isOpen }" :aria-pressed="onlinePanel.isOpen" :title="t('People online now')" data-online-toggle @click="setOnlinePanelOpen(!onlinePanel.isOpen)">
                <span class="online-dot" />
                <span>{{ t(":count online", { count: onlinePeople.length }) }}</span>
            </button>
        </div>

        <div class="controls" data-tauri-drag-region>
            <button type="button" class="window-button" :aria-label="t('Minimise')" :title="t('Minimise')" @click="appWindow.minimize()">
                <svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.5 5h9" /></svg>
            </button>
            <button v-if="!compact" type="button" class="window-button" :aria-label="isMaximized ? t('Restore') : t('Maximise')" :title="isMaximized ? t('Restore') : t('Maximise')" @click="appWindow.toggleMaximize()">
                <svg v-if="isMaximized" viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="2.5" width="7" height="7" rx="1" /><path d="M2.5 2.5v-1a1 1 0 0 1 1-1h5a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1h-1" /></svg>
                <svg v-else viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="0.5" width="9" height="9" rx="1.2" /></svg>
            </button>
            <button type="button" class="window-button close" :aria-label="t('Close to the tray')" :title="t('Close (Verba keeps running in the tray)')" @click="appWindow.hide()">
                <svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg>
            </button>
        </div>

        <FloatingLayer v-if="isHistoryOpen" :anchor="historyButton" @close="isHistoryOpen = false">
            <div class="menu history" role="menu">
                <p class="history-label">{{ t("Recent") }}</p>
                <button v-for="(entry, index) in recentPlaces" :key="index" type="button" role="menuitem" @click="openPlace(entry.place)">
                    <span class="history-title">{{ entry.label }}</span>
                    <span v-if="entry.label !== entry.section" class="history-section">{{ entry.section }}</span>
                </button>
            </div>
        </FloatingLayer>
    </header>
</template>

<style scoped>
.title-bar {
    height: 40px;
    flex: none;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    background: var(--desk-rail);
    color: var(--desk-strong);
    font-size: 13px;
    user-select: none;
}

.title-bar.compact {
    position: absolute;
    inset: 0 0 auto 0;
    height: 36px;
    background: transparent;
    color: var(--chat-muted);
    z-index: 5;
}

.brand {
    display: flex;
    align-items: center;
    gap: 8px;
    height: 100%;
    padding-left: 14px;
    min-width: 0;
}

.title-logo {
    font-size: 20px;
}

.wordmark {
    font-family: "Lobster", "Lato", cursive;
    font-size: 19px;
    line-height: 1;
    letter-spacing: 0.01em;
    padding-bottom: 2px;
}

.centre {
    display: flex;
    align-items: center;
    gap: 10px;
}

.nav {
    display: flex;
    gap: 2px;
}

.nav-button {
    width: 28px;
    height: 28px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--desk-strong);
    font-size: 14px;
}

.nav-button:hover:not(:disabled),
.nav-button.open {
    background: var(--desk-hover);
}

.nav-button:disabled {
    opacity: 0.35;
    cursor: default;
}

.search {
    width: clamp(280px, 42vw, 640px);
    height: 28px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 6px 0 10px;
    border: 1px solid var(--desk-border);
    border-radius: 7px;
    background: var(--desk-chip);
    color: var(--desk-text);
    font-size: 13px;
    text-align: left;
}

.search:hover {
    background: var(--desk-chip-strong);
    color: var(--desk-strong);
}

.search-text {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.search kbd {
    font-family: inherit;
    font-size: 10px;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: 4px;
    background: var(--desk-chip);
    opacity: 0.85;
}

.online {
    height: 28px;
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 0 10px;
    border: 1px solid var(--desk-border);
    border-radius: 7px;
    background: transparent;
    color: var(--desk-text);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.online:hover {
    background: var(--desk-chip);
    color: var(--desk-strong);
}

.online.open {
    background: var(--desk-chip-strong);
    color: var(--desk-strong);
    box-shadow: inset 0 1px 2px rgb(0 0 0 / 0.25);
}

.online-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #22c55e;
}

.controls {
    grid-column: 3;
    display: flex;
    justify-content: flex-end;
    align-items: stretch;
    height: 100%;
}

.window-button {
    width: 46px;
    height: 100%;
    padding: 0;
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
    background: var(--surface-hover);
    color: var(--chat-text);
}

.window-button.close:hover {
    background: #c42b1c;
    color: #ffffff;
}

.window-button:active {
    opacity: 0.8;
}

.window-button svg {
    width: 10px;
    height: 10px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1;
    shape-rendering: geometricPrecision;
}

.history {
    min-width: 260px;
    max-width: 340px;
}

.history-label {
    margin: 4px 10px 4px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--chat-muted);
}

.history-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.history-section {
    font-size: 12px;
    color: var(--chat-faint);
}
</style>
