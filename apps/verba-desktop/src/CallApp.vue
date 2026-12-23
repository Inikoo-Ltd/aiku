<script setup lang="ts">
import { emitTo, listen } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { computed, onMounted, ref, watch } from "vue"
import type { StaffCall } from "./api/calls"
import { firstProblemOf } from "./api/verba"
import CallWindow from "./components/CallWindow.vue"
import { decodeFromUrl, type CallIntent } from "./desktop/callWindows"
import { enterMiniWindow, leaveMiniWindow } from "./desktop/miniWindow"
import { t } from "./i18n"
import type { VerbaSettings } from "./api/types"
import { readEncrypted } from "./session/localVault"
import { session, resumeSession } from "./session/session"
import { callEnd, calls, hangUp, joinMeetingByCode, receiveCallEvent, rejoin, startCallIn } from "./state/calls"
import { reloadCoworkers, verba } from "./state/verba"

const appWindow = getCurrentWindow()
const problem = ref<string | null>(null)
const isStarting = ref(true)
const hasEnded = ref(false)
const startingIntent = ref<CallIntent | null>(null)
const startingText = computed(() => {
    const intent = startingIntent.value
    if (!intent) {
        return t("Connecting…")
    }
    if (intent.type === "meeting") {
        return t("Joining the meeting…")
    }
    if (!intent.name) {
        return t("Connecting…")
    }
    return intent.type === "start" ? t("Calling :name…", { name: intent.name }) : t("Joining :name…", { name: intent.name })
})

watch(() => calls.active, (active, previous) => {
    if (previous && !active) {
        hasEnded.value = true
        if (callEnd.reason) {
            void leaveMiniWindow().then(showWindow)
        }
    }
})

const summary = computed(() => {
    const active = calls.active
    if (!active) {
        return null
    }
    const others = active.people.filter((person) => !person.isLocal).map((person) => person.name)
    const peopleNames = others.length > 3 ? `${others.slice(0, 3).join(", ")} +${others.length - 3}` : others.join(", ")
    const directName = active.call.is_direct
        ? (active.call.started_by_user_id === calls.myId ? active.call.invites.find((invite) => invite.user_id !== calls.myId)?.name : active.call.started_by_name)
        : null
    const name = directName || active.call.conversation_name || peopleNames || null
    return { title: name ?? t("Call"), hasName: !!name, people: active.people.length, since: active.call.answered_at ? new Date(active.call.answered_at).getTime() : Date.now() }
})

const isPrepared = new URLSearchParams(location.search).has("prepared")

async function showWindow() {
    await appWindow.unminimize().catch(() => undefined)
    await appWindow.show().catch(() => undefined)
    await appWindow.setFocus().catch(() => undefined)
}

async function runIntent(intent: CallIntent) {
    startingIntent.value = intent
    calls.callingWho = intent.type === "start" && intent.name ? { name: intent.name, userId: intent.userId ?? null } : null
    hasEnded.value = false
    await leaveMiniWindow()
    void showWindow()
    problem.value = null
    isStarting.value = true
    try {
        if (intent.type === "start") {
            await startCallIn(intent.conversationUlid, intent.kind)
        } else if (intent.type === "join") {
            await rejoin(intent.callUlid, intent.kind, intent.withCamera)
        } else {
            await joinMeetingByCode(intent.code, intent.inviteUserIds ?? [])
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isStarting.value = false
    }
}

async function closeWindow() {
    await emitTo("main", "call:closed").catch(() => undefined)
    await appWindow.destroy().catch(() => undefined)
}

watch(summary, (value) => {
    if (value) {
        void emitTo("main", "call:summary", value).catch(() => undefined)
        void appWindow.setTitle(value.hasName ? t("Call with :name", { name: value.title }) : t("Call")).catch(() => undefined)
    }
}, { deep: true })

onMounted(async () => {
    if (!isPrepared) {
        requestAnimationFrame(() => void showWindow())
    }
    await resumeSession()
    if (!session.user) {
        problem.value = t("Sign in to Verba first, then start the call again.")
        isStarting.value = false
        return
    }
    calls.myId = session.user.id
    verba.myId = session.user.id
    verba.settings = await readEncrypted<VerbaSettings>("settings").catch(() => null)
    void reloadCoworkers().catch(() => undefined)
    void listen<StaffCall>("call:event", (event) => receiveCallEvent(event.payload))
    void listen<CallIntent>("call:intent", (event) => void runIntent(event.payload))
    void listen("call:hangup", () => void (calls.active ? hangUp() : closeWindow()))
    void listen("call:small", () => (calls.active ? enterMiniWindow(() => !!calls.active) : closeWindow()))
    void appWindow.onCloseRequested(async (event) => {
        if (calls.active) {
            event.preventDefault()
            await hangUp()
        } else {
            await emitTo("main", "call:closed").catch(() => undefined)
        }
    })
    const intent = decodeFromUrl<CallIntent>(new URLSearchParams(location.search).get("intent"))
    if (intent) {
        await runIntent(intent)
    } else if (isPrepared) {
        await emitTo("main", "call:ready").catch(() => undefined)
    } else {
        problem.value = t("This call could not be opened.")
        isStarting.value = false
    }
})
</script>

<template>
    <CallWindow v-if="calls.active" />
    <main v-else class="waiting" data-tauri-drag-region>
        <button type="button" class="close" :aria-label="t('Close')" :title="t('Close')" @click="closeWindow"><svg viewBox="0 0 10 10" aria-hidden="true"><path d="M0.8 0.8l8.4 8.4M9.2 0.8l-8.4 8.4" /></svg></button>
        <span v-if="isStarting && !hasEnded" class="spinner" />
        <strong>{{ hasEnded ? t("Call ended") : isStarting ? startingText : t("The call could not start") }}</strong>
        <p v-if="problem || (hasEnded && callEnd.reason)" class="problem">{{ problem || callEnd.reason }}</p>
        <button v-if="!isStarting" type="button" class="button" @click="closeWindow">{{ t("Close") }}</button>
    </main>
</template>

<style scoped>
.waiting {
    position: fixed;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    background: var(--call-bg);
    color: var(--call-text);
    text-align: center;
}

.waiting strong {
    font-size: 18px;
}

.problem {
    max-width: 420px;
    margin: 0;
    color: var(--call-off-text);
    font-size: 14px;
}

.close {
    position: absolute;
    top: 0;
    right: 0;
    width: 46px;
    height: 40px;
    border: 0;
    background: transparent;
    color: var(--call-muted);
    display: grid;
    place-items: center;
    cursor: pointer;
}

.close svg {
    width: 10px;
    height: 10px;
    fill: none;
    stroke: currentColor;
}

.close:hover {
    background: #c42b1c;
    color: #ffffff;
}

.button {
    height: 36px;
    padding: 0 16px;
    border: 1px solid var(--call-line-strong);
    border-radius: 8px;
    background: transparent;
    color: var(--call-text);
    font: inherit;
    cursor: pointer;
}

.spinner {
    width: 28px;
    height: 28px;
    border: 3px solid rgba(255, 255, 255, 0.2);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
