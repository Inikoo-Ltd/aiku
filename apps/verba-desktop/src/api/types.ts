export type TextNode = { type: string, [key: string]: unknown }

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

export interface TeamCrestData {
    colour?: string | null
    icon?: string | null
    initials?: string | null
}

export interface Team {
    region?: string | null
    crest?: TeamCrestData | null
    logo?: Avatar | null
    is_archived?: boolean
}

export interface Conversation {
    ulid: string
    type: string
    name?: string | null
    purpose?: string | null
    is_open?: boolean
    is_alerts_feed?: boolean
    is_bot_direct?: boolean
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
    badge_count?: number | null
    is_muted: boolean
    is_watching?: boolean
    slack_attached?: boolean
    can_call?: boolean
    can_invite?: boolean
    can_manage?: boolean
    can_leave?: boolean
    creator_id?: number | null
    members_can_invite?: boolean | null
    image?: Avatar | null
    member_events?: MemberEvent[]
    team?: Team | null
}

export type MemberEventKind = "created" | "invited" | "joined" | "left" | "removed" | "kicked" | "opened" | "made_private" | "members_invite" | "creator_invites" | "photo_changed" | "photo_removed"

export interface MemberEvent {
    user_id: number | null
    name: string | null
    kind: MemberEventKind
    at: string
    subject_id?: number | null
    subject_name?: string | null
}

export interface MembersChange {
    conversation_ulid: string
    is_open: boolean
    participants: Participant[]
    member_events: MemberEvent[]
    creator_id?: number | null
    members_can_invite?: boolean | null
    image?: Avatar | null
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
    audio_type?: string | null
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
    is_edited?: boolean
    body?: string | null
    source?: string | null
    format?: number | null
    nodes?: TextNode[] | null
    plain?: string | null
    translation_nodes?: Record<string, TextNode[]> | unknown[] | null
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
    question?: { ulid?: string, route?: string, status: "waiting" | "working" | "answered" | "limited" | "failed" | "skipped", is_private?: boolean, is_shared?: boolean, asker?: string | null } | null
    assistant?: { of?: string | null, share?: string | null } | null
    approval?: { ulid: string, status: "pending" | "approved" | "declined" | "expired", tool?: string | null, details?: string | null } | null
    alert?: StaffAlertSummary | null
    is_alert_note?: boolean
    created_at?: string | null
    local_state?: "sending" | "failed"
    local_error?: string | null
    local_files?: { name: string, kind: "image" | "video" | "file", url: string | null, size: number }[]
    local_voice?: { url: string, seconds: number } | null
}

export interface LookStored {
    pattern: string
    colour: string
    style: string
    own_side: string
    bubble_colour: string
}

export interface VerbaJoin {
    dm?: unknown
    ops?: unknown
    ops_deadline?: string | null
    deadline_passed?: boolean
    web_url?: string | null
}

export interface VerbaSettings {
    user_id: number
    chat_name: string
    language_id?: number | null
    nickname?: string | null
    chat_theme: string
    chat_themes?: string[]
    wallpaper: { stored: LookStored, patterns?: { key: string, label: string, is_seasonal?: boolean }[], colours?: { key: string, hex: string }[] }
    chat_push: Record<string, boolean>
    polish_button: "polish_and_send" | "polish"
    chat_auto_translate: boolean
    timezone?: string | null
    starred: string[]
    muted_desks?: number[]
    categories?: ChatCategory[]
    nicknames: Record<string, string>
    calls_enabled: boolean
    join?: VerbaJoin | null
    is_verba_admin?: boolean
    colleague_alert_sound?: string
    alert_sounds?: { key: string, label: string }[]
    alert_preview_seconds?: number
    verba_more_room?: boolean
    verba_send_on_drop?: boolean
}

export interface TeamOption {
    id: number
    is_keep?: boolean
    name?: string | null
    region?: string | null
    crest?: TeamCrestData | null
    logo?: Avatar | null
    votes: number
}

export interface TeamReferendum {
    id: number
    kind: "name" | "crest" | "independence"
    organisation?: string | null
    proposer?: string | null
    phase: "options" | "voting" | "counting" | "decided"
    proposals_close_at?: string | null
    votes_close_at?: string | null
    outcome?: "won" | "tie" | "kept" | "no_votes" | "refused" | null
    winning_option_id?: number | null
    may_vote: boolean
    can_add_option: boolean
    my_option_id?: number | null
    options: TeamOption[]
}

