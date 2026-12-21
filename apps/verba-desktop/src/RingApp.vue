<script setup lang="ts">
import { emitTo } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { nextTick, onMounted, ref } from "vue"
import PersonAvatar from "./components/PersonAvatar.vue"
import Icon from "./components/Icon.vue"
import { decodeFromUrl, type RingDetails } from "./desktop/callWindows"
import { t } from "./i18n"
import { faPhone, faPhoneSlash, faVideo } from "./icons"

const details = decodeFromUrl<RingDetails>(new URLSearchParams(location.search).get("ring"))
const isBusy = ref(false)

onMounted(async () => {
    await nextTick()
    requestAnimationFrame(() => void getCurrentWindow().show().then(() => getCurrentWindow().setFocus()).catch(() => undefined))
})

async function answer(withCamera: boolean) {
    if (!details || isBusy.value) {
        return
    }
    isBusy.value = true
    await emitTo("main", "ring:answer", { callUlid: details.callUlid, withCamera }).catch(() => undefined)
    await getCurrentWindow().destroy().catch(() => undefined)
}

async function decline() {
    if (!details || isBusy.value) {
        return
    }
    isBusy.value = true
    await emitTo("main", "ring:decline", { callUlid: details.callUlid }).catch(() => undefined)
    await getCurrentWindow().destroy().catch(() => undefined)
}
</script>

<template>
    <main v-if="details" class="ring" data-tauri-drag-region role="alertdialog" :aria-label="t(':name is calling you', { name: details.caller })">
        <span class="avatar"><PersonAvatar :name="details.caller" :url="details.avatar" :size="48" /></span>
        <span class="text" data-tauri-drag-region>
            <strong>{{ details.caller }}</strong>
            <span>{{ details.isMeeting ? t("Meeting") : details.kind === "video" ? t("Video call") : t("Voice call") }}<template v-if="details.place"> · {{ details.place }}</template></span>
            <span v-if="details.leavesCall">{{ t("Answering leaves your current call.") }}</span>
        </span>
        <span class="actions">
            <button type="button" class="round decline" :disabled="isBusy" :aria-label="t('Decline')" :title="t('Decline')" @click="decline"><Icon :icon="faPhoneSlash" /></button>
            <button type="button" class="round camera" :disabled="isBusy" :aria-label="t('Answer with camera on')" :title="t('Answer with camera on')" @click="answer(true)"><Icon :icon="faVideo" /></button>
            <button type="button" class="round accept" :disabled="isBusy" :aria-label="t('Accept')" :title="t('Accept')" @click="answer(false)"><Icon :icon="faPhone" /></button>
        </span>
    </main>
</template>

<style scoped>
.ring {
    position: fixed;
    inset: 0;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 0 18px;
    background: #1d1a24;
    color: #f2f1f5;
    border: 1px solid #34303d;
    user-select: none;
}

.avatar {
    border-radius: 50%;
    animation: ringing 1.4s ease-out infinite;
}

@keyframes ringing {
    0% { box-shadow: 0 0 0 0 rgba(43, 172, 118, 0.55); }
    100% { box-shadow: 0 0 0 16px rgba(43, 172, 118, 0); }
}

.text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.text strong {
    font-size: 16px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.text span {
    font-size: 13px;
    color: #b9b5c4;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.actions {
    display: flex;
    gap: 10px;
}

.round {
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: 50%;
    color: #ffffff;
    font-size: 16px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: transform 0.15s ease-out, filter 0.15s ease-out;
}

.round:hover:not(:disabled) {
    transform: scale(1.07);
    filter: brightness(1.08);
}

.round:disabled {
    opacity: 0.6;
    cursor: default;
}

.decline {
    background: #e01e5a;
}

.camera {
    background: #3b3350;
}

.accept {
    background: #2bac76;
}
</style>
