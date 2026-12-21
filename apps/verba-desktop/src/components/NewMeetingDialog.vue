<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { createMeeting } from "../api/calls"
import { firstProblemOf } from "../api/verba"
import { t, tp } from "../i18n"
import { faCheck, faLink, faTimes, faVideo } from "../icons"
import { joinMeetingByCode, rememberMadeMeeting } from "../state/calls"
import { isOnline, isQuiet, verba, personName } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const emit = defineEmits<{ close: [] }>()

const SUGGESTIONS_SHOWN = 5

const nameInput = ref<HTMLInputElement | null>(null)
const title = ref("")
const personQuery = ref("")
const pickedIds = ref<number[]>([])
const meeting = ref<{ url: string, code: string } | null>(null)
const isCopied = ref(false)
const isBusy = ref<"copy" | "start" | null>(null)
const problem = ref<string | null>(null)

const others = computed(() => verba.coworkers.filter((coworker) => coworker.id !== verba.myId))
const picked = computed(() => pickedIds.value.map((id) => others.value.find((coworker) => coworker.id === id)).filter((coworker) => !!coworker))
const candidates = computed(() => {
    const text = personQuery.value.trim().toLowerCase()
    const pool = others.value.filter((coworker) => !pickedIds.value.includes(coworker.id))
    if (text) {
        return pool.filter((coworker) => coworker.name.toLowerCase().includes(text)).slice(0, SUGGESTIONS_SHOWN)
    }
    return [...pool].sort((first, second) => Number(!!second.is_close) - Number(!!first.is_close) || Number(isOnline(second.id)) - Number(isOnline(first.id)) || (second.last_active_at ?? 0) - (first.last_active_at ?? 0)).slice(0, SUGGESTIONS_SHOWN)
})
const ringText = computed(() => (picked.value.length ? tp("1 person will be rung when the meeting starts.", ":count people will be rung when the meeting starts.", picked.value.length) : ""))

function presenceOf(id: number) {
    return isQuiet(id) ? t("Do not disturb") : isOnline(id) ? t("Active") : t("Offline")
}

function add(id: number) {
    pickedIds.value = [...pickedIds.value, id]
    personQuery.value = ""
}

const remove = (id: number) => (pickedIds.value = pickedIds.value.filter((pickedId) => pickedId !== id))

async function ensureMeeting() {
    if (!meeting.value) {
        meeting.value = await createMeeting(title.value.trim() || undefined)
        rememberMadeMeeting(meeting.value.code)
    }
    return meeting.value
}

async function copyLink() {
    isBusy.value = "copy"
    problem.value = null
    try {
        const made = await ensureMeeting()
        await navigator.clipboard.writeText(made.url).catch(() => undefined)
        isCopied.value = true
        setTimeout(() => (isCopied.value = false), 2000)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = null
    }
}

async function start() {
    isBusy.value = "start"
    problem.value = null
    try {
        const made = await ensureMeeting()
        await joinMeetingByCode(made.code, pickedIds.value, title.value.trim() || undefined)
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = null
    }
}

function onPersonKeydown(event: KeyboardEvent) {
    if (event.key === "Enter" && candidates.value[0]) {
        event.preventDefault()
        add(candidates.value[0].id)
    } else if (event.key === "Backspace" && !personQuery.value && pickedIds.value.length) {
        pickedIds.value = pickedIds.value.slice(0, -1)
    }
}

