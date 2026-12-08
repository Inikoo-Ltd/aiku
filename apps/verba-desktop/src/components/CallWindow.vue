<script setup lang="ts">
import { getCurrentWindow } from "@tauri-apps/api/window"
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { callLink, decideGuest, inviteToCall, lockCall, startRecording, stopRecording } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { localeTag, t, tp } from "../i18n"
import {
    faCircle,
    faCommentAlt,
    faCompressAlt,
    faDesktop,
    faEllipsisH,
    faExpandAlt,
    faLink,
    faLock,
    faMicrophone,
    faMicrophoneSlash,
    faPencilPaintbrush,
    faPhone,
    faPhoneSlash,
    faThLarge,
    faUnlock,
    faUserPlus,
    faVideo,
    faVideoSlash,
    faVolume,
} from "../icons"
import {
    allowCallSound,
    dropFadedMarks,
    markColour,
    markOpacity,
    answerIncoming,
    applyBlur,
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
    toggleScreenShare,
    type CallPerson,
} from "../state/calls"
import { verba } from "../state/verba"
import { ringWindow, windowRole } from "../desktop/callWindows"
import PersonAvatar from "./PersonAvatar.vue"
import CallTile from "./CallTile.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"

const active = computed(() => calls.active)
const panel = ref<"chat" | "people" | null>(null)
const chatDraft = ref("")
const inviteQuery = ref("")
const keepAudioMonths = ref(1)
const isMoreOpen = ref(false)
const moreButton = ref<HTMLElement | null>(null)
const isDrawing = ref(false)
const problem = ref<string | null>(null)
const notice = ref<string | null>(null)
let strokeId: string | null = null
const isOwnWindow = windowRole === "call"
const appWindow = getCurrentWindow()

const call = computed(() => active.value?.call ?? null)
const otherPerson = computed(() => call.value?.invites.find((invite) => invite.user_id !== calls.myId)?.name ?? null)
const title = computed(() => {
    const current = call.value
    if (!current) {
        return t("Call")
    }
    if (current.is_direct) {
        return current.started_by_user_id === calls.myId ? otherPerson.value ?? current.conversation_name ?? t("Call") : current.started_by_name
    }
    return current.conversation_name || t("Call")
})
const isCalling = computed(() => {
    const current = active.value
    return !!current && !current.isConnecting && !current.problem && current.people.filter((person) => !person.isLocal).length === 0 && current.call.started_by_user_id === calls.myId && !current.call.answered_at
})
const ringingNames = computed(() => (call.value?.invites ?? []).filter((invite) => invite.state === "ringing").map((invite) => invite.name))

function minimise() {
    if (isOwnWindow) {
        void appWindow.minimize()
    } else if (active.value) {
        active.value.isMinimised = true
    }
}
const sharer = computed(() => active.value?.people.find((person) => person.screenTrack) ?? null)
const stagePerson = computed<CallPerson | null>(() => {
    const people = active.value?.people ?? []
    return people.find((person) => person.identity === active.value?.pinnedIdentity) ?? sharer.value ?? people.find((person) => !person.isLocal && person.isSpeaking) ?? people.find((person) => !person.isLocal) ?? people[0] ?? null
})
const stripPeople = computed(() => (active.value?.people ?? []).filter((person) => person !== stagePerson.value || !!sharer.value))
const inviteMatches = computed(() => {
    const text = inviteQuery.value.trim().toLowerCase()
    const present = new Set(call.value?.present_user_ids ?? [])
    return text ? verba.coworkers.filter((coworker) => !present.has(coworker.id) && coworker.name.toLowerCase().includes(text)).slice(0, 6) : []
})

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
    if (!current) {
        return
    }
    void run(() => updateCall(current.recording_by ? stopRecording(current.ulid) : startRecording(current.ulid, keepAudioMonths.value)))
}

async function copyLink() {
    const current = call.value
    if (current) {
        await run(async () => navigator.clipboard.writeText(current.meeting_url || (await callLink(current.ulid))), t("Link copied."))
    }
}

function sendChat() {
    const text = chatDraft.value
    chatDraft.value = ""
    void run(() => sendMeetingChat(text))
}

function openPanel(next: "chat" | "people") {
    panel.value = panel.value === next ? null : next
    if (next === "chat" && calls.active) {
        calls.active.unreadChat = 0
    }
}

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
    if (isDrawing.value && strokeId) {
        extendMark(strokeId, relativePoint(event))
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
    fadeTimer = setInterval(() => {
        if (active.value?.marks.length) {
            now.value = Date.now()
            dropFadedMarks(now.value)
        }
    }, 80)
})

