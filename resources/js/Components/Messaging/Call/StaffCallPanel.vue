<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCrown, faMicrophone, faMicrophoneSlash, faVideo, faVideoSlash, faDesktop, faCog, faPhoneSlash, faExpand, faCompress, faExclamationTriangle, faVolumeUp, faSignal, faTachometerAltSlow, faLink, faLock, faLockOpen, faCheck, faTimes, faUserMinus, faPencil, faEraser, faBan, faWindowMaximize, faChevronDown, faChevronUp, faUsers, faCommentAlt, faSync, faThLarge, faUserCircle, faChevronLeft, faChevronRight, faUserPlus, faPhone } from "@fal"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import StaffPeoplePicker, { type PickedPerson } from "@/Components/Messaging/Call/StaffPeoplePicker.vue"
import Select from "@/Components/Pure/Select.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { notify } from "@kyvg/vue3-notification"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import StaffCallTrack from "@/Components/Messaging/Call/StaffCallTrack.vue"
import StaffCallTile from "@/Components/Messaging/Call/StaffCallTile.vue"
import StaffCallMuteMark from "@/Components/Messaging/Call/StaffCallMuteMark.vue"
import { gridPage, rememberLayout, rememberedLayout, type StaffCallLayout } from "@/Components/Messaging/Call/staffCallLayout"
import { useElementSize } from "@vueuse/core"
import { clampPanelOffset, isDragHandleTarget, type PanelOffset } from "@/Components/Messaging/Call/staffCallDrag"
import StaffCallMarksCanvas from "@/Components/Messaging/Call/StaffCallMarksCanvas.vue"
import { MarkBoard, MARKS_TOPIC, PAGE_MARKS_CHANNEL, encodeMark, markRateLimiter, pointsIn, readMark, type MarkMessage, type PageMarkEvent, type SharedSurface } from "@/Components/Messaging/Call/staffCallMarks"
import StaffCallChat from "@/Components/Messaging/Call/StaffCallChat.vue"
import { CHAT_RECEIVE_LIMIT, CHAT_SEND_LIMIT, CHAT_TOPIC, MAX_CHAT_MESSAGES, cleanChatText, encodeChat, readChat, type CallChatMessage } from "@/Components/Messaging/Call/staffCallChat"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import StaffCallBackgroundPicker from "@/Components/Messaging/Call/StaffCallBackgroundPicker.vue"
import { CallBackgroundError, applyCallBackground, callBackground, checkCallBackgroundSupport, chooseCallBackground, loadUploadedBackground, type CallBackgroundChoice } from "@/Components/Messaging/Call/staffCallBackground"
import Image from "@/Common/Components/Image.vue"
import { callPartner, useIsCallPhone } from "@/Composables/useCallPhone"
import { useStaffCalls, type StaffCallJoin } from "@/Stores/staff-calls"
import { rememberDataMode, rememberMicrophoneCleaning, rememberedDataMode, rememberedMicrophoneCleaning, staffCallQuality, staffCallQualitySampler, type StaffCallDataMode } from "@/Components/Messaging/Call/staffCallQuality"
import { BEAT_MS, HELP_SIGHT_TOPIC, HelpSight, encodeBeat, helpCall, readBeat, type HelpCall } from "@/Components/Messaging/Help/helpSight"
import type { LocalTrack, LocalVideoTrack, Participant, Room, Track } from "livekit-client"

library.add(faCrown, faMicrophone, faMicrophoneSlash, faVideo, faVideoSlash, faDesktop, faCog, faPhoneSlash, faExpand, faCompress, faExclamationTriangle, faVolumeUp, faSignal, faTachometerAltSlow, faLink, faLock, faLockOpen, faCheck, faTimes, faUserMinus, faPencil, faEraser, faBan, faWindowMaximize, faChevronDown, faChevronUp, faUsers, faCommentAlt, faSync, faThLarge, faUserCircle, faChevronLeft, faChevronRight, faUserPlus, faPhone)

const props = defineProps<{
    join: StaffCallJoin
    startExpanded?: boolean
    standalone?: boolean
    title?: string
}>()

const store = useStaffCalls()
const room = shallowRef<Room | null>(null)
let livekit: typeof import("livekit-client") | null = null
let quality: ReturnType<typeof staffCallQuality> | null = null
const dataMode = ref<StaffCallDataMode>(rememberedDataMode())
const dataModeOptions = [
    { label: ctrans("Auto"), value: "auto", icon: "fal fa-signal" },
    { label: ctrans("Low data"), value: "low", icon: "fal fa-tachometer-alt-slow" },
    { label: ctrans("Audio only"), value: "audio", icon: "fal fa-microphone" },
]
let isLeaving = false
let pingTimer: ReturnType<typeof setInterval> | null = null
let sampleQuality: ReturnType<typeof staffCallQualitySampler> | null = null
let ringTimer: ReturnType<typeof setTimeout> | null = null

const version = ref(0)
const bump = () => version.value++
const connection = ref<"connecting" | "connected" | "reconnecting" | "failed" | "lost">("connecting")
const connectError = ref<string | null>(null)
const mediaError = ref<string | null>(null)
const audioBlocked = ref(false)
const isExpanded = ref(!!props.startExpanded)

const openInOwnTab = () => {
    const url = route("grp.chat.staff.calls.window", { staffCall: call.value.ulid, ...(local.value.camera ? { camera: 1 } : {}) })
    if (!window.open(url, "aiku-call-" + call.value.ulid)) isExpanded.value = !isExpanded.value
}
const audioSink = ref<HTMLElement | null>(null)
const screenBox = ref<HTMLElement | null>(null)
const devicesPopover = ref()
const devices = reactive<Record<MediaDeviceKind, { label: string; value: string }[]>>({ audioinput: [], videoinput: [], audiooutput: [] })
const chosenDevice = reactive<Record<MediaDeviceKind, string>>({ audioinput: "default", videoinput: "", audiooutput: "default" })

const canShareScreen = typeof navigator !== "undefined" && !!navigator.mediaDevices?.getDisplayMedia && !window.matchMedia("(pointer: coarse)").matches
const canChooseSpeaker = typeof HTMLMediaElement !== "undefined" && "setSinkId" in HTMLMediaElement.prototype

const call = computed(() => props.join.call)
const isDm = computed(() => call.value.conversation_type === "dm")
const isDirect = computed(() => !!call.value.is_direct)
const isGuest = computed(() => !!store.guest)

const addPeoplePopover = ref()
const toInvite = ref<PickedPerson[]>([])
const isInviting = ref(false)
const inviteError = ref<string | null>(null)
const pendingInvites = computed(() => (call.value.invites ?? []).filter((invite) => !call.value.present_user_ids.includes(invite.user_id)))
const openAddPeople = (event: Event) => {
    inviteError.value = null
    addPeoplePopover.value?.toggle(event)
}
const ringChosen = async () => {
    isInviting.value = true
    inviteError.value = await store.invite(call.value.ulid, toInvite.value.map((person) => person.id))
    isInviting.value = false
    if (!inviteError.value) {
        toInvite.value = []
        addPeoplePopover.value?.hide()
    }
}
const ringAgain = async (userId: number) => {
    inviteError.value = await store.invite(call.value.ulid, [userId])
}
const isPhone = useIsCallPhone()
const isMinimised = ref(false)
const phoneSheet = ref<"settings" | "record" | null>(null)
const partner = computed(() => callPartner(call.value))
const callTitle = computed(() => call.value.conversation_name
    || props.title
    || partner.value?.name
    || (isGuest.value || call.value.conversation_type === "meeting" ? ctrans("Meeting") : call.value.started_by_user_id === store.myId ? ctrans("Call") : ctrans("Call with :name", { name: call.value.started_by_name })))
const openSettings = (event: Event) => {
    refreshDevices()
    if (isPhone.value) phoneSheet.value = phoneSheet.value === "settings" ? null : "settings"
    else devicesPopover.value?.toggle(event)
}
const openRecord = (event: Event) => {
    if (isPhone.value) phoneSheet.value = phoneSheet.value === "record" ? null : "record"
    else recordPopover.value?.toggle(event)
}
const deviceGroups = computed(() => [
    { kind: "audioinput" as const, label: ctrans("Microphone"), empty: ctrans("No microphone found"), options: devices.audioinput },
    { kind: "videoinput" as const, label: ctrans("Camera"), empty: ctrans("No camera found"), options: devices.videoinput },
    ...(canChooseSpeaker ? [{ kind: "audiooutput" as const, label: ctrans("Speaker"), empty: ctrans("Default"), options: devices.audiooutput }] : []),
])
const isWaitingForAnswer = computed(() => isDm.value && !isGuest.value && !call.value.answered_at && call.value.started_by_user_id === store.myId)
const aloneInCallText = computed(() => {
    if (isGuest.value || connection.value !== "connected" || participants.value.length > 1) return null
    const ringing = (call.value.invites ?? []).filter((invite) => invite.state === "ringing").map((invite) => invite.name)
    if (isWaitingForAnswer.value) return ctrans("Ringing :name…", { name: callTitle.value })
    if (ringing.length) return ctrans("Ringing :name…", { name: ringing.join(", ") })
    return isDm.value ? ctrans("Waiting for :name to join…", { name: callTitle.value }) : null
})

const isMeeting = computed(() => !isGuest.value && call.value.host_user_id !== null && call.value.host_user_id !== undefined)
const isHost = computed(() => isMeeting.value && call.value.host_user_id === store.myId)
const hostIdentity = computed(() => (call.value.host_user_id ? String(call.value.host_user_id) : null))
const myIdentity = computed(() => room.value?.localParticipant.identity ?? (store.myId ? String(store.myId) : ""))
const isScreenShareBlocked = computed(() => (call.value.screen_share_blocked_identities ?? []).includes(myIdentity.value))
const isHostMuted = (identity: string) => (call.value.mic_blocked_identities ?? []).includes(identity)
const isMicBlocked = computed(() => isHostMuted(myIdentity.value))
const isEveryoneHostMuted = computed(() => {
    const others = tiles.value.filter((tile) => !tile.isLocal)
    return others.length > 0 && others.every((tile) => isHostMuted(tile.key))
})
const hostError = ref<string | null>(null)
const confirmingRemove = ref<{ key: string; name: string } | null>(null)
const actAsHost = async (action: "mute" | "mute-all" | "remove" | "screen-share" | "host", body: Record<string, unknown>) => {
    hostError.value = await store.actAsHost(call.value, action, body)
}
const hostMenu = ref<InstanceType<typeof FloatingMenu>>()
const hostMenuItems = ref<{ label: string; command: () => void }[]>([])
const openHostMenu = (event: MouseEvent, tile: { key: string; name: string; isLocal: boolean; isGuest: boolean; isSharing?: boolean; isHostMuted?: boolean }) => {
    if (!isHost.value || tile.isLocal) return
    const isBlocked = (call.value.screen_share_blocked_identities ?? []).includes(tile.key)
    hostMenuItems.value = [
        tile.isHostMuted
            ? { label: ctrans("Let speak"), command: () => actAsHost("mute", { identity: tile.key, muted: false }) }
            : { label: ctrans("Mute"), command: () => actAsHost("mute", { identity: tile.key, muted: true }) },
        ...(isBlocked ? [{ label: ctrans("Allow screen share"), command: () => actAsHost("screen-share", { identity: tile.key, allowed: true }) }] : []),
        ...(!isBlocked && tile.isSharing ? [{ label: ctrans("Stop screen share"), command: () => actAsHost("screen-share", { identity: tile.key, allowed: false }) }] : []),
        ...(!tile.isGuest ? [{ label: ctrans("Make host"), command: () => actAsHost("host", { user_id: Number(tile.key) }) }] : []),
        { label: ctrans("Remove from meeting"), command: () => { sidePanel.value = "people"; confirmingRemove.value = { key: tile.key, name: tile.name } } },
    ]
    hostMenu.value?.show(event)
}
const removeChosen = async () => {
    const chosen = confirmingRemove.value
    confirmingRemove.value = null
    if (chosen && isHost.value) await actAsHost("remove", { identity: chosen.key })
}
const HOST_TOPIC = "host"
const receiveHostNotice = async (payload: Uint8Array, participant?: Participant, topic?: string) => {
    if (topic !== HOST_TOPIC || participant) return
    let notice: { kind?: string; by?: string } = {}
    try {
        notice = JSON.parse(new TextDecoder().decode(payload))
    } catch {
        return
    }
    const by = typeof notice.by === "string" ? notice.by : ctrans("The host")
    if (notice.kind === "muted") {
        await room.value?.localParticipant.setMicrophoneEnabled(false).catch(() => null)
        bump()
        notify({ title: ctrans("Meeting"), text: ctrans(":name muted you.", { name: by }), type: "info" })
    } else if (notice.kind === "unmuted") {
        notify({ title: ctrans("Meeting"), text: ctrans(":name let you speak again.", { name: by }), type: "info" })
    } else if (notice.kind === "screen_share_stopped") {
        if (local.value.screen) await room.value?.localParticipant.setScreenShareEnabled(false).catch(() => null)
        bump()
        notify({ title: ctrans("Meeting"), text: ctrans(":name stopped your screen share.", { name: by }), type: "info" })
    } else if (notice.kind === "screen_share_allowed") {
        notify({ title: ctrans("Meeting"), text: ctrans(":name let you share your screen again.", { name: by }), type: "info" })
    } else if (notice.kind === "removed") {
        store.error = { conversationUlid: call.value.conversation_ulid, text: ctrans(":name removed you from the meeting.", { name: by }) }
        store.meetingError = ctrans(":name removed you from the meeting.", { name: by })
        notify({ title: ctrans("Meeting"), text: ctrans(":name removed you from the meeting.", { name: by }), type: "warn" })
        hangUp()
    }
}

