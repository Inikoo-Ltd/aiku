<script setup lang="ts">
import type { IconDefinition } from "../icons"
import { computed, nextTick, onMounted, ref, watch } from "vue"
import type { SlackSearchHit } from "../api/types"
import { firstProblemOf, searchSlack, searchSlackPeople, searchVerba, type VerbaSearchHit } from "../api/verba"
import { faAt, faCalendarAlt, faComments, faHashtag, faHistory, faLink, faLock, faPaperclip, faSearch, faShoppingCart, faSiren, faTimes, faUser } from "../icons"
import { localeTag, phrase, t } from "../i18n"
import { dayOf, timeOf } from "../state/messageText"
import { slackNodesText } from "../state/mrkdwn"
import { labelOf, recentPlaces, revisit, type Place } from "../state/navigation"
import { ui } from "../state/ui"
import {
    allDesks,
    conversationTitle,
    deskTitle,
    directDeskIds,
    isOpsConversation,
    sectionOfConversation,
    jumpToMessage,
    jumpToSlackMessage,
    jumpToSlackReply,
    openTarget,
    otherParticipant,
    startChatWith,
    personName,
    verba,
    type ChatTarget,
} from "../state/verba"
import { deskHitPlace, highlighted as withMarks, verbaHitPlace, wordsOf, type HitPlace } from "../state/searchLabels"
import DatePickerPanel from "./DatePickerPanel.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import VOpsIcon from "./VOpsIcon.vue"

const emit = defineEmits<{ close: [] }>()

type TokenKind = "in" | "from" | "mentions" | "has" | "before" | "after"

interface Token {
    kind: TokenKind
    value: string
    label: string
}

interface Row {
    key: string
    group: string
    title: string
    detail?: string
    when?: string
    hint?: string
    html?: string
    icon?: IconDefinition
    person?: { id: number, name: string }
    go: () => unknown
}

const MIN_LETTERS = 2
const SUGGESTIONS = 8
const PLACES_SHOWN = 6
const HITS_SHOWN = 8

const FILTER_HELP: { kind: TokenKind, title: string, hint: string, icon: IconDefinition }[] = [
    { kind: "from", title: phrase("From a specific person"), hint: phrase("person"), icon: faUser },
    { kind: "in", title: phrase("In a chat, V·Ops chat or V·Desk"), hint: phrase("chat"), icon: faHashtag },
    { kind: "has", title: phrase("Has a file or a link"), hint: phrase("file or link"), icon: faPaperclip },
    { kind: "mentions", title: phrase("Mentions a specific person"), hint: phrase("person"), icon: faAt },
    { kind: "before", title: phrase("Before a date"), hint: phrase("date"), icon: faCalendarAlt },
    { kind: "after", title: phrase("After a date"), hint: phrase("date"), icon: faCalendarAlt },
]

const input = ref<HTMLInputElement | null>(null)
const list = ref<HTMLElement | null>(null)
const query = ref("")
const tokens = ref<Token[]>([])
const highlighted = ref(0)
const problem = ref<string | null>(null)
const isSearching = ref(false)
const verbaHits = ref<VerbaSearchHit[]>([])
const deskHits = ref<SlackSearchHit[]>([])
const slackIdByUser = new Map<number, string | null>()

const here = computed<ChatTarget | null>(() => (verba.active && ["verbs", "ops", "desks"].includes(verba.section) ? verba.active : null))
const targetKey = (target: ChatTarget) => (target.kind === "verba" ? `verba:${target.ulid}` : `slack:${target.id}`)
const targetOf = (key: string): ChatTarget => (key.startsWith("verba:") ? { kind: "verba", ulid: key.slice(6) } : { kind: "slack", id: Number(key.slice(6)) })
const titleOfTarget = (target: ChatTarget) => labelOf({ section: "verbs", target })

const mode = computed(() => {
    const match = query.value.match(/(?:^|\s)(in|from|mentions|has|before|after):(\S*)$/i)
    return match ? { kind: match[1].toLowerCase() as TokenKind, partial: match[2].toLowerCase(), length: match[0].trimStart().length } : null
})
const words = computed(() => (mode.value ? query.value.slice(0, query.value.length - mode.value.length) : query.value).trim())
const isSearchable = computed(() => words.value.length >= MIN_LETTERS || tokens.value.length > 0)
const tokenOf = (kind: TokenKind) => tokens.value.find((token) => token.kind === kind)
const hasToken = (kind: TokenKind, value: string) => tokens.value.some((token) => token.kind === kind && token.value === value)

