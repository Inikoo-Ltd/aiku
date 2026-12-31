<script setup lang="ts">
import { computed, ref, shallowRef } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPlus } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { addFiles, type FileRejection } from "@/Composables/fileSelection"
import { ctrans } from "@/Composables/useTrans"
import { formatBytes } from "@/Composables/useUploadLimits"

const props = withDefaults(
    defineProps<{
        mode?: "basic" | "advanced"
        multiple?: boolean
        accept?: string | null
        maxFileSize?: number | null
        fileLimit?: number | null
        disabled?: boolean
        auto?: boolean
        chooseLabel?: string | null
        contentClass?: unknown
    }>(),
    {
        mode: "advanced",
        accept: null,
        maxFileSize: null,
        fileLimit: null,
        chooseLabel: null,
    },
)

const emit = defineEmits<{
    select: [event: { originalEvent: Event, files: File[] }]
    remove: [event: { file: File, files: File[] }]
    uploader: [event: { files: File[] }]
}>()

const input = ref<HTMLInputElement | null>(null)
const files = shallowRef<File[]>([])
const messages = ref<string[]>([])
const isDraggedOver = ref(false)

const isBasic = computed(() => props.mode === "basic")

const chosenLabel = computed(() => {
    if (files.value.length === 0) {
        return ctrans("No file chosen")
    }

    return files.value.length === 1 ? files.value[0].name : ctrans(":count files", { count: String(files.value.length) })
})

const messageOf = (rejection: FileRejection): string => {
    if (rejection.reason === "limit") {
        return ctrans("Only :count files can be added, the rest were left out.", { count: String(props.fileLimit) })
    }
    if (rejection.reason === "size") {
        return ctrans(":name is too big, the limit is :size.", { name: rejection.name, size: formatBytes(props.maxFileSize ?? 0) })
    }

    return ctrans(":name is not an accepted file type (:types).", { name: rejection.name, types: props.accept ?? "" })
}

const choose = () => input.value?.click()

const clear = () => {
    files.value = []
    messages.value = []
}

const take = (originalEvent: Event, incoming: File[]) => {
    const keepsEarlierFiles = !isBasic.value && props.multiple
    const selection = addFiles(keepsEarlierFiles ? files.value : [], incoming, props)
    files.value = selection.files
    emit("select", { originalEvent, files: [...selection.files] })
    messages.value = selection.rejections.map(messageOf)
    if (props.auto && selection.files.length > 0) {
        emit("uploader", { files: [...selection.files] })
    }
}

type FileField = Pick<HTMLInputElement, "files" | "value">

const onChange = (event: Event) => {
    const field = event.target as EventTarget & FileField
    const incoming = Array.from(field.files ?? [])
    field.value = ""
    if (incoming.length > 0) {
        take(event, incoming)
    }
}

const removeFile = (index: number) => {
    const file = files.value.at(index)
    if (!file) {
        return
    }
    files.value = files.value.filter((_, position) => position !== index)
    messages.value = []
    emit("remove", { file, files: [...files.value] })
}

const onDragOver = () => {
    isDraggedOver.value = !props.disabled
}

const onDragLeave = (event: DragEvent) => {
    if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) {
        isDraggedOver.value = false
    }
}

const onDrop = (event: DragEvent) => {
    isDraggedOver.value = false
    const dropped = Array.from(event.dataTransfer?.files ?? [])
    if (props.disabled || dropped.length === 0) {
        return
    }
    take(event, props.multiple ? dropped : dropped.slice(0, 1))
}

defineExpose({ choose, clear })
</script>

<template>
    <div v-if="isBasic" class="app-fileupload min-w-0">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <Button type="tertiary" :label="chooseLabel ?? ctrans('Choose file')" :disabled="disabled" @click="choose">
                <template #icon>
                    <slot name="chooseicon">
                        <FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" />
                    </slot>
                </template>
            </Button>
            <slot v-if="!auto" name="filelabel" :files="files">
                <span class="min-w-0 truncate text-sm text-gray-500">{{ chosenLabel }}</span>
            </slot>
        </div>
        <input ref="input" type="file" class="hidden" :aria-label="chooseLabel ?? ctrans('Choose file')" :accept="accept ?? undefined" :multiple="multiple" :disabled="disabled" @change="onChange" />
        <p v-for="message in messages" :key="message" role="alert" class="mt-1 text-xs text-red-600">{{ message }}</p>
    </div>
    <div
        v-else
        class="app-fileupload flex flex-col gap-2"
        :class="{ 'rounded-md ring-2 ring-[var(--app-accent)]': isDraggedOver }"
        @dragenter.prevent.stop="onDragOver"
        @dragover.prevent.stop="onDragOver"
        @dragleave="onDragLeave"
        @drop.prevent.stop="onDrop"
    >
        <div class="flex flex-wrap items-center gap-2">
            <slot name="header" :files="files" :chooseCallback="choose" :clearCallback="clear">
                <Button type="tertiary" :label="chooseLabel ?? ctrans('Choose file')" :disabled="disabled" @click="choose">
                    <template #icon>
                        <FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </slot>
        </div>
        <input ref="input" type="file" class="hidden" :aria-label="chooseLabel ?? ctrans('Choose file')" :accept="accept ?? undefined" :multiple="multiple" :disabled="disabled" @change="onChange" />
        <p v-for="message in messages" :key="message" role="alert" class="text-xs text-red-600">{{ message }}</p>
        <div :class="contentClass">
            <slot name="content" :files="files" :removeFileCallback="removeFile">
                <span class="text-sm text-gray-500">{{ chosenLabel }}</span>
            </slot>
            <slot v-if="files.length === 0" name="empty" />
        </div>
    </div>
</template>
