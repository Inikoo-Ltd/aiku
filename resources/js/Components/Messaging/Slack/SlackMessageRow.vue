<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { computed, nextTick, ref, watch } from "vue"
import axios from "axios"
import { router, usePage } from "@inertiajs/vue3"
import { Popover } from "primevue"
import Dialog from "@/Components/Utils/Dialog.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faClock, faEnvelope, faExclamationCircle, faLifeRing, faTasks, faBell, faCheck, faCommentDots, faFile, faLink, faPencil, faReply, faRobot, faShare, faSmilePlus, faThumbtack, faTimes, faTrashAlt } from "@fal"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { nameFor } from "@/Composables/useStaffNicknames"
import { useFormatTime } from "@/Composables/useFormatTime"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DeskMessageToolbar, { type DeskToolbarMenuItem } from "@/Components/Messaging/DeskMessageToolbar.vue"
import EmojiPicker from "@/Components/Messaging/EmojiPicker.vue"
import { customEmojiName, customEmojiUrl } from "@/Composables/useCustomEmoji"
import DeskMessageEditor, { type DeskPerson } from "@/Components/Messaging/DeskMessageEditor.vue"
import { useOwnOnRight } from "@/Components/Messaging/chatWallpaper"
import { slackTextToBox } from "@/Components/Messaging/deskMarkup"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import SlackNodes, { type SlackNode } from "@/Components/Messaging/Slack/SlackNodes.vue"
import MessageRecordChips from "@/Components/Messaging/Records/MessageRecordChips.vue"
import MessageRecordCards from "@/Components/Messaging/Records/MessageRecordCards.vue"
import MessageRecordDialogs from "@/Components/Messaging/Records/MessageRecordDialogs.vue"
import SlackMessageVersions from "@/Components/Messaging/Slack/SlackMessageVersions.vue"
import SlackMessageFiles, { type SlackMessageFile } from "@/Components/Messaging/Slack/SlackMessageFiles.vue"
import ScheduleTimeDialog from "@/Components/Messaging/ScheduleTimeDialog.vue"
import ForwardMessageDialog from "@/Components/Messaging/ForwardMessageDialog.vue"
import { errorOf as scheduleErrorOf, inAnHour, tomorrowAtNine, useUserTimezone, wallClockLabel } from "@/Components/Messaging/scheduledMessages"
import { keepPopoverInPanel } from "@/Composables/keepPopoverInPanel"
import { markSlackMessageUnread } from "@/Components/Messaging/Slack/slackUnread"

library.add(faClock, faEnvelope, faExclamationCircle, faLifeRing, faTasks, faBell, faCheck, faCommentDots, faFile, faLink, faPencil, faReply, faRobot, faShare, faSmilePlus, faThumbtack, faTimes, faTrashAlt)

export interface SlackStreamMessage {
    id: number
    ts: string
    thread_ts: string | null
    is_broadcast: boolean
    is_deleted: boolean
    is_system: boolean
    is_gap?: boolean
    workspace?: string | null
    text?: string
    author: { key: string | null; user_id: number | null; name: string | null; avatar: Record<string, string> | null; is_bot: boolean }
    sent_at: string
    is_edited: boolean
    versions_url: string | null
    is_pinned: boolean
    nodes: SlackNode[]
    reactions: { name: string; unicode: string | null; url: string | null; count: number; people: string[] }[]
    my_reactions: string[]
    reply_count: number
    latest_reply_at: string | null
    reply_users: { name: string | null; avatar: Record<string, string> | null }[]
    files: SlackMessageFile[]
    voice_listened_by?: number[]
    client_status?: "sending" | "failed"
}

const props = withDefaults(defineProps<{
    message: SlackStreamMessage
    channelLinks: Record<string, number>
    continues?: boolean
    inThread?: boolean
    bubble?: "mine" | "theirs" | null
    onWallpaper?: boolean
    channel?: { id: number; is_archived: boolean; write: SlackWrite | null } | null
    inDirectChat?: boolean
    mini?: boolean
}>(), { continues: false, inThread: false, bubble: null, onWallpaper: false, channel: null, inDirectChat: false, mini: false })

const emit = defineEmits<{ (e: "openThread", ts: string): void; (e: "resend", message: SlackStreamMessage): void }>()