onMounted(() => nameInput.value?.focus())
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog meeting" role="dialog" :aria-label="t('New meeting')">
            <header class="head">
                <div>
                    <h2>{{ t("New meeting") }}</h2>
                    <p class="hint">{{ t("Name it, add people, then start now or share a link.") }}</p>
                </div>
                <button type="button" class="icon-button" :aria-label="t('Close')" @click="emit('close')"><Icon :icon="faTimes" /></button>
            </header>

            <label class="field">
                <span>{{ t("Meeting name") }}</span>
                <input ref="nameInput" v-model="title" maxlength="120" :placeholder="t('e.g. Supplier catch-up')" :disabled="!!meeting">
            </label>

            <div class="field">
                <span>{{ t("People to ring") }}</span>
                <div class="people-box">
                    <span v-for="person in picked" :key="person!.id" class="picked">
                        <PersonAvatar :name="personName(person!.id, person!.name)" :url="person!.avatar?.original" :colour-id="person!.id" :size="18" :radius="5" />
                        {{ personName(person!.id, person!.name) }}
                        <button type="button" :aria-label="t('Remove :name', { name: personName(person!.id, person!.name) })" @click="remove(person!.id)"><Icon :icon="faTimes" /></button>
                    </span>
                    <input v-model="personQuery" :placeholder="picked.length ? t('Add someone else…') : t('Find a colleague…')" :aria-label="t('Find a colleague')" @keydown="onPersonKeydown">
                </div>
            </div>

            <div v-if="candidates.length" class="suggestions">
                <p class="label">{{ personQuery.trim() ? t("Matches") : t("Suggestions") }}</p>
                <div v-for="person in candidates" :key="person.id" class="person">
                    <PersonAvatar :name="personName(person.id, person.name)" :url="person.avatar?.original" :colour-id="person.id" :size="36" :radius="9" />
                    <span class="person-text">
                        <strong>{{ personName(person.id, person.name) }}</strong>
                        <span :class="{ active: isOnline(person.id) }">{{ presenceOf(person.id) }}</span>
                    </span>
                    <button type="button" class="button" @click="add(person.id)">{{ t("Add") }}</button>
                </div>
            </div>
            <p v-else-if="personQuery.trim()" class="hint">{{ t("Nobody by that name.") }}</p>

            <p v-if="ringText" class="ring">{{ ringText }}</p>
            <p v-if="problem" class="problem">{{ problem }}</p>

            <footer class="actions">
                <button type="button" class="button" :disabled="!!isBusy" @click="copyLink"><Icon :icon="isCopied ? faCheck : faLink" /> {{ isCopied ? t("Link copied") : t("Copy link") }}</button>
                <button type="button" class="button primary start" :disabled="!!isBusy" @click="start"><Icon :icon="faVideo" /> {{ isBusy === "start" ? t("Starting…") : t("Start meeting") }}</button>
            </footer>
        </section>
    </div>
</template>

<style scoped>
.meeting {
    width: min(500px, 94vw);
    gap: 14px;
}

.head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}

.hint {
    margin: 4px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 13px;
    font-weight: 700;
}

.people-box {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    padding: 5px 8px;
    border: 1px solid var(--chat-line-strong);
    border-radius: var(--radius);
    background: var(--surface);
    transition: border-color 0.12s, box-shadow 0.12s;
}

.people-box:focus-within {
    border-color: var(--desk-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.people-box input {
    flex: 1;
    min-width: 140px;
    border: 0;
    outline: none;
    box-shadow: none;
    padding: 4px;
    background: transparent;
    font-weight: 400;
}

.picked {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 2px 4px 2px 3px;
    border-radius: 6px;
    background: color-mix(in srgb, var(--desk-accent) 14%, var(--surface));
    font-size: 13px;
    font-weight: 700;
    animation: badge-in 0.18s var(--ease-out);
}

.picked button {
    width: 18px;
    height: 18px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--chat-muted);
    font-size: 10px;
}

.picked button:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.suggestions {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.label {
    margin: 0 0 4px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.02em;
    color: var(--chat-muted);
}

.person {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 6px 4px;
    border-radius: 8px;
    animation: fade-up 0.18s var(--ease-out);
}

.person:hover {
    background: var(--surface-soft);
}

.person-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    font-size: 13px;
    color: var(--chat-muted);
}

.person-text strong {
    font-size: 14px;
    color: var(--chat-text);
}

.person-text .active {
    color: #2bac76;
}

.ring {
    margin: 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.actions {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-top: 4px;
}

.actions .button {
    height: 38px;
    padding: 0 16px;
}

.start {
    min-width: 160px;
}
</style>
