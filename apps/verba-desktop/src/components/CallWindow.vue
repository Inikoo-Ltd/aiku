<script setup lang="ts">
import { emitTo } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { isMac } from "../desktop/platform"
import { enterMiniWindow, isMini, leaveMiniWindow, listenForRestore } from "../desktop/miniWindow"
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { allowScreenShareInCall, decideGuest, handOverHost, inviteToCall, lockCall, muteAllInCall, muteInCall, removeFromCall, startRecording, stopRecording, type StaffCall } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import type { CallBackgroundChoice } from "../state/callBackground"
import { localeTag, phrase, t } from "../i18n"
import {
    faBan,
    faCheck,
    faChevronDown,
    faChevronRight,
    faCircle,
    faCommentAlt,
    faCommentDots,
    faCrown,
    faDesktop,
    faEllipsisH,
    faExpandAlt,
    faLink,
    faLock,
    faMicrophone,
    faWaveform,
    faMicrophoneSlash,
    faMicrophoneLock,
    faPencilPaintbrush,
    faEraser,
    faPlay,
    faPhone,
    faPhoneSlash,
    faPictureInPicture,
    faThLarge,
    faTimes,
    faUnlock,
    faUser,
    faUserMinus,
    faUserPlus,
    faVideo,
    faVideoSlash,
    faVolume,
} from "../icons"
import {
    allowCallSound,
    amHostOf,
    hostIdOf,
    isScreenShareBlocked,
    isMicrophoneBlocked,
    isMicrophoneBlockedFor,
    dropFadedMarks,
    markColour,
    markOpacity,
    answerIncoming,
    changeCallBackground,
    endMeetingLink,
    mayEndLinkOf,
    meetingLinkOf,
    pointAt,
    setOthersMayDraw,
    stopPointing,
    calls,
    clearMarks,
    declineIncoming,
    hangUp,
    beginMark,
    endMark,
    extendMark,
    sendMeetingChat,
    setDataUse,
    toggleCamera,
    toggleMicrophone,
    rejoinDroppedCall,
    mediaDevices,
    readMediaDevices,
    toggleScreenShare,
    shareSomethingElse,
    stopScreenShare,
    type CallPerson,
} from "../state/calls"
import { avatarUrlOf, personName, verba } from "../state/verba"
import { ringWindow, windowRole } from "../desktop/callWindows"
import BackgroundPicker from "./BackgroundPicker.vue"
import CameraCheck from "./CameraCheck.vue"
import PersonAvatar from "./PersonAvatar.vue"
import SignalBars from "./SignalBars.vue"
import CallTile from "./CallTile.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import ScreenPicker from "./ScreenPicker.vue"
import { devicePreferences } from "../desktop/desktop"
import { playSpeakerTest } from "../desktop/sound"

const active = computed(() => calls.active)
const panel = ref<"chat" | "people" | null>(null)
const chatDraft = ref("")
const inviteQuery = ref("")
const keepAudioMonths = ref(0)
const KEEP_AUDIO_CHOICES = [
    { months: 0, label: phrase("Delete the audio once the summary is written") },
    { months: 1, label: phrase("Keep the audio for 1 month") },
    { months: 3, label: phrase("Keep the audio for 3 months") },
    { months: 6, label: phrase("Keep the audio for 6 months") },
    { months: 12, label: phrase("Keep the audio for 12 months") },
]
const isRecordOpen = ref(false)
const recordButton = ref<HTMLElement | null>(null)
const isEndingLink = ref(false)
const SIDE_WIDTH_KEY = "verba.call-side-width"
const SIDE_DEFAULT_WIDTH = 300
const SIDE_MIN_WIDTH = 240
const sideWidth = ref(Number(localStorage.getItem(SIDE_WIDTH_KEY)) || SIDE_DEFAULT_WIDTH)
const isResizingSide = ref(false)
const sideMaxWidth = () => Math.max(SIDE_MIN_WIDTH, Math.round(window.innerWidth * 0.6))

function startSideResize(event: PointerEvent) {
    event.preventDefault()
    const handle = event.currentTarget as HTMLElement
    handle.setPointerCapture(event.pointerId)
    isResizingSide.value = true
    const startX = event.clientX
    const startWidth = sideWidth.value
    const move = (moveEvent: PointerEvent) => {
        sideWidth.value = Math.min(sideMaxWidth(), Math.max(SIDE_MIN_WIDTH, startWidth + startX - moveEvent.clientX))
    }
    const stop = () => {
        isResizingSide.value = false
        localStorage.setItem(SIDE_WIDTH_KEY, String(sideWidth.value))
        handle.removeEventListener("pointermove", move)
        handle.removeEventListener("pointerup", stop)
        handle.removeEventListener("pointercancel", stop)
    }
    handle.addEventListener("pointermove", move)
    handle.addEventListener("pointerup", stop)
    handle.addEventListener("pointercancel", stop)
}
const isMoreOpen = ref(false)
const isShareMenuOpen = ref(false)
const shareButton = ref<HTMLElement | null>(null)
const moreButton = ref<HTMLElement | null>(null)
const isDrawing = ref(false)
const problem = ref<string | null>(null)
const notice = ref<string | null>(null)
let strokeId: string | null = null
const isOwnWindow = windowRole === "call"
const appWindow = getCurrentWindow()

const call = computed(() => active.value?.call ?? null)
const otherInvite = computed(() => call.value?.invites.find((invite) => invite.user_id !== calls.myId) ?? null)
const otherPerson = computed(() => otherInvite.value?.name ?? null)
const title = computed(() => {
    const current = call.value
    if (!current) {
        return t("Call")
    }
    if (current.is_direct) {
        return current.started_by_user_id === calls.myId ? otherPerson.value ?? current.conversation_name ?? calls.callingWho?.name ?? t("Call") : current.started_by_name
    }
    if (current.conversation_name) {
        return current.conversation_name
    }
    if (calls.callingWho?.name && !(active.value?.people ?? []).some((person) => !person.isLocal)) {
        return calls.callingWho.name
    }
    const present = new Set(current.present_user_ids)
    const names = [
        ...(active.value?.people ?? []).filter((person) => !person.isLocal).map((person) => person.name),
        ...current.invites.filter((invite) => invite.state === "ringing" && invite.user_id !== calls.myId && !present.has(invite.user_id)).map((invite) => personName(invite.user_id, invite.name)),
    ].filter((name, index, all) => name && all.indexOf(name) === index)
    return names.length > 3 ? `${names.slice(0, 3).join(", ")} +${names.length - 3}` : names.join(", ") || t("Call")
})
const headerTitle = computed(() => ((active.value?.people.length ?? 0) > 2 ? t("Meeting") : t("Call")))
const isCalling = computed(() => {
    const current = active.value
    return !!current && !current.isConnecting && !current.problem && current.people.filter((person) => !person.isLocal).length === 0 && current.call.started_by_user_id === calls.myId && !current.call.answered_at
})
const isLeftAlone = computed(() => {
    const current = active.value
    return !!current && !current.isConnecting && !current.isDropped && !current.problem && current.call.is_direct && !!current.call.answered_at && !current.people.some((person) => !person.isLocal)
})
watch(() => active.value?.isDropped, (isDropped) => {
    if (isDropped && isMini.value) {
        void backToFullCall()
    }
})
const LEFT_ALONE_AFTER_MS = 3000
const isWaitingForReturn = ref(false)
let leftAloneTimer: ReturnType<typeof setTimeout> | undefined
watch(isLeftAlone, (isAlone) => {
    clearTimeout(leftAloneTimer)
    isWaitingForReturn.value = false
    if (isAlone) {
        leftAloneTimer = setTimeout(() => (isWaitingForReturn.value = true), LEFT_ALONE_AFTER_MS)
    }
})
const ringingNames = computed(() => (call.value?.invites ?? []).filter((invite) => invite.state === "ringing").map((invite) => personName(invite.user_id, invite.name)))

async function minimise() {
    if (!isOwnWindow) {
        if (active.value) {
            active.value.isMinimised = true
        }
        return
    }
    isMoreOpen.value = false
    isFocusMenuOpen.value = false
    isConnectionOpen.value = false
    panel.value = null
    await enterMiniWindow(() => !!active.value)
}

const backToFullCall = () => (isOwnWindow ? leaveMiniWindow() : Promise.resolve())
interface StageTile {
    key: string
    person: CallPerson
    isScreen: boolean
    isRinging?: boolean
}

const partnerId = computed(() => (call.value?.started_by_user_id === calls.myId ? otherInvite.value?.user_id ?? calls.callingWho?.userId : call.value?.started_by_user_id) ?? null)

const ringingTiles = computed<StageTile[]>(() => {
    const present = new Set(call.value?.present_user_ids ?? [])
    const inCall = new Set((active.value?.people ?? []).map((person) => person.identity))
    return (call.value?.invites ?? [])
        .filter((invite) => invite.state === "ringing" && invite.user_id !== calls.myId && !present.has(invite.user_id) && !inCall.has(String(invite.user_id)))
        .map((invite) => ({
            key: `ringing:${invite.user_id}`,
            person: { identity: String(invite.user_id), name: invite.name, isLocal: false, isSpeaking: false, isMuted: false, isSharing: false, cameraTrack: null, screenTrack: null, quality: "unknown" },
            isScreen: false,
            isRinging: true,
        }))
})

const tiles = computed<StageTile[]>(() => {
    const people = active.value?.people ?? []
    return [
        ...people.map((person) => ({ key: `person:${person.identity}`, person, isScreen: false })),
        ...ringingTiles.value,
        ...people.filter((person) => person.screenTrack).map((person) => ({ key: `screen:${person.identity}`, person, isScreen: true })),
    ]
})
const defaultTile = computed(() => {
    const list = tiles.value.filter((tile) => !tile.isRinging)
    const screens = list.filter((tile) => tile.isScreen)
    return screens[screens.length - 1]
        ?? list.find((tile) => !tile.person.isLocal && tile.person.isSpeaking)
        ?? list.find((tile) => !tile.person.isLocal)
        ?? list[0]
        ?? null
})
const stageTile = computed(() => tiles.value.find((tile) => tile.key === active.value?.focusKey) ?? defaultTile.value)
const stripTiles = computed(() => tiles.value.filter((tile) => tile !== stageTile.value))
const sharer = computed(() => (stageTile.value?.isScreen ? stageTile.value.person : null))
const isDrawingOffHere = computed(() => !!sharer.value && !!active.value?.drawingOffOn.includes(sharer.value.identity))
const canDraw = computed(() => !!sharer.value && (sharer.value.isLocal || !isDrawingOffHere.value))
watch(() => canDraw.value && sharer.value?.identity, (identity, previous) => {
    if (identity !== previous) {
        isDrawing.value = false
        strokeId = null
    }
})
const pointersFor = (identity: string) => (active.value?.pointers ?? []).filter((pointer) => pointer.sharer === identity)