const ownOnRight = useOwnOnRight()
const onRight = computed(() => props.bubble === "mine" && (props.mini || ownOnRight.value))

const inlineNodes = (nodes: SlackNode[]) => nodes.flatMap((node) => (node.type === "paragraph" ? node.children : [node]))
const authorName = (message: SlackStreamMessage) => nameFor(message.author.user_id, message.author.name) || ctrans("Unknown person")
const time = (iso: string) => useFormatTime(iso, { formatTime: "HH:mm" })
const reactionTooltip = (reaction: SlackStreamMessage["reactions"][number]) =>
    reaction.people.length ? reaction.people.join(", ") : ctrans(":count people", { count: String(reaction.count) })

type SlackWrite = { allowed: boolean; reason: string | null; stand_in?: boolean; direct?: boolean; connect_url: string | null; people?: DeskPerson[]; channels?: DeskPerson[] }
type Reaction = SlackStreamMessage["reactions"][number]

const page = usePage()
const pageProps = computed(() => page.props as Record<string, any>)
const slackChannel = computed(() => props.channel ?? pageProps.value.slack_channel ?? null)
const write = computed<SlackWrite | null>(() => slackChannel.value?.write ?? null)
const channelId = computed<number | null>(() => (slackChannel.value?.is_archived ? null : slackChannel.value?.id ?? null))
const myId = computed<number | null>(() => pageProps.value.auth?.user?.id ?? null)

const heardHere = ref(false)
const voiceListened = computed(() => {
    const listeners = props.message.voice_listened_by ?? []
    if (myId.value !== null && props.message.author.user_id === myId.value) return listeners.length > 0
    return heardHere.value || (myId.value !== null && listeners.includes(myId.value))
})
const markVoiceListened = () => {
    if (voiceListened.value || myId.value === null || props.message.author.user_id === myId.value) return
    heardHere.value = true
    axios.post(route("grp.chat.staff.slack.voice.listened", { slackMessage: props.message.id })).catch(() => {})
}

const override = ref<SlackStreamMessage | null>(null)
watch(() => props.message, () => (override.value = null))
const shown = computed(() => override.value ?? props.message)
const gapLabel = computed(() => {
    const workspace = shown.value.workspace
    if (shown.value.text !== undefined) {
        return workspace
            ? ctrans("Your message from :workspace is not in Verba yet. Bring your messages to see it here", { workspace })
            : ctrans("Your message is not in Verba yet. Bring your messages to see it here")
    }

    return workspace ? ctrans("Message from :workspace not brought to Verba yet", { workspace }) : ctrans("Not brought to Verba yet")
})
const isGone = computed(() => !!override.value?.is_deleted && !override.value.reply_count)

const canAct = computed(() => !!write.value?.allowed && channelId.value !== null && !shown.value.is_deleted && !shown.value.is_system)
const canReact = canAct
const profileUserId = computed(() => (props.channel || shown.value.author.is_bot || shown.value.author.user_id === myId.value ? null : shown.value.author.user_id))
const KLIPY_GIF = /^https:\/\/static\.klipy\.com\/\S+\.(gif|webp)$/i
const gifUrl = computed<string | null>(() => {
    const nodes = inlineNodes(shown.value.nodes)
    return nodes.length === 1 && nodes[0].type === "link" && KLIPY_GIF.test(nodes[0].url) ? nodes[0].url : null
})
const isBesideBubble = computed(() => props.inDirectChat && !!props.bubble && !props.mini)
const isOwn = computed(() => canAct.value && !shown.value.author.is_bot && shown.value.author.user_id !== null && shown.value.author.user_id === myId.value)

const isMine = (name: string) => shown.value.my_reactions?.includes(name)
const error = ref<string | null>(null)
const showConnect = ref(false)
const busy = ref(false)

const ready = (standInMay = false) => {
    error.value = null
    if (write.value?.reason && !(standInMay && write.value?.stand_in)) {
        showConnect.value = true
        return false
    }
    return true
}

const errorOf = (exception: any): string =>
    exception?.response?.data?.errors?.slack?.[0]
    ?? exception?.response?.data?.errors?.text?.[0]
    ?? (exception?.response?.status === 429 ? ctrans("Too many changes at once, wait a minute") : ctrans("Slack did not accept this, try again later"))

