<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue"
import axios from "axios"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faRedo, faTimes } from "@fal"
import { useIsVerbaPhone } from "@/Composables/useVerbaPhone"
import DeskMessageEditor, { type DeskPerson } from "@/Components/Messaging/DeskMessageEditor.vue"
import { mentionsEveryone } from "@/Components/Messaging/deskMarkup"
import { formatBytes } from "@/Composables/useUploadLimits"
import { useSlackLive, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import PolishMessageButton from "@/Components/Chat/PolishMessageButton.vue"
import { useMessageKey } from "@/Components/Messaging/messageKeys"
import { heldFiles, loadDraft, saveDraft, sendClaim, unansweredSendKeys, unsentVoices, UPLOADED_FILE_KEPT_MS, withoutSent, type UnsentVoice } from "@/Components/Messaging/deskDrafts"
import type { SlackStreamMessage } from "@/Components/Messaging/Slack/SlackMessageRow.vue"
import SendLaterButton from "@/Components/Messaging/SendLaterButton.vue"
import ScheduledMessagesDialog from "@/Components/Messaging/ScheduledMessagesDialog.vue"
import { errorOf, useScheduledMessages, wallClockLabel } from "@/Components/Messaging/scheduledMessages"
import { SLACK_MESSAGE_COUNT_SHOWN_FROM, SLACK_MESSAGE_MAX_CHARACTERS, staffMessageCharacters } from "@/Components/Messaging/staffMessageLimit"
import { useLocaleStore } from "@/Stores/locale"

export interface SlackWriteState {
    allowed: boolean
    reason: string | null
    stand_in?: boolean
    direct?: boolean
    connect_url: string | null
    people?: DeskPerson[]
    channels?: DeskPerson[]
    member_count?: number
    max_file_bytes?: number
    max_large_file_bytes?: number | null
}

export interface SlackSentMessage {
    ts: string
    at: number
    message: SlackStreamMessage | null
    parent: SlackStreamMessage | null
    stand_in?: boolean
}

const isVerbaPhone = useIsVerbaPhone()

const props = defineProps<{
    channelId: number
    write: SlackWriteState
    threadTs?: string | null
    channelName?: string | null
    placeholder?: string
    liveChannel?: string | null
    embedded?: boolean
}>()

const emit = defineEmits<{ (e: "sent", sent: SlackSentMessage): void; (e: "sending", text: string): void; (e: "unsent"): void; (e: "failed"): void; (e: "recovered", text: string): void; (e: "typing"): void }>()

const text = ref(loadDraft(props.channelId, props.threadTs))
const rootEl = ref<HTMLElement | null>(null)
const editorRef = ref<InstanceType<typeof DeskMessageEditor> | null>(null)
const alsoToChannel = ref(false)
const sending = ref(false)
const error = ref<string | null>(null)
const polishFeedback = ref<{ text: string; isError: boolean } | null>(null)
watch(text, (value) => {
    if (!value.trim()) polishFeedback.value = null
})
const confirmingEveryone = ref(false)
const offerConnect = ref(false)
const scheduling = ref(false)
const scheduledNotice = ref<string | null>(null)
const pendingScheduleAt = ref<string | null>(null)
const showScheduled = ref(false)
const sendLater = ref<InstanceType<typeof SendLaterButton> | null>(null)
const { load: loadScheduled, waiting: scheduledWaiting, failed: scheduledFailed } = useScheduledMessages()
const EVERYONE_CONFIRM_ABOVE = 6
const MAX_FILES = 10
const messageKey = useMessageKey("send")
const scheduleKey = useMessageKey("schedule")

library.add(faCheck, faRedo, faTimes)

interface AttachedFile {
    key: string
    file: File
    progress: number
    status: "uploading" | "done" | "failed"
    error: string | null
    fileId: string | null
}

const PENDING_MESSAGE_SECONDS = 60
const fileInput = ref<HTMLInputElement | null>(null)
const attached = ref<AttachedFile[]>([])
const pendingFiles = ref<{ ids: string[]; names: string[] } | null>(null)
let pendingTimer: ReturnType<typeof setTimeout> | null = null

const canAttach = computed(() => props.write.allowed && !props.write.reason && !sending.value)
const attachLabel = computed(() => props.write.stand_in ? ctrans("Connect your Slack to send files") : ctrans("Attach files"))
const isUploading = computed(() => attached.value.some((item) => item.status === "uploading"))
const hasFailed = computed(() => attached.value.some((item) => item.status === "failed"))
const locale = useLocaleStore()
const messageCharacters = computed(() => staffMessageCharacters(text.value))
const isMessageTooLong = computed(() => messageCharacters.value > SLACK_MESSAGE_MAX_CHARACTERS)
const showsMessageLength = computed(() => messageCharacters.value >= SLACK_MESSAGE_COUNT_SHOWN_FROM)
const messageLengthText = computed(() => {
    const replacements = { count: locale.number(messageCharacters.value), max: locale.number(SLACK_MESSAGE_MAX_CHARACTERS) }

    return isMessageTooLong.value
        ? ctrans("Too long to send: :count of :max characters. Shorten it or send it in parts.", replacements)
        : ctrans(":count of :max characters. Longer messages cannot be sent.", replacements)
})
const readyFileIds = computed(() => attached.value.filter((item) => item.status === "done").map((item) => item.fileId as string))
const maxBytes = computed(() => props.write.max_file_bytes ?? 95 * 1024 * 1024)
const largestBytes = computed(() => Math.max(maxBytes.value, props.write.max_large_file_bytes ?? 0))
const LARGE_STATUS_POLL_MS = 2000
const LARGE_RELAY_MAX_MS = 35 * 60 * 1000

const uploadErrorOf = (e: any): string =>
    e?.response?.status === 413
        ? ctrans("This file is larger than the server accepts.")
        : e?.response?.status === 429
            ? ctrans("You are sending too fast. Try again in a moment.")
            : e?.response?.data?.errors?.slack?.[0] ?? e?.response?.data?.errors?.file?.[0] ?? e?.response?.data?.message ?? ctrans("The file was not uploaded. Try again.")

const putPart = (url: string, blob: Blob, onProgress: (loaded: number) => void) => new Promise<string>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open("PUT", url)
    xhr.upload.onprogress = (event) => onProgress(event.loaded)
    xhr.onload = () => {
        const etag = xhr.getResponseHeader("ETag")
        if (xhr.status < 300 && etag) resolve(etag)
        else reject(new Error("part refused"))
    }
    xhr.onerror = () => reject(new Error("part not sent"))
    xhr.send(blob)
})

