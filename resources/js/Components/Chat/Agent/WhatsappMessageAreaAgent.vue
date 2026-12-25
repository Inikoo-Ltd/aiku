<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted, inject, computed, nextTick, defineAsyncComponent } from "vue"
import { useElementSize, useIntervalFn, useNow } from "@vueuse/core"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { chatSendErrorText } from "@/Composables/chatSendError"
import { useUploadLimits } from "@/Composables/useUploadLimits"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { useComposerAttachmentDraft, useComposerDraft } from "@/Composables/useComposerDraft"
import {
    faPaperPlane,
    faArrowLeft,
    faImage,
    faPaperclip,
    faXmark,
    faFilePdf,
    faFilm,
    faFileLines,
    faCircleQuestion,
    faTimesCircle,
    faRotateRight,
    faFaceSmile,
    faLifeRing,
    faEye,
    faBan,
    faListCheck,
    faImages,
} from "@fortawesome/free-solid-svg-icons"
import { faWhatsapp } from "@fortawesome/free-brands-svg-icons"
import { formatChatTime, formatChatAge } from "@/Composables/chatTime"
import { useChatWaitingForCustomer, waitingOptions } from "@/Composables/useChatWaitingForCustomer"
import { useReadWhenWatched } from "@/Composables/useReadWhenWatched"
import type { ChatMessage, SessionAPI } from "@/types/Chat/chat"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ChatAiDraftBox from "@/Components/Chat/Agent/ChatAiDraftBox.vue"
import Image from "@common/Components/Image.vue"
import { faUser, faSpinner } from "@far"
import { faUserCheck, faBirthdayCake } from "@fal"
import BubbleChat from "@/Components/Chat/BubbleChat.vue"
import ChatFormattingToolbar from "@/Components/Chat/ChatFormattingToolbar.vue"
import ChatMessageEditor from "@/Components/Chat/ChatMessageEditor.vue"
import PolishMessageButton from "@/Components/Chat/PolishMessageButton.vue"
import { useJumpToMessage } from "@/Composables/useJumpToMessage"
import { useActiveTime } from "@/Composables/useActiveTime"
import ChatTimelineEvent from "@/Components/Chat/ChatTimelineEvent.vue"
import ChatBackToNewest from "@/Components/Chat/ChatBackToNewest.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"

const EmojiPicker = defineAsyncComponent(() => import("@/Components/Messaging/EmojiPicker.vue"))
import WhatsappTemplatePicker from "@/Components/Chat/WhatsappTemplatePicker.vue"
import TicketModal from "@/Components/Chat/Agent/TicketModal.vue"
import ChatFilesDialog from "@/Components/Chat/ChatFilesDialog.vue"
import StaffTaskDialog from "@/Components/Tasks/StaffTaskDialog.vue"
import WhatsappCallBar from "@/Components/Chat/WhatsappCallBar.vue"
import { useWhatsappCall } from "@/Composables/useWhatsappCall"
import { chatWriterOn, noteChatDrafting, noteChatViewing, stopChatDrafting } from "@/Composables/useChatDrafting"
import ChatColleaguesBanner from "@/Components/Chat/ChatColleaguesBanner.vue"
import ChatColleagueWritingAlert from "@/Components/Chat/ChatColleagueWritingAlert.vue"
import ChatHolderLock from "@/Components/Chat/ChatHolderLock.vue"
import { dateLocale } from "@/Composables/dateLocale"

type SelectedFile = { file: File; previewUrl: string | null; kind: "image" | "video" | "file" }

type LocalMessageStatus = "sending" | "sent" | "failed"

type LocalChatMessage = ChatMessage & {
    _status?: LocalMessageStatus
    _tempId?: string
    _error?: string
    _form?: FormData
    metadata?: Record<string, any>
    message_type?: string
    file_name?: string | null
    replied_to?: {
        id: number
        message_text?: string | null
        message_type?: string
        sender_type?: string
        file_name?: string | null
    } | null
}

interface WhatsappTemplate {
    id: number
    name: string
    language: string
    category: string | null
    body: string
    parameter_count: number
    merge_tags?: string[]
    auto_fill?: boolean
    missing_tags?: string[]
    resolved_values?: (string | null)[]
    preview?: string | null
}

const props = defineProps<{
    messages: ChatMessage[]
    session: SessionAPI | null
    organisationSlug: string
    canCreateTemplate: boolean
    readOnly?: boolean
    showShop?: boolean
}>()

const isCustomer = computed(() => Boolean((props.session as any)?.customer_id || (props.session as any)?.web_user?.customer_id))

// When the last word was said, and how long ago: a waiting conversation is judged by its age.
const lastMessageStamp = computed(() => {
    const at = props.messages?.[props.messages.length - 1]?.created_at

    if (!at) {
        return null
    }

    const stamp = new Date(at).getTime()

    return { time: formatChatTime(stamp), age: formatChatAge(stamp) }
})

const emit = defineEmits(["back", "messages-read", "assign-self-success", "released", "close-session", "view-profile", "spam-success", "task-created"])

const isSpamMarking = ref(false)

const composerError = ref<string | null>(null)

const { applyBroadcast: applyCallBroadcast } = useWhatsappCall()

const markSpam = async () => {
    if (!props.session?.ulid || isSpamMarking.value) return

    isSpamMarking.value = true

    try {
        await axios.patch(route("grp.org.chat.agents.whatsapp.sessions.spam", [props.organisationSlug, props.session.ulid]))
        emit("spam-success")
    } catch (e: any) {
        composerError.value = e?.response?.data?.message ?? ctrans("Failed to update spam status")
    } finally {
        isSpamMarking.value = false
    }
}

const layout: any = inject("layout", {})
const baseUrl = layout?.appUrl ?? ""

const isFilesDialogOpen = ref(false)
const isTicketModalOpen = ref(false)

type ChatOpenTask = { reference: string; subject: string; who: string; url: string }

const isTaskDialogOpen = ref(false)

const openTasks = computed<ChatOpenTask[]>(() => (props.session as any)?.open_tasks ?? [])

const onTaskCreated = (task: any) => {
    const session = props.session as any
    if (!session) return
    session.open_tasks = [...(session.open_tasks ?? []), {
        reference: task.reference,
        subject: task.subject,
        who: task.assignee?.name ?? task.department_label,
        url: route("grp.tasks.index", { task: task.reference }),
    }]
    emit("task-created")
}

const chatSession = computed(() => props.session)
const areaRef = ref<HTMLElement | null>(null)
const replyActiveTime = useActiveTime(areaRef)
watch(() => chatSession.value?.ulid, () => replyActiveTime.reset())

const { waitingIn, setWaiting, onCustomerMessage: onCustomerWaitMessage } = useChatWaitingForCustomer(chatSession, () =>
    chatSession.value?.ulid ? route("grp.org.chat.agents.whatsapp.sessions.wait_for_customer", [props.organisationSlug, chatSession.value.ulid]) : null
)
const onWaitPicked = (event: Event) => {
    const select = event.target as HTMLSelectElement
    const hours = Number(select.value)
    select.value = ""
    if (hours) setWaiting(hours)
}
const isClosed = computed(() => chatSession.value?.status === "closed")
const isWaiting = computed(() => !chatSession.value?.assigned_agent)
const isMyChat = computed(() => {
    if (!chatSession.value?.assigned_agent) return true
    return String(chatSession.value.assigned_agent.user_id ?? "") === String(layout?.user?.id ?? "")
})

// Disposing of a chat another agent is holding is theirs to do. The server decides, since
// supervisors keep the override and the page cannot know who supervises what.
const canDispose = computed(() => {
    const flag = (chatSession.value as any)?.can_dispose
    return typeof flag === "boolean" ? flag : isMyChat.value
})

// Spam is never offered on a customer: it blocks the number for good.
const canReportSpam = computed(() =>
    !(chatSession.value as any)?.customer?.id && !isClosed.value && !(chatSession.value as any)?.is_spam && !props.readOnly && canDispose.value
)

// The header goes to two rows by the width it actually has, not the screen's: on a tablet the
// app menu and the conversation list leave the thread a phone's width on an lg screen.
const headerRef = ref<HTMLElement | null>(null)
const { width: headerWidth } = useElementSize(headerRef)
const isHeaderStacked = computed(() => headerWidth.value > 0 && headerWidth.value < 600)

const hasHeaderActions = computed(() => openTasks.value.length > 0 || canReportSpam.value || (!isClosed.value && !props.readOnly))

const isTakingOver = ref(false)
const isReopening = ref(false)

