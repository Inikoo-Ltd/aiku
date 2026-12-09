<script setup lang="ts">
import { listen } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { onMounted, ref } from "vue"
import { viewableUrl } from "./api/media"
import { decodeFromUrl } from "./desktop/callWindows"
import type { FloatingVideo } from "./desktop/videoWindow"
import { t } from "./i18n"
import { resumeSession } from "./session/session"
import VideoPlayer from "./components/VideoPlayer.vue"

const appWindow = getCurrentWindow()
const video = ref<FloatingVideo | null>(null)
const source = ref<string | null>(null)
const problem = ref<string | null>(null)
const showing = ref(0)

async function show(next: FloatingVideo) {
    video.value = next
    source.value = null
    problem.value = null
    showing.value += 1
    void appWindow.setTitle(next.name).catch(() => undefined)
    try {
        source.value = await viewableUrl(next.url)
    } catch {
        problem.value = t("The video could not be loaded.")
    }
}

onMounted(async () => {
    await resumeSession()
    void listen<FloatingVideo>("video:open", (event) => void show(event.payload))
    const first = decodeFromUrl<FloatingVideo>(new URLSearchParams(location.search).get("video"))
    if (first) {
        await show(first)
    }
})
</script>

<template>
    <main class="floating-video">
        <header data-tauri-drag-region>
            <span class="title" data-tauri-drag-region :title="video?.name">{{ video?.name }}</span>
            <button type="button" class="close" :aria-label="t('Close')" :title="t('Close')" @click="appWindow.close()"><svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg></button>
        </header>
        <div class="stage">
            <VideoPlayer v-if="source" :key="showing" :src="source" :start-at="video?.at" autoplay fill />
            <p v-else-if="problem" class="problem">{{ problem }}</p>
            <span v-else class="spinner" />
        </div>
    </main>
</template>

<style scoped>
.floating-video {
    position: fixed;
    inset: 0;
    display: flex;
    flex-direction: column;
    background: #000000;
    color: #ffffff;
    overflow: hidden;
}

header {
    flex: none;
    height: 30px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding-left: 10px;
    background: #141218;
}

.title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12.5px;
    color: #d8d5e0;
}

.close {
    width: 40px;
    height: 30px;
    border: 0;
    background: transparent;
    color: #d8d5e0;
    display: grid;
    place-items: center;
    cursor: pointer;
}

.close:hover {
    background: #c42b1c;
    color: #ffffff;
}

.close svg {
    width: 10px;
    height: 10px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1;
}

.stage {
    flex: 1;
    min-height: 0;
    display: grid;
    place-items: center;
}

.stage > :deep(.player) {
    width: 100%;
    height: 100%;
}

.problem {
    margin: 0;
    padding: 16px;
    font-size: 13px;
    color: #ff9db3;
    text-align: center;
}

.spinner {
    width: 26px;
    height: 26px;
    border: 3px solid rgba(255, 255, 255, 0.2);
    border-top-color: #ffffff;
    border-radius: 999px;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
