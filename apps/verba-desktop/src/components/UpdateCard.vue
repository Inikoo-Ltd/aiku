<script setup lang="ts">
import { computed } from "vue"
import { installUpdate, updates } from "../desktop/updates"
import { phrase, t } from "../i18n"
import { faArrowRight, faTimes } from "../icons"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

const DOWNLOAD_NOTICE = phrase("Verba is open from its download, so it cannot update. Quit Verba, drag it into Applications and open it from there.")
const percent = computed(() => (updates.total ? Math.min(100, Math.round((updates.downloaded / updates.total) * 100)) : null))
</script>

<template>
    <div v-if="updates.available && updates.isRequired" class="update-block" aria-hidden="true" />
    <Transition name="update-card">
        <aside v-if="updates.available && !updates.isDismissed" class="update-card" :class="{ required: updates.isRequired }" :role="updates.isRequired ? 'alertdialog' : 'status'" :aria-modal="updates.isRequired ? 'true' : undefined">
            <VerbaLogo class="logo" />
            <div class="text">
                <strong>{{ t("Verba :version is ready", { version: updates.available.version }) }}</strong>
                <span v-if="updates.isInstalling">{{ percent === null ? t("Downloading…") : t("Downloading… :percent%", { percent }) }}</span>
                <span v-else-if="updates.problem" class="problem">{{ updates.problem }}</span>
                <span v-else-if="updates.isOpenFromDownload" class="problem">{{ t(DOWNLOAD_NOTICE) }}</span>
                <span v-else-if="updates.isRequired">{{ t("This version of Verba is too old to keep working. Restart to update.") }}</span>
                <span v-else>{{ t("Restart Verba to update. It takes a few seconds.") }}</span>
                <span v-if="updates.isInstalling && percent !== null" class="bar"><span :style="{ width: `${percent}%` }" /></span>
            </div>
            <button v-if="!updates.isOpenFromDownload" type="button" class="button primary" :disabled="updates.isInstalling" @click="installUpdate">{{ t("Restart") }} <Icon :icon="faArrowRight" /></button>
            <button v-if="!updates.isInstalling && !updates.isRequired" type="button" class="icon-button" :aria-label="t('Later')" :title="t('Later')" @click="updates.isDismissed = true"><Icon :icon="faTimes" /></button>
        </aside>
        <aside v-else-if="!updates.available && updates.isOpenFromDownload && !updates.isDownloadNoticeDismissed" class="update-card" role="status">
            <VerbaLogo class="logo" />
            <div class="text">
                <strong>{{ t("Move Verba into Applications") }}</strong>
                <span class="problem">{{ t(DOWNLOAD_NOTICE) }}</span>
            </div>
            <button type="button" class="icon-button" :aria-label="t('Later')" :title="t('Later')" @click="updates.isDownloadNoticeDismissed = true"><Icon :icon="faTimes" /></button>
        </aside>
    </Transition>
</template>

<style scoped>
.update-card {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 60;
    display: flex;
    align-items: center;
    gap: 12px;
    width: min(420px, calc(100vw - 40px));
    padding: 12px 12px 12px 14px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: var(--shadow-pop);
}

.update-block {
    position: fixed;
    inset: 0;
    z-index: 59;
    background: rgba(15, 15, 20, 0.45);
    backdrop-filter: blur(2px);
}

.update-card.required {
    right: 50%;
    bottom: 50%;
    transform: translate(50%, 50%);
}

.update-card-enter-active,
.update-card-leave-active {
    transition: opacity 0.2s var(--ease-out), transform 0.2s var(--ease-out);
}

.update-card-enter-from,
.update-card-leave-to {
    opacity: 0;
    transform: translateY(8px);
}

.logo {
    font-size: 28px;
    flex: none;
}

.text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    font-size: 13px;
    color: var(--chat-muted);
}

.text strong {
    color: var(--chat-text);
    font-size: 14px;
}

.bar {
    height: 4px;
    margin-top: 4px;
    border-radius: 999px;
    background: var(--surface-soft);
    overflow: hidden;
}

.bar span {
    display: block;
    height: 100%;
    background: var(--desk-accent);
    transition: width 0.2s;
}

.button {
    gap: 6px;
    flex: none;
}
</style>
