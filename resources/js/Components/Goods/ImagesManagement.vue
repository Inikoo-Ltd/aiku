<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { useUploadLimits } from "@/Composables/useUploadLimits"
import { notify } from "@kyvg/vue3-notification"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faImage, faMusic, faPencil, faPhotoVideo, faUnlink, faUpload, faVideo, faInfoCircle, faTimes, faCheck } from "@fal"
import AudioWaveform from "@/Components/Pure/AudioWaveform.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import GalleryDialog from "@/Components/Utils/GalleryManagement/GalleryDialog.vue"
import Image from "@common/Components/Image.vue"
import axios from "axios"
import Dialog from "primevue/dialog"
import InputText from "primevue/inputtext"
import ProgressBar from "primevue/progressbar"
import HostedOrEmbedVideo from "@/Components/Video/HostedOrEmbedVideo.vue"
import HostedVideoChooser from "@/Components/Video/HostedVideoChooser.vue"
import Tag from "@/Components/Tag.vue"
import { capitalize } from "lodash-es"
import { resolveImageDropAction, type DraggedImage } from "@/Composables/useImageDropAction"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
// Types
import { Image as ImageTS } from "@/types/Image"
import { routeType } from "@/types/route"
import { faStarChristmas } from "@fas"

const props = defineProps<{
    data: {
        editable?: boolean
        video_editable?: boolean
        can_edit?: boolean
        id: {}
        images: any[]
        bucket_images?: boolean
        images_update_route: routeType
        upload_images_route: routeType
        attach_images_route?: routeType
        upload_audio_route?: routeType
        delete_images_route: routeType
        update_image_alt_route?: routeType
        images_category_box: {
            label: string
            type: string
            column_in_db: string
            url?: string
            images?: ImageTS
            audio?: { url: string, name: string } | null
            information?: string
            id?: number
        }[]
    }
}>()



// State
const canEdit = props?.data?.can_edit ?? true
const followsSource = !(props?.data?.editable ?? true)
const editable = ref(canEdit && !followsSource)
const video_editable = ref(canEdit && (props?.data?.video_editable ?? true))
const selectedDragImage = ref<DraggedImage | null>(null)
const selectedImageToPlace = ref<DraggedImage | null>(null)
const loadingSubmit = ref<null | number | string>(null)
const isModalEditVideo = ref(false)
const selectedVideoToUpdate = ref<any>(null)
const videoFileInput = ref<HTMLInputElement | null>(null)
const videoUploadProgress = ref<number | null>(null)
const videoError = ref<string | null>(null)
const convertingVideoColumn = ref<string | null>(null)
const readyVideoColumn = ref<string | null>(null)
const isVideoConversionSlow = ref(false)
const isVideoConverting = computed(() => convertingVideoColumn.value !== null && convertingVideoColumn.value === selectedVideoToUpdate.value?.column_in_db)
const isVideoReady = computed(() => readyVideoColumn.value !== null && readyVideoColumn.value === selectedVideoToUpdate.value?.column_in_db)
const activeCategory = ref<string | null>(null)
const isDragOver = ref(false)
const isModalEditAlt = ref(false)
const selectedImageToEditAlt = ref<any>(null)
const altInput = ref<string>("")
const isModalGallery = ref(false)


/* ---------------------------
   Helpers
---------------------------- */
function notifySuccess(msg: string) {
    notify({ title: ctrans("Success"), text: msg, type: "success" })
}

function notifyError(msg: string) {
    notify({ title: ctrans("Error"), text: msg, type: "error" })
}

/* ---------------------------
   Image & Video Handlers
---------------------------- */
function onSubmitImage(payload: any, categoryBox: any) {
    router[props.data.images_update_route.method || "patch"](
        route(props.data.images_update_route.name, props.data.images_update_route.parameters),
        payload,
        {
            preserveScroll: true,
            preserveState: true,
            only: ["images_category_box"],
            onStart: () => (
                loadingSubmit.value = categoryBox.column_in_db
            ),
            onSuccess: () => {
                router.reload({ only: ["images"] })
                notifySuccess(
                    ctrans("Successfully set image for :category", { category: categoryBox.label })
                )
            },
            onError: (e) => {
                console.error(e)
                notifyError(ctrans("Failed to set image"))
            },
            onFinish: () => (loadingSubmit.value = null),
        }
    )
}

function normalizeVideoUrl(url: string): string {
    if (!url) return ""

    // YouTube: standardize to embed link
    const ytMatch = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/)
    if (ytMatch) return `https://www.youtube.com/embed/${ytMatch[1]}`

    // Vimeo: convert to embed
    const vimeoMatch = url.match(/vimeo\.com\/(\d+)/)
    if (vimeoMatch) return `https://player.vimeo.com/video/${vimeoMatch[1]}`

    // Default: return as-is
    return url
}

