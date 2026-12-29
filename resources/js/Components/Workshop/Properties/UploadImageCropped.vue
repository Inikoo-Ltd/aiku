<script setup lang="ts">
import { ref, computed, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import GalleryDialog from "@/Components/Utils/GalleryManagement/GalleryDialog.vue"
import Image from "@common/Components/Image.vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faImage, faPhotoVideo, faTrashAlt } from "@fal"
import { routeType } from "@/types/route"
import ImageUploadRecommendationHint from "@/Components/Workshop/ImageUploadRecommendationHint.vue"
import type { ImageUploadRecommendation } from "@/Composables/imageUploadRecommendations"
import { cloneDeep } from "lodash-es"
import Dialog from "@/Components/Utils/Dialog.vue"
import { Cropper } from "vue-advanced-cropper"
import "vue-advanced-cropper/dist/style.css"

library.add(faImage, faPhotoVideo, faTrashAlt)

const props = withDefaults(
    defineProps<{
        modelValue: any
        uploadRoutes: routeType
        description?: string
        stencilProps?: Record<string, any>
        recommendation?: ImageUploadRecommendation | null
    }>(),
    {
        stencilProps: () => ({
            aspectRatio: 1,
            movable: true,
            scalable: true,
            resizable: true,
        }),
    }
)

const emits = defineEmits<{
    (e: "update:modelValue", value: any): void
    (e: "onUpload", value: File[]): void
    (e: "autoSave"): void
}>()

const isOpenGalleryImages = ref(false)
const isDragging = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const currentFile = ref<File | null>(null)
const currentFileUrl = ref<string | null>(null)
const cropperVisible = ref(false)
const cropperRef = ref<any>(null)
const isLoadingSubmit = ref(false)
const uploadError = ref<string | null>(null)

const uploadErrorMessage = (error: any, fallback: string): string => {
    const errors = error?.response?.data?.errors
    const firstFieldError = errors ? Object.values(errors).flat()[0] : null
    return (firstFieldError as string) || error?.response?.data?.message || fallback
}

// --- Aspect Ratio Control ---
const aspectRatios = computed(() => {
    const ratio = props.stencilProps?.aspectRatio
    return Array.isArray(ratio) ? ratio : [ratio]
})
const selectedRatio = ref(aspectRatios.value[0])

// update selected ratio if prop changes
watch(aspectRatios, (newRatios) => {
    if (!newRatios.includes(selectedRatio.value)) {
        selectedRatio.value = newRatios[0]
    }
})

// --- Drag & Drop ---
const dragOver = (e: DragEvent) => { e.preventDefault(); isDragging.value = true }
const dragLeave = () => (isDragging.value = false)
const drop = (e: DragEvent) => {
    e.preventDefault()
    if (e.dataTransfer?.files?.[0]) startCrop(e.dataTransfer.files[0])
    isDragging.value = false
}

// --- File Picker ---
const onFileChange = (event: Event) => {
    const target = event.target as HTMLInputElement
    if (target.files?.[0]) startCrop(target.files[0])
    target.value = ""
}

// --- Start Crop ---
const startCrop = (file: File) => {
    uploadError.value = null
    if (file.type === "image/gif") {
        uploadGifDirectly(file)
        return
    }

    // --- normal crop flow ---
    if (currentFileUrl.value) URL.revokeObjectURL(currentFileUrl.value)
    currentFile.value = file
    currentFileUrl.value = URL.createObjectURL(file)
    cropperVisible.value = true
}

const uploadGifDirectly = async (file: File) => {
    try {
        isLoadingSubmit.value = true

        const formData = new FormData()
        formData.append("images[0]", file, file.name)

        const response = await axios.post(
            route(props.uploadRoutes.name, props.uploadRoutes.parameters),
            formData,
            { headers: { "Content-Type": "multipart/form-data" } }
        )

        emits("update:modelValue", cloneDeep(response.data.data[0].source))
    } catch (error) {
        uploadError.value = uploadErrorMessage(error, ctrans("Error while uploading GIF"))
    } finally {
        isLoadingSubmit.value = false
    }
}


// --- Confirm Crop ---
const confirmCrop = async () => {
    if (!cropperRef.value || !currentFile.value) return
    try {
        isLoadingSubmit.value = true
        const { canvas } = cropperRef.value.getResult()
        if (!canvas) return

        const fileType = currentFile.value.type === "image/png" ? "image/png" : "image/jpeg"
        const fileExtension = fileType === "image/png" ? "png" : "jpg"
        const blob: Blob = await new Promise(resolve => canvas.toBlob(resolve, fileType, 0.9))

        const formData = new FormData()
        formData.append("images[0]", blob, currentFile.value.name.replace(/\.[^/.]+$/, `.${fileExtension}`))

        const response = await axios.post(
            route(props.uploadRoutes.name, props.uploadRoutes.parameters),
            formData,
            { headers: { "Content-Type": "multipart/form-data" } }
        )

        emits("update:modelValue", cloneDeep(response.data.data[0].source))
    } catch (error) {
        uploadError.value = uploadErrorMessage(error, ctrans("Error while uploading image"))
    } finally {
        isLoadingSubmit.value = false
        cropperVisible.value = false
        currentFile.value = null
        if (currentFileUrl.value) {
            URL.revokeObjectURL(currentFileUrl.value)
            currentFileUrl.value = null
        }
    }
}

const cancelCrop = () => {
    cropperVisible.value = false
    currentFile.value = null
    if (currentFileUrl.value) {
        URL.revokeObjectURL(currentFileUrl.value)
        currentFileUrl.value = null
    }
}

const onPickImage = (selectedImages: any[]) => {
    isOpenGalleryImages.value = false
    uploadError.value = null
    emits("update:modelValue", cloneDeep(selectedImages[0].source))
    emits("autoSave")
}

const deleteImage = () => {
    uploadError.value = null
    emits("update:modelValue", null)
}

const knownRatios: Record<number, string> = {
  1: "1:1",
  [4 / 3]: "4:3",
  [3 / 4]: "3:4",
  [16 / 9]: "16:9",
  [9 / 16]: "9:16",
  [5 / 4]: "5:4",
  [4 / 5]: "4:5",
}

const formatRatioLabel = (ratio: number | null) => {
  if (ratio === null) return "Custom"
  const closest = Object.keys(knownRatios)
    .map(Number)
    .reduce((prev, curr) =>
      Math.abs(curr - ratio) < Math.abs(prev - ratio) ? curr : prev
    )
  if (Math.abs(closest - ratio) < 0.01) {
    return knownRatios[closest]
  }
  return `${Math.round(ratio * 100) / 100}:1`
}

</script>


<template>
    <!-- Drag & Drop Area -->
    <div @dragover="dragOver" @dragleave="dragLeave" @drop="drop"
        class="group hover:bg-gray-100 relative border border-gray-400 border-dashed overflow-hidden rounded-md text-center cursor-pointer"
        @click="() => fileInput?.click()">
        <input type="file" accept="image/*" ref="fileInput" class="hidden" @change="onFileChange" />

        <div v-if="!modelValue" class="text-sm py-3">
            <p>{{ ctrans("Drag Images Here.") }}</p>
            <p class="text-xs">{{ ctrans("PNG, JPG, GIF up to 50MB") }}</p>
        </div>

        <div v-else class="h-32 relative flex justify-center items-center">
            <Image :src="modelValue" class="w-auto h-fit" />
            <div
                class="absolute hover:bg-black/60 z-10 inset-0 flex items-center justify-center text-white text-sm opacity-0 group-hover:opacity-100">
                {{ ctrans("Upload image") }}
            </div>
        </div>
    </div>

    <p class="mt-1 text-xs text-gray-500">{{ ctrans("Animated GIF up to 300 KB") }}</p>
    <p v-if="isLoadingSubmit && !cropperVisible" class="mt-1 text-xs text-gray-500">{{ ctrans("Uploading...") }}</p>
    <p v-if="uploadError" class="mt-1 text-xs text-red-600">{{ uploadError }}</p>

    <ImageUploadRecommendationHint :recommendation="recommendation" :aspectRatio="aspectRatios[0]" />

    <!-- Buttons -->
    <div class="flex justify-between gap-2 mt-2">
        <Button id="gallery" style="tertiary" icon="fal fa-photo-video" :label="ctrans('Open gallery')" size="xs"
            @click="(event) => { event.stopPropagation(); isOpenGalleryImages = true }" />
        <Button v-if="modelValue" type="negative" icon="far fa-trash-alt" size="xs"
            @click="(event) => { event.stopPropagation(); deleteImage() }" />
    </div>

    <!-- Gallery Dialog -->
    <GalleryDialog v-model:visible="isOpenGalleryImages" :maxSelected="1" :tabs="['images_uploaded', 'stock_images']"
        @submitSelectedImages="onPickImage" />

    <!-- Cropper Dialog -->
    <Dialog v-model:visible="cropperVisible" modal header="Crop Image" :style="{ width: '75%' }" closable>
        <div v-if="currentFileUrl" class="p-4 space-y-3">
            <!-- Aspect Ratio Options -->
            <div v-if="aspectRatios.length > 1" class="flex gap-2 justify-center mb-2">
                <Button v-for="ratio in aspectRatios" :key="ratio + selectedRatio" :label="formatRatioLabel(ratio)"
                    :type="selectedRatio === ratio ? 'primary' : 'tertiary'" size="xs"
                    @click="selectedRatio = ratio" />
            </div>

            <!-- Cropper -->
            <Cropper :src="currentFileUrl" ref="cropperRef"
                :stencil-props="{ ...stencilProps, aspectRatio: selectedRatio }"
                class="rounded-xl border border-gray-300 overflow-hidden w-full max-w-2xl h-[400px] mx-auto" />

            <ImageUploadRecommendationHint :recommendation="recommendation" :aspectRatio="selectedRatio" class="max-w-2xl mx-auto" />

            <div class="flex justify-center gap-2 mt-3">
                <Button :label="ctrans('Cancel')" type="negative" @click="cancelCrop" />
                <Button @click="confirmCrop" :disabled="isLoadingSubmit" :loading="isLoadingSubmit"
                    :label="isLoadingSubmit ? ctrans('Uploading...') : ctrans('Confirm & Upload')" />
            </div>
        </div>
    </Dialog>
</template>