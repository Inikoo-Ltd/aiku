<script setup lang="ts">
import { createMessageKey } from "../state/messageKeys"
import { EveryoneConfirmNeeded, needsEveryoneConfirm } from "../state/slackMentions"
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from "vue"
import { entryForCode, findEmoji, loadEmoji, preloadEmojiWhenIdle, withTone, type EmojiEntry } from "../state/emojiData"
import { emojiPreferences, loadEmojiPreferences, rememberEmoji } from "../state/emojiPreferences"
import { customEntries } from "../state/customEmoji"
import { fileTypeOf } from "../state/fileTypes"
import { openPreview, previewKindOf, type PreviewKind } from "../state/preview"
import { looksLikeWebAddress } from "../state/linkMarkup"
import RichMessageBox, { type BoxFormat } from "./RichMessageBox.vue"
import { asksAboutEveryone, firstProblemOf, polishText, scheduleMessage, scheduleSlackMessage, searchSlackPeople } from "../api/verba"
import { describeDay, describeHour, inAnHour, serverDateTime, tomorrowAtNine } from "../state/localTime"
import { plainTextOf } from "../state/messageText"
import { quickRepliesFor } from "../state/quickReplies"
import { allDesks, activeConversation, announceTyping, avatarUrlOf, goesToSlack, postToSlackChannel, sendToActiveChat, sharesSlack, slackChannelForSending, slackTextOf, verba, verbaDmForDesk, directDeskOf, personName, withChannelNames } from "../state/verba"
import PersonAvatar from "./PersonAvatar.vue"
import { faAt, faBold, faBracketsCurly, faCalendarAlt, faChevronDown, faClock, faCode, faHashtag, faItalic, faLink, faList, faListOl, faListUl, faMicrophone, faPaperPlane, faPlus, faQuoteRight, faSmile, faPlaySolid, faStrikethrough, faTimes } from "../icons"
import EmojiGlyph from "./EmojiGlyph.vue"
import EmojiPicker from "./EmojiPicker.vue"
import EveryoneConfirmDialog from "./EveryoneConfirmDialog.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import GifPicker from "./GifPicker.vue"
import LinkDialog from "./LinkDialog.vue"
import ScheduledDialog from "./ScheduledDialog.vue"
import TimeDialog from "./TimeDialog.vue"
import { localeTag, t, tp } from "../i18n"
import { areDraftsLoaded, draftTextOf, dropHeldVoice, heldFiles, heldVoices, holdFiles, holdVoice, keepDraftText, moveDraftText, withoutSent } from "../state/drafts"
import { devicePreferences } from "../desktop/desktop"
import VoicePlayer from "./VoicePlayer.vue"

const props = defineProps<{ placeholder: string, writeBlockedReason?: string | null, threadTs?: string | null, channelId?: number }>()
const emit = defineEmits<{ threadSent: [] }>()
const alsoToChannel = ref(false)

const VERBA_MAX_FILES = 5
const SLACK_MAX_FILES = 10
const MAX_FILE_BYTES = 25 * 1024 * 1024
const MAX_VIDEO_BYTES = 100 * 1024 * 1024
const VERBA_MAX_CHARACTERS = 5000
const VERBA_COUNT_SHOWN_FROM = 4000
const SLACK_MAX_CHARACTERS = 40000
const SLACK_COUNT_SHOWN_FROM = 36000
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


const isSending = ref(false)
const threadKey = createMessageKey("reply")
const scheduleKey = createMessageKey("schedule")
const problem = ref<string | null>(null)
const openPanel = ref<"emoji" | "gif" | "format" | "later" | null>(null)
const isChoosingTime = ref(false)
const isScheduledOpen = ref(false)
const notice = ref<string | null>(null)
const box = ref<InstanceType<typeof RichMessageBox> | null>(null)
const panelAnchor = ref<HTMLElement | null>(null)

function togglePanel(panel: "emoji" | "gif" | "format" | "later", event: MouseEvent) {
    panelAnchor.value = event.currentTarget as HTMLElement
    openPanel.value = openPanel.value === panel ? null : panel
}
const fileInput = ref<HTMLInputElement | null>(null)
const mentionQuery = ref<string | null>(null)
const channelQuery = ref<string | null>(null)
const channelIndex = ref(0)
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
    box.value?.replaceBeforeCaret(length, text)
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

