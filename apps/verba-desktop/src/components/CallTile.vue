<script setup lang="ts">
import type { Track } from "livekit-client"
import { onBeforeUnmount, ref, watch } from "vue"
import { faMicrophoneSlash } from "../icons"
import { t } from "../i18n"
import type { CallPerson } from "../state/calls"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const props = defineProps<{ person: CallPerson, showScreen?: boolean, isLarge?: boolean }>()

const video = ref<HTMLVideoElement | null>(null)
let attached: Track | null = null

function attach() {
    const track = props.showScreen ? props.person.screenTrack : props.person.cameraTrack
    if (attached === track) {
        return
    }
    if (attached && video.value) {
        attached.detach(video.value)
    }
    attached = track
    if (track && video.value) {
        track.attach(video.value)
    }
}

watch(() => [props.person.cameraTrack, props.person.screenTrack, props.showScreen, video.value], attach, { immediate: true, flush: "post" })

onBeforeUnmount(() => {
    if (attached && video.value) {
        attached.detach(video.value)
    }
})
</script>

<template>
    <div class="tile" :class="{ speaking: person.isSpeaking && !showScreen, large: isLarge }">
        <video v-show="showScreen ? person.screenTrack : person.cameraTrack" ref="video" autoplay playsinline :muted="person.isLocal" :class="{ mirrored: person.isLocal && !showScreen, contain: showScreen }" />
        <PersonAvatar v-if="!(showScreen ? person.screenTrack : person.cameraTrack)" :name="person.name" :colour-id="Number(person.identity) || 0" :size="isLarge ? 96 : 56" :radius="999" />
        <span class="name">{{ showScreen ? t(":name's screen", { name: person.isLocal ? t("You") : person.name }) : person.isLocal ? t("You") : person.name }}</span>
        <span v-if="person.isMuted && !showScreen" class="muted" :title="t('Muted')"><Icon :icon="faMicrophoneSlash" /></span>
        <slot />
    </div>
</template>

<style scoped>
.tile {
    position: relative;
    background: #26232d;
    border: 1px solid #34303d;
    border-radius: 10px;
    overflow: hidden;
    display: grid;
    place-items: center;
    min-height: 0;
}

.tile.speaking {
    border: 3px solid #14c2a3;
}

video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

video.contain {
    object-fit: contain;
    background: #111014;
}

video.mirrored {
    transform: scaleX(-1);
}

.name,
.muted {
    position: absolute;
    bottom: 8px;
    background: rgba(0, 0, 0, 0.55);
    color: #ffffff;
    border-radius: 6px;
    padding: 2px 8px;
    font-size: 12px;
}

.name {
    left: 8px;
}

.muted {
    right: 8px;
}
</style>