const mayEndLink = computed(() => !isGuest.value && !!call.value.meeting_url && call.value.meeting_made_by_user_id === store.myId)
const isAskingToEndLink = ref(false)
const endLinkFailed = ref(false)
const endMeetingLink = async () => {
    isAskingToEndLink.value = false
    endLinkFailed.value = false
    if (await store.endMeetingLink(call.value)) await hangUp()
    else endLinkFailed.value = true
}

const linkState = ref<"idle" | "copying" | "copied" | "failed">("idle")
const copyMeetingLink = async () => {
    linkState.value = "copying"
    try {
        const url = await store.shareLink(call.value)
        if (!url) throw new Error()
        await navigator.clipboard.writeText(url)
        linkState.value = "copied"
        setTimeout(() => (linkState.value = "idle"), 2500)
    } catch {
        linkState.value = "failed"
    }
}

const recordingBy = ref<string | null>(null)
const readRecordingMark = (metadata: string | undefined) => {
    try {
        recordingBy.value = metadata ? JSON.parse(metadata)?.recording?.by ?? null : null
    } catch {
        recordingBy.value = null
    }
}
const recordPopover = ref()
const keepAudioMonths = ref(0)
const keepAudioOptions = [
    { label: ctrans("Delete the audio once the summary is written"), value: 0 },
    { label: ctrans("Keep the audio for 1 month"), value: 1 },
    { label: ctrans("Keep the audio for 3 months"), value: 3 },
    { label: ctrans("Keep the audio for 6 months"), value: 6 },
    { label: ctrans("Keep the audio for 12 months"), value: 12 },
]
const recordingBusy = ref(false)
const recordingError = ref<string | null>(null)
const setRecording = async (record: boolean) => {
    recordingBusy.value = true
    recordingError.value = null
    if (!(await store.setRecording(call.value, record, keepAudioMonths.value))) {
        recordingError.value = record ? ctrans("Could not start recording. Try again.") : ctrans("Could not stop recording. Try again.")
    }
    recordingBusy.value = false
    recordPopover.value?.hide()
    if (!recordingError.value) phoneSheet.value = null
}

const participants = computed<Participant[]>(() => {
    version.value
    if (!room.value) return []
    return [room.value.localParticipant, ...room.value.remoteParticipants.values()]
})

const trackOf = (participant: Participant, source: Track.Source): Track | null => {
    const publication = participant.getTrackPublication(source)
    return publication && !publication.isMuted && publication.track ? publication.track : null
}

const local = computed(() => {
    version.value
    const participant = room.value?.localParticipant
    return {
        microphone: !!participant?.isMicrophoneEnabled,
        camera: !!participant?.isCameraEnabled,
        screen: !!participant?.isScreenShareEnabled,
    }
})

const sharedScreen = computed(() => {
    version.value
    if (!livekit || !room.value) return null
    const me = room.value.localParticipant
    const myScreen = trackOf(me, livekit.Track.Source.ScreenShare)
    if (myScreen) return { identity: me.identity, name: ctrans("You"), track: myScreen, isMine: true }
    const sharers = participants.value.filter((participant) => !participant.isLocal && trackOf(participant, livekit!.Track.Source.ScreenShare))
    const sharer = sharers[sharers.length - 1]
    return sharer ? { identity: sharer.identity, name: sharer.name || ctrans("Guest"), track: trackOf(sharer, livekit.Track.Source.ScreenShare)!, isMine: false } : null
})

const PAGE_MARKS_KEY = "staff-call-marks-on-page"
const marks = new MarkBoard()
const allowMarks = markRateLimiter()
const screenView = ref<{ element: HTMLVideoElement | null } | null>(null)
const pencil = ref(false)
const drawingOffBy = reactive<Record<string, boolean>>({})
const othersDrawingOff = computed(() => !!sharedScreen.value && !!drawingOffBy[sharedScreen.value.identity])
const marksOnMyPage = ref((() => {
    try {
        return localStorage.getItem(PAGE_MARKS_KEY) !== "off"
    } catch {
        return true
    }
})())
const canDraw = computed(() => !!sharedScreen.value && (sharedScreen.value.isMine || !othersDrawingOff.value))
const isDrawing = computed(() => pencil.value && canDraw.value)
const pageChannel = typeof BroadcastChannel !== "undefined" ? new BroadcastChannel(PAGE_MARKS_CHANNEL) : null
const postToPage = (event: PageMarkEvent) => pageChannel?.postMessage(event)

const relayToPage = (identity: string, name: string, mark: MarkMessage) => {
    const screen = sharedScreen.value
    if (!screen?.isMine || !marksOnMyPage.value) return
    const track = screen.track.mediaStreamTrack
    const settings = track.getSettings() as MediaTrackSettings & { displaySurface?: string }
    if (!settings.width || !settings.height || !["browser", "window", "monitor"].includes(settings.displaySurface ?? "")) return
    postToPage({
        type: "mark",
        identity,
        name,
        mark,
        surface: settings.displaySurface as SharedSurface,
        width: settings.width,
        height: settings.height,
        handle: (track as MediaStreamTrack & { getCaptureHandle?: () => { handle?: string } | null }).getCaptureHandle?.()?.handle ?? null,
    })
}

const showMark = (identity: string, name: string, mark: MarkMessage) => {
    marks.apply(identity, name, mark)
    relayToPage(identity, name, mark)
}

const sendMark = (mark: MarkMessage, reliable = true) => {
    room.value?.localParticipant.publishData(encodeMark(mark), { reliable, topic: MARKS_TOPIC }).catch(() => null)
}

const showAndSendMine = (mark: MarkMessage, reliable = true) => {
    const me = room.value!.localParticipant
    showMark(me.identity, me.name || ctrans("You"), mark)
    sendMark(mark, reliable)
}

const receiveMark = (payload: Uint8Array, participant?: Participant, topic?: string) => {
    if (topic !== MARKS_TOPIC || !participant) return
    const mark = readMark(payload)
    if (mark?.t === "o") {
        if (mark.s === participant.identity) drawingOffBy[participant.identity] = mark.off
        return
    }
    const screen = sharedScreen.value
    if (!mark || !screen || mark.s !== screen.identity) return
    if (othersDrawingOff.value && participant.identity !== screen.identity) return
    if (!allowMarks(participant.identity, pointsIn(mark))) return
    showMark(participant.identity, participant.name || ctrans("Guest"), mark)
}

let lastPointerAt = 0
let strokeKey = 0
let strokeBatch: number[] = []
let strokeTimer: ReturnType<typeof setInterval> | null = null
let lastStrokePoint: [number, number] | null = null

const pointAt = (x: number, y: number) => {
    const now = performance.now()
    if (now - lastPointerAt < 50) return
    lastPointerAt = now
    showAndSendMine({ t: "p", s: sharedScreen.value!.identity, x, y }, false)
}

const pointerGone = () => showAndSendMine({ t: "h", s: sharedScreen.value!.identity }, false)

const sendStrokeBatch = (isLast = false) => {
    if (!strokeBatch.length && !isLast) return
    sendMark({ t: "d", s: sharedScreen.value!.identity, k: strokeKey, p: strokeBatch, ...(isLast ? { e: 1 as const } : {}) })
    strokeBatch = []
}

const strokePoint = (x: number, y: number) => {
    if (lastStrokePoint && Math.hypot(x - lastStrokePoint[0], y - lastStrokePoint[1]) < 0.002) return
    lastStrokePoint = [x, y]
    const me = room.value!.localParticipant
    showMark(me.identity, me.name || ctrans("You"), { t: "d", s: sharedScreen.value!.identity, k: strokeKey, p: [x, y] })
    strokeBatch.push(x, y)
    if (strokeBatch.length >= 120) sendStrokeBatch()
    strokeTimer ??= setInterval(sendStrokeBatch, 50)
}

const strokeEnd = () => {
    if (strokeTimer) clearInterval(strokeTimer)
    strokeTimer = null
    if (sharedScreen.value) {
        sendStrokeBatch(true)
        const me = room.value!.localParticipant
        showMark(me.identity, me.name || ctrans("You"), { t: "d", s: sharedScreen.value.identity, k: strokeKey, p: [], e: 1 })
    }
    strokeKey++
    lastStrokePoint = null
}

const clearMarks = () => showAndSendMine({ t: "c", s: sharedScreen.value!.identity })

const switchOthersDrawing = () => {
    const me = room.value!.localParticipant.identity
    drawingOffBy[me] = !othersDrawingOff.value
    sendMark({ t: "o", s: me, off: drawingOffBy[me] })
}

const switchMarksOnMyPage = () => {
    marksOnMyPage.value = !marksOnMyPage.value
    try {
        localStorage.setItem(PAGE_MARKS_KEY, marksOnMyPage.value ? "on" : "off")
    } catch { }
    if (!marksOnMyPage.value) postToPage({ type: "end" })
}

const tellNewcomerDrawingIsOff = () => {
    if (sharedScreen.value?.isMine && othersDrawingOff.value) {
        setTimeout(() => sendMark({ t: "o", s: room.value!.localParticipant.identity, off: true }), 1000)
    }
}

const sharingIdentities = computed(() => {
    version.value
    if (!livekit || !room.value) return []
    return [room.value.localParticipant, ...participants.value].filter((participant) => trackOf(participant, livekit!.Track.Source.ScreenShare)).map((participant) => participant.identity)
})
watch(sharingIdentities, (now, before) => before.filter((identity) => !now.includes(identity)).forEach((identity) => delete drawingOffBy[identity]))

watch(() => sharedScreen.value?.identity ?? null, () => {
    marks.clear()
    pencil.value = false
    postToPage({ type: "end" })
})

const sights = new Map<string, HelpSight>()
const sightOf = (identity: string) => {
    if (!sights.has(identity)) sights.set(identity, new HelpSight())
    return sights.get(identity)!
}
let beatTimer: ReturnType<typeof setInterval> | null = null
let watchedTrack: Track | null = null

const sumOfStat = async (track: Track, type: string, field: string) => {
    let total = 0
    ;(await (track as any).getRTCStatsReport?.())?.forEach((stat: any) => {
        if (stat.type === type) total += stat[field] ?? 0
    })
    return total
}

const beat = async () => {
    const screen = sharedScreen.value
    if (!screen || !room.value || connection.value !== "connected") return
    if (screen.isMine) {
        const framesSent = await sumOfStat(screen.track, "outbound-rtp", "framesSent")
        await room.value?.localParticipant.publishData(encodeBeat(framesSent), { reliable: false, topic: HELP_SIGHT_TOPIC })
        return
    }
    if (watchedTrack !== screen.track) {
        watchedTrack = screen.track
        sightOf(screen.identity).reset()
    }
    const framesShown = await sumOfStat(screen.track, "inbound-rtp", "framesDecoded")
    if (watchedTrack === screen.track) sightOf(screen.identity).shown(framesShown, performance.now())
}

const receiveBeat = (payload: Uint8Array, participant?: Participant, topic?: string) => {
    if (topic !== HELP_SIGHT_TOPIC || !participant || participant.identity !== sharedScreen.value?.identity) return
    const received = readBeat(payload)
    if (received) sightOf(participant.identity).beat(received.f, performance.now())
}

const isScreenInView = () => {
    const element = screenView.value?.element
    return document.visibilityState === "visible" && !!element && element.clientWidth > 0 && element.videoWidth > 0
}

