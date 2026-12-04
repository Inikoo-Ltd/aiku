<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue"
import { firstProblemOf, polishText, scheduleMessage } from "../api/verba"
import { describeDay, describeHour, inAnHour, serverDateTime, tomorrowAtNine } from "../state/localTime"
import { plainTextOf } from "../state/messageText"
import { quickRepliesFor } from "../state/quickReplies"
import { activeConversation, announceTyping, sendToActiveChat, verba } from "../state/verba"
import { faAt, faBracketsCurly, faCalendarAlt, faChevronDown, faClock, faCode, faList, faMicrophone, faPaperPlane, faPlus, faQuoteRight, faSmile, faTimes } from "../icons"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import GifPicker from "./GifPicker.vue"
import ScheduledDialog from "./ScheduledDialog.vue"
import TimeDialog from "./TimeDialog.vue"

const props = defineProps<{ placeholder: string, writeBlockedReason?: string | null }>()

const MAX_FILES = 5
const MAX_FILE_BYTES = 25 * 1024 * 1024
const MAX_VIDEO_BYTES = 100 * 1024 * 1024
const MAX_TEXT = 5000
const MAX_VOICE_SECONDS = 180

const drafts = new Map<string, string>()
const draft = ref("")
const files = ref<File[]>([])
const isSending = ref(false)
const problem = ref<string | null>(null)
const openPanel = ref<"emoji" | "gif" | "format" | "later" | null>(null)
const isChoosingTime = ref(false)
const isScheduledOpen = ref(false)
const notice = ref<string | null>(null)
const textarea = ref<HTMLTextAreaElement | null>(null)
const panelAnchor = ref<HTMLElement | null>(null)

function togglePanel(panel: "emoji" | "gif" | "format" | "later", event: MouseEvent) {
    panelAnchor.value = event.currentTarget as HTMLElement
    openPanel.value = openPanel.value === panel ? null : panel
}
const fileInput = ref<HTMLInputElement | null>(null)
const mentionQuery = ref<string | null>(null)
const recorder = ref<MediaRecorder | null>(null)
const recordedSeconds = ref(0)
let recordingChunks: Blob[] = []
let recordingTimer: ReturnType<typeof setInterval> | undefined
let sendRecordingWhenStopped = false

const targetKey = computed(() => (verba.active ? (verba.active.kind === "verba" ? verba.active.ulid : `slack-${verba.active.id}`) : ""))
const isVerba = computed(() => verba.active?.kind === "verba")
const polishLabel = computed(() => (verba.settings?.polish_button === "polish" ? "Polish with AI" : "Polish & send"))
const canSend = computed(() => !isSending.value && !props.writeBlockedReason && (!!draft.value.trim() || files.value.length > 0))
const isTooLong = computed(() => draft.value.length > MAX_TEXT)

watch(targetKey, (key, previousKey) => {
    if (previousKey) {
        drafts.set(previousKey, draft.value)
    }
    draft.value = drafts.get(key) ?? ""
    files.value = []
    problem.value = null
    openPanel.value = null
})

const quickReplies = computed(() => {
    const target = verba.active
    if (target?.kind !== "verba" || draft.value || files.value.length) {
        return []
    }
    const last = verba.messages[target.ulid]?.at(-1)
    return last && last.user_id !== verba.myId ? quickRepliesFor(plainTextOf(last.body)) : []
})

const mentionChoices = computed(() => {
    const query = mentionQuery.value
    const conversation = activeConversation.value
    if (query === null || !conversation) {
        return []
    }
    return conversation.participants
        .filter((participant) => participant.id !== verba.myId && participant.handle)
        .filter((participant) => !query || participant.name.toLowerCase().includes(query.toLowerCase()) || participant.handle!.toLowerCase().includes(query.toLowerCase()))
        .slice(0, 6)
})

function insertAtCaret(text: string, selectInside = 0) {
    const element = textarea.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    draft.value = draft.value.slice(0, start) + text + draft.value.slice(end)
    void nextTick(() => {
        element?.focus()
        const caret = start + text.length - selectInside
        element?.setSelectionRange(caret, caret)
    })
}

