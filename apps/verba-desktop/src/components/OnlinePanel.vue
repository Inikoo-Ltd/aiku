<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue"
import { firstProblemOf } from "../api/verba"
import { t, tp } from "../i18n"
import { faPhone, faSearch, faTimes, faVideo } from "../icons"
import { startCallIn } from "../state/calls"
import { groupByOrganisation, onlinePeople, setOnlinePanelOpen } from "../state/onlinePeople"
import { startChatWith, verba, personName } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const props = defineProps<{ floating: boolean }>()

const panel = ref<HTMLElement | null>(null)
const query = ref("")
const problem = ref<string | null>(null)

const groups = computed(() => groupByOrganisation(onlinePeople.value, query.value))
const matching = computed(() => groups.value.reduce((total, group) => total + group.people.length, 0))
const canCall = computed(() => !!verba.settings?.calls_enabled)

const summary = computed(() => {
    if (query.value.trim()) {
        return t(":count of :total online match", { count: matching.value, total: onlinePeople.value.length })
    }
    return t(":people in :organisations", {
        people: tp(":count person", ":count people", matching.value),
        organisations: tp(":count organisation", ":count organisations", groups.value.length),
    })
})

async function messagePerson(userId: number) {
    problem.value = null
    await startChatWith([verba.myId, userId]).catch((error) => (problem.value = firstProblemOf(error)))
}

async function callPerson(userId: number, kind: "voice" | "video") {
    problem.value = null
    try {
        await startChatWith([verba.myId, userId])
        const target = verba.active
        if (target?.kind === "verba") {
            await startCallIn(target.ulid, kind)
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function closeOnOutsideClick(event: PointerEvent) {
    const target = event.target as Element | null
    if (!props.floating || !target || panel.value?.contains(target) || target.closest("[data-online-toggle]")) {
        return
    }
    setOnlinePanelOpen(false)
}

onMounted(() => document.addEventListener("pointerdown", closeOnOutsideClick, true))
onBeforeUnmount(() => document.removeEventListener("pointerdown", closeOnOutsideClick, true))
</script>

<template>
    <aside ref="panel" class="online-panel" :class="{ floating }" :aria-label="t('Online now')">
        <header class="head">
            <h2>{{ t("Online now") }}</h2>
            <button type="button" class="close" :title="t('Close')" :aria-label="t('Close')" @click="setOnlinePanelOpen(false)"><Icon :icon="faTimes" /></button>
        </header>

        <label class="find">
            <Icon :icon="faSearch" />
            <input v-model="query" type="search" :placeholder="t('Find a person or organisation')" :aria-label="t('Find a person or organisation')">
        </label>
        <p class="summary">{{ summary }}</p>

        <div class="list">
            <p v-if="!matching" class="empty">
                {{ onlinePeople.length || query.trim() ? t("Nobody online matches. People who are away or offline are not listed here; use Search Verba to find them.") : t("Nobody else is online right now.") }}
            </p>
            <section v-for="group in groups" :key="group.key" class="group">
                <h3><span class="organisation">{{ group.name ?? t("No organisation") }}</span><span class="count">{{ group.people.length }}</span></h3>
                <div v-for="person in group.people" :key="person.id" class="person">
                    <button type="button" class="person-main" :title="t('Message :name', { name: personName(person.id, person.name) })" @click="messagePerson(person.id)">
                        <span class="avatar"><PersonAvatar :name="personName(person.id, person.name)" :url="person.avatar?.original" :colour-id="person.id" :size="28" /><span class="presence" /></span>
                        <span class="name">{{ personName(person.id, person.name) }}</span>
                    </button>
                    <template v-if="canCall">
                        <button type="button" class="tool" :title="t('Call :name', { name: personName(person.id, person.name) })" :aria-label="t('Call :name', { name: personName(person.id, person.name) })" @click="callPerson(person.id, 'voice')"><Icon :icon="faPhone" /></button>
                        <button type="button" class="tool" :title="t('Video call :name', { name: personName(person.id, person.name) })" :aria-label="t('Video call :name', { name: personName(person.id, person.name) })" @click="callPerson(person.id, 'video')"><Icon :icon="faVideo" /></button>
                    </template>
                </div>
            </section>
        </div>

        <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
    </aside>
</template>

<style scoped>
.online-panel {
    width: 320px;
    flex: none;
    min-height: 0;
    display: flex;
    flex-direction: column;
    border-left: 1px solid var(--chat-line);
    background: var(--surface);
    color: var(--chat-text);
}

.online-panel.floating {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    z-index: 30;
    box-shadow: -12px 0 32px rgb(0 0 0 / 0.16);
    animation: slide-in 0.16s ease-out;
}

@keyframes slide-in {
    from {
        transform: translateX(24px);
        opacity: 0;
    }
}

.head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 12px 8px 16px;
}

h2 {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
}

.close,
.tool {
    width: 28px;
    height: 28px;
    flex: none;
    display: grid;
    place-items: center;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    cursor: pointer;
}

.close:hover,
.tool:hover,
.tool:focus-visible {
    background: var(--surface-hover);
    color: var(--desk-accent);
}

.find {
    margin: 0 16px;
    height: 32px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    color: var(--chat-muted);
}

.find:focus-within {
    border-color: var(--desk-accent);
}

.find input {
    flex: 1;
    min-width: 0;
    border: none;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font: inherit;
    font-size: 13px;
}

.summary {
    margin: 8px 16px 6px;
    color: var(--chat-muted);
    font-size: 12px;
}

.list {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding-bottom: 12px;
}

.empty {
    margin: 12px 16px;
    color: var(--chat-muted);
    font-size: 13px;
    line-height: 1.45;
}

h3 {
    position: sticky;
    top: 0;
    z-index: 1;
    margin: 0;
    padding: 8px 16px 6px;
    display: flex;
    align-items: baseline;
    gap: 8px;
    background: var(--surface);
    color: var(--chat-muted);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.organisation {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.count {
    font-weight: 600;
}

.person {
    margin: 0 8px;
    padding: 4px 8px;
    display: flex;
    align-items: center;
    gap: 2px;
    border-radius: 8px;
}

.person:hover,
.person:focus-within {
    background: var(--surface-hover);
}

.person .tool {
    visibility: hidden;
}

.person:hover .tool,
.person:focus-within .tool {
    visibility: visible;
}

.person-main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0;
    border: none;
    background: none;
    color: inherit;
    font: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.avatar {
    position: relative;
    display: inline-flex;
    flex: none;
}

.presence {
    position: absolute;
    right: -1px;
    bottom: -1px;
    width: 10px;
    height: 10px;
    border: 2px solid var(--surface);
    border-radius: 50%;
    background: #22c55e;
}

.name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.problem {
    margin: 0;
    padding: 10px 16px;
    border-top: 1px solid var(--chat-line);
    color: #dc2626;
    font-size: 12px;
}
</style>
