import { t } from "../i18n"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { ConnectionQuality, LocalVideoTrack, Room, RoomEvent, Track, type Participant, type RemoteParticipant } from "livekit-client"
import { markRaw, reactive, shallowRef, watch, type Raw } from "vue"
import { declineCall, joinCall, joinMeeting, leaveCall, pingCall, startCall, type CallConnection, type CallKind, type StaffCall } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { devicePreferences, isWindowFocused, showPopup } from "../desktop/desktop"
import { ringtone } from "./ringtone"
import { closeRingWindow, forwardCallEvent, openCallWindow, openRingWindow, ringWindow, windowRole } from "../desktop/callWindows"
import { emitTo } from "@tauri-apps/api/event"
import { invoke } from "@tauri-apps/api/core"

const PING_EVERY_MS = 20000
const RING_SECONDS = 30
const RING_WINDOW_GRACE_MS = 1500
const CHAT_TOPIC = "meeting-chat"
const MARKS_TOPIC = "marks"

export interface CallPerson {
    identity: string
    name: string
    isLocal: boolean
    isSpeaking: boolean
    isMuted: boolean
    cameraTrack: Raw<Track> | null
    screenTrack: Raw<Track> | null
}

export interface MeetingChatLine {
    from: string
    text: string
    at: number
}

export interface Mark {
    id: string
    sharer: string
    points: number[]
}

export const calls = reactive({
    active: null as null | {
        call: StaffCall
        isConnecting: boolean
        isMinimised: boolean
        microphoneOn: boolean
        cameraOn: boolean
        screenOn: boolean
        backgroundBlur: boolean
        dataUse: "auto" | "low" | "audio"
        layout: "grid" | "focus"
        pinnedIdentity: string | null
        people: CallPerson[]
        chat: MeetingChatLine[]
        unreadChat: number
        marks: Mark[]
        quality: "excellent" | "good" | "weak" | "lost" | "unknown"
        problem: string | null
    },
    incoming: null as StaffCall | null,
    myId: 0,
})

const room = shallowRef<Room | null>(null)
let pingTimer: ReturnType<typeof setInterval> | undefined
let ringTimer: ReturnType<typeof setTimeout> | undefined
let blurProcessor: { destroy?: () => Promise<void> } | null = null

function personFrom(participant: Participant, isLocal: boolean): CallPerson {
    const camera = participant.getTrackPublication(Track.Source.Camera)
    const screen = participant.getTrackPublication(Track.Source.ScreenShare)
    const microphone = participant.getTrackPublication(Track.Source.Microphone)
    return {
        identity: participant.identity,
        name: participant.name || participant.identity,
        isLocal,
        isSpeaking: participant.isSpeaking,
        isMuted: !microphone || microphone.isMuted,
        cameraTrack: camera?.track && !camera.isMuted ? markRaw(camera.track) : null,
        screenTrack: screen?.track && !screen.isMuted ? markRaw(screen.track) : null,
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
    if (topic === CHAT_TOPIC && typeof message.m === "string") {
        active.chat.push({ from: participant?.name || participant?.identity || t("Someone"), text: message.m, at: Date.now() })
        active.unreadChat += 1
    } else if (topic === MARKS_TOPIC) {
        if (message.t === "c") {
            active.marks = []
        } else if (message.t === "d" && Array.isArray(message.p)) {
            const id = String(message.i ?? `${message.s}-${message.k}`)
            const existing = active.marks.find((mark) => mark.id === id)
            if (existing) {
                existing.points.push(...(message.p as number[]))
            } else {
                active.marks.push({ id, sharer: String(message.s ?? ""), points: [...(message.p as number[])] })
            }
        }
    }
}

async function connect(connection: CallConnection, kind: CallKind, withCamera: boolean) {
    stopRinging()
    calls.incoming = null
    calls.active = {
        call: connection.call,
        isConnecting: true,
        isMinimised: false,
        microphoneOn: true,
        cameraOn: false,
        screenOn: false,
        backgroundBlur: false,
        dataUse: "auto",
        layout: "focus",
        pinnedIdentity: null,
        people: [],
        chat: [],
        unreadChat: 0,
        marks: [],
        quality: "unknown",
        problem: null,
    }
    const newRoom = new Room({
        adaptiveStream: true,
        dynacast: true,
        ...(devicePreferences.microphoneId ? { audioCaptureDefaults: { deviceId: devicePreferences.microphoneId } } : {}),
        ...(devicePreferences.speakerId ? { audioOutput: { deviceId: devicePreferences.speakerId } } : {}),
    })
    room.value = markRaw(newRoom)
    newRoom
        .on(RoomEvent.ParticipantConnected, refreshPeople)
        .on(RoomEvent.ParticipantDisconnected, refreshPeople)
        .on(RoomEvent.TrackSubscribed, refreshPeople)
        .on(RoomEvent.TrackUnsubscribed, refreshPeople)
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
        })
        .on(RoomEvent.Disconnected, () => void finishCall(false))
    try {
        await newRoom.connect(connection.url, connection.token)
        await newRoom.localParticipant.setMicrophoneEnabled(true)
        if (withCamera || kind === "video") {
            await newRoom.localParticipant.setCameraEnabled(true)
        }
        if (kind === "screen") {
            hideShareBarWhenShown()
            await newRoom.localParticipant.setScreenShareEnabled(true, { audio: true })
        }
    } catch (error) {
        if (calls.active) {
            calls.active.problem = t("Could not connect to the call: :message", { message: (error as Error).message })
        }
    } finally {
        if (calls.active) {
            calls.active.isConnecting = false
        }
        refreshPeople()
    }
    clearInterval(pingTimer)
    pingTimer = setInterval(() => {
        const active = calls.active
        if (active) {
            void pingCall(active.call.ulid, { connection: active.quality }).then((call) => active && (active.call = call)).catch(() => undefined)
        }
    }, PING_EVERY_MS)
}

