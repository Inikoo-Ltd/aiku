<script setup lang="ts">
import { MENTION_MARK, markEveryoneMentions, notifiesEveryone } from "../state/slackMentions"
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import { entryForCode, findEmoji, loadEmoji, preloadEmojiWhenIdle, withTone, type EmojiEntry } from "../state/emojiData"
import { emojiPreferences, loadEmojiPreferences, rememberEmoji } from "../state/emojiPreferences"
import { customEntries } from "../state/customEmoji"
import { fileTypeOf } from "../state/fileTypes"
import { openPreview, previewKindOf, type PreviewKind } from "../state/preview"
import { replaceText } from "../state/textField"
import { looksLikeWebAddress } from "../state/linkMarkup"
import { firstProblemOf, polishText, postSlackMessage, scheduleMessage, scheduleSlackMessage, searchSlackPeople, sendSlackFiles, uploadSlackFile } from "../api/verba"
import { describeDay, describeHour, inAnHour, serverDateTime, tomorrowAtNine } from "../state/localTime"
import { plainTextOf } from "../state/messageText"
import { quickRepliesFor } from "../state/quickReplies"
import { activeConversation, announceTyping, avatarUrlOf, sendToActiveChat, verba, personName } from "../state/verba"
import PersonAvatar from "./PersonAvatar.vue"
import { faAt, faBold, faBracketsCurly, faCalendarAlt, faChevronDown, faClock, faCode, faItalic, faLink, faList, faListOl, faListUl, faMicrophone, faPaperPlane, faPlus, faQuoteRight, faSmile, faPlaySolid, faStrikethrough, faTimes } from "../icons"
import EmojiGlyph from "./EmojiGlyph.vue"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import GifPicker from "./GifPicker.vue"
import LinkDialog from "./LinkDialog.vue"
import ScheduledDialog from "./ScheduledDialog.vue"
import TimeDialog from "./TimeDialog.vue"
import { t, tp } from "../i18n"
import { drafts, dropHeldVoice, heldVoices, holdVoice } from "../state/drafts"
import { devicePreferences } from "../desktop/desktop"
import VoicePlayer from "./VoicePlayer.vue"

const props = defineProps<{ placeholder: string, writeBlockedReason?: string | null, threadTs?: string | null }>()
const emit = defineEmits<{ threadSent: [] }>()
const alsoToChannel = ref(false)

const MAX_FILES = 5
const MAX_FILE_BYTES = 25 * 1024 * 1024
const MAX_VIDEO_BYTES = 100 * 1024 * 1024
const MAX_TEXT = 5000
const MAX_VOICE_SECONDS = 180

const draft = ref("")
const files = ref<File[]>([])
preloadEmojiWhenIdle()
void loadEmojiPreferences()
const localUrls = new Map<File, string>()

const isLocalImage = (file: File) => file.type.startsWith("image/")
const isLocalVideo = (file: File) => file.type.startsWith("video/")

function localUrlOf(file: File) {
    let url = localUrls.get(file)
    if (!url) {
        url = URL.createObjectURL(file)
        localUrls.set(file, url)
    }
    return url
}

function previewKindOfLocal(file: File): PreviewKind | null {
    if (isLocalVideo(file)) {
        return "video"
    }
    return previewKindOf({ url: "", name: file.name, mime: file.type, is_image: isLocalImage(file) })
}

function previewLocal(file: File) {
    const items = files.value.flatMap((candidate) => {
        const kind = previewKindOfLocal(candidate)
        return kind ? [{ url: localUrlOf(candidate), name: candidate.name, size: candidate.size, kind }] : []
    })
    if (previewKindOfLocal(file)) {
        openPreview(items, localUrlOf(file))
    }
}

const localSizeOf = (file: File) => (file.size > 1_048_576 ? t(":size MB", { size: (file.size / 1_048_576).toFixed(1) }) : t(":size KB", { size: Math.max(1, Math.round(file.size / 1024)) }))

watch(files, (current) => {
    const kept = new Set(current)
    for (const [file, url] of localUrls) {
        if (!kept.has(file)) {
            setTimeout(() => URL.revokeObjectURL(url), 10_000)
            localUrls.delete(file)
        }
    }
}, { deep: true })

onBeforeUnmount(() => localUrls.forEach((url) => URL.revokeObjectURL(url)))

function fitToText() {
    const element = textarea.value
    if (!element) {
        return
    }
    element.style.height = "auto"
    element.style.height = `${element.scrollHeight}px`
}

watch(draft, () => void nextTick(fitToText))
onMounted(() => {
    fitToText()
    window.addEventListener("resize", fitToText)
})
onBeforeUnmount(() => window.removeEventListener("resize", fitToText))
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
const emojiQuery = ref<string | null>(null)
const emojiIndex = ref(0)
const emojiEntries = shallowRef<EmojiEntry[]>([])
const emojiChoices = computed(() => (emojiQuery.value ? findEmoji([...customEntries, ...emojiEntries.value], emojiQuery.value) : []))
const EMOJI_QUERY = /(?:^|\s):([a-z0-9_+-]{2,30})$/i
const EMOJI_COMPLETE = /(?:^|\s):([a-z0-9_+-]{2,30}):$/i