function addToken(token: Token) {
    tokens.value = [...tokens.value.filter((existing) => existing.kind !== token.kind || (token.kind === "has" && existing.value !== token.value)), token]
    if (mode.value) {
        const kept = query.value.slice(0, query.value.length - mode.value.length).trimEnd()
        query.value = kept ? `${kept} ` : ""
    }
    highlighted.value = 0
    void nextTick(() => input.value?.focus())
}

const removeToken = (token: Token) => (tokens.value = tokens.value.filter((existing) => existing !== token))

function toggleToken(token: Token) {
    const existing = tokens.value.find((candidate) => candidate.kind === token.kind && candidate.value === token.value)
    if (existing) {
        removeToken(existing)
    } else {
        addToken(token)
    }
}

function startFilter(kind: TokenKind) {
    query.value = `${query.value.trimEnd()}${query.value.trim() ? " " : ""}${kind}:`
    void nextTick(() => input.value?.focus())
}

function sectionFor(target: ChatTarget): "verbs" | "ops" | "desks" {
    if (target.kind === "slack") {
        return directDeskIds.value.has(target.id) ? "verbs" : "desks"
    }
    const conversation = verba.conversations.find((candidate) => candidate.ulid === target.ulid)
    const section = conversation ? sectionOfConversation(conversation) : "verbs"
    return section === "alerts" ? "verbs" : section
}

async function go(target: ChatTarget) {
    verba.section = sectionFor(target)
    await openTarget(target)
}

function conversationRow(group: string, ulid: string, onPick: (target: ChatTarget) => unknown = go): Row | null {
    const conversation = verba.conversations.find((candidate) => candidate.ulid === ulid)
    if (!conversation) {
        return null
    }
    const other = conversation.type === "dm" && !conversation.context_type ? otherParticipant(conversation) : undefined
    return {
        key: `${group}-verba:${ulid}`,
        group,
        title: conversationTitle(conversation),
        detail: conversation.is_alerts_feed ? t("Alerts") : isOpsConversation(conversation) ? "V·Ops" : other ? "Verbs" : t("Group chat"),
        icon: conversation.is_alerts_feed ? faSiren : isOpsConversation(conversation) ? faShoppingCart : other ? undefined : faComments,
        person: other ? { id: other.id, name: other.name } : undefined,
        go: () => onPick({ kind: "verba", ulid }),
    }
}

function deskRow(group: string, id: number, onPick: (target: ChatTarget) => unknown = go): Row | null {
    const desk = allDesks.value.find((candidate) => candidate.id === id)
    if (!desk) {
        return null
    }
    const isDirect = directDeskIds.value.has(id)
    return {
        key: `${group}-slack:${id}`,
        group,
        title: deskTitle(desk),
        detail: isDirect ? t("Verbs on Slack") : desk.is_archived ? t("Archived V·Desk") : "V·Desk",
        icon: isDirect ? undefined : desk.is_private ? faLock : faHashtag,
        person: isDirect && desk.other_user_id ? { id: desk.other_user_id, name: deskTitle(desk) } : undefined,
        go: () => onPick({ kind: "slack", id }),
    }
}

function placeRow(group: string, place: Place): Row | null {
    if (place.target?.kind === "verba") {
        return conversationRow(group, place.target.ulid)
    }
    if (place.target?.kind === "slack") {
        return deskRow(group, place.target.id)
    }
    return { key: `${group}-${place.section}`, group, title: labelOf(place), icon: faHistory, go: () => revisit(place) }
}

const people = computed(() => [
    { id: verba.myId, name: t("Me") },
    ...verba.coworkers.filter((coworker) => coworker.id !== verba.myId).map((coworker) => ({ id: coworker.id, name: personName(coworker.id, coworker.name) })),
])

const isDateMode = computed(() => mode.value?.kind === "before" || mode.value?.kind === "after")

