<script setup lang="ts">
import { computed } from "vue"
import { isVideoFile, videoPosterUrl } from "@/Composables/hostedVideo"

const props = defineProps<{
	src: string
	title?: string
	tile?: boolean
	autoplay?: boolean
	muted?: boolean
	loop?: boolean
}>()

const isFile = computed(() => isVideoFile(props.src))
const poster = computed(() => videoPosterUrl(props.src))
</script>

<template>
	<img v-if="isFile && tile && poster" :src="poster" :alt="title || ''" loading="lazy" class="hosted-video-cover" />
	<video v-else-if="isFile && tile" :src="`${src}#t=0.1`" preload="metadata" muted playsinline disablepictureinpicture
		class="hosted-video-cover" />
	<video v-else-if="isFile" :key="src" :src="src" :poster="poster || undefined" :preload="poster && !autoplay ? 'none' : 'metadata'"
		:autoplay="autoplay" :muted="muted" :loop="loop" controls playsinline controlslist="nodownload" class="hosted-video-player" />
	<iframe v-else :src="src" :title="title || 'Video'" frameborder="0" allow="autoplay; fullscreen" allowfullscreen
		loading="lazy" />
</template>

<style scoped>
.hosted-video-cover {
	object-fit: contain;
}

.hosted-video-player {
	object-fit: contain;
	background-color: #000;
}
</style>
