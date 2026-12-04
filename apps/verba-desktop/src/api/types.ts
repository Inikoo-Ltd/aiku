export interface Avatar {
    original?: string | null
    original_2x?: string | null
}

export interface Participant {
    id: number
    name: string
    handle?: string | null
    avatar?: Avatar | null
    last_seen_at?: number | null
    last_read_at?: string | null
    last_delivered_at?: string | null
}

export interface Team {
    region?: string | null
    logo?: Avatar | null
    is_archived?: boolean
}

export interface Conversation {
    ulid: string
    type: string
    name?: string | null
    purpose?: string | null
    is_open?: boolean
    context_type?: string | null
    context_id?: number | null
    context_label?: string | null
    context_url?: string | null
    participants: Participant[]
    my_left_at?: string | null
    last_message_at?: string | null
    last_message?: string | null
    last_message_is_voice?: boolean
    last_message_user_id?: number | null
    unread_count: number
    has_mention: boolean
    is_muted: boolean
    is_watching?: boolean
    can_call?: boolean
    team?: Team | null
}

export interface ConversationList {
    data: Conversation[]
    avatars?: Record<string, Avatar | null>
}

export interface ReplyTo {
    id: number
    user_id?: number | null
    user_name?: string | null
    text: string
}

export interface FileAttachment {
    id?: string
    name: string
    type?: string | null
    size?: number | null
    is_image?: boolean
    is_video?: boolean
    mime?: string | null
    url: string
    thumbnail_url?: string | null
}

export interface VoiceNote {
    url: string
    duration?: number | null
    status?: "transcribing" | "transcribed" | "not_transcribed" | null
    transcript?: string | null
    listened_by?: number[]
}

export interface Message {
    id: number
    conversation_ulid: string
    user_id: number
    user_name: string
    parent_id?: number | null
    reply_to?: ReplyTo | null
    is_important?: boolean
    is_forwarded?: boolean
    body?: string | null
    mentions?: number[]
    mentioned_me?: boolean
    language_id?: number | null
    translations?: Record<string, string> | unknown[] | null
    reactions?: Record<string, number[]> | unknown[] | null
    image?: Avatar | null
    file?: FileAttachment | null
    attachments?: FileAttachment[]
    voice?: VoiceNote | null
    gif_url?: string | null
    call?: Record<string, unknown> | null
    created_at?: string | null
}

export interface LookStored {
    pattern: string
    colour: string
    style: string
    own_side: string
    bubble_colour: string
}

export interface VerbaSettings {
    user_id: number
    chat_name: string
    chat_theme: string
    wallpaper: { stored: LookStored }
    chat_push: Record<string, boolean>
    polish_button: "polish_and_send" | "polish"
    chat_auto_translate: boolean
    starred: string[]
    nicknames: Record<string, string>
    calls_enabled: boolean
}

export interface RealtimeServer {
    key: string
    cluster?: string | null
    host: string
    port: number
    scheme?: string
}

export interface SignedInUser {
    id: number
    username: string
    name: string
}

export interface Profile {
    language?: { code: string, name: string } | null
}

export interface SlackDesk {
    id: number
    slack_id?: string
    name?: string | null
    topic?: string | null
    is_archived: boolean
    is_private?: boolean
    workspace?: string | null
    other_user_id?: number | null
    in_list?: boolean
    last_message_at?: string | null
    unread_count: number
    unread_mentions: number
    last_read_ts?: string | null
}

export interface SlackDesks {
    slack_channels: SlackDesk[]
    slack_private_channels: SlackDesk[]
    slack_listed_channels: SlackDesk[]
    slack_direct_channels: SlackDesk[]
    slack_live_channel: string | null
    slack_live_team_channels: string[]
}

export interface SlackAuthor {
    key?: string
    user_id?: number | null
    name: string
    avatar?: string | Avatar | null
    is_bot?: boolean
}

export interface SlackReaction {
    name: string
    unicode?: string | null
    url?: string | null
    count: number
}

export interface SlackMessage {
    id: number
    ts: string
    thread_ts?: string | null
    is_deleted?: boolean
    sent_at?: string | null
    reply_count?: number
    is_system?: boolean
    is_gap?: boolean
    author?: SlackAuthor | null
    is_edited?: boolean
    nodes?: unknown[]
    text?: string | null
    reactions?: SlackReaction[]
    files?: FileAttachment[]
}

export interface SlackChannelHeader {
    id: number
    name?: string | null
    is_direct?: boolean
    topic?: string | null
    is_archived?: boolean
    is_private?: boolean
    live_channel?: string | null
    member_count?: number | null
    write?: { allowed: boolean, reason?: string | null } | null
}

export interface SlackMessagePage {
    channel: SlackChannelHeader | null
    data: SlackMessage[]
    next_cursor?: string | null
    prev_cursor?: string | null
}

export interface PresenceStatus {
    emoji?: string | null
    text?: string | null
    until?: string | null
}

export interface Coworker {
    id: number
    name: string
    avatar?: Avatar | null
    in_team?: boolean
    is_close?: boolean
    last_active_at?: number | null
    slack_active?: boolean
    status?: PresenceStatus | null
    quiet_until?: string | null
    leave_until?: string | null
    on_call?: boolean
}

export interface SearchHit {
    message_id: number
    author: string
    sent_at: string
    text: string
}

export interface FilesLinksItem {
    message_id: number
    sent_at: string
    shared_by: string
    key: string
    kind: "file" | "media" | "link"
    file?: FileAttachment | null
    media?: { name?: string | null, thumbnail?: string | null, image?: string | null, gif_url?: string | null } | null
    link?: { url: string, text?: string | null } | null
}

export interface ChatStats {
    range: string
    messages: number
    words: number
    people: number
    active_days: number
    busiest_day?: { day: string, messages: number, words: number } | null
    streak: number
    best_streak: number
    days: { day: string, messages: number, words: number }[]
    hours: [number, number, number][]
    top_people: { name: string, avatar?: string | Avatar | null, messages: number, words: number }[]
}

export interface ScheduledMessage {
    id: number
    state: "pending" | "sending" | "sent" | "failed" | "cancelled"
    text: string
    has_mentions?: boolean
    send_at: string
    send_at_local: string
    failure_reason?: string | null
    target: { kind: "slack" | "verba", id: string | number, name: string }
}

export interface Gif {
    id: string
    preview: string
    url: string
    width?: number
    height?: number
}

export interface MessageDraft {
    subject: string
    description: string
    author: string
    is_private: boolean
    priorities: { label: string, value: string }[]
    modules: { label: string, value: string }[]
}

export interface TaskOptions {
    departments: { value: string, label: string }[]
    my_departments: string[]
    priorities: { value: string, label: string }[]
}

export interface TicketMatch {
    id: number
    reference: string
    subject: string
    status_label?: string | null
}