const send = async (method: "post" | "patch" | "delete", routeName: string, body: Record<string, unknown>) => {
    const { data } = await axios.request({ method, url: route(routeName, { slackChannel: channelId.value }), data: { ts: shown.value.ts, ...body } })
    if (data?.message) override.value = data.message
}

const withReaction = (message: SlackStreamMessage, key: string, unicode: string | null, add: boolean): SlackStreamMessage => {
    const reactions: Reaction[] = message.reactions
        .map((reaction) => (reaction.name === key ? { ...reaction, count: reaction.count + (add ? 1 : -1) } : reaction))
        .filter((reaction) => reaction.count > 0)
    if (add && !reactions.some((reaction) => reaction.name === key)) reactions.push({ name: key, unicode, url: unicode ? null : customEmojiUrl(key), count: 1, people: [] })
    const mine = message.my_reactions.filter((name) => name !== key)
    return { ...message, reactions, my_reactions: add ? [...mine, key] : mine }
}

const react = async (key: string, body: { name: string } | { emoji: string }, add: boolean) => {
    if (busy.value || !ready()) return
    const before = override.value
    override.value = withReaction(shown.value, key, "emoji" in body ? body.emoji : null, add)
    busy.value = true
    try {
        await send("post", "grp.chat.staff.slack.reactions.toggle", { ...body, add })
    } catch (exception) {
        override.value = before
        error.value = errorOf(exception)
    } finally {
        busy.value = false
    }
}

const onChip = (reaction: Reaction) => {
    if (canReact.value) react(reaction.name, { name: reaction.name }, !isMine(reaction.name))
}

const picker = ref()
const openPicker = (event: Event) => {
    if (ready()) picker.value?.toggle(event)
}
const quickReact = (emoji: string) => {
    const held = shown.value.reactions.find((reaction) => reaction.unicode === emoji)
    if (held) {
        react(held.name, { name: held.name }, !isMine(held.name))
        return
    }
    react(emoji, { emoji }, true)
}
const mineUnicode = computed(() => shown.value.reactions.filter((reaction) => reaction.unicode && isMine(reaction.name)).map((reaction) => reaction.unicode as string))

const hasToolbar = computed(() => !shown.value.is_deleted && !shown.value.is_system && !editing.value)
const copied = ref(false)
const messageLink = () => {
    const id = slackChannel.value?.id
    const params = props.inThread && shown.value.thread_ts
        ? { slackChannel: id, thread: shown.value.thread_ts, reply: shown.value.ts }
        : { slackChannel: id, around: shown.value.ts }
    return route("grp.chat.staff.slack.show", params)
}
const copyLink = async () => {
    error.value = null
    try {
        await navigator.clipboard.writeText(messageLink())
        copied.value = true
        setTimeout(() => (copied.value = false), 2000)
    } catch {
        error.value = ctrans("Could not copy the link")
    }
}
const togglePin = async () => {
    if (busy.value || !ready()) return
    busy.value = true
    try {
        await send("post", "grp.chat.staff.slack.pin.toggle", { pinned: !shown.value.is_pinned })
        router.reload({ only: ["slack_channel"] })
    } catch (exception) {
        error.value = errorOf(exception)
    } finally {
        busy.value = false
    }
}
const timezone = useUserTimezone()
const choosingReminder = ref(false)
const reminderError = ref<string | null>(null)
const reminderSet = ref<string | null>(null)
const remind = async (local: string) => {
    error.value = null
    reminderError.value = null
    try {
        await axios.post(route("grp.chat.staff.slack.reminders.store", { slackChannel: channelId.value }), { ts: shown.value.ts, remind_at: local })
        choosingReminder.value = false
        reminderSet.value = ctrans("Reminder set for :time", { time: wallClockLabel(local) })
        setTimeout(() => (reminderSet.value = null), 4000)
    } catch (exception) {
        const sentence = scheduleErrorOf(exception, ctrans("The reminder was not set. Try again."))
        if (choosingReminder.value) reminderError.value = sentence
        else error.value = sentence
    }
}
const canMarkUnread = computed(() => !props.inThread && !!slackChannel.value?.id && !shown.value.is_system && !shown.value.client_status && !(myId.value !== null && shown.value.author.user_id === myId.value))
const markUnread = async () => {
    error.value = null
    if (!(await markSlackMessageUnread(slackChannel.value.id, shown.value.ts))) error.value = ctrans("Could not mark as unread, try again")
}
const recordDialogs = ref<InstanceType<typeof MessageRecordDialogs> | null>(null)
const forwarding = ref<{ channelId: number; ts: string; preview: string } | null>(null)
const textOfNodes = (nodes: SlackNode[]): string => nodes.map((node: any) => {
    if (Array.isArray(node.items)) return node.items.map((item: SlackNode[], index: number) => `${node.ordered ? `${(node.start ?? 1) + index}.` : "•"} ${textOfNodes(item)}\n`).join("")
    if (Array.isArray(node.children)) return textOfNodes(node.children) + (["paragraph", "header", "context", "quote"].includes(node.type) ? "\n" : "")
    if (node.type === "user") return `@${node.name ?? ""}`
    if (node.type === "emoji") return node.unicode ?? `:${node.name}:`
    return node.text ?? ""
}).join("")
const canForward = computed(() => channelId.value !== null && !shown.value.is_deleted && !shown.value.is_system && !shown.value.is_gap && !shown.value.client_status
    && !(shown.value.files ?? []).some((file) => file.audio_type) && (!!shown.value.nodes?.length || !!shown.value.files?.length))
