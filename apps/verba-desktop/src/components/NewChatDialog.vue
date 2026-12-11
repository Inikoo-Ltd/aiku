<script setup lang="ts">
import { computed, ref } from "vue"
import { firstProblemOf } from "../api/verba"
import { t } from "../i18n"
import { startChatWith, verba, personName } from "../state/verba"
import { faCheck, faTimes } from "../icons"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const emit = defineEmits<{ close: [] }>()

const query = ref("")
const chosenIds = ref<number[]>([])
const groupName = ref("")
const isBusy = ref(false)
const problem = ref<string | null>(null)

const matches = computed(() => {
    const text = query.value.trim().toLowerCase()
    return verba.coworkers.filter((coworker) => coworker.id !== verba.myId && (!text || coworker.name.toLowerCase().includes(text))).slice(0, 50)
})

const isGroup = computed(() => chosenIds.value.length > 1)
const chosen = computed(() => chosenIds.value.map((id) => verba.coworkers.find((coworker) => coworker.id === id)).filter((coworker) => !!coworker))

function toggle(id: number) {
    chosenIds.value = chosenIds.value.includes(id) ? chosenIds.value.filter((chosen) => chosen !== id) : [...chosenIds.value, id]
}

async function start() {
    if (!chosenIds.value.length) {
        return
    }
    isBusy.value = true
    problem.value = null
    try {
        await startChatWith([verba.myId, ...chosenIds.value], isGroup.value ? groupName.value.trim() || undefined : undefined)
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
        <section class="dialog" role="dialog" >
            <h2>{{ t("Verb with someone") }}</h2>
            <p class="muted-text intro">{{ t("Pick one person for a Verb, or a few for a group chat.") }}</p>
            <input v-model="query" :placeholder="t('Find people')" :aria-label="t('Find people')" autofocus>
            <div v-if="chosen.length" class="chips">
                <button v-for="person in chosen" :key="person!.id" type="button" class="chip" :title="t('Remove :name', { name: personName(person!.id, person!.name) })" @click="toggle(person!.id)">
                    <PersonAvatar :name="personName(person!.id, person!.name)" :url="person!.avatar?.original" :colour-id="person!.id" :size="20" :radius="999" />
                    <span>{{ personName(person!.id, person!.name) }}</span>
                    <Icon :icon="faTimes" />
                </button>
            </div>
            <div class="people" role="listbox" aria-multiselectable="true">
                <button v-for="coworker in matches" :key="coworker.id" type="button" class="person" role="option" :aria-selected="chosenIds.includes(coworker.id)" :class="{ chosen: chosenIds.includes(coworker.id) }" @click="toggle(coworker.id)">
                    <PersonAvatar :name="personName(coworker.id, coworker.name)" :url="coworker.avatar?.original_2x ?? coworker.avatar?.original" :colour-id="coworker.id" :size="30" :radius="999" />
                    <span class="name">{{ personName(coworker.id, coworker.name) }}</span>
                    <span class="check" aria-hidden="true"><Icon v-if="chosenIds.includes(coworker.id)" :icon="faCheck" /></span>
                </button>
                <p v-if="!matches.length" class="muted-text">{{ t("Nobody matches.") }}</p>
            </div>
            <label v-if="isGroup">{{ t("Group name (optional)") }}<input v-model="groupName" :placeholder="t('e.g. Returns team')"></label>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="button primary" :disabled="!chosenIds.length || isBusy" @click="start">{{ isGroup ? t("Start group chat") : t("Start Verb") }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.people {
    max-height: 300px;
    overflow: auto;
    display: flex;
    flex-direction: column;
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    padding: 4px;
}

.intro {
    margin: -6px 0 0;
    font-size: 13px;
}

.chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 8px 3px 3px;
    border: 1px solid color-mix(in srgb, var(--desk-accent) 40%, transparent);
    border-radius: 999px;
    background: color-mix(in srgb, var(--desk-accent) 12%, transparent);
    color: var(--chat-text);
    font-size: 13px;
    font-weight: 600;
}

.chip .verba-icon {
    font-size: 11px;
    opacity: 0.7;
}

.chip:hover .verba-icon {
    opacity: 1;
}

.person {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 6px 8px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--chat-text);
    font-size: 14px;
    text-align: left;
    cursor: pointer;
}

.person:hover {
    background: var(--surface-soft);
}

.person.chosen {
    background: color-mix(in srgb, var(--desk-accent) 12%, transparent);
}

.person .name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.check {
    flex: none;
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border: 1.5px solid var(--chat-line-strong);
    border-radius: 999px;
    color: #ffffff;
    font-size: 11px;
    transition: background-color 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
}

.person.chosen .check {
    border-color: var(--desk-accent);
    background: var(--desk-accent);
}
</style>
