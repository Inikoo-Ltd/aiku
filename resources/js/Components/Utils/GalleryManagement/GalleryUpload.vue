<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans";
import FileUpload from '@/Components/Pure/FileUpload.vue'
import Badge from '@/Components/Pure/Badge.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { onBeforeUnmount, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faUpload, faImages } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
import ProgressBar from '@/Components/Pure/ProgressBar.vue';


library.add(faUpload, faImages)

const fileUploadRef = ref<{ clear: () => void } | null>(null)
const uploadedFiles = ref<File[]>([])
const previews = new Map<string, string>()

defineProps<{
    isLoading: boolean
    multiple?: boolean
    fileLimit?: number
    accept?: string
    name?: string
    uploadProgress?: number | null
    fill?: boolean
}>()

const emits = defineEmits<{
    (e: 'onSubmitUpload', files: File[]): void
}>()

const formatSize = (bytes: number) => {
    const kb = bytes / 1024;
    const mb = kb / 1024;
    const gb = mb / 1024;

    if (gb >= 0.95) {
        return `${gb.toFixed(2)} GB`;
    } else if (mb >= 1) {
        return `${mb.toFixed(2)} MB`;
    } else {
        return `${kb.toFixed(2)} KB`;
    }
}

const keyOf = (file: File) => file.name + file.type + file.size

const previewOf = (file: File) => {
    const key = keyOf(file)
    if (!previews.has(key)) {
        previews.set(key, URL.createObjectURL(file))
    }

    return previews.get(key)
}

onBeforeUnmount(() => {
    previews.forEach((url) => {
        URL.revokeObjectURL(url)
    })
})

const handleFileSelection = (event: { files: File[] }) => {
    if (event.files.length > 0) {
        emits('onSubmitUpload', event.files)
    }
}

const clearChosen = () => fileUploadRef.value?.clear()

const showUploaded = (files: File[]) => {
    uploadedFiles.value = files
    clearChosen()
}

defineExpose({ showUploaded, clearChosen })

</script>

<template>
    <div class="relative" :class="fill ? 'flex h-full min-h-0 flex-col' : ''">
        <FileUpload ref="fileUploadRef" :multiple :accept :fileLimit @select="handleFileSelection"
            class="rounded-md border border-gray-200 bg-white p-4"
            :class="fill ? 'h-full min-h-0 flex-1' : ''"
            :contentClass="fill ? 'flex min-h-0 flex-1 flex-col overflow-y-auto' : ''">
            <template #header="{ chooseCallback, clearCallback, files }">
                <div class="flex flex-wrap justify-center items-center flex-1 gap-4">
                    <Button @click="chooseCallback" :label="ctrans('Choose & Upload')" icon="fal fa-images" type="tertiary" />
                    <Button @click="clearCallback" :label="ctrans('Clear')" type="negative" :disabled="files.length === 0" />
                </div>
            </template>

            <template #content="{ files, removeFileCallback }">
                <ProgressBar v-if="uploadProgress" :value="uploadProgress" :showValue="true" style="height: 1rem;"> </ProgressBar>
                <div class="flex flex-col gap-8 pt-4">
                    <div v-if="files.length > 0">
                        <div class="flex flex-wrap gap-4">
                            <div v-for="(file, index) of files" :key="keyOf(file)"
                                class="p-8 rounded-border flex flex-col border border-surface items-center gap-4">
                                <div>
                                    <img role="presentation" :alt="file.name" :src="previewOf(file)" width="100"
                                        height="50" />
                                </div>
                                <span class="font-semibold text-ellipsis max-w-60 whitespace-nowrap overflow-hidden">{{
                                    file.name }}</span>
                                <div>{{ formatSize(file.size) }}</div>
                                <Badge value="Pending" severity="warn" />
                                <Button icon="fal fa-times" type="negative" label=""
                                    @click="removeFileCallback(index)" />
                            </div>
                        </div>
                    </div>

                    <div v-if="uploadedFiles.length > 0">
                        <div class="flex flex-wrap gap-4">
                            <div v-for="(file, index) of uploadedFiles" :key="keyOf(file)"
                                class="p-8 rounded-border flex flex-col border border-surface items-center gap-4">
                                <div>
                                    <img role="presentation" :alt="file.name" :src="previewOf(file)" width="100"
                                        height="50" />
                                </div>
                                <span class="font-semibold text-ellipsis max-w-60 whitespace-nowrap overflow-hidden">
                                    {{ file.name }}
                                </span>
                                <div>{{ formatSize(file.size) }}</div>
                                <Badge value="Completed" class="mt-4" severity="success" />
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <template #empty>
                <div v-if="uploadedFiles.length === 0" class="flex flex-col items-center justify-center" :class="fill ? 'h-full min-h-[14rem] flex-1 rounded-md border-2 border-dashed border-gray-300 bg-gray-50 text-gray-500' : ''">
                    <FontAwesomeIcon icon='fal fa-upload'
                        class='!border-2 !rounded-full !p-8 !text-4xl !text-muted-color' fixed-width
                        aria-hidden='true' />
                    <p class="mt-6 mb-0">{{ ctrans("Drag and drop files here to upload.") }}</p>
                </div>
            </template>
        </FileUpload>
    </div>
</template>
