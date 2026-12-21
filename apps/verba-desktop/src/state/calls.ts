import { phrase, t } from "../i18n"
import { UserFacingError } from "../api/http"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { ConnectionQuality, DisconnectReason, LocalAudioTrack, LocalVideoTrack, Room, RoomEvent, Track, type Participant, type RemoteParticipant, type RemoteTrack } from "livekit-client"
import { markRaw, reactive, shallowRef, watch, type Raw } from "vue"
import { declineCall, inviteToCall, joinCall, joinMeeting, leaveCall, pingCall, startCall, type CallConnection, type CallKind, type StaffCall } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { devicePreferences, microphoneOptions, isWindowFocused, showPopup } from "../desktop/desktop"
import { ringtone } from "./ringtone"
import { namedPerson } from "./mrkdwn"
import { closeCallWindow, closeRingWindow, discardPreparedCallWindow, forwardCallEvent, openCallWindow, openRingWindow, prepareCallWindow, ringWindow, windowRole } from "../desktop/callWindows"
import { emitTo } from "@tauri-apps/api/event"
import { Channel, invoke } from "@tauri-apps/api/core"
import { fetch as nativeFetch } from "@tauri-apps/plugin-http"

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
        backgroundBlur: boolean
        dataUse: "auto" | "low" | "audio"
        layout: "grid" | "focus"
        focusKey: string | null
        connection: CallConnectionStats
        people: CallPerson[]
        chat: MeetingChatLine[]
        unreadChat: number
        marks: Mark[]
        quality: "excellent" | "good" | "weak" | "lost" | "unknown"
        problem: string | null
        isSoundBlocked: boolean
        isPickingScreen: boolean
        isDropped: boolean
    },
    incoming: null as StaffCall | null,
    callingWho: null as { name: string, userId: number | null } | null,
    myId: 0,
})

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
let blurProcessor: { destroy?: () => Promise<void> } | null = null

