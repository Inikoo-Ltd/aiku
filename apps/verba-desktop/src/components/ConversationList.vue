<script setup lang="ts">
import { computed, reactive, ref, type Directive } from "vue"
import { keyName } from "../desktop/platform"
import { liveState } from "../live/liveConnection"
import { sidebarSections, type SidebarRow, type SidebarSection } from "../state/sidebar"
import type { IconDefinition } from "../icons"
import type { ChatCategorySection, Conversation, SlackDesk } from "../api/types"
import { allDesks, archive, askToJoinDesk, canAddCategory, categoriesIn, categoryOf, CATEGORY_NAME_LENGTH, createCategory, deleteCategory, isDoNotDisturb, archiveDirectDesk, isDirectDesk, isNamedDesk, isSameTarget, isStarred, leaveChat, leaveSlackDesk, startChatWith, markEverythingRead, markTargetRead, markTargetUnread, moveCategory, moveToCategory, openTarget, reloadEverything, renameCategory, isDeskMuted, toggleDeskMute, toggleMute, toggleStar, toggleWatch, verba } from "../state/verba"
import { faPhone, faVideo } from "../icons"
import { startCallIn } from "../state/calls"
import { faNotes, faSignOut } from "../icons"
import { faArrowDown, faArrowUp, faCheck, faFolder, faFolderPlus, faPencil, faTrashAlt } from "../icons"
import { faArchive, faBell, faBellSlash, faChevronRight, faCommentPlus, faComments, faEnvelope, faEnvelopeOpen, faEllipsisH, faEye, faHashtag, faKeyboard, faLock, faPlus, faSearch, faSiren, faStarRegular, faStarSolid } from "../icons"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import TeamCrest from "./TeamCrest.vue"
import NewChatDialog from "./NewChatDialog.vue"
import NewDeskDialog from "./NewDeskDialog.vue"
import PromptDialog from "./PromptDialog.vue"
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
    isCategoryListOpen.value = false
    menuFor.value = { row, anchor: event.currentTarget as HTMLElement, point }
}

const PARTS: ChatCategorySection[] = ["verbs", "desks", "ops"]
const BACK_TO_NORMAL = new Set(["groups", "verbs", "ops-chats", "desks-general", "desks-private"])
const currentPart = computed<ChatCategorySection | null>(() => PARTS.find((part) => part === verba.section) ?? null)
function deskOfRow(row: SidebarRow): SlackDesk | null {
    const target = row.target
    if (row.conversation || row.listedDesk || target.kind !== "slack") {
        return null
    }
    return allDesks.value.find((desk) => desk.id === target.id) ?? null
}
const canCategorise = (row: SidebarRow) => !row.listedDesk && !row.conversation?.team && !row.conversation?.is_alerts_feed && row.mark !== "notes"
const isCategoryListOpen = ref(false)
const isSubmenuOnLeft = ref(false)
const listMenuAt = ref<{ x: number, y: number } | null>(null)

function openCategoryList(event: Event) {
    const item = event.currentTarget as HTMLElement
    const menu = item.closest(".menu") as HTMLElement | null
    isSubmenuOnLeft.value = !!menu && menu.getBoundingClientRect().right + 240 > window.innerWidth
    isCategoryListOpen.value = true
}

function closeCategoryListFrom(event: MouseEvent) {
    const item = (event.target as HTMLElement).closest("button")
    if (item && !item.classList.contains("move-to-category") && !item.closest(".submenu")) {
        isCategoryListOpen.value = false
    }
}

function openListMenu(event: MouseEvent) {
    if (!currentPart.value || (event.target as HTMLElement).closest(".row-wrap, .section-head")) {
        return
    }
    event.preventDefault()
    menuFor.value = null
    listMenuAt.value = { x: event.clientX, y: event.clientY }
}

