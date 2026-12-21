<script setup lang="ts">
import { ref } from "vue"
import type { StaffCall } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { callWindow } from "../desktop/callWindows"
import { t } from "../i18n"
import { faPhone, faTimes } from "../icons"
import { calls, dismissStartedCall, joinStartedCall, startedCallText } from "../state/calls"
import Icon from "./Icon.vue"

const problem = ref<{ ulid: string, text: string } | null>(null)

async function join(call: StaffCall) {
    problem.value = null
    try {
        await joinStartedCall(call)
    } catch (error) {
        problem.value = { ulid: call.ulid, text: firstProblemOf(error) }
    }
}
</script>

<template>
    <div v-if="calls.started.length" class="started">
        <section v-for="call in calls.started" :key="call.ulid" class="card" role="alertdialog" :aria-label="startedCallText(call)">
            <span class="icon"><Icon :icon="faPhone" /></span>
            <span class="text">
                <strong>{{ startedCallText(call) }}</strong>
                <span v-if="call.conversation_name">{{ call.conversation_name }}</span>
                <span v-if="callWindow.isOpen">{{ t("Joining leaves your current call.") }}</span>
                <span v-if="problem?.ulid === call.ulid" class="problem">{{ problem.text }}</span>
            </span>
            <button type="button" class="button primary" @click="join(call)">{{ t("Join") }}</button>
            <button type="button" class="dismiss" :title="t('Dismiss')" :aria-label="t('Dismiss')" @click="dismissStartedCall(call.ulid)"><Icon :icon="faTimes" /></button>
        </section>
    </div>
</template>

<style scoped>
.started {
    position: fixed;
    top: 48px;
    right: 16px;
    z-index: 72;
    display: flex;
    flex-direction: column;
    gap: 8px;
    width: min(360px, calc(100vw - 32px));
}

.card {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border: 1px solid var(--chat-line);
    border-radius: 12px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: 0 12px 32px rgba(17, 12, 34, 0.22);
}

.icon {
    display: grid;
    flex: none;
    place-items: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #1d6b4a;
    color: #ffffff;
}

.text {
    display: flex;
    flex: 1;
    flex-direction: column;
    min-width: 0;
    font-size: 12px;
    color: var(--chat-muted);
}

.text strong {
    font-size: 14px;
    color: var(--chat-text);
}

.dismiss {
    padding: 4px;
    border: 0;
    background: transparent;
    color: var(--chat-muted);
}
</style>
