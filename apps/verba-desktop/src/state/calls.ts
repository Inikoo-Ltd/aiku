import { phrase, t } from "../i18n"
import { UserFacingError } from "../api/http"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { ConnectionQuality, createLocalVideoTrack, DisconnectReason, LocalAudioTrack, LocalVideoTrack, Room, RoomEvent, Track, VideoQuality, type Participant, type RemoteParticipant, type RemoteTrack } from "livekit-client"
import { markRaw, reactive, shallowRef, watch, type Raw } from "vue"
import { callLink, declineCall, endMeeting, inviteToCall, joinCall, joinMeeting, leaveCall, pingCall, startCall, type CallConnection, type CallKind, type StaffCall, loadLiveCalls } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { hideUnlessFullscreen } from "../desktop/platform"
import { devicePreferences, microphoneOptions, isWindowFocused, showPopup } from "../desktop/desktop"
import { ringtone } from "./ringtone"
import { namedPerson } from "./mrkdwn"
import { applyCallBackground, callBackground, CallBackgroundError, chooseCallBackground, type CallBackgroundChoice } from "./callBackground"
import { callQualitySampler } from "./callQuality"
import { callWindow, closeCallWindow, closeRingWindow, discardPreparedCallWindow, forwardCallEvent, openCallWindow, openRingWindow, prepareCallWindow, ringWindow, windowRole } from "../desktop/callWindows"
import { emitTo } from "@tauri-apps/api/event"
import { Channel, invoke } from "@tauri-apps/api/core"
import { fetch as nativeFetch } from "@tauri-apps/plugin-http"

const PING_EVERY_MS = 20000
const QUALITY_WAIT_MS = 2000
const RING_SECONDS = 30
const RING_WINDOW_GRACE_MS = 1500
const CHAT_TOPIC = "meeting-chat"
const MARKS_TOPIC = "marks"
const HOST_TOPIC = "host"
const CALL_NOTICE_MS = 6000

export interface CallPerson {
    identity: string
    name: string
    isLocal: boolean
    isSpeaking: boolean
    isMuted: boolean
    isSharing: boolean
    cameraTrack: Raw<Track> | null
    screenTrack: Raw<Track> | null
    quality: QualityName
}

export interface MeetingChatLine {
    id: number
    identity: string
    from: string
    text: string
    at: number
    isMine: boolean
}

export interface Mark {
    key: string
    identity: string
    name: string
    colour: string
    sharer: string
    points: number[]
    lastAt: number
    endedAt: number | null
}

export interface MarkPointer {
    identity: string
    name: string
    colour: string
    sharer: string
    x: number
    y: number
    at: number
}

export type DataUse = "auto" | "low" | "audio"

const DATA_USE_KEY = "verba.call-data-use"

function rememberedDataUse(): DataUse {
    const saved = localStorage.getItem(DATA_USE_KEY)
    return saved === "low" || saved === "audio" ? saved : "auto"
}

const MARK_COLOURS = ["#ef4444", "#f59e0b", "#22c55e", "#06b6d4", "#3b82f6", "#a855f7", "#ec4899", "#84cc16"]

export function markColour(identity: string): string {
    let hash = 0
    for (const character of identity) {
        hash = (hash * 31 + character.charCodeAt(0)) | 0
    }
    return MARK_COLOURS[Math.abs(hash) % MARK_COLOURS.length]
}

export const MARK_FADE_AFTER_MS = 3000
export const MARK_FADE_MS = 1000
const MARK_STALE_MS = 10000
const POINTER_SHOWN_MS = 3000
const POINTS_PER_SECOND = 150

export function markOpacity(mark: Mark, now: number): number {
    const endedAt = mark.endedAt ?? (now - mark.lastAt > MARK_STALE_MS ? mark.lastAt : null)
    if (endedAt === null) {
        return 1
    }
    return Math.max(0, Math.min(1, 1 - (now - endedAt - MARK_FADE_AFTER_MS) / MARK_FADE_MS))
}

export function dropFadedMarks(now = Date.now()) {
    const active = calls.active
    if (active && active.marks.some((mark) => markOpacity(mark, now) === 0)) {
        active.marks = active.marks.filter((mark) => markOpacity(mark, now) > 0)
    }
    if (active && active.pointers.some((pointer) => now - pointer.at > POINTER_SHOWN_MS)) {
        active.pointers = active.pointers.filter((pointer) => now - pointer.at <= POINTER_SHOWN_MS)
    }
}

const markBudgets = new Map<string, { points: number, at: number }>()

function isWithinMarkBudget(identity: string, points: number): boolean {
    const now = performance.now()
    const budget = markBudgets.get(identity) ?? { points: POINTS_PER_SECOND, at: now }
    budget.points = Math.min(POINTS_PER_SECOND, budget.points + ((now - budget.at) / 1000) * POINTS_PER_SECOND)
    budget.at = now
    markBudgets.set(identity, budget)
    if (budget.points < points) {
        return false
    }
    budget.points -= points
    return true
}

let chatLineId = 0

export const calls = reactive({
    active: null as null | {
        call: StaffCall
        isConnecting: boolean
        isMinimised: boolean
        microphoneOn: boolean
        cameraOn: boolean
        screenOn: boolean
        isCheckingCamera: boolean
        dataUse: DataUse
        layout: "grid" | "focus"
        focusKey: string | null
        connection: CallConnectionStats
        people: CallPerson[]
        chat: MeetingChatLine[]
        unreadChat: number
        marks: Mark[]
        pointers: MarkPointer[]
        drawingOffOn: string[]
        quality: "excellent" | "good" | "weak" | "lost" | "unknown"
        problem: string | null
        notice: string | null
        isSoundBlocked: boolean
        isPickingScreen: boolean
        isDropped: boolean
        isMoved: boolean
    },
    incoming: null as StaffCall | null,
    started: [] as StaffCall[],
    callingWho: null as { name: string, userId: number | null } | null,
    myId: 0,
})

export const callEnd = reactive({ reason: null as string | null })

export const isMeetingCall = (call: StaffCall | null | undefined) => !!call && (!!call.meeting_url || call.conversation_type === "meeting")

export const hostIdOf = (call: StaffCall | null | undefined) => (isMeetingCall(call) ? call?.host_user_id ?? null : null)

export const amHostOf = (call: StaffCall | null | undefined) => !!calls.myId && hostIdOf(call) === calls.myId

const myIdentity = () => room.value?.localParticipant.identity ?? String(calls.myId)

export const isScreenShareBlocked = () => !!calls.active?.call.screen_share_blocked_identities?.includes(myIdentity())

export const isMicrophoneBlockedFor = (call: StaffCall | null | undefined, identity: string) => isMeetingCall(call) && !!call?.mic_blocked_identities?.includes(identity)

export const isMicrophoneBlocked = () => isMicrophoneBlockedFor(calls.active?.call, myIdentity())

