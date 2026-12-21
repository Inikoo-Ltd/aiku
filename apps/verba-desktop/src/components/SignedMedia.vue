<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { MediaUnavailable, viewableUrl } from "../api/media"
import { downloadFile } from "../state/downloads"
import { openFloatingVideo } from "../desktop/videoWindow"
import { windowRole } from "../desktop/callWindows"
import { t } from "../i18n"
import VideoPlayer from "./VideoPlayer.vue"
import VoicePlayer from "./VoicePlayer.vue"

const props = defineProps<{ url: string, kind: "image" | "audio" | "video", alt?: string, name?: string, duration?: number | null, listened?: boolean }>()
const emit = defineEmits<{ played: [] }>()

const source = ref<string | null>(null)
const problem = ref<unknown>(null)

const problemText = computed(() => {
    const missing = problem.value instanceof MediaUnavailable && problem.value.status === 404
    if (props.kind === "image") {
        return missing ? t("The picture is not on this server.") : t("The picture could not be loaded.")
    }
    if (props.kind === "audio") {
        return missing ? t("The voice note is not on this server.") : t("The voice note could not be loaded.")
    }
    return missing ? t("The video is not on this server.") : t("The video could not be loaded.")
})

const LOAD_BEFORE_VISIBLE = "400px"

const placeholder = ref<HTMLElement | null>(null)
const isNear = ref(props.kind === "audio" || typeof IntersectionObserver === "undefined")
let observer: IntersectionObserver | null = null

watch(
    () => [props.url, isNear.value] as const,
    async ([url, near], previous) => {
        if (previous && previous[0] !== url) {
            source.value = null
            problem.value = null
        }
        if (!near || source.value) {
            return
        }
        try {
            const loaded = await viewableUrl(url)
            if (props.url === url) {
                source.value = loaded
            }
        } catch (error) {
            problem.value = error
        }
    },
    { immediate: true },
)

onMounted(() => {
    if (isNear.value || !placeholder.value) {
        return
    }
    observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
            isNear.value = true
            observer?.disconnect()
            observer = null
        }
    }, { rootMargin: LOAD_BEFORE_VISIBLE })
    observer.observe(placeholder.value)
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
    <span v-if="problem" class="unavailable">{{ problemText }}</span>
    <VoicePlayer v-else-if="kind === 'audio'" :src="source" :duration="duration" :listened="listened" @played="emit('played')" />
    <span v-else-if="!source" ref="placeholder" class="loading" />
    <img v-else-if="kind === 'image'" :src="source" :alt="alt ?? ''" class="image">
    <VideoPlayer v-else :src="source" :can-download="!!name" :can-float="windowRole === 'main'" @download="name && downloadFile(url, name)" @float="(at) => openFloatingVideo({ url, name: name || t('Video'), at })" />
</template>

<style scoped>
.image {
    display: block;
    max-width: min(360px, 100%);
    max-height: 280px;
    border-radius: 8px;
    margin-top: 6px;
}

.loading {
    display: block;
    width: 200px;
    height: 120px;
    margin-top: 6px;
    border-radius: 8px;
    background: var(--surface-soft);
    animation: waiting 1.4s ease-in-out infinite;
}

@keyframes waiting {
    50% {
        opacity: 0.55;
    }
}

.unavailable {
    display: block;
    font-size: 12px;
    color: var(--chat-muted);
    margin-top: 6px;
}
</style>