async function switchCamera() {
    if (isMini.value && !active.value?.cameraOn && !call.value?.is_direct) {
        await backToFullCall()
    }
    await toggleCamera()
}

const chooseBackground = (choice: CallBackgroundChoice) => run(() => changeCallBackground(choice))
const tileLabel = (tile: StageTile) => (tile.isScreen ? (tile.person.isLocal ? t("Your screen") : t(":name's screen", { name: tile.person.name })) : tile.person.isLocal ? t("You") : tile.person.name)
const SHORT_NAME_LENGTH = 18
const shortNameOf = (name: string) => {
    const words = name.trim().split(/\s+/)
    if (name.length <= SHORT_NAME_LENGTH || words.length <= 2) {
        return name
    }
    return [...words.slice(0, 2), ...words.slice(2).map((word) => `${word[0]}.`)].join(" ")
}
const firstNameOf = (name: string) => name.trim().split(/\s+/)[0] || name
const shortTileLabel = (tile: StageTile) => (tile.isScreen ? (tile.person.isLocal ? t("Your screen") : t(":name's screen", { name: firstNameOf(tile.person.name) })) : tile.person.isLocal ? t("You") : firstNameOf(tile.person.name))
const qualityLabel = computed(() => ({ excellent: t("Excellent connection"), good: t("Good connection"), weak: t("Weak connection"), lost: t("Connection lost"), unknown: active.value?.isConnecting ? t("Connecting…") : t("Connection") })[active.value?.quality ?? "unknown"])
const hasMicrophone = computed(() => mediaDevices.hasMicrophone || !!active.value?.microphoneOn)
const hasCamera = computed(() => mediaDevices.hasCamera || !!active.value?.cameraOn)
const isCameraUnavailable = computed(() => !hasCamera.value || active.value?.dataUse === "audio")
const isMicrophoneHeld = computed(() => !!active.value && isMicrophoneBlocked() && !active.value.microphoneOn)
const microphoneTitle = computed(() => (isMicrophoneHeld.value ? t("The host muted you.") : !hasMicrophone.value ? t("No microphone found") : active.value?.microphoneOn ? t("Mute") : t("Unmute")))
const cameraTitle = computed(() => (!hasCamera.value ? t("No camera found") : active.value?.dataUse === "audio" ? t("Camera is off while Data use is set to audio only") : t("Camera")))
const isFocusMenuOpen = ref(false)
const focusButton = ref<HTMLElement | null>(null)
const isConnectionOpen = ref(false)
const connectionButton = ref<HTMLElement | null>(null)

function focusOn(tile: StageTile) {
    if (!active.value) {
        return
    }
    active.value.focusKey = tile.key
    active.value.layout = "focus"
    isFocusMenuOpen.value = false
}

const pingNow = computed(() => active.value?.connection.lastPing ?? active.value?.connection.averagePing ?? null)

