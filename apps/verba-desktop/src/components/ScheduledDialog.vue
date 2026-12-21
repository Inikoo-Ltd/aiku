<script setup lang="ts">
import { onMounted, ref } from "vue"
import type { ScheduledMessage } from "../api/types"
import { cancelScheduled, firstProblemOf, loadScheduled, rescheduleMessage, sendScheduledNow, isPlainForPeople } from "../api/verba"
import { t } from "../i18n"
import { serverDateTime } from "../state/localTime"
import TimeDialog from "./TimeDialog.vue"

const emit = defineEmits<{ close: [] }>()

const scheduled = ref<ScheduledMessage[]>([])
const isLoading = ref(true)
const problem = ref<string | null>(null)
const rescheduling = ref<ScheduledMessage | null>(null)

async function load() {
    try {
        scheduled.value = (await loadScheduled()).filter((item) => item.state === "pending" || item.state === "failed")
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
        await load()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const editing = ref<{ item: ScheduledMessage, text: string } | null>(null)

function saveText() {
    const edited = editing.value
    editing.value = null
    if (edited?.text.trim()) {
        void run(() => rescheduleMessage(edited.item.id, edited.item.send_at_local, edited.text.trim()))
    }
}

function reschedule(date: Date) {
    const item = rescheduling.value
    rescheduling.value = null
    if (item) {
        void run(() => rescheduleMessage(item.id, serverDateTime(date)))
    }
}

onMounted(load)
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="t('Scheduled messages')">
            <h2>{{ t("Scheduled messages") }}</h2>
            <p v-if="isLoading" class="muted-text">{{ t("Loading…") }}</p>
            <p v-else-if="!scheduled.length" class="muted-text">{{ t("Nothing is waiting to be sent.") }}</p>
            <article v-for="item in scheduled" :key="item.id" class="item">
                <div><strong>{{ item.target.name }}</strong> · <span class="muted-text">{{ item.send_at_local }}</span></div>
                <textarea v-if="editing?.item.id === item.id" v-model="editing.text" rows="4" :maxlength="item.target.kind === 'slack' ? 40000 : 5000" :aria-label="t('Message')" autofocus />
                <p v-else class="text">{{ item.text }}</p>
                <p v-if="item.state === 'failed'" class="problem">{{ t("Not sent: :reason", { reason: item.failure_reason && isPlainForPeople(item.failure_reason) ? item.failure_reason : t("Something went wrong") }) }}</p>
                <div v-if="editing?.item.id === item.id" class="actions">
                    <button type="button" class="button primary" :disabled="!editing.text.trim()" @click="saveText">{{ t("Save") }}</button>
                    <button type="button" class="button" @click="editing = null">{{ t("Cancel") }}</button>
                </div>
                <div v-else class="actions">
                    <button v-if="item.state === 'pending'" type="button" class="button" @click="run(() => sendScheduledNow(item.id))">{{ t("Send now") }}</button>
                    <button v-if="item.state === 'pending' && !item.has_mentions" type="button" class="button" @click="editing = { item, text: item.text }">{{ t("Edit message") }}</button>
                    <button v-if="item.state === 'pending'" type="button" class="button" @click="rescheduling = item">{{ t("Change time") }}</button>
                    <button type="button" class="button danger" @click="run(() => cancelScheduled(item.id))">{{ t("Delete") }}</button>
                </div>
            </article>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions"><button type="button" class="button" @click="emit('close')">{{ t("Close") }}</button></div>
        </section>
        <TimeDialog v-if="rescheduling" :title="t('Change the time')" :action-label="t('Save')" :initial="new Date(rescheduling.send_at)" @choose="reschedule" @close="rescheduling = null" />
    </div>
</template>

<style scoped>
.item {
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 10px;
    font-size: 14px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.text {
    margin: 0;
    white-space: pre-wrap;
}

.actions {
    display: flex;
    gap: 6px;
}
</style>