const lentToHelp: HelpCall = {
    isSharingWholeScreen: () => {
        const screen = sharedScreen.value
        return !!screen?.isMine && screen.track.mediaStreamTrack.readyState === "live"
            && ((screen.track.mediaStreamTrack.getSettings() as { displaySurface?: string }).displaySurface ?? "monitor") === "monitor"
    },
    shareScreen: async (stream) => {
        const participant = room.value!.localParticipant
        const existing = participant.getTrackPublication(livekit!.Track.Source.ScreenShare)
        if (existing?.track) await participant.unpublishTrack(existing.track as LocalTrack)
        await participant.publishTrack(stream.getVideoTracks()[0], {
            source: livekit!.Track.Source.ScreenShare,
            screenShareEncoding: quality!.screen.capture.encoding,
            degradationPreference: quality!.screen.degradationPreference,
        })
        bump()
    },
    stopSharing: async () => {
        await room.value?.localParticipant.setScreenShareEnabled(false)
        bump()
    },
    seesScreenOf: (userId) => connection.value === "connected"
        && sharedScreen.value?.identity === String(userId)
        && sharedScreen.value.track.mediaStreamTrack.readyState === "live"
        && isScreenInView()
        && sightOf(String(userId)).sees(performance.now()),
}

const tiles = computed(() => {
    version.value
    if (!livekit) return []
    return participants.value.map((participant) => ({
        key: participant.identity,
        name: participant.isLocal ? ctrans("You") : participant.name || ctrans("Guest"),
        isSharing: participant.isScreenShareEnabled,
        isGuest: participant.identity.startsWith("guest-"),
        initial: (participant.name || participant.identity || "?").charAt(0).toUpperCase(),
        camera: trackOf(participant, livekit!.Track.Source.Camera),
        isLocal: participant.isLocal,
        isSpeaking: participant.isSpeaking,
        isMuted: !participant.isMicrophoneEnabled,
        isHostMuted: (call.value.mic_blocked_identities ?? []).includes(participant.identity),
        signal: CONNECTION_BARS[participant.connectionQuality] ?? null,
    }))
})

const speakerNames = computed(() => tiles.value.filter((tile) => tile.isSpeaking).map((tile) => tile.name).join(", "))
const isSharerSpeaking = computed(() => tiles.value.some((tile) => tile.isSpeaking && tile.key === sharedScreen.value?.identity))

const sidePanel = ref<"people" | "chat" | null>(null)
const toggleSidePanel = (panel: "people" | "chat") => {
    sidePanel.value = sidePanel.value === panel ? null : panel
    phoneSheet.value = null
}

const hasChat = computed(() => !isDirect.value)
const chatMessages = ref<CallChatMessage[]>([])
const chatDraft = ref("")
const chatError = ref<string | null>(null)
const chatSending = ref(false)
const chatUnread = ref(0)
const allowSentChat = markRateLimiter(CHAT_SEND_LIMIT.perSecond, CHAT_SEND_LIMIT.burst)
const allowReceivedChat = markRateLimiter(CHAT_RECEIVE_LIMIT.perSecond, CHAT_RECEIVE_LIMIT.burst)
const isChatInView = computed(() => hasChat.value && sidePanel.value === "chat" && !(isPhone.value && (isMinimised.value || phoneSheet.value)))
let lastChatId = 0

watch(isChatInView, (isInView) => {
    if (isInView) chatUnread.value = 0
})
watch(chatDraft, () => (chatError.value = null))
watch(hasChat, (has) => {
    if (!has && sidePanel.value === "chat") sidePanel.value = null
})

const addChatMessage = (participant: Participant, text: string) => {
    chatMessages.value = [...chatMessages.value, {
        id: ++lastChatId,
        identity: participant.identity,
        name: participant.name || ctrans("Guest"),
        isMine: participant.isLocal,
        isGuest: participant.identity.startsWith("guest-"),
        text,
        at: new Date(),
    }].slice(-MAX_CHAT_MESSAGES)
}

const receiveChat = (payload: Uint8Array, participant?: Participant, topic?: string) => {
    if (topic !== CHAT_TOPIC || !participant || !allowReceivedChat(participant.identity, 1)) return
    const text = readChat(payload)
    if (!text) return
    addChatMessage(participant, text)
    if (!isChatInView.value) chatUnread.value++
}

const sendChat = async () => {
    const text = cleanChatText(chatDraft.value)
    const me = room.value?.localParticipant
    if (!text || !me || chatSending.value || connection.value !== "connected") return
    if (!allowSentChat(me.identity, 1)) {
        chatError.value = ctrans("You are sending messages too fast. Wait a moment and try again.")
        return
    }
    chatSending.value = true
    chatError.value = null
    try {
        await me.publishData(encodeChat(text), { reliable: true, topic: CHAT_TOPIC })
        addChatMessage(me, text)
        if (cleanChatText(chatDraft.value) === text) chatDraft.value = ""
    } catch {
        chatError.value = ctrans("The message was not sent. Try again.")
    } finally {
        chatSending.value = false
    }
}

const guestOf = (identity: string) => (isGuest.value ? null : call.value.guests_in.find((guest) => `guest-${guest.ulid}` === identity) ?? null)
const guestsConnecting = computed(() => (isGuest.value ? [] : call.value.guests_in.filter((guest) => !tiles.value.some((tile) => tile.key === `guest-${guest.ulid}`))))

const phoneTileClass = (isLocal: boolean) => {
    if (sharedScreen.value) return "aspect-video"
    if (tiles.value.length === 1) return "absolute inset-0"
    if (tiles.value.length === 2) return isLocal ? "absolute right-2 top-2 z-10 aspect-[3/4] w-24 shadow-lg landscape:aspect-video landscape:w-36" : "absolute inset-0"
    return "min-h-[7rem]"
}
const showsPartner = computed(() => isPhone.value && !sharedScreen.value && (connection.value === "connecting" || tiles.value.length < 2) && !tiles.value[0]?.camera)
const layout = ref<StaffCallLayout>(rememberedLayout())
const chooseLayout = (next: StaffCallLayout) => {
    layout.value = next
    rememberLayout(next)
}
const pinnedKey = ref<string | null>(null)
const lastSpeakerKey = ref<string | null>(null)
watch(() => tiles.value.find((tile) => tile.isSpeaking && !tile.isLocal)?.key, (key) => {
    if (key) lastSpeakerKey.value = key
})
const keepsPhoneDuo = computed(() => isPhone.value && tiles.value.length < 3)
const canChooseLayout = computed(() => !sharedScreen.value && !keepsPhoneDuo.value && tiles.value.length > 1)
const isFocus = computed(() => canChooseLayout.value && layout.value === "focus")
const focusTile = computed(() => {
    const find = (key: string | null) => (key ? tiles.value.find((tile) => tile.key === key) : undefined)
    return find(pinnedKey.value) ?? find(lastSpeakerKey.value) ?? tiles.value.find((tile) => !tile.isLocal) ?? tiles.value[0]
})
const stripTiles = computed(() => tiles.value.filter((tile) => tile.key !== focusTile.value?.key))
const togglePin = (key: string) => {
    pinnedKey.value = pinnedKey.value === key ? null : key
}
watch(() => tiles.value.map((tile) => tile.key).join(), () => {
    if (pinnedKey.value && !tiles.value.some((tile) => tile.key === pinnedKey.value)) pinnedKey.value = null
})

const gridBox = ref<HTMLElement | null>(null)
const { width: gridWidth, height: gridHeight } = useElementSize(gridBox)
const isPaged = computed(() => !sharedScreen.value && !keepsPhoneDuo.value && !isFocus.value)
const isCornerPanel = computed(() => !isPhone.value && !isExpanded.value && !props.standalone)

const panelBox = ref<HTMLElement | null>(null)
const dragOffset = reactive<PanelOffset>({ x: 0, y: 0 })
const isDragging = ref(false)
let dragStart: { pointerX: number, pointerY: number, offset: PanelOffset } | null = null
const moveDragOffset = (wanted: PanelOffset) => {
    if (!panelBox.value) return
    const next = clampPanelOffset(wanted, dragOffset, panelBox.value.getBoundingClientRect(), { width: window.innerWidth, height: window.innerHeight })
    dragOffset.x = next.x
    dragOffset.y = next.y
}
const dragStartPanel = (event: PointerEvent) => {
    if (!isCornerPanel.value || event.button !== 0 || !isDragHandleTarget(event.target)) return
    dragStart = { pointerX: event.clientX, pointerY: event.clientY, offset: { ...dragOffset } }
    isDragging.value = true
    ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
    event.preventDefault()
}
const dragMovePanel = (event: PointerEvent) => {
    if (!dragStart) return
    moveDragOffset({ x: dragStart.offset.x + event.clientX - dragStart.pointerX, y: dragStart.offset.y + event.clientY - dragStart.pointerY })
}
const dragEndPanel = () => {
    dragStart = null
    isDragging.value = false
}
const keepPanelOnScreen = () => {
    if (isCornerPanel.value && (dragOffset.x || dragOffset.y)) moveDragOffset({ ...dragOffset })
}
const panelStyle = computed(() => isCornerPanel.value && (dragOffset.x || dragOffset.y) ? { transform: `translate(${dragOffset.x}px, ${dragOffset.y}px)` } : undefined)
const { height: panelHeight } = useElementSize(panelBox)
watch(panelHeight, keepPanelOnScreen)
const page = computed(() => {
    const width = gridWidth.value || (isPhone.value ? 360 : 380)
    const minWidth = isPhone.value ? 140 : isCornerPanel.value ? 160 : 220
    const height = isCornerPanel.value ? Math.round(2 * (width / 2) * (9 / 16) + 8) : (gridHeight.value || width * 0.75)
    const maxPerPage = isPhone.value ? (width > height ? 6 : 4) : isCornerPanel.value ? 4 : 25
    return gridPage(tiles.value.length, width, height, minWidth, maxPerPage)
})
const pageCount = computed(() => Math.max(1, Math.ceil(tiles.value.length / page.value.perPage)))
const pageIndex = ref(0)
watch(pageCount, (count) => {
    if (pageIndex.value > count - 1) pageIndex.value = count - 1
})
const pageTiles = computed(() => tiles.value.slice(pageIndex.value * page.value.perPage, (pageIndex.value + 1) * page.value.perPage))
const goToPage = (index: number) => {
    pageIndex.value = Math.min(pageCount.value - 1, Math.max(0, index))
}
let swipeStartX: number | null = null
const swipeStart = (event: PointerEvent) => {
    if (event.pointerType !== "mouse") swipeStartX = event.clientX
}
const swipeEnd = (event: PointerEvent) => {
    if (swipeStartX === null) return
    const moved = event.clientX - swipeStartX
    swipeStartX = null
    if (Math.abs(moved) > 50) goToPage(pageIndex.value + (moved < 0 ? 1 : -1))
}

const tileGridClass = computed(() => {
    if (isPhone.value && !sharedScreen.value) return tiles.value.length < 3 ? "relative min-h-0 flex-1" : "grid min-h-0 flex-1 auto-rows-fr grid-cols-2 gap-2 overflow-y-auto landscape:grid-cols-3"
    return ["grid gap-2", sharedScreen.value ? "shrink-0 grid-flow-col auto-cols-[7rem] overflow-x-auto" : ["min-h-0 auto-rows-max content-start overflow-y-auto", tiles.value.length > 2 ? "grid-cols-2 md:grid-cols-3" : "grid-cols-2", isExpanded.value && tiles.value.length > 6 && "xl:grid-cols-4"]]
})

const CONNECTION_BARS: Record<string, { bars: number; colour: string; label: string }> = {
    excellent: { bars: 3, colour: "bg-green-500", label: ctrans("Excellent connection") },
    good: { bars: 2, colour: "bg-green-500", label: ctrans("Good connection") },
    poor: { bars: 1, colour: "bg-amber-400", label: ctrans("Weak connection") },
    lost: { bars: 0, colour: "bg-red-500", label: ctrans("Connection lost") },
}

