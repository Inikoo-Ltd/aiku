<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import { loadCallRows, loadCallSummary, markCallsSeen, type CallRecording, type CallRow } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { t, tp, phrase } from "../i18n"
import { faDesktop, faFileAlt, faLink, faPhone, faPlus, faVideo } from "../icons"
import { joinMeetingByCode, rejoin, startCallIn } from "../state/calls"
import { dayOf, timeOf } from "../state/messageText"
import { avatarUrlOf, refreshActivityUnread, verba, personName } from "../state/verba"
import { ui } from "../state/ui"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import NewMeetingDialog from "./NewMeetingDialog.vue"
import PromptDialog from "./PromptDialog.vue"
import CallSummaryDialog from "./CallSummaryDialog.vue"

const rows = ref<CallRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const filter = ref<"all" | "missed" | "summaries">("all")
const problem = ref<string | null>(null)
const isLoading = ref(false)
const summary = ref<{ title: string, recordings: CallRecording[] } | null>(null)
const prompt = ref<"meeting" | "join" | null>(null)

const STATUS_LABELS: Record<CallRow["status"], string> = { live: phrase("Live now"), declined: phrase("Declined"), missed: phrase("Missed"), answered: phrase("Answered"), no_answer: phrase("No answer"), cancelled: phrase("Cancelled") }
const isMissed = (row: CallRow) => row.status === "missed" || row.status === "no_answer"
const visibleRows = computed(() => rows.value.filter((row) => filter.value === "all" || (filter.value === "missed" ? isMissed(row) : !!row.summary)))
const dayGroups = computed(() => {
    const groups: { day: string, rows: CallRow[] }[] = []
    for (const row of visibleRows.value) {
        const day = dayOf(row.started_at)
        const last = groups[groups.length - 1]
        if (last && last.day === day) {
            last.rows.push(row)
        } else {
            groups.push({ day, rows: [row] })
        }
    }
    return groups
})
const KIND_LABELS: Record<string, string> = { voice: phrase("Voice call"), video: phrase("Video call"), screen: phrase("Screen share") }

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

const newMissed = ref(verba.missedCalls)

watch(() => verba.missedCalls, (count) => {
    if (count > 0) {
        newMissed.value = count
    }
})

function showMissed() {
    filter.value = "missed"
    if (newMissed.value) {
        newMissed.value = 0
        void markCallsSeen().then(refreshActivityUnread).catch(() => undefined)
    }
}

async function openRequestedSummary() {
    const callUlid = ui.openSummaryOf
    if (!callUlid) {
        return
    }
    ui.openSummaryOf = null
    const row = rows.value.find((candidate) => candidate.ulid === callUlid)
    await run(async () => {
        const result = await loadCallSummary(callUlid)
        summary.value = { title: result.call.title || row?.who || t("Call summary"), recordings: result.recordings }
    })
}

watch(() => ui.openSummaryOf, () => void openRequestedSummary())

