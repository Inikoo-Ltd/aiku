<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue"
import { faCheck, faChevronDown, faCompressAlt, faDownload, faExpandAlt, faPause, faPictureInPicture, faPlaySolid, faVolume, faVolumeMute } from "../icons"
import { t } from "../i18n"
import Icon from "./Icon.vue"

const props = defineProps<{ src: string, canDownload?: boolean, canFloat?: boolean, startAt?: number, autoplay?: boolean, fill?: boolean }>()
const emit = defineEmits<{ download: [], float: [at: number] }>()

const SPEEDS = [0.5, 1, 1.25, 1.5, 2]

const player = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const track = ref<HTMLElement | null>(null)
const isPlaying = ref(false)
const hasStarted = ref(false)
const currentTime = ref(0)
const duration = ref(0)
const buffered = ref(0)
const volume = ref(1)
const isMuted = ref(false)
const speed = ref(1)
const isSpeedMenuOpen = ref(false)
const isFullscreen = ref(false)
const isScrubbing = ref(false)
const hoverRatio = ref<number | null>(null)

const progress = computed(() => (duration.value ? currentTime.value / duration.value : 0))
const speedLabel = (value: number) => `${value}x`

function clock(seconds: number) {
    if (!Number.isFinite(seconds)) {
        return "0:00"
    }
    const whole = Math.max(0, Math.floor(seconds))
    const hours = Math.floor(whole / 3600)
    const minutes = Math.floor((whole % 3600) / 60)
    const rest = String(whole % 60).padStart(2, "0")
    return hours ? `${hours}:${String(minutes).padStart(2, "0")}:${rest}` : `${minutes}:${rest}`
}

let hasAppliedStart = false

function onMetadataLoaded() {
    readTimes()
    const element = video.value
    if (!element || hasAppliedStart) {
        return
    }
    hasAppliedStart = true
    if (props.startAt && props.startAt > 0 && Number.isFinite(element.duration)) {
        element.currentTime = Math.min(props.startAt, Math.max(0, element.duration - 0.5))
    }
    if (props.autoplay) {
        void element.play().catch(() => undefined)
    }
}

function floatVideo() {
    const element = video.value
    element?.pause()
    emit("float", element?.currentTime ?? 0)
}

function togglePlay() {
    const element = video.value
    if (!element) {
        return
    }
    if (element.paused || element.ended) {
        void element.play()
    } else {
        element.pause()
    }
}

function readTimes() {
    const element = video.value
    if (!element) {
        return
    }
    currentTime.value = element.currentTime
    duration.value = Number.isFinite(element.duration) ? element.duration : 0
    buffered.value = element.buffered.length && duration.value ? element.buffered.end(element.buffered.length - 1) / duration.value : 0
}

function ratioAt(event: PointerEvent) {
    const rect = track.value?.getBoundingClientRect()
    if (!rect || !rect.width) {
        return 0
    }
    return Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width))
}

function seekTo(event: PointerEvent) {
    if (video.value && duration.value) {
        video.value.currentTime = ratioAt(event) * duration.value
        readTimes()
    }
}

function startScrub(event: PointerEvent) {
    isScrubbing.value = true
    track.value?.setPointerCapture(event.pointerId)
    seekTo(event)
}

function moveOverTrack(event: PointerEvent) {
    hoverRatio.value = ratioAt(event)
    if (isScrubbing.value) {
        seekTo(event)
    }
}

function endScrub(event: PointerEvent) {
    isScrubbing.value = false
    track.value?.releasePointerCapture(event.pointerId)
}

function toggleMute() {
    if (!video.value) {
        return
    }
    if (isMuted.value && volume.value === 0) {
        volume.value = 1
        video.value.volume = 1
    }
    video.value.muted = !video.value.muted
}

function changeVolume(event: Event) {
    const value = Number((event.target as HTMLInputElement).value)
    volume.value = value
    if (video.value) {
        video.value.volume = value
        video.value.muted = value === 0
    }
}