onBeforeUnmount(() => clearInterval(fadeTimer))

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

    <section v-if="active && !active.isMinimised" class="call" :class="{ own: isOwnWindow }" :aria-label="t('Call')">
        <header :data-tauri-drag-region="isOwnWindow ? '' : undefined">
            <strong>{{ title }}</strong>
            <span v-if="call?.recording_by" class="recording"><Icon :icon="faCircle" /> {{ t("Recording") }}</span>
            <span class="quality" :class="active.quality">{{ { excellent: t("Excellent connection"), good: t("Good connection"), weak: t("Weak connection"), lost: t("Connection lost"), unknown: active.isConnecting ? t("Connecting…") : "" }[active.quality] }}</span>
            <span class="spacer" />
            <button v-if="call?.meeting_url" type="button" class="head-button" @click="copyLink"><Icon :icon="faLink" /> {{ t("Copy meeting link") }}</button>
            <button v-if="call?.meeting_url" type="button" class="head-button" @click="run(() => updateCall(lockCall(call!.ulid, !call!.meeting_locked)))"><Icon :icon="call?.meeting_locked ? faLock : faUnlock" /> {{ call?.meeting_locked ? t("Locked") : t("Lock") }}</button>
            <button type="button" class="head-button" :title="t('Use Verba during the call')" @click="minimise"><Icon :icon="faCompressAlt" /> {{ t("Minimise") }}</button>
            <template v-if="isOwnWindow">
                <button type="button" class="window-button" :aria-label="t('Maximise')" :title="t('Maximise')" @click="appWindow.toggleMaximize()"><svg viewBox="0 0 10 10" aria-hidden="true"><rect x="0.5" y="0.5" width="9" height="9" rx="1.2" /></svg></button>
                <button type="button" class="window-button close" :aria-label="t('Hang up')" :title="t('Hang up')" @click="hangUp()"><svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg></button>
            </template>
        </header>

        <div v-if="call?.guests_waiting.length" class="guests">
            <div v-for="guest in call.guests_waiting" :key="guest.ulid" class="guest">
                <span><strong>{{ guest.name }}</strong> {{ t("(guest) wants to join") }}</span>
                <button type="button" class="accept small" @click="run(() => updateCall(decideGuest(call!.ulid, guest.ulid, 'admit')))">{{ t("Admit") }}</button>
                <button type="button" class="secondary small" @click="run(() => updateCall(decideGuest(call!.ulid, guest.ulid, 'deny')))">{{ t("Deny") }}</button>
            </div>
        </div>

        <div class="body">
            <div class="stage-area">
                <p v-if="active.problem" class="problem stage-problem">{{ active.problem }}</p>
                <button v-if="active.isSoundBlocked" type="button" class="sound-blocked" @click="allowCallSound"><Icon :icon="faVolume" /> {{ t("Click to hear the call") }}</button>
                <div v-if="isCalling" class="calling" role="status">
                    <span class="calling-avatar"><PersonAvatar :name="title" :size="96" /></span>
                    <strong>{{ t("Calling :name…", { name: title }) }}</strong>
                    <span class="muted">{{ ringingNames.length ? t("Ringing…") : t("Waiting for someone to join…") }}</span>
                    <button type="button" class="hang-up" @click="hangUp()"><Icon :icon="faPhoneSlash" /> {{ t("Cancel") }}</button>
                </div>
                <template v-if="active.layout === 'focus' && stagePerson">
                    <CallTile :person="stagePerson" :show-screen="!!stagePerson.screenTrack" is-large class="stage">
                        <svg v-if="stagePerson.screenTrack" class="marks" :class="{ drawing: isDrawing }" viewBox="0 0 100 100" preserveAspectRatio="none" @pointerdown="startStroke" @pointermove="moveStroke" @pointerup="endStroke">
                            <polyline v-for="mark in marksFor(stagePerson.identity)" :key="mark.key" :points="polyline(mark.points)" :style="{ stroke: mark.colour, opacity: markOpacity(mark, now) }" />
                        </svg>
                    </CallTile>
                    <div class="strip">
                        <CallTile v-for="person in stripPeople" :key="person.identity" :person="person" @click="active.pinnedIdentity = active.pinnedIdentity === person.identity ? null : person.identity" />
                    </div>
                </template>
                <div v-else class="grid" :style="{ gridTemplateColumns: `repeat(${Math.min(4, Math.ceil(Math.sqrt(active.people.length || 1)))}, minmax(0, 1fr))` }">
                    <CallTile v-for="person in active.people" :key="person.identity" :person="person" :show-screen="!!person.screenTrack" />
                </div>
            </div>

            <aside v-if="panel" class="side">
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
                            <span class="chat-bubble">{{ line.text }}</span>
                        </div>
                    </div>
                    <form class="chat-form" @submit.prevent="sendChat">
                        <input v-model="chatDraft" :placeholder="t('Message everyone')" :aria-label="t('Message everyone')" maxlength="1000">
                    </form>
                </template>
                <template v-else>
                    <strong>{{ t("People in the call · :count", { count: active.people.length }) }}</strong>
                    <p v-for="person in active.people" :key="person.identity" class="person">{{ person.isLocal ? t("You") : person.name }} <Icon v-if="person.isMuted" :icon="faMicrophoneSlash" /></p>
                    <label class="add">{{ t("Add people") }}<input v-model="inviteQuery" :placeholder="t('Find someone')"></label>
                    <button v-for="coworker in inviteMatches" :key="coworker.id" type="button" class="secondary small" @click="run(() => updateCall(inviteToCall(call!.ulid, [coworker.id])), t('Ringing :name.', { name: coworker.name })); inviteQuery = ''">{{ t("Ring :name", { name: coworker.name }) }}</button>
                    <p v-for="invite in call?.invites.filter((item) => item.state !== 'declined') ?? []" :key="invite.user_id" class="muted">{{ invite.name }}: {{ invite.state === "ringing" ? t("Ringing…") : t("No answer") }}</p>
                </template>
            </aside>
        </div>

        <p v-if="problem || notice" class="status-line" :class="{ problem: !!problem }">{{ problem || notice }}</p>

        <footer>
            <button type="button" class="control" :class="{ off: !active.microphoneOn }" @click="toggleMicrophone()"><Icon :icon="active.microphoneOn ? faMicrophone : faMicrophoneSlash" /><span>{{ active.microphoneOn ? t("Mute") : t("Unmute") }}</span></button>
            <button type="button" class="control" :class="{ off: !active.cameraOn }" :disabled="active.dataUse === 'audio'" @click="toggleCamera()"><Icon :icon="active.cameraOn ? faVideo : faVideoSlash" /><span>{{ t("Camera") }}</span></button>
            <button type="button" class="control" :class="{ on: active.screenOn }" @click="toggleScreenShare()"><Icon :icon="faDesktop" /><span>{{ active.screenOn ? t("Stop sharing") : t("Share screen") }}</span></button>
            <button v-if="sharer" type="button" class="control" :class="{ on: isDrawing }" @click="isDrawing = !isDrawing"><Icon :icon="faPencilPaintbrush" /><span>{{ t("Draw and point") }}</span></button>
            <button v-if="call?.can_record" type="button" class="control" :class="{ on: !!call?.recording_by }" @click="toggleRecording"><Icon :icon="faCircle" /><span>{{ call?.recording_by ? t("Stop recording") : t("Record") }}</span></button>
            <button type="button" class="control" :class="{ on: panel === 'people' }" @click="openPanel('people')"><Icon :icon="faUserPlus" /><span>{{ t("People") }}</span></button>
            <button type="button" class="control" :class="{ on: panel === 'chat' }" @click="openPanel('chat')"><Icon :icon="faCommentAlt" /><span>{{ active.unreadChat ? t("Chat (:count)", { count: active.unreadChat }) : t("Chat") }}</span></button>
            <button ref="moreButton" type="button" class="control" @click="isMoreOpen = true"><Icon :icon="faEllipsisH" /><span>{{ t("Settings") }}</span></button>
            <button type="button" class="hang-up" @click="hangUp()"><Icon :icon="faPhoneSlash" /> {{ t("Hang up") }}</button>
        </footer>

        <FloatingLayer v-if="isMoreOpen" :anchor="moreButton" @close="isMoreOpen = false">
            <div class="menu call-menu">
                <p class="menu-label">{{ t("Layout") }}</p>
                <button type="button" @click="active.layout = 'grid'; isMoreOpen = false"><Icon :icon="faThLarge" /> {{ t("Grid view") }} {{ active.layout === "grid" ? "✓" : "" }}</button>
                <button type="button" @click="active.layout = 'focus'; isMoreOpen = false"><Icon :icon="faExpandAlt" /> {{ t("Focus on who is talking") }} {{ active.layout === "focus" ? "✓" : "" }}</button>
                <hr>
                <p class="menu-label">{{ t("Data use") }}</p>
                <button type="button" @click="setDataUse('auto'); isMoreOpen = false">{{ t("Auto") }} {{ active.dataUse === "auto" ? "✓" : "" }}</button>
                <button type="button" @click="setDataUse('low'); isMoreOpen = false">{{ t("Low data") }} {{ active.dataUse === "low" ? "✓" : "" }}</button>
                <button type="button" @click="setDataUse('audio'); isMoreOpen = false">{{ t("Audio only") }} {{ active.dataUse === "audio" ? "✓" : "" }}</button>
                <hr>
                <button type="button" @click="run(() => applyBlur(!active!.backgroundBlur)); isMoreOpen = false">{{ active.backgroundBlur ? t("No background effect") : t("Blur background") }}</button>
                <button v-if="sharer" type="button" @click="clearMarks(sharer.identity); isMoreOpen = false">{{ t("Clear drawings") }}</button>
                <template v-if="call?.can_record && !call.recording_by">
                    <hr>
                    <p class="menu-label">{{ t("Recording keeps the audio") }}</p>
                    <button v-for="months in [0, 1, 3, 6, 12]" :key="months" type="button" @click="keepAudioMonths = months; isMoreOpen = false">{{ months === 0 ? t("Delete the audio once the summary is written") : tp("For 1 month", "For :count months", months) }} {{ keepAudioMonths === months ? "✓" : "" }}</button>
                </template>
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
    background: #2b2b2b;
    color: #ffffff;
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
    background: #17151c;
    color: #ffffff;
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

