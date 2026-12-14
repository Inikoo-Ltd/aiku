<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { embeddableVideoUrl, isVideoFile, videoPosterUrl } from "@/Composables/hostedVideo"

const props = defineProps<{
	src: string
	title?: string
	tile?: boolean
	autoplay?: boolean
	muted?: boolean
	loop?: boolean
	fadeIn?: boolean
}>()

const isFile = computed(() => isVideoFile(props.src))
const poster = computed(() => videoPosterUrl(props.src))
const playerUrl = computed(() => embeddableVideoUrl(props.src))

const isShowing = ref(!props.fadeIn)

const show = () => {
	isShowing.value = true
}

const showIfAutoplayIsBlocked = () => {
	setTimeout(show, 1000)
}

watch(() => props.src, () => {
	isShowing.value = !props.fadeIn
})
</script>

<template>
	<img v-if="isFile && tile && poster" :src="poster" :alt="title || ''" loading="lazy" class="hosted-video-cover" />
	<video v-else-if="isFile && tile" :src="`${src}#t=0.1`" preload="metadata" muted playsinline disablepictureinpicture
		class="hosted-video-cover" />
	<video v-else-if="isFile" :key="src" :src="src" :poster="poster || undefined" :preload="poster && !autoplay ? 'none' : 'metadata'"
		:autoplay="autoplay" :muted="muted" :loop="loop" controls playsinline controlslist="nodownload"
		:class="['hosted-video-player', { 'hosted-video-hidden': !isShowing }]" @playing="show" @canplay="showIfAutoplayIsBlocked" @error="show" />
	<iframe v-else :src="playerUrl" :title="title || 'Video'" frameborder="0" allow="autoplay; fullscreen" allowfullscreen
		loading="lazy" />
</template>

<style scoped>
.hosted-video-cover {
	object-fit: contain;
}

.hosted-video-player {
	object-fit: contain;
	background-color: #000;
	transition: opacity 0.3s ease-in;
}

.hosted-video-hidden {
	opacity: 0;
}
</style>
