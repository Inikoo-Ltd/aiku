<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 22 Aug 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { reachOf, rememberStaffPresence } from "@/Composables/useStaffPresence"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { computed, inject, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { router, usePage } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faComments, faSearch, faUser, faChevronLeft, faTimes, faEye, faEyeSlash } from "@fal"
import { faEye as faEyeSolid } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import Image from "@/Common/Components/Image.vue"
import { useStaffMessaging, windowsStorageKey, isWorkThread, isHiddenChat, type StaffConversation, type StaffCoworker } from "@/Stores/staff-messaging"
import { useTruncate } from "@/Composables/useTruncate"
import StaffConversationPreview from "@/Components/Messaging/StaffConversationPreview.vue"
import { chatsThatFit, placeChats } from "@/Components/Messaging/chatTabs"
import { useSlackLive, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import MessagingConversation from "@/Components/Messaging/MessagingConversation.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import { conversationAvatar } from "@/Components/Messaging/conversationAvatar"

library.add(faComments, faSearch, faUser, faChevronLeft, faTimes, faEye, faEyeSlash, faEyeSolid)

const layout = inject("layout", layoutStructure)
const store = useStaffMessaging()

watch(
    () => JSON.stringify((usePage().props as any)?.auth?.user?.settings?.chat_wallpapers?.stored ?? null),
    (stored, previous) => { if (previous !== undefined && stored !== previous && store.fetched) store.fetchConversations() },
)
const visibleConversationWindows = computed(() =>
    store.openWindowsVisible
        .map((openWindow) => ({ ulid: openWindow.ulid, conversation: store.conversationByUlid(openWindow.ulid) }))
        .filter((entry): entry is { ulid: string; conversation: StaffConversation } => !!entry.conversation)
)
// Two thresholds on purpose: the floating button only makes sense where the rail is hidden,
// while a conversation is a full-screen sheet on anything tablet-sized or smaller.
const isMobile = ref(window.innerWidth < 768)

const isOnChatInbox = computed(() => /\/chat\/(supervision|inbox)/.test(usePage().url))
const isCompact = ref(window.innerWidth < 1024)
const CHAT_GAP_PX = 12
const PAGE_KEPT_FREE_PX = 420
const viewportWidth = ref(window.innerWidth)
const isInVerba = computed(() => /^\/vx(?:[/?#]|$)/.test(usePage().url))
const onResize = () => {
    viewportWidth.value = window.innerWidth
    isMobile.value = window.innerWidth < 768
    isCompact.value = window.innerWidth < 1024
}

const mobilePanelOpen = ref(false)

// ponytail: iOS moves fixed sheets when the keyboard opens; pin the sheet to the visual viewport and freeze the page behind it
const sheetStyle = ref<Record<string, string>>({})
const SHEET_TOP_GAP = 140
const SHEET_MIN_HEIGHT_FOR_GAP = 560
const syncSheetToViewport = () => {
    const vv = window.visualViewport
    const viewportTop = vv ? vv.offsetTop : 0
    const viewportHeight = vv ? vv.height : window.innerHeight
    const gap = viewportHeight > SHEET_MIN_HEIGHT_FOR_GAP ? SHEET_TOP_GAP : 0
    sheetStyle.value = { top: `${viewportTop + gap}px`, height: `${viewportHeight - gap}px` }
}
const isVerbaPhone = computed(() => isMobile.value && (layout.currentRoute ?? "").startsWith("grp.chat.staff."))
const hasMobileOverlay = computed(() => (isMobile.value && mobilePanelOpen.value) || (isCompact.value && !isVerbaPhone.value && visibleConversationWindows.value.length > 0))
watch([isVerbaPhone, () => store.openWindowsVisible.length], () => {
    if (isVerbaPhone.value) store.openWindowsVisible.forEach((openWindow) => (openWindow.minimised = true))
}, { immediate: true })

const stopOpeningPages = store.$onAction(({ name, args, after }) => {
    if (name !== "openConversation") return
    after(() => {
        const ulid = args[0] as string
        if (!isVerbaPhone.value || store.fullViewUlid === ulid) return
        const conversation = store.conversationByUlid(ulid)
        router.visit(conversation?.context_type === "StaffTask" && conversation.context_url ? conversation.context_url : route("grp.chat.staff.show", ulid))
    })
})
onUnmounted(stopOpeningPages)

watch(hasMobileOverlay, (open) => {
    document.documentElement.style.overflow = open ? "hidden" : ""
    document.body.style.overflow = open ? "hidden" : ""
    if (open) syncSheetToViewport()
})
const search = ref("")
const coworkers = ref<StaffCoworker[]>([])
const showAllCoworkers = ref(false)

const listedConversations = computed(() => store.showHiddenChats ? store.conversations : store.conversations.filter((conversation) => !isHiddenChat(conversation)))
let searchTimeout: ReturnType<typeof setTimeout> | null = null

const fetchCoworkers = async (q: string) => {
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: q ? { q } : {} })
    coworkers.value = data.data
    rememberStaffPresence(coworkers.value)
}

// The coworker list only shows in the phone sheet, so it is fetched when the sheet opens, not on every page load.
watch(mobilePanelOpen, (open) => {
    if (open) fetchCoworkers(search.value)
})

watch(search, (value) => {
    if (searchTimeout) clearTimeout(searchTimeout)
    searchTimeout = setTimeout(() => fetchCoworkers(value), 300)
})

const sortedCoworkers = computed(() => {
    const online = coworkers.value.filter((c) => isCoworkerOnline(c.id))
    const offline = coworkers.value.filter((c) => !isCoworkerOnline(c.id))
    const closeOnly = coworkers.value.filter((c) => c.is_close)
    const list = search.value ? [...online, ...offline] : [...online.filter((c) => c.is_close), ...offline.filter((c) => c.is_close), ...online.filter((c) => !c.is_close), ...offline.filter((c) => !c.is_close)]
    return list
})

const visibleCoworkers = computed(() => (showAllCoworkers.value ? sortedCoworkers.value : sortedCoworkers.value.slice(0, 8)))

const isCoworkerOnline = (id: number) => reachOf(id) !== "offline"

const canScrollFurther = (element: HTMLElement, deltaY: number) => {
    const { overflowY } = getComputedStyle(element)
    if (!["auto", "scroll"].includes(overflowY) || element.scrollHeight <= element.clientHeight) {
        return false
    }
    return deltaY < 0 ? element.scrollTop > 0 : element.scrollTop + element.clientHeight < element.scrollHeight - 1
}

const keepWheelInWindow = (event: WheelEvent) => {
    if (Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
        return
    }
    for (let element = event.target as HTMLElement | null; element && element !== event.currentTarget; element = element.parentElement) {
        if (canScrollFurther(element, event.deltaY)) {
            return
        }
    }
    event.preventDefault()
}

const lastMessagePreview = (text: string | null) => (text ? useTruncate(text, 40) : "")

const isChatOpenedFromPanel = ref(false)

const openConversationFromList = (ulid: string) => {
    store.openConversation(ulid)
}

const openCoworker = async (userId: number) => {
    await store.openWithUser(userId)
}

const openFromPanel = (open: () => unknown) => {
    isChatOpenedFromPanel.value = true
    mobilePanelOpen.value = false
    open()
}

const goBackFromChat = (ulid: string) => {
    store.minimiseConversation(ulid, true)
    if (isMobile.value && isChatOpenedFromPanel.value) mobilePanelOpen.value = true
    isChatOpenedFromPanel.value = false
}

const closeChat = (ulid: string) => {
    isChatOpenedFromPanel.value = false
    store.dismissWindow(ulid)
}

const myId = computed(() => usePage().props?.auth?.user?.id)
const others = (conversation: any) => (conversation?.participants ?? []).filter((p: any) => p.id !== myId.value)
const otherName = (conversation: any) => conversation?.name || others(conversation).map((p: any) => p.name).join(", ")
const otherAvatar = (conversation: any) => conversationAvatar(conversation, myId.value)

const unreadOf = (ulid: string) => store.unreadOf(store.conversationByUlid(ulid))
const badgeOf = (ulid: string) => store.badgeWithSlackOf(store.conversationByUlid(ulid))
const isQuietUnread = (ulid: string) => unreadOf(ulid) > 0 && !badgeOf(ulid)


const MAX_SINGLE_BUBBLES = 3
const OVERFLOW_LEAVE_GRACE_MS = 150
const CLUSTER_POSITION_KEY = "staff-chat-bubble-cluster"

const orderedBubbles = computed(() => [...store.openWindowsMinimised].reverse().sort((a, b) => Number(unreadOf(b.ulid) > 0) - Number(unreadOf(a.ulid) > 0)))
const singleBubbles = computed(() => orderedBubbles.value.slice(0, MAX_SINGLE_BUBBLES))
const overflowBubbles = computed(() => orderedBubbles.value.slice(MAX_SINGLE_BUBBLES))
const overflowUnread = computed(() => overflowBubbles.value.reduce((total, w) => total + badgeOf(w.ulid), 0))

const isHoveringOverflow = ref(false)
const isOverflowPinned = ref(false)
const overflowElement = ref<HTMLElement | null>(null)
const isOverflowListOpen = computed(() => isHoveringOverflow.value || isOverflowPinned.value)
let overflowLeaveTimer: ReturnType<typeof setTimeout> | null = null

const onOverflowEnter = () => {
    if (overflowLeaveTimer) clearTimeout(overflowLeaveTimer)
    overflowLeaveTimer = null
    isHoveringOverflow.value = true
}

const onOverflowLeave = () => {
    if (overflowLeaveTimer) clearTimeout(overflowLeaveTimer)
    overflowLeaveTimer = setTimeout(() => (isHoveringOverflow.value = false), OVERFLOW_LEAVE_GRACE_MS)
}

const closeOverflowList = () => {
    isHoveringOverflow.value = false
    isOverflowPinned.value = false
}

const onDocumentPointerDown = (event: PointerEvent) => {
    if (isOverflowPinned.value && !overflowElement.value?.contains(event.target as Node)) {
        closeOverflowList()
    }
}

watch(() => overflowBubbles.value.length, (count) => {
    if (!count) closeOverflowList()
})

const openBubble = (ulid: string) => {
    closeOverflowList()
    store.minimiseConversation(ulid, false)
}

const readClusterPosition = (): { x: number; y: number } | null => {
    try {
        return JSON.parse(localStorage.getItem(CLUSTER_POSITION_KEY) ?? "null")
    } catch {
        return null
    }
}

const clusterPosition = ref<{ x: number; y: number } | null>(readClusterPosition())
const clusterElement = ref<HTMLElement | null>(null)
const clusterDrag = ref<{ startX: number; startY: number; origX: number; origY: number; moved: boolean; bubbleUlid: string | null } | null>(null)

const isSidebarMinimised = computed(() => (isMobile.value ? !layout.messagingSidebar.show : Boolean(layout.messagingSidebar.micro)))

const isDockShown = computed(() => isCompact.value
    && orderedBubbles.value.length > 0
    && !isVerbaPhone.value
    && isSidebarMinimised.value
    && !(isCompact.value && (mobilePanelOpen.value || visibleConversationWindows.value.length > 0)))
const hasDockButton = computed(() => isMobile.value && !mobilePanelOpen.value && !visibleConversationWindows.value.length)

const desktopAnchorRem = computed(() => (layout.messagingSidebar.show ? 15 : (layout.messagingSidebar.micro ? 2.5 : 4)))

const hideIfMakingRoom = (element: Element) => {
    const ulid = (element as HTMLElement).dataset.windowUlid
    if (!ulid || !store.instantlyMinimised.includes(ulid)) return

    ;(element as HTMLElement).style.display = "none"
    store.instantlyMinimised = store.instantlyMinimised.filter((minimisedUlid) => minimisedUlid !== ulid)
}

const windowsArea = ref<HTMLElement | null>(null)
const areaRight = ref(window.innerWidth)
const chatWidth = computed(() => 28 * rootFontSize)
const rootFontSize = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16
const anchorPx = computed(() => desktopAnchorRem.value * rootFontSize)
watch([() => store.tabCentres, viewportWidth, windowsArea], () => {
    areaRight.value = windowsArea.value?.getBoundingClientRect().right ?? window.innerWidth
}, { flush: "post", immediate: true })
const chatRights = computed(() => placeChats(
    visibleConversationWindows.value.map(({ ulid }) => ({ ulid, fromRight: areaRight.value - (store.tabCentres[ulid] ?? areaRight.value) })),
    chatWidth.value,
    CHAT_GAP_PX,
    anchorPx.value,
    Math.max(anchorPx.value, areaRight.value - chatWidth.value - CHAT_GAP_PX),
))
watch([isCompact, areaRight, anchorPx], () => {
    store.usesTabs = !isCompact.value
    store.maxVisible = isCompact.value ? 1 : chatsThatFit(areaRight.value - anchorPx.value, chatWidth.value, CHAT_GAP_PX, PAGE_KEPT_FREE_PX)
    store.putDownExtraWindows()
}, { immediate: true })

const hasSlackDirects = computed(() => Object.keys(store.slackDirects).length > 0 || store.slackOtherDirects.length > 0)
let slackDirectsTimer: ReturnType<typeof setTimeout> | null = null
useSlackLive(() => (hasSlackDirects.value && myId.value ? "grp.slack-direct." + myId.value : null), (event: SlackLiveEvent) => {
    if (!event.is_direct) return
    if (event.kind === "new") {
        if (event.in_thread) return
        store.slackDirectArrived(event.channel_id, event.ts, event.user_id)
        return
    }
    if (slackDirectsTimer) clearTimeout(slackDirectsTimer)
    slackDirectsTimer = setTimeout(() => store.loadSlackDirects(), 1000)
})

const clusterStyle = computed(() => {
    if (clusterPosition.value) {
        return { left: `${clusterPosition.value.x}px`, top: `${clusterPosition.value.y}px`, right: "auto", bottom: "auto" }
    }
    if (isMobile.value) {
        return { bottom: "3rem" }
    }

    return {
        right: `calc(${desktopAnchorRem.value}rem + var(--chat-pane, 0px))`,
        bottom: isCompact.value ? "4.5rem" : "1.5rem",
    }
})

const onClusterPointerDown = (event: PointerEvent) => {
    if (!clusterElement.value) return
    const rect = clusterElement.value.getBoundingClientRect()
    const bubbleUlid = (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-bubble-ulid]")?.dataset.bubbleUlid ?? null
    clusterDrag.value = { startX: event.clientX, startY: event.clientY, origX: rect.left, origY: rect.top, moved: false, bubbleUlid }
    clusterElement.value.setPointerCapture(event.pointerId)
}

const onClusterPointerMove = (event: PointerEvent) => {
    if (!clusterDrag.value || !clusterElement.value) return
    const dx = event.clientX - clusterDrag.value.startX
    const dy = event.clientY - clusterDrag.value.startY
    if (Math.abs(dx) + Math.abs(dy) > 5) clusterDrag.value.moved = true
    if (!clusterDrag.value.moved) return
    const { width, height } = clusterElement.value.getBoundingClientRect()
    clusterPosition.value = {
        x: Math.max(4, Math.min(window.innerWidth - width - 4, clusterDrag.value.origX + dx)),
        y: Math.max(4, Math.min(window.innerHeight - height - 4, clusterDrag.value.origY + dy)),
    }
}

const onClusterPointerUp = () => {
    const moved = clusterDrag.value?.moved
    const ulid = clusterDrag.value?.bubbleUlid
    clusterDrag.value = null
    if (moved) {
        try {
            localStorage.setItem(CLUSTER_POSITION_KEY, JSON.stringify(clusterPosition.value))
        } catch { }
        return
    }
    if (ulid) {
        document.dispatchEvent(new CustomEvent("rail-click", { detail: "chat_bubble" }))
        openBubble(ulid)
    }
}

const bubbleUlidsKey = computed(() => store.openWindows.map((w) => `${w.ulid}:${w.minimised ? 1 : 0}:${w.pinned ? 1 : 0}`).join(","))
let areBubblesRestored = false
let quietTabsTimer: ReturnType<typeof setInterval> | null = null
let following = 0

watch(bubbleUlidsKey, () => {
    if (areBubblesRestored && !following) store.persistBubbles()
})

/** Takes a list saved somewhere else without saving it again: only the place the person is using saves. */
const followList = async () => {
    if (!areBubblesRestored) return
    following++
    store.restoreBubbles()
    await nextTick()
    following--
}

const onStorageChange = (event: StorageEvent) => {
    if (event.key !== windowsStorageKey(store.usesTabs)) return
    store.followStoredTabs()
    followList()
}

const onWindowFocus = async () => {
    if (await store.syncTabs()) followList()
}

watch(() => store.usesTabs, followList, { flush: "sync" })

onMounted(async () => {
    document.addEventListener("pointerdown", onDocumentPointerDown, true)
    window.addEventListener("storage", onStorageChange)
    window.addEventListener("focus", onWindowFocus)
    window.addEventListener("resize", onResize)
    window.visualViewport?.addEventListener("resize", syncSheetToViewport)
    window.visualViewport?.addEventListener("scroll", syncSheetToViewport)
    try {
        await store.loadConversations()
    } finally {
        store.restoreBubbles({ reopenWindows: !isCompact.value })
        store.putDownExtraWindows()
        areBubblesRestored = true
        store.closeQuietTabs()
        quietTabsTimer = setInterval(() => store.closeQuietTabs(), 5 * 60 * 1000)
        store.loadSlackDirects()
    }
})

onUnmounted(() => {
    if (overflowLeaveTimer) clearTimeout(overflowLeaveTimer)
    if (quietTabsTimer) clearInterval(quietTabsTimer)
    if (slackDirectsTimer) clearTimeout(slackDirectsTimer)
    document.removeEventListener("pointerdown", onDocumentPointerDown, true)
    window.removeEventListener("storage", onStorageChange)
    window.removeEventListener("focus", onWindowFocus)
    window.removeEventListener("resize", onResize)
    window.visualViewport?.removeEventListener("resize", syncSheetToViewport)
    window.visualViewport?.removeEventListener("scroll", syncSheetToViewport)
})
</script>

<template>
    <div>
        <!-- Mobile: floating button + full-screen panel sheet -->
        <template v-if="isMobile">
            <button
                v-if="!isVerbaPhone && !mobilePanelOpen && !visibleConversationWindows.length && !orderedBubbles.length"
                class="fixed right-3 z-40 rounded-full bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-lg flex items-center justify-center"
                :class="isOnChatInbox ? 'bottom-40 h-11 w-11' : 'bottom-12 h-14 w-14'"
                @click="mobilePanelOpen = true"
            >
                <DeskIcon class="text-2xl" />
                <span v-if="store.totalUnread > 0" class="absolute -top-1 -right-1 bg-red-500 text-white rounded-full h-5 min-w-[1.25rem] px-1 flex items-center justify-center text-xxs">{{ store.totalUnread }}</span>
            </button>
            <Teleport to="body">
            <Transition enter-active-class="transition-transform duration-300 ease-out" enter-from-class="translate-y-full" leave-active-class="transition-transform duration-200 ease-in" leave-to-class="translate-y-full">
            <div v-if="mobilePanelOpen" class="verba-touch fixed left-0 right-0 z-[60] bg-white text-gray-900 flex flex-col overflow-hidden rounded-t-2xl shadow-[0_-8px_24px_rgba(0,0,0,0.15)]" :style="sheetStyle">
                <div class="p-2 border-b border-gray-200 shrink-0 flex items-center gap-x-2">
                    <button class="p-3 -ml-1 text-gray-600" @click="mobilePanelOpen = false">
                        <FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />
                    </button>
                    <input v-model="search" type="text" :placeholder="ctrans('Search coworkers…')" autocapitalize="none" autocorrect="off" spellcheck="false"
                        class="w-full px-3 py-2.5 text-base border border-gray-300 rounded-md focus:outline-none focus:ring-1 focus:ring-[var(--app-accent)]" />
                    <button
                        type="button"
                        class="shrink-0 p-3 transition-colors"
                        :class="store.showHiddenChats ? 'text-[var(--app-accent-strong)]' : 'text-gray-400'"
                        :aria-pressed="store.showHiddenChats"
                        :aria-label="store.showHiddenChats ? ctrans('Show hidden chat: on') : ctrans('Show hidden chat: off')"
                        v-tooltip="store.showHiddenChats ? ctrans('Show hidden chat: on') : ctrans('Show hidden chat: off')"
                        @click="store.toggleShowHiddenChats()">
                        <FontAwesomeIcon :icon="store.showHiddenChats ? 'fal fa-eye' : 'fal fa-eye-slash'" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto">
                    <button v-if="!search" v-for="conversation in listedConversations" :key="conversation.ulid"
                        class="w-full flex items-center gap-x-3 px-4 py-3 hover:bg-gray-50 text-left"
                        @click="openFromPanel(() => openConversationFromList(conversation.ulid))">
                        <div class="relative h-10 w-10 rounded-full overflow-hidden bg-gray-200 shrink-0">
                            <Image v-if="otherAvatar(conversation)" :src="otherAvatar(conversation)" :alt="otherName(conversation)" image-cover />
                            <span v-else class="flex h-full w-full items-center justify-center text-gray-500">
                                <FontAwesomeIcon :icon="conversation.type === 'group' ? 'fal fa-comments' : 'fal fa-user'" fixed-width aria-hidden="true" />
                            </span>
                            <StaffPresenceDot v-if="conversation.type === 'dm'" class="absolute bottom-0 right-0" size="h-2.5 w-2.5" :user-id="others(conversation)[0]?.id" />
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="min-w-0 truncate text-base">{{ otherName(conversation) }}</span>
                                <FontAwesomeIcon
                                    v-if="isWorkThread(conversation)"
                                    :icon="conversation.is_watching ? 'fas fa-eye' : 'fal fa-eye-slash'"
                                    :class="conversation.is_watching ? 'text-[var(--app-accent-strong)]' : 'text-gray-400'"
                                    fixed-width
                                    class="shrink-0 text-xs"
                                    aria-hidden="true" />
                            </div>
                            <div class="text-sm text-gray-500 truncate"><StaffConversationPreview :conversation="conversation" :text="lastMessagePreview(conversation.last_message)" /></div>
                        </div>
                        <span v-if="conversation.unread_count > 0" class="bg-[var(--app-accent)] text-[var(--app-accent-text)] rounded-full h-6 min-w-[1.5rem] px-1.5 flex items-center justify-center text-xs shrink-0">{{ conversation.unread_count }}</span>
                    </button>
                    <div class="px-4 pt-3 pb-1 text-sm text-gray-400">{{ ctrans('Coworkers') }}</div>
                    <button v-for="coworker in visibleCoworkers" :key="coworker.id"
                        class="w-full flex items-center gap-x-3 px-4 py-3 hover:bg-gray-50 text-left"
                        @click="openFromPanel(() => openCoworker(coworker.id))">
                        <div class="relative h-10 w-10 rounded-full overflow-hidden bg-gray-200 shrink-0">
                            <Image v-if="coworker.avatar" :src="coworker.avatar" :alt="coworker.name" image-cover />
                            <span v-else class="flex h-full w-full items-center justify-center text-gray-500">
                                <FontAwesomeIcon icon="fal fa-user" fixed-width aria-hidden="true" />
                            </span>
                            <StaffPresenceDot class="absolute bottom-0 right-0" size="h-2.5 w-2.5" :user-id="coworker.id" />
                        </div>
                        <div class="text-base truncate">{{ coworker.name }}</div>
                        <StaffStatusEmoji :user-id="coworker.id" />
                    </button>
                    <button v-if="!showAllCoworkers && sortedCoworkers.length > 8" class="w-full text-left px-4 py-3 text-sm text-[var(--app-accent-strong)]" @click="showAllCoworkers = true">{{ ctrans('Show more') }}</button>
                </div>
            </div>
            </Transition>
            </Teleport>
        </template>

        <Teleport to="body">
        <!-- Mobile + tablet: single full-screen sheet -->
        <template v-if="isCompact">
            <Transition enter-active-class="transition-transform duration-300 ease-out" enter-from-class="translate-y-full" leave-active-class="transition-transform duration-200 ease-in" leave-to-class="translate-y-full">
            <div v-if="visibleConversationWindows[0] && !isVerbaPhone" class="verba-touch fixed left-0 right-0 z-[60] rounded-t-2xl bg-white shadow-[0_-8px_24px_rgba(0,0,0,0.15)] [&>div]:rounded-t-2xl [&>div>div:first-child]:rounded-t-2xl" :style="sheetStyle">
                <MessagingConversation
                    :conversation="visibleConversationWindows[0].conversation"
                    full-screen
                    @back="goBackFromChat(visibleConversationWindows[0].ulid)"
                    @close="closeChat(visibleConversationWindows[0].ulid)"
                    @minimise="store.minimiseConversation(visibleConversationWindows[0].ulid, true)"
                />
            </div>
            </Transition>
        </template>

        <!-- Desktop: each mini window above its tab -->
        <template v-else>
            <div ref="windowsArea" class="fixed bottom-6 right-0 z-[30] mr-[var(--chat-pane,0px)] w-0 text-gray-900">
                <TransitionGroup
                    enter-active-class="!transition !duration-200 ease-out motion-reduce:!transition-none"
                    enter-from-class="translate-y-6 scale-x-50 scale-y-0 opacity-0"
                    leave-active-class="!transition !duration-150 ease-in motion-reduce:!transition-none"
                    leave-to-class="translate-y-6 scale-x-50 scale-y-0 opacity-0"
                    @before-leave="hideIfMakingRoom"
                >
                    <div
                        v-for="w in isInVerba ? [] : visibleConversationWindows"
                        :key="w.ulid"
                        :data-window-ulid="w.ulid"
                        class="absolute bottom-0 h-[38rem] max-h-[calc(100dvh-6rem)] w-[28rem] origin-bottom transition-[right] duration-200 motion-reduce:transition-none"
                        :style="{ right: `${chatRights[w.ulid]}px` }"
                        @wheel="keepWheelInWindow">
                        <MessagingConversation
                            :conversation="w.conversation"
                            @close="store.dismissWindow(w.ulid)"
                            @minimise="store.minimiseConversation(w.ulid, true)"
                        />
                    </div>
                </TransitionGroup>
            </div>
        </template>

        <!-- Minimised chat-head bubbles: up to three, the rest folded into one; the whole row drags -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-x-6 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-x-6 opacity-0"
        >
        <div
            v-if="isDockShown"
            ref="clusterElement"
            class="fixed z-[40] flex touch-none select-none items-center rounded-full border border-gray-200/80 bg-white/95 py-1 pl-1.5 shadow-[0_6px_24px_rgba(15,23,42,0.18)] backdrop-blur"
            :class="[!clusterPosition && isMobile && 'right-3', hasDockButton ? 'pr-1' : 'pr-1.5']"
            :style="clusterStyle"
            @pointerdown="onClusterPointerDown"
            @pointermove="onClusterPointerMove"
            @pointerup="onClusterPointerUp"
        >
            <div
                v-for="(w, bubbleIndex) in singleBubbles"
                :key="w.ulid"
                :data-bubble-ulid="w.ulid"
                v-tooltip="{ content: otherName(store.conversationByUlid(w.ulid)), placement: 'top' }"
                class="group/bubble relative shrink-0 cursor-pointer rounded-full transition-transform duration-200 hover:z-10 hover:-translate-y-1"
                :class="bubbleIndex > 0 && '-ml-2'"
            >
                <div class="flex rounded-full ring-2" :class="unreadOf(w.ulid) ? (isQuietUnread(w.ulid) ? 'ring-gray-400' : 'ring-red-500') : 'ring-white'">
                    <span v-if="store.conversationByUlid(w.ulid)?.type === 'group'" class="flex h-10 w-10 items-center justify-center rounded-full bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]">
                        <FontAwesomeIcon icon="fal fa-comments" fixed-width aria-hidden="true" />
                    </span>
                    <TicketUserAvatar v-else :name="otherName(store.conversationByUlid(w.ulid))" :avatar="otherAvatar(store.conversationByUlid(w.ulid))" size="xl" />
                </div>
                <span
                    v-if="unreadOf(w.ulid)"
                    :class="isQuietUnread(w.ulid) ? 'h-3 w-3 bg-gray-400' : 'h-[18px] min-w-[18px] bg-red-500 px-1'"
                    class="pointer-events-none absolute -right-1 -top-1 flex items-center justify-center rounded-full text-[10px] font-semibold leading-none text-white ring-2 ring-white"
                >
                    {{ isQuietUnread(w.ulid) ? "" : badgeOf(w.ulid) > 99 ? "99+" : badgeOf(w.ulid) }}
                </span>
                <button
                    type="button"
                    :aria-label="ctrans('Dismiss')"
                    class="absolute -left-1 -top-1 hidden h-[18px] w-[18px] items-center justify-center rounded-full bg-gray-800 text-[9px] text-white ring-2 ring-white group-hover/bubble:flex"
                    @pointerdown.stop
                    @pointerup.stop
                    @click.stop="store.dismissWindow(w.ulid)"
                >
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                </button>
            </div>

            <div
                v-if="overflowBubbles.length"
                ref="overflowElement"
                class="relative -ml-2 shrink-0"
                @mouseenter="onOverflowEnter"
                @mouseleave="onOverflowLeave"
            >
                <button
                    type="button"
                    :aria-label="ctrans(':count more chats', { count: String(overflowBubbles.length) })"
                    :aria-expanded="isOverflowListOpen"
                    class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-700 ring-2 transition duration-200 hover:-translate-y-1 hover:bg-gray-200"
                    :class="[overflowUnread ? 'ring-red-500' : 'ring-white', isOverflowListOpen && '!bg-gray-200']"
                    @pointerdown.stop
                    @pointerup.stop
                    data-rail="chat_overflow_open"
                    @click.stop="isOverflowPinned ? closeOverflowList() : (isOverflowPinned = true)"
                >
                    +{{ overflowBubbles.length }}
                </button>
                <span
                    v-if="overflowUnread"
                    class="pointer-events-none absolute -right-1 -top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white"
                >
                    {{ overflowUnread > 99 ? "99+" : overflowUnread }}
                </span>

                <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="translate-y-1 opacity-0" leave-active-class="transition duration-100 ease-in" leave-to-class="translate-y-1 opacity-0">
                    <div
                        v-if="isOverflowListOpen"
                        class="absolute bottom-full right-0 w-72 pb-3"
                        @pointerdown.stop
                        @pointerup.stop
                    >
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white text-gray-900 shadow-xl">
                        <p class="border-b border-gray-100 px-3 py-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("More chats") }}</p>
                        <ul class="max-h-80 divide-y divide-gray-50 overflow-y-auto">
                            <li v-for="w in overflowBubbles" :key="w.ulid" class="group/row flex items-center">
                                <button type="button" data-rail="chat_overflow_item" class="flex min-w-0 flex-1 items-center gap-x-2.5 px-3 py-2 text-left transition duration-200 hover:bg-gray-50 active:!bg-gray-100" @click="openBubble(w.ulid)">
                                    <span class="flex shrink-0 rounded-full" :class="unreadOf(w.ulid) ? 'ring-2 ring-red-500' : ''">
                                        <span v-if="store.conversationByUlid(w.ulid)?.type === 'group'" class="flex h-9 w-9 items-center justify-center rounded-full bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]">
                                            <FontAwesomeIcon icon="fal fa-comments" fixed-width aria-hidden="true" />
                                        </span>
                                        <TicketUserAvatar v-else :name="otherName(store.conversationByUlid(w.ulid))" :avatar="otherAvatar(store.conversationByUlid(w.ulid))" size="lg" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm" :class="unreadOf(w.ulid) ? 'font-semibold text-gray-900' : 'text-gray-700'">{{ otherName(store.conversationByUlid(w.ulid)) }}</span>
                                        <span class="block truncate text-xs text-gray-500">{{ lastMessagePreview(store.conversationByUlid(w.ulid)?.last_message ?? null) }}</span>
                                    </span>
                                    <span v-if="badgeOf(w.ulid)" class="flex h-5 min-w-[1.25rem] shrink-0 items-center justify-center rounded-full bg-red-500 px-1 text-xxs font-semibold text-white">{{ badgeOf(w.ulid) }}</span>
                                </button>
                                <button
                                    type="button"
                                    v-tooltip="ctrans('Dismiss')"
                                    :aria-label="ctrans('Dismiss')"
                                    class="mr-1.5 shrink-0 rounded p-1.5 text-gray-300 opacity-0 transition duration-200 hover:bg-gray-100 hover:text-gray-600 focus:opacity-100 group-hover/row:opacity-100"
                                    @click.stop="store.dismissWindow(w.ulid)"
                                >
                                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                                </button>
                            </li>
                        </ul>
                    </div>
                    </div>
                </Transition>
            </div>

            <template v-if="hasDockButton">
                <span class="mx-1.5 h-7 w-px shrink-0 bg-gray-200" aria-hidden="true" />
                <button
                    type="button"
                    :aria-label="ctrans('Messages')"
                    class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-md transition duration-200 hover:bg-[var(--app-accent-strong)] active:!bg-[var(--app-accent-deep)]"
                    @pointerdown.stop
                    @pointerup.stop
                    @click.stop="mobilePanelOpen = true"
                >
                    <DeskIcon class="text-xl" />
                    <span v-if="store.totalUnread > 0" class="absolute -right-1 -top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white">{{ store.totalUnread > 99 ? "99+" : store.totalUnread }}</span>
                </button>
            </template>
        </div>
        </Transition>
        </Teleport>
    </div>
</template>
