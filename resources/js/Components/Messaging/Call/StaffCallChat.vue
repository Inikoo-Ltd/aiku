<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from "vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPaperPlane } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { MAX_CHAT_LENGTH, chatParts, continuesPrevious, senderColour, type CallChatMessage } from "@/Components/Messaging/Call/staffCallChat"

library.add(faPaperPlane)

const props = defineProps<{
    messages: CallChatMessage[]
    error: string | null
    disabled: boolean
}>()

const emit = defineEmits<{ send: [] }>()

const draft = defineModel<string>("draft", { required: true })
const list = ref<HTMLElement | null>(null)

const scrollToEnd = () => nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight }))

watch(() => props.messages.at(-1)?.id, () => {
    const element = list.value
    const isAtEnd = !element || element.scrollHeight - element.scrollTop - element.clientHeight < 80
    if (isAtEnd || props.messages.at(-1)?.isMine) scrollToEnd()
})

const sendOnEnter = (event: KeyboardEvent) => {
    if (event.shiftKey || event.isComposing) return
    event.preventDefault()
    emit("send")
}

const timeOf = (at: Date) => at.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })

onMounted(scrollToEnd)
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-2">
        <div ref="list" class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto px-1" role="log" :aria-label="ctrans('Meeting chat')">
            <p class="text-xs text-gray-400">{{ ctrans("Everyone in the call can read this, guests included. Messages are not saved: people who join later don't see earlier ones, and they are gone when you leave.") }}</p>
            <div
                v-for="(message, index) in messages"
                :key="message.id"
                class="flex items-end gap-2"
                :class="[message.isMine ? 'flex-row-reverse' : 'flex-row', continuesPrevious(messages, index) ? '-mt-1' : 'mt-1']">
                <span
                    v-if="!message.isMine"
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-gray-900"
                    :class="continuesPrevious(messages, index + 1) && 'invisible'"
                    :style="{ backgroundColor: senderColour(message.identity) }"
                    aria-hidden="true">{{ (message.name || "?").charAt(0).toUpperCase() }}</span>
                <div class="flex min-w-0 max-w-[85%] flex-col" :class="message.isMine ? 'items-end' : 'items-start'">
                    <p v-if="!continuesPrevious(messages, index)" class="mb-0.5 flex items-center gap-1 px-1 text-[11px] text-gray-400">
                        <span v-if="!message.isMine" class="truncate font-semibold" :style="{ color: senderColour(message.identity) }">{{ message.name }}</span>
                        <span v-if="message.isGuest" class="shrink-0 rounded bg-white/20 px-1 text-[10px] uppercase text-white">{{ ctrans("Guest") }}</span>
                        <span class="shrink-0">{{ timeOf(message.at) }}</span>
                    </p>
                    <p
                        class="whitespace-pre-wrap rounded-2xl px-3 py-1.5 [overflow-wrap:anywhere]"
                        :class="message.isMine ? 'rounded-br-md bg-[var(--app-accent)] text-[var(--app-accent-text)]' : 'rounded-bl-md bg-white/10 text-gray-100'">
                        <span v-if="!message.isMine" class="sr-only">{{ message.name }}: </span><template v-for="(part, partIndex) in chatParts(message.text)" :key="partIndex"><a v-if="part.href" :href="part.href" target="_blank" rel="noopener noreferrer nofollow" class="underline">{{ part.text }}</a><template v-else>{{ part.text }}</template></template>
                    </p>
                </div>
            </div>
        </div>
        <p v-if="error" class="shrink-0 px-1 text-xs text-red-300" role="alert">{{ error }}</p>
        <form class="flex shrink-0 items-end gap-2" @submit.prevent="emit('send')">
            <Textarea
                v-model="draft"
                rows="2"
                :maxlength="MAX_CHAT_LENGTH"
                :placeholder="ctrans('Message everyone')"
                :aria-label="ctrans('Message everyone')"
                class="min-w-0 flex-1 resize-none !text-base md:!text-sm"
                @keydown.enter="sendOnEnter" />
            <button
                type="submit"
                :disabled="disabled || !draft.trim()"
                :aria-label="ctrans('Send')"
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--app-accent)] text-[var(--app-accent-text)] transition duration-200 hover:bg-[var(--app-accent-strong)] disabled:opacity-40">
                <FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" />
            </button>
        </form>
    </div>
</template>