function wrapSelection(before: string, after = before) {
    const element = textarea.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    const selected = draft.value.slice(start, end)
    draft.value = draft.value.slice(0, start) + before + selected + after + draft.value.slice(end)
    openPanel.value = null
    void nextTick(() => {
        element?.focus()
        element?.setSelectionRange(start + before.length, start + before.length + selected.length)
    })
}

function quoteSelection() {
    const element = textarea.value
    const start = draft.value.lastIndexOf("\n", (element?.selectionStart ?? 0) - 1) + 1
    draft.value = `${draft.value.slice(0, start)}> ${draft.value.slice(start)}`
    openPanel.value = null
    element?.focus()
}

function onInput() {
    problem.value = null
    if (isVerba.value) {
        announceTyping()
    }
    const element = textarea.value
    const beforeCaret = draft.value.slice(0, element?.selectionStart ?? draft.value.length)
    const match = /(?:^|\s)@([\p{L}\p{N}._-]*)$/u.exec(beforeCaret)
    mentionQuery.value = isVerba.value && match ? match[1] : null
}

function chooseMention(handle: string) {
    const element = textarea.value
    const caret = element?.selectionStart ?? draft.value.length
    const start = draft.value.slice(0, caret).lastIndexOf("@")
    draft.value = `${draft.value.slice(0, start)}@${handle} ${draft.value.slice(caret)}`
    mentionQuery.value = null
    void nextTick(() => {
        element?.focus()
        const position = start + handle.length + 2
        element?.setSelectionRange(position, position)
    })
}

function addFiles(incoming: FileList | File[]) {
    problem.value = null
    for (const file of Array.from(incoming)) {
        const limit = file.type.startsWith("video/") ? MAX_VIDEO_BYTES : MAX_FILE_BYTES
        if (files.value.length >= MAX_FILES) {
            problem.value = `Up to ${MAX_FILES} files in one message.`
            break
        }
        if (file.size > limit) {
            problem.value = `${file.name} is too big. The limit is ${limit / 1048576} MB.`
            continue
        }
        files.value.push(file)
    }
}

function onPaste(event: ClipboardEvent) {
    const pasted = Array.from(event.clipboardData?.files ?? [])
    if (pasted.length && isVerba.value) {
        event.preventDefault()
        addFiles(pasted)
    }
}

async function send(body = draft.value) {
    if (isSending.value || props.writeBlockedReason || isTooLong.value || (!body.trim() && !files.value.length)) {
        return
    }
    if (isVerba.value) {
        const outgoing = { body, files: files.value }
        if (body === draft.value) {
            draft.value = ""
        }
        files.value = []
        drafts.delete(targetKey.value)
        mentionQuery.value = null
        textarea.value?.focus()
        await sendToActiveChat(outgoing)
        return
    }
    isSending.value = true
    problem.value = null
    try {
        await sendToActiveChat({ body, files: files.value })
        if (body === draft.value) {
            draft.value = ""
        }
        files.value = []
        drafts.delete(targetKey.value)
    } catch (error) {
        problem.value = `Not sent: ${firstProblemOf(error)}. Your message is still in the box.`
    } finally {
        isSending.value = false
        textarea.value?.focus()
    }
}

async function polish() {
    if (!draft.value.trim() || isSending.value) {
        return
    }
    isSending.value = true
    problem.value = null
    try {
        const result = await polishText(draft.value)
        draft.value = result.text
        if (verba.settings?.polish_button !== "polish") {
            isSending.value = false
            await send(result.text)
        }
    } catch (error) {
        problem.value = `Could not polish: ${firstProblemOf(error)}`
    } finally {
        isSending.value = false
    }
}

