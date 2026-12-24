<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 22 Aug 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { applyMyPresence } from "@/Composables/useFocusMode"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { presenceLabel, quietUntilOf, reachOf, rememberStaffPresence } from "@/Composables/useStaffPresence"
import { computed, defineAsyncComponent, inject, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import StaffConversationPreview from "@/Components/Messaging/StaffConversationPreview.vue"
import { useMediaQuery } from "@vueuse/core"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { compactCount } from "@/Composables/useCompactCount"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChevronLeft, faChevronDoubleLeft, faChevronDoubleRight, faSearch, faUser, faComments, faStar as faStarRegular, faPlus, faTimes, faComment, faGopuram, faHomeAlt, faHeart, faExpandAlt, faPencil, faLifeRing, faShoppingCart, faCube, faCircle, faSpinner, faCheckCircle, faBan, faTasks, faEye, faEyeSlash, faLightbulbOn, faHashtag, faLock, faTruck, faPlusCircle, faCommentAlt, faSirenOn, faCarBuilding, faBell, faBellSlash } from "@fal"
import { faStar as faStarSolid, faEye as faEyeSolid, faMoon as faMoonSolid } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { router, usePage } from "@inertiajs/vue3"
import Image from "@/Common/Components/Image.vue"
import RailControls from "@/Layouts/Grp/RailControls.vue"
import { verbaSlackOpener } from "@/Composables/useVerbaApp"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
const ManageTeamModal = defineAsyncComponent(() => import("@/Components/Messaging/ManageTeamModal.vue"))
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useLiveUsers } from "@/Stores/active-users"
import { useStaffMessaging, isAlerting, isWorkThread, isHiddenChat, canArchiveConversation, isVerbaDesktopOpen, type StaffCoworker } from "@/Stores/staff-messaging"
import CustomersWaiting from "@/Layouts/Grp/CustomersWaiting.vue"
import ChangeBubble from "@/Components/Utils/ChangeBubble.vue"
import AikuDock from "@/Components/Messaging/AikuDock.vue"
import VOpsIcon from "@/Components/Messaging/VOpsIcon.vue"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import FooterLogout from "@/Components/Footer/FooterLogout.vue"
import { isChristmasSeason } from "@/Composables/useSeason"
import ChristmasTree from "@/Components/Seasonal/ChristmasTree.vue"
import NativityScene from "@/Components/Seasonal/NativityScene.vue"
import QuickCallButton from "@/Layouts/Grp/QuickCallButton.vue"
import SidebarRecentCalls from "@/Layouts/Grp/SidebarRecentCalls.vue"
import WhatsappCallAlert from "@/Layouts/Grp/WhatsappCallAlert.vue"
import { useTruncate } from "@/Composables/useTruncate"
import { mentionsMe, useSlackLive, useSlackLiveMany, isInSlackStream, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import type { SlackDesk } from "@/Stores/staff-messaging"

library.add(faBell, faBellSlash, faSirenOn, faCarBuilding, faHashtag, faLock, faTruck, faPlusCircle, faCommentAlt, faChevronLeft, faChevronDoubleLeft, faChevronDoubleRight, faSearch, faUser, faComments, faStarRegular, faStarSolid, faPlus, faTimes, faComment, faGopuram, faHomeAlt, faHeart, faExpandAlt, faPencil, faLifeRing, faShoppingCart, faCube, faCircle, faSpinner, faCheckCircle, faBan, faTasks, faEye, faEyeSlash, faEyeSolid, faLightbulbOn, faMoonSolid)

const openFullMessaging = () => router.visit(route("grp.chat.staff.index"))

const layout = inject("layout", layoutStructure)
const isChristmas = isChristmasSeason()
const isInVerba = computed(() => (layout.currentRoute ?? "").startsWith("grp.chat.staff."))
const { slackJoin } = useVerbaJoin()
const outsideVerba = computed(() => !!slackJoin.value)
const isFoldedForVerba = computed(() => isInVerba.value && (usePage().props as any).auth?.user?.settings?.verba_more_room !== false)
const store = useStaffMessaging()

const persistSidebarState = () => {
    if (typeof window !== "undefined" && !isFoldedForVerba.value) {
        localStorage.setItem("messagingSideBar", layout.messagingSidebar.show.toString())
        localStorage.setItem("messagingSideBarMicro", (!!layout.messagingSidebar.micro).toString())
    }
}

const mobileQuery = globalThis.window?.matchMedia?.("(max-width: 767px)")
const isMobile = ref(mobileQuery?.matches ?? false)
const onMobileQueryChange = (event: MediaQueryListEvent) => {
    isMobile.value = event.matches
    if (event.matches) layout.messagingSidebar.show = false
}

const sumBadgeCounts = (rows: Record<string, { count: number }> | null | undefined, keys: string[]) =>
    Object.entries(rows ?? {}).filter(([key]) => keys.includes(key)).reduce((total, [, row]) => total + row.count, 0)

const stripBadgeGroups = computed(() => [
    {
        key: "tickets",
        icon: "fal fa-life-ring",
        label: ctrans("Tickets"),
        counts: [
            { key: "queue", label: ctrans("Tickets to fix"), class: "text-[var(--chat-lime)]", value: layout.ticket_badges?.queue ? sumBadgeCounts(layout.ticket_badges.queue, ["assigned_to_me", "collaborating", "replied", "qa_to_check"]) : 0 },
            { key: "mine", label: ctrans("My tickets"), class: "text-[var(--chat-text)]", value: sumBadgeCounts(layout.ticket_badges?.mine, ["to_do", "in_progress", "waiting"]) },
        ],
    },
    {
        key: "tasks",
        icon: "fal fa-tasks",
        label: ctrans("Tasks"),
        counts: [
            { key: "mine", label: ctrans("My tasks"), class: "text-[var(--chat-cyan)]", value: sumBadgeCounts(layout.task_badges?.mine, ["todo", "in_progress"]) },
            { key: "created", label: ctrans("Tasks I created"), class: "text-[var(--chat-text)]", value: layout.task_badges?.created?.open ?? 0 },
            { key: "review", label: ctrans("To review & publish"), class: "text-[var(--chat-teal)]", value: layout.task_badges?.review?.open ?? 0 },
        ],
    },
    {
        key: "developments",
        icon: "fal fa-lightbulb-on",
        label: ctrans("Product development"),
        counts: [
            { key: "waiting", label: ctrans("Developments waiting on me"), class: "text-[var(--chat-accent)]", value: layout.development_badges?.waiting ?? 0 },
        ],
    },
    {
        key: "orders",
        icon: "fal fa-shopping-cart",
        label: ctrans("Orders"),
        counts: [
            { key: "dispatching", label: ctrans("Orders waiting in the warehouse"), class: "text-[var(--chat-yellow)]", value: layout?.dispatching_waiting_count ?? 0 },
            { key: "dispatching_production", label: ctrans("Items waiting for production"), class: "text-[var(--chat-teal)]", value: layout?.dispatching_production_count ?? 0 },
            { key: "crm_waiting", label: ctrans("Orders waiting in CRM"), class: "text-[var(--chat-purple)]", value: layout?.crm_waiting_count ?? 0 },
            { key: "crm_return", label: ctrans("Orders with returns"), class: "text-[var(--chat-cyan)]", value: layout?.crm_return_count ?? 0 },
            { key: "faire", label: ctrans("Faire orders not imported"), class: "text-[var(--chat-cyan)]", value: layout?.faire_skipped_count ?? 0 },
        ],
    },
    {
        key: "catalogue",
        icon: "fal fa-cube",
        label: ctrans("Catalogue"),
        counts: [
            { key: "master", label: ctrans("Prices not matching master"), class: "text-[var(--chat-rose)]", value: layout?.master_updated_count ?? 0 },
            { key: "review", label: ctrans("Master text changed"), class: "text-[var(--chat-green)]", value: layout?.products_need_review_count ?? 0 },
        ],
    },
].map((group) => ({ ...group, counts: group.counts.filter((count) => count.value > 0) })).filter((group) => group.counts.length))

const isMicro = computed(() => (isMobile.value ? !layout.messagingSidebar.show : layout.messagingSidebar.micro))

const handleToggle = () => {
    const bar = layout.messagingSidebar
    if (isMobile.value) {
        bar.show = !bar.show
        if (bar.show) bar.micro = false
        return
    }
    if (bar.micro) {
        bar.micro = false
    } else {
        bar.show = !bar.show
    }
    persistSidebarState()
}

const growSidebar = () => {
    if (layout.messagingSidebar.micro) {
        layout.messagingSidebar.micro = false
    } else {
        layout.messagingSidebar.show = true
    }
    persistSidebarState()
}

const shrinkSidebar = () => {
    if (layout.messagingSidebar.show) {
        layout.messagingSidebar.show = false
    } else {
        layout.messagingSidebar.micro = true
    }
    persistSidebarState()
}

const expandSidebar = () => {
    layout.messagingSidebar.show = true
    layout.messagingSidebar.micro = false
    persistSidebarState()
}

const searchInput = ref<HTMLInputElement | null>(null)

const search = ref("")
const coworkers = ref<StaffCoworker[]>([])
const searchResults = ref<StaffCoworker[]>([])
const searchResultsFor = ref("")
const plusOpened = ref(false)
const nowTick = ref(0)
let searchTimeout: ReturnType<typeof setTimeout> | null = null
let refreshInterval: ReturnType<typeof setInterval> | null = null
let tickInterval: ReturnType<typeof setInterval> | null = null

const lastActiveAgo = (c: StaffCoworker) => {
    if (!c.last_active_at) return ''
    const seconds = Math.max(0, Math.floor((nowTick.value, Date.now() / 1000 - c.last_active_at)))
    if (seconds < 60) return `${seconds}s`
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m`
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h`
    return `${Math.floor(seconds / 86400)}d`
}
const presence = (c: StaffCoworker) => reachOf(c.id)

const PRESENCE_EVERY_MS = 60000
let presenceRefreshedAt = Date.now()

/** The people come apart from their presence so the browser can keep them between page loads (ETag) and only revalidate. */
const fetchCoworkers = async (q: string) => {
    if (q) {
        const askedAt = Date.now()
        const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q } })
        coworkers.value = data.data ?? []
        rememberStaffPresence(coworkers.value)
        applyMyPresence(data.me, askedAt)
        return
    }
    const askedAt = presenceRefreshedAt = Date.now()
    const [{ data: people }, { data: presence }] = await Promise.all([
        axios.get(route("grp.chat.staff.coworkers.index"), { params: { people: 1 } }),
        axios.get(route("grp.chat.staff.coworkers.index"), { params: { presence: 1 } }),
    ])
    const presenceById = new Map<number, Partial<StaffCoworker>>((presence.data ?? []).map((row: StaffCoworker) => [row.id, row]))
    coworkers.value = (people.data ?? []).map((row: StaffCoworker) => ({ ...row, ...presenceById.get(row.id) }))
    rememberStaffPresence(coworkers.value)
    applyMyPresence(presence.me, askedAt)
}

