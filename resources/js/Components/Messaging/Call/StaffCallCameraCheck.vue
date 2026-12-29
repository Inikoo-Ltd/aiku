<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faVideo, faVideoSlash, faTimes } from "@fal"
import type { LocalVideoTrack } from "livekit-client"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import StaffCallBackgroundPicker from "@/Components/Messaging/Call/StaffCallBackgroundPicker.vue"
import { applyCallBackground, callBackground, checkCallBackgroundSupport, chooseCallBackground, loadUploadedBackground, type CallBackgroundChoice } from "@/Components/Messaging/Call/staffCallBackground"
import { ctrans } from "@/Composables/useTrans"
import { useStaffCalls } from "@/Stores/staff-calls"

library.add(faVideo, faVideoSlash, faTimes)

const store = useStaffCalls()
const preview = ref<HTMLVideoElement | null>(null)
const track = shallowRef<LocalVideoTrack | null>(null)
const cameraState = ref<"starting" | "on" | "blocked" | "missing" | "failed">("starting")
const backgroundFailed = ref(false)
let openedFor: object | null = null

const visible = computed({
    get: () => !!store.cameraCheck,
    set: (shown: boolean) => {
        if (!shown) store.cameraCheck?.choose(null)
    },
})

const cameraMessage = computed(() => ({
    starting: null,
    on: null,
    blocked: ctrans("The browser blocked the camera. Allow it from the icon in the address bar, or join without camera."),
    missing: ctrans("No camera was found. You can still join without camera."),
    failed: ctrans("Could not start the camera. It may be in use by another program."),
})[cameraState.value])

const stopPreview = () => {
    const stopping = track.value
    track.value = null
    stopping?.stopProcessor().catch(() => null).finally(() => stopping.stop())
}

const showBackground = async () => {
    if (!track.value) return
    backgroundFailed.value = false
    try {
        await applyCallBackground(track.value)
    } catch {
        backgroundFailed.value = true
    }
}

const startPreview = async (request: object) => {
    cameraState.value = "starting"
    backgroundFailed.value = false
    checkCallBackgroundSupport()
    loadUploadedBackground()
    try {
        const livekit = await import("livekit-client")
        const started = await livekit.createLocalVideoTrack({ resolution: livekit.VideoPresets.h720.resolution })
        if (openedFor !== request) {
            started.stop()
            return
        }
        track.value = started
        cameraState.value = "on"
        if (preview.value) started.attach(preview.value)
        await showBackground()
    } catch (error) {
        const name = (error as DOMException)?.name
        cameraState.value = name === "NotAllowedError" ? "blocked" : name === "NotFoundError" ? "missing" : "failed"
    }
}

watch(() => store.cameraCheck, (request) => {
    stopPreview()
    openedFor = request
    if (request) startPreview(request)
})

watch(preview, (element) => {
    if (element && track.value) track.value.attach(element)
})

const chooseBackground = async (choice: CallBackgroundChoice) => {
    chooseCallBackground(choice)
    await showBackground()
}

const join = (withCamera: boolean) => {
    stopPreview()
    store.cameraCheck?.choose(withCamera)
}

onMounted(() => store.cameraCheckViews++)

onBeforeUnmount(() => {
    store.cameraCheckViews--
    stopPreview()
    store.cameraCheck?.choose(null)
})
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="store.cameraCheck?.title" :style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="flex flex-col gap-3 text-sm">
            <div class="relative flex aspect-video items-center justify-center overflow-hidden rounded bg-gray-900 text-gray-300">
                <video v-show="cameraState === 'on'" ref="preview" class="h-full w-full -scale-x-100 object-cover" autoplay muted playsinline :aria-label="ctrans('Your camera')" />
                <div v-if="cameraState === 'starting'" class="flex items-center gap-2"><LoadingIcon />{{ ctrans("Starting your camera…") }}</div>
                <div v-else-if="cameraState !== 'on'" class="flex flex-col items-center gap-2 px-6 text-center">
                    <FontAwesomeIcon icon="fal fa-video-slash" class="text-2xl" fixed-width aria-hidden="true" />
                    <span>{{ cameraMessage }}</span>
                </div>
                <div v-if="cameraState === 'on' && callBackground.isApplying" class="absolute inset-x-0 bottom-0 flex items-center gap-2 bg-gray-900/70 px-3 py-1.5 text-xs text-white"><LoadingIcon />{{ ctrans("Applying background…") }}</div>
            </div>

            <p v-if="backgroundFailed" class="text-xs text-red-600">{{ ctrans("Your background could not be applied. Choose No background effect, or join without camera.") }}</p>

            <div v-if="callBackground.isSupported" class="flex flex-col gap-1">
                <span class="text-xs text-gray-500">{{ ctrans("Background") }}</span>
                <StaffCallBackgroundPicker @choose="chooseBackground" />
            </div>
        </div>

        <template #footer>
            <div class="flex w-full flex-wrap gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" class="shrink-0" v-if="!store.cameraCheck?.isInCall" :label="ctrans('Join without camera')" @click="join(false)">
                    <template #icon><FontAwesomeIcon icon="fal fa-video-slash" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="store.cameraCheck?.isInCall ? ctrans('Turn camera on') : ctrans('Join with camera')" :disabled="cameraState !== 'on' || backgroundFailed || callBackground.isApplying" @click="join(true)">
                    <template #icon><FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
