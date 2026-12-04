<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, ref, watch } from "vue"
import type { Message } from "../api/types"
import { firstProblemOf } from "../api/verba"
import { inAnHour, describeDay, describeHour, serverDateTime, tomorrowAtNine } from "../state/localTime"
import { dayOf } from "../state/messageText"
import { activeConversation, activeDesk, conversationTitle, deskTitle, isOnline, isStarred, loadOlderMessages, otherParticipant, remind, toggleMute, toggleStar, verba, coworkerById } from "../state/verba"
import { faBell, faBellSlash, faChartBar, faExternalLink, faFolder, faSearch, faStarRegular, faStarSolid, faUsers } from "../icons"
import Icon from "./Icon.vue"
import ChatSidePanel, { type PanelTab } from "./ChatSidePanel.vue"
import Composer from "./Composer.vue"
import ForwardDialog from "./ForwardDialog.vue"
import MessageItem from "./MessageItem.vue"
import RecordDialog from "./RecordDialog.vue"
import SlackMessageItem from "./SlackMessageItem.vue"
import TimeDialog from "./TimeDialog.vue"
import VerbaLogo from "./VerbaLogo.vue"

const scroller = ref<HTMLElement | null>(null)
const composer = ref<InstanceType<typeof Composer> | null>(null)
const panelTab = ref<PanelTab>("search")
const isPanelOpen = ref(false)
const isDragging = ref(false)
const isLoadingOlder = ref(false)
const forwarding = ref<Message | null>(null)
const recording = ref<{ kind: "task" | "ticket" | "add", message: Message } | null>(null)
const remindingAt = ref<Message | null>(null)
const toast = ref<string | null>(null)

const isBubbles = computed(() => verba.settings?.wallpaper.stored.style === "bubbles")
const ownOnRight = computed(() => isBubbles.value && verba.settings?.wallpaper.stored.own_side === "right")
const title = computed(() => (activeConversation.value ? conversationTitle(activeConversation.value) : activeDesk.value ? deskTitle(activeDesk.value) : ""))
const slackHeader = computed(() => (verba.active?.kind === "slack" ? verba.slackHeaders[verba.active.id] ?? null : null))

const subtitle = computed(() => {
    const conversation = activeConversation.value
    if (conversation) {
        if (conversation.context_label) {
            return "V·Ops chat"
        }
        if (conversation.type === "dm") {
            const other = otherParticipant(conversation)
            const status = coworkerById(other?.id)?.status
            return [isOnline(other?.id) ? "Online" : "Away", status?.emoji && `${status.emoji} ${status.text ?? ""}`].filter(Boolean).join(" · ")
        }
        return `${conversation.participants.length} people`
    }
    const header = slackHeader.value
    if (header) {
        return [header.is_direct ? "Slack direct message" : header.is_private ? "Private V·Desk" : "V·Desk", header.member_count ? `${header.member_count} members` : null, header.topic].filter(Boolean).join(" · ")
    }
    return ""
})

const writeBlockedReason = computed(() => {
    const header = slackHeader.value
    if (header?.is_archived) {
        return "This V·Desk is archived."
    }
    return header?.write && !header.write.allowed ? header.write.reason || "You cannot write here." : null
})

interface Row {
    key: string
    day: string | null
    verbaMessage?: Message
    slackMessage?: (typeof verba.slackMessages)[number][number]
}

const rows = computed<Row[]>(() => {
    const target = verba.active
    let previousDay = ""
    const withDay = (key: string, at: string | null | undefined) => {
        const day = dayOf(at)
        const isNewDay = day !== previousDay
        previousDay = day
        return { key, day: isNewDay ? day : null }
    }
    if (target?.kind === "verba") {
        return (verba.messages[target.ulid] ?? []).map((message) => ({ ...withDay(`m${message.id}`, message.created_at), verbaMessage: message }))
    }
    if (target?.kind === "slack") {
        return (verba.slackMessages[target.id] ?? []).map((message) => ({ ...withDay(`s${message.ts}`, message.sent_at ?? new Date(Number(message.ts) * 1000).toISOString()), slackMessage: message }))
    }
    return []
})

const typists = computed(() => {
    const target = verba.active
    return target?.kind === "verba" ? (verba.typing[target.ulid] ?? []).map((typist) => typist.name) : []
})

async function scrollToNewest() {
    await nextTick()
    scroller.value?.scrollTo({ top: scroller.value.scrollHeight })
}