const isAttached = (item: AttachedFile) => attached.value.some((candidate) => candidate.key === item.key)

const uploadLarge = async (item: AttachedFile) => {
    const slackChannel = props.channelId
    const { data: started } = await axios.post(route("grp.chat.staff.slack.large-files.start", { slackChannel }), {
        name: item.file.name,
        size: item.file.size,
        mime_type: item.file.type || "application/octet-stream",
    })
    const sent: number[] = []
    const parts: { part: number; etag: string }[] = []
    // shortcut: parts go one after another; send two or three at once if staff find 1 GB too slow
    for (const [index, url] of (started.urls as string[]).entries()) {
        if (!isAttached(item) || props.channelId !== slackChannel) return null
        const blob = item.file.slice(index * started.part_bytes, (index + 1) * started.part_bytes)
        const etag = await putPart(url, blob, (loaded) => {
            sent[index] = loaded
            item.progress = Math.min(0.99, sent.reduce((total, value) => total + (value ?? 0), 0) / item.file.size)
        }).catch(() => {
            throw new Error(ctrans("The file did not reach storage. Check your connection and try again."))
        })
        parts.push({ part: index + 1, etag })
    }
    if (!isAttached(item) || props.channelId !== slackChannel) return null
    let { data: state } = await axios.post(route("grp.chat.staff.slack.large-files.complete", { slackChannel, upload: started.upload }), { parts })
    item.progress = 1
    const giveUpAt = Date.now() + LARGE_RELAY_MAX_MS
    while (state.state === "relaying" && isAttached(item) && props.channelId === slackChannel) {
        if (Date.now() > giveUpAt) throw new Error(ctrans("Slack is taking too long with this file. Try again."))
        await new Promise((resolve) => setTimeout(resolve, LARGE_STATUS_POLL_MS))
        state = await axios.get(route("grp.chat.staff.slack.large-files.show", { slackChannel, upload: started.upload }))
            .then((response) => response.data)
            .catch((e) => e?.response?.status === 404 ? { state: "failed", error: null } : state)
    }
    if (state.state === "failed") throw new Error(state.error ?? ctrans("Slack did not accept this file. Try again."))
    return state.file_id as string | null
}

