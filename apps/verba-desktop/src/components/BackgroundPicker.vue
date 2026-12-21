<script setup lang="ts">
import { onMounted, ref } from "vue"
import { t } from "../i18n"
import { faBan, faTimes, faTint, faUpload } from "../icons"
import { CALL_BACKGROUND_PRESETS, callBackground, forgetUploadedBackground, isChosenBackground, keepUploadedBackground, loadUploadedBackground, presetGradient, type CallBackgroundChoice } from "../state/callBackground"
import Icon from "./Icon.vue"

const emit = defineEmits<{ choose: [choice: CallBackgroundChoice] }>()

const fileInput = ref<HTMLInputElement | null>(null)
const problem = ref<string | null>(null)
const isUploading = ref(false)

async function takeFile(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) {
        return
    }
    problem.value = null
    if (!file.type.startsWith("image/")) {
        problem.value = t("Choose a picture (JPG, PNG or WebP).")
        return
    }
    isUploading.value = true
    try {
        await keepUploadedBackground(file)
        emit("choose", { mode: "upload" })
    } catch {
        problem.value = t("Could not read that picture.")
    } finally {
        isUploading.value = false
    }
}

async function removeUploaded() {
    const wasChosen = isChosenBackground({ mode: "upload" })
    await forgetUploadedBackground()
    if (wasChosen) {
        emit("choose", { mode: "none" })
    }
}

onMounted(loadUploadedBackground)
</script>

<template>
    <div class="backgrounds" role="radiogroup" :aria-label="t('Background')">
        <div class="tiles">
            <button type="button" role="radio" class="tile" :class="{ chosen: isChosenBackground({ mode: 'none' }) }" :aria-checked="isChosenBackground({ mode: 'none' })" :disabled="callBackground.isApplying" :title="t('No background effect')" :aria-label="t('No background effect')" @click="emit('choose', { mode: 'none' })"><Icon :icon="faBan" /></button>
            <button type="button" role="radio" class="tile" :class="{ chosen: isChosenBackground({ mode: 'blur' }) }" :aria-checked="isChosenBackground({ mode: 'blur' })" :disabled="callBackground.isApplying" :title="t('Blur background')" :aria-label="t('Blur background')" @click="emit('choose', { mode: 'blur' })"><Icon :icon="faTint" /></button>
            <button v-for="preset in CALL_BACKGROUND_PRESETS" :key="preset.id" type="button" role="radio" class="tile" :class="{ chosen: isChosenBackground({ mode: 'preset', preset: preset.id }) }" :aria-checked="isChosenBackground({ mode: 'preset', preset: preset.id })" :style="{ backgroundImage: presetGradient(preset) }" :disabled="callBackground.isApplying" :title="t(preset.label)" :aria-label="t(preset.label)" @click="emit('choose', { mode: 'preset', preset: preset.id })" />
            <span v-if="callBackground.uploadedUrl" class="own">
                <button type="button" role="radio" class="tile" :class="{ chosen: isChosenBackground({ mode: 'upload' }) }" :aria-checked="isChosenBackground({ mode: 'upload' })" :style="{ backgroundImage: `url(${callBackground.uploadedUrl})` }" :disabled="callBackground.isApplying" :title="t('Your picture')" :aria-label="t('Your picture')" @click="emit('choose', { mode: 'upload' })" />
                <button type="button" class="remove" :title="t('Remove your picture')" :aria-label="t('Remove your picture')" @click="removeUploaded"><Icon :icon="faTimes" /></button>
            </span>
            <button type="button" class="tile" :disabled="isUploading || callBackground.isApplying" :title="callBackground.uploadedUrl ? t('Replace your picture') : t('Upload a picture')" :aria-label="callBackground.uploadedUrl ? t('Replace your picture') : t('Upload a picture')" @click="fileInput?.click()"><Icon :icon="faUpload" /></button>
        </div>
        <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" hidden @change="takeFile">
        <span v-if="callBackground.isApplying" class="line" role="status">{{ t("Applying background…") }}</span>
        <span v-else-if="problem" class="line failed">{{ problem }}</span>
        <span v-else-if="callBackground.uploadedUrl" class="line">{{ t("Your picture stays on this device.") }}</span>
    </div>
</template>

<style scoped>
.backgrounds {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.tiles {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 6px;
}

.tile {
    display: grid;
    place-items: center;
    width: 100%;
    aspect-ratio: 16 / 9;
    padding: 0;
    border: 1px solid var(--chat-line-strong);
    border-radius: 6px;
    background-color: transparent;
    background-position: center;
    background-size: cover;
    color: inherit;
}

.tile.chosen {
    outline: 2px solid var(--desk-accent);
    outline-offset: 1px;
}

.tile:disabled {
    opacity: 0.5;
}

.own {
    position: relative;
}

.remove {
    position: absolute;
    top: -5px;
    right: -5px;
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: rgba(17, 12, 34, 0.85);
    color: #ffffff;
    font-size: 10px;
}

.line {
    font-size: 12px;
    opacity: 0.75;
}

.failed {
    color: #e01e5a;
    opacity: 1;
}
</style>
