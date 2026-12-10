<script setup lang="ts">
import { ref, watch } from "vue"
import type { SlackMessage } from "../api/types"
import { firstProblemOf, loadSlackPins, loadSlackThread, postSlackMessage } from "../api/verba"
import { faTimes } from "../icons"
import { t, tp } from "../i18n"
import { refreshSlackChannel } from "../state/verba"
import Icon from "./Icon.vue"
import SlackMessageItem from "./SlackMessageItem.vue"

const props = defineProps<{ channelId: number, mode: "thread" | "pins", threadTs?: string | null }>()
const emit = defineEmits<{ close: [], edit: [message: SlackMessage], remove: [message: SlackMessage], versions: [message: SlackMessage], jump: [ts: string], person: [userId: number] }>()

const parent = ref<SlackMessage | null>(null)
const replies = ref<SlackMessage[]>([])
const pins = ref<SlackMessage[]>([])

function keepUpdated(updated: SlackMessage) {
    if (parent.value?.ts === updated.ts) {
        parent.value = updated
    }
    replies.value = replies.value.map((message) => (message.ts === updated.ts ? updated : message))
    pins.value = updated.is_pinned === false ? pins.value.filter((message) => message.ts !== updated.ts) : pins.value.map((message) => (message.ts === updated.ts ? updated : message))
}
const nextCursor = ref<string | null>(null)
const draft = ref("")
const alsoToChannel = ref(false)
const isSending = ref(false)
const problem = ref<string | null>(null)

async function load(more = false) {
    problem.value = null
    try {
        if (props.mode === "pins") {
            pins.value = await loadSlackPins(props.channelId)
            return
        }
        if (!props.threadTs) {
            return
        }
        const page = await loadSlackThread(props.channelId, props.threadTs, more ? nextCursor.value : null)
        if (page.parent) {
            parent.value = page.parent
        }
        replies.value = more ? [...replies.value, ...page.replies] : page.replies
        nextCursor.value = page.next_cursor
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function reply() {
    const text = draft.value.trim()
    if (!text || !props.threadTs || isSending.value) {
        return
    }
    isSending.value = true
    problem.value = null
    try {
        await postSlackMessage(props.channelId, text, { threadTs: props.threadTs, alsoToChannel: alsoToChannel.value, notifyEveryone: /(^|\s)@(channel|here|everyone)\b/.test(text) })
        draft.value = ""
        alsoToChannel.value = false
        await load()
        await refreshSlackChannel(props.channelId)
    } catch (error) {
        problem.value = t("Not sent: :reason", { reason: firstProblemOf(error) })
    } finally {
        isSending.value = false
    }
}

function onKeydown(event: KeyboardEvent) {
    if (event.isComposing || event.keyCode === 229) {
        return
    }
    if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault()
        void reply()
    }
}

watch(() => [props.channelId, props.mode, props.threadTs], () => void load(), { immediate: true })

defineExpose({ reload: () => load() })
</script>

<template>
    <aside class="panel" :aria-label="mode === 'thread' ? t('Thread') : t('Pinned messages')">
        <header>
            <strong>{{ mode === "thread" ? t("Thread") : t("Pinned (:count)", { count: pins.length }) }}</strong>
            <button type="button" class="icon-button" :aria-label="t('Close')" @click="emit('close')"><Icon :icon="faTimes" /></button>
        </header>
        <div class="content">
            <p v-if="problem" class="problem">{{ problem }}</p>
            <template v-if="mode === 'thread'">
                <SlackMessageItem v-if="parent" :message="parent" :channel-id="channelId" in-thread @updated="keepUpdated" @edit="emit('edit', $event)" @remove="emit('remove', $event)" @versions="emit('versions', $event)" @person="emit('person', $event)" />
                <p class="divider">{{ tp("1 reply", ":count replies", replies.length) }}</p>
                <SlackMessageItem v-for="message in replies" :key="message.ts" :message="message" :channel-id="channelId" in-thread @updated="keepUpdated" @edit="emit('edit', $event)" @remove="emit('remove', $event)" @versions="emit('versions', $event)" @person="emit('person', $event)" />
                <button v-if="nextCursor" type="button" class="button" @click="load(true)">{{ t("Show more replies") }}</button>
            </template>
            <template v-else>
                <button v-for="message in pins" :key="message.ts" type="button" class="pin" @click="emit('jump', message.ts)">
                    <SlackMessageItem :message="message" :channel-id="channelId" in-thread @updated="keepUpdated" />
                </button>
                <p v-if="!pins.length" class="muted-text">{{ t("Nothing is pinned here.") }}</p>
            </template>
        </div>
        <form v-if="mode === 'thread'" class="reply" @submit.prevent="reply">
            <textarea v-model="draft" rows="2" :placeholder="t('Reply…')" :aria-label="t('Reply in thread')" @keydown="onKeydown" />
            <div class="reply-tools">
                <label><input v-model="alsoToChannel" type="checkbox"> {{ t("Also send to channel") }}</label>
                <button type="submit" class="button primary" :disabled="!draft.trim() || isSending">{{ t("Reply") }}</button>
            </div>
        </form>
    </aside>
</template>

<style scoped>
.panel {
    width: 360px;
    flex: none;
    border-left: 1px solid var(--chat-line);
    display: flex;
    flex-direction: column;
    background: var(--surface);
}

header {
    height: 58px;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 10px 0 16px;
    border-bottom: 1px solid var(--chat-line);
}

.content {
    flex: 1;
    overflow: auto;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.divider {
    margin: 0;
    font-size: 12px;
    color: var(--chat-muted);
    border-bottom: 1px solid var(--chat-line);
    padding-bottom: 4px;
}

.pin {
    border: 1px solid var(--chat-line);
    background: var(--surface);
    border-radius: 8px;
    padding: 8px 12px;
    text-align: left;
}

.reply {
    padding: 10px 12px 12px;
    border-top: 1px solid var(--chat-line);
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.reply textarea {
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 8px 10px;
    resize: none;
}

.reply-tools {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
}

.reply-tools label {
    display: flex;
    gap: 6px;
    align-items: center;
}
</style>