const upload = async (item: AttachedFile) => {
    item.status = "uploading"
    item.progress = 0
    item.error = null
    if (item.file.size > maxBytes.value) {
        try {
            item.fileId = await uploadLarge(item)
            item.status = item.fileId ? "done" : "failed"
        } catch (e: any) {
            item.status = "failed"
            item.error = e?.response ? uploadErrorOf(e) : e?.message ?? ctrans("The file was not uploaded. Try again.")
        }
        return
    }
    const form = new FormData()
    form.append("file", item.file)
    try {
        const { data } = await axios.post(route("grp.chat.staff.slack.files.upload", { slackChannel: props.channelId }), form, {
            onUploadProgress: (event) => {
                item.progress = event.total ? event.loaded / event.total : 0
            },
        })
        item.fileId = data.file_id
        item.status = "done"
    } catch (e: any) {
        item.status = "failed"
        item.error = uploadErrorOf(e)
    }
}

const pad = (value: number) => String(value).padStart(2, "0")

const holdFiles = (channelId: number, threadTs?: string | null) => {
    const place = `${channelId}:${threadTs ?? ""}`
    if (attached.value.length) heldFiles.set(place, attached.value.map((item) => ({ file: item.file, fileId: item.fileId, heldAt: Date.now() })))
    else heldFiles.delete(place)
}

const takeHeldFiles = () => {
    const place = `${props.channelId}:${props.threadTs ?? ""}`
    const held = heldFiles.get(place)
    if (!held) return
    heldFiles.delete(place)
    for (const { file, fileId, heldAt } of held) {
        const isStillThere = fileId !== null && Date.now() - heldAt < UPLOADED_FILE_KEPT_MS
        attached.value.push({ key: crypto.randomUUID(), file, progress: isStillThere ? 1 : 0, status: isStillThere ? "done" : "uploading", error: null, fileId: isStillThere ? fileId : null })
        if (!isStillThere) upload(attached.value[attached.value.length - 1])
    }
}

const addFiles = (files: File[]) => {
    if (!canAttach.value) return
    const allowed = files.slice(0, Math.max(0, MAX_FILES - attached.value.length))
    const leftOut = files.length - allowed.length
    if (leftOut) {
        error.value = leftOut === 1
            ? ctrans("A message can carry up to :max attachments, so 1 file was left out.", { max: String(MAX_FILES) })
            : ctrans("A message can carry up to :max attachments, so :count files were left out.", { max: String(MAX_FILES), count: String(leftOut) })
    }
    for (const original of allowed) {
        const now = new Date()
        const isPastedImage = original.type.startsWith("image/") && /^image\.\w+$/i.test(original.name)
        const file = isPastedImage
            ? new File([original], `image-${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}-${pad(now.getHours())}${pad(now.getMinutes())}.${original.type.split("/")[1] === "jpeg" ? "jpg" : original.type.split("/")[1]}`, { type: original.type })
            : original
        const item: AttachedFile = { key: crypto.randomUUID(), file, progress: 0, status: "uploading", error: null, fileId: null }
        attached.value.push(item)
        const reactive = attached.value[attached.value.length - 1]
        if (file.size > largestBytes.value) {
            reactive.status = "failed"
            reactive.error = ctrans("Larger than the :size aiku can send to Slack.", { size: formatBytes(largestBytes.value) })
        } else {
            upload(reactive)
        }
    }
}

const onPick = (event: Event) => {
    const input = event.target as HTMLInputElement
    addFiles(Array.from(input.files ?? []))
    input.value = ""
}

const onPaste = (event: ClipboardEvent) => {
    const files = Array.from(event.clipboardData?.files ?? [])
    if (!files.length || !canAttach.value) return
    event.preventDefault()
    addFiles(files)
}

const onDrop = (event: DragEvent) => {
    if (!event.dataTransfer?.types.includes("Files")) return
    event.preventDefault()
    event.stopPropagation()
    addFiles(Array.from(event.dataTransfer.files))
}

const onDragOver = (event: DragEvent) => {
    if (event.dataTransfer?.types.includes("Files")) event.preventDefault()
}

const removeFile = (item: AttachedFile) => {
    attached.value = attached.value.filter((candidate) => candidate.key !== item.key)
}

const clearPending = () => {
    pendingFiles.value = null
    if (pendingTimer) clearTimeout(pendingTimer)
}

const filesArrived = (arrived: (string | number)[]) => {
    if (pendingFiles.value?.ids.some((id) => arrived.includes(id))) clearPending()
}
useSlackLive(() => props.liveChannel, (event: SlackLiveEvent) => filesArrived((event.message?.files ?? []).map((file) => file.id)))