function openVideoDialog(categoryBox: any) {
    selectedVideoToUpdate.value = { ...categoryBox }
    videoError.value = null
    videoUploadProgress.value = null
    readyVideoColumn.value = null
    isModalEditVideo.value = true
}

const VIDEO_CONVERSION_CHECK_INTERVAL_MS = 5000
const VIDEO_CONVERSION_SLOW_AFTER_MS = 15 * 60 * 1000
let videoConversionCheckTimer: ReturnType<typeof setTimeout> | null = null

function savedVideoUrl(column: string): string {
    return props.data.images_category_box?.find((categoryBox) => categoryBox.column_in_db === column)?.url || ""
}

function stopWaitingForConvertedVideo() {
    if (videoConversionCheckTimer) {
        clearTimeout(videoConversionCheckTimer)
        videoConversionCheckTimer = null
    }
}

function onVideoConverted(column: string, convertedUrl: string) {
    convertingVideoColumn.value = null
    readyVideoColumn.value = column
    if (selectedVideoToUpdate.value?.column_in_db === column) {
        selectedVideoToUpdate.value.url = convertedUrl
    }
}

/**
 * The conversion runs on the queue, so the saved link only changes minutes after the upload: reload until it does.
 */
function waitForConvertedVideo(column: string, previousUrl: string) {
    stopWaitingForConvertedVideo()
    convertingVideoColumn.value = column
    readyVideoColumn.value = null
    isVideoConversionSlow.value = false
    const startedAt = Date.now()

    const checkAgainLater = () => {
        if (Date.now() - startedAt > VIDEO_CONVERSION_SLOW_AFTER_MS) {
            isVideoConversionSlow.value = true
        }
        videoConversionCheckTimer = setTimeout(checkConvertedVideo, VIDEO_CONVERSION_CHECK_INTERVAL_MS)
    }

    const checkConvertedVideo = () => {
        router.reload({
            only: ["images"],
            onSuccess: () => {
                const currentUrl = savedVideoUrl(column)
                if (currentUrl && currentUrl !== previousUrl) {
                    videoConversionCheckTimer = null
                    onVideoConverted(column, currentUrl)
                    return
                }
                checkAgainLater()
            },
            onError: checkAgainLater,
        })
    }

    checkAgainLater()
}

onBeforeUnmount(stopWaitingForConvertedVideo)

function saveVideo(payload: Record<string, string>, onSaved: () => void) {
    router.patch(
        route(props.data.images_update_route.name, props.data.images_update_route.parameters),
        payload,
        {
            preserveScroll: true,
            preserveState: true,
            only: ["images_category_box"],
            onStart: () => (loadingSubmit.value = "video"),
            onSuccess: () => {
                router.reload({ only: ["images"] })
                onSaved()
            },
            onError: (errors) => {
                videoError.value = errors.video_upload || errors[selectedVideoToUpdate.value?.column_in_db] || ctrans("The video could not be saved. Please try again.")
            },
            onFinish: () => (loadingSubmit.value = null),
        }
    )
}

function onHostedVideoChosen(url: string) {
    selectedVideoToUpdate.value.url = url
    onSubmitVideoUrl()
}

function onSubmitVideoUrl() {
    videoError.value = null
    saveVideo(
        { [selectedVideoToUpdate.value.column_in_db]: normalizeVideoUrl(selectedVideoToUpdate.value?.url || "") },
        () => (isModalEditVideo.value = false)
    )
}

/**
 * The file goes from the browser straight to the video storage, so its size is not limited by Aiku's request time.
 * A plain XMLHttpRequest, not axios: the storage only accepts the Content-Type header, and axios adds others.
 */
function putVideoFile(url: string, file: File, contentType: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const request = new XMLHttpRequest()
        request.open("PUT", url)
        request.setRequestHeader("Content-Type", contentType)
        request.upload.onprogress = (event) => {
            if (event.lengthComputable) {
                videoUploadProgress.value = Math.round((event.loaded / event.total) * 100)
            }
        }
        request.onload = () => (request.status >= 200 && request.status < 300 ? resolve() : reject(new Error(String(request.status))))
        request.onerror = () => reject(new Error("network"))
        request.send(file)
    })
}

