<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue"
import type { SlackMessage } from "../api/types"
import { firstProblemOf, loadSlackPins, loadSlackThread } from "../api/verba"
import { faTimes } from "../icons"
import { t, tp } from "../i18n"
import { openSlackThread, refreshSlackChannel, slackLiveTicks, verba } from "../state/verba"
import { useDropZone } from "../state/dropZone"
import Composer from "./Composer.vue"
import Icon from "./Icon.vue"
import SlackMessageItem from "./SlackMessageItem.vue"

const props = defineProps<{ channelId: number, mode: "thread" | "pins", threadTs?: string | null, focusReply?: { ts: string } | null, writeBlockedReason?: string | null }>()
const emit = defineEmits<{ close: [], edit: [message: SlackMessage], remove: [message: SlackMessage], forward: [message: SlackMessage], versions: [message: SlackMessage], jump: [ts: string], person: [userId: number], record: [kind: "task" | "ticket" | "add", message: SlackMessage], remind: [message: SlackMessage, when: "hour" | "tomorrow" | "choose"] }>()

const parent = ref<SlackMessage | null>(null)
const composer = ref<InstanceType<typeof Composer> | null>(null)
const canDropFiles = computed(() => props.mode === "thread" && !!props.threadTs && !props.writeBlockedReason)

const { isDragging, onDragOver, onDragLeave, onDrop } = useDropZone(canDropFiles, (files) => composer.value?.dropFiles(files))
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
const problem = ref<string | null>(null)
const content = ref<HTMLElement | null>(null)
const MAX_PAGES_TO_REPLY = 40
let loadedThread: string | null = null
let lastLoad: Promise<void> = Promise.resolve()
let isReloadWaiting = false

function load(more = false) {
    return (lastLoad = lastLoad.then(() => loadNow(more)))
}

async function reloadOnce() {
    if (isReloadWaiting) {
        return
    }
    isReloadWaiting = true
    await lastLoad
    isReloadWaiting = false
    await load()
}

