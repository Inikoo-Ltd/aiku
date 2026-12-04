<script setup lang="ts">
import { ref, reactive, watch, onMounted, onUnmounted, inject, computed, nextTick, defineAsyncComponent, getCurrentInstance } from "vue"
import { useElementSize, useMediaQuery } from "@vueuse/core"
import axios from "axios"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { chatAutoTranslate, readsLanguage } from "@/Composables/useChatTranslation"
import { chatWriterOn, noteChatDrafting, noteChatViewing, stopChatDrafting } from "@/Composables/useChatDrafting"
import ChatColleaguesBanner from "@/Components/Chat/ChatColleaguesBanner.vue"
import ChatColleagueWritingAlert from "@/Components/Chat/ChatColleagueWritingAlert.vue"
import ChatHolderLock from "@/Components/Chat/ChatHolderLock.vue"
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome"
import { readComposerFiles, useComposerAttachmentDraft, writeComposerFiles } from "@/Composables/useComposerDraft"
import { useChatReplyDraft } from "@/Composables/useChatReplyDraft"
import {
    faPaperPlane,
    faArrowLeft,
    faImage,
    faEllipsisVertical,
    faLanguage,
    faTimesCircle,
    faMessage,
    faPaperclip, faUpRightAndDownLeftFromCenter, faDownLeftAndUpRightToCenter, faXmark, faFilePdf, faEnvelope, faRotateRight, faBan, faRotateLeft, faFaceSmile,
    faLifeRing,
    faEye,
    faArchive,
    faAngleDown,
    faLock,
    faExclamationCircle,
    faCircle,
    faShare,
    faListCheck,
    faTruck,
    faStore,
    faEnvelopeOpenText,
    faImages,
} from "@fortawesome/free-solid-svg-icons"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import TicketModal from "@/Components/Chat/Agent/TicketModal.vue"
import StaffTaskDialog from "@/Components/Tasks/StaffTaskDialog.vue"
import ForwardToColleagueModal from "@/Components/Chat/Agent/ForwardToColleagueModal.vue"
import ForwardByEmailDialog from "@/Components/Chat/Agent/ForwardByEmailDialog.vue"
import MoveToShopDialog from "@/Components/Chat/Agent/MoveToShopDialog.vue"
import SavedRepliesPicker from "@/Components/Chat/Agent/SavedRepliesPicker.vue"
import type { ChatMessage, SessionAPI } from "@/types/Chat/chat"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { Link, router } from "@inertiajs/vue3"
import ChatAiDraftBox from "@/Components/Chat/Agent/ChatAiDraftBox.vue"
import TicketStatusChip from "@/Components/Tickets/TicketStatusChip.vue"
import AskAuraDialog from "@/Components/Chat/Agent/AskAuraDialog.vue"
import ToggleSwitch from "primevue/toggleswitch"
import ChatAssistantTranscript from "@/Components/Chat/Agent/ChatAssistantTranscript.vue"
import Image from "@common/Components/Image.vue"
import { faUser, faSpinner, faReply } from "@far"
import { faExpandAlt as falExpandAlt, faCompressAlt as falCompressAlt } from "@fal"
import { faHeadset as fasHeadset, faLock as fasLock } from "@fas"
import { faComments as farComments, faTicket as farTicket, faAddressCard as farAddressCard, faHistory as farClockRotateLeft } from "@far"
import BubbleChat from "@/Components/Chat/BubbleChat.vue"
import ChatFormattingToolbar from "@/Components/Chat/ChatFormattingToolbar.vue"
import ChatMessageEditor from "@/Components/Chat/ChatMessageEditor.vue"
import PolishMessageButton from "@/Components/Chat/PolishMessageButton.vue"
import EditorWritingQualityCheck from "@/Components/WritingQuality/EditorWritingQualityCheck.vue"
import { useJumpToMessage } from "@/Composables/useJumpToMessage"
import ChatTimelineEvent from "@/Components/Chat/ChatTimelineEvent.vue"
import ChatBackToNewest from "@/Components/Chat/ChatBackToNewest.vue"
import { useChatLanguages } from "@/Composables/useLanguages"
import { useUploadLimits } from "@/Composables/useUploadLimits"
import ChatFilesDialog from "@/Components/Chat/ChatFilesDialog.vue"

const EmojiPicker = defineAsyncComponent(() => import("@/Components/Messaging/EmojiPicker.vue"))

type LocalMessageStatus = "sending" | "sent" | "failed"

type LocalChatMessage = ChatMessage & {
    _status?: LocalMessageStatus
    _tempId?: string
    _error?: string
    _payload?: Record<string, any>
}

interface GetMessagesParams {
    limit: number
    request_from: string
    cursor?: string | null
    translation_language_id?: number
    media_url?: string | null
}

import { formatChatTime, formatChatAge } from "@/Composables/chatTime"
import { chatEmailRecipient, chatEmailRecipientLabel } from "@/Composables/chatEmailRecipient"
import { pictureToken, pictureTokenIds, stripPictureTokens } from "@/Composables/useWhatsappMarkup"
import { useChatWaitingForCustomer, waitingOptions } from "@/Composables/useChatWaitingForCustomer"
import { useChatCustomerPresence } from "@/Composables/useChatCustomerPresence"
import { useReadWhenWatched } from "@/Composables/useReadWhenWatched"
import { followPointer } from "@/Composables/followPointer"
import { faUserCheck, faHourglassHalf } from "@fal"
import { faGlobe, faCheck as faCheckLight, faTimes as faTimesLight, faExclamationTriangle as faExclamationTriangleLight, faChevronLeft as faChevronLeftLight } from "@fal"
import { faWhatsapp } from "@fortawesome/free-brands-svg-icons"

const props = defineProps<{
    messages: ChatMessage[]
    session: SessionAPI | null
    readOnly?: boolean
    showShop?: boolean
    ignoreReasons?: Array<{ value: string; label: string }>
}>()

const isCustomer = computed(() => Boolean((props.session as any)?.web_user?.customer_id || (props.session as any)?.customer_id))

const channelIcon = computed(() => {
    const channel = (props.session as any)?.channel

    return channel === "whatsapp" ? faWhatsapp : channel === "email" ? faEnvelope : faGlobe
})

const channelIconClass = computed(() => {
    const channel = (props.session as any)?.channel

    return channel === "whatsapp" ? "text-green-600" : channel === "email" ? "text-blue-500" : "text-gray-400"
})

const messagesLocal = ref<LocalChatMessage[]>([])

// When the last word was said, and how long ago: a waiting conversation is judged by its age.
const lastMessageStamp = computed(() => {
    const at = messagesLocal.value[messagesLocal.value.length - 1]?.created_at

    if (!at) {
        return null
    }

    const stamp = new Date(at).getTime()

    return { time: formatChatTime(stamp), age: formatChatAge(stamp) }
})

const emit = defineEmits([
    "send-message",
    "view-session-info",
    "back",
    "close-session",
    "view-history",
    "view-user-profile",
    "view-message-details",
    "transfer-agent-success",
    "assign-self-success",
    "released",
    "left-for-aura",
    "messages-read",
    "spam-success",
    "restore-success",
    "view-tickets",
    "task-created",
])

const layout: any = inject("layout", {})
const baseUrl = layout?.appUrl ?? ""

const isMyChat = computed(() => {
    if (!props.session?.assigned_agent) return true
    return String(props.session.assigned_agent.user_id ?? "") === String(layout?.user?.id ?? "")
})

const isTakingOver = ref(false)
/** via "lock" counts a take-over from the header lock apart from the bar at the bottom (HELP-4896). */
const takeoverChat = async (via?: unknown) => {
    if (!props.session?.ulid || isTakingOver.value) return
    isTakingOver.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        await axios.patch(
            route("grp.org.chat.agents.takeover", [organisation, props.session.ulid]),
            via === "lock" ? { via: "lock" } : {},
            { withCredentials: true }
        )
        props.session.status = "active"
        if (props.session.assigned_agent) {
            props.session.assigned_agent.user_id = layout?.user?.id
            props.session.assigned_agent.name = layout?.user?.contact_name ?? ""
        }
        emit("assign-self-success")
    } catch {
        showNotice(ctrans("Failed to take over chat"), "error")
    } finally {
        isTakingOver.value = false
    }
}

/**
 * HELP-4896: optional, for shops where several people answer: taking a waiting conversation before
 * writing tells colleagues it is yours. Replying still takes it, so somebody working alone never needs it.
 */
const isClaiming = ref(false)
const claimForMe = async () => {
    if (!props.session?.ulid || isClaiming.value) return
    isClaiming.value = true
    composerError.value = null
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        await axios.post(route("grp.org.chat.agents.assign.self", [organisation, props.session.ulid]), {}, { withCredentials: true })
        const session = props.session as any
        session.status = "active"
        session.assigned_agent = { ...(session.assigned_agent ?? {}), user_id: layout?.user?.id, name: layout?.user?.contact_name ?? "" }
        emit("assign-self-success")
    } catch (e: any) {
        composerError.value = e?.response?.data?.message ?? ctrans("This conversation could not be taken. Try again.")
    } finally {
        isClaiming.value = false
    }
}

const currentOrganisation = computed(
    () => String((route().params as Record<string, any>)?.organisation ?? "aw")
)

const isTicketModalOpen = ref(false)
const openTicketModal = () => {
    isMenuOpen.value = false
    isTicketModalOpen.value = true
}

type ChatOpenTask = { reference: string; subject: string; who: string; url: string }

const isTaskDialogOpen = ref(false)
const openTaskDialog = () => {
    isMenuOpen.value = false
    isTaskDialogOpen.value = true
}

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

// Putting a conversation down again. Opening one takes it, and an agent who cannot answer it —
// wrong language, not their decision — was left holding it while it looked answered to everyone else.
const isReleasing = ref(false)
const canRelease = computed(() =>
    !props.readOnly && !isClosed.value && !isTrashed.value && !isWaiting.value && isMyChat.value
)
const releaseChat = async () => {
    if (!props.session?.ulid || isReleasing.value) return
    isMenuOpen.value = false
    isReleasing.value = true
    try {
        await axios.patch(
            route("grp.org.chat.agents.sessions.release", [currentOrganisation.value, props.session.ulid]),
            {},
            { withCredentials: true }
        )
        props.session.status = "waiting"
        if (props.session.assigned_agent) {
            props.session.assigned_agent = null
        }
        emit("released")
        showNotice(ctrans("Anybody can pick this up now"), "success")
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to give this conversation back"), "error")
    } finally {
        isReleasing.value = false
    }
}

const isLeavingForAura = ref(false)
const leaveForAuraError = ref<string | null>(null)
const canLeaveForAura = computed(() =>
    isEmailChat.value && !props.readOnly && !isClosed.value && !isTrashed.value && isMyChat.value
    && !!(props.session as any)?.aura_will_draft && !!(props.session as any)?.is_unanswered
    && aiDraftBox.value?.checkedFor === props.session?.ulid && !aiDraftBox.value?.draft
    && !auraNoteBeside.value && !auraFollowUpNote.value && !newMessage.value.trim()
)
watch(() => props.session?.ulid, () => (leaveForAuraError.value = null))
const leaveForAura = async () => {
    if (!props.session?.ulid || isLeavingForAura.value) return
    isLeavingForAura.value = true
    leaveForAuraError.value = null
    try {
        await axios.patch(route("grp.org.chat.agents.sessions.leave_for_aura", [currentOrganisation.value, props.session.ulid]))
        emit("left-for-aura")
    } catch (e: any) {
        leaveForAuraError.value = e?.response?.data?.message ?? ctrans("Could not leave this email for Aura")
    } finally {
        isLeavingForAura.value = false
    }
}

const isForwardModalOpen = ref(false)
const openForwardModal = () => {
    isMenuOpen.value = false
    isForwardModalOpen.value = true
}

const isForwardByEmailOpen = ref(false)
const canForwardByEmail = computed(() => (props.session as any)?.channel !== "whatsapp" && !!(props.session as any)?.can_forward_by_email)
const openForwardByEmail = () => {
    isMenuOpen.value = false
    isForwardByEmailOpen.value = true
}

const isMoveToShopOpen = ref(false)
const canMoveToShop = computed(() => (props.session as any)?.channel !== "whatsapp" && !!(props.session as any)?.can_move_to_shop)
const openMoveToShop = () => {
    isMenuOpen.value = false
    isMoveToShopOpen.value = true
}
const onMovedToShop = (response: any) => {
    if (!props.session) return
    const session = props.session as any
    session.shop_id = response?.data?.shop_id ?? session.shop_id
    if (session.status === "active") {
        session.status = "waiting"
    }
    session.assigned_agent = null
    emit("assign-self-success")
}

const isSpamMarking = ref(false)
// Ignored is the conversation nobody has to answer: an out of office, a circular, a newsletter.
// Unlike spam it never blocks the sender, since the same address writes properly next week.
// A guest is a stranger: their address can be blocked. A customer's never is, so all they get
// is Ignore, which puts this one conversation aside and nothing else.
const isGuest = computed(() => !(props.session as any)?.web_user?.customer_id && !(props.session as any)?.customer?.id)

// Disposing of a conversation somebody else is holding is theirs to do, not ours. The server
// says whether this viewer may, since supervisors keep the override and the page cannot know
// who supervises what.
const canDispose = computed(() => {
    const flag = (props.session as any)?.can_dispose
    return typeof flag === "boolean" ? flag : isMyChat.value
})

// The tickets panel lives in the page around us, and not every page that shows a thread has
// one, so the button only appears where pressing it would go somewhere.
const instance = getCurrentInstance()
const hasTicketsPanel = computed(() => Boolean((instance?.vnode?.props as any)?.onViewTickets))

// Same for the message details view: the inbox folded it into the profile panel's Session
// section, so offering it there opened the profile panel twice under two names.
const hasMessageDetailsPanel = computed(() => Boolean((instance?.vnode?.props as any)?.onViewMessageDetails))

const openTicketsCount = computed(() => Number((props.session as any)?.open_tickets_count ?? 0))

// The panel's Chats and Tickets icons only show when there is something behind them.
const hasPastChats = ref(false)
const hasTickets = ref(false)
watch(() => props.session?.ulid, async (ulid) => {
    hasPastChats.value = false
    hasTickets.value = false
    if (!ulid) return
    const [history, tickets] = await Promise.all([
        axios.get(`${baseUrl}/app/api/chats/sessions/${ulid}/history`, { params: { limit: 1 } }).catch(() => null),
        axios.get(`${baseUrl}/app/api/chats/sessions/${ulid}/tickets`).catch(() => null),
    ])
    if (props.session?.ulid !== ulid) return
    hasPastChats.value = (history?.data?.data?.sessions?.length ?? 0) > 0
    hasTickets.value = ((tickets?.data?.data ?? tickets?.data ?? []) as any[]).length > 0
}, { immediate: true })
const blockingTicketsCount = computed(() => Number((props.session as any)?.blocking_tickets_count ?? 0))

const openTicketsTooltip = computed(() =>
    blockingTicketsCount.value
        ? ctrans("This chat is waiting on :blocked of :total open tickets. It cannot be closed until they are resolved or cancelled.", {
            blocked: String(blockingTicketsCount.value),
            total: String(openTicketsCount.value),
        })
        : ctransChoice(":count open ticket raised from this chat.|:count open tickets raised from this chat.", openTicketsCount.value)
)

// The count in the header comes with the conversation, so a ticket raised here has to be added
// to it by hand; the list is only refetched when the inbox reloads.
const onTicketCreated = (ticket: { blocks_source?: boolean }) => {
    const session = props.session as any
    if (!session) return
    session.open_tickets_count = Number(session.open_tickets_count ?? 0) + 1
    if (ticket?.blocks_source) {
        session.blocking_tickets_count = Number(session.blocking_tickets_count ?? 0) + 1
    }
}

