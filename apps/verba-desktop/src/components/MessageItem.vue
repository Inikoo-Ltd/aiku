<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref } from "vue"
import { downloadFile } from "../api/media"
import { decideApproval, firstProblemOf, shareAnswer } from "../api/verba"
import type { FileAttachment, Message } from "../api/types"
import { plainTextOf, timeOf } from "../state/messageText"
import { renderMrkdwn } from "../state/mrkdwn"
import { activeConversation, discardLocalMessage, nicknameOf, react, retryLocalMessage, verba } from "../state/verba"
import { faExclamationCircle, faPaperclip, faRedo } from "../icons"
import { faAlarmClock, faCheck, faCheckDouble, faCommentDots, faCopy, faEllipsisV, faLanguage, faLifeRing, faPlus, faShare, faSmilePlus, faTasks } from "../icons"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import PersonAvatar from "./PersonAvatar.vue"
import Icon from "./Icon.vue"
import SignedMedia from "./SignedMedia.vue"
import { hoverPerson, leavePerson } from "../state/personHover"

const props = defineProps<{ message: Message, isBubbles: boolean, ownOnRight: boolean, isContinuation?: boolean }>()
const emit = defineEmits<{ person: [userId: number], reply: [message: Message], forward: [message: Message], record: [kind: "task" | "ticket" | "add", message: Message], remind: [message: Message, when: "hour" | "tomorrow" | "choose"] }>()

const QUICK_REACTIONS = ["✅", "👀", "🙌"]

const isMine = computed(() => props.message.user_id === verba.myId)
const authorAvatar = computed(() => {
    const participant = activeConversation.value?.participants.find((candidate) => candidate.id === props.message.user_id)
    return participant?.avatar?.original ?? verba.avatars[String(props.message.user_id)]?.original ?? null
})
const isOnRight = computed(() => props.ownOnRight && isMine.value)
const isPickerOpen = ref(false)
const isMenuOpen = ref(false)
const showOriginal = ref(false)
const menuButton = ref<HTMLElement | null>(null)
const pickerButton = ref<HTMLElement | null>(null)
const menuPoint = ref<{ x: number, y: number } | null>(null)
const pickerPoint = ref<{ x: number, y: number } | null>(null)
const problem = ref<string | null>(null)

const translation = computed(() => {
    const translations = props.message.translations
    if (!translations || Array.isArray(translations) || isMine.value) {
        return null
    }
    const text = Object.values(translations).find((candidate) => candidate && candidate !== props.message.body)
    return text ?? null
})

const shownText = computed(() => plainTextOf(translation.value && !showOriginal.value ? translation.value : props.message.body))
const html = computed(() => (props.message.gif_url && shownText.value === props.message.gif_url ? "" : renderMrkdwn(shownText.value)))

const reactions = computed(() => {
    const value = props.message.reactions
    if (!value || Array.isArray(value)) {
        return []
    }
    return Object.entries(value).map(([emoji, userIds]) => ({ emoji, count: userIds.length, isMine: userIds.includes(verba.myId) }))
})

const files = computed<FileAttachment[]>(() => [...(props.message.file ? [props.message.file] : []), ...(props.message.attachments ?? [])])

const tick = computed(() => {
    const conversation = activeConversation.value
    if (!isMine.value || !conversation || !props.message.created_at) {
        return null
    }
    const sentAt = props.message.created_at
    const others = conversation.participants.filter((participant) => participant.id !== verba.myId)
    if (!others.length) {
        return null
    }
    const readers = others.filter((participant) => (participant.last_read_at ?? "") >= sentAt).length
    if (readers === others.length) {
        return { label: others.length > 1 ? "Read by everyone" : "Read", isDouble: true, isRead: true }
    }
    if (others.length > 1 && readers > 0) {
        return { label: `${readers} of ${others.length} read`, isDouble: true, isRead: false }
    }
    const delivered = others.every((participant) => (participant.last_delivered_at ?? "") >= sentAt)
    return delivered ? { label: "Received", isDouble: true, isRead: false } : { label: "Sent", isDouble: false, isRead: false }
})