let callNoticeTimer: ReturnType<typeof setTimeout> | undefined

function showCallNotice(text: string) {
    const active = calls.active
    if (!active) {
        return
    }
    active.notice = text
    clearTimeout(callNoticeTimer)
    callNoticeTimer = setTimeout(() => {
        if (calls.active?.notice === text) {
            calls.active.notice = null
        }
    }, CALL_NOTICE_MS)
}

const room = shallowRef<Room | null>(null)
let pingTimer: ReturnType<typeof setInterval> | undefined
let statsTimer: ReturnType<typeof setInterval> | undefined
let lastSent = { packets: 0, lost: 0 }

export interface CallConnectionStats {
    pings: { at: number, ms: number }[]
    lastPing: number | null
    averagePing: number | null
    packetLoss: number | null
    jitter: number | null
    server: string
}

const STATS_EVERY_MS = 2000
const PING_HISTORY = 150

function serverNameOf(url: string): string {
    try {
        return new URL(url).hostname
    } catch {
        return url
    }
}

async function readConnectionStats() {
    const active = calls.active
    const microphone = room.value?.localParticipant.getTrackPublication(Track.Source.Microphone)?.track as LocalAudioTrack | undefined
    if (!active || !microphone) {
        return
    }
    const stats = await microphone.getSenderStats().catch(() => undefined)
    if (!stats || !calls.active) {
        return
    }
    const connection = calls.active.connection
    if (typeof stats.roundTripTime === "number") {
        const ms = Math.round(stats.roundTripTime * 1000)
        connection.pings = [...connection.pings, { at: Date.now(), ms }].slice(-PING_HISTORY)
        connection.lastPing = ms
        connection.averagePing = Math.round(connection.pings.reduce((total, ping) => total + ping.ms, 0) / connection.pings.length)
    }
    const sent = stats.packetsSent ?? 0
    const lost = stats.packetsLost ?? 0
    const sentNow = sent - lastSent.packets
    const lostNow = Math.max(0, lost - lastSent.lost)
    if (sentNow > 0) {
        connection.packetLoss = Math.round((lostNow / (sentNow + lostNow)) * 1000) / 10
    }
    lastSent = { packets: sent, lost }
    if (typeof stats.jitter === "number") {
        connection.jitter = Math.round(stats.jitter * 1000)
    }
}
let ringTimer: ReturnType<typeof setTimeout> | undefined
let wasCameraOn = false

function personFrom(participant: Participant, isLocal: boolean): CallPerson {
    const camera = participant.getTrackPublication(Track.Source.Camera)
    const screen = participant.getTrackPublication(Track.Source.ScreenShare)
    const microphone = participant.getTrackPublication(Track.Source.Microphone)
    return {
        identity: participant.identity,
        name: namedPerson(participant.identity, participant.name || t("Guest")),
        isLocal,
        isSpeaking: participant.isSpeaking,
        isMuted: !microphone || microphone.isMuted,
        isSharing: participant.isScreenShareEnabled,
        cameraTrack: camera?.track && !camera.isMuted ? markRaw(camera.track) : null,
        screenTrack: screen?.track && !screen.isMuted ? markRaw(screen.track) : null,
        quality: qualityName(participant.connectionQuality),
    }
}

function refreshPeople() {
    const current = room.value
    const active = calls.active
    if (!current || !active) {
        return
    }
    active.people = [personFrom(current.localParticipant, true), ...[...current.remoteParticipants.values()].map((participant: RemoteParticipant) => personFrom(participant, false))]
    active.microphoneOn = current.localParticipant.isMicrophoneEnabled
    active.cameraOn = current.localParticipant.isCameraEnabled
    active.screenOn = current.localParticipant.isScreenShareEnabled
    const sharing = [current.localParticipant, ...current.remoteParticipants.values()].filter((participant) => participant.isScreenShareEnabled).map((participant) => participant.identity)
    if (active.drawingOffOn.some((identity) => !sharing.includes(identity))) {
        active.drawingOffOn = active.drawingOffOn.filter((identity) => sharing.includes(identity))
    }
}

type QualityName = "excellent" | "good" | "weak" | "lost" | "unknown"

const qualityNames: Record<string, QualityName> = {
    [ConnectionQuality.Excellent]: "excellent",
    [ConnectionQuality.Good]: "good",
    [ConnectionQuality.Poor]: "weak",
    [ConnectionQuality.Lost]: "lost",
}

const qualityName = (quality: ConnectionQuality): QualityName => qualityNames[quality] ?? "unknown"

function onData(payload: Uint8Array, participant?: RemoteParticipant, _kind?: unknown, topic?: string) {
    const active = calls.active
    if (!active) {
        return
    }
    let message: Record<string, unknown>
    try {
        message = JSON.parse(new TextDecoder().decode(payload))
    } catch {
        return
    }
    if (topic === HOST_TOPIC) {
        if (!participant) {
            void followHost(message)
        }
        return
    }
    if (topic === CHAT_TOPIC && typeof message.m === "string" && message.m.trim()) {
        active.chat.push({ id: ++chatLineId, identity: participant?.identity ?? "", from: participant ? namedPerson(participant.identity, participant.name || t("Guest")) : t("Someone"), text: message.m.trim().slice(0, 1000), at: Date.now(), isMine: false })
        active.unreadChat += 1
    } else if (topic === MARKS_TOPIC && participant) {
        const sharer = String(message.s ?? "")
        if (message.t === "o") {
            if (sharer === participant.identity) {
                switchDrawing(sharer, message.off !== true)
            }
            return
        }
        if (active.drawingOffOn.includes(sharer) && sharer !== participant.identity) {
            return
        }
        if (!isWithinMarkBudget(participant.identity, Array.isArray(message.p) ? Math.max(1, message.p.length / 2) : 1)) {
            return
        }
        if (message.t === "p" && Number.isFinite(message.x) && Number.isFinite(message.y)) {
            showPointer(participant.identity, namedPerson(participant.identity, participant.name || t("Guest")), sharer, Math.min(1, Math.max(0, message.x as number)), Math.min(1, Math.max(0, message.y as number)))
        } else if (message.t === "h") {
            active.pointers = active.pointers.filter((pointer) => pointer.identity !== participant.identity)
        } else if (message.t === "c") {
            active.marks = active.marks.filter((mark) => mark.identity !== participant.identity)
            active.pointers = active.pointers.filter((pointer) => pointer.identity !== participant.identity)
        } else if (message.t === "d" && Number.isInteger(message.k) && Array.isArray(message.p)) {
            const points = (message.p as unknown[]).filter((value): value is number => typeof value === "number" && Number.isFinite(value)).map((value) => Math.min(1, Math.max(0, value)))
            const key = `${participant.identity}:${message.k}`
            const now = Date.now()
            const existing = active.marks.find((mark) => mark.key === key)
            const mark = existing ?? { key, identity: participant.identity, name: namedPerson(participant.identity, participant.name || t("Guest")), colour: markColour(participant.identity), sharer, points: [], lastAt: now, endedAt: null }
            mark.points.push(...points.slice(0, points.length - (points.length % 2)))
            mark.lastAt = now
            if (message.e === 1) {
                mark.endedAt = now
            }
            if (!existing) {
                active.marks.push(mark)
            }
        }
    }
}