const onViewTickets = () => {
    isMenuOpen.value = false
    emit("view-tickets")
}

const heldByAnotherAgent = computed(() =>
    ctrans(":agent is handling this chat. Take it over first, or ask a supervisor.", {
        agent: props.session?.assigned_agent?.name || ctrans("Another agent"),
    })
)

const canIgnore = computed(() =>
    (props.session as any)?.channel !== "whatsapp" && !isClosed.value && !isTrashed.value && !props.readOnly && canDispose.value && isMyChat.value
)

const canReportSpam = computed(() => isGuest.value && !isClosed.value && !isTrashed.value && !props.readOnly && canDispose.value && isMyChat.value)

// Offered before anybody has replied too: customers often open a second chat with the same
// question, and once it is answered on one the duplicate has to be closed without a reply.
const canEndChat = computed(() => !isClosed.value && !isTrashed.value && !props.readOnly && isMyChat.value)

// The header goes to two rows by the width it actually has, not the screen's: on a tablet the
// app menu and the conversation list leave the thread a phone's width on an lg screen.
const headerRef = ref<HTMLElement | null>(null)
const { width: headerWidth } = useElementSize(headerRef)
const isHeaderStacked = computed(() => headerWidth.value > 0 && headerWidth.value < 600)

// Whether the second row has anything in it. Spam and Customer details only show from lg up, so
// below it they would leave the divider over an empty row; from lg up Customer details is always there.
const isLgScreen = useMediaQuery("(min-width: 1024px)")
const hasHeaderActions = computed(() =>
    isLgScreen.value || canEndChat.value || canIgnore.value || Boolean(openTicketsCount.value && hasTicketsPanel.value) || openTasks.value.length > 0
)

// The reason is picked, never typed: clearing an imported mailbox is a bulk job, and what has
// to be written becomes blank or inconsistent within a day. Picked from a list it can be counted.
const isIgnoreMenuOpen = ref(false)
const ignoreMenuRef = ref<HTMLElement | null>(null)

const markRubbish = async (rubbish: boolean, reason?: string) => {
    if (!props.session?.ulid || isSpamMarking.value) return
    isMenuOpen.value = false
    isSpamMarking.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const routeName = rubbish
            ? "grp.org.chat.agents.sessions.rubbish"
            : "grp.org.chat.agents.sessions.not_rubbish"
        await axios.patch(
            route(routeName, [organisation, props.session.ulid]),
            reason ? { reason } : {},
            { withCredentials: true }
        )
        emit("spam-success")
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to update"), "error")
    } finally {
        isSpamMarking.value = false
    }
}

const moveToCouriers = async () => {
    if (!props.session?.ulid || isSpamMarking.value) return
    isMenuOpen.value = false
    isSpamMarking.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const response = await axios.patch(route("grp.org.chat.agents.sessions.couriers", [organisation, props.session.ulid]), {}, { withCredentials: true })
        showNotice(response.data?.message, "success")
        emit("spam-success")
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to update"), "error")
    } finally {
        isSpamMarking.value = false
    }
}

const markSpam = async (spam: boolean) => {
    if (!props.session?.ulid || isSpamMarking.value) return
    isMenuOpen.value = false
    isSpamMarking.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const routeName = spam
            ? "grp.org.chat.agents.sessions.spam"
            : "grp.org.chat.agents.sessions.not_spam"
        await axios.patch(route(routeName, [organisation, props.session.ulid]), {}, { withCredentials: true })
        emit("spam-success")
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to update spam status"), "error")
    } finally {
        isSpamMarking.value = false
    }
}


const isRestoring = ref(false)
const restoreChat = async () => {
    if (!props.session?.ulid || isRestoring.value) return
    isRestoring.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        await axios.patch(
            route("grp.org.chat.agents.sessions.restore", [organisation, props.session.ulid]),
            {},
            { withCredentials: true }
        )
        emit("restore-success")
    } catch {
        showNotice(ctrans("Failed to restore chat"), "error")
    } finally {
        isRestoring.value = false
    }
}

const isReopening = ref(false)
const reopenChat = async () => {
    if (!props.session?.ulid || isReopening.value) return
    isReopening.value = true
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        await axios.patch(
            route("grp.org.chat.agents.sessions.reopen", [organisation, props.session.ulid]),
            {},
            { withCredentials: true }
        )
        props.session.status = "active"
        if (props.session.assigned_agent) {
            props.session.assigned_agent.user_id = layout?.user?.id
            props.session.assigned_agent.name = layout?.user?.contact_name ?? ""
        }
        emit("assign-self-success")
    } catch {
        showNotice(ctrans("Failed to reopen chat"), "error")
    } finally {
        isReopening.value = false
    }
}

const eventsLocal = ref<any[]>([])
const auraNotesAll = ref<any[]>([])
const newMessage = ref("")

const handleRetractMessage = async ({ id, reason }: { id: number; reason: string }) => {
    if (!props.session?.ulid) return
    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const { data } = await axios.delete(
            route("grp.org.chat.agents.messages.retract", [organisation, props.session.ulid, id]),
            { data: { reason }, withCredentials: true }
        )

        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(id))
        if (msg) {
            msg.is_retracted = true
            msg.retracted_at = data?.data?.retracted_at ?? new Date().toISOString()
            msg.retraction_reason = data?.data?.retraction_reason ?? null
        }
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to take back message"), "error")
    }
}

const handleRedactMessage = async ({ id, fragment }: { id: number; fragment: string }) => {
    if (!props.session?.ulid) return

    if (!fragment) {
        showNotice(ctrans("Select the text to strike out inside the message, then click Redact"), "warning")
        return
    }

    if (!window.confirm(ctrans("Strike this text out of the conversation for good? It cannot be brought back."))) {
        return
    }

    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const { data } = await axios.patch(
            route("grp.org.chat.agents.messages.redact", [organisation, props.session.ulid, id]),
            { fragment },
            { withCredentials: true }
        )

        const updated = data?.data
        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(id))
        if (msg && updated) {
            msg.message_text = updated.message_text
            msg.original = updated.original
            msg.translations = updated.translations
            msg.is_redacted = true
        }
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to redact message"), "error")
    }
}

const handleRedactAttachment = async ({ id }: { id: number }) => {
    if (!props.session?.ulid) return

    if (!window.confirm(ctrans("Remove this file from the conversation for good? It cannot be brought back."))) {
        return
    }

    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const { data } = await axios.delete(
            route("grp.org.chat.agents.messages.redact_attachment", [organisation, props.session.ulid, id]),
            { withCredentials: true }
        )

        const updated = data?.data
        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(id))
        if (msg && updated) {
            Object.assign(msg, updated)
        }
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to remove file"), "error")
    }
}

const loadingPendingAttachmentIds = new Set<number>()

const handleLoadPendingAttachments = async ({ id }: { id: number }) => {
    if (!props.session?.ulid || loadingPendingAttachmentIds.has(id)) return

    loadingPendingAttachmentIds.add(id)

    try {
        const organisation = (route().params as Record<string, any>)?.organisation ?? "aw"
        const { data } = await axios.post(
            route("grp.org.chat.agents.messages.pending_attachments", [organisation, props.session.ulid, id]),
            {},
            { withCredentials: true }
        )

        const updated = data?.data
        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(id))
        if (msg && updated) {
            Object.assign(msg, updated)
        }
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("Failed to get the files from Gmail"), "error")
    } finally {
        loadingPendingAttachmentIds.delete(id)
    }
}

const messageEditor = ref<InstanceType<typeof ChatMessageEditor> | null>(null)
const insertSavedReply = (body: string) => messageEditor.value?.insertMarkup(body)
const messagesContainer = ref<HTMLDivElement>()

const { jumpToMessage } = useJumpToMessage(messagesContainer)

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

// file upload
const imageInput = ref<HTMLInputElement>()
const fileInput = ref<HTMLInputElement>()

const IMAGE_TYPES = [
    "image/webp",
    "image/jpeg",
    "image/jpg",
    "image/png",
    "image/avif",
]

const FILE_EXTENSIONS = ["pdf", "doc", "docx", "xls", "xlsx", "csv", "txt", "pptx", "zip", "mp4", "mov"]

const isSupportedFile = (file: File) => FILE_EXTENSIONS.includes(file.name.split(".").pop()?.toLowerCase() ?? "")

const MAX_SIZE = 100 * 1024 * 1024

const isMenuOpen = ref(false)
const isLoadingMore = ref(false)
const canLoadMore = ref(false)
const nextCursor = ref<string | null>(null)

const chatSession = computed(() => props.session)

const { customerPresence, onPresence: onPresenceEvent, onCustomerMessage: onCustomerPresenceMessage } = useChatCustomerPresence(chatSession)
const { waitingIn, setWaiting, onCustomerMessage: onCustomerWaitMessage } = useChatWaitingForCustomer(chatSession, () =>
    chatSession.value?.ulid ? route("grp.org.chat.agents.sessions.wait_for_customer", [(route().params as Record<string, any>)?.organisation ?? "aw", chatSession.value.ulid]) : null
)
const onWaitPicked = (event: Event) => {
    const select = event.target as HTMLSelectElement
    const hours = Number(select.value)
    select.value = ""
    if (hours) setWaiting(hours)
}
const isTrashed = computed(() => !!(chatSession.value as any)?.is_trashed)
const isClosed = computed(() => chatSession.value?.status === "closed")
const isWaiting = computed(() => chatSession.value?.status === "waiting")
const menuRef = ref<HTMLElement | null>(null)

const isTyping = ref(false)
let typingTimeout: ReturnType<typeof setTimeout> | null = null
const remoteTypingUser = ref<string | null>(null)
let remoteTypingTimeout: ReturnType<typeof setTimeout> | null = null
const typingUser = ref<string | null>(null)

const { languages, fetchLanguages, getLanguageIdByCode } = useChatLanguages(baseUrl)

const MAX_ATTACHMENTS = 30

interface SelectedAttachment {
    file: File
    previewUrl: string | null
    isImage: boolean
    pictureId?: string
}

const selectedFiles = ref<SelectedAttachment[]>([])
useComposerAttachmentDraft("chat-selectedFiles", () => props.session?.ulid, selectedFiles, () => [])
const isEmailNotif = ref(false)
useComposerAttachmentDraft("chat-isEmailNotif", () => props.session?.ulid, isEmailNotif, () => false)

const composerError = ref<string | null>(null)

// Errors and outcomes of the header actions, shown under the header instead of a toast.
const actionNotice = ref<{ text: string, tone: "error" | "success" | "warning" } | null>(null)
let actionNoticeTimer: ReturnType<typeof setTimeout> | null = null
const showNotice = (text: string | null | undefined, tone: "error" | "success" | "warning") => {
    if (actionNoticeTimer) clearTimeout(actionNoticeTimer)
    actionNotice.value = text ? { text, tone } : null
    if (text && tone === "success") {
        actionNoticeTimer = setTimeout(() => (actionNotice.value = null), 5000)
    }
}

const isFilesDialogOpen = ref(false)

// A deleted picture is set aside rather than thrown away: Redo puts it back in the text, and it
// must come back with its file, not as a broken image with nothing behind it.
const setAsidePictures = new Map<string, SelectedAttachment>()

// A reload (a new version of Aiku) brings the text of the draft back from the browser's storage, and
// the pictures and files back from its file store (HELP-4470). One the browser could not keep is
// taken out of the text and the agent is told, rather than the mail going without it (INI-144).
const dropLostPictures = (): boolean => {
    const present = selectedFiles.value.map((attachment) => attachment.pictureId).filter(Boolean) as string[]
    const lost = pictureTokenIds(newMessage.value).filter((pictureId) => !present.includes(pictureId))

    if (!lost.length) return false

    newMessage.value = stripPictureTokens(newMessage.value, present)
    composerError.value = ctransChoice(
        "A picture pasted into this reply was lost when the page reloaded. Paste it again, then send.|:count pictures pasted into this reply were lost when the page reloaded. Paste them again, then send.",
        lost.length
    )

    return true
}

let storedFilesSession: string | null = null
let storedFiles: File[] = []

// Files already in the list when the chat opened came back from this page's own memory (a switch
// between chats), the same set the store holds. A picture pasted while the store was being read
// joins the stored ones.
const restoreStoredFiles = async (sessionUlid: string) => {
    const isFromMemory = selectedFiles.value.length > 0
    const stored = await readComposerFiles(sessionUlid)

    if (props.session?.ulid !== sessionUlid) return false

    const present = selectedFiles.value.map((attachment) => attachment.pictureId).filter(Boolean)
    const restored = isFromMemory ? [] : stored.filter((attachment) =>
        attachment.file instanceof Blob && !(attachment.pictureId && present.includes(attachment.pictureId)))

    if (restored.length) {
        selectedFiles.value = [
            ...restored.map((attachment) => ({
                ...attachment,
                previewUrl: attachment.isImage ? URL.createObjectURL(attachment.file) : null,
            })),
            ...selectedFiles.value,
        ]
        messageEditor.value?.refresh()
    }

    return true
}

watch(() => props.session?.ulid, async (sessionUlid) => {
    storedFilesSession = null
    storedFiles = []
    setAsidePictures.clear()
    composerError.value = null
    actionNotice.value = null

    if (sessionUlid && !(await restoreStoredFiles(sessionUlid))) return

    storedFilesSession = sessionUlid ?? null
    dropLostPictures()
}, { immediate: true })

// Typing hands this list over anew on every key; only a change in the files themselves is written.
watch(selectedFiles, (attachments) => {
    if (!storedFilesSession || storedFilesSession !== props.session?.ulid) return

    const files = attachments.map((attachment) => attachment.file)
    if (files.length === storedFiles.length && files.every((file, index) => file === storedFiles[index])) return

    storedFiles = files
    writeComposerFiles(storedFilesSession, attachments)
}, { deep: true })

const isEmailChat = computed(() => (props.session as any)?.channel === "email")

const readComposerExpanded = () => {
    try {
        return localStorage.getItem("chat-email-composer-expanded") === "1"
    } catch {
        return false
    }
}

const isComposerExpanded = ref(readComposerExpanded())

const COMPOSER_HEIGHT_KEY = "chat-email-composer-height"
const COMPOSER_MIN_HEIGHT = 80

const readComposerHeight = (): number | null => {
    try {
        const stored = Number(localStorage.getItem(COMPOSER_HEIGHT_KEY))

        return stored >= COMPOSER_MIN_HEIGHT ? stored : null
    } catch {
        return null
    }
}

const composerHeight = ref<number | null>(readComposerHeight())

const storeComposerHeight = () => {
    try {
        if (composerHeight.value) {
            localStorage.setItem(COMPOSER_HEIGHT_KEY, String(composerHeight.value))
        } else {
            localStorage.removeItem(COMPOSER_HEIGHT_KEY)
        }
    } catch {
        // The height still holds for this visit.
    }
}

const startComposerResize = (event: PointerEvent) => {
    const editorArea = (messageEditor.value as any)?.$el?.querySelector(".ProseMirror") as HTMLElement | null
    const startHeight = editorArea?.offsetHeight ?? COMPOSER_MIN_HEIGHT
    const startY = event.clientY

    followPointer(event, (move) => {
        composerHeight.value = Math.round(Math.min(window.innerHeight * 0.7, Math.max(COMPOSER_MIN_HEIGHT, startHeight + startY - move.clientY)))
    }, storeComposerHeight)
}

const resetComposerHeight = () => {
    composerHeight.value = null
    storeComposerHeight()
}

const toggleComposerExpanded = () => {
    resetComposerHeight()
    isComposerExpanded.value = !isComposerExpanded.value

    try {
        localStorage.setItem("chat-email-composer-expanded", isComposerExpanded.value ? "1" : "0")
    } catch {
        // A browser that refuses storage still gets the bigger box for this visit.
    }

    messageEditor.value?.focus()
}