const chatElement = () => rootEl.value?.closest<HTMLElement>("[data-chat-drop]") ?? rootEl.value?.parentElement ?? null

let dropTarget: HTMLElement | null = null
onMounted(() => {
    takeHeldFiles()
    loadScheduled()
    dropTarget = chatElement()
    dropTarget?.addEventListener("dragover", onDragOver)
    dropTarget?.addEventListener("drop", onDrop)
})
let isGone = false
const keepText = (channelId: number, threadTs: string | null, body: string) => saveDraft(channelId, threadTs, [loadDraft(channelId, threadTs), body].filter((part) => part.trim()).join("\n"))
onBeforeUnmount(() => {
    isGone = true
    holdFiles(props.channelId, props.threadTs)
    dropTarget?.removeEventListener("dragover", onDragOver)
    dropTarget?.removeEventListener("drop", onDrop)
    if (pendingTimer) clearTimeout(pendingTimer)
})

const voiceDisabledReason = computed(() => props.write.stand_in
    ? ctrans("Connect your Slack to send voice messages")
    : !canAttach.value || attached.value.length ? ctrans("Voice messages cannot be sent right now") : null)

const transcribe = async (file: File): Promise<string> => {
    const form = new FormData()
    form.append("voice", file)
    try {
        const { data } = await axios.post(route("grp.chat.staff.voice.transcribe"), form)
        return String(data.text ?? "").trim()
    } catch {
        return ""
    }
}

const unsentVoice = computed(() => unsentVoices.value.find((voice) => voice.channelId === props.channelId && voice.threadTs === (props.threadTs ?? null)) ?? null)
const dropUnsentVoice = (key: string) => (unsentVoices.value = unsentVoices.value.filter((voice) => voice.key !== key))
const sendVoice = async (file: File, again: UnsentVoice | null = null) => {
    if (sending.value) return
    sending.value = true
    error.value = null
    const sentTo = again ?? { file, key: crypto.randomUUID() as string, channelId: props.channelId, threadTs: props.threadTs ?? null }
    dropUnsentVoice(sentTo.key)
    try {
        const form = new FormData()
        form.append("file", file)
        const [upload, transcript] = await Promise.all([
            axios.post(route("grp.chat.staff.slack.files.upload", { slackChannel: sentTo.channelId }), form),
            transcribe(file),
        ])
        const { data } = await axios.post(route("grp.chat.staff.slack.files.send", { slackChannel: sentTo.channelId }), {
            file_ids: [upload.data.file_id],
            text: `🎤 ${transcript || ctrans("Voice message")}`,
            thread_ts: sentTo.threadTs,
            idempotency_key: sentTo.key,
            notify_everyone: false,
        })
        clearPending()
        pendingFiles.value = { ids: data.file_ids, names: [file.name] }
        pendingTimer = setTimeout(() => {
            clearPending()
            error.value = ctrans("Slack has not shown the voice message yet. Check the channel before sending again.")
        }, PENDING_MESSAGE_SECONDS * 1000)
    } catch (e: any) {
        unsentVoices.value = [...unsentVoices.value, sentTo]
        error.value = uploadErrorOf(e)
    } finally {
        sending.value = false
    }
}

const sendFiles = async (notifyEveryone: boolean, idempotencyKey: string) => {
    const { channelId } = props
    const threadTs = props.threadTs ?? null
    const names = attached.value.filter((item) => item.status === "done").map((item) => item.file.name)
    const { data } = await axios.post(route("grp.chat.staff.slack.files.send", { slackChannel: props.channelId }), {
        file_ids: readyFileIds.value,
        text: text.value,
        thread_ts: props.threadTs ?? null,
        idempotency_key: idempotencyKey,
        notify_everyone: notifyEveryone,
    })
    if (channelId !== props.channelId || threadTs !== (props.threadTs ?? null)) {
        heldFiles.delete(`${channelId}:${threadTs ?? ""}`)
        return data
    }
    clearPending()
    pendingFiles.value = { ids: data.file_ids, names }
    pendingTimer = setTimeout(() => {
        clearPending()
        error.value = ctrans("Slack has not shown the files yet. Check the channel before sending again.")
    }, PENDING_MESSAGE_SECONDS * 1000)
    attached.value = []
    heldFiles.delete(`${channelId}:${threadTs ?? ""}`)
    return data
}