const mediaFailureText = (error: unknown, kind: "microphone" | "camera" | "screen"): string | null => {
    if (error instanceof CallBackgroundError) return ctrans("Your background could not be applied, so the camera stayed off. Choose No background effect in the settings to turn it on without one.")
    const failure = livekit?.MediaDeviceFailure.getFailure(error)
    if ((error as DOMException)?.name === "NotAllowedError" && kind === "screen") return null
    if (failure === "PermissionDenied") {
        return kind === "camera"
            ? ctrans("The browser blocked the camera. Allow it from the icon in the address bar, then turn the camera on again.")
            : ctrans("The browser blocked the microphone. Allow it from the icon in the address bar, then turn the microphone on again. You can still hear the others.")
    }
    if (failure === "NotFound") return kind === "camera" ? ctrans("No camera was found.") : ctrans("No microphone was found.")
    if (failure === "DeviceInUse") return kind === "camera" ? ctrans("The camera is in use by another program.") : ctrans("The microphone is in use by another program.")
    return ctrans("Could not start the :device.", { device: kind === "camera" ? ctrans("camera") : kind === "screen" ? ctrans("screen share") : ctrans("microphone") })
}

const mediaBusy = reactive({ microphone: false, camera: false, screen: false })
const runMedia = async (kind: "microphone" | "camera" | "screen", action: () => Promise<unknown>) => {
    if (mediaBusy[kind]) return
    mediaBusy[kind] = true
    mediaError.value = null
    try {
        await action()
        await refreshDevices()
    } catch (error) {
        mediaError.value = mediaFailureText(error, kind)
    } finally {
        mediaBusy[kind] = false
    }
    bump()
}

const toggleMicrophone = async () => {
    if (isMicBlocked.value && !local.value.microphone) {
        mediaError.value = ctrans("The host muted you.")
        return
    }
    await runMedia("microphone", () => room.value!.localParticipant.setMicrophoneEnabled(!local.value.microphone, chosenDevice.audioinput ? { deviceId: chosenDevice.audioinput } : undefined))
    if (isCleaningWaiting && local.value.microphone) await saveMicrophoneCleaning()
}
const othersInCall = () => room.value?.remoteParticipants.size ?? Math.max(call.value.present_user_ids.length - 1, 1)

const cameraOptions = () => {
    const options = quality!.cameraFor(dataMode.value, othersInCall())
    return { capture: { ...options.capture, ...(chosenDevice.videoinput ? { deviceId: chosenDevice.videoinput } : {}) }, publish: options.publish }
}

const startCamera = async () => {
    const participant = room.value!.localParticipant
    const existing = participant.getTrackPublication(livekit!.Track.Source.Camera)
    if (existing?.track) await participant.unpublishTrack(existing.track as LocalTrack)
    const { capture, publish } = cameraOptions()
    const track = await livekit!.createLocalVideoTrack(capture)
    await withBackground(track)
    await participant.publishTrack(track, { ...publish, source: livekit!.Track.Source.Camera })
    facing.value = "user"
}

const withBackground = async (track: LocalVideoTrack) => {
    try {
        await applyCallBackground(track)
    } catch (error) {
        track.stop()
        throw error
    }
    return track
}

const localCameraTrack = () => room.value?.localParticipant.getTrackPublication(livekit!.Track.Source.Camera)?.videoTrack as LocalVideoTrack | undefined

const chooseBackground = async (choice: CallBackgroundChoice) => {
    chooseCallBackground(choice)
    const track = localCameraTrack()
    if (!track || !local.value.camera) return
    mediaError.value = null
    try {
        await applyCallBackground(track)
    } catch {
        mediaError.value = ctrans("Your background could not be changed. The others still see what they saw before.")
    }
    bump()
}

const facing = ref<"user" | "environment">("user")
const canFlipCamera = computed(() => isPhone.value && local.value.camera && devices.videoinput.length > 1)
const flipCamera = () => runMedia("camera", async () => {
    const track = localCameraTrack()
    const next = facing.value === "user" ? "environment" : "user"
    await track?.restartTrack({ ...cameraOptions().capture, deviceId: undefined, facingMode: next })
    facing.value = next
})

const toggleCamera = async () => {
    if (!local.value.camera && !isDirect.value && !isGuest.value && !(await store.checkCamera(ctrans("Turn on your camera"), true))) return
    if (isLeaving || !room.value) return
    await runMedia("camera", () => (local.value.camera ? room.value!.localParticipant.setCameraEnabled(false) : startCamera()))
}
const toggleScreen = () => runMedia("screen", () => room.value!.localParticipant.setScreenShareEnabled(!local.value.screen, {
    audio: true,
    systemAudio: "include",
    contentHint: quality!.screen.contentHint,
    selfBrowserSurface: "exclude",
    resolution: quality!.screen.capture.resolution,
}, {
    screenShareEncoding: quality!.screen.capture.encoding,
    degradationPreference: quality!.screen.degradationPreference,
}))

const applyRemoteDataMode = () => {
    if (!room.value || !livekit) return
    const { Track: LkTrack, VideoQuality } = livekit
    for (const participant of room.value.remoteParticipants.values()) {
        for (const publication of participant.trackPublications.values()) {
            if (publication.kind !== LkTrack.Kind.Video) continue
            const isScreen = publication.source === LkTrack.Source.ScreenShare
            if (dataMode.value === "audio" && !isScreen) {
                publication.setSubscribed(false)
                continue
            }
            publication.setSubscribed(true)
            publication.setVideoQuality(dataMode.value === "low" ? (isScreen ? quality!.screen.lowDataQuality : VideoQuality.LOW) : VideoQuality.HIGH)
        }
    }
}

const chooseDataMode = async (mode: StaffCallDataMode) => {
    dataMode.value = mode
    rememberDataMode(mode)
    applyRemoteDataMode()
    if (!room.value || !local.value.camera) return
    await runMedia("camera", () => (mode === "audio" ? room.value!.localParticipant.setCameraEnabled(false) : startCamera()))
}

const refreshDevices = async () => {
    if (!livekit) return
    for (const kind of ["audioinput", "videoinput", "audiooutput"] as MediaDeviceKind[]) {
        try {
            const list = await livekit.Room.getLocalDevices(kind, false)
            devices[kind] = list.filter((device) => device.deviceId).map((device, index) => ({ label: device.label || `${kind} ${index + 1}`, value: device.deviceId }))
        } catch {
            devices[kind] = []
        }
        const active = room.value?.getActiveDevice(kind)
        if (active) chosenDevice[kind] = active
    }
}

const chooseDevice = async (kind: MediaDeviceKind, deviceId: string) => {
    chosenDevice[kind] = deviceId
    if (kind === "videoinput") facing.value = "user"
    try {
        await room.value?.switchActiveDevice(kind, deviceId)
    } catch (error) {
        mediaError.value = mediaFailureText(error, kind === "videoinput" ? "camera" : "microphone")
    }
}

const microphoneCleaning = reactive(rememberedMicrophoneCleaning())
const microphoneCleaningOptions = computed(() => [
    { key: "noiseSuppression" as const, label: ctrans("Noise suppression") },
    { key: "echoCancellation" as const, label: ctrans("Echo cancellation") },
    { key: "autoGainControl" as const, label: ctrans("Automatic volume") },
])
let isCleaningWaiting = false
const saveMicrophoneCleaning = async () => {
    rememberMicrophoneCleaning({ ...microphoneCleaning })
    const lkRoom = room.value
    if (!lkRoom) return
    lkRoom.options.audioCaptureDefaults = { ...lkRoom.options.audioCaptureDefaults, ...microphoneCleaning }
    const track = lkRoom.localParticipant.getTrackPublication(livekit!.Track.Source.Microphone)?.audioTrack
    isCleaningWaiting = !!track && !local.value.microphone
    if (!track || !local.value.microphone) return
    try {
        await track.restartTrack({ ...lkRoom.options.audioCaptureDefaults, ...(chosenDevice.audioinput ? { deviceId: chosenDevice.audioinput } : {}) })
    } catch (error) {
        mediaError.value = mediaFailureText(error, "microphone")
    }
}

const isLeftAlone = computed(() => isDirect.value && connection.value === "connected" && !!call.value.answered_at && !tiles.value.some((tile) => !tile.isLocal))

const startAudio = async () => {
    await room.value?.startAudio()
    audioBlocked.value = !room.value?.canPlaybackAudio
}

const showScreenFull = () => screenBox.value?.requestFullscreen?.()

const hangUp = async (reason: "ring_timeout" | null = null) => {
    if (isLeaving) return
    isLeaving = true
    const leaving = store.leave(reason)
    try {
        await room.value?.disconnect()
    } catch { }
    await leaving
}

const isRejoining = ref(false)
const rejoinProblem = ref<string | null>(null)
const rejoin = async () => {
    if (isRejoining.value) return
    if (isGuest.value) {
        window.location.reload()
        return
    }
    isRejoining.value = true
    rejoinProblem.value = await store.rejoinLost()
    isRejoining.value = false
}

const leaveOnPageHide = () => store.leaveOnPageHide()

/** aiku ends a direct call when the one who dropped out has not come back for a minute; this is only the last resort. */
const LEFT_ALONE_MS = 75_000
let aloneTimer: ReturnType<typeof setTimeout> | null = null
const endWhenLeftAlone = () => {
    if (aloneTimer) clearTimeout(aloneTimer)
    aloneTimer = setTimeout(() => {
        if (isDirect.value && connection.value === "connected" && call.value.answered_at && room.value && room.value.remoteParticipants.size === 0) hangUp()
    }, LEFT_ALONE_MS)
}

const warnBeforeUnload = (event: BeforeUnloadEvent) => {
    event.preventDefault()
}

const connect = async () => {
    livekit = await import("livekit-client")
    quality = staffCallQuality(livekit)
    const { Room, RoomEvent, Track: LkTrack } = livekit
    const lkRoom = new Room(quality.room)
    room.value = lkRoom
    sampleQuality = staffCallQualitySampler(lkRoom)

    lkRoom
        .on(RoomEvent.TrackSubscribed, (track) => {
            if (track.kind === "audio") {
                const element = track.attach()
                audioSink.value?.appendChild(element)
            }
            bump()
        })
        .on(RoomEvent.TrackUnsubscribed, (track) => {
            track.detach().forEach((element) => element.remove())
            bump()
        })
        .on(RoomEvent.ParticipantConnected, () => {
            bump()
            tellNewcomerDrawingIsOff()
        })
        .on(RoomEvent.DataReceived, (payload, participant, _kind, topic) => {
            receiveMark(payload, participant, topic)
            receiveBeat(payload, participant, topic)
            receiveChat(payload, participant, topic)
            void receiveHostNotice(payload, participant, topic)
        })
        .on(RoomEvent.ParticipantDisconnected, () => {
            bump()
            endWhenLeftAlone()
        })
        .on(RoomEvent.TrackPublished, () => {
            applyRemoteDataMode()
            bump()
        })
        .on(RoomEvent.ConnectionQualityChanged, bump)
        .on(RoomEvent.RoomMetadataChanged, readRecordingMark)
        .on(RoomEvent.TrackUnpublished, bump)
        .on(RoomEvent.LocalTrackPublished, bump)
        .on(RoomEvent.LocalTrackUnpublished, bump)
        .on(RoomEvent.TrackMuted, bump)
        .on(RoomEvent.TrackUnmuted, bump)
        .on(RoomEvent.ActiveSpeakersChanged, bump)
        .on(RoomEvent.MediaDevicesChanged, refreshDevices)
        .on(RoomEvent.AudioPlaybackStatusChanged, () => (audioBlocked.value = !lkRoom.canPlaybackAudio))
        .on(RoomEvent.Reconnecting, () => (connection.value = "reconnecting"))
        .on(RoomEvent.SignalReconnecting, () => (connection.value = "reconnecting"))
        .on(RoomEvent.Reconnected, () => (connection.value = "connected"))
        .on(RoomEvent.Disconnected, (reason) => {
            if (isLeaving) return
            if (reason === livekit!.DisconnectReason.DUPLICATE_IDENTITY) {
                store.active = null
                store.hasMoved = true
                notify({ title: ctrans("Call"), text: ctrans("You joined this call somewhere else, so it moved there."), type: "info" })
                return
            }
            if ([livekit!.DisconnectReason.PARTICIPANT_REMOVED, livekit!.DisconnectReason.ROOM_DELETED].includes(reason as number)) {
                store.active = null
                return
            }
            connection.value = "lost"
        })

    const withCamera = props.join.withCamera && dataMode.value !== "audio"
    const cameraAtStart = quality.cameraFor(dataMode.value, othersInCall())
    const capture = <T,>(kind: "microphone" | "camera", start: Promise<T>) => start.catch((error) => {
        mediaError.value = mediaError.value ?? mediaFailureText(error, kind)
        return null
    })
    const microphoneTrack = capture("microphone", livekit.createLocalAudioTrack(quality.room.audioCaptureDefaults))
    const cameraTrack = withCamera ? capture("camera", livekit.createLocalVideoTrack(cameraAtStart.capture).then(withBackground)) : Promise.resolve(null)

    try {
        await lkRoom.connect(props.join.url, props.join.token)
    } catch {
        if (isGuest.value) {
            connection.value = "failed"
            connectError.value = ctrans("Could not connect to the call server.")
            hangUp()
        } else {
            connection.value = "lost"
            rejoinProblem.value = ctrans("Could not connect to the call server.")
        }
        ;(await microphoneTrack)?.stop()
        ;(await cameraTrack)?.stop()
        props.join.screen?.getTracks().forEach((track) => track.stop())
        return
    }
    connection.value = "connected"
    if (!isGuest.value) {
        helpCall.panel = lentToHelp
        beatTimer = setInterval(() => beat().catch(() => null), BEAT_MS)
    }
    readRecordingMark(lkRoom.metadata)
    audioBlocked.value = !lkRoom.canPlaybackAudio
    applyRemoteDataMode()

    const [microphone, camera] = await Promise.all([microphoneTrack, cameraTrack])
    const screenVideo = props.join.screen?.getVideoTracks().find((track) => track.readyState === "live")
    const screenAudio = props.join.screen?.getAudioTracks().find((track) => track.readyState === "live")
    await Promise.all([
        microphone && !isMicBlocked.value && lkRoom.localParticipant.publishTrack(microphone, { source: LkTrack.Source.Microphone }).catch((error) => (mediaError.value = mediaFailureText(error, "microphone"))),
        camera && lkRoom.localParticipant.publishTrack(camera, { ...cameraAtStart.publish, source: LkTrack.Source.Camera }).catch((error) => (mediaError.value = mediaFailureText(error, "camera"))),
        screenVideo && lkRoom.localParticipant.publishTrack(screenVideo, {
            source: LkTrack.Source.ScreenShare,
            screenShareEncoding: quality.screen.capture.encoding,
            degradationPreference: quality.screen.degradationPreference,
        }).catch((error) => (mediaError.value = mediaFailureText(error, "screen"))),
        screenAudio && lkRoom.localParticipant.publishTrack(screenAudio, { source: LkTrack.Source.ScreenShareAudio }).catch(() => null),
    ])
    bump()
    refreshDevices()
}