/** Who is online or on the telephone, written into the rows already listed so only what changed re-renders. A hidden tab waits until it is shown. */
const refreshPresence = async () => {
    if (document.visibilityState === "hidden") return
    const askedAt = presenceRefreshedAt = Date.now()
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { presence: 1 } })
    const presenceById = new Map<number, Partial<StaffCoworker>>((data.data ?? []).map((row: StaffCoworker) => [row.id, row]))
    rememberStaffPresence(data.data ?? [])
    applyMyPresence(data.me, askedAt)
    for (const coworker of coworkers.value) {
        const fresh = presenceById.get(coworker.id)
        if (!fresh) continue
        if (coworker.last_active_at !== fresh.last_active_at) coworker.last_active_at = fresh.last_active_at
        if (coworker.on_call !== fresh.on_call) coworker.on_call = fresh.on_call
        if (coworker.on_call_since !== fresh.on_call_since) coworker.on_call_since = fresh.on_call_since
    }
}

const onVisibilityChange = () => {
    if (document.visibilityState === "visible" && Date.now() - presenceRefreshedAt >= PRESENCE_EVERY_MS) refreshPresence()
}

const fetchSearchResults = async (q: string) => {
    if (!q) {
        searchResults.value = []
        return
    }
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q } })
    if (q !== query.value) return
    searchResults.value = data.data ?? []
    searchResultsFor.value = q
}

const onSearchInput = () => {
    if (!showInput.value) return
    if (searchTimeout) clearTimeout(searchTimeout)
    searchTimeout = setTimeout(() => fetchSearchResults(query.value), 300)
}

const openPlusSearch = () => {
    plusOpened.value = true
    setTimeout(() => searchInput.value?.focus(), 50)
}

const openNewMessageFromCollapsed = async () => {
    if (!layout.messagingSidebar.show) {
        expandSidebar()
        await nextTick()
    }
    setTimeout(() => openPlusSearch(), 50)
}

const closeSearch = () => {
    plusOpened.value = false
    search.value = ""
    searchResults.value = []
}

const liveUsersStore = useLiveUsers()
// ponytail: temporary rail analytics (Nov 2026), remove with the rail_usage table once the rail redesign is decided
const isShortScreen = useMediaQuery("(max-height: 800px)")
const isRailPartHidden = (key: string) => (layout.user?.settings?.rail_hidden_badges ?? []).includes(key)
const railView = computed(() => layout.messagingSidebar.show ? "extended" : isMicro.value ? "micro" : isShortScreen.value ? "compact" : "normal")
const postRailClick = (button: string | undefined) => {
    if (button) axios.post(route("grp.models.profile.rail-click"), { button, view: railView.value }).catch(() => {})
}
const recordRailClick = (event: MouseEvent) => postRailClick((event.target as HTMLElement | null)?.closest<HTMLElement>("[data-rail]")?.dataset.rail)
// dock bubbles open on pointerup under pointer capture, so their click lands on the cluster; the dock reports them itself
const recordRailClickEvent = (event: Event) => postRailClick((event as CustomEvent<string>).detail)
const recordRailView = (view: string) => {
    const seen = `${new Date().toISOString().slice(0, 10)}:${view}`
    try {
        if (localStorage.getItem("railViewSeen") === seen) return
        localStorage.setItem("railViewSeen", seen)
    } catch { /* storage blocked: send anyway */ }
    axios.post(route("grp.models.profile.rail-click"), { view }).catch(() => {})
}
watch(railView, recordRailView)
watch(() => store.newMessageRequested, () => openNewMessageFromCollapsed())
onMounted(() => {
    document.addEventListener("click", recordRailClick, true)
    document.addEventListener("rail-click", recordRailClickEvent)
})
onUnmounted(() => {
    document.removeEventListener("click", recordRailClick, true)
    document.removeEventListener("rail-click", recordRailClickEvent)
})
const isFocusing = (c: StaffCoworker) => !!quietUntilOf(c.id)

const getCurrentPage = (coworkerId: number) => useLiveUsers().liveUsers[coworkerId]?.current_page

const byName = (a: StaffCoworker, b: StaffCoworker) => a.name.localeCompare(b.name)

const teamCoworkers = computed(() => {
    const presenceOrder = { 'online': 0, 'idle': 1, 'offline': 2 }
    return coworkers.value.filter((c) => c.in_team).sort((a, b) => {
        const presA = presence(a)
        const presB = presence(b)
        if (presenceOrder[presA as keyof typeof presenceOrder] !== presenceOrder[presB as keyof typeof presenceOrder]) {
            return presenceOrder[presA as keyof typeof presenceOrder] - presenceOrder[presB as keyof typeof presenceOrder]
        }
        return byName(a, b)
    })
})
const teamOnlineCoworkers = computed(() => teamCoworkers.value.filter((c) => presence(c) === 'online'))

const onlineOthers = computed(() => (nowTick.value, coworkers.value.filter((c) => presence(c) === 'online' && c.id !== myId.value)))
const allOnlineCount = computed(() => onlineOthers.value.length)
const onlineTooltip = computed(() => {
    const names = onlineOthers.value.map((c) => c.name.split(' ')[0])
    if (names.length === 0) return ctrans('No colleagues online now')
    if (names.length === 1) return ctrans(':name is online', { name: names[0] })
    if (names.length <= 3) return ctrans(':names and :last are online', { names: names.slice(0, -1).join(', '), last: names[names.length - 1] })
    return ctrans(':count colleagues online now', { count: String(names.length) })
})
const teamOnlineCount = computed(() => (nowTick.value, teamOnlineCoworkers.value.filter((c) => c.id !== myId.value).length))

const isPeopleTab = computed(() => activeTab.value !== "messages")
const showInput = computed(() => plusOpened.value || isPeopleTab.value)
const searchPlaceholder = computed(() => ctrans('Find a coworker…'))
const query = computed(() => search.value.trim().toLowerCase())
const showSearchResults = computed(() => showInput.value && query.value.length > 0)
const sortedSearchResults = computed(() => {
    const presenceOrder = { 'online': 0, 'idle': 1, 'offline': 2 }
    const answered = searchResultsFor.value === query.value
    return searchResults.value.filter((c) => answered || c.name.toLowerCase().includes(query.value)).sort((a, b) => {
        const presA = presence(a)
        const presB = presence(b)
        if (presenceOrder[presA as keyof typeof presenceOrder] !== presenceOrder[presB as keyof typeof presenceOrder]) {
            return presenceOrder[presA as keyof typeof presenceOrder] - presenceOrder[presB as keyof typeof presenceOrder]
        }
        return a.name.localeCompare(b.name)
    })
})