const aiDraftBox = ref<InstanceType<typeof ChatAiDraftBox> | null>(null)
const aiDraftText = ref<string | null>(null)
let aiDraftId: number | null = null
let latestAiDraftId: number | null = null
const heldAiDraft = ref<{ text: string, draftId?: number, translated?: { mine: string, theirs: string } | null } | null>(null)
// HELP-4534: the reply box holds Aiku's draft translated into the agent's language; the server
// sends Aiku's original when it goes out unchanged, and translates it back when it was changed.
const aiDraftTranslationOf = ref<number | null>(null)

const { colleagueDraft, isLoaded: isReplyDraftLoaded, saveFailed: replyDraftSaveFailed, carriedOnBy, takeOverColleagueDraft, refreshColleagueDraft } = useChatReplyDraft(
    () => props.session?.ulid,
    newMessage,
    () => aiDraftText.value !== null && newMessage.value === aiDraftText.value,
)

watch(() => props.session?.ulid, () => {
    aiDraftText.value = null
    heldAiDraft.value = null
    latestAiDraftId = null
    aiDraftTranslationOf.value = null
})

// ponytail: one storage key per draft an agent emptied out of the box, never pruned; a few bytes each, sweep them if it ever matters
const clearedKey = (draftId: number) => `chat-ai-draft-cleared:${draftId}`
const wasCleared = (draftId: number) => {
    try {
        return localStorage.getItem(clearedKey(draftId)) !== null
    } catch {
        return false
    }
}
const markCleared = (draftId: number) => {
    try {
        localStorage.setItem(clearedKey(draftId), "1")
    } catch {
        return
    }
}

// A reply (email or website chat) starts from Aiku's draft, unless the agent has begun one of their own or
// already cleared this draft out of the box. A newer draft replaces an older one left untouched.
const offerAiDraft = (text: string, draftId?: number, translated: { mine: string, theirs: string } | null = null) => {
    if (draftId) latestAiDraftId = draftId
    // The agent's own saved reply, or a colleague's, comes before Aiku's draft (HELP-4523).
    if (!isReplyDraftLoaded.value || colleagueDraft.value) {
        heldAiDraft.value = { text, draftId, translated }
        return
    }

    const isUntouchedDraft = aiDraftText.value !== null && newMessage.value === aiDraftText.value
    const isFree = !newMessage.value.trim() && !(draftId && wasCleared(draftId))

    if (newMessage.value !== text && !isUntouchedDraft && !isFree) {
        if (draftId !== aiDraftId) aiDraftText.value = null
        return
    }

    aiDraftId = draftId ?? null
    newMessage.value = text
    aiDraftText.value = text
    aiDraftTranslationOf.value = translated && draftId ? draftId : null
}

watch(isReplyDraftLoaded, (loaded) => {
    if (!loaded || colleagueDraft.value || !heldAiDraft.value) return
    const { text, draftId, translated } = heldAiDraft.value
    heldAiDraft.value = null
    offerAiDraft(text, draftId, translated)
})

const startFromAiDraftInstead = () => {
    const held = heldAiDraft.value
    colleagueDraft.value = null
    heldAiDraft.value = null
    if (held) offerAiDraft(held.text, held.draftId, held.translated)
}

const replyDraftError = ref<string | null>(null)
const continueColleagueDraft = async () => {
    replyDraftError.value = null
    aiDraftText.value = null
    aiDraftTranslationOf.value = null
    heldAiDraft.value = null
    try {
        await takeOverColleagueDraft()
        messageEditor.value?.focus()
    } catch (error: any) {
        replyDraftError.value = error?.response?.status === 404
            ? ctrans("This draft was sent or carried on by someone else.")
            : ctrans("The draft could not be opened. Reload the conversation and try again.")
    }
}

const clearAiDraft = () => {
    if (aiDraftText.value !== null && newMessage.value === aiDraftText.value) {
        newMessage.value = ""
        aiDraftTranslationOf.value = null
    }
    aiDraftText.value = null
}

const putAiDraftBack = () => {
    const draftId = aiDraftBox.value?.draft?.id
    try {
        if (draftId) localStorage.removeItem(clearedKey(draftId))
    } finally {
        aiDraftBox.value?.offerToEditor()
    }
}

const askAuraOpen = ref(false)
const onAuraRedrafted = (text: string, draftId: number | null) => {
    if (draftId === null) {
        newMessage.value = text
        return
    }
    aiDraftBox.value?.replaceText(draftId, text)
    newMessage.value = ""
    aiDraftText.value = null
    putAiDraftBack()
}

const AURA_COLLAPSED_KEY = "chat-aura-collapsed"
const auraCollapsed = ref((() => {
    try {
        return localStorage.getItem(AURA_COLLAPSED_KEY) === "1"
    } catch {
        return false
    }
})())
const setAuraCollapsed = (collapsed: boolean) => {
    auraCollapsed.value = collapsed
    try {
        localStorage.setItem(AURA_COLLAPSED_KEY, collapsed ? "1" : "0")
    } catch {
        return
    }
}

const lockedEditorHeight = ref<number | null>(null)
watch(() => props.session?.ulid, () => (lockedEditorHeight.value = null))

const confirmingAuraSwap = ref(false)
let confirmingAuraSwapTimer: ReturnType<typeof setTimeout> | null = null
const useAuraDraft = () => {
    if (newMessage.value.trim() && !confirmingAuraSwap.value) {
        confirmingAuraSwap.value = true
        if (confirmingAuraSwapTimer) clearTimeout(confirmingAuraSwapTimer)
        confirmingAuraSwapTimer = setTimeout(() => (confirmingAuraSwap.value = false), 5000)
        return
    }
    confirmingAuraSwap.value = false
    newMessage.value = ""
    aiDraftText.value = null
    putAiDraftBack()
}

const clearReplyBox = () => {
    const editorElement = (messageEditor.value as any)?.$el as HTMLElement | undefined
    if (editorElement) lockedEditorHeight.value = editorElement.offsetHeight
    newMessage.value = ""
    onEditorInput("")
}

const aiDraftInEditor = computed(() => aiDraftText.value !== null && !!newMessage.value.trim())
const aiDraftEdited = computed(() => aiDraftInEditor.value && newMessage.value !== aiDraftText.value)
const showAuraRow = computed(() => aiDraftInEditor.value || isEmailChat.value || !!aiDraftBox.value?.draft?.text)

const wordsOf = (text: string) => new Set(text.replace(/<[^>]+>/g, " ").toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean))
const auraShare = computed(() => {
    if (aiDraftText.value === null || !newMessage.value.trim()) return 0
    const draftWords = wordsOf(aiDraftText.value)
    const replyWords = wordsOf(newMessage.value)
    return draftWords.size ? [...draftWords].filter((word) => replyWords.has(word)).length / draftWords.size : 0
})
const auraColour = computed(() => `color-mix(in srgb, #db2777 ${Math.round(auraShare.value * 100)}%, var(--app-accent))`)
const sendButtonStyle = computed(() => auraShare.value
    ? {
        backgroundColor: `${auraColour.value} !important`,
        borderColor: "transparent",
        color: `${auraShare.value >= 0.5 ? "#ffffff" : "var(--app-accent-text)"} !important`,
    }
    : null)

watch(newMessage, (value) => {
    if (aiDraftText.value !== null && value.trim() && value !== aiDraftText.value) aiDraftBox.value?.take()
})

const pictureSource = (pictureId: string) =>
    selectedFiles.value.find((attachment) => attachment.pictureId === pictureId)?.previewUrl ?? undefined

const customerLanguage = computed<{ code: string, name: string } | null>(() =>
    (props.session as any)?.channel === "whatsapp" ? null : (props.session as any)?.customer_language ?? null
)

const emailRecipient = computed(() => chatEmailRecipient((props.session as any)?.metadata).address)

const emailRecipientLabel = computed(() => isEmailChat.value ? chatEmailRecipientLabel((props.session as any)?.metadata) : "")

const emailSubject = computed(() => isEmailChat.value ? String((props.session as any)?.metadata?.email_subject ?? "").trim() : "")
const replySubject = computed(() => emailSubject.value ? `Re: ${emailSubject.value.replace(/^(re|fw|fwd|aw|odp|sv)\s*:\s*/i, "")}` : "")

// As in Gmail: the newest mail is open, and so is everything the customer sent since we last answered.
const openMailIds = computed(() => {
    const mails = messagesLocal.value.filter((message) => message.sender_type !== "system" || message.metadata?.gmail_message_id)
    const lastAgentIndex = mails.map((message) => message.sender_type === "user" || message.sender_type === "guest").lastIndexOf(false)

    return new Set([...mails.slice(lastAgentIndex + 1), mails[mails.length - 1]].filter(Boolean).map((message) => message.id))
})

const isFromCustomer = (message: { sender_type?: string }) => message.sender_type === "user" || message.sender_type === "guest"

const customerWaitingSince = computed(() => {
    const messages = messagesLocal.value
    let firstAfterOurReply = messages.length
    while (firstAfterOurReply > 0 && messages[firstAfterOurReply - 1].sender_type !== "agent") firstAfterOurReply--
    const waitingFrom = messages.slice(firstAfterOurReply).find(isFromCustomer)
    return waitingFrom ? new Date(waitingFrom.created_at).getTime() : null
})
const customerLink = computed(() => {
    const webUser = (props.session as any)?.web_user
    if (!webUser?.slug || !webUser.shop_slug || !webUser.organisation_slug) return null
    return {
        url: route("grp.org.shops.show.crm.customers.show", [webUser.organisation_slug, webUser.shop_slug, webUser.slug]),
        name: (props.session as any)?.contact_name || webUser.email || webUser.slug,
    }
})
const signalTone: Record<string, string> = {
    red: "bg-red-50 text-red-700 ring-red-200",
    amber: "bg-amber-50 text-amber-700 ring-amber-200",
    green: "bg-green-50 text-green-700 ring-green-200",
    gray: "bg-gray-100 text-gray-600 ring-gray-200",
}
const customerSignals = computed<{ key: string, label: string, tone: string }[]>(() => (props.session as any)?.customer_signals ?? [])
const moodSignal = computed<{ key: string, label: string, tone: string, rank: number } | null>(() => {
    const mood = (aiDraftBox.value as any)?.draft?.mood
    if (!mood || (mood.value === "neutral" && !mood.usual)) return null
    const usual = mood.usual ? (mood.usual.same ? ctrans("always like this") : ctrans("usually :mood", { mood: mood.usual.label.toLowerCase() })) : null
    const severe = ["angry", "may_leave_us", "our_big_mistake"].includes(mood.value)
    return { key: "mood", label: usual ? `${mood.label} · ${usual}` : mood.label, tone: mood.tone, rank: severe ? 1 : mood.value === "upset" ? 2 : 4 }
})
const rankedSignals = computed(() => {
    const ranks: Record<string, number> = { complaints: 0, emails_today: 2, first_order: 3, top_customer: 5, long_standing: 5 }
    return [...customerSignals.value.map((signal) => ({ ...signal, rank: ranks[signal.key] ?? 6 })), ...(moodSignal.value ? [moodSignal.value] : [])]
        .sort((a, b) => a.rank - b.rank)
})
const shownSignals = computed(() => rankedSignals.value.slice(0, 2))
const hiddenSignals = computed(() => rankedSignals.value.slice(2))
const customerWaitingHours = computed(() => customerWaitingSince.value ? (Date.now() - customerWaitingSince.value) / 3600000 : 0)

const mailFoldAll = ref<{ open: boolean, at: number } | null>(null)
const foldAllMails = (open: boolean) => {
    mailFoldAll.value = { open, at: Date.now() }
}

const unansweredMessageId = computed(() =>
    messagesLocal.value.find((message) => isFromCustomer(message) && openMailIds.value.has(message.id))?.id
        ?? messagesLocal.value.findLast(isFromCustomer)?.id
)

const emailCopyCandidates = computed<{ address: string; name: string | null }[]>(() => {
    if (!isEmailChat.value) return []

    return Object.values((props.session as any)?.metadata?.email_participants ?? {})
        .filter((person: any) => person?.address && person.address.toLowerCase() !== emailRecipient.value) as any
})

const emailCopyExcluded = ref<string[]>([])

watch(() => (props.session as any)?.ulid, () => {
    emailCopyExcluded.value = []
})

const toggleEmailCopy = (address: string) => {
    const key = address.toLowerCase()

    emailCopyExcluded.value = emailCopyExcluded.value.includes(key)
        ? emailCopyExcluded.value.filter((excluded) => excluded !== key)
        : [...emailCopyExcluded.value, key]
}

// Only worth offering where there is somebody to email and something to say: an email
// conversation is already an email, and a stranger who left no address cannot be written to.
const canEmailNotify = computed(() => {
    if (props.readOnly || isClosed.value || isTrashed.value || !isMyChat.value) return false
    if ((props.session as any)?.channel === "email") return false

    const session = props.session as any

    return !!session?.web_user?.customer_id
        || !!session?.guest_profile?.email
        || !!session?.metadata?.email
})

const { rejectionFor } = useUploadLimits()

// A picture deleted from the text no longer goes, so it no longer holds one of the places.
// Only the agent's own typing says a picture was deleted. Text replaced any other way (a draft
// taken, a reload) leaves the file here, and it goes with the mail as an attachment.
const dropDeletedPictures = (text: string) => {
    selectedFiles.value = selectedFiles.value.filter((attachment) => {
        const isDeleted = !!attachment.pictureId && !text.includes(pictureToken(attachment.pictureId))

        if (isDeleted) setAsidePictures.set(attachment.pictureId!, attachment)

        return !isDeleted
    })

    pictureTokenIds(text).forEach((pictureId) => {
        const restored = setAsidePictures.get(pictureId)

        if (restored) {
            setAsidePictures.delete(pictureId)
            selectedFiles.value.push(restored)
        }
    })
}

// A pasted picture shows inside the text; one whose place in the text is gone shows with the
// attachments, so nothing that will be sent is out of sight.
const isInlinePicture = (attachment: SelectedAttachment) =>
    !!attachment.pictureId && newMessage.value.includes(pictureToken(attachment.pictureId))

const onEditorInput = (text: string) => {
    if (!text.trim() && aiDraftText.value !== null && aiDraftId) {
        markCleared(aiDraftId)
        aiDraftText.value = null
    }
    if (!text.trim()) aiDraftTranslationOf.value = null
    dropDeletedPictures(text)
    handleTyping()

    if (text.trim()) {
        noteChatDrafting(presenceShopId.value, chatSession.value?.ulid)
    } else {
        announceViewing()
    }
}

const addAttachment = (file: File, isImage: boolean, pictureId?: string): SelectedAttachment | null => {

    if (selectedFiles.value.length >= MAX_ATTACHMENTS) {
        composerError.value = ctrans("Maximum :count attachments", { count: MAX_ATTACHMENTS })
        return null
    }

    if (isImage && !IMAGE_TYPES.includes(file.type)) {
        composerError.value = ctrans("Image format not supported")
        return null
    }

    if (!isImage && !isSupportedFile(file)) {
        composerError.value = ctrans("File format not supported")
        return null
    }

    // The server's own limit as well as ours, and the batch as well as the file: a batch that is
    // refused whole takes the files that were fine down with the one that was not, which is the
    // opposite of what dropping several at once should do.
    const rejection = rejectionFor(file, selectedFiles.value.map((a) => a.file), MAX_SIZE)

    if (rejection) {
        composerError.value = `${file.name} - ${rejection}`

        return null
    }

    const attachment = {
        file,
        isImage,
        pictureId,
        previewUrl: isImage ? URL.createObjectURL(file) : null,
    }

    selectedFiles.value.push(attachment)

    return attachment
}

