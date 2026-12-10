<script setup lang="ts">
import { computed, reactive, ref } from "vue"
import { liveState } from "../live/liveConnection"
import { sidebarSections, type SidebarRow } from "../state/sidebar"
import type { IconDefinition } from "../icons"
import type { SlackDesk } from "../api/types"
import { archive, askToJoinDesk, isDoNotDisturb, isSameTarget, isStarred, markEverythingRead, markTargetRead, openTarget, reloadEverything, toggleMute, toggleStar, toggleWatch, verba } from "../state/verba"
import { faPhone, faVideo } from "../icons"
import { startCallIn } from "../state/calls"
import { faNotes } from "../icons"
import { faArchive, faBell, faBellSlash, faChevronRight, faCommentPlus, faComments, faEnvelopeOpen, faEllipsisH, faEye, faHashtag, faKeyboard, faLock, faPlus, faSearch, faSiren, faStarRegular, faStarSolid } from "../icons"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import TeamCrest from "./TeamCrest.vue"
import NewChatDialog from "./NewChatDialog.vue"
import NewDeskDialog from "./NewDeskDialog.vue"
import { firstProblemOf } from "../api/verba"
import { ui } from "../state/ui"
import { faCommentsSolid, faHashtagSolid, faShoppingCartSolid } from "../icons"
import VOpsIcon from "./VOpsIcon.vue"
import { phrase, t, tp } from "../i18n"

const SECTION_TITLES: Record<string, string> = { verbs: phrase("Verbs"), ops: phrase("V·Ops"), desks: phrase("V·Desks") }
const SECTION_ICONS: Record<string, IconDefinition> = { verbs: faCommentsSolid, ops: faShoppingCartSolid, desks: faHashtagSolid }
const sectionTitle = computed(() => t(SECTION_TITLES[verba.section] ?? "Verbs"))
const sectionIcon = computed(() => SECTION_ICONS[verba.section] ?? faCommentsSolid)
const closedSections = reactive<Record<string, boolean>>({})
const menuFor = ref<{ row: SidebarRow, anchor: HTMLElement | null, point: { x: number, y: number } | null } | null>(null)

function openRowMenu(row: SidebarRow, event: MouseEvent, point: { x: number, y: number } | null) {
    menuFor.value = { row, anchor: event.currentTarget as HTMLElement, point }
}

const canCallRow = (row: SidebarRow) => !!verba.settings?.calls_enabled && row.conversation?.type === "dm" && !row.conversation.team && !row.conversation.is_alerts_feed && !row.conversation.context_type

const markRowRead = async (row: SidebarRow) => markTargetRead(row.target)
const isNewChatOpen = ref(false)
const isNewDeskOpen = ref(false)
const problem = ref<string | null>(null)
const askingFor = ref<number | null>(null)

async function askToJoin(desk: SlackDesk) {
    askingFor.value = desk.id
    problem.value = null
    try {
        await askToJoinDesk(desk)
    } catch (error) {
        problem.value = t(":title: :problem", { title: desk.name ?? "", problem: firstProblemOf(error) })
    } finally {
        askingFor.value = null
    }
}

const isClosed = (title: string, startsClosed?: boolean) => closedSections[title] ?? !!startsClosed

function toggleSection(title: string, startsClosed?: boolean) {
    closedSections[title] = !isClosed(title, startsClosed)
}

async function act(row: SidebarRow, action: (row: SidebarRow) => Promise<unknown>) {
    menuFor.value = null
    problem.value = null
    try {
        await action(row)
    } catch (error) {
        problem.value = t(":title: :problem", { title: row.title, problem: firstProblemOf(error) })
    }
}