async function readEmojiQuery(beforeCaret: string) {
    const complete = EMOJI_COMPLETE.exec(beforeCaret)
    const partial = complete ? null : EMOJI_QUERY.exec(beforeCaret)
    if (!complete && !partial) {
        emojiQuery.value = null
        return
    }
    if (!emojiEntries.value.length) {
        emojiEntries.value = await loadEmoji().catch(() => [])
    }
    if (complete) {
        const entry = entryForCode(emojiEntries.value, complete[1])
        emojiQuery.value = null
        if (entry) {
            const emoji = withTone(entry, emojiPreferences.tone)
            rememberEmoji(emoji)
            replaceBeforeCaret(complete[1].length + 2, emoji)
        }
        return
    }
    if (partial && emojiQuery.value !== partial[1]) {
        emojiIndex.value = 0
    }
    emojiQuery.value = partial ? partial[1] : null
}

function replaceBeforeCaret(length: number, text: string) {
    const element = textarea.value
    const caret = element?.selectionStart ?? draft.value.length
    const start = caret - length
    if (element) {
        replaceText(element, start, caret, text)
        return
    }
    draft.value = draft.value.slice(0, start) + text + draft.value.slice(caret)
}

function chooseEmoji(entry: EmojiEntry) {
    if (emojiQuery.value === null) {
        return
    }
    const emoji = withTone(entry, emojiPreferences.tone)
    rememberEmoji(emoji)
    replaceBeforeCaret(emojiQuery.value.length + 1, emoji)
    emojiQuery.value = null
}
const recorder = ref<MediaRecorder | null>(null)
const recordedSeconds = ref(0)
let recordingChunks: Blob[] = []
let recordingTimer: ReturnType<typeof setInterval> | undefined
let sendRecordingWhenStopped = false
let holdRecordingFor: string | null = null

const threadChannelId = computed(() => (props.threadTs && verba.active?.kind === "slack" ? verba.active.id : null))
const targetKey = computed(() => (verba.active ? (verba.active.kind === "verba" ? verba.active.ulid : `slack-${verba.active.id}${props.threadTs ? `-thread-${props.threadTs}` : ""}`) : ""))
const isVerba = computed(() => verba.active?.kind === "verba")
const canSchedule = computed(() => {
    const target = verba.active
    if (props.threadTs) {
        return false
    }
    if (target?.kind === "verba") {
        return true
    }
    return target?.kind === "slack" && !props.writeBlockedReason
})
const polishLabel = computed(() => (verba.settings?.polish_button === "polish" ? t("Polish with AI") : t("Polish & send")))
const canSend = computed(() => !isSending.value && !props.writeBlockedReason && (!!draft.value.trim() || files.value.length > 0))
const isTooLong = computed(() => draft.value.length > MAX_TEXT)

watch(targetKey, (key, previousKey) => {
    if (recorder.value && previousKey) {
        holdRecordingFor = previousKey
        stopRecording(false)
    }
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
    if (target?.kind !== "verba" || props.threadTs || draft.value || files.value.length) {
        return []
    }
    const last = verba.messages[target.ulid]?.at(-1)
    return last && last.user_id !== verba.myId ? quickRepliesFor(plainTextOf(last.body)) : []
})

const slackPeople = ref<{ slack_id: string, name: string, user_id?: number | null }[]>([])
const slackMentionIds = new Map<string, string>()
const EVERYONE_MENTIONS = [{ slack_id: "!here", name: "here" }, { slack_id: "!channel", name: "channel" }]
let peopleTimer: ReturnType<typeof setTimeout> | undefined

watch(mentionQuery, (query) => {
    clearTimeout(peopleTimer)
    if (isVerba.value || query === null || query.length < 2) {
        slackPeople.value = []
        return
    }
    peopleTimer = setTimeout(async () => {
        slackPeople.value = (await searchSlackPeople(query).catch(() => [])).slice(0, 6)
    }, 200)
})

const mentionChoices = computed<{ id: number | string, name: string, handle: string, slackId?: string, detail?: string, userId?: number | null }[]>(() => {
    const query = mentionQuery.value
    if (query === null) {
        return []
    }
    if (!isVerba.value) {
        const everyone = EVERYONE_MENTIONS.filter((choice) => choice.name.startsWith(query.toLowerCase()))
        return [...everyone, ...slackPeople.value].map((person) => ({ id: person.slack_id, name: personName("user_id" in person ? (person.user_id as number | null | undefined) : null, person.name), handle: person.name, slackId: person.slack_id, userId: "user_id" in person ? (person.user_id as number | null | undefined) : null })).slice(0, 7)
    }
    const conversation = activeConversation.value
    if (!conversation) {
        return []
    }
    const wanted = query.toLowerCase()
    const matches = (name: string, handle: string, userId?: number) => !wanted || name.toLowerCase().includes(wanted) || handle.toLowerCase().includes(wanted) || (!!userId && personName(userId, name).toLowerCase().includes(wanted))
    const inChat = conversation.participants
        .filter((participant) => participant.id !== verba.myId && participant.handle && matches(participant.name, participant.handle, participant.id))
        .map((participant) => ({ id: participant.id, name: personName(participant.id, participant.name), handle: participant.handle! }))
    const inChatIds = new Set(conversation.participants.map((participant) => participant.id))
    const others = wanted
        ? verba.coworkers
            .filter((coworker) => coworker.id !== verba.myId && !coworker.is_bot && coworker.handle && !inChatIds.has(coworker.id) && matches(coworker.name, coworker.handle, coworker.id))
            .map((coworker) => ({ id: coworker.id, name: personName(coworker.id, coworker.name), handle: coworker.handle!, detail: coworker.employer?.name ?? undefined }))
        : []
    return [...inChat, ...others].slice(0, 7)
})