async function followHost(message: Record<string, unknown>) {
    const active = calls.active
    if (!active) {
        return
    }
    const hostId = hostIdOf(active.call)
    const by = typeof message.by === "string" && message.by.trim() ? namedPerson(hostId, message.by.trim()) : t("The host")
    if (message.kind === "muted") {
        await room.value?.localParticipant.setMicrophoneEnabled(false).catch(() => undefined)
        refreshPeople()
        showCallNotice(t(":name muted you.", { name: by }))
    } else if (message.kind === "unmuted") {
        showCallNotice(t(":name let you speak again.", { name: by }))
    } else if (message.kind === "screen_share_stopped") {
        active.isPickingScreen = false
        await stopScreenShare().catch(() => undefined)
        showCallNotice(t(":name stopped your screen share.", { name: by }))
    } else if (message.kind === "screen_share_allowed") {
        showCallNotice(t(":name let you share your screen again.", { name: by }))
    } else if (message.kind === "removed") {
        callEnd.reason = t(":name removed you from the meeting.", { name: by })
        await finishCall(false, true)
    }
}

const settledRings = new Set<string>()
const dismissedCalls = new Set<string>()
const announcedCalls = new Set<string>()
const MADE_MEETINGS_KEY = "verba.made-meetings"
const MADE_MEETINGS_KEPT = 20

function madeMeetings(): string[] {
    try {
        const saved = JSON.parse(localStorage.getItem(MADE_MEETINGS_KEY) ?? "[]")
        return Array.isArray(saved) ? saved.filter((code) => typeof code === "string") : []
    } catch {
        return []
    }
}