const threadChannelId = computed(() => (props.threadTs ? props.channelId ?? null : null))
const targetKey = computed(() => {
    if (props.threadTs) {
        return `slack-${props.channelId}-thread-${props.threadTs}`
    }
    return verba.active ? (verba.active.kind === "verba" ? verba.active.ulid : `slack-${verba.active.id}`) : ""
})
const isVerba = computed(() => verba.active?.kind === "verba" && !props.threadTs)
const hasSlackLimit = computed(() => !isVerba.value || (goesToSlack(activeConversation.value) && !verba.replyTo))
const canSchedule = computed(() => {
    const target = verba.active
    if (props.threadTs) {
        return threadChannelId.value !== null && !props.writeBlockedReason
    }
    if (target?.kind === "verba") {
        return true
    }
    return target?.kind === "slack" && !props.writeBlockedReason
})
const polishLabel = computed(() => (verba.settings?.polish_button === "polish" ? t("Polish with AI") : t("Polish & send")))
const canSend = computed(() => !isSending.value && !props.writeBlockedReason && (!!draft.value.trim() || files.value.length > 0))
const maxCharacters = computed(() => (hasSlackLimit.value ? SLACK_MAX_CHARACTERS : VERBA_MAX_CHARACTERS))
const draftCharacters = computed(() => Array.from(draft.value.trim()).length)
const isTooLong = computed(() => draftCharacters.value > maxCharacters.value)
const showsLength = computed(() => draftCharacters.value >= (hasSlackLimit.value ? SLACK_COUNT_SHOWN_FROM : VERBA_COUNT_SHOWN_FROM))
const lengthText = computed(() => {
    const replacements = { count: draftCharacters.value.toLocaleString(localeTag()), max: maxCharacters.value.toLocaleString(localeTag()) }
    return isTooLong.value
        ? t("Too long to send: :count of :max characters. Shorten it or send it in parts.", replacements)
        : t(":count of :max characters. Longer messages cannot be sent.", replacements)
})

function keptDraftOf(key: string) {
    const desk = isVerba.value ? directDeskOf(activeConversation.value) : undefined
    if (desk && verbaDmForDesk(desk.id)?.ulid === key) {
        moveDraftText(`slack-${desk.id}`, key)
    }
    return draftTextOf(key)
}

watch(targetKey, (key, previousKey) => {
    if (recorder.value && previousKey) {
        holdRecordingFor = previousKey
        stopRecording(false)
    }
    if (previousKey) {
        keepDraftText(previousKey, draft.value)
        holdFiles(previousKey, files.value)
    }
    draft.value = keptDraftOf(key)
    files.value = heldFiles.get(key) ?? []
    problem.value = null
    openPanel.value = null
    channelQuery.value = null
})

draft.value = keptDraftOf(targetKey.value)
files.value = heldFiles.get(targetKey.value) ?? []

watch(draft, (text) => {
    keepDraftText(targetKey.value, text)
    if (!text.trim() && !isSending.value && !files.value.length && !heldFiles.has(targetKey.value)) {
        threadKey.forget(targetKey.value)
        scheduleKey.forget(targetKey.value)
    }
}, { flush: "sync" })
watch(areDraftsLoaded, () => {
    if (!draft.value) {
        draft.value = keptDraftOf(targetKey.value)
    }
})
let isGone = false
onBeforeUnmount(() => {
    isGone = true
    holdFiles(targetKey.value, files.value)
})

const slackWrite = computed(() => {
    if (threadChannelId.value !== null || verba.active?.kind === "slack") {
        const channelId = threadChannelId.value ?? (verba.active?.kind === "slack" ? verba.active.id : 0)
        const write = verba.slackHeaders[channelId]?.write
        return { memberCount: verba.slackHeaders[channelId]?.member_count ?? write?.member_count ?? null, maxFileBytes: write?.max_file_bytes ? Math.max(write.max_file_bytes, write.max_large_file_bytes ?? 0) : null, channels: write?.channels ?? [] }
    }
    return hasSlackLimit.value && activeConversation.value ? verba.directRoutes[activeConversation.value.ulid] ?? null : null
})
const maxFiles = computed(() => (hasSlackLimit.value ? SLACK_MAX_FILES : VERBA_MAX_FILES))

function useQuickReply(reply: string) {
    draft.value = [draft.value.trimEnd(), reply].filter(Boolean).join(" ")
    void nextTick(() => box.value?.focus())
}

