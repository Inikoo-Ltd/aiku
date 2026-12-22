<script setup lang="ts">
import { emitTo } from "@tauri-apps/api/event"
import type { Track } from "livekit-client"
import { computed, onBeforeUnmount, ref, watch } from "vue"
import { faCommentDots, faCrown, faDesktop, faMicrophone, faMicrophoneLock, faMicrophoneSlash } from "../icons"
import { avatarColourFor } from "../state/messageText"
import { t } from "../i18n"
import type { CallPerson } from "../state/calls"
import { avatarUrlOf } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import SignalBars from "./SignalBars.vue"

const props = defineProps<{ person: CallPerson, showScreen?: boolean, isLarge?: boolean, isRinging?: boolean, isHost?: boolean, isHostMuted?: boolean, canHostAct?: boolean }>()
const emit = defineEmits<{ hostMenu: [event: MouseEvent], toggleHostMute: [] }>()

const video = ref<HTMLVideoElement | null>(null)
const isHovered = ref(false)

const userId = computed(() => Number(props.person.identity) || null)
const avatarUrl = computed(() => avatarUrlOf(userId.value))
const canMessage = computed(() => !props.person.isLocal && !!userId.value)
const showsCornerActions = computed(() => isHovered.value && !props.showScreen && !props.isRinging && (canMessage.value || !!props.canHostAct))
const hostMuteLabel = computed(() => (props.isHostMuted ? t("Let speak") : t("Mute")))

function messagePerson() {
    if (userId.value) {
        void emitTo("main", "call:message", { userId: userId.value }).catch(() => undefined)
    }
}

function openHostMenu(event: MouseEvent) {
    if (props.canHostAct) {
        event.preventDefault()
        emit("hostMenu", event)
    }
}
let attached: Track | null = null
let attachedTo: HTMLVideoElement | null = null

function attach() {
    const track = props.showScreen ? props.person.screenTrack : props.person.cameraTrack
    const element = video.value
    if (attached === track && attachedTo === element) {
        return
    }
    if (attached && attachedTo) {
        attached.detach(attachedTo)
    }
    attached = track
    attachedTo = element
    if (track && element) {
        track.attach(element)
    }
}

watch(() => [props.person.cameraTrack, props.person.screenTrack, props.showScreen, video.value], attach, { immediate: true, flush: "post" })

onBeforeUnmount(() => {
    if (attached && attachedTo) {
        attached.detach(attachedTo)
    }
    attached = null
    attachedTo = null
})
</script>

