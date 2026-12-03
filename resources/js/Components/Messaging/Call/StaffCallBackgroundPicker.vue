<script setup lang="ts">
import { ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBan, faTint, faUpload, faTimes } from "@fal"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { CALL_BACKGROUND_PRESETS, callBackground, forgetUploadedBackground, keepUploadedBackground, presetGradient, type CallBackgroundChoice } from "@/Components/Messaging/Call/staffCallBackground"

library.add(faBan, faTint, faUpload, faTimes)

const props = defineProps<{
    dark?: boolean
}>()

const emit = defineEmits<{
    choose: [choice: CallBackgroundChoice]
}>()

const fileInput = ref<HTMLInputElement | null>(null)
const uploadError = ref<string | null>(null)
const isUploading = ref(false)

const isChosen = (choice: CallBackgroundChoice) => {
    const current = callBackground.choice
    return current.mode === choice.mode && (choice.mode !== "preset" || (current.mode === "preset" && current.preset === choice.preset))
}

const tileClass = (chosen: boolean) => [
    "relative flex aspect-video items-center justify-center overflow-hidden rounded border text-base outline-none transition focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] disabled:opacity-50",
    props.dark ? "border-white/20 text-gray-200 hover:bg-white/10" : "border-gray-300 text-gray-600 hover:bg-gray-50",
    chosen && "ring-2 ring-[var(--app-accent)] ring-offset-1",
    props.dark && chosen && "ring-offset-gray-800",
]

const pickFile = () => {
    uploadError.value = null
    fileInput.value?.click()
}

const takeFile = async (event: Event) => {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) return
    if (!file.type.startsWith("image/")) {
        uploadError.value = ctrans("Choose a picture (JPG, PNG or WebP).")
        return
    }
    isUploading.value = true
    try {
        await keepUploadedBackground(file)
        emit("choose", { mode: "upload" })
    } catch {
        uploadError.value = ctrans("Could not read that picture.")
    } finally {
        isUploading.value = false
    }
}

const removeUploaded = async () => {
    await forgetUploadedBackground()
    if (callBackground.choice.mode === "upload") emit("choose", { mode: "none" })
}
</script>

<template>
    <div class="flex flex-col gap-1" role="radiogroup" :aria-label="ctrans('Background')">
        <div class="grid grid-cols-4 gap-1.5">
            <button type="button" role="radio" :aria-checked="isChosen({ mode: 'none' })" :class="tileClass(isChosen({ mode: 'none' }))" :disabled="callBackground.isApplying" v-tooltip="ctrans('No background effect')" :aria-label="ctrans('No background effect')" @click="emit('choose', { mode: 'none' })">
                <FontAwesomeIcon icon="fal fa-ban" fixed-width aria-hidden="true" />
            </button>
            <button type="button" role="radio" :aria-checked="isChosen({ mode: 'blur' })" :class="tileClass(isChosen({ mode: 'blur' }))" :disabled="callBackground.isApplying" v-tooltip="ctrans('Blur background')" :aria-label="ctrans('Blur background')" @click="emit('choose', { mode: 'blur' })">
                <FontAwesomeIcon icon="fal fa-tint" fixed-width aria-hidden="true" />
            </button>
            <button
                v-for="preset in CALL_BACKGROUND_PRESETS"
                :key="preset.id"
                type="button"
                role="radio"
                :aria-checked="isChosen({ mode: 'preset', preset: preset.id })"
                :class="tileClass(isChosen({ mode: 'preset', preset: preset.id }))"
                :style="{ backgroundImage: presetGradient(preset) }"
                :disabled="callBackground.isApplying"
                v-tooltip="ctrans(preset.label)"
                :aria-label="ctrans(preset.label)"
                @click="emit('choose', { mode: 'preset', preset: preset.id })" />
            <div v-if="callBackground.uploadedUrl" class="relative">
                <button type="button" role="radio" :aria-checked="isChosen({ mode: 'upload' })" :class="tileClass(isChosen({ mode: 'upload' }))" class="w-full bg-cover bg-center" :style="{ backgroundImage: `url(${callBackground.uploadedUrl})` }" :disabled="callBackground.isApplying" v-tooltip="ctrans('Your picture')" :aria-label="ctrans('Your picture')" @click="emit('choose', { mode: 'upload' })" />
                <button type="button" class="absolute -right-1 -top-1 flex h-5 w-5 items-center justify-center rounded-full bg-gray-900/80 text-[10px] text-white hover:bg-red-600" :aria-label="ctrans('Remove your picture')" v-tooltip="ctrans('Remove your picture')" @click="removeUploaded">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                </button>
            </div>
            <button type="button" :class="tileClass(false)" :disabled="isUploading || callBackground.isApplying" v-tooltip="callBackground.uploadedUrl ? ctrans('Replace your picture') : ctrans('Upload a picture')" :aria-label="callBackground.uploadedUrl ? ctrans('Replace your picture') : ctrans('Upload a picture')" @click="pickFile">
                <LoadingIcon v-if="isUploading" />
                <FontAwesomeIcon v-else icon="fal fa-upload" fixed-width aria-hidden="true" />
            </button>
        </div>
        <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="takeFile" />
        <span v-if="callBackground.isApplying" class="flex items-center gap-1 text-xs" :class="dark ? 'text-gray-400' : 'text-gray-500'"><LoadingIcon />{{ ctrans("Applying background…") }}</span>
        <span v-else-if="uploadError" class="text-xs text-red-500">{{ uploadError }}</span>
        <span v-else-if="callBackground.uploadedUrl" class="text-xs text-gray-400">{{ ctrans("Your picture stays on this device.") }}</span>
    </div>
</template>