const quickReplies = computed(() => {
    const target = verba.active
    if (target?.kind !== "verba" || props.threadTs || draft.value || files.value.length) {
        return []
    }
    const last = verba.messages[target.ulid]?.at(-1)
    return last && last.user_id !== verba.myId ? quickRepliesFor(last.plain ?? plainTextOf(last.body)) : []
})

const slackPeople = ref<{ slack_id: string, name: string, user_id?: number | null }[]>([])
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
    const everyone = goesToSlack(conversation) && conversation.type !== "dm" && !verba.replyTo
        ? EVERYONE_MENTIONS.filter((choice) => choice.name.startsWith(wanted)).map((choice) => ({ id: choice.slack_id, name: choice.name, handle: choice.name }))
        : []
    const inChatIds = new Set(conversation.participants.map((participant) => participant.id))
    const others = wanted
        ? verba.coworkers
            .filter((coworker) => coworker.id !== verba.myId && !coworker.is_bot && coworker.handle && !inChatIds.has(coworker.id) && matches(coworker.name, coworker.handle, coworker.id))
            .map((coworker) => ({ id: coworker.id, name: personName(coworker.id, coworker.name), handle: coworker.handle!, detail: coworker.employer?.name ?? undefined }))
        : []
    return [...everyone, ...inChat, ...others].slice(0, 7)
})

const channelChoices = computed(() => {
    const wanted = channelQuery.value?.toLowerCase()
    if (wanted === undefined) {
        return []
    }
    return (slackWrite.value?.channels ?? []).filter((channel) => {
        const name = channel.label.toLowerCase()
        return name.startsWith(wanted) || name.split(/[\s_-]+/).some((word) => word.startsWith(wanted))
    }).slice(0, 8)
})

function chooseChannel(channel: { id: string, label: string }) {
    const query = channelQuery.value ?? ""
    channelQuery.value = null
    box.value?.replaceBeforeCaretWithMention(query.length + 1, channel.id, channel.label, "#")
}

function insertAtCaret(text: string) {
    if (box.value) {
        box.value.insertText(text)
        return
    }
    draft.value += text
}

function format(kind: BoxFormat) {
    openPanel.value = null
    box.value?.toggle(kind)
}

const linkDraft = ref<{ start: number, end: number, text: string, address: string } | null>(null)

function openLinkDialog() {
    const { from: start, to: end, text: selected } = box.value?.selection() ?? { from: 0, to: 0, text: "" }
    const isAddress = looksLikeWebAddress(selected)
    openPanel.value = null
    linkDraft.value = { start, end, text: isAddress ? "" : selected, address: isAddress ? selected.trim() : "" }
}

function closeLinkDialog(markup: string | null = null) {
    const range = linkDraft.value
    linkDraft.value = null
    void nextTick(() => {
        if (!range || markup === null) {
            box.value?.focus()
            return
        }
        const labelled = /^\[([^\]]+)\]\((\S+)\)$/.exec(markup)
        box.value?.linkRange(range.start, range.end, labelled ? labelled[1] : markup, labelled ? labelled[2] : markup)
    })
}

const FORMATTING_SHOWN = "verba.formatting-shown"
const isFormattingShown = ref(localStorage.getItem(FORMATTING_SHOWN) !== "no")

function toggleFormatting() {
    isFormattingShown.value = !isFormattingShown.value
    localStorage.setItem(FORMATTING_SHOWN, isFormattingShown.value ? "yes" : "no")
    void nextTick(() => box.value?.focus())
}



function onInput() {
    problem.value = null
    if (isVerba.value) {
        announceTyping()
    }
    const beforeCaret = box.value?.textBeforeCaret() ?? draft.value
    const match = /(?:^|\s)@([\p{L}\p{N}._-]*)$/u.exec(beforeCaret)
    mentionQuery.value = match ? match[1] : null
    const channel = box.value?.isActive("codeBlock") ? null : /(?:^|\s)#([\p{L}\p{N}._-]*)$/u.exec(beforeCaret)
    if (channelQuery.value !== (channel?.[1] ?? null)) {
        channelIndex.value = 0
    }
    channelQuery.value = channel?.[1] ?? null
    void readEmojiQuery(beforeCaret)
}

let insertedMention: string | null = null