async function onUploadVideoFile(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) return

    const column = selectedVideoToUpdate.value.column_in_db
    const previousUrl = savedVideoUrl(column)
    videoError.value = null
    readyVideoColumn.value = null
    videoUploadProgress.value = 0

    try {
        const { data } = await axios.post(route("grp.models.video_upload_url"), {
            extension: file.name.split(".").pop()?.toLowerCase() || "",
            size: file.size,
        })
        await putVideoFile(data.url, file, data.content_type)
        saveVideo({ video_upload: data.key }, () => waitForConvertedVideo(column, previousUrl))
    } catch (e: any) {
        const errors = e?.response?.data?.errors
        videoError.value = errors?.extension?.[0] || errors?.size?.[0] || ctrans("The video could not be uploaded. Please try again.")
    } finally {
        videoUploadProgress.value = null
    }
}


/* ---------------------------
   Drag & Drop Handlers
---------------------------- */
function onDropImage(event: DragEvent, categoryBox: any) {
    event.preventDefault();

    if (loadingSubmit.value === categoryBox.column_in_db) {
        activeCategory.value = null;
        return;
    }

    const dropAction = resolveImageDropAction(event.dataTransfer, selectedDragImage.value);

    if (dropAction.type !== "attach") {
        if (dropAction.type === "upload") {
            uploadIntoBox(dropAction.files, categoryBox);
        }

        activeCategory.value = null;
        return;
    }

    attachImageToCategory(dropAction.image, categoryBox);

    activeCategory.value = null;
}

function attachImageToCategory(dataRowImage: any, categoryBox: any) {
    let payload: Record<string, any> = {
        [categoryBox.column_in_db]: dataRowImage.id
    };

    // Case 1: No sub_scope → clear old category if dragging from another
    if (!dataRowImage.sub_scope && dataRowImage.column_in_db) {
        payload[dataRowImage.column_in_db] = null;
    }

    // Case 2: Has sub_scope → clear category from found item
    if (dataRowImage.sub_scope) {
        const foundItem = props.data.images_category_box.find(item => item.id === dataRowImage.id);

        if (foundItem?.column_in_db) {
            payload[foundItem.column_in_db] = null;
        }
    }

    selectedImageToPlace.value = null;
    onSubmitImage(payload, categoryBox);
}

/**
 * Touch devices never fire drag events, so an image can also be picked in the
 * list and then placed by tapping the media box it belongs to.
 */
function onToggleImageToPlace(item: any) {
    if (!editable.value) {
        return;
    }

    selectedImageToPlace.value = selectedImageToPlace.value?.id === item.id ? null : item;
}

function onPlaceSelectedImage(categoryBox: any) {
    if (!selectedImageToPlace.value || categoryBox.type !== "image") {
        return;
    }

    if (!editable.value || loadingSubmit.value === categoryBox.column_in_db) {
        return;
    }

    attachImageToCategory(selectedImageToPlace.value, categoryBox);
}


function onStartDrag(event: DragEvent, img: any, fromCategory?: any) {
    selectedDragImage.value = { ...img, fromCategory }

    const payload = JSON.stringify(img)
    event.dataTransfer?.setData("application/json", payload)
    event.dataTransfer?.setData("text/plain", payload)

    const dragSource = event.currentTarget as HTMLElement
    requestAnimationFrame(() => {
        if (selectedDragImage.value) {
            dragSource.classList.add("dragging")
        }
    })
}

function onEndDrag(event: DragEvent) {
    ; (event.currentTarget as HTMLElement).classList.remove("dragging")
    selectedDragImage.value = null
    activeCategory.value = null
}

/* ---------------------------
   File Upload / Delete
---------------------------- */
const { maxBatchBytes } = useUploadLimits()

function batchesUnderPostLimit(files: File[]): File[][] {
    const batches: File[][] = []
    let current: File[] = []
    let currentBytes = 0

    for (const file of files) {
        if (current.length && maxBatchBytes.value && currentBytes + file.size > maxBatchBytes.value) {
            batches.push(current)
            current = []
            currentBytes = 0
        }
        current.push(file)
        currentBytes += file.size
    }

    if (current.length) {
        batches.push(current)
    }

    return batches
}

async function uploadFiles(files: FileList | File[], loadingKey: string = "upload", reloadList = true): Promise<number[]> {
    const uploadedMediaIds: number[] = []
    if (!files?.length || !editable.value) return uploadedMediaIds

    try {
        loadingSubmit.value = loadingKey

        for (const batch of batchesUnderPostLimit(Array.from(files))) {
            const formData = new FormData()
            batch.forEach((file) => formData.append("images[]", file))

            const { data } = await axios.post(
                route(props.data.upload_images_route.name, props.data.upload_images_route.parameters),
                formData,
                { headers: { "Content-Type": "multipart/form-data" } }
            )
            uploadedMediaIds.push(...(data?.media_ids ?? []))
        }

        notifySuccess(ctrans("Image(s) uploaded successfully"))
    } catch (e: any) {
        console.error(e)
        notifyError(e?.response?.status === 422 ? ctrans("Only JPG, PNG or GIF images are allowed") : ctrans("Failed to upload image(s)"))
    } finally {
        loadingSubmit.value = null
        if (reloadList || !uploadedMediaIds.length) {
            router.reload({ only: ["images"] })
        }
    }

    return uploadedMediaIds
}