const connectionState = computed(() => (liveState.value === "offline" && !verba.loadError && verba.hasLoadedConversations ? "slow" : liveState.value))
const myStatusLine = computed(() => [verba.myPresence?.staff_status?.emoji, verba.myPresence?.staff_status?.text].filter(Boolean).join(" "))
const hasMyStatus = computed(() => myStatusLine.value !== "")
const footerState = computed<{ dot: string | null, label: string }>(() => {
    if (connectionState.value !== "connected") {
        return { dot: connectionState.value, label: liveLabel.value }
    }
    if (hasMyStatus.value) {
        return { dot: isDoNotDisturb.value ? "paused" : null, label: myStatusLine.value }
    }
    if (isDoNotDisturb.value) {
        return { dot: "paused", label: t("Notifications paused") }
    }
    return { dot: "connected", label: t("Online") }
})
const liveLabel = computed(() => ({ connected: t("Online"), connecting: t("Connecting…"), slow: t("Online, new messages may take up to a minute"), offline: t("Offline, no connection") })[connectionState.value])
</script>

<template>
    <aside class="sidebar" :aria-label="sectionTitle" @click="menuFor = null">
        <div class="sidebar-head">
            <span class="head-icon"><VOpsIcon v-if="verba.section === 'ops'" solid /><Icon v-else :icon="sectionIcon" /></span>
            <strong>{{ sectionTitle }}</strong>
            <button type="button" class="head-button" :title="t('Mark all as read (Shift+Esc)')" :aria-label="t('Mark all as read')" @click="markEverythingRead()"><Icon :icon="faEnvelopeOpen" /></button>
            <button v-if="verba.section === 'verbs'" type="button" class="head-button" :title="t('New Verb')" :aria-label="t('New Verb')" @click="isNewChatOpen = true"><Icon :icon="faCommentPlus" /></button>
            <button v-if="verba.section === 'desks'" type="button" class="head-button" :title="verba.settings?.is_verba_admin ? t('Browse or create V·Desks') : t('Browse V·Desks')" :aria-label="verba.settings?.is_verba_admin ? t('Browse or create V·Desks') : t('Browse V·Desks')" @click="isNewDeskOpen = true"><Icon :icon="faPlus" /></button>
        </div>
        <label class="filter">
            <Icon :icon="faSearch" />
            <input v-model="verba.filter" :placeholder="t('Filter :section', { section: sectionTitle })" :aria-label="t('Filter :section', { section: sectionTitle })" @keydown.esc.stop="verba.filter = ''">
        </label>
        <div class="list themed-scroll on-dark">
            <div v-if="verba.loadError && !verba.conversations.length" class="notice error-box">
                <strong>{{ t("Could not load your chats") }}</strong>
                <span>{{ verba.loadError }}</span>
                <button type="button" class="retry" @click="reloadEverything()">{{ t("Try again") }}</button>
            </div>
            <div v-else-if="!verba.hasLoadedConversations && !verba.conversations.length" class="skeleton-list" :aria-label="t('Loading chats')">
                <div v-for="index in 12" :key="index" class="skeleton-row">
                    <span class="skeleton" style="width: 20px; height: 20px; border-radius: 6px" />
                    <span class="skeleton" :style="{ width: `${40 + ((index * 37) % 45)}%`, height: '11px' }" />
                </div>
            </div>
            <p v-else-if="!sidebarSections.length" class="notice">{{ verba.filter ? t("No chats match.") : t("No chats here yet.") }}</p>
            <p v-if="problem" class="notice problem-line">{{ problem }}</p>
            <section v-for="section in sidebarSections" :key="section.key">
                <button v-if="section.title" type="button" class="section-title" :aria-expanded="!isClosed(section.key, section.startsClosed)" @click.stop="toggleSection(section.key, section.startsClosed)">
                    <Icon :icon="faChevronRight" class="chevron" :class="{ open: !isClosed(section.key, section.startsClosed) }" /> {{ section.title }}
                </button>
                <template v-if="!section.title || !isClosed(section.key, section.startsClosed)">
                    <div v-for="row in section.rows" :key="row.key" class="row-wrap">
                        <div v-if="row.listedDesk" class="row listed" :title="row.listedDesk.member_count ? tp(':count member', ':count members', row.listedDesk.member_count) : undefined">
                            <span class="mark-wrap"><span class="mark glyph"><Icon :icon="faLock" /></span></span>
                            <span class="name">{{ row.title }}</span>
                            <span v-if="row.listedDesk.requested" class="asked">{{ t("Asked") }}</span>
                            <button v-else type="button" class="ask" :disabled="askingFor === row.listedDesk.id" @click="askToJoin(row.listedDesk)">{{ t("Ask to join") }}</button>
                        </div>
                        <button
                            v-else
                            type="button"
                            class="row"
                            :class="{ active: isSameTarget(row.target, verba.active), unread: row.unread > 0, muted: row.isMuted, 'menu-open': menuFor?.row.key === row.key }"
                            @click="openTarget(row.target)"
                            @contextmenu.prevent="openRowMenu(row, $event, { x: $event.clientX, y: $event.clientY })"
                        >
                            <span class="mark-wrap">
                                <PersonAvatar v-if="row.markColour" :name="row.title" :url="row.avatarUrl" :colour-id="row.colourId" :size="20" :radius="5" />
                                <span v-else-if="row.mark === '#'" class="mark glyph"><Icon :icon="faHashtag" /></span>
                                <span v-else-if="row.mark === 'lock'" class="mark glyph"><Icon :icon="faLock" /></span>
                                <span v-else-if="row.mark === 'siren'" class="mark glyph siren"><Icon :icon="faSiren" /></span>
                                <span v-else-if="row.mark === 'notes'" class="mark glyph notes"><Icon :icon="faNotes" /></span>
                                <TeamCrest v-else-if="row.conversation?.team" :name="row.title" :crest="row.conversation.team.crest" :logo="row.conversation.team.logo" :size="20" />
                                <span v-else class="mark">{{ row.mark }}</span>
                                <span v-if="row.isOnline !== null" class="presence" :class="{ online: row.isOnline }" />
                            </span>
                            <span class="name">{{ row.title }}</span>
                            <span v-if="row.isMuted" class="muted-bell" :title="t('Muted')" :aria-label="t('Muted')"><Icon :icon="faBellSlash" /></span>
                            <span v-if="row.hasMention" class="badge" :aria-label="t('You were mentioned')">@</span>
                            <span v-else-if="row.unread > 0" class="badge">{{ row.unread > 99 ? "99+" : row.unread }}</span>
                        </button>
                        <button v-if="!row.listedDesk" type="button" class="row-more" :aria-label="t('More for :title', { title: row.title })" @click.stop="openRowMenu(row, $event, null)"><Icon :icon="faEllipsisH" /></button>
                    </div>
                </template>
            </section>
        </div>
        <FloatingLayer v-if="menuFor" :anchor="menuFor.point ? null : menuFor.anchor" :point="menuFor.point" @close="menuFor = null">
            <div class="menu" role="menu">
                <button type="button" @click="act(menuFor.row, (row) => openTarget(row.target))"><Icon :icon="faComments" /> {{ t("Open") }}</button>
                <button v-if="menuFor.row.unread > 0 || menuFor.row.hasMention" type="button" @click="act(menuFor.row, (row) => markRowRead(row))"><Icon :icon="faEnvelopeOpen" /> {{ t("Mark as read") }}</button>
                <button type="button" @click="act(menuFor.row, (row) => toggleStar(row.target))"><Icon :icon="isStarred(menuFor.row.target) ? faStarSolid : faStarRegular" /> {{ isStarred(menuFor.row.target) ? t("Remove from Starred") : t("Add to Starred") }}</button>
                <template v-if="canCallRow(menuFor.row)">
                    <button type="button" @click="act(menuFor.row, (row) => startCallIn(row.conversation!.ulid, 'voice'))"><Icon :icon="faPhone" /> {{ t("Voice call") }}</button>
                    <button type="button" @click="act(menuFor.row, (row) => startCallIn(row.conversation!.ulid, 'video'))"><Icon :icon="faVideo" /> {{ t("Video call") }}</button>
                    <hr>
                </template>
                <template v-if="menuFor.row.conversation">
                    <button type="button" @click="act(menuFor.row, (row) => toggleMute(row.conversation!))"><Icon :icon="menuFor.row.conversation.is_muted ? faBell : faBellSlash" /> {{ menuFor.row.conversation.is_muted ? t("Unmute") : t("Mute") }}</button>
                    <button v-if="menuFor.row.conversation.is_watching !== undefined" type="button" @click="act(menuFor.row, (row) => toggleWatch(row.conversation!))"><Icon :icon="faEye" /> {{ menuFor.row.conversation.is_watching ? t("Stop watching") : t("Watch: always in my list") }}</button>
                    <hr>
                    <button type="button" @click="act(menuFor.row, (row) => archive(row.conversation!))"><Icon :icon="faArchive" /> {{ t("Archive") }}</button>
                </template>
            </div>
        </FloatingLayer>
        <button type="button" class="status" :title="t(':status. Click to set your status.', { status: liveLabel })" @click="verba.isStatusDialogOpen = true">
            <span v-if="footerState.dot" class="dot" :class="footerState.dot" />
            <span class="my-status" :class="{ muted: !hasMyStatus }">{{ footerState.label }}</span>
        </button>
        <button type="button" class="shortcuts" :title="t('Keyboard shortcuts (Ctrl+/)')" @click="ui.isShortcutsOpen = true">
            <Icon :icon="faKeyboard" />
            <span class="shortcuts-label">{{ t("Keyboard shortcuts") }}</span>
            <kbd>Ctrl</kbd><kbd>/</kbd>
        </button>
        <NewChatDialog v-if="isNewChatOpen" @close="isNewChatOpen = false" />
        <NewDeskDialog v-if="isNewDeskOpen" @close="isNewDeskOpen = false" />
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
    height: 52px;
    flex: none;
    padding: 0 10px 0 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.head-icon {
    color: var(--desk-strong);
    font-size: 15px;
    opacity: 0.9;
}