const claimChat = async (
    routeName: string,
    method: "post" | "patch",
    flag: { value: boolean },
    errorText: string,
    body: Record<string, string> = {}
) => {
    if (!chatSession.value?.ulid || flag.value) return
    flag.value = true
    try {
        await axios[method](
            route(routeName, [props.organisationSlug, chatSession.value.ulid]),
            body,
            { withCredentials: true }
        )
        emit("assign-self-success")
    } catch (e: any) {
        composerError.value = e?.response?.data?.message ?? errorText
    } finally {
        flag.value = false
    }
}

/** HELP-4896: optional; replying still takes the conversation, so somebody working alone never needs it. */
const isClaiming = ref(false)
const claimForMe = () => claimChat("grp.org.chat.agents.whatsapp.assign.self", "post", isClaiming, ctrans("This conversation could not be taken. Try again."))

/** HELP-4896: your own lock gives the conversation back to the queue, no questions asked. */
const isReleasing = ref(false)
const canRelease = computed(() => !props.readOnly && !isClosed.value && !isWaiting.value && isMyChat.value)
const releaseChat = async () => {
    if (!chatSession.value?.ulid || isReleasing.value) return
    isReleasing.value = true
    composerError.value = null
    try {
        await axios.patch(route("grp.org.chat.agents.whatsapp.sessions.release", [props.organisationSlug, chatSession.value.ulid]), {}, { withCredentials: true })
        ;(chatSession.value as any).assigned_agent = null
        emit("released")
    } catch (e: any) {
        composerError.value = e?.response?.data?.message ?? ctrans("Failed to give this conversation back")
    } finally {
        isReleasing.value = false
    }
}

/** via "lock" counts a take-over from the header lock apart from the bar at the bottom (HELP-4896). */
const takeoverChat = (via?: unknown) =>
    claimChat(
        "grp.org.chat.agents.whatsapp.takeover",
        "patch",
        isTakingOver,
        ctrans("Failed to assign chat"),
        via === "lock" ? { via: "lock" } : {}
    )

const reopenChat = () =>
    claimChat(
        "grp.org.chat.agents.whatsapp.sessions.reopen",
        "patch",
        isReopening,
        ctrans("Failed to reopen chat")
    )

const canSendNonTemplate = ref<boolean | undefined>(undefined)
const templateOnly = computed(() => canSendNonTemplate.value === false)

const now = useNow({ scheduler: (tick) => useIntervalFn(tick, 250) })
const windowClosesAt = ref<number | null>(null)

const setWindowSecondsLeft = (seconds: number | undefined) => {
    if (seconds === undefined) return
    windowClosesAt.value = seconds > 0 ? Date.now() + seconds * 1000 : null
}

const windowSecondsLeft = computed(() =>
    windowClosesAt.value === null ? null : Math.max(0, Math.ceil((windowClosesAt.value - now.value.getTime()) / 1000))
)

watch(windowSecondsLeft, (seconds) => {
    if (seconds === 0) canSendNonTemplate.value = false
})

const windowLeftLabel = computed(() => {
    const seconds = windowSecondsLeft.value
    if (!seconds) return null
    const pad = (n: number) => String(n).padStart(2, "0")
    return `${Math.floor(seconds / 3600)}:${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`
})

const windowLeftClass = computed(() => {
    const seconds = windowSecondsLeft.value ?? 0
    if (seconds <= 600) return "text-red-600 font-semibold"
    if (seconds <= 3600) return "text-amber-600 font-medium"
    return "text-gray-400"
})

const messagesLocal = ref<LocalChatMessage[]>([])
const eventsLocal = ref<any[]>([])
const newMessage = ref("")

useComposerDraft(() => props.session?.ulid, newMessage)

/** HELP-4896: colleagues see this conversation open, and written to once the agent types; Aiku's draft placed in the box does not count. */
const usedAiDraftText = ref<string | null>(null)
const isOwnTextInBox = computed(() => !!newMessage.value.trim() && newMessage.value !== usedAiDraftText.value)

const aiDraftBox = ref<InstanceType<typeof ChatAiDraftBox> | null>(null)
const auraCollapsed = ref(false)
// ponytail: one storage key per draft an agent emptied out of the box, never pruned, as on website chat and email
const clearedKey = (draftId: number) => `chat-ai-draft-cleared:${draftId}`
const wasCleared = (draftId: number) => {
    try {
        return localStorage.getItem(clearedKey(draftId)) !== null
    } catch {
        return false
    }
}
let offeredDraft: { id: number, sessionUlid: string | undefined } | null = null
const placeAiDraft = (text: string, draftId?: number) => {
    offeredDraft = draftId ? { id: draftId, sessionUlid: chatSession.value?.ulid } : null
    usedAiDraftText.value = text
    newMessage.value = text
}
const offerAiDraft = (text: string, draftId?: number) => {
    if (templateOnly.value || hasTemplate.value || (draftId && wasCleared(draftId))) return
    if (newMessage.value.trim() && newMessage.value !== usedAiDraftText.value && newMessage.value !== text) return
    placeAiDraft(text, draftId)
}
const useAiDraftNow = () => {
    const draft = aiDraftBox.value?.draft
    if (!draft?.text) return
    try {
        localStorage.removeItem(clearedKey(draft.id))
    } catch {}
    placeAiDraft(draft.text, draft.id)
}
const clearAiDraft = () => {
    if (newMessage.value === usedAiDraftText.value) newMessage.value = ""
    usedAiDraftText.value = null
}
const aiDraftInEditor = computed(() => usedAiDraftText.value !== null && !!newMessage.value.trim())
const aiDraftEdited = computed(() => aiDraftInEditor.value && newMessage.value !== usedAiDraftText.value)
watch(newMessage, (value) => {
    if (usedAiDraftText.value === null) return
    if (value.trim() && value !== usedAiDraftText.value) aiDraftBox.value?.take()
    if (!value.trim() && offeredDraft && offeredDraft.sessionUlid === chatSession.value?.ulid) {
        try {
            localStorage.setItem(clearedKey(offeredDraft.id), "1")
        } catch {}
        usedAiDraftText.value = null
    }
})
const announcePresence = () => {
    if (props.readOnly) return
    const shopId = chatSession.value?.shop?.id
    if (isOwnTextInBox.value) {
        noteChatDrafting(shopId, chatSession.value?.ulid)
    } else {
        noteChatViewing(shopId, chatSession.value?.ulid)
    }
}
watch(newMessage, announcePresence)
const colleagueWriting = computed(() => chatWriterOn(chatSession.value?.ulid))

const messageEditor = ref<InstanceType<typeof ChatMessageEditor> | null>(null)
const messagesContainer = ref<HTMLDivElement>()

const imageInput = ref<HTMLInputElement>()
const fileInput = ref<HTMLInputElement>()

const IMAGE_TYPES = [
    "image/jpeg",
    "image/jpg",
    "image/png",
]

const FILE_TYPES = [
    "application/pdf",
    "text/plain",
    "application/msword",
    "application/vnd.ms-excel",
    "application/vnd.ms-powerpoint",
    "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    "application/vnd.openxmlformats-officedocument.presentationml.presentation",
]

// The server converts any of these to the MP4 WhatsApp plays, so a phone's MOV goes as it is.
const VIDEO_EXTENSIONS = ["mp4", "mov", "m4v", "3gp", "webm", "avi", "mkv"]

const isVideo = (file: File) =>
    file.type.startsWith("video/") || VIDEO_EXTENSIONS.includes(file.name.split(".").pop()?.toLowerCase() ?? "")

// Meta's own ceilings; anything larger is refused by WhatsApp after upload.
const MAX_IMAGE_SIZE = 5 * 1024 * 1024
const MAX_FILE_SIZE = 100 * 1024 * 1024

const isLoadingMore = ref(false)
const canLoadMore = ref(false)
const nextCursor = ref<string | null>(null)
const isSending = ref(false)

const { rejectionFor } = useUploadLimits()

const MAX_FILES = 10

const selectedFiles = ref<SelectedFile[]>([])
useComposerAttachmentDraft("whatsapp-selectedFiles", () => props.session?.ulid, selectedFiles, () => [])

// Why this file cannot join the batch, or null when it can.
const refusalFor = (file: File, asImage: boolean): string | null => {
    if (asImage) {
        if (!IMAGE_TYPES.includes(file.type)) {
            return ctrans("WhatsApp only accepts JPG and PNG images.")
        }

        return rejectionFor(file, [], MAX_IMAGE_SIZE)
    }

    if (!FILE_TYPES.includes(file.type) && !isVideo(file)) {
        return ctrans("WhatsApp accepts videos, PDF, Word, Excel, PowerPoint and plain text.")
    }

    // WhatsApp itself allows 100MB, but this server has its own word on what it will take, and
    // it is the one that answers the upload. Each file goes in its own request, so the files
    // already selected do not count against it.
    return rejectionFor(file, [], MAX_FILE_SIZE)
}