// An email reply keeps a pasted picture where it was pasted, as Gmail does; the file rides along
// with the attachments and is dropped at send if the picture was deleted from the text.
const pastePicture = (file: File) => {
    const attachment = addAttachment(file, true, crypto.randomUUID())

    if (attachment?.previewUrl && attachment.pictureId) {
        messageEditor.value?.insertPicture(attachment.previewUrl, attachment.pictureId)
    }
}

const handleImageSelect = (e: Event) => {
    const files = (e.target as HTMLInputElement)?.files
    Array.from(files ?? []).forEach((file) => addAttachment(file, true))
    if (imageInput.value) imageInput.value.value = ""
}

const selectImage = (file: File) => addAttachment(file, true)

const handleDocSelect = (e: Event) => {
    const files = (e.target as HTMLInputElement)?.files
    Array.from(files ?? []).forEach((file) => addAttachment(file, false))
    if (fileInput.value) fileInput.value.value = ""
}

const selectDoc = (file: File) => addAttachment(file, false)

const PICTURE_NOT_TAKEN = () => ctrans("The picture could not be taken from there. Save it, then attach it with the paperclip or drag the file in.")

const addPicture = (file: File) => isEmailChat.value ? pastePicture(file) : selectImage(file)

const onPasteAttachment = (event: ClipboardEvent) => {
    const clipboard = event.clipboardData

    // Text with pictures in it (from an email, Word, a web page) is pasted as text by the editor,
    // which keeps only pictures of its own: the pictures come in as files after the text, or the
    // agent is told they did not (INI-144).
    if (clipboard?.types.includes("text/html") && clipboard.types.includes("text/plain")) {
        if (/<img\b/i.test(clipboard.getData("text/html"))) {
            const pictures = Array.from(clipboard.files ?? []).filter((file) => file.type.startsWith("image/"))

            if (pictures.length) {
                nextTick(() => pictures.forEach(addPicture))
            } else {
                composerError.value = PICTURE_NOT_TAKEN()
            }
        }

        return
    }
    const file = clipboard?.files?.[0]
        ?? Array.from(clipboard?.items ?? []).find((item) => item.kind === "file")?.getAsFile()
        ?? null
    if (!file) return

    event.preventDefault()
    if (file.type.startsWith("image/") && isEmailChat.value) {
        pastePicture(file)
    } else if (file.type.startsWith("image/")) {
        selectImage(file)
    } else {
        selectDoc(file)
    }
}

// Dropping a file on the conversation is the paperclip by another route: the same formats, the
// same ten-file limit, the same preview strip, and nothing leaves the browser until Send.
const isDraggingFile = ref(false)
let dragDepth = 0

const canAttach = computed(
    () => !props.readOnly && !isTrashed.value && !isClosed.value && isMyChat.value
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

    Array.from(event.dataTransfer?.files ?? []).forEach((file) =>
        !file.type.startsWith("image/") ? selectDoc(file) : isEmailChat.value ? pastePicture(file) : selectImage(file)
    )
}

const removeAttachment = (index: number) => {
    const removed = selectedFiles.value[index]
    if (removed?.previewUrl) URL.revokeObjectURL(removed.previewUrl)
    selectedFiles.value.splice(index, 1)
}

// A sent picture keeps its preview: the bubble shows it until the server's copy arrives, and a
// failed send is sent again from it.
const removeFile = (revoke = true) => {
    if (revoke) {
        selectedFiles.value.forEach((attachment) => {
            if (attachment.previewUrl) URL.revokeObjectURL(attachment.previewUrl)
        })
    }
    selectedFiles.value = []
    isEmailNotif.value = false

    if (imageInput.value) imageInput.value.value = ""
    if (fileInput.value) fileInput.value.value = ""
}

const scrollBottom = () =>
    nextTick(() => {
        if (messagesContainer.value) {
            messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight
        }
    })

const followDraft = () => {
    const container = messagesContainer.value
    if (container && container.scrollHeight - container.scrollTop - container.clientHeight < 80) scrollBottom()
}

const sendMessage = async () => {
    lockedEditorHeight.value = null
    if (storedFilesSession !== (props.session?.ulid ?? null) || dropLostPictures()) return

    // Every file still here goes: the agent removes a picture by deleting it from the text, which
    // takes it off this list there and then. One whose place in the text went some other way is
    // attached to the mail instead of being left behind (INI-144).
    const attachments = [...selectedFiles.value]
    const hasText = !!newMessage.value.trim()
    const hasFiles = attachments.length > 0

    if (!hasText && !hasFiles) return

    if (/\[\[[^\]]*\]\]/.test(newMessage.value)) {
        composerError.value = ctrans("Fill in or delete the parts marked [[ ]] before sending.")
        return
    }

    sendTypingStatus(false)
    announceViewing()
    isTyping.value = false

    const tempId = `tmp-${Date.now()}`

    const allImages = hasFiles && attachments.every((a) => a.isImage)
    const messageType = hasFiles ? (allImages ? "image" : "file") : "text"

    const optimisticMessage: LocalChatMessage = {
        id: tempId as any,
        _tempId: tempId,
        message_text: newMessage.value ?? "",
        media_url:
            messageType === "image" ? attachments[0]?.previewUrl : null,
        sender_type: "agent",
        message_type: messageType,
        created_at: new Date().toISOString(),
        _status: "sending",
    }

    messagesLocal.value.push(optimisticMessage)
    scrollBottom()

    const text = newMessage.value
    const sessionUlid = props.session?.ulid
    const draftTranslationOf = aiDraftTranslationOf.value
    if (latestAiDraftId) markCleared(latestAiDraftId)
    aiDraftText.value = null
    aiDraftTranslationOf.value = null
    newMessage.value = ""
    typingUser.value = null

    // The request itself is made by whoever owns this thread, so the bubble can only be told how
    // it went by being handed a way to say so. Wrapping the emit in a try/catch caught nothing:
    // emit returns before the upload has begun, and a refused upload left the bubble saying
    // "sending" for the rest of the day.
    const markFailed = (message: string) => {
        const failed = messagesLocal.value.find((m) => m._tempId === tempId)

        if (failed) {
            failed._status = "failed"
            failed._error = message
        }
    }

    const payload = {
        text: text,
        files: attachments.map((a) => a.file),
        content_ids: attachments.map((a) => a.pictureId && text.includes(pictureToken(a.pictureId)) ? a.pictureId : ""),
        message_type: messageType,
        tempId,
        is_email_notif: isEmailNotif.value,
        email_cc_excluded: emailCopyExcluded.value,
        ai_draft_translation_of: draftTranslationOf,
        onFailed: markFailed,
    }

    optimisticMessage._payload = payload
    composerError.value = null
    emit("send-message", payload)

    removeFile(false)
    setAsidePictures.clear()
}

// Gmail refused it every time it was tried; the agent sends it again from the conversation.
const resendEmail = async (payload: { id: number }) => {
    if (!props.session?.ulid) return

    try {
        await axios.post(
            route("grp.org.chat.agents.messages.resend_email", [currentOrganisation.value, props.session.ulid, payload.id]),
            {},
            { withCredentials: true }
        )
        const message = messagesLocal.value.find((m) => m.id === payload.id)
        if (message?.metadata) {
            message.metadata = { ...message.metadata, email_send_failed: undefined, email_resent_at: new Date().toISOString() }
        }
    } catch (e: any) {
        showNotice(e?.response?.data?.message ?? ctrans("The email could not be sent again"), "error")
    }
}

// The same words and the same files again: resending only the text sent a picture message
// without its picture.
const resendMessage = (msg: LocalChatMessage) => {
    if (msg._status !== "failed" || !msg._payload) return

    msg._status = "sending"
    msg._error = undefined
    emit("send-message", msg._payload)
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
    const params: GetMessagesParams = {
        limit: loadMore && nextCursor.value ? 50 : 10,
        request_from: "agent",
    }

    if (loadMore && nextCursor.value) {
        params.cursor = nextCursor.value
    }

    if (selectedLanguageId.value) {
        params.translation_language_id = selectedLanguageId.value
    }

    const { data } = await axios.get(
        `${baseUrl}/app/api/chats/sessions/${chatSession.value.ulid}/messages`,
        { params }
    )

    const messages = data?.data?.messages ?? data?.messages ?? []
    const events = data?.data?.events ?? []

    if (!loadMore) {
        auraNotesAll.value = data?.data?.aura_notes ?? []
        messagesLocal.value = messages.map((m: ChatMessage) => ({
            ...m,
            _status: "sent",
        }))
        eventsLocal.value = events
    } else {
        messagesLocal.value.unshift(
            ...messages.map((m: ChatMessage) => ({ ...m, _status: "sent" }))
        )
        const known = new Set(eventsLocal.value.map((e: any) => e.id))
        eventsLocal.value = [...events.filter((e: any) => !known.has(e.id)), ...eventsLocal.value]
    }

    const page = data?.data?.pagination ?? data?.pagination
    canLoadMore.value = !!page?.has_more
    nextCursor.value = page?.next_cursor ?? null

    isLoadingMore.value = false
    if (!loadMore) {
        scrollBottom()
    }
}

type TimelineEntry =
    | { kind: "message"; at: number; key: string; message: LocalChatMessage }
    | { kind: "event"; at: number; key: string; event: any }

// Messages and status events share one chronological stream so the agent can see what
// happened to the conversation exactly where it happened.
const firstTimelineDate = computed(() => Object.keys(groupedTimeline.value)[0])
const firstMessageId = computed(() => messagesLocal.value[0]?.id)
const replySlotId = `reply-slot-${instance?.uid ?? 0}`
const replySlot = ref<HTMLElement | null>(null)
const isReplySlotVisible = ref(true)
let replySlotObserver: IntersectionObserver | null = null
watch([replySlot, messagesContainer], ([slot, container]) => {
    replySlotObserver?.disconnect()
    replySlotObserver = null
    if (!slot || !container) {
        isReplySlotVisible.value = true
        return
    }
    replySlotObserver = new IntersectionObserver(([entry]) => {
        isReplySlotVisible.value = entry.isIntersecting
    }, { root: container, threshold: 0.05 })
    replySlotObserver.observe(slot)
})
onUnmounted(() => replySlotObserver?.disconnect())
const goToReply = async () => {
    messageEditor.value?.editor?.commands?.focus?.("end", { scrollIntoView: false })
    await scrollBottom()
}
const translatesFor = (message: any) => chatAutoTranslate.value && !!message.original?.language_code && !readsLanguage(message.original.language_code)
const bareSubject = (subject: string) => subject.replace(/^((re|fw|fwd|aw|odp|sv)\s*:\s*)+/i, "").trim().toLowerCase()
const mailSubjects = computed(() => {
    const shown = new Map<number, string>()
    let previous: string | null = null
    messagesLocal.value.forEach((message: any) => {
        if (message.sender_type === "system") return
        const subject = (message.metadata?.email_subject || "").trim()
        const bare = bareSubject(subject)
        if (message.id === firstMessageId.value) {
            shown.set(message.id, emailSubject.value || subject)
        } else if (bare && previous !== null && bare !== previous) {
            shown.set(message.id, subject)
        }
        if (bare) previous = bare
    })
    return shown
})
const lastMailId = computed(() => messagesLocal.value.findLast((message) => message.sender_type !== "system")?.id)
const openAutoReplyIds = reactive(new Set<number>())
const isFoldedAutoReply = (message: any) => isEmailChat.value && message.sender_type === "system" && !!message.metadata?.gmail_message_id && !openAutoReplyIds.has(message.id)

const lastMessageAt = computed(() => {
    const last = messagesLocal.value[messagesLocal.value.length - 1]
    return last ? +new Date(last.created_at) : 0
})
const auraNoteBeside = computed(() => {
    if (!isEmailChat.value || props.readOnly || isTrashed.value || isClosed.value || aiDraftBox.value?.draft) return null
    const note = eventsLocal.value.findLast((event: any) => event.event_type === "internal_note")
    const lastMessage = messagesLocal.value[messagesLocal.value.length - 1]
    return note && (!lastMessage || +new Date(note.created_at) >= +new Date(lastMessage.created_at)) ? note : null
})

const auraOldNote = computed(() => {
    if (!isEmailChat.value || props.readOnly || isTrashed.value || isClosed.value || aiDraftBox.value?.draft || auraNoteBeside.value || auraFollowUpNote.value) return null
    return eventsLocal.value.findLast((event: any) => event.event_type === "internal_note") ?? null
})

const auraNotes = computed(() => {
    const byId = new Map<number, any>(auraNotesAll.value.map((note: any) => [note.id, note]))
    eventsLocal.value.filter((event: any) => event.event_type === "internal_note").forEach((note: any) => byId.set(note.id, note))
    return [...byId.values()].sort((a, b) => +new Date(a.created_at) - +new Date(b.created_at)).slice(-10)
})
const pickedAuraNoteId = ref<number | null>(null)
watch(() => props.session?.ulid, () => (pickedAuraNoteId.value = null))
const pickedAuraNote = computed(() => auraNotes.value.find((note: any) => note.id === pickedAuraNoteId.value) ?? null)
const noteAge = (note: any) => formatChatAge(+new Date(note.created_at))

const auraFollowUpNote = computed(() => {
    if (!isEmailChat.value || props.readOnly || isTrashed.value || isClosed.value) return null
    return eventsLocal.value.findLast((event: any) => event.event_type === "internal_note" && event.note_follow_up) ?? null
})

// ponytail: temporary Aura button tracking (INI-524), remove with the aura_button_usage table once decided
const recordAuraClick = (event: MouseEvent) => {
    const target = (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-aura]")
    const shopId = (props.session as any)?.shop?.id ?? (props.session as any)?.shop_id
    if (!target || !shopId) return
    const button = target.dataset.aura === "old_note" && target.closest("[data-aura-box]") ? "old_note_beside" : target.dataset.aura
    axios.post(route("grp.models.chat.aura-button-click"), { button, shop_id: shopId }).catch(() => {})
}

const closingToAnswerIn = ref(false)
const closeAndAnswerIn = async (target: { url: string }) => {
    if (!props.session || closingToAnswerIn.value) return
    closingToAnswerIn.value = true
    try {
        await axios.patch(route("grp.org.chat.agents.sessions.close", [(props.session as any).organisation.id, props.session.ulid]))
        emit("close-session")
        router.visit(target.url)
    } catch (error: any) {
        composerError.value = error?.response?.data?.message ?? ctrans("The chat could not be closed.")
    } finally {
        closingToAnswerIn.value = false
    }
}

const groupedTimeline = computed(() => {
    const entries: TimelineEntry[] = [
        ...messagesLocal.value.map((message) => ({
            kind: "message" as const,
            at: +new Date(message.created_at),
            key: `m-${message.id}`,
            message,
        })),
        ...eventsLocal.value.filter((event: any) => event.id !== auraNoteBeside.value?.id && event.id !== auraFollowUpNote.value?.id).map((event: any) => ({
            kind: "event" as const,
            at: +new Date(event.created_at),
            key: `e-${event.id}`,
            event,
        })),
    ].sort((a, b) => a.at - b.at)

    const groups: Record<string, TimelineEntry[]> = {}

    entries.forEach((entry) => {
        const label = new Intl.DateTimeFormat("id-ID", {
            day: "2-digit",
            month: "long",
            year: "numeric",
        }).format(new Date(entry.at))

            ; (groups[label] ??= []).push(entry)
    })

    return groups
})

let chatChannel: any = null

// Echo hands back the same channel object for a name already subscribed, so this pane
// and a mini chat window on the same conversation share one channel. Dropping a
// listener by event name alone would take the other component's with it, which is why
// each handler is kept and removed individually.
let onMessage: ((payload: any) => void) | null = null
let onReaction: ((payload: any) => void) | null = null
let onMessagesRead: ((payload: any) => void) | null = null
let onTyping: ((payload: any) => void) | null = null
let onTranslation: ((payload: any) => void) | null = null
let onRetracted: ((payload: any) => void) | null = null
let onPresence: ((payload: any) => void) | null = null