function chooseSpeed(value: number) {
    speed.value = value
    if (video.value) {
        video.value.playbackRate = value
    }
    isSpeedMenuOpen.value = false
}

async function toggleFullscreen() {
    if (document.fullscreenElement) {
        await document.exitFullscreen()
    } else {
        await player.value?.requestFullscreen()
    }
}

function onKey(event: KeyboardEvent) {
    if (!video.value) {
        return
    }
    if (event.key === " " || event.key === "k") {
        event.preventDefault()
        togglePlay()
    } else if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
        event.preventDefault()
        video.value.currentTime += event.key === "ArrowRight" ? 5 : -5
    } else if (event.key === "f") {
        void toggleFullscreen()
    } else if (event.key === "m") {
        toggleMute()
    }
}

function closeSpeedMenu(event: PointerEvent) {
    if (isSpeedMenuOpen.value && !(event.target as HTMLElement).closest(".speed")) {
        isSpeedMenuOpen.value = false
    }
}

const onFullscreenChange = () => (isFullscreen.value = document.fullscreenElement === player.value)

onMounted(() => {
    document.addEventListener("fullscreenchange", onFullscreenChange)
    document.addEventListener("pointerdown", closeSpeedMenu)
})

onBeforeUnmount(() => {
    document.removeEventListener("fullscreenchange", onFullscreenChange)
    document.removeEventListener("pointerdown", closeSpeedMenu)
})
</script>

<template>
    <div
        ref="player"
        class="player"
        :class="{ fill, playing: isPlaying, started: hasStarted, fullscreen: isFullscreen, scrubbing: isScrubbing, 'menu-open': isSpeedMenuOpen }"
        tabindex="0"
        @keydown="onKey"
    >
        <video
            disablepictureinpicture
            ref="video"
            :src="props.src"
            preload="metadata"
            playsinline
            @click="togglePlay"
            @dblclick="toggleFullscreen"
            @play="isPlaying = true; hasStarted = true"
            @pause="isPlaying = false"
            @ended="isPlaying = false"
            @timeupdate="readTimes"
            @loadedmetadata="onMetadataLoaded"
            @durationchange="readTimes"
            @progress="readTimes"
            @volumechange="isMuted = video!.muted || video!.volume === 0"
        />

        <button v-if="!hasStarted" type="button" class="big-play" :aria-label="t('Play')" @click="togglePlay"><Icon :icon="faPlaySolid" /></button>

        <div class="top">
            <button v-if="canFloat" type="button" class="tool" :title="t('Keep playing in a small window')" :aria-label="t('Keep playing in a small window')" @click="floatVideo"><Icon :icon="faPictureInPicture" /></button>
            <button v-if="canDownload" type="button" class="tool" :title="t('Download')" :aria-label="t('Download')" @click="emit('download')"><Icon :icon="faDownload" /></button>
            <button type="button" class="tool" :title="isFullscreen ? t('Exit full screen') : t('Full screen')" :aria-label="isFullscreen ? t('Exit full screen') : t('Full screen')" @click="toggleFullscreen"><Icon :icon="isFullscreen ? faCompressAlt : faExpandAlt" /></button>
        </div>

        <div class="bar">
            <div
                ref="track"
                class="track"
                @pointerdown="startScrub"
                @pointermove="moveOverTrack"
                @pointerup="endScrub"
                @pointerleave="hoverRatio = null"
            >
                <span class="rail"><span class="buffered" :style="{ width: `${buffered * 100}%` }" /><span class="played" :style="{ width: `${progress * 100}%` }" /></span>
                <span class="knob" :style="{ left: `${progress * 100}%` }" />
                <span v-if="hoverRatio !== null && duration" class="hover-time" :style="{ left: `${hoverRatio * 100}%` }">{{ clock(hoverRatio * duration) }}</span>
            </div>
            <div class="controls">
                <button type="button" class="control" :aria-label="isPlaying ? t('Pause') : t('Play')" :title="isPlaying ? t('Pause') : t('Play')" @click="togglePlay"><Icon :icon="isPlaying ? faPause : faPlaySolid" /></button>
                <span class="time">{{ clock(currentTime) }}<span class="total"> / {{ clock(duration) }}</span></span>
                <div class="volume">
                    <button type="button" class="control" :aria-label="isMuted ? t('Unmute') : t('Mute')" :title="isMuted ? t('Unmute') : t('Mute')" @click="toggleMute"><Icon :icon="isMuted ? faVolumeMute : faVolume" /></button>
                    <input type="range" min="0" max="1" step="0.05" :value="isMuted ? 0 : volume" :aria-label="t('Volume')" :style="{ '--level': `${(isMuted ? 0 : volume) * 100}%` }" @input="changeVolume">
                </div>
                <span class="spacer" />
                <div class="speed">
                    <button type="button" class="control speed-button" :aria-label="t('Playback speed')" :title="t('Playback speed')" @click="isSpeedMenuOpen = !isSpeedMenuOpen">{{ speedLabel(speed) }} <Icon :icon="faChevronDown" /></button>
                    <Transition name="speed-menu">
                        <div v-if="isSpeedMenuOpen" class="speed-menu" role="menu">
                            <span class="speed-title">{{ t("Playback speed") }}</span>
                            <button v-for="value in SPEEDS" :key="value" type="button" role="menuitemradio" :aria-checked="value === speed" @click="chooseSpeed(value)">
                                <span>{{ value === 1 ? t("Normal") : speedLabel(value) }}</span>
                                <Icon v-if="value === speed" :icon="faCheck" />
                            </button>
                        </div>
                    </Transition>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.player {
    position: relative;
    display: inline-block;
    max-width: min(340px, 100%);
    margin-top: 6px;
    border-radius: 10px;
    overflow: hidden;
    background: #000;
    color: #fff;
    outline: none;
    line-height: 1;
}

