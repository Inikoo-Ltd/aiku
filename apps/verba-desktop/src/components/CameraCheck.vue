<script setup lang="ts">
import type { LocalVideoTrack } from "livekit-client"
import { onBeforeUnmount, onMounted, ref, shallowRef } from "vue"
import { t } from "../i18n"
import { faVideoSlash } from "../icons"
import { applyCallBackground, callBackground, chooseCallBackground, type CallBackgroundChoice } from "../state/callBackground"
import { cameraProblemOf, createCameraTrack, publishCamera } from "../state/calls"
import BackgroundPicker from "./BackgroundPicker.vue"
import Icon from "./Icon.vue"

const emit = defineEmits<{ close: [] }>()

const preview = ref<HTMLVideoElement | null>(null)
const track = shallowRef<LocalVideoTrack | null>(null)
const problem = ref<string | null>(null)
const hasBackgroundFailed = ref(false)
const isTurningOn = ref(false)
let isClosed = false

async function showBackground() {
    if (!track.value) {
        return
    }
    hasBackgroundFailed.value = false
    try {
        await applyCallBackground(track.value)
    } catch {
        hasBackgroundFailed.value = true
    }
}

async function chooseBackground(choice: CallBackgroundChoice) {
    chooseCallBackground(choice)
    await showBackground()
}

async function turnOn() {
    const chosen = track.value
    if (!chosen) {
        return
    }
    isTurningOn.value = true
    if (preview.value) {
        chosen.detach(preview.value)
    }
    track.value = null
    try {
        await publishCamera(chosen)
        emit("close")
    } catch (error) {
        problem.value = cameraProblemOf(error as Error)
    } finally {
        isTurningOn.value = false
    }
}

onMounted(async () => {
    try {
        const started = await createCameraTrack()
        if (isClosed) {
            started.stop()
            return
        }
        track.value = started
        if (preview.value) {
            started.attach(preview.value)
        }
        await showBackground()
    } catch (error) {
        problem.value = cameraProblemOf(error as Error)
    }
})

onBeforeUnmount(() => {
    isClosed = true
    track.value?.stop()
    track.value = null
})
</script>

<template>
    <div class="check-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="t('Turn on your camera')">
            <h2>{{ t("Turn on your camera") }}</h2>
            <p class="muted-text">{{ t("Only you see this until you turn it on.") }}</p>
            <div class="picture">
                <video v-show="track" ref="preview" autoplay muted playsinline :aria-label="t('Your camera')" />
                <span v-if="problem" class="notice"><Icon :icon="faVideoSlash" /> {{ problem }}</span>
                <span v-else-if="!track" class="notice">{{ t("Starting your camera…") }}</span>
            </div>
            <p v-if="hasBackgroundFailed" class="problem">{{ t("Your background could not be applied. Choose No background effect to turn the camera on.") }}</p>
            <BackgroundPicker @choose="chooseBackground" />
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" :disabled="!track || hasBackgroundFailed || callBackground.isApplying || isTurningOn" @click="turnOn">{{ t("Turn camera on") }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.check-backdrop {
    position: fixed;
    inset: 0;
    z-index: 95;
    display: grid;
    place-items: center;
    background: rgba(8, 6, 12, 0.6);
}

.muted-text {
    margin: 0;
}

.picture {
    position: relative;
    display: grid;
    place-items: center;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    border-radius: 10px;
    background: #17131f;
    color: #ffffff;
}

.picture video {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transform: scaleX(-1);
}

.notice {
    position: absolute;
    padding: 0 24px;
    font-size: 13px;
    text-align: center;
}
</style>