export const meetingCodeOf = (url: string | null | undefined) => url?.split(/[?#]/)[0].split("/").filter(Boolean).pop() ?? null

export function rememberMadeMeeting(code: string | null) {
    if (code) {
        localStorage.setItem(MADE_MEETINGS_KEY, JSON.stringify([...madeMeetings().filter((made) => made !== code), code].slice(-MADE_MEETINGS_KEPT)))
    }
}

export const mayEndLinkOf = (call: StaffCall) => !!call.meeting_url && (call.meeting_made_by_user_id ? call.meeting_made_by_user_id === calls.myId : madeMeetings().includes(meetingCodeOf(call.meeting_url) ?? ""))

export async function meetingLinkOf(call: StaffCall): Promise<string> {
    if (call.meeting_url) {
        return call.meeting_url
    }
    const url = await callLink(call.ulid)
    rememberMadeMeeting(meetingCodeOf(url))
    return url
}

export async function endMeetingLink() {
    const code = meetingCodeOf(calls.active?.call.meeting_url)
    if (code) {
        await endMeeting(code)
        await finishCall(true)
    }
}

async function connect(connection: CallConnection, withCamera: boolean, shareScreen = false) {
    stopRinging()
    wasCameraOn = false
    calls.incoming = null
    callEnd.reason = null
    calls.active = {
        call: connection.call,
        isConnecting: true,
        isMinimised: false,
        microphoneOn: true,
        cameraOn: false,
        screenOn: false,
        isCheckingCamera: false,
        dataUse: rememberedDataUse(),
        layout: "focus",
        focusKey: null,
        connection: { pings: [], lastPing: null, averagePing: null, packetLoss: null, jitter: null, server: serverNameOf(connection.url) },
        people: [],
        chat: [],
        unreadChat: 0,
        marks: [],
        pointers: [],
        drawingOffOn: [],
        quality: "unknown",
        problem: null,
        notice: null,
        isSoundBlocked: false,
        isPickingScreen: false,
        isDropped: false,
        isMoved: false,
    }
    const newRoom = new Room({
        adaptiveStream: true,
        dynacast: true,
        audioCaptureDefaults: { ...microphoneOptions(), deviceId: devicePreferences.microphoneId || { ideal: "default" } },
        ...(devicePreferences.speakerId ? { audioOutput: { deviceId: devicePreferences.speakerId } } : {}),
    })
    room.value = markRaw(newRoom)
    newRoom
        .on(RoomEvent.ParticipantConnected, () => {
            refreshPeople()
            tellNewcomerDrawingIsOff()
        })
        .on(RoomEvent.TrackPublished, applyRemoteDataUse)
        .on(RoomEvent.ParticipantDisconnected, refreshPeople)
        .on(RoomEvent.TrackSubscribed, (track) => {
            playRemoteSound(track)
            refreshPeople()
        })
        .on(RoomEvent.TrackUnsubscribed, (track) => {
            if (track.kind === Track.Kind.Audio) {
                track.detach().forEach((element) => element.remove())
            }
            refreshPeople()
        })
        .on(RoomEvent.AudioPlaybackStatusChanged, () => {
            if (calls.active) {
                calls.active.isSoundBlocked = !newRoom.canPlaybackAudio
            }
        })
        .on(RoomEvent.TrackMuted, refreshPeople)
        .on(RoomEvent.TrackUnmuted, refreshPeople)
        .on(RoomEvent.LocalTrackPublished, refreshPeople)
        .on(RoomEvent.LocalTrackUnpublished, refreshPeople)
        .on(RoomEvent.ActiveSpeakersChanged, refreshPeople)
        .on(RoomEvent.DataReceived, onData)
        .on(RoomEvent.ConnectionQualityChanged, (quality, participant) => {
            if (participant.isLocal && calls.active) {
                calls.active.quality = qualityName(quality)
            }
            refreshPeople()
        })
        .on(RoomEvent.Disconnected, (reason?: DisconnectReason) => {
            if (room.value !== newRoom) {
                return
            }
            if (reason === DisconnectReason.CLIENT_INITIATED) {
                void finishCall(false)
                return
            }
            dropCall(connection.call.ulid, reason, connection.url)
        })
    const isThisCall = () => room.value === newRoom && calls.active?.call.ulid === connection.call.ulid
    const showProblem = (message: string) => {
        if (isThisCall() && calls.active) {
            calls.active.problem = message
        }
    }
    let isConnected = false
    try {
        if (typeof RTCPeerConnection === "undefined" || !navigator.mediaDevices?.getUserMedia) {
            throw new UserFacingError(t("this computer's system web engine has no support for calls. Update the system, then try again."))
        }
        await newRoom.connect(connection.url, connection.token)
        isConnected = true
        applyRemoteDataUse()
        await newRoom.startAudio().catch(() => undefined)
        if (isThisCall() && calls.active) {
            calls.active.isSoundBlocked = !newRoom.canPlaybackAudio
        }
    } catch (error) {
        logCallProblem(`could not connect to ${connection.call.ulid}: ${(error as Error).message}`)
        if (isThisCall()) {
            dropCall(connection.call.ulid, DisconnectReason.JOIN_FAILURE, connection.url)
            if (error instanceof UserFacingError && calls.active) {
                calls.active.problem = error.message
            }
        }
    }
    if (isConnected && isThisCall()) {
        const available = await readMediaDevices()
        if (available.hasMicrophone && !isMicrophoneBlocked()) {
            await newRoom.localParticipant.setMicrophoneEnabled(true).catch((error: Error) => showProblem(deviceProblemOf("microphone", error)))
        }
        if (withCamera && available.hasCamera && isThisCall() && calls.active?.dataUse !== "audio") {
            await startCamera().catch((error: Error) => showProblem(cameraProblemOf(error)))
        }
        if (shareScreen && isThisCall() && calls.active) {
            if (IS_LINUX) {
                await shareWithSystemPicker().catch((error: Error) => showProblem(deviceProblemOf("screen", error)))
            } else {
                calls.active.isPickingScreen = true
            }
        }
    }
    if (!isThisCall()) {
        return
    }
    if (calls.active) {
        calls.active.isConnecting = false
    }
    refreshPeople()
    clearInterval(statsTimer)
    lastSent = { packets: 0, lost: 0 }
    statsTimer = setInterval(() => void readConnectionStats(), STATS_EVERY_MS)
    clearInterval(pingTimer)
    const sampleQuality = callQualitySampler(newRoom)
    pingTimer = setInterval(async () => {
        const sample = await Promise.race([sampleQuality().catch(() => null), new Promise<null>((resolve) => setTimeout(() => resolve(null), QUALITY_WAIT_MS))])
        const active = calls.active
        if (active && isThisCall()) {
            void pingCall(active.call.ulid, sample ?? undefined).then((call) => {
                if (calls.active?.call.ulid === call.ulid) {
                    calls.active.call = call
                    if (call.ended_at) {
                        void finishCall(false)
                    }
                }
            }).catch(() => undefined)
        }
    }, PING_EVERY_MS)
}

const CALL_SOUND_ATTRIBUTE = "data-call-sound"

function playRemoteSound(track: RemoteTrack) {
    if (track.kind !== Track.Kind.Audio) {
        return
    }
    const element = track.attach()
    element.setAttribute(CALL_SOUND_ATTRIBUTE, "")
    document.body.appendChild(element)
}

function removeCallSounds() {
    document.querySelectorAll(`[${CALL_SOUND_ATTRIBUTE}]`).forEach((element) => element.remove())
}

export async function allowCallSound() {
    const current = room.value
    if (!current) {
        return
    }
    await current.startAudio().catch(() => undefined)
    if (calls.active) {
        calls.active.isSoundBlocked = !current.canPlaybackAudio
    }
}

async function finishCall(tellServer: boolean, keepWindow = false) {
    const active = calls.active
    if (windowRole === "call" && active && !keepWindow) {
        void hideUnlessFullscreen()
    }
    if (nativeShare) {
        void invoke("stop_share_capture").catch(() => undefined)
        nativeShare.track.stop()
        nativeShare = null
    }
    clearInterval(statsTimer)
    clearInterval(pingTimer)
    markBudgets.clear()
    const current = room.value
    room.value = null
    calls.active = null
    if (current) {
        await current.disconnect().catch(() => undefined)
    }
    removeCallSounds()
    if (tellServer && active && !active.isMoved) {
        await leaveCall(active.call.ulid).catch(() => undefined)
    }
    if (windowRole === "call" && active && !keepWindow) {
        await emitTo("main", "call:closed").catch(() => undefined)
        await getCurrentWindow().destroy().catch(() => undefined)
    }
}

let chatNameOf: (conversationUlid: string) => { name: string, userId: number | null } | null = () => null

export function nameChatsWith(resolver: (conversationUlid: string) => { name: string, userId: number | null } | null) {
    chatNameOf = resolver
}

export async function startCallIn(conversationUlid: string, kind: CallKind) {
    if (windowRole === "main") {
        const who = chatNameOf(conversationUlid)
        await openCallWindow({ type: "start", conversationUlid, kind, name: who?.name ?? "", userId: who?.userId ?? null })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    await connect(await startCall(conversationUlid, kind), kind === "video", kind === "screen")
}

export async function answerIncoming(withCamera: boolean) {
    const call = calls.incoming
    if (!call) {
        return
    }
    if (windowRole === "main") {
        settledRings.add(ringKeyOf(call))
        calls.incoming = null
        stopRinging()
        void closeRingWindow()
        await openCallWindow({ type: "join", callUlid: call.ulid, kind: call.kind, withCamera, name: call.conversation_name && !call.is_direct ? call.conversation_name : call.started_by_name })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    try {
        await connect(await joinCall(call.ulid), withCamera)
    } catch (error) {
        calls.incoming = null
        stopRinging()
        throw new Error(firstProblemOf(error))
    }
}

export async function rejoin(callUlid: string, kind: CallKind = "voice", withCamera = kind === "video", name = "") {
    if (windowRole === "main") {
        await openCallWindow({ type: "join", callUlid, kind, withCamera, name })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    await connect(await joinCall(callUlid), withCamera)
}

export async function joinMeetingByCode(code: string, inviteUserIds: number[] = [], name?: string) {
    if (windowRole === "main") {
        await openCallWindow({ type: "meeting", code, name: name || t("Meeting"), inviteUserIds })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    await connect(await joinMeeting(code), false)
    if (calls.active && inviteUserIds.length) {
        await inviteToCall(calls.active.call.ulid, inviteUserIds)
    }
}

export async function declineIncoming() {
    const call = calls.incoming
    if (call) {
        settledRings.add(ringKeyOf(call))
    }
    calls.incoming = null
    stopRinging()
    void closeRingWindow()
    void discardPreparedCallWindow()
    if (call) {
        await declineCall(call.ulid).catch(() => undefined)
    }
}

export const hangUp = () => finishCall(true)

const webEngine = (() => {
    const edge = /Edg\/(\d+)/.exec(navigator.userAgent)
    if (edge) {
        return { isWebView2: true, version: edge[1] }
    }
    return { isWebView2: false, version: /AppleWebKit\/([\d.]+)/.exec(navigator.userAgent)?.[1] ?? "unknown" }
})()

const DEVICE_PROBLEMS = {
    microphone: {
        denied: phrase("Verba may not use your microphone. Allow it in the system privacy settings, then try again."),
        missing: phrase("No microphone was found."),
        busy: phrase("Your microphone is in use by another app or could not be started."),
        other: phrase("Your microphone could not be turned on."),
    },
    camera: {
        denied: phrase("Verba may not use your camera. Allow it in the system privacy settings, then try again."),
        missing: phrase("No camera was found."),
        busy: phrase("Your camera is in use by another app or could not be started."),
        other: phrase("Your camera could not be turned on."),
    },
    screen: {
        denied: phrase("Sharing your screen was not allowed."),
        missing: phrase("Your screen could not be shared."),
        busy: phrase("Your screen could not be shared."),
        other: phrase("Your screen could not be shared."),
    },
}

function deviceProblemOf(device: keyof typeof DEVICE_PROBLEMS, error: Error) {
    logCallProblem(`${device}: ${error?.name}: ${error?.message}`)
    const problems = DEVICE_PROBLEMS[device]
    const kind = error?.name === "NotAllowedError" || error?.name === "SecurityError" ? "denied" : error?.name === "NotFoundError" || error?.name === "OverconstrainedError" ? "missing" : error?.name === "NotReadableError" || error?.name === "AbortError" ? "busy" : "other"
    return t(problems[kind])
}

export function logCallProblem(message: string) {
    void invoke("report_problem", { message: `[call] ${message}` }).catch(() => undefined)
}

async function explainJoinFailure(signalUrl: string): Promise<string | null> {
    const probeUrl = signalUrl.replace(/^ws(s?):\/\//, "http$1://")
    const isReachedByWebEngine = await fetch(probeUrl, { mode: "no-cors", cache: "no-store" }).then(() => true, () => false)
    if (isReachedByWebEngine) {
        return null
    }
    const isReachedByApp = await nativeFetch(probeUrl, { method: "GET", cache: "no-store" }).then(() => true, () => false)
    logCallProblem(`join check: ${webEngine.isWebView2 ? "WebView2" : "web engine"} ${webEngine.version} cannot reach ${probeUrl}; Verba itself ${isReachedByApp ? "can" : "cannot"}`)
    if (!isReachedByApp) {
        return null
    }
    return webEngine.isWebView2
        ? t("This computer's Microsoft Edge WebView2 (version :version) is out of date and rejects the call server's certificate, so calls cannot connect. Update Microsoft Edge from edge://settings/help, restart Verba, then rejoin. If Edge will not update, ask for the WebView2 repair steps.", { version: webEngine.version })
        : t("This computer's system web engine is out of date and rejects the call server's certificate, so calls cannot connect. Install the system updates, restart Verba, then rejoin.")
}

function dropCall(callUlid: string, reason?: DisconnectReason, signalUrl?: string) {
    const active = calls.active
    const reasonName = reason === undefined ? "UNKNOWN" : DisconnectReason[reason] ?? String(reason)
    logCallProblem(`dropped from ${callUlid}: ${reasonName} (${webEngine.isWebView2 ? "WebView2" : "web engine"} ${webEngine.version})`)
    if (reason === DisconnectReason.JOIN_FAILURE && signalUrl) {
        void explainJoinFailure(signalUrl).then((explanation) => {
            if (explanation && calls.active?.isDropped && calls.active.call.ulid === callUlid) {
                calls.active.problem = explanation
            }
        })
    }
    clearInterval(statsTimer)
    clearInterval(pingTimer)
    if (reason === DisconnectReason.PARTICIPANT_REMOVED && !callEnd.reason && isMeetingCall(active?.call) && (active?.call.removed_user_ids ?? []).includes(calls.myId)) {
        callEnd.reason = t("The host removed you from this meeting.")
    }
    if (reason === DisconnectReason.ROOM_DELETED || reason === DisconnectReason.PARTICIPANT_REMOVED) {
        void finishCall(false, reason === DisconnectReason.PARTICIPANT_REMOVED && isMeetingCall(active?.call) && !!callEnd.reason)
        return
    }
    room.value = null
    removeCallSounds()
    if (nativeShare) {
        void invoke("stop_share_capture").catch(() => undefined)
        nativeShare.track.stop()
        nativeShare = null
    }
    if (!active || active.call.ulid !== callUlid) {
        return
    }
    active.isMoved = reason === DisconnectReason.DUPLICATE_IDENTITY
    active.isCheckingCamera = false
    active.isPickingScreen = false
    active.isDropped = true
    active.isConnecting = false
    active.people = []
    active.problem = reason === DisconnectReason.DUPLICATE_IDENTITY
        ? t("You joined this call somewhere else, so it moved there.")
        : reason === DisconnectReason.JOIN_FAILURE
            ? t("Verba could not reach the call. Check your connection, then rejoin.")
            : t("The call dropped. Rejoin to carry on.")
}

export async function rejoinDroppedCall() {
    const active = calls.active
    if (!active?.isDropped) {
        return
    }
    const withCamera = wasCameraOn
    const connection = await joinCall(active.call.ulid)
    if (calls.active !== active) {
        await leaveCall(connection.call.ulid).catch(() => undefined)
        return
    }
    await connect(connection, withCamera)
}

export async function toggleMicrophone() {
    const current = room.value
    if (current) {
        if (!current.localParticipant.isMicrophoneEnabled && isMicrophoneBlocked()) {
            throw new UserFacingError(t("The host muted you."))
        }
        if (!current.localParticipant.isMicrophoneEnabled && !(await readMediaDevices()).hasMicrophone) {
            return
        }
        await current.localParticipant.setMicrophoneEnabled(!current.localParticipant.isMicrophoneEnabled)
        refreshPeople()
    }
}

export async function toggleCamera() {
    const current = room.value
    const active = calls.active
    if (!current || !active || active.dataUse === "audio") {
        return
    }
    if (current.localParticipant.isCameraEnabled) {
        await current.localParticipant.setCameraEnabled(false)
        wasCameraOn = false
        refreshPeople()
        return
    }
    if (!(await readMediaDevices()).hasCamera) {
        return
    }
    if (!active.call.is_direct) {
        active.isCheckingCamera = true
        return
    }
    try {
        await startCamera()
    } catch (error) {
        throw new UserFacingError(cameraProblemOf(error as Error))
    }
}

export const createCameraTrack = (): Promise<LocalVideoTrack> =>
    createLocalVideoTrack(calls.active?.dataUse === "low" ? { resolution: { width: 320, height: 180 } } : undefined)

export async function publishCamera(track: LocalVideoTrack) {
    const current = room.value
    if (!current) {
        track.stop()
        return
    }
    const previous = current.localParticipant.getTrackPublication(Track.Source.Camera)?.track
    if (previous) {
        await current.localParticipant.unpublishTrack(previous)
    }
    try {
        await current.localParticipant.publishTrack(track, { source: Track.Source.Camera })
    } catch (error) {
        track.stop()
        throw error
    }
    wasCameraOn = true
    refreshPeople()
}

async function startCamera() {
    const track = await createCameraTrack()
    try {
        await applyCallBackground(track)
    } catch (error) {
        track.stop()
        throw error
    }
    await publishCamera(track)
}

export function cameraProblemOf(error: Error): string {
    if (error instanceof CallBackgroundError) {
        logCallProblem(`background: ${error.message}`)
        return t("Your background could not be applied, so the camera stayed off. Choose No background effect in the settings to turn it on without one.")
    }
    return deviceProblemOf("camera", error)
}

export async function changeCallBackground(choice: CallBackgroundChoice) {
    chooseCallBackground(choice)
    const publication = room.value?.localParticipant.getTrackPublication(Track.Source.Camera)
    if (!(publication?.track instanceof LocalVideoTrack) || publication.isMuted || callBackground.isApplying) {
        return
    }
    try {
        await applyCallBackground(publication.track)
    } catch (error) {
        logCallProblem(`background: ${(error as Error).message}`)
        throw new UserFacingError(t("Your background could not be changed. The others still see what they saw before."))
    }
}

export interface ShareSource {
    id: string
    kind: "screen" | "window"
    name: string
    app: string
    width: number
    height: number
    is_primary: boolean
}

const IS_LINUX = navigator.userAgent.includes("Linux")

export const mediaDevices = reactive({ hasCamera: true, hasMicrophone: true })

export async function readMediaDevices() {
    const found = await navigator.mediaDevices?.enumerateDevices().catch(() => null)
    if (found?.length) {
        mediaDevices.hasCamera = found.some((device) => device.kind === "videoinput")
        mediaDevices.hasMicrophone = found.some((device) => device.kind === "audioinput")
    }
    return mediaDevices
}

navigator.mediaDevices?.addEventListener?.("devicechange", () => void readMediaDevices())
const SHARE_FPS = 15
const FIRST_FRAME_WAIT_MS = 5000
let nativeShare: NativeShare | null = null

export const listShareSources = () => invoke<ShareSource[]>("list_share_sources")

export async function shareSourceThumbnail(id: string): Promise<string> {
    const bytes = await invoke<ArrayBuffer>("share_source_thumbnail", { id })
    return URL.createObjectURL(new Blob([bytes], { type: "image/jpeg" }))
}

export async function toggleScreenShare() {
    const current = room.value
    if (!current || !calls.active) {
        return
    }
    if (current.localParticipant.isScreenShareEnabled) {
        await stopScreenShare()
        return
    }
    refuseShareWhenBlocked()
    if (IS_LINUX) {
        await shareWithSystemPicker()
    } else {
        calls.active.isPickingScreen = true
    }
}

function refuseShareWhenBlocked() {
    if (isScreenShareBlocked()) {
        if (calls.active) {
            calls.active.isPickingScreen = false
        }
        throw new UserFacingError(t("The host stopped your screen share."))
    }
}

type NativeShare = { track: MediaStreamTrack, token: symbol, canvas: HTMLCanvasElement, context: CanvasRenderingContext2D }

async function captureInto(sourceId: string, canvas: HTMLCanvasElement, context: CanvasRenderingContext2D, shareToken: symbol): Promise<boolean> {
    let isDrawing = false
    let markFirstFrame: () => void = () => undefined
    const firstFrame = new Promise<void>((resolve) => (markFirstFrame = resolve))
    const frames = new Channel<ArrayBuffer | string>()
    frames.onmessage = async (bytes) => {
        if (typeof bytes === "string") {
            if (nativeShare?.token === shareToken) {
                await stopScreenShare()
                if (calls.active) {
                    calls.active.problem = t("The window you shared closed, so sharing stopped.")
                }
            }
            return
        }
        if (isDrawing || (nativeShare && nativeShare.token !== shareToken)) {
            return
        }
        isDrawing = true
        try {
            const bitmap = await createImageBitmap(new Blob([bytes], { type: "image/jpeg" }))
            if (canvas.width !== bitmap.width || canvas.height !== bitmap.height) {
                canvas.width = bitmap.width
                canvas.height = bitmap.height
            }
            context.drawImage(bitmap, 0, 0)
            bitmap.close()
            markFirstFrame()
        } catch {
            return
        } finally {
            isDrawing = false
        }
    }
    await invoke("start_share_capture", { id: sourceId, fps: SHARE_FPS, onFrame: frames })
    return Promise.race([firstFrame.then(() => true), new Promise<boolean>((resolve) => setTimeout(() => resolve(false), FIRST_FRAME_WAIT_MS))])
}

export async function shareSource(sourceId: string) {
    const current = room.value
    if (!current) {
        return
    }
    refuseShareWhenBlocked()
    const sharing = nativeShare
    if (sharing && current.localParticipant.getTrackPublication(Track.Source.ScreenShare)?.track) {
        const shareToken = Symbol("share")
        sharing.token = shareToken
        if (!(await captureInto(sourceId, sharing.canvas, sharing.context, shareToken))) {
            await stopScreenShare()
            throw new UserFacingError(t("This screen could not be shared."))
        }
        refreshPeople()
        return
    }
    await stopScreenShare()
    const canvas = document.createElement("canvas")
    const context = canvas.getContext("2d")
    if (!context) {
        throw new UserFacingError(t("This screen could not be shared."))
    }
    const shareToken = Symbol("share")
    nativeShare = null
    const arrived = await captureInto(sourceId, canvas, context, shareToken)
    if (!arrived) {
        await invoke("stop_share_capture").catch(() => undefined)
        throw new UserFacingError(t("This screen could not be shared."))
    }
    const track = canvas.captureStream(SHARE_FPS).getVideoTracks()[0]
    try {
        await current.localParticipant.publishTrack(track, { source: Track.Source.ScreenShare, name: "screen", simulcast: false })
    } catch (error) {
        await invoke("stop_share_capture").catch(() => undefined)
        track.stop()
        throw error
    }
    nativeShare = { track, token: shareToken, canvas, context }
    refreshPeople()
}

export async function shareSomethingElse() {
    if (!calls.active) {
        return
    }
    refuseShareWhenBlocked()
    if (IS_LINUX) {
        await shareWithSystemPicker()
    } else {
        calls.active.isPickingScreen = true
    }
}

export async function shareWithSystemPicker() {
    const current = room.value
    if (!current) {
        return
    }
    refuseShareWhenBlocked()
    await stopScreenShare()
    hideShareBarWhenShown()
    await current.localParticipant.setScreenShareEnabled(true, { audio: true })
    refreshPeople()
}

export async function stopScreenShare() {
    const current = room.value
    if (nativeShare) {
        const share = nativeShare
        nativeShare = null
        await invoke("stop_share_capture").catch(() => undefined)
        const publication = current?.localParticipant.getTrackPublication(Track.Source.ScreenShare)
        if (current && publication?.track) {
            await current.localParticipant.unpublishTrack(publication.track).catch(() => undefined)
        }
        share.track.stop()
    } else if (current?.localParticipant.isScreenShareEnabled) {
        await current.localParticipant.setScreenShareEnabled(false)
    }
    refreshPeople()
}

function applyRemoteDataUse() {
    const dataUse = calls.active?.dataUse ?? "auto"
    room.value?.remoteParticipants.forEach((participant) => {
        participant.videoTrackPublications.forEach((publication) => {
            if (publication.source !== Track.Source.Camera) {
                return
            }
            if (publication.isDesired !== (dataUse !== "audio")) {
                publication.setSubscribed(dataUse !== "audio")
            }
            publication.setVideoQuality(dataUse === "low" ? VideoQuality.LOW : VideoQuality.HIGH)
        })
    })
}

export async function setDataUse(dataUse: DataUse) {
    const active = calls.active
    const current = room.value
    if (!active || !current) {
        return
    }
    active.dataUse = dataUse
    localStorage.setItem(DATA_USE_KEY, dataUse)
    if (dataUse === "audio" && current.localParticipant.isCameraEnabled) {
        await current.localParticipant.setCameraEnabled(false)
        wasCameraOn = false
    }
    applyRemoteDataUse()
    refreshPeople()
}

export async function sendMeetingChat(text: string) {
    const current = room.value
    const active = calls.active
    if (!current || !active || !text.trim()) {
        return
    }
    const message = text.trim().slice(0, 1000)
    await current.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ m: message })), { reliable: true, topic: CHAT_TOPIC })
    active.chat.push({ id: ++chatLineId, identity: current.localParticipant.identity, from: t("You"), text: message, at: Date.now(), isMine: true })
}

const MARK_SEND_EVERY_MS = 50
const MAX_POINTS_PER_MESSAGE = 64
const unsentStrokes = new Map<string, { sharer: string, stroke: number, points: number[] }>()
let markTimer: ReturnType<typeof setTimeout> | undefined
let nextStroke = 0

function publishMark(message: Record<string, unknown>) {
    void room.value?.localParticipant.publishData(new TextEncoder().encode(JSON.stringify(message)), { reliable: true, topic: MARKS_TOPIC }).catch(() => undefined)
}

const POINTER_SEND_EVERY_MS = 50
const NEWCOMER_WAIT_MS = 1000
let lastPointerAt = 0

function showPointer(identity: string, name: string, sharer: string, x: number, y: number) {
    const active = calls.active
    if (active) {
        active.pointers = [...active.pointers.filter((pointer) => pointer.identity !== identity), { identity, name, colour: markColour(identity), sharer, x, y, at: Date.now() }]
    }
}

export function pointAt(sharer: string, [x, y]: [number, number]) {
    const identity = room.value?.localParticipant.identity
    if (!identity || performance.now() - lastPointerAt < POINTER_SEND_EVERY_MS) {
        return
    }
    lastPointerAt = performance.now()
    showPointer(identity, t("You"), sharer, x, y)
    publishMark({ t: "p", s: sharer, x, y })
}

export function stopPointing(sharer: string) {
    const identity = room.value?.localParticipant.identity
    if (identity && calls.active) {
        calls.active.pointers = calls.active.pointers.filter((pointer) => pointer.identity !== identity)
        publishMark({ t: "h", s: sharer })
    }
}

function switchDrawing(sharer: string, mayDraw: boolean) {
    const active = calls.active
    if (!active) {
        return
    }
    active.drawingOffOn = [...active.drawingOffOn.filter((identity) => identity !== sharer), ...(mayDraw ? [] : [sharer])]
    if (!mayDraw) {
        active.marks = active.marks.filter((mark) => mark.sharer !== sharer || mark.identity === sharer)
        active.pointers = active.pointers.filter((pointer) => pointer.sharer !== sharer || pointer.identity === sharer)
    }
}

export function setOthersMayDraw(mayDraw: boolean) {
    const identity = room.value?.localParticipant.identity
    if (identity) {
        switchDrawing(identity, mayDraw)
        publishMark({ t: "o", s: identity, off: !mayDraw })
    }
}

function tellNewcomerDrawingIsOff() {
    const identity = room.value?.localParticipant.identity
    if (identity && calls.active?.drawingOffOn.includes(identity)) {
        setTimeout(() => calls.active?.drawingOffOn.includes(identity) && publishMark({ t: "o", s: identity, off: true }), NEWCOMER_WAIT_MS)
    }
}

function sendUnsentPoints(finishedKey?: string) {
    clearTimeout(markTimer)
    markTimer = undefined
    for (const [key, pending] of unsentStrokes) {
        const isFinished = key === finishedKey
        while (pending.points.length > MAX_POINTS_PER_MESSAGE * 2) {
            publishMark({ t: "d", s: pending.sharer, k: pending.stroke, p: pending.points.splice(0, MAX_POINTS_PER_MESSAGE * 2) })
        }
        if (pending.points.length || isFinished) {
            publishMark({ t: "d", s: pending.sharer, k: pending.stroke, p: pending.points, ...(isFinished ? { e: 1 } : {}) })
        }
        pending.points = []
        if (isFinished) {
            unsentStrokes.delete(key)
        }
    }
}

export function beginMark(sharer: string, point: number[]): string {
    const identity = room.value?.localParticipant.identity ?? String(calls.myId)
    const stroke = nextStroke++
    const key = `${identity}:${stroke}`
    calls.active?.marks.push({ key, identity, name: t("You"), colour: markColour(identity), sharer, points: [...point], lastAt: Date.now(), endedAt: null })
    unsentStrokes.set(key, { sharer, stroke, points: [...point] })
    markTimer ??= setTimeout(() => sendUnsentPoints(), MARK_SEND_EVERY_MS)
    return key
}

export function extendMark(key: string, point: number[]) {
    const mark = calls.active?.marks.find((candidate) => candidate.key === key)
    if (mark) {
        mark.points.push(...point)
        mark.lastAt = Date.now()
    }
    unsentStrokes.get(key)?.points.push(...point)
    markTimer ??= setTimeout(() => sendUnsentPoints(), MARK_SEND_EVERY_MS)
}

export function endMark(key: string) {
    const mark = calls.active?.marks.find((candidate) => candidate.key === key)
    if (mark) {
        mark.endedAt = Date.now()
    }
    sendUnsentPoints(key)
}

export async function clearMarks(sharer: string) {
    const current = room.value
    const identity = current?.localParticipant.identity ?? String(calls.myId)
    if (calls.active) {
        calls.active.marks = calls.active.marks.filter((mark) => mark.identity !== identity)
    }
    await current?.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ t: "c", s: sharer })), { reliable: true, topic: MARKS_TOPIC })
}