const pingChart = computed(() => {
    const pings = active.value?.connection.pings.slice(-60) ?? []
    const top = Math.max(100, ...pings.map((ping) => ping.ms))
    const points = pings.map((ping, index) => `${pings.length > 1 ? (index / (pings.length - 1)) * 260 : 0},${70 - (ping.ms / top) * 66}`).join(" ")
    const timeOf = (at: number | undefined) => (at ? new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" }).format(at) : "")
    return { points, top, from: timeOf(pings[0]?.at), to: timeOf(pings[pings.length - 1]?.at) }
})

const devices = ref<MediaDeviceInfo[]>([])
const deviceOptions = (kind: MediaDeviceKind) => [
    { value: "", label: t("Same as Windows") },
    ...devices.value
        .filter((device) => device.kind === kind && device.deviceId && device.deviceId !== "default" && device.deviceId !== "communications")
        .map((device, index) => ({ value: device.deviceId, label: device.label || (kind === "audioinput" ? t("Microphone :number", { number: index + 1 }) : t("Speaker :number", { number: index + 1 })) })),
]
const microphoneOptions = computed(() => deviceOptions("audioinput"))
const openSubmenu = ref<string | null>(null)
const callMenu = ref<HTMLElement | null>(null)
const flyLeft = ref(false)
const FLYOUT_WIDTH = 300

watch(isMoreOpen, async (isOpen) => {
    openSubmenu.value = null
    if (isOpen) {
        await nextTick()
        const box = callMenu.value?.getBoundingClientRect()
        flyLeft.value = !!box && box.right + FLYOUT_WIDTH > window.innerWidth && box.left - FLYOUT_WIDTH > 0
    }
})

const labelOf = (options: { value: string, label: string }[], value: string) => options.find((option) => option.value === value)?.label ?? options[0]?.label ?? ""

interface SettingGroup {
    key: string
    icon: typeof faMicrophone
    title: string
    current: string
    options: { value: string, label: string, isChosen: boolean, choose: () => void }[]
}

const settingGroups = computed<SettingGroup[]>(() => {
    const current = active.value
    if (!current) {
        return []
    }
    const pick = (action: () => unknown) => () => {
        action()
        isMoreOpen.value = false
    }
    const dataUses = [
        { value: "auto", label: t("Auto") },
        { value: "low", label: t("Low data") },
        { value: "audio", label: t("Audio only") },
    ] as const
    const noiseControls = [
        { key: "noiseSuppression", label: t("Noise suppression") },
        { key: "echoCancellation", label: t("Echo cancellation") },
        { key: "autoGainControl", label: t("Automatic volume") },
    ] as const
    return [
        {
            key: "microphone",
            icon: faMicrophone,
            title: t("Microphone"),
            current: labelOf(microphoneOptions.value, devicePreferences.microphoneId),
            options: microphoneOptions.value.map((option) => ({ value: option.value, label: option.label, isChosen: option.value === devicePreferences.microphoneId, choose: pick(() => (devicePreferences.microphoneId = option.value)) })),
        },
        {
            key: "speaker",
            icon: faVolume,
            title: t("Speaker"),
            current: labelOf(speakerOptions.value, devicePreferences.speakerId),
            options: speakerOptions.value.map((option) => ({ value: option.value, label: option.label, isChosen: option.value === devicePreferences.speakerId, choose: pick(() => (devicePreferences.speakerId = option.value)) })),
        },
        {
            key: "noise",
            icon: faWaveform,
            title: t("Noise control"),
            current: noiseControls.filter((control) => devicePreferences[control.key]).map((control) => control.label).join(", ") || t("Off"),
            options: noiseControls.map((control) => ({ value: control.key, label: control.label, isChosen: devicePreferences[control.key], choose: () => { devicePreferences[control.key] = !devicePreferences[control.key] } })),
        },
        {
            key: "data",
            icon: faDesktop,
            title: t("Data use"),
            current: dataUses.find((option) => option.value === current.dataUse)?.label ?? "",
            options: dataUses.map((option) => ({ value: option.value, label: option.label, isChosen: option.value === current.dataUse, choose: pick(() => setDataUse(option.value)) })),
        },
        { key: "background", icon: faUser, title: t("Background"), current: "", options: [] },
    ]
})
const speakerOptions = computed(() => deviceOptions("audiooutput"))

async function openSettings() {
    isMoreOpen.value = true
    devices.value = (await navigator.mediaDevices?.enumerateDevices().catch(() => [])) ?? []
}

const markNames = (identity: string) => (active.value?.marks ?? [])
    .filter((mark) => mark.sharer === identity && mark.points.length >= 2)
    .map((mark) => ({ key: mark.key, name: mark.name, colour: mark.colour, left: `${mark.points[mark.points.length - 2] * 100}%`, top: `${mark.points[mark.points.length - 1] * 100}%`, opacity: markOpacity(mark, now.value) }))
const inviteMatches = computed(() => {
    const text = inviteQuery.value.trim().toLowerCase()
    const present = new Set(call.value?.present_user_ids ?? [])
    return text ? verba.coworkers.filter((coworker) => !present.has(coworker.id) && [coworker.name, personName(coworker.id, coworker.name)].some((name) => name.toLowerCase().includes(text))).slice(0, 6) : []
})

const waitingInvites = computed(() => {
    const present = new Set(call.value?.present_user_ids ?? [])
    const inCall = new Set((active.value?.people ?? []).map((person) => person.identity))
    return (call.value?.invites ?? []).filter((invite) => invite.state !== "declined" && !present.has(invite.user_id) && !inCall.has(String(invite.user_id)))
})

const guestOf = (identity: string) => call.value?.guests_in.find((guest) => `guest-${guest.ulid}` === identity) ?? null
const guestsConnecting = computed(() => (call.value?.guests_in ?? []).filter((guest) => !(active.value?.people ?? []).some((person) => person.identity === `guest-${guest.ulid}`)))
const isGuest = (person: { identity: string }) => person.identity.startsWith("guest-")
const removeGuest = (guestUlid: string) => run(() => updateCall(decideGuest(call.value!.ulid, guestUlid, "remove")))

const isHost = computed(() => amHostOf(call.value))
const isHostPerson = (person: { identity: string }) => {
    const hostId = hostIdOf(call.value)
    return hostId !== null && person.identity === String(hostId)
}
const isShareBlocked = computed(() => !!active.value && isScreenShareBlocked())
const shareTitle = computed(() => (active.value?.screenOn ? t("Sharing: change or stop") : isShareBlocked.value ? t("The host stopped your screen share.") : t("Share screen")))
const isShareBlockedFor = (person: { identity: string }) => !!call.value?.screen_share_blocked_identities?.includes(person.identity)
const hostMenu = ref<{ identity: string, anchor: HTMLElement | null, point: { x: number, y: number } | null } | null>(null)
const hostMenuPerson = computed(() => (active.value?.people ?? []).find((person) => person.identity === hostMenu.value?.identity) ?? null)
const removing = ref<CallPerson | null>(null)

watch(isHost, (isNowHost) => {
    if (!isNowHost) {
        hostMenu.value = null
        removing.value = null
    }
})

const canHostAct = (person: CallPerson) => isHost.value && !person.isLocal && (!!userIdOf(person) || !!guestOf(person.identity))
const isHostMuted = (person: { identity: string }) => isMicrophoneBlockedFor(call.value, person.identity)
const othersInCall = computed(() => (active.value?.people ?? []).filter((person) => !person.isLocal && !isHostPerson(person)))
const isEveryoneElseHostMuted = computed(() => othersInCall.value.length > 0 && othersInCall.value.every(isHostMuted))
const muteAllLabel = computed(() => (isEveryoneElseHostMuted.value ? t("Let everyone speak") : t("Mute all")))

function muteAll() {
    const current = call.value
    if (current && isHost.value) {
        void run(() => updateCall(muteAllInCall(current.ulid, !isEveryoneElseHostMuted.value)))
    }
}

function openHostMenu(person: CallPerson, event: MouseEvent) {
    hostMenu.value = { identity: person.identity, anchor: event.currentTarget as HTMLElement, point: null }
}

function openHostMenuAt(person: CallPerson, event: MouseEvent) {
    if (!canHostAct(person)) {
        return
    }
    event.preventDefault()
    hostMenu.value = { identity: person.identity, anchor: null, point: { x: event.clientX, y: event.clientY } }
}

function actOnPerson(person: CallPerson, action: (ulid: string, person: CallPerson) => Promise<StaffCall>) {
    const current = call.value
    hostMenu.value = null
    if (current && isHost.value) {
        void run(() => updateCall(action(current.ulid, person)))
    }
}

const toggleHostMute = (person: CallPerson) => actOnPerson(person, (ulid, target) => muteInCall(ulid, target.identity, !isHostMuted(target)))

function askToRemove(person: CallPerson) {
    removing.value = person
    hostMenu.value = null
}

type HostMenuItem = { key: string, label: string, icon: typeof faMicrophone, isDanger?: boolean, choose: () => void }

function hostMenuItemsFor(person: CallPerson): HostMenuItem[] {
    const items: HostMenuItem[] = [
        isHostMuted(person)
            ? { key: "let-speak", label: t("Let speak"), icon: faMicrophone, choose: () => toggleHostMute(person) }
            : { key: "mute", label: t("Mute"), icon: faMicrophoneSlash, choose: () => toggleHostMute(person) },
    ]
    if (isShareBlockedFor(person)) {
        items.push({ key: "allow-share", label: t("Allow screen share"), icon: faDesktop, choose: () => actOnPerson(person, (ulid, target) => allowScreenShareInCall(ulid, target.identity, true)) })
    } else if (person.isSharing) {
        items.push({ key: "stop-share", label: t("Stop screen share"), icon: faBan, choose: () => actOnPerson(person, (ulid, target) => allowScreenShareInCall(ulid, target.identity, false)) })
    }
    const userId = userIdOf(person)
    if (userId) {
        items.push({ key: "make-host", label: t("Make host"), icon: faCrown, choose: () => actOnPerson(person, (ulid) => handOverHost(ulid, userId)) })
    }
    items.push({ key: "remove", label: t("Remove from meeting"), icon: faUserMinus, isDanger: true, choose: () => askToRemove(person) })
    return items
}

function confirmRemove() {
    const person = removing.value
    const current = call.value
    removing.value = null
    if (person && current) {
        void run(() => updateCall(removeFromCall(current.ulid, person.identity)))
    }
}

const userIdOf = (person: { identity: string }) => Number(person.identity) || null

function messagePerson(userId: number | null) {
    if (userId) {
        void emitTo("main", "call:message", { userId }).catch(() => undefined)
    }
}

async function run(action: () => Promise<unknown>, done?: string) {
    problem.value = null
    try {
        await action()
        if (done) {
            notice.value = done
            setTimeout(() => (notice.value = null), 3000)
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const updateCall = (promise: Promise<typeof call.value>) => promise.then((updated) => {
    if (calls.active && updated) {
        calls.active.call = updated
    }
})

function toggleRecording() {
    const current = call.value
    if (current?.recording_by) {
        void run(() => updateCall(stopRecording(current.ulid)))
    } else {
        isRecordOpen.value = !isRecordOpen.value
    }
}

function beginRecording() {
    const current = call.value
    isRecordOpen.value = false
    if (current) {
        void run(() => updateCall(startRecording(current.ulid, keepAudioMonths.value)))
    }
}

async function endLink() {
    isEndingLink.value = false
    await run(() => endMeetingLink())
}

async function copyLink() {
    const current = call.value
    if (current) {
        await run(async () => navigator.clipboard.writeText(await meetingLinkOf(current)), t("Link copied."))
    }
}

const chatInput = ref<HTMLInputElement | null>(null)
const mentionQuery = ref<string | null>(null)
const mentionIndex = ref(0)

const peopleInCall = computed(() => (active.value?.people ?? []).filter((person) => !person.isLocal))
const myCallName = computed(() => (active.value?.people ?? []).find((person) => person.isLocal)?.name ?? "")
const mentionChoices = computed(() => {
    const query = mentionQuery.value
    if (query === null) {
        return []
    }
    const text = query.toLowerCase()
    return peopleInCall.value.filter((person) => person.name.toLowerCase().includes(text)).slice(0, 6)
})

function readMentionQuery() {
    const input = chatInput.value
    const before = input ? chatDraft.value.slice(0, input.selectionStart ?? chatDraft.value.length) : chatDraft.value
    const match = /(?:^|\s)@([^\s@]{0,30})$/.exec(before)
    mentionQuery.value = match ? match[1] : null
    mentionIndex.value = 0
}

function pickMention(name: string) {
    const input = chatInput.value
    const caret = input?.selectionStart ?? chatDraft.value.length
    const before = chatDraft.value.slice(0, caret).replace(/@[^\s@]{0,30}$/, `@${name} `)
    chatDraft.value = before + chatDraft.value.slice(caret)
    mentionQuery.value = null
    void nextTick(() => {
        input?.focus()
        input?.setSelectionRange(before.length, before.length)
    })
}

function onChatKeydown(event: KeyboardEvent) {
    const choices = mentionChoices.value
    if (!choices.length) {
        return
    }
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
        event.preventDefault()
        mentionIndex.value = (mentionIndex.value + (event.key === "ArrowDown" ? 1 : choices.length - 1)) % choices.length
    } else if (event.key === "Enter" || event.key === "Tab") {
        event.preventDefault()
        pickMention(choices[mentionIndex.value]?.name ?? choices[0].name)
    } else if (event.key === "Escape") {
        event.preventDefault()
        event.stopPropagation()
        mentionQuery.value = null
    }
}

const escapeForPattern = (text: string) => text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")

function chatParts(text: string): { text: string, mention: "me" | "other" | null }[] {
    const names = [...new Set([...peopleInCall.value.map((person) => person.name), myCallName.value].filter((name) => name))].sort((first, second) => second.length - first.length)
    if (!names.length || !text.includes("@")) {
        return [{ text, mention: null }]
    }
    const pattern = new RegExp(`@(${names.map(escapeForPattern).join("|")})(?![\\p{L}\\p{N}])`, "giu")
    const parts: { text: string, mention: "me" | "other" | null }[] = []
    let last = 0
    for (const match of text.matchAll(pattern)) {
        const at = match.index ?? 0
        if (at > last) {
            parts.push({ text: text.slice(last, at), mention: null })
        }
        parts.push({ text: match[0], mention: match[1].toLowerCase() === myCallName.value.toLowerCase() ? "me" : "other" })
        last = at + match[0].length
    }
    if (last < text.length) {
        parts.push({ text: text.slice(last), mention: null })
    }
    return parts
}

function sendChat() {
    const text = chatDraft.value
    chatDraft.value = ""
    mentionQuery.value = null
    void run(() => sendMeetingChat(text))
}

function openPanel(next: "chat" | "people") {
    panel.value = panel.value === next ? null : next
}

const isChatInView = computed(() => panel.value === "chat" && !isMini.value && !active.value?.isMinimised)
watch(() => isChatInView.value && active.value?.unreadChat, (hasSeenUnread) => {
    if (hasSeenUnread && active.value) {
        active.value.unreadChat = 0
    }
})

function relativePoint(event: PointerEvent): [number, number] {
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
    return [Number(((event.clientX - rect.left) / rect.width).toFixed(4)), Number(((event.clientY - rect.top) / rect.height).toFixed(4))]
}

function startStroke(event: PointerEvent) {
    if (!isDrawing.value || !sharer.value) {
        return
    }
    strokeId = beginMark(sharer.value.identity, relativePoint(event))
    ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
}

function moveStroke(event: PointerEvent) {
    if (!isDrawing.value || !sharer.value) {
        return
    }
    if (strokeId) {
        extendMark(strokeId, relativePoint(event))
    } else {
        pointAt(sharer.value.identity, relativePoint(event))
    }
}

function leaveStage() {
    if (isDrawing.value && !strokeId && sharer.value) {
        stopPointing(sharer.value.identity)
    }
}

function endStroke() {
    if (strokeId) {
        endMark(strokeId)
    }
    strokeId = null
}

const now = ref(Date.now())
let fadeTimer: ReturnType<typeof setInterval> | undefined

onMounted(() => {
    void readMediaDevices()
    if (isOwnWindow) {
        listenForRestore()
    }
    fadeTimer = setInterval(() => {
        if (active.value?.marks.length || active.value?.pointers.length) {
            now.value = Date.now()
            dropFadedMarks(now.value)
        }
    }, 80)
})

onBeforeUnmount(() => {
    clearInterval(fadeTimer)
    clearTimeout(leftAloneTimer)
})

const marksFor = (identity: string) => (active.value?.marks ?? []).filter((mark) => mark.sharer === identity)

const chatLines = ref<HTMLElement | null>(null)
const chatTime = (at: number) => new Intl.DateTimeFormat(localeTag(), { hour: "2-digit", minute: "2-digit" }).format(at)
const startsGroup = (index: number) => {
    const lines = active.value?.chat ?? []
    const previous = lines[index - 1]
    return !previous || previous.identity !== lines[index].identity || lines[index].at - previous.at > 5 * 60 * 1000
}

watch(() => active.value?.chat.length, async () => {
    await nextTick()
    chatLines.value?.scrollTo({ top: chatLines.value.scrollHeight, behavior: "smooth" })
})
const polyline = (points: number[]) => points.reduce<string[]>((parts, value, index) => (index % 2 ? parts : [...parts, `${value * 100},${points[index + 1] * 100}`]), []).join(" ")
</script>

<template>
    <div v-if="calls.incoming && !active && !ringWindow.isOpen" class="incoming" role="alertdialog" :aria-label="t('Incoming call')">
        <strong>{{ t(":name is calling you", { name: calls.incoming.started_by_name }) }}</strong>
        <span class="muted">{{ calls.incoming.kind === "video" ? t("Video call") : t("Voice call") }}{{ calls.incoming.conversation_name && !calls.incoming.is_direct ? ` · ${calls.incoming.conversation_name}` : "" }}</span>
        <div class="incoming-actions">
            <button type="button" class="accept" @click="run(() => answerIncoming(false))"><Icon :icon="faPhone" /> {{ t("Accept") }}</button>
            <button type="button" class="secondary" @click="run(() => answerIncoming(true))"><Icon :icon="faVideo" /> {{ t("Answer with camera on") }}</button>
            <button type="button" class="decline" @click="declineIncoming()"><Icon :icon="faPhoneSlash" /> {{ t("Decline") }}</button>
        </div>
        <p v-if="problem" class="problem">{{ problem }}</p>
    </div>

    <button v-if="active && active.isMinimised" type="button" class="pill" @click="active.isMinimised = false">
        <span class="live-dot" /> {{ t(":title · :count in the call · Back to the call", { title, count: active.people.length }) }}
    </button>

    <section v-if="active && isMini" class="mini" :class="{ mac: isMac }" :aria-label="t('Call')" @dblclick="backToFullCall">
        <CallTile v-if="stageTile" :key="stageTile.key" :person="stageTile.person" :is-host="isHostPerson(stageTile.person)" :is-host-muted="isHostMuted(stageTile.person)" :show-screen="stageTile.isScreen" :is-ringing="stageTile.isRinging" is-large class="mini-stage">
            <template v-if="stageTile.isScreen">
                <svg class="marks" viewBox="0 0 100 100" preserveAspectRatio="none">
                    <polyline v-for="mark in marksFor(stageTile.person.identity)" :key="mark.key" :points="polyline(mark.points)" :style="{ stroke: mark.colour, opacity: markOpacity(mark, now) }" />
                </svg>
            </template>
        </CallTile>
        <div class="mini-top" data-tauri-drag-region>
            <span data-tauri-drag-region>{{ stageTile ? tileLabel(stageTile) : title }}</span>
            <span v-if="stageTile?.isScreen" class="mini-live">{{ t("LIVE") }}</span>
        </div>
        <div class="mini-controls">
            <button type="button" :class="{ off: !active.microphoneOn }" :aria-label="microphoneTitle" :title="microphoneTitle" :disabled="!hasMicrophone || isMicrophoneHeld" @click="run(() => toggleMicrophone())"><Icon :icon="active.microphoneOn ? faMicrophone : isMicrophoneHeld ? faMicrophoneLock : faMicrophoneSlash" /></button>
            <button type="button" :class="{ off: !active.cameraOn }" :aria-label="cameraTitle" :title="cameraTitle" :disabled="isCameraUnavailable" @click="run(() => switchCamera())"><Icon :icon="active.cameraOn ? faVideo : faVideoSlash" /></button>
            <button type="button" class="mini-back" :aria-label="t('Back to the call')" :title="t('Back to the call')" @click="backToFullCall"><Icon :icon="faExpandAlt" /></button>
            <button type="button" class="mini-hang-up" :aria-label="t('Hang up')" :title="t('Hang up')" @click="hangUp()"><Icon :icon="faPhoneSlash" /></button>
        </div>
    </section>

    <section v-if="active && !active.isMinimised && !isMini" class="call" :class="{ own: isOwnWindow, mac: isMac && isOwnWindow }" :aria-label="t('Call')">
        <header :data-tauri-drag-region="isOwnWindow ? '' : undefined">
            <strong class="call-title" :title="title">{{ headerTitle }}</strong>
            <span class="spacer" />
            <button v-if="stageTile && active.layout === 'focus'" ref="focusButton" type="button" class="head-button focus-picker" :aria-expanded="isFocusMenuOpen" @click="isFocusMenuOpen = true"><Icon :icon="stageTile.isScreen ? faDesktop : faUser" /> <strong class="focus-name" :title="t('Focused on :name', { name: tileLabel(stageTile) })">{{ shortTileLabel(stageTile) }}</strong> <Icon :icon="faChevronDown" /></button>
            <div class="layout-switch" role="group" :aria-label="t('Layout')">
                <button type="button" :class="{ on: active.layout === 'focus' }" :aria-pressed="active.layout === 'focus'" @click="active.layout = 'focus'"><Icon :icon="faExpandAlt" /> {{ t("Focus") }}</button>
                <button type="button" :class="{ on: active.layout === 'grid' }" :aria-pressed="active.layout === 'grid'" @click="active.layout = 'grid'"><Icon :icon="faThLarge" /> {{ t("Grid") }}</button>
            </div>
            <button type="button" class="head-button" :title="t('Copy meeting link')" @click="copyLink"><Icon :icon="faLink" /> {{ t("Copy") }}</button>
            <button v-if="call?.meeting_url && isHost" type="button" class="head-button" :title="call?.meeting_locked ? t('Locked: nobody new can ask to join. Colleagues can still join.') : t('Lock the meeting: guests who are waiting are turned away and nobody new can ask to join. Colleagues can still join.')" @click="run(() => updateCall(lockCall(call!.ulid, !call!.meeting_locked)))"><Icon :icon="call?.meeting_locked ? faLock : faUnlock" /> {{ call?.meeting_locked ? t("Locked") : t("Lock") }}</button>
            <div class="window-buttons" :class="{ flush: isOwnWindow }">
                <button v-if="isMac && isOwnWindow" type="button" class="head-button" :title="t('Keep the call in a small window on top while you work')" :aria-label="t('Minimise')" @click="minimise"><Icon :icon="faPictureInPicture" /></button>
                <button v-else type="button" class="window-button" :title="t('Keep the call in a small window on top while you work')" :aria-label="t('Minimise')" @click="minimise"><svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.5 5h9" /></svg></button>
                <template v-if="isOwnWindow && !isMac">
                    <button type="button" class="window-button" :aria-label="t('Maximise')" :title="t('Maximise')" @click="appWindow.toggleMaximize()"><svg viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="0.5" width="9" height="9" rx="1.2" /></svg></button>
                    <button type="button" class="window-button close" :aria-label="t('Hang up')" :title="t('Hang up')" @click="hangUp()"><svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg></button>
                </template>
            </div>
        </header>

        <div v-if="call?.recording_by" class="recording" role="status">
            <Icon :icon="faCircle" />
            <span>{{ t("Recording, started by :name. Everyone in the call gets the transcript and a summary.", { name: call.recording_by }) }}</span>
            <button v-if="call.can_record" type="button" @click="toggleRecording">{{ t("Stop") }}</button>
        </div>

        <div v-if="call?.guests_waiting.length" class="guests">
            <div v-for="guest in call.guests_waiting" :key="guest.ulid" class="guest">
                <span><strong>{{ guest.name }}</strong> {{ t("(guest) wants to join") }}</span>
                <button type="button" class="accept small" @click="run(() => updateCall(decideGuest(call!.ulid, guest.ulid, 'admit')))">{{ t("Admit") }}</button>
                <button type="button" class="secondary small" @click="run(() => updateCall(decideGuest(call!.ulid, guest.ulid, 'deny')))">{{ t("Deny") }}</button>
            </div>
        </div>

        <div class="body">
            <div class="stage-area">
                <div v-if="active.isDropped" class="dropped" role="alert">
                    <p class="problem">{{ active.problem }}</p>
                    <div class="dropped-actions">
                        <button type="button" class="button" :class="{ primary: !active.isMoved }" @click="run(() => rejoinDroppedCall())">{{ t("Rejoin") }}</button>
                        <button type="button" class="button" :class="{ primary: active.isMoved }" @click="hangUp()">{{ active.isMoved ? t("Close") : t("Leave") }}</button>
                    </div>
                </div>
                <p v-else-if="active.problem" class="problem stage-problem">{{ active.problem }}</p>
                <button v-if="active.isSoundBlocked" type="button" class="sound-blocked" @click="allowCallSound"><Icon :icon="faVolume" /> {{ t("Click to hear the call") }}</button>
                <div v-if="isWaitingForReturn" class="calling" role="status">
                    <PersonAvatar :name="title" :url="avatarUrlOf(partnerId)" :colour-id="partnerId ?? 0" :size="96" :radius="999" />
                    <strong>{{ t("Waiting for :name to come back…", { name: title }) }}</strong>
                </div>
                <div v-if="isCalling" class="calling" role="status">
                    <span class="calling-avatar"><PersonAvatar :name="title" :url="avatarUrlOf(otherInvite?.user_id ?? calls.callingWho?.userId)" :colour-id="otherInvite?.user_id ?? calls.callingWho?.userId ?? 0" :size="96" :radius="999" /></span>
                    <strong>{{ t("Calling :name…", { name: title }) }}</strong>
                    <span class="muted">{{ ringingNames.length ? t("Ringing…") : t("Waiting for them to join…") }}</span>
                </div>
                <template v-if="active.layout === 'focus' && stageTile">
                    <CallTile :key="stageTile.key" :person="stageTile.person" :is-host="isHostPerson(stageTile.person)" :is-host-muted="isHostMuted(stageTile.person)" :can-host-act="canHostAct(stageTile.person)" @host-menu="openHostMenuAt(stageTile.person, $event)" @toggle-host-mute="toggleHostMute(stageTile.person)" :show-screen="stageTile.isScreen" :is-ringing="stageTile.isRinging" is-large class="stage">
                        <template v-if="stageTile.isScreen">
                            <svg class="marks" :class="{ drawing: isDrawing }" viewBox="0 0 100 100" preserveAspectRatio="none" @pointerdown="startStroke" @pointermove="moveStroke" @pointerup="endStroke" @pointerleave="leaveStage">
                                <polyline v-for="mark in marksFor(stageTile.person.identity)" :key="mark.key" :points="polyline(mark.points)" :style="{ stroke: mark.colour, opacity: markOpacity(mark, now) }" />
                            </svg>
                            <div class="mark-names" aria-hidden="true">
                                <template v-for="pointer in pointersFor(stageTile.person.identity)" :key="pointer.identity">
                                    <span class="pointer" :style="{ left: `${pointer.x * 100}%`, top: `${pointer.y * 100}%`, background: pointer.colour }" />
                                    <span class="pointer-name" :style="{ left: `${pointer.x * 100}%`, top: `${pointer.y * 100}%`, background: pointer.colour }">{{ pointer.name }}</span>
                                </template>
                            </div>
                            <div class="mark-names" aria-hidden="true">
                                <span v-for="label in markNames(stageTile.person.identity)" :key="label.key" class="mark-name" :style="{ left: label.left, top: label.top, background: label.colour, opacity: label.opacity }">{{ label.name }}</span>
                            </div>
                            <div class="draw-tools" @click.stop>
                                <button type="button" :class="{ on: isDrawing }" :aria-pressed="isDrawing" :disabled="!canDraw" :title="!canDraw ? t(':name switched drawing off', { name: stageTile.person.name }) : isDrawing ? t('Stop drawing') : t('Draw and point on the shared screen. Everyone in the call sees it.')" :aria-label="t('Draw and point')" @click="isDrawing = !isDrawing"><Icon :icon="faPencilPaintbrush" /></button>
                                <button type="button" :title="t('Clear my drawings')" :aria-label="t('Clear my drawings')" @click="clearMarks(stageTile.person.identity)"><Icon :icon="faEraser" /></button>
                                <button v-if="stageTile.person.isLocal" type="button" :class="{ off: isDrawingOffHere }" :aria-pressed="isDrawingOffHere" :title="isDrawingOffHere ? t('Others cannot draw on your screen. Click to let them.') : t('Stop others drawing on your screen')" :aria-label="t('Drawing off for others')" @click="setOthersMayDraw(isDrawingOffHere)"><Icon :icon="faBan" /></button>
                            </div>
                        </template>
                    </CallTile>
                    <div v-if="stripTiles.length" class="strip">
                        <CallTile v-for="tile in stripTiles" :key="tile.key" :person="tile.person" :is-host="isHostPerson(tile.person)" :is-host-muted="isHostMuted(tile.person)" :can-host-act="canHostAct(tile.person)" @host-menu="openHostMenuAt(tile.person, $event)" @toggle-host-mute="toggleHostMute(tile.person)" :show-screen="tile.isScreen" :is-ringing="tile.isRinging" class="strip-tile" :title="t('Show :name here', { name: tileLabel(tile) })" @click="focusOn(tile)" />
                    </div>
                </template>
                <div v-else class="grid" :style="{ gridTemplateColumns: `repeat(${Math.min(4, Math.ceil(Math.sqrt(tiles.length || 1)))}, minmax(0, 1fr))` }">
                    <CallTile v-for="tile in tiles" :key="tile.key" :person="tile.person" :is-host="isHostPerson(tile.person)" :is-host-muted="isHostMuted(tile.person)" :can-host-act="canHostAct(tile.person)" @host-menu="openHostMenuAt(tile.person, $event)" @toggle-host-mute="toggleHostMute(tile.person)" :show-screen="tile.isScreen" :is-ringing="tile.isRinging" class="grid-tile" :title="t('Show :name here', { name: tileLabel(tile) })" @click="focusOn(tile)" />
                </div>
            </div>

            <div v-if="panel" class="side-resizer" role="separator" aria-orientation="vertical" :aria-label="t('Resize the side panel')" :class="{ dragging: isResizingSide }" @pointerdown="startSideResize" @dblclick="sideWidth = SIDE_DEFAULT_WIDTH" />
            <aside v-if="panel" class="side" :style="{ width: `${sideWidth}px` }">
                <template v-if="panel === 'chat'">
                    <strong>{{ t("Meeting chat") }}</strong>
                    <p class="muted">{{ t("Not saved after the call.") }}</p>
                    <div ref="chatLines" class="chat-lines">
                        <p v-if="!active.chat.length" class="chat-empty">{{ t("Messages sent here are seen by everyone in the call.") }}</p>
                        <div v-for="(line, index) in active.chat" :key="line.id" class="chat-line" :class="{ mine: line.isMine, grouped: !startsGroup(index) }">
                            <span v-if="startsGroup(index)" class="chat-meta">
                                <strong :style="line.isMine ? undefined : { color: markColour(line.identity) }">{{ line.from }}</strong>
                                <time>{{ chatTime(line.at) }}</time>
                            </span>
                            <span class="chat-bubble"><template v-for="(part, partIndex) in chatParts(line.text)" :key="partIndex"><span v-if="part.mention" class="chat-mention" :class="{ me: part.mention === 'me' }">{{ part.text }}</span><template v-else>{{ part.text }}</template></template></span>
                        </div>
                    </div>
                    <form class="chat-form" @submit.prevent="sendChat">
                        <div v-if="mentionChoices.length" class="mention-list" role="listbox">
                            <button v-for="(person, index) in mentionChoices" :key="person.identity" type="button" role="option" :aria-selected="index === mentionIndex" :class="{ active: index === mentionIndex }" @mousedown.prevent="pickMention(person.name)">
                                <PersonAvatar :name="person.name" :url="avatarUrlOf(Number(person.identity) || null)" :colour-id="Number(person.identity) || 0" :size="22" :radius="999" />
                                <span>{{ person.name }}</span>
                            </button>
                        </div>
                        <input ref="chatInput" v-model="chatDraft" :placeholder="t('Message everyone')" :aria-label="t('Message everyone')" maxlength="1000" @input="readMentionQuery" @click="readMentionQuery" @keydown="onChatKeydown" @blur="mentionQuery = null">
                    </form>
                </template>
                <template v-else>
                    <div class="people-heading">
                        <h3 class="panel-heading">{{ t("People in the call · :count", { count: active.people.length }) }}</h3>
                        <button v-if="isHost && othersInCall.length" type="button" class="secondary small" :title="muteAllLabel" @click="muteAll"><Icon :icon="isEveryoneElseHostMuted ? faMicrophone : faMicrophoneSlash" /> {{ muteAllLabel }}</button>
                    </div>
                    <ul class="people-list">
                        <li v-for="person in active.people" :key="person.identity" class="person-row" @contextmenu="openHostMenuAt(person, $event)">
                            <PersonAvatar :name="person.name" :url="avatarUrlOf(userIdOf(person))" :colour-id="userIdOf(person) ?? 0" :size="30" :radius="15" />
                            <span class="person-name" :title="person.isLocal ? undefined : person.name">{{ person.isLocal ? t("You") : shortNameOf(person.name) }}<small v-if="isHostPerson(person)" class="host-label"><Icon :icon="faCrown" /> {{ t("Host") }}</small><small v-else-if="isGuest(person)">{{ t("Guest") }}</small></span>
                            <span v-if="isHostMuted(person)" class="person-muted by-host" :title="t('Muted by the host')" :aria-label="t('Muted by the host')"><Icon :icon="faMicrophoneLock" /></span>
                            <span v-else-if="person.isMuted" class="person-muted" :title="t('Muted')" :aria-label="t('Muted')"><Icon :icon="faMicrophoneSlash" /></span>
                            <button v-if="!person.isLocal && userIdOf(person)" type="button" class="person-action" :title="t('Message :name', { name: person.name })" :aria-label="t('Message :name', { name: person.name })" @click="messagePerson(userIdOf(person))"><Icon :icon="faCommentDots" /></button>
                            <button v-if="canHostAct(person)" type="button" class="person-action" :class="{ open: hostMenu?.identity === person.identity }" :title="t('More actions')" :aria-label="t('More actions')" aria-haspopup="menu" :aria-expanded="hostMenu?.identity === person.identity" @click="openHostMenu(person, $event)"><Icon :icon="faEllipsisH" /></button>
                        </li>
                        <li v-for="guest in guestsConnecting" :key="guest.ulid" class="person-row">
                            <PersonAvatar :name="guest.name" :colour-id="0" :size="30" :radius="15" class="waiting-avatar" />
                            <span class="person-name" :title="guest.name">{{ shortNameOf(guest.name) }}<small>{{ t("Guest, connecting…") }}</small></span>
                            <button v-if="isHost" type="button" class="secondary small" @click="removeGuest(guest.ulid)">{{ t("Remove") }}</button>
                        </li>
                    </ul>

                    <template v-if="waitingInvites.length">
                        <h3 class="panel-heading">{{ t("Invited") }}</h3>
                        <ul class="people-list">
                            <li v-for="invite in waitingInvites" :key="invite.user_id" class="person-row">
                                <PersonAvatar :name="personName(invite.user_id, invite.name)" :url="avatarUrlOf(invite.user_id)" :colour-id="invite.user_id" :size="30" :radius="15" class="waiting-avatar" />
                                <span class="person-name" :title="personName(invite.user_id, invite.name)">{{ shortNameOf(personName(invite.user_id, invite.name)) }}<small :class="{ ringing: invite.state === 'ringing' }">{{ invite.state === "ringing" ? t("Ringing…") : t("No answer") }}</small></span>
                                <button v-if="invite.state === 'missed'" type="button" class="secondary small" @click="run(() => updateCall(inviteToCall(call!.ulid, [invite.user_id])), t('Ringing :name.', { name: personName(invite.user_id, invite.name) }))"><Icon :icon="faPhone" /> {{ t("Ring again") }}</button>
                                <button type="button" class="person-action" :title="t('Message :name', { name: personName(invite.user_id, invite.name) })" :aria-label="t('Message :name', { name: personName(invite.user_id, invite.name) })" @click="messagePerson(invite.user_id)"><Icon :icon="faCommentDots" /></button>
                            </li>
                        </ul>
                    </template>

                    <h3 class="panel-heading">{{ t("Add people") }}</h3>
                    <input v-model="inviteQuery" class="find-person" :placeholder="t('Find someone')" :aria-label="t('Add people')">
                    <ul v-if="inviteMatches.length" class="people-list">
                        <li v-for="coworker in inviteMatches" :key="coworker.id" class="person-row">
                            <PersonAvatar :name="personName(coworker.id, coworker.name)" :url="avatarUrlOf(coworker.id)" :colour-id="coworker.id" :size="30" :radius="15" />
                            <span class="person-name" :title="personName(coworker.id, coworker.name)">{{ shortNameOf(personName(coworker.id, coworker.name)) }}</span>
                            <button type="button" class="secondary small" @click="run(() => updateCall(inviteToCall(call!.ulid, [coworker.id])), t('Ringing :name.', { name: personName(coworker.id, coworker.name) })); inviteQuery = ''"><Icon :icon="faPhone" /> {{ t("Ring") }}</button>
                        </li>
                    </ul>
                </template>
            </aside>
        </div>

        <p v-if="problem || notice || active.notice" class="status-line" :class="{ problem: !!problem }" role="status">{{ problem || notice || active.notice }}</p>

        <footer>
            <button ref="connectionButton" type="button" class="quality footer-quality" :class="[active.quality, { open: isConnectionOpen }]" :title="qualityLabel" :aria-label="qualityLabel" :aria-expanded="isConnectionOpen" @click="isConnectionOpen = !isConnectionOpen"><SignalBars :quality="active.quality" /><span class="ping-now">{{ pingNow === null ? "…" : t(":ms ms", { ms: pingNow }) }}</span></button>
            <button type="button" class="control" :class="{ off: !active.microphoneOn }" :title="microphoneTitle" :aria-label="microphoneTitle" :disabled="!hasMicrophone || isMicrophoneHeld" @click="run(() => toggleMicrophone())"><Icon :icon="active.microphoneOn ? faMicrophone : isMicrophoneHeld ? faMicrophoneLock : faMicrophoneSlash" /></button>
            <button type="button" class="control" :class="{ off: !active.cameraOn }" :title="cameraTitle" :aria-label="cameraTitle" :disabled="isCameraUnavailable" @click="run(() => switchCamera())"><Icon :icon="active.cameraOn ? faVideo : faVideoSlash" /></button>
            <button ref="shareButton" type="button" class="control" :class="{ on: active.screenOn }" :title="shareTitle" :aria-label="shareTitle" :disabled="isShareBlocked && !active.screenOn" :aria-haspopup="active.screenOn ? 'menu' : undefined" :aria-expanded="active.screenOn ? isShareMenuOpen : undefined" @click="active.screenOn ? (isShareMenuOpen = true) : run(() => toggleScreenShare())"><Icon :icon="faDesktop" /></button>
            <button v-if="call?.can_record" ref="recordButton" type="button" class="control" :class="{ recording: !!call?.recording_by }" :title="call?.recording_by ? t('Stop recording') : t('Record')" :aria-label="call?.recording_by ? t('Stop recording') : t('Record')" @click="toggleRecording"><Icon :icon="faCircle" /></button>
            <button type="button" class="control" :class="{ on: panel === 'people' }" :title="t('People')" :aria-label="t('People')" @click="openPanel('people')"><Icon :icon="faUserPlus" /></button>
            <button v-if="!call?.is_direct" type="button" class="control" :class="{ on: panel === 'chat' }" :title="t('Chat')" :aria-label="active.unreadChat ? t('Chat, :count unread', { count: active.unreadChat }) : t('Chat')" @click="openPanel('chat')"><span class="control-icon"><Icon :icon="faCommentAlt" /><span v-if="active.unreadChat" class="control-badge">{{ active.unreadChat > 99 ? "99+" : active.unreadChat }}</span></span></button>
            <button ref="moreButton" type="button" class="control" :class="{ on: isMoreOpen }" :title="t('Settings')" :aria-label="t('Settings')" @click="openSettings"><Icon :icon="faEllipsisH" /></button>
            <button type="button" class="hang-up" :title="t('Hang up')" :aria-label="t('Hang up')" @click="hangUp()"><Icon :icon="faPhoneSlash" /></button>
        </footer>

        <FloatingLayer v-if="isMoreOpen" :anchor="moreButton" @close="isMoreOpen = false">
            <div ref="callMenu" class="menu call-menu" :class="{ 'fly-left': flyLeft }">
                <div v-for="group in settingGroups" :key="group.key" class="submenu-host" @mouseenter="openSubmenu = group.key" @mouseleave="openSubmenu = null">
                    <button type="button" class="has-submenu" :class="{ open: openSubmenu === group.key }" aria-haspopup="menu" :aria-expanded="openSubmenu === group.key" @click="openSubmenu = openSubmenu === group.key ? null : group.key">
                        <Icon :icon="group.icon" />
                        <span class="setting-text"><span>{{ group.title }}</span><small>{{ group.current }}</small></span>
                        <Icon :icon="faChevronRight" class="chevron" />
                    </button>
                    <div v-if="openSubmenu === group.key && group.key === 'background'" class="menu submenu background-menu">
                        <BackgroundPicker @choose="chooseBackground" />
                    </div>
                    <div v-else-if="openSubmenu === group.key" class="menu submenu" role="menu">
                        <button v-for="option in group.options" :key="option.value" type="button" :role="group.key === 'noise' ? 'menuitemcheckbox' : 'menuitemradio'" :aria-checked="option.isChosen" class="choice" :class="{ chosen: option.isChosen }" @click="option.choose()">
                            <span>{{ option.label }}</span>
                            <Icon v-if="option.isChosen" :icon="faCheck" class="tick" />
                        </button>
                        <template v-if="group.key === 'speaker'">
                            <hr>
                            <button type="button" @click="playSpeakerTest()"><Icon :icon="faPlay" /> {{ t("Play test sound") }}</button>
                        </template>
                    </div>
                </div>
                <hr>
                <button v-if="isHost && othersInCall.length" type="button" @click="isMoreOpen = false; muteAll()"><Icon :icon="isEveryoneElseHostMuted ? faMicrophone : faMicrophoneSlash" /> {{ muteAllLabel }}</button>
                <button v-if="call && mayEndLinkOf(call)" type="button" class="danger" @click="isMoreOpen = false; isEndingLink = true"><Icon :icon="faTimes" /> {{ t("End meeting link") }}</button>
                <p class="menu-hint">{{ t("Changes apply to this call straight away.") }}</p>
            </div>
        </FloatingLayer>

        <FloatingLayer v-if="isShareMenuOpen && active.screenOn" :anchor="shareButton" @close="isShareMenuOpen = false">
            <div class="menu" role="menu">
                <button type="button" role="menuitem" @click="isShareMenuOpen = false; run(() => shareSomethingElse())"><Icon :icon="faDesktop" /> {{ t("Share something else") }}</button>
                <button type="button" role="menuitem" class="danger" @click="isShareMenuOpen = false; run(() => stopScreenShare())"><Icon :icon="faTimes" /> {{ t("Stop sharing") }}</button>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="hostMenu && hostMenuPerson && isHost" :key="hostMenu.point ? `${hostMenu.identity}:${hostMenu.point.x}:${hostMenu.point.y}` : hostMenu.identity" :anchor="hostMenu.anchor" :point="hostMenu.point" @close="hostMenu = null">
            <div class="menu" role="menu" :aria-label="hostMenuPerson.name">
                <button v-for="item in hostMenuItemsFor(hostMenuPerson)" :key="item.key" type="button" role="menuitem" :class="{ danger: item.isDanger }" @click="item.choose()"><Icon :icon="item.icon" /> {{ item.label }}</button>
            </div>
        </FloatingLayer>
        <div v-if="removing && isHost" class="call-dialog-backdrop" @click.self="removing = null" @keydown.esc="removing = null">
            <section class="dialog" role="alertdialog" :aria-label="t('Remove :name from the meeting?', { name: removing.name })">
                <h2>{{ t("Remove :name from the meeting?", { name: removing.name }) }}</h2>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="removing = null">{{ t("Cancel") }}</button>
                    <button type="button" class="button danger" @click="confirmRemove">{{ t("Remove") }}</button>
                </div>
            </section>
        </div>
        <ScreenPicker v-if="active.isPickingScreen" @close="active.isPickingScreen = false" />
        <CameraCheck v-if="active.isCheckingCamera" @close="calls.active && (calls.active.isCheckingCamera = false)" />
        <FloatingLayer v-if="isRecordOpen && !call?.recording_by" :anchor="recordButton" @close="isRecordOpen = false">
            <form class="menu record-card" @submit.prevent="beginRecording">
                <p>{{ t("Everyone in the call sees that it is being recorded. The transcript and summary go to the people in the call.") }}</p>
                <select v-model="keepAudioMonths" :aria-label="t('How long to keep the audio')">
                    <option v-for="choice in KEEP_AUDIO_CHOICES" :key="choice.months" :value="choice.months">{{ t(choice.label) }}</option>
                </select>
                <button type="submit" class="start-recording"><Icon :icon="faCircle" /> {{ t("Start recording") }}</button>
            </form>
        </FloatingLayer>
        <div v-if="isEndingLink" class="call-dialog-backdrop" @click.self="isEndingLink = false" @keydown.esc="isEndingLink = false">
            <section class="dialog" role="alertdialog" :aria-label="t('End the meeting link?')">
                <h2>{{ t("End the meeting link?") }}</h2>
                <p>{{ t("The link stops working for everyone and this call ends.") }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="isEndingLink = false">{{ t("Cancel") }}</button>
                    <button type="button" class="button danger" @click="endLink">{{ t("End meeting link") }}</button>
                </div>
            </section>
        </div>

        <FloatingLayer v-if="isFocusMenuOpen" :anchor="focusButton" @close="isFocusMenuOpen = false">
            <div class="menu call-menu">
                <p class="menu-label">{{ t("Show on the big screen") }}</p>
                <button v-for="tile in tiles.filter((item) => !item.isRinging)" :key="tile.key" type="button" :class="{ current: tile === stageTile }" :aria-current="tile === stageTile ? 'true' : undefined" @click="focusOn(tile)">
                    <Icon :icon="tile.isScreen ? faDesktop : faUser" /> <span class="focus-label">{{ tileLabel(tile) }}</span> <span v-if="tile.isScreen" class="live">{{ t("LIVE") }}</span><span v-else-if="tile.person.isSpeaking" class="talking">{{ t("Talking") }}</span><Icon v-if="tile === stageTile" :icon="faCheck" class="current-tick" />
                </button>
            </div>
        </FloatingLayer>

        <FloatingLayer v-if="isConnectionOpen" :anchor="connectionButton" @close="isConnectionOpen = false">
            <div class="menu connection-card">
                <strong>{{ t("Connection") }}</strong>
                <div class="ping-chart">
                    <svg viewBox="0 0 260 70" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0 37H260" class="ping-mid" />
                        <polyline v-if="pingChart.points" :points="pingChart.points" />
                    </svg>
                    <span class="ping-top">{{ t(":ms ms", { ms: pingChart.top }) }}</span>
                    <span class="ping-zero">0</span>
                    <span class="ping-times"><span>{{ pingChart.from }}</span><span>{{ pingChart.to }}</span></span>
                </div>
                <dl class="connection-numbers">
                    <dt>{{ t("Call server") }}</dt><dd>{{ active.connection.server }}</dd>
                    <dt>{{ t("Average ping") }}</dt><dd>{{ active.connection.averagePing === null ? "…" : t(":ms ms", { ms: active.connection.averagePing }) }}</dd>
                    <dt>{{ t("Last ping") }}</dt><dd>{{ active.connection.lastPing === null ? "…" : t(":ms ms", { ms: active.connection.lastPing }) }}</dd>
                    <dt>{{ t("Packet loss") }}</dt><dd>{{ active.connection.packetLoss === null ? "…" : `${active.connection.packetLoss.toFixed(1)}%` }}</dd>
                    <dt>{{ t("Jitter") }}</dt><dd>{{ active.connection.jitter === null ? "…" : t(":ms ms", { ms: active.connection.jitter }) }}</dd>
                </dl>
                <p class="menu-hint">{{ t("Voices can arrive late from 250 ms ping, and sound robotic above 10% packet loss. If that lasts, leave the call and join again.") }}</p>
            </div>
        </FloatingLayer>
    </section>
</template>

<style scoped>
.incoming {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 80;
    width: 360px;
    background: var(--call-panel);
    color: var(--call-text);
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 16px 40px rgba(0, 0, 0, 0.35);
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.incoming-actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
}

.incoming-actions button,
.small {
    border: 0;
    border-radius: 8px;
    padding: 8px 6px;
    font-size: 12px;
    color: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
}

.small {
    flex-direction: row;
    padding: 5px 10px;
}

.accept {
    background: #007a5a;
}

.secondary {
    background: #3a3a3a;
}

.decline {
    background: #e01e5a;
}

.muted {
    color: #b9b6c4;
    font-size: 13px;
    margin: 0;
}

.pill {
    position: fixed;
    left: 50%;
    top: 44px;
    transform: translateX(-50%);
    z-index: 80;
    border: 0;
    border-radius: 999px;
    background: var(--call-bg);
    color: var(--call-text);
    padding: 8px 16px;
    font-size: 13px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.3);
    display: flex;
    gap: 8px;
    align-items: center;
}

.live-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #14c2a3;
}

.call.own {
    inset: 0;
}

.call.own header {
    padding-right: 0;
}

.window-buttons {
    display: flex;
    align-self: stretch;
    gap: 0;
}

.window-buttons.flush .window-button:last-child {
    border-top-right-radius: 8px;
}

.window-button {
    width: 46px;
    height: 100%;
    border: 0;
    background: transparent;
    color: var(--call-muted);
    display: grid;
    place-items: center;
    cursor: pointer;
}

.window-button svg {
    width: 10px;
    height: 10px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1;
}

.window-button:hover {
    background: var(--call-line);
    color: var(--call-text);
}

.window-button.close:hover {
    background: #c42b1c;
    color: #ffffff;
}

.calling {
    position: absolute;
    inset: 0;
    z-index: 3;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    background: var(--call-bg);
    text-align: center;
}

.calling strong {
    font-size: 20px;
}

.calling-avatar {
    border-radius: 50%;
    animation: ringing 1.6s ease-out infinite;
}

@keyframes ringing {
    0% { box-shadow: 0 0 0 0 rgba(124, 92, 255, 0.5); }
    100% { box-shadow: 0 0 0 28px rgba(124, 92, 255, 0); }
}

.calling .hang-up {
    margin: 12px 0 0;
}

.call {
    position: fixed;
    inset: 36px 0 0 0;
    z-index: 75;
    background: var(--call-bg);
    color: var(--call-text);
    display: flex;
    flex-direction: column;
}

header {
    height: 52px;
    flex: none;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 16px;
    border-bottom: 1px solid var(--call-line);
    min-width: 0;
    overflow: hidden;
}

header > * {
    flex: none;
    white-space: nowrap;
}

header > .call-title {
    flex: 0 1 auto;
    min-width: 40px;
    overflow: hidden;
    text-overflow: ellipsis;
}

header > .spacer {
    flex: 1 1 0;
    min-width: 0;
}

header > .focus-picker {
    flex: 0 1 auto;
    min-width: 120px;
    max-width: 320px;
    overflow: hidden;
}

.focus-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
}

.recording {
    display: flex;
    flex: none;
    gap: 8px;
    align-items: center;
    padding: 6px 16px;
    background: #c4183f;
    color: #ffffff;
    font-size: 12px;
}

.recording button {
    margin-left: auto;
    border: 0;
    background: transparent;
    color: inherit;
    font-weight: 700;
    text-decoration: underline;
}

.record-card {
    width: 300px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    font-size: 13px;
}

.record-card p {
    margin: 0;
}

.record-card select {
    padding: 8px 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface);
    color: inherit;
}