const stopSocket = () => {
    if (onMessage) chatChannel?.stopListening(".message", onMessage)
    if (onReaction) chatChannel?.stopListening(".reaction", onReaction)
    if (onMessagesRead) chatChannel?.stopListening(".messages.read", onMessagesRead)
    if (onTyping) chatChannel?.stopListening(".typing", onTyping)
    if (onTranslation) chatChannel?.stopListening(".translation", onTranslation)
    if (onRetracted) chatChannel?.stopListening(".message.retracted", onRetracted)
    if (onPresence) chatChannel?.stopListening(".customer_presence", onPresence)
    onMessage = null
    onReaction = null
    onMessagesRead = null
    onTyping = null
    onTranslation = null
    onRetracted = null
    onPresence = null
    chatChannel = null
}


const initSocket = () => {
    if (!chatSession.value?.ulid || !window.Echo) return

    stopSocket()

    chatChannel = window.Echo.channel(`chat-session.${chatSession.value.ulid}`)

    onPresence = onPresenceEvent
    chatChannel.listen(".customer_presence", onPresence)

    // Message
    onMessage = ({ message }: any) => {
        if (message.sender_type === "agent" && colleagueDraft.value) refreshColleagueDraft()
        onCustomerWaitMessage(message)
        onCustomerPresenceMessage(message)
        // Only this reply's own bubble gives way to the server's copy. Clearing every bubble still
        // sending on any message lost a reply whose upload then failed: nothing left to say it
        // failed or to send it again from (INI-144). The server strips tags and trims, so do we.
        if (message.sender_type === "agent" && !messagesLocal.value.some((m) => m.id === message.id)) {
            const sentText = String(message.message_text ?? "").trim()
            const echoed = messagesLocal.value.findIndex((m) =>
                m._status === "sending" && m.sender_type === "agent"
                && String(m.message_text ?? "").replace(/<[^>]*>/g, "").trim() === sentText
            )

            if (echoed !== -1) {
                messagesLocal.value.splice(echoed, 1)
            }
        }

        const index = messagesLocal.value.findIndex(
            (m) => m.id === message.id
        )

        if (index !== -1) {
            messagesLocal.value[index] = {
                ...messagesLocal.value[index],
                ...message,
                _status: "sent",
            }
        } else {
            messagesLocal.value.push({
                ...message,
                _status: "sent",
            })
        }

        if (message.sender_type !== "agent") {
            readWhenWatched()
        }

        scrollBottom()
    }

    onReaction = ({ message }: any) => {
        if (!message?.id) return
        const index = messagesLocal.value.findIndex((m) => m.id === message.id)
        if (index !== -1) {
            messagesLocal.value[index] = {
                ...messagesLocal.value[index],
                reactions: message.reactions ?? [],
            }
        }
    }

    onMessagesRead = (event: any) => {
        if (event.reader_type !== "agent") {
            messagesLocal.value.forEach((msg) => {
                if (event.message_ids.includes(msg.id)) {
                    msg.is_read = true
                }
            })
        }
    }

    onTyping = (payload: any) => {
        if (payload.user_name === "agent") return

        if (payload.is_typing) {
            remoteTypingUser.value = payload.user_name

            if (remoteTypingTimeout) clearTimeout(remoteTypingTimeout)

            remoteTypingTimeout = setTimeout(() => {
                remoteTypingUser.value = null
            }, 1500)

            return
        }

        if (remoteTypingTimeout) clearTimeout(remoteTypingTimeout)

        remoteTypingTimeout = setTimeout(() => {
            remoteTypingUser.value = null
        }, 800)
    }

    onTranslation = async () => {
        await getMessages()
    }

    chatChannel.listen(".message", onMessage)
    chatChannel.listen(".reaction", onReaction)
    chatChannel.listen(".messages.read", onMessagesRead)
    chatChannel.listen(".typing", onTyping)
    // The broadcast carries no text: this side already holds it and keeps showing it.
    onRetracted = (payload: any) => {
        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(payload?.id))
        if (msg) {
            msg.is_retracted = true
            msg.retracted_at = payload?.retracted_at ?? new Date().toISOString()
            msg.retraction_reason = payload?.retraction_reason ?? null
        }
    }

    chatChannel.listen(".translation", onTranslation)
    chatChannel.listen(".message.retracted", onRetracted)
}

const markAsRead = async () => {
    if (!chatSession.value?.ulid || props.readOnly) return
    try {
        const requestFrom = "agent"
        await axios.post(`${baseUrl}/app/api/chats/read`, {
            session_ulid: chatSession.value.ulid,
            request_from: requestFrom,
        })
        emit("messages-read")
    } catch (e) {
        console.error("Failed to mark read", e)
    }
}
const { readWhenWatched } = useReadWhenWatched(markAsRead)

const onViewMessageDetails = () => {
    isMenuOpen.value = false
    emit("view-message-details")
}

const translateConversation = async () => {
    isMenuOpen.value = false
    const languageId = layout.user?.chat_language_id ?? layout.user?.language_id
    if (!chatSession.value?.ulid || !languageId) return

    try {
        await axios.post(`${baseUrl}/app/api/chats/sessions/${chatSession.value.ulid}/translate`, {
            target_language_id: languageId,
        })
        await getMessages()
    } catch (e) {
        console.error("Translate failed", e)
    }
}

const onViewUserProfile = () => {
    isMenuOpen.value = false
    emit("view-user-profile")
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
    () => chatSession.value?.ulid,
    async (_ulid, previousUlid) => {
        typingUser.value = null
        stopChatDrafting(previousUlid)
        announceViewing()
        stopSocket()
        messagesLocal.value = []
        await getMessages()
        initSocket()
    }
)

const sendTypingStatus = async (status: boolean) => {
    if (!chatSession.value?.ulid) return

    try {
        await axios.post(`${baseUrl}/app/api/chats/typing`, {
            session_ulid: chatSession.value.ulid,
            user_name: "agent",
            is_typing: status,
        })
    } catch (e) {
        console.error("Typing status error", e)
    }
}

const handleTyping = () => {
    if (!isTyping.value) {
        isTyping.value = true
        sendTypingStatus(true)
    }

    if (typingTimeout) clearTimeout(typingTimeout)

    typingTimeout = setTimeout(() => {
        isTyping.value = false
        sendTypingStatus(false)
    }, 500)

    typingUser.value = "agent"
}

const selectedLanguage = ref("")

const selectedLanguageId = computed(() =>
    getLanguageIdByCode(selectedLanguage.value)
)

const presenceShopId = computed(() => (props.session as any)?.shop?.id ?? (props.session as any)?.shop_id)
const announceViewing = () => {
    if (props.readOnly) return
    noteChatViewing(presenceShopId.value, chatSession.value?.ulid)
}
const colleagueWriting = computed(() => chatWriterOn(chatSession.value?.ulid))

onMounted(async () => {
    announceViewing()
    await getMessages()
    await fetchLanguages()
    initSocket()
    document.addEventListener("click", handleClickOutside)
    document.addEventListener("click", handleClickOutsideEmoji)
})

onUnmounted(() => {
    stopChatDrafting(chatSession.value?.ulid)
    stopSocket()
    document.removeEventListener("click", handleClickOutside)
    document.removeEventListener("click", handleClickOutsideEmoji)
})

const handleClickOutside = (e: MouseEvent) => {
    if (isMenuOpen.value && menuRef.value && !menuRef.value.contains(e.target as Node)) {
        isMenuOpen.value = false
    }

    if (isIgnoreMenuOpen.value && ignoreMenuRef.value && !ignoreMenuRef.value.contains(e.target as Node)) {
        isIgnoreMenuOpen.value = false
    }
}
</script>

