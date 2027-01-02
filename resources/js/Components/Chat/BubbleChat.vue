<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import { inject, computed, ref, onMounted, onUnmounted, watch } from "vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { readsLanguage } from "@/Composables/useChatTranslation"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faCheckDouble, faExclamationCircle, faLanguage, faRobot, faShieldCheck, faEye, faClock } from "@far"
import { faShare, faFaceSmile, faReply, faLocationDot, faPhone, faCopy, faCircleExclamation, faBullhorn } from "@fortawesome/free-solid-svg-icons"
import axios from "axios"
import { useChatLanguages } from "@/Composables/useLanguages"
import { cleanEmailText } from "@/Composables/cleanEmailText"
import { showEmailBody as shouldShowEmailBody } from "@/Composables/showEmailBody"
import PreviewableImage from "@/Components/Utils/PreviewableImage.vue"
import { ctrans } from "@/Composables/useTrans"
import EmailBody from "@/Components/Chat/EmailBody.vue"
import ChatTimelineEvent from "@/Components/Chat/ChatTimelineEvent.vue"
import AudioPlayer from "@/Components/Chat/AudioPlayer.vue"
import { formatWhatsappMarkup, stripPictureTokens } from "@/Composables/useWhatsappMarkup"
import { useCopyText } from "@/Composables/useCopyText"
import FlagWrongButton from "@/Components/Chat/FlagWrongButton.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"

type SenderType = "guest" | "user" | "agent" | "system" | "system_campaign" | "system_notification"
type MessageStatus = "sending" | "sent" | "failed"
type ViewerType = "user" | "agent"

interface ChatAttachment {
    id: number
    is_image: boolean
    is_inline?: boolean
    media_url: {
        original: string
        webp?: string
        mime?: string
        name?: string
        size?: number
    } | null
    original_url: string
    file_name: string
    file_size: number
    file_mime: string
    download_route: {
        url: string
    }
}

interface Message {
    is_offline_message: boolean
    sender_type: SenderType
    message_text: string
    html_body?: string | null
    has_embedded_pictures?: boolean
    created_at: string
    media_url?: {
        original: string
        mime: string
        name?: string
        size?: number
    } | null
    message_type?: "text" | "image" | "file"
    file_name?: string | null
    file_mime?: string | null
    file_size?: number | null
    download_route?: {
        url: string
    } | null
    attachments?: ChatAttachment[]
    is_read?: boolean
    is_rescued_from_spam?: boolean
    spam_rescue_kind_label?: string | null
    is_possible_scam?: boolean
    metadata?: Record<string, any> | null
    replied_to?: {
        id: number
        message_text?: string | null
        message_type?: string
        sender_type?: string
        file_name?: string | null
    } | null
    id?: number
    sender_name?: string | null
    _status?: MessageStatus
    _error?: string
    original?: Translation
    translations?: Translation[]
    edited_at?: string | null
    is_redacted?: boolean
    is_attachment_redacted?: boolean
    is_retracted?: boolean
    retracted_at?: string | null
    retraction_reason?: string | null
    retracted_count?: number
    is_ai_generated?: boolean | null
    is_validated?: boolean | null
    is_verifiable_image?: boolean
    ai_verification?: {
        model_verdict: boolean
        confidence: number
        reasoning: string
    } | null
    reactions?: ReactionGroup[]
}

interface ReactionReactor {
    type: string
    id: number | null
}

interface ReactionGroup {
    emoji: string
    count: number
    reactors: ReactionReactor[]
}

interface Translation {
    language_flag: any
    chat_translation_id: number
    language_id: number
    translated_text: string
    language_name: string
    language_code: string
    text: string
}

import { formatChatTime } from "@/Composables/chatTime"

interface MailPerson {
    address: string | null
    name: string | null
}

const props = defineProps<{
    message: Message
    viewerType: ViewerType
    agentName?: string | null
    contactName?: string | null
    canEdit?: boolean
    canResendEmail?: boolean
    readonly?: boolean
    sessionUlid?: string | null
    reactionUrlBase?: string
    apiBase?: string
    viewerReactorId?: number | null
    canReply?: boolean
    formatMarkup?: boolean
    translateUrlBase?: string
    disableImageVerification?: boolean
    flagChannel?: "chat" | "whatsapp"
    mail?: boolean
    mailCollapsed?: boolean
    mailFoldAll?: { open: boolean, at: number } | null
    mailSubject?: string
    threadSubject?: string
    forwardable?: boolean
    translateAll?: boolean
    mailRecipient?: MailPerson | null
}>()

const emit = defineEmits<{
    (e: "retract-message", payload: { id: number; reason: string }): void
    (e: "redact-message", payload: { id: number; fragment: string }): void
    (e: "redact-attachment", payload: { id: number }): void
    (e: "load-pending-attachments", payload: { id: number }): void
    (e: "reply", message: Message): void
    (e: "jump-to-message", id: number): void
    (e: "resend", message: Message): void
    (e: "resend-email", payload: { id: number }): void
    (e: "forward"): void
}>()

const RETRACT_WINDOW_MS = 30 * 60 * 1000

const isWithinRetractWindow = computed(() =>
    props.canEdit === true &&
    props.viewerType === "agent" &&
    props.message.sender_type === "agent" &&
    (props.message.message_type ?? "text") === "text" &&
    !!props.message.id &&
    props.message._status !== "sending" &&
    props.message._status !== "failed" &&
    Date.now() - new Date(props.message.created_at).getTime() < RETRACT_WINDOW_MS
)

// A message taken back is gone for the customer but stays here, so whoever reads the
// conversation next sees both that it was said and that it was withdrawn.
const isRetracted = computed(() => props.message.is_retracted === true)

const isRetractableMessage = computed(() => isWithinRetractWindow.value && !isRetracted.value)

const retractedTime = computed(() =>
    props.message.retracted_at ? formatChatTime(new Date(props.message.retracted_at).getTime()) : null
)

// Anybody working the conversation can strike out a card number or a password, whoever
// wrote it and however long ago: leaving it sitting there is the bigger risk.
const isRedactableMessage = computed(() =>
    props.canEdit === true &&
    props.viewerType === "agent" &&
    (props.message.message_type ?? "text") === "text" &&
    !!props.message.id &&
    !isRetracted.value &&
    props.message._status !== "sending" &&
    props.message._status !== "failed"
)

const redactSelection = () => {
    const fragment = (window.getSelection()?.toString() ?? "").trim()

    if (!fragment) {
        emit("redact-message", { id: props.message.id!, fragment: "" })
        return
    }

    emit("redact-message", { id: props.message.id!, fragment })
    window.getSelection()?.removeAllRanges()
}

// A fixed list so the line the customer reads is translated and worded the same whoever
// sends it. The values match ChatRetractionReasonEnum.
const RETRACTION_REASONS = [
    { value: "wrong_conversation", label: ctrans("Meant for another conversation") },
    { value: "explaining", label: ctrans("I will explain myself") },
]

const choosingRetractionReason = ref(false)

const retractWithReason = (reason: string) => {
    choosingRetractionReason.value = false
    emit("retract-message", { id: props.message.id!, reason })
}

const layout: any = inject("layout", {})
const baseUrl = layout?.appUrl ?? ""

const currentOrganisation = computed(
    () => String((route().params as Record<string, any>)?.organisation ?? "aw")
)

const { languages, fetchLanguages, getLanguageIdByCode } = useChatLanguages(baseUrl)

// A campaign message went out from this side of the conversation, so to an agent it reads
// as one of theirs; to the customer it is an ordinary incoming message.
const isCampaign = computed(() => props.message.sender_type === "system_campaign")

// An automatic answer that went out by email is a mail the customer received, not a note in the timeline.
const isMailedNotice = computed(() => !!props.mail && props.message.sender_type === "system" && !!props.message.metadata?.gmail_message_id)

const isFromViewer = computed(() => {
    if (props.viewerType === "agent") {
        return ["agent", "system_campaign", "system_notification"].includes(props.message.sender_type) || isMailedNotice.value
    }

    return ["user", "guest"].includes(props.message.sender_type)
})

const isSending = computed(() => props.message._status === "sending")

const shouldHideTranslationBlock = computed(() =>
    props.viewerType === "user" &&
    props.message.sender_type === "user"
)

const canShowTranslation = computed(() => {
    if (
        props.viewerType === "user" &&
        props.message.sender_type === "guest"
    ) {
        return false
    }

    return true
})

// In the agent console ours is a light tint of the organisation's colour: the actions living on
// it (redact, take back, the ticks) are dark text, which a full brand fill cannot be trusted to
// carry. The customer widget keeps the brand fill.
const bubbleClass = computed(() => ({
    "bubble-own-agent": isFromViewer.value && !isRetracted.value && props.viewerType === "agent",
    "bubble-primary": isFromViewer.value && !isRetracted.value && props.viewerType !== "agent",
    "bubble-secondary": !isFromViewer.value && !isRetracted.value,
    "bg-gray-100 text-gray-400 border border-dashed border-gray-300 italic": isRetracted.value,
}))

