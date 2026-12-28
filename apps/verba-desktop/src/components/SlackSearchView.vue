<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import type { Avatar, SlackSearchHit } from "../api/types"
import { firstProblemOf, searchSlack, searchSlackPeople, searchVerba, type VerbaSearchHit } from "../api/verba"
import { faArrowRight, faCheck, faCopy, faEllipsisV, faEye, faLock, faPaperclip, faSearch, faUser } from "../icons"
import { t } from "../i18n"
import { deskHitPlace, highlighted, hitWhen, verbaHitPlace, wordsOf } from "../state/searchLabels"
import { slackNodesText } from "../state/mrkdwn"
import { ui } from "../state/ui"
import { allDesks, conversationTitle, coworkerById, deskTitle, directDeskIds, jumpToMessage, jumpToSlackMessage, jumpToSlackReply, openTarget, personName, verba } from "../state/verba"
import Icon from "./Icon.vue"
import DateField from "./DateField.vue"
import FloatingLayer from "./FloatingLayer.vue"
import SearchContextPanel, { type SearchResult } from "./SearchContextPanel.vue"
import PersonAvatar from "./PersonAvatar.vue"
import SelectMenu, { type SelectOption } from "./SelectMenu.vue"
import VOpsIcon from "./VOpsIcon.vue"

type Result = SearchResult

const query = ref("")
const scope = ref("all")
const personQuery = ref("")
const person = ref<{ slack_id: string, name: string } | null>(null)
const personMatches = ref<{ slack_id: string, name: string }[]>([])
const fromMe = ref(false)
const from = ref<string | null>(null)
const to = ref<string | null>(null)
const hasFile = ref(false)
const verbaHits = ref<VerbaSearchHit[]>([])
const deskHits = ref<SlackSearchHit[]>([])
const nextCursor = ref<string | null>(null)
const isSearching = ref(false)
const problem = ref<string | null>(null)
const notice = ref<string | null>(null)
const hasSearched = ref(false)
const searchedWords = ref<string[]>([])
const expanded = ref(new Set<string>())
const LONG_TEXT = 220
const selected = ref<SearchResult | null>(null)
const menuFor = ref<{ result: SearchResult, anchor: HTMLElement } | null>(null)

const desks = computed(() => [...allDesks.value].filter((desk) => !directDeskIds.value.has(desk.id)).sort((first, second) => deskTitle(first).localeCompare(deskTitle(second))))
const chats = computed(() => [...verba.conversations].sort((first, second) => conversationTitle(first).localeCompare(conversationTitle(second))))

const scopeOptions = computed<SelectOption[]>(() => [
    { value: "all", label: t("Everywhere") },
    { value: "verba", label: t("Chats and V·Ops") },
    { value: "desks", label: t("Every V·Desk") },
    ...chats.value.map((chat) => ({ value: `chat-${chat.ulid}`, label: conversationTitle(chat), group: t("Chats and V·Ops") })),
    ...desks.value.map((desk) => ({ value: `desk-${desk.id}`, label: deskTitle(desk), group: t("V·Desks") })),
])

const scopeDesk = computed(() => (scope.value.startsWith("desk-") ? Number(scope.value.slice(5)) : null))
const scopeChat = computed(() => (scope.value.startsWith("chat-") ? scope.value.slice(5) : null))
const wantsVerba = computed(() => !person.value && (scope.value === "all" || scope.value === "verba" || !!scopeChat.value))
const wantsDesks = computed(() => !fromMe.value && (scope.value === "all" || scope.value === "desks" || scopeDesk.value !== null))

const inDates = (iso: string | null | undefined) => {
    if (!iso) {
        return true
    }
    const day = iso.slice(0, 10)
    return (!from.value || day >= from.value) && (!to.value || day <= to.value)
}

const results = computed<Result[]>(() => [
    ...verbaHits.value.filter((hit) => inDates(hit.sent_at)).map<Result>((hit) => ({ kind: "verba", at: hit.sent_at ?? "", key: `verba-${hit.message_id}`, place: verbaHitPlace(hit), hit })),
    ...deskHits.value.map<Result>((hit) => ({ kind: "desk", at: hit.sent_at, key: `desk-${hit.channel.id}-${hit.ts}`, place: deskHitPlace(hit), hit })),
].sort((first, second) => second.at.localeCompare(first.at)))

let personTimer: ReturnType<typeof setTimeout> | undefined
function onPersonInput() {
    clearTimeout(personTimer)
    person.value = null
    personTimer = setTimeout(async () => {
        personMatches.value = personQuery.value.trim().length >= 2 ? (await searchSlackPeople(personQuery.value.trim()).catch(() => [])).slice(0, 12) : []
    }, 250)
}

