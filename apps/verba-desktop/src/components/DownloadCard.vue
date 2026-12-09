<script setup lang="ts">
import { dismissDownload, downloads, openDownload, showDownload } from "../state/downloads"
import { t } from "../i18n"
import { faCheck, faDownload, faExclamationCircle, faFolder, faTimes } from "../icons"
import Icon from "./Icon.vue"
</script>

<template>
    <TransitionGroup name="download-card" tag="div" class="download-cards" aria-live="polite">
        <aside v-for="item in downloads.items" :key="item.id" class="download-card" :class="item.state" role="status">
            <span class="state-icon"><Icon :icon="item.state === 'saved' ? faCheck : item.state === 'failed' ? faExclamationCircle : faDownload" /></span>
            <span class="text">
                <strong :title="item.path">{{ item.name }}</strong>
                <span>{{ item.state === "saving" ? t("Downloading…") : item.state === "saved" ? t("Saved") : t("The file could not be saved.") }}</span>
            </span>
            <template v-if="item.state === 'saved'">
                <button type="button" class="link" @click="openDownload(item)">{{ t("Open") }}</button>
                <button type="button" class="icon-button" :title="t('Show in folder')" :aria-label="t('Show in folder')" @click="showDownload(item)"><Icon :icon="faFolder" /></button>
            </template>
            <button type="button" class="icon-button" :title="t('Close')" :aria-label="t('Close')" @click="dismissDownload(item.id)"><Icon :icon="faTimes" /></button>
        </aside>
    </TransitionGroup>
</template>

<style scoped>
.download-cards {
    position: fixed;
    left: 84px;
    bottom: 20px;
    z-index: 60;
    display: flex;
    flex-direction: column;
    gap: 8px;
    pointer-events: none;
}

.download-card {
    pointer-events: auto;
    display: flex;
    align-items: center;
    gap: 10px;
    width: min(380px, calc(100vw - 120px));
    padding: 10px 8px 10px 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: var(--shadow-pop);
}

.state-icon {
    flex: none;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border-radius: 999px;
    background: var(--surface-soft);
    color: var(--chat-muted);
}

.saving .state-icon {
    animation: download-pulse 1.2s ease-in-out infinite;
}

.saved .state-icon {
    background: color-mix(in srgb, #2bac76 16%, transparent);
    color: #2bac76;
}

.failed .state-icon {
    background: color-mix(in srgb, #e01e5a 14%, transparent);
    color: #e01e5a;
}

.text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    font-size: 12.5px;
    color: var(--chat-muted);
}

.text strong {
    color: var(--chat-text);
    font-size: 13.5px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.link {
    flex: none;
    border: 0;
    background: transparent;
    color: var(--desk-accent);
    font-weight: 700;
    font-size: 13px;
    padding: 4px 6px;
    border-radius: 6px;
}

.link:hover {
    background: color-mix(in srgb, var(--desk-accent) 12%, transparent);
}

@keyframes download-pulse {
    50% {
        opacity: 0.5;
    }
}

.download-card-enter-active,
.download-card-leave-active {
    transition: opacity 0.2s var(--ease-out), transform 0.2s var(--ease-out);
}

.download-card-enter-from,
.download-card-leave-to {
    opacity: 0;
    transform: translateY(8px);
}
</style>