.sidebar-head strong {
    flex: 1;
    color: var(--desk-strong);
    font-size: 17px;
    font-weight: 900;
    letter-spacing: -0.01em;
}

.head-button {
    display: inline-grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: var(--radius);
    background: transparent;
    color: var(--desk-text);
    font-size: 14px;
    transition: background 0.12s, color 0.12s;
}

.head-button:hover {
    background: var(--desk-hover);
    color: var(--desk-strong);
}

.filter {
    margin: 0 12px 8px;
    display: flex;
    align-items: center;
    gap: 8px;
    height: 32px;
    border-radius: var(--radius);
    background: var(--desk-chip);
    padding: 0 10px;
    font-size: 13px;
    border: 1px solid transparent;
    transition: border-color 0.12s, background 0.12s;
}

.filter:focus-within {
    border-color: var(--desk-chip-strong);
}

.chevron {
    font-size: 9px;
    transition: transform 0.15s;
}

.chevron.open {
    transform: rotate(90deg);
}

.mark.glyph.siren {
    color: #e01e5a;
}

.mark.glyph.notes {
    color: #e8a33d;
    opacity: 1;
}

.mark.glyph {
    font-size: 13px;
    opacity: 0.85;
}

.filter input {
    border: 0;
    background: transparent;
    color: var(--desk-strong);
    width: 100%;
    font-size: 14px;
    outline: none;
}