function toggleFromMe() {
    fromMe.value = !fromMe.value
    if (fromMe.value) {
        person.value = null
        personQuery.value = ""
    }
}

function choosePerson(match: { slack_id: string, name: string }) {
    person.value = match
    personQuery.value = match.name
    personMatches.value = []
    fromMe.value = false
}

async function search(more = false) {
    const words = query.value.trim()
    if (!words) {
        return
    }
    searchedWords.value = wordsOf(words)
    if (!more) {
        expanded.value = new Set()
    }
    isSearching.value = true
    problem.value = null
    notice.value = person.value ? t("Picking a person searches V·Desks only.") : fromMe.value ? t("From me searches your Verba messages only.") : null
    const [verbaResult, deskResult] = await Promise.allSettled([
        wantsVerba.value && !more ? searchVerba({ q: words, fromMe: fromMe.value, hasFile: hasFile.value, after: from.value, before: to.value, conversation: scopeChat.value }) : Promise.resolve(null),
        wantsDesks.value ? searchSlack({ q: words, channel: scopeDesk.value, person: person.value?.slack_id, from: from.value || null, to: to.value || null, hasFile: hasFile.value, cursor: more ? nextCursor.value : null }) : Promise.resolve(null),
    ])
    if (!more) {
        verbaHits.value = verbaResult.status === "fulfilled" ? verbaResult.value?.items ?? [] : []
    }
    if (deskResult.status === "fulfilled") {
        const page = deskResult.value
        deskHits.value = more ? [...deskHits.value, ...(page?.data ?? [])] : page?.data ?? []
        nextCursor.value = page?.next_cursor ?? null
        if (page?.too_short) {
            problem.value = t("Type at least a few letters to search.")
        }
    } else if (!more) {
        deskHits.value = []
        nextCursor.value = null
    }
    const failure = [verbaResult, deskResult].find((result) => result.status === "rejected") as PromiseRejectedResult | undefined
    if (failure) {
        problem.value = firstProblemOf(failure.reason)
    }
    hasSearched.value = true
    isSearching.value = false
}

const textOf = (hit: SlackSearchHit) => hit.text || slackNodesText(hit.segments)

const isLong = (result: Result) => (result.kind === "verba" ? result.hit.text : textOf(result.hit)).length > LONG_TEXT

function openInChat(result: SearchResult) {
    menuFor.value = null
    void (result.kind === "verba" ? openVerbaHit(result.hit) : openDeskHit(result.hit))
}

function openMenu(result: SearchResult, event: MouseEvent) {
    menuFor.value = { result, anchor: event.currentTarget as HTMLElement }
}

function copyText(result: SearchResult) {
    menuFor.value = null
    void navigator.clipboard.writeText(result.kind === "verba" ? result.hit.text : textOf(result.hit)).catch(() => undefined)
}

function toggleExpanded(key: string) {
    const next = new Set(expanded.value)
    if (!next.delete(key)) {
        next.add(key)
    }
    expanded.value = next
}
const avatarOf = (hit: SlackSearchHit) => {
    const avatar = hit.author?.avatar
    return typeof avatar === "string" ? avatar : (avatar as Avatar | null | undefined)?.original ?? null
}

async function openVerbaHit(hit: VerbaSearchHit) {
    verba.section = hit.is_ops ? "ops" : "verbs"
    await openTarget({ kind: "verba", ulid: hit.conversation_ulid })
    await jumpToMessage(hit.message_id)
}

async function openDeskHit(hit: SlackSearchHit) {
    verba.section = directDeskIds.value.has(hit.channel.id) ? "verbs" : "desks"
    if (hit.is_reply && hit.thread_ts) {
        await jumpToSlackReply(hit.channel.id, hit.thread_ts, hit.ts)
    } else {
        await jumpToSlackMessage(hit.channel.id, hit.ts)
    }
}

onMounted(() => {
    if (ui.pendingDeskSearch) {
        query.value = ui.pendingDeskSearch
        ui.pendingDeskSearch = null
        void search()
    }
})
</script>