const toolbarMenu = computed<DeskToolbarMenuItem[]>(() => [
    ...(canMarkUnread.value ? [{ label: ctrans("Mark unread"), icon: "fal fa-envelope", command: markUnread }] : []),
    { label: ctrans("Copy link"), icon: "fal fa-link", command: copyLink },
    ...(canForward.value ? [{ label: ctrans("Forward…"), icon: "fal fa-share", command: () => (forwarding.value = { channelId: channelId.value as number, ts: shown.value.ts, preview: textOfNodes(shown.value.nodes ?? []).trim() }) }] : []),
    ...(shown.value.is_gap ? [] : [
        { label: ctrans("Raise a ticket"), icon: "fal fa-life-ring", command: () => recordDialogs.value?.open("ticket", shown.value.id) },
        { label: ctrans("Create a task"), icon: "fal fa-tasks", command: () => recordDialogs.value?.open("task", shown.value.id) },
        { label: ctrans("Add to ticket…"), icon: "fal fa-link", command: () => recordDialogs.value?.open("add", shown.value.id) },
    ]),
    { label: ctrans("Remind me in an hour"), icon: "fal fa-bell", command: () => remind(inAnHour(timezone.value)) },
    { label: ctrans("Remind me tomorrow at 9:00"), icon: "fal fa-bell", command: () => remind(tomorrowAtNine(timezone.value)) },
    { label: ctrans("Remind me at a time…"), icon: "fal fa-bell", command: () => (choosingReminder.value = true) },
    ...(canAct.value ? [{ label: shown.value.is_pinned ? ctrans("Unpin from channel") : ctrans("Pin to channel"), icon: "fal fa-thumbtack", command: togglePin }] : []),
    ...(isOwn.value
        ? [
            { label: ctrans("Edit message"), icon: "fal fa-pencil", command: startEdit },
            { label: ctrans("Delete message"), icon: "fal fa-trash-alt", danger: true, command: askDelete },
        ]
        : []),
])

const onPick = (emoji: string) => {
    picker.value?.hide()
    const custom = customEmojiName(emoji)
    if (custom !== null) {
        if (!isMine(custom)) react(custom, { name: custom }, true)
        return
    }
    const held = shown.value.reactions.find((reaction) => reaction.unicode === emoji)
    if (held) {
        if (!isMine(held.name)) react(held.name, { name: held.name }, true)
        return
    }
    react(emoji, { emoji }, true)
}

