<script setup lang="ts">
import { computed, reactive, ref } from "vue"
import { liveState } from "../live/liveConnection"
import { sidebarSections, type SidebarRow } from "../state/sidebar"
import { archive, isDoNotDisturb, isSameTarget, isStarred, markEverythingRead, markTargetRead, openTarget, toggleMute, toggleStar, toggleWatch, verba } from "../state/verba"
import { faArchive, faBell, faBellSlash, faCheckDouble, faChevronRight, faComments, faEllipsisH, faEye, faHashtag, faLock, faPlus, faSearch, faStarRegular, faStarSolid } from "../icons"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import NewChatDialog from "./NewChatDialog.vue"
import NewDeskDialog from "./NewDeskDialog.vue"

const SECTION_TITLES: Record<string, string> = { verbs: "Verbs", ops: "V·Ops", desks: "V·Desks" }
const sectionTitle = computed(() => SECTION_TITLES[verba.section] ?? "Verbs")
const closedSections = reactive<Record<string, boolean>>({})
const menuFor = ref<{ row: SidebarRow, anchor: HTMLElement | null, point: { x: number, y: number } | null } | null>(null)

function openRowMenu(row: SidebarRow, event: MouseEvent, point: { x: number, y: number } | null) {
    menuFor.value = { row, anchor: event.currentTarget as HTMLElement, point }
}

const markRowRead = async (row: SidebarRow) => markTargetRead(row.target)
const isNewChatOpen = ref(false)
const isNewDeskOpen = ref(false)
const problem = ref<string | null>(null)

const isClosed = (title: string, startsClosed?: boolean) => closedSections[title] ?? !!startsClosed

function toggleSection(title: string, startsClosed?: boolean) {
    closedSections[title] = !isClosed(title, startsClosed)
}

async function act(row: SidebarRow, action: () => Promise<unknown>) {
    menuFor.value = null
    problem.value = null
    try {
        await action()
    } catch (error) {
        problem.value = `${row.title}: ${(error as Error).message}`
    }
}

const liveLabel = computed(() => ({ connected: "Online", connecting: "Connecting…", offline: "Offline, no connection" })[liveState.value])
</script>

