<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { downloadFile, MediaUnavailable, viewableUrl } from "../api/media"
import { t } from "../i18n"
import VideoPlayer from "./VideoPlayer.vue"
import VoicePlayer from "./VoicePlayer.vue"

const props = defineProps<{ url: string, kind: "image" | "audio" | "video", alt?: string, name?: string, duration?: number | null }>()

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

watch(
    () => props.url,
    async (url) => {
        source.value = null
        problem.value = null
        try {
            source.value = await viewableUrl(url)
        } catch (error) {
            problem.value = error
        }
    },
    { immediate: true },
)
</script>

<template>
    <span v-if="problem" class="unavailable">{{ problemText }}</span>
    <VoicePlayer v-else-if="kind === 'audio'" :src="source" :duration="duration" />
    <span v-else-if="!source" class="loading" />
    <img v-else-if="kind === 'image'" :src="source" :alt="alt ?? ''" class="image">
    <VideoPlayer v-else :src="source" :can-download="!!name" @download="name && downloadFile(url, name)" />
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
}

.unavailable {
    display: block;
    font-size: 12px;
    color: var(--chat-muted);
    margin-top: 6px;
}
</style>
