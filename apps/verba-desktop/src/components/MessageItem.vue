<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref } from "vue"
import { openPreview, previewItemsOf, previewKindOf } from "../state/preview"
import { acknowledgeAlert, decideApproval, firstProblemOf, resolveAlert, shareAnswer } from "../api/verba"
import type { FileAttachment, Message } from "../api/types"
import { t, tp } from "../i18n"
import { copyShownMessage, dayOf, plainTextOf, timeOf, translationInto } from "../state/messageText"
import { renderMrkdwn } from "../state/mrkdwn"
import { withCustomEmoji } from "../state/customEmoji"
import SlackNodes, { type SlackNode } from "./SlackNodes.vue"
import { markVoicePlayed, activeConversation, avatarUrlOf, replaceMessage, coworkerById, discardLocalMessage, jumpToMessage, markConversationUnreadFrom, nicknameOf, react, retryLocalMessage, verba, personName } from "../state/verba"
import { faCheckCircle, faExclamationCircle, faPaperclip, faRedo, faSiren } from "../icons"
import { faAlarmClock, faCheck, faCheckDouble, faCommentDots, faCopy, faEllipsisV, faEnvelope, faLanguage, faLifeRing, faPlus, faShare, faSmilePlus, faTasks } from "../icons"
import EmojiGlyph from "./EmojiGlyph.vue"
import EmojiPicker from "./EmojiPicker.vue"
import FloatingLayer from "./FloatingLayer.vue"
import PersonAvatar from "./PersonAvatar.vue"
import Icon from "./Icon.vue"
import SignedMedia from "./SignedMedia.vue"
import FileCard from "./FileCard.vue"
import ImageAttachment from "./ImageAttachment.vue"
import VoicePlayer from "./VoicePlayer.vue"
import { hoverPerson, leavePerson } from "../state/personHover"
import { calls, startCallIn } from "../state/calls"
import { copyImage, pictureAt, pictureToCopy } from "../state/copyImage"
import { editStaffMessage } from "../api/verba"
import InlineMessageEditor from "./InlineMessageEditor.vue"
import { faDesktop, faPencil, faPhone, faPhoneSlash, faTrashAlt, faUsers, faVideo } from "../icons"
import type { ReactionGroup } from "../state/reactionPeople"
import ReactionHint from "./ReactionHint.vue"
import ReactionsDialog from "./ReactionsDialog.vue"

interface CallSummary {
    ulid?: string
    outcome?: "answered" | "declined" | "missed" | "cancelled" | null
    kind?: "voice" | "video" | "screen"
    started_by_user_id?: number | null
    duration_seconds?: number | null
    joined?: string[]
}

const props = defineProps<{ message: Message, isBubbles: boolean, ownOnRight: boolean, isContinuation?: boolean, isLastInGroup?: boolean }>()
const isFresh = !!props.message.created_at && Date.now() - new Date(props.message.created_at).getTime() < 8000 && !props.message.local_state && props.message.user_id !== verba.myId
const emit = defineEmits<{ person: [userId: number], reply: [message: Message], forward: [message: Message], record: [kind: "task" | "ticket" | "add", message: Message], remind: [message: Message, when: "hour" | "tomorrow" | "choose"], edit: [message: Message], remove: [message: Message] }>()

const QUICK_REACTIONS = ["✅", "👀", "🙌"]

const isMine = computed(() => props.message.user_id === verba.myId)
const authorAvatar = computed(() => {
    const participant = activeConversation.value?.participants.find((candidate) => candidate.id === props.message.user_id)
    return participant?.avatar?.original ?? verba.avatars[String(props.message.user_id)]?.original ?? null
})
const isOnRight = computed(() => props.ownOnRight && isMine.value)
const canDelete = computed(() => {
    const message = props.message
    return isMine.value && !chatOfMessage.value?.context_type && message.id > 0 && !message.local_state && !message.call && !message.voice && !message.question && !message.alert && !message.is_alert_note && !message.approval && !message.assistant
})
const canEdit = computed(() => canDelete.value && !props.message.is_forwarded && !!props.message.body?.trim())
const isPickerOpen = ref(false)
const isMenuOpen = ref(false)
const isTranslationFlipped = ref(false)
const menuButton = ref<HTMLElement | null>(null)
const pickerButton = ref<HTMLElement | null>(null)
const menuPoint = ref<{ x: number, y: number } | null>(null)
const pickerPoint = ref<{ x: number, y: number } | null>(null)
const problem = ref<string | null>(null)
const isEditing = ref(false)
const isSavingEdit = ref(false)
const editProblem = ref<string | null>(null)

async function saveEdit(text: string) {
    if (text === (props.message.source ?? props.message.body ?? "").trim()) {
        isEditing.value = false
        return
    }
    isSavingEdit.value = true
    editProblem.value = null
    try {
        replaceMessage(await editStaffMessage(props.message.id, text))
        isEditing.value = false
    } catch (error) {
        editProblem.value = firstProblemOf(error)
    } finally {
        isSavingEdit.value = false
    }
}

