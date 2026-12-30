/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { onUnmounted, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import type { SlackStreamMessage } from "@/Components/Messaging/Slack/SlackMessageRow.vue"

export interface SlackLiveEvent {
    channel_id: number
    is_direct?: boolean
    in_thread?: boolean
    kind: "new" | "changed" | "deleted" | "reaction" | "pin"
    ts: string
    user_id?: number | null
    at: number
    message: SlackStreamMessage | null
    parent: SlackStreamMessage | null
    reactors: Record<string, number[]>
}

const SLACK_LIVE_EVENT = ".slack-message"
const listeners = new Map<string, number>()

/** The Slack chats and threads on this page, for not alerting about what the person is looking at. */
export const openSlackPlaces = ref<string[]>([])
export const slackPlace = (channelId: number, threadTs?: string | null) => `slack:${channelId}${threadTs ? `:${threadTs}` : ""}`

export const useOpenSlackPlace = (place: () => string | null) => {
    let shown: string | null = null
    const leave = () => {
        const index = shown === null ? -1 : openSlackPlaces.value.indexOf(shown)
        if (index !== -1) openSlackPlaces.value = openSlackPlaces.value.filter((_, at) => at !== index)
        shown = null
    }
    watch(place, (next) => {
        leave()
        shown = next
        if (next) openSlackPlaces.value = [...openSlackPlaces.value, next]
    }, { immediate: true })
    onUnmounted(leave)
}

export const slackReloads = ref(0)
export const slackCatchUps = ref(0)

export const reloadSlack = (only: string[]) =>
    router.reload({
        only,
        reset: only.includes("slack_messages") ? ["slack_messages"] : [],
        onSuccess: () => {
            if (only.includes("slack_messages")) slackReloads.value++
        },
    })

export const myReactions = (reactors: Record<string, number[]> | undefined, userId: number | null | undefined): string[] =>
    Object.entries(reactors ?? {}).filter(([, ids]) => userId != null && ids.includes(userId)).map(([name]) => name)

const holdsMention = (value: unknown, userId: number): boolean => {
    if (Array.isArray(value)) return value.some((item) => holdsMention(item, userId))
    if (!value || typeof value !== "object") return false
    const node = value as Record<string, unknown>
    if (node.type === "user" && node.user_id === userId) return true
    if (node.type === "broadcast" && (node.range === "here" || node.range === "channel")) return true
    return Object.values(node).some((child) => typeof child === "object" && holdsMention(child, userId))
}
export const mentionsMe = (message: SlackStreamMessage | null | undefined, userId: number | null | undefined) => !!message && userId != null && holdsMention(message.nodes, userId)

export const isInSlackStream = (message: SlackStreamMessage) => !message.thread_ts || message.thread_ts === message.ts || message.is_broadcast

export const useSlackLiveMany = (channelNames: () => string[], handler: (event: SlackLiveEvent) => void) => {
    const joined = new Set<string>()
    const leave = (name: string) => {
        if (!window.Echo) return
        window.Echo.private(name).stopListening(SLACK_LIVE_EVENT, handler)
        const left = (listeners.get(name) ?? 1) - 1
        if (left <= 0) {
            listeners.delete(name)
            window.Echo.leave(name)
        } else {
            listeners.set(name, left)
        }
        joined.delete(name)
    }
    watch(() => channelNames().join("|"), () => {
        const wanted = new Set(channelNames())
        joined.forEach((name) => wanted.has(name) || leave(name))
        if (!window.Echo) return
        wanted.forEach((name) => {
            if (joined.has(name)) return
            window.Echo.private(name).listen(SLACK_LIVE_EVENT, handler)
            listeners.set(name, (listeners.get(name) ?? 0) + 1)
            joined.add(name)
        })
    }, { immediate: true })
    onUnmounted(() => [...joined].forEach(leave))
}

/**
 * Stands in for a websocket channel where live updates carry ids only (private channels, INI-636): the page fetches the
 * message, which checks access again, and hands it to the open stream, thread and box.
 */
export const FETCHED_SLACK_LIVE = "fetched-slack-live"
const fetchedHandlers = new Set<(event: SlackLiveEvent) => void>()

export const fetchSlackLive = async (event: SlackLiveEvent) => {
    try {
        const { data } = await axios.get(route("grp.chat.staff.slack.live-message", { slackChannel: event.channel_id }), { params: { ts: event.ts } })
        fetchedHandlers.forEach((handler) => handler({ ...data, kind: event.kind }))
    } catch {
        return
    }
}

export const useSlackLive = (channelName: () => string | null | undefined, handler: (event: SlackLiveEvent) => void) => {
    let current: string | null = null
    const stop = () => {
        if (current === FETCHED_SLACK_LIVE) {
            fetchedHandlers.delete(handler)
            current = null
            return
        }
        if (!current || !window.Echo) return
        window.Echo.private(current).stopListening(SLACK_LIVE_EVENT, handler)
        const left = (listeners.get(current) ?? 1) - 1
        if (left <= 0) {
            listeners.delete(current)
            window.Echo.leave(current)
        } else {
            listeners.set(current, left)
        }
        current = null
    }
    watch(channelName, (name) => {
        if (name === current) return
        stop()
        if (name === FETCHED_SLACK_LIVE) {
            fetchedHandlers.add(handler)
            current = name
            return
        }
        if (!name || !window.Echo) return
        window.Echo.private(name).listen(SLACK_LIVE_EVENT, handler)
        listeners.set(name, (listeners.get(name) ?? 0) + 1)
        current = name
    }, { immediate: true })
    onUnmounted(stop)
}
