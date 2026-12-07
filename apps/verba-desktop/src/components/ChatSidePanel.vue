<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref, watch } from "vue"
import { downloadFile } from "../api/media"
import type { ChatStats, FilesLinksItem, SearchHit } from "../api/types"
import { firstProblemOf, loadChatStats, loadFilesAndLinks, searchConversation } from "../api/verba"
import { dayOf, timeOf } from "../state/messageText"
import { activeConversation, isOnline, jumpToMessage, nicknameOf, verba } from "../state/verba"
import { faTimes } from "../icons"
import Icon from "./Icon.vue"
import SignedMedia from "./SignedMedia.vue"
import TeamRoomPanel from "./TeamRoomPanel.vue"

export type PanelTab = "search" | "files" | "stats" | "people" | "team"

const tab = defineModel<PanelTab>({ required: true })
defineProps<{ embedded?: boolean, searchOnly?: boolean }>()
const emit = defineEmits<{ close: [] }>()

const tabs = computed<{ id: PanelTab, label: string }[]>(() => [
    { id: "search", label: "Search" },
    { id: "files", label: "Files & links" },
    { id: "stats", label: "Stats" },
    { id: "people", label: "People" },
    ...(activeConversation.value?.team ? [{ id: "team" as PanelTab, label: "V·Team" }] : []),
])

const ulid = computed(() => activeConversation.value?.ulid ?? null)
const problem = ref<string | null>(null)

const searchQuery = ref("")
const hits = ref<SearchHit[]>([])
const hasMoreHits = ref(false)
const isSearching = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(searchQuery, (query) => {
    clearTimeout(searchTimer)
    if (query.trim().length < 2 || !ulid.value) {
        hits.value = []
        return
    }
    searchTimer = setTimeout(async () => {
        isSearching.value = true
        problem.value = null
        try {
            const result = await searchConversation(ulid.value!, query.trim())
            hits.value = result.items
            hasMoreHits.value = result.has_more
        } catch (error) {
            problem.value = firstProblemOf(error)
        } finally {
            isSearching.value = false
        }
    }, 300)
})

const fileKind = ref("all")
const fileSort = ref("newest")
const fileQuery = ref("")
const fileItems = ref<FilesLinksItem[]>([])
const fileCursor = ref<number | null>(null)