// asImage undefined: paste and drop decide by what the file is, the two pickers by which one it is.
const addFiles = (files: File[], asImage?: boolean) => {
    const refusals: string[] = []

    for (const file of files) {
        if (selectedFiles.value.length >= MAX_FILES) {
            refusals.push(ctrans("You can attach up to :max files at once.", { max: MAX_FILES }))
            break
        }

        const isImage = asImage ?? file.type.startsWith("image/")
        const refusal = refusalFor(file, isImage)

        if (refusal) {
            refusals.push(`${file.name}: ${refusal}`)
            continue
        }

        selectedFiles.value.push({
            file,
            previewUrl: isImage ? URL.createObjectURL(file) : null,
            kind: isImage ? "image" : isVideo(file) ? "video" : "file",
        })
    }

    composerError.value = refusals.length ? refusals.join("\n") : null
}

const handlePickedFiles = (e: Event, asImage: boolean) => {
    const input = e.target as HTMLInputElement

    addFiles(Array.from(input?.files ?? []), asImage)

    input.value = ""
}

const handleImageSelect = (e: Event) => handlePickedFiles(e, true)

const handleDocSelect = (e: Event) => handlePickedFiles(e, false)

const onPasteAttachment = (event: ClipboardEvent) => {
    const clipboard = event.clipboardData
    if (clipboard?.types.includes("text/html") && clipboard.types.includes("text/plain")) return

    let files = Array.from(clipboard?.files ?? [])

    if (!files.length) {
        files = Array.from(clipboard?.items ?? [])
            .filter((item) => item.kind === "file")
            .map((item) => item.getAsFile())
            .filter((file): file is File => !!file)
    }

    if (!files.length) return

    event.preventDefault()
    addFiles(files)
}

// Dropping files is the paperclip by another route, and refuses what the paperclip refuses:
// WhatsApp carries one attachment per message (each file here goes as its own message), and none
// at all once the 24 hour window shuts or a template has been chosen.
const isDraggingFile = ref(false)
let dragDepth = 0

const canAttach = computed(
    () => !props.readOnly
        && !isClosed.value
        && isMyChat.value
        && !hasTemplate.value
        && !templateOnly.value
)

// Dragging a selection of text around the page carries no files, and lighting the whole pane up
// for it would be wrong every time somebody moves a quote from one message to another.
const carriesFiles = (event: DragEvent) =>
    Array.from(event.dataTransfer?.types ?? []).includes("Files")

const onDragEnterAttachment = (event: DragEvent) => {
    if (!canAttach.value || !carriesFiles(event)) return

    event.preventDefault()
    dragDepth += 1
    isDraggingFile.value = true
}

const onDragOverAttachment = (event: DragEvent) => {
    if (!canAttach.value || !carriesFiles(event)) return

    // Without this the browser takes the drop itself and opens the file over the inbox.
    event.preventDefault()

    if (event.dataTransfer) {
        event.dataTransfer.dropEffect = "copy"
    }
}

const onDragLeaveAttachment = () => {
    if (!isDraggingFile.value) return

    dragDepth = Math.max(0, dragDepth - 1)

    if (dragDepth === 0) {
        isDraggingFile.value = false
    }
}

const onDropAttachment = (event: DragEvent) => {
    if (!canAttach.value || !carriesFiles(event)) return

    event.preventDefault()
    dragDepth = 0
    isDraggingFile.value = false

    const files = Array.from(event.dataTransfer?.files ?? [])

    if (!files.length) return

    addFiles(files)
}

const removeFile = (index: number) => {
    const [removed] = selectedFiles.value.splice(index, 1)

    if (removed?.previewUrl) {
        URL.revokeObjectURL(removed.previewUrl)
    }

    composerError.value = null
}

// Sent files keep their preview URL: the bubble that shows them while they upload still uses it.
const clearFiles = (revokePreviews = true) => {
    if (revokePreviews) {
        selectedFiles.value.forEach((item) => item.previewUrl && URL.revokeObjectURL(item.previewUrl))
    }

    selectedFiles.value = []

    if (imageInput.value) imageInput.value.value = ""
    if (fileInput.value) fileInput.value.value = ""
}

const scrollBottom = () =>
    nextTick(() => {
        if (messagesContainer.value) {
            messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight
        }
    })

const { jumpToMessage } = useJumpToMessage(messagesContainer)

const replyingTo = ref<LocalChatMessage | null>(null)

const startReply = (message: LocalChatMessage) => {
    replyingTo.value = message
    nextTick(() => messageEditor.value?.focus())
}

const cancelReply = () => {
    replyingTo.value = null
}

const replyPreviewText = (message: LocalChatMessage) =>
    message.message_text
    || message.file_name
    || ctrans(message.message_type === "image" ? "Photo" : "Attachment")

const showEmojiPicker = ref(false)
const emojiPickerContainer = ref<HTMLElement | null>(null)

const pickEmoji = (emoji: string) => {
    messageEditor.value?.insertText(emoji)
}

const handleClickOutsideEmoji = (event: MouseEvent) => {
    if (showEmojiPicker.value && emojiPickerContainer.value && !emojiPickerContainer.value.contains(event.target as Node)) {
        showEmojiPicker.value = false
    }
}

const isLoadingThread = ref(true)

const getMessages = async (loadMore = false) => {
    if (!chatSession.value?.ulid || (loadMore && !canLoadMore.value)) {
        isLoadingThread.value = false
        return
    }

    isLoadingMore.value = loadMore

    if (!loadMore) {
        isLoadingThread.value = true
    }

    try {
        await fetchMessages(loadMore)
    } finally {
        if (!loadMore) {
            isLoadingThread.value = false
        }
    }
}

const fetchMessages = async (loadMore: boolean) => {
    const params: Record<string, any> = {
        limit: loadMore && nextCursor.value ? 50 : 20,
    }

    if (loadMore && nextCursor.value) {
        params.cursor = nextCursor.value
    }

    try {
        const { data } = await axios.get(
            `${baseUrl}/app/api/chats/meta/sessions/${chatSession.value.ulid}/messages`,
            { params }
        )

        const messages = data?.data?.messages ?? []

        const events = data?.data?.events ?? []

        if (!loadMore) {
            messagesLocal.value = messages.map((m: ChatMessage) => ({ ...m, _status: "sent" }))
            eventsLocal.value = events
        } else {
            messagesLocal.value.unshift(
                ...messages.map((m: ChatMessage) => ({ ...m, _status: "sent" }))
            )
            const known = new Set(eventsLocal.value.map((e: any) => e.id))
            eventsLocal.value = [...events.filter((e: any) => !known.has(e.id)), ...eventsLocal.value]
        }

        canSendNonTemplate.value = data?.data?.can_send_non_template_message
        setWindowSecondsLeft(data?.data?.whatsapp_window_seconds_left)

        const page = data?.data?.pagination
        canLoadMore.value = !!page?.has_more
        nextCursor.value = page?.next_cursor ?? null

        if (!loadMore) {
            scrollBottom()
            emit("messages-read")
        }
    } catch (e) {
        console.error("Failed to load WhatsApp messages", e)
    } finally {
        isLoadingMore.value = false
    }
}

// Agent replies and campaign blasts both left this side of the conversation, so both sit
// on the outgoing side of the thread.
const isOutgoing = (message: { sender_type?: string }) =>
    message.sender_type === "agent" || message.sender_type === "system_campaign" || message.sender_type === "system_notification"

const unansweredMessageId = computed(() => {
    const lastOutgoingIndex = messagesLocal.value.map(isOutgoing).lastIndexOf(true)

    return messagesLocal.value.slice(lastOutgoingIndex + 1).find((message) => !isOutgoing(message))?.id
})

const followDraft = () => {
    const container = messagesContainer.value
    if (container && container.scrollHeight - container.scrollTop - container.clientHeight < 80) scrollBottom()
}

type TimelineEntry =
    | { kind: "message"; at: number; key: string; message: LocalChatMessage }
    | { kind: "event"; at: number; key: string; event: any }

