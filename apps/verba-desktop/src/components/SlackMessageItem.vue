<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref } from "vue"
import { openPreview, previewItemsOf, previewKindOf } from "../state/preview"
import type { Avatar, SlackMessage } from "../api/types"
import { editSlackMessage, firstProblemOf, loadOwnSlackText, pinOnSlack, reactOnSlack } from "../api/verba"
import { markEveryoneMentions, notifiesEveryone } from "../state/slackMentions"
import InlineMessageEditor from "./InlineMessageEditor.vue"
import { faCommentDots, faCopy, faEllipsisV, faHistory, faPencil, faSmilePlus, faThumbtack, faTrashAlt, faUsers } from "../icons"
import type { ReactionGroup } from "../state/reactionPeople"
import ReactionHint from "./ReactionHint.vue"
import ReactionsDialog from "./ReactionsDialog.vue"
import { t, tp } from "../i18n"
import { timeOf } from "../state/messageText"
import { mentionsIn, renderMrkdwn, slackNodesText } from "../state/mrkdwn"
import { directDeskIds, replaceSlackMessage, verba } from "../state/verba"
import EmojiPicker from "./EmojiPicker.vue"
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
const emit = defineEmits<{ thread: [message: SlackMessage], edit: [message: SlackMessage], remove: [message: SlackMessage], versions: [message: SlackMessage], person: [userId: number], updated: [message: SlackMessage] }>()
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

const authorName = computed(() => props.message.author?.name ?? "Slack")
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
const canAct = computed(() => !props.message.is_deleted && !props.message.is_system && !props.message.is_gap)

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
const problem = ref<string | null>(null)
const editText = ref<string | null>(null)
const isSavingEdit = ref(false)
const editProblem = ref<string | null>(null)