onMounted(async () => {
    await load()
    void openRequestedSummary()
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
                <button type="button" role="tab" :aria-selected="filter === 'missed'" :class="{ active: filter === 'missed' }" :aria-label="newMissed ? t('Missed, :count new', { count: newMissed }) : t('Missed')" @click="showMissed">{{ t("Missed") }}<span v-if="newMissed" class="tab-count" :title="tp(':count new missed call', ':count new missed calls', newMissed)">{{ newMissed > 99 ? "99+" : newMissed }}</span></button>
                <button type="button" role="tab" :aria-selected="filter === 'summaries'" :class="{ active: filter === 'summaries' }" @click="filter = 'summaries'">{{ t("With summary") }}</button>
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

            <template v-else-if="visibleRows.length">
            <template v-for="group in dayGroups" :key="group.day">
            <p class="day-heading">{{ group.day }}</p>
            <ul class="page-list">
                <li v-for="row in group.rows" :key="row.ulid" class="page-row call-row">
                    <span class="avatar-wrap">
                        <PersonAvatar :name="row.who" :url="avatarUrlOf(row.other_user_id)" :colour-id="row.other_user_id ?? 0" :size="40" :radius="10" />
                        <span class="kind-badge" :class="{ missed: isMissed(row), quiet: row.status === 'cancelled' }"><Icon :icon="row.kind === 'video' ? faVideo : row.kind === 'screen' ? faDesktop : faPhone" /></span>
                    </span>
                    <span class="page-row-text">
                        <span class="page-row-line">
                            <span class="page-row-title"><strong>{{ row.who }}</strong> <span class="kind-label">{{ t(KIND_LABELS[row.kind] ?? KIND_LABELS.voice) }}</span></span>
                        </span>
                        <span class="page-row-meta"><time>{{ timeOf(row.started_at) }}</time> · <span :class="{ missed: isMissed(row) }">{{ t(STATUS_LABELS[row.status]) }}</span>{{ row.duration_seconds ? ` · ${duration(row.duration_seconds)}` : "" }}</span>
                        <span v-if="row.summary_preview" class="summary-glance">
                            <span class="summary-preview">{{ row.summary_preview }}</span>
                            <span class="summary-count">{{ row.action_items_count ? tp("1 action item", ":count action items", row.action_items_count) : t("No action items") }}</span>
                        </span>
                        <span v-if="row.participants.length > 2" class="page-row-preview">{{ row.participants.map((person) => personName(person.id, person.name)).join(", ") }}</span>
                    </span>
                    <span class="page-row-actions">
                        <span class="summary-slot">
                            <button v-if="row.summary === 'pending'" type="button" class="quiet-button" disabled>{{ t("Summary being written") }}</button>
                            <button v-else-if="row.summary" type="button" class="summary-button" :class="{ unread: row.summary === 'unread' }" :title="row.summary === 'unread' ? t('New summary') : t('Summary')" @click="openSummary(row)"><Icon :icon="faFileAlt" /> {{ t("Summary") }}</button>
                        </span>
                        <button v-if="row.can_join" type="button" class="button primary call-action" @click="run(() => rejoin(row.ulid, row.kind, false, row.who))">{{ t("Rejoin") }}</button>
                        <button v-else-if="row.can_call_back" type="button" class="button call-action" @click="run(() => startCallIn(row.conversation_ulid, row.kind === 'screen' ? 'voice' : row.kind))"><Icon :icon="row.kind === 'video' ? faVideo : faPhone" /> {{ isMissed(row) ? t("Call back") : t("Call again") }}</button>
                    </span>
                </li>
            </ul>
            </template>
            </template>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ filter === "missed" ? t("No missed calls") : filter === "summaries" ? t("No call summaries yet") : t("No calls yet") }}</strong>
                <span>{{ t("Calls and meetings you take part in show up here.") }}</span>
            </div>

            <button v-if="page < lastPage" type="button" class="quiet-button page-more" :disabled="isLoading" @click="load(true)">{{ isLoading ? t("Loading…") : t("Show older") }}</button>
        </div>

        <CallSummaryDialog v-if="summary" :title="summary.title" :recordings="summary.recordings" @close="summary = null" />
        <NewMeetingDialog v-if="prompt === 'meeting'" @close="prompt = null" />
        <PromptDialog v-if="prompt === 'join'" :title="t('Join a meeting')" :action-label="t('Join')" :fields="[{ key: 'link', label: t('Meeting link'), required: true }]" @close="prompt = null" @submit="joinByLink" />
    </main>
</template>

<style scoped>
.day-heading {
    margin: 14px 0 2px;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--chat-muted);
}

.kind-label {
    margin-left: 6px;
    font-size: 11.5px;
    font-weight: 400;
    color: var(--chat-muted);
}

.page-row-meta time {
    font-variant-numeric: tabular-nums;
}

.page-row-meta .missed {
    color: #dc2626;
}

.summary-glance {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.summary-preview {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12.5px;
    color: var(--chat-muted);
}

.summary-count {
    flex: none;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--desk-accent) 14%, var(--surface));
    color: var(--desk-accent);
}

.summary-slot {
    width: 112px;
    display: flex;
    justify-content: flex-end;
}

.summary-button {
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 34px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--desk-accent) 45%, transparent);
    background: color-mix(in srgb, var(--desk-accent) 10%, var(--surface));
    color: var(--desk-accent);
    font-size: 13px;
    font-weight: 700;
}

.summary-button.unread {
    background: var(--desk-accent);
    color: var(--desk-accent-text);
}

.call-action {
    min-width: 118px;
    justify-content: center;
}

.kind-badge.quiet {
    background: #6b6774;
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