function onKeydown(event: KeyboardEvent) {
    if (mentionChoices.value.length && (event.key === "Enter" || event.key === "Tab")) {
        event.preventDefault()
        chooseMention(mentionChoices.value[0].handle!)
        return
    }
    if (event.key === "Escape" && (mentionQuery.value !== null || openPanel.value)) {
        event.stopPropagation()
        mentionQuery.value = null
        openPanel.value = null
        return
    }
    if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
        event.preventDefault()
        void polish()
    } else if (event.key === "Enter" && !event.shiftKey) {
        event.preventDefault()
        void send()
    }
}

async function sendGif(url: string) {
    openPanel.value = null
    await send(url)
}

async function sendLater(date: Date) {
    isChoosingTime.value = false
    openPanel.value = null
    const target = verba.active
    if (target?.kind !== "verba" || !draft.value.trim()) {
        return
    }
    problem.value = null
    try {
        await scheduleMessage(target.ulid, draft.value.trim(), serverDateTime(date), verba.replyTo?.id)
        draft.value = ""
        verba.replyTo = null
        notice.value = `Scheduled for ${describeDay(date)} ${describeHour(date)}.`
        setTimeout(() => (notice.value = null), 5000)
    } catch (error) {
        problem.value = `Not scheduled: ${firstProblemOf(error)}`
    }
}

async function startRecording() {
    problem.value = null
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
        const mediaRecorder = new MediaRecorder(stream, MediaRecorder.isTypeSupported("audio/webm;codecs=opus") ? { mimeType: "audio/webm;codecs=opus" } : undefined)
        recordingChunks = []
        recordedSeconds.value = 0
        sendRecordingWhenStopped = false
        mediaRecorder.ondataavailable = (event) => recordingChunks.push(event.data)
        mediaRecorder.onstop = () => {
            stream.getTracks().forEach((track) => track.stop())
            clearInterval(recordingTimer)
            const seconds = recordedSeconds.value
            recorder.value = null
            if (sendRecordingWhenStopped && seconds > 0) {
                void sendVoice(new Blob(recordingChunks, { type: "audio/webm" }), seconds)
            }
        }
        mediaRecorder.start()
        recorder.value = mediaRecorder
        recordingTimer = setInterval(() => {
            recordedSeconds.value += 1
            if (recordedSeconds.value >= MAX_VOICE_SECONDS) {
                stopRecording(true)
            }
        }, 1000)
    } catch {
        problem.value = "The microphone could not be used. Check it is connected and that Windows lets Verba use it."
    }
}

function stopRecording(shouldSend: boolean) {
    sendRecordingWhenStopped = shouldSend
    recorder.value?.stop()
}

async function sendVoice(voice: Blob, seconds: number) {
    await sendToActiveChat({ voice: { file: voice, seconds } })
}

onBeforeUnmount(() => stopRecording(false))

const secondsLeft = computed(() => MAX_VOICE_SECONDS - recordedSeconds.value)

defineExpose({ addFiles, focus: () => textarea.value?.focus() })
</script>

