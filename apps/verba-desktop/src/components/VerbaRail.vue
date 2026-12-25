<script setup lang="ts">
import { computed, ref } from "vue"
import type { IconDefinition } from "../icons"
import { faBell, faBellSlash, faBellSolid, faChevronRight, faCog, faEnvelopeOpen, faComments, faCommentsSolid, faHashtag, faHashtagSolid, faHomeAlt, faHomeAltSolid, faMoon, faNotes, faPencil, faPhone, faPhoneSolid, faShoppingCart, faShoppingCartSolid, faSignOut, faSiren, faSirenSolid, faSun } from "../icons"
import { openUrl } from "@tauri-apps/plugin-opener"
import { apiBaseUrl } from "../config"
import { colourMode, setColourMode } from "../theme/colourMode"
import { session, signOut } from "../session/session"
import { localeTag, phrase, t } from "../i18n"
import { dayOf } from "../state/messageText"
import { alertsFeed, unreadBySection, unreadDeskCount } from "../state/sidebar"
import { avatarUrlOf, hasSomethingUnreadIn, isDoNotDisturb, markSectionRead, openTarget, saveMyPresence, verba, type ReadableSection, type Section } from "../state/verba"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import VOpsIcon from "./VOpsIcon.vue"

interface RailItem {
    label: string
    section: Section
    icon: IconDefinition
    activeIcon: IconDefinition
}

const items: RailItem[] = [
    { label: phrase("Home"), section: "home", icon: faHomeAlt, activeIcon: faHomeAltSolid },
    { label: phrase("V·Ops"), section: "ops", icon: faShoppingCart, activeIcon: faShoppingCartSolid },
    { label: phrase("Verbs"), section: "verbs", icon: faComments, activeIcon: faCommentsSolid },
    { label: phrase("V·Desks"), section: "desks", icon: faHashtag, activeIcon: faHashtagSolid },
    { label: phrase("Activity"), section: "activity", icon: faBell, activeIcon: faBellSolid },
    { label: phrase("Calls"), section: "calls", icon: faPhone, activeIcon: faPhoneSolid },
]

const isAlertsOpen = computed(() => verba.section === "alerts")
const hasUnreadAlerts = computed(() => !!alertsFeed.value && alertsFeed.value.unread_count > 0)