const editing = ref(false)
const draft = ref("")
const original = ref("")
const editBox = ref()
const startEdit = async () => {
    if (busy.value || !ready(true)) return
    let text = shown.value.text
    if (text === undefined) {
        busy.value = true
        try {
            const { data } = await axios.get(route("grp.chat.staff.slack.messages.own-text", { slackChannel: channelId.value }), { params: { ts: shown.value.ts } })
            text = data.text as string
        } catch (exception) {
            error.value = errorOf(exception)
            return
        } finally {
            busy.value = false
        }
    }
    original.value = slackTextToBox(text ?? "", write.value?.people, write.value?.channels)
    draft.value = original.value
    editing.value = true
    nextTick(() => editBox.value?.focus())
}
const cancelEdit = () => {
    editing.value = false
    error.value = null
}
const confirmingEveryone = ref(false)
const saveEdit = async (notifyEveryone = false) => {
    if (busy.value) return
    if (!draft.value.trim()) {
        error.value = ctrans("Write something before saving")
        return
    }
    if (draft.value === original.value) {
        cancelEdit()
        return
    }
    busy.value = true
    error.value = null
    try {
        await send("patch", "grp.chat.staff.slack.messages.update", { text: draft.value, format: "readable", notify_everyone: notifyEveryone })
        confirmingEveryone.value = false
        editing.value = false
    } catch (exception: any) {
        if (!notifyEveryone && exception?.response?.status === 422 && exception?.response?.data?.errors?.notify_everyone) {
            confirmingEveryone.value = true
            return
        }
        confirmingEveryone.value = false
        error.value = errorOf(exception)
    } finally {
        busy.value = false
    }
}

