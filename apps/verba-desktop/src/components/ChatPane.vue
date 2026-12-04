<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, ref, watch } from "vue"
import type { Message } from "../api/types"
import { avatarColourFor, dayOf, initialsOf, plainTextOf, timeOf } from "../state/messageText"
import { activeConversation, conversationTitle, sendToActiveConversation, verba } from "../state/verba"
import VerbaLogo from "./VerbaLogo.vue"

interface MessageRow {
    message: Message
    text: string
    isMine: boolean
    day: string | null
}

const draft = ref("")
const isSending = ref(false)
const sendProblem = ref<string | null>(null)
const scroller = ref<HTMLElement | null>(null)

const isBubbles = computed(() => verba.settings?.wallpaper.stored.style === "bubbles")
const ownOnRight = computed(() => isBubbles.value && verba.settings?.wallpaper.stored.own_side === "right")

const rows = computed<MessageRow[]>(() => {
    const messages = activeConversation.value ? verba.messages[activeConversation.value.ulid] ?? [] : []
    let previousDay = ""
    return messages.map((message) => {
        const day = dayOf(message.created_at)
        const isNewDay = day !== previousDay
        previousDay = day
        return { message, text: plainTextOf(message.body), isMine: message.user_id === verba.myId, day: isNewDay ? day : null }
    })
})

const subtitle = computed(() => {
    const conversation = activeConversation.value
    if (!conversation) {
        return ""
    }
    if (conversation.context_label) {
        return "V·Ops chat"
    }
    return conversation.type === "dm" ? "Direct message" : `${conversation.participants.length} people`
})

function attachmentsOf(message: Message) {
    return [...(message.file ? [message.file] : []), ...(message.attachments ?? [])]
}

function reactionsOf(message: Message): { emoji: string, count: number }[] {
    if (!message.reactions || Array.isArray(message.reactions)) {
        return []
    }
    return Object.entries(message.reactions).map(([emoji, userIds]) => ({ emoji, count: userIds.length }))
}

async function scrollToNewest() {
    await nextTick()
    scroller.value?.scrollTo({ top: scroller.value.scrollHeight })
}

watch(() => [verba.activeUlid, rows.value.length], scrollToNewest)

async function send() {
    const text = draft.value
    if (!text.trim() || isSending.value) {
        return
    }
    isSending.value = true
    sendProblem.value = null
    try {
        await sendToActiveConversation(text)
        draft.value = ""
    } catch (error) {
        sendProblem.value = `Not sent: ${(error as Error).message}. Your message is still in the box.`
    } finally {
        isSending.value = false
    }
}

function onComposerKey(event: KeyboardEvent) {
    if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault()
        void send()
    }
}
</script>

<template>
    <main v-if="!activeConversation" class="chat empty">
        <VerbaLogo :has-unread="true" class="empty-logo" />
        <p>Pick a chat on the left.</p>
    </main>
    <main v-else class="chat">
        <header class="chat-head">
            <span class="head-mark">{{ activeConversation.type === "dm" ? initialsOf(conversationTitle(activeConversation)) : "#" }}</span>
            <div class="head-text">
                <strong>{{ conversationTitle(activeConversation) }}</strong>
                <span>{{ subtitle }}</span>
            </div>
        </header>

        <div ref="scroller" class="messages">
            <p v-if="verba.isLoadingMessages && !rows.length" class="notice">Loading messages…</p>
            <template v-for="row in rows" :key="row.message.id">
                <div v-if="row.day" class="day">{{ row.day }}</div>
                <article class="message" :class="{ bubbles: isBubbles, mine: row.isMine, right: ownOnRight && row.isMine }">
                    <span v-if="!(ownOnRight && row.isMine)" class="avatar" :style="{ background: avatarColourFor(row.message.user_id) }">{{ initialsOf(row.message.user_name) }}</span>
                    <div class="body">
                        <div class="meta"><strong>{{ row.message.user_name }}</strong><span>{{ timeOf(row.message.created_at) }}</span></div>
                        <p v-if="row.message.is_forwarded" class="forwarded">Forwarded</p>
                        <blockquote v-if="row.message.reply_to" class="reply">{{ row.message.reply_to.user_name }}: {{ plainTextOf(row.message.reply_to.text) }}</blockquote>
                        <p v-if="row.text" class="text">{{ row.text }}</p>
                        <p v-if="row.message.voice" class="attachment">Voice note</p>
                        <p v-if="row.message.call" class="attachment">Call</p>
                        <img v-if="row.message.gif_url" :src="row.message.gif_url" alt="GIF" class="gif">
                        <a v-for="file in attachmentsOf(row.message)" :key="file.id" :href="file.url" class="attachment" @click.prevent="openUrl(file.url)">{{ file.name }}</a>
                        <div v-if="reactionsOf(row.message).length" class="reactions">
                            <span v-for="reaction in reactionsOf(row.message)" :key="reaction.emoji">{{ reaction.emoji }} {{ reaction.count }}</span>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <form class="composer" @submit.prevent="send">
            <p v-if="sendProblem" class="send-problem" role="alert">{{ sendProblem }}</p>
            <div class="box">
                <textarea v-model="draft" :placeholder="`Message ${conversationTitle(activeConversation)}`" aria-label="Message" rows="2" @keydown="onComposerKey" />
                <button type="submit" class="send" :disabled="!draft.trim() || isSending" aria-label="Send">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12l16-8-6 16-2-7z" /></svg>
                </button>
            </div>
        </form>
    </main>