function hideShareBarWhenShown() {
    void invoke("hide_share_bar").catch(() => undefined)
}

function stopRinging() {
    clearTimeout(ringTimer)
    ringtone.stop()
}

const isCalledInto = (call: StaffCall) => call.conversation_type !== "dm" || !!call.answered_at

export function callerOf(call: StaffCall): string {
    const invite = call.invites.find((candidate) => candidate.user_id === calls.myId)
    return invite?.invited_by_id && invite.invited_by_name ? namedPerson(String(invite.invited_by_id), invite.invited_by_name) : namedPerson(String(call.started_by_user_id), call.started_by_name)
}

const ringKeyOf = (call: StaffCall) => `${call.ulid}@${call.invites.find((invite) => invite.user_id === calls.myId)?.rung_at ?? ""}`

function isRingingForMe(call: StaffCall): boolean {
    if (call.ended_at) {
        return false
    }
    if (call.present_user_ids.includes(calls.myId)) {
        settledRings.add(ringKeyOf(call))
        return false
    }
    if (settledRings.has(ringKeyOf(call))) {
        return false
    }
    if (call.silenced_user_ids?.includes(calls.myId)) {
        return false
    }
    const myInvite = call.invites.find((invite) => invite.user_id === calls.myId)
    if (myInvite) {
        return myInvite.state === "ringing"
    }
    return call.started_by_user_id !== calls.myId && call.conversation_type === "dm" && !call.answered_at
}

