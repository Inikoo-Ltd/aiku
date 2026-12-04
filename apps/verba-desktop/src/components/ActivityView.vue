<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import type { ActivityItem, Avatar } from "../api/types"
import { firstProblemOf, loadActivity, markActivityRead, markActivitySeen } from "../api/verba"
import { faCheckDouble } from "../icons"
import { openVerbaLink } from "../state/links"
import { dayOf, timeOf } from "../state/messageText"
import { refreshActivityUnread } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const KINDS = [
    { id: "all", label: "All" },
    { id: "dms", label: "Direct messages" },
    { id: "mentions", label: "Mentions" },
    { id: "threads", label: "Threads" },
]
const KIND_LABELS: Record<string, string> = { mention: "mentioned you", thread: "replied in a thread", dm: "wrote to you", summary: "Call summary" }

const kind = ref("all")
const items = ref<ActivityItem[]>([])
const nextBefore = ref<string | null>(null)
const problem = ref<string | null>(null)
const isLoading = ref(false)

async function load(more = false) {
    isLoading.value = true
    problem.value = null
    try {
        const page = await loadActivity(kind.value, more ? nextBefore.value : null)
        items.value = more ? [...items.value, ...page.items] : page.items
        nextBefore.value = page.next_before
        void refreshActivityUnread().catch(() => undefined)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isLoading.value = false
    }
}

async function open(item: ActivityItem) {
    if (item.is_unread) {
        item.is_unread = false
        void markActivityRead(item.read_key).then(refreshActivityUnread).catch(() => undefined)
    }
    await openVerbaLink(item.url)
}

async function markAllRead() {
    items.value.forEach((item) => (item.is_unread = false))
    await markActivitySeen().catch(() => undefined)
    await refreshActivityUnread().catch(() => undefined)
}

const avatarUrl = (avatar: string | Avatar | null | undefined) => (typeof avatar === "string" ? avatar : avatar?.original ?? null)

watch(kind, () => void load())
onMounted(() => void load())
</script>

<template>
    <main class="activity">
        <header>
            <h1>Activity</h1>
            <button type="button" class="button" @click="markAllRead"><Icon :icon="faCheckDouble" /> Mark all as read</button>
        </header>
        <nav class="tabs">
            <button v-for="option in KINDS" :key="option.id" type="button" :class="{ active: kind === option.id }" @click="kind = option.id">{{ option.label }}</button>
        </nav>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div class="items">
            <button v-for="item in items" :key="item.key" type="button" class="item" :class="{ unread: item.is_unread }" @click="open(item)">
                <PersonAvatar :name="item.who ?? 'Verba'" :url="avatarUrl(item.avatar)" :colour-id="item.user_id ?? 0" :size="36" />
                <span class="item-text">
                    <span><strong>{{ item.who ?? "Verba" }}</strong> {{ KIND_LABELS[item.kind] ?? "" }}<span v-if="item.where" class="muted-text"> in {{ item.where }}</span></span>
                    <span v-if="item.text" class="excerpt">{{ item.text }}</span>
                    <span v-if="item.replies" class="muted-text">{{ item.replies }} {{ item.replies === 1 ? "reply" : "replies" }}</span>
                </span>
                <span class="when">{{ dayOf(item.at) }}<br>{{ timeOf(item.at) }}</span>
            </button>
            <p v-if="!isLoading && !items.length" class="muted-text">Nothing in the last 30 days.</p>
            <button v-if="nextBefore" type="button" class="button" :disabled="isLoading" @click="load(true)">Show older</button>
        </div>
    </main>
</template>

<style scoped>
.activity {
    flex: 1;
    min-width: 0;
    overflow: auto;
    padding: 24px 32px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    background: #fbfafc;
}

header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 900;
}

header .button {
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

.tabs {
    display: flex;
    gap: 4px;
    border-bottom: 1px solid #eeedf2;
}

.tabs button {
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    padding: 8px 12px;
    font-size: 14px;
    color: var(--chat-muted);
}

.tabs button.active {
    color: var(--chat-text);
    font-weight: 700;
    border-bottom-color: var(--desk-accent);
}

.items {
    display: flex;
    flex-direction: column;
    gap: 4px;
    max-width: 820px;
}

.item {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    text-align: left;
    border: 1px solid transparent;
    background: #ffffff;
    border-radius: 10px;
    padding: 10px 12px;
}

.item:hover {
    border-color: #e6e3ec;
}

.item.unread {
    border-left: 3px solid var(--desk-badge);
}

.item-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    font-size: 14px;
}

.excerpt {
    color: #3f3e48;
    overflow-wrap: anywhere;
}

.when {
    font-size: 12px;
    color: var(--chat-muted);
    text-align: right;
    white-space: nowrap;
}
</style>