async function loadNow(more: boolean) {
    problem.value = null
    try {
        if (props.mode === "pins") {
            pins.value = await loadSlackPins(props.channelId)
            return
        }
        if (!props.threadTs) {
            return
        }
        const { channelId, threadTs } = props
        const thread = `${channelId}:${threadTs}`
        const isSameThread = loadedThread === thread
        if (more && (!isSameThread || !nextCursor.value)) {
            return
        }
        const wasComplete = isSameThread && !nextCursor.value
        const lastShownTs = isSameThread ? Number(replies.value.at(-1)?.ts ?? 0) : 0
        const loaded: SlackMessage[] = []
        let cursor = more ? nextCursor.value : null
        let newParent: SlackMessage | null = null
        do {
            const page = await loadSlackThread(channelId, threadTs, cursor)
            if (channelId !== props.channelId || threadTs !== props.threadTs) {
                return
            }
            newParent = page.parent ?? newParent
            loaded.push(...page.replies)
            cursor = page.next_cursor
        } while (!more && cursor && (wasComplete || Number(loaded.at(-1)?.ts ?? 0) < lastShownTs))
        parent.value = newParent ?? parent.value
        replies.value = more ? [...replies.value, ...loaded] : loaded
        nextCursor.value = cursor
        loadedThread = thread
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function showFocusedReply() {
    const target = props.focusReply
    if (!target || problem.value) {
        return
    }
    for (let page = 0; page < MAX_PAGES_TO_REPLY && nextCursor.value && !replies.value.some((reply) => reply.ts === target.ts); page += 1) {
        await load(true)
        if (problem.value || props.focusReply !== target) {
            return
        }
    }
    if (props.focusReply !== target || !replies.value.some((reply) => reply.ts === target.ts)) {
        return
    }
    verba.highlightedSlackTs = target.ts
    await nextTick()
    content.value?.querySelector(`[data-slack-ts="${target.ts}"]`)?.scrollIntoView({ block: "center" })
}

async function onThreadSent() {
    await load()
    await refreshSlackChannel(props.channelId)
}

watch(() => [props.channelId, props.mode, props.threadTs, props.focusReply], async () => {
    await load()
    await showFocusedReply()
}, { immediate: true })

let liveTimer: ReturnType<typeof setTimeout> | undefined
watch(() => slackLiveTicks[props.channelId], () => {
    clearTimeout(liveTimer)
    liveTimer = setTimeout(() => void reloadOnce(), 400)
})
watch(() => (props.mode === "thread" && props.threadTs ? { channelId: props.channelId, ts: props.threadTs } : null), (thread) => (openSlackThread.value = thread), { immediate: true })
onBeforeUnmount(() => {
    clearTimeout(liveTimer)
    openSlackThread.value = null
})

defineExpose({ reload: () => load() })
</script>

<template>
    <aside class="panel" @dragover.prevent.stop="onDragOver" @dragleave="onDragLeave" @drop.prevent.stop="onDrop" :aria-label="mode === 'thread' ? t('Thread') : t('Pinned messages')">
        <header>
            <strong>{{ mode === "thread" ? t("Thread") : t("Pinned (:count)", { count: pins.length }) }}</strong>
            <button type="button" class="icon-button" :aria-label="t('Close')" @click="emit('close')"><Icon :icon="faTimes" /></button>
        </header>
        <div ref="content" class="content">
            <p v-if="problem" class="problem">{{ problem }}</p>
            <template v-if="mode === 'thread'">
                <SlackMessageItem v-if="parent" :message="parent" :channel-id="channelId" in-thread @updated="keepUpdated" @edit="emit('edit', $event)" @remove="emit('remove', $event)" @forward="emit('forward', $event)" @versions="emit('versions', $event)" @person="emit('person', $event)" @record="(kind, message) => emit('record', kind, message)" @remind="(message, when) => emit('remind', message, when)" />
                <p class="divider">{{ tp("1 reply", ":count replies", replies.length) }}</p>
                <SlackMessageItem v-for="message in replies" :key="message.ts" :message="message" :channel-id="channelId" in-thread @updated="keepUpdated" @edit="emit('edit', $event)" @remove="emit('remove', $event)" @forward="emit('forward', $event)" @versions="emit('versions', $event)" @person="emit('person', $event)" @record="(kind, message) => emit('record', kind, message)" @remind="(message, when) => emit('remind', message, when)" />
                <button v-if="nextCursor" type="button" class="button" @click="load(true)">{{ t("Show more replies") }}</button>
            </template>
            <template v-else>
                <button v-for="message in pins" :key="message.ts" type="button" class="pin" @click="emit('jump', message.ts)">
                    <SlackMessageItem :message="message" :channel-id="channelId" in-thread @updated="keepUpdated" @edit="emit('edit', $event)" @remove="emit('remove', $event)" @forward="emit('forward', $event)" @versions="emit('versions', $event)" @record="(kind, message) => emit('record', kind, message)" @remind="(message, when) => emit('remind', message, when)" />
                </button>
                <p v-if="!pins.length" class="muted-text">{{ t("Nothing is pinned here.") }}</p>
            </template>
        </div>
        <Composer v-if="mode === 'thread' && threadTs" ref="composer" :channel-id="channelId" :placeholder="t('Reply…')" :thread-ts="threadTs" :write-blocked-reason="writeBlockedReason" @thread-sent="onThreadSent" />
        <div v-if="isDragging" class="drop-zone">{{ t("Drop to attach") }}</div>
    </aside>
</template>

<style scoped>
.panel {
    position: relative;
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

.drop-zone {
    position: absolute;
    inset: 8px;
    border: 2px dashed var(--desk-accent);
    border-radius: 12px;
    background: color-mix(in srgb, var(--desk-accent) 8%, transparent);
    display: grid;
    place-items: center;
    font-weight: 900;
    color: var(--desk-accent);
    pointer-events: none;
}
</style>