<template>
    <main class="page search-page">
        <div class="search-layout">
        <div class="page-column">
            <header class="page-head">
                <h1>{{ t("Search Verba") }}</h1>
            </header>
            <form class="search-form" @submit.prevent="search()">
                <label class="query">
                    <Icon :icon="faSearch" />
                    <input v-model="query" :placeholder="t('Search messages in your chats, V·Ops and V·Desks')" :aria-label="t('Search Verba messages')" autofocus>
                    <button type="submit" class="button primary" :disabled="!query.trim() || isSearching">{{ isSearching ? t("Searching…") : t("Search") }}</button>
                </label>
                <div class="filters">
                    <SelectMenu v-model="scope" :label="t('In')" :options="scopeOptions" searchable />
                    <label class="filter person-field">
                        <span>{{ t("From") }}</span>
                        <input v-model="personQuery" :placeholder="t('Anyone')" @input="onPersonInput">
                        <span v-if="personMatches.length" class="menu person-menu">
                            <button v-for="match in personMatches" :key="match.slack_id" type="button" @click="choosePerson(match)">{{ match.name }}</button>
                        </span>
                    </label>
                    <button type="button" class="filter toggle-chip" :class="{ on: fromMe }" :aria-pressed="fromMe" @click="toggleFromMe"><Icon :icon="fromMe ? faCheck : faUser" /> {{ t("From me") }}</button>
                    <DateField v-model="from" :label="t('After')" :max="to || null" />
                    <DateField v-model="to" :label="t('Before')" :min="from || null" />
                    <button type="button" class="filter toggle-chip" :class="{ on: hasFile }" :aria-pressed="hasFile" @click="hasFile = !hasFile"><Icon :icon="hasFile ? faCheck : faPaperclip" /> {{ t("Has a file") }}</button>
                </div>
            </form>

            <p v-if="problem" class="page-problem" role="alert">{{ problem }}</p>
            <p v-else-if="notice" class="notice-line">{{ notice }}</p>

            <ul v-if="isSearching && !results.length" class="page-list results" :aria-label="t('Searching…')">
                <li v-for="index in 5" :key="index" class="page-skeleton">
                    <span class="skeleton" style="width: 40px; height: 40px; border-radius: 10px; flex: none" />
                    <span class="page-row-text">
                        <span class="skeleton" :style="{ width: `${30 + (index * 13) % 30}%`, height: '12px' }" />
                        <span class="skeleton" :style="{ width: `${55 + (index * 17) % 35}%`, height: '12px' }" />
                    </span>
                </li>
            </ul>

            <ol v-else-if="results.length" class="hit-cards">
                <li v-for="result in results" :key="result.key">
                    <article class="hit-card" :class="{ selected: selected?.key === result.key, 'menu-open': menuFor?.result.key === result.key }" role="button" tabindex="0" @click="selected = result" @keydown.enter="selected = result">
                        <PersonAvatar
                            :name="result.kind === 'verba' ? result.hit.author ?? 'Verba' : result.hit.author?.name ?? 'Slack'"
                            :url="result.kind === 'verba' ? coworkerById(result.hit.user_id)?.avatar?.original : avatarOf(result.hit)"
                            :colour-id="result.kind === 'verba' ? result.hit.user_id ?? 0 : 0"
                            :size="36"
                            :radius="8"
                        />
                        <div class="hit-body">
                            <header class="hit-head">
                                <strong class="hit-author">{{ result.kind === "verba" ? (result.hit.author ? personName(result.hit.user_id, result.hit.author) : t("Someone")) : result.hit.author?.name ? personName(result.hit.author.user_id, result.hit.author.name) : "Slack" }}</strong>
                                <span class="hit-place" :class="result.place.mark">
                                    <Icon v-if="result.place.mark === 'private'" :icon="faLock" />
                                    <template v-else-if="result.place.mark === 'desk'">#</template>
                                    <VOpsIcon v-else-if="result.place.mark === 'ops'" />
                                    {{ result.place.text }}
                                </span>
                                <span v-if="result.kind === 'desk' && result.hit.is_reply" class="hit-place">{{ t("· in a thread") }}</span>
                                <time class="hit-when">{{ hitWhen(result.at) }}</time>
                                <button type="button" class="hit-more" :aria-label="t('More actions')" :title="t('More actions')" @click.stop="openMenu(result, $event)"><Icon :icon="faEllipsisV" /></button>
                            </header>
                            <p class="hit-text" :class="{ open: expanded.has(result.key) }" v-html="highlighted(result.kind === 'verba' ? result.hit.text : textOf(result.hit), searchedWords)" />
                            <button v-if="isLong(result)" type="button" class="show-more" @click.stop="toggleExpanded(result.key)">{{ expanded.has(result.key) ? t("Show less") : t("Show more") }}</button>
                        </div>
                    </article>
                </li>
            </ol>

            <div v-else-if="!problem" class="page-empty">
                <strong>{{ hasSearched ? t("Nothing found") : t("Search everything in Verba") }}</strong>
                <span>{{ hasSearched ? t("Try other words, or loosen the filters.") : t("Find a message in your chats, V·Ops and V·Desks by its words, where it was, who sent it or when.") }}</span>
            </div>

            <button v-if="nextCursor" type="button" class="quiet-button page-more" :disabled="isSearching" @click="search(true)">{{ isSearching ? t("Loading…") : t("Show more from V·Desks") }}</button>
        </div>
        <div v-if="selected" class="panel-slot">
            <SearchContextPanel :result="selected" :words="searchedWords" @close="selected = null" @open-in-chat="openInChat(selected)" />
        </div>
        </div>
        <FloatingLayer v-if="menuFor" :anchor="menuFor.anchor" @close="menuFor = null">
            <div class="menu" role="menu">
                <button type="button" role="menuitem" @click="openInChat(menuFor.result)"><Icon :icon="faArrowRight" /> {{ t("Open in chat") }}</button>
                <button type="button" role="menuitem" @click="selected = menuFor.result; menuFor = null"><Icon :icon="faEye" /> {{ t("Show beside the results") }}</button>
                <button type="button" role="menuitem" @click="copyText(menuFor.result)"><Icon :icon="faCopy" /> {{ t("Copy text") }}</button>
            </div>
        </FloatingLayer>
    </main>
