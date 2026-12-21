<script setup lang="ts">
import { computed, ref } from "vue"
import type { SlackWrite } from "../api/types"
import { addPeopleToDesk, firstProblemOf } from "../api/verba"
import { t } from "../i18n"
import { faTimes } from "../icons"
import { personName } from "../state/verba"
import Icon from "./Icon.vue"

type DeskPerson = NonNullable<SlackWrite["people"]>[number]

const props = defineProps<{ channelId: number, channelName: string, people: DeskPerson[] }>()
const emit = defineEmits<{ close: [], done: [] }>()

const SUGGESTIONS_SHOWN = 8

const query = ref("")
const picked = ref<DeskPerson[]>([])
const isBusy = ref(false)
const problem = ref<string | null>(null)

const shownName = (person: DeskPerson) => (person.user_id ? personName(person.user_id, person.label) : person.label)
const suggestions = computed(() => {
    const text = query.value.trim().toLowerCase()
    const chosen = new Set(picked.value.map((person) => person.id))
    return text ? props.people.filter((person) => !person.id.startsWith("!") && !chosen.has(person.id) && [person.label, shownName(person)].some((name) => name.toLowerCase().includes(text))).slice(0, SUGGESTIONS_SHOWN) : []
})

function pick(person: DeskPerson) {
    picked.value = [...picked.value, person]
    query.value = ""
}

async function add() {
    if (!picked.value.length || isBusy.value) {
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        await addPeopleToDesk(props.channelId, picked.value.map((person) => person.id))
        emit("done")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <form class="dialog" role="dialog" :aria-label="t('Add people to #:channel', { channel: channelName })" @submit.prevent="suggestions[0] && query ? pick(suggestions[0]) : add()">
            <h2>{{ t("Add people to #:channel", { channel: channelName }) }}</h2>
            <div v-if="picked.length" class="picked">
                <button v-for="person in picked" :key="person.id" type="button" :aria-label="t('Remove :name', { name: shownName(person) })" @click="picked = picked.filter((other) => other.id !== person.id)">{{ shownName(person) }} <Icon :icon="faTimes" /></button>
            </div>
            <label><span>{{ t("People") }} <span class="required">*</span></span><input v-model="query" :placeholder="t('Type a name')" autofocus></label>
            <div v-if="suggestions.length" class="suggestions">
                <button v-for="person in suggestions" :key="person.id" type="button" @click="pick(person)">{{ shownName(person) }}</button>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" :disabled="!picked.length || isBusy" @click="add">{{ isBusy ? t("Saving…") : t("Add people") }}</button>
            </div>
        </form>
    </div>
</template>

<style scoped>
.picked {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.picked button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: transparent;
    color: inherit;
    font-size: 13px;
}

.suggestions {
    display: flex;
    flex-direction: column;
}

.suggestions button {
    padding: 7px 10px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    font-size: 14px;
    text-align: left;
}

.suggestions button:hover {
    background: var(--surface-soft);
}
</style>
