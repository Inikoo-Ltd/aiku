<!--
  Author: Louis Perez
  GitHub: https://github.com/louis-perez
-->
<script setup lang="ts">
import { ref } from "vue"
import { faArrowLeft, faArrowRight, faHistory } from "../icons"
import { t } from "../i18n"
import { canGoBack, canGoForward, goBack, goForward, recentPlaces, revisit, type Place } from "../state/navigation"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"

const isHistoryOpen = ref(false)
const historyButton = ref<HTMLElement | null>(null)

function openPlace(place: Place) {
    isHistoryOpen.value = false
    void revisit(place)
}
</script>

<template>
    <div class="nav">
        <button type="button" class="nav-button" :disabled="!canGoBack" :title="t('Back (Alt+←)')" :aria-label="t('Back')" @click="goBack()"><Icon :icon="faArrowLeft" /></button>
        <button type="button" class="nav-button" :disabled="!canGoForward" :title="t('Forward (Alt+→)')" :aria-label="t('Forward')" @click="goForward()"><Icon :icon="faArrowRight" /></button>
        <button ref="historyButton" type="button" class="nav-button" :class="{ open: isHistoryOpen }" :title="t('Recent')" :aria-label="t('Recent places')" :disabled="!recentPlaces.length" @click="isHistoryOpen = true"><Icon :icon="faHistory" /></button>
        <FloatingLayer v-if="isHistoryOpen" :anchor="historyButton" @close="isHistoryOpen = false">
            <div class="menu history" role="menu">
                <p class="history-label">{{ t("Recent") }}</p>
                <button v-for="(entry, index) in recentPlaces" :key="index" type="button" role="menuitem" @click="openPlace(entry.place)">
                    <span class="history-title">{{ entry.label }}</span>
                    <span v-if="entry.label !== entry.section" class="history-section">{{ entry.section }}</span>
                </button>
            </div>
        </FloatingLayer>
    </div>
</template>

<style scoped>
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