// Messages and status events share one chronological stream so the agent can see what
// happened to the conversation exactly where it happened.
const groupedTimeline = computed(() => {
    const entries: TimelineEntry[] = [
        ...messagesLocal.value.map((message) => ({
            kind: "message" as const,
            at: +new Date(message.created_at),
            key: `m-${message._tempId ?? message.id}`,
            message,
        })),
        ...eventsLocal.value.map((event: any) => ({
            kind: "event" as const,
            at: +new Date(event.created_at),
            key: `e-${event.id}`,
            event,
        })),
    ].sort((a, b) => a.at - b.at)

    const groups: Record<string, TimelineEntry[]> = {}

    entries.forEach((entry) => {
        const label = new Intl.DateTimeFormat(dateLocale(), {
            day: "2-digit",
            month: "long",
            year: "numeric",
        }).format(new Date(entry.at))

            ; (groups[label] ??= []).push(entry)
    })

    return groups
})

// The broadcast that follows a send supersedes the bubble of the message in flight, never the
// ones still queued behind it.
let inFlightTempId: string | null = null

const deliver = async (formData: FormData, tempId: string) => {
    inFlightTempId = tempId
    // Replying to an unheld chat claims it on the server; the page catches up afterwards.
    const claimsChat = isWaiting.value

    try {
        const { data } = await axios.post(
            route("grp.org.chat.agents.whatsapp.messages.send", [
                props.organisationSlug,
                chatSession.value!.ulid,
            ]),
            formData,
            { headers: { "Content-Type": "multipart/form-data" }, withCredentials: true }
        )

        const index = messagesLocal.value.findIndex((m) => m._tempId === tempId)
        if (index !== -1 && data?.data) {
            messagesLocal.value[index] = { ...data.data, _status: "sent" }
        }
        if (claimsChat) emit("assign-self-success")
    } catch (e: any) {
        const msg = messagesLocal.value.find((m) => m._tempId === tempId)
        if (msg) {
            msg._status = "failed"
            msg._error = chatSendErrorText(e, ctrans("Failed to send WhatsApp message"))
        }
    } finally {
        inFlightTempId = null
    }
}

const postMessage = async (formData: FormData, optimisticMessage: LocalChatMessage) => {
    const activeTime = replyActiveTime.read()
    formData.append("writing_seconds", String(activeTime.writing_seconds))
    formData.append("typing_seconds", String(activeTime.typing_seconds))
    replyActiveTime.reset()
    optimisticMessage._form = formData
    messagesLocal.value.push(optimisticMessage)
    scrollBottom()
    isSending.value = true

    try {
        await deliver(formData, optimisticMessage._tempId!)
    } finally {
        isSending.value = false
    }
}

const resendFailed = async (message: LocalChatMessage) => {
    if (message._status !== "failed" || !message._form || isSending.value) return

    const target = messagesLocal.value.find((m) => m._tempId === message._tempId)
    if (!target) return

    target._status = "sending"
    target._error = undefined
    isSending.value = true

    try {
        await deliver(target._form!, target._tempId!)
    } finally {
        isSending.value = false
    }
}

const sendMessage = async () => {
    if (isSending.value) return

    composerError.value = null

    if (/\[\[[^\]]*\]\]/.test(newMessage.value)) {
        composerError.value = ctrans("Fill in or delete the parts marked [[ ]] before sending.")
        return
    }

    if (hasTemplate.value) {
        await sendTemplateMessage()
        return
    }

    if (templateOnly.value) {
        composerError.value = ctrans("The customer has not messaged in the last 24 hours. Only template messages can be sent.")
        return
    }

    const hasText = !!newMessage.value.trim()
    const files = selectedFiles.value.slice()

    if (!hasText && !files.length) return

    const text = newMessage.value ?? ""
    const quoted = replyingTo.value
    const batchStart = Date.now()

    // A message with no file is the one text message; otherwise the text is the caption of the first file.
    const parts: (SelectedFile | null)[] = files.length ? files : [null]

    const outgoing = parts.map((item, index) => {
        const tempId = `tmp-${batchStart}-${index}`
        const messageType = item ? (item.kind === "image" ? "image" : "file") : "text"
        const caption = index === 0 ? text : ""

        const message: LocalChatMessage = {
            id: tempId as any,
            _tempId: tempId,
            message_text: caption,
            media_url: item?.kind === "image" ? item.previewUrl : null,
            file_name: item && item.kind !== "image" ? item.file.name : null,
            sender_type: "agent",
            message_type: messageType,
            created_at: new Date(batchStart + index).toISOString(),
            _status: "sending",
            replied_to: index === 0 && quoted
                ? {
                    id: quoted.id as any,
                    message_text: quoted.message_text,
                    message_type: quoted.message_type,
                    sender_type: quoted.sender_type,
                }
                : null,
        }

        const formData = new FormData()
        formData.append("message_text", caption)
        if (item) {
            formData.append(item.kind === "image" ? "image" : item.kind === "video" ? "video" : "file", item.file)
        }
        if (index === 0 && quoted?.id) {
            formData.append("replied_to_id", String(quoted.id))
        }
        if (index === 0) {
            const activeTime = replyActiveTime.read()
            formData.append("writing_seconds", String(activeTime.writing_seconds))
            formData.append("typing_seconds", String(activeTime.typing_seconds))
        }

        message._form = formData

        return { message, formData }
    })

    newMessage.value = ""
    clearFiles(false)
    cancelReply()
    replyActiveTime.reset()

    messagesLocal.value.push(...outgoing.map((entry) => entry.message))
    scrollBottom()
    isSending.value = true

    try {
        for (const { message, formData } of outgoing) {
            await deliver(formData, message._tempId!)
        }
    } finally {
        isSending.value = false
    }
}

// Template picker
const isTemplateDialogOpen = ref(false)
const templates = ref<WhatsappTemplate[]>([])
const isLoadingTemplates = ref(false)
const selectedTemplate = ref<WhatsappTemplate | null>(null)
const templateParameters = ref<string[]>([])

const escapeHtml = (str: string) =>
    str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;")

const parameterLabel = (index: number): string => {
    const tags = selectedTemplate.value?.merge_tags ?? []
    if (tags[index]) {
        return String(tags[index]).replace(/_/g, " ")
    }
    return `{{${index + 1}}}`
}

const tagBadge = (label: string) =>
    `<span class="inline-flex items-center px-1.5 py-0.5 mx-0.5 rounded bg-blue-50 text-blue-600 text-[10px] font-medium align-baseline whitespace-nowrap">${escapeHtml(label)}</span>`

const formatBodyWithTags = (body: string, tags: string[] = [], values: string[] = []) => {
    return escapeHtml(body).replace(/\{\{(\d+)\}\}/g, (_match, num) => {
        const index = parseInt(num) - 1
        if (values[index]?.trim()) return escapeHtml(values[index])
        const label = tags[index] ? String(tags[index]).replace(/_/g, " ") : `{{${num}}}`
        return tagBadge(label)
    })
}

const openTemplateDialog = async () => {
    isTemplateDialogOpen.value = true

    if (!chatSession.value?.shop?.id) return

    isLoadingTemplates.value = true
    try {
        // Values are resolved per conversation, so the list cannot be cached across chats.
        const { data } = await axios.get(`${baseUrl}/app/api/chats/meta/templates`, {
            params: { shop_id: chatSession.value.shop.id, session_ulid: chatSession.value.ulid },
        })
        templates.value = data?.data ?? []
    } catch (e) {
        composerError.value = ctrans("Failed to load templates")
    } finally {
        isLoadingTemplates.value = false
    }
}

const hasTemplate = computed(() => !!selectedTemplate.value)

const selectTemplate = (template: WhatsappTemplate) => {
    selectedTemplate.value = template
    if (template.auto_fill && template.resolved_values) {
        templateParameters.value = template.resolved_values.map((v) => v ?? "")
    } else {
        templateParameters.value = Array(template.parameter_count).fill("")
    }
    isTemplateDialogOpen.value = false
    newMessage.value = ""
    clearFiles()
}

const clearTemplate = () => {
    selectedTemplate.value = null
    templateParameters.value = []
}

const templateAutoFills = computed(() => !!selectedTemplate.value?.auto_fill)

const templateMissingTags = computed(() => selectedTemplate.value?.missing_tags ?? [])

const templatePreview = computed(() => {
    if (!selectedTemplate.value) return ""
    if (selectedTemplate.value.auto_fill) return selectedTemplate.value.preview ?? selectedTemplate.value.body

    let body = selectedTemplate.value.body
    templateParameters.value.forEach((parameter, index) => {
        if (parameter) {
            body = body.replaceAll(`{{${index + 1}}}`, parameter)
        }
    })
    return body
})