watch(() => verba.active, () => {
    void scrollToNewest()
    void nextTick(() => composer.value?.focus())
})

watch(() => rows.value.at(-1)?.key, (newestKey, previousNewestKey) => {
    const element = scroller.value
    const isNearBottom = element ? element.scrollHeight - element.scrollTop - element.clientHeight < 160 : true
    if (newestKey !== previousNewestKey && isNearBottom) {
        void scrollToNewest()
    }
})

watch(() => verba.highlightedMessageId, async (messageId) => {
    if (!messageId) {
        return
    }
    await nextTick()
    scroller.value?.querySelector(`[data-message-id="${messageId}"]`)?.scrollIntoView({ block: "center" })
    setTimeout(() => {
        if (verba.highlightedMessageId === messageId) {
            verba.highlightedMessageId = null
        }
    }, 2500)
})

async function onScroll() {
    const element = scroller.value
    if (!element || element.scrollTop > 80 || isLoadingOlder.value) {
        return
    }
    isLoadingOlder.value = true
    const heightBefore = element.scrollHeight
    try {
        if (await loadOlderMessages()) {
            await nextTick()
            element.scrollTop = element.scrollHeight - heightBefore + element.scrollTop
        }
    } finally {
        isLoadingOlder.value = false
    }
}

function showToast(text: string) {
    toast.value = text
    setTimeout(() => (toast.value = null), 4000)
}

async function remindAt(message: Message, date: Date) {
    remindingAt.value = null
    try {
        await remind(message, serverDateTime(date))
        showToast(`I'll remind you ${describeDay(date)} at ${describeHour(date)}.`)
    } catch (error) {
        showToast(`Reminder not set: ${firstProblemOf(error)}`)
    }
}

function onRemind(message: Message, when: "hour" | "tomorrow" | "choose") {
    if (when === "choose") {
        remindingAt.value = message
    } else {
        void remindAt(message, when === "hour" ? inAnHour() : tomorrowAtNine())
    }
}

function openPanel(tab: PanelTab) {
    panelTab.value = tab
    isPanelOpen.value = true
}

function onDrop(event: DragEvent) {
    isDragging.value = false
    if (verba.active?.kind === "verba" && event.dataTransfer?.files.length) {
        composer.value?.addFiles(event.dataTransfer.files)
    }
}

defineExpose({ openSearch: () => openPanel("search") })
</script>