const translation = computed(() => (isMine.value ? null : translationInto(verba.settings?.language_id, props.message)))
const translationLanguage = computed(() => (translation.value && verba.settings?.language_id ? String(verba.settings.language_id) : null))

function withHandles(text: string | null | undefined): string {
    return (text ?? "").replace(/<@(\d{1,10})>/g, (token, id: string) => {
        const userId = Number(id)
        const person = verba.coworkers.find((coworker) => coworker.id === userId)
        return person?.handle ? `@${person.handle}` : token
    })
}

const showsTranslation = computed(() => !!translation.value && (verba.settings?.chat_auto_translate ?? true) !== isTranslationFlipped.value)

const shownText = computed(() => plainTextOf(withHandles(translation.value && showsTranslation.value ? translation.value : props.message.body)))
const chatOfMessage = computed(() => verba.conversations.find((conversation) => conversation.ulid === props.message.conversation_ulid) ?? activeConversation.value)
const isOneToOne = computed(() => chatOfMessage.value?.type === "dm" && !chatOfMessage.value.team && !chatOfMessage.value.context_type)
const mentionable = computed(() => {
    const text = shownText.value.toLowerCase()
    if (!text.includes("@")) {
        return []
    }
    const participants = chatOfMessage.value?.participants ?? []
    const inChatIds = new Set(participants.map((participant) => participant.id))
    return [
        ...participants.flatMap((participant) => [
            ...(participant.handle ? [{ name: participant.handle, userId: participant.id }] : []),
            ...(isOneToOne.value ? [] : [{ name: participant.name, userId: participant.id }]),
        ]),
        ...verba.coworkers.filter((coworker) => coworker.handle && !inChatIds.has(coworker.id) && text.includes(`@${coworker.handle.toLowerCase()}`)).map((coworker) => ({ name: coworker.handle!, userId: coworker.id })),
    ]
})
const nodes = computed<SlackNode[] | null>(() => {
    if (props.message.gif_url && shownText.value === props.message.gif_url) {
        return null
    }
    if (translationLanguage.value && showsTranslation.value) {
        const byLanguage = props.message.translation_nodes
        return byLanguage && !Array.isArray(byLanguage) ? (byLanguage as Record<string, SlackNode[]>)[translationLanguage.value] ?? null : null
    }
    return props.message.nodes?.length ? props.message.nodes : null
})
const html = computed(() => (nodes.value || (props.message.gif_url && shownText.value === props.message.gif_url)
    ? ""
    : withCustomEmoji(renderMrkdwn(shownText.value, { mentions: mentionable.value, myId: verba.myId, linkedOnly: isOneToOne.value }))))

const reactions = computed(() => {
    const value = props.message.reactions
    if (!value || Array.isArray(value)) {
        return []
    }
    return Object.entries(value).map(([emoji, userIds]) => ({ emoji, count: userIds.length, isMine: userIds.includes(verba.myId) }))
})

const reactorName = (userId: number) => {
    if (userId === verba.myId) {
        return t("You")
    }
    const participant = activeConversation.value?.participants.find((person) => person.id === userId)
    const name = participant?.name ?? coworkerById(userId)?.name
    return name ? nicknameOf(userId, name) : null
}

const reactionGroups = computed<ReactionGroup[]>(() => {
    const value = props.message.reactions
    if (!value || Array.isArray(value)) {
        return []
    }
    return Object.entries(value).map(([emoji, userIds]) => ({ key: emoji, emoji, count: userIds.length, people: userIds.map(reactorName).filter((name): name is string => !!name) }))
})

const hint = ref<{ anchor: HTMLElement, group: ReactionGroup } | null>(null)
const isReactionsOpen = ref(false)
const showHint = (event: MouseEvent, group: ReactionGroup | undefined) => {
    hint.value = group ? { anchor: event.currentTarget as HTMLElement, group } : null
}

const durationText = (seconds: number) => (seconds < 60
    ? tp(":count second", ":count seconds", seconds)
    : seconds < 3600
        ? tp(":count minute", ":count minutes", Math.round(seconds / 60))
        : t(":hours h :minutes min", { hours: Math.floor(seconds / 3600), minutes: Math.round((seconds % 3600) / 60) }))

const callCard = computed(() => {
    const summary = props.message.call as CallSummary | null | undefined
    if (!summary) {
        return null
    }
    const kind = summary.kind ?? "voice"
    const isScreen = kind === "screen"
    const startedByMe = summary.started_by_user_id === verba.myId
    const outcome = summary.outcome ?? "answered"
    const titles: Record<string, string> = isScreen
        ? { answered: t("Screen share"), declined: t("Screen share declined"), missed: startedByMe ? t("Screen share not answered") : t("Missed screen share"), cancelled: t("Screen share cancelled") }
        : { answered: kind === "video" ? t("Video call") : t("Voice call"), declined: t("Call declined"), missed: startedByMe ? t("No answer") : t("Missed call"), cancelled: t("Call cancelled") }
    const detail = outcome === "answered" && summary.duration_seconds
        ? durationText(summary.duration_seconds)
        : startedByMe ? t("You called") : t(":name called you", { name: nicknameOf(props.message.user_id, props.message.user_name) })
    return {
        title: titles[outcome] ?? t("Call"),
        detail,
        icon: outcome === "answered" ? (isScreen ? faDesktop : kind === "video" ? faVideo : faPhone) : faPhoneSlash,
        tone: outcome === "answered" ? "answered" : outcome === "cancelled" ? "quiet" : "missed",
        callKind: (kind === "video" ? "video" : "voice") as "voice" | "video",
        actionLabel: startedByMe ? t("Call again") : t("Call back"),
    }
})

