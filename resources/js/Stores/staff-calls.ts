/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { defineStore } from "pinia"
import axios from "axios"
import { usePage } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { unattendedHeaders } from "@/Composables/unattendedTab"
import { rememberedDataMode, type StaffCallQualitySample } from "@/Components/Messaging/Call/staffCallQuality"
import { refreshVerbaCounts } from "@/Composables/useVerbaActivity"

export interface StaffMeetingGuest {
    ulid: string
    name: string
}

export interface StaffCall {
    ulid: string
    conversation_ulid: string | null
    conversation_type: "dm" | "group" | "meeting"
    is_direct: boolean
    meeting_url?: string | null
    meeting_locked?: boolean
    guests_waiting: StaffMeetingGuest[]
    guests_in: StaffMeetingGuest[]
    kind: StaffCallKind
    conversation_name: string | null
    started_by_user_id: number
    started_by_name: string
    started_at: string
    elapsed_seconds: number
    local_started_at?: number
    answered_at: string | null
    ended_at: string | null
    silenced_user_ids?: number[]
    meeting_made_by_user_id?: number | null
    host_user_id?: number | null
    removed_user_ids?: number[]
    screen_share_blocked_identities?: string[]
    mic_blocked_identities?: string[]
    outcome: "answered" | "declined" | "missed" | "cancelled" | null
    present_user_ids: number[]
    invites?: StaffCallInvite[]
    joined_user_ids: number[]
    can_record?: boolean
    recording_by?: string | null
}

export type StaffCallKind = "voice" | "video" | "screen"

export interface StaffCallInvite {
    user_id: number
    name: string | null
    invited_by_name: string | null
    invited_by_id?: number | null
    rung_at: string
    state: "ringing" | "missed" | "declined"
}

export interface StaffQuickPerson {
    id: number
    name: string
    avatar: Record<string, string> | null
    starred: boolean
}

export interface StaffCallGuestSession {
    pollUrl: string
    leaveUrl: string
    secret: string
}

export interface StaffCallJoin {
    call: StaffCall
    token: string
    url: string
    withCamera: boolean
    screen?: MediaStream | null
}

export const canShareScreen = (): boolean =>
    typeof navigator !== "undefined" && !!navigator.mediaDevices?.getDisplayMedia && !window.matchMedia("(pointer: coarse)").matches

/**
 * Opens the browser's own screen picker. Call it straight from a click handler, before anything is awaited: browsers
 * only allow the picker during the click.
 */
export const pickScreen = (): Promise<MediaStream> =>
    navigator.mediaDevices.getDisplayMedia({
        video: { width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 15, max: 15 } },
        audio: true,
        selfBrowserSurface: "exclude",
        surfaceSwitching: "include",
        systemAudio: "include",
    } as DisplayMediaStreamOptions).then((stream) => {
        stream.getVideoTracks().forEach((track) => (track.contentHint = "text"))
        return stream
    })

export interface StaffCallCameraCheck {
    isInCall?: boolean
    title: string
    choose: (withCamera: boolean | null) => void
}

const stopStream = (stream?: MediaStream | null) => stream?.getTracks().forEach((track) => track.stop())

const warmCallCode = () => {
    import("livekit-client").catch(() => { })
    import("@/Components/Messaging/Call/StaffCallPanel.vue").catch(() => { })
}

type LeaveReason = "ring_timeout" | null

const xsrfToken = () => decodeURIComponent(document.cookie.split("; ").find((cookie) => cookie.startsWith("XSRF-TOKEN="))?.slice("XSRF-TOKEN=".length) ?? "")

const postLeave = (ulid: string, reason: LeaveReason, keepalive: boolean) => fetch(route("grp.chat.staff.calls.leave", ulid), {
    method: "POST",
    keepalive,
    credentials: "same-origin",
    headers: { "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest", "X-XSRF-TOKEN": xsrfToken(), ...unattendedHeaders() },
    body: JSON.stringify(reason === "ring_timeout" ? { reason } : {}),
})

const errorText = (error: any): string => {
    const status = error?.response?.status
    if (status === 403) return ctrans("You can no longer join this call.")
    if (status === 404) return ctrans("Calls are not available.")
    if (status === 429) return ctrans("Too many tries. Wait a moment and try again.")
    return error?.response?.data?.message || ctrans("The call could not be reached. Check your connection and try again.")
}