export interface TeamRoom {
    positions?: unknown
    organisations: { id: number, name: string, member_ids: number[], is_independent?: boolean, can_propose_independence?: boolean }[]
    crest_icons?: string[]
    can_propose: { name?: boolean, crest?: boolean }
    referendums: TeamReferendum[]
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
    is_notes?: boolean
    in_list?: boolean
    is_joined?: boolean
    is_closed?: boolean
    is_hidden?: boolean
    is_muted?: boolean
    can_leave?: boolean
    can_leave_group?: boolean
    counts_mentions?: boolean
    member_count?: number | null
    requested?: boolean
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
    people?: string[]
}

export type ChatCategorySection = "verbs" | "desks" | "ops"

export interface ChatCategory {
    id: string
    section: ChatCategorySection
    name: string
    items: string[]
}

export interface SlackMessage {
    id: number
    ts: string
    is_pinned?: boolean
    my_reactions?: string[]
    reply_users?: { name: string }[]
    latest_reply_at?: string | null
    thread_ts?: string | null
    is_broadcast?: boolean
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
    voice_listened_by?: number[]
    local_state?: "sending" | "failed"
    local_error?: string | null
    local_asks_everyone?: boolean
    local_files?: { name: string, kind: "image" | "video" | "file", url: string | null, size: number }[]
}

export interface SlackBookmark {
    id: string | number
    title: string
    url: string | null
}

export interface SlackSearchHit {
    id: number
    ts: string
    thread_ts?: string | null
    channel: { id: number, name: string }
    author?: { name: string, avatar?: string | Avatar | null, is_bot?: boolean, user_id?: number | null } | null
    sent_at: string
    is_reply?: boolean
    segments?: unknown[]
    text?: string | null
}

export interface HomeStory {
    id: number | string
    category: string
    importance: number
    headline: string
    blurb?: string | null
    author?: string | null
    avatar?: string | Avatar | null
    where?: string | null
    image?: string | Avatar | null
    url?: string | null
    happened_at: string
}

export interface HomePerson {
    conversation_ulid: string
    user_id: number
    name: string
    avatar?: string | Avatar | null
}

export interface HomeFeed {
    stories: HomeStory[]
    people: HomePerson[]
    starred: HomePerson[]
}

export interface ActivityItem {
    key: string
    kind: "mention" | "thread" | "dm" | "summary"
    replies?: number | null
    at: string
    is_unread: boolean
    read_key: string
    user_id?: number | null
    who?: string | null
    avatar?: string | Avatar | null
    where?: string | null
    text?: string | null
    url?: string | null
}

export interface SlackChannelHeader {
    id: number
    name?: string | null
    is_direct?: boolean
    topic?: string | null
    purpose?: string | null
    is_archived?: boolean
    is_private?: boolean
    live_channel?: string | null
    member_count?: number | null
    member_user_ids?: number[] | null
    pinned_count?: number | null
    bookmarks?: SlackBookmark[] | null
    is_mine?: boolean
    is_listed?: boolean
    write?: SlackWrite | null
    options?: SlackDeskOptions | null
}

export interface SlackDeskOptions {
    can_add_people: boolean
    can_change_topic: boolean
    can_rename: boolean
    can_leave: boolean
    can_archive: boolean
    can_join: boolean
    can_move_to_verba: boolean
}

export interface SlackDeskMember {
    key: string
    user_id: number | null
    name: string
    avatar?: Avatar | null
    is_bot: boolean
}

export interface SlackWrite {
    allowed: boolean
    reason?: string | null
    stand_in?: boolean
    member_count?: number
    max_file_bytes?: number | null
    max_large_file_bytes?: number | null
    people?: { id: string, label: string, user_id?: number | null }[]
    channels?: { id: string, label: string }[]
}

export interface DirectRoutePage {
    sends_to: "slack" | "aiku"
    channel: { id: number, is_archived: boolean, write?: SlackWrite | null } | null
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
    employer?: { id: number, name: string } | null
    is_bot?: boolean
    handle?: string | null
}

export interface SearchHit {
    message_id: number
    author: string
    sent_at: string
    text: string
}

export interface FilesLinksItem {
    message_id: number
    ts?: string | null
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
    has_thread?: boolean
    priorities: { label: string, value: string }[]
    modules: { label: string, value: string }[]
    kinds?: { label: string, value: string }[]
    types?: { label: string, value: string }[]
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

export interface StaffAlertSummary {
    id: number
    status: "open" | "acknowledged" | "resolved"
    occurrences: number
    last_seen_at: string
    acknowledged_by?: string | null
    acknowledged_at?: string | null
    resolved_by?: string | null
    resolved_at?: string | null
}
