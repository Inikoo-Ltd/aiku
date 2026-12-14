/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import axios from "axios"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import { refreshVerbaCountsSoon } from "@/Composables/useVerbaActivity"

export type SlackUnreadDetail = { channel_id: number; unread_count: number; unread_mentions: number; last_read_ts: string | null }

export const SLACK_UNREAD_EVENT = "verba:slack-unread"

export const markSlackMessageUnread = async (channelId: number, ts: string | null = null): Promise<SlackUnreadDetail | null> => {
    try {
        const { data } = await axios.post(route("grp.chat.staff.slack.unread", { slackChannel: channelId }), { ts })
        const detail: SlackUnreadDetail = { channel_id: channelId, ...data }
        const store = useStaffMessaging()
        if (detail.unread_count > 0) store.keepUnread("slack-" + channelId)
        store.setSlackDeskUnread(channelId, detail.unread_count)
        store.loadSlackDirects()
        window.dispatchEvent(new CustomEvent<SlackUnreadDetail>(SLACK_UNREAD_EVENT, { detail }))
        refreshVerbaCountsSoon()
        return detail
    } catch {
        return null
    }
}
