<script setup lang="ts">
import { ref } from "vue"
import { session, signOut } from "../session/session"
import { unreadBySection } from "../state/sidebar"
import { verba, type Section } from "../state/verba"
import { initialsOf } from "../state/messageText"
import type { IconDefinition } from "@fortawesome/fontawesome-svg-core"
import { faBell, faComments, faHashtag, faHomeAlt, faPhone, faShoppingCart, faSignOut } from "../icons"
import Icon from "./Icon.vue"

interface RailItem {
    label: string
    short: string
    section: Section | null
    icon: IconDefinition
}

const items: RailItem[] = [
    { label: "Home", short: "Home", section: null, icon: faHomeAlt },
    { label: "V·Ops", short: "V·Ops", section: "ops", icon: faShoppingCart },
    { label: "Verbs (DMs)", short: "Verbs", section: "verbs", icon: faComments },
    { label: "V·Desks", short: "Desks", section: "desks", icon: faHashtag },
    { label: "Activity", short: "Activity", section: null, icon: faBell },
    { label: "Calls", short: "Calls", section: null, icon: faPhone },
]

const isMenuOpen = ref(false)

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
            <Icon :icon="item.icon" class="rail-icon" />
            <span>{{ item.short }}</span>
            <span v-if="badgeFor(item)" class="badge">{{ badgeFor(item) }}</span>
        </button>
        <span class="spacer" />
        <div class="me-wrap">
            <div v-if="isMenuOpen" class="me-menu" role="menu">
                <p>Signed in as <strong>{{ session.user?.name }}</strong></p>
                <button type="button" role="menuitem" @click="signOut()"><Icon :icon="faSignOut" /> Sign out</button>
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

.rail-icon {
    font-size: 18px;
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