<template>
    <div class="tile" :class="{ speaking: person.isSpeaking && !showScreen, large: isLarge, ringing: isRinging }" @mouseenter="isHovered = true" @mouseleave="isHovered = false" @contextmenu="openHostMenu">
        <video v-show="showScreen ? person.screenTrack : person.cameraTrack" ref="video" autoplay playsinline :muted="person.isLocal" :class="{ mirrored: person.isLocal && !showScreen, contain: showScreen || isLarge }" />
        <span v-if="isRinging" class="ringing-avatar">
            <span class="pulse" />
            <span class="pulse later" />
            <PersonAvatar :name="person.name" :url="avatarUrl" :colour-id="userId ?? 0" :size="isLarge ? 96 : 56" :radius="999" />
        </span>
        <PersonAvatar v-else-if="!(showScreen ? person.screenTrack : person.cameraTrack)" :name="person.name" :url="avatarUrl" :colour-id="userId ?? 0" :size="isLarge ? 96 : 56" :radius="999" />
        <span class="name" :class="{ screen: showScreen, mine: showScreen && person.isLocal }" :style="showScreen && !person.isLocal ? { '--owner-colour': avatarColourFor(userId ?? 0) } : undefined">
            <Icon v-if="showScreen" :icon="faDesktop" class="screen-icon" />
            <span v-if="isRinging" class="name-text">{{ t(":name · Ringing…", { name: person.name }) }}</span>
            <span v-else class="name-text">{{ showScreen ? (person.isLocal ? t("Your screen") : t(":name's screen", { name: person.name })) : person.isLocal ? t("You") : person.name }}</span>
            <span v-if="isHost && !showScreen && !isRinging" class="host-badge"><Icon :icon="faCrown" /> {{ t("Host") }}</span>
            <SignalBars v-if="!person.isLocal && (person.quality === 'weak' || person.quality === 'lost')" :quality="person.quality" :title="person.quality === 'lost' ? t(':name has lost the connection', { name: person.name }) : t(':name has a weak connection', { name: person.name })" />
        </span>
        <span v-if="isHostMuted && !showScreen" class="muted by-host" :title="t('Muted by the host')" :aria-label="t('Muted by the host')"><Icon :icon="faMicrophoneLock" /></span>
        <span v-else-if="person.isMuted && !showScreen" class="muted" :title="t('Muted')" :aria-label="t('Muted')"><Icon :icon="faMicrophoneSlash" /></span>
        <Transition name="card">
            <div v-if="showsCornerActions" class="corner-actions">
                <button v-if="canMessage" type="button" :title="t('Message :name', { name: person.name })" :aria-label="t('Message :name', { name: person.name })" @click.stop="messagePerson"><Icon :icon="faCommentDots" /></button>
                <button v-if="canHostAct" type="button" :class="{ 'by-host': isHostMuted }" :title="hostMuteLabel" :aria-label="hostMuteLabel" @click.stop="emit('toggleHostMute')"><Icon :icon="isHostMuted ? faMicrophone : faMicrophoneSlash" /></button>
            </div>
        </Transition>
        <slot />
    </div>
</template>

<style scoped>
.tile {
    position: relative;
    background: var(--call-tile);
    border: 1px solid var(--call-line-strong);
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

.ringing-avatar {
    position: relative;
    display: grid;
    place-items: center;
    opacity: 0.85;
}

.ringing-avatar .pulse {
    position: absolute;
    inset: 0;
    border-radius: 999px;
    border: 2px solid #34d399;
    animation: ring-pulse 1.8s ease-out infinite;
}

.ringing-avatar .pulse.later {
    animation-delay: 0.9s;
}

@keyframes ring-pulse {
    from {
        transform: scale(1);
        opacity: 0.8;
    }
    to {
        transform: scale(1.6);
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .ringing-avatar .pulse {
        animation: none;
        opacity: 0.5;
    }
}

.tile.ringing {
    border-style: dashed;
}

.name {
    left: 8px;
    max-width: calc(100% - 52px);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.name.screen {
    padding-left: 6px;
    border-left: 3px solid var(--owner-colour, var(--call-muted));
}

.name.mine {
    border-left-color: transparent;
    background: var(--desk-accent, #4f7cff);
    color: #ffffff;
}

.screen-icon {
    flex: none;
    font-size: 11px;
}

.name-text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.muted {
    right: 8px;
    background: #dc2626;
}

.muted.by-host {
    background: #f59e0b;
    color: #241400;
}

.host-badge {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 0 6px;
    border-radius: 4px;
    background: var(--desk-accent, #4f7cff);
    color: var(--desk-accent-text, #ffffff);
    font-size: 11px;
    font-weight: 700;
}

.corner-actions {
    position: absolute;
    top: 8px;
    right: 8px;
    display: flex;
    gap: 6px;
    z-index: 3;
}

.corner-actions button {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid var(--call-line-strong);
    border-radius: 999px;
    background: rgba(20, 18, 26, 0.85);
    color: #ffffff;
    font-size: 13px;
}

.corner-actions button.by-host {
    background: #f59e0b;
    border-color: #f59e0b;
    color: #241400;
}

.corner-actions button:hover {
    background: var(--desk-accent, #7c5cff);
    color: var(--desk-accent-text, #ffffff);
}

.card-enter-active,
.card-leave-active {
    transition: opacity 0.12s ease, transform 0.12s ease;
}

.card-enter-from,
.card-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
</style>