function toggleMention() {
    const before = box.value?.textBeforeCaret() ?? draft.value
    if (mentionQuery.value !== null) {
        if (insertedMention && mentionQuery.value === "" && before.endsWith(insertedMention)) {
            replaceBeforeCaret(insertedMention.length, "")
        }
        insertedMention = null
        mentionQuery.value = null
        return
    }
    if (/(?:^|\s)@[\p{L}\p{N}._-]*$/u.test(before)) {
        insertedMention = null
        mentionQuery.value = before.slice(before.lastIndexOf("@") + 1)
        box.value?.focus()
        return
    }
    const typed = before && !/\s$/.test(before) ? " @" : "@"
    insertedMention = typed
    insertAtCaret(typed)
    mentionQuery.value = ""
}

type MentionChoice = { id: number | string, handle: string, slackId?: string }

function chooseMention(choice: MentionChoice) {
    const query = mentionQuery.value ?? ""
    mentionQuery.value = null
    const id = choice.slackId ? choice.slackId.replace(/^@/, "") : String(choice.id)
    box.value?.replaceBeforeCaretWithMention(query.length + 1, id, choice.handle)
}

function labelOf(id: string): string {
    if (id.startsWith("!")) {
        return id.slice(1)
    }
    if (id.startsWith("#")) {
        return slackWrite.value?.channels.find((channel) => channel.id === id.slice(1))?.label ?? allDesks.value.find((desk) => desk.slack_id === id.slice(1))?.name ?? id.slice(1)
    }
    if (!isVerba.value) {
        return slackPeople.value.find((person) => person.slack_id === id)?.name ?? id
    }
    const userId = Number(id)
    const known = activeConversation.value?.participants.find((participant) => participant.id === userId) ?? verba.coworkers.find((coworker) => coworker.id === userId)
    return known?.handle ?? known?.name ?? id
}

function addFiles(incoming: FileList | File[]) {
    problem.value = null
    let leftOut = 0
    for (const file of Array.from(incoming)) {
        const limit = slackWrite.value?.maxFileBytes ?? (file.type.startsWith("video/") ? MAX_VIDEO_BYTES : MAX_FILE_BYTES)
        if (files.value.length >= maxFiles.value) {
            leftOut += 1
            continue
        }
        if (file.size > limit) {
            problem.value = t(":name is too big. The limit is :limit MB.", { name: file.name, limit: Math.floor(limit / 1048576) })
            continue
        }
        files.value.push(file)
    }
    if (leftOut) {
        problem.value = tp("Up to :max files in one message, so 1 file was left out.", "Up to :max files in one message, so :count files were left out.", leftOut, { max: maxFiles.value })
    }
}

const sendsOnDrop = computed(() => {
    const conversation = activeConversation.value
    const staysInVerba = isVerba.value && !!conversation && (!!verba.replyTo || !sharesSlack(conversation) || verba.directRoutes[conversation.ulid]?.sendsTo === "aiku")
    return staysInVerba && !!verba.settings?.verba_send_on_drop
})

function dropFiles(incoming: FileList) {
    addFiles(incoming)
    if (openPanel.value || document.querySelector(".dialog-backdrop")) {
        return
    }
    if (!files.value.length || !sendsOnDrop.value) {
        box.value?.focus()
        return
    }
    const leftOut = problem.value
    void send().catch(() => undefined)
    void nextTick(() => (problem.value ??= leftOut))
}

function onPaste(event: ClipboardEvent) {
    const pasted = Array.from(event.clipboardData?.files ?? [])
    if (pasted.length) {
        event.preventDefault()
        addFiles(pasted)
    }
}

const confirmingEveryone = ref<(() => void) | null>(null)
const wordsForSlack = (body: string) => (isVerba.value && activeConversation.value ? slackTextOf(activeConversation.value.ulid, body) : body)
const mustConfirmEveryone = (body: string) => hasSlackLimit.value && needsEveryoneConfirm(wordsForSlack(body), slackWrite.value?.memberCount)

function confirmEveryone() {
    const proceed = confirmingEveryone.value
    confirmingEveryone.value = null
    proceed?.()
}