const openSearchResult = (coworker: StaffCoworker) => {
    store.openWithUser(coworker.id)
    closeSearch()
}

const toggleTeam = async (coworker: StaffCoworker, event: Event) => {
    event.stopPropagation()
    const { data } = await axios.post(route("grp.chat.staff.team.toggle"), { user_id: coworker.id })
    coworker.in_team = data.in_team
}

const isManageTeamOpen = ref(false)
const onTeamChanged = () => fetchCoworkers("")

const myOrgs = computed(() => (layout.organisations?.data || []).filter((o: any) => o.label))
const selectedOrgId = ref<number | null>(null)
const orgPickerOpen = ref(false)
const selectedOrg = computed(() => myOrgs.value.find((o: any) => o.id === selectedOrgId.value) || myOrgs.value[0])


const inSelectedOrg = (c: StaffCoworker) => selectedOrg.value
    ? (c.organisation_ids || []).includes(selectedOrg.value.id)
    : c.is_close

type SideBarTab = "all" | "org" | "team" | "messages"
type PeopleFilter = Exclude<SideBarTab, "messages">
const activeTab = ref<SideBarTab>("messages")
const savedPeopleFilter = layout.user?.settings?.rail_people_filter as PeopleFilter | undefined
const peopleFilter = ref<PeopleFilter>(savedPeopleFilter ?? "all")
watch(activeTab, (tab) => {
    if (tab === "messages" || tab === peopleFilter.value) return
    peopleFilter.value = tab
    if (layout.user?.settings) layout.user.settings.rail_people_filter = tab
    axios.patch(route("grp.models.profile.update"), { rail_people_filter: tab }).catch(() => null)
})
const selectTab = (tab: SideBarTab) => {
    if (!layout.messagingSidebar.show) expandSidebar()
    // Clicking the org tab while it is already open swaps which single org is shown
    if (tab === "org" && activeTab.value === "org" && myOrgs.value.length > 1) {
        orgPickerOpen.value = !orgPickerOpen.value
        return
    }
    orgPickerOpen.value = false
    if ((tab === "messages") !== (activeTab.value === "messages")) closeSearch()
    activeTab.value = tab
}
const pickOrg = (orgId: number) => {
    selectedOrgId.value = orgId
    activeTab.value = "org"
    orgPickerOpen.value = false
}

const myId = computed(() => layout.user?.id)
const conversationTitle = (conversation: any) =>
    conversation.name || conversation.participants.filter((p: any) => p.id !== myId.value).map((p: any) => p.name).join(", ")
const conversationOtherId = (conversation: any) =>
    conversation.participants.find((p: any) => p.id !== myId.value)?.id ?? null
const conversationAvatar = (conversation: any) =>
    conversation.participants.find((p: any) => p.id !== myId.value)?.avatar ?? null

const filteredPeopleList = computed(() => {
    if (activeTab.value === "all") {
        return coworkers.value.filter((c) => presence(c) === 'online' && c.id !== myId.value).sort(byName)
    }
    if (activeTab.value === "org") {
        return coworkers.value.filter((c) => inSelectedOrg(c) && presence(c) === 'online' && c.id !== myId.value).sort(byName)
    }
    if (activeTab.value === "team") {
        return teamCoworkers.value
    }
    return []
})

const tabHeader = computed(() => {
    if (activeTab.value === "all") return `${ctrans('Online now')} (${filteredPeopleList.value.length})`
    if (activeTab.value === "org") return `${selectedOrg.value?.slug ?? ctrans('My organisation')} (${filteredPeopleList.value.length})`
    if (activeTab.value === "team") return `${ctrans('My team')} (${teamOnlineCount.value}/${teamCoworkers.value.length} ${ctrans('online')})`
    return `${ctrans('Messages')} (${conversationsSummary.value.total}, ${conversationsSummary.value.unread} ${ctrans('unread')})`
})

const listedConversations = computed(() => store.showHiddenChats ? store.conversations : store.conversations.filter((conversation) => !isHiddenChat(conversation)))

const conversationsSummary = computed(() => ({
    total: listedConversations.value.length,
    unread: listedConversations.value.reduce((sum, c) => sum + store.unreadOf(c), 0),
}))

const alertingUnread = computed(() => store.alertingUnread + store.slackUnread)
const hasTab = (ulid: string) => store.usesTabs && store.openWindows.some((tab) => tab.ulid === ulid)

const isOnlineLit = computed(() => liveUsersStore.isConnected && allOnlineCount.value > 0)
const onlineClass = computed(() => (isOnlineLit.value ? "text-[var(--chat-green)]" : "text-[var(--chat-muted)]"))
const peopleFilterOptions = computed(() => [
    { value: "all" as PeopleFilter, label: ctrans("All") },
    { value: "org" as PeopleFilter, label: selectedOrg.value?.slug ?? ctrans("My organisation"), icon: faHomeAlt },
    { value: "team" as PeopleFilter, label: ctrans("Team"), icon: faHeart },
])
const peopleFilterModel = computed({
    get: () => peopleFilter.value,
    set: (filter: PeopleFilter | undefined) => filter && selectTab(filter),
})

const tabs = computed(() => [
    { key: peopleFilter.value as SideBarTab, isOnline: true, icon: "fas fa-circle", color: "text-[var(--chat-green)]", label: liveUsersStore.isConnected ? onlineTooltip.value : ctrans('Online status unavailable: live connection down'), count: allOnlineCount.value },
    { key: "messages" as SideBarTab, icon: "fal fa-comments", color: "text-[var(--chat-label)]", label: ctrans('Messages'), count: outsideVerba.value ? unreadIn(opsChats.value) : unreadIn(directChats.value), badge: 0, quietBadge: 0 },
])

const unreadBadgeClass = (conversation: any) =>
    conversation.has_mention ? 'bg-[var(--chat-accent)] text-white' : (isAlerting(conversation) ? 'bg-[var(--chat-red)] text-white' : 'bg-[var(--chat-line)] text-[var(--chat-text)]')

const WORK_THREAD_LABELS: Record<string, string> = {
    StaffTask: ctrans("Task"),
    Order: ctrans("Order"),
    DeliveryNote: ctrans("Delivery"),
    PickingSession: ctrans("Picking"),
    ChatSession: ctrans("CRM"),
}

const lastMessagePreview = (conversation: any) => {
    if (conversation.last_message_is_voice) return `🎤 ${useTruncate(conversation.last_message || ctrans("Voice message"), 24)}`
    if (conversation.last_message) return useTruncate(conversation.last_message, 26)
    if (conversation.last_message_at && conversation.slack_direct_url) return ctrans("Slack message")
    return conversation.last_message_at ? ctrans("Photo") : ctrans("No messages yet")
}

const workThreadLabel = (conversation: any) => (isWorkThread(conversation) ? WORK_THREAD_LABELS[conversation.context_type] ?? ctrans("Work") : null)


const newestConversationsAll = computed(() => [...listedConversations.value].sort((a, b) => Date.parse(b.last_message_at ?? "") - Date.parse(a.last_message_at ?? "") || 0))

const ASK_CONTEXTS = ["Order", "DeliveryNote", "PickingSession", "ChatSession"]
const ASK_ICONS: Record<string, string> = { Order: "fal fa-shopping-cart", DeliveryNote: "fal fa-truck", PickingSession: "fal fa-cube", ChatSession: "fal fa-comment-alt" }
const GROUP_ROWS = 6
const ASK_ROWS = 4
const isAskChat = (conversation: any) => ASK_CONTEXTS.includes(conversation.context_type)
const aikuUlid = computed(() => (usePage().props.aiku_dock as { ulid: string } | null)?.ulid)
const alertsFeed = computed(() => store.conversations.find((conversation) => conversation.is_alerts_feed))
const directChats = computed(() => newestConversationsAll.value.filter((conversation) => !conversation.context_type && !conversation.is_alerts_feed && conversation.ulid !== aikuUlid.value))
const askChats = computed(() => newestConversationsAll.value.filter(isAskChat))
const taskChats = computed(() => newestConversationsAll.value.filter((conversation) => conversation.context_type && !isAskChat(conversation)))
const opsChats = computed(() => [...askChats.value, ...taskChats.value].sort((a, b) => Number(store.unreadOf(b) > 0) - Number(store.unreadOf(a) > 0) || Date.parse(b.last_message_at ?? "") - Date.parse(a.last_message_at ?? "") || 0))
const unreadIn = (conversations: any[]) => conversations.reduce((sum, conversation) => sum + store.badgeWithSlackOf(conversation), 0)