.record-card .start-recording {
    justify-content: center;
    background: #c4183f;
    color: #ffffff;
    font-weight: 700;
}

.background-menu {
    width: 280px;
    padding: 12px;
}

.call-dialog-backdrop {
    position: fixed;
    inset: 0;
    z-index: 95;
    display: grid;
    place-items: center;
    background: rgba(8, 6, 12, 0.6);
}

.call-dialog-backdrop p {
    margin: 0;
}

.pointer,
.pointer-name {
    position: absolute;
    pointer-events: none;
}

.pointer {
    width: 12px;
    height: 12px;
    border: 2px solid #ffffff;
    border-radius: 50%;
    transform: translate(-50%, -50%);
}

.pointer-name {
    padding: 1px 6px;
    border-radius: 999px;
    color: #ffffff;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    transform: translate(10px, 2px);
}

.mini {
    position: fixed;
    inset: 0;
    background: var(--call-panel);
    color: var(--call-text);
    overflow: hidden;
    border-radius: 10px;
}

.mini-stage {
    position: absolute;
    inset: 0;
    border-radius: 0;
    border: 0;
}

.mini-top,
.mini-controls {
    position: absolute;
    left: 0;
    right: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    z-index: 6;
    transition: opacity 0.15s ease;
}

.mini-top {
    top: 0;
    height: 34px;
    padding: 0 10px;
    font-size: 12px;
    font-weight: 700;
    background: linear-gradient(rgba(0, 0, 0, 0.7), rgba(0, 0, 0, 0));
    cursor: move;
}