const time = computed(() => formatChatTime(new Date(props.message.created_at).getTime()))

// WhatsApp reports a full delivery lifecycle (sent → delivered → read); website
// chat only knows read/unread, so it keeps the original two-state tick.
const waStatus = computed<string | null>(() => props.message.metadata?.wa_status ?? null)

const isFailed = computed(() => waStatus.value === "failed" || props.message._status === "failed")

const readIcon = computed(() => {
    if (isFailed.value) {
        return faExclamationCircle
    }

    if (waStatus.value) {
        return ["delivered", "read"].includes(waStatus.value) ? faCheckDouble : faCheck
    }

    return props.message.is_read ? faCheckDouble : faCheck
})

const readIconClass = computed(() => {
    if (isFailed.value) {
        return props.viewerType === "agent" ? "text-red-500" : "text-red-300"
    }

    return waStatus.value === "read" ? "text-sky-400" : ""
})

const reactionError = ref<string | null>(null)

// An email reply is sent by a job a moment after the agent presses Send: until Gmail takes it the
// reply is only waiting, and when Gmail refuses it every time the agent must hear it here (INI-144).
const EMAIL_UNCONFIRMED_AFTER_MS = 15 * 60 * 1000

const emailState = computed<"failed" | "sent" | "sending" | "unconfirmed" | null>(() => {
    if (!props.mail || props.message.sender_type !== "agent" || props.message._status === "sending" || props.message._status === "failed" || !props.message.id) {
        return null
    }

    const metadata = props.message.metadata ?? {}

    if (metadata.gmail_message_id) return "sent"
    if (metadata.email_send_failed) return "failed"

    const queuedAt = new Date(metadata.email_resent_at ?? props.message.created_at).getTime()

    return Date.now() - queuedAt > EMAIL_UNCONFIRMED_AFTER_MS ? "unconfirmed" : "sending"
})

const emailStateLabel = computed(() => ({
    failed: ctrans("Not sent: :reason", { reason: props.message.metadata?.email_send_failed?.reason ?? "" }),
    sent: ctrans("Sent: Gmail took it"),
    sending: ctrans("Sending by email…"),
    unconfirmed: ctrans("Not confirmed by Gmail yet"),
}[emailState.value ?? "sent"]))

const isResending = ref(false)
watch(() => props.message.metadata?.email_send_failed, () => (isResending.value = false))

const resendEmail = () => {
    isResending.value = true
    emit("resend-email", { id: props.message.id! })
}

// Meta's own error titles ("Message undeliverable") don't tell an agent what to do next.
const WHATSAPP_FAILURE_REASONS: Record<number, string> = {
    131026: "WhatsApp could not deliver to this number. It may not be on WhatsApp, or the customer's app needs updating. Try phone or email",
    131047: "the customer has not messaged in 24 hours, so WhatsApp only allows a template",
    131049: "WhatsApp limits how many business messages a customer gets. Try again tomorrow or contact them another way",
    131050: "the customer has turned off marketing messages from us on WhatsApp",
    131056: "too many messages to this customer in a short time. Wait a moment and try again",
    130472: "WhatsApp held it back for a Meta experiment on this number. Contact them another way",
    130497: "WhatsApp does not let us message numbers in this customer's country",
    132000: "the template details do not match what WhatsApp approved",
    132001: "WhatsApp does not have this template in this language",
}

const readIconLabel = computed(() => {
    if (isFailed.value) {
        const waError = props.message.metadata?.wa_error
        const reason = WHATSAPP_FAILURE_REASONS[waError?.code] ?? waError?.message

        return reason ? ctrans("Failed to send: :reason", { reason: ctrans(reason) }) : ctrans("Failed to send")
    }

    return waStatus.value ? ctrans(waStatus.value) : ""
})

const agentDisplayName = computed(() => {
    return props.agentName ?? ctrans("Agent")
})

const showSenderLabel = computed(() =>
    props.viewerType === "agent" && props.message.sender_type !== "system"
)

const firstName = (name?: string | null): string =>
    (name ?? "").trim().split(/\s+/)[0] || ""

const senderLabel = computed(() => {
    if (isCampaign.value) {
        return ctrans("Campaign")
    }

    if (props.message.sender_type === "agent") {
        const fullName = props.message.sender_name ?? props.agentName ?? layout?.user?.contact_name ?? ctrans("Agent")
        return firstName(fullName) || ctrans("Agent")
    }
    return props.contactName ?? ctrans("Customer")
})

// A status notice is a timeline marker, not something anyone replies to or reacts to,
// so it renders as the same chip the event stream uses.
const isSystemNotice = computed(() => props.message.sender_type === "system" && !isMailedNotice.value)

const AUTOMATED_METADATA_KEYS = ["automated", "ai_answered_at", "claim_details_asked_at", "out_of_hours_replied_at", "asked_if_customer", "greeted_at", "greeting", "window_nudged_at", "merlin_answered_at", "after_hours_answered_at"]

const flagUrl = computed(() => {
    const metadata = props.message.metadata ?? {}
    if (!props.flagChannel || props.viewerType !== "agent" || !props.message.id || !AUTOMATED_METADATA_KEYS.some((key) => metadata[key])) {
        return null
    }

    return route("grp.chat.ai.sent.flag", [props.flagChannel, props.message.id])
})

// To an agent a promotion is a footnote in the conversation, not part of it: it starts folded
// to one line so the customer's own messages stand out, and opens on click.
const isPromotionFolded = ref(props.viewerType === "agent" && props.message.sender_type === "system_campaign")
const promotionLabel = computed(() =>
    props.message.metadata?.template
        ? `${ctrans("Promotion")}: ${props.message.metadata.template}`
        : ctrans("Promotion")
)

// Quoting is opt-in: only channels that can carry a reply upstream ask for the button.
const canReplyToMessage = computed(() => props.canReply === true && !!props.message.id)

const quotedLabel = computed(() => {
    const quoted = props.message.replied_to

    if (!quoted) return ""

    if (quoted.message_text) return stripPictureTokens(quoted.message_text)

    return quoted.file_name || ctrans(quoted.message_type === "image" ? "Photo" : "Attachment")
})

const adReferral = computed(() => props.message.metadata?.wa_referral ?? null)
const adReferralImage = computed(() => adReferral.value?.thumbnail_url || adReferral.value?.image_url || null)
const isAdReferralImageBroken = ref(false)

const quotedAuthor = computed(() =>
    props.message.replied_to?.sender_type === "agent"
        ? props.agentName ?? ctrans("Agent")
        : props.contactName ?? ctrans("Customer")
)

const isFile = computed(() => props.message.message_type === "file")

const fileMime = computed(() => props.message.file_mime ?? props.message.media_url?.mime ?? "")

const attachmentList = computed<ChatAttachment[]>(() => {
    // A picture the email already shows in its own body is not listed again underneath it,
    // where it would read as a second, separate photograph. With the body folded away behind a
    // summary, the list is the only place left to see it.
    if (props.message.attachments?.length) {
        return props.message.attachments.filter((attachment) => !(attachment.is_inline && isShowingEmailBody.value))
    }

    if (!props.message.media_url && !props.message.download_route) return []

    return [{
        id: props.message.id ?? 0,
        is_image: props.message.message_type === "image",
        media_url: props.message.media_url ?? null,
        original_url: props.message.media_url?.original ?? "",
        file_name: props.message.file_name ?? "",
        file_size: props.message.file_size ?? 0,
        file_mime: props.message.file_mime ?? "",
        download_route: props.message.download_route ?? { url: "" },
    }]
})

const isAttachmentRedactable = computed(() =>
    props.canEdit === true &&
    props.viewerType === "agent" &&
    !!props.message.id &&
    !isRetracted.value &&
    props.message.is_attachment_redacted !== true &&
    (attachmentList.value.length > 0 || !!props.message.attachments?.length || props.message.has_embedded_pictures === true)
)

const attachmentMime = (attachment: ChatAttachment) => attachment.file_mime ?? attachment.media_url?.mime ?? ""

const isAttachmentAudio = (attachment: ChatAttachment, index: number) =>
    attachmentMime(attachment).startsWith("audio/") || (index === 0 && props.message.metadata?.wa_type === "audio")

const isAttachmentVideo = (attachment: ChatAttachment, index: number) =>
    attachmentMime(attachment).startsWith("video/") || (index === 0 && props.message.metadata?.wa_type === "video")

const attachmentInlineUrl = (attachment: ChatAttachment): string | null => {
    const url = attachment.download_route?.url
    if (!url) return null
    return url + (url.includes("?") ? "&" : "?") + "inline=1"
}

