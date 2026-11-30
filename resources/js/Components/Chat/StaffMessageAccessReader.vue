<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faEye, faComments, faHashtag, faPaperclip, faChevronLeft, faChevronRight } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { accessError } from "@/Composables/useStaffMessageAccess"

library.add(faEye, faComments, faHashtag, faPaperclip, faChevronLeft, faChevronRight)

type Conversation = { source: "verba" | "slack"; id: number; kind: string; name: string | null; members: string[]; messages: number; deleted: number }
type Message = { id: number; at: string; author: string | null; text: string | null; deleted_at: string | null; files: string[] }

const props = defineProps<{
    requestId: string
    perPage: number
    tellForbidden: boolean
}>()

const emit = defineEmits<{ (e: "looked"): void }>()

const conversations = ref<Conversation[] | null>(null)
const picked = ref<Conversation | null>(null)
const messages = ref<Message[]>([])
const page = ref(1)
const loading = ref(false)
const error = ref<string | null>(null)

const pages = computed(() => Math.max(1, Math.ceil((picked.value?.messages ?? 0) / props.perPage)))
const nameOf = (conversation: Conversation) => conversation.name || conversation.members.join(", ") || `#${conversation.id}`
const isPicked = (conversation: Conversation) => picked.value?.source === conversation.source && picked.value?.id === conversation.id

const look = async (url: string) => {
    loading.value = true
    error.value = null
    try {
        const { data } = await axios.get(url)
        return data.data
    } catch (failure) {
        error.value = accessError(failure)
        return null
    } finally {
        loading.value = false
        emit("looked")
    }
}

const showConversations = async () => {
    conversations.value = await look(route("grp.chat.staff.access.conversations.index", props.requestId))
}

const read = async (conversation: Conversation, wanted = 1) => {
    if (loading.value) {
        return
    }
    picked.value = conversation
    page.value = wanted
    messages.value = []
    messages.value = (await look(route("grp.chat.staff.access.conversations.show", { staffMessageAccessRequest: props.requestId, source: conversation.source, conversationId: conversation.id, page: wanted }))) ?? []
}
</script>

<template>
    <section class="space-y-3 rounded-lg border border-gray-200 bg-white p-4">
        <p class="text-sm text-gray-600">
            {{ tellForbidden ? ctrans("Every look is recorded. Nobody is told, because the law forbids it.") : ctrans("Every look is recorded. The people in each conversation you open are told.") }}
        </p>

        <Button v-if="!conversations" type="tertiary" :label="ctrans('Show conversations')" :loading="loading" @click="showConversations">
            <template #icon><FontAwesomeIcon icon="fal fa-eye" class="text-amber-500" fixed-width aria-hidden="true" /></template>
        </Button>
        <p v-else-if="!conversations.length" class="text-sm text-gray-500">{{ ctrans("There are no messages in these dates.") }}</p>

        <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>

        <div v-if="conversations?.length" class="grid gap-3 md:grid-cols-[minmax(14rem,20rem)_minmax(0,1fr)]">
            <ul class="max-h-[60vh] divide-y divide-gray-100 overflow-y-auto rounded border border-gray-200">
                <li v-for="conversation in conversations" :key="`${conversation.source}-${conversation.id}`">
                    <button type="button" class="flex w-full items-start gap-x-2 px-3 py-2 text-left hover:bg-gray-50" :class="isPicked(conversation) ? 'bg-gray-100' : ''" :aria-current="isPicked(conversation)" @click="read(conversation)">
                        <FontAwesomeIcon :icon="conversation.kind.includes('channel') ? 'fal fa-hashtag' : 'fal fa-comments'" class="mt-1 text-gray-400" fixed-width aria-hidden="true" />
                        <span class="min-w-0">
                            <span class="block truncate text-sm text-gray-800">{{ nameOf(conversation) }}</span>
                            <span class="block text-xs text-gray-500">
                                {{ conversation.source === "verba" ? "Verba" : "Slack" }} · {{ ctransChoice(":count message|:count messages", conversation.messages, { count: String(conversation.messages) }) }}<template v-if="conversation.deleted"> · {{ ctrans(":count deleted", { count: String(conversation.deleted) }) }}</template>
                            </span>
                        </span>
                    </button>
                </li>
            </ul>

            <div class="min-w-0 space-y-2">
                <p v-if="!picked" class="text-sm text-gray-500">{{ ctrans("Choose a conversation to read it.") }}</p>
                <template v-else>
                    <div class="flex items-center justify-between gap-x-2">
                        <span class="truncate text-sm font-semibold text-gray-800">{{ nameOf(picked) }}</span>
                        <span v-if="pages > 1" class="flex shrink-0 items-center gap-x-1 text-xs text-gray-500">
                            <Button type="tertiary" size="xs" :disabled="loading || page <= 1" :aria-label="ctrans('Earlier messages')" @click="read(picked, page - 1)">
                                <template #icon><FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" /></template>
                            </Button>
                            <span class="tabular-nums">{{ page }} / {{ pages }}</span>
                            <Button type="tertiary" size="xs" :disabled="loading || page >= pages" :aria-label="ctrans('Later messages')" @click="read(picked, page + 1)">
                                <template #icon><FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </span>
                    </div>
                    <LoadingIcon v-if="loading" />
                    <ol class="max-h-[60vh] space-y-3 overflow-y-auto">
                        <li v-for="message in messages" :key="message.id" class="text-sm">
                            <div class="flex flex-wrap items-baseline gap-x-2">
                                <span class="font-medium text-gray-800">{{ message.author }}</span>
                                <span class="text-xs text-gray-500">{{ useFormatTime(message.at, { formatTime: "short-datetime" }) }}</span>
                                <span v-if="message.deleted_at" class="text-xs text-red-600">{{ ctrans("Deleted") }}</span>
                            </div>
                            <p v-if="message.text" class="whitespace-pre-wrap break-words text-gray-700">{{ message.text }}</p>
                            <p v-else-if="!message.files.length" class="italic text-gray-400">{{ ctrans("No words kept") }}</p>
                            <p v-for="file in message.files" :key="file" class="text-xs text-gray-500">
                                <FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" /> {{ file }}
                            </p>
                        </li>
                    </ol>
                </template>
            </div>
        </div>
    </section>
</template>
