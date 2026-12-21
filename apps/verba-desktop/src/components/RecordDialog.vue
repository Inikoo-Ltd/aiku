<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import type { MessageDraft, TaskOptions, TicketMatch } from "../api/types"
import { addMessageToTicket, createTaskFromMessage, firstProblemOf, loadMessageDraft, loadTaskOptions, raiseTicketFromMessage, searchTickets, type MessageSource } from "../api/verba"
import { t } from "../i18n"
import { verba, personName } from "../state/verba"

const props = defineProps<{ kind: "task" | "ticket" | "add", source: MessageSource, messageId: number }>()
const emit = defineEmits<{ close: [], done: [reference: string] }>()

const MAX_PICTURES = 5

const draft = ref<MessageDraft | null>(null)
const isCopyConfirmed = ref(false)
const taskOptions = ref<TaskOptions | null>(null)
const subject = ref("")
const description = ref("")
const priority = ref("normal")
const type = ref("")
const ticketKind = ref("")
const module = ref("")
const pageUrl = ref("")
const pictures = ref<File[]>([])
const isMutedForMe = ref(false)
const assigneeId = ref<number | null>(null)
const department = ref("")
const dueAt = ref("")
const ticketQuery = ref("")
const ticketMatches = ref<TicketMatch[]>([])
const chosenTicket = ref<TicketMatch | null>(null)
const isWholeThread = ref(false)
const isBusy = ref(false)
const problem = ref<string | null>(null)

const title = computed(() => ({ task: t("Create a task"), ticket: t("Raise a ticket"), add: t("Add to ticket") })[props.kind])
const mustConfirm = computed(() => !!draft.value?.is_private && !isCopyConfirmed.value)
const canSave = computed(() => !isBusy.value && !!draft.value && !mustConfirm.value && (props.kind === "add" ? !!chosenTicket.value : !!subject.value.trim() && (props.kind === "ticket" || !!assigneeId.value || !!department.value)))

onMounted(async () => {
    try {
        const loaded = await loadMessageDraft(props.source, props.messageId)
        subject.value = loaded.subject
        description.value = props.kind === "task" ? t("Asked by :author in Verba:\n:description", { author: loaded.author, description: loaded.description }).slice(0, 5000) : loaded.description
        type.value = loaded.types?.[0]?.value ?? ""
        ticketKind.value = loaded.kinds?.[0]?.value ?? ""
        if (props.kind === "task") {
            taskOptions.value = await loadTaskOptions()
        }
        draft.value = loaded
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

function takePictures(event: Event) {
    const input = event.target as HTMLInputElement
    pictures.value = [...pictures.value, ...(input.files ?? [])].slice(0, MAX_PICTURES)
    input.value = ""
}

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
            }, isCopyConfirmed.value)
            emit("done", task.reference)
        } else if (props.kind === "ticket") {
            const ticket = await raiseTicketFromMessage(props.source, props.messageId, {
                subject: subject.value.trim(),
                description: description.value,
                priority: priority.value,
                type: type.value,
                kind: ticketKind.value,
                module: module.value,
                referenceUrl: pageUrl.value.trim(),
                isMutedForMe: isMutedForMe.value,
                pictures: pictures.value,
            }, isCopyConfirmed.value)
            emit("done", ticket.reference)
        } else if (chosenTicket.value) {
            const result = await addMessageToTicket(props.source, props.messageId, chosenTicket.value.reference, isWholeThread.value, isCopyConfirmed.value)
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
            <p v-if="!draft && !problem" class="muted-text">{{ t("Loading…") }}</p>
            <p v-if="mustConfirm" class="confirm-copy">{{ t("Only the people in this chat can read this message. If you continue, its words are copied, and everyone who can open the ticket or task can read them. The subject can be seen by more people, so keep private details out of it.") }}</p>
            <template v-if="draft && !mustConfirm && kind !== 'add'">
                <p v-if="kind === 'ticket'" class="muted-text asked-by">{{ t("Asked by :name", { name: draft.author }) }}</p>
                <label><span>{{ t("Subject") }} <span class="required">*</span></span><input v-model="subject" maxlength="255"></label>
                <label>{{ t("Description") }}<textarea v-model="description" rows="5" :maxlength="kind === 'task' ? 5000 : undefined" /></label>
                <template v-if="kind === 'ticket'">
                    <label>{{ t("Page where it happens") }}<input v-model="pageUrl" type="url" maxlength="2048" placeholder="https://app.aiku.io/..."></label>
                    <label>{{ t("Pictures and files") }}<input type="file" multiple :disabled="pictures.length >= MAX_PICTURES" @change="takePictures"></label>
                    <ul v-if="pictures.length" class="pictures">
                        <li v-for="(picture, index) in pictures" :key="`${picture.name}-${index}`"><span>{{ picture.name }}</span><button type="button" class="button" @click="pictures.splice(index, 1)">{{ t("Remove") }}</button></li>
                    </ul>
                </template>
                <div class="row">
                    <label v-if="kind === 'ticket' && draft.types?.length">{{ t("Type") }}
                        <select v-model="type">
                            <option v-for="option in draft.types" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>
                    <label>{{ t("Priority") }}
                        <select v-model="priority">
                            <option v-for="option in (kind === 'task' ? taskOptions?.priorities : draft.priorities) ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>
                    <label v-if="kind === 'ticket' && draft.kinds?.length">{{ t("Kind") }}
                        <select v-model="ticketKind">
                            <option v-for="option in draft.kinds" :key="option.value" :value="option.value">{{ option.label }}</option>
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
                <label v-if="kind === 'ticket'" class="check"><input v-model="isMutedForMe" type="checkbox"> {{ t("Mute this ticket for me") }}</label>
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
            <template v-if="draft && !mustConfirm && kind === 'add'">
                <label>{{ t("Find the ticket") }}<input v-model="ticketQuery" :placeholder="t('Reference or words in the subject')" autofocus></label>
                <div class="matches">
                    <button v-for="ticket in ticketMatches" :key="ticket.id" type="button" :class="{ chosen: chosenTicket?.id === ticket.id }" @click="chosenTicket = ticket">
                        <strong>{{ ticket.reference }}</strong> {{ ticket.subject }} <span class="muted-text">{{ ticket.status_label }}</span>
                    </button>
                    <p v-if="ticketQuery && !ticketMatches.length" class="muted-text">{{ t("No tickets match.") }}</p>
                </div>
                <label v-if="draft.has_thread" class="check"><input v-model="isWholeThread" type="checkbox"> {{ t("Add the whole thread (only messages the ticket does not have yet)") }}</label>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button v-if="mustConfirm" type="button" class="button primary" @click="isCopyConfirmed = true">{{ t("Copy and continue") }}</button>
                <button v-else type="button" class="button primary" :disabled="!canSave" @click="save">{{ isBusy ? t("Saving…") : title }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.confirm-copy,
.asked-by {
    margin: 0;
}

.confirm-copy {
    font-size: 14px;
}

.row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.dialog .check {
    flex-direction: row;
    align-items: center;
    gap: 8px;
    font-weight: 400;
}

.pictures {
    margin: 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
}

.pictures li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.pictures span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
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
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 10%, var(--surface));
}
</style>