.mac .mini-top,
.mac.call.own header {
    padding-left: var(--window-buttons-room, 80px);
}

.mac .window-buttons {
    align-items: center;
}

.mini-live {
    font-size: 9px;
    font-weight: 900;
    background: #e01e5a;
    border-radius: 4px;
    padding: 1px 4px;
}

.mini-controls {
    bottom: 0;
    height: 54px;
    justify-content: center;
    background: linear-gradient(rgba(0, 0, 0, 0), rgba(0, 0, 0, 0.75));
    opacity: 0;
}

.mini:hover .mini-controls {
    opacity: 1;
}

.mini-controls button {
    width: 38px;
    height: 36px;
    border: 0;
    border-radius: 10px;
    background: var(--call-tile);
    color: var(--call-text);
    display: grid;
    place-items: center;
}

.mini-controls button.off {
    background: var(--call-off-bg);
    color: var(--call-off-text);
}

.mini-controls .mini-back {
    background: var(--call-on-bg);
    color: var(--call-on-text);
}

.mini-controls .mini-hang-up {
    width: 50px;
    border-radius: 18px;
    background: #e01e5a;
    color: #ffffff;
}

.footer-quality {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
}

.quality {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    border: 1px solid transparent;
    background: transparent;
    border-radius: 8px;
    padding: 6px 8px;
    cursor: pointer;
}