const sizeLabel = (bytes: number) => {
    if (!bytes) return null
    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`
}

const attachmentSizeLabel = (attachment: ChatAttachment) => sizeLabel(Number(attachment.file_size ?? 0))

const mediaFailure = computed(() => {
    const failure = props.message.metadata?.wa_media_failure
    if (!failure || props.message.download_route) return null

    return {
        fileName: props.message.metadata?.wa_payload?.filename ?? null,
        size: sizeLabel(Number(failure.size ?? 0)),
        text: failure.reason === "too_large"
            ? ctrans("Too large to receive, the limit is :limit", { limit: `${Math.round(failure.limit / 1048576)}\u00A0MB` })
            : ctrans("The file could not be downloaded"),
    }
})

const attachmentIcon = (attachment: ChatAttachment) => {
    const mime = attachmentMime(attachment)
    if (mime.includes("pdf")) return "📕"
    if (mime.includes("excel") || mime.includes("spreadsheet")) return "📊"
    if (mime.startsWith("audio/")) return "🎧"
    if (mime.startsWith("video/")) return "🎬"
    return "📄"
}

// Ogg/Opus voice notes are sometimes sniffed as `application/ogg`, so the WhatsApp
// message type is trusted alongside the stored mime.
const isAudio = computed(() =>
    isFile.value &&
    (fileMime.value.startsWith("audio/") || props.message.metadata?.wa_type === "audio")
)

// WhatsApp voice notes arrive as ordinary audio with a `voice` flag; naming them
// as such reads better than "whatsapp-<media id>.ogg".
const audioLabel = computed(() =>
    props.message.metadata?.wa_payload?.voice
        ? ctrans("Voice message")
        : props.message.file_name ?? ctrans("Audio")
)

// Images go through imgproxy, but everything else is streamed by the download route.
// `inline=1` makes the browser play it in place rather than save it.
const inlineUrl = computed(() => {
    const url = props.message.download_route?.url

    if (!url) return null

    return url + (url.includes("?") ? "&" : "?") + "inline=1"
})

const isVideo = computed(() =>
    isFile.value &&
    (fileMime.value.startsWith("video/") || props.message.metadata?.wa_type === "video")
)

const fileSizeLabel = computed(() => {
    const bytes = Number(props.message.file_size ?? 0)

    if (!bytes) return null

    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`
})

const fileIcon = computed(() => {
    const mime = fileMime.value

    if (mime.includes("pdf")) return "📕"
    if (mime.includes("excel") || mime.includes("spreadsheet")) return "📊"
    if (mime.startsWith("audio/")) return "🎧"
    if (mime.startsWith("video/")) return "🎬"
    return "📄"
})

const isOpening = ref(false)

const openFile = (attachment?: ChatAttachment) => {
    if (isOpening.value) return

    isOpening.value = true

    const url = attachment ? attachment.download_route?.url : props.message.download_route?.url
    if (url) {
        window.open(url, "_blank")
    }

    setTimeout(() => {
        isOpening.value = false
    }, 1500)
}

// feature translation
const localMessage = ref<Message | null>(null)
const selectedLanguage = ref("")
const isTranslating = ref<boolean>(false)
const showTranslation = ref(true)

// An agent reads in their own language, which the account already knows. Asking them to pick
// it from a list of every language we support, every time, on every message, was asking a
// question with one answer.
const selectedLanguageId = computed(() =>
    getLanguageIdByCode(selectedLanguage.value) || layout.user?.chat_language_id || layout.user?.language_id || null
)

const activeMessage = computed<Message>(() => {
    return localMessage.value ?? props.message
})

const displayText = computed(() => {
    if (props.message.sender_type === "system") {
        return ctrans(props.message.message_text)
    }

    // An email body reaches us as text with its stylesheet still in it, so it is cleaned here
    // rather than shown raw. Ordinary chat has nothing to clean and passes through untouched.
    return cleanEmailText(activeMessage.value.original?.text || props.message.message_text)
})

const QUOTED_MAIL = /\n[ \t>]*(-{2,}\s*(Original Message|Mensaje original|Ursprüngliche Nachricht|Pôvodná správa|Původní zpráva)|(On|El|Am|Le|Il|Op|Dňa|Dne|W dniu)\s[^\n]*\d[^\n]*(wrote|escribió|schrieb|a écrit|ha scritto|schreef|napísal|napsal|napisał)\s*:|(From|De|Von|Od|Da|Van|Från|Fra)\s*:[^\n]*\n[ \t>]*(Sent|Enviado|Gesendet|Odoslané|Odesláno|Envoyé|Inviato|Verzonden|Skickat|Sendt|Date|Datum)\s*:)/i
const quotedMailAt = computed(() => props.mail ? displayText.value.search(QUOTED_MAIL) : -1)
const showQuotedMail = ref(false)
const quotedTranslationAt = computed(() => (latestTranslation.value?.translated_text ?? "").search(QUOTED_MAIL))
const mailHasTranslation = computed(() => props.mail && canShowTranslation.value && !writtenAs.value && !!latestTranslation.value && !shouldHideTranslationBlock.value)
const shownText = computed(() => quotedMailAt.value > 0 && !showQuotedMail.value ? displayText.value.slice(0, quotedMailAt.value).trimEnd() : displayText.value)
const formattedText = computed(() => formatWhatsappMarkup(shownText.value, props.message.sender_type === "agent"))

const showEmailBody = computed(() => shouldShowEmailBody(props.message))
const mailShowsTranslation = computed(() => mailHasTranslation.value && showTranslation.value)

const customerPage = computed(() => {
    const url = props.message.metadata?.page_url
    if (!url || props.viewerType !== "agent") return null
    const label = [props.message.metadata?.page_code, props.message.metadata?.page_title].filter(Boolean).join(" · ")
    let path = url
    try {
        path = new URL(url).pathname
    } catch {}
    return { url, label: label || path }
})

const aiSummary = computed<string | null>(() => (props.message.metadata as any)?.ai_summary ?? null)
const emailSummary = computed<string | null>(() => props.mail ? null : aiSummary.value)
const showFullEmail = ref(true)

const isShowingEmailBody = computed(() => showEmailBody.value && !(emailSummary.value && !showFullEmail.value))

// Customers put the order reference in the subject line, so it is the first thing read.
const emailSubject = computed(() => props.mail ? "" : (props.message.metadata?.email_subject || "").trim())

// An email conversation reads like a mail client: each message a card with who wrote it to whom,
// older ones folded to a line so a long thread can be scanned, as staff were used to in Gmail.
const mailTitle = computed(() => props.mailSubject || (props.threadSubject ? `Re: ${props.threadSubject.replace(/^(re|fw|fwd|aw|odp|sv)\s*:\s*/i, "")}` : ""))
const mailSender = computed(() => {
    return (!isFromViewer.value && mailFrom.value.address) || mailPersonLabel(mailFrom.value) || senderLabel.value
})
const isMailFolded = ref(!!props.mailCollapsed)
watch(() => props.mailCollapsed, (collapsed) => isMailFolded.value = !!collapsed)
watch(() => props.mailFoldAll?.at, () => {
    if (props.mailFoldAll) isMailFolded.value = !props.mailFoldAll.open
})

const toggleMailFold = () => {
    if (!props.mail || window.getSelection()?.toString()) return
    isMailFolded.value = !isMailFolded.value
}

const mailPersonLabel = (person: MailPerson) => person.name || person.address || ""

const mailFrom = computed<MailPerson>(() => {
    const from = props.message.metadata?.email_from
    if (from?.address) return from

    if (isMailedNotice.value) return { name: ctrans("Automatic reply"), address: null }

    return isFromViewer.value
        ? { name: props.message.sender_name ?? props.agentName ?? null, address: null }
        : { name: props.contactName ?? null, address: props.mailRecipient?.address ?? null }
})

const mailTo = computed<MailPerson[]>(() => {
    const to = props.message.metadata?.email_to
    if (Array.isArray(to) && to.length) return to

    return isFromViewer.value && props.mailRecipient?.address ? [props.mailRecipient] : []
})

const mailCc = computed<MailPerson[]>(() => props.message.metadata?.email_cc ?? [])

const mailSnippet = computed(() => (mailShowsTranslation.value ? latestTranslation.value!.translated_text : shownText.value).replace(/\s+/g, " ").trim())

const writtenAs = computed(() => {
    const original = props.message.original?.text?.trim()

    return props.mail && isFromViewer.value && showEmailBody.value && original && original !== props.message.message_text?.trim() ? original : null
})

const location = computed(() => {
    if (props.message.metadata?.wa_type !== "location") return null

    const payload = props.message.metadata?.wa_payload
    const latitude = Number(payload?.latitude)
    const longitude = Number(payload?.longitude)

    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return null

    return {
        latitude,
        longitude,
        name: payload?.name || ctrans("Shared location"),
        address: payload?.address || `${latitude.toFixed(5)}, ${longitude.toFixed(5)}`,
    }
})

