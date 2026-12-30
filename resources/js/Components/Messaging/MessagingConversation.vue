<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 22 Aug 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import EmojiGlyph from "@/Components/Messaging/EmojiGlyph.vue"
import { customEmojiUrl, loadCustomEmoji } from "@/Composables/useCustomEmoji"
import StaffOutsideHoursNotice from "@/Components/Messaging/StaffOutsideHoursNotice.vue"
import VerbaJoinCard from "@/Components/Messaging/VerbaJoinCard.vue"
import { OPS_CONTEXTS, opsNotNow, recordVerbaJoin, useVerbaOpsJoin, type VerbaSlackJoin } from "@/Composables/useVerbaJoin"
import VerbaConnectTicketButton from "@/Components/Messaging/VerbaConnectTicketButton.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import { useLayoutStore } from "@/Stores/layout"
import { presenceLabel, reachOf, statusOf } from "@/Composables/useStaffPresence"
import { computed, defineAsyncComponent, markRaw, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue"
import { usePage, router, Link } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { formatDistanceToNow, isToday, isYesterday } from "date-fns"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faChevronDown, faPaperPlane, faChevronLeft, faQuoteLeft, faPaperclip, faSmile, faExpandAlt, faCheck, faCheckDouble, faExclamationCircle, faComments, faCheckCircle, faCircle, faSpinner, faBan, faEye, faEyeSlash, faChevronRight, faLink, faExternalLink, faInfoCircle, faPencil, faShare, faSirenOn } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import Image from "@/Common/Components/Image.vue"
import MessageAssistantStatus from "@/Components/Messaging/MessageAssistantStatus.vue"
import MessageAlertCard from "@/Components/Messaging/MessageAlertCard.vue"
import MessageRecordChips from "@/Components/Messaging/Records/MessageRecordChips.vue"
import MessageRecordCards from "@/Components/Messaging/Records/MessageRecordCards.vue"
import MessageRecordDialogs from "@/Components/Messaging/Records/MessageRecordDialogs.vue"
import { linkReferences } from "@/Components/Messaging/Records/messageRecords"
import FilesAndLinksPanel, { type SharedItem } from "@/Components/Messaging/FilesAndLinksPanel.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import SlackAttachButton from "@/Components/Messaging/Slack/SlackAttachButton.vue"
import InviteToDeskButton from "@/Components/Messaging/InviteToDeskButton.vue"
import DeskHistoryPanel from "@/Components/Messaging/DeskHistoryPanel.vue"
import StaffPinsButton from "@/Components/Messaging/StaffPinsButton.vue"
import { CHUNKED_VIDEO_EXTENSIONS, callEntryText as callEntryTextFor, memberEventText, deliveredAtOf, tickStateOf, useStaffMessaging, type StaffConversation, type StaffConversationTask, type StaffMessage, type StaffParticipant } from "@/Stores/staff-messaging"
import { useFormatTime } from "@/Composables/useFormatTime"
import { renderStaffMarkdown } from "@/Components/Messaging/staffMarkdown"
import { useStaffTaskMembers } from "@/Composables/useStaffTaskMembers"
import { useLiveStaffTasks } from "@/Composables/useLiveStaffTasks"
import axios from "axios"
import { notify } from "@kyvg/vue3-notification"
import Drawer from "@/Components/Utils/Drawer.vue"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import StaffTaskSubtaskProgress from "@/Components/Tasks/StaffTaskSubtaskProgress.vue"
import StaffTaskChatMembers from "@/Components/Tasks/StaffTaskChatMembers.vue"
import { canShareScreen, pickScreen, useStaffCalls } from "@/Stores/staff-calls"
import StaffMessageTicks from "@/Components/Messaging/StaffMessageTicks.vue"
import DeskMessageEditor, { type DeskPerson } from "@/Components/Messaging/DeskMessageEditor.vue"
import DeskMessageToolbar, { type DeskToolbarMenuItem } from "@/Components/Messaging/DeskMessageToolbar.vue"
import { STAFF_MESSAGE_COUNT_SHOWN_FROM, STAFF_MESSAGE_MAX_CHARACTERS, staffMessageCharacters } from "@/Components/Messaging/staffMessageLimit"
import { useLocaleStore } from "@/Stores/locale"
import { faLifeRing, faRedo, faTasks, faCommentDots, faFolder, faBell, faBellSlash, faHistory } from "@fal"
import StaffTeamCrest from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import { faCompressAlt, faEnvelope, faPhone, faPhoneSlash, faVideo, faDesktop, faEllipsisH } from "@fal"
import StaffHelpGrantButton from "@/Components/Messaging/Help/StaffHelpGrantButton.vue"
import ChatWallpaperButton from "@/Components/Messaging/ChatWallpaperButton.vue"
import ChatStatsButton from "@/Components/Messaging/ChatStatsButton.vue"
import { useElementSize } from "@vueuse/core"
import ChatHeaderMenu, { type ChatHeaderMenuItem } from "@/Components/Messaging/ChatHeaderMenu.vue"
import ChatSearchButton from "@/Components/Messaging/ChatSearchButton.vue"
import ConversationSearch from "@/Components/Messaging/ConversationSearch.vue"
import ChatInfoDrawer from "@/Components/Messaging/ChatInfoDrawer.vue"
import { useIsVerbaPhone } from "@/Composables/useVerbaPhone"
import SendLaterButton from "@/Components/Messaging/SendLaterButton.vue"
import ScheduledMessagesDialog from "@/Components/Messaging/ScheduledMessagesDialog.vue"
import ScheduleTimeDialog from "@/Components/Messaging/ScheduleTimeDialog.vue"
import { errorOf, inAnHour, tomorrowAtNine, useScheduledMessages, useUserTimezone, wallClockLabel } from "@/Components/Messaging/scheduledMessages"
import { hasWallpaper, useBubbles, useOwnOnRight, wallpaperStyle } from "@/Components/Messaging/chatWallpaper"
import VoiceMessage from "@/Components/Messaging/VoiceMessage.vue"
import VoiceRecorder from "@/Components/Messaging/VoiceRecorder.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SlackMessageRow, { type SlackStreamMessage } from "@/Components/Messaging/Slack/SlackMessageRow.vue"
import SlackMessageComposer, { type SlackSentMessage } from "@/Components/Messaging/Slack/SlackMessageComposer.vue"
import SlackMessageFiles from "@/Components/Messaging/Slack/SlackMessageFiles.vue"
import SlackNodes, { type SlackNode } from "@/Components/Messaging/Slack/SlackNodes.vue"
import { attachmentIconFor } from "@/Components/Tickets/TicketAttachmentPreview.vue"
import { formatBytes } from "@/Composables/useUploadLimits"
import { useTypeToFocus } from "@/Composables/useTypeToFocus"
import { nameFor, nameWithOriginal, nicknameOf, saveNickname } from "@/Composables/useStaffNicknames"
import LeaveChatDialog from "@/Components/Messaging/LeaveChatDialog.vue"
import ForwardMessageDialog from "@/Components/Messaging/ForwardMessageDialog.vue"
import PolishMessageButton from "@/Components/Chat/PolishMessageButton.vue"
import { useMessageKey } from "@/Components/Messaging/messageKeys"
import { loadDraft, saveDraft, loadChatDraft, saveChatDraft, unsentChatVoices, withoutSent, type UnsentChatVoice } from "@/Components/Messaging/deskDrafts"
import { quickReplyKind, textOfSlackNodes } from "@/Components/Messaging/quickReplySuggestions"
import SlackThreadPanel from "@/Components/Messaging/Slack/SlackThreadPanel.vue"
import { directChatHorizon, slackMessagesBetween, useDirectSlackMessages } from "@/Composables/useDirectSlackMessages"
import { useStickToBottom } from "@/Composables/useStickToBottom"
import { useStaffHandles } from "@/Composables/useStaffHandles"

library.add(faTimes, faChevronDown, faPaperPlane, faChevronLeft, faQuoteLeft, faPaperclip, faSmile, faExpandAlt, faCheck, faCheckDouble, faExclamationCircle, faComments, faCheckCircle, faCircle, faSpinner, faBan, faEye, faEyeSlash, faChevronRight, faLink, faExternalLink, faInfoCircle, faPencil, faShare, faSirenOn)

const GifPicker = defineAsyncComponent(() => import("./GifPicker.vue"))
const EmojiPicker = defineAsyncComponent(() => import("./EmojiPicker.vue"))

const props = defineProps<{
    conversation: StaffConversation
    fullScreen?: boolean
    embedded?: boolean
    desk?: boolean
}>()

const emit = defineEmits<{
    close: []
    minimise: []
    back: []
    openRoom: [atMembers: boolean]
    slackRead: [channelId: number, ts: string]
}>()

const store = useStaffMessaging()
const calls = useStaffCalls()
library.add(faCompressAlt, faEnvelope, faEllipsisH, faLifeRing, faRedo, faPhone, faPhoneSlash, faVideo, faDesktop, faTasks, faCommentDots, faFolder, faBell, faBellSlash, faHistory)

const isDesk = computed(() => !!props.desk)

const liveCall = computed(() => calls.liveCallIn(props.conversation.ulid))
const isInThisCall = computed(() => calls.active?.call.conversation_ulid === props.conversation.ulid)
const canStartCall = computed(() => !!props.conversation.can_call && !props.embedded && !calls.active && !calls.joining)
const callError = computed(() => calls.error?.conversationUlid === props.conversation.ulid ? calls.error.text : null)
const showScreenCallButton = canShareScreen()

const startScreenCall = () => {
    if (!canStartCall.value) return
    const ulid = props.conversation.ulid
    pickScreen().then((stream) => calls.start(ulid, "screen", stream)).catch(() => { })
}

const callEntryText = (call: NonNullable<StaffMessage["call"]>) => callEntryTextFor(call, myId.value)

const isDescriptionOpen = ref(false)

const isListedWorkChat = computed(() => !!props.conversation?.context_type && store.conversations.some((listed) => listed.ulid === props.conversation?.ulid))
const canToggleWatch = computed(() => !props.embedded && isListedWorkChat.value)
const listedConversation = computed(() => store.conversations.find((listed) => listed.ulid === props.conversation?.ulid))
const myId = computed(() => usePage().props?.auth?.user?.id)
const myLanguageId = computed(() => usePage().props?.auth?.user?.language_id ?? null)

const participants = computed<StaffParticipant[]>(() => props.conversation?.participants ?? [])

const loadedMessages = computed(() => store.messagesByUlid[props.conversation.ulid] ?? [])
const MESSAGES_PER_PAGE = 50
const hasOlder = ref(true)
const aikuHasOlder = computed(() => hasOlder.value && loadedMessages.value.length >= MESSAGES_PER_PAGE)
const showsSlack = computed(() => !props.embedded && (props.conversation.type === "dm" || !!props.conversation.slack_attached) && !props.conversation.context_type && !props.conversation.my_left_at)
const slack = useDirectSlackMessages(() => (showsSlack.value ? props.conversation.ulid : null), () => myId.value, (channelId, ts) => {
    emit("slackRead", channelId, ts)
    store.loadSlackDirects()
})
let threadsReadIn: string | null = null
const markSlackRead = () => {
    const slackChannelId = slack.channel.value?.id
    if (store.isKeptUnread("dm-" + props.conversation.ulid) || (slackChannelId && store.isKeptUnread("slack-" + slackChannelId))) return
    const isForThreadsToo = !!props.conversation.slack_attached && threadsReadIn !== props.conversation.ulid && !!slackChannelId && !!slack.newestTs.value
    if (isForThreadsToo) threadsReadIn = props.conversation.ulid
    return slack.markRead(isForThreadsToo)
}
const horizon = computed(() => directChatHorizon(
    loadedMessages.value,
    !!slack.messages.value.length && aikuHasOlder.value,
    slack.messages.value,
    slack.hasOlder.value,
))
const alertNoteIds = computed(() => new Set(loadedMessages.value.map((message) => message.alert?.resolution_message_id).filter((id): id is number => !!id)))
const messages = computed(() => (slack.messages.value.length
    ? loadedMessages.value.filter((message) => message.client_status || Date.parse(message.created_at) >= horizon.value)
    : loadedMessages.value).filter((message) => !message.is_alert_note && !alertNoteIds.value.has(message.id)))
const memberGroups = computed(() => {
    const list = messages.value
    const groups: { key: string; text: string }[][] = Array.from({ length: list.length + 1 }, () => [])
    const from = hasOlder.value && list.length ? Date.parse(list[0].created_at) : 0
    let index = 0
    for (const event of props.conversation.member_events ?? []) {
        const at = Date.parse(event.at)
        if (at < from) continue
        while (index < list.length && Date.parse(list[index].created_at) <= at) index++
        groups[index].push({ key: `${event.kind}-${event.user_id}-${event.at}`, text: memberEventText(event, (userId, name) => (userId ? nameFor(userId, name ?? "") : name ?? ctrans("Someone"))) })
    }
    return groups
})
const isDeskWithHistory = computed(() => props.conversation.type === "group" && !!props.conversation.name && !props.conversation.team && !props.conversation.context_type && !props.conversation.is_alerts_feed)
const canLeave = computed(() => !!props.conversation.can_leave && !props.conversation.my_left_at)
const isLeaveOpen = ref(false)
const slackGroups = computed(() => slackMessagesBetween(messages.value, slack.messages.value.filter((message) => Date.parse(message.sent_at) >= horizon.value)))
const isMini = computed(() => showsSlack.value && !isDesk.value)
const openSlackThreadTs = ref<string | null>(null)
watch(() => props.conversation.ulid, () => {
    hasOlder.value = true
    openSlackThreadTs.value = null
})

const isGroupChat = computed(() => props.conversation.type === "group")

const isLoadFailed = computed(() => !!store.failedMessages[props.conversation.ulid] && !store.loadingMessages[props.conversation.ulid] && store.messagesByUlid[props.conversation.ulid] === undefined)
const isKnownEmpty = computed(() => !props.conversation.last_message_at)
const retryLoading = () => store.loadMessages(props.conversation.ulid).catch(() => undefined)
const joinLayout = useLayoutStore()
const dmJoin = computed(() => {
    if (props.conversation.type !== "dm") return null
    if ((usePage().props.aiku_dock as { ulid: string } | null)?.ulid === props.conversation.ulid) return null
    return (joinLayout.user as { verba_dm_join?: VerbaSlackJoin | null } | undefined)?.verba_dm_join ?? null
})
const isDmJoinOpen = ref(false)
const { opsJoin, opsClosed, opsAskToday } = useVerbaOpsJoin()
const isWorkChat = computed(() => OPS_CONTEXTS.includes(props.conversation.context_type ?? ""))
const opsClosedHere = computed(() => isWorkChat.value && opsClosed.value && !!opsJoin.value)
const opsAskHere = computed(() => isWorkChat.value && opsAskToday.value)
const isRehearsalSkipped = ref(false)
const opsRehearsalHere = computed(() => isWorkChat.value && !!opsJoin.value?.rehearsal && !opsClosed.value && !isRehearsalSkipped.value)
const opsLockedHere = computed(() => opsClosedHere.value || opsRehearsalHere.value)
const opsDeadlineLabel = computed(() => {
    const deadline = opsJoin.value?.deadline
    if (!deadline) return ""
    const zone = new Intl.DateTimeFormat(undefined, { timeZoneName: "long" }).formatToParts(new Date(deadline)).find((part) => part.type === "timeZoneName")?.value
    return useFormatTime(deadline, { formatTime: "EEEE d MMMM, HH:mm" }) + (zone ? ` (${zone})` : "")
})
const opsNoticeHere = computed(() => isWorkChat.value && !!opsJoin.value && !opsClosed.value && !opsRehearsalHere.value)
watch(opsLockedHere, (shown) => shown && recordVerbaJoin("ops_panel_shown"), { immediate: true })
watch(opsNoticeHere, (shown) => shown && recordVerbaJoin("ops_bar_shown"), { immediate: true })
const skipRehearsal = () => {
    isRehearsalSkipped.value = true
    recordVerbaJoin("ops_not_now")
}
const opsNoticeText = computed(() => opsJoin.value?.deadline
    ? ctrans("From :date, connect your Slack to Verba to write in V·Ops chats.", { date: opsDeadlineLabel.value })
    : ctrans("Soon you will need to connect your Slack to Verba to write in V·Ops chats."))
const isOpsJoinOpen = ref(false)
const hasAskedOps = ref(false)
const askOpsJoin = () => {
    if (!opsAskHere.value || hasAskedOps.value) return false
    hasAskedOps.value = true
    isOpsJoinOpen.value = true
    return true
}
const notNowOps = () => {
    opsNotNow()
    isOpsJoinOpen.value = false
}
const isShowingCachedMessages = computed(() => !!store.showingCachedMessages[props.conversation.ulid])
const isLoadingFirstMessages = computed(() => !isLoadFailed.value && !isKnownEmpty.value && !messages.value.length && store.messagesByUlid[props.conversation.ulid] === undefined)
const hasNoMessages = computed(() => !messages.value.length && !slack.messages.value.length && (!showsSlack.value || slack.isLoaded.value) && !isLoadingFirstMessages.value && !isLoadFailed.value)
const RUN_GAP_MS = 5 * 60 * 1000

const isSameRun = (previous: StaffMessage | undefined, message: StaffMessage | undefined) =>
    !!previous && !!message && (previous.author_key ?? previous.user_id) === (message.author_key ?? message.user_id)
    && new Date(message.created_at).getTime() - new Date(previous.created_at).getTime() < RUN_GAP_MS
    && new Date(message.created_at).toDateString() === new Date(previous.created_at).toDateString()

const dayLabel = (iso: string) => {
    const date = new Date(iso)
    if (isToday(date)) return ctrans("Today")
    if (isYesterday(date)) return ctrans("Yesterday")
    return useFormatTime(iso, { formatTime: "EEEE, d MMMM yyyy" })
}
const dayStarts = computed(() => {
    const starts = new Map<string, string>()
    let previousDay = ""
    const note = (key: string, iso: string) => {
        const day = new Date(iso).toDateString()
        if (day !== previousDay) starts.set(key, dayLabel(iso))
        previousDay = day
    }
    for (let index = 0; index <= messages.value.length; index++) {
        for (const slackMessage of slackGroups.value[index] ?? []) note("slack-" + slackMessage.id, slackMessage.sent_at)
        const message = messages.value[index]
        if (message) note("message-" + message.id, message.created_at)
    }
    return starts
})
const startsRun = (index: number) => !!slackGroups.value[index]?.length || !isSameRun(messages.value[index - 1], messages.value[index])
const endsRun = (index: number) => !!slackGroups.value[index + 1]?.length || !isSameRun(messages.value[index], messages.value[index + 1])

const lastOfRun = (index: number) => {
    let last = index
    while (!endsRun(last)) last++
    return messages.value[last]
}

const participantById = computed(() => new Map(participants.value.map((participant) => [participant.id, participant])))
const senderAvatar = (message: StaffMessage) => (message.user_id ? participantById.value.get(message.user_id)?.avatar : message.user_avatar) ?? null

const SENDER_NAME_COLOURS = ["text-teal-700", "text-violet-700", "text-orange-700", "text-sky-700", "text-rose-700", "text-emerald-700", "text-fuchsia-700", "text-amber-700"]
const senderNameClass = (userId: number | null) => SENDER_NAME_COLOURS[(userId ?? 0) % SENDER_NAME_COLOURS.length]

