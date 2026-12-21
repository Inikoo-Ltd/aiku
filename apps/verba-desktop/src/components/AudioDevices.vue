<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { devicePreferences, microphoneOptions } from "../desktop/desktop"
import { playSpeakerTest } from "../desktop/sound"
import { t } from "../i18n"
import { faMicrophone, faPlay } from "../icons"
import Icon from "./Icon.vue"
import SelectMenu from "./SelectMenu.vue"

const devices = ref<MediaDeviceInfo[]>([])
const problem = ref<string | null>(null)
const isTestingMicrophone = ref(false)
const level = ref(0)

let testStream: MediaStream | null = null
let testContext: AudioContext | null = null
let frame = 0

const optionsFor = (kind: MediaDeviceKind) => [
    { value: "", label: t("Same as Windows") },
    ...devices.value
        .filter((device) => device.kind === kind && device.deviceId && device.deviceId !== "default" && device.deviceId !== "communications")
        .map((device, index) => ({ value: device.deviceId, label: device.label || (kind === "audioinput" ? t("Microphone :number", { number: index + 1 }) : t("Speaker :number", { number: index + 1 })) })),
]

const microphones = computed(() => optionsFor("audioinput"))
const speakers = computed(() => optionsFor("audiooutput"))

async function readDevices() {
    devices.value = (await navigator.mediaDevices?.enumerateDevices().catch(() => [])) ?? []
}

async function askOnceForNames() {
    if (devices.value.some((device) => device.kind === "audioinput" && device.label)) {
        return
    }
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
        stream.getTracks().forEach((track) => track.stop())
    } catch {
        problem.value = t("Windows does not let Verba use the microphone. Allow it in Settings, Privacy & security, Microphone.")
    }
    await readDevices()
}

function stopMicrophoneTest() {
    cancelAnimationFrame(frame)
    testStream?.getTracks().forEach((track) => track.stop())
    testStream = null
    void testContext?.close().catch(() => undefined)
    testContext = null
    isTestingMicrophone.value = false
    level.value = 0
}

async function startMicrophoneTest() {
    stopMicrophoneTest()
    problem.value = null
    try {
        testStream = await navigator.mediaDevices.getUserMedia({ audio: microphoneOptions() })
    } catch {
        problem.value = t("The microphone could not be used. Check it is connected and that Windows lets Verba use it.")
        return
    }
    testContext = new AudioContext()
    const analyser = testContext.createAnalyser()
    analyser.fftSize = 512
    testContext.createMediaStreamSource(testStream).connect(analyser)
    const samples = new Uint8Array(analyser.fftSize)
    isTestingMicrophone.value = true
    const measure = () => {
        analyser.getByteTimeDomainData(samples)
        let peak = 0
        for (const sample of samples) {
            peak = Math.max(peak, Math.abs(sample - 128))
        }
        level.value = Math.min(1, (peak / 128) * 2.2)
        frame = requestAnimationFrame(measure)
    }
    measure()
}

const toggleMicrophoneTest = () => (isTestingMicrophone.value ? stopMicrophoneTest() : void startMicrophoneTest())

watch(() => [devicePreferences.microphoneId, devicePreferences.noiseSuppression, devicePreferences.echoCancellation, devicePreferences.autoGainControl], () => {
    if (isTestingMicrophone.value) {
        void startMicrophoneTest()
    }
})

onMounted(async () => {
    navigator.mediaDevices?.addEventListener("devicechange", readDevices)
    await readDevices()
    await askOnceForNames()
})

onBeforeUnmount(() => {
    navigator.mediaDevices?.removeEventListener("devicechange", readDevices)
    stopMicrophoneTest()
})
</script>

<template>
    <div class="audio-devices">
        <h3>{{ t("Sound and devices") }}</h3>
        <div class="device-row">
            <span class="device-label">{{ t("Microphone") }}</span>
            <SelectMenu v-model="devicePreferences.microphoneId" :label="t('Microphone')" :options="microphones" />
            <button type="button" class="button" :class="{ primary: isTestingMicrophone }" @click="toggleMicrophoneTest"><Icon :icon="faMicrophone" /> {{ isTestingMicrophone ? t("Stop test") : t("Test microphone") }}</button>
        </div>
        <div v-if="isTestingMicrophone" class="meter" role="meter" :aria-label="t('Microphone level')" :aria-valuenow="Math.round(level * 100)" aria-valuemin="0" aria-valuemax="100">
            <span :style="{ width: `${Math.round(level * 100)}%` }" />
        </div>
        <p v-if="isTestingMicrophone" class="hint">{{ t("Say something. The bar moves when Verba hears you.") }}</p>
        <div class="device-row">
            <span class="device-label">{{ t("Speaker") }}</span>
            <SelectMenu v-model="devicePreferences.speakerId" :label="t('Speaker')" :options="speakers" />
            <button type="button" class="button" @click="playSpeakerTest"><Icon :icon="faPlay" /> {{ t("Play test sound") }}</button>
        </div>
        <label class="toggle"><input v-model="devicePreferences.noiseSuppression" type="checkbox"> {{ t("Noise suppression: less keyboard, fan and room noise") }}</label>
        <label class="toggle"><input v-model="devicePreferences.echoCancellation" type="checkbox"> {{ t("Echo cancellation: keeps your speakers out of your microphone") }}</label>
        <label class="toggle"><input v-model="devicePreferences.autoGainControl" type="checkbox"> {{ t("Automatic volume: keeps your voice at an even level") }}</label>
        <p class="hint">{{ t("Calls, ringing and pop-up sounds use these. Change them during a call and the call switches over.") }}</p>
        <p v-if="problem" class="problem">{{ problem }}</p>
    </div>
</template>

<style scoped>
.audio-devices {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 10px;
    padding-top: 16px;
    border-top: 1px solid var(--chat-line);
}

h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
}

.device-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.device-label {
    width: 110px;
    font-size: 14px;
    color: var(--chat-text);
}

.device-row .button {
    gap: 6px;
}

.meter {
    height: 8px;
    max-width: 420px;
    border-radius: 999px;
    background: var(--surface-soft);
    overflow: hidden;
}

.meter span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: #22c55e;
    transition: width 0.08s linear;
}

.toggle {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 28px;
    font-size: 14px;
    cursor: pointer;
}

.toggle input {
    width: 16px;
    height: 16px;
    margin: 0;
    padding: 0;
    flex: none;
    accent-color: var(--desk-accent);
    cursor: pointer;
}

.hint {
    margin: 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.problem {
    margin: 0;
    font-size: 13px;
    color: #dc2626;
}
</style>