async function send(body = draft.value, notifyEveryone = false) {
    const isDraft = body === draft.value
    const attached = isDraft ? [...files.value] : []
    if (isSending.value || props.writeBlockedReason || (isDraft && isTooLong.value) || (!body.trim() && !attached.length)) {
        return
    }
    if (!notifyEveryone && mustConfirmEveryone(body)) {
        confirmingEveryone.value = () => void send(body, true)
        return
    }
    if (threadChannelId.value !== null) {
        await sendInThread(threadChannelId.value, { body, files: attached, notifyEveryone })
        return
    }
    const sentFrom = targetKey.value
    const replyTo = verba.replyTo
    if (isDraft) {
        draft.value = ""
        files.value = []
        mentionQuery.value = null
    }
    problem.value = null
    box.value?.focus()
    try {
        await sendToActiveChat({ body, files: attached, notifyEveryone })
    } catch (error) {
        if (!(error instanceof EveryoneConfirmNeeded)) {
            throw error
        }
        if (sentFrom !== targetKey.value) {
            keepDraftText(sentFrom, [draftTextOf(sentFrom), body].filter((part) => part.trim()).join("\n"))
            holdFiles(sentFrom, [...attached, ...(heldFiles.get(sentFrom) ?? [])])
            return
        }
        if (isDraft && !draft.value) {
            draft.value = body
            files.value = attached
        }
        verba.replyTo = replyTo
        confirmingEveryone.value = () => void send(body, true)
    }
}


async function sendInThread(channelId: number, outgoing: { body?: string, files?: File[], voice?: { file: Blob, seconds: number, key: string }, notifyEveryone?: boolean }) {
    isSending.value = true
    problem.value = null
    const isDraft = outgoing.body === draft.value
    const sentFrom = targetKey.value
    try {
        const key = outgoing.voice?.key ?? threadKey.keyFor(targetKey.value, alsoToChannel.value, outgoing.body, outgoing.files?.map((file) => [file.name, file.size, file.lastModified]))
        await postToSlackChannel(channelId, { ...outgoing, threadTs: props.threadTs, alsoToChannel: alsoToChannel.value && !outgoing.files?.length && !outgoing.voice, key })
        if (isDraft && !outgoing.voice) {
            threadKey.forget(sentFrom)
        } else {
            threadKey.clear(key)
        }
        if (isDraft && !isGone && sentFrom === targetKey.value) {
            draft.value = withoutSent(draft.value, outgoing.body ?? "")
            mentionQuery.value = null
            files.value = files.value.filter((file) => !outgoing.files?.includes(file))
            alsoToChannel.value = false
        } else if (isDraft) {
            keepDraftText(sentFrom, withoutSent(draftTextOf(sentFrom), outgoing.body ?? ""))
            holdFiles(sentFrom, (heldFiles.get(sentFrom) ?? []).filter((file) => !outgoing.files?.includes(file)))
        }
        emit("threadSent")
    } catch (error) {
        if (asksAboutEveryone(error) && !outgoing.notifyEveryone) {
            confirmingEveryone.value = () => void sendInThread(channelId, { ...outgoing, notifyEveryone: true })
            return
        }
        problem.value = t("Not sent: :reason", { reason: firstProblemOf(error) })
        if (outgoing.voice) {
            throw error
        }
    } finally {
        isSending.value = false
        box.value?.focus()
    }
}

async function polish(alsoSend = verba.settings?.polish_button !== "polish") {
    if (!draft.value.trim() || isSending.value) {
        return
    }
    isSending.value = true
    problem.value = null
    const typedIn = targetKey.value
    const typed = draft.value
    try {
        const result = await polishText(typed)
        if (isGone || typedIn !== targetKey.value || typed !== draft.value) {
            return
        }
        draft.value = result.text
        if (alsoSend) {
            isSending.value = false
            await send(result.text)
        }
    } catch (error) {
        if (typedIn === targetKey.value) problem.value = t("Could not polish: :problem", { problem: firstProblemOf(error) })
    } finally {
        isSending.value = false
    }
}