const sharedContacts = computed(() => {
    if (props.message.metadata?.wa_type !== "contacts") return []

    const payload = props.message.metadata?.wa_payload

    if (!Array.isArray(payload)) return []

    return payload.map((contact: any, index: number) => {
        const name = contact?.name?.formatted_name
            || [contact?.name?.first_name, contact?.name?.last_name].filter(Boolean).join(" ")
            || ctrans("Shared contact")

        return {
            key: `${index}-${name}`,
            name,
            initial: name.trim().charAt(0).toUpperCase(),
            phones: (contact?.phones ?? []).map((phone: any) => ({
                number: phone?.phone,
                label: phone?.type,
            })).filter((phone: any) => !!phone.number),
        }
    })
})

// WhatsApp delivers no content for these, so the bubble states what arrived rather than
// pretending the customer wrote that sentence.
const isUnsupportedMessage = computed(() => props.message.metadata?.wa_type === "unsupported")

const MAP = { tile: 256, zoom: 16, width: 240, height: 112 }

/**
 * Painting the map from raw tiles rather than OpenStreetMap's embed keeps its chrome —
 * the report link, donation banner and zoom buttons — out of a bubble that has no room
 * for them, and needs no API key the way a hosted static-map service would.
 */
const mapTiles = computed(() => {
    if (!location.value) return []

    const count = 2 ** MAP.zoom
    const latitude = (location.value.latitude * Math.PI) / 180
    const worldX = ((location.value.longitude + 180) / 360) * count * MAP.tile
    const worldY =
        ((1 - Math.log(Math.tan(latitude) + 1 / Math.cos(latitude)) / Math.PI) / 2) * count * MAP.tile

    // Offset of the visible box within the world, so the pin lands dead centre.
    const originX = worldX - MAP.width / 2
    const originY = worldY - MAP.height / 2

    const tiles = []

    for (let x = Math.floor(originX / MAP.tile); x <= Math.floor((originX + MAP.width - 1) / MAP.tile); x++) {
        for (let y = Math.floor(originY / MAP.tile); y <= Math.floor((originY + MAP.height - 1) / MAP.tile); y++) {
            if (y < 0 || y >= count) continue

            tiles.push({
                key: `${x}-${y}`,
                src: `https://tile.openstreetmap.org/${MAP.zoom}/${((x % count) + count) % count}/${y}.png`,
                left: x * MAP.tile - originX,
                top: y * MAP.tile - originY,
            })
        }
    }

    return tiles
})

const locationMapsUrl = computed(() =>
    location.value
        ? `https://www.google.com/maps/search/?api=1&query=${location.value.latitude},${location.value.longitude}`
        : ""
)

const canTranslate = computed(() =>
    props.viewerType === "agent" &&
    !isUnsupportedMessage.value &&
    (
        props.message.sender_type === "guest" ||
        props.message.sender_type === "user"
    )
)

const viewerReadsOriginal = computed(() => {
    const code = activeMessage.value.original?.language_code
    return readsLanguage(code) || (!!code && code === layout?.user?.chat_language_code)
})

const latestTranslation = computed<Translation | null>(() => {
    const list = activeMessage.value.translations
    if (!Array.isArray(list) || list.length === 0) return null
    if (canTranslate.value && selectedLanguageId.value) {
        return list.find((translation) => translation.language_id === selectedLanguageId.value) ?? null
    }
    return list[list.length - 1]
})

const isLongText = computed(() =>
    latestTranslation.value?.translated_text.length
        ? latestTranslation.value.translated_text.length > 120
        : false
)

const isOwnAgentMessage = computed(() => props.viewerType === "agent" && props.message.sender_type === "agent")

const translationDirection = computed(() => {
    const target = latestTranslation.value?.language_code
    const source = activeMessage.value.original?.language_code

    return source && target && source !== target ? `${source} → ${target}` : latestTranslation.value?.language_name ?? ""
})

watch(latestTranslation, () => {
    // The agent sees what they wrote beside what the customer got (INI-147).
    showTranslation.value = isOwnAgentMessage.value || !!localMessage.value || (!isLongText.value && (!props.mail || !!props.translateAll))
}, { immediate: true })

const translateMessage = async () => {
    if (!props.message.id || !selectedLanguageId.value) return

    isTranslating.value = true

    try {
        const { data } = await axios.post(
            `${baseUrl}${props.translateUrlBase ?? "/app/api/chats/messages"}/${props.message.id}/translate`,
            {
                target_language_id: selectedLanguageId.value,
            }
        )

        const translations = data?.data?.translations
        if (!Array.isArray(translations) || translations.length === 0) return

        const requestedTranslation = translations.find((translation: Translation) => translation.language_id === selectedLanguageId.value)
            ?? translations[translations.length - 1]

        localMessage.value = {
            ...props.message,
            translations: [requestedTranslation],
        }

        showTranslation.value = true
    } catch (e) {
        console.error("Translate failed", e)
    } finally {
        isTranslating.value = false
    }
}

// feature verify image
const isVerifyingImage = ref(false)
const verifyImageError = ref<string | null>(null)

// The verify route resolves a website ChatMessage, so a WhatsApp id would land on an
// unrelated row. Opting out here rather than relying on the resource omitting the flag,
// which would arm the button the moment that field is copied across.
const canVerifyImage = computed(() =>
    props.viewerType === "agent" &&
    !props.disableImageVerification &&
    props.message.message_type === "image" &&
    !!props.message.is_verifiable_image &&
    activeMessage.value.is_validated == null
)

// feature hover toolbar (quick reactions) — persisted per message reactor
const showHoverToolbar = computed(() => !props.readonly && !props.mail && !!props.message.id)
const quickReactions = ["✅", "👀", "👏"] as const

const reactionState = ref<ReactionGroup[]>([])

watch(
    () => props.message.reactions,
    (val) => {
        reactionState.value = Array.isArray(val)
            ? val.map((g) => ({ emoji: g.emoji, count: g.count, reactors: [...g.reactors] }))
            : []
    },
    { immediate: true, deep: true }
)

const isMyReactor = (reactor: ReactionReactor): boolean => {
    if (props.viewerType === "agent") {
        return reactor.type === "agent" && reactor.id === (props.viewerReactorId ?? null)
    }
    return reactor.type !== "agent"
}

const hasMyReaction = (group: ReactionGroup): boolean =>
    group.reactors.some(isMyReactor)

const myReactedEmojis = computed(
    () => new Set(reactionState.value.filter(hasMyReaction).map((g) => g.emoji))
)

const myReactorStub = (): ReactionReactor =>
    props.viewerType === "agent"
        ? { type: "agent", id: props.viewerReactorId ?? null }
        : { type: "__me__", id: null }

const applyOptimisticToggle = (emoji: string): void => {
    const group = reactionState.value.find((g) => g.emoji === emoji)

    if (group && hasMyReaction(group)) {
        const idx = group.reactors.findIndex(isMyReactor)
        if (idx !== -1) {
            group.reactors.splice(idx, 1)
            group.count = Math.max(0, group.count - 1)
        }
        if (group.count === 0) {
            reactionState.value = reactionState.value.filter((g) => g.emoji !== emoji)
        }
        return
    }

    if (group) {
        group.reactors.push(myReactorStub())
        group.count += 1
        return
    }

    reactionState.value = [
        ...reactionState.value,
        { emoji, count: 1, reactors: [myReactorStub()] },
    ]
}

const isReacting = ref(false)

const toggleReaction = async (emoji: string) => {
    if (!props.message.id || isReacting.value) return

    const previous = reactionState.value.map((g) => ({
        emoji: g.emoji,
        count: g.count,
        reactors: [...g.reactors],
    }))

    applyOptimisticToggle(emoji)
    isReacting.value = true

    reactionError.value = null
    try {
        const { data } = await axios.post(
            `${props.apiBase ?? ""}${props.reactionUrlBase ?? "/app/api/chats/messages"}/${props.message.id}/reactions`,
            {
                emoji,
                reactor: props.viewerType === "agent" ? "agent" : "customer",
                session_ulid: props.sessionUlid ?? undefined,
            }
        )

        const serverReactions = data?.data?.reactions
        reactionState.value = Array.isArray(serverReactions)
            ? serverReactions.map((g: ReactionGroup) => ({ emoji: g.emoji, count: g.count, reactors: [...g.reactors] }))
            : reactionState.value
    } catch (e) {
        reactionState.value = previous
        reactionError.value = ctrans("Could not update reaction.")
    } finally {
        isReacting.value = false
    }
}

// full emoji picker for "Add reaction" — reuses the persisted toggleReaction
const isEmojiPickerOpen = ref(false)
const emojiPickerRef = ref<HTMLElement | null>(null)
const emojiPalette = [
    "😀", "😃", "😄", "😁", "😆", "😅", "🤣", "😂", "🙂", "🙃",
    "😉", "😊", "😇", "🥰", "😍", "😘", "😗", "😋", "😛", "😜",
    "🤪", "🤨", "🧐", "🤓", "😎", "🥳", "😏", "😒", "😞", "😔",
    "😢", "😭", "😤", "😠", "😡", "🤯", "😳", "🥵", "🥶", "😱",
    "😨", "😰", "😅", "🤗", "🤔", "🤫", "🤭", "🤐", "😴", "🤤",
    "👍", "👎", "👏", "🙌", "🙏", "👀", "🎉", "🔥", "💯", "✅",
]

