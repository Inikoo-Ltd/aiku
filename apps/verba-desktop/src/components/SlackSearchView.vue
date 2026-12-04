<script setup lang="ts">
import { computed, ref } from "vue"
import type { Avatar, SlackSearchHit } from "../api/types"
import { firstProblemOf, searchSlack, searchSlackPeople } from "../api/verba"
import { faSearch } from "../icons"
import { dayOf, timeOf } from "../state/messageText"
import { slackNodesText } from "../state/mrkdwn"
import { allDesks, deskTitle, jumpToSlackMessage } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const query = ref("")
const channelId = ref<number | null>(null)
const personQuery = ref("")
const person = ref<{ slack_id: string, name: string } | null>(null)
const personMatches = ref<{ slack_id: string, name: string }[]>([])
const from = ref("")
const to = ref("")
const hasFile = ref(false)
const hits = ref<SlackSearchHit[]>([])
const nextCursor = ref<string | null>(null)
const isSearching = ref(false)
const problem = ref<string | null>(null)
const hasSearched = ref(false)

const desks = computed(() => [...allDesks.value].sort((first, second) => deskTitle(first).localeCompare(deskTitle(second))))

let personTimer: ReturnType<typeof setTimeout> | undefined
function onPersonInput() {
    clearTimeout(personTimer)
    person.value = null
    personTimer = setTimeout(async () => {
        personMatches.value = personQuery.value.trim().length >= 2 ? await searchSlackPeople(personQuery.value.trim()).catch(() => []) : []
    }, 250)
}

function choosePerson(match: { slack_id: string, name: string }) {
    person.value = match
    personQuery.value = match.name
    personMatches.value = []
}

async function search(more = false) {
    if (!query.value.trim()) {
        return
    }
    isSearching.value = true
    problem.value = null
    try {
        const page = await searchSlack({ q: query.value.trim(), channel: channelId.value, person: person.value?.slack_id, from: from.value || null, to: to.value || null, hasFile: hasFile.value, cursor: more ? nextCursor.value : null })
        if (page.too_short) {
            problem.value = "Type at least a few letters to search."
        }
        hits.value = more ? [...hits.value, ...page.data] : page.data
        nextCursor.value = page.next_cursor
        hasSearched.value = true
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isSearching.value = false
    }
}

const textOf = (hit: SlackSearchHit) => hit.text || slackNodesText(hit.segments)
const avatarOf = (hit: SlackSearchHit) => {
    const avatar = hit.author?.avatar
    return typeof avatar === "string" ? avatar : (avatar as Avatar | null | undefined)?.original ?? null
}
</script>

<template>
    <main class="search-view">
        <h1>Search V·Desks</h1>
        <form class="filters" @submit.prevent="search()">
            <label class="query"><Icon :icon="faSearch" /><input v-model="query" placeholder="Search V·Desks messages" aria-label="Search V·Desks messages" autofocus></label>
            <label>In
                <select v-model="channelId">
                    <option :value="null">Every V·Desk</option>
                    <option v-for="desk in desks" :key="desk.id" :value="desk.id">{{ deskTitle(desk) }}</option>
                </select>
            </label>
            <label class="person-field">From
                <input v-model="personQuery" placeholder="Anyone" @input="onPersonInput">
                <span v-if="personMatches.length" class="menu person-menu">
                    <button v-for="match in personMatches" :key="match.slack_id" type="button" @click="choosePerson(match)">{{ match.name }}</button>
                </span>
            </label>
            <label>After<input v-model="from" type="date"></label>
            <label>Before<input v-model="to" type="date"></label>
            <label class="check"><input v-model="hasFile" type="checkbox"> Has a file</label>
            <button type="submit" class="button primary" :disabled="!query.trim() || isSearching">{{ isSearching ? "Searching…" : "Search" }}</button>
        </form>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div class="hits">
            <button v-for="hit in hits" :key="`${hit.channel.id}-${hit.ts}`" type="button" class="hit" @click="jumpToSlackMessage(hit.channel.id, hit.ts)">
                <PersonAvatar :name="hit.author?.name ?? 'Slack'" :url="avatarOf(hit)" :size="32" />
                <span class="hit-text">
                    <span><strong>{{ hit.author?.name ?? "Slack" }}</strong> <span class="muted-text">in # {{ hit.channel.name }}{{ hit.is_reply ? " · in a thread" : "" }}</span></span>
                    <span>{{ textOf(hit) }}</span>
                </span>
                <span class="muted-text when">{{ dayOf(hit.sent_at) }} {{ timeOf(hit.sent_at) }}</span>
            </button>
            <p v-if="hasSearched && !hits.length && !problem" class="muted-text">Nothing found.</p>
            <button v-if="nextCursor" type="button" class="button" :disabled="isSearching" @click="search(true)">Show more</button>
        </div>
    </main>
</template>

<style scoped>
.search-view {
    flex: 1;
    min-width: 0;
    overflow: auto;
    padding: 24px 32px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    background: #fbfafc;
}

h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 900;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
}

.filters label {
    display: flex;
    flex-direction: column;
    gap: 3px;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
}

.filters input,
.filters select {
    border: 1px solid #d0cfd6;
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 14px;
    font-weight: 400;
    background: #ffffff;
    color: var(--chat-text);
}

.query {
    flex: 1 1 280px;
    flex-direction: row !important;
    align-items: center;
    gap: 8px !important;
    border: 1px solid #d0cfd6;
    border-radius: 8px;
    padding: 0 10px;
    background: #ffffff;
}

.query input {
    border: 0 !important;
    flex: 1;
    outline: none;
}

.person-field {
    position: relative;
}

.person-menu {
    top: 100%;
    left: 0;
}

.check {
    flex-direction: row !important;
    align-items: center;
    gap: 6px !important;
    padding-bottom: 8px;
}

.hits {
    display: flex;
    flex-direction: column;
    gap: 4px;
    max-width: 900px;
}

.hit {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    text-align: left;
    border: 1px solid transparent;
    background: #ffffff;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 14px;
}

.hit:hover {
    border-color: #e6e3ec;
}

.hit-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    overflow-wrap: anywhere;
}

.when {
    white-space: nowrap;
}
</style>