function onKey(event: KeyboardEvent): boolean {
    if (event.isComposing || event.keyCode === 229) {
        return false
    }
    if (emojiChoices.value.length) {
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            const count = emojiChoices.value.length
            emojiIndex.value = (emojiIndex.value + (event.key === "ArrowDown" ? 1 : count - 1)) % count
            return true
        }
        if (event.key === "Enter" || event.key === "Tab") {
            chooseEmoji(emojiChoices.value[Math.min(emojiIndex.value, emojiChoices.value.length - 1)])
            return true
        }
        if (event.key === "Escape") {
            event.stopPropagation()
            emojiQuery.value = null
            return true
        }
    }
    if (channelChoices.value.length) {
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            const count = channelChoices.value.length
            channelIndex.value = (channelIndex.value + (event.key === "ArrowDown" ? 1 : count - 1)) % count
            return true
        }
        if (event.key === "Enter" || event.key === "Tab") {
            chooseChannel(channelChoices.value[channelIndex.value] ?? channelChoices.value[0])
            return true
        }
        if (event.key === "Escape") {
            event.stopPropagation()
            channelQuery.value = null
            return true
        }
    }
    if (mentionChoices.value.length && (event.key === "Enter" || event.key === "Tab")) {
        chooseMention(mentionChoices.value[0])
        return true
    }
    if (event.key === "Escape" && (mentionQuery.value !== null || openPanel.value)) {
        event.stopPropagation()
        mentionQuery.value = null
        openPanel.value = null
        return true
    }
    const isLinkKey = (event.ctrlKey || event.metaKey) && !event.altKey && ((!event.shiftKey && event.key.toLowerCase() === "k") || (event.shiftKey && event.key.toLowerCase() === "u"))
    if (isVerba.value && isLinkKey) {
        openLinkDialog()
        return true
    }
    if (event.key !== "Enter") {
        return false
    }
    if ((event.ctrlKey || event.metaKey) && event.shiftKey) {
        void polish(true)
        return true
    }
    if (event.ctrlKey || event.metaKey || event.shiftKey || box.value?.isInStructure()) {
        return false
    }
    void send()
    return true
}

async function sendGif(url: string) {
    openPanel.value = null
    await send(url)
}

let noticeTimer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => clearTimeout(noticeTimer))