.window-button {
    width: 46px;
    height: 52px;
    border: 0;
    background: transparent;
    color: #b9b5c4;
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
    background: #2a2731;
    color: #ffffff;
}

.window-button.close:hover {
    background: #c42b1c;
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
    background: #17151c;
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
    background: #17151c;
    color: #f2f1f5;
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
    border-bottom: 1px solid #2a2731;
}

.recording {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    color: #ff9db3;
    font-size: 12px;
    font-weight: 700;
}

.quality {
    font-size: 13px;
    color: #a9a6b4;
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

.head-button {
    border: 1px solid #3a3645;
    background: transparent;
    color: #f2f1f5;
    border-radius: 8px;
    padding: 5px 12px;
    font-size: 13px;
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

.guests {
    padding: 8px 16px;
    border-bottom: 1px solid #2a2731;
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

.side {
    width: 300px;
    flex: none;
    border-left: 1px solid #2a2731;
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
    color: #8f8a9b;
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
    color: #f2f1f5;
}

.chat-meta time {
    color: #8f8a9b;
    font-size: 11px;
}

.chat-bubble {
    max-width: 85%;
    padding: 7px 11px;
    border-radius: 4px 14px 14px 14px;
    background: #2b2734;
    color: #f2f1f5;
    line-height: 1.35;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.chat-line.mine .chat-bubble {
    border-radius: 14px 4px 14px 14px;
    background: var(--desk-accent, #7c5cff);
    color: var(--desk-accent-text, #ffffff);
}

.chat-form input,
.add input {
    width: 100%;
    border: 1px solid #3a3645;
    background: #241f2e;
    color: #ffffff;
    border-radius: 8px;
    padding: 7px 10px;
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

.status-line {
    margin: 0;
    text-align: center;
    font-size: 13px;
    color: #7fe0b4;
}

.status-line.problem {
    color: #ff9db3;
}

footer {
    height: 80px;
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 0 16px;
    border-top: 1px solid #2a2731;
    flex-wrap: wrap;
}

.control {
    min-width: 72px;
    height: 56px;
    padding: 0 12px;
    border: 0;
    border-radius: 14px;
    background: #26232d;
    color: #f2f1f5;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    transition: background 0.12s ease;
}

.control:hover:not(:disabled) {
    background: #312d3a;
}

.control .verba-icon {
    font-size: 16px;
}

.control.on {
    background: #3b3350;
    color: #cbbcff;
}

.control.off {
    background: #3a2430;
    color: #ff9db3;
}

.control:disabled {
    opacity: 0.4;
}

.hang-up {
    height: 44px;
    font-size: 13px;
    border: 0;
    border-radius: 24px;
    background: #e01e5a;
    color: #ffffff;
    padding: 0 22px;
    font-weight: 900;
    margin-left: 12px;
    display: inline-flex;
    gap: 8px;
    align-items: center;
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

.call-menu {
    min-width: 280px;
}

.menu-label {
    margin: 4px 10px 2px;
    font-size: 11px;
    font-weight: 700;
    color: var(--chat-muted);
    text-transform: uppercase;
}
</style>
