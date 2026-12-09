<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue"
import { viewableUrl } from "../api/media"
import { faFileVideo, faPlaySolid } from "../icons"
import Icon from "./Icon.vue"

const props = defineProps<{ url: string, name: string, size?: number | null }>()

const LARGEST_PREVIEW_BYTES = 60 * 1024 * 1024

const holder = ref<HTMLElement | null>(null)
const source = ref<string | null>(null)
const isReady = ref(false)
const length = ref<string | null>(null)
let observer: IntersectionObserver | null = null

const isTooBig = () => !!props.size && props.size > LARGEST_PREVIEW_BYTES

function clock(seconds: number) {
    if (!Number.isFinite(seconds)) {
        return null
    }
    const whole = Math.max(0, Math.round(seconds))
    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`
}

async function load() {
    if (source.value || isTooBig()) {
        return
    }
    try {
        source.value = `${await viewableUrl(props.url)}#t=0.1`
    } catch {
        source.value = null
    }
}

function onLoaded(event: Event) {
    isReady.value = true
    length.value = clock((event.target as HTMLVideoElement).duration)
}

onMounted(() => {
    if (!holder.value || typeof IntersectionObserver === "undefined") {
        void load()
        return
    }
    observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
            observer?.disconnect()
            observer = null
            void load()
        }
    }, { rootMargin: "300px" })
    observer.observe(holder.value)
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
    <span ref="holder" class="video-thumb">
        <video v-if="source" :src="source" muted playsinline preload="metadata" disablepictureinpicture :class="{ ready: isReady }" @loadeddata="onLoaded" />
        <span v-if="!isReady" class="fallback"><Icon :icon="faFileVideo" /> {{ name }}</span>
        <span class="play" aria-hidden="true"><Icon :icon="faPlaySolid" /></span>
        <span v-if="length" class="length">{{ length }}</span>
    </span>
</template>

<style scoped>
.video-thumb {
    position: relative;
    display: grid;
    place-items: center;
    width: 100%;
    height: 100%;
    background: #111014;
    color: #ffffff;
}

video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    opacity: 0;
    transition: opacity 0.2s ease;
    pointer-events: none;
}

video.ready {
    opacity: 1;
}

.fallback {
    padding: 8px;
    font-size: 12px;
    text-align: center;
    color: #d8d5e0;
    overflow-wrap: anywhere;
}

.play {
    position: absolute;
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.55);
    font-size: 13px;
    padding-left: 2px;
}

.length {
    position: absolute;
    right: 6px;
    bottom: 6px;
    padding: 1px 6px;
    border-radius: 4px;
    background: rgba(0, 0, 0, 0.6);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
}
</style>