async function sendLater(date: Date, notifyEveryone = false) {
    isChoosingTime.value = false
    openPanel.value = null
    const target = verba.active
    const text = draft.value.trim()
    if (!target || !text || isTooLong.value) {
        return
    }
    if (!notifyEveryone && mustConfirmEveryone(text)) {
        confirmingEveryone.value = () => void sendLater(date, true)
        return
    }
    problem.value = null
    const sentFrom = targetKey.value
    try {
        const key = scheduleKey.keyFor(targetKey.value, alsoToChannel.value, text, verba.replyTo?.id)
        const slackChannelId = threadChannelId.value ?? (target.kind === "slack" ? target.id : verba.replyTo ? null : await slackChannelForSending(target.ulid))
        if (slackChannelId !== null) {
            await scheduleSlackMessage(slackChannelId, wordsForSlack(text), serverDateTime(date), { notifyEveryone, threadTs: props.threadTs, alsoToChannel: !!props.threadTs && alsoToChannel.value, key })
        } else if (target.kind === "verba") {
            await scheduleMessage(target.ulid, withChannelNames(text, verba.directRoutes[target.ulid]?.channels), serverDateTime(date), verba.replyTo?.id, key)
        }
        scheduleKey.forget(sentFrom)
        if (!isGone && sentFrom === targetKey.value) {
            draft.value = withoutSent(draft.value, text)
            alsoToChannel.value = false
            if (!props.threadTs) {
                verba.replyTo = null
            }
        } else {
            keepDraftText(sentFrom, withoutSent(draftTextOf(sentFrom), text))
        }
        notice.value = t("Scheduled for :day :hour.", { day: describeDay(date), hour: describeHour(date) })
        clearTimeout(noticeTimer)
        noticeTimer = setTimeout(() => (notice.value = null), 5000)
    } catch (error) {
        if (asksAboutEveryone(error) && !notifyEveryone) {
            confirmingEveryone.value = () => void sendLater(date, true)
            return
        }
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

async function sendVoice(voice: Blob, seconds: number, key: string = crypto.randomUUID()): Promise<boolean> {
    isSending.value = true
    problem.value = null
    const sentFrom = targetKey.value
    const isInThread = threadChannelId.value !== null
    try {
        if (threadChannelId.value !== null) {
            await sendInThread(threadChannelId.value, { voice: { file: voice, seconds, key } })
        } else {
            await sendToActiveChat({ voice: { file: voice, seconds } })
        }
        return true
    } catch (error) {
        if (isInThread && !heldVoices.has(sentFrom)) {
            holdVoice(sentFrom, voice, seconds, key)
        }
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
    if (await sendVoice(held.blob, held.seconds, held.key)) {
        dropHeldVoice(key)
    }
}

const secondsLeft = computed(() => MAX_VOICE_SECONDS - recordedSeconds.value)

defineExpose({ dropFiles, focus: () => box.value?.focus() })
</script>

<template>
    <form class="composer" :class="{ 'in-thread': !!threadTs }" @submit.prevent="send()">
        <div v-if="quickReplies.length" class="quick-replies">
            <button v-for="reply in quickReplies" :key="reply" type="button" class="chip" @click="useQuickReply(reply)">{{ reply }}</button>
        </div>
        <p v-if="writeBlockedReason" class="blocked">{{ writeBlockedReason }}</p>
        <div v-else class="box" :class="{ recording: !!recorder }">
            <div v-if="verba.replyTo && !threadTs" class="reply-banner">
                <span>{{ t("Replying to") }} <strong>{{ personName(verba.replyTo.user_id, verba.replyTo.user_name) }}</strong>: {{ (verba.replyTo.plain ?? plainTextOf(verba.replyTo.body)).slice(0, 120) }}</span>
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
                    <button type="button" class="tool" :title="t('Bold (Ctrl+B)')" :aria-label="t('Bold')" @mousedown.prevent @click="format('bold')"><Icon :icon="faBold" /></button>
                    <button type="button" class="tool" :title="t('Italic (Ctrl+I)')" :aria-label="t('Italic')" @mousedown.prevent @click="format('italic')"><Icon :icon="faItalic" /></button>
                    <button type="button" class="tool" :title="t('Strikethrough (Ctrl+Shift+X)')" :aria-label="t('Strikethrough')" @mousedown.prevent @click="format('strike')"><Icon :icon="faStrikethrough" /></button>
                    <button v-if="isVerba" type="button" class="tool" :title="t('Link (Ctrl+K)')" :aria-label="t('Link')" @mousedown.prevent @click="openLinkDialog"><Icon :icon="faLink" /></button>
                    <span class="divider" aria-hidden="true" />
                    <button type="button" class="tool" :title="t('Numbered list (Ctrl+Shift+7)')" :aria-label="t('Numbered list')" @mousedown.prevent @click="format('orderedList')"><Icon :icon="faListOl" /></button>
                    <button type="button" class="tool" :title="t('Bulleted list (Ctrl+Shift+8)')" :aria-label="t('Bulleted list')" @mousedown.prevent @click="format('bulletList')"><Icon :icon="faListUl" /></button>
                    <span class="divider" aria-hidden="true" />
                    <button type="button" class="tool" :title="t('Quote (Ctrl+Shift+9)')" :aria-label="t('Quote')" @mousedown.prevent @click="format('blockquote')"><Icon :icon="faQuoteRight" /></button>
                    <button type="button" class="tool" :title="t('Code (Ctrl+Shift+C)')" :aria-label="t('Code')" @mousedown.prevent @click="format('code')"><Icon :icon="faCode" /></button>
                    <button type="button" class="tool" :title="t('Code block (Ctrl+Alt+Shift+C)')" :aria-label="t('Code block')" @mousedown.prevent @click="format('codeBlock')"><Icon :icon="faBracketsCurly" /></button>
                </div>
                <RichMessageBox
                    ref="box"
                    v-model="draft"
                    :placeholder="placeholder"
                    :mode="isVerba ? 'verba' : 'slack'"
                    :label-of="labelOf"
                    :on-key="onKey"
                    @input="onInput"
                    @paste="onPaste"
                />
                <div v-if="emojiChoices.length" class="menu mentions emoji-choices" role="listbox">
                    <button v-for="(entry, index) in emojiChoices" :key="entry.emoji" type="button" role="option" class="emoji-choice" :class="{ active: index === emojiIndex }" :aria-selected="index === emojiIndex" @mousedown.prevent="chooseEmoji(entry)" @mouseenter="emojiIndex = index">
                        <span class="emoji-glyph"><EmojiGlyph :emoji="withTone(entry, emojiPreferences.tone)" /></span>
                        <span class="emoji-code">:{{ entry.codes[0] ?? entry.name.replaceAll(" ", "_") }}:</span>
                    </button>
                </div>
                <div v-else-if="channelChoices.length" class="menu mentions" role="listbox">
                    <button v-for="(channel, index) in channelChoices" :key="channel.id" type="button" role="option" class="mention-choice channel-choice" :class="{ active: index === channelIndex }" :aria-selected="index === channelIndex" @mousedown.prevent="chooseChannel(channel)" @mouseenter="channelIndex = index"><Icon :icon="faHashtag" /><span class="mention-name">{{ channel.label }}</span></button>
                </div>
                <div v-else-if="mentionChoices.length" class="menu mentions">
                    <button v-for="participant in mentionChoices" :key="participant.id" type="button" class="mention-choice" @click="chooseMention(participant)"><PersonAvatar :name="participant.name" :url="participant.userId ? avatarUrlOf(participant.userId) : typeof participant.id === 'number' ? avatarUrlOf(participant.id) : null" :colour-id="participant.userId ?? (typeof participant.id === 'number' ? participant.id : 0)" :size="22" :radius="999" /><span class="mention-name">{{ participant.name }}</span> <span v-if="!participant.slackId || participant.slackId.startsWith('!')" class="muted-text">@{{ participant.handle }}<template v-if="participant.detail"> · {{ participant.detail }}</template></span></button>
                </div>
                <div class="tools">
                    <template v-if="!!verba.active && (!threadTs || threadChannelId !== null)">
                        <button type="button" class="tool round" :title="t('Attach files')" :aria-label="t('Attach files')" @click="fileInput?.click()"><Icon :icon="faPlus" /></button>
                        <input ref="fileInput" type="file" multiple hidden @change="addFiles(($event.target as HTMLInputElement).files ?? []); ($event.target as HTMLInputElement).value = ''">
                    </template>
                    <button type="button" class="tool" :class="{ on: isFormattingShown }" :title="isFormattingShown ? t('Hide formatting') : t('Show formatting')" :aria-pressed="isFormattingShown" :aria-label="t('Formatting')" @click="toggleFormatting"><span class="format-label">Aa</span></button>
                    <button type="button" class="tool" :title="t('Emoji')" :aria-label="t('Emoji')" @click="togglePanel('emoji', $event)"><Icon :icon="faSmile" /></button>
                    <button type="button" class="tool" :title="t('Mention someone')" :aria-label="t('Mention someone')" @mousedown.prevent @click="toggleMention"><Icon :icon="faAt" /></button>
                    <template v-if="!!verba.active && (!threadTs || threadChannelId !== null)">
                        <button v-if="!threadTs" type="button" class="tool gif" :title="t('Send a GIF')" :aria-label="t('Send a GIF')" @click="togglePanel('gif', $event)">GIF</button>
                        <span class="divider" aria-hidden="true" />
                        <button type="button" class="tool" :title="t('Record a voice note')" :aria-label="t('Record a voice note')" :disabled="isSending" @click="startRecording"><Icon :icon="faMicrophone" /></button>
                    </template>
                    <span class="spacer" />
                    <span v-if="showsLength" :class="isTooLong ? 'problem' : 'muted-text'" :role="isTooLong ? 'alert' : 'status'">{{ lengthText }}</span>
                    <button v-if="draft.trim()" type="button" class="polish" :disabled="isSending" :title="t('Ctrl+Shift+Enter polishes and sends')" @click="polish()">{{ polishLabel }}</button>
                    <div class="send-group" :class="{ ready: canSend && !isTooLong }">
                        <button type="submit" class="send" :disabled="!canSend || isTooLong" :aria-label="t('Send')" :title="t('Enter sends · Ctrl+Shift+Enter polishes and sends')">
                            <Icon :icon="faPaperPlane" />
                        </button>
                        <template v-if="canSchedule">
                            <span class="send-divider" aria-hidden="true" />
                            <button type="button" class="send later" :disabled="isTooLong" :aria-label="t('Send later')" :title="t('Send later')" @click="togglePanel('later', $event)"><Icon :icon="faChevronDown" /></button>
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
        <EveryoneConfirmDialog v-if="confirmingEveryone" @confirm="confirmEveryone" @close="confirmingEveryone = null" />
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

.rich-box {
    display: block;
    width: 100%;
    font-size: 15px;
    line-height: 1.46;
}

.rich-box :deep(.ProseMirror) {
    padding: 10px 14px 4px;
    min-height: 44px;
    max-height: 50vh;
}

.rich-box :deep(.ProseMirror p.is-editor-empty:first-child::before) {
    color: var(--chat-faint);
}

.emoji-choice {
    display: flex;
    align-items: center;
    gap: 10px;
}

.emoji-choice.active,
.channel-choice.active {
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