export const useStaffCalls = defineStore("staff-calls", {
    state: () => ({
        enabled: false,
        left: {} as Record<string, boolean>,
        calls: {} as Record<string, StaffCall>,
        dismissed: {} as Record<string, boolean>,
        dismissedInvites: {} as Record<string, string>,
        invitesSeenAt: {} as Record<string, number>,
        joining: null as string | null,
        active: null as StaffCallJoin | null,
        error: null as { conversationUlid: string | null; text: string } | null,
        guest: null as StaffCallGuestSession | null,
        meetingError: null as string | null,
        pingSeconds: 20,
        ringSeconds: 30,
        quickPeople: [] as StaffQuickPerson[],
        cameraCheck: null as StaffCallCameraCheck | null,
        cameraCheckViews: 0,
        hasMoved: false,
    }),
    getters: {
        myId: () => usePage().props?.auth?.user?.id as number | undefined,
        liveCallIn: (state) => (conversationUlid: string): StaffCall | null =>
            Object.values(state.calls).find((call) => call.conversation_ulid === conversationUlid && !call.ended_at && !(call.is_direct && state.left[call.ulid])) ?? null,
    },
    actions: {
        async init() {
            try {
                const { data } = await axios.get(route("grp.chat.staff.calls.live"), { headers: { "X-Background-Request": "1" } })
                this.enabled = true
                this.pingSeconds = data.ping_seconds
                this.ringSeconds = data.ring_seconds
                this.quickPeople = data.quick_people ?? []
                data.data.forEach((call: StaffCall) => this.handleBroadcast(call))
            } catch {
                this.enabled = false
            }
        },

        /** After a lost connection: a call that ended meanwhile sends nothing, so one aiku no longer lists goes. */
        async catchUp() {
            if (!this.enabled || this.guest) return
            const known = Object.values(this.calls).filter((call) => !call.ended_at).map((call) => call.ulid)
            try {
                const { data } = await axios.get(route("grp.chat.staff.calls.live"), { headers: { "X-Background-Request": "1" } })
                const live = data.data as StaffCall[]
                known.filter((ulid) => ulid !== this.active?.call.ulid && !live.some((call) => call.ulid === ulid)).forEach((ulid) => delete this.calls[ulid])
                live.forEach((call) => this.handleBroadcast(call))
            } catch { }
        },

        handleBroadcast(call: StaffCall) {
            const before = this.calls[call.ulid]
            const isAway = call.started_by_user_id !== this.myId && !call.present_user_ids.includes(this.myId as number)
            const wasRingingMe = before ? this.myInvite(before)?.state === "ringing" : false
            const stoppedRingingMe = wasRingingMe && this.myInvite(call)?.state !== "ringing"
            if (isAway && ((call.ended_at && !before?.ended_at && (["missed", "cancelled"].includes(call.outcome ?? "") || !!this.myInvite(call))) || stoppedRingingMe)) {
                refreshVerbaCounts()
            }
            call.local_started_at = this.calls[call.ulid]?.local_started_at ?? Date.now() - (call.elapsed_seconds ?? 0) * 1000
            this.calls[call.ulid] = call
            const invite = this.myInvite(call)
            if (invite) this.invitesSeenAt[`${call.ulid}:${invite.rung_at}`] ??= Date.now()
            if (this.active?.call.ulid === call.ulid) {
                this.active.call = call
            }
        },

        myInvite(call: StaffCall): StaffCallInvite | null {
            return call.invites?.find((invite) => invite.user_id === this.myId) ?? null
        },

        isRingingMe(call: StaffCall): boolean {
            const invite = this.myInvite(call)
            if (invite) {
                return !call.ended_at
                    && invite.state === "ringing"
                    && !call.present_user_ids.includes(this.myId as number)
                    && (this.dismissedInvites[call.ulid] ?? "") < invite.rung_at
            }
            return !call.ended_at
                && call.started_by_user_id !== this.myId
                && !call.present_user_ids.includes(this.myId as number)
                && !this.dismissed[call.ulid]
                && !(call.conversation_type !== "dm" && (this.left[call.ulid] || call.joined_user_ids.includes(this.myId as number)))
                && (call.conversation_type !== "dm" || !call.answered_at)
        },

        async endMeetingLink(call: StaffCall): Promise<boolean> {
            const code = call.meeting_url?.split(/[?#]/)[0].split("/").filter(Boolean).pop()
            if (!code) return false
            try {
                await axios.delete(route("grp.chat.staff.meetings.destroy", code))
                return true
            } catch {
                return false
            }
        },

        async checkCamera(title: string, isInCall = false): Promise<boolean | null> {
            if (this.cameraCheck) return null
            if (!this.cameraCheckViews || rememberedDataMode() === "audio") return true
            return new Promise((resolve) => {
                this.cameraCheck = {
                    title,
                    isInCall,
                    choose: (withCamera) => {
                        this.cameraCheck = null
                        resolve(withCamera)
                    },
                }
            })
        },

        async joinMeeting(joinUrl: string, withCamera: boolean, checkCamera = true) {
            if (this.active) return
            if (withCamera && checkCamera) {
                const choice = await this.checkCamera(ctrans("Join the meeting"))
                if (choice === null) return
                withCamera = choice
            }
            this.meetingError = null
            this.joining = joinUrl
            warmCallCode()
            try {
                const { data } = await axios.post(joinUrl)
                this.handleBroadcast(data.call)
                this.active = { ...data, withCamera }
            } catch (error) {
                this.meetingError = errorText(error)
            } finally {
                this.joining = null
            }
        },

        joinAsGuest(join: StaffCallJoin, session: StaffCallGuestSession) {
            this.enabled = true
            this.guest = session
            this.handleBroadcast(join.call)
            this.active = join
        },

        async shareLink(call: StaffCall): Promise<string | null> {
            if (call.meeting_url) return call.meeting_url
            const { data } = await axios.post(route("grp.chat.staff.calls.link", call.ulid))
            return data.url
        },

        async decideGuest(call: StaffCall, guestUlid: string, decision: "admit" | "deny" | "remove") {
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.guests.decide", [call.ulid, guestUlid]), { decision })
                this.handleBroadcast(data.call)
            } catch { }
        },

        async setRecording(call: StaffCall, record: boolean, keepAudioMonths = 0): Promise<boolean> {
            try {
                const { data } = record
                    ? await axios.post(route("grp.chat.staff.calls.recording.start", call.ulid), { keep_audio_months: keepAudioMonths })
                    : await axios.delete(route("grp.chat.staff.calls.recording.stop", call.ulid))
                this.handleBroadcast(data.call)
                return true
            } catch {
                return false
            }
        },

        async actAsHost(call: StaffCall, action: "mute" | "mute-all" | "remove" | "screen-share" | "host", body: Record<string, unknown>): Promise<string | null> {
            try {
                const { data } = await axios.post(route(`grp.chat.staff.calls.${action}`, call.ulid), body)
                this.handleBroadcast(data.call)
                return null
            } catch (failure: any) {
                const status = failure?.response?.status
                if (status === 403) return ctrans("Only the host can do this.")
                if (status === 404) return ctrans("They are no longer in the call.")
                return failure?.response?.data?.errors?.call?.[0] ?? ctrans("That did not work. Try again.")
            }
        },

        async lockMeeting(call: StaffCall, locked: boolean) {
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.lock", call.ulid), { locked })
                this.handleBroadcast(data.call)
            } catch { }
        },

        async start(conversationUlid: string, kind: StaffCallKind, screen: MediaStream | null = null) {
            if (this.active) {
                stopStream(screen)
                return
            }
            let withCamera = kind === "video"
            if (withCamera) {
                const choice = await this.checkCamera(ctrans("Start a video call"))
                if (choice === null || this.active) return
                withCamera = choice
            }
            this.error = null
            this.joining = conversationUlid
            warmCallCode()
            try {
                const { data } = await axios.post(route("grp.chat.staff.conversations.calls.store", conversationUlid), { kind })
                this.handleBroadcast(data.call)
                this.active = { ...data, withCamera, screen }
            } catch (error) {
                stopStream(screen)
                this.error = { conversationUlid, text: errorText(error) }
            } finally {
                this.joining = null
            }
        },

        async accept(call: StaffCall, withCamera: boolean) {
            if (this.active?.call.ulid === call.ulid) return
            if (withCamera) {
                const choice = await this.checkCamera(call.conversation_type === "dm" ? ctrans("Answer with video") : ctrans("Join the call"))
                if (choice === null || this.active?.call.ulid === call.ulid) return
                withCamera = choice
            }
            if (this.active) await this.leave()
            this.error = null
            this.joining = call.conversation_ulid
            warmCallCode()
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.join", call.ulid))
                this.handleBroadcast(data.call)
                this.active = { ...data, withCamera }
            } catch (error) {
                this.error = { conversationUlid: call.conversation_ulid, text: errorText(error) }
                this.dismissed[call.ulid] = true
            } finally {
                this.joining = null
            }
        },

        async rejoin(callUlid: string, withCamera: boolean): Promise<string | null> {
            if (this.active || this.joining) return null
            if (withCamera) {
                const choice = await this.checkCamera(ctrans("Rejoin"))
                if (choice === null || this.active) return null
                withCamera = choice
            }
            this.joining = callUlid
            warmCallCode()
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.join", callUlid))
                this.handleBroadcast(data.call)
                this.active = { ...data, withCamera }
                return null
            } catch (error) {
                return errorText(error)
            } finally {
                this.joining = null
            }
        },

        /** After a lost connection (C12): the new token mounts a fresh panel; the old one stays with the reason when that fails. */
        async rejoinLost(): Promise<string | null> {
            const lost = this.active
            if (!lost) return null
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.join", lost.call.ulid))
                this.handleBroadcast(data.call)
                this.active = { ...data, withCamera: false }
                return null
            } catch (error) {
                return errorText(error)
            }
        },

        async invite(callUlid: string, userIds: number[]): Promise<string | null> {
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.invite", callUlid), { user_ids: userIds })
                this.handleBroadcast(data.call)
                return null
            } catch (error) {
                return errorText(error)
            }
        },

        async decline(call: StaffCall) {
            this.dismissed[call.ulid] = true
            const invite = this.myInvite(call)
            if (invite) this.dismissedInvites[call.ulid] = invite.rung_at
            if (call.conversation_type !== "dm" && !invite) return
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.decline", call.ulid))
                this.handleBroadcast(data.call)
            } catch { }
        },

        async leave(reason: LeaveReason = null) {
            const active = this.active
            if (!active) return
            this.active = null
            this.left[active.call.ulid] = true
            if (this.guest) {
                await axios.post(this.guest.leaveUrl, { secret: this.guest.secret }).catch(() => { })
                return
            }
            for (let attempt = 0; attempt < 3; attempt++) {
                try {
                    const response = await postLeave(active.call.ulid, attempt === 0 ? reason : null, false)
                    if (response.ok) {
                        this.handleBroadcast((await response.json()).call)
                        return
                    }
                    if (response.status === 403 || response.status === 404) return
                } catch { }
                await new Promise((resolve) => setTimeout(resolve, 1000 * (attempt + 1)))
            }
        },

        leaveOnPageHide() {
            const active = this.active
            if (!active) return
            this.active = null
            if (this.guest) {
                fetch(this.guest.leaveUrl, {
                    method: "POST",
                    keepalive: true,
                    credentials: "same-origin",
                    headers: { "Content-Type": "application/json", Accept: "application/json", "X-Requested-With": "XMLHttpRequest", "X-XSRF-TOKEN": xsrfToken() },
                    body: JSON.stringify({ secret: this.guest.secret }),
                }).catch(() => { })
                return
            }
            postLeave(active.call.ulid, null, true).catch(() => { })
        },

        async ping(quality: StaffCallQualitySample | null = null) {
            const active = this.active
            if (!active) return
            if (this.guest) {
                try {
                    const { data } = await axios.post(this.guest.pollUrl, { secret: this.guest.secret }, { headers: { "X-Background-Request": "1" } })
                    if (data.call) this.handleBroadcast(data.call)
                } catch (error: any) {
                    if (error?.response?.status === 404) this.active = null
                }
                return
            }
            try {
                const { data } = await axios.post(route("grp.chat.staff.calls.ping", active.call.ulid), quality ? { quality } : {}, { headers: { "X-Background-Request": "1" } })
                this.handleBroadcast(data.call)
            } catch (error: any) {
                if ([401, 403, 404, 419].includes(error?.response?.status)) {
                    this.active = null
                }
            }
        },
    },
})