function newCategoryFromList() {
    listMenuAt.value = null
    startNewCategory(null)
}
const categoryPrompt = ref<{ part: ChatCategorySection, row: SidebarRow | null } | null>(null)
const deletingCategory = ref<{ id: string, name: string, count: number } | null>(null)
const headingMenu = ref<{ section: SidebarSection, anchor: HTMLElement } | null>(null)
const renamingId = ref<string | null>(null)
const renameText = ref("")
const draggingRow = ref<SidebarRow | null>(null)
const dropKey = ref<string | null>(null)
const vFocus: Directive<HTMLInputElement> = { mounted: (element) => element.select() }

async function runCategory(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
    } catch (error) {
        problem.value = t("Could not save your categories: :problem", { problem: firstProblemOf(error) })
    }
}

function startNewCategory(row: SidebarRow | null) {
    menuFor.value = null
    if (currentPart.value) {
        categoryPrompt.value = { part: currentPart.value, row }
    }
}

function submitNewCategory(values: Record<string, string>) {
    const prompt = categoryPrompt.value
    categoryPrompt.value = null
    if (prompt) {
        void runCategory(() => createCategory(prompt.part, values.name ?? "", prompt.row?.target))
    }
}

function chooseCategory(row: SidebarRow, categoryId: string | null) {
    menuFor.value = null
    void runCategory(() => moveToCategory(row.target, categoryId))
}

const unreadIn = (section: SidebarSection) => section.rows.reduce((sum, row) => sum + (row.isMuted ? 0 : row.unread), 0)

const siblingsOf = (section: SidebarSection) => (section.sectionOf ? categoriesIn(section.sectionOf) : [])
const isFirstCategory = (section: SidebarSection) => siblingsOf(section)[0]?.id === section.categoryId
const isLastCategory = (section: SidebarSection) => siblingsOf(section).at(-1)?.id === section.categoryId

function openHeadingMenu(section: SidebarSection, event: MouseEvent) {
    headingMenu.value = { section, anchor: event.currentTarget as HTMLElement }
}

function startRename(section: SidebarSection) {
    headingMenu.value = null
    renamingId.value = section.categoryId ?? null
    renameText.value = section.title
}

function finishRename(save: boolean) {
    const id = renamingId.value
    renamingId.value = null
    if (save && id && renameText.value.trim()) {
        void runCategory(() => renameCategory(id, renameText.value))
    }
}

function shiftCategory(section: SidebarSection, step: -1 | 1) {
    headingMenu.value = null
    if (section.categoryId) {
        void runCategory(() => moveCategory(section.categoryId!, step))
    }
}

function markSectionRead(section: SidebarSection) {
    headingMenu.value = null
    section.rows.filter((row) => row.unread > 0 || row.hasMention || row.hasNew).forEach((row) => void markTargetRead(row.target))
}

function askDelete(section: SidebarSection) {
    headingMenu.value = null
    const category = verba.categories.find((candidate) => candidate.id === section.categoryId)
    if (category) {
        deletingCategory.value = { id: category.id, name: category.name, count: category.items.length }
    }
}

function confirmDelete() {
    const deleting = deletingCategory.value
    deletingCategory.value = null
    if (deleting) {
        void runCategory(() => deleteCategory(deleting.id))
    }
}

function startDrag(row: SidebarRow, event: DragEvent) {
    if (!canCategorise(row) || !event.dataTransfer) {
        event.preventDefault()
        return
    }
    draggingRow.value = row
    event.dataTransfer.effectAllowed = "move"
    event.dataTransfer.setData("text/plain", row.title)
    const source = event.currentTarget as HTMLElement
    const picture = source.cloneNode(true) as HTMLElement
    picture.classList.add("drag-picture")
    picture.style.width = `${source.offsetWidth}px`
    document.body.appendChild(picture)
    event.dataTransfer.setDragImage(picture, 16, source.offsetHeight / 2)
    setTimeout(() => picture.remove(), 0)
}

