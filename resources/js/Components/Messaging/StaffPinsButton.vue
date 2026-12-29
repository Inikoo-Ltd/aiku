<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import axios from "axios"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import type { StaffMessage } from "@/Stores/staff-messaging"

const props = defineProps<{ conversationUlid: string; count: number; buttonClass?: string }>()
const emit = defineEmits<{ show: [messageId: number] }>()

const popover = ref()
const pins = ref<StaffMessage[] | null>(null)
const isLoading = ref(false)
const error = ref<string | null>(null)

watch(() => props.count, () => (pins.value = null))

const toggle = async (event: Event) => {
    popover.value?.toggle(event)
    if (pins.value !== null || isLoading.value) return
    isLoading.value = true
    error.value = null
    try {
        const { data } = await axios.get(route("grp.chat.staff.conversations.pins.index", { staffConversation: props.conversationUlid }))
        pins.value = data.data
    } catch {
        error.value = ctrans("The pinned messages could not be loaded, try again")
    } finally {
        isLoading.value = false
    }
}

const show = (message: StaffMessage) => {
    popover.value?.hide()
    emit("show", message.id)
}
</script>

<template>
    <span class="contents">
        <button type="button" class="flex shrink-0 items-center gap-1 p-2 text-xs" :class="buttonClass" v-tooltip="ctrans('Pinned messages')" :aria-label="ctrans('Pinned (:count)', { count: String(count) })" @click="toggle">
            <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />{{ count }}
        </button>
        <Popover ref="popover">
            <div class="w-80 text-sm">
                <div class="mb-1 flex items-center gap-1.5 font-semibold text-gray-700">
                    <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />{{ ctrans("Pinned messages") }}
                </div>
                <div v-if="isLoading" class="flex justify-center py-4"><LoadingIcon /></div>
                <p v-else-if="error" class="py-2 text-xs text-red-600">{{ error }}</p>
                <div v-else-if="pins && !pins.length" class="py-3 text-center text-xs text-gray-400">{{ ctrans("No pinned messages") }}</div>
                <div v-else class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
                    <button v-for="pin in pins ?? []" :key="pin.id" type="button" class="block w-full px-1 py-2 text-left hover:bg-gray-50" @click="show(pin)">
                        <div class="flex items-baseline justify-between gap-x-2">
                            <span class="truncate font-semibold text-gray-800">{{ pin.user_name }}</span>
                            <span class="shrink-0 text-xxs text-gray-400">{{ useFormatTime(pin.created_at, { formatTime: "short-datetime" }) }}</span>
                        </div>
                        <div class="line-clamp-3 text-xs text-gray-600">{{ pin.plain || pin.body || ctrans("Attachment") }}</div>
                    </button>
                </div>
            </div>
        </Popover>
    </span>
</template>
