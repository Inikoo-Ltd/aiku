<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { downloadFile, MediaUnavailable, viewableUrl } from "../api/media"
import VideoPlayer from "./VideoPlayer.vue"
import VoicePlayer from "./VoicePlayer.vue"

const props = defineProps<{ url: string, kind: "image" | "audio" | "video", alt?: string, name?: string, duration?: number | null }>()

const source = ref<string | null>(null)
const problem = ref<unknown>(null)

const what = computed(() => ({ image: "The picture", audio: "The voice note", video: "The video" })[props.kind])
const problemText = computed(() => {
    if (problem.value instanceof MediaUnavailable && problem.value.status === 404) {
        return `${what.value} is not on this server.`
    }
    return `${what.value} could not be loaded.`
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