.filter input::placeholder {
    color: var(--desk-text);
    opacity: 0.8;
}

.list {
    flex: 1;
    overflow: auto;
    padding: 0 8px 12px;
}

.skeleton-row {
    display: flex;
    align-items: center;
    gap: 10px;
    height: 30px;
    padding: 0 10px;
}

.notice {
    margin: 12px 8px;
    font-size: 13px;
}

.error-box {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 12px;
    border-radius: var(--radius);
    background: var(--desk-chip);
    color: var(--desk-strong);
}

.error-box span {
    color: var(--desk-text);
}

.retry {
    align-self: flex-start;
    margin-top: 4px;
    border: 0;
    border-radius: 6px;
    background: var(--desk-chip-strong);
    color: var(--desk-strong);
    padding: 4px 10px;
    font-size: 12px;
    font-weight: 700;
}

.problem-line {
    color: #ff9db3;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 6px;
    width: 100%;
    margin: 12px 0 2px;
    border: 0;
    background: transparent;
    color: inherit;
    font-size: 13px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 6px;
    opacity: 0.9;
}

.section-title:hover {
    background: var(--desk-hover);
}

.row-wrap {
    position: relative;
}

.row.listed {
    cursor: default;
    opacity: 0.8;
}

.row.listed:hover {
    background: transparent;
}

