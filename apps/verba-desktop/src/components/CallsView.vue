<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { loadCallRows, loadCallSummary, markCallsSeen, type CallRecording, type CallRow } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { t, phrase } from "../i18n"
import { faLink, faPhone, faPlus, faVideo } from "../icons"
import { joinMeetingByCode, rejoin, startCallIn } from "../state/calls"
import { dayOf, timeOf } from "../state/messageText"
import { refreshActivityUnread } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import NewMeetingDialog from "./NewMeetingDialog.vue"
import PromptDialog from "./PromptDialog.vue"

const rows = ref<CallRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const filter = ref<"all" | "missed">("all")
const problem = ref<string | null>(null)
const isLoading = ref(false)
const summary = ref<{ title: string, recordings: CallRecording[] } | null>(null)
const prompt = ref<"meeting" | "join" | null>(null)

const STATUS_LABELS: Record<CallRow["status"], string> = { live: phrase("Live now"), declined: phrase("Declined"), missed: phrase("Missed"), answered: phrase("Answered"), no_answer: phrase("No answer"), cancelled: phrase("Cancelled") }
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

async function joinByLink(values: Record<string, string>) {
    prompt.value = null
    const code = values.link.trim().match(/([A-Za-z0-9]{24})\/?$/)?.[1]
    if (!code) {
        problem.value = t("That does not look like a Verba meeting link.")
        return
    }
    await run(() => joinMeetingByCode(code))
}

const duration = (seconds?: number | null) => (seconds ? (seconds >= 60 ? t(":minutes min", { minutes: Math.floor(seconds / 60) }) : t(":seconds s", { seconds })) : "")

onMounted(async () => {
    await load()
    void markCallsSeen().then(refreshActivityUnread).catch(() => undefined)
})
</script>

<template>
    <main class="page">
        <div class="page-column">
            <header class="page-head">
                <h1>{{ t("Calls") }}</h1>
                <div class="page-actions">
                    <button type="button" class="quiet-button" @click="prompt = 'join'"><Icon :icon="faLink" /> {{ t("Join with a link") }}</button>
                    <button type="button" class="button primary" @click="prompt = 'meeting'"><Icon :icon="faPlus" /> {{ t("New meeting") }}</button>
                </div>
            </header>
            <nav class="page-tabs" role="tablist">
                <button type="button" role="tab" :aria-selected="filter === 'all'" :class="{ active: filter === 'all' }" @click="filter = 'all'">{{ t("All") }}</button>
                <button type="button" role="tab" :aria-selected="filter === 'missed'" :class="{ active: filter === 'missed' }" @click="filter = 'missed'">{{ t("Missed") }}</button>
            </nav>

            <p v-if="problem" class="page-problem" role="alert">{{ problem }}</p>

            <ul v-if="isLoading && !rows.length" class="page-list" :aria-label="t('Loading')">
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
                        <span class="page-row-meta" :class="{ missed: isMissed(row) }">{{ t(STATUS_LABELS[row.status]) }}{{ row.duration_seconds ? ` · ${duration(row.duration_seconds)}` : "" }}</span>
                        <span v-if="row.participants.length > 2" class="page-row-preview">{{ row.participants.map((person) => person.name).join(", ") }}</span>
                    </span>
                    <span class="page-row-actions">
                        <button v-if="row.summary === 'pending'" type="button" class="quiet-button" disabled>{{ t("Summary being written") }}</button>
                        <button v-else-if="row.summary" type="button" class="quiet-button" @click="openSummary(row)">{{ row.summary === "unread" ? t("New summary") : t("Summary") }}</button>
                        <button v-if="row.can_join" type="button" class="button primary" @click="run(() => rejoin(row.ulid, row.kind))">{{ t("Rejoin") }}</button>
                        <button v-else-if="row.can_call_back" type="button" class="button" @click="run(() => startCallIn(row.conversation_ulid, row.kind === 'screen' ? 'voice' : row.kind))"><Icon :icon="row.kind === 'video' ? faVideo : faPhone" /> {{ t("Call back") }}</button>
                    </span>
                </li>
            </ul>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ filter === "missed" ? t("No missed calls") : t("No calls yet") }}</strong>
                <span>{{ t("Calls and meetings you take part in show up here.") }}</span>
            </div>

            <button v-if="page < lastPage" type="button" class="quiet-button page-more" :disabled="isLoading" @click="load(true)">{{ isLoading ? t("Loading…") : t("Show older") }}</button>
        </div>

        <div v-if="summary" class="dialog-backdrop" @click.self="summary = null" @keydown.esc="summary = null">
            <section class="dialog summary" role="dialog" :aria-label="t('Call summary')">
                <h2>{{ summary.title }}</h2>
                <article v-for="recording in summary.recordings" :key="recording.ulid" class="recording">
                    <p class="muted-text">{{ dayOf(recording.started_at) }} {{ timeOf(recording.started_at) }} · {{ duration(recording.duration_seconds) }}</p>
                    <template v-if="recording.status === 'done'">
                        <h3>{{ t("Summary") }}</h3>
                        <p class="pre">{{ recording.summary }}</p>
                        <details>
                            <summary>{{ t("Transcript") }}</summary>
                            <p class="pre">{{ recording.transcript }}</p>
                        </details>
                    </template>
                    <p v-else class="muted-text">{{ t("Summary being written…") }}</p>
                </article>
                <div class="dialog-actions"><button type="button" class="button" @click="summary = null">{{ t("Close") }}</button></div>
            </section>
        </div>
        <NewMeetingDialog v-if="prompt === 'meeting'" @close="prompt = null" />
        <PromptDialog v-if="prompt === 'join'" :title="t('Join a meeting')" :action-label="t('Join')" :fields="[{ key: 'link', label: t('Meeting link'), required: true }]" @close="prompt = null" @submit="joinByLink" />
    </main>
</template>

<style scoped>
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
