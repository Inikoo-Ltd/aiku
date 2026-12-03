<!--
  - Author Louis Perez
  - Created on 03-12-2026-16h-40m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChevronLeft, faRedo } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import CallSummaryView, { type CallSummaryRecording } from "@/Components/Messaging/CallSummaryView.vue"
import { ctrans } from "@/Composables/useTrans"
import { dismissNewCallSummary } from "@/Composables/useVerbaActivity"

library.add(faChevronLeft, faRedo)

const props = defineProps<{ callUlid: string }>()
const emit = defineEmits<{ back: []; read: [] }>()

const call = ref<{ ulid: string; title: string; kind: string; started_at: string } | null>(null)
const recordings = ref<CallSummaryRecording[]>([])
const isLoading = ref(true)
const error = ref<string | null>(null)

const load = async () => {
    isLoading.value = true
    error.value = null
    try {
        const { data } = await axios.get(route("grp.chat.staff.calls.summary", props.callUlid))
        call.value = data.call
        recordings.value = data.recordings
        dismissNewCallSummary(props.callUlid)
        emit("read")
    } catch {
        error.value = ctrans("This summary could not be loaded, try again")
    } finally {
        isLoading.value = false
    }
}

onMounted(load)
watch(() => props.callUlid, load)
</script>

<template>
    <section class="flex h-full w-full flex-col bg-[var(--desk-sidebar)] text-[var(--desk-text)]" :aria-label="ctrans('Call summary')">
        <div class="mx-auto flex h-full w-full max-w-2xl flex-col">
            <div class="flex shrink-0 items-center gap-x-2 border-b border-[var(--desk-border)] px-2 py-2">
                <button type="button" class="flex h-8 w-8 items-center justify-center rounded-md hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Back to calls')" v-tooltip="ctrans('Back to calls')" @click="emit('back')">
                    <FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-base font-semibold text-[var(--desk-strong)]">{{ call?.title ?? ctrans("Call summary") }}</h1>
                    <p class="text-xs">{{ ctrans("Call summary") }}</p>
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4">
                <div v-if="isLoading" class="space-y-3" aria-busy="true" :aria-label="ctrans('Loading…')">
                    <div class="skeleton h-5 w-1/2 rounded" />
                    <div class="skeleton h-24 rounded-lg" />
                    <div class="skeleton h-40 rounded-lg" />
                </div>
                <div v-else-if="error" class="text-[13px]" role="alert">
                    <p class="text-red-600">{{ error }}</p>
                    <button type="button" class="mt-1 flex h-7 items-center gap-x-2 rounded-md px-2 text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]" @click="load">
                        <FontAwesomeIcon icon="fal fa-redo" fixed-width aria-hidden="true" />{{ ctrans("Retry") }}
                    </button>
                </div>
                <div v-else class="space-y-8">
                    <div v-for="(recording, index) in recordings" :key="recording.ulid">
                        <p v-if="recordings.length > 1" class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--desk-strong)]">{{ ctrans("Recording :number of :total", { number: String(index + 1), total: String(recordings.length) }) }}</p>
                        <CallSummaryView :recording="recording" />
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