async function finishCall(tellServer: boolean, keepWindow = false) {
    const active = calls.active
    clearInterval(pingTimer)
    await blurProcessor?.destroy?.().catch(() => undefined)
    blurProcessor = null
    const current = room.value
    room.value = null
    calls.active = null
    if (current) {
        await current.disconnect().catch(() => undefined)
    }
    if (tellServer && active) {
        await leaveCall(active.call.ulid).catch(() => undefined)
    }
    if (windowRole === "call" && active && !keepWindow) {
        await emitTo("main", "call:closed").catch(() => undefined)
        await getCurrentWindow().destroy().catch(() => undefined)
    }
}

export async function startCallIn(conversationUlid: string, kind: CallKind) {
    if (windowRole === "main") {
        await openCallWindow({ type: "start", conversationUlid, kind, name: t("Call") })
        return
    }
    if (calls.active) {
        throw new Error(t("Leave your current call first."))
    }
    await connect(await startCall(conversationUlid, kind), kind, kind === "video")
}

export async function answerIncoming(withCamera: boolean) {
    const call = calls.incoming
    if (!call) {
        return
    }
    if (windowRole === "main") {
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
        await connect(await joinCall(call.ulid), call.kind, withCamera)
    } catch (error) {
        calls.incoming = null
        stopRinging()
        throw new Error(firstProblemOf(error))
    }
}

export async function rejoin(callUlid: string, kind: CallKind = "voice", withCamera = kind === "video") {
    if (windowRole === "main") {
        await openCallWindow({ type: "join", callUlid, kind, withCamera, name: t("Call") })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    await connect(await joinCall(callUlid), kind, withCamera)
}

export async function joinMeetingByCode(code: string) {
    if (windowRole === "main") {
        await openCallWindow({ type: "meeting", code, name: t("Meeting") })
        return
    }
    if (calls.active) {
        await finishCall(true, true)
    }
    await connect(await joinMeeting(code), "video", false)
}

export async function declineIncoming() {
    const call = calls.incoming
    calls.incoming = null
    stopRinging()
    void closeRingWindow()
    if (call) {
        await declineCall(call.ulid).catch(() => undefined)
    }
}

export const hangUp = () => finishCall(true)

export async function toggleMicrophone() {
    const current = room.value
    if (current) {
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
    await current.localParticipant.setCameraEnabled(!current.localParticipant.isCameraEnabled, { resolution: active.dataUse === "low" ? { width: 320, height: 180 } : undefined })
    if (active.backgroundBlur && current.localParticipant.isCameraEnabled) {
        await applyBlur(true)
    }
    refreshPeople()
}

export async function toggleScreenShare() {
    const current = room.value
    if (current) {
        const isStarting = !current.localParticipant.isScreenShareEnabled
        if (isStarting) {
            hideShareBarWhenShown()
        }
        await current.localParticipant.setScreenShareEnabled(isStarting, { audio: true })
        refreshPeople()
    }
}

export async function applyBlur(isOn: boolean) {
    const active = calls.active
    const cameraTrack = room.value?.localParticipant.getTrackPublication(Track.Source.Camera)?.track
    if (!active) {
        return
    }
    active.backgroundBlur = isOn
    if (!(cameraTrack instanceof LocalVideoTrack)) {
        return
    }
    if (isOn) {
        const { BackgroundBlur } = await import("@livekit/track-processors")
        const processor = BackgroundBlur(12)
        blurProcessor = processor as unknown as { destroy?: () => Promise<void> }
        await cameraTrack.setProcessor(processor)
    } else {
        await cameraTrack.stopProcessor()
        blurProcessor = null
    }
}

export async function setDataUse(dataUse: "auto" | "low" | "audio") {
    const active = calls.active
    const current = room.value
    if (!active || !current) {
        return
    }
    active.dataUse = dataUse
    if (dataUse === "audio" && current.localParticipant.isCameraEnabled) {
        await current.localParticipant.setCameraEnabled(false)
    }
    current.remoteParticipants.forEach((participant) => {
        participant.videoTrackPublications.forEach((publication) => {
            if (publication.source === Track.Source.Camera) {
                publication.setSubscribed(dataUse !== "audio")
            }
        })
    })
    refreshPeople()
}

export async function sendMeetingChat(text: string) {
    const current = room.value
    const active = calls.active
    if (!current || !active || !text.trim()) {
        return
    }
    await current.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ m: text.trim().slice(0, 1000) })), { reliable: true, topic: CHAT_TOPIC })
    active.chat.push({ from: t("You"), text: text.trim(), at: Date.now() })
}