async function startEdit() {
    isMenuOpen.value = false
    problem.value = null
    try {
        editProblem.value = null
        editText.value = await loadOwnSlackText(props.channelId, props.message.ts)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function saveEdit(text: string) {
    if (text === (editText.value ?? "").trim()) {
        editText.value = null
        return
    }
    isSavingEdit.value = true
    editProblem.value = null
    try {
        replaceSlackMessage(props.channelId, await editSlackMessage(props.channelId, props.message.ts, markEveryoneMentions(text), notifiesEveryone(text)))
        emit("updated", props.message)
        editText.value = null
    } catch (error) {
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
    void run(() => reactOnSlack(props.channelId, props.message.ts, unicode ?? name, !isMineAlready))
}

const togglePin = () => run(async () => (await pinOnSlack(props.channelId, props.message.ts, !props.message.is_pinned)).message)

function onContextMenu(event: MouseEvent) {
    if (!canAct.value || window.getSelection()?.toString()) {
        return
    }
    event.preventDefault()
    menuPoint.value = { x: event.clientX, y: event.clientY }
    isMenuOpen.value = true
}

function openMenu() {
    menuPoint.value = null
    isMenuOpen.value = true
}

const copyText = () => void navigator.clipboard.writeText(text.value)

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
    <article v-else class="message" :class="{ bubbles: isBubbles && !inThread, mine: isMine, right: isOnRight, system: message.is_system, highlighted: verba.highlightedSlackTs === message.ts, 'mentions-me': mentionsMe, 'menu-open': isMenuOpen || isPickerOpen }" :data-slack-ts="message.ts" @contextmenu="onContextMenu">
        <PersonAvatar :class="{ hoverable: message.author?.user_id }" :name="authorName" :url="avatarUrl" :colour-id="message.author?.user_id ?? 0" @mouseenter="hoverPerson($event, message.author?.user_id)" @mouseleave="leavePerson" @click="openAuthor" />
        <div class="body">
            <div class="meta">
                <strong :class="{ hoverable: message.author?.user_id }" @mouseenter="hoverPerson($event, message.author?.user_id)" @mouseleave="leavePerson" @click="openAuthor">{{ authorName }}</strong>
                <span>{{ timeOf(sentAt) }}</span>
                <button v-if="message.is_edited" type="button" class="edited" @click="emit('versions', message)">{{ t("(edited)") }}</button>
                <span v-if="message.author?.is_bot" class="tag">{{ t("APP") }}</span>
                <span v-if="message.is_pinned" class="tag pinned"><Icon :icon="faThumbtack" /> {{ t("Pinned") }}</span>
            </div>
            <p v-if="message.is_deleted" class="muted-text">{{ t("This message was deleted.") }}</p>
            <InlineMessageEditor v-else-if="editText !== null" :text="editText" :is-saving="isSavingEdit" :problem="editProblem" @save="saveEdit" @cancel="editText = null" />
            <div v-else-if="nodes" class="text nodes" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut"><SlackNodes :nodes="nodes" :my-id="verba.myId" :plain-mentions="isOneToOne" /></div>
            <div v-else-if="text" class="text" @click="onBodyClick" @mouseover="onBodyOver" @mouseout="onBodyOut" v-html="renderMrkdwn(text, { mentions, myId: verba.myId })" />
            <template v-for="file in message.files ?? []" :key="file.url">
                <ImageAttachment v-if="file.is_image" :url="file.url" :thumbnail-url="file.thumbnail_url" :name="file.name" @open="openPreview(previewItems, file.url)" />
                <SignedMedia v-else-if="file.is_video" :url="file.url" kind="video" :name="file.name" />
                <FileCard v-else :name="file.name" :url="file.url" :size="file.size" :can-preview="!!previewKindOf(file)" @open="openPreview(previewItems, file.url)" />
            </template>
            <div v-if="message.reactions?.length" class="footer">
                <button v-for="reaction in message.reactions" :key="reaction.name" type="button" class="reaction" :class="{ mine: message.my_reactions?.includes(reaction.name) }" @click="toggleReaction(reaction.name, reaction.unicode)" @mouseenter="showHint($event, reactionGroups.find((group) => group.key === reaction.name))" @mouseleave="hint = null">{{ reaction.unicode ?? `:${reaction.name}:` }} {{ reaction.count }}</button>
            </div>
            <button v-if="message.reply_count && !inThread" type="button" class="replies" @click="emit('thread', message)">{{ tp("1 reply", ":count replies", message.reply_count) }}</button>
            <p v-if="problem" class="problem">{{ problem }}</p>
        </div>

        <div v-if="canAct" class="toolbar" :class="{ open: isMenuOpen || isPickerOpen }">
            <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="tool" :aria-label="t('React with :emoji', { emoji })" @click="reactWith(emoji)">{{ emoji }}</button>
            <button ref="pickerButton" type="button" class="tool" :aria-label="t('Add reaction')" @click="isPickerOpen = true"><Icon :icon="faSmilePlus" /></button>
            <button v-if="!inThread" type="button" class="tool" :aria-label="t('Reply in thread')" :title="t('Reply in thread')" @click="emit('thread', message)"><Icon :icon="faCommentDots" /></button>
            <button ref="menuButton" type="button" class="tool" :aria-label="t('More actions')" @click="openMenu"><Icon :icon="faEllipsisV" /></button>
        </div>
        <FloatingLayer v-if="isPickerOpen" :anchor="pickerButton" @close="isPickerOpen = false">
            <EmojiPicker @pick="reactWith" @close="isPickerOpen = false" />
        </FloatingLayer>
        <FloatingLayer v-if="isMenuOpen" :anchor="menuPoint ? null : menuButton" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu" role="menu">
                <div class="quick-row">
                    <button v-for="emoji in QUICK_REACTIONS" :key="emoji" type="button" class="quick" @click="reactWith(emoji)">{{ emoji }}</button>
                </div>
                <hr>
                <button v-if="!inThread" type="button" @click="choose(() => emit('thread', message))"><Icon :icon="faCommentDots" /> {{ t("Reply in thread") }}</button>
                <button v-if="text" type="button" @click="choose(copyText)"><Icon :icon="faCopy" /> {{ t("Copy text") }}</button>
                <button v-if="reactionGroups.length" type="button" @click="choose(() => (isReactionsOpen = true))"><Icon :icon="faUsers" /> {{ t("See who reacted") }}</button>
                <button type="button" @click="togglePin"><Icon :icon="faThumbtack" /> {{ message.is_pinned ? t("Unpin from channel") : t("Pin to channel") }}</button>
                <button v-if="message.is_edited" type="button" @click="choose(() => emit('versions', message))"><Icon :icon="faHistory" /> {{ t("Edited versions") }}</button>
                <template v-if="isMine">
                    <hr>
                    <button type="button" @click="startEdit"><Icon :icon="faPencil" /> {{ t("Edit") }}</button>
                    <button type="button" class="danger-item" @click="choose(() => emit('remove', message))"><Icon :icon="faTrashAlt" /> {{ t("Delete") }}</button>
                </template>
            </div>
        </FloatingLayer>
        <ReactionHint v-if="hint" :anchor="hint.anchor" :group="hint.group" />
        <ReactionsDialog v-if="isReactionsOpen" :groups="reactionGroups" @close="isReactionsOpen = false" />
    </article>
</template>

<style scoped>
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

.quick-row {
    display: flex;
    gap: 2px;
}

.quick {
    flex: 1;
    justify-content: center;
    font-size: 18px;
}

.danger-item {
    color: #b4233f;
}
</style>