const templatePreviewHtml = computed(() => {
    if (!selectedTemplate.value) return ""
    if (selectedTemplate.value.auto_fill) {
        return formatBodyWithTags(
            selectedTemplate.value.preview ?? selectedTemplate.value.body,
            selectedTemplate.value.merge_tags ?? []
        )
    }
    return formatBodyWithTags(
        selectedTemplate.value.body,
        selectedTemplate.value.merge_tags ?? [],
        templateParameters.value
    )
})

const canSendTemplate = computed(() => {
    if (!selectedTemplate.value) return false
    return templateParameters.value.every((parameter) => parameter.trim() !== "")
})

const sendTemplateMessage = async () => {
    if (!selectedTemplate.value || !canSendTemplate.value) return

    const tempId = `tmp-${Date.now()}`
    const optimisticMessage: LocalChatMessage = {
        id: tempId as any,
        _tempId: tempId,
        message_text: templatePreview.value,
        sender_type: "agent",
        message_type: "text",
        created_at: new Date().toISOString(),
        _status: "sending",
    }

    const formData = new FormData()
    formData.append("template_id", String(selectedTemplate.value.id))
    formData.append("template_name", selectedTemplate.value.name)
    formData.append("template_language", selectedTemplate.value.language)
    templateParameters.value.forEach((parameter, index) => {
        formData.append(`template_parameters[${index}]`, parameter)
    })

    clearTemplate()

    await postMessage(formData, optimisticMessage)
}

const statusBadgeClass = computed(() => {
    const map: Record<string, string> = {
        active:      "bg-green-100 text-green-700",
        waiting:     "bg-yellow-100 text-yellow-700",
        resolved:    "bg-blue-100 text-blue-700",
        transferred: "bg-purple-100 text-purple-700",
        closed:      "bg-gray-100 text-gray-600",
    }
    return map[chatSession.value?.status ?? ""] ?? "bg-gray-100 text-gray-600"
})

watch(
    () => chatSession.value?.can_send_non_template_message,
    (value: boolean | undefined) => {
        if (value !== undefined) {
            canSendNonTemplate.value = value
        }
    },
    { immediate: true }
)

let chatChannel: any = null

// Echo hands back the same channel object for a name already subscribed, so this pane
// and a mini chat window on the same conversation share one channel. Dropping a
// listener by event name alone would take the other component's with it, which is why
// each handler is kept and removed individually.
let onMessage: ((payload: any) => void) | null = null
let onReaction: ((payload: any) => void) | null = null
let onStatus: ((payload: any) => void) | null = null
let onCall: ((payload: any) => void) | null = null

const stopSocket = () => {
    if (onMessage) chatChannel?.stopListening(".message", onMessage)
    if (onReaction) chatChannel?.stopListening(".reaction", onReaction)
    if (onStatus) chatChannel?.stopListening(".status", onStatus)
    if (onCall) chatChannel?.stopListening(".call", onCall)
    onMessage = null
    onReaction = null
    onStatus = null
    onCall = null
    chatChannel = null
}

// Marks the thread read on our side and sends the receipt that lights up the
// customer's blue ticks; opening the thread does the same through the messages endpoint.
const markIncomingAsRead = async () => {
    if (!chatSession.value?.ulid || props.readOnly) return

    try {
        await axios.post(
            `${baseUrl}/app/api/chats/meta/sessions/${chatSession.value.ulid}/read`,
            {},
            { withCredentials: true }
        )
        emit("messages-read")
    } catch (e) {
        console.error("Failed to mark WhatsApp messages as read", e)
    }
}
const { readWhenWatched } = useReadWhenWatched(markIncomingAsRead)

const initSocket = () => {
    if (!chatSession.value?.ulid || !window.Echo) return

    stopSocket()

    chatChannel = window.Echo.private(`meta-chat-session.${chatSession.value.ulid}`)

    onMessage = ({ message, can_send_non_template_message, whatsapp_window_seconds_left }: any) => {
        if (!message?.id) return

        if (can_send_non_template_message !== undefined) {
            canSendNonTemplate.value = can_send_non_template_message
        }
        setWindowSecondsLeft(whatsapp_window_seconds_left)

        onCustomerWaitMessage(message)

        // Our own optimistic bubble is superseded by the broadcast that follows the send; once
        // the response has already swapped it for the real message, nothing is left to supersede.
        if (isOutgoing(message) && !messagesLocal.value.some((m) => m.id === message.id)) {
            messagesLocal.value = messagesLocal.value.filter(
                (m) => !(m._status === "sending" && m._tempId === inFlightTempId)
            )
        }

        const index = messagesLocal.value.findIndex((m) => m.id === message.id)

        if (index !== -1) {
            messagesLocal.value[index] = { ...messagesLocal.value[index], ...message, _status: "sent" }
        } else {
            messagesLocal.value.push({ ...message, _status: "sent" })
        }

        if (!isOutgoing(message) && message.sender_type !== "system") {
            readWhenWatched()
        }

        scrollBottom()
    }

    onReaction = ({ message, can_send_non_template_message, whatsapp_window_seconds_left }: any) => {
        if (!message?.id) return

        if (can_send_non_template_message !== undefined) {
            canSendNonTemplate.value = can_send_non_template_message
        }
        setWindowSecondsLeft(whatsapp_window_seconds_left)

        const index = messagesLocal.value.findIndex((m) => m.id === message.id)

        if (index !== -1) {
            messagesLocal.value[index] = {
                ...messagesLocal.value[index],
                reactions: message.reactions ?? [],
            }
        }
    }

    onStatus = (payload: any) => {
        const index = messagesLocal.value.findIndex((m) => m.id === payload?.message_id)

        if (index === -1) return

        messagesLocal.value[index] = {
            ...messagesLocal.value[index],
            is_read: payload.is_read ?? messagesLocal.value[index].is_read,
            metadata: {
                ...(messagesLocal.value[index].metadata ?? {}),
                wa_status: payload.status,
                wa_error: payload.error,
            },
            _status: "sent",
        }
    }

    onCall = (payload: any) => {
        if (!payload?.id) return
        const isCustomerService = (layout.user?.customer_service_shops ?? []).includes(chatSession.value?.shop?.id)
        if (payload.direction === "user_initiated" && !isCustomerService) return
        applyCallBroadcast(payload, props.organisationSlug)
    }

    chatChannel.listen(".message", onMessage)
    chatChannel.listen(".reaction", onReaction)
    chatChannel.listen(".status", onStatus)
    chatChannel.listen(".call", onCall)
}

watch(
    () => chatSession.value?.ulid,
    async (_ulid, previousUlid) => {
        stopChatDrafting(previousUlid)
        usedAiDraftText.value = null
        announcePresence()
        messagesLocal.value = []
        composerError.value = null
        windowClosesAt.value = null
        nextCursor.value = null
        canLoadMore.value = false
        clearTemplate()
        initSocket()
        await getMessages()
    }
)

onMounted(() => {
    announcePresence()
    initSocket()
    getMessages()
    document.addEventListener("click", handleClickOutsideEmoji)
})

onUnmounted(() => {
    stopChatDrafting(chatSession.value?.ulid)
    stopSocket()
    document.removeEventListener("click", handleClickOutsideEmoji)
})
</script>

