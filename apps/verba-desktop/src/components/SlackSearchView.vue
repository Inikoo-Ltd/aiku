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
    <main class="page">
        <div class="page-column">
            <header class="page-head">
                <h1>Search V·Desks</h1>
            </header>
            <form class="search-form" @submit.prevent="search()">
                <label class="query">
                    <Icon :icon="faSearch" />
                    <input v-model="query" placeholder="Search messages in V·Desks" aria-label="Search V·Desks messages" autofocus>
                    <button type="submit" class="button primary" :disabled="!query.trim() || isSearching">{{ isSearching ? "Searching…" : "Search" }}</button>
                </label>
                <div class="filters">
                    <label class="filter">
                        <span>In</span>
                        <select v-model="channelId">
                            <option :value="null">Every V·Desk</option>
                            <option v-for="desk in desks" :key="desk.id" :value="desk.id">{{ deskTitle(desk) }}</option>
                        </select>
                    </label>
                    <label class="filter person-field">
                        <span>From</span>
                        <input v-model="personQuery" placeholder="Anyone" @input="onPersonInput">
                        <span v-if="personMatches.length" class="menu person-menu">
                            <button v-for="match in personMatches" :key="match.slack_id" type="button" @click="choosePerson(match)">{{ match.name }}</button>
                        </span>
                    </label>
                    <label class="filter"><span>After</span><input v-model="from" type="date"></label>
                    <label class="filter"><span>Before</span><input v-model="to" type="date"></label>
                    <label class="filter check"><input v-model="hasFile" type="checkbox"> Has a file</label>
                </div>
            </form>

            <p v-if="problem" class="page-problem" role="alert">{{ problem }}</p>

            <ul v-if="isSearching && !hits.length" class="page-list results" aria-label="Searching">
                <li v-for="index in 5" :key="index" class="page-skeleton">
                    <span class="skeleton" style="width: 40px; height: 40px; border-radius: 10px; flex: none" />
                    <span class="page-row-text">
                        <span class="skeleton" :style="{ width: `${30 + (index * 13) % 30}%`, height: '12px' }" />
                        <span class="skeleton" :style="{ width: `${55 + (index * 17) % 35}%`, height: '12px' }" />
                    </span>
                </li>
            </ul>

            <ul v-else-if="hits.length" class="page-list results">
                <li v-for="hit in hits" :key="`${hit.channel.id}-${hit.ts}`">
                    <button type="button" class="page-row" @click="jumpToSlackMessage(hit.channel.id, hit.ts)">
                        <PersonAvatar :name="hit.author?.name ?? 'Slack'" :url="avatarOf(hit)" :size="40" :radius="10" />
                        <span class="page-row-text">
                            <span class="page-row-line">
                                <span class="page-row-title"><strong>{{ hit.author?.name ?? "Slack" }}</strong> in <strong># {{ hit.channel.name }}</strong>{{ hit.is_reply ? " · in a thread" : "" }}</span>
                                <span class="page-row-when">{{ dayOf(hit.sent_at) }} {{ timeOf(hit.sent_at) }}</span>
                            </span>
                            <span class="page-row-preview">{{ textOf(hit) }}</span>
                        </span>
                    </button>
                </li>
            </ul>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ hasSearched ? "Nothing found" : "Search every V·Desk" }}</strong>
                <span>{{ hasSearched ? "Try other words, or loosen the filters." : "Find a message by its words, the V·Desk, who sent it or when." }}</span>
            </div>

            <button v-if="nextCursor" type="button" class="quiet-button page-more" :disabled="isSearching" @click="search(true)">{{ isSearching ? "Loading…" : "Show more" }}</button>
        </div>
    </main>
</template>

<style scoped>
.search-form {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--chat-line);
    margin-bottom: 4px;
}

.query {
    display: flex;
    align-items: center;
    gap: 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    padding: 4px 4px 4px 12px;
    background: var(--surface);
    color: var(--chat-muted);
    transition: border-color 0.12s, box-shadow 0.12s;
}

.query:focus-within {
    border-color: var(--desk-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.query input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 15px;
    padding: 6px 0;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.filter {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 30px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    padding: 0 4px 0 12px;
    font-size: 13px;
    color: var(--chat-muted);
    background: var(--surface);
}

.filter > span:first-child {
    font-weight: 700;
}

.filter input,
.filter select {
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
    padding: 0 6px 0 0;
    max-width: 180px;
}

.filter.check {
    padding-right: 12px;
    cursor: pointer;
}

.filter.check input {
    accent-color: var(--desk-accent);
}

.person-field {
    position: relative;
}

.person-menu {
    top: calc(100% + 4px);
    left: 0;
}
</style>
