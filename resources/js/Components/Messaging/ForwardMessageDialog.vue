<!--
  - Author Louis Perez
  - Created on 03-12-2026-22h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import { usePage } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faSearch, faShare, faTimes, faUsers } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import { ctrans } from "@/Composables/useTrans"
import { nameFor } from "@/Composables/useStaffNicknames"
import { useStaffMessaging, type StaffConversation, type StaffMessage } from "@/Stores/staff-messaging"

library.add(faCheck, faSearch, faShare, faTimes, faUsers)

const props = defineProps<{ message: StaffMessage | null; slack?: { channelId: number; ts: string; preview: string } | null }>()
const emit = defineEmits<{ close: [] }>()

const store = useStaffMessaging()
const myId = computed(() => (usePage().props as any)?.auth?.user?.id as number | undefined)
const query = ref("")
const chosenUlid = ref<string | null>(null)
const isSending = ref(false)
const error = ref<string | null>(null)

const visible = computed({
    get: () => !!props.message || !!props.slack,
    set: (open: boolean) => !open && emit("close"),
})

const forwardKeys = new Map<string, string>()
const keyFor = (target: string) => {
    const place = `${props.message?.id ?? `${props.slack?.channelId}:${props.slack?.ts}`}:${target}`
    const key = forwardKeys.get(place) ?? crypto.randomUUID()
    forwardKeys.set(place, key)
    return key
}

watch(() => props.message?.id ?? props.slack?.ts, () => {
    query.value = ""
    chosenUlid.value = null
    error.value = null
})

const othersIn = (conversation: StaffConversation) => conversation.participants.filter((participant) => participant.id !== myId.value)
const titleOf = (conversation: StaffConversation) => conversation.name || othersIn(conversation).map((participant) => nameFor(participant.id, participant.name)).join(", ")
const otherIdOf = (conversation: StaffConversation) => (conversation.type === "dm" ? othersIn(conversation)[0]?.id ?? null : null)

const targets = computed(() => {
    const typed = query.value.trim().toLowerCase()

    return store.conversations
        .filter((conversation) => !conversation.context_type && !conversation.my_left_at && !conversation.team?.is_archived && !conversation.is_alerts_feed)
        .filter((conversation) => !typed || titleOf(conversation).toLowerCase().includes(typed))
        .sort((a, b) => Date.parse(b.last_message_at ?? "") - Date.parse(a.last_message_at ?? "") || 0)
        .slice(0, 50)
})

const preview = computed(() => {
    if (props.slack) return props.slack.preview || ctrans("Attachment")
    const message = props.message
    if (!message) return ""
    if (message.body?.trim()) return message.plain ?? message.body
    return message.attachments?.length || message.file ? ctrans("Attachment") : ctrans("Image")
})

const forward = async () => {
    if ((!props.message && !props.slack) || !chosenUlid.value) return
    isSending.value = true
    error.value = null
    try {
        if (props.slack) {
            await axios.post(route("grp.chat.staff.slack.forward", { slackChannel: props.slack.channelId }), { ts: props.slack.ts, conversation: chosenUlid.value, idempotency_key: keyFor(chosenUlid.value) })
        } else if (props.message) {
            await axios.post(route("grp.chat.staff.messages.forward", props.message.id), { conversation: chosenUlid.value, idempotency_key: keyFor(chosenUlid.value) })
        }
        forwardKeys.clear()
        emit("close")
    } catch (failure: any) {
        error.value = failure?.response?.status === 403 ? ctrans("You can't write in that chat.") : failure?.response?.data?.message ?? ctrans("Could not forward the message. Try again.")
    } finally {
        isSending.value = false
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('Forward message')" :style="{ width: '28rem' }" :breakpoints="{ '640px': '94vw' }">
        <div class="space-y-3 text-sm">
            <p class="line-clamp-3 whitespace-pre-line break-words rounded-md border-l-[3px] border-[var(--app-accent)] bg-gray-50 px-2.5 py-1.5 text-[13px] text-gray-700">{{ preview }}</p>
            <label class="relative block">
                <FontAwesomeIcon icon="fal fa-search" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-gray-400" fixed-width aria-hidden="true" />
                <InputText v-model="query" class="w-full !pl-8 !text-sm" :placeholder="ctrans('Find a chat…')" :aria-label="ctrans('Find a chat')" autofocus />
            </label>
            <div class="max-h-72 overflow-y-auto" role="listbox" :aria-label="ctrans('Chats')">
                <button
                    v-for="conversation in targets"
                    :key="conversation.ulid"
                    type="button"
                    role="option"
                    :aria-selected="chosenUlid === conversation.ulid"
                    class="flex w-full items-center gap-x-2.5 rounded-lg px-2 py-1.5 text-left transition-colors"
                    :class="chosenUlid === conversation.ulid ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]' : 'hover:bg-gray-50'"
                    @click="chosenUlid = conversation.ulid"
                    @dblclick="chosenUlid = conversation.ulid; forward()">
                    <span class="relative flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-200 text-[13px] font-bold text-gray-700">
                        <Image v-if="conversation.type === 'dm' && othersIn(conversation)[0]?.avatar" :src="othersIn(conversation)[0].avatar" :alt="titleOf(conversation)" image-cover />
                        <FontAwesomeIcon v-else-if="conversation.type !== 'dm'" icon="fal fa-users" fixed-width aria-hidden="true" />
                        <template v-else>{{ titleOf(conversation).charAt(0).toUpperCase() }}</template>
                        <StaffPresenceDot v-if="otherIdOf(conversation)" class="absolute -bottom-0.5 -right-0.5" ring="ring-white" :user-id="otherIdOf(conversation)" />
                    </span>
                    <span class="min-w-0 flex-1 truncate font-medium">{{ titleOf(conversation) }}</span>
                    <FontAwesomeIcon v-if="chosenUlid === conversation.ulid" icon="fal fa-check" class="shrink-0" fixed-width aria-hidden="true" />
                </button>
                <p v-if="!targets.length" class="px-2 py-4 text-center text-xs text-gray-500">{{ ctrans("No chat matches") }}</p>
            </div>
            <p class="text-xs text-gray-500">{{ ctrans("It arrives marked Forwarded. Who wrote it and where it came from are not shown.") }}</p>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Forward')" :loading="isSending" :disabled="!chosenUlid || isSending" @click="forward">
                    <template #icon><FontAwesomeIcon icon="fal fa-share" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