.player:focus-visible {
    box-shadow: 0 0 0 2px var(--desk-accent);
}

video {
    display: block;
    max-width: 100%;
    max-height: 220px;
    min-width: 220px;
    min-height: 124px;
    cursor: pointer;
}

.fill {
    display: flex;
    width: 100%;
    height: 100%;
    max-width: none;
    margin: 0;
    border-radius: 0;
    align-items: center;
    justify-content: center;
}

.fill video {
    width: 100%;
    height: 100%;
    max-height: none;
    min-width: 0;
    min-height: 0;
    object-fit: contain;
}

.fullscreen {
    max-width: none;
    border-radius: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

.fullscreen video {
    width: 100%;
    height: 100%;
    max-height: none;
}

.big-play {
    position: absolute;
    left: 50%;
    top: 50%;
    width: 52px;
    height: 52px;
    margin: -26px 0 0 -26px;
    border: none;
    border-radius: 50%;
    background: rgba(20, 20, 24, 0.72);
    color: #fff;
    font-size: 20px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: transform 0.18s var(--ease-out), background-color 0.18s var(--ease-out);
}

.big-play .verba-icon {
    margin-left: 3px;
}

.big-play:hover {
    transform: scale(1.06);
    background: rgba(20, 20, 24, 0.88);
}

.top,
.bar {
    position: absolute;
    left: 0;
    right: 0;
    opacity: 0;
    transition: opacity 0.2s var(--ease-out), transform 0.2s var(--ease-out);
}

.top {
    top: 0;
    display: flex;
    justify-content: flex-end;
    gap: 6px;
    padding: 8px;
    transform: translateY(-4px);
}

.bar {
    bottom: 0;
    padding: 22px 10px 6px;
    background: linear-gradient(to top, rgba(0, 0, 0, 0.72), rgba(0, 0, 0, 0));
    transform: translateY(4px);
}

.player:hover .top,
.player:hover .bar,
.player:focus-within .top,
.player:focus-within .bar,
.player.started:not(.playing) .bar,
.player.scrubbing .bar,
.player.menu-open .bar {
    opacity: 1;
    transform: none;
}

.player:not(.started) .bar {
    opacity: 0;
    pointer-events: none;
}

.tool {
    width: 30px;
    height: 30px;
    border: none;
    border-radius: 7px;
    background: rgba(20, 20, 24, 0.72);
    color: #fff;
    font-size: 14px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out);
}