watch([() => props.channelId, () => props.threadTs], (_, [channelId, threadTs]) => {
    holdFiles(channelId, threadTs)
    attached.value = []
    text.value = loadDraft(props.channelId, props.threadTs)
    nextTick(takeHeldFiles)
}, { flush: "sync" })

watch(text, (value) => {
    error.value = null
    if (value) scheduledNotice.value = null
    saveDraft(props.channelId, props.threadTs, value)
    if (value.trim()) emit("typing")
    else if (!sending.value && !scheduling.value) forgetUnanswered()
})

const forgetUnanswered = () => {
    scheduleKey.forget(props.channelId, props.threadTs ?? null)
    if (!attached.value.length && !heldFiles.has(`${props.channelId}:${props.threadTs ?? ""}`)) messageKey.forget(props.channelId, props.threadTs ?? null)
}

const polishSend = ref<InstanceType<typeof PolishMessageButton> | null>(null)
const polishAndSendOnShortcut = (event: KeyboardEvent) => {
    if (event.key !== "Enter" || !event.shiftKey || !(event.ctrlKey || event.metaKey) || !polishSend.value) return
    event.preventDefault()
    event.stopPropagation()
    polishSend.value.polishAndSend()
}

const send = async (notifyEveryone = false) => {
    if (sending.value || isUploading.value || hasFailed.value || isMessageTooLong.value || (!text.value.trim() && !readyFileIds.value.length)) return
    const members = props.write.member_count ?? 0
    if (!notifyEveryone && mentionsEveryone(text.value) && (members === 0 || members > EVERYONE_CONFIRM_ABOVE)) {
        confirmingEveryone.value = true
        return
    }
    confirmingEveryone.value = false
    sending.value = true
    error.value = null
    const sentFrom = { channelId: props.channelId, threadTs: props.threadTs ?? null }
    const hasFiles = readyFileIds.value.length > 0
    const typed = text.value
    const claim = sendClaim(sentFrom.channelId, sentFrom.threadTs, Boolean(sentFrom.threadTs) && alsoToChannel.value, typed)
    const idempotencyKey = messageKey.keyFor(props.channelId, props.threadTs ?? null, alsoToChannel.value, typed, readyFileIds.value)
    if (!hasFiles) {
        emit("sending", typed)
        text.value = ""
    }
    try {
        const data = hasFiles
            ? await sendFiles(notifyEveryone, idempotencyKey)
            : (await axios.post(route("grp.chat.staff.slack.messages.store", { slackChannel: props.channelId }), {
                text: typed,
                thread_ts: props.threadTs ?? null,
                also_to_channel: Boolean(props.threadTs) && alsoToChannel.value,
                idempotency_key: idempotencyKey,
                notify_everyone: notifyEveryone,
            })).data
        messageKey.forget(sentFrom.channelId, sentFrom.threadTs)
        unansweredSendKeys.delete(claim)
        saveDraft(sentFrom.channelId, sentFrom.threadTs, "")
        if (hasFiles && sentFrom.channelId === props.channelId && sentFrom.threadTs === (props.threadTs ?? null)) text.value = ""
        alsoToChannel.value = false
        if (!hasFiles) emit("sent", data)
        offerConnect.value = Boolean(data.stand_in && props.write.connect_url)
        editorRef.value?.focus()
    } catch (e: any) {
        const isStillHere = !isGone && sentFrom.channelId === props.channelId && sentFrom.threadTs === (props.threadTs ?? null)
        if (isStillHere && e?.response?.status === 422 && e?.response?.data?.errors?.notify_everyone) {
            if (!hasFiles) {
                emit("unsent")
                if (!text.value.trim()) text.value = typed
            }
            confirmingEveryone.value = true
            return
        }
        if (!hasFiles && !isStillHere) {
            keepText(sentFrom.channelId, sentFrom.threadTs, typed)
        } else if (!hasFiles && props.embedded) {
            messageKey.clear(idempotencyKey)
            unansweredSendKeys.set(claim, idempotencyKey)
            emit("failed")
        } else if (!hasFiles && !text.value.trim()) {
            text.value = typed
            await nextTick()
        }
        error.value = e?.response?.status === 429
            ? ctrans("You are sending too fast. Try again in a moment.")
            : e?.response?.status === 403
                ? ctrans("You cannot send messages to this channel.")
                : e?.response?.data?.message ?? ctrans("The message was not sent. Try again.")
    } finally {
        sending.value = false
    }
}

