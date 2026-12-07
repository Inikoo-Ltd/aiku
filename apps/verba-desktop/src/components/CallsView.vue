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
const isLoading = ref(false)
const summary = ref<{ title: string, recordings: CallRecording[] } | null>(null)
const prompt = ref<"meeting" | "join" | null>(null)
const createdMeeting = ref<{ url: string, code: string } | null>(null)

const STATUS_LABELS: Record<CallRow["status"], string> = { live: "Live now", declined: "Declined", missed: "Missed", answered: "Answered", no_answer: "No answer", cancelled: "Cancelled" }
const isMissed = (row: CallRow) => row.status === "missed" || row.status === "no_answer"
const visibleRows = computed(() => rows.value.filter((row) => filter.value === "all" || isMissed(row)))

async function load(more = false) {
    problem.value = null
    isLoading.value = true
    try {
        const response = await loadCallRows(more ? page.value + 1 : 1)
        rows.value = more ? [...rows.value, ...response.data] : response.data
        page.value = response.meta?.current_page ?? 1
        lastPage.value = response.meta?.last_page ?? 1
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isLoading.value = false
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
    <main class="page">
        <div class="page-column">
            <header class="page-head">
                <h1>Calls</h1>
                <div class="page-actions">
                    <button type="button" class="quiet-button" @click="prompt = 'join'"><Icon :icon="faLink" /> Join with a link</button>
                    <button type="button" class="button primary" @click="prompt = 'meeting'"><Icon :icon="faPlus" /> New meeting</button>
                </div>
            </header>
            <div v-if="createdMeeting" class="meeting-ready">
                <span class="meeting-text">
                    <strong>Your meeting is ready</strong>
                    <span>Anyone in aiku can join with the link; guests knock.</span>
                    <code>{{ createdMeeting.url }}</code>
                </span>
                <button type="button" class="button" @click="copyMeetingLink">Copy link</button>
                <button type="button" class="button primary" @click="run(() => joinMeetingByCode(createdMeeting!.code))">Start meeting</button>
            </div>
            <nav class="page-tabs" role="tablist">
                <button type="button" role="tab" :aria-selected="filter === 'all'" :class="{ active: filter === 'all' }" @click="filter = 'all'">All</button>
                <button type="button" role="tab" :aria-selected="filter === 'missed'" :class="{ active: filter === 'missed' }" @click="filter = 'missed'">Missed</button>
            </nav>

            <p v-if="problem" class="page-problem" role="alert">{{ problem }}</p>

            <ul v-if="isLoading && !rows.length" class="page-list" aria-label="Loading">
                <li v-for="index in 6" :key="index" class="page-skeleton">
                    <span class="skeleton" style="width: 40px; height: 40px; border-radius: 10px; flex: none" />
                    <span class="page-row-text">
                        <span class="skeleton" :style="{ width: `${25 + (index * 13) % 25}%`, height: '12px' }" />
                        <span class="skeleton" :style="{ width: `${40 + (index * 17) % 30}%`, height: '12px' }" />
                    </span>
                </li>
            </ul>

            <ul v-else-if="visibleRows.length" class="page-list">
                <li v-for="row in visibleRows" :key="row.ulid" class="page-row">
                    <span class="avatar-wrap">
                        <PersonAvatar :name="row.who" :colour-id="row.other_user_id ?? 0" :size="40" :radius="10" />
                        <span class="kind-badge" :class="{ missed: isMissed(row) }"><Icon :icon="row.kind === 'video' ? faVideo : faPhone" /></span>
                    </span>
                    <span class="page-row-text">
                        <span class="page-row-line">
                            <span class="page-row-title"><strong>{{ row.who }}</strong></span>
                            <span class="page-row-when">{{ dayOf(row.started_at) }} {{ timeOf(row.started_at) }}</span>
                        </span>
                        <span class="page-row-meta" :class="{ missed: isMissed(row) }">{{ STATUS_LABELS[row.status] }}{{ row.duration_seconds ? ` · ${duration(row.duration_seconds)}` : "" }}</span>
                        <span v-if="row.participants.length > 2" class="page-row-preview">{{ row.participants.map((person) => person.name).join(", ") }}</span>
                    </span>
                    <span class="page-row-actions">
                        <button v-if="row.summary === 'pending'" type="button" class="quiet-button" disabled>Summary being written</button>
                        <button v-else-if="row.summary" type="button" class="quiet-button" @click="openSummary(row)">{{ row.summary === "unread" ? "New summary" : "Summary" }}</button>
                        <button v-if="row.can_join" type="button" class="button primary" @click="run(() => rejoin(row.ulid, row.kind))">Rejoin</button>
                        <button v-else-if="row.can_call_back" type="button" class="button" @click="run(() => startCallIn(row.conversation_ulid, row.kind === 'screen' ? 'voice' : row.kind))"><Icon :icon="row.kind === 'video' ? faVideo : faPhone" /> Call back</button>
                    </span>
                </li>
            </ul>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ filter === "missed" ? "No missed calls" : "No calls yet" }}</strong>
                <span>Calls and meetings you take part in show up here.</span>
            </div>

            <button v-if="page < lastPage" type="button" class="quiet-button page-more" :disabled="isLoading" @click="load(true)">{{ isLoading ? "Loading…" : "Show older" }}</button>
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
.meeting-ready {
    display: flex;
    gap: 8px;
    align-items: center;
    background: color-mix(in srgb, var(--desk-accent) 8%, var(--surface));
    border: 1px solid color-mix(in srgb, var(--desk-accent) 25%, var(--surface));
    border-radius: 10px;
    padding: 12px 14px;
    margin-bottom: 12px;
    font-size: 14px;
}

.meeting-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.meeting-text code {
    font-size: 12px;
    color: var(--chat-muted);
    overflow: hidden;
    text-overflow: ellipsis;
}

.avatar-wrap {
    position: relative;
    flex: none;
}

.kind-badge {
    position: absolute;
    right: -5px;
    bottom: -4px;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 2px solid var(--surface);
    display: grid;
    place-items: center;
    color: #ffffff;
    background: #2bac76;
    font-size: 9px;
}

.kind-badge.missed {
    background: #e01e5a;
}

.page-row-meta.missed {
    color: #c4314f;
    font-weight: 700;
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