function withSlackMentions(body: string): string {
    let text = body
    for (const [label, slackId] of slackMentionIds) {
        if (!slackId.startsWith("!")) {
            text = text.split(`@${label}`).join(`${MENTION_MARK}@${slackId}${MENTION_MARK}`)
        }
    }
    return markEveryoneMentions(text)
}

function insertAtCaret(text: string, selectInside = 0) {
    const element = textarea.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    if (element) {
        replaceText(element, start, end, text, start + text.length - selectInside)
        return
    }
    draft.value = draft.value.slice(0, start) + text + draft.value.slice(end)
}

function wrapSelection(before: string, after = before) {
    const element = textarea.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    const selected = draft.value.slice(start, end)
    openPanel.value = null
    if (element) {
        replaceText(element, start, end, before + selected + after, start + before.length, start + before.length + selected.length)
        return
    }
    draft.value = draft.value.slice(0, start) + before + selected + after + draft.value.slice(end)
}

const linkDraft = ref<{ start: number, end: number, text: string, address: string } | null>(null)

function openLinkDialog() {
    const element = textarea.value
    const start = element?.selectionStart ?? draft.value.length
    const end = element?.selectionEnd ?? draft.value.length
    const selected = draft.value.slice(start, end)
    const isAddress = looksLikeWebAddress(selected)
    openPanel.value = null
    linkDraft.value = { start, end, text: isAddress ? "" : selected, address: isAddress ? selected.trim() : "" }
}

function closeLinkDialog(markup: string | null = null) {
    const range = linkDraft.value
    linkDraft.value = null
    void nextTick(() => {
        const element = textarea.value
        if (!range || markup === null) {
            element?.focus()
        } else if (element) {
            replaceText(element, range.start, range.end, markup)
        } else {
            draft.value = draft.value.slice(0, range.start) + markup + draft.value.slice(range.end)
        }
    })
}

const FORMATTING_SHOWN = "verba.formatting-shown"
const isFormattingShown = ref(localStorage.getItem(FORMATTING_SHOWN) !== "no")

function toggleFormatting() {
    isFormattingShown.value = !isFormattingShown.value
    localStorage.setItem(FORMATTING_SHOWN, isFormattingShown.value ? "yes" : "no")
    void nextTick(() => textarea.value?.focus())
}

function listSelection(isNumbered: boolean) {
    const element = textarea.value
    const selectionStart = element?.selectionStart ?? draft.value.length
    const selectionEnd = element?.selectionEnd ?? draft.value.length
    const start = draft.value.lastIndexOf("\n", selectionStart - 1) + 1
    const nextBreak = draft.value.indexOf("\n", selectionEnd)
    const end = nextBreak === -1 ? draft.value.length : nextBreak
    const lines = draft.value.slice(start, end).split("\n").map((line, index) => `${isNumbered ? `${index + 1}.` : "•"} ${line.replace(/^(\d+\.|•|-)\s+/, "")}`)
    const replaced = lines.join("\n")
    if (element) {
        replaceText(element, start, end, replaced)
        return
    }
    draft.value = draft.value.slice(0, start) + replaced + draft.value.slice(end)
}

function quoteSelection() {
    const element = textarea.value
    const start = draft.value.lastIndexOf("\n", (element?.selectionStart ?? 0) - 1) + 1
    openPanel.value = null
    if (element) {
        replaceText(element, start, start, "> ")
        return
    }
    draft.value = `${draft.value.slice(0, start)}> ${draft.value.slice(start)}`
}

function onInput() {
    problem.value = null
    if (isVerba.value) {
        announceTyping()
    }
    const element = textarea.value
    const beforeCaret = draft.value.slice(0, element?.selectionStart ?? draft.value.length)
    const match = /(?:^|\s)@([\p{L}\p{N}._-]*)$/u.exec(beforeCaret)
    mentionQuery.value = match ? match[1] : null
    void readEmojiQuery(beforeCaret)
}

let insertedMention: { at: number, text: string } | null = null