async function loadFiles(more = false) {
    if (!ulid.value) {
        return
    }
    problem.value = null
    try {
        const page = await loadFilesAndLinks({ kind: "verba", ulid: ulid.value }, fileKind.value, fileSort.value, fileQuery.value.trim(), more ? fileCursor.value : null)
        fileItems.value = more ? [...fileItems.value, ...page.items] : page.items
        fileCursor.value = page.next_cursor
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const statsRange = ref("7d")
const stats = ref<ChatStats | null>(null)

async function loadStats() {
    if (!ulid.value) {
        return
    }
    problem.value = null
    try {
        stats.value = await loadChatStats({ kind: "verba", ulid: ulid.value }, statsRange.value)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const heatLevels = ["#f3eef8", "#e2d6f0", "#c4a9e3", "#9d73cf", "#7c5cff", "#4b2aa8"]
const heat = computed(() => {
    const cells = Array.from({ length: 7 }, () => Array<number>(24).fill(0))
    stats.value?.hours.forEach(([weekday, hour, count]) => (cells[(weekday + 6) % 7][hour] = count))
    const busiest = Math.max(1, ...cells.flat())
    return cells.map((row) => row.map((count) => heatLevels[count ? Math.min(5, Math.ceil((count / busiest) * 5)) : 0]))
})

watch([tab, ulid], () => {
    if (tab.value === "files") {
        void loadFiles()
    } else if (tab.value === "stats") {
        void loadStats()
    }
}, { immediate: true })
watch([fileKind, fileSort], () => void loadFiles())
watch(statsRange, () => void loadStats())

let fileTimer: ReturnType<typeof setTimeout> | undefined
watch(fileQuery, () => {
    clearTimeout(fileTimer)
    fileTimer = setTimeout(() => void loadFiles(), 300)
})

const people = computed(() => activeConversation.value?.participants ?? [])

function openFilesItem(item: FilesLinksItem) {
    if (item.link) {
        void openUrl(item.link.url)
    } else if (item.file) {
        void downloadFile(item.file.url, item.file.name)
    } else {
        void jumpToMessage(item.message_id)
    }
}
</script>

<template>
    <aside class="panel" :class="{ embedded }" aria-label="Chat details">
        <header v-if="!embedded">
            <strong v-if="searchOnly" class="panel-title">Search in this chat</strong>
            <nav v-else class="tabs">
                <button v-for="item in tabs" :key="item.id" type="button" :class="{ active: tab === item.id }" @click="tab = item.id">{{ item.label }}</button>
            </nav>
            <button type="button" class="icon-button" aria-label="Close" @click="emit('close')"><Icon :icon="faTimes" /></button>
        </header>
        <div v-if="!ulid" class="content"><p class="muted-text">Search, files, stats and people are for Verba chats.</p></div>
        <div v-else class="content">
            <p v-if="problem" class="problem">{{ problem }}</p>

            <template v-if="tab === 'search'">
                <input v-model="searchQuery" class="field" placeholder="Search this chat" aria-label="Search this chat" autofocus>
                <p v-if="isSearching" class="muted-text">Searching…</p>
                <button v-for="hit in hits" :key="hit.message_id" type="button" class="hit" @click="jumpToMessage(hit.message_id)">
                    <span class="hit-meta"><strong>{{ hit.author }}</strong> {{ dayOf(hit.sent_at) }} {{ timeOf(hit.sent_at) }}</span>
                    <span>{{ hit.text }}</span>
                </button>
                <p v-if="searchQuery.trim().length >= 2 && !isSearching && !hits.length" class="muted-text">Nothing found.</p>
                <p v-if="hasMoreHits" class="muted-text">Showing the newest 50. Add words to narrow it down.</p>
            </template>

            <template v-else-if="tab === 'files'">
                <div class="row">
                    <select v-model="fileKind" class="field" aria-label="Kind">
                        <option value="all">All</option>
                        <option value="media">Media</option>
                        <option value="files">Files</option>
                        <option value="links">Links</option>
                    </select>
                    <select v-model="fileSort" class="field" aria-label="Order">
                        <option value="newest">Newest</option>
                        <option value="oldest">Oldest</option>
                    </select>
                </div>
                <input v-model="fileQuery" class="field" placeholder="Search files and links" aria-label="Search files and links">
                <button v-for="item in fileItems" :key="item.key" type="button" class="hit" @click="openFilesItem(item)">
                    <SignedMedia v-if="item.media?.thumbnail || item.media?.gif_url" :url="(item.media.thumbnail || item.media.gif_url)!" kind="image" />
                    <span v-if="item.file"><strong>{{ item.file.name }}</strong></span>
                    <span v-else-if="item.link" class="link">{{ item.link.text || item.link.url }}</span>
                    <span v-else-if="item.media?.name">{{ item.media.name }}</span>
                    <span class="hit-meta">{{ item.shared_by }} · {{ dayOf(item.sent_at) }}</span>
                </button>
                <p v-if="!fileItems.length" class="muted-text">Nothing shared here yet.</p>
                <button v-if="fileCursor" type="button" class="button" @click="loadFiles(true)">Show more</button>
            </template>

            <template v-else-if="tab === 'stats'">
                <select v-model="statsRange" class="field" aria-label="Period">
                    <option value="7d">7 days</option>
                    <option value="30d">30 days</option>
                    <option value="all">All time</option>
                </select>
                <template v-if="stats">
                    <div class="numbers">
                        <span>Messages<strong>{{ stats.messages }}</strong></span>
                        <span>Words<strong>{{ stats.words }}</strong></span>
                        <span>Streak<strong>{{ stats.streak }} d</strong></span>
                        <span>Busiest day<strong>{{ stats.busiest_day ? dayOf(stats.busiest_day.day) : "—" }}</strong></span>
                    </div>
                    <p class="label">When people chat</p>
                    <div class="heat">
                        <div v-for="(row, weekday) in heat" :key="weekday" class="heat-row">
                            <span v-for="(colour, hour) in row" :key="hour" :style="{ background: colour }" />
                        </div>
                    </div>
                    <p class="label">Who writes most</p>
                    <div v-for="person in stats.top_people" :key="person.name" class="person-line">
                        <span>{{ person.name }}</span><span class="muted-text">{{ person.messages }} messages</span>
                    </div>
                </template>
            </template>

            <TeamRoomPanel v-else-if="tab === 'team'" :ulid="ulid" />

            <template v-else>
                <p class="label">Who is in this chat · {{ people.length }}</p>
                <div v-for="person in people" :key="person.id" class="person-line">
                    <span><span class="presence" :class="{ online: isOnline(person.id) || person.id === verba.myId }" /> {{ nicknameOf(person.id, person.name) }}{{ person.id === verba.myId ? " (you)" : "" }}</span>
                    <span v-if="person.handle" class="muted-text">@{{ person.handle }}</span>
                </div>
            </template>
        </div>
    </aside>
</template>

<style scoped>
.panel {
    width: 320px;
    flex: none;
    border-left: 1px solid var(--chat-line);
    display: flex;
    flex-direction: column;
    background: var(--surface);
}

.panel-title {
    flex: 1;
    padding: 10px 0;
    font-size: 14px;
}

.panel.embedded {
    width: auto;
    border-left: 0;
}

.panel.embedded .content {
    padding: 16px 24px;
    max-width: 960px;
}

header {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 8px 8px 0 10px;
    border-bottom: 1px solid var(--chat-line);
}

.tabs {
    flex: 1;
    display: flex;
    gap: 2px;
    overflow-x: auto;
}

.tabs button {
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    padding: 8px 8px;
    font-size: 13px;
    white-space: nowrap;
    color: var(--chat-muted);
}

.tabs button.active {
    color: var(--chat-text);
    font-weight: 700;
    border-bottom-color: var(--desk-accent);
}

.content {
    flex: 1;
    overflow: auto;
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.field {
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 14px;
    background: var(--surface);
}

.row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
}

.hit {
    display: flex;
    flex-direction: column;
    gap: 2px;
    text-align: left;
    border: 1px solid var(--chat-line);
    background: var(--surface);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 13px;
}

.hit:hover {
    background: var(--surface-soft);
}

.hit-meta {
    font-size: 12px;
    color: var(--chat-muted);
}

.link {
    color: var(--link);
    overflow-wrap: anywhere;
}

.numbers {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
}

.numbers span {
    display: flex;
    flex-direction: column;
    font-size: 12px;
    color: var(--chat-muted);
}

.numbers strong {
    font-size: 20px;
    color: var(--chat-text);
}

.label {
    margin: 6px 0 0;
    font-size: 13px;
    font-weight: 700;
}

.heat {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.heat-row {
    display: grid;
    grid-template-columns: repeat(24, 1fr);
    gap: 2px;
}

.heat-row span {
    aspect-ratio: 1;
    border-radius: 2px;
}

.person-line {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    font-size: 14px;
}

.presence {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #9a9ab8;
    margin-right: 4px;
}

.presence.online {
    background: #2bac76;
}
</style>
