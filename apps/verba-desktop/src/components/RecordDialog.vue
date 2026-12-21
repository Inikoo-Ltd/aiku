<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import type { MessageDraft, TaskOptions, TicketMatch } from "../api/types"
import { addMessageToTicket, createTaskFromMessage, firstProblemOf, loadMessageDraft, loadTaskOptions, raiseTicketFromMessage, searchTickets, type MessageSource } from "../api/verba"
import { t } from "../i18n"
import { verba, personName } from "../state/verba"

const props = defineProps<{ kind: "task" | "ticket" | "add", source: MessageSource, messageId: number }>()
const emit = defineEmits<{ close: [], done: [reference: string] }>()

const draft = ref<MessageDraft | null>(null)
const taskOptions = ref<TaskOptions | null>(null)
const subject = ref("")
const description = ref("")
const priority = ref("normal")
const module = ref("")
const assigneeId = ref<number | null>(verba.myId)
const department = ref("")
const dueAt = ref("")
const ticketQuery = ref("")
const ticketMatches = ref<TicketMatch[]>([])
const chosenTicket = ref<TicketMatch | null>(null)
const isBusy = ref(false)
const problem = ref<string | null>(null)

const title = computed(() => ({ task: t("Create a task"), ticket: t("Raise a ticket"), add: t("Add to ticket") })[props.kind])
const canSave = computed(() => !isBusy.value && (props.kind === "add" ? !!chosenTicket.value : !!subject.value.trim() && (props.kind === "ticket" || !!assigneeId.value || !!department.value)))

onMounted(async () => {
    try {
        draft.value = await loadMessageDraft(props.source, props.messageId)
        subject.value = draft.value.subject
        description.value = props.kind === "task" ? t("Asked by :author in Verba:\n:description", { author: draft.value.author, description: draft.value.description }).slice(0, 5000) : draft.value.description
        if (props.kind === "task") {
            taskOptions.value = await loadTaskOptions()
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(ticketQuery, (query) => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(async () => {
        ticketMatches.value = query.trim() ? await searchTickets(query.trim()).catch(() => []) : []
    }, 250)
})

async function save() {
    if (!canSave.value) {
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        if (props.kind === "task") {
            const task = await createTaskFromMessage(props.source, props.messageId, {
                subject: subject.value.trim(),
                description: description.value,
                assignee_id: assigneeId.value,
                department: department.value || null,
                priority: priority.value,
                due_at: dueAt.value || null,
            })
            emit("done", task.reference)
        } else if (props.kind === "ticket") {
            const ticket = await raiseTicketFromMessage(props.source, props.messageId, { subject: subject.value.trim(), description: description.value, priority: priority.value, module: module.value || undefined })
            emit("done", ticket.reference)
        } else if (chosenTicket.value) {
            const result = await addMessageToTicket(props.source, props.messageId, chosenTicket.value.reference)
            emit("done", result.reference)
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="title">
            <h2>{{ title }}</h2>
            <p v-if="draft?.is_private" class="notice">{{ kind === "task" ? t("Only the people in this chat can read this message. Its words are copied, and everyone who can open the task can read them. Keep private details out of the subject.") : t("Only the people in this chat can read this message. Its words are copied, and everyone who can open the ticket can read them. Keep private details out of the subject.") }}</p>
            <p v-if="!draft && !problem" class="muted-text">{{ t("Loading…") }}</p>
            <template v-if="draft && kind !== 'add'">
                <label><span>{{ t("Subject") }} <span class="required">*</span></span><input v-model="subject" maxlength="255"></label>
                <label>{{ t("Description") }}<textarea v-model="description" rows="5" maxlength="5000" /></label>
                <div class="row">
                    <label>{{ t("Priority") }}
                        <select v-model="priority">
                            <option v-for="option in (kind === 'task' ? taskOptions?.priorities : draft.priorities) ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>
                    <label v-if="kind === 'ticket'">{{ t("Module") }}
                        <select v-model="module">
                            <option value="">{{ t("Not sure") }}</option>
                            <option v-for="option in draft.modules" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>
                    <label v-if="kind === 'task'">{{ t("Due") }}<input v-model="dueAt" type="date"></label>
                </div>
                <div v-if="kind === 'task'" class="row">
                    <label><span>{{ t("Who does it") }} <span v-if="!department" class="required">*</span></span>
                        <select v-model="assigneeId">
                            <option :value="null">{{ t("Nobody in particular") }}</option>
                            <option :value="verba.myId">{{ t("Me") }}</option>
                            <option v-for="coworker in verba.coworkers" :key="coworker.id" :value="coworker.id">{{ personName(coworker.id, coworker.name) }}</option>
                        </select>
                    </label>
                    <label>{{ assigneeId ? t("and include a department") : t("or a department") }}
                        <select v-model="department">
                            <option value="">{{ t("None") }}</option>
                            <option v-for="option in taskOptions?.departments ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>
                </div>
            </template>
            <template v-if="draft && kind === 'add'">
                <label>{{ t("Find the ticket") }}<input v-model="ticketQuery" :placeholder="t('Reference or words in the subject')" autofocus></label>
                <div class="matches">
                    <button v-for="ticket in ticketMatches" :key="ticket.id" type="button" :class="{ chosen: chosenTicket?.id === ticket.id }" @click="chosenTicket = ticket">
                        <strong>{{ ticket.reference }}</strong> {{ ticket.subject }} <span class="muted-text">{{ ticket.status_label }}</span>
                    </button>
                    <p v-if="ticketQuery && !ticketMatches.length" class="muted-text">{{ t("No tickets match.") }}</p>
                </div>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" :disabled="!canSave" @click="save">{{ isBusy ? t("Saving…") : title }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.notice {
    margin: 0;
    font-size: 13px;
    background: color-mix(in srgb, #f2a705 12%, var(--surface));
    border: 1px solid #f3d29a;
    border-radius: 8px;
    padding: 8px 10px;
}

.row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.matches {
    max-height: 220px;
    overflow: auto;
    display: flex;
    flex-direction: column;
}

.matches button {
    border: 1px solid transparent;
    background: transparent;
    text-align: left;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 14px;
}

.matches button:hover {
    background: var(--surface-soft);
}

.matches button.chosen {
    border-color: #007a5a;
    background: #eef8f4;
}
</style>