async function reactWith(emoji: string) {
    isPickerOpen.value = false
    problem.value = null
    try {
        await react(props.message, emoji)
    } catch (error) {
        problem.value = `Reaction not saved. ${firstProblemOf(error)}`
    }
}

function choose(action: () => unknown) {
    isMenuOpen.value = false
    void action()
}

function openMenu(point: { x: number, y: number } | null) {
    isPickerOpen.value = false
    menuPoint.value = point
    isMenuOpen.value = true
}

function openPicker() {
    isMenuOpen.value = false
    pickerPoint.value = null
    isPickerOpen.value = true
}

function openPickerFromMenu() {
    pickerPoint.value = menuPoint.value
    isMenuOpen.value = false
    isPickerOpen.value = true
}

function onContextMenu(event: MouseEvent) {
    if (props.message.local_state || window.getSelection()?.toString()) {
        return
    }
    event.preventDefault()
    openMenu({ x: event.clientX, y: event.clientY })
}

const copyText = () => navigator.clipboard.writeText(shownText.value)

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function onBodyClick(event: MouseEvent) {
    const link = (event.target as HTMLElement).closest("a[data-external]") as HTMLAnchorElement | null
    if (link) {
        event.preventDefault()
        void openUrl(link.href)
    }
}

const fileSize = (bytes?: number | null) => (bytes ? (bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`) : "")
</script>

<template>
    <article class="message" :class="{ bubbles: isBubbles, mine: isMine, right: isOnRight, highlighted: verba.highlightedMessageId === message.id, 'menu-open': isMenuOpen || isPickerOpen, 'local-sending': message.local_state === 'sending', continued: isContinuation }" :data-message-id="message.id" @contextmenu="onContextMenu">
        <span v-if="!isOnRight && isContinuation" class="gutter-time">{{ timeOf(message.created_at) }}</span>
        <PersonAvatar v-else-if="!isOnRight" class="hoverable" :name="message.user_name" :url="authorAvatar" :colour-id="message.user_id" @mouseenter="hoverPerson($event, message.user_id)" @mouseleave="leavePerson" @click="emit('person', message.user_id)" />
        <div class="body">
            <div v-if="!isContinuation || isBubbles" class="meta">
                <button type="button" class="author" @mouseenter="hoverPerson($event, message.user_id)" @mouseleave="leavePerson" @click="emit('person', message.user_id)">{{ nicknameOf(message.user_id, message.user_name) }}</button>
                <span>{{ timeOf(message.created_at) }}</span>
                <span v-if="message.is_forwarded" class="tag">Forwarded</span>
            </div>
            <blockquote v-if="message.reply_to" class="reply">{{ message.reply_to.user_name }}: {{ plainTextOf(message.reply_to.text) }}</blockquote>
            <div v-if="html" class="text" @click="onBodyClick" v-html="html" />
            <button v-if="translation" type="button" class="translate-toggle" @click="showOriginal = !showOriginal">{{ showOriginal ? "Show translation" : "Show original" }}</button>
            <img v-if="message.gif_url" :src="message.gif_url" alt="GIF" class="gif">
            <img v-if="message.image?.original" :src="message.image.original_2x ?? message.image.original" alt="" class="gif">
            <template v-for="file in files" :key="file.url">
                <SignedMedia v-if="file.is_image" :url="file.thumbnail_url || file.url" kind="image" :alt="file.name" />
                <SignedMedia v-else-if="file.is_video" :url="file.url" kind="video" />
                <button v-else type="button" class="file" @click="downloadFile(file.url, file.name)">
                    <span class="file-kind">{{ (file.name.split(".").pop() ?? "file").slice(0, 4).toUpperCase() }}</span>
                    <span><strong>{{ file.name }}</strong><br><span class="muted-text">{{ fileSize(file.size) }} · Download</span></span>
                </button>
            </template>
            <div v-if="message.voice" class="voice">
                <SignedMedia :url="message.voice.url" kind="audio" />
                <p v-if="message.voice.status === 'transcribing'" class="muted-text">Writing out what was said…</p>
            </div>
            <p v-if="message.call" class="muted-text">Call</p>
            <p v-if="message.question && message.question.status !== 'answered'" class="muted-text">{{ { waiting: "Waiting for Aiku…", working: "Aiku is working on it…", limited: "Aiku could not finish this one.", failed: "Aiku could not answer.", skipped: "Aiku skipped this one." }[message.question.status] }}</p>
            <p v-if="message.question?.is_private && message.question.asker" class="muted-text">Answered privately to {{ message.question.asker }}</p>
            <button v-if="message.assistant?.share" type="button" class="button small-action" @click="run(() => shareAnswer(message.assistant!.share!))">Share where I asked</button>
            <div v-if="message.approval" class="approval">
                <template v-if="message.approval.status === 'pending'">
                    <strong>If you approve, Aiku does exactly this, once:</strong>
                    <p>{{ message.approval.details }}</p>
                    <div class="approval-actions">
                        <button type="button" class="button primary" @click="run(() => decideApproval(message.approval!.ulid, true))">Approve</button>
                        <button type="button" class="button" @click="run(() => decideApproval(message.approval!.ulid, false))">No</button>
                    </div>
                </template>
                <p v-else class="muted-text">{{ { approved: "Approved", declined: "Declined", expired: "Expired" }[message.approval.status] }}</p>
            </div>
            <div v-if="message.local_files?.length" class="local-files">
                <span v-for="name in message.local_files" :key="name" class="local-file"><Icon :icon="faPaperclip" /> {{ name }}</span>
            </div>
            <p v-if="message.local_state === 'sending'" class="local-state"><span class="spinner" /> Sending…</p>
            <p v-else-if="message.local_state === 'failed'" class="local-state failed">
                <Icon :icon="faExclamationCircle" /> Not sent: {{ message.local_error }}
                <button type="button" @click="retryLocalMessage(message.id)"><Icon :icon="faRedo" /> Retry</button>
                <button type="button" @click="discardLocalMessage(message)">Delete</button>
            </p>
            <div v-if="reactions.length || tick" class="footer">
                <button v-for="reaction in reactions" :key="reaction.emoji" type="button" class="reaction" :class="{ mine: reaction.isMine }" @click="reactWith(reaction.emoji)">{{ reaction.emoji }} {{ reaction.count }}</button>
                <span v-if="tick" class="tick" :class="{ read: tick.isRead }" :title="tick.label"><Icon :icon="tick.isDouble ? faCheckDouble : faCheck" /> {{ tick.label }}</span>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
        </div>

        <div v-if="!message.local_state" class="toolbar" :class="{ open: isPickerOpen || isMenuOpen }">
            <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="tool" :aria-label="`React with ${emoji}`" @click="reactWith(emoji)">{{ emoji }}</button>
            <button ref="pickerButton" type="button" class="tool" aria-label="Add reaction" title="Add reaction" @click="openPicker"><Icon :icon="faSmilePlus" /></button>
            <button type="button" class="tool" aria-label="Reply" title="Reply" @click="emit('reply', message)"><Icon :icon="faCommentDots" /></button>
            <button ref="menuButton" type="button" class="tool" aria-label="More actions" title="More actions" @click="openMenu(null)"><Icon :icon="faEllipsisV" /></button>
        </div>
        <FloatingLayer v-if="isPickerOpen" :anchor="pickerButton" :point="pickerPoint" @close="isPickerOpen = false">
            <EmojiPicker @pick="reactWith" @close="isPickerOpen = false" />
        </FloatingLayer>
        <FloatingLayer v-if="isMenuOpen" :anchor="menuPoint ? null : menuButton" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu message-menu" role="menu">
                <div class="quick-row">
                    <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="quick" :aria-label="`React with ${emoji}`" @click="choose(() => reactWith(emoji))">{{ emoji }}</button>
                    <button type="button" class="quick" aria-label="Add reaction" @click="openPickerFromMenu"><Icon :icon="faSmilePlus" /></button>
                </div>
                <hr>
                <button type="button" @click="choose(() => emit('reply', message))"><Icon :icon="faCommentDots" /> Reply</button>
                <button v-if="shownText" type="button" @click="choose(copyText)"><Icon :icon="faCopy" /> Copy text</button>
                <button v-if="!message.voice && !message.call" type="button" @click="choose(() => emit('forward', message))"><Icon :icon="faShare" /> Forward…</button>
                <button v-if="translation" type="button" @click="choose(() => (showOriginal = !showOriginal))"><Icon :icon="faLanguage" /> {{ showOriginal ? "Show translation" : "Show original" }}</button>
                <hr>
                <button type="button" @click="choose(() => emit('record', 'task', message))"><Icon :icon="faTasks" /> Create a task from this message</button>
                <button type="button" @click="choose(() => emit('record', 'ticket', message))"><Icon :icon="faLifeRing" /> Raise a ticket</button>
                <button type="button" @click="choose(() => emit('record', 'add', message))"><Icon :icon="faPlus" /> Add to ticket…</button>
                <hr>
                <button type="button" @click="choose(() => emit('remind', message, 'hour'))"><Icon :icon="faAlarmClock" /> Remind me in an hour</button>
                <button type="button" @click="choose(() => emit('remind', message, 'tomorrow'))"><Icon :icon="faAlarmClock" /> Remind me tomorrow at 9:00</button>
                <button type="button" @click="choose(() => emit('remind', message, 'choose'))"><Icon :icon="faAlarmClock" /> Remind me at a time…</button>
            </div>
        </FloatingLayer>
    </article>
</template>

<style scoped>
.message {
    position: relative;
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 6px 24px;
    margin: 0 -24px;
    transition: background 0.1s;
}

.message.continued {
    padding-top: 1px;
    padding-bottom: 1px;
}

.message.bubbles.continued {
    padding-top: 2px;
}

.message:hover {
    background: var(--chat-hover);
}

.gutter-time {
    width: 36px;
    flex: none;
    font-size: 11px;
    line-height: 22px;
    color: var(--chat-faint);
    text-align: right;
    visibility: hidden;
}

.message:hover .gutter-time {
    visibility: visible;
}

.message.bubbles .gutter-time {
    visibility: hidden;
}

.message.highlighted {
    background: color-mix(in srgb, #f2b705 16%, var(--surface));
    transition: background 1.5s;
}

.message.right {
    flex-direction: row-reverse;
}

.body {
    flex: 1;
    min-width: 0;
}

.message.bubbles .body {
    flex: 0 1 auto;
    max-width: 70%;
    padding: 8px 12px;
    border-radius: 14px;
    background: var(--surface);
    box-shadow: 0 1px 1px rgba(17, 12, 34, 0.06), 0 0 0 1px rgba(17, 12, 34, 0.04);
}

.message.bubbles:hover {
    background: transparent;
}

.message.bubbles.mine .body {
    background: var(--own-bubble, var(--desk-own-bubble));
    color: var(--own-bubble-text, inherit);
}

.message.bubbles.mine .author,
.message.bubbles.mine .meta span {
    color: inherit;
}

.message.bubbles.mine .meta span {
    opacity: 0.62;
}

.meta {
    display: flex;
    gap: 8px;
    align-items: baseline;
    line-height: 1.3;
}

.meta span {
    font-size: 12px;
    color: var(--chat-faint);
}

.message.local-sending {
    animation: fade-up 0.2s var(--ease-out);
}

.message.local-sending .body {
    opacity: 0.65;
}

.local-files {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}

.local-file {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    border: 1px solid var(--chat-line);
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 13px;
    color: var(--chat-muted);
}

.local-state {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin: 4px 0 0;
    font-size: 12px;
    color: var(--chat-muted);
}

.local-state.failed {
    color: #b4233f;
}

.local-state button {
    display: inline-flex;
    gap: 4px;
    align-items: center;
    border: 0;
    background: transparent;
    color: var(--link);
    font-size: 12px;
    font-weight: 700;
    padding: 0 4px;
}

.author {
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 14px;
    font-weight: 700;
}

.author:hover {
    text-decoration: underline;
}

.approval {
    margin-top: 6px;
    border: 1px solid #d9cdfd;
    background: color-mix(in srgb, var(--desk-accent) 8%, var(--surface));
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 14px;
}

.approval p {
    margin: 4px 0;
    white-space: pre-wrap;
}

.approval-actions {
    display: flex;
    gap: 6px;
}

.small-action {
    margin-top: 6px;
    font-size: 12px;
    padding: 3px 10px;
}

.meta span {
    font-size: 12px;
    color: var(--chat-muted);
}

.tag {
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    padding: 0 6px;
}

.text {
    margin-top: 2px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.text :deep(code) {
    background: var(--surface-soft);
    border-radius: 4px;
    padding: 0 4px;
    font-size: 13px;
}

.text :deep(pre) {
    background: var(--surface-soft);
    border: 1px solid #e8e6ee;
    border-radius: 6px;
    padding: 8px 10px;
    margin: 4px 0;
    white-space: pre-wrap;
    font-size: 13px;
}

.text :deep(blockquote) {
    margin: 2px 0;
    padding-left: 8px;
    border-left: 3px solid var(--chat-line-strong);
    color: var(--chat-muted);
}

.text :deep(a) {
    color: var(--link);
}

.text :deep(.mention) {
    background: #e8f1fb;
    color: var(--link);
    border-radius: 4px;
    padding: 0 2px;
}

.translate-toggle {
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    font-size: 12px;
    padding: 0;
    text-decoration: underline;
}

.reply {
    margin: 4px 0;
    padding: 2px 8px;
    border-left: 3px solid var(--desk-accent);
    color: var(--chat-muted);
    font-size: 13px;
    background: rgba(0, 0, 0, 0.03);
}

.gif {
    display: block;
    max-width: 260px;
    margin-top: 6px;
    border-radius: 8px;
}

.file {
    margin-top: 6px;
    display: flex;
    gap: 10px;
    align-items: center;
    text-align: left;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 8px;
    padding: 8px 10px;
    max-width: 340px;
    font-size: 13px;
}

.file-kind {
    width: 36px;
    height: 36px;
    flex: none;
    border-radius: 6px;
    background: #5b6b84;
    color: #ffffff;
    font-size: 10px;
    font-weight: 900;
    display: grid;
    place-items: center;
}

.footer {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
    margin-top: 4px;
}

.reaction {
    font-size: 12px;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 999px;
    padding: 1px 8px;
}

.reaction.mine {
    border-color: #9cc3ec;
    background: color-mix(in srgb, #1d9bd1 12%, var(--surface));
}

.tick {
    font-size: 12px;
    color: var(--chat-muted);
}

.tick.read {
    color: #1d9bd1;
    font-weight: 700;
}

.toolbar {
    position: absolute;
    top: -14px;
    right: 8px;
    display: none;
    gap: 2px;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 2px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
    z-index: 5;
}

.message:hover .toolbar,
.toolbar.open,
.toolbar:focus-within {
    display: flex;
}

.message.menu-open {
    background: rgba(17, 24, 39, 0.05);
}

.message-menu {
    min-width: 260px;
}

.quick-row {
    display: flex;
    gap: 2px;
    padding: 2px;
}

.quick-row .quick {
    flex: 1;
    justify-content: center;
    font-size: 18px;
    padding: 6px 0;
}

.message.bubbles .toolbar {
    position: static;
    display: flex;
    flex: none;
    align-self: center;
    visibility: hidden;
    opacity: 0;
    transform: translateY(2px);
    transition: opacity 0.12s var(--ease-out), transform 0.12s var(--ease-out);
}

.message.bubbles:hover .toolbar,
.message.bubbles .toolbar.open,
.message.bubbles .toolbar:focus-within {
    visibility: visible;
    opacity: 1;
    transform: none;
}

.message.bubbles.menu-open {
    background: transparent;
}

.tool {
    display: inline-grid;
    place-items: center;
    min-width: 28px;
    height: 28px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    font-size: 14px;
}

.tool:hover {
    background: var(--surface-soft);
}
</style>
