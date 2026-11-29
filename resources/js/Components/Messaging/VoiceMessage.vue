<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
type LoadedVoice = { src: string; peaks: number[] | null }

// ponytail: object URLs live for the page, voice notes are small; revoke them if pages stay open for days with hundreds
const loaded = new Map<string, Promise<LoadedVoice>>()

const PEAK_COUNT = 64

const peaksOf = async (buffer: ArrayBuffer): Promise<number[] | null> => {
    try {
        const context = new (window.AudioContext || (window as any).webkitAudioContext)()
        const audio = await context.decodeAudioData(buffer)
        context.close().catch(() => {})
        const data = audio.getChannelData(0)
        const size = Math.max(1, Math.floor(data.length / PEAK_COUNT))
        return Array.from({ length: PEAK_COUNT }, (_, index) => {
            let peak = 0
            for (let i = index * size; i < Math.min(data.length, (index + 1) * size); i++) peak = Math.max(peak, Math.abs(data[i]))
            return peak
        })
    } catch {
        return null
    }
}

const load = (url: string, type: string | null): Promise<LoadedVoice> => {
    if (!loaded.has(url)) {
        const promise = fetch(url, { credentials: "same-origin" })
            .then(async (response) => {
                if (!response.ok) throw new Error(String(response.status))
                const buffer = await response.arrayBuffer()
                const blob = new Blob([buffer], { type: type || response.headers.get("content-type") || "audio/webm" })
                return { src: URL.createObjectURL(blob), peaks: await peaksOf(buffer.slice(0)) }
            })
        promise.catch(() => loaded.delete(url))
        loaded.set(url, promise)
    }
    return loaded.get(url) as Promise<LoadedVoice>
}
</script>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import AudioPlayer from "@/Components/Chat/AudioPlayer.vue"

const props = withDefaults(defineProps<{
    url: string
    type?: string | null
    duration?: number | null
    listened?: boolean
}>(), { type: null, duration: null, listened: false })

const emit = defineEmits<{ (e: "play"): void }>()

const root = ref<HTMLElement | null>(null)
const voice = ref<LoadedVoice | null>(null)
const failed = ref(false)
let observer: IntersectionObserver | null = null

const fetchVoice = () => {
    observer?.disconnect()
    observer = null
    load(props.url, props.type).then((result) => (voice.value = result)).catch(() => (failed.value = true))
}

onMounted(() => {
    if (!("IntersectionObserver" in window) || !root.value) return fetchVoice()
    observer = new IntersectionObserver((entries) => entries.some((entry) => entry.isIntersecting) && fetchVoice(), { rootMargin: "200px" })
    observer.observe(root.value)
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
    <div ref="root">
        <AudioPlayer
            v-if="voice"
            :src="voice.src"
            is-voice
            :peaks="voice.peaks"
            :known-duration="duration"
            :listened="listened"
            @play="emit('play')" />
        <a v-else-if="failed" :href="url" download class="text-xs underline opacity-70 hover:opacity-100">{{ ctrans("Voice message: download") }}</a>
        <div v-else class="skeleton h-7 w-[190px] rounded-full" />
    </div>
</template>