const suggestionRows = computed<Row[]>(() => {
    const current = mode.value
    if (!current || isDateMode.value) {
        return []
    }
    const matches = (label: string) => !current.partial || label.toLowerCase().includes(current.partial)
    if (current.kind === "from" || current.kind === "mentions") {
        const kind = current.kind
        return people.value.filter((person) => matches(person.name)).slice(0, SUGGESTIONS).map<Row>((person) => ({
            key: `person-${person.id}`,
            group: kind === "from" ? phrase("From") : phrase("Mentions"),
            title: person.name,
            person: { id: person.id, name: person.id === verba.myId ? (verba.settings?.chat_name ?? t("Me")) : person.name },
            go: () => addToken({ kind, value: String(person.id), label: person.name }),
        }))
    }
    if (current.kind === "has") {
        return [{ value: "file", title: t("A file"), icon: faPaperclip }, { value: "link", title: t("A link"), icon: faLink }]
            .filter((option) => matches(option.value))
            .map<Row>((option) => ({ key: `has-${option.value}`, group: phrase("Has"), title: option.title, icon: option.icon, go: () => addToken({ kind: "has", value: option.value, label: option.value }) }))
    }
    const pick = (target: ChatTarget) => addToken({ kind: "in", value: targetKey(target), label: titleOfTarget(target) })
    const chats = verba.conversations.filter((conversation) => matches(conversationTitle(conversation))).map((conversation) => conversationRow(phrase("In"), conversation.ulid, pick))
    const desks = allDesks.value.filter((desk) => matches(deskTitle(desk))).map((desk) => deskRow(phrase("In"), desk.id, pick))
    return [...chats, ...desks].filter((row): row is Row => !!row).slice(0, SUGGESTIONS)
})

const emptyRows = computed<Row[]>(() => {
    const help = FILTER_HELP.map<Row>((filter) => ({ key: `help-${filter.kind}`, group: phrase("Filters"), title: t(filter.title), hint: `${filter.kind}: ${t(filter.hint)}`, icon: filter.icon, go: () => startFilter(filter.kind) }))
    const unreadChats = verba.conversations
        .filter((conversation) => conversation.unread_count > 0 && !conversation.is_muted)
        .map((conversation) => conversationRow(phrase("Unread"), conversation.ulid))
    const unreadDesks = allDesks.value
        .filter((desk) => (directDeskIds.value.has(desk.id) ? desk.unread_count : desk.unread_mentions) > 0)
        .map((desk) => deskRow(phrase("Unread"), desk.id))
    const unread = [...unreadChats, ...unreadDesks].filter((row): row is Row => !!row).slice(0, 4)
    const recent = recentPlaces.value.map((entry) => placeRow(phrase("Recent places"), entry.place)).filter((row): row is Row => !!row).slice(0, 5)
    return [...unread, ...recent, ...help]
})

const placeMatches = computed<Row[]>(() => {
    const text = words.value.toLowerCase()
    if (!text || tokens.value.length) {
        return []
    }
    const matches = (label: string) => label.toLowerCase().includes(text)
    const chats = verba.conversations.filter((conversation) => matches(conversationTitle(conversation))).map((conversation) => conversationRow(phrase("Chats and people"), conversation.ulid))
    const desks = allDesks.value.filter((desk) => matches(deskTitle(desk))).map((desk) => deskRow(phrase("Chats and people"), desk.id))
    const known = new Set(verba.conversations.filter((conversation) => conversation.type === "dm").map((conversation) => otherParticipant(conversation)?.id))
    const strangers = verba.coworkers
        .filter((coworker) => matches(coworker.name) && !known.has(coworker.id) && coworker.id !== verba.myId)
        .map<Row>((coworker) => ({ key: `person-${coworker.id}`, group: phrase("Chats and people"), title: coworker.name, detail: t("Start a chat"), person: { id: coworker.id, name: coworker.name }, go: () => startChatWith([verba.myId, coworker.id]) }))
    return [...chats, ...desks, ...strangers].filter((row): row is Row => !!row).slice(0, PLACES_SHOWN)
})

const placeText = (place: HitPlace) => (place.mark === "desk" ? `#${place.text}` : place.mark === "ops" ? `V·Ops · ${place.text}` : place.text)

const whenOf = (iso: string | null | undefined) => (iso ? `${dayOf(iso)} ${timeOf(iso)}` : "")

