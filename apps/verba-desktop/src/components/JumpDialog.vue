<script setup lang="ts">
import { computed, ref } from "vue"
import { firstProblemOf } from "../api/verba"
import { allDesks, conversationTitle, deskTitle, openTarget, startChatWith, verba, type ChatTarget } from "../state/verba"

const emit = defineEmits<{ close: [] }>()

interface JumpChoice {
    key: string
    label: string
    hint: string
    go: () => Promise<unknown>
}

const query = ref("")
const highlighted = ref(0)
const problem = ref<string | null>(null)

const open = (target: ChatTarget) => () => openTarget(target)

const choices = computed<JumpChoice[]>(() => {
    const text = query.value.trim().toLowerCase()
    const matches = (label: string) => !text || label.toLowerCase().includes(text)
    const chats = verba.conversations
        .map((conversation) => ({ key: `dm-${conversation.ulid}`, label: conversationTitle(conversation), hint: conversation.context_label ? "V·Ops" : "Verbs", go: open({ kind: "verba", ulid: conversation.ulid }) }))
        .filter((choice) => matches(choice.label))
    const desks = allDesks.value
        .map((desk) => ({ key: `slack-${desk.id}`, label: deskTitle(desk), hint: desk.is_archived ? "Archived" : "V·Desks", go: open({ kind: "slack", id: desk.id }) }))
        .filter((choice) => matches(choice.label))
    const knownNames = new Set(chats.map((choice) => choice.label))
    const people = text
        ? verba.coworkers
            .filter((coworker) => matches(coworker.name) && !knownNames.has(coworker.name))
            .map((coworker) => ({ key: `person-${coworker.id}`, label: coworker.name, hint: "Start a chat", go: () => startChatWith([verba.myId, coworker.id]) }))
        : []
    return [...chats, ...desks, ...people].slice(0, 30)
})

async function choose(choice: JumpChoice | undefined) {
    if (!choice) {
        return
    }
    try {
        await choice.go()
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === "ArrowDown") {
        event.preventDefault()
        highlighted.value = Math.min(highlighted.value + 1, choices.value.length - 1)
    } else if (event.key === "ArrowUp") {
        event.preventDefault()
        highlighted.value = Math.max(highlighted.value - 1, 0)
    } else if (event.key === "Enter") {
        event.preventDefault()
        void choose(choices.value[highlighted.value])
    } else if (event.key === "Escape") {
        emit("close")
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')">
        <section class="dialog jump" role="dialog" aria-label="Jump to a channel or person">
            <input v-model="query" placeholder="Jump to a channel or person…" aria-label="Jump to a channel or person" autofocus @input="highlighted = 0" @keydown="onKeydown">
            <div class="choices" role="listbox">
                <button v-for="(choice, index) in choices" :key="choice.key" type="button" role="option" :aria-selected="index === highlighted" :class="{ highlighted: index === highlighted }" @click="choose(choice)" @mouseenter="highlighted = index">
                    <span>{{ choice.label }}</span><span class="muted-text">{{ choice.hint }}</span>
                </button>
                <p v-if="!choices.length" class="muted-text">No matches</p>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <p class="muted-text">↑↓ to navigate · Enter to open · Esc to close</p>
        </section>
    </div>
</template>

<style scoped>
.jump {
    align-self: start;
    margin-top: 12vh;
}

.jump input {
    border: 2px solid var(--desk-accent);
    font-size: 15px;
    padding: 9px 12px;
}

.choices {
    display: flex;
    flex-direction: column;
    max-height: 360px;
    overflow: auto;
}

.choices button {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    border: 0;
    background: transparent;
    text-align: left;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 14px;
}

.choices button.highlighted {
    background: #3f0e40;
    color: #ffffff;
}

.choices button.highlighted .muted-text {
    color: rgba(255, 255, 255, 0.7);
}
</style>