.quality:hover,
.quality.open {
    border-color: var(--call-line-strong);
    background: var(--call-panel);
}

.ping-now {
    min-width: 42px;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    text-align: left;
    color: var(--call-muted);
}

.focus-picker .muted {
    color: var(--call-muted);
}

.layout-switch {
    display: inline-flex;
    padding: 3px;
    border-radius: 10px;
    background: var(--call-panel);
    border: 1px solid var(--call-line-strong);
}

.layout-switch button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 12px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: var(--call-muted);
    font-size: 13px;
    font-weight: 700;
}

.layout-switch button.on {
    background: var(--desk-accent, #7c5cff);
    color: var(--desk-accent-text, #ffffff);
}

.strip-tile,
.grid-tile {
    cursor: pointer;
}

.strip-tile:hover,
.grid-tile:hover {
    outline: 2px solid var(--desk-accent, #7c5cff);
    outline-offset: -2px;
}

.mark-names {
    position: absolute;
    inset: 0;
    pointer-events: none;
    z-index: 5;
}

.mark-name {
    position: absolute;
    transform: translate(6px, -100%);
    padding: 2px 8px;
    border-radius: 999px 999px 999px 2px;
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
    text-shadow: 0 1px 1px rgba(0, 0, 0, 0.3);
}

.connection-card {
    width: 300px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.ping-chart {
    position: relative;
    height: 90px;
    border-radius: 8px;
    background: rgba(0, 0, 0, 0.18);
    border: 1px solid var(--chat-line);
}

.ping-chart svg {
    position: absolute;
    left: 8px;
    top: 8px;
    width: calc(100% - 52px);
    height: 56px;
}

.ping-chart polyline {
    fill: none;
    stroke: var(--desk-accent, #8b7cf6);
    stroke-width: 2;
    vector-effect: non-scaling-stroke;
}

.ping-mid {
    stroke: var(--chat-line);
    stroke-dasharray: 3 3;
    vector-effect: non-scaling-stroke;
}

.ping-top,
.ping-zero,
.ping-times {
    position: absolute;
    font-size: 10px;
    color: var(--chat-muted);
}

.ping-top {
    right: 8px;
    top: 6px;
}

.ping-zero {
    right: 8px;
    top: 56px;
}

.ping-times {
    left: 8px;
    right: 52px;
    bottom: 5px;
    display: flex;
    justify-content: space-between;
}

.connection-numbers {
    margin: 0;
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 6px 14px;
    font-size: 12.5px;
}

.connection-numbers dt {
    color: var(--chat-muted);
}

.connection-numbers dd {
    margin: 0;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.device-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 4px 10px;
    font-size: 12.5px;
}

.menu-hint {
    margin: 2px 10px 4px;
    font-size: 12px;
    line-height: 1.4;
    color: var(--chat-muted);
}

.call-menu .current {
    background: color-mix(in srgb, var(--desk-accent) 16%, transparent);
    color: var(--desk-accent);
}

.call-menu .current:hover {
    background: color-mix(in srgb, var(--desk-accent) 24%, transparent);
}

.focus-label {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.current-tick {
    flex: none;
    margin-left: 6px;
}

.call-menu .live + .current-tick,
.call-menu .talking + .current-tick {
    margin-left: 6px;
}

.call-menu button:not(:has(.live)):not(:has(.talking)) .current-tick {
    margin-left: auto;
}

.call-menu .live,
.call-menu .talking {
    margin-left: auto;
    font-size: 10px;
    font-weight: 900;
    color: #ffffff;
    border-radius: 4px;
    padding: 1px 5px;
}

.call-menu .live {
    background: #e01e5a;
}

.call-menu .talking {
    background: #0f766e;
}

.quality.excellent,
.quality.good {
    color: #7fe0b4;
}

.quality.weak,
.quality.lost {
    color: #ffb020;
}

.spacer {
    flex: 1;
}

.head-button.icon-only {
    padding: 5px 8px;
}

.head-button {
    border: 1px solid var(--call-line-strong);
    background: transparent;
    color: var(--call-text);
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 13px;
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

.guests {
    padding: 8px 16px;
    border-bottom: 1px solid var(--call-line);
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.guest {
    display: flex;
    gap: 8px;
    align-items: center;
    font-size: 14px;
}

.guest span {
    flex: 1;
}

.body {
    flex: 1;
    min-height: 0;
    display: flex;
}

.stage-area {
    position: relative;
    flex: 1;
    min-width: 0;
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.stage-problem {
    position: absolute;
    top: 16px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 2;
}

.stage {
    flex: 1;
}

.strip {
    height: 130px;
    flex: none;
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: 200px;
    gap: 10px;
    overflow-x: auto;
}

.grid {
    flex: 1;
    display: grid;
    gap: 10px;
    grid-auto-rows: minmax(0, 1fr);
}

.marks {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
}

.draw-tools {
    position: absolute;
    top: 10px;
    right: 10px;
    z-index: 3;
    display: flex;
    gap: 4px;
    padding: 4px;
    border: 1px solid var(--call-line-strong);
    border-radius: 10px;
    background: var(--call-panel);
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.28);
}

.draw-tools button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--call-text);
    cursor: pointer;
}

.draw-tools button:hover {
    background: var(--call-hover);
}

.draw-tools button.on {
    background: var(--desk-accent, #4f7cff);
    color: #ffffff;
}

.draw-tools button.off {
    background: #f59e0b;
    color: #17131f;
}

.draw-tools button:disabled {
    opacity: 0.4;
}

.marks.drawing {
    pointer-events: auto;
    cursor: crosshair;
}

.marks polyline {
    transition: opacity 0.08s linear;
    fill: none;
    stroke: #ff5a7a;
    stroke-width: 3;
    stroke-linecap: round;
    stroke-linejoin: round;
    vector-effect: non-scaling-stroke;
}

.side-resizer {
    flex: none;
    width: 6px;
    margin-right: -6px;
    position: relative;
    z-index: 2;
    cursor: col-resize;
    touch-action: none;
}

.side-resizer::after {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: 2px;
    width: 2px;
    background: transparent;
    transition: background-color 0.15s ease;
}

.side-resizer:hover::after,
.side-resizer.dragging::after {
    background: var(--desk-accent, #4f7cff);
}

.side {
    width: 300px;
    max-width: 60vw;
    min-width: 240px;
    flex: none;
    border-left: 1px solid var(--call-line);
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    overflow: auto;
}

.chat-lines {
    flex: 1;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 4px 2px;
    font-size: 14px;
}

.chat-empty {
    margin: auto 0;
    text-align: center;
    color: var(--call-muted);
    font-size: 13px;
}

.chat-line {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
    margin-top: 10px;
}

.chat-line.grouped {
    margin-top: 0;
}

.chat-line.mine {
    align-items: flex-end;
}

.chat-meta {
    display: flex;
    align-items: baseline;
    gap: 6px;
    font-size: 12px;
}

.chat-meta strong {
    color: var(--call-text);
}

.chat-meta time {
    color: var(--call-muted);
    font-size: 11px;
}

.chat-bubble {
    max-width: 85%;
    padding: 7px 11px;
    border-radius: 4px 14px 14px 14px;
    background: var(--call-raised);
    color: var(--call-text);
    line-height: 1.35;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.chat-mention {
    padding: 0 3px;
    border-radius: 4px;
    background: var(--call-on-bg);
    color: var(--call-on-text);
    font-weight: 700;
}

.chat-mention.me {
    background: rgba(242, 183, 5, 0.32);
    color: var(--call-text);
}

.chat-line.mine .chat-mention {
    background: rgba(255, 255, 255, 0.22);
    color: inherit;
}

.chat-form {
    position: relative;
}

.mention-list {
    position: absolute;
    left: 0;
    right: 0;
    bottom: calc(100% + 6px);
    z-index: 3;
    display: flex;
    flex-direction: column;
    padding: 4px;
    border: 1px solid var(--call-line-strong);
    border-radius: 10px;
    background: var(--call-panel);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
}

.mention-list button {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 8px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--call-text);
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.mention-list button.active,
.mention-list button:hover {
    background: var(--call-raised);
}

.chat-line.mine .chat-bubble {
    border-radius: 14px 4px 14px 14px;
    background: var(--desk-accent, #7c5cff);
    color: var(--desk-accent-text, #ffffff);
}

.chat-form input,
.find-person {
    width: 100%;
    border: 1px solid var(--call-line-strong);
    background: var(--call-input);
    color: var(--call-text);
    border-radius: 8px;
    padding: 7px 10px;
}

.panel-heading {
    margin: 14px 0 6px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--call-muted);
}

.panel-heading:first-child {
    margin-top: 0;
}

.people-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.person-row {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 40px;
    padding: 4px 6px;
    border-radius: 8px;
}

.person-row:hover {
    background: var(--call-hover-soft);
}

.person-name {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    font-size: 14px;
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.person-name small {
    font-size: 12px;
    font-weight: 400;
    color: var(--call-muted);
}

.person-name small.ringing {
    color: #34d399;
}

.person-name small.host-label {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: var(--desk-accent, #7c5cff);
    font-weight: 700;
}

.waiting-avatar {
    opacity: 0.65;
}

.person-muted {
    flex: none;
    color: #f87171;
}

.person-muted.by-host {
    color: #f59e0b;
}

.people-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin: 14px 0 6px;
}

.people-heading:first-child {
    margin-top: 0;
}

.people-heading .panel-heading {
    margin: 0;
}

.people-heading .secondary.small {
    flex: none;
    gap: 5px;
}

.person-action {
    flex: none;
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: inherit;
    opacity: 0.7;
    cursor: pointer;
}

.person-action:hover,
.person-action.open {
    opacity: 1;
    background: var(--call-hover-soft);
}

.person-row .secondary.small {
    flex: none;
    gap: 5px;
}

.find-person {
    width: 100%;
}

.add {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
    margin-top: 10px;
}

.person {
    margin: 0;
    font-size: 14px;
    display: flex;
    gap: 6px;
    align-items: center;
}

.dropped {
    position: absolute;
    inset: 0;
    z-index: 4;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 14px;
    padding: 24px;
    background: color-mix(in srgb, var(--call-bg) 88%, transparent);
    text-align: center;
}

.dropped .problem {
    max-width: 420px;
    margin: 0;
    color: var(--call-text);
    font-size: 15px;
}

.dropped-actions {
    display: flex;
    gap: 8px;
}

.status-line {
    margin: 0;
    text-align: center;
    font-size: 13px;
    color: #7fe0b4;
}

.status-line.problem {
    color: var(--call-off-text);
}

footer {
    position: relative;
    height: 72px;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 60px;
    border-top: 1px solid var(--call-line);
    flex-wrap: wrap;
}

.control {
    width: 46px;
    height: 46px;
    padding: 0;
    border: 0;
    border-radius: 999px;
    background: var(--call-tile);
    color: var(--call-text);
    display: grid;
    place-items: center;
    flex: none;
    transition: background 0.12s ease;
}

.control.recording {
    background: var(--call-off-bg);
    color: #f87171;
}

.control-icon {
    position: relative;
    display: inline-grid;
    place-items: center;
}

.control-badge {
    position: absolute;
    top: -7px;
    left: calc(100% - 4px);
    min-width: 16px;
    height: 16px;
    padding: 0 4px;
    border-radius: 999px;
    background: #ef4444;
    color: #ffffff;
    font-size: 10px;
    font-weight: 700;
    line-height: 16px;
    text-align: center;
    box-shadow: 0 0 0 2px var(--call-tile);
}

.control:hover:not(:disabled) {
    background: var(--call-hover);
}

.control .verba-icon {
    font-size: 16px;
}

.control.on {
    background: var(--call-on-bg);
    color: var(--call-on-text);
}

.control.off {
    background: var(--call-off-bg);
    color: var(--call-off-text);
}

.control:disabled {
    opacity: 0.4;
}

.hang-up {
    width: 58px;
    height: 46px;
    border: 0;
    border-radius: 999px;
    background: #e01e5a;
    color: #ffffff;
    margin-left: 8px;
    display: grid;
    place-items: center;
    font-size: 17px;
}

.hang-up:hover {
    background: #c81a50;
}

.sound-blocked {
    align-self: center;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 12px auto 0;
    padding: 10px 18px;
    border: 0;
    border-radius: 999px;
    background: #f59e0b;
    color: #1c1917;
    font-weight: 800;
    position: relative;
    z-index: 4;
}

.menu .danger {
    color: #f87171;
}

.call-menu {
    min-width: 260px;
    max-width: 300px;
}

.submenu-host {
    position: relative;
}

.has-submenu {
    width: 100%;
}

.has-submenu .chevron {
    margin-left: auto;
    flex: none;
    font-size: 10px;
}

.has-submenu.open {
    background: var(--surface-soft);
}

.setting-text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    line-height: 1.25;
}

.setting-text small {
    max-width: 190px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 11.5px;
    font-weight: 400;
    color: var(--chat-muted);
}

.call-menu .submenu {
    position: absolute !important;
    left: 100%;
    bottom: -6px;
    min-width: 220px;
    max-width: 320px;
    max-height: min(360px, calc(100vh - 24px));
    overflow-y: auto;
    animation: submenu-in 0.12s var(--ease-out);
}

.call-menu.fly-left .submenu {
    left: auto;
    right: 100%;
}

.choice span {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.choice.chosen {
    font-weight: 700;
}

.choice .tick {
    margin-left: auto;
    flex: none;
    color: var(--desk-accent);
}

@keyframes submenu-in {
    from {
        opacity: 0;
    }
}

.menu-label {
    margin: 4px 10px 2px;
    font-size: 11px;
    font-weight: 700;
    color: var(--chat-muted);
    text-transform: uppercase;
}
</style>