const isCallingBack = ref(false)

async function callBack() {
    if (!callCard.value || isCallingBack.value) {
        return
    }
    isCallingBack.value = true
    problem.value = null
    try {
        await startCallIn(props.message.conversation_ulid, callCard.value.callKind)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isCallingBack.value = false
    }
}

const files = computed<FileAttachment[]>(() => [...(props.message.file ? [props.message.file] : []), ...(props.message.attachments ?? [])])
const previewItems = computed(() => previewItemsOf(files.value))

const tick = computed(() => {
    const conversation = activeConversation.value
    if (!isMine.value || !conversation || props.message.local_state === "failed") {
        return null
    }
    if (props.message.local_state === "sending") {
        return { label: t("Sent"), isDouble: false, isRead: false }
    }
    const sentAt = props.message.created_at ?? ""
    const others = conversation.participants.filter((participant) => participant.id !== verba.myId)
    const readers = others.filter((participant) => (participant.last_read_at ?? "") >= sentAt).length
    if (others.length && readers === others.length) {
        return { label: others.length > 1 ? t("Read by everyone") : t("Read"), isDouble: true, isRead: true }
    }
    const isDelivered = others.every((participant) => (participant.last_read_at ?? "") >= sentAt || (participant.last_delivered_at ?? "") >= sentAt)
    if (isDelivered && others.length > 1 && readers > 0) {
        return { label: t("Delivered · :readers of :total read", { readers, total: others.length }), isDouble: true, isRead: false }
    }
    return { label: isDelivered ? t("Delivered") : t("Sent"), isDouble: isDelivered, isRead: false }
})
const showsFooterTick = computed(() => !!tick.value && !!props.isContinuation && !props.isBubbles && props.isLastInGroup !== false)

const isReceiptsOpen = ref(false)
const tickButton = ref<HTMLElement | null>(null)
const footerTickButton = ref<HTMLElement | null>(null)

const receipts = computed(() => {
    const conversation = activeConversation.value
    const sentAt = props.message.created_at ?? ""
    const others = (conversation?.participants ?? []).filter((participant) => participant.id !== verba.myId)
    const read = others.filter((participant) => !props.message.local_state && (participant.last_read_at ?? "") >= sentAt)
    const delivered = others.filter((participant) => !read.includes(participant) && !props.message.local_state && (participant.last_delivered_at ?? "") >= sentAt)
    const waiting = others.filter((participant) => !read.includes(participant) && !delivered.includes(participant))
    return [
        { title: t("Read"), people: read, when: (participant: (typeof others)[number]) => participant.last_read_at },
        { title: t("Delivered, not read yet"), people: delivered, when: (participant: (typeof others)[number]) => participant.last_delivered_at },
        { title: props.message.local_state ? t("Sending") : t("Not delivered yet"), people: waiting, when: () => null },
    ].filter((group) => group.people.length)
})

const receiptTime = (iso: string | null | undefined) => (iso ? `${dayOf(iso)} ${timeOf(iso)}` : "")

async function reactWith(emoji: string) {
    isPickerOpen.value = false
    hint.value = null
    problem.value = null
    try {
        await react(props.message, emoji)
    } catch (error) {
        problem.value = t("Reaction not saved. :reason", { reason: firstProblemOf(error) })
    }
}

const canMarkUnread = computed(() => !isMine.value && props.message.id > 0 && !props.message.local_state)

