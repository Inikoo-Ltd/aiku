<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { createMeeting, loadCallRows, loadCallSummary, markCallsSeen, type CallRecording, type CallRow } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { faLink, faPhone, faPlus, faVideo } from "../icons"
import { joinMeetingByCode, rejoin, startCallIn } from "../state/calls"
import { dayOf, timeOf } from "../state/messageText"
import { refreshActivityUnread } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import PromptDialog from "./PromptDialog.vue"

const rows = ref<CallRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const filter = ref<"all" | "missed">("all")
const problem = ref<string | null>(null)
const summary = ref<{ title: string, recordings: CallRecording[] } | null>(null)
const prompt = ref<"meeting" | "join" | null>(null)
const createdMeeting = ref<{ url: string, code: string } | null>(null)

const STATUS_LABELS: Record<CallRow["status"], string> = { live: "Live now", declined: "Declined", missed: "Missed", answered: "Answered", no_answer: "No answer", cancelled: "Cancelled" }
const visibleRows = computed(() => rows.value.filter((row) => filter.value === "all" || row.status === "missed" || row.status === "no_answer"))

async function load(more = false) {
    problem.value = null
    try {
        const response = await loadCallRows(more ? page.value + 1 : 1)
        rows.value = more ? [...rows.value, ...response.data] : response.data
        page.value = response.meta?.current_page ?? 1
        lastPage.value = response.meta?.last_page ?? 1
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function openSummary(row: CallRow) {
    await run(async () => {
        const result = await loadCallSummary(row.ulid)
        summary.value = { title: result.call.title || row.who, recordings: result.recordings }
    })
}

async function newMeeting(values: Record<string, string>) {
    prompt.value = null
    await run(async () => (createdMeeting.value = await createMeeting(values.title?.trim())))
}

async function joinByLink(values: Record<string, string>) {
    prompt.value = null
    const code = values.link.trim().match(/([A-Za-z0-9]{24})\/?$/)?.[1]
    if (!code) {
        problem.value = "That does not look like a Verba meeting link."
        return
    }
    await run(() => joinMeetingByCode(code))
}

const copyMeetingLink = () => run(() => navigator.clipboard.writeText(createdMeeting.value?.url ?? ""))

const duration = (seconds?: number | null) => (seconds ? (seconds >= 60 ? `${Math.floor(seconds / 60)} min` : `${seconds} s`) : "")

onMounted(async () => {
    await load()
    void markCallsSeen().then(refreshActivityUnread).catch(() => undefined)
})
</script>

<template>
    <main class="calls-view">
        <header>
            <h1>Calls</h1>
            <div class="actions">
                <button type="button" class="button" @click="prompt = 'meeting'"><Icon :icon="faPlus" /> New meeting</button>
                <button type="button" class="button" @click="prompt = 'join'"><Icon :icon="faLink" /> Join with a link</button>
            </div>
        </header>
        <div v-if="createdMeeting" class="meeting-ready">
            <span>Your meeting is ready. Anyone in aiku can join with the link; guests knock.</span>
            <code>{{ createdMeeting.url }}</code>
            <button type="button" class="button" @click="copyMeetingLink">Copy link</button>
            <button type="button" class="button primary" @click="run(() => joinMeetingByCode(createdMeeting!.code))">Start meeting</button>
        </div>
        <nav class="tabs">
            <button type="button" :class="{ active: filter === 'all' }" @click="filter = 'all'">All</button>
            <button type="button" :class="{ active: filter === 'missed' }" @click="filter = 'missed'">Missed</button>
        </nav>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div class="rows">
            <article v-for="row in visibleRows" :key="row.ulid" class="row">
                <PersonAvatar :name="row.who" :colour-id="row.other_user_id ?? 0" :size="36" />
                <div class="row-text">
                    <strong>{{ row.who }}</strong>
                    <span class="muted-text"><Icon :icon="row.kind === 'video' ? faVideo : faPhone" /> {{ STATUS_LABELS[row.status] }} · {{ dayOf(row.started_at) }} {{ timeOf(row.started_at) }}{{ row.duration_seconds ? ` · ${duration(row.duration_seconds)}` : "" }}</span>
                    <span v-if="row.participants.length > 2" class="muted-text">{{ row.participants.map((person) => person.name).join(", ") }}</span>
                </div>
                <button v-if="row.summary === 'pending'" type="button" class="button" disabled>Summary being written</button>
                <button v-else-if="row.summary" type="button" class="button" @click="openSummary(row)">{{ row.summary === "unread" ? "New summary" : "Summary" }}</button>
                <button v-if="row.can_join" type="button" class="button primary" @click="run(() => rejoin(row.ulid, row.kind))">Rejoin</button>
                <button v-else-if="row.can_call_back" type="button" class="button" @click="run(() => startCallIn(row.conversation_ulid, row.kind === 'screen' ? 'voice' : row.kind))">Call back</button>
            </article>
            <p v-if="!visibleRows.length" class="muted-text">No calls yet.</p>
            <button v-if="page < lastPage" type="button" class="button" @click="load(true)">Show older calls</button>
        </div>

        <div v-if="summary" class="dialog-backdrop" @click.self="summary = null" @keydown.esc="summary = null">
            <section class="dialog summary" role="dialog" aria-label="Call summary">
                <h2>{{ summary.title }}</h2>
                <article v-for="recording in summary.recordings" :key="recording.ulid" class="recording">
                    <p class="muted-text">{{ dayOf(recording.started_at) }} {{ timeOf(recording.started_at) }} · {{ duration(recording.duration_seconds) }}</p>
                    <template v-if="recording.status === 'done'">
                        <h3>Summary</h3>
                        <p class="pre">{{ recording.summary }}</p>
                        <details>
                            <summary>Transcript</summary>
                            <p class="pre">{{ recording.transcript }}</p>
                        </details>
                    </template>
                    <p v-else class="muted-text">Summary being written…</p>
                </article>
                <div class="dialog-actions"><button type="button" class="button" @click="summary = null">Close</button></div>
            </section>
        </div>
        <PromptDialog v-if="prompt === 'meeting'" title="New meeting" action-label="Create meeting" :fields="[{ key: 'title', label: 'Meeting name', placeholder: 'e.g. Supplier catch-up' }]" @close="prompt = null" @submit="newMeeting" />
        <PromptDialog v-if="prompt === 'join'" title="Join a meeting" action-label="Join" :fields="[{ key: 'link', label: 'Meeting link', required: true }]" @close="prompt = null" @submit="joinByLink" />
    </main>
</template>

<style scoped>
.calls-view {
    flex: 1;
    min-width: 0;
    overflow: auto;
    padding: 24px 32px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    background: #fbfafc;
}

header {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
}

h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 900;
}

.actions {
    display: flex;
    gap: 8px;
}

.actions .button {
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

.meeting-ready {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    background: #f1ecff;
    border: 1px solid #d9cdfd;
    border-radius: 10px;
    padding: 12px 14px;
    font-size: 14px;
}

.meeting-ready code {
    background: #ffffff;
    border-radius: 6px;
    padding: 2px 8px;
}

.tabs {
    display: flex;
    gap: 4px;
    border-bottom: 1px solid #eeedf2;
}

.tabs button {
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    padding: 8px 12px;
    font-size: 14px;
    color: var(--chat-muted);
}

.tabs button.active {
    color: var(--chat-text);
    font-weight: 700;
    border-bottom-color: var(--desk-accent);
}

.rows {
    display: flex;
    flex-direction: column;
    gap: 4px;
    max-width: 860px;
}

.row {
    display: flex;
    gap: 12px;
    align-items: center;
    background: #ffffff;
    border-radius: 10px;
    padding: 10px 12px;
}

.row-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.summary {
    width: min(640px, 94vw);
}

.recording h3 {
    margin: 8px 0 4px;
    font-size: 14px;
}

.pre {
    white-space: pre-wrap;
    margin: 0;
    font-size: 14px;
}
</style>