</template>

<style scoped>
.chat {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    background: #ffffff;
}

.chat.empty {
    align-items: center;
    justify-content: center;
    color: var(--chat-muted);
}

.empty-logo {
    font-size: 64px;
}

.chat-head {
    height: 58px;
    flex: none;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 16px;
    border-bottom: 1px solid var(--chat-line);
}

.head-mark {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    background: var(--desk-accent);
    color: #ffffff;
    font-weight: 900;
    display: grid;
    place-items: center;
}

.head-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.head-text strong {
    font-size: 17px;
    font-weight: 900;
}

.head-text span {
    font-size: 12px;
    color: var(--chat-muted);
}

.messages {
    flex: 1;
    overflow: auto;
    padding: 18px 24px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.notice {
    color: var(--chat-muted);
}

.day {
    align-self: center;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
    border: 1px solid var(--chat-line);
    border-radius: 999px;
    padding: 3px 12px;
}

.message {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}

.message.right {
    flex-direction: row-reverse;
}

.avatar {
    width: 36px;
    height: 36px;
    flex: none;
    border-radius: 8px;
    color: #ffffff;
    font-weight: 900;
    font-size: 13px;
    display: grid;
    place-items: center;
}

.body {
    flex: 1;
    min-width: 0;
}

.message.bubbles .body {
    flex: 0 1 auto;
    max-width: 70%;
    padding: 8px 12px;
    border-radius: 12px;
    background: #f4f3f7;
}

.message.bubbles.mine .body {
    background: var(--desk-own-bubble);
}

.meta {
    display: flex;
    gap: 8px;
    align-items: baseline;
}

.meta strong {
    font-size: 14px;
}

.meta span,
.forwarded {
    font-size: 12px;
    color: var(--chat-muted);
}

.forwarded {
    margin: 2px 0 0;
}

.text {
    margin: 2px 0 0;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.reply {
    margin: 4px 0;
    padding: 2px 8px;
    border-left: 3px solid var(--desk-accent);
    color: var(--chat-muted);
    font-size: 13px;
}

.attachment {
    display: inline-block;
    margin: 6px 6px 0 0;
    padding: 6px 10px;
    border: 1px solid #e3e3e6;
    border-radius: 8px;
    font-size: 13px;
    color: #1264a3;
}

.gif {
    display: block;
    max-width: 240px;
    margin-top: 6px;
    border-radius: 8px;
}

.reactions {
    display: flex;
    gap: 6px;
    margin-top: 4px;
}

.reactions span {
    font-size: 12px;
    border: 1px solid #d6e4f5;
    background: #eef5fc;
    border-radius: 999px;
    padding: 1px 8px;
}

.composer {
    padding: 0 24px 18px;
}

.send-problem {
    margin: 0 0 6px;
    color: #b4233f;
    font-size: 13px;
}

.box {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    border: 1px solid #bdbcc4;
    border-radius: 10px;
    padding: 8px;
}

.box textarea {
    flex: 1;
    border: 0;
    resize: none;
    outline: none;
    padding: 4px 6px;
}

.send {
    width: 36px;
    height: 32px;
    border: 0;
    border-radius: 6px;
    background: #007a5a;
    color: #ffffff;
    display: grid;
    place-items: center;
}

.send:disabled {
    background: #c8c7cd;
    cursor: default;
}

.send svg {
    width: 18px;
    height: 18px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linejoin: round;
}
</style>