async function markUnreadFromHere() {
    problem.value = null
    try {
        await markConversationUnreadFrom(props.message.conversation_ulid, props.message.id)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function choose(action: () => unknown) {
    isMenuOpen.value = false
    void action()
}

function openMenu(point: { x: number, y: number } | null, picture: string | null = null) {
    clickedPicture.value = picture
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
    openMenu({ x: event.clientX, y: event.clientY }, pictureAt(event))
}

const shownBody = ref<HTMLElement | null>(null)
const copyText = () => copyShownMessage(shownBody.value, shownText.value)

const messagePicture = computed(() => props.message.image?.original_2x ?? props.message.image?.original ?? null)
const pictures = computed(() => [...files.value.filter((file) => file.is_image).map((file) => file.url), ...(messagePicture.value ? [messagePicture.value] : [])])
const clickedPicture = ref<string | null>(null)
const copyableImage = computed(() => pictureToCopy(clickedPicture.value, pictures.value))
const isVoiceListened = computed(() => {
    const listeners = props.message.voice?.listened_by ?? []
    if (!isMine.value) {
        return listeners.includes(verba.myId)
    }
    const others = (verba.conversations.find((conversation) => conversation.ulid === props.message.conversation_ulid)?.participants ?? []).filter((participant) => participant.id !== verba.myId)
    return others.length > 0 && others.every((participant) => listeners.includes(participant.id))
})
const copyShownImage = () => copyableImage.value && copyImage(copyableImage.value)

const isAlertBusy = ref(false)

const alertStatusLabel = computed(() => {
    const alert = props.message.alert
    if (!alert) {
        return ""
    }
    if (alert.status === "resolved") {
        return alert.resolved_by ? t("Resolved by :name", { name: alert.resolved_by }) : t("Resolved")
    }
    if (alert.status === "acknowledged") {
        return alert.acknowledged_by ? t(":name is on it", { name: alert.acknowledged_by }) : t("Someone is on it")
    }
    return t("Needs someone")
})

function agoText(iso: string): string {
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
    if (minutes < 1) return t("just now")
    if (minutes < 60) return t(":minutes min ago", { minutes })
    if (minutes < 1440) return t(":hours h ago", { hours: Math.round(minutes / 60) })
    return `${dayOf(iso)} ${timeOf(iso)}`
}

async function actOnAlert(action: "acknowledge" | "resolve") {
    const alert = props.message.alert
    if (!alert || isAlertBusy.value) {
        return
    }
    const before = { ...alert }
    isAlertBusy.value = true
    problem.value = null
    if (action === "acknowledge") {
        Object.assign(alert, { status: "acknowledged", acknowledged_by: verba.settings?.chat_name ?? t("You"), acknowledged_at: new Date().toISOString() })
    } else {
        Object.assign(alert, { status: "resolved", resolved_by: verba.settings?.chat_name ?? t("You"), resolved_at: new Date().toISOString() })
    }
    try {
        Object.assign(alert, await (action === "acknowledge" ? acknowledgeAlert(alert.id) : resolveAlert(alert.id)))
    } catch (error) {
        Object.assign(alert, before)
        problem.value = firstProblemOf(error)
    } finally {
        isAlertBusy.value = false
    }
}

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const mentionOf = (event: Event) => (event.target as HTMLElement).closest<HTMLElement>(".mention[data-user-id]")

function onBodyOver(event: MouseEvent) {
    const mention = mentionOf(event)
    if (mention) {
        hoverPerson(event, Number(mention.dataset.userId), mention)
    }
}

function onBodyOut(event: MouseEvent) {
    if (mentionOf(event)) {
        leavePerson()
    }
}

function onBodyClick(event: MouseEvent) {
    const mention = mentionOf(event)
    if (mention) {
        leavePerson()
        emit("person", Number(mention.dataset.userId))
        return
    }
    const link = (event.target as HTMLElement).closest("a[data-external]") as HTMLAnchorElement | null
    if (link) {
        event.preventDefault()
        void openUrl(link.href)
    }
}

</script>

<template>
    <article class="message" :class="{ bubbles: isBubbles, mine: isMine, right: isOnRight, highlighted: verba.highlightedMessageId === message.id, 'menu-open': isMenuOpen || isPickerOpen, 'local-sending': message.local_state === 'sending', continued: isContinuation, fresh: isFresh }" :data-message-id="message.id" @contextmenu="onContextMenu">
        <span v-if="!isOnRight && isContinuation" class="gutter-time">{{ timeOf(message.created_at) }}</span>
        <PersonAvatar v-else-if="!isOnRight" class="hoverable" :name="personName(message.user_id, message.user_name)" :url="authorAvatar" :colour-id="message.user_id" @mouseenter="hoverPerson($event, message.user_id)" @mouseleave="leavePerson" @click="emit('person', message.user_id)" />
        <div class="body">
            <div v-if="message.is_forwarded" class="forwarded"><Icon :icon="faShare" /> {{ t("Forwarded") }}</div>
            <div v-if="!isContinuation || isBubbles" class="meta">
                <button type="button" class="author" @mouseenter="hoverPerson($event, message.user_id)" @mouseleave="leavePerson" @click="emit('person', message.user_id)">{{ nicknameOf(message.user_id, message.user_name) }}</button>
                <button v-if="tick" ref="tickButton" type="button" class="tick" :class="{ read: tick.isRead }" :title="tick.label" :aria-label="tick.label" @click.stop="isReceiptsOpen = !isReceiptsOpen"><Icon :icon="tick.isDouble ? faCheckDouble : faCheck" /></button>
                <span>{{ timeOf(message.created_at) }}</span>
            </div>
            <button v-if="message.reply_to" type="button" class="reply" :title="t('Go to the message this replies to')" @click="jumpToMessage(message.reply_to.id)">{{ personName(message.reply_to.user_id, message.reply_to.user_name ?? "") }}: {{ plainTextOf(message.reply_to.text) }}</button>
            <div v-if="message.alert" class="alert-card" :class="message.alert.status">
                <div class="alert-head">
                    <span class="alert-status"><Icon :icon="message.alert.status === 'resolved' ? faCheckCircle : faSiren" /> {{ alertStatusLabel }}</span>
                    <span v-if="message.alert.occurrences > 1" class="alert-chip">{{ t("Fired :count times", { count: message.alert.occurrences }) }}</span>
                    <span class="alert-seen">{{ t("Last seen :when", { when: agoText(message.alert.last_seen_at) }) }}</span>
                </div>
                <div v-if="nodes" ref="shownBody" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut"><SlackNodes :nodes="nodes!" :my-id="verba.myId" /></div>
                <div v-else-if="html" ref="shownBody" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut" v-html="html" />
                <div v-if="message.alert.status !== 'resolved'" class="alert-actions">
                    <button v-if="message.alert.status === 'open'" type="button" class="button primary" :disabled="isAlertBusy" @click="actOnAlert('acknowledge')">{{ t("I'm on it") }}</button>
                    <button type="button" class="button" :disabled="isAlertBusy" @click="actOnAlert('resolve')"><Icon :icon="faCheck" /> {{ t("Resolve") }}</button>
                    <button type="button" class="quiet-button" @click="emit('reply', message)"><Icon :icon="faCommentDots" /> {{ t("Reply") }}</button>
                </div>
            </div>
            <div v-else-if="callCard" class="call-card" :class="callCard.tone">
                <span class="call-icon"><Icon :icon="callCard.icon" /></span>
                <span class="call-words">
                    <strong>{{ callCard.title }}</strong>
                    <span>{{ callCard.detail }}</span>
                </span>
                <button type="button" class="button call-back" :disabled="isCallingBack || !!calls.active" @click="callBack"><Icon :icon="callCard.callKind === 'video' ? faVideo : faPhone" /> {{ callCard.actionLabel }}</button>
            </div>
            <InlineMessageEditor v-else-if="isEditing" :text="message.source ?? message.body ?? ''" mode="verba" :is-saving="isSavingEdit" :problem="editProblem" @save="saveEdit" @cancel="isEditing = false" />
            <div v-else-if="nodes" ref="shownBody" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut"><SlackNodes :nodes="nodes!" :my-id="verba.myId" /></div>
            <div v-else-if="html" ref="shownBody" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut" v-html="html" />
            <span v-if="message.is_edited" class="edited">{{ t("(edited)") }}</span>
            <button v-if="translation" type="button" class="translate-toggle" @click="isTranslationFlipped = !isTranslationFlipped">{{ showsTranslation ? t("Show original") : t("Show translation") }}</button>
            <img v-if="message.gif_url" :src="message.gif_url" alt="GIF" class="gif">
            <img v-if="messagePicture" :src="messagePicture" :data-picture-url="messagePicture" alt="" class="gif">
            <template v-for="file in files" :key="file.url">
                <ImageAttachment v-if="file.is_image" :url="file.url" :thumbnail-url="file.thumbnail_url" :name="file.name" @open="openPreview(previewItems, file.url)" />
                <SignedMedia v-else-if="file.is_video" :url="file.url" kind="video" :name="file.name" />
                <FileCard v-else :name="file.name" :url="file.url" :size="file.size" :can-preview="!!previewKindOf(file)" @open="openPreview(previewItems, file.url)" />
            </template>
            <div v-if="message.voice" class="voice">
                <SignedMedia :url="message.voice.url" kind="audio" :duration="message.voice.duration" :listened="isVoiceListened" @played="markVoicePlayed(message)" />
                <p v-if="message.voice.status === 'transcribing'" class="muted-text">{{ t("Writing out what was said…") }}</p>
            </div>
            <p v-if="message.question && message.question.status !== 'answered'" class="muted-text">{{ { waiting: t("Waiting for Aiku…"), working: t("Aiku is working on it…"), limited: t("Aiku could not finish this one."), failed: t("Aiku could not answer."), skipped: t("Aiku skipped this one.") }[message.question.status] }}</p>
            <p v-if="message.question?.is_private && message.question.asker" class="muted-text">{{ t("Answered privately to :name", { name: message.question.asker }) }}</p>
            <button v-if="message.assistant?.share" type="button" class="button small-action" @click="run(() => shareAnswer(message.assistant!.share!))">{{ t("Share where I asked") }}</button>
            <div v-if="message.approval" class="approval">
                <template v-if="message.approval.status === 'pending'">
                    <strong>{{ t("If you approve, Aiku does exactly this, once:") }}</strong>
                    <p>{{ message.approval.details }}</p>
                    <div class="approval-actions">
                        <button type="button" class="button primary" @click="run(() => decideApproval(message.approval!.ulid, true))">{{ t("Approve") }}</button>
                        <button type="button" class="button" @click="run(() => decideApproval(message.approval!.ulid, false))">{{ t("No") }}</button>
                    </div>
                </template>
                <p v-else class="muted-text">{{ { approved: t("Approved"), declined: t("Declined"), expired: t("Expired") }[message.approval.status] }}</p>
            </div>
            <VoicePlayer v-if="message.local_voice" :src="message.local_voice.url" :duration="message.local_voice.seconds" :sending="message.local_state === 'sending'" />
            <div v-if="message.local_files?.length" class="local-files">
                <template v-for="file in message.local_files" :key="file.name">
                    <span v-if="file.kind !== 'file' && file.url" class="local-media" :class="{ failed: message.local_state === 'failed' }">
                        <img v-if="file.kind === 'image'" :src="file.url" :alt="file.name">
                        <video v-else :src="file.url" muted playsinline preload="metadata" />
                        <span v-if="message.local_state === 'sending'" class="local-spinner" :aria-label="t('Sending…')" />
                    </span>
                    <span v-else class="local-file"><Icon :icon="faPaperclip" /> <span class="local-file-name">{{ file.name }}</span><span v-if="message.local_state === 'sending'" class="local-spinner small" /></span>
                </template>
            </div>
            <p v-if="message.local_state === 'sending' && !message.local_files?.length && !message.local_voice" class="local-state"><span class="local-spinner small" /> {{ t("Sending…") }}</p>
            <p v-else-if="message.local_state === 'failed'" class="local-state failed">
                <Icon :icon="faExclamationCircle" /> {{ t("Not sent: :reason", { reason: message.local_error ?? "" }) }}
                <button type="button" @click="retryLocalMessage(message.id)"><Icon :icon="faRedo" /> {{ t("Retry") }}</button>
                <button type="button" @click="discardLocalMessage(message)">{{ t("Delete") }}</button>
            </p>
            <div v-if="reactions.length || showsFooterTick" class="footer">
                <button v-for="reaction in reactions" :key="reaction.emoji" type="button" class="reaction" :class="{ mine: reaction.isMine }" @click="reactWith(reaction.emoji)" @mouseenter="showHint($event, reactionGroups.find((group) => group.key === reaction.emoji))" @mouseleave="hint = null"><EmojiGlyph :emoji="reaction.emoji" /> {{ reaction.count }}</button>
                <button v-if="tick && showsFooterTick" ref="footerTickButton" type="button" class="tick" :class="{ read: tick.isRead }" :title="tick.label" :aria-label="tick.label" @click.stop="isReceiptsOpen = !isReceiptsOpen"><Icon :icon="tick.isDouble ? faCheckDouble : faCheck" /></button>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
        </div>

        <div v-if="!message.local_state" class="toolbar" :class="{ open: isPickerOpen || isMenuOpen }">
            <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="tool" :aria-label="t('React with :emoji', { emoji })" @click="reactWith(emoji)">{{ emoji }}</button>
            <button ref="pickerButton" type="button" class="tool" :aria-label="t('Add reaction')" :title="t('Add reaction')" @click="openPicker"><Icon :icon="faSmilePlus" /></button>
            <button type="button" class="tool" :aria-label="t('Reply')" :title="t('Reply')" @click="emit('reply', message)"><Icon :icon="faCommentDots" /></button>
            <button ref="menuButton" type="button" class="tool" :aria-label="t('More actions')" :title="t('More actions')" @click="openMenu(null)"><Icon :icon="faEllipsisV" /></button>
        </div>
        <FloatingLayer v-if="isPickerOpen" :anchor="pickerButton" :point="pickerPoint" @close="isPickerOpen = false">
            <EmojiPicker custom @pick="reactWith" @close="isPickerOpen = false" />
        </FloatingLayer>
        <FloatingLayer v-if="isReceiptsOpen" :anchor="footerTickButton ?? tickButton" @close="isReceiptsOpen = false">
            <div class="menu receipts" role="dialog" :aria-label="t('Who has read this')">
                <p class="receipts-title">{{ tick?.label }}</p>
                <section v-for="group in receipts" :key="group.title" class="receipt-group">
                    <p class="receipt-label">{{ group.title }} · {{ group.people.length }}</p>
                    <div v-for="person in group.people" :key="person.id" class="receipt-person">
                        <PersonAvatar :name="person.name" :url="person.avatar?.original ?? avatarUrlOf(person.id)" :colour-id="person.id" :size="24" :radius="999" />
                        <span class="receipt-name">{{ nicknameOf(person.id, person.name) }}</span>
                        <span class="receipt-when">{{ receiptTime(group.when(person)) }}</span>
                    </div>
                </section>
                <p v-if="!receipts.length" class="receipt-label">{{ t("Only you are in this chat.") }}</p>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="isMenuOpen" :anchor="menuPoint ? null : menuButton" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu message-menu" role="menu">
                <div class="quick-row">
                    <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="quick" :aria-label="t('React with :emoji', { emoji })" @click="choose(() => reactWith(emoji))">{{ emoji }}</button>
                    <button type="button" class="quick" :aria-label="t('Add reaction')" @click="openPickerFromMenu"><Icon :icon="faSmilePlus" /></button>
                </div>
                <hr>
                <button type="button" @click="choose(() => emit('reply', message))"><Icon :icon="faCommentDots" /> {{ t("Reply") }}</button>
                <button v-if="canMarkUnread" type="button" @click="choose(markUnreadFromHere)"><Icon :icon="faEnvelope" /> {{ t("Mark unread") }}</button>
                <button v-if="shownText" type="button" @click="choose(copyText)"><Icon :icon="faCopy" /> {{ t("Copy text") }}</button>
                <button v-if="copyableImage" type="button" @click="choose(copyShownImage)"><Icon :icon="faCopy" /> {{ t("Copy image") }}</button>
                <button v-if="reactionGroups.length" type="button" @click="choose(() => (isReactionsOpen = true))"><Icon :icon="faUsers" /> {{ t("See who reacted") }}</button>
                <button v-if="canEdit" type="button" @click="choose(() => { editProblem = null; isEditing = true })"><Icon :icon="faPencil" /> {{ t("Edit message") }}</button>
                <button v-if="canDelete" type="button" class="danger-item" @click="choose(() => emit('remove', message))"><Icon :icon="faTrashAlt" /> {{ t("Delete message") }}</button>
                <button v-if="!message.voice && !message.call" type="button" @click="choose(() => emit('forward', message))"><Icon :icon="faShare" /> {{ t("Forward…") }}</button>
                <button v-if="translation" type="button" @click="choose(() => (isTranslationFlipped = !isTranslationFlipped))"><Icon :icon="faLanguage" /> {{ showsTranslation ? t("Show original") : t("Show translation") }}</button>
                <hr>
                <button type="button" @click="choose(() => emit('record', 'task', message))"><Icon :icon="faTasks" /> {{ t("Create a task from this message") }}</button>
                <button type="button" @click="choose(() => emit('record', 'ticket', message))"><Icon :icon="faLifeRing" /> {{ t("Raise a ticket") }}</button>
                <button type="button" @click="choose(() => emit('record', 'add', message))"><Icon :icon="faPlus" /> {{ t("Add to ticket…") }}</button>
                <hr>
                <button type="button" @click="choose(() => emit('remind', message, 'hour'))"><Icon :icon="faAlarmClock" /> {{ t("Remind me in an hour") }}</button>
                <button type="button" @click="choose(() => emit('remind', message, 'tomorrow'))"><Icon :icon="faAlarmClock" /> {{ t("Remind me tomorrow at 9:00") }}</button>
                <button type="button" @click="choose(() => emit('remind', message, 'choose'))"><Icon :icon="faAlarmClock" /> {{ t("Remind me at a time…") }}</button>
            </div>
        </FloatingLayer>
        <ReactionHint v-if="hint" :anchor="hint.anchor" :group="hint.group" />
        <ReactionsDialog v-if="isReactionsOpen" :groups="reactionGroups" @close="isReactionsOpen = false" />
    </article>
</template>

<style scoped>
.danger-item {
    color: #b4233f;
}

.call-card {
    display: flex;
    align-items: center;
    gap: 12px;
    width: fit-content;
    max-width: 100%;
    margin: 4px 0 2px;
    padding: 10px 12px;
    border: 1px solid var(--chat-line);
    border-radius: 12px;
    background: var(--surface-soft);
}

.call-icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 999px;
    font-size: 15px;
    color: #fff;
    background: #16a34a;
}

.call-card.missed .call-icon {
    background: #dc2626;
}

.call-card.quiet .call-icon {
    background: var(--chat-muted);
}

.call-card.missed strong {
    color: #dc2626;
}

.call-words {
    display: flex;
    flex-direction: column;
    min-width: 0;
    gap: 1px;
}

.call-words strong {
    font-size: 14px;
}

.call-words span {
    font-size: 12.5px;
    color: var(--chat-muted);
}

.call-back {
    gap: 6px;
    margin-left: 6px;
}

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
    height: 22px;
    flex: none;
    display: flex;
    justify-content: flex-end;
    font-size: 10px;
    line-height: 22px;
    white-space: nowrap;
    color: var(--chat-faint);
    visibility: hidden;
}