.tool:hover {
    background: rgba(20, 20, 24, 0.92);
}

.track {
    position: relative;
    height: 14px;
    display: flex;
    align-items: center;
    cursor: pointer;
    touch-action: none;
}

.rail {
    position: relative;
    flex: 1;
    height: 4px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.25);
    overflow: hidden;
    transition: height 0.15s var(--ease-out);
}

.track:hover .rail,
.scrubbing .rail {
    height: 6px;
}

.buffered,
.played {
    position: absolute;
    inset: 0 auto 0 0;
}

.buffered {
    background: rgba(255, 255, 255, 0.3);
}

.played {
    background: var(--desk-accent);
}

.knob {
    position: absolute;
    top: 50%;
    width: 12px;
    height: 12px;
    margin: -6px 0 0 -6px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4);
    transform: scale(0);
    transition: transform 0.15s var(--ease-out);
}

.track:hover .knob,
.scrubbing .knob {
    transform: scale(1);
}

.hover-time {
    position: absolute;
    bottom: 16px;
    transform: translateX(-50%);
    padding: 3px 6px;
    border-radius: 5px;
    background: rgba(20, 20, 24, 0.9);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
    pointer-events: none;
    white-space: nowrap;
}

.controls {
    display: flex;
    align-items: center;
    gap: 2px;
    margin-top: 2px;
}

.control {
    height: 30px;
    min-width: 30px;
    padding: 0 6px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: #fff;
    font: inherit;
    font-size: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 3px;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out);
}

.control:hover {
    background: rgba(255, 255, 255, 0.14);
}

.time {
    margin: 0 6px 0 2px;
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.total {
    font-weight: 400;
    opacity: 0.7;
}

.volume {
    display: flex;
    align-items: center;
}

.volume input {
    width: 0;
    opacity: 0;
    height: 4px;
    margin: 0;
    appearance: none;
    border-radius: 999px;
    background: linear-gradient(to right, #fff var(--level), rgba(255, 255, 255, 0.25) var(--level));
    cursor: pointer;
    transition: width 0.2s var(--ease-out), opacity 0.2s var(--ease-out), margin 0.2s var(--ease-out);
}

.volume:hover input,
.volume input:focus-visible {
    width: 64px;
    opacity: 1;
    margin: 0 6px 0 2px;
}

.volume input::-webkit-slider-thumb {
    appearance: none;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: #fff;
}

.spacer {
    flex: 1;
}

.speed {
    position: relative;
}

.speed-button {
    font-size: 12px;
    font-weight: 600;
}

.speed-button .verba-icon {
    font-size: 10px;
}

.speed-menu {
    position: absolute;
    right: 0;
    bottom: calc(100% + 6px);
    min-width: 150px;
    padding: 6px;
    border-radius: 9px;
    background: rgba(28, 28, 32, 0.96);
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
    display: flex;
    flex-direction: column;
    transform-origin: bottom right;
}

.speed-title {
    padding: 4px 8px 6px;
    font-size: 11px;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.6);
}

.speed-menu button {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 7px 8px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: #fff;
    font: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.speed-menu button:hover {
    background: rgba(255, 255, 255, 0.12);
}

.speed-menu-enter-active,
.speed-menu-leave-active {
    transition: opacity 0.14s var(--ease-out), transform 0.14s var(--ease-out);
}

.speed-menu-enter-from,
.speed-menu-leave-to {
    opacity: 0;
    transform: scale(0.96) translateY(4px);
}
</style>
