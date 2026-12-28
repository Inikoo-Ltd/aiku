<script setup lang="ts">
import { ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faHistory } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"

interface Version {
    id: number
    text: string | null
    master_text: string | null
    source_label: string
    created_at: string
    is_current: boolean
}

const props = defineProps<{
    field: string
    routeName: string
    routeParameters: Record<string, unknown>
}>()

const emits = defineEmits<{ (e: "restored", text: string | null): void }>()

const isOpen = ref(false)
const isLoading = ref(false)
const restoringId = ref<number | null>(null)
const versions = ref<Version[]>([])
const error = ref<string | null>(null)

const open = async () => {
    isOpen.value = true
    isLoading.value = true
    error.value = null
    try {
        const { data } = await axios.get(route(props.routeName + ".index", props.routeParameters), { params: { field: props.field } })
        versions.value = data
    } catch (e: any) {
        error.value = e.response?.data?.message || ctrans("The history could not be loaded.")
    } finally {
        isLoading.value = false
    }
}

const restore = async (version: Version) => {
    restoringId.value = version.id
    error.value = null
    try {
        await axios.post(route(props.routeName + ".restore", { ...props.routeParameters, version: version.id }))
        isOpen.value = false
        emits("restored", version.text)
    } catch (e: any) {
        error.value = e.response?.data?.message || ctrans("This version could not be restored.")
    } finally {
        restoringId.value = null
    }
}
</script>

<template>
    <button type="button" class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-700" @click="open">
        <FontAwesomeIcon :icon="faHistory" fixed-width />
        {{ ctrans("History") }}
    </button>

    <Dialog v-model:visible="isOpen" modal :header="ctrans('History of this text')" :style="{ width: '44rem' }">
        <div v-if="isLoading" class="flex justify-center py-6"><LoadingIcon /></div>
        <p v-else-if="error" class="text-xs text-red-500">{{ error }}</p>
        <p v-else-if="!versions.length" class="text-sm text-gray-500">{{ ctrans("No versions kept yet.") }}</p>
        <ol v-else class="flex max-h-[28rem] flex-col gap-2 overflow-y-auto text-sm">
            <li v-for="version in versions" :key="version.id" class="rounded-md border p-3">
                <div class="mb-1 flex items-center justify-between gap-2 text-xs text-gray-500">
                    <span class="whitespace-nowrap">{{ useFormatTime(version.created_at, { formatTime: "hm" }) }} · {{ version.source_label }}</span>
                    <span v-if="version.is_current" class="whitespace-nowrap rounded border border-green-200 bg-green-50 px-1.5 py-0.5 text-green-700">{{ ctrans("Current") }}</span>
                    <Button v-else type="tertiary" icon="fal fa-undo" :label="ctrans('Restore')" size="xs" :loading="restoringId === version.id" @click="restore(version)" />
                </div>
                <div class="whitespace-pre-wrap break-words text-gray-700 authored" v-html="version.text || '—'" />
                <div v-if="version.master_text" class="mt-2 border-t pt-2">
                    <div class="mb-1 text-xs text-gray-500">{{ ctrans("Original master text") }}</div>
                    <div class="whitespace-pre-wrap break-words text-gray-500 authored" v-html="version.master_text" />
                </div>
            </li>
        </ol>
    </Dialog>
</template>
