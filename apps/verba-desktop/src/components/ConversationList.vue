<script setup lang="ts">
import { computed } from "vue"
import type { Conversation } from "../api/types"
import { liveState } from "../live/liveConnection"
import { avatarColourFor, initialsOf } from "../state/messageText"
import { conversationTitle, isOpsConversation, openConversation, verba } from "../state/verba"

interface ListSection {
    title: string
    conversations: Conversation[]
}

const sectionTitle = computed(() => (verba.section === "ops" ? "V·Ops" : "Verbs"))

const visibleConversations = computed(() => {
    const filter = verba.filter.trim().toLowerCase()
    return verba.conversations.filter((conversation) => {
        const inSection = verba.section === "ops" ? isOpsConversation(conversation) : !isOpsConversation(conversation)
        return inSection && (!filter || conversationTitle(conversation).toLowerCase().includes(filter))
    })
})

const sections = computed<ListSection[]>(() => {
    if (verba.section === "ops") {
        return [{ title: "Chats about work", conversations: visibleConversations.value }]
    }
    return [
        { title: "V·Teams", conversations: visibleConversations.value.filter((conversation) => !!conversation.team) },
        { title: "Direct messages", conversations: visibleConversations.value.filter((conversation) => !conversation.team && conversation.type === "dm") },
        { title: "Group chats", conversations: visibleConversations.value.filter((conversation) => !conversation.team && conversation.type !== "dm") },
    ].filter((section) => section.conversations.length > 0)
})

function avatarOf(conversation: Conversation): string | null {
    if (conversation.type !== "dm") {
        return null
    }
    const other = conversation.participants.find((participant) => participant.id !== verba.myId)
    return other?.avatar?.original ?? (other ? verba.avatars[String(other.id)]?.original ?? null : null)
}

function markOf(conversation: Conversation): string {
    if (isOpsConversation(conversation) || conversation.team) {
        return "#"
    }
    return conversation.type === "dm" ? initialsOf(conversationTitle(conversation)) : String(conversation.participants.length)
}

const liveLabel = computed(() => ({ connected: "Online", connecting: "Connecting…", offline: "Offline, no connection" })[liveState.value])
</script>

<template>
    <aside class="sidebar" :aria-label="sectionTitle">
        <div class="sidebar-head">
            <strong>{{ sectionTitle }}</strong>
        </div>
        <label class="filter">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4" /></svg>
            <input v-model="verba.filter" :placeholder="`Filter ${sectionTitle}`" :aria-label="`Filter ${sectionTitle}`" @keydown.esc="verba.filter = ''">
        </label>
        <div class="list">
            <p v-if="verba.loadError" class="notice">Could not load your chats: {{ verba.loadError }}</p>
            <p v-else-if="!sections.length" class="notice">{{ verba.filter ? "No chats match." : "No chats here yet." }}</p>
            <section v-for="section in sections" :key="section.title">
                <p class="section-title">{{ section.title }}</p>
                <button
                    v-for="conversation in section.conversations"
                    :key="conversation.ulid"
                    type="button"
                    class="row"
                    :class="{ active: conversation.ulid === verba.activeUlid, unread: conversation.unread_count > 0, muted: conversation.is_muted }"
                    @click="openConversation(conversation.ulid)"
                >
                    <img v-if="avatarOf(conversation)" :src="avatarOf(conversation)!" alt="" class="mark">
                    <span v-else class="mark" :style="conversation.type === 'dm' ? { background: avatarColourFor(conversation.participants.find((participant) => participant.id !== verba.myId)?.id ?? 0), color: '#ffffff' } : {}">{{ markOf(conversation) }}</span>
                    <span class="name">{{ conversationTitle(conversation) }}</span>
                    <span v-if="conversation.has_mention" class="badge" aria-label="You were mentioned">@</span>
                    <span v-else-if="conversation.unread_count > 0" class="badge">{{ conversation.unread_count > 99 ? "99+" : conversation.unread_count }}</span>
                </button>
            </section>
        </div>
        <div class="status">
            <span class="dot" :class="liveState" />
            {{ liveLabel }}
        </div>
    </aside>
</template>

<style scoped>
.sidebar {
    width: 290px;
    flex: none;
    background: var(--desk-sidebar);
    color: var(--desk-text);
    display: flex;
    flex-direction: column;
    border-right: 1px solid var(--desk-border);
}

.sidebar-head {
    padding: 14px 14px 10px;
    border-bottom: 1px solid var(--desk-border);
    color: var(--desk-strong);
    font-size: 18px;
    font-weight: 900;
}

.filter {
    margin: 10px 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    height: 32px;
    border-radius: 6px;
    background: var(--desk-chip);
    padding: 0 10px;
}

.filter svg {
    width: 16px;
    height: 16px;
    flex: none;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
}

.filter input {
    border: 0;
    background: transparent;
    color: var(--desk-strong);
    width: 100%;
    font-size: 14px;
    outline: none;
}

.list {
    flex: 1;
    overflow: auto;
    padding: 0 8px 12px;
}

.notice {
    margin: 12px 8px;
    font-size: 13px;
}

.section-title {
    margin: 12px 8px 4px;
    font-size: 13px;
    font-weight: 700;
}

.row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 8px;
    border: 0;
    border-radius: 6px;
    padding: 5px 8px;
    background: transparent;
    color: var(--desk-text);
    text-align: left;
}

.row:hover {
    background: var(--desk-hover);
}

.row.unread {
    color: var(--desk-strong);
    font-weight: 700;
}

.row.muted {
    opacity: 0.6;
}

.row.active {
    background: var(--desk-active);
    color: var(--desk-active-text);
    font-weight: 700;
}

.mark {
    width: 20px;
    height: 20px;
    flex: none;
    border-radius: 5px;
    display: grid;
    place-items: center;
    font-size: 10px;
    font-weight: 900;
    object-fit: cover;
}

.name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.badge {
    background: var(--desk-badge);
    color: #ffffff;
    font-size: 11px;
    font-weight: 900;
    border-radius: 999px;
    padding: 1px 7px;
}

.status {
    border-top: 1px solid var(--desk-border);
    padding: 8px 14px;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #9a9ab8;
}

.dot.connected {
    background: #2bac76;
}

.dot.offline {
    background: #e01e5a;
}
</style>