const selectEmoji = (emoji: string) => {
    toggleReaction(emoji)
    isEmojiPickerOpen.value = false
}

const handleClickOutsideEmojiPicker = (e: MouseEvent) => {
    if (isEmojiPickerOpen.value && emojiPickerRef.value && !emojiPickerRef.value.contains(e.target as Node)) {
        isEmojiPickerOpen.value = false
    }
}

const verifyImage = async () => {
    if (!props.message.id || isVerifyingImage.value) return

    isVerifyingImage.value = true
    verifyImageError.value = null

    try {
        const { data } = await axios.post(
            route("grp.org.chat.agents.messages.verify_image", [currentOrganisation.value, props.message.id])
        )

        if (data?.data) {
            localMessage.value = {
                ...props.message,
                is_ai_generated: data.data.is_ai_generated,
                is_validated: data.data.is_validated,
                ai_verification: data.data.ai_verification ?? null,
            }
        }
    } catch (e: any) {
        console.error("Verify image failed", e)
        verifyImageError.value = (e?.response?.status === 422 && e.response.data?.message) || ctrans("That did not work. Try again.")
    } finally {
        isVerifyingImage.value = false
    }
}

const orderOnCancelledReturns = computed(() => activeMessage.value.metadata?.order_email_on_cancelled_returns ?? null)
const isMakingOrder = ref(false)
const makeOrderError = ref<string | null>(null)

const makeOrderOverCancelledReturns = async () => {
    if (!props.message.id || isMakingOrder.value) return

    isMakingOrder.value = true
    makeOrderError.value = null

    try {
        const { data } = await axios.post(
            route("grp.org.chat.agents.messages.order_over_cancelled_returns", [currentOrganisation.value, props.message.id])
        )
        localMessage.value = { ...activeMessage.value, metadata: data.data.metadata }
    } catch (e: any) {
        makeOrderError.value = e?.response?.data?.message ?? ctrans("The order could not be made.")
    } finally {
        isMakingOrder.value = false
    }
}

const verificationReasoning = computed(() => activeMessage.value.ai_verification?.reasoning ?? "")

watch(() => props.translateAll, (on) => {
    if (!on) {
        showTranslation.value = false
        return
    }
    if (latestTranslation.value) {
        showTranslation.value = true
    } else if (props.viewerType === "agent" && !isUnsupportedMessage.value && props.message.sender_type !== "system" && !isTranslating.value) {
        translateMessage()
    }
}, { immediate: !!props.translateAll })

onMounted(() => {
    if (canTranslate.value) fetchLanguages()
    document.addEventListener("click", handleClickOutsideEmojiPicker)
})

onUnmounted(() => {
    document.removeEventListener("click", handleClickOutsideEmojiPicker)
})

watch(
    () => props.message,
    (val) => (localMessage.value = val),
    { immediate: true }
)

// The conversation's own picker still drives every bubble, for the rare thread somebody wants
// in a third language.
watch(selectedLanguage, async (val) => {
    if (!val) return
    await translateMessage()
})
</script>