.ask {
    flex: none;
    border: 0;
    border-radius: 5px;
    padding: 2px 6px;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 12px;
    text-decoration: underline;
    cursor: pointer;
}

.ask:hover:not(:disabled) {
    background: var(--desk-hover);
}

.asked {
    flex: none;
    font-size: 12px;
    opacity: 0.7;
}

.row {
    width: 100%;
    height: 30px;
    display: flex;
    align-items: center;
    gap: 9px;
    border: 0;
    border-radius: 7px;
    padding: 0 30px 0 10px;
    background: transparent;
    color: var(--desk-text);
    text-align: left;
    font-size: 15px;
    transition: background 0.1s;
}

.row:hover {
    background: var(--desk-hover);
}

.row.unread {
    color: var(--desk-strong);
    font-weight: 900;
}

.row.muted {
    opacity: 0.55;
}

.row.menu-open {
    background: var(--desk-hover);
}

.row.active {
    background: var(--desk-active);
    color: var(--desk-active-text);
    font-weight: 700;
}

.row-more {
    display: grid;
    place-items: center;
    position: absolute;
    right: 4px;
    top: 50%;
    transform: translateY(-50%);
    width: 24px;
    height: 24px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    opacity: 0;
    font-size: 13px;
}

.row-more:hover {
    background: var(--desk-chip);
}

.row-wrap:hover .row-more,
.row-more:focus-visible {
    opacity: 1;
}

.row-wrap:has(.row.active) .row-more {
    color: var(--desk-active-text);
}

.row-menu {
    right: 4px;
    top: 30px;
}

.mark-wrap {
    position: relative;
    flex: none;
}

.mark {
    width: 20px;
    height: 20px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    font-size: 10px;
    font-weight: 900;
    object-fit: cover;
}

.presence {
    position: absolute;
    right: -3px;
    bottom: -3px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 2px solid var(--desk-sidebar);
    background: #8e8c99;
}

.presence.online {
    background: #2bac76;
}

.name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.muted-bell {
    flex: none;
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    font-size: 11px;
    opacity: 0.8;
}

.muted-bell .verba-icon {
    width: 14px;
    height: 12px;
    vertical-align: 0;
}

.badge {
    min-width: 20px;
    height: 18px;
    display: inline-grid;
    place-items: center;
    background: var(--desk-badge);
    color: #ffffff;
    font-size: 11px;
    font-weight: 900;
    border-radius: 999px;
    padding: 0 6px;
}

.status {
    border: 0;
    border-top: 1px solid var(--desk-border);
    background: transparent;
    color: var(--desk-text);
    padding: 9px 14px;
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 8px;
    text-align: left;
}

.status:hover {
    background: var(--desk-hover);
    color: var(--desk-strong);
}

.shortcuts {
    border: 0;
    background: transparent;
    color: var(--desk-text);
    padding: 6px 14px 9px;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    text-align: left;
    opacity: 0.75;
    transition: opacity 0.12s, background 0.12s;
}

.shortcuts:hover {
    opacity: 1;
    background: var(--desk-hover);
    color: var(--desk-strong);
}

.shortcuts .verba-icon {
    width: 12px;
    margin: 0 -2px;
    font-size: 12px;
}

.shortcuts-label {
    flex: 1;
}

.shortcuts kbd {
    font-family: inherit;
    font-size: 10px;
    font-weight: 700;
    padding: 0 5px;
    border-radius: 4px;
    background: var(--desk-chip);
    line-height: 16px;
}

.my-status {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.my-status.muted {
    opacity: 0.8;
}

.dot.paused {
    background: #f2b705;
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

.dot.slow {
    background: #f59e0b;
}
</style>