function toggleMention() {
    const element = textarea.value
    const caret = element?.selectionStart ?? draft.value.length
    const before = draft.value.slice(0, caret)
    if (mentionQuery.value !== null) {
        const added = insertedMention
        const stillThere = !!added && caret === added.at + added.text.length && draft.value.slice(added.at, caret) === added.text
        if (added && stillThere && mentionQuery.value === "") {
            if (element) {
                replaceText(element, added.at, caret, "")
            } else {
                draft.value = draft.value.slice(0, added.at) + draft.value.slice(caret)
            }
        }
        insertedMention = null
        mentionQuery.value = null
        return
    }
    if (/(?:^|\s)@[\p{L}\p{N}._-]*$/u.test(before)) {
        insertedMention = null
        mentionQuery.value = before.slice(before.lastIndexOf("@") + 1)
        element?.focus()
        return
    }
    const text = before && !/\s$/.test(before) ? " @" : "@"
    insertedMention = { at: caret, text }
    insertAtCaret(text)
    mentionQuery.value = ""
}

function chooseMention(handle: string, slackId?: string) {
    if (slackId) {
        slackMentionIds.set(handle, slackId)
    }
    const element = textarea.value
    const caret = element?.selectionStart ?? draft.value.length
    const start = draft.value.slice(0, caret).lastIndexOf("@")
    mentionQuery.value = null
    if (element) {
        replaceText(element, start, caret, `@${handle} `)
        mentionQuery.value = null
        return
    }
    draft.value = `${draft.value.slice(0, start)}@${handle} ${draft.value.slice(caret)}`
}

function addFiles(incoming: FileList | File[]) {
    problem.value = null
    for (const file of Array.from(incoming)) {
        const limit = file.type.startsWith("video/") ? MAX_VIDEO_BYTES : MAX_FILE_BYTES
        if (files.value.length >= MAX_FILES) {
            problem.value = t("Up to :max files in one message.", { max: MAX_FILES })
            break
        }
        if (file.size > limit) {
            problem.value = t(":name is too big. The limit is :limit MB.", { name: file.name, limit: limit / 1048576 })
            continue
        }
        files.value.push(file)
    }
}