<template>
    <form class="composer" @submit.prevent="send()">
        <div v-if="quickReplies.length" class="quick-replies">
            <button v-for="reply in quickReplies" :key="reply" type="button" class="chip" @click="send(reply)">{{ reply }}</button>
        </div>
        <p v-if="writeBlockedReason" class="blocked">{{ writeBlockedReason }}</p>
        <div v-else class="box" :class="{ recording: !!recorder }">
            <div v-if="verba.replyTo" class="reply-banner">
                <span>Replying to <strong>{{ verba.replyTo.user_name }}</strong>: {{ plainTextOf(verba.replyTo.body).slice(0, 120) }}</span>
                <button type="button" class="icon-button" aria-label="Cancel reply" @click="verba.replyTo = null"><Icon :icon="faTimes" /></button>
            </div>
            <div v-if="files.length" class="files">
                <span v-for="(file, index) in files" :key="file.name + index" class="file-chip">
                    {{ file.name }}
                    <button type="button" :aria-label="`Remove ${file.name}`" @click="files.splice(index, 1)"><Icon :icon="faTimes" /></button>
                </span>
            </div>
            <div v-if="recorder" class="recording-bar">
                <span class="dot" /> Recording · {{ Math.floor(recordedSeconds / 60) }}:{{ String(recordedSeconds % 60).padStart(2, "0") }}
                <span class="muted-text">{{ secondsLeft }} seconds left</span>
                <span class="spacer" />
                <button type="button" class="button" @click="stopRecording(false)">Cancel</button>
                <button type="button" class="button primary" @click="stopRecording(true)">Send voice note</button>
            </div>
            <template v-else>
                <textarea
                    ref="textarea"
                    v-model="draft"
                    :placeholder="placeholder"
                    aria-label="Message"
                    rows="2"
                    @input="onInput"
                    @keydown="onKeydown"
                    @paste="onPaste"
                />
                <div v-if="mentionChoices.length" class="menu mentions">
                    <button v-for="participant in mentionChoices" :key="participant.id" type="button" @click="chooseMention(participant.handle!)">{{ participant.name }} <span class="muted-text">@{{ participant.handle }}</span></button>
                </div>
                <div class="tools">
                    <template v-if="isVerba">
                        <button type="button" class="icon-button" title="Attach" aria-label="Attach" @click="fileInput?.click()"><Icon :icon="faPlus" /></button>
                        <input ref="fileInput" type="file" multiple hidden @change="addFiles(($event.target as HTMLInputElement).files ?? []); ($event.target as HTMLInputElement).value = ''">
                    </template>
                    <button type="button" class="icon-button" title="Emoji" aria-label="Emoji" @click="togglePanel('emoji', $event)"><Icon :icon="faSmile" /></button>
                    <button v-if="isVerba" type="button" class="icon-button" title="Mention someone" aria-label="Mention someone" @click="insertAtCaret('@'); mentionQuery = ''"><Icon :icon="faAt" /></button>
                    <button type="button" class="icon-button" title="Text formatting" aria-label="Text formatting" @click="togglePanel('format', $event)"><span class="format-label">Aa</span></button>
                    <template v-if="isVerba">
                        <button type="button" class="icon-button gif" title="Send a GIF" aria-label="Send a GIF" @click="togglePanel('gif', $event)">GIF</button>
                        <button type="button" class="icon-button" title="Record a voice note" aria-label="Record a voice note" :disabled="isSending" @click="startRecording"><Icon :icon="faMicrophone" /></button>
                    </template>
                    <span class="spacer" />
                    <span v-if="isTooLong" class="problem">Too long to send: {{ draft.length }} of {{ MAX_TEXT }} characters</span>
                    <button v-if="isVerba" type="button" class="button" :disabled="!draft.trim() || isSending" title="Ctrl+Enter" @click="polish">{{ polishLabel }}</button>
                    <div class="send-group">
                        <button type="submit" class="send" :disabled="!canSend || isTooLong" aria-label="Send">
                            <Icon :icon="faPaperPlane" />
                        </button>
                        <button v-if="isVerba" type="button" class="send later" aria-label="Send later" title="Send later" @click="togglePanel('later', $event)"><Icon :icon="faChevronDown" /></button>
                    </div>
                </div>
            </template>
        </div>
        <FloatingLayer v-if="openPanel" :anchor="panelAnchor" @close="openPanel = null">
            <EmojiPicker v-if="openPanel === 'emoji'" @pick="(emoji) => { insertAtCaret(emoji); openPanel = null }" @close="openPanel = null" />
            <GifPicker v-else-if="openPanel === 'gif'" @pick="sendGif" @close="openPanel = null" />
            <div v-else-if="openPanel === 'format'" class="menu">
                <button type="button" @click="wrapSelection('*')"><strong>B</strong> Bold</button>
                <button type="button" @click="wrapSelection('_')"><em>I</em> Italic</button>
                <button type="button" @click="wrapSelection('~')"><del>S</del> Strikethrough</button>
                <button type="button" @click="quoteSelection"><Icon :icon="faQuoteRight" /> Quote</button>
                <button type="button" @click="wrapSelection('`')"><Icon :icon="faCode" /> Code</button>
                <button type="button" @click="wrapSelection('```\n', '\n```')"><Icon :icon="faBracketsCurly" /> Code block</button>
            </div>
            <div v-else-if="openPanel === 'later'" class="menu">
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="sendLater(inAnHour())"><Icon :icon="faClock" /> In an hour ({{ describeHour(inAnHour()) }})</button>
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="sendLater(tomorrowAtNine())"><Icon :icon="faClock" /> Tomorrow at 9:00 ({{ describeDay(tomorrowAtNine()) }})</button>
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="isChoosingTime = true; openPanel = null"><Icon :icon="faCalendarAlt" /> Choose a time…</button>
                <hr>
                <button type="button" @click="isScheduledOpen = true; openPanel = null"><Icon :icon="faList" /> Scheduled messages</button>
            </div>
        </FloatingLayer>
        <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
        <p v-if="notice" class="muted-text">{{ notice }}</p>
        <TimeDialog v-if="isChoosingTime" title="Send later" action-label="Schedule" @choose="sendLater" @close="isChoosingTime = false" />
        <ScheduledDialog v-if="isScheduledOpen" @close="isScheduledOpen = false" />
    </form>