const schedule = async (local: string, notifyEveryone = false) => {
    if (scheduling.value || !text.value.trim() || attached.value.length || isMessageTooLong.value) return
    confirmingEveryone.value = false
    scheduling.value = true
    error.value = null
    const sentFrom = { channelId: props.channelId, threadTs: props.threadTs ?? null }
    const scheduled = text.value
    const idempotencyKey = scheduleKey.keyFor(sentFrom.channelId, sentFrom.threadTs, Boolean(sentFrom.threadTs) && alsoToChannel.value, scheduled)
    try {
        await axios.post(route("grp.chat.staff.slack.scheduled.store", { slackChannel: props.channelId }), {
            text: scheduled,
            send_at: local,
            thread_ts: props.threadTs ?? null,
            also_to_channel: Boolean(props.threadTs) && alsoToChannel.value,
            notify_everyone: notifyEveryone,
            idempotency_key: idempotencyKey,
        })
        scheduleKey.forget(sentFrom.channelId, sentFrom.threadTs)
        pendingScheduleAt.value = null
        if (!isGone && sentFrom.channelId === props.channelId && sentFrom.threadTs === (props.threadTs ?? null)) text.value = withoutSent(text.value, scheduled)
        else saveDraft(sentFrom.channelId, sentFrom.threadTs, withoutSent(loadDraft(sentFrom.channelId, sentFrom.threadTs), scheduled))
        alsoToChannel.value = false
        sendLater.value?.close()
        await nextTick()
        scheduledNotice.value = ctrans("Scheduled for :time.", { time: wallClockLabel(local) })
        loadScheduled()
    } catch (e: any) {
        if (e?.response?.status === 422 && e?.response?.data?.errors?.notify_everyone) {
            pendingScheduleAt.value = local
            sendLater.value?.close()
            confirmingEveryone.value = true
            return
        }
        error.value = e?.response?.status === 429 ? ctrans("You are sending too fast. Try again in a moment.") : errorOf(e, ctrans("The message was not scheduled. Try again."))
    } finally {
        scheduling.value = false
    }
}

const textToConfirm = ref<string | null>(null)
const sendConfirmedText = () => {
    const body = textToConfirm.value
    textToConfirm.value = null
    confirmingEveryone.value = false
    if (body) sendText(body, true)
}
watch(confirmingEveryone, (isAsking) => {
    if (isAsking) return
    pendingScheduleAt.value = null
    if (!textToConfirm.value) return
    insertText(textToConfirm.value)
    textToConfirm.value = null
})
const sendText = async (body: string, notifyEveryone = false, isRetryOfRow = false) => {
    if (sending.value) return
    sending.value = true
    error.value = null
    const slackChannel = props.channelId
    const claim = sendClaim(slackChannel, null, false, body)
    const isSecondTry = unansweredSendKeys.has(claim)
    const key = unansweredSendKeys.get(claim) ?? crypto.randomUUID()
    unansweredSendKeys.set(claim, key)
    emit("sending", body)
    try {
        const { data } = await axios.post(route("grp.chat.staff.slack.messages.store", { slackChannel }), { text: body, idempotency_key: key, notify_everyone: notifyEveryone })
        unansweredSendKeys.delete(claim)
        messageKey.clear(key)
        if (isSecondTry && !isRetryOfRow) emit("recovered", body)
        emit("sent", data)
    } catch (e: any) {
        if (isGone || slackChannel !== props.channelId) {
            unansweredSendKeys.delete(claim)
            messageKey.remember(key, slackChannel, null, false, body, [])
            keepText(slackChannel, null, body)
            return
        }
        if (!notifyEveryone && e?.response?.status === 422 && e?.response?.data?.errors?.notify_everyone) {
            emit("unsent")
            textToConfirm.value = body
            confirmingEveryone.value = true
            return
        }
        emit("failed")
        error.value = e?.response?.status === 429
            ? ctrans("You are sending too fast. Try again in a moment.")
            : e?.response?.data?.message ?? ctrans("The message was not sent. Try again.")
    } finally {
        sending.value = false
    }
}

const insertText = (addition: string) => {
    text.value = [text.value.trimEnd(), addition].filter(Boolean).join(" ")
    editorRef.value?.focus()
}

defineExpose({ addFiles, sendText, isBusy: () => sending.value, insertText, filesArrived, focus: () => editorRef.value?.focus() })

