<script setup lang="ts">
import { computed, ref } from "vue"
import type { Message } from "../api/types"
import { firstProblemOf } from "../api/verba"
import { conversationTitle, forward, verba } from "../state/verba"
import { t } from "../i18n"

const props = defineProps<{ message: Message }>()
const emit = defineEmits<{ close: [], done: [title: string] }>()

const query = ref("")
const problem = ref<string | null>(null)
const isBusy = ref(false)

const targets = computed(() => {
    const text = query.value.trim().toLowerCase()
    return verba.conversations.filter((conversation) => !text || conversationTitle(conversation).toLowerCase().includes(text)).slice(0, 40)
})

async function send(ulid: string, title: string) {
    isBusy.value = true
    problem.value = null
    try {
        await forward(props.message, ulid)
        emit("done", title)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="t('Forward')">
            <h2>{{ t("Forward to…") }}</h2>
            <p class="muted-text">{{ t("It arrives marked Forwarded, without who wrote it.") }}</p>
            <input v-model="query" :placeholder="t('Find a chat')" :aria-label="t('Find a chat')" autofocus>
            <div class="targets">
                <button v-for="conversation in targets" :key="conversation.ulid" type="button" :disabled="isBusy" @click="send(conversation.ulid, conversationTitle(conversation))">{{ conversationTitle(conversation) }}</button>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions"><button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button></div>
        </section>
    </div>
</template>

<style scoped>
.targets {
    max-height: 300px;
    overflow: auto;
    display: flex;
    flex-direction: column;
}

.targets button {
    border: 0;
    background: transparent;
    text-align: left;
    padding: 8px 10px;
    border-radius: 6px;
    font-size: 14px;
}

.targets button:hover {
    background: var(--surface-soft);
}
</style>