const isMine = (message: StaffMessage) => message.user_id === myId.value
const profileUserId = (message: StaffMessage) => (isGroupChat.value && !isMine(message) ? message.user_id : null)

const readersOf = (message: StaffMessage) => {
    const sentAt = Date.parse(message.created_at)
    return otherParticipants.value.filter((participant) => participant.last_read_at && Date.parse(participant.last_read_at) >= sentAt)
}

const receiversOf = (message: StaffMessage) => {
    const sentAt = Date.parse(message.created_at)
    return otherParticipants.value.filter((participant) => deliveredAtOf(participant) >= sentAt)
}

const tickOf = (message: StaffMessage) => tickStateOf(otherParticipants.value, message.created_at)

const showsMessageMeta = (message: StaffMessage, index: number) => !isGroupChat.value || endsRun(index) || !!message.client_status

const ticksTooltip = (message: StaffMessage) => {
    const state = tickOf(message)
    if (!isGroupChat.value) return state === "read" ? ctrans("Read") : state === "received" ? ctrans("Received") : ctrans("Sent")
    if (state === "read") return ctrans("Read by everyone · click to see")
    if (state === "received") return ctrans("Received by everyone, :read of :total read · click to see who", { read: String(readersOf(message).length), total: String(otherParticipants.value.length) })
    return ctrans(":read of :total read · click to see who", { read: String(readersOf(message).length), total: String(otherParticipants.value.length) })
}

const readInfoPopover = ref()
const readInfoMessage = ref<StaffMessage | null>(null)

const openReadInfo = (event: Event, message: StaffMessage) => {
    if (!isGroupChat.value) return
    readInfoMessage.value = message
    readInfoPopover.value?.toggle(event)
}

const readInfo = computed(() => {
    if (!readInfoMessage.value) return { read: [], received: [], unread: [] }
    const readers = readersOf(readInfoMessage.value)
    const readerIds = new Set(readers.map((participant) => participant.id))
    const receiverIds = new Set(receiversOf(readInfoMessage.value).map((participant) => participant.id))

    return {
        read: [...readers].sort((a, b) => Date.parse(a.last_read_at!) - Date.parse(b.last_read_at!)),
        received: otherParticipants.value.filter((participant) => !readerIds.has(participant.id) && receiverIds.has(participant.id)),
        unread: otherParticipants.value.filter((participant) => !readerIds.has(participant.id) && !receiverIds.has(participant.id)),
    }
})

const shortSenderName = (name: string) => {
    const [firstName, ...otherNames] = name.trim().split(/\s+/)
    return otherNames.length ? `${firstName} ${otherNames.map((part) => `${part.charAt(0).toUpperCase()}.`).join("")}` : firstName
}
const otherUserId = computed(() => props.conversation.type === "dm" ? otherParticipants.value[0]?.id ?? null : null)
const isOnline = computed(() => otherParticipants.value.some((p) => reachOf(p.id) !== "offline"))

const otherParticipants = computed(() => participants.value.filter((p) => p.id !== myId.value))
const displayName = computed(() => props.conversation.name || otherParticipants.value.map((p) => nameFor(p.id, p.name)).join(", "))
const headerName = computed(() => props.conversation.name || (otherParticipants.value.length === 1 ? nameWithOriginal(otherParticipants.value[0].id, otherParticipants.value[0].name) : displayName.value))
const authorName = (message: StaffMessage) => nameFor(message.user_id, message.user_name)
const displayAvatar = computed(() => (isGroupChat.value ? props.conversation.image ?? null : otherParticipants.value[0]?.avatar ?? null))
const lastSeenAt = computed(() => props.conversation.type === "dm" && otherParticipants.value[0]?.last_seen_at ? otherParticipants.value[0].last_seen_at : null)

const now = ref(Date.now())
let nowInterval: ReturnType<typeof setInterval> | null = null

const otherStatus = computed(() => statusOf(otherUserId.value))

const freshTaskInfo = ref<StaffConversationTask | null>(null)
const taskInfo = computed(() => freshTaskInfo.value ?? props.conversation.task ?? null)
watch(() => props.conversation.ulid, () => (freshTaskInfo.value = null))

const refreshTaskInfo = async () => {
    if (!taskInfo.value) return
    const askedFor = props.conversation.ulid
    const { data } = await axios.get(route("grp.tasks.conversation", taskInfo.value.reference))
    if (props.conversation.ulid === askedFor) freshTaskInfo.value = data.data.task ?? null
    store.mergeConversation(data.data)
}

const leftAt = computed(() => props.conversation.my_left_at ?? null)

const isTaskClosed = computed(() => !!taskInfo.value && !taskInfo.value.is_open)
const isEndingChat = ref(false)

// A task that is done no longer needs its chat in everybody's list (INI-045): ending it clears it from mine, the
// thread itself stays on the task page.
const endChat = async () => {
    isEndingChat.value = true
    try {
        await refreshTaskInfo()
    } catch {
        // The archive call checks the task again on the server.
    }
    const isEnded = await store.closeConversation(props.conversation.ulid)
    isEndingChat.value = false
    if (isEnded && props.embedded) {
        notify({ title: ctrans("Chat ended"), text: ctrans("It is cleared from your chats and stays here on the task."), type: "success" })
    }
}

watch(() => [props.conversation.ulid, props.conversation.task?.is_partial] as const, ([, isPartial]) => {
    if (isPartial && !freshTaskInfo.value) refreshTaskInfo().catch(() => { })
}, { immediate: true })

useLiveStaffTasks(refreshTaskInfo, (event) => !props.embedded && event.reference === taskInfo.value?.reference)

const isWallpapered = computed(() => hasWallpaper(props.conversation.wallpaper))
const bubbles = useBubbles()
const ownOnRight = useOwnOnRight()
const onRight = (message: StaffMessage) => isDesk.value && bubbles.value && ownOnRight.value && isMine(message)
const slackBubble = (message: { is_system: boolean; author: { user_id: number | null } }) => ((!bubbles.value && !isMini.value) || message.is_system ? null : message.author.user_id === myId.value ? "mine" : "theirs")
const isVerbaPhone = useIsVerbaPhone()
const isCompactQuick = computed(() => isDesk.value && !isVerbaPhone.value)
const isInfoOpen = ref(false)
const headerElement = ref<HTMLElement | null>(null)
const { width: headerWidth } = useElementSize(headerElement)
const HEADER_FITS_ALL_BUTTONS = 640
const isHeaderNarrow = computed(() => !isVerbaPhone.value && !props.embedded && (headerWidth.value ? headerWidth.value < HEADER_FITS_ALL_BUTTONS : !props.fullScreen))
const headerButtonClass = computed(() => !props.fullScreen
    ? "text-[var(--chat-muted)] hover:text-[var(--chat-text)]"
    : isDesk.value ? "text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5" : "text-gray-600 hover:bg-gray-100")

const statsButton = ref<InstanceType<typeof ChatStatsButton> | null>(null)
const wallpaperButton = ref<InstanceType<typeof ChatWallpaperButton> | null>(null)

const callMenu = computed<ChatHeaderMenuItem[]>(() => [
    { key: "voice", label: ctrans("Call"), icon: "fal fa-phone", run: () => calls.start(props.conversation.ulid, "voice") },
    { key: "video", label: ctrans("Video call"), icon: "fal fa-video", run: () => calls.start(props.conversation.ulid, "video") },
    ...(showScreenCallButton ? [{ key: "screen", label: ctrans("Call and share your screen"), icon: "fal fa-desktop", run: () => startScreenCall() }] : []),
])

const isNicknameOpen = ref(false)
const nicknameDraft = ref("")
const nicknameError = ref<string | null>(null)
const isSavingNickname = ref(false)
const nicknamePerson = computed(() => (otherUserId.value ? otherParticipants.value[0] : null))
const openNickname = () => {
    if (!nicknamePerson.value) return
    nicknameDraft.value = nicknameOf(nicknamePerson.value.id) ?? ""
    nicknameError.value = null
    isNicknameOpen.value = true
}
const storeNickname = async (clear = false) => {
    if (!nicknamePerson.value) return
    isSavingNickname.value = true
    nicknameError.value = null
    try {
        await saveNickname(nicknamePerson.value.id, clear ? null : nicknameDraft.value)
        isNicknameOpen.value = false
    } catch {
        nicknameError.value = ctrans("Could not save the nickname. Try again.")
    } finally {
        isSavingNickname.value = false
    }
}

const moreMenu = computed<ChatHeaderMenuItem[]>(() => [
    { key: "stats", label: ctrans("Chat stats"), icon: "fal fa-chart-bar", run: () => statsButton.value?.open() },
    ...(wallpaperButton.value?.isAvailable ? [{ key: "wallpaper", label: ctrans("Wallpaper"), icon: "fal fa-palette", isNew: wallpaperButton.value.hasNewSeason, run: (event: Event, button: HTMLElement) => wallpaperButton.value?.open(event, button) }] : []),
])

const opensInfo = computed(() => isVerbaPhone.value && !props.embedded && (props.conversation.type !== "dm" || props.fullScreen))
const floatsHeader = computed(() => isWallpapered.value && !!props.fullScreen && !props.embedded)
const theirBubbleClass = computed(() => (isWallpapered.value ? "bg-white text-gray-900 shadow-sm" : "bg-gray-100 text-gray-900"))

const onWallpaperSaved = (wallpaper: StaffConversation["wallpaper"], isSet: boolean) => {
    Object.assign(props.conversation, { wallpaper, wallpaper_is_set: isSet })
    const listed = store.conversations.find((conversation) => conversation.ulid === props.conversation.ulid)
    if (listed && listed !== props.conversation) Object.assign(listed, { wallpaper, wallpaper_is_set: isSet })
}

const reactsOnHover = computed(() => !props.fullScreen || (props.embedded && window.matchMedia("(hover: hover)").matches))

const isTaskMembersOpen = ref(false)

const { members: taskMembers, onlineCount: taskOnlineCount } = useStaffTaskMembers(
    () => participants.value,
    () => ({
        requesterId: taskInfo.value?.requester_id ?? null,
        assigneeId: taskInfo.value?.assignee_id ?? null,
        collaboratorIds: taskInfo.value?.collaborator_ids ?? [],
    })
)

const newMessage = ref("")
const polishFeedback = ref<{ text: string; isError: boolean } | null>(null)
watch(newMessage, (value) => {
    if (!value.trim()) polishFeedback.value = null
})
const locale = useLocaleStore()
const messageCharacters = computed(() => staffMessageCharacters(newMessage.value))
const isMessageTooLong = computed(() => messageCharacters.value > STAFF_MESSAGE_MAX_CHARACTERS)
const showsMessageLength = computed(() => messageCharacters.value >= STAFF_MESSAGE_COUNT_SHOWN_FROM)
const messageLengthId = computed(() => `staff-message-length-${props.conversation.ulid}`)
const messageLengthText = computed(() => {
    const replacements = { count: locale.number(messageCharacters.value), max: locale.number(STAFF_MESSAGE_MAX_CHARACTERS) }

    return isMessageTooLong.value
        ? ctrans("Too long to send: :count of :max characters. Shorten it or send it in parts.", replacements)
        : ctrans(":count of :max characters. Longer messages cannot be sent.", replacements)
})
const AIKU: StaffParticipant = { id: 0, name: "Aiku", handle: "Aiku", avatar: null }
const mentionable = computed<StaffParticipant[]>(() => [
    ...(props.conversation.can_ask_aiku ? [AIKU] : []),
    ...participants.value.filter((participant) => participant.id !== myId.value),
])
const staffHandles = useStaffHandles()
const outsiders = computed<StaffParticipant[]>(() => {
    if (props.conversation.type === "dm") return []
    const inside = new Set(participants.value.map((participant) => participant.id))
    return staffHandles.value
        .filter((person) => !inside.has(person.id) && person.id !== myId.value)
        .map((person) => ({ id: person.id, name: person.name, handle: person.handle, avatar: person.avatar ?? null }))
})
const NOT_TOLD = () => ctrans("Not a member of this channel: won't be notified.")
const nodesOf = (message: StaffMessage): SlackNode[] | null => {
    if (isShowingTranslation(message)) {
        return message.translation_nodes?.[myLanguageId.value] ?? null
    }
    return message.client_status ? null : message.nodes ?? null
}
const bodyTone = (message: StaffMessage) => (isDesk.value ? "desk" : message.user_id === myId.value ? "own" : "other")
const notToldIn = (message: StaffMessage) => outsiders.value.filter((person) => !message.mentions?.includes(person.id)).map((person) => person.id)
const mentionPeople = computed<DeskPerson[]>(() => [
    ...mentionable.value.map((participant) => ({ id: String(participant.id), label: participant.handle ?? participant.name ?? "", avatar: participant.avatar ?? null })),
    ...outsiders.value.map((person) => ({ id: String(person.id), label: person.handle ?? "", avatar: person.avatar ?? null, outside: true })),
].filter((person) => person.label))
const outsiderIds = computed(() => new Set(outsiders.value.map((person) => person.id)))
const composer = ref<InstanceType<typeof DeskMessageEditor> | null>(null)
const textarea = ref<HTMLTextAreaElement | null>(null)
const mentionQuery = ref<string | null>(null)
const mentionActiveIndex = ref(0)
const mentionMatches = computed(() => {
    if (mentionQuery.value === null) return []
    const q = mentionQuery.value.toLowerCase()
    return [...mentionable.value, ...outsiders.value]
        .filter((p) => p.name?.toLowerCase().startsWith(q) || p.handle?.toLowerCase().startsWith(q))
        .slice(0, 6)
})
const showMentionPopup = computed(() => mentionMatches.value.length > 0)

const updateMentionQuery = () => {
    const el = textarea.value
    if (!el) {
        mentionQuery.value = null
        return
    }
    const caret = el.selectionStart ?? newMessage.value.length
    const uptoCaret = newMessage.value.slice(0, caret)
    const match = uptoCaret.match(/(?:^|\s)@([\p{L}\p{N}._-]*)$/u)
    mentionQuery.value = match ? match[1] : null
    mentionActiveIndex.value = 0
}

const selectMention = (participant: StaffConversation["participants"][number]) => {
    const el = textarea.value
    const handle = participant.handle ?? participant.name
    if (!el) return
    const caret = el.selectionStart ?? newMessage.value.length
    const uptoCaret = newMessage.value.slice(0, caret)
    const replaced = uptoCaret.replace(/@([\p{L}\p{N}._-]*)$/u, `@${handle} `)
    newMessage.value = replaced + newMessage.value.slice(caret)
    mentionQuery.value = null
    nextTick(() => {
        el.focus()
        const pos = replaced.length
        el.setSelectionRange(pos, pos)
    })
}

const onMentionKeydown = (event: KeyboardEvent) => {
    if (!showMentionPopup.value) return false
    if (event.key === "ArrowDown") {
        event.preventDefault()
        mentionActiveIndex.value = (mentionActiveIndex.value + 1) % mentionMatches.value.length
        return true
    }
    if (event.key === "ArrowUp") {
        event.preventDefault()
        mentionActiveIndex.value = (mentionActiveIndex.value - 1 + mentionMatches.value.length) % mentionMatches.value.length
        return true
    }
    if (event.key === "Enter" || event.key === "Tab") {
        event.preventDefault()
        selectMention(mentionMatches.value[mentionActiveIndex.value])
        return true
    }
    if (event.key === "Escape") {
        mentionQuery.value = null
        return true
    }
    return false
}

const autoResize = () => {
    const el = textarea.value
    if (!el) return
    el.style.height = "auto"
    el.style.height = Math.min(el.scrollHeight, 120) + "px"
}

const focusBox = () => (composer.value ? composer.value.focus() : textarea.value?.focus())

const escapeHtml = (text: string) =>
    text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")

const withHandles = (text: string) =>
    text.replace(/<@(\d{1,10})>/g, (token, id: string) => {
        const person = [...participants.value, ...staffHandles.value].find((candidate) => candidate.id === Number(id))
        return person?.handle ? `@${person.handle}` : token
    })