watch(() => [call.value.ended_at, call.value.present_user_ids.join(","), call.value.answered_at], () => {
    const others = call.value.present_user_ids.filter((id) => id !== store.myId)
    const otherJoinedBefore = call.value.joined_user_ids.some((id) => id !== store.myId)
    const droppedByServer = !isGuest.value && connection.value === "connected" && !call.value.present_user_ids.includes(store.myId as number)
    if (droppedByServer && (call.value.removed_user_ids ?? []).includes(store.myId as number) && !store.meetingError) {
        store.meetingError = ctrans("The host removed you from this meeting.")
        store.error = { conversationUlid: call.value.conversation_ulid, text: store.meetingError }
    }
    if (call.value.ended_at || droppedByServer || (isDirect.value && call.value.answered_at && otherJoinedBefore && !others.length)) {
        hangUp()
    }
})

onMounted(() => {
    store.hasMoved = false
    checkCallBackgroundSupport()
    loadUploadedBackground()
    window.addEventListener("beforeunload", warnBeforeUnload)
    window.addEventListener("pagehide", leaveOnPageHide)
    window.addEventListener("resize", keepPanelOnScreen)
    pingTimer = setInterval(async () => {
        if (connection.value === "lost") return
        const sample = sampleQuality ? await Promise.race([sampleQuality().catch(() => null), new Promise<null>((resolve) => setTimeout(() => resolve(null), 2000))]) : null
        store.ping(sample)
    }, store.pingSeconds * 1000)
    if (isWaitingForAnswer.value) {
        const ringLeft = store.ringSeconds * 1000 - (Date.now() - (call.value.local_started_at ?? Date.now()))
        ringTimer = setTimeout(() => {
            if (isWaitingForAnswer.value) hangUp("ring_timeout")
        }, Math.max(ringLeft, 1000))
    }
    connect()
})

onBeforeUnmount(() => {
    if (store.cameraCheck?.isInCall) store.cameraCheck.choose(null)
    window.removeEventListener("beforeunload", warnBeforeUnload)
    window.removeEventListener("pagehide", leaveOnPageHide)
    window.removeEventListener("resize", keepPanelOnScreen)
    if (helpCall.panel === lentToHelp) helpCall.panel = null
    if (beatTimer) clearInterval(beatTimer)
    if (aloneTimer) clearTimeout(aloneTimer)
    if (pingTimer) clearInterval(pingTimer)
    if (ringTimer) clearTimeout(ringTimer)
    if (strokeTimer) clearInterval(strokeTimer)
    postToPage({ type: "end" })
    pageChannel?.close()
    isLeaving = true
    props.join.screen?.getTracks().forEach((track) => track.stop())
    room.value?.disconnect()
})

const phoneOptionClass = "flex min-h-[44px] w-full items-center gap-2 border-b border-white/10 text-left"
const markButtonClass = "flex h-7 w-7 items-center justify-center rounded bg-black/60 text-white transition duration-200 hover:bg-black/80 disabled:opacity-40"
const controlClass = computed(() => [
    "flex flex-none aspect-square appearance-none items-center justify-center rounded-full bg-white/10 p-0 text-white transition duration-200 hover:bg-white/20 active:!bg-white/30 disabled:opacity-40",
    isPhone.value ? "h-12 w-12 min-w-12 max-[359px]:h-11 max-[359px]:w-11 max-[359px]:min-w-11" : "h-10 w-10 min-w-10",
])
const canStartRecording = computed(() => !isGuest.value && !!call.value.can_record && !recordingBy.value)
const phoneControlCount = computed(() => 3 + Number(canFlipCamera.value) + Number(canShareScreen) + Number(canStartRecording.value))
const isLeaveLabelShown = computed(() => !isPhone.value || phoneControlCount.value < 5)
</script>