function openAlerts() {
    const feed = alertsFeed.value
    if (!feed) {
        return
    }
    verba.section = "alerts"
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

const READABLE: Section[] = ["ops", "verbs", "desks", "activity", "calls"]
const sectionMenu = ref<{ section: ReadableSection, label: string, point: { x: number, y: number } } | null>(null)

function openSectionMenu(item: RailItem, event: MouseEvent) {
    if (!READABLE.includes(item.section)) {
        sectionMenu.value = null
        return
    }
    sectionMenu.value = { section: item.section as ReadableSection, label: item.label, point: { x: event.clientX, y: event.clientY } }
}

function hasUnreadIn(section: ReadableSection): boolean {
    if (section === "ops" || section === "verbs" || section === "desks") {
        return hasSomethingUnreadIn(section)
    }
    return !!badgeFor({ section } as RailItem)
}

function readSection(section: ReadableSection) {
    sectionMenu.value = null
    void markSectionRead(section)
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
            :aria-label="t(item.label)"
            @click="verba.section = item.section"
            @contextmenu.prevent="openSectionMenu(item, $event)"
        >
            <span class="rail-icon"><VOpsIcon v-if="item.section === 'ops'" :solid="verba.section === 'ops'" /><Icon v-else :icon="item.section === verba.section && !(item.section === 'verbs' && isAlertsOpen) ? item.activeIcon : item.icon" /></span>
            <span v-if="badgeFor(item)" class="badge">{{ badgeFor(item) }}</span>
            <span v-else-if="item.section === 'desks' && unreadDeskCount > 0" class="badge quiet">{{ unreadDeskCount > 99 ? "99+" : unreadDeskCount }}</span>
            <span class="rail-tip" aria-hidden="true">{{ t(item.label) }}</span>
        </button>
        <button type="button" class="rail-item" :class="{ active: verba.section === 'notes' }" :aria-label="t('My notes')" @click="verba.section = 'notes'">
            <span class="rail-icon"><Icon :icon="faNotes" /></span>
            <span class="rail-tip" aria-hidden="true">{{ t("My notes") }}</span>
        </button>
        <button
            v-if="alertsFeed"
            type="button"
            class="rail-item"
            :class="{ active: isAlertsOpen }"
            :aria-label="t('Alerts')"
            @click="openAlerts"
        >
            <span class="rail-icon"><Icon :icon="isAlertsOpen ? faSirenSolid : faSiren" /></span>
            <span v-if="hasUnreadAlerts" class="alert-dot" aria-hidden="true" />
            <span class="rail-tip" aria-hidden="true">{{ hasUnreadAlerts ? t("Alerts: something needs a look") : t("Alerts") }}</span>
        </button>
        <span class="spacer" />
        <button type="button" class="mode-toggle" :class="colourMode" :title="colourMode === 'dark' ? t('Light mode') : t('Dark mode')" :aria-label="colourMode === 'dark' ? t('Light mode') : t('Dark mode')" @click="setColourMode(colourMode === 'dark' ? 'light' : 'dark')">
            <Icon :icon="faSun" class="mode-icon sun" />
            <Icon :icon="faMoon" class="mode-icon moon" />
        </button>
        <button ref="meButton" type="button" class="me" :aria-expanded="isMenuOpen" :aria-label="t('You: :name', { name: session.user?.name ?? '' })" @click="openMeMenu">
            <PersonAvatar :name="session.user?.name ?? ''" :url="avatarUrlOf(session.user?.id)" :colour-id="session.user?.id ?? 0" :size="24" :radius="6" />
            <span v-if="verba.myStatusEmoji" class="status-emoji">{{ verba.myStatusEmoji }}</span>
        </button>
        <FloatingLayer v-if="sectionMenu" :point="sectionMenu.point" @close="sectionMenu = null">
            <div class="menu section-menu" role="menu" :aria-label="t(sectionMenu.label)">
                <button type="button" role="menuitem" :disabled="!hasUnreadIn(sectionMenu.section)" @click="readSection(sectionMenu.section)"><Icon :icon="faEnvelopeOpen" /> {{ sectionMenu.section === "calls" ? t("Mark calls as seen") : t("Mark all as read") }}</button>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="isMenuOpen" :point="menuPoint" @close="isMenuOpen = false">
            <div class="menu me-menu" role="menu">
                <div class="me-head">
                    <button type="button" class="me-picture" :title="t('Change picture in aiku')" :aria-label="t('Change picture in aiku')" @click="choose(() => openUrl(`${apiBaseUrl}/profile`))">
                        <PersonAvatar :name="session.user?.name ?? ''" :url="avatarUrlOf(session.user?.id)" :colour-id="session.user?.id ?? 0" :size="44" :radius="999" />
                        <span class="me-picture-change"><Icon :icon="faPencil" /></span>
                        <span class="me-picture-dot" :class="{ dnd: isDoNotDisturb }" />
                    </button>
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
                <button type="button" @click="choose(() => (verba.section = 'settings'))"><Icon :icon="faCog" /> {{ t("Settings") }}</button>
                <button type="button" @click="choose(signOut)"><Icon :icon="faSignOut" /> {{ t("Sign out") }}</button>
            </div>
        </FloatingLayer>
    </nav>
</template>

<style scoped>
.rail {
    width: 56px;
    flex: none;
    background: var(--desk-rail);
    color: var(--desk-text);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 10px 0 12px;
}

.rail-item {
    position: relative;
    flex: none;
    width: 40px;
    height: 40px;
    border: 0;
    border-radius: 10px;
    padding: 0;
    background: transparent;
    color: inherit;
    display: grid;
    place-items: center;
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
    width: 20px;
    height: 20px;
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

.rail-tip {
    position: absolute;
    left: calc(100% + 14px);
    top: 50%;
    z-index: 40;
    transform: translateY(-50%);
    padding: 6px 10px;
    border-radius: 7px;
    background: #1b1420;
    color: #ffffff;
    font-size: 13px;
    line-height: 16px;
    font-weight: 700;
    white-space: nowrap;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.12);
    pointer-events: none;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.12s var(--ease-out), visibility 0s 0.12s;
}

.rail-tip::before {
    content: "";
    position: absolute;
    left: -4px;
    top: 50%;
    width: 8px;
    height: 8px;
    background: inherit;
    transform: translateY(-50%) rotate(45deg);
}

.rail-item:not(.active):hover .rail-tip,
.rail-item:not(.active):focus-visible .rail-tip {
    opacity: 1;
    visibility: visible;
    transition-delay: 3s;
}

.rail-item:active .rail-icon {
    transform: scale(0.92);
}

.badge {
    position: absolute;
    top: 3px;
    left: 22px;
    box-sizing: border-box;
    min-width: 14px;
    padding: 0 4px;
    border-radius: 999px;
    background: var(--desk-badge);
    box-shadow: 0 0 0 2px var(--desk-rail);
    color: #ffffff;
    font-size: 10px;
    line-height: 14px;
    font-weight: 900;
    text-align: center;
}

.alert-dot {
    position: absolute;
    top: 6px;
    left: 25px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--desk-badge);
    box-shadow: 0 0 0 2px var(--desk-rail);
    animation: alert-pulse 1.8s ease-in-out infinite;
}

.badge.quiet {
    background: var(--desk-chip-strong);
    background: color-mix(in srgb, var(--desk-strong) 30%, var(--desk-rail));
    color: var(--desk-strong);
    font-weight: 700;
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

.me-picture {
    position: relative;
    flex: none;
    padding: 0;
    border: 0;
    border-radius: 999px;
    background: transparent;
    cursor: pointer;
}

.me-picture-change {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.5);
    color: #ffffff;
    font-size: 14px;
    opacity: 0;
    transition: opacity 0.15s var(--ease-out);
}

.me-picture:hover .me-picture-change,
.me-picture:focus-visible .me-picture-change {
    opacity: 1;
}

.me-picture-dot {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 12px;
    height: 12px;
    border-radius: 999px;
    border: 2px solid var(--surface);
    background: #2bac76;
}

.me-picture-dot.dnd {
    background: #e8a33d;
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

.mode-toggle {
    position: relative;
    flex: none;
    width: 32px;
    height: 32px;
    margin-bottom: 6px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--rail-muted, currentColor);
    overflow: hidden;
    cursor: pointer;
    transition: background-color 0.2s var(--ease-out), transform 0.2s var(--ease-out);
}

.mode-toggle:hover {
    background: color-mix(in srgb, currentColor 14%, transparent);
    transform: scale(1.08);
}

.mode-toggle:active {
    transform: scale(0.94);
}

.mode-icon {
    position: absolute;
    inset: 0;
    margin: auto;
    font-size: 16px;
    transition: transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.3s ease;
}

.mode-toggle.light .sun,
.mode-toggle.dark .moon {
    transform: rotate(0deg) scale(1);
    opacity: 1;
}

.mode-toggle.light .moon {
    transform: rotate(-90deg) scale(0.3);
    opacity: 0;
}

.mode-toggle.dark .sun {
    transform: rotate(90deg) scale(0.3);
    opacity: 0;
}

.mode-toggle:hover .sun {
    transform: rotate(45deg) scale(1.05);
}

.mode-toggle.dark:hover .sun {
    transform: rotate(90deg) scale(0.3);
}

.mode-toggle:hover .moon {
    transform: rotate(-18deg) scale(1.05);
}

.mode-toggle.light:hover .moon {
    transform: rotate(-90deg) scale(0.3);
}

@media (prefers-reduced-motion: reduce) {
    .mode-toggle,
    .mode-icon {
        transition: none;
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
    right: -5px;
    bottom: -5px;
    font-size: 12px;
    line-height: 1;
}
</style>