const renderBody = (message: StaffMessage, written: string) => {
    const text = withHandles(written)
    const handles = new Set(
        ["Aiku", "aiku", ...participants.value.map((p) => p.handle)].filter((h): h is string => !!h)
    )
    const own = message.user_id === myId.value && !isDesk.value
    const cls = isDesk.value ? "rounded bg-[#1d9bd11a] px-0.5 text-[#1264a3] night:text-[#62a9e6]" : own ? "font-semibold underline decoration-current/40 underline-offset-2" : "font-medium text-[var(--app-accent-strong)]"
    const linkCls = isDesk.value
        ? "text-[#1264a3] night:text-[#62a9e6] hover:underline"
        : own
            ? "underline decoration-current/50 underline-offset-2 hover:opacity-80"
            : "text-sky-600 underline decoration-sky-600/50 underline-offset-2 hover:text-sky-700"
    const outside = new Set(outsiders.value.filter((person) => !message.mentions?.includes(person.id)).map((person) => person.handle?.toLowerCase()))
    const notTold = escapeHtml(NOT_TOLD()).replace(/"/g, "&quot;")
    const withMentions = (segment: string) => linkReferences(segment, linkCls).replace(/@([\p{L}\p{N}._-]+)/gu, (full, handle) =>
        handles.has(handle)
            ? `<span class="${cls}">@${escapeHtml(handle)}</span>`
            : outside.has(handle.toLowerCase()) ? `<span class="rounded bg-gray-100 px-0.5 text-gray-400" title="${notTold}">@${escapeHtml(handle)}</span>` : full
    )

    return renderStaffMarkdown(
        text,
        isDesk.value
            ? {
                link: linkCls,
                code: "rounded border border-[#1d1c1d21] night:border-[rgb(233_235_238/0.10)] bg-[#f8f8f8] night:bg-gray-100 px-1 font-mono text-[0.85em] text-[#e01e5a]",
                pre: "my-1 whitespace-pre-wrap break-words rounded border border-[#1d1c1d21] night:border-[rgb(233_235_238/0.10)] bg-[#f8f8f8] night:bg-gray-100 px-2 py-1.5 font-mono text-[13px]",
                quote: "border-l-4 border-[#dddddd] night:border-gray-200 pl-3",
                heading: "font-bold text-[1.1em]",
                rule: "my-1.5 border-0 border-t border-[#dddddd] night:border-gray-200",
                item: "flex gap-1.5",
                marker: "shrink-0 tabular-nums text-[#616061] night:text-gray-500",
            }
            : {
                link: linkCls,
                code: "rounded bg-black/10 px-1 font-mono text-[0.9em]",
                pre: "my-1 whitespace-pre-wrap break-words rounded bg-black/10 px-2 py-1.5 font-mono text-[0.9em]",
                quote: "border-l-4 border-black/15 pl-2",
                heading: "font-bold text-[1.1em]",
                rule: "my-1.5 border-0 border-t border-black/15",
                item: "flex gap-1.5",
                marker: "shrink-0 tabular-nums opacity-70",
            },
        withMentions,
        customEmojiUrl
    )
}
const ATTACHABLE_EXTENSIONS = ["pdf", "doc", "docx", "xls", "xlsx", "csv", "ppt", "pptx", "odt", "ods", "odp", "rtf", "txt", "zip"]
const ATTACH_ACCEPT = ["image/*", ...[...ATTACHABLE_EXTENSIONS, ...CHUNKED_VIDEO_EXTENSIONS].map((extension) => "." + extension)].join(",")
const FILE_MAX_BYTES = 25 * 1024 * 1024
const VIDEO_MAX_BYTES = 1024 * 1024 * 1024
const extensionOfFile = (file: File) => (file.name.split(".").pop() ?? "").toLowerCase()
const isVideoFile = (file: File) => CHUNKED_VIDEO_EXTENSIONS.includes(extensionOfFile(file))
const isAttachable = (file: File) => file.type.startsWith("image/") || isVideoFile(file) || ATTACHABLE_EXTENSIONS.includes(extensionOfFile(file))
const MAX_ATTACHMENTS = 5
const pendingFiles = ref<{ file: File; preview: string | null }[]>([])
const pendingImage = computed(() => pendingFiles.value[0]?.file ?? null)
const attachError = ref<string | null>(null)
const imageInput = ref<HTMLInputElement | null>(null)
const parentMessage = ref<StaffMessage | null>(null)
const flippedTranslations = ref<Record<number, boolean>>({})
const translatesForMe = computed(() => (usePage().props?.auth?.user as any)?.settings?.chat_auto_translate ?? true)
const isShowingTranslation = (message: StaffMessage) =>
    message.user_id !== myId.value && !!(myLanguageId.value && message.translations?.[myLanguageId.value]) && translatesForMe.value !== !!flippedTranslations.value[message.id]

const showTranscript = ref<Record<number, boolean>>({})

const hasTranscript = (message: StaffMessage) => !!message.voice && !!message.body?.trim()

const messagesContainer = ref<HTMLElement | null>(null)
const activeReactionFor = ref<number | null>(null)
const showGifPicker = ref(false)
const showEmojiPicker = ref(false)
const REACTION_EMOJIS = ["👍", "✅", "❌", "👀", "🙏", "🔥"]
const gifState = reactive<Record<string, "loaded" | "failed">>({})

const quickReplies = computed(
    () =>
        usePage().props?.layout?.staff_chat?.quick_replies ?? [
            ctrans("Done"),
            ctrans("Help!"),
            ctrans("Call me"),
            ctrans("OK"),
            ctrans("Thanks"),
        ]
)

const stick = useStickToBottom(messagesContainer)
const scrollBottom = () => nextTick(stick.pin)

const parentById = (id: number | null) => (id ? loadedMessages.value.find((m) => m.id === id) : null)

const pickImage = () => imageInput.value?.click()

const addPendingFiles = (files: File[]) => {
    const problems: string[] = []
    let leftOut = 0
    for (const file of files) {
        if (!isAttachable(file)) {
            problems.push(ctrans(":name cannot be sent. Send pictures, videos, PDF, Word, Excel, CSV, PowerPoint, text or ZIP files.", { name: file.name }))
        } else if (isVideoFile(file) && file.size > VIDEO_MAX_BYTES) {
            problems.push(ctrans(":name is over 1 GB.", { name: file.name }))
        } else if (!isVideoFile(file) && file.size > FILE_MAX_BYTES) {
            problems.push(ctrans(":name is over 25 MB.", { name: file.name }))
        } else if (pendingFiles.value.length >= MAX_ATTACHMENTS) {
            leftOut++
        } else {
            pendingFiles.value.push({ file: markRaw(file), preview: file.type.startsWith("image/") ? URL.createObjectURL(file) : null })
        }
    }
    if (leftOut) problems.push(leftOut === 1
        ? ctrans("A message can carry up to :max attachments, so 1 file was left out.", { max: String(MAX_ATTACHMENTS) })
        : ctrans("A message can carry up to :max attachments, so :count files were left out.", { max: String(MAX_ATTACHMENTS), count: String(leftOut) }))
    attachError.value = problems.length ? problems.join(" ") : null
}

const removePendingFile = (index: number) => {
    const [removed] = pendingFiles.value.splice(index, 1)
    if (removed?.preview) URL.revokeObjectURL(removed.preview)
    attachError.value = null
}

const clearPendingImage = () => {
    pendingFiles.value.forEach((pending) => pending.preview && URL.revokeObjectURL(pending.preview))
    pendingFiles.value = []
}

const setPendingImage = (files: File[] | File | null) => {
    clearPendingImage()
    attachError.value = null
    if (files) addPendingFiles(Array.isArray(files) ? files : [files])
}

const onImageSelect = (event: Event) => {
    addPendingFiles(Array.from((event.target as HTMLInputElement)?.files ?? []))
    if (imageInput.value) imageInput.value.value = ""
}

const onPaste = (event: ClipboardEvent) => {
    const files = Array.from(event.clipboardData?.files ?? [])
    if (files.length) {
        event.preventDefault()
        addPendingFiles(files)
    }
}

const draggingFiles = (event: DragEvent) => !!event.dataTransfer?.types.includes("Files") && !!imageInput.value && !slackBox.value

const isDroppingFiles = ref(false)
let dragDepth = 0
const hasFiles = (event: DragEvent) => !!event.dataTransfer?.types.includes("Files")

const onChatDragEnter = (event: DragEvent) => {
    if (!hasFiles(event)) return
    dragDepth++
    isDroppingFiles.value = true
}

const onChatDragLeave = (event: DragEvent) => {
    if (!hasFiles(event)) return
    dragDepth = Math.max(0, dragDepth - 1)
    if (dragDepth === 0) isDroppingFiles.value = false
}

const onChatDragOver = (event: DragEvent) => {
    if (draggingFiles(event)) event.preventDefault()
}

const onChatDrop = (event: DragEvent) => {
    dragDepth = 0
    isDroppingFiles.value = false
    if (!draggingFiles(event)) return
    event.preventDefault()
    const files = Array.from(event.dataTransfer?.files ?? [])
    if (!files.length) return
    addPendingFiles(files)
    if (!pendingImage.value) return
    if (event.shiftKey || usePage().props?.auth?.user?.settings?.verba_send_on_drop) {
        sendCurrent()
    } else {
        focusBox()
    }
}

const messageText = (message: StaffMessage) => {
    if (isShowingTranslation(message)) {
        return message.translations![myLanguageId.value]
    }
    return message.body
}

const hasTranslation = (message: StaffMessage) =>
    message.user_id !== myId.value && !!(myLanguageId.value && message.translations?.[myLanguageId.value] && message.translations[myLanguageId.value] !== message.body)

const onScroll = () => {
    const el = messagesContainer.value
    if (!el) return
    if (stick.isNearBottom() && document.visibilityState === "visible") markSlackRead()
    if (el.scrollTop < 40 && el.scrollHeight > el.clientHeight + 10) {
        loadOlder()
    }
}

let isLoadingOlder = false

const activeTab = ref<"messages" | "files" | "history">("messages")
const hasOpenedFiles = ref(false)
const showsTabs = computed(() => isDesk.value && !props.embedded)
const highlightedMessageId = ref<number | null>(null)
watch(activeTab, (tab) => (hasOpenedFiles.value ||= tab === "files"))
watch(() => props.conversation.ulid, () => {
    activeTab.value = "messages"
    hasOpenedFiles.value = false
})

const isSearchOpen = ref(false)
const toggleSearch = () => {
    isSearchOpen.value = !isSearchOpen.value
    if (isSearchOpen.value) activeTab.value = "messages"
}
watch(() => props.conversation.ulid, () => (isSearchOpen.value = false))
const jumpToResult = (messageId: number) => showMessage({ message_id: messageId })
const segmentsOf = (text: string, words: string) => {
    const at = text.toLowerCase().indexOf(words.toLowerCase())
    if (at < 0) return [{ text, hit: false }]
    return [
        { text: text.slice(0, at), hit: false },
        { text: text.slice(at, at + words.length), hit: true },
        { text: text.slice(at + words.length), hit: false },
    ]
}
const findMessages = async (words: string) => {
    const { data } = await axios.get(route("grp.chat.staff.conversations.search", { staffConversation: props.conversation.ulid }), { params: { q: words } })
    return {
        items: data.items.map((item: { message_id: number; author: string | null; sent_at: string | null; text: string }) => ({
            key: item.message_id,
            author: item.author,
            sent_at: item.sent_at,
            segments: segmentsOf(item.text, words),
            target: item.message_id,
        })),
        hasMore: data.has_more,
    }
}

const MAX_PAGES_TO_FIND = 40
const showMessage = async (item: Pick<SharedItem, "message_id">): Promise<boolean> => {
    activeTab.value = "messages"
    stick.unpin()
    await nextTick()
    const find = () => messagesContainer.value?.querySelector<HTMLElement>(`[data-message-id="${item.message_id}"]`)
    for (let page = 0; !find() && canLoadOlder.value && page < MAX_PAGES_TO_FIND; page++) {
        const before = loadedMessages.value.length + slack.messages.value.length
        await loadOlderPage()
        await nextTick()
        if (loadedMessages.value.length + slack.messages.value.length === before) break
    }
    const element = find()
    const container = messagesContainer.value
    if (!element || !container) return false
    container.scrollTop += element.getBoundingClientRect().top - container.getBoundingClientRect().top - (container.clientHeight - element.offsetHeight) / 2
    highlightedMessageId.value = item.message_id
    setTimeout(() => (highlightedMessageId.value === item.message_id ? (highlightedMessageId.value = null) : null), 2500)
    return true
}
const linkedMessageId = computed(() => (usePage().url, Number(new URLSearchParams(window.location.search).get("message"))))
let shownLinkedMessage = ""
watch([() => messages.value.length, linkedMessageId, () => props.conversation.ulid], async ([count, messageId, ulid]) => {
    const linked = `${ulid}:${messageId}`
    if (!messageId || !window.location.pathname.endsWith(ulid)) {
        shownLinkedMessage = ""
        return
    }
    if (!count || shownLinkedMessage === linked) return
    shownLinkedMessage = linked
    await nextTick()
    showMessage({ message_id: messageId } as SharedItem)
}, { immediate: true })
const canLoadOlder = computed(() => aikuHasOlder.value || slack.hasOlder.value)
const loadOlderPage = async () => {
    const oldestAiku = loadedMessages.value.find((message) => !message.client_status)
    const aikuFrom = aikuHasOlder.value && oldestAiku ? Date.parse(oldestAiku.created_at) : -Infinity
    const slackFrom = slack.hasOlder.value && slack.messages.value.length ? Date.parse(slack.messages.value[0].sent_at) : -Infinity
    if (slackFrom > aikuFrom) {
        await slack.loadOlder()
        return
    }
    if (!oldestAiku) return
    const before = loadedMessages.value.length
    await store.loadMessages(props.conversation.ulid, oldestAiku.id)
    hasOlder.value = loadedMessages.value.length > before
}
const loadOlder = async () => {
    if (isLoadingOlder || !canLoadOlder.value) return
    isLoadingOlder = true
    const el = messagesContainer.value
    const prevHeight = el?.scrollHeight ?? 0
    try {
        await loadOlderPage()
        await nextTick()
        if (el && el.scrollHeight > prevHeight) el.scrollTop += el.scrollHeight - prevHeight
    } finally {
        isLoadingOlder = false
    }
}
const markSlackReadOnReturn = () => {
    if (document.visibilityState === "visible" && stick.isPinned()) return markSlackRead()
}
const onSlackDeskCounts = async (event: Event) => {
    const channelId = slack.channel.value?.id
    if (!channelId || !(event as CustomEvent<{ channel_ids: number[] }>).detail.channel_ids.includes(channelId)) return
    threadsReadIn = null
    await markSlackReadOnReturn()
    window.dispatchEvent(new CustomEvent("verba:slack-desks-changed"))
}
onMounted(() => {
    document.addEventListener("visibilitychange", markSlackReadOnReturn)
    window.addEventListener("verba:slack-desk-counts", onSlackDeskCounts)
})
onMounted(() => void loadCustomEmoji())
onUnmounted(() => {
    document.removeEventListener("visibilitychange", markSlackReadOnReturn)
    window.removeEventListener("verba:slack-desk-counts", onSlackDeskCounts)
})
watch(() => slack.newestTs.value, async (ts) => {
    if (!ts) return
    await nextTick()
    if (stick.isPinned() && document.visibilityState === "visible") markSlackRead()
})

const gifPickerContainer = ref<HTMLElement | null>(null)
const gifButton = ref<HTMLElement | null>(null)
const phoneGifButton = ref<HTMLElement | null>(null)
const emojiPickerContainer = ref<HTMLElement | null>(null)
const emojiButton = ref<HTMLElement | null>(null)

const closePickers = () => {
    showGifPicker.value = false
    showEmojiPicker.value = false
}

useTypeToFocus(() => (directRoute.value === "slack" ? slackBox.value?.focus() : focusBox()), () => isDesk.value && activeTab.value === "messages")

const handleEscapeKey = (event: KeyboardEvent) => {
    if (event.key === "Escape") {
        closePickers()
    }
}

const isInside = (element: HTMLElement | null, target: Node) => !!element?.contains(target)

const handleClickOutside = (event: MouseEvent) => {
    const target = event.target as Node
    if (showEmojiPicker.value && !isInside(emojiPickerContainer.value, target) && !isInside(emojiButton.value, target)) {
        showEmojiPicker.value = false
    }
    if (showGifPicker.value && !isInside(gifPickerContainer.value, target) && !isInside(gifButton.value, target) && !isInside(phoneGifButton.value, target)) {
        showGifPicker.value = false
    }
}

onMounted(() => {
    try {
        const key = `verba-draft:${props.conversation.ulid}`
        const kept = sessionStorage.getItem(key)
        if (kept !== null) {
            if (!newMessage.value.trim()) newMessage.value = kept
            sessionStorage.removeItem(key)
        }
    } catch {
        // ponytail: storage blocked, nothing to restore
    }
    if (isDesk.value) loadScheduled()
    scrollBottom()
    nowInterval = setInterval(() => (now.value = Date.now()), 60 * 1000)
    window.addEventListener("keydown", handleEscapeKey)
    document.addEventListener("click", handleClickOutside, true)
})

onUnmounted(() => {
    if (nowInterval) clearInterval(nowInterval)
    window.removeEventListener("keydown", handleEscapeKey)
    document.removeEventListener("click", handleClickOutside, true)
})

watch(newMessage, (text) => {
    closePickers()
    if (text.trim() && !leftAt.value) store.sendTyping(props.conversation.ulid)
})

const typingText = computed(() => store.typingText(props.conversation.ulid))

const reloadRouteOf = (event: Event) => {
    if ((event as CustomEvent<string>).detail === props.conversation.ulid) slack.load()
}
onMounted(() => window.addEventListener("verba-route-changed", reloadRouteOf))
onUnmounted(() => window.removeEventListener("verba-route-changed", reloadRouteOf))
const directRoute = computed<"slack" | "aiku" | null>(() => (!showsSlack.value || parentMessage.value ? "aiku" : slack.sendsTo.value))
const draft = store.draftByUlid[props.conversation.ulid] ?? { text: loadChatDraft(props.conversation.ulid), files: [], parent: null }
if (draft.text || draft.files.length || draft.parent) {
    newMessage.value = draft.text
    parentMessage.value = draft.parent
    if (draft.files?.length) setPendingImage(draft.files)
}
watch([newMessage, () => pendingFiles.value.length, parentMessage], ([text, count, parent]) => {
    if (text.trim() || count || parent) store.draftByUlid[props.conversation.ulid] = { text, files: pendingFiles.value.map((pending) => pending.file), parent }
    else delete store.draftByUlid[props.conversation.ulid]
    saveChatDraft(props.conversation.ulid, text)
}, { flush: "sync" })
watch(() => props.conversation.ulid, (ulid) => {
    const next = store.draftByUlid[ulid] ?? { text: loadChatDraft(ulid) }
    const { text = "", files = [], parent = null } = next ?? {}
    newMessage.value = text
    setPendingImage(files)
    parentMessage.value = parent
})
let isBoxGone = false
onUnmounted(() => (isBoxGone = true))
const isStillIn = (ulid: string) => !isBoxGone && props.conversation.ulid === ulid
const giveBackTo = (ulid: string, text: string, files: File[], parent: StaffMessage | null) => {
    const kept = store.draftByUlid[ulid] ?? { text: loadChatDraft(ulid), files: [], parent: null }
    const together = [kept.text, text].filter((part) => part.trim()).join("\n")
    store.draftByUlid[ulid] = { text: together, files: [...files, ...(kept.files ?? [])], parent: kept.parent ?? parent }
    saveChatDraft(ulid, together)
}
const shrink = () => {
    const { ulid } = props.conversation
    router.visit(store.outsideVerbaUrl ?? route("grp.dashboard.show"), { onSuccess: () => store.openConversation(ulid) })
}
const slackBox = ref<InstanceType<typeof SlackMessageComposer> | null>(null)
const carriedImage = ref<File[]>([])
watch([directRoute, () => slack.channel.value?.id], ([to, channelId]) => {
    if (to !== "slack") return
    if (pendingFiles.value.length) {
        carriedImage.value = pendingFiles.value.map((pending) => pending.file)
        clearPendingImage()
    }
    if (channelId && newMessage.value.trim()) {
        saveDraft(channelId, null, [loadDraft(channelId, null), newMessage.value].filter((text) => text.trim()).join("\n"))
        newMessage.value = ""
    }
})
watch(() => props.conversation.ulid, () => (carriedImage.value = []))
watch(slackBox, (box) => {
    if (!box || !carriedImage.value.length) return
    box.addFiles(carriedImage.value)
    carriedImage.value = []
})
watch(() => slack.messages.value, (rows) => slackBox.value?.filesArrived(rows.flatMap((row) => row.files.map((file) => file.id))))
const openSlackBox = async () => {
    if (!slack.channel.value) await slack.open()
    await nextTick()
    slackBox.value?.focus()
    return slackBox.value
}
const onSlackSending = (text: string) => {
    stick.pin()
    slack.showSending(text)
}
const resendSlack = async (message: SlackStreamMessage) => {
    const box = await openSlackBox()
    if (!box || box.isBusy()) return
    slack.dropMessage(message.id)
    await box.sendText(message.text ?? "", false, true)
}
const onSlackSent = (sent: SlackSentMessage) => {
    stick.pin()
    slack.settleSending(sent.message)
    slack.load()
}
const sendShort = async (text: string) => {
    if (directRoute.value === null) return
    if (directRoute.value === "slack") {
        await (await openSlackBox())?.sendText(text)
        return
    }
    const parentId = parentMessage.value?.id ?? null
    parentMessage.value = null
    await store.send(props.conversation.ulid, text, parentId)
}

const replyQuoteOf = (message: StaffMessage) => {
    if (!message.parent_id) return null
    if (message.reply_to) return message.reply_to
    const parent = parentById(message.parent_id)
    return parent ? { id: parent.id, user_id: parent.user_id, user_name: parent.user_name, text: parent.body } : null
}

const polishSend = ref<InstanceType<typeof PolishMessageButton> | null>(null)
const polishAndSendOnShortcut = (event: KeyboardEvent) => {
    if (event.key !== "Enter" || !event.shiftKey || !(event.ctrlKey || event.metaKey) || !polishSend.value) return
    event.preventDefault()
    event.stopPropagation()
    polishSend.value.polishAndSend()
}

const setReply = (message: StaffMessage) => {
    parentMessage.value = message
    nextTick(focusBox)
}

const clearReply = () => {
    parentMessage.value = null
}

const scheduleKey = useMessageKey("schedule")
const scheduling = ref(false)
const scheduleError = ref<string | null>(null)
const scheduledNotice = ref<string | null>(null)
const showScheduled = ref(false)
const sendLater = ref<InstanceType<typeof SendLaterButton> | null>(null)
const { load: loadScheduled, waiting: scheduledWaiting, failed: scheduledFailed } = useScheduledMessages()

watch(newMessage, (value) => {
    scheduleError.value = null
    if (value) scheduledNotice.value = null
    if (!value.trim() && !scheduling.value) scheduleKey.forget(props.conversation.ulid)
})

const scheduleCurrent = async (local: string) => {
    const body = newMessage.value.trim()
    if (scheduling.value || !body || pendingImage.value || isMessageTooLong.value) return
    scheduling.value = true
    scheduleError.value = null
    const ulid = props.conversation.ulid
    const idempotencyKey = scheduleKey.keyFor(ulid, body, parentMessage.value?.id ?? null)
    try {
        await axios.post(route("grp.chat.staff.conversations.scheduled.store", { staffConversation: ulid }), {
            text: body,
            send_at: local,
            parent_id: parentMessage.value?.id ?? null,
            idempotency_key: idempotencyKey,
        })
        scheduleKey.forget(ulid)
        if (!isStillIn(ulid)) {
            const left = withoutSent(store.draftByUlid[ulid]?.text ?? loadChatDraft(ulid), body)
            if (left.trim() && store.draftByUlid[ulid]) store.draftByUlid[ulid].text = left
            else delete store.draftByUlid[ulid]
            saveChatDraft(ulid, left)
            return
        }
        newMessage.value = withoutSent(newMessage.value, body)
        parentMessage.value = null
        sendLater.value?.close()
        await nextTick()
        scheduledNotice.value = ctrans("Scheduled for :time.", { time: wallClockLabel(local) })
        loadScheduled()
    } catch (exception) {
        scheduleError.value = errorOf(exception, ctrans("The message was not scheduled. Try again."))
    } finally {
        scheduling.value = false
    }
}

const timezone = useUserTimezone()
const remindFor = ref<StaffMessage | null>(null)
const remindError = ref<string | null>(null)
const remind = async (message: StaffMessage, local: string) => {
    remindError.value = null
    try {
        await axios.post(route("grp.chat.staff.messages.reminders.store", { staffMessage: message.id }), { remind_at: local })
        remindFor.value = null
        scheduledNotice.value = ctrans("Reminder set for :time.", { time: wallClockLabel(local) })
    } catch (exception) {
        const sentence = errorOf(exception, ctrans("The reminder was not set. Try again."))
        if (remindFor.value) remindError.value = sentence
        else scheduleError.value = sentence
    }
}

const sendCurrent = async () => {
    if (askOpsJoin()) return
    const body = newMessage.value.trim()
    if ((!body && !pendingImage.value) || isMessageTooLong.value) return
    newMessage.value = ""
    const files = pendingFiles.value.map((pending) => pending.file)
    const parent = parentMessage.value
    const ulid = props.conversation.ulid
    clearPendingImage()
    parentMessage.value = null
    focusBox()
    nextTick(autoResize)
    try {
        await store.send(ulid, body, parent?.id ?? null, files)
    } catch (exception: any) {
        if (!files.length) throw exception
        if (!isStillIn(ulid)) {
            giveBackTo(ulid, body, files, parent)
            return
        }
        const errors = exception?.response?.data?.errors ?? {}
        if (body && !newMessage.value) newMessage.value = body
        setPendingImage(files)
        const firstError = Object.entries(errors).find(([key]) => key.startsWith("attachments"))?.[1] as string[] | undefined
        attachError.value = firstError?.[0] ?? ctrans("The files were not sent. Try again.")
    }
}

const unsentVoice = computed(() => unsentChatVoices.value.find((voice) => voice.ulid === props.conversation.ulid) ?? null)
const dropUnsentVoice = (key: string) => (unsentChatVoices.value = unsentChatVoices.value.filter((voice) => voice.key !== key))

const sendVoice = (file: File, durationSeconds: number) => {
    const parentId = parentMessage.value?.id ?? null
    parentMessage.value = null
    return deliverVoice({ ulid: props.conversation.ulid, file, durationSeconds, parentId, key: crypto.randomUUID(), problem: "" })
}

const deliverVoice = async (voice: UnsentChatVoice) => {
    dropUnsentVoice(voice.key)
    try {
        await store.sendVoice(voice.ulid, voice.file, voice.durationSeconds, voice.parentId, voice.key)
        if (voice.ulid === props.conversation.ulid) scrollBottom()
    } catch (exception: any) {
        unsentChatVoices.value = [...unsentChatVoices.value, { ...voice, problem: exception?.response?.data?.errors?.voice?.[0] ?? ctrans("The voice message was not sent. Try again.") }]
    }
}

const voiceListened = (message: StaffMessage) => {
    const listeners = message.voice?.listened_by ?? []
    if (!isMine(message)) return listeners.includes(myId.value)
    return otherParticipants.value.length > 0 && otherParticipants.value.every((participant) => listeners.includes(participant.id))
}

const pickGif = async (url: string) => {
    showGifPicker.value = false
    await sendShort(url)
}

const pickEmoji = (emoji: string) => {
    if (!textarea.value) return
    const start = textarea.value.selectionStart
    const end = textarea.value.selectionEnd
    newMessage.value = newMessage.value.slice(0, start) + emoji + newMessage.value.slice(end)
    nextTick(() => {
        textarea.value?.focus()
        const newPos = start + emoji.length
        textarea.value!.setSelectionRange(newPos, newPos)
    })
}

const onTextareaInput = () => {
    autoResize()
    updateMentionQuery()
}

const onTextareaKeydown = (event: KeyboardEvent) => {
    if (onMentionKeydown(event)) return
    if (event.key !== "Enter" || event.shiftKey) return
    event.preventDefault()
    if (event.ctrlKey || event.metaKey) {
        const box = event.target as HTMLTextAreaElement
        box.setRangeText("\n", box.selectionStart, box.selectionEnd, "end")
        newMessage.value = box.value
        autoResize()
        return
    }
    sendCurrent()
}

const sendQuickReply = (text: string) => sendShort(text)

const lastReceivedText = computed<string | null>(() => {
    const aiku = messages.value[messages.value.length - 1]
    const fromSlack = slack.messages.value[slack.messages.value.length - 1]
    if (fromSlack && (!aiku || Date.parse(fromSlack.sent_at) > Date.parse(aiku.created_at))) {
        const isTheirs = fromSlack.author.user_id === otherUserId.value && !fromSlack.is_gap && !fromSlack.is_deleted && !fromSlack.is_system
        return isTheirs ? textOfSlackNodes(fromSlack.nodes) : null
    }
    return aiku && aiku.user_id === otherUserId.value && !aiku.call ? aiku.body : null
})
const suggestedReplies = computed<string[]>(() => {
    if (isVerbaPhone.value || !showsSlack.value || directRoute.value === null || !otherUserId.value) return []
    const kind = quickReplyKind(lastReceivedText.value)
    const suggestions = kind === "yes_no"
        ? [ctrans("Yes"), ctrans("No"), ctrans("I'll check")]
        : kind === "open" ? [ctrans("I'll check")] : kind === "thanks" ? [ctrans("You're welcome")] : []
    return suggestions.filter((text) => !quickReplies.value.includes(text))
})
const useSuggestion = async (text: string) => {
    if (directRoute.value === "slack") {
        (await openSlackBox())?.insertText(text)
        return
    }
    newMessage.value = [newMessage.value.trimEnd(), text].filter(Boolean).join(" ")
    nextTick(focusBox)
}

const toggleReaction = async (message: StaffMessage, emoji: string) => {
    activeReactionFor.value = null
    await store.toggleReaction(message, emoji, myId.value)
}

const recordDialogs = ref<InstanceType<typeof MessageRecordDialogs> | null>(null)
const taskFromMessage = (message: StaffMessage) => recordDialogs.value?.open("task", message.id)
const canCopy = (message: StaffMessage) => !message.client_status && !message.call

const reactionEntries = (message: StaffMessage) => Object.entries(message.reactions ?? {})
const hasMyReaction = (message: StaffMessage, emoji: string) =>
    (message.reactions?.[emoji] ?? []).includes(myId.value)

const myReactionsOf = (message: StaffMessage) => reactionEntries(message).filter(([, userIds]) => (userIds as number[]).includes(myId.value)).map(([emoji]) => emoji)
const canCreateTaskFrom = (message: StaffMessage) => canCopy(message) && !message.gif_url && !!messageText(message) && props.conversation.context_type !== "StaffTask"
const forwarding = ref<StaffMessage | null>(null)
const canForward = (message: StaffMessage) => canCopy(message) && message.id > 0 && !message.voice && !message.question && !message.assistant && !message.approval && (!!messageText(message) || !!message.image || !!message.file || !!message.attachments?.length)
const canPin = (message: StaffMessage) => canCopy(message) && message.id > 0 && !props.conversation.my_left_at
const pinnedCount = computed(() => props.conversation.pinned_count ?? messages.value.filter((message) => message.is_pinned).length)
const pinError = ref<{ id: number; text: string } | null>(null)
const togglePin = async (message: StaffMessage) => {
    const pinned = !message.is_pinned
    pinError.value = null
    try {
        const { data } = await axios.post(route("grp.chat.staff.messages.pin.toggle", { staffMessage: message.id }), { pinned })
        message.is_pinned = data.is_pinned
        props.conversation.pinned_count = data.pinned_count
    } catch (exception: any) {
        pinError.value = { id: message.id, text: exception?.response?.data?.errors?.pinned?.[0] ?? ctrans("Not pinned, try again later") }
    }
}
const canChange = (message: StaffMessage) => message.user_id === myId.value && canCopy(message) && message.id > 0 && !message.voice && !message.question && !message.is_alert_note && !props.conversation.context_type && !props.conversation.my_left_at
const editingId = ref<number | null>(null)
const editDraft = ref("")
const changeError = ref<{ id: number; text: string } | null>(null)
const changing = ref(false)
const editBox = ref<InstanceType<typeof DeskMessageEditor> | null>(null)
const startEdit = (message: StaffMessage) => {
    changeError.value = null
    editDraft.value = message.source ?? message.body
    editingId.value = message.id
    setTimeout(() => editBox.value?.focus())
}
const cancelEdit = () => {
    editingId.value = null
    changeError.value = null
}
const saveEdit = async (message: StaffMessage) => {
    if (changing.value) return
    const body = editDraft.value.trim()
    if (!body) {
        changeError.value = { id: message.id, text: ctrans("Write something before saving") }
        return
    }
    if (body === (message.source ?? message.body)) {
        cancelEdit()
        return
    }
    changing.value = true
    changeError.value = null
    try {
        const { data } = await axios.patch(route("grp.chat.staff.messages.update", { staffMessage: message.id }), { body })
        store.replaceMessage(data.data ?? data)
        editingId.value = null
    } catch (exception: any) {
        changeError.value = { id: message.id, text: exception?.response?.data?.errors?.body?.[0] ?? ctrans("Not saved, try again later") }
    } finally {
        changing.value = false
    }
}
const deleting = ref<StaffMessage | null>(null)
const deleteError = ref<string | null>(null)
const confirmDelete = async () => {
    const message = deleting.value
    if (!message || changing.value) return
    changing.value = true
    deleteError.value = null
    try {
        await axios.delete(route("grp.chat.staff.messages.delete", { staffMessage: message.id }))
        store.removeMessage(message.conversation_ulid, message.id)
        deleting.value = null
    } catch (exception: any) {
        deleteError.value = exception?.response?.data?.errors?.message?.[0] ?? ctrans("Not deleted, try again later")
    } finally {
        changing.value = false
    }
}

const canMarkUnread = (message: StaffMessage) => message.id > 0 && !message.client_status && message.user_id !== myId.value && !props.embedded

const deskMenuOf = (message: StaffMessage): DeskToolbarMenuItem[] => [
    ...(canChange(message) && messageText(message) && !message.gif_url && !message.is_forwarded ? [{ label: ctrans("Edit message"), icon: "fal fa-pencil", command: () => startEdit(message) }] : []),
    ...(canPin(message) ? [{ label: message.is_pinned ? ctrans("Unpin") : ctrans("Pin to this conversation"), icon: "fal fa-thumbtack", command: () => togglePin(message) }] : []),
    ...(canForward(message) ? [{ label: ctrans("Forward…"), icon: "fal fa-share", command: () => (forwarding.value = message) }] : []),
    ...(canCreateTaskFrom(message) ? [{ label: ctrans("Create a task from this message"), icon: "fal fa-tasks", command: () => taskFromMessage(message) }] : []),
    ...(canCopy(message) ? [
        { label: ctrans("Raise a ticket"), icon: "fal fa-life-ring", command: () => recordDialogs.value?.open("ticket", message.id) },
        { label: ctrans("Add to ticket…"), icon: "fal fa-link", command: () => recordDialogs.value?.open("add", message.id) },
    ] : []),
    ...(canMarkUnread(message) ? [{ label: ctrans("Mark unread"), icon: "fal fa-envelope", command: () => store.markUnread(message.conversation_ulid, message.id) }] : []),
    { label: ctrans("Remind me in an hour"), icon: "fal fa-bell", command: () => remind(message, inAnHour(timezone.value)) },
    { label: ctrans("Remind me tomorrow at 9:00"), icon: "fal fa-bell", command: () => remind(message, tomorrowAtNine(timezone.value)) },
    { label: ctrans("Remind me at a time…"), icon: "fal fa-bell", command: () => (remindFor.value = message) },
    ...(canChange(message) ? [{ label: ctrans("Delete message"), icon: "fal fa-trash-alt", danger: true, command: () => { deleteError.value = null; deleting.value = message } }] : []),
]

const reactionPicker = ref()
const reactionPickerFor = ref<StaffMessage | null>(null)
const openReactionPicker = (event: Event, message: StaffMessage) => {
    reactionPickerFor.value = message
    reactionPicker.value?.toggle(event)
}
const onReactionPick = (emoji: string) => {
    reactionPicker.value?.hide()
    if (reactionPickerFor.value && !hasMyReaction(reactionPickerFor.value, emoji)) toggleReaction(reactionPickerFor.value, emoji)
}
</script>

<template>
    <div data-chat-drop @dragenter="onChatDragEnter" @dragleave="onChatDragLeave" @dragover="onChatDragOver" @drop="onChatDrop" class="relative flex flex-col bg-white text-gray-900 text-left h-full w-full font-desk" :class="fullScreen ? '' : 'rounded-t-lg border border-gray-200 shadow-lg'" :style="floatsHeader ? wallpaperStyle(conversation.wallpaper) : undefined">
        <div v-if="isDroppingFiles" class="pointer-events-none absolute inset-0 z-40 flex items-center justify-center bg-white/85 p-4 backdrop-blur-[2px]" :class="fullScreen ? '' : 'rounded-t-lg'" role="status" aria-live="polite">
            <div class="flex h-full w-full flex-col items-center justify-center gap-y-2 rounded-xl border-2 border-dashed border-[var(--app-accent)] text-center">
                <FontAwesomeIcon icon="fal fa-paperclip" class="text-4xl text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                <p class="text-lg font-semibold text-gray-900">{{ ctrans("Drop to attach") }}</p>
                <p v-if="!slackBox" class="text-sm text-gray-600">{{ ctrans("Hold :key to send it straight away to :name", { key: "Shift", name: displayName }) }}</p>
                <p v-else class="text-sm text-gray-600">{{ ctrans("It goes to :name through Slack", { name: displayName }) }}</p>
            </div>
        </div>
        <div :class="floatsHeader ? 'm-2 mb-0 shrink-0 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm' : 'contents'">
        <!-- Header -->
        <div ref="headerElement" class="verba-head flex items-center px-3 py-2 border-b" :class="[isHeaderNarrow ? 'gap-x-0.5' : 'gap-x-2', fullScreen ? (isDesk ? 'shrink-0 border-[var(--vx-head-line,#e5e7eb)] bg-[var(--vx-head-bg,#f9fafb)]' : 'shrink-0 border-gray-200 bg-gray-50') : 'rounded-t-lg border-[var(--chat-line)] bg-[var(--chat-bg)]']">
            <button v-if="fullScreen && !embedded" :aria-label="ctrans('Back')" class="p-2 -ml-2" :class="isDesk ? 'text-[var(--vx-head-muted,#4b5563)]' : 'text-gray-600'" @click="emit('back')">
                <FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />
            </button>
            <StaffTeamCrest v-if="conversation.team" :name="conversation.name" :crest="conversation.team.crest" :logo="conversation.team.logo" :region="conversation.team.region" :size="28" />
            <span v-else-if="conversation.is_alerts_feed" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-red-500" :class="fullScreen ? 'bg-gray-200' : 'bg-[var(--chat-line)]'">
                <FontAwesomeIcon icon="fal fa-siren-on" fixed-width aria-hidden="true" />
            </span>
            <div v-else class="relative h-7 w-7 shrink-0">
                <div class="h-full w-full rounded-full overflow-hidden" :class="fullScreen ? 'bg-gray-200' : 'bg-[var(--chat-line)]'">
                    <Image v-if="displayAvatar" :src="displayAvatar" :alt="displayName" image-cover />
                    <span v-else-if="isGroupChat" class="flex items-center justify-center h-full text-xs" :class="fullScreen ? 'text-gray-600' : 'text-[var(--chat-text)]'"><FontAwesomeIcon icon="fal fa-comments" fixed-width aria-hidden="true" /></span>
                    <span v-else class="flex items-center justify-center h-full text-xs" :class="fullScreen ? 'text-gray-600' : 'text-[var(--chat-text)]'">{{ displayName?.[0] }}</span>
                </div>
                <StaffPresenceDot class="absolute bottom-0 right-0 z-[1]" :ring="fullScreen ? 'ring-white' : 'ring-[var(--chat-bg)]'" :user-id="otherUserId" />
            </div>
            <div class="flex-1 min-w-0" :class="isHeaderNarrow && 'ml-1.5'">
                <button v-if="isDesk && conversation.team && !isVerbaPhone" type="button" class="block max-w-full truncate text-left text-sm font-medium text-[var(--vx-head-text,#111827)] hover:underline" v-tooltip="ctrans('Open the team room')" @click="emit('openRoom', false)">{{ displayName }}</button>
                <div v-else-if="opensInfo" class="flex min-w-0 items-center gap-x-1" :class="isDesk ? 'text-[var(--vx-head-text,#111827)]' : ''">
                    <button type="button" class="verba-head-name flex min-w-0 items-center gap-x-1.5 text-left text-sm font-medium" aria-haspopup="dialog" :aria-expanded="isInfoOpen" :aria-label="ctrans('About :name', { name: displayName })" @click="isInfoOpen = true">
                        <span class="truncate">{{ headerName }}</span>
                        <FontAwesomeIcon icon="fal fa-chevron-down" class="shrink-0 text-xs opacity-70" fixed-width aria-hidden="true" />
                    </button>
                    <button v-if="nicknamePerson" type="button" class="flex h-5 w-5 shrink-0 items-center justify-center rounded opacity-60 hover:opacity-100" :aria-label="ctrans('Set nickname')" v-tooltip="ctrans('Nickname only you see')" @click="openNickname">
                        <FontAwesomeIcon icon="fal fa-pencil" class="text-[11px]" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div v-else class="flex min-w-0 items-center gap-x-1 text-sm font-medium" :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-text,#111827)]' : '') : 'text-[var(--chat-text)]'">
                    <span class="truncate">{{ headerName }}</span>
                    <button v-if="nicknamePerson" type="button" class="flex h-5 w-5 shrink-0 items-center justify-center rounded opacity-60 hover:opacity-100" :aria-label="ctrans('Set nickname')" v-tooltip="ctrans('Nickname only you see')" @click="openNickname">
                        <FontAwesomeIcon icon="fal fa-pencil" class="text-[11px]" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div v-if="!isVerbaPhone || !conversation.team && (conversation.type === 'dm' || conversation.context_url)" class="text-xs h-4" :class="[otherUserId && 'flex min-w-0 items-center gap-x-1', fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#6b7280)]' : 'text-gray-500') : 'text-[var(--chat-muted)]']">
                    <span v-if="isDesk && conversation.team">{{ ctrans("V·Team") }} · <button type="button" class="hover:underline" v-tooltip="ctrans('Everyone with the team\'s job positions is in, except people who left it.')" @click="emit('openRoom', true)">{{ conversation.participants.length === 1 ? ctrans("1 member") : ctrans(":count members", { count: String(conversation.participants.length) }) }}</button></span>
                    <span v-else-if="conversation.team" v-tooltip="ctrans('Everyone with the team\'s job positions is in, except people who left it.')">{{ ctrans("V·Team · :count members", { count: conversation.participants.length }) }}</span>
                    <span v-else-if="otherStatus" class="block truncate">{{ otherStatus.emoji }} {{ otherStatus.label }}</span>
                    <span v-else-if="lastSeenAt && !isOnline" class="shrink-0 whitespace-nowrap">{{ ctrans('Last seen') }} {{ formatDistanceToNow(new Date(lastSeenAt), { addSuffix: true }) }}</span>
                    <span v-else-if="otherUserId && isOnline" class="shrink-0 whitespace-nowrap">{{ presenceLabel(otherUserId) }}</span>
                    <span v-else-if="conversation.context_url" class="flex min-w-0 items-center gap-1.5">
                        <a :href="conversation.context_url" class="truncate" :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-accent,var(--app-accent-strong))] hover:underline' : 'text-[var(--app-accent-strong)] hover:underline') : 'text-[var(--chat-accent)] hover:underline'">{{ conversation.context_label }}</a>
                        <span v-if="taskInfo?.status_label" class="inline-flex shrink-0 items-center gap-0.5 whitespace-nowrap">
                            <FontAwesomeIcon v-if="taskInfo.status_icon" :icon="taskInfo.status_icon.icon" :class="taskInfo.status_icon.class" fixed-width aria-hidden="true" />
                            {{ taskInfo.status_label }}
                        </span>
                    </span>
                    <StaffOutsideHoursNotice v-if="otherUserId" inline :separated="!!otherStatus || !!lastSeenAt || isOnline" :user-id="otherUserId" :name="displayName" />
                </div>
            </div>
            <button
                v-if="embedded && isTaskClosed"
                type="button"
                v-tooltip="ctrans('Clear this chat from your chats. It stays here on the task.')"
                class="flex shrink-0 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 transition duration-200 hover:bg-gray-50 active:!bg-gray-100 disabled:opacity-50"
                :disabled="isEndingChat"
                @click="endChat">
                <FontAwesomeIcon icon="fal fa-check-circle" class="text-green-600" fixed-width aria-hidden="true" />
                {{ ctrans("End chat") }}
            </button>
            <button
                v-if="embedded && isListedWorkChat"
                type="button"
                v-tooltip="listedConversation?.is_watching ? ctrans('Watching: always in your chat list. Click to stop watching') : ctrans('Not watching: only listed when hidden chats are shown. Click to watch')"
                :aria-pressed="!!listedConversation?.is_watching"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md transition duration-200 hover:bg-gray-100"
                :class="listedConversation?.is_watching ? 'text-[var(--app-accent-strong)]' : 'text-gray-400'"
                @click="store.toggleWatch(conversation.ulid)">
                <FontAwesomeIcon :icon="listedConversation?.is_watching ? 'fal fa-eye' : 'fal fa-eye-slash'" fixed-width aria-hidden="true" />
            </button>
            <ChatHeaderMenu
                v-if="conversation.can_call && !embedded && isHeaderNarrow"
                :label="ctrans('Call')"
                icon="fal fa-phone"
                :items="callMenu"
                :disabled="!canStartCall"
                :button-class="headerButtonClass" />
            <template v-else-if="conversation.can_call && !embedded">
                <button
                    type="button"
                    v-tooltip="ctrans('Call')"
                    :aria-label="ctrans('Call')"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md transition duration-200 disabled:opacity-40"
                    :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                    :disabled="!canStartCall"
                    @click="calls.start(conversation.ulid, 'voice')">
                    <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
                </button>
                <button
                    type="button"
                    v-tooltip="ctrans('Video call')"
                    :aria-label="ctrans('Video call')"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md transition duration-200 disabled:opacity-40"
                    :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                    :disabled="!canStartCall"
                    @click="calls.start(conversation.ulid, 'video')">
                    <FontAwesomeIcon icon="fal fa-video" fixed-width aria-hidden="true" />
                </button>
                <button
                    v-if="showScreenCallButton"
                    type="button"
                    v-tooltip="ctrans('Call and share your screen')"
                    :aria-label="ctrans('Call and share your screen')"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md transition duration-200 disabled:opacity-40"
                    :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                    :disabled="!canStartCall"
                    @click="startScreenCall">
                    <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
                </button>
            </template>
            <StaffHelpGrantButton
                v-if="conversation.can_get_help && !embedded && !opensInfo && otherParticipants.length === 1"
                :conversation-ulid="conversation.ulid"
                :helper-name="otherParticipants[0].name"
                :button-class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'" />
            <ChatHeaderMenu
                v-if="!embedded && !opensInfo && isHeaderNarrow"
                :label="ctrans('Stats and wallpaper')"
                icon="fal fa-ellipsis-h"
                :items="moreMenu"
                :button-class="headerButtonClass" />
            <ChatStatsButton
                v-if="!embedded && !opensInfo"
                ref="statsButton"
                :hide-button="isHeaderNarrow"
                :url="route('grp.chat.staff.conversations.stats', { staffConversation: conversation.ulid })"
                :for-name="displayName"
                :button-class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'" />
            <ChatWallpaperButton
                v-if="!embedded && !opensInfo"
                ref="wallpaperButton"
                :hide-button="isHeaderNarrow"
                :conversation-ulid="conversation.ulid"
                :for-name="displayName"
                :wallpaper="conversation.wallpaper"
                :is-set="!!conversation.wallpaper_is_set"
                :button-class="fullScreen ? 'text-gray-600 hover:bg-gray-100' : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                @saved="onWallpaperSaved" />
            <button
                v-if="(conversation.team || conversation.is_alerts_feed) && !conversation.my_left_at && !embedded"
                type="button"
                v-tooltip="conversation.is_alerts_feed ? (conversation.is_muted ? ctrans('Unmute Alerts') : ctrans('Mute Alerts: no sound, pop-up or unread count')) : (conversation.is_muted ? ctrans('Unmute this V·Team') : ctrans('Mute this V·Team: no sound, pop-up or unread count'))"
                :aria-label="conversation.is_alerts_feed ? (conversation.is_muted ? ctrans('Unmute Alerts') : ctrans('Mute Alerts')) : (conversation.is_muted ? ctrans('Unmute this V·Team') : ctrans('Mute this V·Team'))"
                :aria-pressed="!!conversation.is_muted"
                class="p-2"
                :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                @click="store.toggleMute(conversation.ulid)">
                <FontAwesomeIcon :icon="conversation.is_muted ? 'fal fa-bell-slash' : 'fal fa-bell'" fixed-width aria-hidden="true" />
            </button>
            <InviteToDeskButton
                v-if="conversation.can_invite && !embedded"
                :conversation="conversation"
                :button-class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'" />
            <button
                v-if="canLeave && !embedded"
                type="button"
                v-tooltip="ctrans('Leave')"
                :aria-label="ctrans('Leave')"
                class="p-2"
                :class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                @click="isLeaveOpen = true">
                <FontAwesomeIcon icon="fal fa-sign-out" fixed-width aria-hidden="true" />
            </button>
            <StaffPinsButton
                v-if="pinnedCount > 0 && !embedded"
                :conversation-ulid="conversation.ulid"
                :count="pinnedCount"
                :button-class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'"
                @show="(messageId) => showMessage({ message_id: messageId })" />
            <SlackAttachButton
                v-if="conversation.can_attach_slack && !embedded"
                :conversation="conversation"
                :button-class="fullScreen ? (isDesk ? 'text-[var(--vx-head-muted,#4b5563)] hover:bg-black/5' : 'text-gray-600 hover:bg-gray-100') : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'" />
            <slot name="header-actions" />
            <button
                v-if="taskInfo && !embedded"
                type="button"
                v-tooltip="ctrans('Who is in this chat')"
                class="flex shrink-0 items-center gap-1.5 rounded-full px-2 py-0.5 text-xs ring-1 transition duration-200"
                :class="fullScreen ? 'bg-white text-gray-600 ring-gray-200 hover:bg-gray-50' : 'text-[var(--chat-muted)] ring-[var(--chat-line)] hover:text-[var(--chat-text)]'"
                @click="isTaskMembersOpen = true">
                <span class="h-2 w-2 rounded-full" :class="taskOnlineCount ? 'bg-green-500' : 'bg-gray-300'" />
                {{ fullScreen ? ctrans(":online of :total online", { online: taskOnlineCount, total: taskMembers.length }) : `${taskOnlineCount}/${taskMembers.length}` }}
            </button>
            <button v-if="isDesk && !isVerbaPhone && !embedded" type="button" v-tooltip="ctrans('Make it a small window and go back to your page')" :aria-label="ctrans('Make it a small window and go back to your page')" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[var(--vx-head-muted,#4b5563)] transition duration-200 hover:bg-black/5" @click="shrink">
                <FontAwesomeIcon icon="fal fa-compress-alt" fixed-width aria-hidden="true" />
            </button>
            <button v-if="!fullScreen" v-tooltip="ctrans('Open full view')" class="p-2 text-[var(--chat-muted)] hover:text-[var(--chat-text)]" @click="emit('close'); router.visit(route('grp.chat.staff.show', conversation.ulid))">
                <FontAwesomeIcon icon="fal fa-expand-alt" fixed-width aria-hidden="true" />
            </button>
            <button v-if="!fullScreen" v-tooltip="ctrans('Minimize')" class="p-2 text-[var(--chat-muted)] hover:text-[var(--chat-text)]" @click="emit('minimise')">
                <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width aria-hidden="true" />
            </button>
            <button v-if="!embedded && !isDesk && conversation.type !== 'dm'" v-tooltip="ctrans('Leave this conversation for now')" class="p-2" :class="fullScreen ? 'text-gray-500 hover:text-gray-800' : 'text-[var(--chat-muted)] hover:text-[var(--chat-text)]'" @click="emit('close')">
                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
            </button>
        </div>

        <div v-if="callError" class="shrink-0 border-b border-gray-200 bg-white px-3 py-1.5 text-xs text-red-600" role="alert">{{ callError }}</div>
        <div
            v-if="liveCall && !isInThisCall && !embedded"
            class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 bg-[var(--app-accent-soft)] px-3 py-1.5 text-xs text-gray-700">
            <span class="flex min-w-0 items-center gap-1.5 truncate">
                <FontAwesomeIcon icon="fal fa-phone" class="text-[var(--app-accent-strong)]" fixed-width aria-hidden="true" />
                {{ liveCall.kind === "screen" ? ctrans(":name is sharing their screen", { name: liveCall.started_by_name }) : ctrans(":name started a call", { name: liveCall.started_by_name }) }}
            </span>
            <button
                type="button"
                class="flex shrink-0 items-center gap-1 rounded-md bg-green-600 px-2.5 py-1 font-medium text-white transition duration-200 hover:bg-green-700 disabled:opacity-50"
                :disabled="!!calls.joining"
                @click="calls.accept(liveCall, false)">
                {{ ctrans("Join") }}
            </button>
        </div>
        <div
            v-if="canToggleWatch"
            class="flex shrink-0 items-center justify-between gap-2 border-b px-3 py-1 text-xs"
            :class="fullScreen ? 'border-gray-200 bg-white text-gray-500' : 'border-[var(--chat-line)] bg-[var(--chat-bg)] text-[var(--chat-muted)]'">
            <span class="truncate">
                {{ conversation.is_watching ? ctrans("Watching: always in your chat list") : ctrans("Not watching: only listed when hidden chats are shown") }}
            </span>
            <button
                type="button"
                class="flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 ring-1 transition duration-200"
                :class="conversation.is_watching
                    ? (fullScreen ? 'bg-[var(--app-accent)] text-[var(--app-accent-text)] ring-transparent' : 'bg-[var(--chat-accent)] text-white ring-transparent')
                    : (fullScreen ? 'ring-gray-200 hover:bg-gray-50' : 'ring-[var(--chat-line)] hover:text-[var(--chat-text)]')"
                @click="store.toggleWatch(conversation.ulid)">
                <FontAwesomeIcon :icon="conversation.is_watching ? 'fal fa-eye' : 'fal fa-eye-slash'" fixed-width aria-hidden="true" />
                {{ conversation.is_watching ? ctrans("Watching") : ctrans("Watch") }}
            </button>
        </div>

        <div
            v-if="taskInfo && !embedded && (taskInfo.description || taskInfo.model_label)"
            class="shrink-0 border-b text-xs"
            :class="fullScreen ? 'border-gray-200 bg-white text-gray-600' : 'border-[var(--chat-line)] bg-[var(--chat-bg)] text-[var(--chat-muted)]'">
            <button
                type="button"
                class="flex w-full items-center gap-2 px-3 py-1 text-left"
                :aria-expanded="isDescriptionOpen"
                @click="isDescriptionOpen = !isDescriptionOpen">
                <FontAwesomeIcon icon="fal fa-chevron-right" fixed-width class="shrink-0 text-[10px] transition-transform" :class="isDescriptionOpen && 'rotate-90'" aria-hidden="true" />
                <span class="shrink-0 font-medium" :class="fullScreen ? 'text-gray-700' : 'text-[var(--chat-text)]'">{{ ctrans("Description") }}</span>
                <span v-if="!isDescriptionOpen" class="min-w-0 truncate opacity-80">{{ taskInfo.description || taskInfo.model_label }}</span>
            </button>
            <div v-if="isDescriptionOpen" class="max-h-40 overflow-y-auto px-3 pb-2 pl-8 [scrollbar-width:thin]">
                <p v-if="taskInfo.description" class="whitespace-pre-line break-words" :class="fullScreen ? 'text-gray-700' : 'text-[var(--chat-text)]'">{{ taskInfo.description }}</p>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <a v-if="taskInfo.model_label" :href="taskInfo.model_url ?? undefined" class="inline-flex items-center gap-1" :class="taskInfo.model_url ? (fullScreen ? 'text-[var(--app-accent-strong)] hover:underline' : 'text-[var(--chat-accent)] hover:underline') : ''">
                        <FontAwesomeIcon icon="fal fa-link" fixed-width aria-hidden="true" />{{ taskInfo.model_label }}
                    </a>
                    <a v-if="conversation.context_url" :href="conversation.context_url" class="inline-flex items-center gap-1" :class="fullScreen ? 'text-[var(--app-accent-strong)] hover:underline' : 'text-[var(--chat-accent)] hover:underline'">
                        <FontAwesomeIcon icon="fal fa-external-link" fixed-width aria-hidden="true" />{{ ctrans("Open :reference", { reference: taskInfo.reference }) }}
                    </a>
                </div>
            </div>
        </div>

        <div v-if="isTaskClosed && !embedded" class="flex shrink-0 items-center gap-2 border-b border-gray-200 bg-gray-50 px-3 py-1.5 text-xs text-gray-600">
            <FontAwesomeIcon v-if="taskInfo?.status_icon" :icon="taskInfo.status_icon.icon" :class="taskInfo.status_icon.class" fixed-width aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate">{{ ctrans(":reference is :status", { reference: taskInfo!.reference, status: (taskInfo!.status_label ?? ctrans("closed")).toLowerCase() }) }}</span>
            <button type="button" class="shrink-0 rounded-md bg-white px-2 py-0.5 font-medium text-gray-700 ring-1 ring-gray-300 transition duration-200 hover:bg-gray-100 disabled:opacity-50" :disabled="isEndingChat" @click="endChat">
                {{ ctrans("End chat") }}
            </button>
        </div>

        <StaffTaskSubtaskProgress v-if="taskInfo?.subtasks.length && !embedded" :subtasks="taskInfo.subtasks" @opened="refreshTaskInfo" />

        <div v-if="showsTabs" class="verba-head-tabs flex shrink-0 items-center gap-x-1 border-b px-3" :class="isDesk ? 'border-[var(--vx-head-line,#e5e7eb)] bg-[var(--vx-head-bg,#ffffff)]' : 'border-gray-200'" role="tablist" :aria-label="ctrans('Conversation views')">
            <button
                v-for="tab in [{ key: 'messages', label: ctrans('Messages'), icon: 'fal fa-comment-dots' }, { key: 'files', label: ctrans('Files & links'), icon: 'fal fa-folder' }, ...(isDeskWithHistory ? [{ key: 'history', label: ctrans('History'), icon: 'fal fa-history' }] : [])]"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.key"
                class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-2.5 py-1.5 text-[13px] font-semibold transition-colors"
                :class="isDesk
                    ? (activeTab === tab.key ? 'border-[var(--vx-head-accent,var(--app-accent))] text-[var(--vx-head-text,#1d1c1d)]' : 'border-transparent text-[var(--vx-head-muted,#616061)] hover:text-[var(--vx-head-text,#1d1c1d)]')
                    : (activeTab === tab.key ? 'border-[var(--app-accent)] text-[#1d1c1d] night:text-gray-900' : 'border-transparent text-[#616061] night:text-gray-500 hover:text-[#1d1c1d] night:hover:text-gray-900')"
                @click="activeTab = tab.key as 'messages' | 'files' | 'history'">
                <FontAwesomeIcon :icon="tab.icon" fixed-width aria-hidden="true" />{{ tab.label }}
            </button>
            <ChatSearchButton :label="ctrans('Search in this chat')" :is-open="isSearchOpen" @toggle="toggleSearch" />
        </div>
        </div>

        <ConversationSearch
            v-if="isSearchOpen && showsTabs"
            :key="'search-' + conversation.ulid"
            :find="findMessages"
            :jump="jumpToResult"
            :detached="floatsHeader"
            @close="isSearchOpen = false" />

        <DeskHistoryPanel
            v-if="showsTabs && isDeskWithHistory && activeTab === 'history'"
            :conversation="conversation"
            class="min-h-0 flex-1" />

        <FilesAndLinksPanel
            v-if="showsTabs && hasOpenedFiles"
            v-show="activeTab === 'files'"
            :url="route('grp.chat.staff.conversations.files-links', { staffConversation: conversation.ulid })"
            :kinds="['all', 'media', 'links']"
            class="min-h-0 flex-1"
            @jump="showMessage" />

        <div v-if="opsNoticeHere" v-show="activeTab === 'messages'" class="flex shrink-0 items-center gap-x-3 bg-red-600 px-4 py-3 text-sm font-semibold text-white" role="alert">
            <FontAwesomeIcon icon="fal fa-lock" class="text-lg text-white" fixed-width aria-hidden="true" />
            <span class="flex-1">{{ opsNoticeText }}</span>
            <VerbaConnectTicketButton :join="opsJoin!" on-red />
            <Button type="white" class="!font-semibold !text-red-700" :label="ctrans('Connect now')" @click="isOpsJoinOpen = true" />
        </div>
        <div v-if="opsLockedHere" v-show="activeTab === 'messages'" class="flex flex-1 flex-col items-center justify-center gap-y-3 bg-gray-50 px-6 py-10 text-center" role="alert">
            <FontAwesomeIcon icon="fal fa-lock" class="text-3xl text-red-500" fixed-width aria-hidden="true" />
            <template v-if="opsRehearsalHere">
                <p class="max-w-lg text-2xl font-bold text-red-600">{{ opsDeadlineLabel ? ctrans("From :date, V·Ops is closed until you connect", { date: opsDeadlineLabel }) : ctrans("Soon V·Ops is closed until you connect") }}</p>
                <p class="max-w-sm text-sm text-gray-600">{{ ctrans("This is how it will look. Connect your Slack to Verba now, it takes a minute, and nothing stops for you.") }}</p>
            </template>
            <template v-else>
                <p class="text-base font-semibold text-gray-900">{{ ctrans("Connect your Slack to Verba to use V·Ops") }}</p>
                <p class="max-w-sm text-sm text-gray-600">{{ ctrans("Messages and task buttons open again as soon as you connect. It takes a minute.") }}</p>
            </template>
            <div class="flex items-center gap-x-4">
                <VerbaConnectTicketButton :join="opsJoin!" />
                <Button v-if="opsRehearsalHere" type="tertiary" :label="ctrans('Not now')" @click="skipRehearsal" />
                <Button type="secondary" :label="ctrans('Connect now')" @click="isOpsJoinOpen = true" />
            </div>
            <Dialog v-model:visible="isOpsJoinOpen" modal :header="ctrans('Join Verba')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '95vw' }">
                <VerbaJoinCard :join="opsJoin!" :return-chat="conversation.ulid" no-later />
            </Dialog>
        </div>
        <!-- Messages -->
        <div v-show="activeTab === 'messages' && !opsLockedHere" ref="messagesContainer" class="flex-1 overflow-y-auto overscroll-contain py-2" :class="isDesk ? 'text-[#1d1c1d] night:text-gray-900 [scrollbar-color:var(--vx-heat-2,#907390)_transparent] [scrollbar-width:thin]' : 'px-3'" :style="floatsHeader ? undefined : wallpaperStyle(conversation.wallpaper)" @scroll="onScroll">
            <div v-if="isLoadFailed" class="flex h-full flex-col items-center justify-center gap-3 px-5 text-center text-sm text-gray-600" role="alert">
                {{ ctrans("The messages could not be loaded, try again") }}
                <Button type="tertiary" class="bg-white" :label="ctrans('Retry')" @click="retryLoading">
                    <template #icon><FontAwesomeIcon icon="fal fa-redo" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
            <div v-else-if="isLoadingFirstMessages && isDesk" class="space-y-5 px-5 py-2" :aria-label="ctrans('Loading…')" aria-busy="true">
                <div v-for="row in 5" :key="'desk-skeleton-' + row" class="flex items-start gap-2">
                    <span class="skeleton h-9 w-9 shrink-0 rounded-lg" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <span class="skeleton block h-3 w-28 rounded" />
                        <span class="skeleton block h-3 max-w-md rounded" :class="row % 2 ? 'w-3/4' : 'w-1/2'" />
                    </div>
                </div>
            </div>
            <div v-else-if="isLoadingFirstMessages" class="space-y-3 py-2" :aria-label="ctrans('Loading…')" aria-busy="true">
                <div v-for="(side, row) in ['left', 'right', 'left', 'right']" :key="'message-skeleton-' + row" class="flex items-end gap-2" :class="side === 'right' ? 'justify-end' : 'justify-start'">
                    <span v-if="side === 'left' && isGroupChat" class="skeleton h-7 w-7 shrink-0 rounded-full" />
                    <span class="skeleton h-9 rounded-lg" :class="row % 2 ? 'w-32' : 'w-48'" />
                </div>
            </div>
            <div v-else-if="hasNoMessages" class="flex h-full flex-col items-center justify-center gap-1 text-center text-sm text-gray-400">
                <FontAwesomeIcon icon="fal fa-comments" class="text-2xl text-gray-300" fixed-width aria-hidden="true" />
                {{ ctrans("No messages yet") }}
                <span v-if="!isVerbaPhone" class="text-xs">{{ ctrans("Say hello, or tap a quick reply below") }}</span>
            </div>
            <div v-if="slack.isFailed.value" class="flex items-center justify-center gap-2 px-5 py-2 text-xs text-gray-600" role="alert">
                {{ ctrans("The Slack messages could not be loaded, try again") }}
                <button type="button" class="font-medium underline hover:text-gray-900" @click="slack.load()">{{ ctrans("Retry") }}</button>
            </div>
            <template v-for="(message, messageIndex) in messages" :key="message.id">
            <p v-for="line in memberGroups[messageIndex]" :key="line.key" class="py-1 text-center text-xxs text-gray-500">{{ line.text }}</p>
            <template v-for="slackMessage in slackGroups[messageIndex]" :key="'slack-' + slackMessage.id">
            <div v-if="dayStarts.has('slack-' + slackMessage.id)" class="flex items-center gap-x-2 py-2" :class="isMini ? '' : 'px-4'" role="separator">
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
                <span class="whitespace-nowrap rounded-full border border-gray-200 bg-white px-2.5 py-0.5 text-xxs font-medium text-gray-600">{{ dayStarts.get('slack-' + slackMessage.id) }}</span>
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
            </div>
            <div :class="isMini ? 'mt-1.5' : 'px-4'" :data-slack-ts="slackMessage.ts">
                <SlackMessageRow in-direct-chat :mini="isMini" :message="slackMessage" :channel="slack.channel.value" :channel-links="{}" :bubble="slackBubble(slackMessage)" :on-wallpaper="isWallpapered" @open-thread="openSlackThreadTs = $event" @resend="resendSlack" />
            </div>
            </template>
            <div v-if="dayStarts.has('message-' + message.id)" class="flex items-center gap-x-2 py-2" :class="isMini ? '' : 'px-4'" role="separator">
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
                <span class="whitespace-nowrap rounded-full border border-gray-200 bg-white px-2.5 py-0.5 text-xxs font-medium text-gray-600">{{ dayStarts.get('message-' + message.id) }}</span>
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
            </div>
            <div
                :data-message-id="message.id"
                class="flex transition-colors duration-700"
                :class="isDesk
                    ? ['group relative px-5', onRight(message) && !message.call && 'flex-row-reverse', bubbles ? '' : isWallpapered ? 'hover:bg-black/[0.04]' : 'hover:bg-[#f8f8f8] night:hover:bg-gray-100', highlightedMessageId === message.id && '!bg-amber-100/70', message.call ? 'justify-center py-1' : startsRun(messageIndex) ? 'mt-2 pt-1 pb-0.5' : 'py-0.5']
                    : [
                        message.call ? 'justify-center' : message.user_id === myId ? 'justify-end' : 'justify-start',
                        messageIndex === 0 ? '' : isGroupChat && !startsRun(messageIndex) ? 'mt-0.5' : 'mt-2.5',
                    ]"
            >
            <div v-if="message.call" class="flex items-center gap-1.5 rounded-full px-3 py-1 text-xs text-gray-600" :class="isWallpapered ? 'bg-white shadow-sm' : 'bg-gray-100'">
                <FontAwesomeIcon :icon="message.call.outcome === 'answered' ? 'fal fa-phone' : 'fal fa-phone-slash'" :class="message.call.outcome === 'missed' && message.call.started_by_user_id !== myId ? 'text-red-500' : 'text-gray-400'" fixed-width aria-hidden="true" />
                <span v-tooltip="message.call.joined.length > 1 ? message.call.joined.join(', ') : undefined">{{ callEntryText(message.call) }}</span>
                <span v-if="isGroupChat || message.call.started_by_user_id !== myId" class="text-gray-400">· {{ authorName(message) }}</span>
                <span class="text-gray-400">· {{ useFormatTime(message.created_at, { formatTime: 'hm' }) }}</span>
            </div>
            <div v-else-if="isDesk" class="w-9 shrink-0" :class="onRight(message) ? 'ml-2' : 'mr-2'">
                <StaffProfileTrigger v-if="startsRun(messageIndex)" :user-id="profileUserId(message)">
                    <span class="relative inline-flex">
                        <TicketUserAvatar :name="authorName(message)" :avatar="senderAvatar(message)" size="lg" square />
                        <StaffPresenceDot class="absolute -bottom-0.5 -right-0.5" :user-id="message.user_id" />
                    </span>
                </StaffProfileTrigger>
                <span v-else class="block pt-0.5 text-xs leading-5 text-[#616061] night:text-gray-500 opacity-0 group-hover:opacity-100" :class="onRight(message) ? 'text-left' : 'text-right'">{{ useFormatTime(message.created_at, { formatTime: 'HH:mm' }) }}</span>
            </div>
            <div v-else-if="isGroupChat && message.user_id !== myId" class="mr-1.5 w-7 shrink-0">
                <TicketUserAvatar
                    v-if="startsRun(messageIndex)"
                    v-tooltip="authorName(message)"
                    :name="authorName(message)"
                    :avatar="senderAvatar(message)"
                    size="md" />
            </div>
            <div
                v-if="!message.call"
                class="flex min-w-0 flex-1 flex-col"
                :class="isDesk ? (bubbles ? ['flex-none items-start rounded-lg px-3 py-1.5 shadow-sm', isMine(message) ? 'max-w-[85%]' : 'max-w-[85%] md:max-w-[min(85%,calc(100%_-_17rem))]', isMine(message) ? 'verba-own-bubble bg-[var(--vx-own-bubble-custom,var(--vx-own-bubble,var(--app-accent-soft)))]' : isWallpapered ? 'bg-white' : 'bg-gray-100'] : 'items-start') : ['group', message.user_id === myId ? 'items-end' : 'items-start']"
            >
                <div v-if="isDesk && startsRun(messageIndex)" class="verba-message-head flex flex-wrap items-baseline gap-x-2">
                    <StaffProfileTrigger :user-id="profileUserId(message)">
                        <span class="font-black text-[#1d1c1d] night:text-gray-900" :class="profileUserId(message) && 'hover:underline'">{{ authorName(message) }}</span>
                    </StaffProfileTrigger>
                    <StaffStatusEmoji :user-id="message.user_id" />
                    <span class="text-xs text-[#616061] night:text-gray-500 hover:underline" v-tooltip="useFormatTime(message.created_at, { formatTime: 'hm' })">{{ useFormatTime(message.created_at, { formatTime: 'HH:mm' }) }}</span>
                    <template v-if="isMine(message)">
                        <FontAwesomeIcon v-if="lastOfRun(messageIndex).client_status === 'sending'" v-tooltip="ctrans('Sending')" icon="fal fa-check" class="self-center text-xxs text-gray-400" fixed-width :aria-label="ctrans('Sending')" />
                        <button
                            v-else-if="!lastOfRun(messageIndex).client_status"
                            type="button"
                            v-tooltip="ticksTooltip(lastOfRun(messageIndex))"
                            :aria-label="ticksTooltip(lastOfRun(messageIndex))"
                            class="verba-ticks self-center rounded text-xxs leading-none transition duration-200"
                            :class="[isWallpapered ? 'text-gray-600' : 'text-gray-400', isGroupChat ? 'cursor-pointer hover:bg-gray-100 active:!bg-gray-200' : 'cursor-default']"
                            @click.stop="openReadInfo($event, lastOfRun(messageIndex))">
                            <StaffMessageTicks :state="tickOf(lastOfRun(messageIndex))" />
                        </button>
                    </template>
                </div>
                <p v-if="pinError?.id === message.id" class="mb-0.5 text-xs text-red-600" role="alert">{{ pinError.text }}</p>
                <p v-if="message.is_pinned" class="mb-0.5 flex items-center gap-x-1 font-medium text-amber-700" :class="isDesk ? 'text-[12px]' : 'text-xxs'">
                    <FontAwesomeIcon icon="fal fa-thumbtack" class="text-[0.9em]" fixed-width aria-hidden="true" />{{ ctrans("Pinned") }}
                </p>
                <p v-if="message.is_forwarded" class="verba-forwarded mb-0.5 flex items-center gap-x-1 italic opacity-70" :class="isDesk ? 'text-[12px]' : 'text-xxs'">
                    <FontAwesomeIcon icon="fal fa-share" class="text-[0.9em]" fixed-width aria-hidden="true" />{{ ctrans("Forwarded") }}
                </p>
                <button
                    v-if="replyQuoteOf(message)"
                    type="button"
                    class="verba-reply-quote mb-1 block w-full max-w-full rounded-md border-l-[3px] border-[var(--app-accent)] bg-black/[0.04] px-2 py-1 text-left hover:bg-black/[0.07] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
                    :class="isDesk ? 'text-[13px]' : 'max-w-[80%] text-xs'"
                    :aria-label="ctrans('Show the message from :name', { name: nameFor(replyQuoteOf(message)!.user_id, replyQuoteOf(message)!.user_name) ?? '' })"
                    @click="showMessage({ message_id: replyQuoteOf(message)!.id })">
                    <span class="verba-reply-author block truncate font-semibold text-[var(--app-accent-strong)]">{{ replyQuoteOf(message)!.user_id === myId ? ctrans("You") : nameFor(replyQuoteOf(message)!.user_id, replyQuoteOf(message)!.user_name) }}</span>
                    <span class="line-clamp-2 break-words opacity-80">{{ replyQuoteOf(message)!.text || ctrans("Message") }}</span>
                </button>

                <div class="flex w-full items-end gap-x-1" :class="!isDesk && message.user_id === myId ? 'flex-row-reverse' : ''">
                    <div
                        class="relative"
                        :class="isDesk
                            ? ['max-w-full text-[15px] leading-[1.46668] text-[#1d1c1d] night:text-gray-900', message.client_status === 'failed' && 'opacity-60']
                            : [
                                'max-w-[80%] rounded-lg',
                                fullScreen ? 'text-[15px] leading-[1.46668]' : 'text-sm',
                                message.gif_url ? 'p-1' : 'px-3 py-2',
                                message.user_id === myId ? 'verba-own-bubble bg-[var(--vx-own-bubble-custom,var(--vx-own-bubble,var(--app-accent-soft)))]' : theirBubbleClass,
                                message.client_status === 'failed' && 'opacity-60 ring-1 ring-red-400',
                                isGroupChat && startsRun(messageIndex) && (message.user_id === myId ? 'rounded-tr-sm' : 'rounded-tl-sm'),
                            ]"
                        v-tooltip="!isDesk && isGroupChat && !endsRun(messageIndex) ? { content: useFormatTime(message.created_at, { formatTime: 'hm' }), placement: message.user_id === myId ? 'left' : 'right' } : undefined"
                        @mouseenter="reactsOnHover && !message.client_status && (activeReactionFor = message.id)"
                        @mouseleave="reactsOnHover && (activeReactionFor = null)"
                        @click="!reactsOnHover && !message.client_status && (activeReactionFor = activeReactionFor === message.id ? null : message.id)"
                    >
                        <div v-if="!isDesk && isGroupChat && message.user_id !== myId && startsRun(messageIndex)" class="mb-0.5 text-xs font-medium whitespace-nowrap" :class="senderNameClass(message.user_id)">
                            <span v-tooltip="authorName(message)" class="cursor-default">{{ shortSenderName(authorName(message)) }}</span>
                        </div>
                        <Image v-if="message.image" :src="message.image" alt="" image-cover class="max-w-[220px] rounded mb-1" />
                        <template v-if="message.voice">
                            <div class="flex flex-wrap items-center gap-x-2" :class="isDesk && 'py-0.5'">
                                <VoiceMessage
                                    :url="message.voice.url"
                                    :duration="message.voice.duration"
                                    :listened="voiceListened(message)"
                                    @play="store.markVoiceListened(message, myId)" />
                                <button v-if="hasTranscript(message)" type="button" class="text-xs opacity-60 hover:opacity-100 hover:underline" @click.stop="showTranscript[message.id] = !showTranscript[message.id]">{{ showTranscript[message.id] ? ctrans("Hide transcript") : ctrans("Transcript") }}</button>
                            </div>
                            <p v-if="message.voice.status === 'transcribing' && Date.now() - Date.parse(message.created_at) < 600000" class="mt-1 flex items-center gap-1 text-xs opacity-70"><LoadingIcon /> {{ ctrans("Writing out what was said…") }}</p>
                        </template>
                        <div v-if="message.gif_url" class="relative">
                            <div
                                v-if="gifState[message.gif_url] !== 'loaded'"
                                class="flex h-[150px] w-[200px] max-w-full items-center justify-center rounded text-xs"
                                :class="[gifState[message.gif_url] === 'failed' ? 'bg-black/5' : 'animate-pulse', !isDesk && message.user_id === myId ? 'bg-white/20' : 'bg-gray-200']">
                                <span v-if="gifState[message.gif_url] === 'failed'" class="opacity-70">{{ ctrans("GIF unavailable") }}</span>
                            </div>
                            <img
                                v-if="gifState[message.gif_url] !== 'failed'"
                                :src="message.gif_url"
                                alt="GIF"
                                class="max-w-full rounded max-h-[240px]"
                                :class="gifState[message.gif_url] !== 'loaded' && 'pointer-events-none absolute inset-0 opacity-0'"
                                @load="gifState[message.gif_url] = 'loaded'"
                                @error="gifState[message.gif_url] = 'failed'" />
                        </div>
                        <div v-else-if="editingId === message.id" class="mt-0.5 w-full min-w-[16rem]">
                            <DeskMessageEditor
                                :ref="(box) => (editBox = box as InstanceType<typeof DeskMessageEditor> | null)"
                                v-model="editDraft"
                                verba-tokens
                                styled-content
                                labelled-links
                                class="w-full"
                                :disabled="changing"
                                :people="mentionPeople"
                                :placeholder="ctrans('Edit message')"
                                @keydown.esc.prevent="cancelEdit"
                                @submit="saveEdit(message)" />
                            <div class="mt-1 flex items-center gap-x-2">
                                <Button type="tertiary" size="xxs" :label="ctrans('Cancel')" :disabled="changing" @click="cancelEdit">
                                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                                </Button>
                                <Button type="primary" size="xxs" :label="ctrans('Save')" :loading="changing" @click="saveEdit(message)">
                                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                                </Button>
                                <span v-if="!isVerbaPhone" class="text-xxs text-gray-400">{{ ctrans("Enter to save, Esc to cancel") }}</span>
                            </div>
                            <p v-if="changeError?.id === message.id" class="mt-1 text-xs text-red-600" role="alert">{{ changeError.text }}</p>
                        </div>
                        <div v-else-if="messageText(message) && (!message.voice || showTranscript[message.id])" class="whitespace-pre-wrap break-words"><SlackNodes v-if="nodesOf(message)" :nodes="nodesOf(message)!" :tone="bodyTone(message)" :not-told="notToldIn(message)" /><span v-else v-html="renderBody(message, messageText(message))" /><span v-if="message.is_edited" class="ml-1 text-xs opacity-60">({{ ctrans("edited") }})</span></div>
                        <button
                            v-if="!message.gif_url && hasTranslation(message) && (!message.voice || showTranscript[message.id])"
                            class="text-xxs underline opacity-70 mt-1"
                            :class="isDesk ? 'text-[#616061] night:text-gray-500' : message.user_id === myId ? 'opacity-70' : 'text-gray-500'"
                            @click="flippedTranslations[message.id] = !flippedTranslations[message.id]"
                        >
                            {{ isShowingTranslation(message) ? ctrans('original') : ctrans('translated') }}
                        </button>
                        <SlackMessageFiles v-if="message.file || message.attachments?.length" :files="message.file ? [message.file] : message.attachments!" :class="messageText(message) || message.voice || message.gif_url ? 'mt-1' : '!mt-0'" />
                        <MessageAlertCard v-if="message.alert" :key="`alert-${message.id}`" :alert="message.alert" :flat="isDesk" :note-html="message.alert.resolution_note ? renderBody(message, message.alert.resolution_note) : ''" />

                        <div v-if="!isDesk && activeReactionFor === message.id" class="absolute z-10" :class="[message.user_id === myId ? 'right-0' : 'left-0', messageIndex === 0 ? 'top-full pt-1.5' : 'bottom-full pb-1.5']">
                            <div class="flex gap-x-1 rounded-full border border-gray-200 bg-white px-2 py-1 shadow">
                                <button v-for="emoji in REACTION_EMOJIS" :key="emoji" class="text-base leading-none p-1" @click="toggleReaction(message, emoji)">
                                    {{ emoji }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <button v-if="!isDesk && !message.client_status" class="opacity-0 group-hover:opacity-100 text-xxs text-gray-400 px-1" @click="setReply(message)">
                        {{ ctrans('reply') }}
                    </button>
                    <button v-if="!isDesk && canCreateTaskFrom(message)" class="opacity-0 group-hover:opacity-100 text-xxs text-gray-400 px-1" @click="taskFromMessage(message)">
                        {{ ctrans('task') }}
                    </button>
                    <button v-if="!isDesk && canCopy(message)" class="opacity-0 group-hover:opacity-100 text-xxs text-gray-400 px-1" @click="recordDialogs?.open('ticket', message.id)">
                        {{ ctrans('ticket') }}
                    </button>
                </div>

                <MessageAssistantStatus :key="`assistant-${message.id}`" :message="message" />
                <MessageRecordChips v-if="!message.client_status" source="verba" :message-id="message.id" />
                <MessageRecordCards v-if="!message.client_status" source="verba" :message-id="message.id" :content="messageText(message)" />
                <TransitionGroup tag="div" name="reaction-pop" class="verba-reactions flex flex-wrap gap-1 mt-0.5 empty:hidden">
                    <button
                        v-for="[emoji, userIds] in reactionEntries(message)"
                        :key="emoji"
                        type="button"
                        class="flex items-center border transition"
                        :class="isDesk
                            ? ['h-6 gap-x-1 rounded-xl px-1.5 text-xs', hasMyReaction(message, emoji) ? 'border-[#1d9bd1] bg-[#e8f5fa] night:bg-[#62a9e6]/15 text-[#1264a3] night:text-[#62a9e6]' : 'border-transparent bg-[#1d1c1d0f] night:bg-[rgb(233_235_238/0.10)] text-[#1d1c1d] night:text-gray-900 hover:border-[#1d1c1d80] night:hover:border-[rgb(233_235_238/0.40)] hover:bg-white']
                            : ['gap-x-0.5 rounded-full px-1.5 py-0.5 text-xxs hover:border-[var(--app-accent-muted)]', hasMyReaction(message, emoji) ? 'bg-[var(--vx-own-bubble-custom,var(--vx-own-bubble,var(--app-accent-soft)))] border-[var(--app-accent-muted)]' : 'bg-gray-50 border-gray-200']"
                        :title="hasMyReaction(message, emoji) ? ctrans('Remove reaction') : ctrans('React with :emoji', { emoji })"
                        @click="toggleReaction(message, emoji)"
                    >
                        <EmojiGlyph :emoji="emoji" /> {{ (userIds as number[]).length }}
                    </button>
                </TransitionGroup>

                <div v-if="isDesk ? message.client_status === 'failed' : showsMessageMeta(message, messageIndex)" class="mt-0.5 flex items-center gap-1 text-xxs" :class="isWallpapered ? 'text-gray-600' : 'text-gray-400'">
                    <template v-if="message.client_status === 'failed'">
                        <span class="flex items-center gap-1 font-medium text-red-600">
                            <FontAwesomeIcon icon="fal fa-exclamation-circle" fixed-width aria-hidden="true" />
                            {{ ctrans("Not sent") }}
                        </span>
                        <button type="button" class="rounded px-1 font-medium text-red-600 underline hover:text-red-700" @click="store.retrySend(message)">{{ ctrans("Retry") }}</button>
                        <button type="button" class="rounded px-1 text-gray-400 hover:text-gray-600" @click="store.discardFailed(message)">{{ ctrans("Discard") }}</button>
                    </template>
                    <template v-else>
                        <span v-if="!isDesk">{{ useFormatTime(message.created_at, { formatTime: 'hm' }) }}</span>
                        <template v-if="isMine(message)">
                            <FontAwesomeIcon v-if="message.client_status === 'sending'" v-tooltip="ctrans('Sending')" icon="fal fa-check" class="text-gray-400" fixed-width :aria-label="ctrans('Sending')" />
                            <button
                                v-else
                                type="button"
                                v-tooltip="ticksTooltip(message)"
                                :aria-label="ticksTooltip(message)"
                                class="verba-ticks rounded leading-none transition duration-200"
                                :class="isGroupChat ? 'cursor-pointer hover:bg-gray-100 active:!bg-gray-200' : 'cursor-default'"
                                @click.stop="openReadInfo($event, message)">
                                <StaffMessageTicks :state="tickOf(message)" />
                            </button>
                        </template>
                    </template>
                </div>
            </div>
            <div
                v-if="isDesk && !message.call && !message.client_status"
                class="z-10 group-hover:block group-focus-within:block"
                :class="[bubbles ? ['absolute -top-4 right-4 md:relative md:right-auto md:top-auto md:h-0 md:w-0 md:self-center', onRight(message) ? 'md:mr-2' : 'md:ml-2'] : 'absolute -top-4 right-4', activeReactionFor === message.id ? 'block' : 'hidden']">
                <DeskMessageToolbar
                    :class="bubbles && ['md:absolute md:top-0 md:-translate-y-1/2', onRight(message) ? 'md:right-0' : 'md:left-0']"
                    :can-react="!message.client_status"
                    :mine="myReactionsOf(message)"
                    :reply-label="message.client_status ? null : ctrans('Reply')"
                    :menu="deskMenuOf(message)"
                    @react="toggleReaction(message, $event)"
                    @add-reaction="openReactionPicker($event, message)"
                    @reply="setReply(message)" />
            </div>
            </div>
            </template>
            <p v-for="line in memberGroups[messages.length]" :key="line.key" class="py-1 text-center text-xxs text-gray-500">{{ line.text }}</p>
            <template v-for="slackMessage in slackGroups[messages.length]" :key="'slack-' + slackMessage.id">
            <div v-if="dayStarts.has('slack-' + slackMessage.id)" class="flex items-center gap-x-2 py-2" :class="isMini ? '' : 'px-4'" role="separator">
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
                <span class="whitespace-nowrap rounded-full border border-gray-200 bg-white px-2.5 py-0.5 text-xxs font-medium text-gray-600">{{ dayStarts.get('slack-' + slackMessage.id) }}</span>
                <span class="h-px flex-1" :class="isWallpapered ? 'bg-black/10' : 'bg-gray-200'" />
            </div>
            <div :class="isMini ? 'mt-1.5' : 'px-4'" :data-slack-ts="slackMessage.ts">
                <SlackMessageRow in-direct-chat :mini="isMini" :message="slackMessage" :channel="slack.channel.value" :channel-links="{}" :bubble="slackBubble(slackMessage)" :on-wallpaper="isWallpapered" @open-thread="openSlackThreadTs = $event" @resend="resendSlack" />
            </div>
            </template>

            <div v-if="typingText" class="mb-1 mt-2 flex items-center gap-1.5 text-xs" :class="[isWallpapered ? 'text-gray-700' : 'text-gray-500', isDesk ? 'px-5' : 'px-3']" aria-live="polite">
                <span class="typing-dots" aria-hidden="true"><span /><span /><span /></span>
                {{ typingText }}
            </div>
            <div
                v-for="note in store.notesByUlid[conversation.ulid]"
                :key="note.id"
                class="text-center text-xxs text-gray-500 italic py-1 opacity-60"
            >
                {{ note.text }}
            </div>
        </div>

        <div v-if="openSlackThreadTs && slack.channel.value" class="absolute inset-0 z-20 flex bg-white shadow-lg" :class="isMini ? '[&>aside]:!w-full [&>aside]:!border-l-0' : 'md:left-auto'">
            <SlackThreadPanel :key="openSlackThreadTs" :channel-id="slack.channel.value.id" :channel="slack.channel.value" :ts="openSlackThreadTs" :channel-links="{}" :write="slack.channel.value.write" @close="openSlackThreadTs = null" @sent="slack.load()" />
        </div>

        <Popover v-if="isDesk" ref="reactionPicker" boundary="[data-chat-drop]" @hide="reactionPickerFor = null">
            <EmojiPicker with-custom @pick="onReactionPick" />
        </Popover>

        <Popover ref="readInfoPopover" @hide="readInfoMessage = null">
            <div class="w-60 text-sm">
                <p class="mb-1.5 flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-sky-600">
                    <FontAwesomeIcon icon="fal fa-check-double" fixed-width aria-hidden="true" />
                    {{ ctrans("Read by") }}
                </p>
                <ul v-if="readInfo.read.length" class="mb-3 space-y-1.5">
                    <li v-for="participant in readInfo.read" :key="participant.id" class="flex items-center gap-2">
                        <TicketUserAvatar :name="participant.name" :avatar="participant.avatar" size="sm" />
                        <span class="min-w-0 flex-1 truncate text-gray-800" :title="participant.name">{{ nameFor(participant.id, participant.name) }}</span>
                        <span class="shrink-0 text-xxs text-gray-400">{{ useFormatTime(participant.last_read_at!, { formatTime: 'hm' }) }}</span>
                    </li>
                </ul>
                <p v-else class="mb-3 text-xs text-gray-400">{{ ctrans("Nobody yet") }}</p>

                <template v-if="readInfo.received.length">
                    <p class="mb-1.5 flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-400">
                        <FontAwesomeIcon icon="fal fa-check-double" fixed-width aria-hidden="true" />
                        {{ ctrans("Received, not read yet") }}
                    </p>
                    <ul class="mb-3 space-y-1.5">
                        <li v-for="participant in readInfo.received" :key="participant.id" class="flex items-center gap-2">
                            <TicketUserAvatar :name="participant.name" :avatar="participant.avatar" size="sm" />
                            <span class="min-w-0 flex-1 truncate text-gray-700" :title="participant.name">{{ nameFor(participant.id, participant.name) }}</span>
                        </li>
                    </ul>
                </template>
                <template v-if="readInfo.unread.length">
                    <p class="mb-1.5 flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-400">
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                        {{ ctrans("Not received yet") }}
                    </p>
                    <ul class="space-y-1.5">
                        <li v-for="participant in readInfo.unread" :key="participant.id" class="flex items-center gap-2 opacity-70">
                            <TicketUserAvatar :name="participant.name" :avatar="participant.avatar" size="sm" />
                            <span class="min-w-0 flex-1 truncate text-gray-700" :title="participant.name">{{ nameFor(participant.id, participant.name) }}</span>
                        </li>
                    </ul>
                </template>
            </div>
        </Popover>

        <div v-if="conversation.slack_attached && slack.isLoaded.value && directRoute === 'aiku'" v-show="activeTab === 'messages'" class="flex shrink-0 items-center gap-x-2 border-t border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600">
            {{ slack.channel.value?.write?.reason ?? ctrans("This V·Desk continues in Slack. What you write here stays in Verba, so people in Slack do not see it.") }}
        </div>
        <div v-if="conversation.slack_direct_url && !showsSlack" v-show="activeTab === 'messages'" class="flex shrink-0 items-center gap-x-2 border-t border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600">
            <FontAwesomeIcon icon="fal fa-info-circle" class="text-gray-400" fixed-width aria-hidden="true" />
            <span class="flex-1">{{ ctrans("Your Slack messages with :name are in this chat in Verba.", { name: displayName }) }}</span>
            <Link :href="route('grp.chat.staff.show', conversation.ulid)" class="shrink-0 whitespace-nowrap font-medium text-gray-700 underline hover:text-gray-900">{{ ctrans("Open in Verba") }}</Link>
        </div>
        <div v-if="leftAt" v-show="activeTab === 'messages'" class="shrink-0 border-t border-gray-200 bg-gray-50 px-3 py-3 text-center text-xs text-gray-500" :style="fullScreen ? { paddingBottom: 'calc(0.75rem + env(safe-area-inset-bottom))' } : {}">
            <FontAwesomeIcon icon="fal fa-exclamation-circle" class="mr-1 text-gray-400" fixed-width aria-hidden="true" />
            {{ ctrans("You were taken off this on :date. You can read the chat up to then; you will see everything again if you are added back.", { date: useFormatTime(leftAt, { formatTime: 'hm' }) }) }}
        </div>

        <div v-else-if="dmJoin" v-show="activeTab === 'messages'" class="flex shrink-0 items-center gap-x-3 border-t border-gray-200 bg-gray-50 px-3 py-3 text-xs text-gray-600" role="status" :style="fullScreen ? { paddingBottom: 'calc(0.75rem + env(safe-area-inset-bottom))' } : {}">
            <FontAwesomeIcon icon="fal fa-lock" class="text-gray-400" fixed-width aria-hidden="true" />
            <span class="flex-1">{{ ctrans("To send direct messages, connect your Slack to Verba. It takes a minute.") }}</span>
            <Button type="secondary" size="xs" :label="ctrans('Connect')" @click="isDmJoinOpen = true" />
            <Dialog v-model:visible="isDmJoinOpen" modal :header="ctrans('Join Verba')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '95vw' }">
                <VerbaJoinCard :join="dmJoin" />
            </Dialog>
        </div>
        <template v-else-if="opsLockedHere" />
        <div v-else-if="conversation.is_alerts_feed && !parentMessage" v-show="activeTab === 'messages'" class="flex shrink-0 items-center gap-x-3 border-t border-gray-200 bg-gray-50 px-3 py-3 text-xs text-gray-600" role="status" :style="fullScreen ? { paddingBottom: 'calc(0.75rem + env(safe-area-inset-bottom))' } : {}">
            <FontAwesomeIcon icon="fal fa-lock" class="text-gray-400" fixed-width aria-hidden="true" />
            <span class="flex-1">{{ ctrans("Only Aiku posts here. Reply to an alert to talk about it.") }}</span>
        </div>
        <!-- Composer -->
        <div v-else v-show="activeTab === 'messages'" class="verba-composer border-t px-2 shrink-0" @focusin="askOpsJoin" :class="[isCompactQuick ? 'pt-1' : 'pt-2', isDesk ? 'border-[color:var(--vx-head-line,#e5e7eb)] bg-[var(--vx-head-bg,#f9fafb)]' : 'border-gray-200']" :style="fullScreen ? { paddingBottom: 'env(safe-area-inset-bottom)' } : {}">
            <div v-if="isShowingCachedMessages" class="relative h-0">
                <span class="absolute bottom-3 right-1 flex items-center gap-1 rounded-full border border-gray-200 bg-white/90 px-2 py-0.5 text-xxs text-gray-500 shadow-sm" role="status">
                    <LoadingIcon /> {{ ctrans("Fetching new messages…") }}
                </span>
            </div>
            <div v-if="parentMessage" class="flex items-center justify-between px-2 py-1 mb-1 rounded text-xs" :class="isDesk ? 'bg-[var(--vx-heat-0,#f3f4f6)] text-[color:var(--vx-head-text,#4b5563)]' : 'bg-gray-100 text-gray-600'">
                <span class="truncate"><span class="font-semibold">{{ parentMessage.user_id === myId ? ctrans("Replying to yourself") : ctrans("Replying to :name", { name: nameFor(parentMessage.user_id, parentMessage.user_name) }) }}</span>: {{ parentMessage.body || ctrans("Message") }}</span>
                <button class="ml-2 shrink-0" @click="clearReply">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                </button>
            </div>

            <div class="verba-quick flex items-center" :class="isCompactQuick ? 'gap-1 pb-1' : 'gap-1.5 pb-1.5'">
                <div class="flex flex-wrap flex-1" :class="isCompactQuick ? 'gap-1' : 'gap-1.5'">
                    <button
                        v-for="reply in quickReplies"
                        :key="reply"
                        class="rounded-full border whitespace-nowrap"
                        :class="[isCompactQuick ? 'inline-flex h-5 items-center px-2 text-xs leading-none' : fullScreen ? 'text-xs px-3 py-1.5' : 'text-xxs px-2 py-0.5', isDesk ? 'border-[color:var(--vx-heat-2,#9ca3af)] bg-white font-medium text-[color:color-mix(in_srgb,var(--vx-head-accent,#374151)_70%,black)] night:text-[color:color-mix(in_srgb,var(--vx-head-accent,var(--tone-ink-body))_70%,black)] night:text-[color:var(--tone-ink-body)] shadow-sm transition duration-150 hover:border-[color:var(--vx-heat-4,#6b7280)] hover:bg-[var(--vx-heat-0,#f3f4f6)] active:bg-[var(--vx-heat-1,#e5e7eb)] active:shadow-none' : 'border-gray-300 text-gray-700 hover:bg-gray-100']"
                        @click="sendQuickReply(reply)"
                    >
                        {{ reply }}
                    </button>
                    <button
                        v-for="suggestion in suggestedReplies"
                        :key="'suggested-' + suggestion"
                        type="button"
                        v-tooltip="ctrans('Puts this in the box, you send it')"
                        class="inline-flex h-5 items-center whitespace-nowrap rounded-full border border-dashed border-[color:var(--vx-heat-2,#9ca3af)] px-2 text-xs leading-none text-[color:var(--vx-head-muted,#4b5563)] transition duration-150 hover:bg-[var(--vx-heat-0,#f3f4f6)]"
                        @click="useSuggestion(suggestion)">
                        {{ suggestion }}
                    </button>
                </div>
                <div class="flex items-center gap-x-1 shrink-0">
                    <input ref="imageInput" type="file" multiple :accept="ATTACH_ACCEPT" class="hidden" @change="onImageSelect" />
                    <button
                        v-if="!isDesk || directRoute !== 'aiku'"
                        ref="gifButton"
                        v-tooltip="ctrans('Send a GIF')"
                        class="rounded-full border flex items-center justify-center"
                        :class="[isCompactQuick ? 'h-5 px-2 text-xs leading-none' : fullScreen ? 'h-8 min-w-[36px] text-xs' : 'h-[22px] min-w-[28px] px-1.5 text-xxs', isDesk ? 'border-[color:var(--vx-heat-2,#9ca3af)] bg-white font-medium text-[color:color-mix(in_srgb,var(--vx-head-accent,#374151)_70%,black)] night:text-[color:color-mix(in_srgb,var(--vx-head-accent,var(--tone-ink-body))_70%,black)] night:text-[color:var(--tone-ink-body)] shadow-sm transition duration-150 hover:border-[color:var(--vx-heat-4,#6b7280)] hover:bg-[var(--vx-heat-0,#f3f4f6)] active:bg-[var(--vx-heat-1,#e5e7eb)] active:shadow-none' : 'border-gray-300 text-gray-500 hover:bg-gray-100']"
                        @click.stop="showGifPicker = !showGifPicker; showEmojiPicker = false"
                    >
                        <span :class="fullScreen ? 'text-xs' : 'text-xxs'" class="font-medium">GIF</span>
                    </button>
                    <template v-if="!isDesk">
                        <button
                            ref="emojiButton"
                            v-tooltip="ctrans('Emoji')"
                            class="rounded-full border border-gray-300 text-gray-500 flex items-center justify-center hover:bg-gray-100"
                            :class="fullScreen ? 'h-8 min-w-[36px] text-xs' : 'h-[22px] min-w-[28px] px-1.5 text-xxs'"
                            @click.stop="showEmojiPicker = !showEmojiPicker; showGifPicker = false"
                        >
                            <FontAwesomeIcon icon="fal fa-smile" fixed-width aria-hidden="true" />
                        </button>
                        <button
                            class="rounded-full border border-gray-300 text-gray-500 flex items-center justify-center hover:bg-gray-100"
                            :class="fullScreen ? 'h-8 min-w-[36px] text-xs' : 'h-[22px] min-w-[28px] px-1.5 text-xxs'"
                            @click="pickImage"
                        >
                            <FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" />
                        </button>
                    </template>
                </div>
            </div>

            <div v-if="pendingFiles.length" class="mb-1.5 flex flex-wrap items-end gap-2 pt-1.5">
                <div v-for="(pending, index) in pendingFiles" :key="pending.file.name + index" class="relative">
                    <img v-if="pending.preview" :src="pending.preview" :alt="pending.file.name" class="h-16 w-16 object-cover rounded border border-gray-200" />
                    <span v-else class="flex h-16 max-w-[13rem] items-center gap-x-2 rounded border border-gray-200 bg-white pl-2 pr-4 text-xs text-gray-700">
                        <FontAwesomeIcon :icon="attachmentIconFor({ name: pending.file.name, url: '' }).icon" :class="attachmentIconFor({ name: pending.file.name, url: '' }).class" class="text-base" fixed-width aria-hidden="true" />
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-gray-800">{{ pending.file.name }}</span>
                            <span class="block text-xxs text-gray-500">{{ formatBytes(pending.file.size) }}</span>
                        </span>
                    </span>
                    <button class="absolute -top-1.5 -right-1.5 h-5 w-5 rounded-full bg-gray-800 text-white flex items-center justify-center" :aria-label="ctrans('Remove :name', { name: pending.file.name })" @click="removePendingFile(index)">
                        <FontAwesomeIcon icon="fal fa-times" size="xs" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <span class="pb-0.5 text-xxs text-gray-500">{{ pendingFiles.length }}/{{ MAX_ATTACHMENTS }}</span>
            </div>
            <p v-if="attachError" class="pb-1 text-xs text-red-600" role="alert">{{ attachError }}</p>

            <p v-if="unsentVoice" class="pb-1 text-xs text-red-600" role="alert">
                {{ unsentVoice.problem }}
                <button type="button" class="font-semibold underline" @click="deliverVoice(unsentVoice)">{{ ctrans("Try again") }}</button>
                <button type="button" class="ml-2 underline" @click="dropUnsentVoice(unsentVoice.key)">{{ ctrans("Delete") }}</button>
            </p>
            <div class="relative flex items-end gap-x-2 pb-2" @keydown.capture="polishAndSendOnShortcut">
                <div v-if="showGifPicker" ref="gifPickerContainer" class="absolute bottom-full left-0 mb-1 z-20" :class="fullScreen ? 'w-full max-w-md' : ''">
                    <GifPicker class="w-full" @pick="pickGif" @close="showGifPicker = false" />
                </div>
                <div v-if="showEmojiPicker" ref="emojiPickerContainer" class="absolute bottom-full left-0 mb-1 z-20">
                    <EmojiPicker with-custom @pick="pickEmoji" />
                </div>
                <DeskMessageEditor
                    v-if="directRoute === 'aiku'"
                    ref="composer"
                    v-model="newMessage"
                    verba-tokens
                    styled-content
                    labelled-links
                    class="min-w-0 flex-1"
                    :placeholder="isVerbaPhone ? ctrans('Message :name', { name: displayName }) : ctrans('Write a message…')"
                    :people="mentionPeople"
                    :can-send="!!pendingImage"
                    :sending="isMessageTooLong"
                    :attach-label="ctrans('Attach a picture or file')"
                    voice
                    @voice="sendVoice"
                    @attach="pickImage"
                    @submit="sendCurrent"
                    @paste="onPaste">
                    <template #actions>
                        <PolishMessageButton v-if="isVerbaPhone && showsSlack" v-model="newMessage" class="verba-polish" icon-only channel="verba" @feedback="polishFeedback = $event" />
                        <button ref="phoneGifButton" type="button" class="verba-gif flex h-7 w-7 items-center justify-center rounded text-xs font-semibold text-[color:var(--vx-head-muted,#6b7280)] hover:bg-[var(--vx-heat-0,#f3f4f6)]" v-tooltip="ctrans('Send a GIF')" :aria-label="ctrans('Send a GIF')" :aria-expanded="showGifPicker" @mousedown.prevent @click.stop="showGifPicker = !showGifPicker; showEmojiPicker = false">GIF</button>
                        <SendLaterButton
                            v-if="isVerbaPhone"
                            class="verba-send-later"
                            icon-only
                            ref="sendLater"
                            :disabled="!newMessage.trim() || !!pendingImage || isMessageTooLong"
                            :disabled-reason="pendingImage ? ctrans('Pictures and files cannot be scheduled yet, only text.') : null"
                            :busy="scheduling"
                            :error="scheduleError"
                            @pick="scheduleCurrent" />
                    </template>
                    <template v-if="!isVerbaPhone" #send-options>
                        <SendLaterButton
                            split
                            ref="sendLater"
                            :disabled="!newMessage.trim() || !!pendingImage || isMessageTooLong"
                            :disabled-reason="pendingImage ? ctrans('Pictures and files cannot be scheduled yet, only text.') : null"
                            :busy="scheduling"
                            :error="scheduleError"
                            @pick="scheduleCurrent" />
                    </template>
                </DeskMessageEditor>
                <SlackMessageComposer
                    v-else-if="directRoute === 'slack' && slack.channel.value?.write"
                    :key="'slack-box-' + slack.channel.value.id"
                    ref="slackBox"
                    embedded
                    :channel-id="slack.channel.value.id"
                    :write="slack.channel.value.write"
                    :placeholder="ctrans('Message :name', { name: displayName })"
                    @typing="store.sendTyping(conversation.ulid)"
                    @sending="onSlackSending"
                    @unsent="slack.settleSending()"
                    @failed="slack.failSending()"
                    @recovered="slack.dropFailed"
                    @sent="onSlackSent">
                    <template #actions>
                        <button type="button" class="verba-gif flex h-7 w-7 items-center justify-center rounded text-xs font-semibold text-[color:var(--vx-head-muted,#6b7280)]" :aria-label="ctrans('Send a GIF')" @click.stop="showGifPicker = !showGifPicker">GIF</button>
                    </template>
                </SlackMessageComposer>
                <div v-else-if="directRoute !== 'aiku'" class="flex min-h-[44px] min-w-0 flex-1 items-center gap-x-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-500">
                    <button v-if="directRoute === 'slack'" type="button" class="flex-1 text-left disabled:opacity-60" :disabled="slack.isOpening.value" @click="openSlackBox">{{ ctrans("Message :name", { name: displayName }) }}</button>
                    <template v-else-if="slack.isFailed.value">
                        <span class="flex-1">{{ ctrans("This chat could not be loaded, so you cannot write yet.") }}</span>
                        <button type="button" class="font-medium underline hover:text-gray-900" @click="slack.load()">{{ ctrans("Retry") }}</button>
                    </template>
                    <LoadingIcon v-if="slack.isOpening.value || (directRoute === null && !slack.isFailed.value)" />
                    <span v-if="slack.openError.value" class="text-xs text-red-600" role="alert">{{ slack.openError.value }}</span>
                </div>
                <template v-else>
                    <div v-if="showMentionPopup" class="absolute bottom-full left-0 mb-1 z-20 bg-white border border-gray-200 rounded-lg shadow-lg py-1 w-56 max-h-48 overflow-y-auto">
                        <button
                            v-for="(participant, index) in mentionMatches"
                            :key="participant.id"
                            class="w-full flex items-center gap-x-2 px-2 py-1 text-left text-sm"
                            :class="index === mentionActiveIndex ? 'bg-[var(--app-accent-soft)]' : 'hover:bg-gray-50'"
                            @mousedown.prevent="selectMention(participant)"
                        >
                            <div class="h-5 w-5 rounded-full overflow-hidden bg-gray-200 shrink-0">
                                <Image v-if="participant.avatar" :src="participant.avatar" :alt="participant.name" image-cover />
                            </div>
                            <span v-if="outsiderIds.has(participant.id)" class="min-w-0 text-gray-400">
                                <span class="block truncate">{{ participant.name }}</span>
                                <span class="block text-xs leading-tight">{{ NOT_TOLD() }}</span>
                            </span>
                            <span v-else class="truncate">{{ participant.name }}</span>
                        </button>
                    </div>
                    <textarea
                        ref="textarea"
                        v-model="newMessage"
                        rows="1"
                        class="flex-1 resize-none border rounded-lg px-3 py-2 focus:outline-none focus:ring-1"
                        :class="[fullScreen ? 'min-h-[44px] text-base' : 'text-sm', isMessageTooLong ? 'border-red-400 focus:ring-red-400' : 'border-gray-300 focus:ring-[var(--app-accent)]']"
                        :placeholder="ctrans('Write a message…')"
                        :aria-invalid="isMessageTooLong"
                        :aria-describedby="showsMessageLength ? messageLengthId : undefined"
                        @input="onTextareaInput"
                        @keydown="onTextareaKeydown"
                        @paste="onPaste"
                    />
                    <VoiceRecorder v-if="!newMessage.trim() && !pendingImage" big @recorded="sendVoice" />
                    <button
                        v-else
                        class="shrink-0 rounded-full bg-[var(--app-accent)] text-[var(--app-accent-text)] flex items-center justify-center hover:bg-[var(--app-accent-strong)] disabled:opacity-40"
                        :class="fullScreen ? 'h-11 w-11' : 'h-9 w-9'"
                        :disabled="(!newMessage.trim() && !pendingImage) || isMessageTooLong"
                        @click="sendCurrent"
                    >
                        <FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" />
                    </button>
                </template>
            </div>

            <div v-if="(isDesk || isMini) && directRoute === 'aiku'" class="verba-later -mt-1 flex flex-wrap items-center gap-x-3 px-1 pb-2">
                <PolishMessageButton v-if="showsSlack && !isVerbaPhone" v-model="newMessage" channel="verba" />
                <p v-if="isVerbaPhone && polishFeedback" class="min-w-0 truncate text-xs" :class="polishFeedback.isError ? 'text-red-600' : 'text-pink-600'" :role="polishFeedback.isError ? 'alert' : 'status'">{{ polishFeedback.text }}</p>
                <SendLaterButton
                    v-if="!isVerbaPhone && !isDesk"
                    ref="sendLater"
                    :disabled="!newMessage.trim() || !!pendingImage || isMessageTooLong"
                    :disabled-reason="pendingImage ? ctrans('Pictures and files cannot be scheduled yet, only text.') : null"
                    :busy="scheduling"
                    :error="scheduleError"
                    @pick="scheduleCurrent" />
                <button v-if="scheduledWaiting || scheduledFailed" type="button" class="whitespace-nowrap text-xs hover:underline" :class="scheduledFailed ? 'text-red-600' : 'text-gray-500'" @click="showScheduled = true">
                    {{ scheduledFailed ? ctrans(":count not sent", { count: String(scheduledFailed) }) : ctrans(":count scheduled", { count: String(scheduledWaiting) }) }}
                </button>
                <p v-if="scheduleError" class="ml-auto text-xs text-red-600" role="alert">{{ scheduleError }}</p>
                <p v-else-if="scheduledNotice" class="ml-auto text-xs text-gray-600" role="status">
                    {{ scheduledNotice }}
                    <button type="button" class="font-medium underline hover:text-gray-900" @click="showScheduled = true">{{ ctrans("See scheduled") }}</button>
                </p>
                <PolishMessageButton v-if="showsSlack && !isVerbaPhone" ref="polishSend" v-model="newMessage" channel="verba" send-only class="ml-auto" @send="sendCurrent" />
            </div>
            <ScheduledMessagesDialog v-if="isDesk || isMini" v-model:visible="showScheduled" />
            <ScheduleTimeDialog
                v-if="isDesk"
                :visible="!!remindFor"
                :header="ctrans('Remind me')"
                :confirm-label="ctrans('Set reminder')"
                :error="remindError"
                @update:visible="(open: boolean) => { if (!open) remindFor = null }"
                @pick="(local: string) => remindFor && remind(remindFor, local)" />

            <p
                v-if="showsMessageLength"
                :id="messageLengthId"
                class="-mt-1 flex items-start gap-1 px-1 pb-2 text-xs"
                :class="isMessageTooLong ? 'font-medium text-red-600' : 'text-gray-500'">
                <FontAwesomeIcon v-if="isMessageTooLong" icon="fal fa-exclamation-circle" class="mt-0.5 shrink-0" fixed-width aria-hidden="true" />
                <span>{{ messageLengthText }}</span>
            </p>
            <Dialog v-if="opsAskHere || isOpsJoinOpen" v-model:visible="isOpsJoinOpen" modal :header="ctrans('Join Verba')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '95vw' }">
                <VerbaJoinCard v-if="opsJoin" :join="opsJoin" :return-chat="conversation.ulid" no-later />
                <div class="flex justify-end px-4 pb-4">
                    <Button type="tertiary" :label="ctrans('Not now')" @click="notNowOps" />
                </div>
            </Dialog>
        </div>

        <MessageRecordDialogs ref="recordDialogs" source="verba" />

        <ChatInfoDrawer v-if="opensInfo" v-model:visible="isInfoOpen" :name="displayName" :member-count="conversation.type === 'dm' ? undefined : participants.length" :participants="conversation.type === 'dm' ? undefined : participants">
            <div class="flex gap-2 [&_button]:!h-11 [&_button]:!w-11">
                <StaffHelpGrantButton v-if="conversation.can_get_help && otherParticipants.length === 1" :conversation-ulid="conversation.ulid" :helper-name="otherParticipants[0].name" button-class="text-gray-600 hover:bg-gray-100" />
                <ChatStatsButton :url="route('grp.chat.staff.conversations.stats', { staffConversation: conversation.ulid })" :for-name="displayName" />
                <ChatWallpaperButton :conversation-ulid="conversation.ulid" :for-name="displayName" :wallpaper="conversation.wallpaper" :is-set="!!conversation.wallpaper_is_set" @saved="onWallpaperSaved" />
            </div>
        </ChatInfoDrawer>

        <Drawer v-if="taskInfo && !embedded" v-model:visible="isTaskMembersOpen" position="right" :header="ctrans('In this chat')" class="!w-80 !max-w-[85vw]" :pt="{ content: { class: '!p-0' } }">
            <p class="border-b border-gray-200 px-3 pb-2 text-xs text-gray-500">{{ ctrans(":online of :total online", { online: taskOnlineCount, total: taskMembers.length }) }}</p>
            <StaffTaskChatMembers :members="taskMembers" :my-id="myId ?? null" />
        </Drawer>
    <ForwardMessageDialog :message="forwarding" @close="forwarding = null" />
    <Dialog :visible="!!deleting" modal :header="ctrans('Delete message')" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }" @update:visible="(visible) => { if (!visible) deleting = null }">
        <p class="text-sm text-gray-700">{{ ctrans("Delete this message for everyone?") }}</p>
        <p v-if="deleteError" class="mt-2 text-xs text-red-600" role="alert">{{ deleteError }}</p>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="changing" @click="deleting = null">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" full :label="ctrans('Delete')" :loading="changing" @click="confirmDelete">
                    <template #icon><FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
    <LeaveChatDialog v-model:visible="isLeaveOpen" :conversation="conversation" :name="displayName" @left="emit('close')" />
    <Dialog v-model:visible="isNicknameOpen" modal :header="ctrans('Set nickname')" :style="{ width: '24rem' }" :breakpoints="{ '640px': '92vw' }">
            <form class="space-y-2 text-sm" @submit.prevent="storeNickname()">
                <label class="block text-xs text-gray-600" for="dm-nickname">{{ ctrans("What you call :name. Only you see it.", { name: nicknamePerson?.name ?? "" }) }}</label>
                <InputText id="dm-nickname" v-model="nicknameDraft" maxlength="40" class="w-full" :placeholder="nicknamePerson?.name ?? ''" autofocus />
                <p v-if="nicknameError" class="text-xs text-red-600" role="alert">{{ nicknameError }}</p>
            </form>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isNicknameOpen = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="nicknamePerson && nicknameOf(nicknamePerson.id)" type="tertiary" class="shrink-0" :label="ctrans('Use their own name')" :disabled="isSavingNickname" @click="storeNickname(true)" />
                    <Button type="primary" full :label="ctrans('Save')" :loading="isSavingNickname" @click="storeNickname()">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.typing-dots {
    display: inline-flex;
    gap: 2px;
}
.typing-dots span {
    width: 4px;
    height: 4px;
    border-radius: 9999px;
    background: currentColor;
    animation: typing-dot 1.2s infinite ease-in-out;
}
.typing-dots span:nth-child(2) {
    animation-delay: 0.15s;
}
.typing-dots span:nth-child(3) {
    animation-delay: 0.3s;
}
@keyframes typing-dot {
    0%, 60%, 100% { opacity: 0.3; transform: translateY(0); }
    30% { opacity: 1; transform: translateY(-2px); }
}
.reaction-pop-enter-active {
    animation: reaction-pop 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.reaction-pop-leave-active {
    transition: opacity 0.15s ease, transform 0.15s ease;
}

.reaction-pop-leave-to {
    opacity: 0;
    transform: scale(0.6);
}

@keyframes reaction-pop {
    0% {
        opacity: 0;
        transform: scale(0.4);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
}
</style>