const messageRows = computed<Row[]>(() => {
    const verbaRows = verbaHits.value.map((hit) => ({ at: hit.sent_at ?? "", row: {
        key: `verba-hit-${hit.message_id}`,
        group: phrase("Messages"),
        title: hit.text,
        detail: `${hit.author ? personName(hit.user_id, hit.author) : t("Someone")} · ${placeText(verbaHitPlace(hit))}`,
        html: withMarks(hit.text, wordsOf(words.value)),
        when: whenOf(hit.sent_at),
        person: hit.user_id ? { id: hit.user_id, name: hit.author ?? "" } : undefined,
        go: async () => {
            await go({ kind: "verba", ulid: hit.conversation_ulid })
            await jumpToMessage(hit.message_id)
        },
    } as Row }))
    const deskRows = deskHits.value.map((hit) => ({ at: hit.sent_at, row: {
        key: `desk-hit-${hit.channel.id}-${hit.ts}`,
        group: phrase("Messages"),
        title: hit.text || slackNodesText(hit.segments as never) || "",
        detail: hit.is_reply ? t(":author · :place · in a thread", { author: hit.author?.name ? personName(hit.author.user_id, hit.author.name) : t("Someone"), place: placeText(deskHitPlace(hit)) }) : `${hit.author?.name ? personName(hit.author.user_id, hit.author.name) : t("Someone")} · ${placeText(deskHitPlace(hit))}`,
        html: withMarks(hit.text || slackNodesText(hit.segments as never) || "", wordsOf(words.value)),
        when: whenOf(hit.sent_at),
        icon: faHashtag,
        go: async () => {
            verba.section = directDeskIds.value.has(hit.channel.id) ? "verbs" : "desks"
            if (hit.is_reply && hit.thread_ts) {
                await jumpToSlackReply(hit.channel.id, hit.thread_ts, hit.ts)
            } else {
                await jumpToSlackMessage(hit.channel.id, hit.ts)
            }
        },
    } as Row }))
    return [...verbaRows, ...deskRows].sort((first, second) => second.at.localeCompare(first.at)).slice(0, HITS_SHOWN * 2).map((entry) => entry.row)
})

const allResultsRow = computed<Row[]>(() => (words.value.length >= MIN_LETTERS
    ? [{ key: "all-results", group: phrase("Search"), title: t("Show all results for \":query\"", { query: words.value }), detail: t("With more filters"), icon: faSearch, go: () => {
        ui.pendingDeskSearch = words.value
        verba.section = "search"
    } }]
    : []))

const rows = computed<Row[]>(() => {
    if (mode.value) {
        return suggestionRows.value
    }
    if (!words.value && !tokens.value.length) {
        return emptyRows.value
    }
    return [...allResultsRow.value, ...placeMatches.value, ...messageRows.value]
})

const groups = computed(() => {
    const ordered: { name: string, rows: { row: Row, index: number }[] }[] = []
    rows.value.forEach((row, index) => {
        const group = ordered.find((candidate) => candidate.name === row.group) ?? ordered[ordered.push({ name: row.group, rows: [] }) - 1]
        group.rows.push({ row, index })
    })
    return ordered
})

