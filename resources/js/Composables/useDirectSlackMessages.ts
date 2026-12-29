/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { computed, onUnmounted, ref, watch } from "vue"
import axios from "axios"
import { refreshVerbaCountsSoon } from "@/Composables/useVerbaActivity"
import { ctrans } from "@/Composables/useTrans"
import { slackCatchUps, useSlackLive, type SlackLiveEvent } from "@/Components/Messaging/Slack/slackLive"
import type { SlackStreamMessage } from "@/Components/Messaging/Slack/SlackMessageRow.vue"
import type { SlackWriteState } from "@/Components/Messaging/Slack/SlackMessageComposer.vue"

export interface DirectSlackChannel {
    id: number
    is_archived: boolean
    last_read_ts: string | null
    write: SlackWriteState | null
}

interface DirectSlackPage {
    sends_to: "slack" | "aiku"
    channel: DirectSlackChannel | null
    messages: SlackStreamMessage[]
    has_more: boolean
}

const LIVE_REFRESH_MS = 400
const failedByChat = new Map<string, SlackStreamMessage[]>()

/**
 * The Slack half of a direct chat (INI-635). It lives only in memory while the chat is open: Slack words never go to
 * the chat store, which keeps its messages in the browser and would hold them after they are erased.
 */
export const useDirectSlackMessages = (ulid: () => string | null, userId: () => number | null | undefined, onRead: (channelId: number, ts: string) => void = () => {}) => {
    const channel = ref<DirectSlackChannel | null>(null)
    const sendsTo = ref<"slack" | "aiku" | null>(null)
    const isOpening = ref(false)
    const openError = ref<string | null>(null)
    const messages = ref<SlackStreamMessage[]>([])
    const hasOlder = ref(false)
    const isLoaded = ref(false)
    const isFailed = ref(false)
    let generation = 0
    let isLoadingOlder = false
    let refreshTimer: ReturnType<typeof setTimeout> | null = null

    const fetchPage = async (conversation: string, beforeTs?: string) =>
        (await axios.get(route("grp.chat.staff.conversations.slack-messages.index", { staffConversation: conversation }), {
            params: beforeTs ? { before_ts: beforeTs } : {},
        })).data as DirectSlackPage

    const reset = () => {
        generation++
        channel.value = null
        sendsTo.value = null
        isOpening.value = false
        openError.value = null
        messages.value = []
        hasOlder.value = false
        isLoaded.value = false
        isFailed.value = false
        isLoadingOlder = false
        if (refreshTimer) clearTimeout(refreshTimer)
    }

    const load = async () => {
        const conversation = ulid()
        if (!conversation) return
        const mine = ++generation
        isFailed.value = false
        try {
            const shownFrom = messages.value[0]?.ts
            const newest = await fetchPage(conversation)
            let rows = newest.messages
            let more = newest.has_more
            while (mine === generation && shownFrom && more && rows.length && rows[0].ts > shownFrom) {
                const older = await fetchPage(conversation, rows[0].ts)
                rows = [...older.messages, ...rows]
                more = older.has_more
            }
            if (mine !== generation) return
            channel.value = newest.channel
            sendsTo.value = newest.sends_to
            const waiting = messages.value.filter((message) => message.client_status)
            const failed = (failedByChat.get(conversation) ?? []).filter((message) => !waiting.some((shown) => shown.id === message.id))
            messages.value = [...rows, ...failed, ...waiting]
            hasOlder.value = more
        } catch {
            if (mine === generation) isFailed.value = true
        } finally {
            if (mine === generation) {
                isLoaded.value = true
                isLoadingOlder = false
            }
        }
    }

    const open = async () => {
        const conversation = ulid()
        if (!conversation || isOpening.value) return
        isOpening.value = true
        openError.value = null
        const mine = generation
        try {
            const { data } = await axios.post(route("grp.chat.staff.conversations.slack-direct.store", { staffConversation: conversation }))
            if (mine !== generation) return
            channel.value = data.channel
            sendsTo.value = data.sends_to
            messages.value = data.messages
            hasOlder.value = data.has_more
        } catch (exception: any) {
            if (mine === generation) openError.value = exception?.response?.data?.errors?.slack?.[0] ?? ctrans("Slack could not open this conversation. Try again in a moment.")
        } finally {
            if (ulid() === conversation) isOpening.value = false
        }
    }

    const loadOlder = async () => {
        const conversation = ulid()
        const oldest = messages.value[0]?.ts
        if (!conversation || !oldest || !hasOlder.value || isLoadingOlder) return
        isLoadingOlder = true
        const mine = generation
        try {
            const page = await fetchPage(conversation, oldest)
            if (mine !== generation) return
            messages.value = [...page.messages, ...messages.value]
            hasOlder.value = page.has_more
        } catch {
            if (mine === generation) isFailed.value = true
        } finally {
            if (mine === generation) isLoadingOlder = false
        }
    }

    watch(ulid, () => {
        reset()
        load()
    }, { immediate: true })

    useSlackLive(() => (channel.value && userId() ? (channel.value as { live?: string }).live ?? "grp.slack-direct." + userId() : null), (event: SlackLiveEvent) => {
        if (event.channel_id !== channel.value?.id) return
        if (refreshTimer) clearTimeout(refreshTimer)
        refreshTimer = setTimeout(load, LIVE_REFRESH_MS)
    })

    watch(slackCatchUps, load)

    onUnmounted(reset)

    const showSending = (text: string) => {
        const now = new Date()
        messages.value = [...messages.value, {
            id: -now.getTime(),
            ts: String(now.getTime() / 1000),
            thread_ts: null,
            is_broadcast: false,
            is_deleted: false,
            is_system: false,
            author: { key: null, user_id: userId() ?? null, name: null, avatar: null, is_bot: false },
            sent_at: now.toISOString(),
            is_edited: false,
            versions_url: null,
            is_pinned: false,
            text,
            nodes: [{ type: "paragraph", children: [{ type: "text", text }] }],
            reactions: [],
            my_reactions: [],
            reply_count: 0,
            latest_reply_at: null,
            reply_users: [],
            files: [],
            client_status: "sending",
        }]
    }
    const settleSending = (sent: SlackStreamMessage | null = null) => {
        const index = messages.value.findIndex((message) => message.client_status === "sending")
        if (index === -1) return
        const rows = [...messages.value]
        rows.splice(index, 1, ...(sent && !rows.some((message) => message.ts === sent.ts) ? [sent] : []))
        messages.value = rows
    }

    const failSending = () => {
        messages.value = messages.value.map((message) => (message.client_status === "sending" ? { ...message, client_status: "failed" } : message))
        const conversation = ulid()
        if (conversation) failedByChat.set(conversation, messages.value.filter((message) => message.client_status === "failed"))
    }
    const dropMessage = (id: number) => {
        messages.value = messages.value.filter((message) => message.id !== id)
        const conversation = ulid()
        if (conversation) failedByChat.set(conversation, (failedByChat.get(conversation) ?? []).filter((message) => message.id !== id))
    }

    const dropFailed = (text: string) => {
        const failed = messages.value.find((message) => message.client_status === "failed" && (message.text ?? "").trim() === text.trim())
        if (failed) dropMessage(failed.id)
    }

    const newestTs = computed(() => messages.value.filter((message) => !message.client_status).at(-1)?.ts ?? null)
    const markRead = async (isForThreadsToo = false) => {
        const current = channel.value
        const ts = newestTs.value
        if (!current || !ts || (!isForThreadsToo && (current.last_read_ts ?? "") >= ts)) return
        try {
            await axios.post(route("grp.chat.staff.slack.read", { slackChannel: current.id }), { ts })
            if (channel.value?.id === current.id) channel.value.last_read_ts = ts
            onRead(current.id, ts)
            refreshVerbaCountsSoon()
        } catch {
            return
        }
    }

    return { channel, sendsTo, isOpening, openError, open, messages, hasOlder, isLoaded, isFailed, newestTs, load, loadOlder, markRead, showSending, settleSending, failSending, dropMessage, dropFailed }
}

type Timed = { created_at: string; client_status?: string }

/**
 * How far back both halves are complete. A half that still has older messages hides the other half beyond its oldest
 * one, so the chat never shows a stretch of time with one side missing.
 */
export const directChatHorizon = (aiku: Timed[], aikuHasOlder: boolean, slack: SlackStreamMessage[], slackHasOlder: boolean): number => {
    const oldestAiku = aiku.find((message) => !message.client_status)
    return Math.max(
        aikuHasOlder && oldestAiku ? Date.parse(oldestAiku.created_at) : -Infinity,
        slackHasOlder && slack.length ? Date.parse(slack[0].sent_at) : -Infinity,
    )
}

/**
 * Slack messages grouped by the aiku message they come before; the last group comes after every aiku message.
 */
export const slackMessagesBetween = (aiku: Timed[], slack: SlackStreamMessage[]): SlackStreamMessage[][] => {
    const groups: SlackStreamMessage[][] = Array.from({ length: aiku.length + 1 }, () => [])
    let index = 0
    slack.forEach((message) => {
        const at = Date.parse(message.sent_at)
        while (index < aiku.length && Date.parse(aiku[index].created_at) <= at) index++
        groups[index].push(message)
    })
    return groups
}