const isStartedByOthers = (call: StaffCall) => call.conversation_type !== "dm"
    && !call.ended_at
    && call.started_by_user_id !== calls.myId
    && !call.invites.some((invite) => invite.user_id === calls.myId)
    && !call.joined_user_ids.includes(calls.myId)
    && !call.silenced_user_ids?.includes(calls.myId)
    && !dismissedCalls.has(call.ulid)

export const startedCallText = (call: StaffCall) => t(":name started a call", { name: namedPerson(String(call.started_by_user_id), call.started_by_name) })

function announceStartedCall(call: StaffCall) {
    const others = calls.started.filter((started) => started.ulid !== call.ulid)
    if (!isStartedByOthers(call)) {
        calls.started = others
        return
    }
    calls.started = [...others, call]
    if (!announcedCalls.has(call.ulid)) {
        announcedCalls.add(call.ulid)
        if (!isWindowFocused.value) {
            void showPopup(startedCallText(call), call.conversation_name ?? "", null)
        }
    }
}

export function dismissStartedCall(callUlid: string) {
    dismissedCalls.add(callUlid)
    calls.started = calls.started.filter((call) => call.ulid !== callUlid)
}

export async function joinStartedCall(call: StaffCall) {
    await rejoin(call.ulid, call.kind, false, call.conversation_name ?? "")
    dismissStartedCall(call.ulid)
}