.message:hover .gutter-time {
    visibility: visible;
}

.message.bubbles .gutter-time {
    visibility: hidden;
}

.message.highlighted {
    background: color-mix(in srgb, #f2b705 24%, var(--surface));
    box-shadow: inset 3px 0 0 #e0a800;
    transition: background 1.5s, box-shadow 1.5s;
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

.edited {
    font-size: 11px;
    color: var(--chat-faint);
}

.message.local-sending {
    animation: fade-up 0.2s var(--ease-out);
}

.message.fresh {
    animation: message-in 0.26s var(--ease-out);
}

@keyframes message-in {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
}

.local-files {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}

.local-media {
    position: relative;
    display: inline-grid;
    place-items: center;
    max-width: min(340px, 100%);
    border-radius: 10px;
    overflow: hidden;
    background: var(--surface-soft);
}

.local-media img,
.local-media video {
    display: block;
    max-width: 100%;
    max-height: 220px;
    min-width: 120px;
    object-fit: cover;
    opacity: 0.6;
}

.local-media.failed img,
.local-media.failed video {
    opacity: 0.35;
    filter: grayscale(1);
}

.local-spinner {
    position: absolute;
    width: 28px;
    height: 28px;
    border: 3px solid rgba(255, 255, 255, 0.45);
    border-top-color: #ffffff;
    border-radius: 999px;
    animation: local-spin 0.8s linear infinite;
}

.local-spinner.small {
    position: static;
    width: 12px;
    height: 12px;
    border-width: 2px;
    border-color: var(--chat-line-strong);
    border-top-color: var(--desk-accent);
}

.local-file-name {
    max-width: 260px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

@keyframes local-spin {
    to {
        transform: rotate(360deg);
    }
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

.alert-card {
    --alert-tone: #e01e5a;
    margin-top: 4px;
    max-width: 640px;
    border: 1px solid color-mix(in srgb, var(--alert-tone) 35%, var(--chat-line));
    background: color-mix(in srgb, var(--alert-tone) 6%, var(--surface));
    border-radius: 10px;
    padding: 10px 12px;
    transition: background 0.2s, border-color 0.2s;
}

.alert-card.acknowledged {
    --alert-tone: #d98e04;
}

.alert-card.resolved {
    --alert-tone: #2bac76;
}

.alert-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 10px;
    margin-bottom: 6px;
    font-size: 12px;
}

.alert-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 900;
    color: var(--alert-tone);
}

.alert-card.open .alert-status .verba-icon {
    animation: alert-ring 1.6s ease-in-out infinite;
}

@keyframes alert-ring {
    0%, 60%, 100% {
        transform: rotate(0);
    }
    10%, 30% {
        transform: rotate(-12deg);
    }
    20%, 40% {
        transform: rotate(12deg);
    }
}

.alert-chip {
    padding: 0 7px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--alert-tone) 14%, var(--surface));
    color: var(--chat-text);
    font-weight: 700;
    line-height: 18px;
}