<template>
    <div class="relative flex flex-col h-full bg-white overflow-hidden" @click.capture="recordAuraClick"
        @dragenter="onDragEnterAttachment" @dragover="onDragOverAttachment"
        @dragleave="onDragLeaveAttachment" @drop="onDropAttachment">
        <!-- Header -->
        <!-- When the thread is too narrow for the name and the buttons side by side, the name and
             the menu keep the first row and the buttons drop to a second one beneath it. -->
        <header ref="headerRef" class="flex items-center gap-3 px-3 py-1 border-b"
            :class="isHeaderStacked ? 'flex-wrap gap-y-1.5 justify-end' : ''">
            <button :class="{ '-order-2': isHeaderStacked }" @click="$emit('back')" :aria-label="ctrans('Back')">
                <FontAwesomeIcon :icon="faArrowLeft" class="text-gray-400" fixed-width />
            </button>

            <div class="flex flex-1 min-w-0 cursor-pointer items-center gap-2 overflow-hidden" :class="{ '-order-2': isHeaderStacked }" @click="onViewMessageDetails">
                <div class="max-w-[40%] shrink-0 text-sm font-semibold truncate primary-text hover:primary-text-hover transition-colors">
                    {{ session?.guest_identifier || session?.contact_name }}
                </div>
                <span v-if="isEmailChat && emailRecipient && emailRecipient !== (session?.guest_identifier || session?.contact_name)" class="max-w-[25%] shrink truncate text-xs text-gray-500">{{ emailRecipient }}</span>
                <span v-if="session?.shop?.code" v-tooltip="session.shop.name"
                    class="shrink-0 rounded border border-gray-300 px-1 text-[10px] font-semibold uppercase leading-4 text-gray-600">{{ session.shop.code }}</span>
                <div class="flex min-w-0 items-center gap-1.5">
                    <span v-if="session?.status"
                        class="text-[10px] font-medium capitalize rounded-full px-1.5 py-0.5"
                        :class="statusBadgeClass">
                        {{ session.status }}
                    </span>
                    <span class="shrink-0 text-[9px] px-1 py-0.5 border leading-none"
                        :class="isCustomer ? 'border-green-300 text-green-500' : 'border-blue-300 text-blue-400'"
                        v-tooltip="isCustomer ? ctrans('Customer') : ctrans('Guest')">
                        {{ isCustomer ? 'C' : 'G' }}
                    </span>
                    <FontAwesomeIcon :icon="channelIcon" class="shrink-0 text-[11px]" :class="channelIconClass" fixed-width />
                    <!-- Narrow, only the age survives: it is what a waiting conversation is
                         judged by, and the full date crowded out the buttons beside it. -->
                    <span v-if="lastMessageStamp" class="shrink-0 text-[11px] text-gray-400"
                        v-tooltip="ctrans('Last message') + ': ' + lastMessageStamp.time">
                        <span class="hidden xl:inline">{{ lastMessageStamp.time }} </span>
                        <span class="text-gray-300">{{ lastMessageStamp.age }}</span>
                    </span>
                    <span v-if="customerPresence" class="flex shrink-0 items-center gap-1 text-[11px]"
                        :class="customerPresence.online ? 'text-green-600' : 'text-gray-400'">
                        <span class="inline-block h-1.5 w-1.5 rounded-full" :class="customerPresence.online ? 'bg-green-500' : 'bg-gray-300'" />
                        {{ customerPresence.label }}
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

            <!-- Also offered on a conversation nobody has taken: an out of office reply or a
                 supplier's newsletter needs disposing of, and having to assign it to yourself
                 first to close it is why they pile up in the waiting queue. -->
            <!-- The line between the two rows: it spans the header edge to edge, and being a whole
                 row on its own is also what pushes the buttons onto the second one. -->
            <div v-if="isHeaderStacked && hasHeaderActions" class="basis-[calc(100%+1.5rem)] -mx-3 h-px bg-gray-200" />

            <Button v-if="isWaiting && !readOnly && !isClosed && !isTrashed" type="tertiary" size="xs" :label="ctrans('Assign to me')" :loading="isClaiming"
                v-tooltip="ctrans('Take this conversation so colleagues see it is yours. Optional: replying takes it too.')" @click.stop="claimForMe">
                <template #icon><FontAwesomeIcon :icon="faUserCheck" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
            <ChatHolderLock v-if="session?.assigned_agent" :name="session.assigned_agent.name" :is-mine="isMyChat && !isWaiting && !isClosed && !isTrashed && !readOnly"
                :can-take-over="!readOnly && !isClosed && !isTrashed" :is-taking-over="isTakingOver" :can-release="canRelease" :is-releasing="isReleasing" @take-over="takeoverChat('lock')" @release="releaseChat" />
            <ModalConfirmationDelete v-if="canEndChat" :routeDelete="{
                name: 'grp.org.chat.agents.sessions.close',
                parameters: [session?.organisation.id, session?.ulid],
                method: 'patch',
            }" :title="ctrans('Are you sure you want to end this chat?')"
                :noLabel="ctrans('End chat')"
                :noIcon="faTimesCircle"
                :description="ctrans('This closes the chat. Nothing is deleted, and it can be reopened.')"
                @success="$emit('close-session')">
                <template #default="{ changeModel }">
                    <button type="button" @click="changeModel"
                        class="inline-flex items-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md bg-red-500 text-white transition hover:bg-red-600">
                        <FontAwesomeIcon :icon="faTimesCircle" class="text-[11px]" fixed-width aria-hidden="true" />
                        {{ ctrans("End chat") }}
                    </button>
                </template>
            </ModalConfirmationDelete>


            <!-- Out in the open, not behind the dots: clearing the queue is most of the work on
                 an imported mailbox, and a choice nobody finds does not get made. -->
            <button v-if="canIgnore && (session as any)?.is_rubbish" type="button" :disabled="isSpamMarking"
                class="inline-flex items-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md border border-gray-300 text-gray-600 transition hover:bg-gray-100 disabled:opacity-50"
                @click="markRubbish(false)">
                <FontAwesomeIcon :icon="faRotateLeft" class="text-[11px]" fixed-width />
                {{ ctrans("Not ignored") }}
            </button>

            <div v-else-if="canIgnore" class="relative shrink-0" ref="ignoreMenuRef">
                <button type="button" :disabled="isSpamMarking"
                    v-tooltip="ctrans('Nothing to answer here. Only this conversation, and it can be undone.')"
                    class="inline-flex items-center gap-1.5 h-6 px-2 text-[11px] font-medium rounded-md border border-gray-300 text-gray-600 transition hover:bg-gray-100 disabled:opacity-50"
                    @click.stop="isIgnoreMenuOpen = !isIgnoreMenuOpen">
                    <FontAwesomeIcon :icon="faArchive" class="text-[11px]" fixed-width />
                    {{ ctrans("Ignore") }}
                    <FontAwesomeIcon :icon="faAngleDown" class="text-[9px] text-gray-400" fixed-width />
                </button>

                <div v-if="isIgnoreMenuOpen" class="absolute right-0 mt-1 w-56 bg-white border rounded-md shadow z-50 py-1">
                    <div class="px-3 pb-1 text-[10px] uppercase tracking-wide text-gray-400">
                        {{ ctrans("Ignore as") }}
                    </div>
                    <button v-for="reason in (ignoreReasons ?? [])" :key="reason.value" type="button"
                        class="w-full text-left px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-100"
                        @click="isIgnoreMenuOpen = false; markRubbish(true, reason.value)">
                        {{ reason.label }}
                    </button>
                </div>
            </div>

            <!-- Spam is never offered on a customer: it blocks the address for good, and the same
                 customer writes again next week. -->
            <button v-if="canReportSpam" type="button" :disabled="isSpamMarking"
                v-tooltip="ctrans('Blocks this sender. Everything they send from now on goes to spam.')"
                class="hidden lg:inline-flex items-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md border border-red-200 text-red-600 transition hover:bg-red-50 disabled:opacity-50"
                @click="markSpam(!(session as any)?.is_spam)">
                <FontAwesomeIcon :icon="(session as any)?.is_spam ? faRotateLeft : faBan" class="text-[11px]" fixed-width />
                {{ (session as any)?.is_spam ? ctrans("Not spam") : ctrans("Spam") }}
            </button>

            <!-- What is still outstanding on this conversation, one click from the thread: an agent
                 about to close a chat should not have to go looking for what is holding it. -->
            <button v-if="openTicketsCount && hasTicketsPanel" type="button" v-tooltip="openTicketsTooltip"
                :aria-label="openTicketsTooltip"
                class="inline-flex items-center gap-1.5 shrink-0 h-6 px-2 text-[11px] font-medium rounded-md border transition"
                :class="blockingTicketsCount ? 'border-amber-300 bg-amber-50 text-amber-700 hover:bg-amber-100' : 'border-gray-300 text-gray-600 hover:bg-gray-100'"
                @click="onViewTickets">
                <FontAwesomeIcon :icon="blockingTicketsCount ? faLock : faLifeRing" class="text-[11px]" fixed-width />
                {{ openTicketsCount }}
            </button>

            <a v-for="task in openTasks" :key="task.reference" :href="task.url" target="_blank"
                v-tooltip="ctrans(':reference for :who. The chat cannot be closed until it is done or cancelled.', { reference: task.reference, who: task.who })"
                class="inline-flex items-center gap-1.5 min-w-0 max-w-[14rem] shrink h-6 px-2 text-[11px] font-medium rounded-md border border-amber-300 bg-amber-50 text-amber-700 transition hover:bg-amber-100">
                <FontAwesomeIcon :icon="faListCheck" class="shrink-0 text-[11px]" fixed-width />
                <span class="truncate">{{ ctrans("Waiting") }}: {{ task.subject }}</span>
            </a>

            <template v-if="isEmailChat">
                <button type="button" v-tooltip="ctrans('Open every email')" :aria-label="ctrans('Open every email')"
                    class="inline-flex items-center justify-center shrink-0 h-5 w-5 rounded text-gray-500 transition hover:bg-gray-100 hover:text-gray-800"
                    @click="foldAllMails(true)">
                    <FontAwesomeIcon :icon="falExpandAlt" class="text-[11px]" fixed-width />
                </button>
                <button type="button" v-tooltip="ctrans('Fold every email')" :aria-label="ctrans('Fold every email')"
                    class="inline-flex items-center justify-center shrink-0 h-5 w-5 rounded text-gray-500 transition hover:bg-gray-100 hover:text-gray-800"
                    @click="foldAllMails(false)">
                    <FontAwesomeIcon :icon="falCompressAlt" class="text-[11px]" fixed-width />
                </button>
            </template>

            <div class="hidden lg:inline-flex shrink-0 items-stretch divide-x divide-gray-300 rounded-md border border-gray-300">
                <button type="button" v-tooltip="ctrans('Overview')" :aria-label="ctrans('Overview')"
                    class="inline-flex items-center justify-center h-6 w-6 rounded-l-md text-gray-600 transition hover:bg-gray-100"
                    @click="onViewUserProfile">
                    <FontAwesomeIcon :icon="farAddressCard" class="text-[11px]" fixed-width />
                </button>
                <button v-if="hasPastChats" type="button" v-tooltip="ctrans('Chats')" :aria-label="ctrans('Chats')"
                    class="inline-flex items-center justify-center h-6 w-6 text-gray-600 transition hover:bg-gray-100"
                    @click="emit('view-history')">
                    <FontAwesomeIcon :icon="farComments" class="text-[11px]" fixed-width />
                </button>
                <button v-if="hasTicketsPanel && (hasTickets || openTicketsCount > 0)" type="button" v-tooltip="ctrans('Tickets')" :aria-label="ctrans('Tickets')"
                    class="inline-flex items-center justify-center h-6 w-6 text-gray-600 transition hover:bg-gray-100"
                    @click="onViewTickets">
                    <FontAwesomeIcon :icon="farTicket" class="text-[11px]" fixed-width />
                </button>
                <button type="button" v-tooltip="ctrans('Log')" :aria-label="ctrans('Log')"
                    class="inline-flex items-center justify-center h-6 w-6 rounded-r-md text-gray-600 transition hover:bg-gray-100"
                    @click="emit('view-session-info')">
                    <FontAwesomeIcon :icon="farClockRotateLeft" class="text-[11px]" fixed-width />
                </button>
            </div>

            <div class="relative" :class="{ '-order-1': isHeaderStacked }" ref="menuRef">
                <button @click.stop="isMenuOpen = !isMenuOpen" :aria-label="ctrans('Toggle menu')">
                    <FontAwesomeIcon :icon="faEllipsisVertical" class="text-gray-400" fixed-width />
                </button>

                <div v-if="isMenuOpen"
                    class="absolute right-0 mt-2 w-56 bg-white border rounded-md shadow z-50">
                    <button class="menu-item" @click="onViewUserProfile">
                        <FontAwesomeIcon :icon="faUser" fixed-width /> {{ ctrans("View Profile") }}
                    </button>

                    <button v-if="session?.ulid" class="menu-item" @click="isMenuOpen = false; isFilesDialogOpen = true">
                        <FontAwesomeIcon :icon="faImages" fixed-width /> {{ ctrans("Pictures and files") }}
                    </button>

                    <button class="menu-item" @click="translateConversation">
                        <FontAwesomeIcon :icon="faLanguage" fixed-width /> {{ ctrans("Translate conversation") }}
                    </button>

                    <button v-if="hasMessageDetailsPanel" class="menu-item" @click="onViewMessageDetails">
                        <FontAwesomeIcon :icon="faMessage" fixed-width /> {{ ctrans("Message Details") }}
                    </button>

                    <template v-if="!readOnly && !isTrashed">
                        <button v-if="canEmailNotify" class="menu-item" @click="isEmailNotif = !isEmailNotif">
                            <!-- The badge sits on the envelope's corner, with a white disc behind it so
                                 the two shapes stay separate instead of bleeding into one another. -->
                            <!-- Two tones and a white disc between them: the envelope pale, the badge
                                 dark, or the two shapes read as one blot at this size. -->
                            <FontAwesomeLayers class="h-4 w-4 shrink-0">
                                <FontAwesomeIcon :icon="faEnvelope" class="text-[0.9em]"
                                    :class="isEmailNotif ? 'text-green-400' : 'text-red-300'" fixed-width />
                                <FontAwesomeIcon :icon="faCircle" class="text-[0.7em] text-white translate-x-[0.5em] -translate-y-[0.4em]" fixed-width />
                                <FontAwesomeIcon :icon="faExclamationCircle" class="text-[0.55em] translate-x-[0.5em] -translate-y-[0.4em]"
                                    :class="isEmailNotif ? 'text-green-700' : 'text-red-600'" fixed-width />
                            </FontAwesomeLayers>
                            {{ ctrans("Email notification:") }}
                            <span :class="isEmailNotif ? 'font-medium text-green-600' : 'text-gray-500'">
                                {{ isEmailNotif ? ctrans("On") : ctrans("Switched off") }}
                            </span>
                        </button>

                        <button class="menu-item disabled:cursor-not-allowed disabled:opacity-50" :disabled="!canDispose"
                            v-tooltip="canDispose ? undefined : heldByAnotherAgent" @click="openTicketModal">
                            <FontAwesomeIcon :icon="faLifeRing" class="text-blue-600" fixed-width /> {{ ctrans("Create Ticket") }}
                        </button>

                        <button v-if="session?.ulid" class="menu-item" @click="openTaskDialog">
                            <FontAwesomeIcon :icon="faListCheck" class="text-amber-600" fixed-width /> {{ ctrans("Ask a colleague (task)") }}
                        </button>

                        <button v-if="canRelease" class="menu-item" :disabled="isReleasing" @click="releaseChat">
                            <FontAwesomeIcon :icon="faRotateLeft" class="text-amber-600" fixed-width />
                            <span class="text-left">{{ ctrans("Give it back to the queue") }}</span>
                        </button>

                        <button class="menu-item" @click="openForwardModal">
                            <FontAwesomeIcon :icon="faShare" class="text-teal-600" fixed-width /> {{ ctrans("Forward to a colleague") }}
                        </button>

                        <button v-if="canForwardByEmail" class="menu-item" @click="openForwardByEmail">
                            <FontAwesomeIcon :icon="faEnvelopeOpenText" class="text-teal-600" fixed-width /> {{ ctrans("Forward by email") }}
                        </button>

                        <button v-if="canMoveToShop" class="menu-item disabled:cursor-not-allowed disabled:opacity-50" :disabled="!canDispose"
                            v-tooltip="canDispose ? undefined : heldByAnotherAgent" @click="openMoveToShop">
                            <FontAwesomeIcon :icon="faStore" class="text-gray-600" fixed-width /> {{ ctrans("Move to another shop") }}
                        </button>

                        <button v-if="(session as any)?.can_move_to_couriers" class="menu-item" :disabled="isSpamMarking"
                            v-tooltip="ctrans('Adds the sender\'s domain to the courier list, and moves its open conversations to the Couriers folder')"
                            @click="moveToCouriers">
                            <FontAwesomeIcon :icon="faTruck" class="text-gray-600" fixed-width /> {{ ctrans("Move to Couriers") }}
                        </button>

                    </template>

                    <div v-if="canReportSpam" class="lg:hidden border-t border-gray-100">
                        <button type="button" :disabled="isSpamMarking"
                            class="menu-item text-red-600 disabled:opacity-50"
                            @click="isMenuOpen = false; markSpam(!(session as any)?.is_spam)">
                            <FontAwesomeIcon :icon="(session as any)?.is_spam ? faRotateLeft : faBan" fixed-width />
                            {{ (session as any)?.is_spam ? ctrans("Not spam") : ctrans("Mark as Spam") }}
                        </button>
                    </div>
                </div>
            </div>
        </header>
        <ChatColleaguesBanner v-if="!readOnly" :session-ulid="chatSession?.ulid" :unsent-draft="colleagueDraft" />

        <div v-if="actionNotice" role="status" class="flex items-start gap-2 border-b px-3 py-1.5 text-xs"
            :class="actionNotice.tone === 'success' ? 'border-green-100 bg-green-50 text-green-700' : actionNotice.tone === 'warning' ? 'border-amber-100 bg-amber-50 text-amber-700' : 'border-red-100 bg-red-50 text-red-700'">
            <span class="min-w-0 flex-1">{{ actionNotice.text }}</span>
            <button type="button" class="shrink-0 opacity-70 hover:opacity-100" :aria-label="ctrans('Close')" @click="actionNotice = null">
                <FontAwesomeIcon :icon="faXmark" fixed-width />
            </button>
        </div>

        <!-- Messages -->
        <div ref="messagesContainer" class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-2 space-y-3 bg-[#F0F4F8]">
            <div class="flex justify-center" v-if="canLoadMore && nextCursor">
                <button @click="getMessages(true)" :disabled="isLoadingMore" class="flex items-center gap-2 text-xs text-gray-600 px-4 py-1.5
               border rounded-full hover:bg-gray-100 disabled:opacity-50">
                    <FontAwesomeIcon v-if="isLoadingMore" :icon="faSpinner" class="animate-spin text-[10px]" fixed-width />
                    <span>
                        {{ isLoadingMore ? 'Loading messages…' : 'Load older messages' }}
                    </span>
                </button>
            </div>

            <ChatAssistantTranscript v-if="(chatSession as any)?.assistant_hand_over" :ulid="chatSession!.ulid" :base-url="baseUrl" :hand-over="(chatSession as any).assistant_hand_over" />


            <div v-if="isLoadingThread && !messagesLocal.length" aria-busy="true" :aria-label="ctrans('Loading messages')" class="space-y-3">
                <template v-if="isEmailChat">
                    <div v-for="card in 3" :key="card" class="space-y-2 rounded-lg border border-gray-200 bg-white p-4">
                        <div class="flex items-center gap-2">
                            <span class="h-3.5 w-36 animate-pulse rounded bg-gray-200" />
                            <span class="ml-auto h-3 w-24 animate-pulse rounded bg-gray-100" />
                        </div>
                        <span class="block h-3 w-28 animate-pulse rounded bg-gray-100" />
                        <span class="block h-3 w-full animate-pulse rounded bg-gray-100" />
                        <span class="block h-3 w-11/12 animate-pulse rounded bg-gray-100" />
                        <span class="block h-3 w-2/3 animate-pulse rounded bg-gray-100" />
                    </div>
                </template>
                <template v-else>
                    <div v-for="bubble in 5" :key="bubble" class="flex" :class="bubble % 2 ? 'justify-start' : 'justify-end'">
                        <span class="h-12 animate-pulse rounded-2xl" :class="[bubble % 2 ? 'bg-white' : 'bg-gray-200', bubble % 3 ? 'w-2/3' : 'w-1/3']" />
                    </div>
                </template>
            </div>

            <template v-for="(entries, date) in groupedTimeline" :key="date">
                <div v-if="!isEmailChat && (entries[0]?.kind !== 'event' || entries[0].event?.event_type === 'internal_note')" class="text-center text-xs text-gray-400">{{ date }}</div>
                <template v-for="(entry, position) in entries" :key="entry.key">
                    <ChatTimelineEvent v-if="entry.kind === 'event'" :event="entry.event" :folded="isEmailChat && entry.event?.event_type === 'internal_note' && entry.at < lastMessageAt" :date="position === 0 && entry.event?.event_type !== 'internal_note' && !(emailSubject && date === firstTimelineDate) ? String(date) : undefined" />
                    <button v-else-if="isFoldedAutoReply(entry.message)" type="button" :data-message-id="entry.message.id"
                        class="!mt-1 ml-auto flex max-w-full items-center gap-1.5 pr-1 text-[11px] text-gray-500 hover:text-gray-700"
                        v-tooltip="ctrans('Show the automatic reply')" @click="openAutoReplyIds.add(entry.message.id)">
                        <FontAwesomeIcon :icon="faReply" class="shrink-0 text-[10px] text-gray-400" fixed-width aria-hidden="true" />
                        <span class="shrink-0 font-medium">{{ ctrans("Automatic reply") }}:</span>
                        <span class="min-w-0 truncate">{{ String(entry.message.message_text ?? "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim() }}</span>
                        <span class="shrink-0 text-[10px] text-gray-400">· {{ new Date(entry.message.created_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) }}</span>
                    </button>
                    <div v-else class="flex rounded-lg transition-colors"
                        :data-message-id="entry.message.id"
                        :class="isEmailChat ? '' : entry.message.sender_type === 'agent' ? 'justify-end' : 'justify-start'">
                        <BubbleChat :message="entry.message" viewerType="agent" format-markup
                            :mail="isEmailChat" :mail-subject="isEmailChat ? mailSubjects.get(entry.message.id) ?? '' : ''" :thread-subject="isEmailChat ? '' : emailSubject" :forwardable="isEmailChat && entry.message.id === lastMailId" :translate-all="translatesFor(entry.message)" @forward="canForwardByEmail ? openForwardByEmail() : openForwardModal()" :mail-collapsed="!openMailIds.has(entry.message.id)" :mail-fold-all="mailFoldAll"
                            :mail-recipient="isEmailChat ? chatEmailRecipient((session as any)?.metadata) : null"
                            :contactName="session?.contact_name || session?.guest_identifier"
                            :agentName="session?.assigned_agent?.name"
                            :canEdit="isMyChat && !isClosed && !isWaiting"
                            :sessionUlid="session?.ulid"
                            :viewerReactorId="layout?.user?.id"
                            flagChannel="chat"
                            @retract-message="handleRetractMessage"
                            @redact-message="handleRedactMessage"
                            @redact-attachment="handleRedactAttachment"
                            @load-pending-attachments="handleLoadPendingAttachments"
                            @jump-to-message="jumpToMessage"
                            @resend="resendMessage"
                            @resend-email="resendEmail" />
                    </div>
                </template>
            </template>
            <ChatAiDraftBox v-if="readOnly" :session-ulid="chatSession?.ulid" preview
                @loaded="followDraft" @jump-to-message="jumpToMessage(unansweredMessageId)" />
            <ChatBackToNewest v-if="!isEmailChat" :target="messagesContainer" />
            <button v-if="isEmailChat && !isReplySlotVisible && !readOnly && !isClosed && !isTrashed && !(isLoadingThread && !messagesLocal.length)" type="button"
                class="sticky bottom-0 z-10 !mt-2 flex w-full items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-left text-xs text-gray-600 shadow-md hover:bg-gray-50"
                @click="goToReply">
                <FontAwesomeIcon :icon="faReply" class="text-gray-400" fixed-width aria-hidden="true" />
                <span class="font-medium text-gray-800">{{ ctrans("Reply") }}</span>
                <span v-if="newMessage.trim()" class="truncate text-gray-500">· {{ aiDraftInEditor ? ctrans("Aura's draft is ready") : ctrans("Your draft, not sent") }}</span>
                <span v-else-if="canLeaveForAura" class="truncate text-gray-500">· {{ ctrans("Aura hasn't suggested yet") }}</span>
                <span class="ml-auto text-gray-400">↓</span>
            </button>
            <div v-if="isEmailChat && isLoadingThread && !messagesLocal.length" aria-hidden="true" class="!mt-2 flex gap-3">
                <div class="skeleton h-56 flex-1 rounded-lg" />
                <div class="skeleton h-28 w-2/5 rounded-xl" />
            </div>
            <div v-if="isEmailChat" v-show="!(isLoadingThread && !messagesLocal.length)" :id="replySlotId" ref="replySlot" class="!mt-2" />
        </div>
        <Teleport defer :to="`#${replySlotId}`" :disabled="!isEmailChat">
        <ChatColleagueWritingAlert v-if="!readOnly" :session-ulid="chatSession?.ulid" :is-writing-too="!!newMessage.trim() && !aiDraftInEditor" />
        <div v-if="colleagueDraft && !readOnly" class="mx-3 mb-1 rounded-lg border-2 border-orange-400 bg-orange-50 px-3 py-2 text-xs">
            <div class="text-sm font-semibold text-orange-800">
                ✎ {{ ctrans(":name started a reply and has not sent it yet", { name: colleagueDraft.name }) }}
            </div>
            <p class="mt-1 line-clamp-3 whitespace-pre-line text-gray-600">{{ stripPictureTokens(colleagueDraft.text) }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
                <Button v-if="!newMessage.trim()" type="tertiary" size="xs" :label="ctrans('Continue this reply')" @click="continueColleagueDraft">
                    <template #icon><FontAwesomeIcon :icon="faCheckLight" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="heldAiDraft" type="tertiary" size="xs" :label="ctrans('Start from Aiku\'s draft instead')" @click="startFromAiDraftInstead">
                    <template #icon><FontAwesomeIcon :icon="faTimesLight" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
            <p v-if="replyDraftError" class="mt-1 text-red-600">{{ replyDraftError }}</p>
        </div>
        <div v-if="remoteTypingUser" class="text-xs text-gray-400 italic px-2 py-1">
            {{ remoteTypingUser }} {{ ctrans("is typing...") }}
        </div>

        <div v-if="selectedFiles.some((attachment) => !isInlinePicture(attachment))" class="px-3 pb-2 flex flex-wrap gap-2">
            <div v-for="(attachment, index) in selectedFiles" v-show="!isInlinePicture(attachment)" :key="index" class="relative">
                <template v-if="attachment.isImage && attachment.previewUrl">
                    <img :src="attachment.previewUrl" class="h-24 rounded-lg border object-cover" />
                    <button @click="removeAttachment(index)" class="absolute -top-2 -right-2 bg-white rounded-full shadow p-1" :aria-label="ctrans('Remove image')">
                        <FontAwesomeIcon :icon="faXmark" fixed-width />
                    </button>
                </template>

                <div v-else class="flex items-center gap-3 border rounded-lg p-3 bg-gray-50 min-w-0 max-w-[220px]">
                    <div class="text-2xl">
                        <FontAwesomeIcon :icon="faFilePdf" fixed-width />
                    </div>
                    <div class="flex-1 min-w-0 overflow-hidden">
                        <div class="text-sm font-medium truncate">
                            {{ attachment.file.name }}
                        </div>
                        <div class="text-xs text-gray-400">
                            {{ (attachment.file.size / 1024).toFixed(1) }} KB
                        </div>
                    </div>
                    <button @click="removeAttachment(index)" class="text-gray-400 hover:text-red-500 shrink-0 ml-2" :aria-label="ctrans('Remove file')">
                        <FontAwesomeIcon :icon="faXmark" fixed-width />
                    </button>
                </div>
            </div>
        </div>

        <!-- Footer: Restore banner for trashed chats -->
        <footer v-if="readOnly" class="px-3 py-3 bg-white border-t">
            <div class="flex items-center justify-center gap-2 text-xs text-gray-500">
                <FontAwesomeIcon :icon="faEye" class="text-gray-400" fixed-width aria-hidden="true" />
                {{ ctrans("You are viewing this conversation in read-only mode") }}
            </div>
        </footer>

        <footer v-else-if="isTrashed" class="px-3 py-3 bg-white border-t">
            <div class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-gray-50 border border-gray-200">
                <div class="text-xs text-gray-600">
                    {{ ctrans('This chat is in trash') }}
                </div>
                <Button
                    @click="restoreChat"
                    :loading="isRestoring"
                    style="primary"
                    size="xs"
                    :label="ctrans('Restore')"
                    :icon="faRotateRight"
                />
            </div>
        </footer>

        <!-- Footer: Reopen banner for closed chats -->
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
            <div class="flex items-center gap-2">
                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-yellow-300 px-2 py-0.5 text-xs font-semibold text-gray-900">
                    <FontAwesomeIcon :icon="fasHeadset" class="text-[11px]" fixed-width aria-hidden="true" />
                    {{ props.session?.assigned_agent?.name }}
                    <FontAwesomeIcon :icon="fasLock" class="text-[10px]" fixed-width aria-hidden="true" />
                </span>
                <span class="text-xs text-gray-500">{{ ctrans("is handling this chat") }}</span>
                <Button
                    @click="takeoverChat"
                    :loading="isTakingOver"
                    style="primary"
                    size="xs"
                    :label="ctrans('Take Over')"
                    :icon="['far', 'fa-user']"
                />
            </div>
        </footer>

        <!-- Footer: Normal message input -->
        <footer v-else class="px-3 py-2 bg-white" :class="isEmailChat ? 'rounded-r-xl border border-gray-200 shadow-sm' : ''"
            :style="isEmailChat ? { borderLeft: `3px dashed ${auraShare ? auraColour : layout?.app?.theme?.[4] ?? 'var(--app-accent)'}` } : undefined">
            <input ref="imageInput" type="file" accept=".webp,.jpg,.jpeg,.png,.avif" multiple class="hidden"
                @change="handleImageSelect" />
            <input ref="fileInput" type="file" :accept="FILE_EXTENSIONS.map((extension) => `.${extension}`).join(',')" multiple class="hidden" @change="handleDocSelect" />

            <div v-if="emailRecipientLabel" class="-mx-3 -mt-2 mb-2 flex items-baseline gap-3 border-b border-gray-200 px-4 py-3 text-sm">
                <span v-if="replySubject" class="min-w-0 truncate font-semibold text-gray-900">{{ replySubject }}</span>
                <span class="ml-auto flex shrink-0 items-baseline gap-2 text-xs text-gray-500">
                    <span v-for="signal in shownSignals" :key="signal.key" class="rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset" :class="signalTone[signal.tone]">{{ signal.label }}</span>
                    <span v-if="hiddenSignals.length" class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 ring-1 ring-inset ring-gray-200"
                        v-tooltip="hiddenSignals.map((signal) => signal.label).join(' · ')">+{{ hiddenSignals.length }}</span>
                    <Link v-if="customerLink" :href="customerLink.url" class="max-w-48 truncate text-gray-600 hover:text-gray-900 hover:underline">{{ customerLink.name }}</Link>
                    <span v-if="customerLanguage?.name || aiDraftBox?.draft?.customer_language">{{ customerLanguage?.name || aiDraftBox?.draft?.customer_language }}</span>
                    <span v-if="customerWaitingSince" class="font-medium"
                        :class="customerWaitingHours >= 24 ? 'text-red-600' : customerWaitingHours >= 4 ? 'text-amber-600' : 'text-gray-500'"
                        v-tooltip="ctrans('Since :time', { time: formatChatTime(customerWaitingSince) })">
                        {{ ctrans("Waiting :age", { age: formatChatAge(customerWaitingSince) }) }}
                    </span>
                </span>

            </div>

            <div v-if="emailCopyCandidates.length" class="mb-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 px-1 text-xs text-gray-500">
                <span class="font-medium">{{ ctrans("Cc") }}</span>
                <label v-for="person in emailCopyCandidates" :key="person.address"
                    class="inline-flex cursor-pointer items-center gap-1.5" :title="person.address">
                    <input type="checkbox" class="h-3.5 w-3.5 rounded border-gray-300"
                        :checked="!emailCopyExcluded.includes(person.address.toLowerCase())"
                        @change="toggleEmailCopy(person.address)" />
                    <span :class="emailCopyExcluded.includes(person.address.toLowerCase()) ? 'text-gray-400 line-through' : 'text-gray-700'">
                        {{ person.name || person.address }}
                    </span>
                </label>
            </div>

            <div v-if="customerLanguage" class="mb-1.5 flex items-center gap-1.5 px-1 text-xs text-gray-500">
                <FontAwesomeIcon :icon="faLanguage" class="text-gray-400" fixed-width />
                <span>{{ ctrans("The customer writes in :language. A reply in another language is translated to :language before it is sent.", { language: customerLanguage.name }) }}</span>
            </div>

            <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
            <div class="flex min-w-0 flex-1 basis-[28rem] flex-col">
            <div class="relative flex min-w-0 flex-col rounded-xl border bg-white shadow-sm focus-within:border-gray-400 focus-within:shadow-md transition-shadow"
                :class="colleagueWriting && newMessage.trim() && !aiDraftInEditor ? 'border-red-500 focus-within:border-red-500 ring-2 ring-red-200' : aiDraftInEditor && aiDraftTranslationOf ? 'border-pink-400 ring-2 ring-pink-100' : aiDraftInEditor ? 'border-pink-300' : 'border-gray-200'">
                <div v-if="isEmailChat" role="separator" aria-orientation="horizontal"
                    v-tooltip="ctrans('Drag to resize, double-click to reset')"
                    class="group/resize absolute inset-x-0 -top-1.5 z-10 flex h-3 cursor-row-resize justify-center"
                    @pointerdown="startComposerResize" @dblclick="resetComposerHeight">
                    <span class="mt-1 h-1 w-10 rounded-full bg-gray-300 transition-colors group-hover/resize:bg-[--app-accent]" />
                </div>
                <div v-if="showAuraRow" class="flex items-center gap-1.5 border-b border-pink-200 px-4 py-1.5 text-[11px] font-medium text-pink-700">
                    <button type="button" class="aura-tag inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[11px] font-semibold text-white shadow-sm"
                        :class="{ 'aura-tag-angry': aiDraftBox?.draft?.aura_angry && aiDraftInEditor, 'aura-tag-off': !aiDraftInEditor }"
                        :title="(!aiDraftInEditor ? ctrans('Aura is resting: this reply is yours') : aiDraftBox?.draft?.aura_angry ? ctrans('Aura is cross: she had suggestions right that you wrote again by hand') : ctrans('Draft by Aura')) + ' · ' + ctrans('Ask Aura')"
                        @click="askAuraOpen = true">
                        Aura
                        <span v-if="!aiDraftInEditor" class="aura-zz relative ml-0.5 h-3 w-2.5" aria-hidden="true"><span>z</span><span>z</span></span>
                    </button>
                    <button type="button" class="shrink-0 rounded px-1 text-[11px] font-medium text-pink-600 underline-offset-2 hover:text-pink-800 hover:underline"
                        v-tooltip="ctrans('Ask Aura about this conversation')" @click="askAuraOpen = true">
                        {{ ctrans("Ask") }}
                    </button>
                    <AskAuraDialog v-model:visible="askAuraOpen" :session-ulid="chatSession?.ulid" :reply="newMessage"
                        :draft-id="aiDraftInEditor || !newMessage.trim() ? aiDraftBox?.draft?.id ?? null : null" @redrafted="onAuraRedrafted" />
                    <div v-if="newMessage.trim()" class="flex items-center gap-1">
                        <PolishMessageButton v-model="newMessage"
                            :channel="isEmailChat ? 'email' : (session as any)?.channel === 'whatsapp' ? 'whatsapp' : 'chat'" />
                        <EditorWritingQualityCheck v-if="isEmailChat" :key="(session as any)?.ulid" compact :editor="messageEditor?.editor" context="customer_email" />
                    </div>
                    <div class="ml-auto flex items-center gap-1.5">
                    <template v-if="canLeaveForAura">
                        <span v-if="leaveForAuraError" role="alert" class="text-xs font-normal text-red-600">{{ leaveForAuraError }}</span>
                        <span v-else class="hidden font-normal text-gray-500 sm:inline">{{ ctrans("Aura hasn't suggested yet, usually ready in about 15 minutes") }}</span>
                        <Button type="tertiary" size="xxs" :label="ctrans('Leave for Aura')" :disabled="isLeavingForAura" @click="leaveForAura">
                            <template #icon><FontAwesomeIcon :icon="faHourglassHalf" class="text-gray-500" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </template>
                    <label v-if="isEmailChat && aiDraftInEditor && aiDraftBox?.draft?.translate_for_me && aiDraftBox.draft.text" class="flex shrink-0 items-center gap-1.5 font-normal"
                        :class="[aiDraftBox.draft.edit_in_my_language ? 'text-pink-700' : 'text-pink-500', aiDraftBox.savingEditLanguage || aiDraftBox.translating ? 'cursor-wait opacity-50' : 'cursor-pointer']"
                        :title="aiDraftBox.draft.customer_language ? ctrans('Remembered for customers who write in :language, until you turn it off', { language: aiDraftBox.draft.customer_language }) : undefined">
                        <ToggleSwitch :model-value="!!aiDraftBox.draft.edit_in_my_language" :disabled="aiDraftBox.savingEditLanguage || aiDraftBox.translating"
                            class="[--p-toggleswitch-gap:0.1875rem] [--p-toggleswitch-handle-size:0.625rem] [--p-toggleswitch-height:1rem] [--p-toggleswitch-width:1.75rem]" :pt="aiDraftBox.editSwitchPt" @update:model-value="aiDraftBox.setEditInMyLanguage" />
                        {{ aiDraftBox.draft.my_language && aiDraftBox.draft.customer_language ? ctrans("Edit in :mine, send in :theirs", { mine: aiDraftBox.draft.my_language, theirs: aiDraftBox.draft.customer_language }) : ctrans("Edit in my language") }}
                    </label>
                    <button v-if="aiDraftBox?.draft" type="button" :disabled="aiDraftBox.translating" :aria-pressed="aiDraftBox.showTranslation"
                        class="shrink-0 rounded px-1 text-pink-400 hover:text-pink-700 disabled:opacity-50"
                        v-tooltip="aiDraftBox.showTranslation ? ctrans('Show the original') : ctrans('Translate the draft and the notes into my language')"
                        @click="aiDraftBox.toggleTranslation()">
                        <FontAwesomeIcon :icon="faLanguage" fixed-width aria-hidden="true" />
                    </button>
                    <button v-if="aiDraftInEditor && !aiDraftEdited" type="button"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-pink-300 bg-white px-1.5 py-0.5 text-[11px] font-medium text-pink-800 hover:bg-pink-50"
                        v-tooltip="ctrans('Empties the reply box so you can write your own; Aura\'s notes stay')"
                        @click="clearReplyBox">
                        <FontAwesomeIcon :icon="faTimesLight" class="text-pink-500" fixed-width aria-hidden="true" />
                        {{ ctrans("Dismiss Aura draft") }}
                    </button>
                    <button v-else-if="aiDraftBox?.draft?.text" type="button"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border px-1.5 py-0.5 text-[11px] font-medium transition"
                        :class="confirmingAuraSwap ? 'border-red-300 bg-red-50 text-red-700 hover:bg-red-100' : 'border-pink-300 bg-white text-pink-800 hover:bg-pink-50'"
                        @click="useAuraDraft">
                        <FontAwesomeIcon :icon="faRotateLeft" class="text-pink-500" fixed-width aria-hidden="true" />
                        <template v-if="confirmingAuraSwap">{{ ctrans("Replace your text? Your changes will be lost") }}</template>
                        <template v-else-if="newMessage.trim()">{{ ctrans("Use Aura draft instead") }}</template>
                        <template v-else>{{ ctrans("Bring back Aura draft") }}</template>
                    </button>
                    </div>
                </div>
                <ChatMessageEditor ref="messageEditor" :key="isEmailChat ? 'email' : 'chat'" v-model="newMessage" @update:model-value="onEditorInput"
                    @picture-refused="composerError = PICTURE_NOT_TAKEN()"
                    @blur="() => { isTyping = false; sendTypingStatus(false) }"
                    @paste="onPasteAttachment" @submit="sendMessage" :enter-sends="!isEmailChat"
                    :allow-underline="(session as any)?.channel !== 'whatsapp'" :allow-link="isEmailChat"
                    :placeholder="isEmailChat ? ctrans('Type your reply, Ctrl+Enter to send') : ctrans('Type message...')"
                    :picture-source="pictureSource"
                    class="px-4 pt-3 pb-1"
                    :style="{ ...(isEmailChat && composerHeight ? { '--composer-height': `${composerHeight}px` } : {}), ...(isEmailChat && lockedEditorHeight ? { minHeight: `${lockedEditorHeight}px` } : {}) }"
                    :class="isEmailChat && composerHeight
                        ? '[&_.ProseMirror]:min-h-[--composer-height] [&_.ProseMirror]:max-h-[--composer-height]'
                        : isEmailChat && isComposerExpanded
                        ? '[&_.ProseMirror]:min-h-[30vh] [&_.ProseMirror]:max-h-[55vh]'
                        : isEmailChat
                            ? '[&_.ProseMirror]:min-h-28'
                            : '[&_.ProseMirror]:max-h-[120px] [@media(max-height:800px)]:[&_.ProseMirror]:max-h-20'" />

                <div class="flex items-center justify-between px-2 pb-2 pt-1">
                    <div class="flex items-center gap-1">
                        <button @click="imageInput?.click()"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors" v-tooltip="ctrans('Upload image')" :aria-label="ctrans('Upload image')">
                            <FontAwesomeIcon :icon="faImage" class="text-sm" fixed-width />
                        </button>
                        <button @click="fileInput?.click()"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors" v-tooltip="ctrans('Upload file')" :aria-label="ctrans('Upload file')">
                            <FontAwesomeIcon :icon="faPaperclip" class="text-sm" fixed-width />
                        </button>
                        <div ref="emojiPickerContainer" class="relative">
                            <button type="button" @click.stop="showEmojiPicker = !showEmojiPicker"
                                class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 transition-colors"
                                :class="showEmojiPicker ? 'text-[--app-accent] bg-gray-100' : 'text-gray-500'"
                                v-tooltip="ctrans('Emoji')" :aria-label="ctrans('Emoji')">
                                <FontAwesomeIcon :icon="faFaceSmile" class="text-sm" fixed-width />
                            </button>

                            <div v-if="showEmojiPicker" class="absolute bottom-full left-0 mb-1 z-30">
                                <EmojiPicker @pick="pickEmoji" />
                            </div>
                        </div>
                        <SavedRepliesPicker :organisation="currentOrganisation" :shop-id="session?.shop?.id"
                            :composer-text="newMessage" @insert="insertSavedReply" />
                        <button @click="openTicketModal"
                            class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 text-gray-500 transition-colors" v-tooltip="ctrans('Create ticket')" :aria-label="ctrans('Create ticket')">
                            <FontAwesomeIcon :icon="faLifeRing" class="text-sm" fixed-width />
                        </button>
                        <div class="mx-1 h-5 w-px bg-gray-200" />
                        <ChatFormattingToolbar :editor="messageEditor?.editor"
                            :allow-underline="(session as any)?.channel !== 'whatsapp'" :allow-link="isEmailChat" />
                        <template v-if="!showAuraRow">
                            <div class="mx-1 h-5 w-px bg-gray-200" />
                            <PolishMessageButton v-model="newMessage"
                                :channel="isEmailChat ? 'email' : (session as any)?.channel === 'whatsapp' ? 'whatsapp' : 'chat'" />
                            <EditorWritingQualityCheck v-if="isEmailChat" :key="(session as any)?.ulid" compact :editor="messageEditor?.editor" context="customer_email" />
                        </template>
                        <template v-if="isEmailChat">
                            <div class="mx-1 h-5 w-px bg-gray-200" />
                            <button type="button" @click="toggleComposerExpanded" :aria-pressed="isComposerExpanded"
                                class="flex h-8 items-center gap-1.5 rounded-lg px-2 text-xs text-gray-500 hover:bg-gray-100 transition-colors"
                                v-tooltip="isComposerExpanded ? ctrans('Smaller reply box') : ctrans('Bigger reply box')">
                                <FontAwesomeIcon :icon="isComposerExpanded ? faDownLeftAndUpRightToCenter : faUpRightAndDownLeftFromCenter" class="text-sm" fixed-width aria-hidden="true" />
                                {{ isComposerExpanded ? ctrans("Smaller") : ctrans("Bigger") }}
                            </button>
                        </template>
                    </div>
                    <Button @click="sendMessage" :icon="faPaperPlane" :inject-style="sendButtonStyle"
                        :tooltip="auraShare ? ctrans('Send message: :percent% of it is Aura\'s draft', { percent: Math.round(auraShare * 100) }) : ctrans('Send message')"></Button>
                </div>
            </div>
            <p v-if="aiDraftInEditor" class="mt-1 px-1 text-[11px] text-pink-700">
                {{ aiDraftEdited ? ctrans("Your reply, based on the Aura AI draft") : ctrans("Aura AI draft: read it, change what you need, then send") }}
            </p>
            </div>
            <div v-if="!readOnly && !isTrashed && !isClosed" data-aura-box class="flex min-w-0 flex-col gap-1.5"
                :class="auraNoteBeside || auraOldNote || (auraFollowUpNote && !aiDraftBox?.draft) ? 'basis-56 grow lg:grow-0 lg:basis-2/5' : !aiDraftBox?.draft || !(aiDraftBox?.hasNotes || auraFollowUpNote) ? 'hidden' : auraCollapsed ? 'grow-0 self-stretch' : 'basis-56 grow lg:grow-0 lg:basis-2/5'">
                <button v-if="auraCollapsed && aiDraftBox?.draft" type="button"
                    class="group/aura flex w-7 flex-col items-center gap-2 rounded-xl border border-pink-300 bg-pink-50 py-2 hover:bg-pink-100"
                    v-tooltip="ctrans('Show Aura\'s notes')" :aria-label="ctrans('Show Aura\'s notes')" @click="setAuraCollapsed(false)">
                    <span class="flex w-5 aspect-square shrink-0 items-center justify-center rounded-full border border-pink-300 bg-pink-50 text-pink-500 group-hover/aura:bg-pink-100 group-hover/aura:text-pink-700" aria-hidden="true">
                        <FontAwesomeIcon :icon="faChevronLeftLight" class="h-[10px] leading-none" fixed-width />
                    </span>
                    <span class="rotate-180 text-[11px] font-semibold text-pink-700 [writing-mode:vertical-rl]">Aura</span>
                    <TicketStatusChip v-for="premonition in aiDraftBox.draft.premonitions ?? []" :key="premonition.reference" :ticket="premonition" compact class="text-[11px]" @click.stop />
                    <FontAwesomeIcon v-if="aiDraftBox.draft.staff_note && !aiDraftBox.draft.premonitions?.length" :icon="faExclamationTriangleLight" class="text-[11px] text-pink-600" fixed-width
                        v-tooltip="ctrans('Aura has a note for you before sending')" />
                </button>
                <div v-if="auraNotes.length > 1 && (auraNoteBeside || auraOldNote)" class="flex items-center gap-0.5 px-1 text-[10px] text-pink-700" :aria-label="ctrans('Aura notes in this chat')">
                    <template v-for="(note, position) in auraNotes" :key="note.id">
                        <span v-if="position" class="h-px w-3 bg-pink-300" aria-hidden="true" />
                        <button type="button" data-aura="notes_timeline" class="flex items-center gap-1 rounded-full px-1 py-0.5 hover:bg-pink-100"
                            :class="(pickedAuraNoteId ?? auraNotes[auraNotes.length - 1].id) === note.id ? 'font-semibold text-pink-800' : ''"
                            v-tooltip="note.note" @click="pickedAuraNoteId = position === auraNotes.length - 1 ? null : note.id">
                            <span class="h-2 w-2 rounded-full border border-pink-500" :class="position === auraNotes.length - 1 ? 'bg-pink-500' : 'bg-white'" aria-hidden="true" />
                            {{ position === auraNotes.length - 1 && auraNoteBeside ? ctrans("now") : noteAge(note) }}
                        </button>
                    </template>
                </div>
                <ChatTimelineEvent v-if="pickedAuraNote" :key="`picked-${pickedAuraNote.id}`" :event="pickedAuraNote" folded open class="!py-0" />
                <template v-else>
                <ChatTimelineEvent v-if="auraOldNote" :key="auraOldNote.id" :event="auraOldNote" folded class="!py-0" />
                <ChatTimelineEvent v-if="auraFollowUpNote && !(auraCollapsed && aiDraftBox?.draft)" :event="auraFollowUpNote" beside class="!py-0" />
                <ChatTimelineEvent v-if="auraNoteBeside && auraNoteBeside.id !== auraFollowUpNote?.id" :event="auraNoteBeside" beside class="!py-0" />
                <Button v-if="auraNoteBeside?.note_answer_in && canEndChat" data-aura="close_answer_in" type="tertiary" size="m" class="self-start !border-pink-600 !bg-pink-600 !text-white hover:!bg-pink-700 disabled:!opacity-50"
                    :disabled="closingToAnswerIn" :label="ctrans('Close this chat, answer in the other one')" @click="closeAndAnswerIn(auraNoteBeside.note_answer_in)" />
                </template>
                <ChatAiDraftBox v-show="!(auraCollapsed && aiDraftBox?.draft)" ref="aiDraftBox" inline :own-language-edits="isEmailChat" :session-ulid="chatSession?.ulid" :reply-subject="replySubject"
                    class="min-w-0 flex-1"
                    @use="offerAiDraft" @discarded="clearAiDraft" @disposed="emit('spam-success')" @loaded="followDraft" @jump-to-message="jumpToMessage(unansweredMessageId)"
                    @collapse="setAuraCollapsed(true)" />
            </div>
            </div>
            <p v-if="composerError" role="alert" class="mt-1 px-1 text-xs text-red-600">{{ composerError }}</p>
            <p v-if="carriedOnBy !== null" role="alert" class="mt-1 px-1 text-xs text-amber-700">
                {{ carriedOnBy
                    ? ctrans(":name has carried on this reply. Check the conversation before you send it, so the customer does not get it twice.", { name: carriedOnBy })
                    : ctrans("This reply was sent or carried on elsewhere. Check the conversation before you send it, so the customer does not get it twice.") }}
            </p>
            <p v-else-if="replyDraftSaveFailed" role="alert" class="mt-1 px-1 text-xs text-red-600">
                {{ ctrans("This draft is not saved yet, so colleagues cannot see it. It will be saved when you type again.") }}
            </p>
        </footer>
        </Teleport>

        <ChatFilesDialog v-if="session?.ulid" v-model:visible="isFilesDialogOpen" :session-ulid="session.ulid" :is-whatsapp="false" />

        <TicketModal
            :is-open="isTicketModalOpen"
            :session="session"
            :organisation="currentOrganisation"
            @created="onTicketCreated"
            @close="isTicketModalOpen = false"
        />

        <StaffTaskDialog
            :is-open="isTaskDialogOpen"
            :store-url="session?.ulid ? route('grp.org.chat.agents.sessions.task', [currentOrganisation, session.ulid]) : undefined"
            @created="onTaskCreated"
            @close="isTaskDialogOpen = false"
        />

        <ForwardToColleagueModal
            :is-open="isForwardModalOpen"
            :organisation="currentOrganisation"
            :session-ulid="session?.ulid"
            @close="isForwardModalOpen = false"
        />

        <ForwardByEmailDialog
            v-model:visible="isForwardByEmailOpen"
            :organisation="currentOrganisation"
            :session-ulid="session?.ulid"
        />

        <MoveToShopDialog
            v-model:visible="isMoveToShopOpen"
            :organisation="currentOrganisation"
            :session-ulid="session?.ulid"
            :is-email="isEmailChat"
            @moved="onMovedToShop"
        />

        <!-- Nothing here takes the pointer, so the drag keeps reaching the pane underneath and
             the drop still lands. -->
        <div v-if="isDraggingFile"
            class="pointer-events-none absolute inset-0 z-30 flex items-center justify-center bg-white/75 p-6">
            <div class="flex flex-col items-center gap-2 rounded-xl border-2 border-dashed border-sky-400 bg-white px-10 py-8 shadow-sm">
                <FontAwesomeIcon :icon="faPaperclip" class="text-2xl text-sky-500" fixed-width />
                <div class="text-sm font-medium text-gray-700">{{ ctrans("Drop the files here") }}</div>
                <div class="text-xs text-gray-400">
                    {{ ctrans("Images, documents, spreadsheets and zip files, up to 30 at a time, 100MB each") }}
                </div>
            </div>
        </div>
    </div>
</template>
<style scoped>
.aura-tag {
    background: linear-gradient(110deg, #db2777, #c026d3, #a855f7, #ec4899, #db2777);
    background-size: 300% 100%;
    animation: aura-tag-flow 6s linear infinite;
}

.aura-tag-angry {
    background-image: linear-gradient(110deg, #dc2626, #f97316, #ef4444, #e11d48, #dc2626);
    animation-duration: 2s;
}

@keyframes aura-tag-flow {
    to {
        background-position: 300% 0;
    }
}

.aura-tag-off {
    background: #e5e7eb;
    color: #6b7280;
    animation: none;
    filter: grayscale(1);
}

.aura-zz span {
    position: absolute;
    left: 0;
    bottom: 0;
    font-size: 8px;
    line-height: 1;
    opacity: 0;
    animation: aura-zz 3s ease-in-out infinite;
}

.aura-zz span + span {
    left: 4px;
    font-size: 9px;
    animation-delay: 1.5s;
}

@keyframes aura-zz {
    0% {
        transform: translate(0, 2px);
        opacity: 0;
    }
    30% {
        opacity: 0.9;
    }
    100% {
        transform: translate(3px, -7px);
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .aura-tag {
        animation: none;
    }

    .aura-zz span {
        animation: none;
        opacity: 0.8;
    }
}

.menu-item {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    text-align: left;
    gap: 8px;
    padding: 10px 16px;
    width: 100%;
    font-size: 14px;
}

.menu-item:hover {
    background: #f3f4f6;
}


::-webkit-scrollbar {
    width: 5px;
}

::-webkit-scrollbar-thumb {
    background: rgba(0, 0, 0, 0.2);
    border-radius: 4px;
}
</style>
