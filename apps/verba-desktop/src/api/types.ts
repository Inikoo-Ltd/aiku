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
    name?: string
    colour?: string | null
}

export interface Conversation {
    ulid: string
    type: string
    name?: string | null
    context_type?: string | null
    context_label?: string | null
    context_url?: string | null
    participants: Participant[]
    last_message_at?: string | null
    last_message?: string | null
    last_message_is_voice?: boolean
    last_message_user_id?: number | null
    unread_count: number
    has_mention: boolean
    is_muted: boolean
    team?: Team | null
}

export interface ConversationList {
    data: Conversation[]
    avatars?: Record<string, Avatar | null>
}

export interface ReplyTo {
    id: number
    user_name?: string | null
    text: string
}

export interface FileAttachment {
    id: string
    name: string
    size?: number | null
    is_image?: boolean
    url: string
    thumbnail_url?: string | null
}

export interface Message {
    id: number
    conversation_ulid: string
    user_id: number
    user_name: string
    reply_to?: ReplyTo | null
    is_forwarded?: boolean
    body?: string | null
    mentioned_me?: boolean
    reactions?: Record<string, number[]> | unknown[] | null
    attachments?: FileAttachment[]
    file?: FileAttachment | null
    voice?: { url: string } | null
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