</template>

<style scoped>
.composer {
    padding: 0 24px 16px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.quick-replies {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.chip {
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 999px;
    padding: 3px 12px;
    font-size: 13px;
}

.blocked {
    margin: 0;
    padding: 12px;
    border-radius: 10px;
    background: var(--surface-soft);
    color: var(--chat-muted);
    font-size: 14px;
}

.box {
    position: relative;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04);
    transition: border-color 0.12s, box-shadow 0.12s;
}

.box:focus-within {
    border-color: #a9a7b6;
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04), 0 0 0 3px rgba(17, 12, 34, 0.04);
}

.tools .icon-button {
    width: 30px;
    height: 30px;
    font-size: 15px;
}

.tools .button {
    min-height: 30px;
    font-size: 13px;
    font-weight: 700;
    color: var(--chat-muted);
}

.reply-banner {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 6px 0 12px;
    font-size: 13px;
    color: var(--chat-muted);
}

.reply-banner span {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.files {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 12px 0;
}

.file-chip {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface-soft);
    border-radius: 6px;
    padding: 3px 8px;
    font-size: 13px;
}

.file-chip button {
    border: 0;
    background: transparent;
    color: var(--chat-muted);
}

textarea {
    display: block;
    width: 100%;
    background: transparent;
    border-radius: 12px 12px 0 0;
    border: 0;
    resize: none;
    outline: none;
    padding: 12px 14px 2px;
    min-height: 48px;
    max-height: 200px;
    font-size: 15px;
    line-height: 1.46;
}

textarea::placeholder {
    color: var(--chat-faint);
}

.mentions {
    bottom: 100%;
    left: 12px;
    margin-bottom: 4px;
}

.tools {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 4px 8px 8px;
}

.anchor {
    position: relative;
}

.popover {
    position: absolute;
    bottom: 38px;
    left: 0;
    z-index: 40;
}

.popover.right {
    left: auto;
    right: 0;
}

.icon-button.gif {
    font-size: 11px;
    font-weight: 900;
}

.spacer {
    flex: 1;
}

.send-group {
    display: flex;
}

.send {
    height: 30px;
    min-width: 34px;
    border: 0;
    border-radius: 7px 0 0 7px;
    background: #007a5a;
    color: #ffffff;
    display: grid;
    place-items: center;
    font-size: 14px;
    transition: background 0.12s;
}

.send:hover:not(:disabled) {
    background: #006c50;
}

.send:only-child {
    border-radius: 7px;
}

.send.later {
    min-width: 24px;
    border-radius: 0 6px 6px 0;
    border-left: 1px solid rgba(255, 255, 255, 0.4);
}

.send:disabled {
    background: #c8c7cd;
    cursor: default;
}

.format-label {
    font-size: 14px;
    font-weight: 700;
}

.recording-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    font-size: 14px;
}

.recording-bar .dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #e01e5a;
    animation: blink 1s infinite;
}

@keyframes blink {
    50% {
        opacity: 0.3;
    }
}
</style>
