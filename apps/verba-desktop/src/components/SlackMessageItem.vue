<script setup lang="ts">
import { copyImage, pictureAt, pictureToCopy } from "../state/copyImage"
import { copyShownMessage } from "../state/messageText"
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref } from "vue"
import { openPreview, previewItemsOf, previewKindOf } from "../state/preview"
import type { Avatar, SlackMessage } from "../api/types"
import { asksAboutEveryone, editSlackMessage, firstProblemOf, loadOwnSlackText, pinOnSlack, reactOnSlack } from "../api/verba"
import InlineMessageEditor from "./InlineMessageEditor.vue"
import { faAlarmClock, faCommentDots, faCopy, faEllipsisV, faEnvelope, faExclamationCircle, faHistory, faLifeRing, faPaperclip, faPencil, faPlus, faRedo, faShare, faSmilePlus, faTasks, faThumbtack, faTrashAlt, faUsers } from "../icons"
import type { ReactionGroup } from "../state/reactionPeople"
import EmojiGlyph from "./EmojiGlyph.vue"
import ReactionHint from "./ReactionHint.vue"
import ReactionsDialog from "./ReactionsDialog.vue"
import { t, tp } from "../i18n"
import { timeOf } from "../state/messageText"
import { mentionsIn, renderMrkdwn, slackNodesText } from "../state/mrkdwn"
import { slackTextToBox } from "../state/verbaMarkup"
import { allDesks, directDeskIds, discardSlackLocalMessage, markSlackUnreadFrom, markSlackVoicePlayed, replaceSlackMessage, retrySlackLocalMessage, verba, personName } from "../state/verba"
import EmojiPicker from "./EmojiPicker.vue"
import EveryoneConfirmDialog from "./EveryoneConfirmDialog.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import SignedMedia from "./SignedMedia.vue"
import SlackNodes, { type SlackNode } from "./SlackNodes.vue"
import FileCard from "./FileCard.vue"
import ImageAttachment from "./ImageAttachment.vue"
import { hoverPerson, leavePerson } from "../state/personHover"

const props = defineProps<{ message: SlackMessage, channelId: number, inThread?: boolean, isBubbles?: boolean, ownOnRight?: boolean }>()
const previewItems = computed(() => previewItemsOf(props.message.files ?? []))
const emit = defineEmits<{ thread: [message: SlackMessage], edit: [message: SlackMessage], remove: [message: SlackMessage], forward: [message: SlackMessage], versions: [message: SlackMessage], person: [userId: number], updated: [message: SlackMessage], record: [kind: "task" | "ticket" | "add", message: SlackMessage], remind: [message: SlackMessage, when: "hour" | "tomorrow" | "choose"] }>()
const mentions = computed(() => mentionsIn(props.message.nodes))
const mentionsMe = computed(() => !!verba.myId && mentions.value.some((mention) => mention.userId === verba.myId))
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

const QUICK_REACTIONS = ["✅", "👀", "🙌"]

const authorName = computed(() => (props.message.author?.name ? personName(props.message.author.user_id, props.message.author.name) : "Slack"))
const avatarUrl = computed(() => {
    const avatar = props.message.author?.avatar
    return typeof avatar === "string" ? avatar : (avatar as Avatar | null | undefined)?.original ?? null
})
const isMine = computed(() => props.message.author?.user_id === verba.myId)
const isOneToOne = computed(() => directDeskIds.value.has(props.channelId))
const isOnRight = computed(() => !!props.isBubbles && !!props.ownOnRight && isMine.value && !props.inThread)
const text = computed(() => props.message.text || slackNodesText(props.message.nodes))
const nodes = computed(() => (Array.isArray(props.message.nodes) && props.message.nodes.length ? props.message.nodes as SlackNode[] : null))
const sentAt = computed(() => props.message.sent_at ?? new Date(Number(props.message.ts) * 1000).toISOString())
const KLIPY_GIF = /^https:\/\/static\.klipy\.com\/\S+\.(gif|webp)$/i
const gifUrl = computed(() => {
    const blocks = (props.message.nodes ?? []) as { type: string, url?: string, children?: { type: string, url?: string }[] }[]
    const inline = blocks.flatMap((block) => (block.type === "paragraph" ? block.children ?? [] : [block]))
    const address = inline.length === 1 && inline[0].type === "link" ? inline[0].url : null
    return address && KLIPY_GIF.test(address) ? address : null
})
const canAct = computed(() => !props.message.local_state && !props.message.is_deleted && !props.message.is_system && !props.message.is_gap)
const canForward = computed(() => canAct.value && !(props.message.files ?? []).some((file) => file.audio_type) && (!!text.value.trim() || !!props.message.files?.length))