const railGroups = computed(() => [
                        { key: 'ask', icon: 'fal fa-shopping-cart', label: ctrans('V·Ops'), count: unreadIn(opsChats.value), badge: 'bg-[var(--chat-red)] text-white', show: opsChats.value.length > 0 },
                        { key: 'alerts', icon: 'fal fa-siren-on', label: ctrans('Alerts'), count: alertsFeed.value ? unreadIn([alertsFeed.value]) : 0, badge: 'bg-[var(--chat-red)] text-white', show: !!alertsFeed.value && !outsideVerba.value },
                        { key: 'dms', icon: 'fal fa-comment', label: ctrans('Verbs'), count: unreadIn(directChats.value), badge: 'bg-[var(--chat-red)] text-white', show: !outsideVerba.value },
                        { key: 'channels', icon: 'fal fa-hashtag', label: ctrans('V·Desks'), count: store.slackDesks.filter((desk) => desk.mentions > 0).length, dot: deskUnread.value > 0, badge: 'bg-[var(--chat-red)] text-white', show: store.slackDesks.length > 0 && !outsideVerba.value },
].filter((group) => group.show))
const hasMentionIn = (conversations: any[]) => conversations.some((conversation) => conversation.has_mention && store.unreadOf(conversation) > 0)
const READ_DM_SHOWN_MS = 4 * 60 * 60 * 1000
const shownDirects = computed(() => {
    nowTick.value
    if (isVerbaDesktopOpen()) return []
    const since = Date.now() - READ_DM_SHOWN_MS
    const unread = directChats.value.filter((conversation) => store.unreadOf(conversation) > 0)
    const recent = directChats.value.filter((conversation) => store.unreadOf(conversation) === 0 && (conversation.last_message_user_id === myId.value || (Date.parse(conversation.last_message_at ?? "") || 0) > since))
    const picked = new Set([...unread.slice(0, GROUP_ROWS), ...recent].slice(0, GROUP_ROWS))
    return directChats.value.filter((conversation) => picked.has(conversation))
})
const hiddenDirects = computed(() => directChats.value.filter((conversation) => !shownDirects.value.includes(conversation)))
const shownOps = computed(() => (outsideVerba.value ? opsChats.value : opsChats.value.slice(0, ASK_ROWS)))

const sortedDesks = computed(() => [...store.slackDesks].sort((a, b) => Number(b.mentions > 0) - Number(a.mentions > 0) || Number(b.is_starred) - Number(a.is_starred) || Number(b.unread > 0) - Number(a.unread > 0) || (a.name ?? "").localeCompare(b.name ?? "")))
const shownDesks = computed(() => sortedDesks.value.slice(0, GROUP_ROWS))
const unreadCircles = (counts: number[]) => counts.filter((count) => count > 0).slice(0, 5).map((count) => Math.min(1, 0.35 + count * 0.13))
const hiddenDeskCircles = computed(() => unreadCircles(sortedDesks.value.slice(GROUP_ROWS).map((desk) => desk.mentions)))
const hiddenDirectsUnread = computed(() => hiddenDirects.value.filter((conversation) => store.unreadOf(conversation) > 0).length)
const openHiddenDirects = () => {
    const unread = hiddenDirects.value.find((conversation) => store.unreadOf(conversation) > 0)
    if (unread) store.openConversation(unread.ulid)
    else router.visit(route('grp.chat.staff.index'))
}
const hiddenDirectCircles = computed(() => unreadCircles(hiddenDirects.value.map((conversation) => store.unreadOf(conversation))))
const hiddenAskCircles = computed(() => unreadCircles(opsChats.value.slice(ASK_ROWS).map((conversation) => store.unreadOf(conversation))))
const openHiddenDesks = () => {
    const mentioned = sortedDesks.value.slice(GROUP_ROWS).find((desk) => desk.mentions > 0)
    if (mentioned) openDesk(mentioned)
    else router.visit(route('grp.chat.staff.slack.index'))
}
const moreDesks = computed(() => sortedDesks.value.length - shownDesks.value.length)
const deskUnread = computed(() => store.slackDesks.reduce((sum, desk) => sum + desk.unread, 0))
const deskMentions = computed(() => store.slackDesks.reduce((sum, desk) => sum + desk.mentions, 0))
const hasPrivateDesks = computed(() => store.slackDesks.some((desk) => desk.is_private))
const deskHref = (desk: SlackDesk) => route(desk.is_private ? "grp.chat.staff.groups.slack.show" : "grp.chat.staff.slack.show", desk.id)
const openDesk = (desk: SlackDesk) => {
    if (isMobile.value) layout.messagingSidebar.show = false
    if (verbaSlackOpener.value) verbaSlackOpener.value(desk.id, deskHref(desk))
    else router.visit(deskHref(desk))
}
const compactBadge = (count: number) => (count > 99 ? "99+" : count)

const countDeskEvent = (event: SlackLiveEvent) => {
    if (event.kind !== "new" && event.kind !== "deleted") return
    const message = event.message
    if (message && (!isInSlackStream(message) || message.is_system || (event.kind === "new" && (message.is_deleted || message.author.user_id === myId.value)))) return
    if (!message && event.kind === "new" && event.user_id != null && event.user_id === myId.value) return
    if (!message && event.kind === "new") store.slackReadElsewhere(null)
    store.countSlackDesk(event.channel_id, message?.ts ?? event.ts, event.kind, mentionsMe(message, myId.value))
}
useSlackLiveMany(() => [store.slackDeskLive.channel, ...store.slackDeskLive.teams].filter((name): name is string => !!name), countDeskEvent)
useSlackLive(() => (hasPrivateDesks.value && myId.value ? "grp.slack-direct." + myId.value : null), (event: SlackLiveEvent) => {
    if (event.is_direct === false) countDeskEvent(event)
})

const groupsEl = ref<HTMLElement | null>(null)
const openGroup = async (group: "channels" | "dms" | "ask" | "alerts") => {
    if (group === "alerts" && alertsFeed.value) {
        store.openConversation(alertsFeed.value.ulid)
        return
    }
    activeTab.value = "messages"
    if (!layout.messagingSidebar.show) expandSidebar()
    await nextTick()
    groupsEl.value?.querySelector<HTMLElement>(`[data-group="${group}"]`)?.scrollIntoView({ block: "start" })
}

const unreadForUser = (userId: number) => {
    const conversation = store.conversations.find((c) => c.type === "dm" && conversationOtherId(c) === userId)
    return conversation ? store.unreadOf(conversation) : store.slackDirects[userId]?.count ?? 0
}

const openUser = (userId: number) => {
    const conversation = store.conversations.find((c) => c.type === "dm" && conversationOtherId(c) === userId)
    if (conversation) {
        store.openConversation(conversation.ulid)
    } else {
        store.openWithUser(userId)
    }
}

onMounted(() => {
    if (localStorage.getItem("messagingSideBar")) {
        layout.messagingSidebar.show = JSON.parse(localStorage.getItem("messagingSideBar") ?? "false")
    }
    layout.messagingSidebar.micro = !layout.messagingSidebar.show && localStorage.getItem("messagingSideBarMicro") === "true"
    if (isMobile.value) layout.messagingSidebar.show = false
    recordRailView(railView.value)
    mobileQuery?.addEventListener("change", onMobileQueryChange)
    fetchCoworkers("")
    store.loadConversations()
    store.loadSlackDesks()
    refreshInterval = setInterval(refreshPresence, PRESENCE_EVERY_MS)
    document.addEventListener("visibilitychange", onVisibilityChange)
    tickInterval = setInterval(() => { nowTick.value++ }, 15000)
})

onUnmounted(() => {
    if (refreshInterval) clearInterval(refreshInterval)
    document.removeEventListener("visibilitychange", onVisibilityChange)
    if (tickInterval) clearInterval(tickInterval)
    mobileQuery?.removeEventListener("change", onMobileQueryChange)
    if (searchTimeout) clearTimeout(searchTimeout)
})
</script>

