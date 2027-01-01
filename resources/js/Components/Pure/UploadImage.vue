<script setup lang="ts">
import { ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import GalleryDialog from "@/Components/Utils/GalleryManagement/GalleryDialog.vue"
import Image from "@common/Components/Image.vue"
import { uploadErrorMessage } from "@/Composables/uploadErrorMessage"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faImage, faPhotoVideo, faTrashAlt } from "@fal"
import { routeType } from "@/types/route"
import { cloneDeep } from "lodash-es"
import { router } from "@inertiajs/vue3"
import ImageUploadRecommendationHint from "@/Components/Workshop/ImageUploadRecommendationHint.vue"
import type { ImageUploadRecommendation } from "@/Composables/imageUploadRecommendations"

library.add(faImage, faPhotoVideo, faTrashAlt)

const props = defineProps<{ modelValue: any; uploadRoutes: routeType; description?: string, content?: any, altKey?: string | string[], recommendation?: ImageUploadRecommendation | null }>()
const emits = defineEmits<{
    (e: "update:modelValue", value: any, path?: string | string[]): void
    (e: "onUpload", value: Files[]): void
    (e: "autoSave"): void
}>()

const deriveAltFromFileName = (fileName?: string): string => {
    if (!fileName) return ""
    return fileName.replace(/\.[^/.]+$/, "").replace(/[-_]+/g, " ").trim()
}


const isOpenGalleryImages = ref(false)
const isDragging = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const addedFiles = ref<File[]>([])
const uploadError = ref<string | null>(null)

const setAlt = async (imageFile) => {
    const payload = new FormData();
    payload.append('image', imageFile);
    payload.append('prompt', 'alt');

    try {
        const response = await axios.post(route("grp.ask-bot.vision.index"), payload, {
            headers: {
                'Content-Type': 'multipart/form-data',
            },
        });

    } catch (error) {
        console.error("Alt text request failed:", error);
    }
};


const handleUpload = async () => {
    uploadError.value = null
    try {
        const formData = new FormData()
        addedFiles.value.forEach((file, index) => {
            formData.append(`images[${index}]`, file)
        })

        const response = await axios.post(route(props.uploadRoutes.name, props.uploadRoutes.parameters), formData, {
            headers: { "Content-Type": "multipart/form-data" },
        })
        const uploaded = response.data.data[0]
        const updatedModelValue = { ...props.modelValue, ...cloneDeep(uploaded.source) }
        emits("update:modelValue", updatedModelValue)
        if (props.altKey) {
            const altValue = uploaded?.alt || deriveAltFromFileName(addedFiles.value[0]?.name)            
            emits("update:modelValue", altValue, props.altKey)
        }

        emits("autoSave")
        if (addedFiles.value.length > 0) {
            setAlt(addedFiles.value[0]);
        }
        addedFiles.value = []
    } catch (error) {
        uploadError.value = uploadErrorMessage(error, ctrans("Error while uploading data"))
    }
}

const onFileChange = (event: Event) => {
    const target = event.target as HTMLInputElement
    if (target.files) {
        addedFiles.value = Array.from(target.files)
        target.value = ""
        handleUpload()
    }
}

const dragOver = (event: DragEvent) => {
    event.preventDefault()
    isDragging.value = true
}

const dragLeave = () => {
    isDragging.value = false
}

const drop = (event: DragEvent) => {
    event.preventDefault()
    if (event.dataTransfer?.files) {
        addedFiles.value = Array.from(event.dataTransfer.files)
        handleUpload()
    }
    isDragging.value = false
}

const onPickImage = (selectedImages: any[]) => {
    isOpenGalleryImages.value = false
    const picked = selectedImages[0]
    emits("update:modelValue", cloneDeep(picked.source))

    if (props.altKey) {        
        emits("update:modelValue", picked?.alt || picked?.name, props.altKey)
    }

    emits("autoSave")
}

const deleteImage = () => {
    emits("update:modelValue", null)
}
</script>

<template>
    <div @dragover="dragOver" @dragleave="dragLeave" @drop="drop"
        class="group hover:bg-gray-100 relative border border-gray-400 border-dashed overflow-hidden rounded-md text-center cursor-pointer"
        @click="() => fileInput?.click()">
        <input type="file" accept="image/*" multiple ref="fileInput" class="hidden" @change="onFileChange" />

        <div v-if="!modelValue" class="text-sm">
            <div class="py-3">
                <p>{{ ctrans("Drag Images Here.") }}</p>
                <p class="text-xs">{{ ctrans("PNG, JPG, GIF up to 10MB") }}</p>
            </div>
        </div>

        <div v-else class="h-32 relative flex justify-center items-center">
            <Image :src="modelValue" class="w-auto h-fit" />
            <div class="absolute hover:bg-black/60 z-10 inset-0 flex items-center justify-center text-white text-sm opacity-0 group-hover:opacity-100">
                {{ ctrans("Upload image") }}
            </div>
        </div>
    </div>

    <p v-if="uploadError" role="alert" class="mt-1 text-xs text-red-600">{{ uploadError }}</p>

    <ImageUploadRecommendationHint :recommendation="recommendation" />

    <div class="flex justify-between gap-2 mt-2">
        <Button id="gallery" :style="`tertiary`" :icon="'fal fa-photo-video'" :label="ctrans('Open gallery')" size="xs"
            @click="(event) => { event.stopPropagation(); isOpenGalleryImages = true }" />

        <Button
            v-if="modelValue"
            id="gallery"
            type="negative"
            icon="far fa-trash-alt"
            size="xs"
            class="relative hover:text-gray-700"
            @click="(event) => { event.stopPropagation(); deleteImage() }" />
    </div>

    <GalleryDialog v-model:visible="isOpenGalleryImages" :maxSelected="1" :tabs="['images_uploaded', 'stock_images']"
        @submitSelectedImages="onPickImage" />
</template>

<style scoped></style>