const isMenuOpen = ref(false)
const reactionGroups = computed<ReactionGroup[]>(() => (props.message.reactions ?? []).map((reaction) => ({ key: reaction.name, emoji: reaction.unicode ?? `:${reaction.name}:`, count: reaction.count, people: reaction.people ?? [] })))
const hint = ref<{ anchor: HTMLElement, group: ReactionGroup } | null>(null)
const isReactionsOpen = ref(false)
const showHint = (event: MouseEvent, group: ReactionGroup | undefined) => {
    hint.value = group ? { anchor: event.currentTarget as HTMLElement, group } : null
}
const isPickerOpen = ref(false)
const menuButton = ref<HTMLElement | null>(null)
const pickerButton = ref<HTMLElement | null>(null)
const menuPoint = ref<{ x: number, y: number } | null>(null)
const isVoiceListened = computed(() => {
    const listeners = props.message.voice_listened_by ?? []
    return isMine.value ? listeners.length > 0 : listeners.includes(verba.myId)
})
const pickerPoint = ref<{ x: number, y: number } | null>(null)
const problem = ref<string | null>(null)
const isThreadReplyInChannel = computed(() => !props.inThread && !!props.message.thread_ts && props.message.thread_ts !== props.message.ts && (props.message.is_broadcast ?? true))
const threadParentPreview = computed(() => {
    if (!isThreadReplyInChannel.value) {
        return ""
    }
    const parent = verba.slackMessages[props.channelId]?.find((candidate) => candidate.ts === props.message.thread_ts)
    const parentText = parent ? (parent.nodes ? slackNodesText(parent.nodes) : parent.text ?? "") : ""
    const firstLine = parentText.replace(/\s+/g, " ").trim()
    return firstLine.length > 90 ? `${firstLine.slice(0, 90)}…` : firstLine
})
const editText = ref<string | null>(null)
const editPeople = computed(() => [...(verba.slackHeaders[props.channelId]?.write?.people ?? []), { id: "!here", label: "here" }, { id: "!channel", label: "channel" }])
const isSavingEdit = ref(false)
const editProblem = ref<string | null>(null)