function onPaste(event: ClipboardEvent) {
    const pasted = Array.from(event.clipboardData?.files ?? [])
    if (pasted.length) {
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
    if (threadChannelId.value !== null) {
        await sendInThread(threadChannelId.value, body)
        return
    }
    const outgoing = { body: withSlackMentions(body), files: files.value }
    slackMentionIds.clear()
    if (body === draft.value) {
        draft.value = ""
    }
    files.value = []
    drafts.delete(targetKey.value)
    mentionQuery.value = null
    problem.value = null
    textarea.value?.focus()
    await sendToActiveChat(outgoing)
}

async function sendInThread(channelId: number, body: string) {
    isSending.value = true
    problem.value = null
    try {
        if (files.value.length) {
            const fileIds = await Promise.all(files.value.map((file) => uploadSlackFile(channelId, file)))
            await sendSlackFiles(channelId, { fileIds, text: withSlackMentions(body), notifyEveryone: notifiesEveryone(body), threadTs: props.threadTs })
            files.value = []
        } else {
            await postSlackMessage(channelId, withSlackMentions(body), { threadTs: props.threadTs, alsoToChannel: alsoToChannel.value, notifyEveryone: notifiesEveryone(body) })
        }
        slackMentionIds.clear()
        if (body === draft.value) {
            draft.value = ""
        }
        drafts.delete(targetKey.value)
        mentionQuery.value = null
        alsoToChannel.value = false
        emit("threadSent")
    } catch (error) {
        problem.value = t("Not sent: :reason", { reason: firstProblemOf(error) })
    } finally {
        isSending.value = false
        textarea.value?.focus()
    }
}

async function polish(alsoSend = verba.settings?.polish_button !== "polish") {
    if (!draft.value.trim() || isSending.value) {
        return
    }
    isSending.value = true
    problem.value = null
    try {
        const result = await polishText(draft.value)
        draft.value = result.text
        if (alsoSend) {
            isSending.value = false
            await send(result.text)
        }
    } catch (error) {
        problem.value = t("Could not polish: :problem", { problem: firstProblemOf(error) })
    } finally {
        isSending.value = false
    }
}

function onKeydown(event: KeyboardEvent) {
    if (event.isComposing || event.keyCode === 229) {
        return
    }
    if (emojiChoices.value.length) {
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault()
            const count = emojiChoices.value.length
            emojiIndex.value = (emojiIndex.value + (event.key === "ArrowDown" ? 1 : count - 1)) % count
            return
        }
        if (event.key === "Enter" || event.key === "Tab") {
            event.preventDefault()
            chooseEmoji(emojiChoices.value[Math.min(emojiIndex.value, emojiChoices.value.length - 1)])
            return
        }
        if (event.key === "Escape") {
            event.stopPropagation()
            emojiQuery.value = null
            return
        }
    }
    if (mentionChoices.value.length && (event.key === "Enter" || event.key === "Tab")) {
        event.preventDefault()
        chooseMention(mentionChoices.value[0].handle!, mentionChoices.value[0].slackId)
        return
    }
    if (event.key === "Escape" && (mentionQuery.value !== null || openPanel.value)) {
        event.stopPropagation()
        mentionQuery.value = null
        openPanel.value = null
        return
    }
    if (isVerba.value && (event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && event.key.toLowerCase() === "k") {
        event.preventDefault()
        openLinkDialog()
        return
    }
    if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
        event.preventDefault()
        void polish(true)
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
    const text = draft.value.trim()
    if (!target || !text) {
        return
    }
    problem.value = null
    try {
        if (target.kind === "verba") {
            await scheduleMessage(target.ulid, text, serverDateTime(date), verba.replyTo?.id)
        } else {
            await scheduleSlackMessage(target.id, withSlackMentions(text), serverDateTime(date), notifiesEveryone(text))
        }
        draft.value = ""
        slackMentionIds.clear()
        verba.replyTo = null
        notice.value = t("Scheduled for :day :hour.", { day: describeDay(date), hour: describeHour(date) })
        setTimeout(() => (notice.value = null), 5000)
    } catch (error) {
        problem.value = t("Not scheduled: :problem", { problem: firstProblemOf(error) })
    }
}

async function startRecording() {
    problem.value = null
    try {
        const chosen = devicePreferences.microphoneId
        const stream = await navigator.mediaDevices.getUserMedia({ audio: chosen ? { deviceId: { exact: chosen } } : true })
            .catch(() => navigator.mediaDevices.getUserMedia({ audio: true }))
        const mediaRecorder = new MediaRecorder(stream, MediaRecorder.isTypeSupported("audio/webm;codecs=opus") ? { mimeType: "audio/webm;codecs=opus" } : undefined)
        recordingChunks = []
        recordedSeconds.value = 0
        sendRecordingWhenStopped = false
        holdRecordingFor = null
        mediaRecorder.ondataavailable = (event) => recordingChunks.push(event.data)
        mediaRecorder.onstop = () => {
            stream.getTracks().forEach((track) => track.stop())
            clearInterval(recordingTimer)
            const seconds = recordedSeconds.value
            recorder.value = null
            const recording = new Blob(recordingChunks, { type: "audio/webm" })
            if (sendRecordingWhenStopped && seconds > 0) {
                void sendVoice(recording, seconds)
            } else if (holdRecordingFor && seconds > 0) {
                holdVoice(holdRecordingFor, recording, seconds)
            }
            holdRecordingFor = null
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
        problem.value = t("The microphone could not be used. Check it is connected and that Windows lets Verba use it.")
    }
}

function stopRecording(shouldSend: boolean) {
    sendRecordingWhenStopped = shouldSend
    recorder.value?.stop()
}

async function sendVoice(voice: Blob, seconds: number): Promise<boolean> {
    isSending.value = true
    problem.value = null
    try {
        await sendToActiveChat({ voice: { file: voice, seconds } })
        return true
    } catch (error) {
        problem.value = t("Voice note not sent: :problem", { problem: firstProblemOf(error) })
        return false
    } finally {
        isSending.value = false
    }
}

onBeforeUnmount(() => {
    if (recorder.value && targetKey.value) {
        holdRecordingFor = targetKey.value
    }
    stopRecording(false)
})

const heldVoice = computed(() => heldVoices.get(targetKey.value) ?? null)

async function sendHeldVoice() {
    const key = targetKey.value
    const held = heldVoices.get(key)
    if (!held || isSending.value) {
        return
    }
    if (await sendVoice(held.blob, held.seconds)) {
        dropHeldVoice(key)
    }
}

const secondsLeft = computed(() => MAX_VOICE_SECONDS - recordedSeconds.value)

defineExpose({ addFiles, focus: () => textarea.value?.focus() })
</script>

<template>
    <form class="composer" :class="{ 'in-thread': !!threadTs }" @submit.prevent="send()">
        <div v-if="quickReplies.length" class="quick-replies">
            <button v-for="reply in quickReplies" :key="reply" type="button" class="chip" @click="send(reply)">{{ reply }}</button>
        </div>
        <p v-if="writeBlockedReason" class="blocked">{{ writeBlockedReason }}</p>
        <div v-else class="box" :class="{ recording: !!recorder }">
            <div v-if="verba.replyTo" class="reply-banner">
                <span>{{ t("Replying to") }} <strong>{{ personName(verba.replyTo.user_id, verba.replyTo.user_name) }}</strong>: {{ plainTextOf(verba.replyTo.body).slice(0, 120) }}</span>
                <button type="button" class="icon-button" :aria-label="t('Cancel reply')" @click="verba.replyTo = null"><Icon :icon="faTimes" /></button>
            </div>
            <div v-if="files.length" class="files">
                <span v-for="(file, index) in files" :key="file.name + index" class="file-chip" :class="{ previewable: !!previewKindOfLocal(file) }">
                    <button type="button" class="file-chip-open" :title="previewKindOfLocal(file) ? t('Preview :name', { name: file.name }) : file.name" :disabled="!previewKindOfLocal(file)" @click="previewLocal(file)">
                        <img v-if="isLocalImage(file)" :src="localUrlOf(file)" alt="" class="file-chip-thumb">
                        <span v-else-if="isLocalVideo(file)" class="file-chip-thumb video"><video :src="`${localUrlOf(file)}#t=0.1`" muted preload="metadata" disablepictureinpicture /><Icon :icon="faPlaySolid" class="file-chip-play" /></span>
                        <span v-else class="file-chip-thumb icon" :style="{ '--file-colour': fileTypeOf(file.name).colour }"><Icon :icon="fileTypeOf(file.name).icon" /></span>
                        <span class="file-chip-text"><strong>{{ file.name }}</strong><small>{{ localSizeOf(file) }}</small></span>
                    </button>
                    <button type="button" class="file-chip-remove" :aria-label="t('Remove :name', { name: file.name })" :title="t('Remove :name', { name: file.name })" @click="files.splice(index, 1)"><Icon :icon="faTimes" /></button>
                </span>
            </div>
            <div v-if="recorder" class="recording-bar">
                <span class="dot" /> {{ t("Recording") }} · {{ Math.floor(recordedSeconds / 60) }}:{{ String(recordedSeconds % 60).padStart(2, "0") }}
                <span class="muted-text">{{ tp(":count second left", ":count seconds left", secondsLeft) }}</span>
                <span class="spacer" />
                <button type="button" class="button" @click="stopRecording(false)">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" @click="stopRecording(true)">{{ t("Send voice note") }}</button>
            </div>
            <div v-else-if="heldVoice" class="recording-bar held">
                <span class="muted-text">{{ t("Voice note on hold") }}</span>
                <VoicePlayer :src="heldVoice.url" :duration="heldVoice.seconds" class="held-player" />
                <span class="spacer" />
                <button type="button" class="button" @click="dropHeldVoice(targetKey)">{{ t("Delete") }}</button>
                <button type="button" class="button primary" :disabled="isSending" @click="sendHeldVoice">{{ t("Send voice note") }}</button>
            </div>
            <template v-else>
                <div v-if="isFormattingShown" class="format-bar" role="toolbar" :aria-label="t('Formatting')">
                    <button type="button" class="tool" :title="t('Bold (Ctrl+B)')" :aria-label="t('Bold')" @mousedown.prevent @click="wrapSelection('*')"><Icon :icon="faBold" /></button>
                    <button type="button" class="tool" :title="t('Italic (Ctrl+I)')" :aria-label="t('Italic')" @mousedown.prevent @click="wrapSelection('_')"><Icon :icon="faItalic" /></button>
                    <button type="button" class="tool" :title="t('Strikethrough (Ctrl+Shift+X)')" :aria-label="t('Strikethrough')" @mousedown.prevent @click="wrapSelection('~')"><Icon :icon="faStrikethrough" /></button>
                    <button v-if="isVerba" type="button" class="tool" :title="t('Link (Ctrl+K)')" :aria-label="t('Link')" @mousedown.prevent @click="openLinkDialog"><Icon :icon="faLink" /></button>
                    <span class="divider" aria-hidden="true" />
                    <button type="button" class="tool" :title="t('Numbered list')" :aria-label="t('Numbered list')" @mousedown.prevent @click="listSelection(true)"><Icon :icon="faListOl" /></button>
                    <button type="button" class="tool" :title="t('Bulleted list')" :aria-label="t('Bulleted list')" @mousedown.prevent @click="listSelection(false)"><Icon :icon="faListUl" /></button>
                    <span class="divider" aria-hidden="true" />
                    <button type="button" class="tool" :title="t('Quote')" :aria-label="t('Quote')" @mousedown.prevent @click="quoteSelection"><Icon :icon="faQuoteRight" /></button>
                    <button type="button" class="tool" :title="t('Code')" :aria-label="t('Code')" @mousedown.prevent @click="wrapSelection('`')"><Icon :icon="faCode" /></button>
                    <button type="button" class="tool" :title="t('Code block')" :aria-label="t('Code block')" @mousedown.prevent @click="wrapSelection('```\n', '\n```')"><Icon :icon="faBracketsCurly" /></button>
                </div>
                <textarea
                    ref="textarea"
                    v-model="draft"
                    :placeholder="placeholder"
                    :aria-label="t('Message')"
                    rows="2"
                    @input="onInput"
                    @keydown="onKeydown"
                    @paste="onPaste"
                />
                <div v-if="emojiChoices.length" class="menu mentions emoji-choices" role="listbox">
                    <button v-for="(entry, index) in emojiChoices" :key="entry.emoji" type="button" role="option" class="emoji-choice" :class="{ active: index === emojiIndex }" :aria-selected="index === emojiIndex" @mousedown.prevent="chooseEmoji(entry)" @mouseenter="emojiIndex = index">
                        <span class="emoji-glyph"><EmojiGlyph :emoji="withTone(entry, emojiPreferences.tone)" /></span>
                        <span class="emoji-code">:{{ entry.codes[0] ?? entry.name.replaceAll(" ", "_") }}:</span>
                    </button>
                </div>
                <div v-else-if="mentionChoices.length" class="menu mentions">
                    <button v-for="participant in mentionChoices" :key="participant.id" type="button" class="mention-choice" @click="chooseMention(participant.handle!, participant.slackId)"><PersonAvatar :name="participant.name" :url="participant.userId ? avatarUrlOf(participant.userId) : typeof participant.id === 'number' ? avatarUrlOf(participant.id) : null" :colour-id="participant.userId ?? (typeof participant.id === 'number' ? participant.id : 0)" :size="22" :radius="999" /><span class="mention-name">{{ participant.name }}</span> <span v-if="!participant.slackId || participant.slackId.startsWith('!')" class="muted-text">@{{ participant.handle }}<template v-if="participant.detail"> · {{ participant.detail }}</template></span></button>
                </div>
                <div class="tools">
                    <template v-if="!!verba.active && (!threadTs || threadChannelId !== null)">
                        <button type="button" class="tool round" :title="t('Attach files')" :aria-label="t('Attach files')" @click="fileInput?.click()"><Icon :icon="faPlus" /></button>
                        <input ref="fileInput" type="file" multiple hidden @change="addFiles(($event.target as HTMLInputElement).files ?? []); ($event.target as HTMLInputElement).value = ''">
                    </template>
                    <button type="button" class="tool" :class="{ on: isFormattingShown }" :title="isFormattingShown ? t('Hide formatting') : t('Show formatting')" :aria-pressed="isFormattingShown" :aria-label="t('Formatting')" @click="toggleFormatting"><span class="format-label">Aa</span></button>
                    <button type="button" class="tool" :title="t('Emoji')" :aria-label="t('Emoji')" @click="togglePanel('emoji', $event)"><Icon :icon="faSmile" /></button>
                    <button type="button" class="tool" :title="t('Mention someone')" :aria-label="t('Mention someone')" @mousedown.prevent @click="toggleMention"><Icon :icon="faAt" /></button>
                    <template v-if="!!verba.active && !threadTs">
                        <button type="button" class="tool gif" :title="t('Send a GIF')" :aria-label="t('Send a GIF')" @click="togglePanel('gif', $event)">GIF</button>
                        <span class="divider" aria-hidden="true" />
                        <button type="button" class="tool" :title="t('Record a voice note')" :aria-label="t('Record a voice note')" :disabled="isSending" @click="startRecording"><Icon :icon="faMicrophone" /></button>
                    </template>
                    <span class="spacer" />
                    <span v-if="isTooLong" class="problem">{{ t("Too long to send: :length of :max characters", { length: draft.length, max: MAX_TEXT }) }}</span>
                    <button v-if="draft.trim()" type="button" class="polish" :disabled="isSending" :title="t('Ctrl+Enter polishes and sends')" @click="polish()">{{ polishLabel }}</button>
                    <div class="send-group" :class="{ ready: canSend && !isTooLong }">
                        <button type="submit" class="send" :disabled="!canSend || isTooLong" :aria-label="t('Send')" :title="t('Enter sends · Ctrl+Enter polishes and sends')">
                            <Icon :icon="faPaperPlane" />
                        </button>
                        <template v-if="canSchedule">
                            <span class="send-divider" aria-hidden="true" />
                            <button type="button" class="send later" :aria-label="t('Send later')" :title="t('Send later')" @click="togglePanel('later', $event)"><Icon :icon="faChevronDown" /></button>
                        </template>
                    </div>
                </div>
            </template>
        </div>
        <FloatingLayer v-if="openPanel" :anchor="panelAnchor" @close="openPanel = null">
            <EmojiPicker v-if="openPanel === 'emoji'" custom @pick="(emoji) => { insertAtCaret(emoji); openPanel = null }" @close="openPanel = null" />
            <GifPicker v-else-if="openPanel === 'gif'" @pick="sendGif" @close="openPanel = null" />
            <div v-else-if="openPanel === 'later'" class="menu">
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="sendLater(inAnHour())"><Icon :icon="faClock" /> {{ t("In an hour (:time)", { time: describeHour(inAnHour()) }) }}</button>
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="sendLater(tomorrowAtNine())"><Icon :icon="faClock" /> {{ t("Tomorrow at 9:00 (:day)", { day: describeDay(tomorrowAtNine()) }) }}</button>
                <button type="button" :disabled="!draft.trim() || !!files.length" @click="isChoosingTime = true; openPanel = null"><Icon :icon="faCalendarAlt" /> {{ t("Choose a time…") }}</button>
                <hr>
                <button type="button" @click="isScheduledOpen = true; openPanel = null"><Icon :icon="faList" /> {{ t("Scheduled messages") }}</button>
            </div>
        </FloatingLayer>
        <label v-if="threadTs && !writeBlockedReason && !files.length" class="also-to-channel"><input v-model="alsoToChannel" type="checkbox"> {{ t("Also send to channel") }}</label>
        <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
        <p v-if="notice" class="muted-text">{{ notice }}</p>
        <TimeDialog v-if="isChoosingTime" :title="t('Send later')" :action-label="t('Schedule')" @choose="sendLater" @close="isChoosingTime = false" />
        <ScheduledDialog v-if="isScheduledOpen" @close="isScheduledOpen = false" />
        <LinkDialog v-if="linkDraft" :text="linkDraft.text" :address="linkDraft.address" @insert="closeLinkDialog" @close="closeLinkDialog()" />
    </form>
</template>

<style scoped>
.composer {
    padding: 0 24px 16px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.composer.in-thread {
    padding: 10px 12px 12px;
    border-top: 1px solid var(--chat-line);
}

.also-to-channel {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: var(--chat-muted);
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
    border-color: var(--chat-faint);
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04), 0 0 0 3px color-mix(in srgb, var(--chat-faint) 14%, transparent);
}

.format-bar {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 6px 8px 0;
    animation: fade-in-soft 0.12s ease-out;
}

.tool {
    width: 28px;
    height: 28px;
    flex: none;
    display: inline-grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    font-size: 14px;
    transition: background 0.12s, color 0.12s;
}

.tool:hover:not(:disabled) {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.tool:disabled {
    opacity: 0.4;
    cursor: default;
}

.tool.on {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.tool.round {
    border-radius: 50%;
    background: var(--surface-soft);
}

.tool.gif {
    width: auto;
    padding: 0 6px;
    font-size: 11px;
    font-weight: 900;
}

.divider {
    width: 1px;
    height: 18px;
    margin: 0 6px;
    background: var(--chat-line-strong);
}

.polish {
    height: 28px;
    margin-right: 6px;
    padding: 0 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    font-size: 12px;
    font-weight: 700;
    animation: fade-in-soft 0.12s ease-out;
    transition: background 0.12s, color 0.12s;
}

.polish:hover:not(:disabled) {
    background: var(--surface-hover);
    color: var(--chat-text);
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
    position: relative;
    display: inline-flex;
    align-items: center;
    max-width: 260px;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface-soft);
    border-radius: 10px;
}

.file-chip-open {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    padding: 5px 26px 5px 5px;
    border: 0;
    background: transparent;
    color: var(--chat-text);
    text-align: left;
    cursor: default;
}

.file-chip.previewable .file-chip-open {
    cursor: zoom-in;
}

.file-chip.previewable:hover {
    border-color: var(--desk-accent);
}

.file-chip-thumb {
    position: relative;
    flex: none;
    width: 40px;
    height: 40px;
    border-radius: 7px;
    object-fit: cover;
    overflow: hidden;
    display: grid;
    place-items: center;
}

.file-chip-thumb.icon {
    background: color-mix(in srgb, var(--file-colour) 15%, transparent);
    color: var(--file-colour);
    font-size: 18px;
}

.file-chip-thumb.video {
    background: #111014;
}

.file-chip-thumb video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.file-chip-play {
    position: relative;
    color: #ffffff;
    font-size: 12px;
    filter: drop-shadow(0 0 2px rgba(0, 0, 0, 0.6));
}

.file-chip-text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    line-height: 1.25;
}

.file-chip-text strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13px;
}

.file-chip-text small {
    font-size: 11.5px;
    color: var(--chat-muted);
}

.file-chip-remove {
    position: absolute;
    top: 3px;
    right: 3px;
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--chat-muted);
    font-size: 10px;
}