</template>

<style scoped>
.search-page {
    padding: 0;
}

.search-layout {
    display: flex;
    align-items: flex-start;
    min-height: 100%;
}

.search-layout > .page-column {
    flex: 1;
    min-width: 0;
}

.panel-slot {
    position: sticky;
    top: 0;
    width: min(420px, 40%);
    flex: none;
    height: calc(100vh - 40px);
}

.hit-card.selected {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 7%, var(--surface));
}

.hit-more {
    width: 26px;
    height: 26px;
    flex: none;
    display: grid;
    place-items: center;
    margin: -4px -6px -4px 4px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    opacity: 0;
    transition: opacity 0.12s, background 0.12s;
}

.hit-card:hover .hit-more,
.hit-card:focus-within .hit-more,
.hit-card.menu-open .hit-more {
    opacity: 1;
}

.hit-more:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.hit-cards {
    list-style: none;
    margin: 12px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.hit-cards > li {
    animation: fade-up 0.22s var(--ease-out) both;
}

.hit-card {
    display: flex;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    background: var(--surface);
    cursor: pointer;
    transition: border-color 0.14s var(--ease-out), background 0.14s var(--ease-out), box-shadow 0.14s var(--ease-out);
}

.hit-card:hover,
.hit-card:focus-visible {
    border-color: var(--chat-line-strong);
    background: var(--chat-hover);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
    outline: none;
}

.hit-body {
    flex: 1;
    min-width: 0;
}

.hit-head {
    display: flex;
    align-items: baseline;
    gap: 6px;
    margin-bottom: 2px;
    min-width: 0;
}

.hit-author {
    font-size: 14px;
    font-weight: 900;
    white-space: nowrap;
}

.hit-place {
    display: inline-flex;
    align-items: baseline;
    gap: 4px;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    color: var(--chat-muted);
}

.hit-place .verba-icon {
    font-size: 10px;
}

.hit-when {
    margin-left: auto;
    flex: none;
    padding-left: 12px;
    font-size: 12px;
    color: var(--chat-faint);
}

.hit-text {
    margin: 0;
    font-size: 14px;
    line-height: 1.5;
    color: var(--chat-text);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.hit-text.open {
    display: block;
}

.hit-text :deep(mark) {
    padding: 0 2px;
    border-radius: 3px;
    background: color-mix(in srgb, #f2b705 26%, transparent);
    color: inherit;
}

.show-more {
    margin-top: 2px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    font-size: 12px;
    font-weight: 700;
}

.show-more:hover {
    color: var(--chat-text);
    text-decoration: underline;
}

.notice-line {
    margin: 12px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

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
    height: 32px;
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

.filter input {
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
    padding: 0 6px 0 0;
    width: 120px;
}

.person-field:focus-within {
    border-color: var(--desk-accent);
}

.toggle-chip {
    padding: 0 12px;
    color: var(--chat-text);
    font-weight: 700;
    cursor: pointer;
}

.toggle-chip .verba-icon {
    color: var(--chat-muted);
}

.toggle-chip:hover {
    border-color: var(--chat-faint);
}

.toggle-chip.on {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 14%, var(--surface));
}

.toggle-chip.on .verba-icon {
    color: var(--desk-accent);
}

.person-field {
    position: relative;
}

.person-menu {
    top: calc(100% + 4px);
    left: 0;
    width: 260px;
    max-height: 280px;
    overflow-y: auto;
    z-index: 30;
}
</style>