async function startEdit() {
    isMenuOpen.value = false
    problem.value = null
    try {
        editProblem.value = null
        const desks = allDesks.value.filter((desk) => desk.slack_id).map((desk) => ({ id: desk.slack_id as string }))
        editText.value = slackTextToBox(await loadOwnSlackText(props.channelId, props.message.ts), editPeople.value, desks)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const confirmingEdit = ref<string | null>(null)
const isConfirmingRetry = ref(false)

function retrySending() {
    if (props.message.local_asks_everyone) {
        isConfirmingRetry.value = true
        return
    }
    void retrySlackLocalMessage(props.message.id)
}

function retryNotifyingEveryone() {
    isConfirmingRetry.value = false
    void retrySlackLocalMessage(props.message.id, true)
}

async function saveEdit(text: string, notifyEveryone = false) {
    confirmingEdit.value = null
    if (text === (editText.value ?? "").trim()) {
        editText.value = null
        return
    }
    isSavingEdit.value = true
    editProblem.value = null
    try {
        replaceSlackMessage(props.channelId, await editSlackMessage(props.channelId, props.message.ts, text, notifyEveryone))
        emit("updated", props.message)
        editText.value = null
    } catch (error) {
        if (asksAboutEveryone(error) && !notifyEveryone) {
            confirmingEdit.value = text
            return
        }
        editProblem.value = firstProblemOf(error)
    } finally {
        isSavingEdit.value = false
    }
}

async function run(action: () => Promise<SlackMessage | null | undefined>) {
    isMenuOpen.value = false
    isPickerOpen.value = false
    problem.value = null
    try {
        const updated = await action()
        if (updated) {
            replaceSlackMessage(props.channelId, updated)
            emit("updated", updated)
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const reactWith = (emoji: string) => run(() => reactOnSlack(props.channelId, props.message.ts, emoji, true))

function toggleReaction(name: string, unicode?: string | null) {
    const isMineAlready = props.message.my_reactions?.includes(name) ?? false
    void run(() => reactOnSlack(props.channelId, props.message.ts, unicode ?? `:${name}:`, !isMineAlready))
}

const togglePin = () => run(async () => (await pinOnSlack(props.channelId, props.message.ts, !props.message.is_pinned)).message)

const clickedPicture = ref<string | null>(null)
const copyableImage = computed(() => pictureToCopy(clickedPicture.value, (props.message.files ?? []).filter((file) => file.is_image).map((file) => file.url)))

function onContextMenu(event: MouseEvent) {
    if (!canAct.value || window.getSelection()?.toString()) {
        return
    }
    event.preventDefault()
    menuPoint.value = { x: event.clientX, y: event.clientY }
    clickedPicture.value = pictureAt(event)
    isMenuOpen.value = true
}

function openMenu() {
    menuPoint.value = null
    clickedPicture.value = null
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

const shownBody = ref<HTMLElement | null>(null)
const copyText = () => void copyShownMessage(shownBody.value, text.value).catch(() => undefined)

const canMarkUnread = computed(() => !props.inThread && !isMine.value && !(props.message.thread_ts && props.message.thread_ts !== props.message.ts && !props.message.is_broadcast))

async function markUnreadFromHere() {
    problem.value = null
    try {
        await markSlackUnreadFrom(props.channelId, props.message.ts)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function choose(action: () => void) {
    isMenuOpen.value = false
    action()
}

function openAuthor() {
    const userId = props.message.author?.user_id
    if (userId) {
        leavePerson()
        emit("person", userId)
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
    <article v-if="message.is_gap" class="gap">{{ t("Some messages here could not be brought over from Slack.") }}</article>
    <article v-else class="message" :class="{ bubbles: isBubbles && !inThread, mine: isMine, right: isOnRight, system: message.is_system, highlighted: verba.highlightedSlackTs === message.ts, 'mentions-me': mentionsMe, 'menu-open': isMenuOpen || isPickerOpen, 'local-sending': message.local_state === 'sending' }" :data-slack-ts="message.ts" @contextmenu="onContextMenu">
        <PersonAvatar :class="{ hoverable: message.author?.user_id }" :name="authorName" :url="avatarUrl" :colour-id="message.author?.user_id ?? 0" @mouseenter="hoverPerson($event, message.author?.user_id)" @mouseleave="leavePerson" @click="openAuthor" />
        <div class="body">
            <div class="meta">
                <strong :class="{ hoverable: message.author?.user_id }" @mouseenter="hoverPerson($event, message.author?.user_id)" @mouseleave="leavePerson" @click="openAuthor">{{ authorName }}</strong>
                <span>{{ timeOf(sentAt) }}</span>
                <button v-if="message.is_edited" type="button" class="edited" @click="emit('versions', message)">{{ t("(edited)") }}</button>
                <span v-if="message.author?.is_bot" class="tag">{{ t("APP") }}</span>
                <span v-if="message.is_pinned" class="tag pinned"><Icon :icon="faThumbtack" /> {{ t("Pinned") }}</span>
            </div>
            <button v-if="isThreadReplyInChannel" type="button" class="thread-origin" @click="emit('thread', message)">{{ t("replied to a thread:") }} <strong v-if="threadParentPreview">{{ threadParentPreview }}</strong></button>
            <p v-if="message.is_deleted" class="muted-text">{{ t("This message was deleted.") }}</p>
            <InlineMessageEditor v-else-if="editText !== null" :text="editText" mode="slack" :people="editPeople" :is-saving="isSavingEdit" :problem="editProblem" @save="saveEdit" @cancel="editText = null" />
            <img v-else-if="gifUrl" :src="gifUrl" alt="GIF" class="gif" loading="lazy">
            <div v-else-if="nodes" ref="shownBody" class="text nodes" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut"><SlackNodes :nodes="nodes" :my-id="verba.myId" :plain-mentions="isOneToOne" /></div>
            <div v-else-if="text" ref="shownBody" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut" v-html="renderMrkdwn(text, { mentions, myId: verba.myId })" />
            <template v-for="file in message.files ?? []" :key="file.url">
                <ImageAttachment v-if="file.is_image" :url="file.url" :thumbnail-url="file.thumbnail_url" :name="file.name" @open="openPreview(previewItems, file.url)" />
                <SignedMedia v-else-if="file.is_video" :url="file.url" kind="video" :name="file.name" />
                <SignedMedia v-else-if="file.audio_type && file.url" :url="file.url" kind="audio" :listened="isVoiceListened" @played="markSlackVoicePlayed(message)" />
                <FileCard v-else :name="file.name" :url="file.url" :size="file.size" :can-preview="!!previewKindOf(file)" @open="openPreview(previewItems, file.url)" />
            </template>
            <div v-if="message.local_files?.length" class="local-files">
                <template v-for="file in message.local_files" :key="file.name">
                    <span v-if="file.kind !== 'file' && file.url" class="local-media" :class="{ failed: message.local_state === 'failed' }">
                        <img v-if="file.kind === 'image'" :src="file.url" :alt="file.name">
                        <video v-else :src="file.url" muted playsinline preload="metadata" />
                    </span>
                    <span v-else class="local-file"><Icon :icon="faPaperclip" /> <span class="local-file-name">{{ file.name }}</span></span>
                </template>
            </div>
            <p v-if="message.local_state === 'sending'" class="local-state"><span class="local-spinner" /> {{ t("Sending…") }}</p>
            <p v-else-if="message.local_state === 'failed'" class="local-state failed">
                <Icon :icon="faExclamationCircle" /> {{ t("Not sent: :reason", { reason: message.local_error ?? "" }) }}
                <button type="button" @click="retrySending"><Icon :icon="faRedo" /> {{ t("Retry") }}</button>
                <button type="button" @click="discardSlackLocalMessage(channelId, message)">{{ t("Delete") }}</button>
            </p>
            <div v-if="message.reactions?.length" class="footer">
                <button v-for="reaction in message.reactions" :key="reaction.name" type="button" class="reaction" :class="{ mine: message.my_reactions?.includes(reaction.name) }" @click="toggleReaction(reaction.name, reaction.unicode)" @mouseenter="showHint($event, reactionGroups.find((group) => group.key === reaction.name))" @mouseleave="hint = null"><EmojiGlyph :emoji="reaction.unicode ?? `:${reaction.name}:`" /> {{ reaction.count }}</button>
            </div>
            <button v-if="message.reply_count && !inThread" type="button" class="replies" @click="emit('thread', message)">{{ tp("1 reply", ":count replies", message.reply_count) }}</button>
            <p v-if="problem" class="problem">{{ problem }}</p>
        </div>

        <div v-if="canAct" class="toolbar" :class="{ open: isMenuOpen || isPickerOpen }">
            <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="tool" :aria-label="t('React with :emoji', { emoji })" @click="reactWith(emoji)">{{ emoji }}</button>
            <button ref="pickerButton" type="button" class="tool" :aria-label="t('Add reaction')" @click="openPicker"><Icon :icon="faSmilePlus" /></button>
            <button v-if="!inThread" type="button" class="tool" :aria-label="t('Reply in thread')" :title="t('Reply in thread')" @click="emit('thread', message)"><Icon :icon="faCommentDots" /></button>
            <button ref="menuButton" type="button" class="tool" :aria-label="t('More actions')" @click="openMenu"><Icon :icon="faEllipsisV" /></button>
        </div>
        <FloatingLayer v-if="isPickerOpen" :anchor="pickerPoint ? null : pickerButton" :point="pickerPoint" @close="isPickerOpen = false">
            <EmojiPicker custom @pick="reactWith" @close="isPickerOpen = false" />
        </FloatingLayer>
        <FloatingLayer v-if="isMenuOpen" :anchor="menuPoint ? null : menuButton" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu message-menu" role="menu">
                <div class="quick-row">
                    <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="quick" :aria-label="t('React with :emoji', { emoji })" @click="reactWith(emoji)">{{ emoji }}</button>
                    <button type="button" class="quick" :aria-label="t('Add reaction')" @click="openPickerFromMenu"><Icon :icon="faSmilePlus" /></button>
                </div>
                <hr>
                <button v-if="!inThread" type="button" @click="choose(() => emit('thread', message))"><Icon :icon="faCommentDots" /> {{ t("Reply in thread") }}</button>
                <button v-if="canMarkUnread" type="button" @click="choose(markUnreadFromHere)"><Icon :icon="faEnvelope" /> {{ t("Mark unread") }}</button>
                <button v-if="text" type="button" @click="choose(copyText)"><Icon :icon="faCopy" /> {{ t("Copy text") }}</button>
                <button v-if="copyableImage" type="button" @click="choose(() => copyImage(copyableImage!))"><Icon :icon="faCopy" /> {{ t("Copy image") }}</button>
                <button v-if="canForward" type="button" @click="choose(() => emit('forward', message))"><Icon :icon="faShare" /> {{ t("Forward…") }}</button>
                <button v-if="reactionGroups.length" type="button" @click="choose(() => (isReactionsOpen = true))"><Icon :icon="faUsers" /> {{ t("See who reacted") }}</button>
                <button v-if="isMine" type="button" @click="startEdit"><Icon :icon="faPencil" /> {{ t("Edit message") }}</button>
                <button v-if="isMine" type="button" class="danger-item" @click="choose(() => emit('remove', message))"><Icon :icon="faTrashAlt" /> {{ t("Delete message") }}</button>
                <button type="button" @click="togglePin"><Icon :icon="faThumbtack" /> {{ message.is_pinned ? t("Unpin from channel") : t("Pin to channel") }}</button>
                <button v-if="message.is_edited" type="button" @click="choose(() => emit('versions', message))"><Icon :icon="faHistory" /> {{ t("Edited versions") }}</button>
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
        <EveryoneConfirmDialog v-if="confirmingEdit !== null" @confirm="saveEdit(confirmingEdit, true)" @close="confirmingEdit = null" />
        <EveryoneConfirmDialog v-if="isConfirmingRetry" @confirm="retryNotifyingEveryone" @close="isConfirmingRetry = false" />
        <ReactionHint v-if="hint" :anchor="hint.anchor" :group="hint.group" />
        <ReactionsDialog v-if="isReactionsOpen" :groups="reactionGroups" @close="isReactionsOpen = false" />
    </article>
</template>

<style scoped>
.gif {
    display: block;
    max-width: 100%;
    max-height: 240px;
    margin-top: 4px;
    border-radius: 8px;
}

.message.local-sending {
    animation: fade-up 0.2s var(--ease-out);
}

.message.local-sending .text {
    opacity: 0.6;
}

.local-files {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}

.local-media {
    display: inline-grid;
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

.local-file-name {
    max-width: 260px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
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

.local-spinner {
    width: 10px;
    height: 10px;
    border: 2px solid var(--chat-line-strong);
    border-top-color: var(--desk-accent);
    border-radius: 999px;
    animation: local-spin 0.8s linear infinite;
}

@keyframes local-spin {
    to {
        transform: rotate(360deg);
    }
}

.gap {
    align-self: center;
    font-size: 12px;
    color: var(--chat-muted);
}

.message {
    position: relative;
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 4px 8px;
    margin: 0 -8px;
    border-radius: 8px;
}

.message:hover,
.message.menu-open {
    background: var(--chat-hover);
}

.message.highlighted {
    background: color-mix(in srgb, #f2b705 24%, var(--surface));
    box-shadow: inset 3px 0 0 #e0a800;
    transition: background 1.5s, box-shadow 1.5s;
}

.message.mentions-me {
    background: color-mix(in srgb, #f2b705 9%, transparent);
    box-shadow: inset 3px 0 0 #e0a800;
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
    transition: background-color 0.15s var(--ease-out);
}

.text :deep(button.mention:hover) {
    background: color-mix(in srgb, var(--desk-accent) 24%, transparent);
    text-decoration: underline;
}

.text :deep(.mention-me) {
    background: color-mix(in srgb, #f2b705 32%, transparent);
    color: var(--chat-text);
}

.message.system {
    opacity: 0.75;
}

.body {
    flex: 1;
    min-width: 0;
}

.message.right {
    flex-direction: row-reverse;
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

.message.bubbles.mine .meta span {
    color: inherit;
    opacity: 0.62;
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
.edited {
    font-size: 12px;
    color: var(--chat-muted);
}

.edited {
    border: 0;
    background: transparent;
    padding: 0;
}

.tag {
    border: 1px solid var(--chat-line-strong);
    border-radius: 4px;
    padding: 0 4px;
    font-size: 10px !important;
    font-weight: 700;
}

.tag.pinned {
    border-color: #f3d29a;
    background: color-mix(in srgb, #f2a705 12%, var(--surface));
}

.text {
    margin-top: 2px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.text.nodes {
    white-space: normal;
}

.text :deep(code) {
    background: var(--surface-soft);
    border-radius: 4px;
    padding: 0 4px;
}

.text :deep(pre) {
    background: var(--surface-soft);
    border-radius: 6px;
    padding: 8px 10px;
    margin: 4px 0;
    white-space: pre-wrap;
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

.footer {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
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

.thread-origin {
    display: block;
    max-width: 100%;
    margin: 0 0 2px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    font-size: 13px;
    text-align: left;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    cursor: pointer;
}

.thread-origin strong {
    color: var(--link);
    font-weight: 700;
}

.thread-origin:hover strong {
    text-decoration: underline;
}

.replies {
    margin-top: 4px;
    border: 0;
    background: transparent;
    color: var(--link);
    font-size: 13px;
    font-weight: 700;
    padding: 0;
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

.message-menu {
    min-width: 260px;
}

.quick-row {
    display: flex;
    gap: 2px;
    padding: 2px;
}

.quick-row .quick {
    padding: 6px 0;
    flex: 1;
    justify-content: center;
    font-size: 18px;
}

.danger-item {
    color: #b4233f;
}
</style>