const confirmingDelete = ref(false)
const deleteError = ref<string | null>(null)
const askDelete = () => {
    if (!ready(true)) return
    deleteError.value = null
    confirmingDelete.value = true
}
const confirmDelete = async () => {
    if (busy.value) return
    busy.value = true
    deleteError.value = null
    try {
        await send("delete", "grp.chat.staff.slack.messages.delete", {})
        confirmingDelete.value = false
    } catch (exception) {
        deleteError.value = errorOf(exception)
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <div v-if="isGone" class="hidden" />

    <div v-else-if="shown.is_system" class="flex items-baseline gap-x-2 py-0.5 pl-11 text-xs text-[#616061] night:text-gray-500">
        <span class="min-w-0 break-words"><SlackNodes :nodes="inlineNodes(shown.nodes)" :channel-links="channelLinks" /></span>
        <span class="shrink-0 text-xs text-[#616061] night:text-gray-500">{{ time(shown.sent_at) }}</span>
        <FontAwesomeIcon v-if="inDirectChat" :icon="faSlack" v-tooltip="ctrans('In Slack too')" class="shrink-0 self-center text-xs text-[#616061] night:text-gray-500" fixed-width role="img" :aria-label="ctrans('In Slack too')" />
    </div>

    <div v-else class="group relative flex gap-x-2 px-1 text-[#1d1c1d] night:text-gray-900" :class="[onRight && 'flex-row-reverse', continues ? 'py-0.5' : 'mt-2 pt-1 pb-0.5', shown.is_pinned ? 'bg-[#fef9ed] night:bg-amber-50' : bubble ? '' : 'hover:bg-black/[0.03]']">
        <div v-if="!mini" class="w-9 shrink-0">
            <span v-if="shown.is_deleted && !continues" class="flex h-9 w-9 items-center justify-center rounded-[22%] bg-[#f8f8f8] night:bg-gray-100 text-[#616061] night:text-gray-500">
                <FontAwesomeIcon icon="fal fa-comment-dots" fixed-width aria-hidden="true" />
            </span>
            <StaffProfileTrigger v-else-if="!continues" :user-id="profileUserId">
                <span class="relative inline-flex">
                    <TicketUserAvatar :name="shown.author.name" :avatar="shown.author.avatar" size="lg" square />
                    <StaffPresenceDot v-if="!shown.author.is_bot" class="absolute -bottom-0.5 -right-0.5" :user-id="shown.author.user_id" />
                </span>
            </StaffProfileTrigger>
            <span v-else class="block pt-0.5 text-xs leading-5 text-[#616061] night:text-gray-500 opacity-0 group-hover:opacity-100" :class="onRight ? 'text-left' : 'text-right'">{{ time(shown.sent_at) }}</span>
        </div>
        <div class="min-w-0 leading-[1.46668]" :class="[mini ? 'text-sm' : 'text-[15px]', bubble ? [mini ? 'max-w-full' : (inDirectChat ? bubble === 'theirs' : onRight) ? 'max-w-[85%] md:max-w-[min(85%,calc(100%_-_17rem))]' : 'max-w-[85%]', 'rounded-lg px-3 py-1.5 shadow-sm', bubble === 'mine' ? 'verba-own-bubble bg-[var(--vx-own-bubble-custom,var(--vx-own-bubble,var(--app-accent-soft)))]' : onWallpaper ? 'bg-white' : 'bg-gray-100'] : 'flex-1']">
            <template v-if="shown.is_deleted">
                <div class="flex flex-wrap items-baseline gap-x-1.5">
                    <span class="italic text-[#616061] night:text-gray-500">{{ ctrans("This message was deleted.") }}</span>
                    <span class="text-xs text-[#616061] night:text-gray-500">{{ time(shown.sent_at) }}</span>
                </div>
            </template>
            <template v-else>
                <button
                    v-if="shown.is_broadcast && shown.thread_ts && !inThread"
                    type="button"
                    class="flex items-center gap-1 text-xs text-[#616061] night:text-gray-500 hover:underline"
                    @click="emit('openThread', shown.thread_ts)">
                    <FontAwesomeIcon icon="fal fa-reply" fixed-width aria-hidden="true" />{{ ctrans("Replied to a thread") }}
                </button>
                <div v-if="!continues" class="flex flex-wrap items-baseline gap-x-1.5">
                    <StaffProfileTrigger v-if="!mini" :user-id="profileUserId">
                        <span class="font-black" :class="[shown.author.name ? 'text-[#1d1c1d] night:text-gray-900' : 'italic text-[#616061] night:text-gray-500', profileUserId && 'hover:underline']">{{ authorName(shown) }}</span>
                    </StaffProfileTrigger>
                    <StaffStatusEmoji v-if="!mini && !shown.author.is_bot" :user-id="shown.author.user_id" />
                    <span v-if="shown.author.is_bot" class="inline-flex items-center gap-0.5 rounded bg-gray-200 px-1 text-xxs font-medium uppercase text-gray-600">
                        <FontAwesomeIcon icon="fal fa-robot" fixed-width aria-hidden="true" />{{ ctrans("Bot") }}
                    </span>
                    <span class="text-xs text-[#616061] night:text-gray-500 hover:underline" v-tooltip="useFormatTime(shown.sent_at, { formatTime: 'hm' })">{{ time(shown.sent_at) }}</span>
                    <FontAwesomeIcon v-if="shown.client_status === 'sending'" icon="fal fa-clock" v-tooltip="ctrans('Sending')" class="shrink-0 self-center text-xxs text-gray-400" fixed-width role="img" :aria-label="ctrans('Sending')" />
                    <FontAwesomeIcon v-else-if="inDirectChat && !shown.client_status" :icon="faSlack" v-tooltip="ctrans('In Slack too')" class="shrink-0 self-center text-xs text-[#616061] night:text-gray-500" fixed-width role="img" :aria-label="ctrans('In Slack too')" />
                </div>
                <div v-if="shown.is_pinned" class="flex items-center gap-1 text-xxs font-medium text-amber-700">
                    <FontAwesomeIcon icon="fal fa-thumbtack" fixed-width aria-hidden="true" />{{ ctrans("Pinned") }}
                </div>
                <div v-if="shown.is_broadcast && inThread" class="flex items-center gap-1 text-xs text-[#616061] night:text-gray-500">
                    <FontAwesomeIcon icon="fal fa-reply" fixed-width aria-hidden="true" />{{ ctrans("Also sent to the channel") }}
                </div>

                <div v-if="editing" class="mt-0.5">
                    <DeskMessageEditor
                        ref="editBox"
                        slack-only
                        v-model="draft"
                        :sending="busy"
                        :disabled="busy"
                        :people="write?.people ?? []"
                        :channels="write?.channels ?? []"
                        mention-tokens
                        attach-disabled
                        @submit="saveEdit()"
                        @keydown.esc.prevent="cancelEdit" />
                    <div class="mt-1 flex items-center gap-x-2">
                        <Button type="tertiary" size="xxs" :label="ctrans('Cancel')" :disabled="busy" @click="cancelEdit">
                            <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                        </Button>
                        <Button type="primary" size="xxs" :label="ctrans('Save')" :loading="busy" @click="saveEdit()">
                            <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                        </Button>
                        <span class="text-xxs text-gray-400">{{ ctrans("Enter to save, Esc to cancel") }}</span>
                    </div>
                </div>

                <p v-else-if="shown.is_gap" class="italic text-[#616061] night:text-gray-500">
                    {{ gapLabel }}
                </p>

                <div v-else class="text-[#1d1c1d] night:text-gray-900" :class="shown.is_edited && '[&>p:last-of-type]:inline'">
                    <img v-if="gifUrl" :src="gifUrl" alt="GIF" class="max-h-[240px] max-w-full rounded" loading="lazy" />
                    <SlackNodes v-else :nodes="shown.nodes" :channel-links="channelLinks" />
                    <SlackMessageVersions v-if="shown.is_edited && shown.versions_url" :url="shown.versions_url" :channel-links="channelLinks" />
                    <span v-else-if="shown.is_edited" class="ml-1 text-xs text-[#616061] night:text-gray-500" v-tooltip="ctrans('Edited in Slack')">({{ ctrans("edited") }})</span>
                </div>
                <div v-if="shown.client_status === 'failed'" class="mt-0.5 flex items-center gap-x-1.5 text-xs text-red-600" role="alert">
                    <FontAwesomeIcon icon="fal fa-exclamation-circle" fixed-width aria-hidden="true" />{{ ctrans("Not sent") }}
                    <button type="button" class="rounded border border-red-300 px-1.5 leading-4 hover:bg-red-50" @click="emit('resend', shown)">{{ ctrans("Resend") }}</button>
                </div>

                <SlackMessageFiles v-if="shown.files.length" :files="shown.files" :voice-listened="voiceListened" @voice-play="markVoiceListened" />

                <MessageRecordChips source="slack" :message-id="shown.id" />
                <MessageRecordCards v-if="!shown.is_deleted" source="slack" :message-id="shown.id" :content="shown.nodes" />

                <div v-if="shown.reactions.length" class="verba-reactions mt-1 flex flex-wrap gap-1">
                    <component
                        :is="canReact ? 'button' : 'span'"
                        v-for="reaction in shown.reactions"
                        :key="reaction.name"
                        v-tooltip="reactionTooltip(reaction)"
                        :type="canReact ? 'button' : undefined"
                        :aria-pressed="canReact ? isMine(reaction.name) : undefined"
                        class="inline-flex h-6 items-center gap-x-1 rounded-xl border px-1.5 text-xs"
                        :class="[
                            isMine(reaction.name) ? 'border-[#1d9bd1] bg-[#e8f5fa] night:bg-[#62a9e6]/15 text-[#1264a3] night:text-[#62a9e6]' : 'border-transparent bg-[#1d1c1d0f] night:bg-[rgb(233_235_238/0.10)] text-[#1d1c1d] night:text-gray-900',
                            canReact ? 'cursor-pointer hover:border-[#1d1c1d80] night:hover:border-[rgb(233_235_238/0.40)] hover:bg-white' : 'cursor-default',
                        ]"
                        @click="onChip(reaction)">
                        <span v-if="reaction.unicode">{{ reaction.unicode }}</span>
                        <img v-else-if="reaction.url" :src="reaction.url" :alt="':' + reaction.name + ':'" class="h-4 w-4 object-contain" loading="lazy" />
                        <span v-else class="text-xxs">:{{ reaction.name }}:</span>
                        <span class="tabular-nums">{{ reaction.count }}</span>
                    </component>
                    <button
                        v-if="canReact"
                        type="button"
                        class="inline-flex h-6 items-center rounded-xl border border-transparent bg-[#1d1c1d0f] night:bg-[rgb(233_235_238/0.10)] px-1.5 text-xs text-[#616061] night:text-gray-500 opacity-0 hover:border-[#1d1c1d80] night:hover:border-[rgb(233_235_238/0.40)] hover:bg-white group-hover:opacity-100 focus:opacity-100"
                        :aria-label="ctrans('Add reaction')"
                        v-tooltip="ctrans('Add reaction')"
                        @click="openPicker">
                        <FontAwesomeIcon icon="fal fa-smile-plus" fixed-width aria-hidden="true" />
                    </button>
                </div>

                <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
                <p v-if="showConnect && write?.reason" class="mt-1 text-xs text-gray-600">
                    {{ write.reason }}
                    <a v-if="write.connect_url" :href="write.connect_url" class="ml-1 font-medium text-[#1264a3] night:text-[#62a9e6] hover:underline">{{ ctrans("Connect Slack") }}</a>
                </p>
            </template>

            <button
                v-if="shown.reply_count && !inThread"
                type="button"
                class="mt-1 flex max-w-full items-center gap-x-1.5 rounded-lg border border-transparent p-1 -ml-1 text-[13px] hover:border-[#1d1c1d21] night:hover:border-[rgb(233_235_238/0.10)] hover:bg-white"
                @click="emit('openThread', shown.ts)">
                <span v-if="shown.reply_users.length" class="flex shrink-0 -space-x-1">
                    <TicketUserAvatar v-for="(person, personIndex) in shown.reply_users" :key="personIndex" :name="person.name" :avatar="person.avatar" size="sm" square class="ring-1 ring-white" />
                </span>
                <span class="whitespace-nowrap font-bold text-[#1264a3] night:text-[#62a9e6] hover:underline">{{ shown.reply_count === 1 ? ctrans("1 reply") : ctrans(":count replies", { count: String(shown.reply_count) }) }}</span>
                <span v-if="shown.latest_reply_at" class="truncate text-[#616061] night:text-gray-500">{{ ctrans("Last reply :time", { time: useFormatTime(shown.latest_reply_at, { formatTime: "short-datetime" }) }) }}</span>
            </button>
        </div>

        <div v-if="hasToolbar" class="z-10 invisible transition-[visibility] delay-0 group-hover:visible group-hover:delay-100 group-focus-within:visible" :class="mini ? ['absolute -top-4', onRight ? 'right-2' : 'left-2'] : isBesideBubble ? 'absolute -top-4 right-4 md:relative md:right-auto md:top-auto md:h-0 md:w-0 md:self-center' : onRight ? 'relative w-0 self-start' : 'absolute -top-4 right-4'">
            <DeskMessageToolbar
                :class="mini ? '' : isBesideBubble ? ['md:absolute md:top-0 md:-translate-y-1/2', onRight ? 'md:right-0' : 'md:left-0'] : onRight && 'absolute right-0 top-0'"
                :can-react="canReact"
                :mine="mineUnicode"
                :reply-label="inThread ? null : ctrans('Reply in thread')"
                :menu="toolbarMenu"
                @react="quickReact"
                @add-reaction="openPicker"
                @reply="emit('openThread', shown.thread_ts ?? shown.ts)" />
        </div>
        <button v-if="isOwn && hasToolbar" type="button" class="sr-only" tabindex="-1" data-desk-own-edit :aria-label="ctrans('Edit message')" @click="startEdit">
            <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
        </button>
        <span v-if="copied" class="absolute -top-4 z-20 rounded bg-[#1d1c1d] px-2 py-1 text-xs text-white" :class="onRight ? 'left-4' : 'right-4'" role="status">{{ ctrans("Link copied") }}</span>
        <span v-else-if="reminderSet" class="absolute -top-4 z-20 rounded bg-[#1d1c1d] px-2 py-1 text-xs text-white" :class="onRight ? 'left-4' : 'right-4'" role="status">{{ reminderSet }}</span>
        <ForwardMessageDialog v-if="forwarding" :message="null" :slack="forwarding" @close="forwarding = null" />
        <ScheduleTimeDialog v-if="choosingReminder" v-model:visible="choosingReminder" :header="ctrans('Remind me')" :confirm-label="ctrans('Set reminder')" :error="reminderError" @pick="remind" />

        <MessageRecordDialogs ref="recordDialogs" source="slack" />

        <Popover v-if="canReact" ref="picker" @show="keepPopoverInPanel(picker)">
            <EmojiPicker with-custom slack-only @pick="onPick" />
        </Popover>

        <Dialog v-if="isOwn" v-model:visible="confirmingEveryone" modal :header="ctrans('Notify everyone?')" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }">
            <p class="text-sm text-gray-700">{{ ctrans("This will notify everyone in this channel.") }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="busy" @click="confirmingEveryone = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Notify everyone')" :loading="busy" @click="saveEdit(true)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
        <Dialog v-if="isOwn" v-model:visible="confirmingDelete" modal :header="ctrans('Delete message')" :style="{ width: '28rem' }" :breakpoints="{ '640px': '92vw' }">
            <p class="text-sm text-gray-700">{{ ctrans("Delete this message in Slack for everyone? This cannot be undone.") }}</p>
            <p v-if="deleteError" class="mt-2 text-xs text-red-600">{{ deleteError }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" :disabled="busy" @click="confirmingDelete = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" full :label="ctrans('Delete')" :loading="busy" @click="confirmDelete">
                        <template #icon><FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>
