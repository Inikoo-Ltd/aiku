<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { onBeforeUnmount, ref } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faMicrophone, faPaperPlane, faTrashAlt } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"

library.add(faMicrophone, faPaperPlane, faTrashAlt)

const props = withDefaults(defineProps<{
    disabled?: boolean
    disabledReason?: string | null
    big?: boolean
}>(), { disabled: false, disabledReason: null, big: false })

const emit = defineEmits<{
    (e: "recorded", file: File, durationSeconds: number): void
}>()

const MAX_SECONDS = 180
const MIN_SECONDS = 0.7
const LEVEL_BARS = 64
const TYPES = ["audio/mp4;codecs=mp4a.40.2", "audio/mp4", "audio/webm;codecs=opus", "audio/webm"]

const state = ref<"idle" | "starting" | "recording">("idle")
const elapsed = ref(0)
const levels = ref<number[]>(Array(LEVEL_BARS).fill(0))
const error = ref<string | null>(null)

let recorder: MediaRecorder | null = null
let stream: MediaStream | null = null
let chunks: Blob[] = []
let startedAt = 0
let timer: ReturnType<typeof setInterval> | null = null
let audioContext: AudioContext | null = null
let frame = 0
let sendWhenStopped = false

const pad = (value: number) => String(value).padStart(2, "0")
const clock = (seconds: number) => `${Math.floor(seconds / 60)}:${pad(Math.floor(seconds % 60))}`

const meter = (source: MediaStream) => {
    try {
        audioContext = new (window.AudioContext || (window as any).webkitAudioContext)()
        const analyser = audioContext.createAnalyser()
        analyser.fftSize = 512
        audioContext.createMediaStreamSource(source).connect(analyser)
        const samples = new Uint8Array(analyser.fftSize)
        let last = 0
        const tick = (time: number) => {
            frame = requestAnimationFrame(tick)
            if (time - last < 90) return
            last = time
            analyser.getByteTimeDomainData(samples)
            let sum = 0
            for (const sample of samples) sum += ((sample - 128) / 128) ** 2
            levels.value = [...levels.value.slice(1), Math.min(1, Math.sqrt(sum / samples.length) * 4)]
        }
        frame = requestAnimationFrame(tick)
    } catch {
        audioContext = null
    }
}

const cleanUp = () => {
    if (timer) clearInterval(timer)
    timer = null
    cancelAnimationFrame(frame)
    stream?.getTracks().forEach((track) => track.stop())
    stream = null
    audioContext?.close().catch(() => {})
    audioContext = null
    recorder = null
    state.value = "idle"
    elapsed.value = 0
    levels.value = Array(LEVEL_BARS).fill(0)
}

const finish = () => {
    const duration = Math.min(MAX_SECONDS, (performance.now() - startedAt) / 1000)
    const type = (recorder?.mimeType || chunks[0]?.type || "audio/webm").split(";")[0]
    const recorded = chunks
    chunks = []
    cleanUp()
    if (!sendWhenStopped) return
    if (duration < MIN_SECONDS || !recorded.length) {
        error.value = ctrans("Too short to send. Keep recording a little longer.")
        return
    }
    const now = new Date()
    const extension = type.includes("mp4") ? "m4a" : type.includes("ogg") ? "ogg" : "webm"
    const name = `voice-message-${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}-${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}.${extension}`
    emit("recorded", new File(recorded, name, { type }), Math.round(duration * 10) / 10)
}

const stop = (send: boolean) => {
    sendWhenStopped = send
    if (recorder && recorder.state !== "inactive") recorder.stop()
    else cleanUp()
}

const sendWhatWasHeardBeforeTheMicrophoneStopped = () => {
    if (state.value !== "recording") return
    error.value = ctrans("The microphone stopped, so the voice message was sent up to that point.")
    stop(true)
}

const start = async () => {
    if (state.value !== "idle" || props.disabled) return
    error.value = null
    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === "undefined") {
        error.value = ctrans("This browser cannot record audio.")
        return
    }
    state.value = "starting"
    try {
        stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } })
    } catch (e: any) {
        state.value = "idle"
        error.value = e?.name === "NotAllowedError"
            ? ctrans("Allow the microphone for aiku in your browser, then try again.")
            : ctrans("No microphone was found.")
        return
    }
    const mimeType = TYPES.find((type) => MediaRecorder.isTypeSupported?.(type))
    recorder = new MediaRecorder(stream, mimeType ? { mimeType, audioBitsPerSecond: 32000 } : undefined)
    chunks = []
    recorder.ondataavailable = (event) => {
        if (event.data.size) chunks.push(event.data)
    }
    recorder.onstop = finish
    stream.getAudioTracks().forEach((track) => track.addEventListener("ended", sendWhatWasHeardBeforeTheMicrophoneStopped, { once: true }))
    recorder.start(250)
    startedAt = performance.now()
    state.value = "recording"
    timer = setInterval(() => {
        elapsed.value = (performance.now() - startedAt) / 1000
        if (elapsed.value >= MAX_SECONDS) stop(true)
    }, 200)
    meter(stream)
}

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === "Escape") stop(false)
}

onBeforeUnmount(() => stop(false))

defineExpose({ start })
</script>

<template>
    <span class="contents">
    <button
        v-if="state !== 'recording'"
        type="button"
        class="flex shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-50"
        :class="big ? 'h-11 w-11 text-lg' : 'h-7 w-7'"
        :disabled="disabled || state === 'starting'"
        v-tooltip="disabledReason ?? ctrans('Record a voice message')"
        :aria-label="disabledReason ?? ctrans('Record a voice message')"
        @mousedown.prevent
        @click="start">
        <LoadingIcon v-if="state === 'starting'" />
        <FontAwesomeIcon v-else icon="fal fa-microphone" fixed-width aria-hidden="true" />
    </button>
    <div
        v-else
        class="absolute inset-0 z-20 flex items-center gap-x-2 rounded-lg border border-gray-300 bg-white px-2"
        role="group"
        :aria-label="ctrans('Recording a voice message')"
        tabindex="-1"
        @keydown="onKeydown">
        <button
            type="button"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-red-500 hover:bg-red-50"
            v-tooltip="ctrans('Delete the recording')"
            :aria-label="ctrans('Delete the recording')"
            @click="stop(false)">
            <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
        </button>
        <span class="h-2.5 w-2.5 shrink-0 animate-pulse rounded-full bg-red-500" aria-hidden="true" />
        <span class="shrink-0 text-sm tabular-nums text-gray-700" role="timer">{{ clock(elapsed) }}</span>
        <div class="flex h-7 min-w-0 flex-1 items-center justify-end gap-[3px] overflow-hidden" aria-hidden="true">
            <span v-for="(level, index) in levels" :key="index" class="w-[3px] shrink-0 rounded-full bg-red-400" :style="{ height: `${10 + level * 90}%` }" />
        </div>
        <span v-if="elapsed > MAX_SECONDS - 20" class="hidden shrink-0 text-xs text-amber-600 sm:inline">{{ ctrans(":seconds s left", { seconds: String(Math.max(0, Math.ceil(MAX_SECONDS - elapsed))) }) }}</span>
        <button
            type="button"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--app-accent)] text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)]"
            v-tooltip="ctrans('Send the voice message')"
            :aria-label="ctrans('Send the voice message')"
            @click="stop(true)">
            <FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" />
        </button>
    </div>
    <p v-if="error" class="absolute bottom-full right-0 z-20 mb-1 max-w-xs rounded bg-white px-2 py-1 text-xs text-red-600 shadow" role="alert" @click="error = null">{{ error }}</p>
    </span>
</template>