export async function catchUpCalls() {
    const known = [...calls.started.map((call) => call.ulid), ...(calls.incoming ? [calls.incoming.ulid] : [])]
    const live = await loadLiveCalls().catch(() => null)
    if (!live) {
        return
    }
    const gone = known.filter((ulid) => !live.data.some((call) => call.ulid === ulid))
    calls.started = calls.started.filter((call) => !gone.includes(call.ulid))
    if (calls.incoming && gone.includes(calls.incoming.ulid)) {
        calls.incoming = null
        stopRinging()
        void closeRingWindow()
        void discardPreparedCallWindow()
    }
    live.data.forEach(receiveCallEvent)
}

export function receiveCallEvent(call: StaffCall) {
    if (windowRole === "main") {
        void forwardCallEvent(call)
    }
    const active = calls.active
    if (active && active.call.ulid === call.ulid) {
        active.call = call
        if (call.ended_at) {
            void finishCall(false)
        }
        return
    }
    if (windowRole !== "main") {
        return
    }
    announceStartedCall(call)
    if (calls.incoming?.ulid === call.ulid && !isRingingForMe(call)) {
        calls.incoming = null
        stopRinging()
        void closeRingWindow()
        void discardPreparedCallWindow()
        return
    }
    if (isRingingForMe(call) && calls.incoming?.ulid !== call.ulid) {
        calls.incoming = call
        if (!callWindow.isOpen) {
            ringtone.start()
        }
        clearTimeout(ringTimer)
        ringTimer = setTimeout(() => {
            settledRings.add(ringKeyOf(call))
            if (calls.incoming?.ulid === call.ulid) {
                calls.incoming = null
                ringtone.stop()
                void closeRingWindow()
                void discardPreparedCallWindow()
            }
        }, RING_SECONDS * 1000)
        void prepareCallWindow()
        void openRingWindow({ callUlid: call.ulid, caller: callerOf(call), kind: call.kind, isMeeting: isCalledInto(call), leavesCall: callWindow.isOpen, place: call.conversation_name && !call.is_direct ? call.conversation_name : null, avatar: null })
        setTimeout(() => {
            if (ringWindow.isOpen || !ringWindow.failed || calls.incoming?.ulid !== call.ulid) {
                return
            }
            if (devicePreferences.ringWhenHidden || isWindowFocused.value) {
                void getCurrentWindow().show().then(() => getCurrentWindow().setFocus()).catch(() => undefined)
            }
            if (!isWindowFocused.value) {
                void showPopup(t(":name is calling you", { name: callerOf(call) }), call.kind === "video" ? t("Video call") : t("Voice call"), null)
            }
        }, RING_WINDOW_GRACE_MS)
    }
}