<template>
    <div v-if="isSystemNotice" class="w-full flex justify-center">
        <div class="flex flex-col items-center gap-1">
            <ChatTimelineEvent :event="{ description: displayText, created_at: message.created_at, event_type: message.metadata?.email_bounce || message.metadata?.email_not_sent ? 'email_bounce' : null }" />
            <div v-if="message.metadata?.wa_buttons?.length" class="flex gap-1.5">
                <span v-for="title in message.metadata.wa_buttons" :key="title" class="rounded-full border border-gray-300 bg-white px-2.5 py-0.5 text-xs text-gray-600">{{ title }}</span>
            </div>
            <FlagWrongButton v-if="flagUrl" :url="flagUrl" :flagged="!!message.metadata?.flagged_wrong_at" />
        </div>
    </div>

    <div v-else-if="isPromotionFolded" class="w-full flex justify-end">
        <button type="button"
            class="flex items-center gap-1.5 rounded-full border border-gray-200 bg-gray-50 px-3 py-1 text-[11px] text-gray-500 hover:bg-gray-100"
            @click="isPromotionFolded = false">
            <FontAwesomeIcon :icon="faBullhorn" class="text-[10px]" fixed-width />
            <span class="max-w-[260px] truncate">{{ promotionLabel }}</span>
            <span class="opacity-60">{{ time }}</span>
        </button>
    </div>

    <div v-else class="flex flex-col w-full group/msg" :class="mail ? 'items-stretch' : isFromViewer ? 'items-end' : 'items-start'">
        <div class="mb-0.5 text-[11px] text-gray-500 px-1 max-w-[78%]"
            v-if="props.message.sender_type === 'agent' && props.viewerType === 'user'">
            {{ agentDisplayName }} (Agent)
        </div>
        <div class="relative min-w-0 [overflow-wrap:anywhere]" :class="mail ? 'w-full' : isShowingEmailBody ? 'w-full max-w-[90%]' : 'max-w-[70%]'">
            <div v-if="showHoverToolbar"
                class="absolute -top-5 z-20 flex items-center gap-0.5 p-1 rounded-full bg-white border border-gray-200 shadow-lg whitespace-nowrap opacity-0 scale-95 pointer-events-none group-hover/msg:opacity-100 group-hover/msg:scale-100 group-hover/msg:pointer-events-auto transition-all duration-150"
                :class="mail ? 'right-24' : isFromViewer ? 'right-0' : 'left-0'">
                <button
                    v-for="emoji in quickReactions"
                    :key="emoji"
                    type="button"
                    v-tooltip.top="ctrans('React')"
                    class="w-[33px] h-[33px] flex items-center justify-center text-lg rounded-full hover:bg-gray-100 hover:scale-110 transition-all"
                    :class="myReactedEmojis.has(emoji) ? 'bg-[var(--app-accent-soft)] ring-1 ring-[var(--app-accent-muted)]' : ''"
                    @click="toggleReaction(emoji)"
                >
                    {{ emoji }}
                </button>

                <span class="w-px h-5 bg-gray-200 mx-0.5"></span>

                <button v-if="canReplyToMessage" type="button" v-tooltip.top="ctrans('Reply')"
                    class="w-[33px] h-[33px] flex items-center justify-center text-gray-500 rounded-full hover:bg-gray-100 hover:!text-[var(--app-accent)] hover:scale-110 transition-all"
                    @click="emit('reply', message)">
                    <FontAwesomeIcon :icon="faReply" class="text-sm" fixed-width />
                </button>

                <div class="relative" ref="emojiPickerRef">
                    <button type="button" v-tooltip.top="ctrans('Add reaction')"
                        class="w-[33px] h-[33px] flex items-center justify-center text-gray-500 rounded-full hover:bg-gray-100 hover:!text-[var(--app-accent)] hover:scale-110 transition-all"
                        @click="isEmojiPickerOpen = !isEmojiPickerOpen">
                        <FontAwesomeIcon :icon="faFaceSmile" class="text-sm" fixed-width />
                    </button>

                    <div v-if="isEmojiPickerOpen"
                        class="absolute top-full mt-1.5 z-20 w-56 max-h-48 overflow-y-auto grid grid-cols-8 gap-0.5 p-2 rounded-lg bg-white border border-gray-200 shadow-lg"
                        :class="isFromViewer ? 'right-0' : 'left-0'">
                        <button
                            v-for="emoji in emojiPalette"
                            :key="emoji"
                            type="button"
                            class="w-6 h-6 flex items-center justify-center text-base rounded hover:bg-gray-100 transition-colors"
                            :class="myReactedEmojis.has(emoji) ? 'bg-[var(--app-accent-soft)]' : ''"
                            @click="selectEmoji(emoji)"
                        >
                            {{ emoji }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-0.5 text-sm leading-relaxed shadow-sm"
                :class="mail
                    ? ['w-full rounded-lg px-4 py-3', isRetracted ? bubbleClass : 'mail-card', isFromViewer && !isRetracted ? 'mail-card-own' : '']
                    : ['px-3.5 py-2.5 rounded-2xl', bubbleClass, isShowingEmailBody ? 'w-full' : '', showHoverToolbar && viewerType === 'agent' ? 'md:min-w-[260px]' : '']">

            <div v-if="mail" role="button" tabindex="0" :aria-expanded="!isMailFolded" class="flex cursor-pointer items-start gap-3"
                :class="isMailFolded ? '-mx-4 mb-1 border-b border-gray-200 px-4 pb-1' : '-mx-4 mb-2 border-b border-gray-200 px-4 pb-2'"
                @click="toggleMailFold" @keydown.enter.prevent="toggleMailFold">
                <div class="min-w-0 flex-1">
                    <div class="flex min-w-0 items-baseline gap-1.5">
                        <FontAwesomeIcon v-if="isCampaign" :icon="faBullhorn" class="text-[10px] text-gray-400" fixed-width />
                        <span v-if="mailTitle" class="truncate font-semibold text-gray-900">{{ mailTitle }}</span>
                        <template v-else>
                            <span class="truncate font-semibold text-gray-900">{{ mailPersonLabel(mailFrom) || senderLabel }}</span>
                            <span v-if="mailFrom.name && mailFrom.address && !isMailFolded" class="truncate text-xs text-gray-500">&lt;{{ mailFrom.address }}&gt;</span>
                        </template>
                        <button v-if="forwardable" type="button" class="ml-1 inline-flex shrink-0 items-center self-center rounded-md px-1 py-0.5 text-[11px] text-gray-500 hover:bg-gray-100 hover:text-gray-800"
                            v-tooltip="ctrans('Forward the whole conversation')" :aria-label="ctrans('Forward the whole conversation')" @click.stop="emit('forward')">
                            <FontAwesomeIcon :icon="faShare" fixed-width aria-hidden="true" />
                        </button>
                        <button v-if="mailHasTranslation" type="button" :aria-pressed="showTranslation"
                            class="ml-1 inline-flex shrink-0 items-center gap-1 self-center rounded-md px-1.5 py-0.5 text-[11px] text-gray-500 hover:bg-gray-100"
                            :class="showTranslation && !isMailFolded ? 'bg-gray-100 text-gray-800' : ''"
                            @click.stop="isMailFolded ? (isMailFolded = false, showTranslation = true) : (showTranslation = !showTranslation)">
                            <FontAwesomeIcon :icon="faLanguage" fixed-width aria-hidden="true" />
                            {{ translationDirection }} · {{ showTranslation ? ctrans("Show original") : ctrans("Show translation") }}
                        </button>
                        <LoadingIcon v-else-if="mail && isTranslating" class="self-center text-[11px]" />
                    </div>
                    <div v-if="!isMailFolded && (mailTo.length > 1 || mailCc.length)" class="truncate text-xs text-gray-500"
                        :title="[...mailTo, ...mailCc].map((person) => person.address).filter(Boolean).join(', ')">
                        <template v-if="mailTo.length">{{ ctrans("to") }} {{ mailTo.map(mailPersonLabel).join(", ") }}</template>
                        <template v-if="mailCc.length"><span v-if="mailTo.length"> · </span>{{ ctrans("cc") }} {{ mailCc.map(mailPersonLabel).join(", ") }}</template>
                    </div>
                </div>
                <span class="shrink-0 whitespace-nowrap text-xs text-gray-500" :title="new Date(message.created_at).toLocaleString()">
                    <LoadingIcon v-if="isSending" />
                    <span v-else-if="isFailed" class="inline-flex items-center gap-1 font-semibold text-red-600" :title="readIconLabel">
                        <FontAwesomeIcon :icon="faExclamationCircle" fixed-width aria-hidden="true" />
                        {{ ctrans("Not sent") }}
                    </span>
                    <template v-else>
                        <span v-if="isMailFolded && emailState === 'failed'" class="mr-1.5 inline-flex items-center gap-1 font-semibold text-red-600" :title="emailStateLabel">
                            <FontAwesomeIcon :icon="faExclamationCircle" fixed-width aria-hidden="true" />
                            {{ ctrans("Not sent") }}
                        </span>
                        <template v-if="mailTitle">{{ mailSender }} · </template>{{ time }}
                    </template>
                </span>
            </div>

            <div v-if="mail && isMailFolded" role="button" tabindex="0" class="cursor-pointer truncate text-xs text-gray-500" @click="toggleMailFold" @keydown.enter.prevent="toggleMailFold">{{ mailSnippet }}</div>
            <template v-if="!(mail && isMailFolded)">
            <div v-if="showSenderLabel && !mail" class="flex items-center gap-1 text-[11px] font-semibold mb-0.5 opacity-70">
                <FontAwesomeIcon v-if="isCampaign" :icon="faBullhorn" class="text-[10px]" fixed-width />
                {{ senderLabel }}
            </div>

            <!-- Tapping the quote jumps to the message it answers, as WhatsApp does. -->
            <div v-if="message.replied_to" role="button" tabindex="0"
                :title="ctrans('Go to the quoted message')"
                class="mb-1 cursor-pointer rounded-md border-l-[3px] border-current bg-black/5 px-2 py-1 text-[11px] leading-snug opacity-90 transition hover:bg-black/10"
                @click.stop="emit('jump-to-message', message.replied_to.id)"
                @keydown.enter.stop.prevent="emit('jump-to-message', message.replied_to.id)">
                <div class="font-semibold opacity-70">{{ quotedAuthor }}</div>
                <div class="opacity-70 line-clamp-2 break-words">{{ quotedLabel }}</div>
            </div>

            <a v-if="adReferral" :href="adReferral.source_url || undefined" target="_blank" rel="noopener noreferrer"
                class="mb-1 flex w-[260px] max-w-full gap-2 rounded-md border-l-[3px] border-current bg-black/5 px-2 py-1.5 text-[11px] leading-snug transition hover:bg-black/10">
                <img v-if="adReferralImage && !isAdReferralImageBroken" :src="adReferralImage" alt=""
                    class="h-12 w-12 shrink-0 rounded object-cover" @error="isAdReferralImageBroken = true" />
                <div class="min-w-0">
                    <div class="flex items-center gap-1 font-semibold opacity-70">
                        <FontAwesomeIcon :icon="faBullhorn" class="text-[10px]" fixed-width />
                        {{ adReferral.source_type === "post" ? ctrans("From a Facebook or Instagram post") : ctrans("From a Facebook or Instagram ad") }}
                    </div>
                    <div v-if="adReferral.headline" class="font-semibold line-clamp-2 break-words">{{ adReferral.headline }}</div>
                    <div v-if="adReferral.body" class="opacity-70 line-clamp-3 break-words">{{ adReferral.body }}</div>
                </div>
            </a>

            <div v-if="sharedContacts.length" class="mb-1 flex w-[240px] max-w-full flex-col gap-1.5">
                <div v-for="contact in sharedContacts" :key="contact.key"
                    class="rounded-lg border border-black/10 bg-white px-2.5 py-2">
                    <div class="flex items-center gap-2">
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-200 text-[11px] font-semibold text-gray-600">
                            {{ contact.initial }}
                        </span>
                        <span class="min-w-0 truncate text-xs font-semibold text-gray-800">{{ contact.name }}</span>
                    </div>

                    <div v-for="phone in contact.phones" :key="phone.number"
                        class="mt-1.5 flex items-center gap-2 border-t border-gray-100 pt-1.5">
                        <FontAwesomeIcon :icon="faPhone" class="text-[10px] text-gray-400" fixed-width />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-[11px] text-gray-700">{{ phone.number }}</div>
                            <div v-if="phone.label" class="text-[10px] text-gray-400">{{ phone.label }}</div>
                        </div>
                        <button type="button" v-tooltip.top="ctrans('Copy number')" @click="useCopyText(phone.number)"
                            class="shrink-0 rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600">
                            <FontAwesomeIcon :icon="faCopy" class="text-[10px]" fixed-width />
                        </button>
                    </div>
                </div>
            </div>

            <a v-if="location" :href="locationMapsUrl" target="_blank" rel="noopener noreferrer"
                class="mb-1 block w-[240px] max-w-full overflow-hidden rounded-lg border border-black/10 bg-white transition hover:border-black/25">
                <div class="relative h-28 overflow-hidden bg-gray-100">
                    <img v-for="tile in mapTiles" :key="tile.key" :src="tile.src" alt="" loading="lazy"
                        class="absolute max-w-none"
                        :style="{ left: `${tile.left}px`, top: `${tile.top}px`, width: '256px', height: '256px' }" />

                    <FontAwesomeIcon :icon="faLocationDot"
                        class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-full text-xl text-red-500 drop-shadow" fixed-width />

                    <span class="absolute bottom-0 right-0 bg-white/75 px-1 text-[9px] leading-tight text-gray-500">
                        © OpenStreetMap
                    </span>
                </div>

                <div class="flex items-start gap-1.5 px-2.5 py-2">
                    <FontAwesomeIcon :icon="faLocationDot" class="mt-0.5 text-[11px] text-red-500" fixed-width />
                    <div class="min-w-0">
                        <div class="truncate text-xs font-semibold text-gray-800">{{ location.name }}</div>
                        <div class="text-[11px] leading-snug text-gray-500">{{ location.address }}</div>
                    </div>
                </div>
            </a>

            <div v-if="message.is_rescued_from_spam" class="mb-1 flex items-start gap-1.5 rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800">
                <FontAwesomeIcon :icon="faShieldCheck" class="mt-0.5 shrink-0" fixed-width aria-hidden="true" />
                <span>
                    <span v-if="message.is_possible_scam" class="mr-1 rounded bg-red-600 px-1.5 py-0.5 font-semibold text-white">{{ ctrans("Possible scam") }}</span>
                    <span v-if="message.spam_rescue_kind_label" class="font-semibold">{{ message.spam_rescue_kind_label }}.</span>
                    {{ ctrans("Gmail put this email in its spam folder. Aiku brought it in because it looks like a real customer, but its attachments are kept in Gmail for your safety: files in spam can carry viruses or fake invoices. Only open them if you were expecting them.") }}
                </span>
            </div>

            <div v-if="orderOnCancelledReturns && viewerType === 'agent'" class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1 rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800">
                <span v-if="orderOnCancelledReturns.pallet_return">
                    {{ ctrans("Made into :return although PO :order was on cancelled :cancelled.", { return: orderOnCancelledReturns.pallet_return, order: orderOnCancelledReturns.order, cancelled: orderOnCancelledReturns.cancelled_returns.join(", ") }) }}
                </span>
                <template v-else>
                    <span>{{ ctrans("No order was made: PO :order is on cancelled :cancelled. Make it only if the customer wants it again.", { order: orderOnCancelledReturns.order, cancelled: orderOnCancelledReturns.cancelled_returns.join(", ") }) }}</span>
                    <Button v-if="!readonly && message.id" type="tertiary" size="xs" :label="ctrans('Make the order anyway')" :loading="isMakingOrder" data-track="action:order_over_cancelled_returns" @click="makeOrderOverCancelledReturns">
                        <template #icon>
                            <FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <span v-if="makeOrderError" class="w-full text-red-600">{{ makeOrderError }}</span>
                </template>
            </div>

            <div v-if="message.metadata?.gmail_pending_attachments" class="mb-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-500">
                <span class="italic">
                    {{ message.is_rescued_from_spam
                        ? ctrans(":count attachment(s) kept in Gmail for safety", { count: message.metadata.gmail_pending_attachments })
                        : ctrans(":count attachment(s) kept in Gmail, they are added here when you reply", { count: message.metadata.gmail_pending_attachments }) }}
                </span>
                <button v-if="viewerType === 'agent' && !readonly && message.id" type="button"
                    class="font-semibold underline hover:text-gray-700"
                    @click="emit('load-pending-attachments', { id: message.id })">
                    {{ ctrans("Show attachments") }}
                </button>
            </div>

            <template v-if="attachmentList.length && !(attachmentList.length === 1 && isAudio)">
                <template v-for="(attachment, index) in attachmentList" :key="attachment.id ?? index">
                    <!-- Played in place, the way the recipient sees it on WhatsApp. -->
                    <div v-if="isAttachmentVideo(attachment, index) && attachmentInlineUrl(attachment)" class="mb-1 max-w-xs">
                        <video :src="attachmentInlineUrl(attachment)!" controls preload="metadata"
                            class="w-full max-h-64 rounded-lg bg-black object-contain" />
                        <div class="mt-0.5 flex items-center gap-1.5 text-[10px] opacity-60">
                            <span class="truncate">{{ attachment.file_name }}</span>
                            <span v-if="attachmentSizeLabel(attachment)" class="shrink-0">· {{ attachmentSizeLabel(attachment) }}</span>
                        </div>
                    </div>

                    <PreviewableImage v-else-if="attachment.is_image && attachment.media_url" :src="attachment.media_url.webp ?? attachment.media_url.original"
                        imageClass="rounded-lg max-w-full max-h-64 min-h-[96px] min-w-[96px] object-contain cursor-pointer bg-gray-50"
                        class="mb-1 block" />

                    <div v-else @click="openFile(attachment)"
                        class="mb-1 flex items-center gap-3 p-2.5 rounded-lg border border-black/10 bg-white max-w-xs transition"
                        :class="isOpening ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer hover:bg-gray-50'">
                        <div class="text-2xl leading-none">
                            {{ attachmentIcon(attachment) }}
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-medium truncate text-gray-800">
                                {{ attachment.file_name }}
                            </div>
                            <div class="text-[10px] text-gray-500">
                                <span v-if="attachmentSizeLabel(attachment)">{{ attachmentSizeLabel(attachment) }} · </span>{{ ctrans("Click to open") }}
                            </div>
                        </div>
                    </div>
                </template>
            </template>

            <div v-if="mediaFailure" class="mb-1 flex max-w-xs items-center gap-3 rounded-lg border border-black/10 bg-white p-2.5">
                <FontAwesomeIcon :icon="faCircleExclamation" class="text-lg text-amber-500" fixed-width aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <div v-if="mediaFailure.fileName" class="truncate text-xs font-medium text-gray-800">{{ mediaFailure.fileName }}</div>
                    <div class="text-xs text-gray-500">
                        <span v-if="mediaFailure.size">{{ mediaFailure.size }} · </span>{{ mediaFailure.text }}
                    </div>
                </div>
            </div>

            <AudioPlayer v-if="attachmentList.length === 1 && isAudio && inlineUrl" :src="inlineUrl"
                :is-voice="!!message.metadata?.wa_payload?.voice" :label="audioLabel"
                :download-url="message.download_route?.url" />

            <div v-if="viewerType === 'agent' && message.message_type === 'image' && activeMessage.is_validated === true"
                class="mt-1" :title="verificationReasoning">
                <span v-if="activeMessage.is_ai_generated"
                    class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-amber-100 text-amber-700">
                    <FontAwesomeIcon :icon="faRobot" class="text-[10px]" fixed-width />
                    {{ ctrans("AI generated") }}
                </span>
                <span v-else
                    class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">
                    <FontAwesomeIcon :icon="faShieldCheck" class="text-[10px]" fixed-width />
                    {{ ctrans("Verified") }}
                </span>
            </div>

            <div v-if="canVerifyImage" class="mt-1">
                <button type="button" :disabled="isVerifyingImage" @click="verifyImage"
                    class="flex items-center gap-1 text-[10px] text-gray-500 hover:text-gray-700 underline disabled:opacity-50">
                    <LoadingIcon v-if="isVerifyingImage" />
                    <FontAwesomeIcon v-else :icon="faShieldCheck" class="text-[10px]" fixed-width />
                    {{ isVerifyingImage ? ctrans("Verifying…") : ctrans("Verify image") }}
                </button>
                <span v-if="verifyImageError" class="text-[10px] text-red-600">{{ verifyImageError }}</span>
            </div>

            <!-- The customer is told that something was withdrawn, and why, rather than
                 watching a message disappear from under them. -->
            <div v-if="isRetracted && viewerType !== 'agent'"
                class="inline-flex w-fit items-center gap-1.5 text-[11px] italic opacity-70">
                <FontAwesomeIcon :icon="faCircleExclamation" class="text-[10px]" fixed-width />
                <span v-if="(message.retracted_count ?? 1) > 1">
                    {{ ctrans(":count messages were removed", { count: message.retracted_count }) }}
                </span>
                <span v-else>{{ message.retraction_reason || ctrans("This message was removed") }}</span>
            </div>

            <div v-if="emailSubject && !isUnsupportedMessage && !(isRetracted && viewerType !== 'agent')"
                class="mb-2 pb-1.5 border-b border-gray-200 text-[13px] font-semibold break-words">
                {{ emailSubject }}
            </div>

            <div v-if="isUnsupportedMessage"
                class="inline-flex w-fit items-center gap-1.5 text-[11px] italic opacity-60">
                <FontAwesomeIcon :icon="faCircleExclamation" class="text-[10px]" fixed-width />
                <span>{{ displayText || ctrans("Unsupported message") }}</span>
            </div>

            <div v-else-if="emailSummary && !showFullEmail" class="text-sm">
                <div class="mb-1 text-[10px] font-medium uppercase tracking-wide text-[var(--app-accent)]">{{ ctrans("Summary") }}</div>
                <p class="whitespace-pre-wrap break-words">{{ emailSummary }}</p>
                <div class="mt-1.5 flex items-start gap-3">
                    <button type="button" class="text-xs font-medium text-gray-500 hover:underline" @click="showFullEmail = true">
                        {{ ctrans("Show full email") }}
                    </button>
                </div>
            </div>

            <template v-else-if="showEmailBody && writtenAs">
                <p class="whitespace-pre-wrap break-words" v-html="formatWhatsappMarkup(writtenAs, true)" />
                <details class="mt-1 text-xs text-gray-500">
                    <summary class="cursor-pointer select-none">{{ ctrans("What the customer received") }}</summary>
                    <EmailBody class="mt-1" :html="message.html_body" />
                </details>
            </template>

            <!-- A received email keeps its layout; everything else is text. -->
            <EmailBody v-else-if="showEmailBody" v-show="!mailShowsTranslation" :html="message.html_body" />

            <p v-else-if="!location && !sharedContacts.length && formatMarkup && !(isRetracted && viewerType !== 'agent')" class="whitespace-pre-wrap break-words"
                v-html="formattedText" />

            <p v-else-if="!location && !sharedContacts.length" class="whitespace-pre-wrap break-words">
                {{ shownText }}
            </p>
            <button v-if="quotedMailAt > 0 && !showEmailBody" type="button" class="mt-1 w-fit rounded bg-gray-100 px-1.5 text-xs leading-4 text-gray-500 hover:bg-gray-200"
                :aria-expanded="showQuotedMail" v-tooltip="showQuotedMail ? ctrans('Hide the quoted email') : ctrans('Show the quoted email')" @click="showQuotedMail = !showQuotedMail">···</button>

            <button v-if="emailSummary && showFullEmail" type="button" class="mt-1 w-fit text-xs font-medium text-gray-500 hover:underline" @click="showFullEmail = false">
                {{ ctrans("Show summary") }}
            </button>

            <div v-if="
                message?.is_offline_message &&
                !(props.message.sender_type === 'guest' && props.viewerType === 'user')
            " class="text-[10px] text-amber-600 mb-1 font-medium">
                {{ ctrans('Offline message') }}
            </div>

            <a v-if="customerPage" :href="customerPage.url" target="_blank" rel="noopener noreferrer"
                class="mb-1 flex w-fit max-w-full items-center gap-1 text-[10px] text-gray-500 hover:underline"
                v-tooltip="customerPage.url">
                <FontAwesomeIcon :icon="faEye" class="shrink-0" fixed-width />
                <span class="truncate">{{ ctrans("Viewing") }}: {{ customerPage.label }}</span>
            </a>

            <!-- Nobody wrote this: a mailbox answered by itself. Said plainly so an out of
                 office is not read as the customer coming back with something to say. -->
            <div v-if="message?.metadata?.auto_reply" class="text-[10px] text-gray-400 mb-1 font-medium">
                {{ ctrans('Automatic reply') }}
            </div>

            <div v-if="canShowTranslation && !writtenAs && (latestTranslation || isTranslating) && (!mail || showTranslation || isTranslating)"
                class="mt-1" :class="mail ? '' : 'text-xs italic opacity-80 border-l-2 pl-2'">
                <div v-if="isTranslating" class="flex items-center gap-1 text-[10px]">
                    <LoadingIcon />
                    <span>{{ ctrans("Translating…") }}</span>
                </div>

                <template v-else-if="!shouldHideTranslationBlock">
                    <div v-if="showTranslation" class="whitespace-pre-line">{{ mail && quotedTranslationAt > 0 && !showQuotedMail ? latestTranslation!.translated_text.slice(0, quotedTranslationAt).trimEnd() : latestTranslation!.translated_text }}</div>

                    <div v-if="!mail" class="flex items-center gap-1 mt-0.5 opacity-70 text-[10px] not-italic">
                        <FontAwesomeIcon :icon="faLanguage" fixed-width />
                        <span>{{ translationDirection }}</span>

                        <span class="ml-2 cursor-pointer underline" @click="showTranslation = !showTranslation">
                            {{ showTranslation ? ctrans("Hide") : ctrans("Show translation") }}
                        </span>
                    </div>
                </template>
            </div>

            <!-- One click, into the agent's own language. Somebody who genuinely wants another
                 language has the picker on the conversation; this is the common case. -->
            <div v-if="canTranslate && !latestTranslation && !viewerReadsOriginal" class="mt-1">
                <button :disabled="isTranslating" @click="translateMessage"
                    class="flex items-center gap-1 text-[10px] text-gray-500 hover:text-gray-700 underline disabled:opacity-50">
                    <FontAwesomeIcon :icon="faLanguage" class="text-[10px]" fixed-width />
                    {{ ctrans("Translate") }}
                </button>
            </div>

            <div v-if="choosingRetractionReason" class="mb-1 flex flex-col items-stretch gap-0.5 text-[10px]">
                <span class="opacity-70">{{ ctrans("What the customer is told:") }}</span>
                <button v-for="reason in RETRACTION_REASONS" :key="reason.value" type="button"
                    class="text-left underline leading-tight" @click="retractWithReason(reason.value)">
                    {{ reason.label }}
                </button>
                <button type="button" class="text-left opacity-70 leading-tight"
                    @click="choosingRetractionReason = false">
                    {{ ctrans("Cancel") }}
                </button>
            </div>

            <div class="flex items-center justify-end gap-1 text-[10px] opacity-70 min-h-[14px]">
                <button v-if="isAttachmentRedactable" type="button"
                    class="underline leading-none" @click="emit('redact-attachment', { id: message.id! })">
                    {{ ctrans("Remove file") }}
                </button>
                <button v-if="isRedactableMessage" type="button"
                    class="underline leading-none" :title="ctrans('Select the text to strike out, then click')"
                    @click="redactSelection">
                    {{ ctrans("Redact") }}
                </button>
                <button v-if="isRetractableMessage" type="button"
                    class="underline leading-none text-red-600 hover:text-red-700"
                    @click="choosingRetractionReason = !choosingRetractionReason">
                    {{ ctrans("Take back") }}
                </button>

                <span v-if="message.edited_at" class="italic leading-none">
                    {{ ctrans("edited") }}
                </span>
                <span v-if="message.is_attachment_redacted" class="italic leading-none">
                    {{ ctrans("file removed") }}
                </span>
                <span v-if="message.is_redacted" class="italic leading-none">
                    {{ ctrans("redacted") }}
                </span>
                <span v-if="isRetracted && viewerType === 'agent'" class="italic leading-none">
                    {{ ctrans("sent") }} {{ time }} · {{ ctrans("taken back") }} {{ retractedTime }}
                </span>
                <span v-if="!isSending && !mail" class="leading-none">
                    {{ time }}
                </span>

                <span v-else-if="!mail" class="flex items-center animate-pulse">
                    <LoadingIcon />
                </span>

                <FlagWrongButton v-if="isMailedNotice && flagUrl" :url="flagUrl" :flagged="!!message.metadata?.flagged_wrong_at" />
                <span v-if="emailState === 'sending' || emailState === 'unconfirmed'" class="flex items-center gap-1 leading-none"
                    :class="emailState === 'unconfirmed' ? 'text-amber-600' : ''" :title="emailStateLabel">
                    <FontAwesomeIcon :icon="faClock" fixed-width /> {{ emailStateLabel }}
                </span>
                <span v-else-if="emailState === 'failed'" class="leading-none text-red-600" :title="emailStateLabel">
                    <FontAwesomeIcon :icon="faExclamationCircle" fixed-width />
                </span>
                <span v-else-if="isFromViewer && !isSending" class="leading-none" :title="emailState === 'sent' ? emailStateLabel : readIconLabel">
                    <FontAwesomeIcon :icon="readIcon" :class="readIconClass" fixed-width />
                </span>
            </div>
            <div v-if="emailState === 'failed'" role="alert" class="mt-1 flex flex-wrap items-center justify-end gap-x-2 text-xs text-red-600">
                <span class="min-w-0">{{ emailStateLabel }}</span>
                <button v-if="canResendEmail" type="button" :disabled="isResending" class="underline disabled:opacity-50" @click="resendEmail">
                    {{ isResending ? ctrans("Sending…") : ctrans("Send again") }}
                </button>
            </div>
            <div v-if="isFailed && viewerType === 'agent' && !emailState" role="alert" class="mt-1 flex flex-wrap items-center justify-end gap-x-2 text-xs text-red-600">
                <span class="min-w-0">{{ message._error ?? readIconLabel }}</span>
                <button v-if="message._status === 'failed'" type="button" class="underline" @click="emit('resend', message)">
                    {{ ctrans("Send again") }}
                </button>
            </div>
            </template>
        </div>
        </div>

        <div v-if="reactionState.length" class="flex flex-wrap gap-1 mt-1 px-1"
            :class="isFromViewer ? 'justify-end' : 'justify-start'">
            <button
                v-for="group in reactionState"
                :key="group.emoji"
                type="button"
                class="flex items-center gap-1 text-xs px-1.5 py-0.5 rounded-full border transition-colors"
                :class="myReactedEmojis.has(group.emoji)
                    ? 'border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)] hover:bg-[var(--app-accent-muted)]'
                    : 'border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100'"
                @click="toggleReaction(group.emoji)"
            >
                <span>{{ group.emoji }}</span>
                <span v-if="group.count > 1" class="font-semibold">{{ group.count }}</span>
            </button>
        </div>
        <p v-if="reactionError" role="alert" class="mt-0.5 px-1 text-[10px] text-red-600" :class="isFromViewer ? 'text-right' : ''">{{ reactionError }}</p>
    </div>
</template>

<style scoped>
.mail-card {
    @apply bg-white text-gray-800 border border-gray-200;
}

.mail-card-own {
    border-left: 3px solid v-bind("themeInk(layout.app.theme[4])");
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}

.bubble-own-agent {
    @apply text-gray-900;
    background-color: color-mix(in srgb, v-bind("layout.app.theme[4]") 18%, white);
}

.bubble-primary {
    background-color: v-bind("layout.app.theme[4]");
    color: v-bind("layout.app.theme[5]");
}

.bubble-secondary {
    @apply bg-white text-gray-900;
}

</style>
