<script setup lang="ts">
import { computed, ref } from "vue"
import { session, signOut } from "../session/session"
import { isOpsConversation, verba, type Section } from "../state/verba"
import { initialsOf } from "../state/messageText"

interface RailItem {
    label: string
    short: string
    section: Section | null
    path: string
}

const items: RailItem[] = [
    { label: "Home", short: "Home", section: null, path: "M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z" },
    { label: "V·Ops", short: "V·Ops", section: "ops", path: "M3 4h2l2.5 11h11l2-8H6.5M9 20h.01M18 20h.01" },
    { label: "Verbs (DMs)", short: "Verbs", section: "verbs", path: "M21 12a8 8 0 0 1-11.5 7.2L4 21l1.8-5.5A8 8 0 1 1 21 12z" },
    { label: "V·Desks", short: "Desks", section: null, path: "M5 9h14M5 15h14M10 3 8 21M16 3l-2 18" },
    { label: "Activity", short: "Activity", section: null, path: "M6 16v-5a6 6 0 1 1 12 0v5l2 2H4zM10 21h4" },
    { label: "Calls", short: "Calls", section: null, path: "M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z" },
]

const isMenuOpen = ref(false)

const unreadBySection = computed(() => {
    const counts: Record<Section, number> = { verbs: 0, ops: 0 }
    verba.conversations.forEach((conversation) => {
        if (!conversation.is_muted) {
            counts[isOpsConversation(conversation) ? "ops" : "verbs"] += conversation.unread_count
        }
    })
    return counts
})

function badgeFor(item: RailItem): string | null {
    const count = item.section ? unreadBySection.value[item.section] : 0
    return count > 99 ? "99+" : count > 0 ? String(count) : null
}
</script>

<template>
    <nav class="rail" aria-label="Verba sections">
        <button
            v-for="item in items"
            :key="item.label"
            type="button"
            class="rail-item"
            :class="{ active: item.section === verba.section }"
            :disabled="!item.section"
            :title="item.section ? item.label : `${item.label}: coming in a later version`"
            :aria-label="item.label"
            @click="item.section && (verba.section = item.section)"
        >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="item.path" /></svg>
            <span>{{ item.short }}</span>
            <span v-if="badgeFor(item)" class="badge">{{ badgeFor(item) }}</span>
        </button>
        <span class="spacer" />
        <div class="me-wrap">
            <div v-if="isMenuOpen" class="me-menu" role="menu">
                <p>Signed in as <strong>{{ session.user?.name }}</strong></p>
                <button type="button" role="menuitem" @click="signOut()">Sign out</button>
            </div>
            <button type="button" class="me" :aria-expanded="isMenuOpen" :aria-label="`You: ${session.user?.name}`" @click="isMenuOpen = !isMenuOpen">
                {{ initialsOf(session.user?.name ?? "") }}
            </button>
        </div>
    </nav>
</template>

<style scoped>
.rail {
    width: 68px;
    flex: none;
    background: var(--desk-rail);
    color: var(--desk-text);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 10px 0 12px;
}

.rail-item {
    position: relative;
    width: 56px;
    height: 52px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: inherit;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3px;
    font-size: 10px;
    font-weight: 700;
}

.rail-item:hover:not(:disabled),
.rail-item.active {
    background: var(--desk-chip);
    color: var(--desk-strong);
}

.rail-item:disabled {
    opacity: 0.4;
    cursor: default;
}

.rail-item svg {
    width: 18px;
    height: 18px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.7;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.badge {
    position: absolute;
    top: 2px;
    right: 6px;
    background: var(--desk-badge);
    color: #ffffff;
    font-size: 10px;
    font-weight: 900;
    border-radius: 999px;
    padding: 0 5px;
}

.spacer {
    flex: 1;
}

.me-wrap {
    position: relative;
}

.me-menu {
    position: absolute;
    left: 44px;
    bottom: 0;
    width: 220px;
    background: #ffffff;
    color: var(--chat-text);
    border-radius: 10px;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.22);
    padding: 10px;
    z-index: 10;
}

.me-menu p {
    margin: 0 0 8px;
    font-size: 13px;
}

.me-menu button {
    width: 100%;
    border: 1px solid #e3b4bd;
    background: #ffffff;
    color: #b4233f;
    border-radius: 8px;
    padding: 6px;
}

.me {
    width: 36px;
    height: 36px;
    border: 0;
    border-radius: 8px;
    background: #e0a96d;
    color: #3a2210;
    font-weight: 900;
}
</style>
