<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from "vue"
import type { Message } from "../api/types"
import { firstProblemOf, startConversation, type ChatPlace } from "../api/verba"
import { inAnHour, describeDay, describeHour, serverDateTime, tomorrowAtNine } from "../state/localTime"
import { dayOf, relativeAgo } from "../state/messageText"
import { memberEventText } from "../state/memberEvents"
import AikuDeskPeopleView from "./AikuDeskPeopleView.vue"
import { deskKeyOf } from "../state/localStore"
import { activeConversation, activeDesk, conversationTitle, deskTitle, isAikuDesk, isOnline, isQuiet, presenceClass, isStarred, loadOlderMessages, otherParticipant, remind, SAVED_DESK_CURSOR, type ReminderTarget, toggleMute, toggleStar, verba, coworkerById, personName } from "../state/verba"
import { faChartBarSolid, faCommentDotsSolid, faFolderSolid, faShieldSolid, faUsersSolid } from "../icons"
import { faBell, faBellSlash, faChartBar, faExternalLink, faFolder, faSearch, faStarRegular, faStarSolid, faUsers } from "../icons"
import Icon from "./Icon.vue"
import type { SlackMessage } from "../api/types"
import type { MessageSource } from "../api/verba"
import { changeDesk, deleteSlackBookmark, loadPersonCard, saveSlackBookmark, type PersonCard } from "../api/verba"
import PersonAvatar from "./PersonAvatar.vue"
import TeamCrest from "./TeamCrest.vue"
import { faArchive, faBookmark, faEllipsisH, faPencil, faSignOut, faThumbtack } from "../icons"
import { allDesks, directDeskIds, directDeskOf, goesToSlack, leaveChat, leaveSlackDesk, slackChannelOf, jumpToSlackMessage, refreshDesks, refreshSlackChannel, reloadEverything, retryChat } from "../state/verba"
import { canLeave, leaveNoteOf } from "../state/leaving"
import { liveState } from "../live/liveConnection"
import FloatingLayer from "./FloatingLayer.vue"
import PersonCardDialog from "./PersonCardDialog.vue"
import { createMeeting, type CallKind } from "../api/calls"
import { calls, joinMeetingByCode, rememberMadeMeeting, startCallIn } from "../state/calls"
import { faUserPlus, faChevronDown, faClock, faLock, faCommentDots, faDesktop, faPhone, faShield, faSignal, faVideo } from "../icons"
import { chatWallpaperStyle } from "../theme/wallpaper"
import PromptDialog from "./PromptDialog.vue"
import SlackEditDialogs from "./SlackEditDialogs.vue"
import MessageEditDialogs from "./MessageEditDialogs.vue"
import SlackSidePanel from "./SlackSidePanel.vue"
import ChatFilesView from "./ChatFilesView.vue"
import ChatPeopleView from "./ChatPeopleView.vue"
import DeskPeopleView from "./DeskPeopleView.vue"
import ChatStatsView from "./ChatStatsView.vue"
import TeamRoomPanel from "./TeamRoomPanel.vue"
import AddDeskPeopleDialog from "./AddDeskPeopleDialog.vue"
import Composer from "./Composer.vue"
import ForwardDialog from "./ForwardDialog.vue"
import MessageItem from "./MessageItem.vue"
import RecordDialog from "./RecordDialog.vue"
import SlackMessageItem from "./SlackMessageItem.vue"
import TimeDialog from "./TimeDialog.vue"
import VerbaLogo from "./VerbaLogo.vue"
import { searchInChat } from "../state/ui"
import { useDropZone } from "../state/dropZone"
import { localeTag, phrase, t, tp } from "../i18n"

const scroller = ref<HTMLElement | null>(null)
const composer = ref<InstanceType<typeof Composer> | null>(null)

type ChatView = "messages" | "files" | "stats" | "people" | "team"

const chatView = ref<ChatView>("messages")
const chatPlace = computed<ChatPlace | null>(() => (activeConversation.value ? { kind: "verba", ulid: activeConversation.value.ulid } : verba.active?.kind === "slack" ? { kind: "slack", id: verba.active.id } : null))

const chatTabs = computed(() => [
    { id: "messages" as ChatView, label: phrase("Messages"), icon: faCommentDots, activeIcon: faCommentDotsSolid },
    { id: "files" as ChatView, label: phrase("Files & links"), icon: faFolder, activeIcon: faFolderSolid },
    { id: "stats" as ChatView, label: phrase("Stats"), icon: faChartBar, activeIcon: faChartBarSolid },
    ...(activeConversation.value || verba.active?.kind === "slack" ? [{ id: "people" as ChatView, label: phrase("People"), icon: faUsers, activeIcon: faUsersSolid }] : []),
    ...(activeConversation.value?.team ? [{ id: "team" as ChatView, label: phrase("Team votes"), icon: faShield, activeIcon: faShieldSolid }] : []),
])

const callBlockedReason = computed(() => {
    if (!verba.settings?.calls_enabled) {
        return t("Calls are turned off on this aiku server")
    }
    if (activeConversation.value?.can_call === false) {
        return t("You cannot call in this chat")
    }
    return calls.active ? t("You are already in a call") : null
})

watch(() => verba.active, () => (chatView.value = "messages"))
const isLoadingOlder = ref(false)
const forwarding = ref<Message | null>(null)
const forwardingSlack = ref<{ channelId: number, ts: string } | null>(null)
const recording = ref<{ kind: "task" | "ticket" | "add", source: MessageSource, messageId: number } | null>(null)
const remindingAt = ref<ReminderTarget | null>(null)
const toast = ref<string | null>(null)
const slackPanel = ref<{ mode: "thread" | "pins", ts?: string, focusReply?: { ts: string } } | null>(null)
const slackDialog = ref<{ mode: "edit" | "remove" | "versions", message: SlackMessage } | null>(null)
const messageDialog = ref<{ mode: "edit" | "remove", message: Message } | null>(null)
const isDeskMenuOpen = ref(false)
const isCallMenuOpen = ref(false)
const callMenuButton = ref<HTMLElement | null>(null)

function chooseCall(kind: CallKind) {
    isCallMenuOpen.value = false
    void call(kind)
}
const personId = ref<number | null>(null)

function jumpInDesk(ts: string) {
    if (slackChannelId.value) {
        void jumpToSlackMessage(slackChannelId.value, ts)
    }
}