export function resetCalls(myId: number) {
    settledRings.clear()
    dismissedCalls.clear()
    announcedCalls.clear()
    calls.started = []
    void finishCall(false)
    calls.incoming = null
    calls.myId = myId
    stopRinging()
    if (windowRole === "main") {
        void closeRingWindow()
        void closeCallWindow()
    }
}

watch(isScreenShareBlocked, (isBlocked) => {
    const active = calls.active
    if (!isBlocked || !active) {
        return
    }
    active.isPickingScreen = false
    if (active.screenOn) {
        void stopScreenShare().catch(() => undefined)
    }
})

watch(isMicrophoneBlocked, (isBlocked) => {
    const current = room.value
    if (!isBlocked || !current || !current.localParticipant.isMicrophoneEnabled) {
        return
    }
    void current.localParticipant.setMicrophoneEnabled(false).catch(() => undefined).finally(refreshPeople)
})

watch(() => [devicePreferences.microphoneId, devicePreferences.speakerId] as const, ([microphoneId, speakerId], previous) => {
    const current = room.value
    if (!current) {
        return
    }
    if (microphoneId !== previous?.[0]) {
        void current.switchActiveDevice("audioinput", microphoneId || "default").catch(() => undefined)
    }
    if (speakerId !== previous?.[1]) {
        void current.switchActiveDevice("audiooutput", speakerId || "default").catch(() => undefined)
    }
})

watch(() => [devicePreferences.noiseSuppression, devicePreferences.echoCancellation, devicePreferences.autoGainControl], async () => {
    const current = room.value
    if (!current) {
        return
    }
    const processing = { ...microphoneOptions(), deviceId: devicePreferences.microphoneId || { ideal: "default" } }
    current.options.audioCaptureDefaults = { ...current.options.audioCaptureDefaults, ...processing }
    const microphone = current.localParticipant.getTrackPublication(Track.Source.Microphone)?.track as LocalAudioTrack | undefined
    await microphone?.restartTrack(processing).catch((error: Error) => {
        if (calls.active && room.value === current) {
            calls.active.problem = deviceProblemOf("microphone", error)
        }
    })
})
