<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue"
import { faPause, faPlaySolid } from "../icons"
import { t } from "../i18n"
import Icon from "./Icon.vue"
import { makeSeekable } from "../desktop/seekableAudio"

const props = defineProps<{ src: string | null, duration?: number | null, sending?: boolean, listened?: boolean }>()
const emit = defineEmits<{ played: [] }>()

const BARS = 40
const SPEEDS = [1, 1.5, 2]
const peaksBySource = new Map<string, Promise<number[]>>()

const audio = ref<HTMLAudioElement | null>(null)
const wave = ref<HTMLElement | null>(null)
const isPlaying = ref(false)
const currentTime = ref(0)
const knownDuration = ref(props.duration ?? 0)
const speed = ref(1)
const peaks = ref<number[]>(placeholderPeaks(props.src ?? "voice"))
const isScrubbing = ref(false)

const progress = computed(() => (knownDuration.value ? Math.min(1, currentTime.value / knownDuration.value) : 0))
const clockText = computed(() => clock(isPlaying.value || currentTime.value > 0 ? currentTime.value : knownDuration.value))

function clock(seconds: number) {
    const whole = Math.max(0, Math.round(Number.isFinite(seconds) ? seconds : 0))
    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`
}

function placeholderPeaks(seed: string) {
    let hash = 0
    for (const character of seed) {
        hash = (hash * 31 + character.charCodeAt(0)) >>> 0
    }
    return Array.from({ length: BARS }, (_, index) => {
        hash = (hash * 1103515245 + 12345) >>> 0
        const wobble = (hash % 1000) / 1000
        return 0.25 + 0.6 * wobble * Math.sin((index / BARS) * Math.PI) + 0.15 * wobble
    })
}

async function decodePeaks(source: string): Promise<number[]> {
    const bytes = await (await fetch(source)).arrayBuffer()
    const context = new AudioContext()
    try {
        const decoded = await context.decodeAudioData(bytes)
        const channel = decoded.getChannelData(0)
        const size = Math.max(1, Math.floor(channel.length / BARS))
        const levels = Array.from({ length: BARS }, (_, bar) => {
            let sum = 0
            for (let index = bar * size; index < Math.min(channel.length, (bar + 1) * size); index++) {
                sum += channel[index] * channel[index]
            }
            return Math.sqrt(sum / size)
        })
        const loudest = Math.max(...levels, 0.0001)
        return levels.map((level) => Math.max(0.12, level / loudest))
    } finally {
        void context.close()
    }
}

watch(
    () => props.src,
    (source) => {
        if (!source) {
            return
        }
        peaks.value = placeholderPeaks(source)
        let pending = peaksBySource.get(source)
        if (!pending) {
            pending = decodePeaks(source)
            peaksBySource.set(source, pending)
            pending.catch(() => peaksBySource.delete(source))
        }
        pending.then((decoded) => {
            if (props.src === source) {
                peaks.value = decoded
            }
        }).catch(() => undefined)
    },
    { immediate: true },
)

function toggle() {
    const element = audio.value
    if (!element) {
        return
    }
    if (element.paused) {
        element.playbackRate = speed.value
        void element.play()
    } else {
        element.pause()
    }
}

let isMeasured = false
let isMeasuring = false

watch(() => props.src, () => {
    isMeasured = false
    isMeasuring = false
    currentTime.value = 0
    knownDuration.value = props.duration ?? 0
})

function onMetadata() {
    const element = audio.value
    if (!element || isMeasured) {
        readTime()
        return
    }
    isMeasured = true
    isMeasuring = true
    void makeSeekable(element).then(() => {
        isMeasuring = false
        readTime()
    })
}

function readTime() {
    const element = audio.value
    if (!element || isMeasuring) {
        return
    }
    currentTime.value = element.currentTime
    if (Number.isFinite(element.duration) && element.duration > 0) {
        knownDuration.value = element.duration
    }
}

function onEnded() {
    isPlaying.value = false
    currentTime.value = 0
}

function seek(event: PointerEvent) {
    const rect = wave.value?.getBoundingClientRect()
    const element = audio.value
    if (!rect || !element || !knownDuration.value) {
        return
    }
    const ratio = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width))
    element.currentTime = ratio * knownDuration.value
    currentTime.value = element.currentTime
}

function startScrub(event: PointerEvent) {
    isScrubbing.value = true
    wave.value?.setPointerCapture(event.pointerId)
    seek(event)
}

function endScrub(event: PointerEvent) {
    isScrubbing.value = false
    wave.value?.releasePointerCapture(event.pointerId)
}

function nextSpeed() {
    speed.value = SPEEDS[(SPEEDS.indexOf(speed.value) + 1) % SPEEDS.length]
    if (audio.value) {
        audio.value.playbackRate = speed.value
    }
}

onBeforeUnmount(() => audio.value?.pause())
</script>

<template>
    <div class="voice-player" :class="{ playing: isPlaying, sending }">
        <audio
            ref="audio"
            :src="src ?? undefined"
            preload="metadata"
            @play="isPlaying = true; emit('played')"
            @pause="isPlaying = false"
            @ended="onEnded"
            @timeupdate="readTime"
            @loadedmetadata="onMetadata"
            @durationchange="readTime"
        />
        <button type="button" class="play" :disabled="!src" :aria-label="isPlaying ? t('Pause voice note') : t('Play voice note')" @click="toggle">
            <Icon :icon="isPlaying ? faPause : faPlaySolid" />
        </button>
        <div
            ref="wave"
            class="wave"
            role="slider"
            :aria-label="t('Voice note position')"
            :aria-valuenow="Math.round(currentTime)"
            :aria-valuemax="Math.round(knownDuration)"
            @pointerdown="startScrub"
            @pointermove="isScrubbing && seek($event)"
            @pointerup="endScrub"
        >
            <span v-for="(peak, index) in peaks" :key="index" class="bar" :class="{ played: (index + 0.5) / peaks.length <= progress }" :style="{ height: `${Math.round(4 + peak * 20)}px` }" />
        </div>
        <span class="time" :class="{ listened }">{{ clockText }}</span>
        <span v-if="sending" class="state">{{ t("Sending…") }}</span>
        <button v-else type="button" class="speed" :title="t('Playback speed :speed', { speed: `${speed}x` })" @click="nextSpeed">{{ speed }}x</button>
    </div>
</template>

<style scoped>
.voice-player {
    display: flex;
    align-items: center;
    gap: 10px;
    width: min(320px, 100%);
    margin-top: 6px;
    padding: 6px 10px 6px 6px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--chat-text) 7%, transparent);
}

.play {
    width: 34px;
    height: 34px;
    flex: none;
    border: none;
    border-radius: 50%;
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-size: 13px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: transform 0.15s var(--ease-out), filter 0.15s var(--ease-out);
}

.play .verba-icon {
    margin-left: 1px;
}

.playing .play .verba-icon {
    margin-left: 0;
}

.play:hover:not(:disabled) {
    transform: scale(1.06);
    filter: brightness(1.08);
}

.play:disabled {
    opacity: 0.5;
    cursor: default;
}

.wave {
    flex: 1;
    min-width: 0;
    height: 28px;
    display: flex;
    align-items: center;
    gap: 2px;
    cursor: pointer;
    touch-action: none;
}

.bar {
    flex: 1;
    min-width: 2px;
    max-width: 4px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--chat-text) 28%, transparent);
    transition: background-color 0.12s linear;
}

.bar.played {
    background: var(--desk-accent);
}

.sending .wave {
    opacity: 0.7;
}

.time {
    min-width: 32px;
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--chat-muted);
}

.speed {
    height: 22px;
    min-width: 34px;
    padding: 0 6px;
    border: none;
    border-radius: 999px;
    background: color-mix(in srgb, var(--chat-text) 10%, transparent);
    color: var(--chat-text);
    font: inherit;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.speed:hover {
    background: color-mix(in srgb, var(--chat-text) 16%, transparent);
}

.state {
    font-size: 11px;
    color: var(--chat-muted);
    white-space: nowrap;
}

.time.listened {
    color: #2f80ed;
}
</style>