async function call(kind: CallKind) {
    const conversation = activeConversation.value
    if (!conversation) {
        return
    }
    try {
        await startCallIn(conversation.ulid, kind)
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

const slackCallUserIds = computed(() => (slackHeader.value?.is_direct ? slackHeader.value.member_user_ids ?? [] : []))

async function callSlackDirect() {
    const userIds = slackCallUserIds.value
    try {
        if (userIds.length === 1) {
            const conversation = await startConversation(userIds)
            await startCallIn(conversation.ulid, "voice")
            return
        }
        const meeting = await createMeeting(title.value.slice(0, 120))
        rememberMadeMeeting(meeting.code)
        await joinMeetingByCode(meeting.code, userIds, title.value)
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

const wallpaperStyle = chatWallpaperStyle
const deskMenuButton = ref<HTMLElement | null>(null)
const isAddingPeople = ref(false)
const prompt = ref<"bookmark" | "topic" | "purpose" | "rename" | "leave" | "leave-chat" | "archive" | null>(null)

const slackGroup = computed(() => (verba.active?.kind === "slack" ? allDesks.value.find((desk) => desk.id === slackChannelId.value && desk.can_leave_group) ?? null : null))
const deskMenu = computed(() => {
    if (slackGroup.value) {
        return { addPeople: false, changeTopic: false, rename: false, leave: true, archive: false }
    }
    const header = slackHeader.value
    const options = header?.options
    if (options) {
        return {
            addPeople: options.can_add_people,
            changeTopic: options.can_change_topic,
            rename: options.can_rename,
            leave: options.can_leave,
            archive: options.can_archive,
        }
    }
    const isOpenDesk = !header?.is_private && !header?.is_direct
    return { addPeople: isOpenDesk, changeTopic: isOpenDesk, rename: isOpenDesk, leave: isOpenDesk, archive: isOpenDesk }
})
const hasDeskMenu = computed(() => Object.values(deskMenu.value).some(Boolean))

async function deskPeopleAdded() {
    isAddingPeople.value = false
    if (verba.active?.kind === "slack") {
        await refreshSlackChannel(verba.active.id)
    }
    showToast(t("Added."))
}

async function leaveSlackGroupHere() {
    const group = slackGroup.value
    prompt.value = null
    if (!group) {
        return
    }
    try {
        await leaveSlackDesk(group)
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

async function leaveChatHere() {
    const conversation = activeConversation.value
    prompt.value = null
    if (!conversation) {
        return
    }
    try {
        await leaveChat(conversation)
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

async function deskAction(operation: "topic" | "purpose" | "rename" | "leave" | "archive", value?: string) {
    const target = verba.active
    prompt.value = null
    if (target?.kind !== "slack") {
        return
    }
    try {
        await changeDesk(target.id, operation, value)
        await refreshSlackChannel(target.id)
        await refreshDesks().catch(() => undefined)
        showToast({ topic: t("Topic changed."), purpose: t("Description changed."), rename: t("Renamed."), leave: t("You left the V·Desk."), archive: t("Archived.") }[operation])
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

async function addBookmark(values: Record<string, string>) {
    const target = verba.active
    prompt.value = null
    if (target?.kind !== "slack") {
        return
    }
    try {
        const bookmarks = await saveSlackBookmark(target.id, { title: values.title.trim(), link: values.link.trim() })
        const header = verba.slackHeaders[target.id]
        if (header) {
            header.bookmarks = bookmarks
        }
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

async function removeBookmark(bookmarkId: string | number) {
    const target = verba.active
    if (target?.kind !== "slack" || !window.confirm(t("Remove this bookmark?"))) {
        return
    }
    try {
        const bookmarks = await deleteSlackBookmark(target.id, bookmarkId)
        const header = verba.slackHeaders[target.id]
        if (header) {
            header.bookmarks = bookmarks
        }
    } catch (error) {
        showToast(firstProblemOf(error))
    }
}

watch(() => verba.highlightedSlackTs, async (ts) => {
    if (!ts) {
        return
    }
    await nextTick()
    scroller.value?.querySelector(`[data-slack-ts="${ts}"]`)?.scrollIntoView({ block: "center" })
    setTimeout(() => {
        if (verba.highlightedSlackTs === ts) {
            verba.highlightedSlackTs = null
        }
    }, 4000)
})

watch(() => verba.active, () => {
    slackPanel.value = null
    slackDialog.value = null
})

const isBubbles = computed(() => verba.settings?.wallpaper.stored.style === "bubbles")
const ownOnRight = computed(() => isBubbles.value && verba.settings?.wallpaper.stored.own_side === "right")
const title = computed(() => (activeConversation.value ? conversationTitle(activeConversation.value) : activeDesk.value ? deskTitle(activeDesk.value) : ""))
const slackHeader = computed(() => (verba.active?.kind === "slack" ? verba.slackHeaders[verba.active.id] ?? null : null))
const pairedDesk = computed(() => directDeskOf(activeConversation.value))
const slackChannelId = computed(() => (verba.active?.kind === "slack" ? verba.active.id : slackChannelOf(activeConversation.value) ?? null))

watch(() => verba.slackReplyToOpen, (reply) => {
    if (!reply) {
        return
    }
    verba.slackReplyToOpen = null
    if (reply.channelId === slackChannelId.value) {
        slackPanel.value = { mode: "thread", ts: reply.threadTs, focusReply: { ts: reply.ts } }
    }
}, { immediate: true })

const sendsToSlack = computed(() => goesToSlack(activeConversation.value) && !verba.replyTo)

const directPersonId = computed<number | null>(() => {
    const conversation = activeConversation.value
    if (conversation?.type === "dm" && !conversation.context_type) {
        return otherParticipant(conversation)?.id ?? null
    }
    return activeDesk.value && directDeskIds.value.has(activeDesk.value.id) ? activeDesk.value.other_user_id ?? null : null
})

const personCards = reactive<Record<number, PersonCard>>({})
const clockTick = ref(Date.now())
setInterval(() => (clockTick.value = Date.now()), 30000)

watch(directPersonId, async (userId) => {
    if (userId && !personCards[userId]) {
        personCards[userId] = await loadPersonCard(userId).catch(() => null as unknown as PersonCard)
    }
}, { immediate: true })

const directCard = computed(() => (directPersonId.value ? personCards[directPersonId.value] ?? null : null))

const localTimeOf = (timezone: string | null | undefined) => {
    void clockTick.value
    return timezone ? new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit", timeZone: timezone }).format(new Date()) : null
}

const personLine = computed(() => {
    const userId = directPersonId.value
    if (!userId) {
        return ""
    }
    const coworker = coworkerById(userId)
    const card = directCard.value
    const lastActive = coworker?.last_active_at ?? card?.last_active_at
    const presence = isQuiet(userId) ? t("Do not disturb") : isOnline(userId) ? t("Online") : lastActive ? t("Last seen :time", { time: relativeAgo(lastActive) }) : t("Offline")
    const status = coworker?.status ?? card?.status
    const statusText = status?.emoji || status?.text ? `${status.emoji ?? ""} ${status.text ?? ""}`.trim() : null
    const leave = card?.leave_until ? t("On leave until :day", { day: dayOf(card.leave_until) }) : null
    const time = localTimeOf(card?.timezone)
    return [presence, statusText, leave, time ? t(":time local time", { time }) : null].filter(Boolean).join(" · ")
})

const outsideHoursNotice = computed(() => {
    const card = directCard.value
    const time = localTimeOf(card?.timezone)
    return card?.is_outside_hours && time ? { name: card.name.split(" ")[0], time } : null
})

const subtitle = computed(() => {
    const conversation = activeConversation.value
    if (conversation) {
        if (conversation.is_alerts_feed) {
            return t("Problems Aiku found, and who is on them")
        }
        if (conversation.team) {
            return t("V·Team")
        }
        if (conversation.context_type) {
            return t("V·Ops chat")
        }
        if (conversation.type === "dm") {
            return personLine.value
        }
        return tp(":count person", ":count people", conversation.participants.length)
    }
    const header = slackHeader.value
    if (header?.is_direct && directPersonId.value) {
        return personLine.value
    }
    if (header) {
        return [header.is_direct ? t("Verbs on Slack") : header.is_private ? t("Private V·Desk") : t("V·Desk"), header.member_count ? tp(":count member", ":count members", header.member_count) : null, header.topic].filter(Boolean).join(" · ")
    }
    return ""
})

const writeBlockedReason = computed(() => {
    if (activeConversation.value?.is_alerts_feed && !verba.replyTo) {
        return t("Only Aiku posts new messages in Alerts. Press Reply on an alert to talk about it.")
    }
    if (activeConversation.value && isAikuDesk(activeConversation.value) && activeConversation.value.my_left_at) {
        return t("You are no longer in this V·Desk.")
    }
    const route = activeConversation.value ? verba.directRoutes[activeConversation.value.ulid] : undefined
    if (sendsToSlack.value && route?.channelId && !route.canSend) {
        return route.blockedReason ?? t("You cannot write here.")
    }
    const header = slackHeader.value
    if (header?.is_archived) {
        return t("This V·Desk is archived.")
    }
    return header?.write && !header.write.allowed ? header.write.reason || t("You cannot write here.") : null
})

const WORK_CHATS = ["StaffTask", "Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote", "Ticket"]
const joinNotice = computed(() => {
    const conversation = activeConversation.value
    const join = verba.settings?.join
    if (!conversation || !join) {
        return null
    }
    if (conversation.type === "dm" && conversation.is_bot_direct === false && join.dm) {
        return { isClosed: true, text: t("To send direct messages, connect your Slack to Verba. It takes a minute.") }
    }
    if (WORK_CHATS.includes(conversation.context_type ?? "") && join.ops) {
        if (join.deadline_passed) {
            return { isClosed: true, text: t("Connect your Slack to Verba to use V·Ops. Messages and task buttons open again as soon as you connect. It takes a minute.") }
        }
        const deadline = join.ops_deadline ? new Date(join.ops_deadline).toLocaleString(localeTag(), { weekday: "long", day: "numeric", month: "long", hour: "2-digit", minute: "2-digit" }) : null
        return { isClosed: false, text: deadline ? t("From :date, connect your Slack to Verba to write in V·Ops chats.", { date: deadline }) : t("Soon you will need to connect your Slack to Verba to write in V·Ops chats.") }
    }
    return null
})

const CONTINUATION_MS = 5 * 60 * 1000

interface Row {
    key: string
    day: string | null
    isContinuation?: boolean
    verbaMessage?: Message
    slackMessage?: (typeof verba.slackMessages)[number][number]
    memberLine?: string
}

type SlackRowMessage = (typeof verba.slackMessages)[number][number]

const slackTimeOf = (message: SlackRowMessage) => message.sent_at ?? new Date(Number(message.ts) * 1000).toISOString()

const activeLoadKey = computed(() => (verba.active ? (verba.active.kind === "verba" ? `v:${verba.active.ulid}` : `s:${verba.active.id}`) : ""))
const activeStoreKey = computed(() => (verba.active ? (verba.active.kind === "verba" ? verba.active.ulid : deskKeyOf(verba.active.id)) : ""))
const isFetchingNewerNow = computed(() => !!verba.fetchingNewer[activeStoreKey.value])
const isFetchingNewer = ref(false)
let fetchingNoticeTimer: ReturnType<typeof setTimeout> | undefined
watch(isFetchingNewerNow, (isFetching) => {
    clearTimeout(fetchingNoticeTimer)
    if (!isFetching) {
        isFetchingNewer.value = false
        return
    }
    fetchingNoticeTimer = setTimeout(() => (isFetchingNewer.value = isFetchingNewerNow.value), 400)
})
onBeforeUnmount(() => clearTimeout(fetchingNoticeTimer))
const isActiveLoading = computed(() => !!verba.chatsLoading[activeLoadKey.value])
const activeFailure = computed(() => (verba.active?.kind === "verba" ? verba.failedChats[verba.active.ulid] ?? null : null))
const isActiveUnreachable = computed(() => verba.active?.kind === "verba" && !!verba.unreachableChats[verba.active.ulid])
const loadingClock = ref(Date.now())
let loadingClockTimer: ReturnType<typeof setInterval> | undefined
watch(isActiveLoading, (isLoading) => {
    clearInterval(loadingClockTimer)
    loadingClock.value = Date.now()
    if (isLoading) {
        loadingClockTimer = setInterval(() => (loadingClock.value = Date.now()), 1000)
    }
}, { immediate: true })
onBeforeUnmount(() => clearInterval(loadingClockTimer))
const isLoadingSlowly = computed(() => isActiveLoading.value && loadingClock.value - (verba.chatsLoading[activeLoadKey.value] ?? loadingClock.value) > 5000)

const rows = computed<Row[]>(() => {
    const target = verba.active
    let previousDay = ""
    const withDay = (key: string, at: string | null | undefined) => {
        const day = dayOf(at)
        const isNewDay = day !== previousDay
        previousDay = day
        return { key, day: isNewDay ? day : null }
    }
    if (target?.kind === "verba") {
        let previous: Message | null = null
        const verbaRow = (message: Message): Row => {
            const row = { ...withDay(`m${message.id}`, message.created_at), verbaMessage: message, isContinuation: false }
            row.isContinuation = !!previous && !row.day && previous.user_id === message.user_id && !previous.call && !message.call && !message.reply_to
                && new Date(message.created_at ?? 0).getTime() - new Date(previous.created_at ?? 0).getTime() < CONTINUATION_MS
            previous = message
            return row
        }
        const verbaMessages = verba.messages[target.ulid] ?? []
        const desk = pairedDesk.value
        const slackMessages = desk ? verba.slackMessages[desk.id] ?? [] : []
        if (!slackMessages.length) {
            const oldestLoaded = verbaMessages.find((message) => message.id > 0)
            const shownFrom = verba.hasOlder[target.ulid] !== false && oldestLoaded ? new Date(oldestLoaded.created_at ?? 0).getTime() : -Infinity
            const events = (activeConversation.value?.member_events ?? []).filter((event) => new Date(event.at).getTime() >= shownFrom)
            const withLines: Row[] = []
            let eventIndex = 0
            const pushLinesUntil = (until: number) => {
                while (eventIndex < events.length && new Date(events[eventIndex].at).getTime() <= until) {
                    const event = events[eventIndex++]
                    previous = null
                    withLines.push({ ...withDay(`e${event.kind}-${event.user_id ?? 0}-${event.subject_id ?? 0}-${event.at}`, event.at), memberLine: memberEventText(event) })
                }
            }
            for (const message of verbaMessages) {
                pushLinesUntil(message.id < 0 ? Infinity : new Date(message.created_at ?? 0).getTime())
                withLines.push(verbaRow(message))
            }
            pushLinesUntil(Infinity)
            return withLines
        }
        const oldestVerba = verbaMessages.find((message) => message.id > 0)
        const horizon = Math.max(
            verba.hasOlder[target.ulid] !== false && oldestVerba ? new Date(oldestVerba.created_at ?? 0).getTime() : -Infinity,
            desk && verba.slackCursor[desk.id] && verba.slackCursor[desk.id] !== SAVED_DESK_CURSOR ? new Date(slackTimeOf(slackMessages[0])).getTime() : -Infinity,
        )
        const timeOfVerba = (message: Message) => (message.id < 0 ? Infinity : new Date(message.created_at ?? 0).getTime())
        const merged: Row[] = []
        let slackIndex = 0
        const visibleSlack = slackMessages.filter((message) => new Date(slackTimeOf(message)).getTime() >= horizon)
        for (const message of verbaMessages) {
            if (timeOfVerba(message) < horizon) {
                continue
            }
            while (slackIndex < visibleSlack.length && new Date(slackTimeOf(visibleSlack[slackIndex])).getTime() < timeOfVerba(message)) {
                const slackMessage = visibleSlack[slackIndex++]
                previous = null
                merged.push({ ...withDay(`s${slackMessage.ts}`, slackTimeOf(slackMessage)), slackMessage })
            }
            merged.push(verbaRow(message))
        }
        while (slackIndex < visibleSlack.length) {
            const slackMessage = visibleSlack[slackIndex++]
            merged.push({ ...withDay(`s${slackMessage.ts}`, slackTimeOf(slackMessage)), slackMessage })
        }
        return merged
    }
    if (target?.kind === "slack") {
        return (verba.slackMessages[target.id] ?? []).map((message) => ({ ...withDay(`s${message.ts}`, message.sent_at ?? new Date(Number(message.ts) * 1000).toISOString()), slackMessage: message }))
    }
    return []
})

const dayGroups = computed(() => {
    const groups: { key: string, day: string, rows: Row[] }[] = []
    for (const row of rows.value) {
        if (row.day || !groups.length) {
            groups.push({ key: `d${row.key}`, day: row.day ?? "", rows: [] })
        }
        groups[groups.length - 1].rows.push(row)
    }
    return groups
})

const typists = computed(() => {
    const target = verba.active
    return target?.kind === "verba" ? (verba.typing[target.ulid] ?? []).map((typist) => personName(typist.userId, typist.name)) : []
})

const isPinnedToNewest = ref(true)
const PINNED_DISTANCE = 120

async function scrollToNewest() {
    isPinnedToNewest.value = true
    await nextTick()
    scroller.value?.scrollTo({ top: scroller.value.scrollHeight })
}

function keepNewestInView() {
    const element = scroller.value
    if (element && isPinnedToNewest.value && !verba.highlightedMessageId) {
        element.scrollTop = element.scrollHeight
    }
}

const MEDIA_EVENTS = ["load", "loadedmetadata", "loadeddata"] as const

watch(scroller, (element, previous) => {
    MEDIA_EVENTS.forEach((name) => previous?.removeEventListener(name, keepNewestInView, true))
    MEDIA_EVENTS.forEach((name) => element?.addEventListener(name, keepNewestInView, true))
})

onBeforeUnmount(() => MEDIA_EVENTS.forEach((name) => scroller.value?.removeEventListener(name, keepNewestInView, true)))

watch(() => verba.active, () => {
    void scrollToNewest()
    void nextTick(() => composer.value?.focus())
    replayEnterAnimation(scroller.value)
})

watch(chatView, (view) => {
    if (view === "messages") {
        void nextTick(() => replayEnterAnimation(scroller.value))
    }
})

function replayEnterAnimation(element: Element | null | undefined) {
    if (!(element instanceof HTMLElement)) {
        return
    }
    element.classList.remove("view-enter")
    void element.offsetWidth
    element.classList.add("view-enter")
}

watch(() => rows.value.at(-1)?.key, (newestKey, previousNewestKey) => {
    const element = scroller.value
    const isNearBottom = element ? element.scrollHeight - element.scrollTop - element.clientHeight < 160 : true
    if (newestKey !== previousNewestKey && isNearBottom) {
        void scrollToNewest()
    }
})

watch(() => verba.highlightedMessageId, async (messageId) => {
    if (!messageId) {
        return
    }
    await nextTick()
    scroller.value?.querySelector(`[data-message-id="${messageId}"]`)?.scrollIntoView({ block: "center" })
    setTimeout(() => {
        if (verba.highlightedMessageId === messageId) {
            verba.highlightedMessageId = null
        }
    }, 4000)
})

async function onScroll() {
    const element = scroller.value
    if (element) {
        isPinnedToNewest.value = element.scrollHeight - element.scrollTop - element.clientHeight < PINNED_DISTANCE
    }
    if (!element || element.scrollTop > 80 || isLoadingOlder.value) {
        return
    }
    isLoadingOlder.value = true
    const heightBefore = element.scrollHeight
    try {
        if (await loadOlderMessages()) {
            await nextTick()
            element.scrollTop = element.scrollHeight - heightBefore + element.scrollTop
        }
    } finally {
        isLoadingOlder.value = false
    }
}

function showToast(text: string) {
    toast.value = text
    setTimeout(() => (toast.value = null), 4000)
}

async function remindAt(target: ReminderTarget, date: Date) {
    remindingAt.value = null
    try {
        await remind(target, serverDateTime(date))
        showToast(t("I'll remind you :day at :hour.", { day: describeDay(date), hour: describeHour(date) }))
    } catch (error) {
        showToast(t("Reminder not set: :problem", { problem: firstProblemOf(error) }))
    }
}

function onRemind(target: ReminderTarget, when: "hour" | "tomorrow" | "choose") {
    if (when === "choose") {
        remindingAt.value = target
    } else {
        void remindAt(target, when === "hour" ? inAnHour() : tomorrowAtNine())
    }
}

const canDropFiles = computed(() => !!verba.active && chatView.value === "messages" && !writeBlockedReason.value && !joinNotice.value?.isClosed)

const { isDragging, onDragOver, onDragLeave, onDrop, stopDragging } = useDropZone(canDropFiles, (files) => composer.value?.dropFiles(files))

function focusComposer(): boolean {
    if (chatView.value !== "messages" || !composer.value || writeBlockedReason.value) {
        return false
    }
    composer.value.focus()
    return true
}

defineExpose({ focusComposer })
</script>

<template>
    <main v-if="!verba.active && (verba.loadError || (liveState === 'offline' && !verba.hasLoadedConversations))" class="chat empty offline" role="status">
        <span class="offline-icon"><Icon :icon="faSignal" /></span>
        <strong>{{ verba.loadError ? t("Verba cannot reach aiku") : t("You are offline") }}</strong>
        <p>{{ verba.loadError ? t("Your chats could not load. Check your internet connection, then try again.") : t("New messages and calls will not arrive until Verba reconnects. It keeps trying by itself.") }}</p>
        <button type="button" class="button" @click="reloadEverything()">{{ t("Try again") }}</button>
    </main>
    <main v-else-if="!verba.active" class="chat empty">
        <VerbaLogo :has-unread="true" class="empty-logo" />
        <p>{{ t("Pick a chat on the left, or press Ctrl+J to jump to one.") }}</p>
    </main>
    <div v-else class="chat-area">
        <main class="chat" @dragover.prevent="onDragOver" @dragleave="onDragLeave" @drop.prevent="onDrop">
            <header class="chat-head">
                <button v-if="directPersonId" type="button" class="head-person" :title="t('Open :name\'s profile', { name: title })" @click="personId = directPersonId">
                    <PersonAvatar :name="title" :url="coworkerById(directPersonId)?.avatar?.original" :colour-id="directPersonId" :size="34" />
                    <span class="head-text">
                        <strong>{{ title }}</strong>
                        <span><span class="presence-dot" :class="presenceClass(directPersonId)" />{{ subtitle }}</span>
                    </span>
                </button>
                <div v-else-if="activeConversation?.team" class="head-team">
                    <TeamCrest :name="title" :crest="activeConversation.team.crest" :logo="activeConversation.team.logo" :region="activeConversation.team.region" :size="30" />
                    <span class="head-text">
                        <strong>{{ title }}</strong>
                        <span>{{ subtitle }}</span>
                    </span>
                </div>
                <div v-else-if="activeConversation && isAikuDesk(activeConversation)" class="head-team">
                    <PersonAvatar :name="title" :url="activeConversation.image?.original ?? null" :colour-id="0" :size="30" :radius="999" />
                    <span class="head-text">
                        <strong>{{ title }}</strong>
                        <span>{{ subtitle }}</span>
                    </span>
                </div>
                <div v-else class="head-text">
                    <strong>{{ title }}</strong>
                    <span>{{ subtitle }}</span>
                </div>
                <button type="button" class="icon-button" :class="{ starred: isStarred(verba.active) }" :title="isStarred(verba.active) ? t('Remove from Starred') : t('Add to Starred')" :aria-label="isStarred(verba.active) ? t('Remove from Starred') : t('Add to Starred')" @click="toggleStar(verba.active)">
                    <Icon :icon="isStarred(verba.active) ? faStarSolid : faStarRegular" />
                </button>
                <template v-if="activeConversation">
                    <template v-if="!activeConversation.context_type">
                        <button ref="callMenuButton" type="button" class="call-button" :class="{ open: isCallMenuOpen }" :disabled="!!callBlockedReason" :title="callBlockedReason ?? t('Start a call')" :aria-label="t('Start a call')" aria-haspopup="menu" :aria-expanded="isCallMenuOpen" @click="isCallMenuOpen = true"><Icon :icon="faPhone" /><Icon :icon="faChevronDown" class="chevron" /></button>
                    </template>
                    <button type="button" class="icon-button" :title="t('Search in this chat (Ctrl+F)')" :aria-label="t('Search in this chat')" @click="searchInChat(verba.active)"><Icon :icon="faSearch" /></button>
                    <button type="button" class="icon-button" :title="activeConversation.is_muted ? t('Unmute') : t('Mute')" :aria-label="activeConversation.is_muted ? t('Unmute') : t('Mute')" @click="toggleMute(activeConversation)">
                        <Icon :icon="activeConversation.is_muted ? faBellSlash : faBell" />
                    </button>
                    <button v-if="activeConversation.context_url" type="button" class="icon-button" :title="t('Open the record in aiku')" :aria-label="t('Open the record in aiku')" @click="openUrl(activeConversation.context_url!)"><Icon :icon="faExternalLink" /></button>
                </template>
                <template v-if="verba.active.kind === 'slack'">
                    <button v-if="slackCallUserIds.length" type="button" class="icon-button" :disabled="!!callBlockedReason" :title="callBlockedReason ?? t('Start a call')" :aria-label="t('Start a call')" @click="callSlackDirect()"><Icon :icon="faPhone" /></button>
                    <button type="button" class="icon-button" :title="t('Search in this V·Desk (Ctrl+F)')" :aria-label="t('Search in this V·Desk')" @click="searchInChat(verba.active)"><Icon :icon="faSearch" /></button>
                    <button type="button" class="icon-button" :title="t('Pinned (:count)', { count: slackHeader?.pinned_count ?? 0 })" :aria-label="t('Pinned messages')" @click="slackPanel = { mode: 'pins' }"><Icon :icon="faThumbtack" /></button>
                    <button type="button" class="icon-button" :title="t('Add a bookmark')" :aria-label="t('Add a bookmark')" @click="prompt = 'bookmark'"><Icon :icon="faBookmark" /></button>
                    <button v-if="hasDeskMenu" ref="deskMenuButton" type="button" class="icon-button" :title="t('V·Desk options')" :aria-label="t('V·Desk options')" @click="isDeskMenuOpen = true"><Icon :icon="faEllipsisH" /></button>
                </template>
            </header>
            <nav v-if="slackHeader?.bookmarks?.length" class="bookmarks" :aria-label="t('Bookmarks')">
                <button v-for="bookmark in slackHeader.bookmarks" :key="bookmark.id" type="button" class="bookmark" :title="bookmark.url ?? undefined" @click="bookmark.url && openUrl(bookmark.url)" @contextmenu.prevent="removeBookmark(bookmark.id)">
                    <Icon :icon="faBookmark" /> {{ bookmark.title }}
                </button>
            </nav>
            <nav v-if="chatPlace" class="chat-tabs" :aria-label="t('Chat sections')">
                <button v-for="tab in chatTabs" :key="tab.id" type="button" :class="{ active: chatView === tab.id }" @click="chatView = tab.id">
                    <Icon :icon="chatView === tab.id ? tab.activeIcon : tab.icon" /> {{ t(tab.label) }}
                </button>
            </nav>

            <Transition name="tab-fade">
                <ChatFilesView v-if="chatPlace && chatView === 'files'" :place="chatPlace" @open-messages="chatView = 'messages'" />
                <ChatStatsView v-else-if="chatPlace && chatView === 'stats'" :place="chatPlace" />
                <AikuDeskPeopleView v-else-if="chatView === 'people' && activeConversation && isAikuDesk(activeConversation)" :conversation="activeConversation" @person="(userId) => (personId = userId)" />
                <ChatPeopleView v-else-if="chatView === 'people' && activeConversation" :participants="activeConversation.participants" :can-leave="canLeave(activeConversation)" @person="(userId) => (personId = userId)" @leave="prompt = 'leave-chat'" />
                <DeskPeopleView v-else-if="chatView === 'people' && verba.active?.kind === 'slack'" :channel-id="verba.active.id" @person="(userId) => (personId = userId)" />
                <div v-else-if="chatView === 'team' && activeConversation" class="team-view"><TeamRoomPanel :ulid="activeConversation.ulid" :name="title" :team="activeConversation.team" /></div>
            </Transition>

            <p v-if="chatView === 'messages' && verba.savedOnly[activeStoreKey]" class="saved-banner" role="status">{{ t("Offline. Showing saved messages; new ones appear when Verba reconnects.") }}</p>
            <div v-show="chatView === 'messages'" ref="scroller" class="messages" :style="wallpaperStyle" @scroll.passive="onScroll">
                <p v-if="isLoadingOlder" class="notice">{{ t("Loading older messages…") }}</p>
                <div v-if="activeFailure && !isActiveLoading && !rows.length && verba.active?.kind === 'verba'" class="empty-chat">
                    <strong>{{ t("This chat could not load") }}</strong>
                    <span>{{ activeFailure }}</span>
                    <button type="button" class="button retry-chat" @click="retryChat((verba.active as { ulid: string }).ulid)">{{ t("Try again") }}</button>
                </div>
                <div v-else-if="isActiveUnreachable && !rows.length" class="empty-chat">
                    <strong>{{ t("You are offline") }}</strong>
                    <span>{{ t("This chat is not saved on this computer yet. It opens when Verba reconnects.") }}</span>
                </div>
                <div v-else-if="isActiveLoading && !rows.length" class="message-skeletons" :aria-label="t('Loading messages')">
                    <div v-for="index in 7" :key="index" class="message-skeleton">
                        <span class="skeleton" style="width: 36px; height: 36px; border-radius: 8px; flex: none" />
                        <span class="skeleton-lines">
                            <span class="skeleton" :style="{ width: `${90 + (index * 23) % 70}px`, height: '11px' }" />
                            <span class="skeleton" :style="{ width: `${35 + (index * 29) % 55}%`, height: '11px' }" />
                            <span v-if="index % 3 === 0" class="skeleton" :style="{ width: `${25 + (index * 17) % 30}%`, height: '11px' }" />
                        </span>
                    </div>
                </div>
                <div v-else-if="!rows.length" class="empty-chat">
                    <strong>{{ t("No messages yet") }}</strong>
                    <span>{{ t("Say hello to :name.", { name: title }) }}</span>
                </div>
                <section v-for="group in dayGroups" :key="group.key" class="day-group">
                    <div v-if="group.day" class="day">{{ group.day }}</div>
                    <template v-for="(row, rowIndex) in group.rows" :key="row.key">
                        <MessageItem
                            v-if="row.verbaMessage"
                            :message="row.verbaMessage"
                            :is-bubbles="isBubbles"
                            :own-on-right="ownOnRight"
                            :is-continuation="row.isContinuation"
                            :is-last-in-group="!group.rows[rowIndex + 1]?.isContinuation"
                            @person="(userId) => (personId = userId)"
                            @reply="(message) => { verba.replyTo = message; composer?.focus() }"
                            @forward="(message) => (forwarding = message)"
                            @record="(kind, message) => (recording = { kind, source: 'verba', messageId: message.id })"
                            @remind="(message, when) => onRemind({ kind: 'verba', messageId: message.id }, when)"
                            @edit="(message) => (messageDialog = { mode: 'edit', message })"
                            @remove="(message) => (messageDialog = { mode: 'remove', message })"
                        />
                        <SlackMessageItem
                            v-else-if="row.slackMessage && slackChannelId"
                            :message="row.slackMessage"
                            :channel-id="slackChannelId"
                            :is-bubbles="isBubbles"
                            :own-on-right="ownOnRight"
                            @thread="(message) => (slackPanel = { mode: 'thread', ts: message.thread_ts || message.ts })"
                            @edit="(message) => (slackDialog = { mode: 'edit', message })"
                            @remove="(message) => (slackDialog = { mode: 'remove', message })"
                            @forward="(message) => (forwardingSlack = { channelId: slackChannelId!, ts: message.ts })"
                            @versions="(message) => (slackDialog = { mode: 'versions', message })"
                            @record="(kind, message) => (recording = { kind, source: 'slack', messageId: message.id })"
                            @remind="(message, when) => onRemind({ kind: 'slack', channelId: slackChannelId!, ts: message.ts }, when)"
                            @person="(userId) => (personId = userId)"
                        />
                        <p v-else-if="row.memberLine" class="member-line">{{ row.memberLine }}</p>
                    </template>
                </section>
            </div>

            <template v-if="chatView === 'messages'">
                <div class="above-composer">
                    <p class="typing" :class="{ visible: typists.length }" aria-live="polite">
                        <span class="dots">•••</span> {{ typists.length === 1 ? t(":name is typing…", { name: typists[0] }) : t(":names are typing…", { names: typists.join(", ") }) }}
                    </p>
                    <Transition name="fetching" mode="out-in">
                        <p v-if="isLoadingSlowly" key="slow" class="fetching-newer" role="status"><span class="fetching-dot" />{{ t("The connection is slow. Still loading this chat…") }}</p>
                        <p v-else-if="isFetchingNewer" key="newer" class="fetching-newer" role="status"><span class="fetching-dot" />{{ t("Fetching new messages…") }}</p>
                    </Transition>
                </div>
                <p v-if="outsideHoursNotice" class="outside-hours"><Icon :icon="faClock" /> {{ t("It is :time for :name. Outside their working hours, so they may answer later.", { time: outsideHoursNotice.time, name: outsideHoursNotice.name }) }}</p>
                <p v-if="sendsToSlack && !writeBlockedReason" class="slack-note">{{ t("Messages you send here go to Slack.") }}</p>
                <p v-if="joinNotice" class="join-notice" :class="{ closed: joinNotice.isClosed }" role="status">
                    <Icon :icon="faLock" />
                    <span>{{ joinNotice.text }}</span>
                    <button v-if="verba.settings?.join?.web_url" type="button" class="button" @click="openUrl(verba.settings!.join!.web_url!)">{{ t("Connect in aiku") }}</button>
                </p>
                <Composer v-if="!joinNotice?.isClosed" ref="composer" :placeholder="t('Message :name', { name: title })" :write-blocked-reason="writeBlockedReason" />
            </template>
            <p v-if="toast" class="toast" role="status">{{ toast }}</p>
            <div v-if="isDragging" class="drop-zone">{{ t("Drop to attach") }}</div>
        </main>
        <SlackSidePanel
            v-if="slackPanel && slackChannelId"
            :channel-id="slackChannelId"
            :mode="slackPanel.mode"
            :thread-ts="slackPanel.ts"
            :focus-reply="slackPanel.focusReply"
            :write-blocked-reason="writeBlockedReason"
            @dragover="stopDragging"
            @close="slackPanel = null"
            @person="(userId) => (personId = userId)"
            @edit="(message) => (slackDialog = { mode: 'edit', message })"
            @remove="(message) => (slackDialog = { mode: 'remove', message })"
            @forward="(message) => (forwardingSlack = { channelId: slackChannelId!, ts: message.ts })"
            @versions="(message) => (slackDialog = { mode: 'versions', message })"
            @record="(kind, message) => (recording = { kind, source: 'slack', messageId: message.id })"
            @remind="(message, when) => onRemind({ kind: 'slack', channelId: slackChannelId!, ts: message.ts }, when)"
            @jump="jumpInDesk"
        />
        <MessageEditDialogs v-if="messageDialog" :mode="messageDialog.mode" :message="messageDialog.message" @close="messageDialog = null" />
        <SlackEditDialogs v-if="slackDialog && slackChannelId" :mode="slackDialog.mode" :channel-id="slackChannelId" :message="slackDialog.message" @close="slackDialog = null" />
        <FloatingLayer v-if="isCallMenuOpen" :anchor="callMenuButton" @close="isCallMenuOpen = false">
            <div class="menu call-menu" role="menu">
                <button type="button" role="menuitem" @click="chooseCall('voice')"><Icon :icon="faPhone" /> {{ t("Voice call") }}</button>
                <button type="button" role="menuitem" @click="chooseCall('video')"><Icon :icon="faVideo" /> {{ t("Video call") }}</button>
                <button type="button" role="menuitem" @click="chooseCall('screen')"><Icon :icon="faDesktop" /> {{ t("Call and share your screen") }}</button>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="isDeskMenuOpen" :anchor="deskMenuButton" @close="isDeskMenuOpen = false">
            <div class="menu">
                <button v-if="deskMenu.addPeople" type="button" @click="isDeskMenuOpen = false; isAddingPeople = true"><Icon :icon="faUserPlus" /> {{ t("Add people") }}</button>
                <button v-if="deskMenu.changeTopic" type="button" @click="isDeskMenuOpen = false; prompt = 'purpose'"><Icon :icon="faPencil" /> {{ t("Change description") }}</button>
                <button v-if="deskMenu.changeTopic" type="button" @click="isDeskMenuOpen = false; prompt = 'topic'"><Icon :icon="faPencil" /> {{ t("Change topic") }}</button>
                <button v-if="deskMenu.rename" type="button" @click="isDeskMenuOpen = false; prompt = 'rename'"><Icon :icon="faPencil" /> {{ t("Rename") }}</button>
                <hr v-if="(deskMenu.addPeople || deskMenu.changeTopic || deskMenu.rename) && (deskMenu.leave || deskMenu.archive)">
                <button v-if="deskMenu.leave" type="button" @click="isDeskMenuOpen = false; prompt = 'leave'"><Icon :icon="faSignOut" /> {{ t("Leave") }}</button>
                <button v-if="deskMenu.archive" type="button" class="danger-item" @click="isDeskMenuOpen = false; prompt = 'archive'"><Icon :icon="faArchive" /> {{ t("Archive") }}</button>
            </div>
        </FloatingLayer>
        <PromptDialog v-if="prompt === 'bookmark'" :title="t('Add a bookmark')" :action-label="t('Add')" :fields="[{ key: 'title', label: t('Title'), required: true }, { key: 'link', label: t('Link'), placeholder: 'https://', required: true }]" @close="prompt = null" @submit="addBookmark" />
        <PromptDialog v-if="prompt === 'topic'" :title="t('Change topic')" :action-label="t('Save')" :fields="[{ key: 'value', label: t('Topic'), value: slackHeader?.topic ?? '' }]" @close="prompt = null" @submit="(values) => deskAction('topic', values.value)" />
        <PromptDialog v-if="prompt === 'purpose'" :title="t('Change description')" :action-label="t('Save')" :fields="[{ key: 'value', label: t('Description'), value: slackHeader?.purpose ?? '' }]" @close="prompt = null" @submit="(values) => deskAction('purpose', values.value)" />
        <AddDeskPeopleDialog v-if="isAddingPeople && slackChannelId" :channel-id="slackChannelId" :channel-name="slackHeader?.name ?? ''" :people="slackHeader?.write?.people ?? []" @close="isAddingPeople = false" @done="deskPeopleAdded" />
        <PromptDialog v-if="prompt === 'rename'" :title="t('Rename this V·Desk')" :action-label="t('Rename')" :fields="[{ key: 'value', label: t('Name'), value: slackHeader?.name ?? '', required: true }]" @close="prompt = null" @submit="(values) => deskAction('rename', values.value)" />
        <PromptDialog v-if="prompt === 'leave' && slackGroup" danger :title="t('Leave :name?', { name: title })" :action-label="t('Leave')" :fields="[]" :note="t('You stop getting its messages in Verba, but you stay in it in Slack. To come back, write in it from Slack.')" @close="prompt = null" @submit="leaveSlackGroupHere" />
        <PromptDialog v-else-if="prompt === 'leave'" danger :title="t('Leave :name?', { name: title })" :action-label="t('Leave')" :fields="[]" :note="t('You leave it in Slack too.')" @close="prompt = null" @submit="deskAction('leave')" />
        <PromptDialog v-if="prompt === 'leave-chat' && activeConversation" danger :title="t('Leave :name?', { name: title })" :action-label="t('Leave')" :fields="[]" :note="leaveNoteOf(activeConversation)" @close="prompt = null" @submit="leaveChatHere" />
        <PromptDialog v-if="prompt === 'archive'" :title="t('Archive this V·Desk?')" :action-label="t('Archive')" danger :fields="[]" :note="t('It is archived in Slack for everyone. Its messages stay readable.')" @close="prompt = null" @submit="deskAction('archive')" />

        <PersonCardDialog v-if="personId" :user-id="personId" @close="personId = null" />
        <ForwardDialog v-if="forwardingSlack" :slack="forwardingSlack" @close="forwardingSlack = null" @done="(name) => { forwardingSlack = null; showToast(t('Forwarded to :name.', { name })) }" />
        <ForwardDialog v-if="forwarding" :message="forwarding" @close="forwarding = null" @done="(name) => { forwarding = null; showToast(t('Forwarded to :name.', { name })) }" />
        <RecordDialog v-if="recording" :kind="recording.kind" :source="recording.source" :message-id="recording.messageId" @close="recording = null" @done="(reference) => { recording = null; showToast(t('Done: :reference.', { reference })) }" />
        <TimeDialog v-if="remindingAt" :title="t('Remind me at')" :action-label="t('Set reminder')" @choose="(date) => remindAt(remindingAt!, date)" @close="remindingAt = null" />
    </div>
</template>

<style scoped>
.join-notice {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 24px 10px;
    padding: 10px 12px;
    border: 1px solid #f3d29a;
    border-radius: 8px;
    background: color-mix(in srgb, #f2a705 12%, var(--surface));
    font-size: 13px;
}

.join-notice span {
    flex: 1;
}

.slack-note {
    margin: 0;
    padding: 0 24px 4px;
    font-size: 12px;
    color: var(--chat-muted);
}

.chat-area {
    flex: 1;
    min-width: 0;
    display: flex;
}

.chat {
    position: relative;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    background: var(--surface);
}

.chat.empty {
    align-items: center;
    justify-content: center;
    color: var(--chat-muted);
}

.empty-logo {
    font-size: 64px;
}

.chat.empty.offline {
    gap: 10px;
    padding: 24px;
    text-align: center;
}

.offline-icon {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: color-mix(in srgb, #e0a800 16%, transparent);
    color: #c58f00;
    font-size: 24px;
}

.chat.empty.offline strong {
    color: var(--chat-text);
    font-size: 18px;
}

.chat.empty.offline p {
    max-width: 380px;
    margin: 0;
    line-height: 1.5;
}

.chat.empty.offline .button {
    margin-top: 6px;
}

.chat-head {
    height: 56px;
    flex: none;
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 0 12px 0 20px;
}

.head-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.head-text strong {
    font-size: 16px;
    font-weight: 900;
    letter-spacing: -0.01em;
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.head-text span {
    font-size: 12px;
    color: var(--chat-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.chat-tabs {
    display: flex;
    gap: 2px;
    padding: 0 16px;
    border-bottom: 1px solid var(--chat-line);
    flex: none;
    overflow-x: auto;
}

.chat-tabs button {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    padding: 8px 10px;
    font-size: 13px;
    color: var(--chat-muted);
    white-space: nowrap;
}

.chat-tabs button:hover {
    color: var(--chat-text);
}

.chat-tabs button.active {
    color: var(--chat-text);
    font-weight: 700;
    border-bottom-color: var(--desk-accent);
}

.head-team {
    flex: 1;
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.team-view {
    flex: 1;
    min-height: 0;
    overflow: auto;
    padding: 16px 24px 24px;
    max-width: 760px;
}

.head-person {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    border: 0;
    background: transparent;
    padding: 4px 6px;
    margin-left: -6px;
    border-radius: 8px;
    text-align: left;
}

.head-person:hover {
    background: var(--surface-soft);
}

.presence-dot {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #c9c7d1;
    margin-right: 6px;
}

.presence-dot.online {
    background: #2bac76;
}

.presence-dot.quiet {
    background: #e01e5a;
}

.outside-hours {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0 24px 6px;
    padding: 0 2px;
    font-size: 12px;
    color: var(--chat-muted);
    animation: fade-up 0.2s var(--ease-out);
}

.outside-hours .verba-icon {
    color: #c58a1b;
}

.outside-hours strong {
    color: var(--chat-text);
}

.bookmarks {
    display: flex;
    gap: 6px;
    padding: 6px 20px;
    border-bottom: 1px solid var(--chat-line);
    overflow-x: auto;
}

.bookmark {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    border: 1px solid var(--chat-line-strong);
    background: var(--surface);
    border-radius: 6px;
    padding: 2px 10px;
    font-size: 13px;
    white-space: nowrap;
}

.danger-item {
    color: #b4233f;
}

.call-button {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    height: 32px;
    padding: 0 6px 0 7px;
    border: 0;
    border-radius: var(--radius);
    background: transparent;
    color: var(--chat-muted);
    transition: background 0.12s, color 0.12s;
}

.call-button .chevron {
    width: 9px !important;
    height: 9px !important;
    transition: transform 0.18s var(--ease-out);
}

.call-button.open .chevron {
    transform: rotate(180deg);
}

.call-button:hover:not(:disabled),
.call-button.open {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.call-button:disabled {
    opacity: 0.4;
    cursor: default;
}

.icon-button .verba-icon,
.call-button .verba-icon:not(.chevron) {
    width: 20px;
    height: 17px;
    vertical-align: 0;
}

.icon-button.starred .verba-icon {
    filter: drop-shadow(0 1px 1px rgba(242, 183, 5, 0.25));
}

.call-menu {
    min-width: 240px;
}

.icon-button.starred {
    color: #f2b705;
}

.messages {
    flex: 1;
    overflow: auto;
    overflow-x: hidden;
    padding: 16px 24px 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.message-skeletons {
    display: flex;
    flex-direction: column;
    gap: 18px;
    padding-top: 8px;
}

.message-skeleton {
    display: flex;
    gap: 12px;
}

.skeleton-lines {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding-top: 3px;
}

.retry-chat {
    margin-top: 10px;
}

.empty-chat {
    margin: auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    color: var(--chat-muted);
}

.empty-chat strong {
    color: var(--chat-text);
    font-size: 16px;
}

.notice {
    align-self: center;
    color: var(--chat-muted);
    font-size: 13px;
}

.member-line {
    align-self: center;
    max-width: 80%;
    margin: 4px auto;
    text-align: center;
    color: var(--chat-muted);
    font-size: 12.5px;
}

.view-enter {
    animation: fade-up 0.2s var(--ease-out);
}

.tab-fade-enter-active {
    animation: fade-up 0.2s var(--ease-out);
}

.tab-fade-leave-active {
    display: none;
}

.day-group {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.day-group:first-of-type {
    margin-top: auto;
}

.day-group:has(> .day)::before {
    content: "";
    position: absolute;
    top: 16px;
    left: 0;
    right: 0;
    height: 1px;
    background: var(--chat-line);
}

.day {
    position: sticky;
    top: 4px;
    z-index: 2;
    align-self: center;
    margin: 6px 0 2px;
    font-size: 11.5px;
    font-weight: 700;
    line-height: 16px;
    color: var(--chat-text);
    border: 1px solid var(--chat-line);
    border-radius: 999px;
    padding: 2px 11px;
    background: var(--surface);
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.04);
}

.above-composer {
    position: relative;
}

.fetching-newer {
    position: absolute;
    right: 24px;
    bottom: 6px;
    margin: 0;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 4px 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    font-size: 12px;
    color: var(--chat-muted);
    pointer-events: none;
}

.fetching-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 2px solid var(--chat-line-strong);
    border-top-color: var(--desk-accent);
    animation: fetching-spin 0.8s linear infinite;
}

@keyframes fetching-spin {
    to {
        transform: rotate(360deg);
    }
}

.fetching-enter-active,
.fetching-leave-active {
    transition: opacity 0.2s, transform 0.2s;
}

.fetching-enter-from,
.fetching-leave-to {
    opacity: 0;
    transform: translateY(4px);
}

.typing {
    margin: 0;
    padding: 0 24px 4px;
    font-size: 12px;
    color: var(--chat-muted);
    min-height: 18px;
    visibility: hidden;
}

.typing.visible {
    visibility: visible;
}

.dots {
    letter-spacing: 2px;
    font-weight: 900;
}

.toast {
    position: absolute;
    left: 50%;
    bottom: 120px;
    transform: translateX(-50%);
    background: #1d1c1d;
    color: #ffffff;
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 13px;
    margin: 0;
    z-index: 20;
}

.drop-zone {
    position: absolute;
    inset: 8px;
    border: 2px dashed var(--desk-accent);
    border-radius: 12px;
    background: rgba(124, 92, 255, 0.08);
    display: grid;
    place-items: center;
    font-weight: 900;
    color: var(--desk-accent);
    pointer-events: none;
}
.saved-banner {
    flex: none;
    margin: 0;
    padding: 6px 20px;
    border-bottom: 1px solid color-mix(in srgb, #e8a33d 40%, transparent);
    background: color-mix(in srgb, #e8a33d 14%, var(--surface));
    color: var(--chat-text);
    font-size: 13px;
}
</style>