function endDrag() {
    draggingRow.value = null
    dropKey.value = null
}

const canDropOn = (section: SidebarSection) => !!draggingRow.value && !!section.title && (!!section.categoryId || BACK_TO_NORMAL.has(section.key))

function dragOver(section: SidebarSection, event: DragEvent) {
    if (canDropOn(section)) {
        event.preventDefault()
        dropKey.value = section.key
    }
}

function dragLeave(section: SidebarSection, event: DragEvent) {
    const next = event.relatedTarget as Node | null
    if (dropKey.value === section.key && !(next && (event.currentTarget as HTMLElement).contains(next))) {
        dropKey.value = null
    }
}

function dropOn(section: SidebarSection) {
    const row = draggingRow.value
    const allowed = canDropOn(section)
    endDrag()
    if (row && allowed && (categoryOf(row.target)?.id ?? null) !== (section.categoryId ?? null)) {
        void runCategory(() => moveToCategory(row.target, section.categoryId ?? null))
    }
}

const personOfDeskRow = (row: SidebarRow) => deskOfRow(row)?.other_user_id ?? null
const canCallRow = (row: SidebarRow) => !!verba.settings?.calls_enabled && (row.conversation ? row.conversation.type === "dm" && !row.conversation.team && !row.conversation.is_alerts_feed && !row.conversation.context_type : !!personOfDeskRow(row))
const callRow = async (row: SidebarRow, kind: "voice" | "video") => startCallIn(row.conversation?.ulid ?? await startChatWith([personOfDeskRow(row)!]), kind)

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

const RECORDS_THAT_OPEN_THEIR_CHAT = ["Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote"]
const leavingRow = ref<SidebarRow | null>(null)

const canLeaveRow = (row: SidebarRow) => (row.conversation ? !!row.conversation.can_leave && !row.conversation.my_left_at : !!deskOfRow(row)?.can_leave)

const canArchive = (conversation: Conversation) => !conversation.team && !conversation.is_alerts_feed

function askLeave(row: SidebarRow) {
    menuFor.value = null
    leavingRow.value = row
}

function leaveNoteOf(row: SidebarRow): string {
    const conversation = row.conversation
    if (!conversation) {
        return t("You leave it in Slack too.")
    }
    if (conversation.context_type) {
        return RECORDS_THAT_OPEN_THEIR_CHAT.includes(conversation.context_type) ? t("You stop getting its messages. Open the chat from the record itself to come back.") : t("You stop getting its messages.")
    }
    if (!isNamedDesk(conversation)) {
        return t("You stop getting its messages. Nobody can add you back.")
    }
    return conversation.is_open ? t("You keep the messages up to now and can join again at any time.") : t("You keep the messages up to now and get back in only if invited again.")
}

