<script setup lang="ts">
import { onMounted, ref } from "vue"
import { t, tp } from "../i18n"
import { archiveLeaverChats, firstProblemOf, loadLeaversWithChats, type LeaverWithChats } from "../api/verba"
import { personName } from "../state/verba"
import PromptDialog from "./PromptDialog.vue"

const emit = defineEmits<{ saved: [message: string], problem: [message: string] }>()
const leavers = ref<LeaverWithChats[] | null>(null)
const confirming = ref<LeaverWithChats | null>(null)
const archivingId = ref<number | null>(null)

const chatsLine = (leaver: LeaverWithChats) => [
    leaver.direct_chats ? tp("1 direct chat", ":count direct chats", leaver.direct_chats) : null,
    leaver.group_chats ? tp("1 group chat or V·Desk", ":count group chats or V·Desks", leaver.group_chats) : null,
].filter(Boolean).join(" · ")

async function load() {
    try {
        leavers.value = await loadLeaversWithChats()
    } catch (error) {
        leavers.value = []
        emit("problem", firstProblemOf(error))
    }
}

async function archive(leaver: LeaverWithChats) {
    confirming.value = null
    archivingId.value = leaver.id
    try {
        await archiveLeaverChats(leaver.id)
        leavers.value = (leavers.value ?? []).filter((candidate) => candidate.id !== leaver.id)
        emit("saved", t("The chats of :name are archived.", { name: personName(leaver.id, leaver.name) }))
    } catch (error) {
        emit("problem", firstProblemOf(error))
    } finally {
        archivingId.value = null
    }
}

onMounted(load)
</script>

<template>
    <section class="leavers">
        <h2>{{ t("Chats of people who left") }}</h2>
        <p class="hint">{{ t("People whose aiku account is switched off but who still have chats. Archiving hides their direct chats for everyone in them and takes them off group chats and V·Desks. No message is deleted.") }}</p>
        <p v-if="leavers === null" class="muted-text">{{ t("Loading…") }}</p>
        <p v-else-if="!leavers.length" class="muted-text">{{ t("Nobody who left still has chats.") }}</p>
        <ul v-else>
            <li v-for="leaver in leavers" :key="leaver.id">
                <span class="who">
                    <strong>{{ personName(leaver.id, leaver.name) }}</strong>
                    <span class="muted-text">@{{ leaver.username }} · {{ chatsLine(leaver) }}</span>
                </span>
                <button type="button" class="button danger" :disabled="archivingId !== null" @click="confirming = leaver">{{ archivingId === leaver.id ? t("Archiving…") : t("Archive chats") }}</button>
            </li>
        </ul>
        <PromptDialog
            v-if="confirming"
            :title="t('Archive the chats of :name?', { name: personName(confirming.id, confirming.name) })"
            :action-label="t('Archive chats')"
            danger
            :fields="[]"
            :note="t('Their direct chats leave everyone\'s list, and they leave every group chat and V·Desk they are still in. A new message in a direct chat brings it back.')"
            @close="confirming = null"
            @submit="archive(confirming)"
        />
    </section>
</template>

<style scoped>
.leavers {
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: 560px;
}

h2 {
    margin: 0 0 6px;
    font-size: 20px;
    font-weight: 900;
    letter-spacing: -0.01em;
}

.hint {
    margin: -4px 0 2px;
    font-size: 13px;
    color: var(--chat-muted);
}

ul {
    display: flex;
    flex-direction: column;
    margin: 0;
    padding: 0;
    list-style: none;
}

li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--chat-line);
}

.who {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.who .muted-text {
    font-size: 12px;
}

.button {
    flex-shrink: 0;
}
</style>