<template>
    <aside class="sidebar" :aria-label="sectionTitle" @click="menuFor = null">
        <div class="sidebar-head">
            <strong>{{ sectionTitle }}</strong>
            <button type="button" class="head-button" title="Mark all as read (Shift+Esc)" aria-label="Mark all as read" @click="markEverythingRead()"><Icon :icon="faCheckDouble" /></button>
            <button v-if="verba.section === 'verbs'" type="button" class="head-button strong" title="Start a chat" aria-label="Start a chat" @click="isNewChatOpen = true"><Icon :icon="faPlus" /></button>
            <button v-if="verba.section === 'desks'" type="button" class="head-button strong" title="Browse or create V·Desks" aria-label="Browse or create V·Desks" @click="isNewDeskOpen = true"><Icon :icon="faPlus" /></button>
        </div>
        <label class="filter">
            <Icon :icon="faSearch" />
            <input v-model="verba.filter" :placeholder="`Filter ${sectionTitle}`" :aria-label="`Filter ${sectionTitle}`" @keydown.esc.stop="verba.filter = ''">
        </label>
        <div class="list themed-scroll">
            <p v-if="verba.loadError" class="notice">Could not load your chats: {{ verba.loadError }}</p>
            <p v-else-if="!sidebarSections.length" class="notice">{{ verba.filter ? "No chats match." : "No chats here yet." }}</p>
            <p v-if="problem" class="notice problem-line">{{ problem }}</p>
            <section v-for="section in sidebarSections" :key="section.title">
                <button type="button" class="section-title" :aria-expanded="!isClosed(section.title, section.startsClosed)" @click.stop="toggleSection(section.title, section.startsClosed)">
                    <Icon :icon="faChevronRight" class="chevron" :class="{ open: !isClosed(section.title, section.startsClosed) }" /> {{ section.title }}
                </button>
                <template v-if="!isClosed(section.title, section.startsClosed)">
                    <div v-for="row in section.rows" :key="row.key" class="row-wrap">
                        <button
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
                                <span v-else class="mark">{{ row.mark }}</span>
                                <span v-if="row.isOnline !== null" class="presence" :class="{ online: row.isOnline }" />
                            </span>
                            <span class="name">{{ row.title }}</span>
                            <span v-if="row.hasMention" class="badge" aria-label="You were mentioned">@</span>
                            <span v-else-if="row.unread > 0" class="badge">{{ row.unread > 99 ? "99+" : row.unread }}</span>
                        </button>
                        <button type="button" class="row-more" :aria-label="`More for ${row.title}`" @click.stop="openRowMenu(row, $event, null)"><Icon :icon="faEllipsisH" /></button>
                    </div>
                </template>
            </section>
        </div>
        <FloatingLayer v-if="menuFor" :anchor="menuFor.point ? null : menuFor.anchor" :point="menuFor.point" @close="menuFor = null">
            <div class="menu" role="menu">
                <button type="button" @click="act(menuFor.row, () => openTarget(menuFor!.row.target))"><Icon :icon="faComments" /> Open</button>
                <button v-if="menuFor.row.unread > 0 || menuFor.row.hasMention" type="button" @click="act(menuFor.row, () => markRowRead(menuFor!.row))"><Icon :icon="faCheckDouble" /> Mark as read</button>
                <button type="button" @click="act(menuFor.row, () => toggleStar(menuFor!.row.target))"><Icon :icon="isStarred(menuFor.row.target) ? faStarSolid : faStarRegular" /> {{ isStarred(menuFor.row.target) ? "Remove from Starred" : "Add to Starred" }}</button>
                <template v-if="menuFor.row.conversation">
                    <button type="button" @click="act(menuFor.row, () => toggleMute(menuFor!.row.conversation!))"><Icon :icon="menuFor.row.conversation.is_muted ? faBell : faBellSlash" /> {{ menuFor.row.conversation.is_muted ? "Unmute" : "Mute" }}</button>
                    <button v-if="menuFor.row.conversation.is_watching !== undefined" type="button" @click="act(menuFor.row, () => toggleWatch(menuFor!.row.conversation!))"><Icon :icon="faEye" /> {{ menuFor.row.conversation.is_watching ? "Stop watching" : "Watch: always in my list" }}</button>
                    <hr>
                    <button type="button" @click="act(menuFor.row, () => archive(menuFor!.row.conversation!))"><Icon :icon="faArchive" /> Archive</button>
                </template>
            </div>
        </FloatingLayer>
        <button type="button" class="status" :title="`${liveLabel}. Click to set your status.`" @click="verba.isStatusDialogOpen = true">
            <span class="dot" :class="isDoNotDisturb && liveState === 'connected' ? 'paused' : liveState" />
            <span v-if="verba.myPresence?.staff_status?.emoji || verba.myPresence?.staff_status?.text" class="my-status">
                {{ verba.myPresence.staff_status.emoji }} {{ verba.myPresence.staff_status.text }}
            </span>
            <span v-else class="my-status muted">{{ liveState === "connected" ? (isDoNotDisturb ? "Notifications paused" : "Set a status") : liveLabel }}</span>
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
    padding: 12px 12px 10px 14px;
    border-bottom: 1px solid var(--desk-border);
    display: flex;
    align-items: center;
    gap: 6px;
}

.sidebar-head strong {
    flex: 1;
    color: var(--desk-strong);
    font-size: 18px;
    font-weight: 900;
}

.head-button {
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 6px;
    background: var(--desk-chip);
    color: var(--desk-strong);
    font-size: 13px;
}

.head-button.strong {
    background: var(--desk-strong);
    color: var(--desk-sidebar);
    font-size: 18px;
    font-weight: 700;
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

.chevron {
    font-size: 10px;
    transition: transform 0.15s;
}

.chevron.open {
    transform: rotate(90deg);
}

.mark.glyph {
    font-size: 13px;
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

.problem-line {
    color: #ff9db3;
}

.section-title {
    margin: 10px 0 2px;
    border: 0;
    background: transparent;
    color: inherit;
    font-size: 13px;
    font-weight: 700;
    padding: 2px 8px;
}

.row-wrap {
    position: relative;
}

.row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 8px;
    border: 0;
    border-radius: 6px;
    padding: 5px 30px 5px 8px;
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

.row.menu-open {
    background: var(--desk-hover);
}

.row.active {
    background: var(--desk-active);
    color: var(--desk-active-text);
    font-weight: 700;
}

.row-more {
    position: absolute;
    right: 4px;
    top: 50%;
    transform: translateY(-50%);
    width: 24px;
    height: 24px;
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: inherit;
    opacity: 0;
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
    border-radius: 5px;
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
    width: 9px;
    height: 9px;
    border-radius: 50%;
    border: 2px solid var(--desk-sidebar);
    background: #9a9ab8;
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

.badge {
    background: var(--desk-badge);
    color: #ffffff;
    font-size: 11px;
    font-weight: 900;
    border-radius: 999px;
    padding: 1px 7px;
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
</style>