async function uploadIntoBox(files: FileList | File[], categoryBox: any) {
    const uploadedMediaIds = await uploadFiles(files, categoryBox.column_in_db, false)

    if (uploadedMediaIds.length) {
        attachImageToCategory({ id: uploadedMediaIds[0] }, categoryBox)
    }
}

const boxFileInput = ref<HTMLInputElement | null>(null)
const boxAwaitingFile = ref<any>(null)

function onPickFileForBox(categoryBox: any) {
    if (!editable.value || loadingSubmit.value !== null || selectedImageToPlace.value) return

    boxAwaitingFile.value = categoryBox
    boxFileInput.value?.click()
}

function onBoxFileChosen(event: Event) {
    const input = event.target as HTMLInputElement
    const categoryBox = boxAwaitingFile.value
    boxAwaitingFile.value = null

    if (input.files?.length && categoryBox) {
        uploadIntoBox(Array.from(input.files), categoryBox)
    }
    input.value = ""
}

function onUploadFile(event: Event) {
    const input = event.target as HTMLInputElement
    if (!input.files?.length) return
    uploadFiles(input.files)
    input.value = ""
}

function onDropFile(event: DragEvent) {
    const dropAction = resolveImageDropAction(event.dataTransfer)

    if (dropAction.type === "upload") {
        uploadFiles(dropAction.files)
    }
}

async function onPickGalleryImages(selectedImages: any[]) {
    const attachRoute = props.data.attach_images_route
    if (!attachRoute || !selectedImages?.length) return

    try {
        loadingSubmit.value = "gallery"

        await axios.post(route(attachRoute.name, attachRoute.parameters), {
            images: selectedImages.map((image) => image.id),
        })

        notifySuccess(ctrans("Image(s) added successfully"))
        isModalGallery.value = false
        router.reload({ only: ["images"] })
    } catch (e) {
        console.error(e)
        notifyError(ctrans("Failed to add image(s) from gallery"))
    } finally {
        loadingSubmit.value = null
    }
}

async function uploadAudioFile(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    if (!file || !props.data.upload_audio_route) return

    const formData = new FormData()
    formData.append("audio", file)

    try {
        loadingSubmit.value = "audio_id"
        await axios.post(
            route(props.data.upload_audio_route.name, props.data.upload_audio_route.parameters),
            formData,
            { headers: { "Content-Type": "multipart/form-data" } }
        )
        notifySuccess(ctrans("Sound sample uploaded successfully"))
        router.reload({ only: ["images"] })
    } catch (e) {
        console.error(e)
        notifyError(ctrans("Failed to upload sound sample"))
    } finally {
        loadingSubmit.value = null
        input.value = ""
    }
}

function onDeletefilesInBox(categoryBox: any) {
    if (loadingSubmit.value !== null) return

    let payload = { [categoryBox.column_in_db]: null }
    onSubmitImage(payload, categoryBox)
}

function openEditAlt(item: any) {
    selectedImageToEditAlt.value = item
    altInput.value = item?.alt ?? ""
    isModalEditAlt.value = true
}

function onSubmitAlt() {
    if (!props.data.update_image_alt_route || !selectedImageToEditAlt.value?.id) return
    
    const routeConfig = props.data.update_image_alt_route
    router[routeConfig.method || "patch"](
        route(routeConfig.name, {
            ...routeConfig.parameters,
            media: selectedImageToEditAlt.value.id,
        }),
        { alt: altInput.value },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (loadingSubmit.value = "alt"),
            onSuccess: () => {
                notifySuccess(ctrans("Alt text updated"))
                router.reload({ only: ["images"] })
                isModalEditAlt.value = false
            },
            onError: () => notifyError(ctrans("Failed to update alt text")),
            onFinish: () => (loadingSubmit.value = null),
        }
    )
}

