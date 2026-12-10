<script setup lang="ts">
import { computed, ref, watch } from "vue"
import type { ChatStats } from "../api/types"
import { chatPathOf, firstProblemOf, loadChatStats, type ChatPlace } from "../api/verba"
import PersonAvatar from "./PersonAvatar.vue"
import { localeTag, phrase, t, tp } from "../i18n"
import { dayOf } from "../state/messageText"

const props = defineProps<{ place: ChatPlace }>()

const RANGES = [
    { id: "7d", label: phrase("7 days") },
    { id: "30d", label: phrase("30 days") },
    { id: "all", label: phrase("All time") },
]
const WEEKDAYS = [phrase("Mon"), phrase("Tue"), phrase("Wed"), phrase("Thu"), phrase("Fri"), phrase("Sat"), phrase("Sun")]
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

const picked = ref<{ weekday: number, hour: number, count: number, left: number, top: number, below: boolean } | null>(null)
const isLoading = ref(false)
let loadRun = 0

watch(() => [chatPathOf(props.place), range.value], async () => {
    const run = ++loadRun
    problem.value = null
    picked.value = null
    isLoading.value = true
    try {
        const loaded = await loadChatStats(props.place, range.value)
        if (run === loadRun) {
            stats.value = loaded
        }
    } catch (error) {
        if (run === loadRun) {
            problem.value = firstProblemOf(error)
        }
    } finally {
        if (run === loadRun) {
            isLoading.value = false
        }
    }
}, { immediate: true })

const DAY_NAMES = [phrase("Mondays"), phrase("Tuesdays"), phrase("Wednesdays"), phrase("Thursdays"), phrase("Fridays"), phrase("Saturdays"), phrase("Sundays")]

const slotTitle = computed(() => (picked.value ? t(":day, :from to :to", { day: t(DAY_NAMES[picked.value.weekday]), from: `${String(picked.value.hour).padStart(2, "0")}:00`, to: `${String((picked.value.hour + 1) % 24).padStart(2, "0")}:00` }) : ""))

function showSlot(weekday: number, hour: number, count: number, event: MouseEvent) {
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
    const below = rect.bottom + 132 < window.innerHeight
    picked.value = { weekday, hour, count, left: Math.min(Math.max(8, rect.left + rect.width / 2 - 130), window.innerWidth - 268), top: below ? rect.bottom + 8 : rect.top - 8, below }
}

const busiestCount = computed(() => Math.max(0, ...heat.value.flat().map((cell) => cell.count)))
const shareOf = (count: number) => (stats.value?.messages ? Math.round((count / stats.value.messages) * 100) : 0)
</script>

<template>
    <section class="stats-view">
        <div class="toolbar">
            <div class="segments">
                <button v-for="option in RANGES" :key="option.id" type="button" :class="{ active: range === option.id }" @click="range = option.id">{{ t(option.label) }}</button>
            </div>
        </div>
        <p v-if="problem" class="problem">{{ problem }}</p>
        <div v-if="stats" class="content" :class="{ loading: isLoading }">
            <div class="cards">
                <div class="card"><span>{{ t("Messages") }}</span><strong>{{ stats.messages.toLocaleString(localeTag()) }}</strong></div>
                <div class="card"><span>{{ t("Words") }}</span><strong>{{ stats.words.toLocaleString(localeTag()) }}</strong></div>
                <div class="card"><span>{{ t("Active days") }}</span><strong>{{ stats.active_days }}</strong></div>
                <div class="card"><span>{{ t("Streak") }}</span><strong>{{ stats.streak }} <small>{{ t("best :count", { count: stats.best_streak }) }}</small></strong></div>
                <div class="card"><span>{{ t("Busiest day") }}</span><strong>{{ stats.busiest_day ? dayOf(stats.busiest_day.day) : "—" }}</strong></div>
            </div>

            <h3>{{ t("When people chat") }}</h3>
            <div class="heat">
                <span class="corner" />
                <span v-for="hour in 24" :key="`h${hour}`" class="hour">{{ (hour - 1) % 3 === 0 ? hour - 1 : "" }}</span>
                <template v-for="(row, weekday) in heat" :key="weekday">
                    <span class="weekday">{{ t(WEEKDAYS[weekday]) }}</span>
                    <span v-for="(cell, hour) in row" :key="hour" class="cell" :class="{ empty: !cell.count, picked: picked?.weekday === weekday && picked?.hour === hour }" :style="{ background: cell.colour }" :aria-label="t(':day :hour:00, :count messages', { day: t(WEEKDAYS[weekday]), hour, count: cell.count })" @mouseenter="showSlot(weekday, hour, cell.count, $event)" @mouseleave="picked = null" />
                </template>
            </div>

            <Teleport to="body">
                <Transition name="slot-fade">
                    <div v-if="picked" class="slot" :class="{ above: !picked.below }" role="tooltip" :style="{ left: `${picked.left}px`, top: `${picked.top}px` }">
                        <p class="slot-title">{{ slotTitle }}</p>
                        <p class="slot-count-line"><strong>{{ picked.count }}</strong> {{ tp("message", "messages", picked.count) }}<template v-if="picked.count"> · {{ t(":share% of this period", { share: shareOf(picked.count) }) }}</template></p>
                        <p v-if="picked.count && picked.count === busiestCount" class="slot-note">{{ t("The busiest hour of the week") }}</p>
                        <p v-else-if="!picked.count" class="slot-note">{{ t("Nobody writes at this time") }}</p>
                    </div>
                </Transition>
            </Teleport>

            <h3>{{ t("Who writes most") }}</h3>
            <div class="people">
                <div v-for="person in stats.top_people" :key="person.name" class="person">
                    <span class="name"><PersonAvatar :name="person.name" :url="typeof person.avatar === 'string' ? person.avatar : person.avatar?.original ?? null" :size="22" :radius="999" /><span>{{ person.name }}</span></span>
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
    padding: 0;
    border: 0;
    border-radius: 3px;
    cursor: default;
    transition: transform 0.12s var(--ease-out), box-shadow 0.12s var(--ease-out);
}

.cell:hover:not(.empty),
.cell.picked {
    transform: scale(1.12);
    box-shadow: 0 0 0 2px var(--desk-accent);
    position: relative;
    z-index: 1;
}

.cell.empty {
    cursor: default;
}

.content {
    transition: opacity 0.15s;
}

.content.loading {
    opacity: 0.55;
}

.slot {
    position: fixed;
    z-index: 70;
    width: 260px;
    padding: 10px 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface);
    color: var(--chat-text);
    box-shadow: var(--shadow-pop);
    pointer-events: none;
}

.slot.above {
    transform: translateY(-100%);
}

.slot-title {
    margin: 0;
    font-size: 14px;
    font-weight: 900;
}

.slot-count-line {
    margin: 4px 0 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.slot-count-line strong {
    color: var(--chat-text);
}

.slot-note {
    margin: 6px 0 0;
    font-size: 12px;
    color: var(--desk-accent);
    font-weight: 700;
}

.slot-fade-enter-active,
.slot-fade-leave-active {
    transition: opacity 0.12s ease-out;
}

.slot-fade-enter-from,
.slot-fade-leave-to {
    opacity: 0;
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
.name {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.name span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