function confirmLeave() {
    const row = leavingRow.value
    leavingRow.value = null
    if (row) {
        void act(row, () => (row.conversation ? leaveChat(row.conversation) : leaveSlackDesk(deskOfRow(row)!)))
    }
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
            <button v-if="currentPart" type="button" class="head-button" :title="t('New category')" :aria-label="t('New category')" :disabled="!canAddCategory(currentPart)" @click="startNewCategory(null)"><Icon :icon="faFolderPlus" /></button>
            <button type="button" class="head-button" :title="t('Mark all as read (Shift+Esc)')" :aria-label="t('Mark all as read')" @click="markEverythingRead()"><Icon :icon="faEnvelopeOpen" /></button>
            <button v-if="verba.section === 'verbs'" type="button" class="head-button" :title="t('New Verb')" :aria-label="t('New Verb')" @click="isNewChatOpen = true"><Icon :icon="faCommentPlus" /></button>
            <button v-if="verba.section === 'desks'" type="button" class="head-button" :title="verba.settings?.is_verba_admin ? t('Browse or create V·Desks') : t('Browse V·Desks')" :aria-label="verba.settings?.is_verba_admin ? t('Browse or create V·Desks') : t('Browse V·Desks')" @click="isNewDeskOpen = true"><Icon :icon="faPlus" /></button>
        </div>
        <label class="filter">
            <Icon :icon="faSearch" />
            <input v-model="verba.filter" :placeholder="t('Filter :section', { section: sectionTitle })" :aria-label="t('Filter :section', { section: sectionTitle })" @keydown.esc.stop="verba.filter = ''">
        </label>
        <div class="list themed-scroll on-dark" @contextmenu="openListMenu">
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
            <section v-for="section in sidebarSections" :key="section.key" class="list-section" :class="{ 'drop-target': dropKey === section.key }" @dragover="dragOver(section, $event)" @dragleave="dragLeave(section, $event)" @drop.prevent="dropOn(section)">
                <div v-if="section.title" class="section-head">
                    <input v-if="section.categoryId && renamingId === section.categoryId" v-model="renameText" v-focus class="rename-input" :maxlength="CATEGORY_NAME_LENGTH" :aria-label="t('Category name')" @keydown.enter.prevent="finishRename(true)" @keydown.esc.stop.prevent="finishRename(false)" @blur="finishRename(true)">
                    <button v-else type="button" class="section-title" :aria-expanded="!isClosed(section.key, section.startsClosed)" @click.stop="toggleSection(section.key, section.startsClosed)">
                        <Icon :icon="faChevronRight" class="chevron" :class="{ open: !isClosed(section.key, section.startsClosed) }" />
                        <span class="section-name">{{ section.title }}</span>
                        <span v-if="section.categoryId && isClosed(section.key, section.startsClosed) && unreadIn(section) > 0" class="badge section-count">{{ unreadIn(section) > 99 ? "99+" : unreadIn(section) }}</span>
                    </button>
                    <button v-if="section.categoryId && renamingId !== section.categoryId" type="button" class="section-more" :title="t('Category options')" :aria-label="t('Options for :name', { name: section.title })" @click.stop="openHeadingMenu(section, $event)"><Icon :icon="faEllipsisH" /></button>
                </div>
                <p v-if="section.categoryId && !section.rows.length && !isClosed(section.key, section.startsClosed)" class="empty-category">{{ t("Drag chats here, or right-click a chat to move it.") }}</p>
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
                            :class="{ active: isSameTarget(row.target, verba.active), unread: row.unread > 0 || (row.hasNew && !row.hasFaintNew), muted: row.isMuted, 'menu-open': menuFor?.row.key === row.key, dragging: draggingRow?.key === row.key }"
                            :draggable="canCategorise(row)"
                            @dragstart="startDrag(row, $event)"
                            @dragend="endDrag"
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
                                <span v-if="row.isOnline !== null" class="presence" :class="{ online: row.isOnline, quiet: row.isQuiet }" :title="row.isQuiet ? t('Do not disturb') : undefined" />
                            </span>
                            <span class="name" :class="{ faint: row.hasFaintNew && !row.isMuted }">{{ row.title }}</span>
                            <span v-if="row.hasFaintNew && !row.isMuted" class="new-dot" role="img" :aria-label="t('Unread')" />
                            <span v-if="row.isMuted" class="muted-bell" :title="t('Muted')" :aria-label="t('Muted')"><Icon :icon="faBellSlash" /></span>
                            <span v-if="row.hasDraft" class="draft-pencil" role="img" :title="t('Draft')" :aria-label="t('Draft')"><Icon :icon="faPencil" /></span>
                            <span v-if="row.hasMention" class="badge" :aria-label="t('You were mentioned')">@</span>
                            <span v-else-if="row.unread > 0" class="badge">{{ row.unread > 99 ? "99+" : row.unread }}</span>
                        </button>
                        <button v-if="!row.listedDesk" type="button" class="row-more" :aria-label="t('More for :title', { title: row.title })" @click.stop="openRowMenu(row, $event, null)"><Icon :icon="faEllipsisH" /></button>
                    </div>
                </template>
            </section>
        </div>
        <FloatingLayer v-if="listMenuAt" :point="listMenuAt" @close="listMenuAt = null">
            <div class="menu" role="menu">
                <button type="button" :disabled="!currentPart || !canAddCategory(currentPart)" @click="newCategoryFromList"><Icon :icon="faFolderPlus" /> {{ t("New category") }}</button>
                <button type="button" @click="listMenuAt = null; markEverythingRead()"><Icon :icon="faEnvelopeOpen" /> {{ t("Mark all as read") }}</button>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="menuFor" :anchor="menuFor.point ? null : menuFor.anchor" :point="menuFor.point" @close="menuFor = null">
            <div class="menu row-menu" role="menu" @mouseover="closeCategoryListFrom">
                <button type="button" @click="act(menuFor.row, (row) => openTarget(row.target))"><Icon :icon="faComments" /> {{ t("Open") }}</button>
                <button v-if="menuFor.row.unread > 0 || menuFor.row.hasMention || menuFor.row.hasNew" type="button" @click="act(menuFor.row, (row) => markRowRead(row))"><Icon :icon="faEnvelopeOpen" /> {{ t("Mark as read") }}</button>
                <button v-else type="button" @click="act(menuFor.row, (row) => markTargetUnread(row.target))"><Icon :icon="faEnvelope" /> {{ t("Mark as unread") }}</button>
                <button type="button" @click="act(menuFor.row, (row) => toggleStar(row.target))"><Icon :icon="isStarred(menuFor.row.target) ? faStarSolid : faStarRegular" /> {{ isStarred(menuFor.row.target) ? t("Remove from Starred") : t("Add to Starred") }}</button>
                <div v-if="currentPart && canCategorise(menuFor.row)" class="submenu-anchor">
                    <button type="button" class="move-to-category" :class="{ open: isCategoryListOpen }" aria-haspopup="menu" :aria-expanded="isCategoryListOpen" @mouseenter="openCategoryList" @click.stop="openCategoryList"><Icon :icon="faFolder" /> {{ t("Move to category") }} <Icon :icon="faChevronRight" class="menu-end" /></button>
                    <div v-if="isCategoryListOpen" class="menu submenu" :class="{ left: isSubmenuOnLeft }" role="menu">
                        <p class="submenu-title">{{ t(":name in", { name: menuFor.row.title }) }}</p>
                        <button v-for="category in categoriesIn(currentPart)" :key="category.id" type="button" @click="chooseCategory(menuFor.row, category.id)"><span class="menu-label">{{ category.name }}</span> <Icon v-if="categoryOf(menuFor.row.target)?.id === category.id" :icon="faCheck" class="menu-end tick" /></button>
                        <p v-if="!categoriesIn(currentPart).length" class="submenu-empty">{{ t("No categories yet") }}</p>
                        <hr>
                        <button v-if="canAddCategory(currentPart)" type="button" @click="startNewCategory(menuFor.row)">{{ t("New category…") }}</button>
                        <button v-if="categoryOf(menuFor.row.target)" type="button" @click="chooseCategory(menuFor.row, null)">{{ t("Remove from category") }}</button>
                    </div>
                </div>
                <template v-if="canCallRow(menuFor.row)">
                    <button type="button" @click="act(menuFor.row, (row) => callRow(row, 'voice'))"><Icon :icon="faPhone" /> {{ t("Voice call") }}</button>
                    <button type="button" @click="act(menuFor.row, (row) => callRow(row, 'video'))"><Icon :icon="faVideo" /> {{ t("Video call") }}</button>
                    <hr>
                </template>
                <template v-if="deskOfRow(menuFor.row)">
                    <button v-if="!deskOfRow(menuFor.row)!.is_notes" type="button" @click="act(menuFor.row, (row) => toggleDeskMute(deskOfRow(row)!))"><Icon :icon="isDeskMuted(deskOfRow(menuFor.row)!) ? faBell : faBellSlash" /> {{ isDeskMuted(deskOfRow(menuFor.row)!) ? t("Unmute") : t("Mute") }}</button>
                    <template v-if="isDirectDesk(deskOfRow(menuFor.row)!) && !deskOfRow(menuFor.row)!.is_notes">
                        <hr>
                        <button type="button" @click="act(menuFor.row, (row) => archiveDirectDesk(deskOfRow(row)!))"><Icon :icon="faArchive" /> {{ t("Archive") }}</button>
                    </template>
                    <template v-if="canLeaveRow(menuFor.row)">
                        <hr>
                        <button type="button" class="danger-item" @click="askLeave(menuFor.row)"><Icon :icon="faSignOut" /> {{ t("Leave") }}</button>
                    </template>
                </template>
                <template v-if="menuFor.row.conversation">
                    <button type="button" @click="act(menuFor.row, (row) => toggleMute(row.conversation!))"><Icon :icon="menuFor.row.conversation.is_muted ? faBell : faBellSlash" /> {{ menuFor.row.conversation.is_muted ? t("Unmute") : t("Mute") }}</button>
                    <button v-if="menuFor.row.conversation.is_watching !== undefined" type="button" @click="act(menuFor.row, (row) => toggleWatch(row.conversation!))"><Icon :icon="faEye" /> {{ menuFor.row.conversation.is_watching ? t("Stop watching") : t("Watch: always in my list") }}</button>
                    <hr v-if="canArchive(menuFor.row.conversation) || canLeaveRow(menuFor.row)">
                    <button v-if="canArchive(menuFor.row.conversation)" type="button" @click="act(menuFor.row, (row) => archive(row.conversation!))"><Icon :icon="faArchive" /> {{ t("Archive") }}</button>
                    <button v-if="canLeaveRow(menuFor.row)" type="button" class="danger-item" @click="askLeave(menuFor.row)"><Icon :icon="faSignOut" /> {{ t("Leave") }}</button>
                </template>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="headingMenu" :anchor="headingMenu.anchor" @close="headingMenu = null">
            <div class="menu" role="menu">
                <button type="button" @click="startRename(headingMenu.section)"><Icon :icon="faPencil" /> {{ t("Rename") }}</button>
                <button type="button" :disabled="isFirstCategory(headingMenu.section)" @click="shiftCategory(headingMenu.section, -1)"><Icon :icon="faArrowUp" /> {{ t("Move up") }}</button>
                <button type="button" :disabled="isLastCategory(headingMenu.section)" @click="shiftCategory(headingMenu.section, 1)"><Icon :icon="faArrowDown" /> {{ t("Move down") }}</button>
                <button v-if="unreadIn(headingMenu.section) > 0" type="button" @click="markSectionRead(headingMenu.section)"><Icon :icon="faEnvelopeOpen" /> {{ t("Mark all as read") }}</button>
                <hr>
                <button type="button" class="danger-item" @click="askDelete(headingMenu.section)"><Icon :icon="faTrashAlt" /> {{ t("Delete category") }}</button>
            </div>
        </FloatingLayer>
        <button type="button" class="status" :title="t(':status. Click to set your status.', { status: liveLabel })" @click="verba.isStatusDialogOpen = true">
            <span v-if="footerState.dot" class="dot" :class="footerState.dot" />
            <span class="my-status" :class="{ muted: !hasMyStatus }">{{ footerState.label }}</span>
        </button>
        <button type="button" class="shortcuts" :title="t('Keyboard shortcuts (Ctrl+/)').replace('Ctrl', keyName('Ctrl'))" @click="ui.isShortcutsOpen = true">
            <Icon :icon="faKeyboard" />
            <span class="shortcuts-label">{{ t("Keyboard shortcuts") }}</span>
            <kbd>{{ keyName("Ctrl") }}</kbd><kbd>/</kbd>
        </button>
        <NewChatDialog v-if="isNewChatOpen" @close="isNewChatOpen = false" />
        <NewDeskDialog v-if="isNewDeskOpen" @close="isNewDeskOpen = false" />
        <PromptDialog
            v-if="categoryPrompt"
            :title="t('New category in :section', { section: sectionTitle })"
            :action-label="t('Create')"
            :note="t('Only you see your categories, on every device you use Verba on.')"
            :fields="[{ key: 'name', label: t('Name'), required: true }]"
            @close="categoryPrompt = null"
            @submit="submitNewCategory"
        />
        <PromptDialog
            v-if="leavingRow"
            danger
            :title="t('Leave :name?', { name: leavingRow.title })"
            :action-label="t('Leave')"
            :note="leaveNoteOf(leavingRow)"
            :fields="[]"
            @close="leavingRow = null"
            @submit="confirmLeave"
        />
        <PromptDialog
            v-if="deletingCategory"
            danger
            :title="t('Delete “:name”?', { name: deletingCategory.name })"
            :action-label="t('Delete category')"
            :note="tp('Its chat goes back to its usual place. No chat or message is deleted.', 'Its :count chats go back to their usual place. No chat or message is deleted.', deletingCategory.count)"
            :fields="[]"
            @close="deletingCategory = null"
            @submit="confirmDelete"
        />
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

.section-head {
    display: flex;
    align-items: center;
    margin: 12px 0 2px;
    border-radius: 6px;
}

.list-section {
    border-radius: 8px;
}

.list-section.drop-target {
    outline: 1px dashed var(--desk-accent);
    outline-offset: -1px;
    background: color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.section-head .section-title {
    margin: 0;
    flex: 1;
    min-width: 0;
}

.section-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.section-count {
    margin-left: auto;
}

.section-more {
    flex: none;
    width: 24px;
    height: 24px;
    display: grid;
    place-items: center;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    opacity: 0;
}

.section-head:hover .section-more,
.section-more:focus-visible {
    opacity: 0.8;
}

.section-more:hover {
    background: var(--desk-hover);
    opacity: 1;
}

.rename-input {
    flex: 1;
    min-width: 0;
    margin: 0 4px;
    padding: 3px 8px;
    border: 1px solid var(--desk-accent);
    border-radius: 5px;
    background: var(--desk-chip-strong);
    color: var(--desk-strong);
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    outline: none;
}

.empty-category {
    margin: 2px 10px 6px 28px;
    font-size: 12px;
    opacity: 0.6;
}

.row.dragging {
    opacity: 0.4;
}

.submenu-anchor {
    position: relative;
}

.move-to-category.open {
    background: var(--desk-hover, rgba(127, 127, 127, 0.14));
}

.submenu {
    position: absolute !important;
    left: calc(100% + 6px);
    top: -6px;
    min-width: 200px;
    max-width: 260px;
}

.submenu.left {
    left: auto;
    right: calc(100% + 6px);
}

.submenu-title {
    margin: 4px 10px 4px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    opacity: 0.6;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.submenu-empty {
    margin: 2px 10px 4px;
    font-size: 12.5px;
    opacity: 0.6;
}

.tick {
    color: var(--desk-accent);
}

.menu-end {
    margin-left: auto;
}

.menu-label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.danger-item {
    color: #e5484d;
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

.name.faint {
    flex: 0 1 auto;
}

.new-dot {
    flex: none;
    margin-right: auto;
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--desk-strong);
    opacity: 0.85;
}

.row.active .new-dot {
    background: var(--desk-active-text);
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

.presence.quiet {
    background: #e01e5a;
}

.name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.muted-bell,
.draft-pencil {
    flex: none;
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    font-size: 11px;
    opacity: 0.8;
}

.muted-bell .verba-icon,
.draft-pencil .verba-icon {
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
