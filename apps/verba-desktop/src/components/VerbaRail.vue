<script setup lang="ts">
import { computed, ref } from "vue"
import type { IconDefinition } from "../icons"
import { faBell, faBellSlash, faBellSolid, faChevronRight, faCog, faComments, faCommentsSolid, faHashtag, faHashtagSolid, faHomeAlt, faHomeAltSolid, faMoon, faPhone, faPhoneSolid, faShoppingCart, faShoppingCartSolid, faSignOut, faSiren, faSirenSolid, faSun } from "../icons"
import { colourMode, setColourMode } from "../theme/colourMode"
import { session, signOut } from "../session/session"
import { localeTag, phrase, t } from "../i18n"
import { dayOf } from "../state/messageText"
import { alertsFeed, unreadBySection } from "../state/sidebar"
import { avatarUrlOf, isDoNotDisturb, openTarget, saveMyPresence, verba, type Section } from "../state/verba"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import VOpsIcon from "./VOpsIcon.vue"

interface RailItem {
    label: string
    short: string
    section: Section
    icon: IconDefinition
    activeIcon: IconDefinition
}

const items: RailItem[] = [
    { label: phrase("Home"), short: phrase("Home"), section: "home", icon: faHomeAlt, activeIcon: faHomeAltSolid },
    { label: phrase("V·Ops"), short: phrase("V·Ops"), section: "ops", icon: faShoppingCart, activeIcon: faShoppingCartSolid },
    { label: phrase("Verbs"), short: phrase("Verbs"), section: "verbs", icon: faComments, activeIcon: faCommentsSolid },
    { label: phrase("V·Desks"), short: phrase("Desks"), section: "desks", icon: faHashtag, activeIcon: faHashtagSolid },
    { label: phrase("Activity"), short: phrase("Activity"), section: "activity", icon: faBell, activeIcon: faBellSolid },
    { label: phrase("Calls"), short: phrase("Calls"), section: "calls", icon: faPhone, activeIcon: faPhoneSolid },
]

const isAlertsOpen = computed(() => verba.section === "verbs" && verba.active?.kind === "verba" && verba.active.ulid === alertsFeed.value?.ulid)
const hasUnreadAlerts = computed(() => !!alertsFeed.value && alertsFeed.value.unread_count > 0)

function openAlerts() {
    const feed = alertsFeed.value
    if (!feed) {
        return
    }
    verba.section = "verbs"
    void openTarget({ kind: "verba", ulid: feed.ulid }).catch(() => undefined)
}

const isMenuOpen = ref(false)
const isPauseOpen = ref(false)
const meButton = ref<HTMLElement | null>(null)
const menuPoint = ref<{ x: number, y: number } | null>(null)

const PAUSE_OPTIONS = [
    { minutes: 30, label: phrase("For 30 minutes") },
    { minutes: 60, label: phrase("For 1 hour") },
    { minutes: 240, label: phrase("For 4 hours") },
    { minutes: 480, label: phrase("For 8 hours") },
    { minutes: -1, label: phrase("Until I turn it back on") },
]

const myStatus = computed(() => {
    const status = verba.myPresence?.staff_status
    return status && (status.emoji || status.text) ? status : null
})

const timeFormat = () => new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" })
const describeUntil = (iso: string | null | undefined) => {
    if (!iso) {
        return ""
    }
    const date = new Date(iso)
    if (date.getFullYear() > 2090) {
        return null
    }
    return date.toDateString() === new Date().toDateString() ? timeFormat().format(date) : `${dayOf(iso)} ${timeFormat().format(date)}`
}
const untilLabel = computed(() => describeUntil(myStatus.value?.until))
const pausedLine = computed(() => (focusUntilLabel.value ? t("Notifications paused until :time", { time: focusUntilLabel.value }) : t("Notifications paused until you turn them back on")))
const statusUntilLine = computed(() => (untilLabel.value ? t("until :time", { time: untilLabel.value }) : t("until you clear it")))
const focusUntilLabel = computed(() => describeUntil(verba.myPresence?.focus_until))

function openMeMenu() {
    const rect = meButton.value?.getBoundingClientRect()
    menuPoint.value = rect ? { x: rect.right + 8, y: rect.bottom } : null
    isMenuOpen.value = true
}

function badgeFor(item: RailItem): string | null {
    const counts: Partial<Record<Section, number>> = { ...unreadBySection.value, activity: verba.activityUnread, calls: verba.missedCalls }
    const count = counts[item.section] ?? 0
    return count > 99 ? "99+" : count > 0 ? String(count) : null
}

function choose(action: () => unknown) {
    isMenuOpen.value = false
    void Promise.resolve(action()).catch(() => undefined)
}
</script>