const MARK_SEND_EVERY_MS = 60
const unsentPoints = new Map<string, { sharer: string, points: number[] }>()
let markTimer: ReturnType<typeof setTimeout> | undefined

function sendUnsentPoints(finishedId?: string) {
    clearTimeout(markTimer)
    markTimer = undefined
    const current = room.value
    for (const [id, pending] of unsentPoints) {
        if (pending.points.length && current) {
            void current.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ t: "d", i: id, s: pending.sharer, p: pending.points, e: id === finishedId ? 1 : undefined })), { reliable: true, topic: MARKS_TOPIC }).catch(() => undefined)
        }
        pending.points = []
        if (id === finishedId) {
            unsentPoints.delete(id)
        }
    }
}

export function beginMark(sharer: string, point: number[]): string {
    const id = `${calls.myId}-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`
    calls.active?.marks.push({ id, sharer, points: [...point] })
    unsentPoints.set(id, { sharer, points: [...point] })
    markTimer ??= setTimeout(() => sendUnsentPoints(), MARK_SEND_EVERY_MS)
    return id
}

export function extendMark(id: string, point: number[]) {
    calls.active?.marks.find((mark) => mark.id === id)?.points.push(...point)
    unsentPoints.get(id)?.points.push(...point)
    markTimer ??= setTimeout(() => sendUnsentPoints(), MARK_SEND_EVERY_MS)
}

export function endMark(id: string) {
    sendUnsentPoints(id)
}

export async function clearMarks(sharer: string) {
    const current = room.value
    if (calls.active) {
        calls.active.marks = []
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

function isRingingForMe(call: StaffCall): boolean {
    if (call.ended_at) {
        return false
    }
    const myInvite = call.invites.find((invite) => invite.user_id === calls.myId)
    if (myInvite) {
        return myInvite.state === "ringing"
    }
    return call.started_by_user_id !== calls.myId && !call.present_user_ids.includes(calls.myId) && call.conversation_type === "dm" && !call.answered_at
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
    if (calls.incoming?.ulid === call.ulid && !isRingingForMe(call)) {
        calls.incoming = null
        stopRinging()
        void closeRingWindow()
        return
    }
    if (isRingingForMe(call) && calls.incoming?.ulid !== call.ulid) {
        calls.incoming = call
        ringtone.start()
        clearTimeout(ringTimer)
        ringTimer = setTimeout(() => {
            if (calls.incoming?.ulid === call.ulid) {
                calls.incoming = null
                ringtone.stop()
                void closeRingWindow()
            }
        }, RING_SECONDS * 1000)
        void openRingWindow({ callUlid: call.ulid, caller: call.started_by_name, kind: call.kind, place: call.conversation_name && !call.is_direct ? call.conversation_name : null, avatar: null })
        setTimeout(() => {
            if (ringWindow.isOpen || calls.incoming?.ulid !== call.ulid) {
                return
            }
            if (devicePreferences.ringWhenHidden || isWindowFocused.value) {
                void getCurrentWindow().show().then(() => getCurrentWindow().setFocus()).catch(() => undefined)
            }
            if (!isWindowFocused.value) {
                void showPopup(t(":name is calling you", { name: call.started_by_name }), call.kind === "video" ? t("Video call") : t("Voice call"), null)
            }
        }, RING_WINDOW_GRACE_MS)
    }
}

export function resetCalls(myId: number) {
    void finishCall(false)
    calls.incoming = null
    calls.myId = myId
    stopRinging()
}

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
