<script setup lang="ts">
import { computed, ref } from "vue"
import { firstProblemOf } from "../api/verba"
import { startChatWith, verba } from "../state/verba"

const emit = defineEmits<{ close: [] }>()

const query = ref("")
const chosenIds = ref<number[]>([])
const groupName = ref("")
const isBusy = ref(false)
const problem = ref<string | null>(null)

const matches = computed(() => {
    const text = query.value.trim().toLowerCase()
    return verba.coworkers.filter((coworker) => !text || coworker.name.toLowerCase().includes(text)).slice(0, 50)
})

const isGroup = computed(() => chosenIds.value.length > 1)
const chosenNames = computed(() => verba.coworkers.filter((coworker) => chosenIds.value.includes(coworker.id)).map((coworker) => coworker.name))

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
        <section class="dialog" role="dialog" aria-label="Start a chat">
            <h2>Start a chat</h2>
            <input v-model="query" placeholder="Find people" aria-label="Find people" autofocus>
            <p v-if="chosenNames.length" class="muted-text">With {{ chosenNames.join(", ") }}</p>
            <div class="people">
                <label v-for="coworker in matches" :key="coworker.id" class="person">
                    <input type="checkbox" :checked="chosenIds.includes(coworker.id)" @change="toggle(coworker.id)">
                    <span>{{ coworker.name }}</span>
                </label>
                <p v-if="!matches.length" class="muted-text">Nobody matches.</p>
            </div>
            <label v-if="isGroup">Group name (optional)<input v-model="groupName" placeholder="e.g. Returns team"></label>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">Cancel</button>
                <button type="button" class="button primary" :disabled="!chosenIds.length || isBusy" @click="start">{{ isGroup ? "Start group chat" : "Start chat" }}</button>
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

.person {
    flex-direction: row !important;
    align-items: center;
    gap: 10px !important;
    font-weight: 400 !important;
    font-size: 14px !important;
    padding: 6px 8px;
    border-radius: 6px;
}

.person:hover {
    background: var(--surface-soft);
}
</style>
