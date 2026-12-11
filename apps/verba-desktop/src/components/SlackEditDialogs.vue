<script setup lang="ts">
import { onMounted, ref } from "vue"
import type { SlackMessage } from "../api/types"
import { deleteSlackMessage, editSlackMessage, firstProblemOf, loadOwnSlackText, loadSlackVersions } from "../api/verba"
import { dayOf, timeOf } from "../state/messageText"
import { t } from "../i18n"
import { slackNodesText } from "../state/mrkdwn"
import { replaceSlackMessage } from "../state/verba"
import { markEveryoneMentions, notifiesEveryone } from "../state/slackMentions"

const props = defineProps<{ mode: "edit" | "remove" | "versions", channelId: number, message: SlackMessage }>()
const emit = defineEmits<{ close: [] }>()

const text = ref("")
const versions = ref<{ id: number, replaced_at: string, nodes: unknown[] }[]>([])
const isBusy = ref(false)
const problem = ref<string | null>(null)

onMounted(async () => {
    try {
        if (props.mode === "edit") {
            text.value = await loadOwnSlackText(props.channelId, props.message.ts)
        } else if (props.mode === "versions") {
            versions.value = await loadSlackVersions(props.channelId, props.message.ts)
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})

async function save() {
    isBusy.value = true
    problem.value = null
    try {
        const updated = props.mode === "edit"
            ? await editSlackMessage(props.channelId, props.message.ts, markEveryoneMentions(text.value.trim()), notifiesEveryone(text.value))
            : await deleteSlackMessage(props.channelId, props.message.ts)
        replaceSlackMessage(props.channelId, updated)
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog">
            <template v-if="mode === 'edit'">
                <h2>{{ t("Edit message") }}</h2>
                <textarea v-model="text" rows="5" :aria-label="t('Message')" autofocus />
            </template>
            <template v-else-if="mode === 'remove'">
                <h2>{{ t("Delete this message?") }}</h2>
                <p class="muted-text">{{ t("It is deleted in Slack for everyone.") }}</p>
            </template>
            <template v-else>
                <h2>{{ t("Edited versions") }}</h2>
                <article v-for="version in versions" :key="version.id" class="version">
                    <span class="muted-text">{{ t("Replaced :day :time", { day: dayOf(version.replaced_at), time: timeOf(version.replaced_at) }) }}</span>
                    <p>{{ slackNodesText(version.nodes) }}</p>
                </article>
                <p v-if="!versions.length && !problem" class="muted-text">{{ t("Loading…") }}</p>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ mode === "versions" ? t("Close") : t("Cancel") }}</button>
                <button v-if="mode === 'edit'" type="button" class="button primary" :disabled="!text.trim() || isBusy" @click="save">{{ t("Save") }}</button>
                <button v-if="mode === 'remove'" type="button" class="button danger" :disabled="isBusy" @click="save">{{ t("Delete") }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.version {
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    padding: 8px 10px;
}

.version p {
    margin: 4px 0 0;
    white-space: pre-wrap;
}
</style>