<template>
    <main v-if="!verba.active" class="chat empty">
        <VerbaLogo :has-unread="true" class="empty-logo" />
        <p>Pick a chat on the left, or press Ctrl+J to jump to one.</p>
    </main>
    <div v-else class="chat-area">
        <main class="chat" @dragover.prevent="isDragging = verba.active?.kind === 'verba'" @dragleave.self="isDragging = false" @drop.prevent="onDrop">
            <header class="chat-head">
                <div class="head-text">
                    <strong>{{ title }}</strong>
                    <span>{{ subtitle }}</span>
                </div>
                <button type="button" class="icon-button" :class="{ starred: isStarred(verba.active) }" :title="isStarred(verba.active) ? 'Remove from Starred' : 'Add to Starred'" :aria-label="isStarred(verba.active) ? 'Remove from Starred' : 'Add to Starred'" @click="toggleStar(verba.active)">
                    <Icon :icon="isStarred(verba.active) ? faStarSolid : faStarRegular" />
                </button>
                <template v-if="activeConversation">
                    <button type="button" class="icon-button" title="Search in this chat (Ctrl+F)" aria-label="Search in this chat" @click="openPanel('search')"><Icon :icon="faSearch" /></button>
                    <button type="button" class="icon-button" title="Files & links" aria-label="Files & links" @click="openPanel('files')"><Icon :icon="faFolder" /></button>
                    <button type="button" class="icon-button" title="Stats" aria-label="Stats" @click="openPanel('stats')"><Icon :icon="faChartBar" /></button>
                    <button type="button" class="icon-button" title="Who is in this chat" aria-label="Who is in this chat" @click="openPanel('people')"><Icon :icon="faUsers" /></button>
                    <button type="button" class="icon-button" :title="activeConversation.is_muted ? 'Unmute' : 'Mute'" :aria-label="activeConversation.is_muted ? 'Unmute' : 'Mute'" @click="toggleMute(activeConversation)">
                        <Icon :icon="activeConversation.is_muted ? faBellSlash : faBell" />
                    </button>
                    <button v-if="activeConversation.context_url" type="button" class="icon-button" title="Open the record in aiku" aria-label="Open the record in aiku" @click="openUrl(activeConversation.context_url!)"><Icon :icon="faExternalLink" /></button>
                </template>
            </header>

            <div ref="scroller" class="messages" @scroll.passive="onScroll">
                <p v-if="isLoadingOlder" class="notice">Loading older messages…</p>
                <p v-if="verba.isLoadingMessages && !rows.length" class="notice">Loading messages…</p>
                <template v-for="row in rows" :key="row.key">
                    <div v-if="row.day" class="day">{{ row.day }}</div>
                    <MessageItem
                        v-if="row.verbaMessage"
                        :message="row.verbaMessage"
                        :is-bubbles="isBubbles"
                        :own-on-right="ownOnRight"
                        @reply="(message) => { verba.replyTo = message; composer?.focus() }"
                        @forward="(message) => (forwarding = message)"
                        @record="(kind, message) => (recording = { kind, message })"
                        @remind="onRemind"
                    />
                    <SlackMessageItem v-else-if="row.slackMessage" :message="row.slackMessage" />
                </template>
            </div>

            <p class="typing" :class="{ visible: typists.length }" aria-live="polite">
                <span class="dots">•••</span> {{ typists.length === 1 ? `${typists[0]} is typing…` : `${typists.join(", ")} are typing…` }}
            </p>
            <p v-if="toast" class="toast" role="status">{{ toast }}</p>
            <Composer ref="composer" :placeholder="`Message ${title}`" :write-blocked-reason="writeBlockedReason" />
            <div v-if="isDragging" class="drop-zone">Drop to attach</div>
        </main>
        <ChatSidePanel v-if="isPanelOpen" v-model="panelTab" @close="isPanelOpen = false" />

        <ForwardDialog v-if="forwarding" :message="forwarding" @close="forwarding = null" @done="(name) => { forwarding = null; showToast(`Forwarded to ${name}.`) }" />
        <RecordDialog v-if="recording" :kind="recording.kind" :message="recording.message" @close="recording = null" @done="(reference) => { recording = null; showToast(`Done: ${reference}.`) }" />
        <TimeDialog v-if="remindingAt" title="Remind me at" action-label="Set reminder" @choose="(date) => remindAt(remindingAt!, date)" @close="remindingAt = null" />
    </div>
</template>

<style scoped>
.chat-area {
    flex: 1;
    min-width: 0;
    display: flex;
}

.chat {
    position: relative;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    background: #ffffff;
}

.chat.empty {
    align-items: center;
    justify-content: center;
    color: var(--chat-muted);
}

.empty-logo {
    font-size: 64px;
}

.chat-head {
    height: 58px;
    flex: none;
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 0 12px 0 20px;
    border-bottom: 1px solid var(--chat-line);
}

.head-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.head-text strong {
    font-size: 17px;
    font-weight: 900;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.head-text span {
    font-size: 12px;
    color: var(--chat-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.icon-button.starred {
    color: #f2b705;
}

.messages {
    flex: 1;
    overflow: auto;
    padding: 18px 24px 8px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.notice {
    align-self: center;
    color: var(--chat-muted);
    font-size: 13px;
}

.day {
    align-self: center;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
    border: 1px solid var(--chat-line);
    border-radius: 999px;
    padding: 3px 12px;
    background: #ffffff;
}

.typing {
    margin: 0;
    padding: 0 24px 4px;
    font-size: 12px;
    color: var(--chat-muted);
    min-height: 18px;
    visibility: hidden;
}

.typing.visible {
    visibility: visible;
}

.dots {
    letter-spacing: 2px;
    font-weight: 900;
}

.toast {
    position: absolute;
    left: 50%;
    bottom: 120px;
    transform: translateX(-50%);
    background: #1d1c1d;
    color: #ffffff;
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 13px;
    margin: 0;
    z-index: 20;
}

.drop-zone {
    position: absolute;
    inset: 8px;
    border: 2px dashed var(--desk-accent);
    border-radius: 12px;
    background: rgba(124, 92, 255, 0.08);
    display: grid;
    place-items: center;
    font-weight: 900;
    color: var(--desk-accent);
    pointer-events: none;
}
</style>