.alert-seen {
    color: var(--chat-faint);
}

.alert-card.resolved .text {
    color: var(--chat-muted);
}

.alert-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 10px;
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

.forwarded {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-bottom: 3px;
    font-size: 12px;
    font-style: italic;
    color: var(--chat-muted);
}

.forwarded .verba-icon {
    font-size: 11px;
    opacity: 0.85;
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

.message.bubbles.mine .text :deep(a) {
    color: inherit;
    text-decoration: underline;
}

.text :deep(.md-heading) {
    display: inline-block;
    margin: 2px 0;
    font-weight: 700;
}

.text :deep(.md-h1) {
    font-size: 1.3em;
}

.text :deep(.md-h2) {
    font-size: 1.15em;
}

.text :deep(.md-bullet) {
    color: var(--chat-muted);
}

.text :deep(.md-number) {
    font-variant-numeric: tabular-nums;
}

.text :deep(.md-rule) {
    margin: 6px 0;
    border: 0;
    border-top: 1px solid var(--chat-line-strong);
}

.text :deep(.mention) {
    padding: 0 3px;
    border: 0;
    border-radius: 4px;
    background: color-mix(in srgb, var(--desk-accent) 14%, transparent);
    color: var(--desk-accent);
    font: inherit;
    font-weight: 600;
}

.text :deep(button.mention) {
    cursor: pointer;
}

.text :deep(button.mention:hover) {
    background: color-mix(in srgb, var(--desk-accent) 24%, transparent);
    text-decoration: underline;
}

.text :deep(.mention-me) {
    background: color-mix(in srgb, #f2b705 32%, transparent);
    color: var(--chat-text);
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
    display: block;
    max-width: 100%;
    margin: 4px 0;
    padding: 2px 8px;
    border: 0;
    border-left: 3px solid var(--desk-accent);
    border-radius: 0;
    color: var(--chat-muted);
    font: inherit;
    font-size: 13px;
    text-align: left;
    overflow-wrap: anywhere;
    background: rgba(0, 0, 0, 0.03);
    cursor: pointer;
}

.reply:hover {
    color: var(--chat-text, inherit);
    background: rgba(0, 0, 0, 0.06);
}

.gif {
    display: block;
    max-width: 260px;
    margin-top: 6px;
    border-radius: 8px;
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
    display: inline-grid;
    place-items: center;
    width: 18px;
    height: 18px;
    padding: 0;
    border: 0;
    border-radius: 4px;
    background: transparent;
    font-size: 11px;
    color: var(--chat-faint);
    cursor: pointer;
}

.tick:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.meta .tick {
    align-self: center;
    margin: 0 -4px;
}

.receipts {
    width: 280px;
    max-height: 340px;
    overflow-y: auto;
    padding: 10px 8px;
}

.receipts-title {
    margin: 0 8px 6px;
    font-size: 14px;
    font-weight: 900;
}

.receipt-group + .receipt-group {
    margin-top: 6px;
    padding-top: 6px;
    border-top: 1px solid var(--chat-line);
}

.receipt-label {
    margin: 4px 8px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--chat-muted);
}

.receipt-person {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 5px 8px;
    border-radius: 6px;
    font-size: 13px;
}

.receipt-person:hover {
    background: var(--surface-hover);
}

.receipt-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 700;
}

.receipt-when {
    font-size: 11px;
    color: var(--chat-faint);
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