async function slackIdOf(userId: number): Promise<string | null> {
    if (!slackIdByUser.has(userId)) {
        const name = userId === verba.myId ? verba.settings?.chat_name ?? "" : verba.coworkers.find((coworker) => coworker.id === userId)?.name ?? ""
        const found = name ? (await searchSlackPeople(name).catch(() => []))[0] : undefined
        slackIdByUser.set(userId, found?.slack_id ?? null)
    }
    return slackIdByUser.get(userId) ?? null
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
let searchRun = 0

async function runSearch() {
    const run = ++searchRun
    problem.value = null
    if (!isSearchable.value) {
        verbaHits.value = []
        deskHits.value = []
        isSearching.value = false
        return
    }
    isSearching.value = true
    const inToken = tokenOf("in")
    const place = inToken ? targetOf(inToken.value) : null
    const fromUser = tokenOf("from") ? Number(tokenOf("from")!.value) : null
    const mentionsUser = tokenOf("mentions") ? Number(tokenOf("mentions")!.value) : null
    const wantsFile = hasToken("has", "file")
    const wantsLink = hasToken("has", "link")
    const before = tokenOf("before")?.value ?? null
    const after = tokenOf("after")?.value ?? null
    const wantsVerba = !place || place.kind === "verba"
    const wantsDesks = (!place || place.kind === "slack") && words.value.length >= MIN_LETTERS && !mentionsUser && !wantsLink
    const deskPerson = wantsDesks && fromUser ? await slackIdOf(fromUser) : null
    const [verbaResult, deskResult] = await Promise.allSettled([
        wantsVerba ? searchVerba({ q: words.value, from: fromUser, mentions: mentionsUser, hasFile: wantsFile, hasLink: wantsLink, before, after, conversation: place?.kind === "verba" ? place.ulid : null }) : Promise.resolve({ items: [] as VerbaSearchHit[], has_more: false }),
        wantsDesks && (!fromUser || deskPerson) ? searchSlack({ q: words.value, hasFile: wantsFile, channel: place?.kind === "slack" ? place.id : null, person: deskPerson, from: after, to: before }) : Promise.resolve({ data: [] as SlackSearchHit[], next_cursor: null }),
    ])
    if (run !== searchRun) {
        return
    }
    verbaHits.value = verbaResult.status === "fulfilled" ? verbaResult.value.items : []
    deskHits.value = deskResult.status === "fulfilled" ? deskResult.value.data : []
    const failure = [verbaResult, deskResult].find((result) => result.status === "rejected") as PromiseRejectedResult | undefined
    problem.value = failure ? t("Some results could not load. :reason", { reason: firstProblemOf(failure.reason) }) : null
    isSearching.value = false
}

watch([words, tokens], () => {
    highlighted.value = 0
    clearTimeout(searchTimer)
    isSearching.value = isSearchable.value
    searchTimer = setTimeout(() => void runSearch(), 250)
}, { deep: true })

watch(mode, () => (highlighted.value = 0))

watch(highlighted, async () => {
    await nextTick()
    list.value?.querySelector(".result.active")?.scrollIntoView({ block: "nearest" })
})

async function choose(row: Row | undefined) {
    if (!row) {
        return
    }
    try {
        const isPicking = !!mode.value || row.group === "Filters"
        await row.go()
        if (!isPicking) {
            emit("close")
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function pickDate(value: string | null) {
    const kind = mode.value?.kind
    if (!value || (kind !== "before" && kind !== "after")) {
        return
    }
    const label = new Date(`${value}T12:00:00`).toLocaleDateString(localeTag(), { day: "numeric", month: "short", year: "numeric" })
    addToken({ kind, value, label })
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === "ArrowDown") {
        event.preventDefault()
        highlighted.value = Math.min(highlighted.value + 1, rows.value.length - 1)
    } else if (event.key === "ArrowUp") {
        event.preventDefault()
        highlighted.value = Math.max(highlighted.value - 1, 0)
    } else if (event.key === "Enter" || (event.key === "Tab" && mode.value && rows.value.length)) {
        event.preventDefault()
        void choose(rows.value[highlighted.value])
    } else if (event.key === "Backspace" && !query.value && tokens.value.length) {
        tokens.value = tokens.value.slice(0, -1)
    } else if (event.key === "Escape") {
        event.preventDefault()
        if (query.value || tokens.value.length) {
            query.value = ""
            tokens.value = []
        } else {
            emit("close")
        }
    }
}

function clearAll() {
    query.value = ""
    tokens.value = []
    input.value?.focus()
}

const placeholder = computed(() => (tokens.value.length ? t("Add words or more filters") : t("Search, or try :filters", { filters: "from: in: has: mentions: before: after:" })))

onMounted(() => {
    if (ui.searchIn) {
        addToken({ kind: "in", value: targetKey(ui.searchIn), label: titleOfTarget(ui.searchIn) })
        ui.searchIn = null
    }
    input.value?.focus()
})
</script>

<template>
    <div class="search-overlay" @mousedown.self="emit('close')">
        <section class="search-popup" role="dialog" :aria-label="t('Search Verba')" @keydown="onKeydown">
            <div class="search-head" @click="input?.focus()">
                <Icon :icon="faSearch" class="head-icon" />
                <div class="field">
                    <span v-for="token in tokens" :key="`${token.kind}-${token.value}`" class="token">
                        <span class="token-kind">{{ token.kind }}:</span>{{ token.label }}
                        <button type="button" :aria-label="t('Remove :kind :label', { kind: token.kind, label: token.label })" @click.stop="removeToken(token)"><Icon :icon="faTimes" /></button>
                    </span>
                    <input ref="input" v-model="query" :placeholder="placeholder" :aria-label="t('Search Verba')" spellcheck="false">
                </div>
                <span v-if="isSearching" class="spinner" :aria-label="t('Searching')" />
                <button v-if="query || tokens.length" type="button" class="clear" @click.stop="clearAll">{{ t("Clear") }}</button>
            </div>
            <div class="chips" role="group" :aria-label="t('Quick filters')">
                <button v-if="here" type="button" class="chip" :class="{ on: hasToken('in', targetKey(here)) }" @click="toggleToken({ kind: 'in', value: targetKey(here), label: titleOfTarget(here) })"><Icon :icon="here.kind === 'slack' ? faHashtag : faComments" /> {{ t("In this chat") }}</button>
                <button type="button" class="chip" :class="{ on: hasToken('from', String(verba.myId)) }" @click="toggleToken({ kind: 'from', value: String(verba.myId), label: t('Me') })"><Icon :icon="faUser" /> {{ t("From me") }}</button>
                <button type="button" class="chip" :class="{ on: hasToken('mentions', String(verba.myId)) }" @click="toggleToken({ kind: 'mentions', value: String(verba.myId), label: t('Me') })"><Icon :icon="faAt" /> {{ t("Mentions me") }}</button>
                <button type="button" class="chip" :class="{ on: hasToken('has', 'file') }" @click="toggleToken({ kind: 'has', value: 'file', label: 'file' })"><Icon :icon="faPaperclip" /> {{ t("Has a file") }}</button>
                <button type="button" class="chip" :class="{ on: hasToken('has', 'link') }" @click="toggleToken({ kind: 'has', value: 'link', label: 'link' })"><Icon :icon="faLink" /> {{ t("Has a link") }}</button>
            </div>

            <div ref="list" class="results">
                <p v-if="problem" class="problem-line">{{ problem }}</p>
                <div v-if="isDateMode && mode" class="date-pick">
                    <p class="group-label">{{ mode.kind === "before" ? t("Before") : t("After") }}</p>
                    <DatePickerPanel :model-value="tokenOf(mode.kind)?.value ?? null" @picked="pickDate" />
                </div>
                <template v-for="group in groups" v-else :key="group.name">
                    <p v-if="group.name !== 'Search'" class="group-label">{{ t(group.name) }}</p>
                    <button
                        v-for="{ row, index } in group.rows"
                        :key="row.key"
                        type="button"
                        class="result"
                        :class="{ active: index === highlighted, message: row.group === 'Messages', helper: !!row.hint }"
                        @mousemove="highlighted = index"
                        @click="choose(row)"
                    >
                        <PersonAvatar v-if="row.person" :name="row.person.name" :colour-id="row.person.id" :size="24" :radius="6" />
                        <span v-else class="glyph"><VOpsIcon v-if="row.icon === faShoppingCart" /><Icon v-else :icon="row.icon ?? faAt" /></span>
                        <span class="result-text">
                            <span v-if="row.html" class="result-title" v-html="row.html" />
                            <span v-else class="result-title">{{ row.title }}</span>
                            <span v-if="row.detail" class="result-detail">{{ row.detail }}</span>
                            <span v-if="row.hint" class="result-hint">{{ row.hint }}</span>
                        </span>
                        <span v-if="row.when" class="result-when">{{ row.when }}</span>
                        <kbd v-if="index === highlighted" class="enter">{{ mode ? "Tab" : "Enter" }}</kbd>
                    </button>
                </template>
                <div v-if="!isDateMode && (words || tokens.length) && !mode && !rows.length && !isSearching" class="nothing">
                    <strong>{{ isSearchable ? t("Nothing found") : t("Keep typing") }}</strong>
                    <span>{{ isSearchable ? t("Try other words or remove a filter.") : t("Type at least two letters, or add a filter.") }}</span>
                </div>
                <div v-if="mode && !isDateMode && !rows.length" class="nothing">
                    <strong>{{ t("No match for “:partial”", { partial: mode.partial }) }}</strong>
                </div>
            </div>

            <footer class="search-foot">
                <span><kbd>↑</kbd><kbd>↓</kbd> {{ t("Select") }}</span>
                <span><kbd>Enter</kbd> {{ t("Open") }}</span>
                <span><kbd>Tab</kbd> {{ t("Pick a filter") }}</span>
                <span><kbd>Esc</kbd> {{ t("Close") }}</span>
            </footer>
        </section>
    </div>
</template>

<style scoped>
.search-overlay {
    position: fixed;
    inset: 0;
    z-index: 80;
    background: rgba(0, 0, 0, 0.18);
    animation: fade-in-soft 0.12s ease-out;
}

.search-popup {
    position: absolute;
    top: 5px;
    left: 50%;
    width: min(780px, calc(100vw - 32px));
    transform: translateX(-50%);
    display: flex;
    flex-direction: column;
    max-height: min(660px, calc(100vh - 24px));
    background: var(--surface);
    color: var(--chat-text);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    box-shadow: var(--shadow-pop);
    overflow: hidden;
    animation: search-in 0.16s var(--ease-out);
}

@keyframes search-in {
    from {
        opacity: 0;
        transform: translateX(-50%) translateY(-6px) scale(0.99);
    }
}

.search-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px 8px 14px;
    cursor: text;
}

.head-icon {
    font-size: 16px;
    color: var(--chat-muted);
}

.field {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.field input {
    flex: 1;
    min-width: 160px;
    height: 30px;
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 15px;
}

.field input::placeholder {
    color: var(--chat-faint);
}

.token {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    height: 24px;
    padding: 0 3px 0 8px;
    border-radius: 6px;
    background: color-mix(in srgb, var(--desk-accent) 18%, var(--surface));
    color: var(--chat-text);
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    animation: badge-in 0.16s var(--ease-out);
}

.token-kind {
    font-weight: 400;
    color: var(--chat-muted);
}

.token button {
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

.token button:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.clear {
    border: 0;
    background: transparent;
    padding: 4px 8px;
    border-radius: 6px;
    color: var(--chat-muted);
    font-size: 13px;
}

.clear:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 0 14px 12px;
    border-bottom: 1px solid var(--chat-line);
}

.chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 7px;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
    font-weight: 700;
}

.chip:hover {
    background: var(--surface-hover);
}

.chip.on {
    border-color: var(--desk-accent);
    background: var(--desk-accent);
    color: var(--desk-accent-text);
}

.results {
    flex: 1;
    min-height: 0;
    overflow: auto;
    padding: 6px 6px 8px;
}

.group-label {
    margin: 10px 10px 4px;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
}

.result {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 7px 10px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--chat-text);
    text-align: left;
    font-size: 14px;
}

.result.active {
    background: var(--surface-hover);
}

.glyph {
    width: 24px;
    height: 24px;
    flex: none;
    display: grid;
    place-items: center;
    border-radius: 6px;
    background: var(--surface-soft);
    color: var(--chat-muted);
    font-size: 12px;
}

.result-text {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.result.message .result-text,
.result.helper .result-text {
    flex-direction: column;
    gap: 1px;
}

.result-title {
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 700;
}

.result.message .result-title {
    font-weight: 400;
}

.result-title :deep(mark) {
    padding: 0 2px;
    border-radius: 3px;
    background: color-mix(in srgb, #f2b705 26%, transparent);
    color: inherit;
}

.result-detail,
.result-hint {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    color: var(--chat-muted);
}

.result-hint {
    font-family: ui-monospace, "Cascadia Code", Consolas, monospace;
}

.result-when {
    flex: none;
    font-size: 12px;
    color: var(--chat-faint);
}

kbd {
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    padding: 1px 6px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 4px;
    color: var(--chat-muted);
}

.enter {
    flex: none;
}

.date-pick {
    padding: 0 10px 10px;
}

.date-pick :deep(.calendar) {
    box-shadow: none;
}

.nothing {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 36px 0;
    color: var(--chat-muted);
    font-size: 13px;
}

.nothing strong {
    color: var(--chat-text);
    font-size: 15px;
}

.problem-line {
    margin: 6px 10px;
    font-size: 13px;
    color: #c4314f;
}

.search-foot {
    display: flex;
    gap: 16px;
    padding: 8px 14px;
    border-top: 1px solid var(--chat-line);
    font-size: 12px;
    color: var(--chat-muted);
}

.search-foot kbd {
    margin-right: 3px;
}
</style>