<template>
    <div ref="areaRef" class="relative flex flex-col h-full bg-white overflow-hidden"
        @dragenter="onDragEnterAttachment" @dragover="onDragOverAttachment"
        @dragleave="onDragLeaveAttachment" @drop="onDropAttachment">
        <!-- Header -->
        <!-- When the thread is too narrow for the name and the buttons side by side, the name
             keeps the first row and the buttons drop to a second one beneath it. -->
        <header ref="headerRef" class="flex items-center gap-3 px-3 py-1.5 border-b"
            :class="isHeaderStacked ? 'flex-wrap gap-y-1.5 justify-end' : ''">
            <button @click="$emit('back')">
                <FontAwesomeIcon :icon="faArrowLeft" class="text-gray-400" fixed-width />
            </button>

            <button type="button"
                class="w-7 h-7 rounded-full flex items-center justify-center shrink-0 bg-green-100 text-green-600 hover:ring-2 hover:ring-green-200 transition"
                @click="emit('view-profile')">
                <Image v-if="session?.image" :src="session?.image" class="w-full h-full rounded-full object-cover" />
                <FontAwesomeIcon v-else :icon="faUser" class="text-sm" fixed-width />
            </button>

            <div class="flex-1 min-w-0 cursor-pointer overflow-hidden" @click="emit('view-profile')">
                <div class="text-sm font-semibold truncate hover:text-green-700 transition-colors">
                    {{ session?.guest_identifier || session?.contact_name }}
                </div>
                <div class="flex items-center gap-1.5 mt-0.5">
                    <FontAwesomeIcon :icon="faWhatsapp" class="text-[11px] text-green-600" fixed-width />
                    <img v-if="(session as any)?.country_code" :src="`/flags/${(session as any).country_code.toLowerCase()}.png`"
                        :alt="(session as any).country_code" v-tooltip="(session as any).country_code" class="h-3 w-auto shrink-0" />
                    <span v-if="session?.phone_number" class="text-[11px] text-gray-400 truncate">
                        {{ session.phone_number }}
                    </span>
                    <span v-if="session?.status"
                        class="text-[10px] font-medium capitalize rounded-full px-1.5 py-0.5"
                        :class="statusBadgeClass">
                        {{ session.status }}
                    </span>
                    <span v-if="showShop && session?.shop?.name" class="text-[11px] text-gray-400 truncate">
                        {{ session.shop.name }}
                    </span>
                    <span class="shrink-0 text-[9px] px-1 py-0.5 border leading-none"
                        :class="isCustomer ? 'border-green-300 text-green-500' : 'border-blue-300 text-blue-400'"
                        v-tooltip="isCustomer ? ctrans('Customer') : ctrans('Guest')">
                        {{ isCustomer ? 'C' : 'G' }}
                    </span>
                    <FontAwesomeIcon :icon="faWhatsapp" class="shrink-0 text-[11px] text-green-600" fixed-width />
                    <span v-if="lastMessageStamp" class="text-[11px] text-gray-400 shrink-0">
                        {{ lastMessageStamp.time }} <span class="text-gray-300">({{ lastMessageStamp.age }})</span>
                    </span>
                    <span v-if="waitingIn" class="shrink-0 text-[11px] text-amber-600"
                        v-tooltip="ctrans('Waiting for the customer to write back. Anything they write ends the wait; if they write nothing it closes by itself.')">
                        ⏳ {{ ctrans("Waiting for customer, closes in :time", { time: waitingIn }) }}
                        <button v-if="isMyChat && !isClosed && !readOnly" type="button" class="ml-1 underline hover:text-amber-800" @click="setWaiting(null)">{{ ctrans("Stop waiting") }}</button>
                    </span>
                    <select v-else-if="isMyChat && !isClosed && !readOnly" value=""
                        class="shrink-0 cursor-pointer border-0 bg-transparent py-0 pl-0 pr-6 text-[11px] text-gray-400 hover:text-gray-600 focus:ring-0"
                        v-tooltip="ctrans('Keep it open while the customer gets back to us: it shows here as waiting and closes by itself if they write nothing.')"
                        @change="onWaitPicked">
                        <option value="" disabled>⏳ {{ ctrans("Wait for reply") }}</option>
                        <option v-for="option in waitingOptions" :key="option.hours" :value="option.hours">{{ option.label() }}</option>
                    </select>
                </div>
            </div>

            <!-- The line between the two rows: it spans the header edge to edge, and being a whole
                 row on its own is also what pushes the buttons onto the second one. -->
            <div v-if="isHeaderStacked && hasHeaderActions" class="basis-[calc(100%+1.5rem)] -mx-3 h-px bg-gray-200" />

            <a v-for="task in openTasks" :key="task.reference" :href="task.url" target="_blank"
                v-tooltip="ctrans(':reference for :who. The chat cannot be closed until it is done or cancelled.', { reference: task.reference, who: task.who })"
                class="inline-flex items-center gap-1.5 min-w-0 max-w-[14rem] shrink h-6 px-2 text-[11px] font-medium rounded-md border border-amber-300 bg-amber-50 text-amber-700 transition hover:bg-amber-100">
                <FontAwesomeIcon :icon="faListCheck" class="shrink-0 text-[11px]" fixed-width />
                <span class="truncate">{{ ctrans("Waiting") }}: {{ task.subject }}</span>
            </a>

            <button v-if="session?.ulid" type="button" v-tooltip="ctrans('Pictures and files')" :aria-label="ctrans('Pictures and files')"
                class="inline-flex items-center justify-center shrink-0 h-6 w-6 rounded-md border border-gray-300 text-gray-600 transition hover:bg-gray-100"
                @click="isFilesDialogOpen = true">
                <FontAwesomeIcon :icon="faImages" class="text-[11px]" fixed-width />
            </button>

            <button v-if="canReportSpam" type="button" :disabled="isSpamMarking"
                v-tooltip="ctrans('Blocks this sender. Everything they send from now on goes to spam.')"
                class="inline-flex items-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md border border-red-200 text-red-600 transition hover:bg-red-50 disabled:opacity-50"
                @click="markSpam">
                <FontAwesomeIcon :icon="faBan" class="text-[11px]" fixed-width />
                {{ ctrans("Spam") }}
            </button>

            <Button v-if="isWaiting && !readOnly && !isClosed" type="tertiary" size="xs" :label="ctrans('Assign to me')" :loading="isClaiming"
                v-tooltip="ctrans('Take this conversation so colleagues see it is yours. Optional: replying takes it too.')" @click.stop="claimForMe">
                <template #icon><FontAwesomeIcon :icon="faUserCheck" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
            <ChatHolderLock v-if="session?.assigned_agent" :name="session.assigned_agent.name" :is-mine="isMyChat && !isClosed && !readOnly"
                :can-take-over="!readOnly && !isClosed" :is-taking-over="isTakingOver" :can-release="canRelease" :is-releasing="isReleasing" @take-over="takeoverChat('lock')" @release="releaseChat" />
            <ModalConfirmationDelete v-if="!isClosed && !readOnly" :routeDelete="{
                name: 'grp.org.chat.agents.whatsapp.sessions.close',
                parameters: [organisationSlug, session?.ulid],
                method: 'patch',
            }" :title="ctrans('Are you sure you want to end this chat?')"
                :noLabel="ctrans('End chat')"
                :noIcon="faTimesCircle"
                :description="ctrans('This will close the chat session. The conversation history will be preserved.')"
                @success="$emit('close-session')">
                <template #default="{ changeModel }">
                    <button @click="changeModel"
                        class="inline-flex items-center justify-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md transition hover:opacity-90"
                        :style="{ backgroundColor: 'var(--theme-color-4)', color: 'var(--theme-color-5)' }">
                        <FontAwesomeIcon :icon="faTimesCircle" class="text-[11px]" fixed-width />
                        {{ ctrans("End chat") }}
                    </button>
                </template>
            </ModalConfirmationDelete>
        </header>
        <ChatColleaguesBanner v-if="!readOnly" :session-ulid="chatSession?.ulid" />

        <div v-if="!readOnly" class="px-3 pt-2 empty:hidden">
            <WhatsappCallBar :organisation="props.organisationSlug" />
        </div>

        <!-- Messages -->
        <div ref="messagesContainer" class="flex-1 overflow-y-auto px-3 py-2 space-y-3 bg-[#F0F4F8] night:bg-gray-50">
            <div class="flex justify-center" v-if="canLoadMore && nextCursor">
                <button @click="getMessages(true)" :disabled="isLoadingMore" class="flex items-center gap-2 text-xs text-gray-600 px-4 py-1.5
               border rounded-full hover:bg-gray-100 disabled:opacity-50">
                    <FontAwesomeIcon v-if="isLoadingMore" :icon="faSpinner" class="animate-spin text-[10px]" fixed-width />
                    <span>
                        {{ isLoadingMore ? ctrans('Loading messages…') : ctrans('Load older messages') }}
                    </span>
                </button>
            </div>

            <div v-if="isLoadingThread && !messagesLocal.length" aria-busy="true" :aria-label="ctrans('Loading messages')" class="space-y-3">
                <div v-for="bubble in 5" :key="bubble" class="flex" :class="bubble % 2 ? 'justify-start' : 'justify-end'">
                    <span class="h-12 animate-pulse rounded-2xl" :class="[bubble % 2 ? 'bg-white' : 'bg-green-100', bubble % 3 ? 'w-2/3' : 'w-1/3']" />
                </div>
            </div>

            <template v-for="(entries, date) in groupedTimeline" :key="date">
                <div class="text-center text-xs text-gray-400">{{ date }}</div>
                <template v-for="entry in entries" :key="entry.key">
                    <ChatTimelineEvent v-if="entry.kind === 'event'" :event="entry.event" />
                    <div v-else class="flex rounded-lg transition-colors"
                        :data-message-id="entry.message.id"
                        :class="isOutgoing(entry.message) ? 'justify-end' : 'justify-start'">
                        <BubbleChat :message="entry.message" viewerType="agent"
                            :contactName="session?.contact_name || session?.guest_identifier"
                            :canEdit="false"
                            reactionUrlBase="/app/api/chats/meta/messages"
                            translateUrlBase="/app/api/chats/meta/messages"
                            disable-image-verification
                            flagChannel="whatsapp"
                            :viewerReactorId="layout?.user?.id"
                            :canReply="!isClosed && !templateOnly"
                            format-markup
                            @reply="startReply"
                            @resend="resendFailed"
                            @jump-to-message="jumpToMessage" />
                    </div>
                </template>
            </template>
            <ChatAiDraftBox v-if="readOnly" whatsapp :session-ulid="chatSession?.ulid" preview
                @loaded="followDraft" @jump-to-message="jumpToMessage(unansweredMessageId)" />
            <template v-else-if="!isClosed">
                <button v-if="auraCollapsed && aiDraftBox?.hasNotes" type="button"
                    class="mb-1.5 self-start rounded-full border border-pink-300 bg-pink-50 px-2.5 py-0.5 text-[11px] font-semibold text-pink-700 hover:bg-pink-100"
                    @click="auraCollapsed = false">Aura</button>
                <ChatAiDraftBox v-show="aiDraftBox?.hasNotes && !auraCollapsed" ref="aiDraftBox" inline whatsapp :session-ulid="chatSession?.ulid" class="mb-1.5 ml-3"
                    @use="offerAiDraft" @discarded="clearAiDraft" @collapse="auraCollapsed = true" @loaded="followDraft" @jump-to-message="jumpToMessage(unansweredMessageId)" />
            </template>
            <ChatBackToNewest :target="messagesContainer" />
        </div>

        <div v-if="selectedFiles.length" class="px-3 pb-2 flex flex-wrap gap-2">
            <template v-for="(item, index) in selectedFiles" :key="`${index}-${item.file.name}`">
                <div v-if="item.kind === 'image' && item.previewUrl" class="relative inline-block">
                    <img :src="item.previewUrl" class="h-24 rounded-lg border object-cover" />
                    <button @click="removeFile(index)" class="absolute -top-2 -right-2 bg-white rounded-full shadow p-1"
                        :aria-label="ctrans('Remove')">
                        <FontAwesomeIcon :icon="faXmark" fixed-width />
                    </button>
                </div>

                <div v-else class="flex items-center gap-3 border rounded-lg p-3 bg-gray-50 min-w-0 max-w-[16rem]">
                    <div class="text-2xl">
                        <FontAwesomeIcon :icon="item.kind === 'video' ? faFilm : faFilePdf" fixed-width />
                    </div>
                    <div class="flex-1 min-w-0 overflow-hidden">
                        <div class="text-sm font-medium truncate">
                            {{ item.file.name }}
                        </div>
                        <div class="text-xs text-gray-400">
                            {{ (item.file.size / 1024).toFixed(1) }} KB
                        </div>
                    </div>
                    <button @click="removeFile(index)" class="text-gray-400 hover:text-red-500 shrink-0 ml-2"
                        :aria-label="ctrans('Remove')">
                        <FontAwesomeIcon :icon="faXmark" fixed-width />
                    </button>
                </div>
            </template>
        </div>

        <!-- Footer: closed banner -->
        <ChatColleagueWritingAlert v-if="!readOnly && !isClosed" :session-ulid="chatSession?.ulid" :is-writing-too="isOwnTextInBox" />
        <footer v-if="readOnly" class="px-3 py-3 bg-white border-t">
            <div class="flex items-center justify-center gap-2 text-xs text-gray-500">
                <FontAwesomeIcon :icon="faEye" class="text-gray-400" fixed-width aria-hidden="true" />
                {{ ctrans("You are viewing this conversation in read-only mode") }}
            </div>
        </footer>

        <footer v-else-if="isClosed" class="px-3 py-3 bg-white border-t">
            <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-gray-50 border border-gray-200">
                <div class="text-xs text-gray-600">
                    {{ ctrans('This chat has been closed') }}
                </div>
                <Button
                    @click="reopenChat"
                    :loading="isReopening"
                    style="primary"
                    size="xs"
                    :label="ctrans('Reopen')"
                    :icon="faRotateRight"
                />
            </div>
        </footer>

        <!-- Footer: Takeover banner for team chats -->
        <footer v-else-if="!isMyChat" class="px-3 py-3 bg-white border-t">
            <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-[var(--app-accent-soft)] border border-[var(--app-accent-muted)]">
                <div class="text-xs text-[var(--app-accent-strong)]">
                    <span class="font-semibold">{{ session?.assigned_agent?.name }}</span>
                    {{ ctrans(' is handling this chat') }}
                </div>
                <Button
                    @click="takeoverChat"
                    :loading="isTakingOver"
                    style="primary"
                    size="xs"
                    :label="ctrans('Take Over')"
                    :icon="faUser"
                />
            </div>
        </footer>

        <!-- Footer: composer -->
        <footer v-else class="px-3 py-2 bg-white">
            <input ref="imageInput" type="file" multiple accept=".jpg,.jpeg,.png" class="hidden"
                @change="handleImageSelect" />
            <input ref="fileInput" type="file" multiple accept=".pdf,.txt,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.mp4,.mov,.m4v,.3gp,.webm,.avi,.mkv" class="hidden" @change="handleDocSelect" />

            <div v-if="templateOnly && !hasTemplate"
                class="flex items-center gap-2 mb-2 px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 text-[11px]">
                <FontAwesomeIcon :icon="faFileLines" class="text-[10px]" fixed-width />
                <span>{{ ctrans('The customer has not messaged in the last 24 hours. Only template messages can be sent.') }}</span>
                <button type="button" @click="openTemplateDialog"
                    class="ml-auto shrink-0 px-2 py-1 rounded-md bg-amber-600 text-white font-medium hover:bg-amber-700">
                    {{ ctrans('Pick the message') }}
                </button>
                <a href="https://aiku.io/docs/replying-on-whatsapp-after-24-hours" target="_blank" rel="noopener"
                    class="shrink-0 w-5 h-5 text-[11px] flex items-center justify-center text-amber-600 hover:text-amber-800"
                    v-tooltip="ctrans('Why can I not type? The WhatsApp 24 hour rule, explained')"
                    :aria-label="ctrans('Guide: the WhatsApp 24 hour rule')">
                    <FontAwesomeIcon :icon="faCircleQuestion" fixed-width />
                </a>
            </div>

            <div v-if="replyingTo"
                class="flex items-start gap-2 mb-2 px-3 py-2 rounded-lg bg-gray-100">
                <div class="flex-1 min-w-0">
                    <div class="text-[11px] font-semibold text-gray-600">
                        {{ ctrans('Replying to') }}
                        {{ replyingTo.sender_type === 'agent' ? ctrans('yourself') : (session?.contact_name || session?.guest_identifier) }}
                    </div>
                    <div class="text-[11px] text-gray-500 truncate">{{ replyPreviewText(replyingTo) }}</div>
                </div>
                <button type="button" @click="cancelReply" :aria-label="ctrans('Cancel reply')"
                    class="shrink-0 w-6 h-6 flex items-center justify-center rounded hover:bg-gray-200 text-gray-400">
                    <FontAwesomeIcon :icon="faXmark" class="text-xs" fixed-width />
                </button>
            </div>


            <div class="rounded-xl border bg-white shadow-sm focus-within:border-gray-400 focus-within:shadow-md transition-shadow"
                :class="colleagueWriting && isOwnTextInBox ? 'border-red-500 focus-within:border-red-500 ring-2 ring-red-200' : 'border-gray-200'">
                <div v-if="hasTemplate"
                    class="flex items-center gap-2 mx-3 mt-2 px-2 py-1 rounded-lg bg-green-50 text-green-700 text-[11px]">
                    <FontAwesomeIcon :icon="faFileLines" class="text-[10px]" fixed-width />
                    <span class="font-medium truncate">{{ selectedTemplate?.name }}</span>
                    <span class="text-green-600/70">{{ selectedTemplate?.language }}</span>
                    <button @click="clearTemplate" class="ml-auto text-green-600 hover:text-red-500"
                        v-tooltip="ctrans('Remove template')" :aria-label="ctrans('Remove template')">
                        <FontAwesomeIcon :icon="faXmark" class="text-[10px]" fixed-width />
                    </button>
                </div>

                <div v-if="hasTemplate"
                    class="px-4 pt-2 pb-1 text-sm leading-relaxed text-gray-500 whitespace-pre-line max-h-[120px] overflow-y-auto"
                    v-html="templatePreviewHtml"></div>

                <div v-if="hasTemplate && templateAutoFills && !templateMissingTags.length"
                    class="mx-3 mb-1 text-[11px] text-gray-400">
                    {{ ctrans("Values filled automatically from this contact.") }}
                </div>

                <div v-if="hasTemplate && templateParameters.length" class="px-3 pb-1 space-y-1.5">
                    <template v-for="(parameter, index) in templateParameters" :key="index">
                        <input v-if="!selectedTemplate?.resolved_values || selectedTemplate.resolved_values[index] == null"
                            v-model="templateParameters[index]" type="text"
                            :placeholder="ctrans('Value for :placeholder', { placeholder: parameterLabel(index) })"
                            class="w-full text-xs border rounded-lg px-2.5 py-1.5 focus:outline-none focus:border-green-500" />
                    </template>
                </div>

                <ChatMessageEditor v-if="!hasTemplate" ref="messageEditor" v-model="newMessage"
                    @paste="onPasteAttachment" @submit="sendMessage" enter-sends :disabled="templateOnly"
                    :placeholder="templateOnly ? ctrans('24h window closed, send a template message') : ctrans('Type message...')"
                    class="px-4 pt-3 pb-1 rounded-t-xl [&_.ProseMirror]:max-h-[120px] [@media(max-height:800px)]:[&_.ProseMirror]:max-h-20" />
                <p v-if="aiDraftInEditor" class="px-4 text-[11px] text-pink-700">
                    {{ aiDraftEdited ? ctrans("Your reply, based on the Aura AI draft") : ctrans("Aura AI draft: read it, change what you need, then send") }}
                </p>
                <button v-else-if="aiDraftBox?.draft?.text && !templateOnly && !hasTemplate" type="button" class="mx-4 text-[11px] text-pink-700 underline hover:text-pink-900"
                    @click="useAiDraftNow">{{ ctrans("Use Aura draft instead") }}</button>
                <p v-else-if="aiDraftBox?.bakingLabel && unansweredMessageId && !newMessage.trim() && !templateOnly && !hasTemplate" class="px-4 text-[11px] text-gray-500">
                    <FontAwesomeIcon :icon="faBirthdayCake" class="text-pink-400" fixed-width aria-hidden="true" />
                    {{ aiDraftBox.bakingLabel }}
                    <button v-if="aiDraftBox?.canSayChecking" type="button" class="ml-1 text-gray-600 underline hover:text-gray-900 disabled:opacity-50"
                        :disabled="aiDraftBox.isSayingChecking" @click="aiDraftBox.sayChecking()">{{ ctrans("Tell the customer you are checking") }}</button>
                    <span v-if="aiDraftBox?.checkingError" role="alert" class="ml-1 text-red-600">{{ aiDraftBox.checkingError }}</span>
                </p>

                <div class="flex items-center justify-between px-2 pb-2 pt-1">
                    <div class="flex items-center gap-1">
                        <button @click="imageInput?.click()" :disabled="hasTemplate || templateOnly"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors disabled:opacity-40 disabled:hover:bg-transparent" v-tooltip="ctrans('Upload image')" :aria-label="ctrans('Upload image')">
                            <FontAwesomeIcon :icon="faImage" class="text-sm" fixed-width />
                        </button>
                        <button @click="fileInput?.click()" :disabled="hasTemplate || templateOnly"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors disabled:opacity-40 disabled:hover:bg-transparent" v-tooltip="ctrans('Upload file')" :aria-label="ctrans('Upload file')">
                            <FontAwesomeIcon :icon="faPaperclip" class="text-sm" fixed-width />
                        </button>
                        <div ref="emojiPickerContainer" class="relative">
                            <button type="button" @click.stop="showEmojiPicker = !showEmojiPicker"
                                :disabled="hasTemplate || templateOnly"
                                class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 transition-colors disabled:opacity-40 disabled:hover:bg-transparent"
                                :class="showEmojiPicker ? 'text-green-600 bg-gray-100' : 'text-gray-500'"
                                v-tooltip="ctrans('Emoji')" :aria-label="ctrans('Emoji')">
                                <FontAwesomeIcon :icon="faFaceSmile" class="text-sm" fixed-width />
                            </button>

                            <div v-if="showEmojiPicker" class="absolute bottom-full left-0 mb-1 z-30">
                                <EmojiPicker @pick="pickEmoji" />
                            </div>
                        </div>
                        <button @click="openTemplateDialog"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-green-50 text-gray-500 hover:text-green-600 transition-colors" v-tooltip="ctrans('Send template message')" :aria-label="ctrans('Send template message')">
                            <FontAwesomeIcon :icon="faFileLines" class="text-sm" fixed-width />
                        </button>
                        <button @click="isTicketModalOpen = true"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-blue-50 text-gray-500 hover:text-blue-600 transition-colors" v-tooltip="ctrans('Create ticket from this chat')" :aria-label="ctrans('Create ticket from this chat')">
                            <FontAwesomeIcon :icon="faLifeRing" class="text-sm" fixed-width />
                        </button>
                        <button @click="isTaskDialogOpen = true"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-amber-50 text-gray-500 hover:text-amber-600 transition-colors" v-tooltip="ctrans('Ask a colleague (task)')" :aria-label="ctrans('Ask a colleague (task)')">
                            <FontAwesomeIcon :icon="faListCheck" class="text-sm" fixed-width />
                        </button>
                        <template v-if="!hasTemplate && !templateOnly">
                            <div class="mx-1 h-5 w-px bg-gray-200" />
                            <ChatFormattingToolbar :editor="messageEditor?.editor" />
                            <div class="mx-1 h-5 w-px bg-gray-200" />
                            <PolishMessageButton v-model="newMessage" channel="whatsapp" />
                        </template>
                    </div>
                    <div class="flex items-center gap-2">
                        <span v-if="windowLeftLabel && !templateOnly" class="text-[11px] tabular-nums" :class="windowLeftClass"
                            v-tooltip="ctrans('WhatsApp lets you type freely until 24 hours after the customer\'s last message. Your replies do not extend it. After that only template messages can be sent.')">
                            ⏳ {{ ctrans('Reply window closes in :time', { time: windowLeftLabel }) }}
                        </span>
                        <Button @click="sendMessage" :loading="isSending"
                            :disabled="hasTemplate ? !canSendTemplate : templateOnly"
                            :icon="faPaperPlane"></Button>
                    </div>
                </div>
            </div>
        </footer>

        <div v-if="composerError" class="px-3 pb-2 bg-white text-xs text-red-600 whitespace-pre-line">{{ composerError }}</div>

        <WhatsappTemplatePicker
            :visible="isTemplateDialogOpen"
            @update:visible="isTemplateDialogOpen = $event"
            :templates="templates"
            :is-loading="isLoadingTemplates"
            :selected-template-id="selectedTemplate?.id"
            :organisation-slug="organisationSlug"
            :shop-slug="session?.shop?.slug"
            :can-create-template="canCreateTemplate"
            @select="selectTemplate" />

        <ChatFilesDialog v-if="session?.ulid" v-model:visible="isFilesDialogOpen" :session-ulid="session.ulid" :is-whatsapp="true" />

        <TicketModal
            :is-open="isTicketModalOpen"
            :session="session"
            :organisation="organisationSlug"
            channel="whatsapp"
            @close="isTicketModalOpen = false" />

        <StaffTaskDialog
            :is-open="isTaskDialogOpen"
            :store-url="session?.ulid ? route('grp.org.chat.agents.whatsapp.sessions.task', [organisationSlug, session.ulid]) : undefined"
            @created="onTaskCreated"
            @close="isTaskDialogOpen = false" />

        <!-- Nothing here takes the pointer, so the drag keeps reaching the pane underneath and
             the drop still lands. -->
        <div v-if="isDraggingFile"
            class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center bg-white/75 p-6">
            <div class="flex flex-col items-center gap-2 rounded-xl border-2 border-dashed border-green-500 bg-white px-10 py-8 shadow-sm">
                <FontAwesomeIcon :icon="faPaperclip" class="text-2xl text-green-600" fixed-width />
                <div class="text-sm font-medium text-gray-700">{{ ctrans("Drop the files here") }}</div>
                <div class="text-xs text-gray-400">
                    {{ ctrans("Up to :max files, each sent as its own message: JPG or PNG up to 5MB, or a document up to 100MB", { max: MAX_FILES }) }}
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
::-webkit-scrollbar {
    width: 5px;
}

::-webkit-scrollbar-thumb {
    background: rgba(0, 0, 0, 0.2);
    border-radius: 4px;
}
</style>