function personFrom(participant: Participant, isLocal: boolean): CallPerson {
    const camera = participant.getTrackPublication(Track.Source.Camera)
    const screen = participant.getTrackPublication(Track.Source.ScreenShare)
    const microphone = participant.getTrackPublication(Track.Source.Microphone)
    return {
        identity: participant.identity,
        name: namedPerson(participant.identity, participant.name || participant.identity),
        isLocal,
        isSpeaking: participant.isSpeaking,
        isMuted: !microphone || microphone.isMuted,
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
    if (topic === CHAT_TOPIC && typeof message.m === "string" && message.m.trim()) {
        active.chat.push({ id: ++chatLineId, identity: participant?.identity ?? "", from: participant?.name || participant?.identity || t("Someone"), text: message.m.trim().slice(0, 1000), at: Date.now(), isMine: false })
        active.unreadChat += 1
    } else if (topic === MARKS_TOPIC && participant) {
        if (message.t === "c") {
            active.marks = active.marks.filter((mark) => mark.identity !== participant.identity)
        } else if (message.t === "d" && Number.isInteger(message.k) && Array.isArray(message.p)) {
            const points = (message.p as unknown[]).filter((value): value is number => typeof value === "number" && Number.isFinite(value)).map((value) => Math.min(1, Math.max(0, value)))
            const key = `${participant.identity}:${message.k}`
            const now = Date.now()
            const existing = active.marks.find((mark) => mark.key === key)
            const mark = existing ?? { key, identity: participant.identity, name: namedPerson(participant.identity, participant.name || participant.identity), colour: markColour(participant.identity), sharer: String(message.s ?? ""), points: [], lastAt: now, endedAt: null }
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

const settledCalls = new Set<string>()

async function connect(connection: CallConnection, withCamera: boolean, shareScreen = false) {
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
        focusKey: null,
        connection: { pings: [], lastPing: null, averagePing: null, packetLoss: null, jitter: null, server: serverNameOf(connection.url) },
        people: [],
        chat: [],
        unreadChat: 0,
        marks: [],
        quality: "unknown",
        problem: null,
        isSoundBlocked: false,
        isPickingScreen: false,
        isDropped: false,
    }
    const newRoom = new Room({
        adaptiveStream: true,
        dynacast: true,
        audioCaptureDefaults: { ...microphoneOptions(), deviceId: devicePreferences.microphoneId || { ideal: "default" } },
        ...(devicePreferences.speakerId ? { audioOutput: { deviceId: devicePreferences.speakerId } } : {}),
    })
    room.value = markRaw(newRoom)
    newRoom
        .on(RoomEvent.ParticipantConnected, refreshPeople)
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
        await newRoom.startAudio().catch(() => undefined)
        if (isThisCall() && calls.active) {
            calls.active.isSoundBlocked = !newRoom.canPlaybackAudio
        }
    } catch (error) {
        logCallProblem(`could not connect to ${connection.call.ulid}: ${(error as Error).message}`)
        showProblem(error instanceof UserFacingError ? error.message : t("Could not connect to the call. Check your connection, then try again."))
    }
    if (isConnected && isThisCall()) {
        const available = await readMediaDevices()
        if (available.hasMicrophone) {
            await newRoom.localParticipant.setMicrophoneEnabled(true).catch((error: Error) => showProblem(deviceProblemOf("microphone", error)))
        }
        if (withCamera && available.hasCamera && isThisCall()) {
            await newRoom.localParticipant.setCameraEnabled(true).catch((error: Error) => showProblem(deviceProblemOf("camera", error)))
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
    pingTimer = setInterval(() => {
        const active = calls.active
        if (active) {
            void pingCall(active.call.ulid, { connection: active.quality }).then((call) => active && (active.call = call)).catch(() => undefined)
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
        void getCurrentWindow().hide().catch(() => undefined)
    }
    if (nativeShare) {
        void invoke("stop_share_capture").catch(() => undefined)
        nativeShare.track.stop()
        nativeShare = null
    }
    clearInterval(statsTimer)
    clearInterval(pingTimer)
    await blurProcessor?.destroy?.().catch(() => undefined)
    blurProcessor = null
    const current = room.value
    room.value = null
    calls.active = null
    if (current) {
        await current.disconnect().catch(() => undefined)
    }
    removeCallSounds()
    if (tellServer && active) {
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
        settledCalls.add(call.ulid)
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

export async function rejoin(callUlid: string, kind: CallKind = "voice", withCamera = kind === "video") {
    if (windowRole === "main") {
        await openCallWindow({ type: "join", callUlid, kind, withCamera, name: "" })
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
    await connect(await joinMeeting(code), true)
    if (calls.active && inviteUserIds.length) {
        await inviteToCall(calls.active.call.ulid, inviteUserIds)
    }
}

export async function declineIncoming() {
    const call = calls.incoming
    if (call) {
        settledCalls.add(call.ulid)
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
    room.value = null
    if (!active || active.call.ulid !== callUlid) {
        return
    }
    active.isDropped = true
    active.isConnecting = false
    active.people = []
    active.problem = reason === DisconnectReason.DUPLICATE_IDENTITY
        ? t("You joined this call somewhere else, so it moved there.")
        : reason === DisconnectReason.PARTICIPANT_REMOVED
            ? t("You were taken out of this call.")
            : reason === DisconnectReason.JOIN_FAILURE
                ? t("Verba could not reach the call. Check your connection, then rejoin.")
            : t("The call dropped. Rejoin to carry on.")
}

export async function rejoinDroppedCall() {
    const active = calls.active
    if (!active?.isDropped) {
        return
    }
    const kind = active.call.kind
    calls.active = null
    await connect(await joinCall(active.call.ulid), kind === "video")
}

export async function toggleMicrophone() {
    const current = room.value
    if (current) {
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
    if (!current.localParticipant.isCameraEnabled && !(await readMediaDevices()).hasCamera) {
        return
    }
    await current.localParticipant.setCameraEnabled(!current.localParticipant.isCameraEnabled, { resolution: active.dataUse === "low" ? { width: 320, height: 180 } : undefined })
    if (active.backgroundBlur && current.localParticipant.isCameraEnabled) {
        await applyBlur(true)
    }
    refreshPeople()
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
    } else if (IS_LINUX) {
        await shareWithSystemPicker()
    } else {
        calls.active.isPickingScreen = true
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

function isRingingForMe(call: StaffCall): boolean {
    if (call.ended_at) {
        settledCalls.delete(call.ulid)
        return false
    }
    const myInvite = call.invites.find((invite) => invite.user_id === calls.myId)
    if (settledCalls.has(call.ulid)) {
        const ringingIsOver = (myInvite && myInvite.state !== "ringing") || call.present_user_ids.includes(calls.myId)
        if (ringingIsOver) {
            settledCalls.delete(call.ulid)
        }
        return false
    }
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
        void discardPreparedCallWindow()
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
                void discardPreparedCallWindow()
            }
        }, RING_SECONDS * 1000)
        void prepareCallWindow()
        void openRingWindow({ callUlid: call.ulid, caller: call.started_by_name, kind: call.kind, place: call.conversation_name && !call.is_direct ? call.conversation_name : null, avatar: null })
        setTimeout(() => {
            if (ringWindow.isOpen || !ringWindow.failed || calls.incoming?.ulid !== call.ulid) {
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
    settledCalls.clear()
    void finishCall(false)
    calls.incoming = null
    calls.myId = myId
    stopRinging()
    if (windowRole === "main") {
        void closeRingWindow()
        void closeCallWindow()
    }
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