<template>
    <div
        ref="panelBox"
        :style="panelStyle"
        class="fixed flex flex-col overflow-hidden bg-gray-900 text-white"
        :class="isPhone ? (isMinimised ? 'call-minimised inset-x-0 top-0 z-[85]' : 'call-phone inset-0 z-[85] h-[100dvh]') : standalone ? 'inset-0 z-[70]' : ['z-[70] rounded-lg shadow-2xl ring-1 ring-black/20', isExpanded ? 'inset-2 md:inset-6' : 'bottom-3 right-3 w-[calc(100vw-1.5rem)] max-w-sm']"
        :role="isPhone ? 'region' : 'dialog'"
        :aria-label="ctrans('Call')">
        <div v-if="isPhone && isMinimised" class="call-bar flex min-h-[44px] items-center bg-green-700 pt-[env(safe-area-inset-top)] text-sm">
            <button type="button" class="flex h-11 min-w-0 flex-1 items-center gap-2 px-3 text-left" :aria-label="ctrans('Back to the call')" @click="isMinimised = false">
                <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate">{{ isWaitingForAnswer ? ctrans("Calling…") : connection === "reconnecting" ? ctrans("Reconnecting…") : connection === "lost" ? ctrans("The call dropped. Rejoin to carry on.") : callTitle }}</span>
                <span v-if="recordingBy" class="h-2 w-2 shrink-0 animate-pulse rounded-full bg-red-500" :aria-label="ctrans('Recording')" />
                <span v-if="call.guests_waiting.length" class="shrink-0 truncate text-xs">{{ ctrans(":name wants to join", { name: call.guests_waiting[0].name }) }}</span>
            </button>
            <button type="button" class="flex h-11 w-11 shrink-0 items-center justify-center" :disabled="connection !== 'connected' || (isMicBlocked && !local.microphone)" :aria-label="ctrans('Microphone')" :aria-pressed="local.microphone" :aria-busy="mediaBusy.microphone" @click="toggleMicrophone">
                <FontAwesomeIcon :icon="local.microphone ? 'fal fa-microphone' : 'fal fa-microphone-slash'" fixed-width aria-hidden="true" />
            </button>
            <button type="button" class="flex h-11 w-12 shrink-0 items-center justify-center bg-red-600" :aria-label="isDirect ? ctrans('Hang up') : ctrans('Leave the call')" @click="hangUp()">
                <FontAwesomeIcon icon="fal fa-phone-slash" fixed-width aria-hidden="true" />
            </button>
        </div>

        <div
            class="flex items-center gap-2 px-3 py-2 text-sm"
            :class="[isPhone && 'pt-[calc(0.25rem+env(safe-area-inset-top))]', isCornerPanel && (isDragging ? 'cursor-grabbing select-none' : 'cursor-grab')]"
            @pointerdown="dragStartPanel"
            @pointermove="dragMovePanel"
            @pointerup="dragEndPanel"
            @pointercancel="dragEndPanel">
            <button v-if="isPhone && !isGuest" type="button" class="-ml-2 flex h-11 w-11 shrink-0 items-center justify-center" :aria-label="ctrans('Use aiku during the call')" @click="isMinimised = true">
                <FontAwesomeIcon icon="fal fa-chevron-down" fixed-width aria-hidden="true" />
            </button>
            <span class="h-2 w-2 shrink-0 rounded-full" :class="connection === 'connected' ? 'bg-green-500' : 'bg-amber-400'" />
            <span class="min-w-0 flex-1 truncate font-medium">
                <template v-if="isWaitingForAnswer">{{ ctrans("Calling…") }}</template>
                <template v-else>{{ callTitle }}</template>
            </span>
            <span v-if="connection === 'reconnecting'" class="flex items-center gap-1 whitespace-nowrap text-xs text-amber-300">
                <LoadingIcon />
                {{ ctrans("Reconnecting…") }}
            </span>
            <button v-if="hasChat" type="button" v-tooltip="isPhone ? null : ctrans('Meeting chat')" :aria-label="chatUnread ? ctrans('Meeting chat, :count new', { count: String(chatUnread) }) : ctrans('Meeting chat')" :aria-expanded="sidePanel === 'chat'" class="flex h-7 min-w-7 shrink-0 items-center justify-center gap-1 rounded px-1.5 text-xs text-gray-300 hover:bg-white/10" :class="[sidePanel === 'chat' && 'bg-white/20', isPhone && 'min-w-[44px]']" @click="toggleSidePanel('chat')">
                <FontAwesomeIcon icon="fal fa-comment-alt" fixed-width aria-hidden="true" />
                <span v-if="chatUnread" class="min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-4 text-white">{{ chatUnread > 99 ? "99+" : chatUnread }}</span>
            </button>
            <div v-if="canChooseLayout" class="flex shrink-0 items-center rounded bg-white/5" role="group" :aria-label="ctrans('Layout')">
                <button v-for="choice in (['grid', 'focus'] as const)" :key="choice" type="button" v-tooltip="isPhone ? null : (choice === 'grid' ? ctrans('Grid view') : ctrans('Focus on who is talking'))" :aria-label="choice === 'grid' ? ctrans('Grid view') : ctrans('Focus on who is talking')" :aria-pressed="layout === choice" class="flex h-7 w-7 items-center justify-center rounded text-gray-300 hover:bg-white/10" :class="[layout === choice && '!bg-white/20 text-white', isPhone && 'w-11']" @click="chooseLayout(choice)">
                    <FontAwesomeIcon :icon="choice === 'grid' ? 'fal fa-th-large' : 'fal fa-user-circle'" fixed-width aria-hidden="true" />
                </button>
            </div>
            <button type="button" v-tooltip="isPhone ? null : ctrans('People in the call')" :aria-label="ctrans('People in the call')" :aria-expanded="sidePanel === 'people'" class="flex h-7 min-w-7 shrink-0 items-center justify-center gap-1 rounded px-1.5 text-xs text-gray-300 hover:bg-white/10" :class="[sidePanel === 'people' && 'bg-white/20', isPhone && 'min-w-[44px]']" @click="toggleSidePanel('people')">
                <FontAwesomeIcon icon="fal fa-users" fixed-width aria-hidden="true" />
                {{ tiles.length }}
            </button>
            <button v-if="!isPhone && !standalone && !isGuest" type="button" v-tooltip="ctrans('Full screen in a new tab')" :aria-label="ctrans('Full screen in a new tab')" class="flex h-7 w-7 items-center justify-center rounded text-gray-300 hover:bg-white/10" @click="openInOwnTab">
                <FontAwesomeIcon icon="fal fa-expand" fixed-width aria-hidden="true" />
            </button>
        </div>

        <div v-if="recordingBy" class="flex items-center gap-2 bg-red-600 px-3 py-1 text-xs text-white" role="status">
            <span class="h-2 w-2 shrink-0 animate-pulse rounded-full bg-white" aria-hidden="true" />
            <span class="flex-1">
                <template v-if="isGuest">{{ ctrans("This call is being recorded and transcribed.") }}</template>
                <template v-else>{{ ctrans("Recording, started by :name. Everyone in the call gets the transcript and a summary.", { name: recordingBy }) }}</template>
            </span>
            <button v-if="!isGuest && call.can_record" type="button" class="font-semibold underline" :disabled="recordingBusy" @click="setRecording(false)">{{ ctrans("Stop") }}</button>
        </div>

        <div v-if="!isGuest" class="flex max-h-40 shrink-0 flex-col gap-1 overflow-y-auto border-b border-white/10 px-3 py-1.5 text-xs">
            <div class="flex items-center gap-2">
                <button type="button" class="flex items-center gap-1.5 rounded px-1.5 py-1 text-gray-200 hover:bg-white/10" :disabled="linkState === 'copying'" @click="copyMeetingLink">
                    <FontAwesomeIcon :icon="linkState === 'copied' ? 'fal fa-check' : 'fal fa-link'" :class="linkState === 'copied' && 'text-green-400'" fixed-width aria-hidden="true" />
                    {{ linkState === "copied" ? ctrans("Copied") : ctrans("Copy meeting link") }}
                </button>
                <span v-if="linkState === 'failed'" class="text-red-300">{{ ctrans("Could not copy the link.") }}</span>
                <button
                    v-if="call.can_record && !recordingBy && !isPhone"
                    type="button"
                    class="flex items-center gap-1.5 rounded px-1.5 py-1 text-gray-200 hover:bg-white/10"
                    v-tooltip="isPhone ? null : ctrans('Record the call for a transcript and a summary')"
                    @click="openRecord($event)">
                    <span class="h-2 w-2 rounded-full bg-red-500" aria-hidden="true" />
                    {{ ctrans("Record call") }}
                </button>
                <span v-if="recordingError" class="text-red-300">{{ recordingError }}</span>
                <Popover ref="recordPopover">
                    <div class="flex w-72 flex-col gap-3 text-sm">
                        <p class="text-gray-600">{{ ctrans("Everyone in the call sees that it is being recorded. The transcript and summary go to the people in the call.") }}</p>
                        <Select v-model="keepAudioMonths" :options="keepAudioOptions" option-label="label" option-value="value" class="w-full" />
                        <button
                            type="button"
                            class="flex items-center justify-center gap-2 rounded bg-red-600 px-3 py-1.5 font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                            :disabled="recordingBusy"
                            @click="setRecording(true)">
                            <LoadingIcon v-if="recordingBusy" />
                            {{ ctrans("Start recording") }}
                        </button>
                    </div>
                </Popover>
                <button
                    v-if="call.meeting_url && isHost"
                    type="button"
                    class="ml-auto flex items-center gap-1.5 rounded px-1.5 py-1 text-gray-200 hover:bg-white/10"
                    v-tooltip="isPhone ? null : (call.meeting_locked ? ctrans('Locked: nobody new can ask to join. Colleagues can still join.') : ctrans('Lock the meeting: guests who are waiting are turned away and nobody new can ask to join. Colleagues can still join.'))"
                    @click="store.lockMeeting(call, !call.meeting_locked)">
                    <FontAwesomeIcon :icon="call.meeting_locked ? 'fal fa-lock' : 'fal fa-lock-open'" :class="call.meeting_locked && 'text-amber-300'" fixed-width aria-hidden="true" />
                    {{ call.meeting_locked ? ctrans("Locked") : ctrans("Lock") }}
                </button>
                <button v-if="mayEndLink" type="button" class="flex items-center gap-1.5 rounded px-1.5 py-1 text-red-300 hover:bg-white/10" :aria-expanded="isAskingToEndLink" @click="isAskingToEndLink = !isAskingToEndLink">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    {{ ctrans("End meeting link") }}
                </button>
            </div>
            <div v-if="isAskingToEndLink && mayEndLink" class="flex flex-wrap items-center gap-2 rounded bg-white/10 px-2 py-1.5" role="alertdialog" :aria-label="ctrans('End the meeting link?')">
                <span class="min-w-0 flex-1">{{ ctrans("The link stops working for everyone and this call ends.") }}</span>
                <button type="button" class="rounded px-1.5 py-0.5 hover:bg-white/10" @click="isAskingToEndLink = false">{{ ctrans("Cancel") }}</button>
                <button type="button" class="rounded bg-red-600 px-1.5 py-0.5 font-semibold hover:bg-red-700" @click="endMeetingLink">{{ ctrans("End meeting link") }}</button>
            </div>
            <p v-if="endLinkFailed" class="text-red-300">{{ ctrans("Could not end the meeting link. Try again.") }}</p>
            <div v-for="guest in call.guests_waiting" :key="guest.ulid" class="flex shrink-0 items-center gap-2 rounded bg-white/10 px-2 py-1.5" role="alert">
                <span class="min-w-0 flex-1 truncate">{{ ctrans(":name wants to join", { name: guest.name }) }}</span>
                <button type="button" class="flex items-center gap-1 rounded px-1.5 py-0.5 hover:bg-white/10" @click="store.decideGuest(call, guest.ulid, 'deny')">
                    <FontAwesomeIcon icon="fal fa-times" class="text-red-400" fixed-width aria-hidden="true" />
                    {{ ctrans("Deny") }}
                </button>
                <button type="button" class="flex items-center gap-1 rounded px-1.5 py-0.5 hover:bg-white/10" @click="store.decideGuest(call, guest.ulid, 'admit')">
                    <FontAwesomeIcon icon="fal fa-check" class="text-green-400" fixed-width aria-hidden="true" />
                    {{ ctrans("Admit") }}
                </button>
            </div>
        </div>

        <div v-if="aloneInCallText" class="flex items-center gap-2 bg-green-700 px-3 py-1.5 text-sm" role="status">
            <FontAwesomeIcon icon="fal fa-phone-volume" class="animate-pulse" fixed-width aria-hidden="true" />
            <span class="flex-1 truncate">{{ aloneInCallText }}</span>
        </div>

        <div v-if="local.screen" class="flex items-center gap-2 bg-[var(--app-accent)] px-3 py-1 text-xs text-[var(--app-accent-text)]">
            <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
            <span class="flex-1">{{ ctrans("You are sharing your screen") }}</span>
            <button type="button" class="font-semibold underline" @click="toggleScreen">{{ ctrans("Stop sharing") }}</button>
        </div>

        <div v-if="isPhone && phoneSheet" class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-3 py-2 text-sm">
            <button type="button" class="-ml-2 flex h-11 shrink-0 items-center gap-2 self-start px-2" @click="phoneSheet = null">
                <FontAwesomeIcon icon="fal fa-chevron-up" transform="rotate--90" fixed-width aria-hidden="true" />{{ ctrans("Back to the call") }}
            </button>
            <template v-if="phoneSheet === 'record'">
                <p class="text-gray-300">{{ ctrans("Everyone in the call sees that it is being recorded. The transcript and summary go to the people in the call.") }}</p>
                <div role="radiogroup" :aria-label="ctrans('Record call')">
                    <button v-for="option in keepAudioOptions" :key="option.value" type="button" role="radio" :aria-checked="keepAudioMonths === option.value" :class="phoneOptionClass" @click="keepAudioMonths = option.value">
                        <span class="min-w-0 flex-1">{{ option.label }}</span>
                        <FontAwesomeIcon v-if="keepAudioMonths === option.value" icon="fal fa-check" class="text-green-400" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <p v-if="recordingError" class="text-red-300" role="alert">{{ recordingError }}</p>
                <button type="button" class="flex min-h-[44px] shrink-0 items-center justify-center gap-2 rounded bg-red-600 px-3 font-semibold text-white disabled:opacity-50" :disabled="recordingBusy" @click="setRecording(true)">
                    <LoadingIcon v-if="recordingBusy" />{{ ctrans("Start recording") }}
                </button>
            </template>
            <template v-else>
                <div role="radiogroup" :aria-label="ctrans('Data use')">
                    <h2 class="text-xs text-gray-400">{{ ctrans("Data use") }}</h2>
                    <button v-for="option in dataModeOptions" :key="option.value" type="button" role="radio" :aria-checked="dataMode === option.value" :class="phoneOptionClass" @click="chooseDataMode(option.value)">
                        <FontAwesomeIcon :icon="option.icon" fixed-width aria-hidden="true" />
                        <span class="min-w-0 flex-1">{{ option.label }}</span>
                        <FontAwesomeIcon v-if="dataMode === option.value" icon="fal fa-check" class="text-green-400" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <div v-for="group in deviceGroups" :key="group.kind" role="radiogroup" :aria-label="group.label">
                    <h2 class="text-xs text-gray-400">{{ group.label }}</h2>
                    <button v-for="option in group.options" :key="option.value" type="button" role="radio" :aria-checked="chosenDevice[group.kind] === option.value" :class="phoneOptionClass" @click="chooseDevice(group.kind, option.value)">
                        <span class="min-w-0 flex-1 truncate">{{ option.label }}</span>
                        <FontAwesomeIcon v-if="chosenDevice[group.kind] === option.value" icon="fal fa-check" class="text-green-400" fixed-width aria-hidden="true" />
                    </button>
                    <p v-if="!group.options.length" class="py-2 text-gray-400">{{ group.empty }}</p>
                </div>
                <div>
                    <h2 class="text-xs text-gray-400">{{ ctrans("Microphone") }}</h2>
                    <label v-for="option in microphoneCleaningOptions" :key="option.key" class="flex min-h-[44px] w-full items-center justify-between gap-2 border-b border-white/10">
                        {{ option.label }}
                        <ToggleSwitch v-model="microphoneCleaning[option.key]" @update:model-value="saveMicrophoneCleaning" />
                    </label>
                </div>
                <div v-if="callBackground.isSupported" class="flex flex-col gap-1">
                    <h2 class="text-xs text-gray-400">{{ ctrans("Background") }}</h2>
                    <StaffCallBackgroundPicker dark @choose="chooseBackground" />
                </div>
            </template>
        </div>

        <div v-show="!(isPhone && phoneSheet)" class="relative flex min-h-0 flex-1 flex-col gap-2 p-2" :class="[isPhone || isExpanded ? '' : 'max-h-[60vh]', sidePanel && !isPhone && (isExpanded ? 'pr-[19rem]' : 'min-h-80')]">
            <aside v-if="sidePanel" class="absolute inset-y-0 right-0 z-20 flex flex-col gap-1 border-l border-white/10 bg-gray-800 p-2 text-sm" :class="isExpanded && !isPhone ? 'w-72' : 'w-full'" :aria-label="sidePanel === 'chat' ? ctrans('Meeting chat') : ctrans('People in the call')">
                <div class="flex shrink-0 items-center gap-2 px-1">
                    <span class="flex-1 text-xs font-semibold text-gray-300">
                        <template v-if="sidePanel === 'chat'">{{ ctrans("Meeting chat") }}</template>
                        <template v-else>{{ ctrans("People in the call") }} ({{ tiles.length }})</template>
                    </span>
                    <button v-if="sidePanel === 'people' && isHost && tiles.length > 1" type="button" class="flex h-7 shrink-0 items-center gap-1.5 rounded bg-white/10 px-2 text-xs font-semibold text-white hover:bg-white/20" @click="actAsHost('mute-all', { muted: !isEveryoneHostMuted })">
                        <FontAwesomeIcon :icon="isEveryoneHostMuted ? 'fal fa-microphone' : 'fal fa-microphone-slash'" fixed-width aria-hidden="true" />{{ isEveryoneHostMuted ? ctrans("Let everyone speak") : ctrans("Mute all") }}
                    </button>
                    <button v-if="sidePanel === 'people' && !isGuest" type="button" class="flex h-7 shrink-0 items-center gap-1.5 rounded bg-white/10 px-2 text-xs font-semibold text-white hover:bg-white/20" :aria-label="ctrans('Add people')" @click="openAddPeople">
                        <FontAwesomeIcon icon="fal fa-user-plus" fixed-width aria-hidden="true" />{{ ctrans("Add people") }}
                    </button>
                    <button type="button" class="flex h-7 w-7 items-center justify-center rounded text-gray-300 hover:bg-white/10" :class="isPhone && 'w-11'" :aria-label="ctrans('Close')" @click="sidePanel = null">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                </div>
                <StaffCallChat v-if="sidePanel === 'chat'" v-model:draft="chatDraft" :messages="chatMessages" :error="chatError" :disabled="chatSending || connection !== 'connected'" @send="sendChat" />
                <div v-else class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto">
                    <div v-for="tile in tiles" :key="tile.key" class="flex min-h-9 shrink-0 items-center gap-2 px-1" @contextmenu="isHost && !tile.isLocal && ($event.preventDefault(), openHostMenu($event, tile))">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-600 text-xs font-semibold" :class="tile.isSpeaking && 'ring-2 ring-green-400'">{{ tile.initial }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ tile.name }}</span>
                        <span v-if="tile.isGuest" class="shrink-0 rounded bg-white/20 px-1 text-[10px] uppercase">{{ ctrans("Guest") }}</span>
                        <span v-if="isMeeting && tile.key === hostIdentity" class="shrink-0 rounded bg-[var(--app-accent)] px-1 text-[10px] uppercase text-[var(--app-accent-text)]">{{ ctrans("Host") }}</span>
                        <StaffCallMuteMark v-if="tile.isMuted || tile.isHostMuted" :by-host="tile.isHostMuted" :tooltips="!isPhone" />
                        <FontAwesomeIcon v-else-if="tile.isSpeaking" icon="fal fa-volume-up" class="text-green-400" fixed-width :aria-label="ctrans('Talking')" />
                        <template v-if="isHost && !tile.isLocal">
                            <button v-if="!tile.isHostMuted" type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded hover:bg-white/10" :aria-label="ctrans('Mute')" v-tooltip="ctrans('Mute')" @click="actAsHost('mute', { identity: tile.key, muted: true })">
                                <FontAwesomeIcon icon="fal fa-microphone-slash" fixed-width aria-hidden="true" />
                            </button>
                            <button v-else type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded text-amber-400 hover:bg-white/10" :aria-label="ctrans('Let speak')" v-tooltip="ctrans('Let speak')" @click="actAsHost('mute', { identity: tile.key, muted: false })">
                                <FontAwesomeIcon icon="fal fa-microphone" fixed-width aria-hidden="true" />
                            </button>
                            <button v-if="(call.screen_share_blocked_identities ?? []).includes(tile.key)" type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded text-amber-300 hover:bg-white/10" :aria-label="ctrans('Allow screen share')" v-tooltip="ctrans('Allow screen share')" @click="actAsHost('screen-share', { identity: tile.key, allowed: true })">
                                <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
                            </button>
                            <button v-else-if="tile.isSharing" type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded hover:bg-white/10" :aria-label="ctrans('Stop screen share')" v-tooltip="ctrans('Stop screen share')" @click="actAsHost('screen-share', { identity: tile.key, allowed: false })">
                                <FontAwesomeIcon icon="fal fa-desktop" class="text-red-400" fixed-width aria-hidden="true" />
                            </button>
                            <button v-if="!tile.isGuest" type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded hover:bg-white/10" :aria-label="ctrans('Make host')" v-tooltip="ctrans('Make host')" @click="actAsHost('host', { user_id: Number(tile.key) })">
                                <FontAwesomeIcon icon="fal fa-crown" fixed-width aria-hidden="true" />
                            </button>
                            <button type="button" class="flex h-7 w-7 shrink-0 items-center justify-center rounded hover:bg-white/10" :aria-label="ctrans('Remove from meeting')" v-tooltip="ctrans('Remove from meeting')" @click="confirmingRemove = { key: tile.key, name: tile.name }">
                                <FontAwesomeIcon icon="fal fa-user-minus" class="text-red-400" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </div>
                    <div v-for="invite in pendingInvites" :key="'invite-' + invite.user_id" class="flex min-h-9 shrink-0 items-center gap-2 px-1 text-gray-300">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-700 text-xs font-semibold">{{ (invite.name ?? '?').charAt(0).toUpperCase() }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ invite.name }}</span>
                        <span class="shrink-0 text-xs" :class="invite.state === 'ringing' ? 'animate-pulse text-green-300' : 'text-gray-400'">{{ invite.state === "ringing" ? ctrans("Ringing…") : invite.state === "declined" ? ctrans("Declined") : ctrans("No answer") }}</span>
                        <button v-if="invite.state !== 'ringing'" type="button" class="flex shrink-0 items-center gap-1 rounded px-1.5 py-0.5 text-xs hover:bg-white/10" @click="ringAgain(invite.user_id)">
                            <FontAwesomeIcon icon="fal fa-phone" class="text-green-400" fixed-width aria-hidden="true" />
                            {{ ctrans("Ring again") }}
                        </button>
                    </div>
                    <p v-if="inviteError" class="px-1 text-xs text-red-300" role="alert">{{ inviteError }}</p>
                    <p v-if="hostError" class="px-1 text-xs text-red-300" role="alert">{{ hostError }}</p>
                    <div v-if="confirmingRemove" class="flex flex-col gap-2 rounded bg-white/10 p-2 text-xs" role="alertdialog">
                        <span>{{ ctrans("Remove :name from the meeting?", { name: confirmingRemove.name }) }}</span>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="rounded px-2 py-1 hover:bg-white/10" @click="confirmingRemove = null">{{ ctrans("Cancel") }}</button>
                            <button type="button" class="rounded bg-red-600 px-2 py-1 font-semibold text-white hover:bg-red-700" @click="removeChosen">{{ ctrans("Remove") }}</button>
                        </div>
                    </div>
                    <div v-for="guest in guestsConnecting" :key="guest.ulid" class="flex min-h-9 shrink-0 items-center gap-2 px-1 text-gray-300">
                        <span class="min-w-0 flex-1 truncate">{{ ctrans(":name (guest)", { name: guest.name }) }}</span>
                        <span class="shrink-0 text-xs text-gray-400">{{ ctrans("Joining…") }}</span>
                        <button v-if="isHost" type="button" class="flex shrink-0 items-center gap-1 rounded px-1.5 py-0.5 text-xs hover:bg-white/10" @click="store.decideGuest(call, guest.ulid, 'remove')">
                            <FontAwesomeIcon icon="fal fa-user-minus" class="text-red-400" fixed-width aria-hidden="true" />
                            {{ ctrans("Remove") }}
                        </button>
                    </div>
                </div>
            </aside>
            <FloatingMenu ref="hostMenu" :model="hostMenuItems" atPointer />
            <Popover ref="addPeoplePopover">
                <div class="flex w-80 flex-col gap-3 text-sm">
                    <StaffPeoplePicker v-model="toInvite" :label="ctrans('People to ring')" :exclude-ids="call.present_user_ids" />
                    <p v-if="inviteError" class="text-xs text-red-600" role="alert">{{ inviteError }}</p>
                    <button type="button" class="flex h-9 items-center justify-center gap-2 rounded-lg bg-[var(--app-accent)] px-3 font-semibold text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)] disabled:opacity-50" :disabled="!toInvite.length || isInviting" @click="ringChosen">
                        <LoadingIcon v-if="isInviting" />
                        <FontAwesomeIcon v-else icon="fal fa-phone" fixed-width aria-hidden="true" />
                        {{ toInvite.length > 1 ? ctrans("Ring :count people", { count: String(toInvite.length) }) : ctrans("Ring") }}
                    </button>
                </div>
            </Popover>
            <div v-if="showsPartner && connection !== 'lost'" class="pointer-events-none absolute inset-0 z-[5] flex flex-col items-center justify-center gap-3 bg-gray-900 px-6 text-center landscape:gap-1">
                <span class="flex h-28 w-28 items-center justify-center overflow-hidden rounded-full bg-gray-700 text-4xl font-semibold landscape:h-16 landscape:w-16 landscape:text-2xl">
                    <Image v-if="partner?.avatar" :src="partner.avatar" :alt="callTitle" image-cover />
                    <template v-else>{{ callTitle.charAt(0).toUpperCase() }}</template>
                </span>
                <span class="max-w-full truncate text-xl font-semibold">{{ callTitle }}</span>
                <span class="text-sm text-gray-300">{{ connection === "connecting" ? ctrans("Connecting…") : isWaitingForAnswer ? ctrans("Ringing. The call stops by itself if nobody answers.") : isLeftAlone ? ctrans("Waiting for :name to come back…", { name: callTitle }) : ctrans("Waiting for the others") }}</span>
            </div>
            <div v-if="connection === 'connecting'" class="flex h-40 items-center justify-center gap-2 text-sm text-gray-300">
                <LoadingIcon />
                {{ ctrans("Connecting…") }}
            </div>
            <div v-else-if="connection === 'lost'" class="flex h-40 flex-col items-center justify-center gap-3 px-4 text-center text-sm text-amber-200" role="alert">
                <p>{{ rejoinProblem ?? ctrans("The call dropped. Rejoin to carry on.") }}</p>
                <Button type="primary" :label="ctrans('Rejoin')" :loading="isRejoining" @click="rejoin" />
            </div>
            <div v-else-if="connection === 'failed'" class="flex h-40 items-center justify-center px-4 text-center text-sm text-amber-200">{{ connectError }}</div>
            <template v-else>
                <div
                    v-if="sharedScreen"
                    ref="screenBox"
                    v-tooltip="isPhone ? null : (isDrawing ? null : ctrans('Click to see full size'))"
                    class="relative min-h-0 flex-1 overflow-hidden rounded bg-black"
                    :class="[isExpanded || isPhone ? '' : 'aspect-video flex-none', !isDrawing && 'cursor-zoom-in']"
                    @click="!isDrawing && showScreenFull()">
                    <StaffCallTrack ref="screenView" :track="sharedScreen.track" fit="contain" />
                    <StaffCallMarksCanvas
                        :board="marks"
                        :video="screenView?.element ?? null"
                        :drawing="isDrawing"
                        @pointer="pointAt"
                        @pointer-gone="pointerGone"
                        @stroke-point="strokePoint"
                        @stroke-end="strokeEnd" />
                    <span class="pointer-events-none absolute left-2 top-2 rounded bg-black/60 px-1.5 py-0.5 text-xs">{{ sharedScreen.isMine ? ctrans("Your screen") : ctrans(":name's screen", { name: sharedScreen.name }) }}</span>
                    <span v-if="isSharerSpeaking" class="pointer-events-none absolute inset-0 rounded ring-4 ring-inset ring-green-400" aria-hidden="true" />
                    <span v-if="speakerNames" class="pointer-events-none absolute bottom-2 left-2 flex max-w-[90%] items-center gap-1 rounded bg-black/60 px-1.5 py-0.5 text-xs">
                        <FontAwesomeIcon icon="fal fa-volume-up" class="shrink-0 text-green-400" fixed-width :aria-label="ctrans('Talking')" />
                        <span class="truncate">{{ speakerNames }}</span>
                    </span>
                    <div class="absolute right-2 top-2 flex gap-1" @click.stop>
                        <button
                            type="button"
                            :class="[markButtonClass, isDrawing && '!bg-[var(--app-accent)] !text-[var(--app-accent-text)]']"
                            :disabled="!canDraw"
                            :aria-pressed="isDrawing"
                            :aria-label="ctrans('Draw and point')"
                            v-tooltip="isPhone ? null : (canDraw ? ctrans('Draw and point on the shared screen. Everyone in the call sees it. The person sharing sees it here in the call panel and on their aiku pages, never on other programs.') : ctrans(':name switched drawing off', { name: sharedScreen.name }))"
                            @click="pencil = !pencil">
                            <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                        </button>
                        <button v-if="isDrawing" type="button" :class="markButtonClass" :aria-label="ctrans('Clear my drawings')" v-tooltip="isPhone ? null : ctrans('Clear my drawings')" @click="clearMarks">
                            <FontAwesomeIcon icon="fal fa-eraser" fixed-width aria-hidden="true" />
                        </button>
                        <template v-if="sharedScreen.isMine">
                            <button
                                type="button"
                                :class="[markButtonClass, othersDrawingOff && '!bg-amber-500 !text-black']"
                                :aria-pressed="othersDrawingOff"
                                :aria-label="ctrans('Drawing off for others')"
                                v-tooltip="isPhone ? null : (othersDrawingOff ? ctrans('Others cannot draw on your screen. Click to let them.') : ctrans('Stop others drawing on your screen'))"
                                @click="switchOthersDrawing">
                                <FontAwesomeIcon icon="fal fa-ban" fixed-width aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                :class="[markButtonClass, marksOnMyPage && '!bg-white/30']"
                                :aria-pressed="marksOnMyPage"
                                :aria-label="ctrans('Marks on my aiku page')"
                                v-tooltip="isPhone ? null : (marksOnMyPage ? ctrans('Marks also show on your aiku page when it is what you share. Click to show them only here.') : ctrans('Also show marks on your aiku page when it is what you share'))"
                                @click="switchMarksOnMyPage">
                                <FontAwesomeIcon icon="fal fa-window-maximize" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </div>
                </div>
                <div v-if="isFocus && focusTile" class="flex min-h-0 flex-1 flex-col gap-2">
                    <StaffCallTile :key="'focus-' + focusTile.key" @contextmenu="isHost && !focusTile.isLocal && ($event.preventDefault(), openHostMenu($event, focusTile))" :tile="focusTile" :mirror="focusTile.isLocal && facing === 'user'" :pinned="pinnedKey === focusTile.key" :tooltips="!isPhone" :big="!isCornerPanel" fit="contain" class="relative min-h-0 flex-1" :class="!isPhone && !isExpanded && !standalone && 'aspect-video flex-none'" />
                    <div class="call-strip flex shrink-0 snap-x gap-2 overflow-x-auto pb-1" role="list" :aria-label="ctrans('People in the call')">
                        <button
                            v-for="tile in stripTiles"
                            :key="tile.key"
                            type="button"
                            role="listitem"
                            class="relative aspect-video shrink-0 snap-start rounded outline-none focus-visible:ring-2 focus-visible:ring-white"
                            :class="isPhone ? 'w-32' : 'w-40'"
                            :aria-label="pinnedKey === tile.key ? ctrans('Unpin :name', { name: tile.name }) : ctrans('Pin :name', { name: tile.name })"
                            v-tooltip="isPhone ? null : (pinnedKey === tile.key ? ctrans('Unpin') : ctrans('Pin to the big screen'))"
                            @click="togglePin(tile.key)">
                            <StaffCallTile :tile="tile" :mirror="tile.isLocal && facing === 'user'" :pinned="pinnedKey === tile.key" :tooltips="false" class="absolute inset-0" @contextmenu="isHost && !tile.isLocal && ($event.preventDefault(), openHostMenu($event, tile))" />
                        </button>
                    </div>
                </div>
                <div v-else-if="isPaged" class="relative flex min-h-0 flex-col gap-2" :class="!isCornerPanel && 'flex-1'">
                    <div ref="gridBox" class="relative flex min-h-0 touch-pan-y select-none items-center justify-center" :class="!isCornerPanel && 'flex-1'" @pointerdown="swipeStart" @pointerup="swipeEnd" @pointercancel="swipeStartX = null">
                        <div class="grid content-center justify-center gap-2" :style="{ gridTemplateColumns: `repeat(${page.columns}, ${page.tileWidth}px)` }">
                            <StaffCallTile v-for="tile in pageTiles" :key="tile.key" :tile="tile" :mirror="tile.isLocal && facing === 'user'" :tooltips="!isPhone" class="relative aspect-video" @contextmenu="isHost && !tile.isLocal && ($event.preventDefault(), openHostMenu($event, tile))" />
                        </div>
                        <template v-if="pageCount > 1 && !isPhone">
                            <button type="button" class="absolute left-0 top-1/2 flex h-10 w-8 -translate-y-1/2 items-center justify-center rounded-r bg-black/50 text-white hover:bg-black/70 disabled:hidden" :disabled="pageIndex === 0" :aria-label="ctrans('Previous page')" @click="goToPage(pageIndex - 1)">
                                <FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" />
                            </button>
                            <button type="button" class="absolute right-0 top-1/2 flex h-10 w-8 -translate-y-1/2 items-center justify-center rounded-l bg-black/50 text-white hover:bg-black/70 disabled:hidden" :disabled="pageIndex === pageCount - 1" :aria-label="ctrans('Next page')" @click="goToPage(pageIndex + 1)">
                                <FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </div>
                    <div v-if="pageCount > 1" class="call-dots flex shrink-0 items-center justify-center" role="group" :aria-label="ctrans('Pages')">
                        <button v-for="index in pageCount" :key="index" type="button" class="flex h-6 w-5 items-center justify-center" :class="isPhone && '!h-11 !w-7'" :aria-label="ctrans('Page :number of :total', { number: String(index), total: String(pageCount) })" :aria-current="pageIndex === index - 1 ? 'true' : undefined" @click="goToPage(index - 1)">
                            <span class="h-2 w-2 rounded-full transition-colors" :class="pageIndex === index - 1 ? 'bg-white' : 'bg-white/30'" />
                        </button>
                    </div>
                </div>
                <div v-else :class="tileGridClass">
                    <StaffCallTile
                        v-for="tile in tiles"
                        :key="tile.key"
                        :tile="tile"
                        :mirror="tile.isLocal && facing === 'user'"
                        :big="isPhone && !tile.isLocal && tiles.length === 2 && !sharedScreen"
                        :avatar="isPhone && !tile.isLocal && tiles.length === 2 ? partner?.avatar : null"
                        :signal-left="isPhone && !tile.isLocal"
                        :tooltips="!isPhone"
                        :class="[isPhone ? phoneTileClass(tile.isLocal) : 'aspect-video', isPhone && !sharedScreen && tiles.length < 3 ? '' : 'relative']" />
                </div>
                <p v-if="isWaitingForAnswer && !showsPartner" class="text-center text-xs text-gray-400">{{ ctrans("Ringing. The call stops by itself if nobody answers.") }}</p>
            </template>

            <p v-if="mediaError" class="flex items-start gap-1.5 rounded bg-amber-500/15 px-2 py-1.5 text-xs text-amber-200" role="alert">
                <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mt-0.5" fixed-width aria-hidden="true" />
                {{ mediaError }}
            </p>
            <button v-if="audioBlocked" type="button" class="flex items-center justify-center gap-1.5 rounded bg-white/10 px-2 py-1.5 text-xs hover:bg-white/20" @click="startAudio">
                <FontAwesomeIcon icon="fal fa-volume-up" fixed-width aria-hidden="true" />
                {{ ctrans("Click to hear the others") }}
            </button>
        </div>

        <div class="flex shrink-0 items-center justify-center gap-2 border-t border-white/10 px-3 py-2" :class="isPhone && 'pb-[calc(0.75rem+env(safe-area-inset-bottom))] pt-3 max-[359px]:gap-1.5 max-[359px]:px-2'">
            <button type="button" :class="controlClass" :disabled="connection !== 'connected' || (isMicBlocked && !local.microphone)" :aria-pressed="local.microphone" :aria-busy="mediaBusy.microphone" :aria-label="ctrans('Microphone')" v-tooltip="isPhone ? null : (isMicBlocked ? ctrans('The host muted you.') : local.microphone ? ctrans('Mute') : ctrans('Unmute'))" @click="toggleMicrophone">
                <FontAwesomeIcon :icon="local.microphone ? 'fal fa-microphone' : 'fal fa-microphone-slash'" fixed-width aria-hidden="true" />
            </button>
            <button type="button" :class="controlClass" :disabled="connection !== 'connected' || dataMode === 'audio'" :aria-pressed="local.camera" :aria-busy="mediaBusy.camera" :aria-label="ctrans('Camera')" v-tooltip="isPhone ? null : (dataMode === 'audio' ? ctrans('Audio only is on. Change it in the settings to use the camera.') : local.camera ? ctrans('Turn camera off') : ctrans('Turn camera on'))" @click="toggleCamera">
                <FontAwesomeIcon :icon="local.camera ? 'fal fa-video' : 'fal fa-video-slash'" fixed-width aria-hidden="true" />
            </button>
            <button v-if="canFlipCamera" type="button" :class="controlClass" :aria-label="ctrans('Switch camera')" @click="flipCamera">
                <FontAwesomeIcon icon="fal fa-sync" fixed-width aria-hidden="true" />
            </button>
            <button v-if="canShareScreen" type="button" :class="[controlClass, local.screen && '!bg-[var(--app-accent)] !text-[var(--app-accent-text)]']" :disabled="connection !== 'connected' || (isScreenShareBlocked && !local.screen)" :aria-pressed="local.screen" :aria-busy="mediaBusy.screen" :aria-label="ctrans('Share screen')" v-tooltip="isPhone ? null : (isScreenShareBlocked && !local.screen ? ctrans('The host stopped your screen share.') : local.screen ? ctrans('Stop sharing') : ctrans('Share screen'))" @click="toggleScreen">
                <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
            </button>
            <button v-if="isPhone && canStartRecording" type="button" :class="controlClass" :aria-label="ctrans('Record call')" @click="openRecord($event)">
                <span class="h-3.5 w-3.5 rounded-full bg-red-500" aria-hidden="true" />
            </button>
            <button type="button" :class="controlClass" :disabled="connection !== 'connected'" v-tooltip="isPhone ? null : ctrans('Microphone, camera and speaker')" :aria-label="ctrans('Call settings')" @click="openSettings($event)">
                <FontAwesomeIcon icon="fal fa-cog" fixed-width aria-hidden="true" />
            </button>
            <button
                type="button"
                :aria-label="isLeaveLabelShown ? undefined : (isDirect ? ctrans('Hang up') : ctrans('Leave the call'))"
                class="flex flex-none appearance-none items-center justify-center gap-1.5 whitespace-nowrap rounded-full bg-red-600 text-sm font-medium text-white transition duration-200 hover:bg-red-700"
                :class="isPhone ? 'h-12 min-w-14 px-4 max-[359px]:h-11' : 'h-10 px-4'"
                @click="hangUp()">
                <FontAwesomeIcon icon="fal fa-phone-slash" fixed-width aria-hidden="true" />
                <span v-if="isLeaveLabelShown" class="max-[379px]:sr-only">{{ isDirect ? ctrans("Hang up") : ctrans("Leave the call") }}</span>
            </button>
        </div>

        <div ref="audioSink" class="hidden" />

        <Popover ref="devicesPopover">
            <div class="flex w-80 flex-col gap-3 text-sm">
                <div class="flex flex-col gap-1">
                    <span class="text-xs text-gray-500">{{ ctrans("Data use") }}</span>
                    <SegmentedToggle :model-value="dataMode" :options="dataModeOptions" :aria-label="ctrans('Data use')" @update:model-value="chooseDataMode($event)" />
                    <span class="text-xs text-gray-400">{{ dataMode === "low" ? ctrans("Smaller video both ways, for a slow network.") : dataMode === "audio" ? ctrans("No camera video either way. Voices and shared screens stay.") : ctrans("Best quality your connection allows.") }}</span>
                </div>
                <label class="flex flex-col gap-1">
                    <span class="text-xs text-gray-500">{{ ctrans("Microphone") }}</span>
                    <Select :model-value="chosenDevice.audioinput" :options="devices.audioinput" option-label="label" option-value="value" size="small" :placeholder="ctrans('No microphone found')" @update:model-value="chooseDevice('audioinput', $event)" />
                </label>
                <label v-for="option in microphoneCleaningOptions" :key="option.key" class="flex items-center justify-between gap-2 text-xs text-gray-700">
                    {{ option.label }}
                    <ToggleSwitch v-model="microphoneCleaning[option.key]" @update:model-value="saveMicrophoneCleaning" />
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-xs text-gray-500">{{ ctrans("Camera") }}</span>
                    <Select :model-value="chosenDevice.videoinput" :options="devices.videoinput" option-label="label" option-value="value" size="small" :placeholder="ctrans('No camera found')" @update:model-value="chooseDevice('videoinput', $event)" />
                </label>
                <div v-if="callBackground.isSupported" class="flex flex-col gap-1">
                    <span class="text-xs text-gray-500">{{ ctrans("Background") }}</span>
                    <StaffCallBackgroundPicker @choose="chooseBackground" />
                </div>
                <label v-if="canChooseSpeaker" class="flex flex-col gap-1">
                    <span class="text-xs text-gray-500">{{ ctrans("Speaker") }}</span>
                    <Select :model-value="chosenDevice.audiooutput" :options="devices.audiooutput" option-label="label" option-value="value" size="small" :placeholder="ctrans('Default')" @update:model-value="chooseDevice('audiooutput', $event)" />
                </label>
            </div>
        </Popover>
    </div>
</template>

<style scoped>
.call-minimised > :not(.call-bar) {
    display: none;
}

.call-phone button {
    min-height: 44px;
}

.call-strip {
    scrollbar-width: thin;
    scrollbar-color: rgb(255 255 255 / 0.25) transparent;
}

.call-phone .call-strip {
    scrollbar-width: none;
}
</style>