<template>
    <nav class="rail" :aria-label="t('Verba sections')">
        <button
            v-for="item in items"
            :key="item.label"
            type="button"
            class="rail-item"
            :class="{ active: item.section === verba.section && !(item.section === 'verbs' && isAlertsOpen) }"
            :title="t(item.label)"
            :aria-label="t(item.label)"
            @click="verba.section = item.section"
        >
            <span class="rail-icon"><VOpsIcon v-if="item.section === 'ops'" :solid="verba.section === 'ops'" /><Icon v-else :icon="item.section === verba.section && !(item.section === 'verbs' && isAlertsOpen) ? item.activeIcon : item.icon" /></span>
            <span>{{ t(item.short) }}</span>
            <span v-if="badgeFor(item)" class="badge">{{ badgeFor(item) }}</span>
        </button>
        <button
            v-if="alertsFeed"
            type="button"
            class="rail-item"
            :class="{ active: isAlertsOpen }"
            :title="hasUnreadAlerts ? t('Alerts: something needs a look') : t('Alerts')"
            :aria-label="t('Alerts')"
            @click="openAlerts"
        >
            <span class="rail-icon"><Icon :icon="isAlertsOpen ? faSirenSolid : faSiren" /></span>
            <span>{{ t("Alerts") }}</span>
            <span v-if="hasUnreadAlerts" class="alert-dot" aria-hidden="true" />
        </button>
        <span class="spacer" />
        <button ref="meButton" type="button" class="me" :aria-expanded="isMenuOpen" :aria-label="t('You: :name', { name: session.user?.name ?? '' })" @click="openMeMenu">
            <PersonAvatar :name="session.user?.name ?? ''" :url="avatarUrlOf(session.user?.id)" :colour-id="session.user?.id ?? 0" :size="36" />
            <span v-if="verba.myStatusEmoji" class="status-emoji">{{ verba.myStatusEmoji }}</span>
        </button>
        <FloatingLayer v-if="isMenuOpen" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu me-menu" role="menu">
                <div class="me-head">
                    <PersonAvatar :name="session.user?.name ?? ''" :colour-id="session.user?.id ?? 0" :size="40" />
                    <span class="me-text">
                        <strong>{{ session.user?.name }}</strong>
                        <span class="presence-line"><span class="dot" :class="{ dnd: isDoNotDisturb, online: !isDoNotDisturb }" />{{ isDoNotDisturb ? pausedLine : t("Active") }}</span>
                        <span v-if="myStatus" class="presence-line status-line">{{ myStatus.emoji }} {{ myStatus.text }}<template v-if="myStatus.until"> · {{ statusUntilLine }}</template></span>
                    </span>
                </div>
                <hr>
                <button v-if="isDoNotDisturb" type="button" @click="choose(() => saveMyPresence({ focus_minutes: 0 }))"><Icon :icon="faBell" /> {{ t("Resume notifications") }}</button>
                <div v-else class="submenu-host" @mouseenter="isPauseOpen = true" @mouseleave="isPauseOpen = false">
                    <button type="button" class="has-submenu" :class="{ open: isPauseOpen }" aria-haspopup="menu" :aria-expanded="isPauseOpen" @click="isPauseOpen = !isPauseOpen">
                        <Icon :icon="faBellSlash" /> {{ t("Pause notifications") }} <Icon :icon="faChevronRight" class="chevron" />
                    </button>
                    <div v-if="isPauseOpen" class="menu submenu" role="menu">
                        <button v-for="option in PAUSE_OPTIONS" :key="option.minutes" type="button" role="menuitem" @click="choose(() => saveMyPresence({ focus_minutes: option.minutes }))">{{ t(option.label) }}</button>
                    </div>
                </div>
                <hr>
                <button type="button" @click="choose(() => setColourMode(colourMode === 'dark' ? 'light' : 'dark'))"><Icon :icon="colourMode === 'dark' ? faSun : faMoon" /> {{ colourMode === "dark" ? t("Light mode") : t("Dark mode") }}</button>
                <button type="button" @click="choose(() => (verba.section = 'settings'))"><Icon :icon="faCog" /> {{ t("Settings") }}</button>
                <button type="button" @click="choose(signOut)"><Icon :icon="faSignOut" /> {{ t("Sign out") }}</button>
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
    gap: 2px;
    font-size: 10px;
    line-height: 12px;
    font-weight: 700;
    transition: background 0.15s, color 0.15s;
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
    width: 24px;
    height: 24px;
    display: grid;
    place-items: center;
    font-size: 20px;
    transition: transform 0.15s var(--ease-out);
}

.rail-icon .verba-icon {
    width: 20px;
    height: 20px;
    vertical-align: 0;
    shape-rendering: geometricPrecision;
}

.rail-item:active .rail-icon {
    transform: scale(0.92);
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

.alert-dot {
    position: absolute;
    top: 7px;
    right: 15px;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #e01e5a;
    box-shadow: 0 0 0 2px var(--desk-rail);
    animation: alert-pulse 1.8s ease-in-out infinite;
}

@keyframes alert-pulse {
    50% {
        box-shadow: 0 0 0 2px var(--desk-rail), 0 0 0 5px rgba(224, 30, 90, 0.25);
    }
}

.spacer {
    flex: 1;
}

.me-menu {
    width: 300px;
}

.me-head {
    display: flex;
    gap: 10px;
    align-items: center;
    padding: 6px 8px 10px;
}

.me-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.presence-line {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: var(--chat-muted);
}

.presence-line .dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.dot.online {
    background: #2bac76;
}

.dot.dnd {
    background: #b45309;
}

.status-line {
    color: var(--chat-text);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.submenu-host {
    position: relative;
}

.has-submenu {
    width: 100%;
}

.has-submenu .chevron {
    margin-left: auto;
    width: 10px !important;
    font-size: 10px;
}

.has-submenu.open {
    background: var(--surface-soft);
}

.floating-panel .submenu,
.submenu {
    position: absolute !important;
    left: calc(100% + 2px);
    bottom: -6px;
    min-width: 200px;
    animation: submenu-in 0.12s var(--ease-out);
}

.submenu::before {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: -10px;
    width: 10px;
}

@keyframes submenu-in {
    from {
        opacity: 0;
        transform: translateX(-4px);
    }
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