.file-chip-remove:hover {
    background: var(--surface);
    color: var(--chat-text);
}

textarea {
    display: block;
    width: 100%;
    background: transparent;
    border-radius: 12px 12px 0 0;
    border: 0;
    resize: none;
    outline: none;
    padding: 10px 14px 4px;
    min-height: 44px;
    color: var(--chat-text);
    max-height: 50vh;
    overflow-y: auto;
    font-size: 15px;
    line-height: 1.46;
}

textarea::placeholder {
    color: var(--chat-faint);
}

.emoji-choice {
    display: flex;
    align-items: center;
    gap: 10px;
}

.emoji-choice.active {
    background: var(--desk-accent);
    color: var(--desk-accent-text, #ffffff);
}

.emoji-glyph {
    width: 22px;
    font-size: 18px;
    line-height: 1;
    text-align: center;
}

.emoji-code {
    font-size: 13.5px;
}

.mention-choice {
    display: flex;
    align-items: center;
    gap: 8px;
}

.mention-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mentions {
    bottom: 100%;
    left: 12px;
    margin-bottom: 4px;
    max-height: max(120px, calc(100vh - 220px));
    overflow-y: auto;
}

.tools {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 2px 8px 8px;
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

.spacer {
    flex: 1;
}

.send-group {
    display: flex;
    align-items: center;
    height: 28px;
    border-radius: 6px;
    color: var(--chat-faint);
    transition: background 0.15s, color 0.15s;
}

.send-group.ready {
    background: #007a5a;
    color: #ffffff;
}

.send {
    height: 28px;
    min-width: 32px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    display: grid;
    place-items: center;
    font-size: 14px;
    transition: background 0.12s;
}

.send-group.ready .send:hover:not(:disabled) {
    background: #006c50;
}

.send-group:not(.ready) .send.later:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.send.later {
    min-width: 24px;
    font-size: 11px;
}

.send:disabled {
    cursor: default;
}

.send-divider {
    width: 1px;
    height: 16px;
    background: currentColor;
    opacity: 0.35;
}

.format-label {
    font-size: 13px;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.recording-bar.held {
    gap: 10px;
}

.held-player {
    flex: 1;
    min-width: 0;
    max-width: 320px;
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
