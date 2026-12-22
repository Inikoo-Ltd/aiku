import { apiRequest } from "./http"

export type CallKind = "voice" | "video" | "screen"

export interface CallInvite {
    user_id: number
    name: string
    invited_by_id?: number | null
    invited_by_name?: string | null
    rung_at?: string | null
    state: "ringing" | "missed" | "declined"
}

export interface CallGuest {
    ulid: string
    name: string
}

export interface StaffCall {
    ulid: string
    conversation_ulid: string | null
    silenced_user_ids?: number[]
    conversation_type: string
    conversation_name?: string | null
    kind: CallKind
    is_direct: boolean
    meeting_url?: string | null
    meeting_locked?: boolean
    meeting_made_by_user_id?: number | null
    guests_waiting: CallGuest[]
    guests_in: CallGuest[]
    started_by_user_id: number
    started_by_name: string
    started_at: string
    answered_at?: string | null
    ended_at?: string | null
    outcome?: "answered" | "declined" | "missed" | "cancelled" | null
    present_user_ids: number[]
    joined_user_ids: number[]
    invites: CallInvite[]
    can_record?: boolean
    recording_by?: string | null
    host_user_id?: number | null
    removed_user_ids?: number[]
    screen_share_blocked_identities?: string[]
    mic_blocked_identities?: string[]
}

export interface CallConnection {
    call: StaffCall
    token: string
    url: string
}

export interface CallRow {
    ulid: string
    direction?: string
    who: string
    other_user_id?: number | null
    kind: CallKind
    status: "live" | "declined" | "missed" | "answered" | "no_answer" | "cancelled"
    started_at: string
    duration_seconds?: number | null
    conversation_ulid: string
    can_call_back: boolean
    can_join: boolean
    participants: { id: number | string, name: string, is_guest?: boolean }[]
    summary: null | "unread" | "read" | "pending"
    summary_preview?: string | null
    action_items_count?: number | null
}

export interface CallRecording {
    ulid: string
    status: string
    title?: string | null
    started_by?: string | null
    started_at: string
    duration_seconds?: number | null
    summary?: CallSummaryText | null
    transcript?: TranscriptLine[] | null
    audio?: "deleted" | "kept" | "pending" | null
    audio_url?: string | null
    delete_audio_at?: string | null
    people?: { id: number, name: string }[]
}

export interface CallSummaryText {
    summary?: string | null
    decisions?: string[] | null
    action_items?: string[] | null
}

export interface TranscriptLine {
    at: number
    speaker: string
    text: string
}

export type RecordingPart = "summary" | "decisions" | "action_items" | "transcript"

export const translateRecording = (ulid: string, part: RecordingPart, language: string) =>
    apiRequest<{ part: RecordingPart, language: string, content: string | string[] | TranscriptLine[] }>("POST", `verba/call-recordings/${ulid}/translate`, { part, language })

export const startCall = (conversationUlid: string, kind: CallKind) => apiRequest<CallConnection>("POST", `verba/conversations/${conversationUlid}/calls`, { kind })

export const joinCall = (ulid: string) => apiRequest<CallConnection>("POST", `verba/calls/${ulid}/join`, {})

export const joinMeeting = (code: string) => apiRequest<CallConnection>("POST", `verba/meetings/${code}/join`, {})

export const declineCall = (ulid: string) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/decline`, {}).then((response) => response.call)

export const leaveCall = (ulid: string, reason?: "ring_timeout") => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/leave`, { reason }).then((response) => response.call)

export const inviteToCall = (ulid: string, userIds: number[]) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/invite`, { user_ids: userIds }).then((response) => response.call)

export const pingCall = (ulid: string, quality?: Record<string, unknown>) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/ping`, quality ? { quality } : {}).then((response) => response.call)

export const lockCall = (ulid: string, locked: boolean) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/lock`, { locked }).then((response) => response.call)

export const muteInCall = (ulid: string, identity: string, muted = true) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/mute`, { identity, muted }).then((response) => response.call)

export const muteAllInCall = (ulid: string, muted: boolean) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/mute-all`, { muted }).then((response) => response.call)

export const removeFromCall = (ulid: string, identity: string) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/remove`, { identity }).then((response) => response.call)

export const allowScreenShareInCall = (ulid: string, identity: string, allowed: boolean) =>
    apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/screen-share`, { identity, allowed }).then((response) => response.call)

export const handOverHost = (ulid: string, userId: number) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/host`, { user_id: userId }).then((response) => response.call)

export const callLink = (ulid: string) => apiRequest<{ url: string }>("POST", `verba/calls/${ulid}/link`, {}).then((response) => response.url)

export const decideGuest = (ulid: string, guestUlid: string, decision: "admit" | "deny" | "remove") =>
    apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/guests/${guestUlid}`, { decision }).then((response) => response.call)

export const startRecording = (ulid: string, keepAudioMonths: number) => apiRequest<{ call: StaffCall }>("POST", `verba/calls/${ulid}/recording`, { keep_audio_months: keepAudioMonths }).then((response) => response.call)

export const stopRecording = (ulid: string) => apiRequest<{ call: StaffCall }>("DELETE", `verba/calls/${ulid}/recording`).then((response) => response.call)

export const loadLiveCalls = () => apiRequest<{ data: StaffCall[], ping_seconds: number, ring_seconds: number }>("GET", "verba/calls/live")

export const loadCallRows = (page = 1) =>
    apiRequest<{ data: CallRow[], meta?: { current_page: number, last_page: number } }>("GET", `verba/calls/items?page=${page}`)

export const markCallsSeen = () => apiRequest<unknown>("POST", "verba/calls/seen", {})

export const loadCallSummary = (ulid: string) =>
    apiRequest<{ call: { ulid: string, title?: string | null, kind: CallKind, started_at: string }, recordings: CallRecording[] }>("GET", `verba/calls/${ulid}/summary`)

export const createMeeting = (title?: string) => apiRequest<{ url: string, code: string, title?: string | null }>("POST", "verba/meetings", { title: title || undefined })

export const endMeeting = (code: string) => apiRequest<{ ended: boolean }>("DELETE", `verba/meetings/${code}`)