function onDeleteFilesInList(categoryBox: any) {
    if (loadingSubmit.value !== null) return

    router.delete(
        route(props.data.delete_images_route.name, {
            ...props.data.delete_images_route.parameters,
            media: categoryBox.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            only: ["images_category_box"],
            onStart: () => (loadingSubmit.value = categoryBox.column_in_db ?? categoryBox.id),
            onSuccess: () => {
                notifySuccess(ctrans("File deleted successfully"))
                router.reload({ only: ["images"] })
            },
            onError: () => notifyError(ctrans("Failed to delete file")),
            onFinish: () => (loadingSubmit.value = null),
        }
    )
}
</script>

<template>


    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 px-10 py-4">
        <div v-if="canEdit && followsSource" class="lg:col-span-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ ctrans("Images are inherited from the trade unit, so they can't be edited here. Upload them on the trade unit, or turn off \"follow trade unit media\" on this product to manage them here.") }}
        </div>
        <!-- Left: Drop Areas -->
        <div v-if="props.data.images_category_box?.length" class="rounded-xl bg-white p-5 lg:col-span-2">
            <h3 class="mb-4 text-base font-semibold text-gray-700">
                {{ ctrans("Media") }}
                <FontAwesomeIcon v-if="data.bucket_images" :icon="faStarChristmas" class="text-yellow-400"
                    v-tooltip="'Use images bucket'" fixed-width />
            </h3>

            <TransitionGroup name="fade-move" tag="ul"
                class="grid grid-cols-2 sm:grid-cols-4 gap-4 overflow-y-auto max-h-[600px]">
                <li v-for="categoryBox in props.data.images_category_box" :key="categoryBox.column_in_db"
                    class="relative flex flex-col overflow-hidden rounded-xl border bg-gray-50 transition duration-300 ease-in-out"
                    :class="{
                        'border-blue-500 ring-2 ring-blue-300 bg-blue-50 shadow-md': activeCategory === categoryBox.column_in_db,
                        ' cursor-not-allowed': !editable,
                        'border-dashed border-blue-400 cursor-pointer': selectedImageToPlace && categoryBox.type === 'image'
                    }" @click="onPlaceSelectedImage(categoryBox)" v-bind="editable && categoryBox.type === 'image'
                        ? {
                            onDragover: (e) => e.preventDefault(),
                            onDragenter: (e) => {
                                e.preventDefault()
                                activeCategory = categoryBox.column_in_db
                            },
                            onDragleave: () => (activeCategory = null),
                            onDrop: (e) => onDropImage(e, categoryBox),
                        }
                        : {}">
                    <!-- Header -->
                    <div class="flex items-center justify-between px-3 py-2 bg-gray-100 border-b">
                        <span class="truncate text-sm font-medium text-gray-700" :title="categoryBox.label">
                            {{ categoryBox.label }}
                        </span>
                        <div class="flex items-center gap-2">
                            <FontAwesomeIcon v-if="categoryBox.information" v-tooltip="categoryBox.information"
                                icon="fal fa-info-circle" class="text-gray-400 hover:text-gray-600" fixed-width />
                            <button v-if="categoryBox.type == 'image' && categoryBox.images && editable" type="button"
                                class="text-gray-400 hover:text-gray-600 disabled:opacity-40" :disabled="loadingSubmit !== null"
                                v-tooltip="ctrans('Upload a new image here')" :aria-label="ctrans('Upload a new image here')"
                                @click.stop="onPickFileForBox(categoryBox)">
                                <FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
                            </button>
                            <FontAwesomeIcon v-if="categoryBox.type == 'video' && video_editable" @click="() => {
                                openVideoDialog(categoryBox)
                            }" :icon="faPencil" class="text-gray-400 hover:text-gray-600 cursor-pointer" fixed-width />
                            <label v-if="categoryBox.type == 'audio' && editable && data.upload_audio_route"
                                class="cursor-pointer" v-tooltip="ctrans('Upload sound sample')">
                                <FontAwesomeIcon :icon="faUpload" class="text-gray-400 hover:text-gray-600" fixed-width />
                                <input type="file" accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac,.flac" class="hidden"
                                    @change="uploadAudioFile($event)" />
                            </label>
                            <FontAwesomeIcon v-if="categoryBox.type == 'audio' && categoryBox.audio && editable"
                                :icon="faUnlink" @click.stop="() => onDeleteFilesInList(categoryBox)" class="text-xs"
                                :class="loadingSubmit !== null ? 'text-gray-300 pointer-events-none' : 'text-red-600 cursor-pointer'" v-tooltip="ctrans('Delete audio')" fixed-width />
                            <FontAwesomeIcon v-if="(categoryBox.images || categoryBox.url) && editable" :icon="faUnlink"
                                @click.stop="() => onDeletefilesInBox(categoryBox)" class="text-xs"
                                :class="loadingSubmit !== null ? 'text-gray-300 pointer-events-none' : 'text-red-600 cursor-pointer'" v-tooltip="ctrans('Delete image')" fixed-width />
                        </div>
                    </div>

                    <!-- Drop Zone -->
                    <div v-if="categoryBox.type == 'image'"
                        class="relative flex h-36 w-full items-center justify-center bg-gray-50 transition"
                        :class="{ ' cursor-not-allowed': !editable, 'cursor-pointer': editable && !categoryBox.images && !selectedImageToPlace }" :draggable="editable && !!categoryBox.images"
                        @click="!categoryBox.images && onPickFileForBox(categoryBox)"
                        @dragstart="(e) =>  editable && categoryBox.images ?  onStartDrag(e, categoryBox) : null"
                        @dragend="(e)=> editable ? onEndDrag(e) : null">
                        <Image v-if="categoryBox.images" :src="categoryBox.images" :alt="categoryBox.label" :style="{ objectFit: 'contain' }" />
                        <div v-else class="flex flex-col items-center justify-center text-gray-400">
                            <FontAwesomeIcon :icon="faImage" class="mb-1 text-2xl" fixed-width />
                            <span class="text-[12px] font-medium">{{ editable ? ctrans('Drop or click to upload') : ctrans('Drop image here') }}</span>
                        </div>

                        <div v-if="loadingSubmit === categoryBox.column_in_db"
                            class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-1 bg-white/70 backdrop-blur-sm text-[var(--app-accent)]">
                            <LoadingIcon />
                            <span class="text-[11px] font-medium">{{ ctrans('Processing') }}</span>
                        </div>
                    </div>

                    <div v-if="categoryBox.type == 'audio'"
                        class="relative flex h-36 w-full items-center justify-center bg-gray-50 px-2">
                        <AudioWaveform v-if="categoryBox.audio" :src="categoryBox.audio.url" />
                        <label v-else class="flex flex-col items-center justify-center text-gray-400"
                            :class="editable && data.upload_audio_route ? 'cursor-pointer' : ''">
                            <FontAwesomeIcon :icon="faMusic" class="mb-1 text-2xl" fixed-width />
                            <span class="text-[12px] font-medium">{{ ctrans('Upload sound sample') }}</span>
                            <input v-if="editable && data.upload_audio_route" type="file"
                                accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac,.flac" class="hidden"
                                @change="uploadAudioFile($event)" />
                        </label>
                    </div>

                    <div v-if="categoryBox.type == 'video'"
                        class="relative flex h-36 w-full items-center justify-center bg-gray-50 cursor-pointer"
                        @click="() => {
                            if (!video_editable) return;
                            openVideoDialog(categoryBox)
                        }">
                        <!-- Video preview -->
                        <div v-if="categoryBox.url" class="relative w-full h-full">
                            <HostedOrEmbedVideo tile class="w-full h-full rounded-md pointer-events-none" :src="categoryBox.url" />
                        </div>

                        <div v-else class="flex flex-col items-center justify-center text-gray-400">
                            <FontAwesomeIcon :icon="faVideo" class="mb-1 text-2xl" fixed-width />
                            <span class="text-[12px] font-medium">
                                {{ ctrans("Click to edit video here") }}
                            </span>
                        </div>

                        <div v-if="convertingVideoColumn === categoryBox.column_in_db"
                            class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-1 bg-white/70 backdrop-blur-sm text-[var(--app-accent)]">
                            <LoadingIcon />
                            <span class="text-[11px] font-medium">{{ ctrans("Converting video") }}</span>
                        </div>

                        <!-- Drag overlay -->
                        <div v-show="activeCategory === categoryBox.column_in_db && editable"
                            class="absolute inset-0 bg-blue-200 bg-opacity-30 border-2 border-dashed border-blue-500 rounded-md pointer-events-none">
                        </div>
                    </div>


                </li>
            </TransitionGroup>
        </div>

        <!-- Right: Image List -->
        <div
            class="lg:col-span-1 flex flex-col p-5 bg-white rounded-xl shadow-sm border h-fit max-h-[600px] overflow-auto">
            <!-- Header -->
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-base font-semibold text-gray-700">
                    {{ ctrans("Image List") }}
                </h3>
                <div class="flex items-center gap-2">
                    <Button v-if="editable && data.attach_images_route" :loading="loadingSubmit === 'gallery'"
                        type="tertiary" :label="ctrans('Gallery')" :icon="faPhotoVideo"
                        v-tooltip="ctrans('Pick from uploaded or stock images')" @click="isModalGallery = true" />
                    <Button v-if="editable" :loading="loadingSubmit === 'upload'" type="create" :label="ctrans('Upload')"
                        :icon="faUpload" @click="$refs.fileInput.click()" />
                    <input ref="fileInput" type="file" accept="image/*" multiple class="hidden"
                        @change="onUploadFile($event)" />
                    <input ref="boxFileInput" type="file" accept="image/jpeg,image/png,image/gif" class="hidden"
                        @change="onBoxFileChosen($event)" />
                </div>
            </div>

            <div v-if="editable" class="mb-2 rounded px-2 py-1 text-[11px]"
                :class="selectedImageToPlace ? 'bg-blue-50 text-blue-700' : 'text-gray-400'">
                {{ selectedImageToPlace
                    ? ctrans("Now pick the media box for this image, or click it again to cancel")
                    : ctrans("Drag an image to a media box, or click it to place it without dragging. You can also drop a file from your computer straight on a media box") }}
            </div>

            <!-- Drop Zone -->
            <div class="relative flex-1 overflow-y-auto rounded-lg  transition scrollbar-thin scrollbar-thumb-gray-300 hover:scrollbar-thumb-gray-400"
                :class="isDragOver ? 'border-blue-400 bg-blue-50 shadow-md' : 'border-gray-200'"
                @dragover.prevent="isDragOver = true" @dragleave="isDragOver = false"
                @drop.prevent="onDropFile($event); isDragOver = false">
                <!-- Overlay  drag -->
                <div v-if="isDragOver && editable" class="absolute inset-0 z-10 flex flex-col items-center justify-center
             bg-blue-50/80 backdrop-blur-sm text-blue-500 pointer-events-none">
                    <FontAwesomeIcon :icon="faUpload" class="text-3xl mb-2" fixed-width />
                    <p class="text-sm font-medium">{{ ctrans("Drop files to upload") }}</p>
                </div>

                <!-- Loader -->
                <div v-if="loadingSubmit === 'list'" class="flex justify-center gap-x-2 p-6 text-gray-500">
                    <LoadingIcon />
                    {{ ctrans("Loading images...") }}
                </div>

                <!-- List of images -->
                <div v-else>
                    <div v-if="!props.data.images || props.data.images.length === 0"
                        class="p-4 text-center text-sm text-gray-500 italic">
                        {{ ctrans("No images available") }}
                    </div>

                    <!-- if has gambar -->
                    <article v-else v-for="item in props.data.images" :key="item.id" class="group flex items-center justify-between gap-3 p-1 bg-white mb-1 border
              hover:shadow-md hover:border-blue-400 transition" :draggable="editable" :class="{
                            'border-blue-500 ring-2 ring-blue-300 bg-blue-50': selectedImageToPlace?.id === item?.id,
                            'cursor-pointer': editable
                        }" @click="onToggleImageToPlace(item)"
                        @dragstart="(e) => editable ? onStartDrag(e, item) : null"
                        @dragend="(e)=> editable ? onEndDrag(e) : null">
                        <!-- Image + Info -->
                        <div class="flex items-center gap-3 min-w-0 flex-1">
                            <div class="relative flex h-14 w-14 flex-shrink-0 items-center justify-center
               overflow-hidden bg-gray-100 group-hover:bg-gray-50 transition">
                                <Image v-if="item?.image" :src="item?.image" :alt="item.alt"
                                    class="max-h-full max-w-full object-contain" />
                                <div v-else class="text-gray-400">
                                    <FontAwesomeIcon :icon="faImage" class="text-base" fixed-width />
                                </div>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <p class="truncate max-w-[140px] text-sm font-medium text-gray-800"
                                        :title="item?.name">
                                        {{ item?.name || ctrans("Unnamed product") }}
                                    </p>
                                    <!-- Tag PrimeVue untuk sub_scope -->
                                    <Tag v-if="item?.sub_scope"
                                        :label="capitalize(item.sub_scope + (item.sub_scope != 'main' ? ' side' : ''))"
                                        :size="'xxs'" />
                                </div>

                                <div class="flex items-center gap-1 mt-0.5">
                                    <span class="truncate max-w-[160px] block text-[11px] text-gray-500 italic"
                                        :class="item?.alt ? 'text-gray-500' : 'text-gray-400'"
                                        :title="item?.alt || ctrans('Not set')">
                                        {{ ctrans('Alt') }}: 
                                        <template v-if="item?.alt">{{ item?.alt }}</template>
                                        <span v-else class="not-italic">- {{ ctrans('not set') }}</span>
                                    </span>                                    
                                    <button v-if="canEdit && data?.update_image_alt_route" type="button"
                                        @click.stop="openEditAlt(item)"
                                        class="text-gray-400 hover:text-blue-600 transition"
                                        v-tooltip="ctrans('Edit alt text')">
                                        <FontAwesomeIcon :icon="faPencil" class="text-[10px]" fixed-width />
                                    </button>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span class="truncate max-w-[160px] block text-[11px] text-gray-500 italic"
                                        :title="item?.size">
                                        {{ item?.size }}
                                    </span>
                                    <span class="block font-medium text-[11px] text-gray-500 italic"
                                        :title="item?.size">
                                        <template v-if="item?.dimensions?.height && item?.dimensions?.width">
                                            {{ item.dimensions.height + 'x' + item.dimensions.width }}
                                        </template>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Delete -->
                        <button v-if="editable" @click.stop="onDeleteFilesInList(item)" :disabled="loadingSubmit !== null" class="ml-2 flex-shrink-0 rounded-full p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 transition disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent" v-tooltip="ctrans('Delete')">
                            <FontAwesomeIcon icon="fal fa-trash-alt" class="text-sm text-red-400" fixed-width />
                        </button>
                    </article>
                </div>

            </div>
        </div>


    </div>


    <GalleryDialog v-model:visible="isModalGallery" :header="ctrans('Select Images')" :tabs="['images_uploaded', 'stock_images']"
        @submitSelectedImages="onPickGalleryImages" />

    <Dialog v-model:visible="isModalEditVideo" modal :header="ctrans('Video')" :style="{ width: '40rem' }">
        <div class="space-y-4">
            <div class="flex items-center gap-2">
                <InputText v-model="selectedVideoToUpdate.url" placeholder="https://youtube.com/..." class="w-full"
                    :disabled="videoUploadProgress !== null || isVideoConverting" />
                <Button type="tertiary" class="shrink-0" :label="ctrans('Upload video')"
                    :disabled="videoUploadProgress !== null || loadingSubmit === 'video'" @click="videoFileInput?.click()">
                    <template #icon>
                        <FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <input ref="videoFileInput" type="file" accept="video/mp4,video/quicktime,video/webm,.mp4,.mov,.m4v,.webm"
                    class="hidden" @change="onUploadVideoFile" />
            </div>

            <HostedVideoChooser choose-only :disabled="videoUploadProgress !== null || isVideoConverting || loadingSubmit === 'video'"
                @chosen="onHostedVideoChosen" />

            <ProgressBar v-if="videoUploadProgress !== null" :value="videoUploadProgress" />

            <div v-if="isVideoConverting" class="space-y-2">
                <ProgressBar mode="indeterminate" class="h-1.5" />
                <p class="text-sm text-gray-600">
                    {{ ctrans("Uploaded. The video is being converted and will appear here in a few minutes. You can close this window, the video box shows when it is ready.") }}
                </p>
                <p v-if="isVideoConversionSlow" class="text-xs text-amber-600">
                    {{ ctrans("The conversion is taking longer than usual. If the video does not appear, please upload it again.") }}
                </p>
            </div>

            <p v-if="isVideoReady" class="text-sm text-green-600">
                {{ ctrans("The video is ready and saved.") }}
            </p>

            <div v-if="!isVideoConverting && selectedVideoToUpdate?.url" class="w-full aspect-video">
                <HostedOrEmbedVideo class="w-full h-full rounded-md" :src="selectedVideoToUpdate.url" />
            </div>

            <p v-if="videoError" class="text-xs text-red-500">{{ videoError }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="isVideoConverting || isVideoReady ? ctrans('Close') : ctrans('Cancel')"
                    @click="isModalEditVideo = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button v-if="!isVideoConverting && !isVideoReady" type="primary" full :label="ctrans('Save link')"
                    :loading="loadingSubmit === 'video'" :disabled="videoUploadProgress !== null" @click="onSubmitVideoUrl()">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>

    <Dialog v-model:visible="isModalEditAlt" modal :header="ctrans('Edit Alt Text')" :style="{ width: '32rem' }">
        <div class="space-y-3">
            <p class="text-xs text-gray-500">
                {{ ctrans('Alt text describes the image for SEO and screen readers.') }}
            </p>
            
            <InputText v-model="altInput" :placeholder="ctrans('Describe the image for SEO & accessibility')" class="w-full" />
        </div>

        <template #footer>
            <Button type="cancel" :label="ctrans('Cancel')" @click="isModalEditAlt = false" />
            <Button :loading="loadingSubmit === 'alt'" type="create" :label="ctrans('Save')"
                @click="onSubmitAlt()" />
        </template>
    </Dialog>

</template>

<style scoped>
/* TransitionGroup animations */
.fade-move-enter-active,
.fade-move-leave-active {
    transition: all 0.25s ease;
}

.fade-move-enter-from,
.fade-move-leave-to {
    opacity: 0;
    transform: scale(0.95);
}

.fade-move-move {
    transition: transform 0.25s ease;
}

/* Smooth drag effect */
.dragging {
    opacity: 0.6;
    transform: scale(0.96);
}

/* Keep the draggable row as the drag source instead of the image inside it */
article :deep(img),
[draggable="true"] :deep(img) {
    -webkit-user-drag: none;
}
</style>
