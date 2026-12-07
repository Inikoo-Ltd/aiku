<script setup lang="ts">
import { computed, ref, watch } from "vue"
import type { ChatStats } from "../api/types"
import { chatPathOf, firstProblemOf, loadChatStats, type ChatPlace } from "../api/verba"
import { dayOf } from "../state/messageText"

const props = defineProps<{ place: ChatPlace }>()

const RANGES = [
    { id: "7d", label: "7 days" },
    { id: "30d", label: "30 days" },
    { id: "all", label: "All time" },
]
const WEEKDAYS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"]
const HEAT = ["#f3eef8", "#e2d6f0", "#c4a9e3", "#9d73cf", "#7c5cff", "#4b2aa8"]

const range = ref("7d")
const stats = ref<ChatStats | null>(null)
const problem = ref<string | null>(null)

const heat = computed(() => {
    const cells = Array.from({ length: 7 }, () => Array<number>(24).fill(0))
    stats.value?.hours.forEach(([weekday, hour, count]) => (cells[(weekday + 6) % 7][hour] = count))
    const busiest = Math.max(1, ...cells.flat())
    return cells.map((row) => row.map((count) => ({ count, colour: HEAT[count ? Math.min(5, Math.ceil((count / busiest) * 5)) : 0] })))
})

const topMax = computed(() => Math.max(1, ...(stats.value?.top_people ?? []).map((person) => person.messages)))

watch(() => [chatPathOf(props.place), range.value], async () => {
    problem.value = null
    try {
        stats.value = await loadChatStats(props.place, range.value)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}, { immediate: true })
</script>

<template>
    <section class="stats-view">
        <div class="toolbar">
            <div class="segments">
                <button v-for="option in RANGES" :key="option.id" type="button" :class="{ active: range === option.id }" @click="range = option.id">{{ option.label }}</button>
            </div>
        </div>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div v-if="stats" class="content">
            <div class="cards">
                <div class="card"><span>Messages</span><strong>{{ stats.messages.toLocaleString() }}</strong></div>
                <div class="card"><span>Words</span><strong>{{ stats.words.toLocaleString() }}</strong></div>
                <div class="card"><span>Active days</span><strong>{{ stats.active_days }}</strong></div>
                <div class="card"><span>Streak</span><strong>{{ stats.streak }} <small>best {{ stats.best_streak }}</small></strong></div>
                <div class="card"><span>Busiest day</span><strong>{{ stats.busiest_day ? dayOf(stats.busiest_day.day) : "—" }}</strong></div>
            </div>

            <h3>When people chat</h3>
            <div class="heat">
                <span class="corner" />
                <span v-for="hour in 24" :key="`h${hour}`" class="hour">{{ (hour - 1) % 3 === 0 ? hour - 1 : "" }}</span>
                <template v-for="(row, weekday) in heat" :key="weekday">
                    <span class="weekday">{{ WEEKDAYS[weekday] }}</span>
                    <span v-for="(cell, hour) in row" :key="hour" class="cell" :style="{ background: cell.colour }" :title="`${WEEKDAYS[weekday]} ${hour}:00 · ${cell.count} messages`" />
                </template>
            </div>

            <h3>Who writes most</h3>
            <div class="people">
                <div v-for="person in stats.top_people" :key="person.name" class="person">
                    <span class="name">{{ person.name }}</span>
                    <span class="bar"><span :style="{ width: `${(person.messages / topMax) * 100}%` }" /></span>
                    <span class="count">{{ person.messages }}</span>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.stats-view {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
}

.toolbar {
    padding: 12px 24px;
    border-bottom: 1px solid var(--chat-line);
}

.segments {
    display: inline-flex;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    overflow: hidden;
}

.segments button {
    border: 0;
    background: var(--surface);
    padding: 6px 14px;
    font-size: 13px;
}

.segments button + button {
    border-left: 1px solid var(--chat-line-strong);
}

.segments button.active {
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-weight: 700;
}

.content {
    flex: 1;
    overflow: auto;
    padding: 16px 24px 24px;
    max-width: 980px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 10px;
}

.card {
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.card span {
    font-size: 12px;
    color: var(--chat-muted);
}

.card strong {
    font-size: 22px;
    font-weight: 900;
}

.card small {
    font-size: 12px;
    font-weight: 400;
    color: var(--chat-muted);
}

h3 {
    margin: 22px 0 10px;
    font-size: 14px;
    font-weight: 900;
}

.heat {
    display: grid;
    grid-template-columns: 36px repeat(24, minmax(0, 1fr));
    gap: 3px;
    align-items: center;
}

.hour,
.weekday {
    font-size: 11px;
    color: var(--chat-muted);
}

.cell {
    aspect-ratio: 1;
    border-radius: 3px;
}

.people {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.person {
    display: grid;
    grid-template-columns: 180px 1fr 50px;
    gap: 10px;
    align-items: center;
    font-size: 14px;
}

.bar {
    height: 10px;
    background: var(--surface-soft);
    border-radius: 999px;
    overflow: hidden;
}

.bar span {
    display: block;
    height: 100%;
    background: var(--desk-accent);
    border-radius: 999px;
}

.count {
    text-align: right;
    color: var(--chat-muted);
}
</style>
