<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCommentAlt, faComments, faLifeRing, faShoppingBasket, faShoppingCart, faTasks, faThumbtack, faTimes, faTruck, faPlusCircle, faChevronDoubleDown } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import ContextMenu from "primevue/contextmenu"
import { ctrans } from "@/Composables/useTrans"
import { nameFor } from "@/Composables/useStaffNicknames"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { useStaffMessaging, type StaffConversation } from "@/Stores/staff-messaging"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"

library.add(faCommentAlt, faComments, faLifeRing, faShoppingBasket, faShoppingCart, faTasks, faThumbtack, faTimes, faTruck, faPlusCircle, faChevronDoubleDown)

const HIDDEN_KEY = "staff-chat-tabs-hidden"

const store = useStaffMessaging()
const page = usePage()
const myId = computed(() => (page.props as any)?.auth?.user?.id)
const isInVerba = computed(() => /^\/vx(?:[/?#]|$)/.test(page.url))

const readHidden = () => {
    try {
        return localStorage.getItem(HIDDEN_KEY) === "1"
    } catch {
        return false
    }
}
const isHidden = ref(readHidden())

const titleOf = (conversation: StaffConversation) =>
    conversation.name || conversation.participants.filter((participant) => participant.id !== myId.value).map((participant) => nameFor(participant.id, participant.name)).join(", ")

const collapseAll = () => store.openWindowsVisible.forEach((tab) => store.minimiseConversation(tab.ulid, true))

const CONTEXT_ICONS: Record<string, string> = {
    StaffTask: "fal fa-tasks",
    Order: "fal fa-shopping-cart",
    DeliveryNote: "fal fa-truck",
    PickingSession: "fal fa-shopping-basket",
    ReturnDeliveryNote: "fal fa-undo-alt",
    ChatSession: "fal fa-comment-alt",
    Ticket: "fal fa-life-ring",
}
const iconOf = (conversation: StaffConversation) =>
    CONTEXT_ICONS[conversation.context_type ?? ""] ?? (conversation.type === "dm" ? null : "fal fa-comments")

const { slackJoin } = useVerbaJoin()
const outsideVerba = computed(() => !!slackJoin.value)
const isShownHere = (conversation: StaffConversation) => !outsideVerba.value || !!conversation.context_type
const tabs = computed(() => store.openWindows
    .map((tab) => ({ ...tab, conversation: store.conversationByUlid(tab.ulid) }))
    .filter((tab): tab is typeof tab & { conversation: StaffConversation } => !!tab.conversation && isShownHere(tab.conversation))
    .map((tab) => ({ ulid: tab.ulid, isUp: isInVerba.value ? tab.ulid === store.fullViewUlid : !tab.minimised, isPinned: !!tab.pinned, icon: iconOf(tab.conversation), title: titleOf(tab.conversation), unread: store.unreadOf(tab.conversation) })))
const V_OPS_CONTEXTS = ["Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote", "ChatSession"]
const unreadCount = computed(() => store.conversations.filter((conversation) => (outsideVerba.value ? V_OPS_CONTEXTS.includes(conversation.context_type ?? "") : !conversation.context_type && conversation.ulid !== (usePage().props.aiku_dock as { ulid: string } | null)?.ulid)).reduce((sum, conversation) => sum + store.badgeWithSlackOf(conversation), 0))
const hasUnread = computed(() => unreadCount.value > 0)
const pinnedCount = computed(() => tabs.value.filter((tab) => tab.isPinned).length)
const otherCount = computed(() => tabs.value.length - pinnedCount.value)
const collapsedLabel = computed(() => [
    ctrans("Show your chat tabs"),
    ctrans("Chats") + ": " + otherCount.value,
    ...(pinnedCount.value ? [ctrans("Pinned") + ": " + pinnedCount.value] : []),
    ...(hasUnread.value ? [ctrans("Unread") + ": " + unreadCount.value] : []),
].join(", "))
const isShown = computed(() => store.usesTabs && (tabs.value.length > 0 || !outsideVerba.value))

const DRAG_PX = 5
const REMOVE_PX = 40
const EDGE_PX = 40
const drag = ref<{ ulid: string; title: string; keepReason: string | null; startX: number; startY: number; x: number; y: number; isMoving: boolean } | null>(null)
const dragOrder = ref<string[] | null>(null)
const shownTabs = computed(() => {
    const order = dragOrder.value
    return order ? [...tabs.value].sort((a, b) => Number(b.isPinned) - Number(a.isPinned) || order.indexOf(a.ulid) - order.indexOf(b.ulid)) : tabs.value
})
const isRemoving = computed(() => !!drag.value?.isMoving && drag.value.startY - drag.value.y > REMOVE_PX)
let hasJustDragged = false

const moveDrag = (event: PointerEvent) => {
    const current = drag.value
    if (!current) return
    if (!event.buttons) return endDrag()
    current.x = event.clientX
    current.y = event.clientY
    if (!current.isMoving && Math.hypot(current.x - current.startX, current.y - current.startY) < DRAG_PX) return
    current.isMoving = true
    if (isRemoving.value || !row.value) return
    const { left, right } = row.value.getBoundingClientRect()
    if (current.x < left + EDGE_PX) row.value.scrollLeft -= EDGE_PX / 2
    else if (current.x > right - EDGE_PX) row.value.scrollLeft += EDGE_PX / 2
    const others = Array.from(row.value.querySelectorAll<HTMLElement>("[data-tab]")).filter((element) => element.dataset.tab !== current.ulid)
    const order = others.map((element) => element.dataset.tab as string)
    order.splice(others.filter((element) => {
        const box = element.getBoundingClientRect()
        return box.left + box.width / 2 < current.x
    }).length, 0, current.ulid)
    dragOrder.value = order
}

/** Nothing changes until the tab is let go: sideways saves the new order, upwards removes a tab that is read and not pinned. */
const endDrag = (event?: PointerEvent | KeyboardEvent) => {
    if (event instanceof KeyboardEvent && event.key !== "Escape") return
    window.removeEventListener("pointermove", moveDrag)
    window.removeEventListener("pointerup", endDrag)
    window.removeEventListener("pointercancel", endDrag)
    window.removeEventListener("keydown", endDrag)
    const current = drag.value
    const order = dragOrder.value
    const removes = isRemoving.value
    drag.value = null
    dragOrder.value = null
    if (!current?.isMoving) return
    hasJustDragged = true
    setTimeout(() => (hasJustDragged = false))
    if (event?.type !== "pointerup") return
    if (removes) {
        if (!current.keepReason) store.dismissWindow(current.ulid)
    } else if (order) {
        store.reorderTabs(order)
    }
}

const startDrag = (event: PointerEvent, { ulid, title, unread, isPinned }: { ulid: string; title: string; unread: number; isPinned: boolean }) => {
    if (event.button !== 0 || event.pointerType !== "mouse" || (event.target as HTMLElement).closest("[data-close]")) return
    const keepReason = isPinned ? ctrans("Unpin it first") : unread ? ctrans("Read it first") : null
    drag.value = { ulid, title, keepReason, startX: event.clientX, startY: event.clientY, x: event.clientX, y: event.clientY, isMoving: false }
    window.addEventListener("pointermove", moveDrag)
    window.addEventListener("pointerup", endDrag)
    window.addEventListener("pointercancel", endDrag)
    window.addEventListener("keydown", endDrag)
}

const menu = ref<InstanceType<typeof ContextMenu> | null>(null)
const menuTab = ref<{ ulid: string; unread: number; isPinned: boolean } | null>(null)
const menuItems = computed(() => {
    const tab = menuTab.value
    if (!tab) return []
    return [
        { label: tab.isPinned ? ctrans("Unpin") : ctrans("Pin"), command: () => store.togglePinnedTab(tab.ulid) },
        ...(tab.isPinned || tab.unread ? [] : [{ label: ctrans("Close"), command: () => store.dismissWindow(tab.ulid) }]),
    ]
})
const openMenu = (event: MouseEvent, tab: { ulid: string; unread: number; isPinned: boolean }) => {
    menuTab.value = tab
    menu.value?.show(event)
}

const DOUBLE_CLICK_MS = 200
const putDownTimers = new Map<string, ReturnType<typeof setTimeout>>()

/**
 * A chat that is up waits a moment before it goes down, so a double click, which shows only that chat, never makes it
 * flicker. The keyboard sends no click count and does not wait. Inside Verba a tab opens the full chat.
 */
const clickTab = (event: MouseEvent, { ulid, isUp }: { ulid: string; isUp: boolean }) => {
    if (hasJustDragged) return
    clearTimeout(putDownTimers.get(ulid))
    if (isInVerba.value) {
        if (!isUp) store.openConversation(ulid)
    } else if (event.detail > 1) {
        store.openWindowsVisible.filter((tab) => tab.ulid !== ulid).forEach((tab) => store.minimiseConversation(tab.ulid, true))
        store.openConversation(ulid)
    } else if (!isUp) {
        store.openConversation(ulid)
    } else {
        putDownTimers.set(ulid, setTimeout(() => store.minimiseConversation(ulid, true), event.detail ? DOUBLE_CLICK_MS : 0))
    }
}

const showCutName = (event: MouseEvent, title: string) => {
    const button = event.currentTarget as HTMLElement
    const name = button.querySelector("[data-name]") as HTMLElement
    button.title = name.scrollWidth > name.clientWidth || name.textContent !== title ? title : ""
}


const setHidden = (hidden: boolean) => {
    if (hidden) {
        store.openWindowsVisible.forEach((tab) => store.minimiseConversation(tab.ulid, true))
    }
    isHidden.value = hidden
    try {
        localStorage.setItem(HIDDEN_KEY, hidden ? "1" : "0")
    } catch {
        return
    }
}
watch(() => store.openWindowsVisible.length > 0, (needsTabs) => {
    if (needsTabs && isHidden.value) setHidden(false)
})

defineExpose({ canCollapse: computed(() => isShown.value && !isHidden.value), collapse: () => setHidden(true) })

const area = ref<HTMLElement | null>(null)
const row = ref<HTMLElement | null>(null)
const measure = async () => {
    await nextTick()
    store.tabCentres = Object.fromEntries(Array.from(row.value?.querySelectorAll<HTMLElement>("[data-tab]") ?? []).map((element) => {
        const { left, width } = element.getBoundingClientRect()
        return [element.dataset.tab as string, left + width / 2]
    }))
}
watch([shownTabs, isHidden, isShown], measure, { flush: "post" })

const scrollSideways = (event: WheelEvent) => {
    if (!row.value || row.value.scrollWidth <= row.value.clientWidth || Math.abs(event.deltaY) <= Math.abs(event.deltaX)) return
    event.preventDefault()
    row.value.scrollLeft += event.deltaY
}
watch(() => tabs.value.filter((tab) => tab.isUp).map((tab) => tab.ulid), async (up, before = []) => {
    const opened = up.find((ulid) => !before.includes(ulid))
    if (!opened) return
    await nextTick()
    row.value?.querySelector(`[data-tab="${opened}"]`)?.scrollIntoView({ block: "nearest", inline: "nearest" })
}, { flush: "post" })
let observer: ResizeObserver | null = null
watch([area, row], (elements) => {
    observer?.disconnect()
    observer = new ResizeObserver(measure)
    elements.forEach((element) => element && observer?.observe(element))
}, { flush: "post" })
onMounted(() => window.addEventListener("resize", measure))
onBeforeUnmount(() => {
    window.removeEventListener("resize", measure)
    observer?.disconnect()
    putDownTimers.forEach((timer) => clearTimeout(timer))
    endDrag()
})
</script>

<template>
    <div v-if="isShown" ref="area" class="flex h-5 min-w-0 font-desk text-xs">
        <Transition
            appear
            mode="out-in"
            enter-active-class="!transition-[clip-path] duration-200 ease-out motion-reduce:!transition-none"
            enter-from-class="[clip-path:inset(-1rem_0_0_100%)]"
            enter-to-class="[clip-path:inset(-1rem_0_0_-1rem)]"
            leave-active-class="!transition-[clip-path] duration-150 ease-in motion-reduce:!transition-none"
            leave-from-class="[clip-path:inset(-1rem_0_0_-1rem)]"
            leave-to-class="[clip-path:inset(-1rem_0_0_100%)]">
        <button data-rail="footer_v"
            v-if="isHidden"
            key="shrunk"
            type="button"
            class="flex h-full shrink-0 items-center bg-[var(--vx-sidebar,#3f0e40)] px-2 text-[var(--vx-sidebar-strong,#ffffff)]"
            :aria-label="collapsedLabel"
            v-tooltip="ctrans('Show your chat tabs')"
            @click="setHidden(false)">
            <span class="font-[Lobster] text-base leading-none" aria-hidden="true">V</span>
            <span v-if="unreadCount" class="ml-1.5 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold leading-none tabular-nums text-white" aria-hidden="true">{{ unreadCount > 99 ? "99+" : unreadCount }}</span>
        </button>

        <div v-else key="tabs" class="flex h-full min-w-0 items-center bg-black">
            <button data-rail="footer_tabs_hide"
                type="button"
                class="flex h-full shrink-0 items-center px-2 text-white"
                :aria-label="ctrans('Hide your chat tabs')"
                v-tooltip="ctrans('Hide your chat tabs')"
                @click="setHidden(true)">
                <span class="font-[Lobster] text-base leading-none" aria-hidden="true">V</span>
            </button>
            <div ref="row" class="custom-hide-scrollbar flex h-full min-w-0 overflow-x-auto" @scroll.passive="measure" @wheel="scrollSideways">
                <div
                    v-for="tab in shownTabs"
                    :key="tab.ulid"
                    :data-tab="tab.ulid"
                    class="-ml-px flex h-full min-w-[6rem] max-w-[9rem] select-none items-center justify-between first:ml-0 border-x border-slate-600 transition-colors duration-200"
                    :class="[tab.isUp ? 'text-white' : 'text-slate-400 hover:text-white', drag?.isMoving && drag.ulid === tab.ulid && 'bg-slate-800 opacity-50']"
                    @contextmenu.prevent="openMenu($event, tab)"
                    @pointerdown="startDrag($event, tab)">
                    <button data-rail="footer_tab"
                        type="button"
                        class="flex h-full min-w-0 flex-1 items-center pl-2 text-left"
                        :aria-pressed="tab.isUp"
                        @mouseenter="showCutName($event, tab.title)"
                        @click="clickTab($event, tab)">
                        <FontAwesomeIcon v-if="tab.icon" :icon="tab.icon" class="mr-1 shrink-0 text-[10px]" fixed-width aria-hidden="true" />
                        <span data-name class="truncate">{{ tab.title.replace(/^TASK-/, "") }}</span>
                        <span v-if="tab.unread" class="flex w-5 shrink-0 justify-center"><span class="h-1.5 w-1.5 rounded-full bg-red-500"><span class="sr-only">{{ ctrans("Unread") }}</span></span></span>
                    </button>
                    <button data-rail="footer_tab_pin"
                        v-if="!tab.unread && tab.isPinned"
                        type="button"
                        data-close
                        class="flex h-full w-5 shrink-0 items-center justify-center text-[10px] hover:text-white"
                        :aria-label="ctrans('Unpin :name', { name: tab.title })"
                        v-tooltip="ctrans('Unpin')"
                        @click="store.togglePinnedTab(tab.ulid)">
                        <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />
                    </button>
                    <button data-rail="footer_tab_close"
                        v-else-if="!tab.unread"
                        type="button"
                        data-close
                        class="flex h-full w-5 shrink-0 items-center justify-center text-[10px] hover:text-red-500"
                        :aria-label="ctrans('Close the tab of :name, the chat stays in your list', { name: tab.title })"
                        @click="store.dismissWindow(tab.ulid)">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                </div>
            </div>
            <button data-rail="footer_tabs_collapse"
                v-if="store.openWindowsVisible.length"
                type="button"
                class="flex h-full shrink-0 items-center px-2 text-slate-300 hover:text-white"
                :aria-label="ctrans('Collapse all open chats')"
                v-tooltip="ctrans('Collapse all open chats')"
                @click="collapseAll">
                <FontAwesomeIcon icon="fal fa-chevron-double-down" fixed-width aria-hidden="true" />
            </button>
            <span class="flex h-full shrink-0 items-center bg-[var(--vx-sidebar,#3f0e40)] px-1.5" aria-hidden="true">
                <DeskIcon class="h-3.5 w-3.5" />
            </span>
        </div>
        </Transition>
        <button data-rail="footer_new"
            v-if="!outsideVerba"
            type="button"
            class="flex h-full shrink-0 items-center bg-[var(--vx-sidebar,#3f0e40)] px-2 text-[var(--vx-sidebar-strong,#ffffff)] opacity-80 hover:opacity-100"
            v-tooltip="ctrans('Message a coworker')"
            :aria-label="ctrans('Message a coworker')"
            @click="store.newMessageRequested++">
            <FontAwesomeIcon icon="fal fa-plus-circle" fixed-width aria-hidden="true" />
        </button>

        <ContextMenu ref="menu" :model="menuItems" />

        <Teleport to="body">
            <div
                v-if="drag?.isMoving"
                class="pointer-events-none fixed z-[60] flex -translate-x-1/2 -translate-y-full items-center gap-x-2 whitespace-nowrap border bg-black px-2 py-1 font-desk text-xs text-white"
                :class="isRemoving && !drag.keepReason ? 'border-red-500' : 'border-slate-600'"
                :style="{ left: `${drag.x}px`, top: `${drag.y - 6}px` }">
                {{ drag.title }}
                <span v-if="isRemoving" :class="drag.keepReason ? 'text-slate-400' : 'text-red-400'">{{ drag.keepReason ?? ctrans("Let go to remove") }}</span>
            </div>
        </Teleport>
    </div>
</template>
