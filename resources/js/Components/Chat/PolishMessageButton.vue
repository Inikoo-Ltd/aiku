<script setup lang="ts">
import { computed, nextTick, ref, watch } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faWandMagicSparkles, faRotateLeft, faSpinner, faPaperPlane } from "@fortawesome/free-solid-svg-icons"
import { ctrans } from "@/Composables/useTrans"
import { usePage } from "@inertiajs/vue3"

const props = defineProps<{
    modelValue?: string | null
    channel: "chat" | "email" | "whatsapp" | "verba"
    iconOnly?: boolean
    sendOnly?: boolean
}>()

const emit = defineEmits<{
    (e: "update:modelValue", value: string): void
    (e: "feedback", value: { text: string; isError: boolean } | null): void
    (e: "send"): void
}>()

const isPolishing = ref(false)
const original = ref<string | null>(null)
const polished = ref<string | null>(null)
const notice = ref<string | null>(null)
const error = ref<string | null>(null)

watch(() => props.modelValue, (value) => {
    if (polished.value !== null && value !== polished.value) {
        original.value = null
        polished.value = null
    }
    if (!isPolishing.value) {
        notice.value = null
        error.value = null
    }
})

const polish = async (): Promise<boolean> => {
    const text = props.modelValue ?? ""
    if (!text.trim() || isPolishing.value) {
        return false
    }

    isPolishing.value = true
    notice.value = null
    error.value = null
    try {
        const { data } = await axios.post(route("grp.json.writing_quality.polish"), { text, channel: props.channel })
        if ((props.modelValue ?? "") !== text) {
            return false
        }
        if (data.status === "polished") {
            original.value = text
            polished.value = data.text
            emit("update:modelValue", data.text)
        } else {
            notice.value = data.status === "unchanged"
                ? ctrans("Nothing to polish: it already reads well.")
                : ctrans("Could not polish this without changing what it says, so it stays as you wrote it.")
        }
        return true
    } catch (exception: any) {
        const errors = exception?.response?.data?.errors
        error.value = errors ? Object.values(errors).flat()[0] as string : (exception?.response?.data?.message ?? ctrans("Polish failed. Try again."))
        return false
    } finally {
        isPolishing.value = false
    }
}

const polishAndSend = async () => {
    if (!(props.modelValue ?? "").trim() || isPolishing.value) return
    if (!(await polish())) return
    await nextTick()
    original.value = null
    polished.value = null
    notice.value = null
    emit("send")
}

defineExpose({ polishAndSend })

const prefersPolishOnly = computed(() => (usePage().props as any)?.auth?.user?.settings?.verba_polish_button === "polish")
const isShown = computed(() => props.channel !== "verba" || props.iconOnly || (props.sendOnly ? !prefersPolishOnly.value : prefersPolishOnly.value))

const isMac = typeof navigator !== "undefined" && /Mac|iPhone|iPad/.test(navigator.platform)

const feedback = computed(() => {
    if (error.value) return { text: error.value, isError: true }
    if (notice.value) return { text: notice.value, isError: false }
    if (original.value !== null) return { text: ctrans("Polished: read it before sending"), isError: false }
    return null
})

watch(feedback, (value) => emit("feedback", value), { deep: true })

const undo = () => {
    if (original.value === null) {
        return
    }
    const text = original.value
    original.value = null
    polished.value = null
    emit("update:modelValue", text)
}
</script>

<template>
    <template v-if="!isShown" />
    <span v-else-if="sendOnly" class="inline-flex min-w-0 items-center gap-1.5">
        <span v-if="error" class="truncate text-xs text-red-600" :title="error">{{ error }}</span>
        <button type="button" @mousedown.prevent @click="polishAndSend" :disabled="isPolishing || !(modelValue ?? '').trim()"
            class="inline-flex shrink-0 items-center gap-1 rounded-md border border-pink-300 bg-white px-1.5 py-0.5 text-[11px] font-medium text-pink-800 transition-colors hover:bg-pink-50 disabled:cursor-not-allowed disabled:opacity-50"
            :aria-keyshortcuts="'Control+Shift+Enter'">
            <FontAwesomeIcon :icon="isPolishing ? faSpinner : faPaperPlane" :spin="isPolishing" class="text-pink-500" fixed-width aria-hidden="true" />
            {{ isPolishing ? ctrans("Polishing…") : ctrans("Polish & send") }}
            <kbd class="ml-0.5 rounded border border-pink-200 px-1 font-sans text-[10px] text-pink-500">{{ isMac ? "⌘⇧↵" : "Ctrl+Shift+↵" }}</kbd>
        </button>
    </span>
    <span v-else-if="iconOnly" class="inline-flex">
        <button v-if="original === null" type="button" :disabled="isPolishing || !(modelValue ?? '').trim()" :aria-label="ctrans('Polish with AI')"
            class="inline-flex items-center justify-center rounded text-pink-500 hover:bg-pink-50 disabled:cursor-not-allowed disabled:opacity-40"
            @mousedown.prevent @click="polish">
            <FontAwesomeIcon :icon="isPolishing ? faSpinner : faWandMagicSparkles" :spin="isPolishing" fixed-width aria-hidden="true" />
        </button>
        <button v-else type="button" :aria-label="ctrans('Undo polish')" class="inline-flex items-center justify-center rounded text-pink-500 hover:bg-pink-50" @mousedown.prevent @click="undo">
            <FontAwesomeIcon :icon="faRotateLeft" fixed-width aria-hidden="true" />
        </button>
    </span>
    <div v-else class="flex min-w-0 items-center gap-1">
        <button v-if="original === null" type="button" @mousedown.prevent @click="polish" :disabled="isPolishing || !(modelValue ?? '').trim()"
            class="inline-flex shrink-0 items-center gap-1 rounded-md border border-pink-300 bg-white px-1.5 py-0.5 text-[11px] font-medium text-pink-800 transition-colors hover:bg-pink-50 disabled:cursor-not-allowed disabled:opacity-50"
            v-tooltip="channel === 'verba' ? undefined : ctrans('Correct the grammar, spelling and flow of what you wrote, keeping your words, language and meaning')">
            <FontAwesomeIcon :icon="isPolishing ? faSpinner : faWandMagicSparkles" :spin="isPolishing" class="text-pink-500" fixed-width aria-hidden="true" />
            {{ isPolishing ? ctrans("Polishing…") : channel === "verba" ? ctrans("Polish with AI") : ctrans("Polish") }}
        </button>

        <template v-else>
            <span class="flex items-center gap-1.5 px-1 text-xs text-pink-600">
                <FontAwesomeIcon :icon="faWandMagicSparkles" class="text-sm" fixed-width aria-hidden="true" />
                {{ ctrans("Polished: read it before sending") }}
            </span>
            <button type="button" @mousedown.prevent @click="undo"
                class="flex h-8 items-center gap-1.5 rounded-lg px-2 text-xs text-gray-500 transition-colors hover:bg-gray-100">
                <FontAwesomeIcon :icon="faRotateLeft" class="text-sm" fixed-width aria-hidden="true" />
                {{ ctrans("Undo") }}
            </button>
        </template>
        <span v-if="notice" class="truncate text-xs text-gray-500" :title="notice">{{ notice }}</span>
        <span v-if="error" class="truncate text-xs text-red-600" :title="error">{{ error }}</span>
    </div>
</template>
