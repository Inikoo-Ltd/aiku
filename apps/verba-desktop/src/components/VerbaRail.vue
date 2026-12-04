<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { ref } from "vue"
import type { IconDefinition } from "@fortawesome/fontawesome-svg-core"
import { apiBaseUrl } from "../config"
import { faBell, faCog, faComments, faHashtag, faHomeAlt, faPhone, faSearch, faShoppingCart, faSignOut } from "../icons"
import { session, signOut } from "../session/session"
import { unreadBySection } from "../state/sidebar"
import { verba, type Section } from "../state/verba"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

interface RailItem {
    label: string
    short: string
    section: Section
    icon: IconDefinition
}

const items: RailItem[] = [
    { label: "Home", short: "Home", section: "home", icon: faHomeAlt },
    { label: "V·Ops", short: "V·Ops", section: "ops", icon: faShoppingCart },
    { label: "Verbs (DMs)", short: "Verbs", section: "verbs", icon: faComments },
    { label: "V·Desks", short: "Desks", section: "desks", icon: faHashtag },
    { label: "Activity", short: "Activity", section: "activity", icon: faBell },
    { label: "Calls", short: "Calls", section: "calls", icon: faPhone },
    { label: "Search V·Desks", short: "Search", section: "search", icon: faSearch },
]

const isMenuOpen = ref(false)
const meButton = ref<HTMLElement | null>(null)

function badgeFor(item: RailItem): string | null {
    const counts: Partial<Record<Section, number>> = { ...unreadBySection.value, activity: verba.activityUnread, calls: verba.missedCalls }
    const count = counts[item.section] ?? 0
    return count > 99 ? "99+" : count > 0 ? String(count) : null
}

function choose(action: () => unknown) {
    isMenuOpen.value = false
    void action()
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
            :title="item.label"
            :aria-label="item.label"
            @click="verba.section = item.section"
        >
            <Icon :icon="item.icon" class="rail-icon" />
            <span>{{ item.short }}</span>
            <span v-if="badgeFor(item)" class="badge">{{ badgeFor(item) }}</span>
        </button>
        <span class="spacer" />
        <button ref="meButton" type="button" class="me" :aria-expanded="isMenuOpen" :aria-label="`You: ${session.user?.name}`" @click="isMenuOpen = true">
            <PersonAvatar :name="session.user?.name ?? ''" :colour-id="session.user?.id ?? 0" :size="36" />
            <span v-if="verba.myStatusEmoji" class="status-emoji">{{ verba.myStatusEmoji }}</span>
        </button>
        <FloatingLayer v-if="isMenuOpen" :anchor="meButton" @close="isMenuOpen = false">
            <div class="menu me-menu" role="menu">
                <p class="signed-in">Signed in as <strong>{{ session.user?.name }}</strong></p>
                <button type="button" @click="choose(() => (verba.section = 'settings'))"><Icon :icon="faCog" /> Settings and status</button>
                <button type="button" @click="choose(() => openUrl(`${apiBaseUrl}/vx/slack-connect`))"><Icon :icon="faHashtag" /> Connect your Slack</button>
                <hr>
                <button type="button" @click="choose(signOut)"><Icon :icon="faSignOut" /> Sign out</button>
            </div>
        </FloatingLayer>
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

.me-menu {
    width: 240px;
}

.signed-in {
    margin: 4px 10px 6px;
    font-size: 13px;
}

.me {
    position: relative;
    border: 0;
    padding: 0;
    background: transparent;
    border-radius: 8px;
}

.status-emoji {
    position: absolute;
    right: -6px;
    bottom: -6px;
    font-size: 14px;
    line-height: 1;
}
</style>