const editLast = () => {
    const chat = chatElement()
    const pencils = Array.from(chat?.querySelectorAll<HTMLElement>("[data-desk-own-edit]") ?? [])
        .filter((pencil) => (pencil.closest("[data-chat-drop]") ?? chat) === chat)
    pencils[pencils.length - 1]?.click()
}
</script>

<template>
    <div v-if="write.allowed" ref="rootEl" @keydown.capture="polishAndSendOnShortcut" :class="embedded ? 'min-w-0 flex-1' : 'verba-composer shrink-0 border-t border-[color:var(--vx-head-line,#e5e7eb)] bg-[var(--vx-head-bg,#ffffff)] px-4 pb-4 pt-2'">
        <p v-if="write.reason && !write.stand_in" class="text-xs text-gray-500">
            {{ write.reason }}
            <a v-if="write.connect_url" :href="write.connect_url" class="font-medium text-gray-700 underline hover:text-gray-900">{{ write.direct ? ctrans("Open Slack settings") : ctrans("Connect Slack") }}</a>
        </p>
        <template v-else>
            <div v-if="offerConnect" class="mb-1.5 flex items-start gap-x-2 rounded border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600">
                <p class="flex-1">
                    {{ ctrans("Sent under your name through the Desk app, so Slack shows it with an APP label. Want it to show fully as you?") }}
                    <a :href="write.connect_url ?? undefined" class="ml-1 font-medium text-gray-700 underline hover:text-gray-900">{{ ctrans("Connect your Slack") }}</a>
                </p>
                <button type="button" class="text-gray-400 hover:text-gray-600" :aria-label="ctrans('Close')" @click="offerConnect = false">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                </button>
            </div>
            <DeskMessageEditor
                ref="editorRef"
                v-model="text"
                :placeholder="placeholder ?? ctrans('Message')"
                :sending="sending"
                :disabled="sending"
                :people="write.people ?? []"
                :channels="write.channels ?? []"
                mention-tokens
                styled-content
                slack-only
                can-edit-last
                :can-send="readyFileIds.length > 0 && !isUploading && !hasFailed"
                :attach-disabled="!canAttach || Boolean(write.stand_in)"
                :attach-label="attachLabel"
                voice
                :voice-disabled-reason="voiceDisabledReason"
                @voice="(file: File) => sendVoice(file)"
                @attach="fileInput?.click()"
                @paste="onPaste"
                @submit="send()"
                @edit-last="editLast">
                <template v-if="isVerbaPhone" #actions>
                    <slot name="actions" />
                    <PolishMessageButton v-if="embedded && !sending" v-model="text" class="verba-polish" icon-only channel="verba" @feedback="polishFeedback = $event" />
                    <SendLaterButton
                        class="verba-send-later"
                        icon-only
                        ref="sendLater"
                        :disabled="!text.trim() || attached.length > 0 || sending || isMessageTooLong"
                        :disabled-reason="attached.length ? ctrans('Files cannot be scheduled yet, only text.') : null"
                        :busy="scheduling"
                        :error="error"
                        @pick="schedule($event)" />
                </template>
                <template v-if="!isVerbaPhone" #send-options>
                    <SendLaterButton
                        split
                        ref="sendLater"
                        :disabled="!text.trim() || attached.length > 0 || sending || isMessageTooLong"
                        :disabled-reason="attached.length ? ctrans('Files cannot be scheduled yet, only text.') : null"
                        :busy="scheduling"
                        :error="error"
                        @pick="schedule($event)" />
                </template>
            </DeskMessageEditor>
            <input ref="fileInput" type="file" multiple class="hidden" @change="onPick">
            <ul v-if="attached.length" class="mt-1.5 space-y-1">
                <li v-for="item in attached" :key="item.key" class="rounded border border-gray-200 px-2.5 py-1.5 text-xs">
                    <div class="flex items-center gap-x-2">
                        <span class="min-w-0 flex-1 truncate font-medium text-gray-800">{{ item.file.name }}</span>
                        <span class="shrink-0 whitespace-nowrap text-gray-400">{{ formatBytes(item.file.size) }}</span>
                        <Button v-if="item.status === 'failed' && item.file.size <= largestBytes" type="tertiary" :label="ctrans('Retry')" @click="upload(item)">
                            <template #icon><FontAwesomeIcon icon="fal fa-redo" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                        </Button>
                        <Button type="tertiary" :label="ctrans('Remove')" :disabled="sending" @click="removeFile(item)">
                            <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>
                    <div v-if="item.status === 'uploading'" class="mt-1">
                        <div class="h-1 overflow-hidden rounded bg-gray-100" role="progressbar" :aria-valuenow="Math.round(item.progress * 100)" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full bg-[var(--app-accent)] transition-[width]" :style="{ width: `${Math.round(item.progress * 100)}%` }" />
                        </div>
                        <p v-if="item.progress >= 1" class="mt-0.5 text-gray-500">{{ ctrans("Sending to Slack…") }}</p>
                    </div>
                    <p v-else-if="item.status === 'failed'" class="mt-0.5 text-red-600" role="alert">{{ item.error }}</p>
                </li>
            </ul>
            <p v-if="showsMessageLength" class="mt-1 text-xs" :class="isMessageTooLong ? 'text-red-600' : 'text-gray-500'" :role="isMessageTooLong ? 'alert' : 'status'">{{ messageLengthText }}</p>
            <p v-if="hasFailed" class="mt-1 text-xs text-gray-500">{{ ctrans("Retry or remove the files that failed, then send.") }}</p>
            <p v-if="pendingFiles" class="mt-1.5 text-xs text-gray-500">{{ ctrans("Sending :files to Slack…", { files: pendingFiles.names.join(", ") }) }}</p>
            <div class="verba-later flex items-center gap-x-3 pt-1.5">
                <PolishMessageButton v-if="embedded && !sending && !isVerbaPhone" v-model="text" channel="verba" />
                <p v-if="isVerbaPhone && polishFeedback && !sending" class="min-w-0 truncate text-xs" :class="polishFeedback.isError ? 'text-red-600' : 'text-pink-600'" :role="polishFeedback.isError ? 'alert' : 'status'">{{ polishFeedback.text }}</p>
                <label v-if="threadTs && !attached.length" class="inline-flex cursor-pointer items-center gap-x-2 text-[13px] text-[#1d1c1d] night:text-gray-900">
                    <Checkbox v-model="alsoToChannel" binary size="small" :disabled="sending" input-id="desk-also-to-channel" />
                    {{ write.direct ? ctrans("Also send to the conversation") : channelName ? ctrans("Also send to #:channel", { channel: channelName }) : ctrans("Also send to channel") }}
                </label>
                <button v-if="scheduledWaiting || scheduledFailed" type="button" class="whitespace-nowrap text-xs hover:underline" :class="scheduledFailed ? 'text-red-600' : 'text-gray-500'" @click="showScheduled = true">
                    {{ scheduledFailed ? ctrans(":count not sent", { count: String(scheduledFailed) }) : ctrans(":count scheduled", { count: String(scheduledWaiting) }) }}
                </button>
                <p v-if="error || unsentVoice" class="ml-auto text-xs text-red-600" role="alert">
                    {{ error ?? ctrans("The voice message was not sent. Try again.") }}
                    <template v-if="unsentVoice">
                        <button type="button" class="font-semibold underline" :disabled="sending" @click="sendVoice(unsentVoice.file, unsentVoice)">{{ ctrans("Try again") }}</button>
                        <button type="button" class="ml-2 underline" :disabled="sending" @click="dropUnsentVoice(unsentVoice.key); error = null">{{ ctrans("Delete") }}</button>
                    </template>
                </p>
                <p v-else-if="scheduledNotice" class="ml-auto text-xs text-gray-600" role="status">
                    {{ scheduledNotice }}
                    <button type="button" class="font-medium underline hover:text-gray-900" @click="showScheduled = true">{{ ctrans("See scheduled") }}</button>
                </p>
                <p v-else class="ml-auto hidden text-xxs text-[color:color-mix(in_srgb,var(--vx-head-muted,#9ca3af)_55%,var(--vx-head-text,#9ca3af))] sm:block">{{ ctrans("Shift + Enter to add a new line") }}</p>
                <PolishMessageButton v-if="embedded && !sending && !isVerbaPhone" ref="polishSend" v-model="text" channel="verba" send-only class="max-sm:ml-auto" @send="send()" />
            </div>
        </template>
        <Dialog v-model:visible="confirmingEveryone" modal :header="ctrans('Notify everyone?')" :style="{ width: '28rem' }">
            <p class="text-sm text-gray-700">{{ ctrans("This will notify everyone in this channel.") }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="confirmingEveryone = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Notify everyone')" @click="textToConfirm ? sendConfirmedText() : pendingScheduleAt ? schedule(pendingScheduleAt, true) : send(true)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
        <ScheduledMessagesDialog v-model:visible="showScheduled" />
    </div>
</template>