<template>
    <div v-if="isMobile && layout.messagingSidebar.show" class="fixed inset-0 z-[21] bg-gray-900/30 md:hidden" aria-hidden="true" @click="handleToggle" />
    <div
        class="group/rail flex flex-col fixed inset-y-0 right-0 h-full font-desk bg-[var(--chat-bg)] border-l border-[var(--chat-line)] z-[22] transition-all duration-300 ease-in-out"
        :class="[
            layout.messagingSidebar.show ? 'w-56' : 'w-6',
            layout.messagingSidebar.show ? 'md:w-56' : (layout.messagingSidebar.micro ? 'md:w-6' : 'md:w-12'),
        ]"
        id="messagingSidebar">
        <div
            v-if="isMobile"
            @click="handleToggle"
            class="absolute z-10 left-0 top-2/4 -translate-y-1/2 -translate-x-2/3 w-7 aspect-square border border-[var(--chat-muted)] rounded-full bg-[var(--chat-line)] flex justify-center items-center cursor-pointer"
            :title="layout.messagingSidebar.show ? 'Collapse the bar' : 'Expand the bar'">
            <FontAwesomeIcon
                icon="far fa-chevron-left"
                class="h-3 leading-none transition-all duration-300 ease-in-out text-[var(--chat-text)]"
                fixed-width aria-hidden="true"
                :class="layout.messagingSidebar.show ? 'rotate-180' : ''" />
        </div>
        <div v-else class="absolute z-10 left-0 top-2/4 -translate-y-1/2 -translate-x-1/2 flex flex-col gap-y-1.5 opacity-0 transition-opacity duration-200 group-hover/rail:opacity-100 has-[:focus-visible]:opacity-100 [@media(hover:none)]:opacity-100">
            <button
                v-if="layout.messagingSidebar.show === false"
                type="button"
                data-rail="mode_grow"
                class="w-5 aspect-square border border-[var(--chat-muted)] rounded-full bg-[var(--chat-line)] flex justify-center items-center"
                :aria-label="ctrans('Make the bar wider')"
                @click="growSidebar">
                <FontAwesomeIcon icon="far fa-chevron-left" class="h-[10px] leading-none text-[var(--chat-text)]" fixed-width aria-hidden="true" />
            </button>
            <button
                v-if="!layout.messagingSidebar.micro"
                type="button"
                data-rail="mode_shrink"
                class="w-5 aspect-square border border-[var(--chat-muted)] rounded-full bg-[var(--chat-line)] flex justify-center items-center"
                :aria-label="ctrans('Make the bar smaller')"
                @click="shrinkSidebar">
                <FontAwesomeIcon icon="far fa-chevron-right" class="h-[10px] leading-none text-[var(--chat-text)]" fixed-width aria-hidden="true" />
            </button>
        </div>

        <!-- MICRO: super-thin strip with the counts; click to grow back to the rail -->
        <div v-if="isMicro" data-rail="micro_strip" class="flex-1 flex flex-col items-center gap-y-2 pt-3 cursor-pointer text-xxs tabular-nums leading-none" v-tooltip="ctrans('Show messaging bar')" @click="handleToggle">
            <WhatsappCallAlert micro />
            <CustomersWaiting v-if="layout?.user?.is_agent" micro />
            <template v-for="group in stripBadgeGroups" :key="'micro-badges-' + group.key">
                <div class="flex flex-col items-center gap-y-1.5" :title="group.label">
                    <FontAwesomeIcon :icon="group.icon" class="h-2.5 w-2.5 text-[var(--chat-text)] opacity-80" aria-hidden="true" />
                    <span v-for="count in group.counts" :key="count.key" :class="count.class" :title="count.label">{{ compactCount(count.value) }}</span>
                </div>
                <div class="w-3 border-t border-[var(--chat-line)]" />
            </template>

            <div v-for="tab in tabs" :key="'micro-people-' + tab.key" class="flex flex-col items-center gap-y-1" :title="tab.isOnline ? tab.label : undefined">
                <template v-if="tab.key === 'messages'">
                    <AikuDock micro />
                    <span v-for="group in railGroups" :key="'micro-group-' + group.key" class="relative" :title="group.label">
                        <VOpsIcon v-if="group.key === 'ask'" class="h-2.5 w-2.5 text-[var(--chat-muted)]" />
                        <FontAwesomeIcon v-else :icon="group.icon" class="h-2.5 w-2.5 text-[var(--chat-muted)]" aria-hidden="true" />
                        <span v-if="group.count" class="absolute -right-1 -top-1 h-1.5 w-1.5 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
                    </span>
                </template>
                <template v-else>
                    <FontAwesomeIcon icon="fal fa-car-building" class="h-2.5 w-2.5" :class="onlineClass" aria-hidden="true" />
                    <span :class="onlineClass">{{ compactCount(tab.count) }}</span>
                </template>
            </div>


        </div>

        <template v-else>
        <RailControls>
        </RailControls>
        <div class="flex-1 min-h-0 flex flex-col" :class="!layout.messagingSidebar.show && 'overflow-y-auto custom-hide-scrollbar'">

        <!-- Section tabs: each one swaps the view below -->
        <!-- COLLAPSED -->
        <div v-if="!layout.messagingSidebar.show" class="flex flex-col items-center pt-2">
            <div
                v-for="tab in tabs.filter((tab) => !tab.isOnline || !isRailPartHidden('online'))"
                :key="'rail-tab-' + (tab.isOnline ? 'online' : tab.key)"
                :data-rail="tab.isOnline ? 'online' : 'tab_' + tab.key"
                class="w-full flex items-center justify-center gap-x-1 cursor-pointer border-l-2"
                :class="tab.isOnline ? 'flex-col gap-y-1 border-transparent py-2' : 'border-transparent pt-1'"
                v-tooltip="tab.isOnline ? tab.label : undefined"
                @click="tab.isOnline ? selectTab(tab.key) : openFullMessaging()">
                <template v-if="tab.isOnline">
                    <FontAwesomeIcon icon="fal fa-car-building" class="text-xs text-[var(--chat-text)]" fixed-width aria-hidden="true" />
                    <span class="min-w-[2.25rem] h-9 px-1 rounded-md flex items-center justify-center bg-[var(--chat-line)] hover:opacity-80 tabular-nums text-sm font-semibold" :class="[onlineClass, activeTab === tab.key && 'ring-1 ring-[var(--chat-green)]']">
                        {{ liveUsersStore.isConnected ? compactCount(tab.count) : '—' }}
                    </span>
                    <span class="mt-2 w-6 border-t border-[var(--chat-line)]" aria-hidden="true" />
                </template>
                <DeskIcon v-else class="text-xl" />
            </div>
        </div>

        <!-- EXPANDED -->
        <div v-else class="relative flex items-stretch border-b border-[var(--chat-line)] text-xs">
            <div
                v-for="tab in tabs"
                :key="'tab-' + tab.key"
                class="flex-1 flex items-center justify-center gap-x-1 py-2 cursor-pointer border-b-2 -mb-px"
                :class="activeTab === tab.key ? 'border-[var(--chat-accent)] bg-[var(--chat-line)]' : 'border-[var(--chat-line)] hover:bg-[var(--chat-line)]/50'"
                v-tooltip="tab.isOnline ? tab.label : undefined"
                @click="selectTab(tab.key)">
                <FontAwesomeIcon v-if="tab.isOnline" icon="fal fa-car-building" class="text-xs" :class="onlineClass" fixed-width aria-hidden="true" />
                <span v-else class="relative">
                    <DeskIcon v-if="tab.key === 'messages'" class="text-xs" />
                    <FontAwesomeIcon v-else :icon="tab.icon" :class="tab.color" class="text-xs" fixed-width aria-hidden="true" />
                    <span v-if="tab.badge" class="absolute -top-1.5 -right-1.5 bg-[var(--chat-red)] text-white rounded-full h-3 min-w-[0.75rem] px-0.5 flex items-center justify-center text-[8px] leading-none tabular-nums">{{ tab.badge > 99 ? 99 : tab.badge }}</span>
                    <span v-else-if="tab.quietBadge" class="absolute -top-1.5 -right-1.5 bg-[var(--chat-line)] text-[var(--chat-text)] rounded-full h-3 min-w-[0.75rem] px-0.5 flex items-center justify-center text-[8px] leading-none tabular-nums">{{ tab.quietBadge > 99 ? 99 : tab.quietBadge }}</span>
                </span>
                <span class="tabular-nums" :class="tab.isOnline ? [onlineClass, 'text-sm font-semibold'] : activeTab === tab.key ? 'text-[var(--chat-text)]' : 'text-[var(--chat-label)]'">{{ tab.isOnline && !liveUsersStore.isConnected ? '—' : tab.count }}</span>
            </div>

            <!-- Org quick-swap picker: click the org tab again to change which single org is shown -->
            <div v-if="orgPickerOpen" class="absolute left-3 top-full mt-1 z-20 min-w-[10rem] rounded-md border border-[var(--chat-line)] bg-[var(--chat-bg)] shadow-lg py-1">
                <button
                    v-for="org in myOrgs"
                    :key="'org-pick-' + org.id"
                    class="w-full text-left px-3 py-1.5 text-xs hover:bg-[var(--chat-line)]"
                    :class="selectedOrg?.id === org.id ? 'text-[var(--chat-accent)]' : 'text-[var(--chat-text)]'"
                    @click="pickOrg(org.id)">
                    {{ org.label }}
                </button>
            </div>
        </div>

        <!-- Messaging button -->
        <div v-if="layout.messagingSidebar.show && activeTab === 'messages' && !isInVerba && !outsideVerba" class="pt-2 pb-1 px-3 flex items-center justify-between">
            <button data-rail="open_verba_row" class="flex items-center gap-x-3 text-[var(--chat-muted)] hover:text-[var(--chat-text)]" @click="openFullMessaging">
                <span class="w-4 text-center font-[Lobster] text-base leading-none" aria-hidden="true">V</span>
                <span class="text-xs text-[var(--chat-text)]">{{ ctrans('Open Verba') }}</span>
            </button>
            <span class="flex shrink-0 items-center gap-x-2">
                <button v-if="!plusOpened" class="shrink-0 text-[var(--chat-accent)] hover:text-[var(--chat-text)]" @click="openPlusSearch" v-tooltip="ctrans('New message')">
                    <FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
                </button>
            </span>
        </div>

        <!-- COLLAPSED: avatar rail -->
        <div v-if="!layout.messagingSidebar.show" class="flex-1 shrink-0 flex flex-col items-center gap-y-3 pt-5 pb-2">
            <div class="flex flex-col items-center gap-y-2.5">
                <button
                    v-for="group in railGroups"
                    :key="'rail-group-' + group.key"
                    type="button"
                    :data-rail="'group_' + group.key"
                    v-tooltip="{ content: group.label, placement: 'left' }"
                    :aria-label="group.count ? ctrans(':group, :count need attention', { group: group.label, count: group.count }) : group.label"
                    class="relative flex h-7 w-7 items-center justify-center rounded-md text-[var(--chat-text)] hover:bg-[var(--chat-line)]"
                    @click="openGroup(group.key as 'channels' | 'dms' | 'ask' | 'alerts')">
                    <VOpsIcon v-if="group.key === 'ask'" />
                    <FontAwesomeIcon v-else :icon="group.icon" fixed-width aria-hidden="true" />
                    <span v-if="group.count" class="absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-[var(--chat-red)] ring-2 ring-[var(--chat-bg)]" aria-hidden="true" />
                </button>
                <QuickCallButton variant="rail" />
                <AikuDock />
            </div>
        </div>

        <!-- EXPANDED -->
        <div v-else class="flex-1 flex flex-col overflow-y-auto custom-hide-scrollbar pt-2 pb-3">
            <div v-if="showInput" class="p-3 pb-2 shrink-0">
                <div class="relative">
                    <FontAwesomeIcon icon="fal fa-search" class="absolute left-2 top-1/2 -translate-y-1/2 text-[var(--chat-muted)] text-xs" fixed-width aria-hidden="true" />
                    <input
                        ref="searchInput"
                        v-model="search"
                        type="text"
                        :placeholder="searchPlaceholder"
                        class="w-full pl-7 pr-7 py-1.5 text-xs bg-[var(--chat-bg-alt)] text-[var(--chat-text)] placeholder-[var(--chat-muted)] border border-[var(--chat-line)] rounded-md focus:outline-none focus:ring-1 focus:ring-[var(--chat-accent)]"
                        @input="onSearchInput"
                        @keydown.esc="closeSearch" />
                    <button v-if="plusOpened || search" class="absolute right-2 top-1/2 -translate-y-1/2 text-[var(--chat-muted)] hover:text-[var(--chat-text)]" @click="closeSearch">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- Search results (replaces sections while "+" search has a query) -->
            <template v-if="showSearchResults">
                <div
                    v-for="coworker in sortedSearchResults"
                    :key="'search-' + coworker.id"
                    role="button" tabindex="0"
                    class="group w-full flex items-center gap-x-2 px-3 py-1.5 hover:bg-[var(--chat-line)] text-left cursor-pointer"
                    @click="openSearchResult(coworker)">
                    <div class="relative" :class="presence(coworker) === 'offline' && 'opacity-70 group-hover:opacity-100 group-focus-within:opacity-100'">
                        <div class="relative h-6 w-6 rounded-full overflow-hidden bg-[var(--chat-line)] shrink-0">
                            <Image v-if="coworker.avatar" :src="coworker.avatar" :alt="coworker.name" image-cover />
                            <FontAwesomeIcon v-else icon="fal fa-user" class="flex items-center justify-center h-full text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                        </div>
                        <FontAwesomeIcon v-if="isFocusing(coworker)" icon="fas fa-moon" class="absolute -bottom-0.5 -right-0.5 rounded-full bg-[var(--chat-bg)] p-px text-[0.55rem] text-violet-500" fixed-width :title="presenceLabel(coworker.id)" />
                        <StaffPresenceDot v-else class="absolute bottom-0 right-0" size="h-1.5 w-1.5" ring="ring-[var(--chat-bg)]" :user-id="coworker.id" />
                    </div>
                    <div class="flex-1 flex flex-col min-w-0">
                        <span class="text-xs text-[var(--chat-text)] flex items-center gap-x-1">
                            <span class="truncate" :class="presence(coworker) === 'offline' && 'opacity-70 group-hover:opacity-100 group-focus-within:opacity-100'">{{ coworker.name }}</span>
                            <StaffStatusEmoji :user-id="coworker.id" />
                            <span v-if="lastActiveAgo(coworker)" class="ml-auto shrink-0 text-xxs tabular-nums text-[var(--chat-muted)]" v-tooltip="ctrans('Last activity')">{{ lastActiveAgo(coworker) }}</span>
                        </span>
                    </div>
                    <span role="button" tabindex="0" class="shrink-0" @click="toggleTeam(coworker, $event)" v-tooltip="coworker.in_team ? ctrans('In my team') : ctrans('Add to my team')">
                        <FontAwesomeIcon :icon="coworker.in_team ? 'fas fa-star' : 'fal fa-star'" :class="coworker.in_team ? 'text-[var(--chat-yellow)]' : 'text-[var(--chat-muted)]'" fixed-width aria-hidden="true" />
                    </span>
                </div>
            </template>

            <!-- MESSAGES view: V·Ops | DMs | Channels -->
            <template v-else-if="activeTab === 'messages'">
                <div ref="groupsEl">
                <AikuDock row />

                <template v-if="store.conversations.some(isWorkThread)">
                <div data-group="ask" class="flex scroll-mt-2 items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]">
                    <ChangeBubble name="ask-renamed-vops" released="2026-12-02" align="left" below :text="ctrans('V·Ops is the new name for Ask CRM / warehouse: your chats about orders, deliveries, picking and customers, and your tasks')">
                        <span class="whitespace-nowrap normal-case">{{ ctrans('V·Ops (Ask CS/W)') }}</span>
                    </ChangeBubble>
                    <span class="ml-auto flex items-center gap-x-2 font-normal normal-case tracking-normal">
                        <button
                            type="button"
                            class="shrink-0 text-[11px] transition-colors"
                            :class="store.showHiddenChats ? 'text-[var(--chat-accent)] hover:text-[var(--chat-text)]' : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                            :aria-pressed="store.showHiddenChats"
                            v-tooltip="store.showHiddenChats ? ctrans('Show hidden chat: on') : ctrans('Show hidden chat: off')"
                            @click="store.toggleShowHiddenChats()">
                            <FontAwesomeIcon :icon="store.showHiddenChats ? 'fal fa-eye' : 'fal fa-eye-slash'" fixed-width aria-hidden="true" />
                        </button>
                    </span>
                </div>
                <button
                    v-for="conversation in shownOps"
                    :key="'ops-' + conversation.ulid"
                    :data-rail="isAskChat(conversation) ? 'row_vops_ask' : 'row_vops_task'"
                    class="group flex h-6 w-full items-center gap-x-2 px-3 text-left hover:bg-[var(--chat-line)]"
                    @click="store.openConversation(conversation.ulid)">
                    <FontAwesomeIcon v-if="conversation.type === 'group'" :icon="isAskChat(conversation) ? ASK_ICONS[conversation.context_type] : 'fal fa-tasks'" class="!w-5 shrink-0 text-xxs text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                    <span v-else class="relative flex w-5 shrink-0 justify-center">
                        <TicketUserAvatar :name="conversationTitle(conversation)" :avatar="conversationAvatar(conversation)" size="xs" class="!h-3 !w-3 !text-[5px]" />
                        <StaffPresenceDot class="absolute -bottom-0.5 right-0" size="h-1 w-1" ring="ring-[var(--chat-bg)]" :user-id="conversationOtherId(conversation)" />
                    </span>
                    <span class="min-w-0 flex-1 truncate text-xs text-[var(--chat-text)]" :class="store.unreadOf(conversation) > 0 && 'font-semibold'">{{ conversationTitle(conversation) }}</span>
                    <span v-if="store.unreadOf(conversation) > 0" class="h-2 w-2 shrink-0 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
                    <span
                        v-if="canArchiveConversation(conversation)"
                        role="button" tabindex="0"
                        class="shrink-0 opacity-0 group-hover:opacity-100 text-[var(--chat-muted)] hover:text-[var(--chat-text)]"
                        v-tooltip="ctrans('Archive chat')"
                        @click.stop="store.closeConversation(conversation.ulid)">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </span>
                </button>
                    <a v-if="opsChats.length > ASK_ROWS && !outsideVerba" data-rail="more_vops" :href="route('grp.chat.staff.ops.index')" class="block px-3 py-1 text-xxs text-[var(--chat-muted)] hover:text-[var(--chat-text)] hover:underline" @click.prevent="router.visit(route('grp.chat.staff.ops.index'))">{{ ctrans(':count more in Verba', { count: opsChats.length - ASK_ROWS }) }}<span v-if="hiddenAskCircles.length" class="ml-1.5 inline-flex align-middle" aria-hidden="true"><span v-for="(opacity, index) in hiddenAskCircles" :key="index" class="h-2.5 w-2.5 rounded-full bg-[var(--chat-red)] ring-1 ring-[var(--chat-bg)]" :class="index > 0 && '-ml-1'" :style="{ opacity }" /></span></a>
                </template>

                <template v-if="alertsFeed && !outsideVerba">
                <div data-group="alerts" class="flex scroll-mt-2 items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]">
                    <span class="whitespace-nowrap normal-case">{{ ctrans('Alerts') }}</span>
                </div>
                <button
                    data-rail="row_alerts"
                    class="flex h-6 w-full items-center gap-x-2 px-3 text-left hover:bg-[var(--chat-line)]"
                    @click="store.openConversation(alertsFeed.ulid)">
                    <FontAwesomeIcon icon="fal fa-siren-on" class="!w-5 shrink-0 text-xxs text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate text-xs text-[var(--chat-text)]" :class="store.unreadOf(alertsFeed) > 0 && 'font-semibold'">{{ conversationTitle(alertsFeed) }}</span>
                    <span v-if="store.unreadOf(alertsFeed) > 0" class="h-2 w-2 shrink-0 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
                </button>
                </template>

                <template v-if="!outsideVerba">
                <div data-group="dms" class="flex scroll-mt-2 items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]">
                    <span class="whitespace-nowrap normal-case">{{ ctrans('Verbs (DMs)') }}</span>
                    <span class="ml-auto flex items-center gap-x-2 font-normal normal-case tracking-normal">
                        <a v-if="store.fetched && !shownDirects.length && directChats.length" data-rail="verbs_history" :href="route('grp.chat.staff.index')" class="text-[var(--chat-muted)] hover:text-[var(--chat-text)] hover:underline" @click.prevent="router.visit(route('grp.chat.staff.index'))">{{ ctrans('History') }}</a>
                        <button type="button" data-rail="verbs_new" class="text-xs text-[var(--chat-muted)] hover:text-[var(--chat-text)]" v-tooltip="ctrans('Message a coworker')" :aria-label="ctrans('Message a coworker')" @click="openPlusSearch">
                            <FontAwesomeIcon icon="fal fa-plus-circle" fixed-width aria-hidden="true" />
                        </button>
                    </span>
                </div>
                <button
                    v-for="conversation in shownDirects"
                    data-rail="row_verb"
                    :key="'dm-' + conversation.ulid"
                    class="group flex h-6 w-full items-center gap-x-2 px-3 text-left hover:bg-[var(--chat-line)]"
                    @click="store.openConversation(conversation.ulid)">
                    <span v-if="conversation.type === 'group' && conversation.image" class="flex w-5 shrink-0 justify-center">
                        <TicketUserAvatar :name="conversationTitle(conversation)" :avatar="conversation.image" size="xs" class="!h-3 !w-3 !text-[5px]" />
                    </span>
                    <FontAwesomeIcon v-else-if="conversation.type === 'group'" icon="fal fa-comments" class="!w-5 shrink-0 text-xxs text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                    <span v-else class="relative flex w-5 shrink-0 justify-center">
                        <TicketUserAvatar :name="conversationTitle(conversation)" :avatar="conversationAvatar(conversation)" size="xs" class="!h-3 !w-3 !text-[5px]" />
                        <StaffPresenceDot class="absolute -bottom-0.5 right-0" size="h-1 w-1" ring="ring-[var(--chat-bg)]" :user-id="conversationOtherId(conversation)" />
                    </span>
                    <span class="min-w-0 flex-1 truncate text-xs text-[var(--chat-text)]" :class="store.unreadOf(conversation) > 0 && 'font-semibold'">{{ conversationTitle(conversation) }}</span>
                    <span v-if="store.unreadOf(conversation) > 0" class="h-2 w-2 shrink-0 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
                    <span
                        v-if="canArchiveConversation(conversation)"
                        role="button" tabindex="0"
                        class="shrink-0 opacity-0 group-hover:opacity-100 text-[var(--chat-muted)] hover:text-[var(--chat-text)]"
                        v-tooltip="ctrans('Archive chat')"
                        @click.stop="store.closeConversation(conversation.ulid)">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </span>
                </button>
                <div v-if="!store.fetched" class="space-y-1 px-3 py-1" :aria-label="ctrans('Loading…')" aria-busy="true">
                    <div v-for="row in 3" :key="'chat-skeleton-' + row" class="flex items-center gap-x-2 py-1">
                        <span class="h-6 w-6 shrink-0 animate-pulse rounded-full bg-[var(--chat-line)]" />
                        <span class="flex-1 space-y-1">
                            <span class="block h-2.5 animate-pulse rounded bg-[var(--chat-line)]" :class="row === 2 ? 'w-2/3' : 'w-4/5'" />
                            <span class="block h-2 w-1/2 animate-pulse rounded bg-[var(--chat-line)] opacity-60" />
                        </span>
                    </div>
                </div>
                <div v-else-if="!directChats.length" class="px-3 py-1 text-xxs text-[var(--chat-muted)]">{{ ctrans('No messages yet') }}</div>
                <a v-if="hiddenDirects.length && shownDirects.length" data-rail="more_verbs" :href="route('grp.chat.staff.index')" class="block px-3 py-1 text-xxs text-[var(--chat-muted)] hover:text-[var(--chat-text)] hover:underline" @click.prevent="openHiddenDirects">{{ hiddenDirectsUnread ? ctrans(':count more in Verba', { count: hiddenDirectsUnread }) : ctrans('Verbs history') }}<span v-if="hiddenDirectCircles.length" class="ml-1.5 inline-flex align-middle" aria-hidden="true"><span v-for="(opacity, index) in hiddenDirectCircles" :key="index" class="h-2.5 w-2.5 rounded-full bg-[var(--chat-red)] ring-1 ring-[var(--chat-bg)]" :class="index > 0 && '-ml-1'" :style="{ opacity }" /></span></a>
                </template>

                <template v-if="store.slackDesks.length && !outsideVerba">
                <div data-group="channels" class="flex scroll-mt-2 items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]">
                    <span class="whitespace-nowrap normal-case">{{ ctrans('V·Desks (Channels)') }}</span>
                    <span class="ml-auto flex items-center gap-x-2 font-normal normal-case tracking-normal">
                    </span>
                </div>
                    <a
                        v-for="desk in shownDesks"
                        data-rail="row_desk"
                        :key="'desk-' + desk.id"
                        :href="deskHref(desk)"
                        class="group flex h-6 w-full items-center gap-x-2 px-3 hover:bg-[var(--chat-line)]"
                        @click.prevent="openDesk(desk)">
                        <FontAwesomeIcon icon="fal fa-hashtag" class="!w-5 shrink-0 text-xxs text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                        <span class="min-w-0 truncate text-xs" :class="[desk.is_muted ? 'text-[var(--chat-muted)]' : 'text-[var(--chat-text)]', desk.unread > 0 && !desk.is_muted && 'font-semibold']">{{ desk.name }}</span>
                        <FontAwesomeIcon v-if="desk.is_private" icon="fal fa-lock" class="shrink-0 text-[8px] text-[var(--chat-muted)]" v-tooltip="ctrans('Private')" fixed-width :aria-label="ctrans('Private')" />
                        <FontAwesomeIcon v-if="desk.is_starred" icon="fas fa-star" class="shrink-0 text-[9px] text-[var(--chat-yellow)]" v-tooltip="ctrans('Starred')" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-if="desk.is_muted" icon="fal fa-bell-slash" class="shrink-0 text-[9px] text-[var(--chat-muted)]" v-tooltip="ctrans('Muted')" fixed-width :aria-label="ctrans('Muted')" />
                        <span class="flex-1" />
                        <span v-if="store.slackDeskMuteFailed === desk.id" class="shrink-0 text-xxs text-[var(--chat-red)]">{{ ctrans('Not saved') }}</span>
                        <span v-if="desk.mentions > 0 && !desk.is_muted" class="h-2 w-2 shrink-0 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
                        <span
                            v-if="store.canToggleDeskMute(desk)"
                            role="button" tabindex="0"
                            data-rail="desk_mute"
                            class="shrink-0 opacity-0 group-hover:opacity-100 focus:opacity-100 text-[var(--chat-muted)] hover:text-[var(--chat-text)]"
                            v-tooltip="desk.is_muted ? ctrans('Unmute') : ctrans('Mute')"
                            :aria-label="desk.is_muted ? ctrans('Unmute') : ctrans('Mute')"
                            @click.stop.prevent="store.toggleDeskMute(desk)"
                            @keydown.enter.stop.prevent="store.toggleDeskMute(desk)">
                            <FontAwesomeIcon :icon="desk.is_muted ? 'fal fa-bell' : 'fal fa-bell-slash'" fixed-width aria-hidden="true" />
                        </span>
                    </a>
                    <a v-if="moreDesks > 0" data-rail="more_desks" :href="route('grp.chat.staff.slack.index')" class="block px-3 py-1 text-xxs text-[var(--chat-muted)] hover:text-[var(--chat-text)] hover:underline" @click.prevent="openHiddenDesks">{{ ctrans(':count more in Verba', { count: moreDesks }) }}<span v-if="hiddenDeskCircles.length" class="ml-1.5 inline-flex align-middle" aria-hidden="true"><span v-for="(opacity, index) in hiddenDeskCircles" :key="index" class="h-2.5 w-2.5 rounded-full bg-[var(--chat-red)] ring-1 ring-[var(--chat-bg)]" :class="index > 0 && '-ml-1'" :style="{ opacity }" /></span></a>
                </template>

                <SidebarRecentCalls v-if="!outsideVerba" />
                </div>
            </template>

            <!-- PEOPLE views: all / org / team -->
            <template v-else>
            <div class="px-3 pb-1">
                <SegmentedToggle v-model="peopleFilterModel" :options="peopleFilterOptions" soft class="people-filter" :aria-label="ctrans('Who to show')" />
            </div>
            <div class="px-3 pt-2 pb-1 flex items-center justify-between text-xs text-[var(--chat-label)]">
                <span class="truncate font-medium text-[var(--chat-text)]">{{ tabHeader }}</span>
                <span v-if="activeTab === 'team'" class="shrink-0 flex items-center gap-x-1.5">
                    <button class="text-[var(--chat-accent)] hover:text-[var(--chat-text)]" @click="isManageTeamOpen = true" v-tooltip="ctrans('Edit my team')">
                        <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                    </button>
                    <button class="text-[var(--chat-accent)] hover:text-[var(--chat-text)]" @click="isManageTeamOpen = true" v-tooltip="ctrans('Add to my team')">
                        <FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
                    </button>
                </span>
                <button v-else-if="activeTab === 'org' && myOrgs.length > 1" class="shrink-0 text-[var(--chat-accent)] hover:text-[var(--chat-text)]" @click="orgPickerOpen = !orgPickerOpen" v-tooltip="ctrans('Change organisation')">
                    <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                </button>
            </div>
            <div
                v-for="coworker in filteredPeopleList"
                :key="'people-' + coworker.id"
                role="button" tabindex="0"
                class="group w-full flex items-center gap-x-2 px-3 py-1.5 hover:bg-[var(--chat-line)] text-left cursor-pointer"
                @click="openUser(coworker.id)">
                <div class="relative" :class="presence(coworker) === 'offline' && 'opacity-70 group-hover:opacity-100 group-focus-within:opacity-100'">
                    <div class="relative h-6 w-6 rounded-full overflow-hidden bg-[var(--chat-line)] shrink-0">
                        <Image v-if="coworker.avatar" :src="coworker.avatar" :alt="coworker.name" image-cover />
                        <FontAwesomeIcon v-else icon="fal fa-user" class="flex items-center justify-center h-full text-[var(--chat-muted)]" fixed-width aria-hidden="true" />
                    </div>
                    <FontAwesomeIcon v-if="isFocusing(coworker)" icon="fas fa-moon" class="absolute -bottom-0.5 -right-0.5 rounded-full bg-[var(--chat-bg)] p-px text-[0.55rem] text-violet-500" fixed-width :title="presenceLabel(coworker.id)" />
                        <StaffPresenceDot v-else class="absolute bottom-0 right-0" size="h-1.5 w-1.5" ring="ring-[var(--chat-bg)]" :user-id="coworker.id" />
                </div>
                <div class="flex-1 flex flex-col min-w-0">
                    <span class="text-xs text-[var(--chat-text)] flex items-center gap-x-1">
                        <span class="truncate" :class="presence(coworker) === 'offline' && 'opacity-70 group-hover:opacity-100 group-focus-within:opacity-100'">{{ coworker.name }}</span>
                            <StaffStatusEmoji :user-id="coworker.id" />
                        <FontAwesomeIcon v-if="coworker.on_call" icon="fas fa-phone"
                            class="text-[9px] text-[var(--chat-green)] shrink-0"
                            v-tooltip="ctrans('On a phone call')" fixed-width aria-hidden="true" />
                        <span v-if="lastActiveAgo(coworker)" class="ml-auto shrink-0 text-xxs tabular-nums text-[var(--chat-muted)]" v-tooltip="ctrans('Last activity')">{{ lastActiveAgo(coworker) }}</span>
                    </span>
                    <template v-if="!query && getCurrentPage(coworker.id)?.label">
                        <a v-if="getCurrentPage(coworker.id)?.url" :href="getCurrentPage(coworker.id)?.url" @click.stop class="text-xxs text-[var(--chat-label)] truncate hover:underline">
                            {{ useTruncate(getCurrentPage(coworker.id)?.label, 28) }}
                        </a>
                        <span v-else class="text-xxs text-[var(--chat-label)] truncate">
                            {{ useTruncate(getCurrentPage(coworker.id)?.label, 28) }}
                        </span>
                    </template>
                </div>
                <span v-if="unreadForUser(coworker.id) > 0" class="bg-[var(--chat-red)] text-white rounded-full h-4 min-w-[1rem] px-1 flex items-center justify-center text-xxs shrink-0">{{ unreadForUser(coworker.id) }}</span>
                <span role="button" tabindex="0" class="shrink-0 opacity-0 group-hover:opacity-100" @click.stop="store.openWithUser(coworker.id)" v-tooltip="ctrans('Message')">
                    <FontAwesomeIcon icon="fal fa-comment" class="text-[var(--chat-muted)] hover:text-[var(--chat-text)]" fixed-width aria-hidden="true" />
                </span>
                <span v-if="activeTab !== 'team'" role="button" tabindex="0" class="shrink-0 opacity-0 group-hover:opacity-100" @click="toggleTeam(coworker, $event)" v-tooltip="coworker.in_team ? ctrans('In my team') : ctrans('Add to my team')">
                    <FontAwesomeIcon :icon="coworker.in_team ? 'fas fa-star' : 'fal fa-star'" :class="coworker.in_team ? 'text-[var(--chat-yellow)]' : 'text-[var(--chat-muted)]'" fixed-width aria-hidden="true" />
                </span>
            </div>
            <div v-if="!filteredPeopleList.length" class="px-3 py-2 text-xxs text-[var(--chat-label)]">
                {{ activeTab === 'team' && !teamCoworkers.length ? ctrans('No team members yet') : ctrans('Nobody online') }}
            </div>
            </template>
        </div>
        </div>

        </template>

        <div v-if="isChristmas" class="pointer-events-none flex shrink-0 items-end justify-center gap-x-3">
            <NativityScene v-if="layout.messagingSidebar.show" class="block h-6" />
            <ChristmasTree class="block" :class="isMicro ? 'h-6' : 'h-9'" />
        </div>
        <div class="shrink-0 border-t border-[var(--chat-line)]">
            <ChangeBubble name="logout-moved-to-right-bar" released="2026-12-02" :text="ctrans('Log out has moved here, from the black bar at the bottom')">
                <FooterLogout />
            </ChangeBubble>
        </div>
    </div>

    <Teleport to="body">
        <ManageTeamModal
            v-if="isManageTeamOpen"
            :is-open="isManageTeamOpen"
            @close="isManageTeamOpen = false"
            @changed="onTeamChanged" />
    </Teleport>
</template>

<style>
.custom-hide-scrollbar::-webkit-scrollbar {
    display: none;
}

.custom-hide-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}

.people-filter.people-filter.segmented-toggle {
    display: flex;
    background-color: var(--chat-bg-alt);
    border: 1px solid var(--chat-line);
}
.people-filter.people-filter.segmented-toggle .p-togglebutton {
    flex: 1 1 0;
    min-width: 0;
    color: var(--chat-text);
    font-size: 0.6875rem;
}
.people-filter.people-filter.segmented-toggle .p-togglebutton-content {
    justify-content: center;
    padding: 0.125rem 0.375rem;
    white-space: nowrap;
}
.people-filter.people-filter.segmented-toggle .p-togglebutton:not(.p-togglebutton-checked):hover {
    background-color: var(--chat-line);
    color: var(--chat-text);
}
.people-filter.people-filter.segmented-toggle .p-togglebutton-checked,
.people-filter.people-filter.segmented-toggle .p-togglebutton-checked .p-togglebutton-content {
    background-color: var(--chat-line);
    color: var(--chat-text);
    font-weight: 600;
    box-shadow: none;
}
</style>
