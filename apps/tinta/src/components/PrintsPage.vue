<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { t } from "../i18n"
import { isOpenFailure, isQueued, isSent, isToday, lookBack, station } from "../station/station"
import type { Print } from "../station/types"
import { kindLook } from "../station/wording"
import AppIcon from "./AppIcon.vue"
import PrintDetail from "./PrintDetail.vue"
import PrintRow from "./PrintRow.vue"

type TabName = "all" | "queue" | "failed" | "sent"
type DayName = "today" | "yesterday" | "week" | "month"

const DAY_MS = 86400000

const tabs: Array<{ value: TabName, name: () => string, holds: (print: Print) => boolean, empty: () => string }> = [
    { value: "all", name: () => t("All"), holds: () => true, empty: () => (day.value === "today" ? t("No prints today.") : t("No prints on these days.")) },
    { value: "queue", name: () => t("In the queue"), holds: isQueued, empty: () => t("Nothing is waiting.") },
    { value: "failed", name: () => t("Failed"), holds: isOpenFailure, empty: () => t("Nothing failed.") },
    { value: "sent", name: () => t("Sent"), holds: isSent, empty: () => t("Nothing sent yet.") },
]

const daysAgo = (days: number) => new Date(new Date().setHours(0, 0, 0, 0) - days * DAY_MS)

const days: Array<{ value: DayName, reach: number, name: () => string, heading: () => string, holds: (askedAt: Date) => boolean }> = [
    { value: "today", reach: 2, name: () => t("Today"), heading: () => t("Earlier today"), holds: (askedAt) => isToday(askedAt.toISOString()) },
    { value: "yesterday", reach: 2, name: () => t("Yesterday"), heading: () => t("Yesterday"), holds: (askedAt) => askedAt.toDateString() === daysAgo(1).toDateString() },
    { value: "week", reach: 7, name: () => t("Last 7 days"), heading: () => t("Earlier"), holds: (askedAt) => askedAt >= daysAgo(6) },
    { value: "month", reach: 30, name: () => t("Last 30 days"), heading: () => t("Earlier"), holds: (askedAt) => askedAt >= daysAgo(29) },
]

const tab = ref<TabName>("all")
const day = ref<DayName>("today")
const needle = ref("")
const selectedId = ref<number | null>(null)

const currentTab = computed(() => tabs.find((candidate) => candidate.value === tab.value) ?? tabs[0])
const currentDay = computed(() => days.find((candidate) => candidate.value === day.value) ?? days[0])

watch(currentDay, ({ reach }) => void lookBack(reach))

const allPrints = computed(() => station.value?.prints ?? [])
const waitingInOrder = computed(() => allPrints.value.filter((print) => print.state === "waiting").sort((first, second) => first.askedAt.localeCompare(second.askedAt) || first.id - second.id))
const nextId = computed(() => waitingInOrder.value[0]?.id)
const queue = computed(() => [...allPrints.value.filter((print) => print.state === "printing"), ...waitingInOrder.value])
const printsOfDay = computed(() => [...(day.value === "yesterday" ? [] : queue.value), ...allPrints.value.filter((print) => !isQueued(print) && currentDay.value.holds(new Date(print.askedAt)))])

const searchTextOf = (print: Print) => `${kindLook[print.kind].name()} ${print.reference} ${print.printer} ${print.askedBy}`.toLowerCase()
const shown = computed(() => printsOfDay.value.filter((print) => currentTab.value.holds(print) && searchTextOf(print).includes(needle.value.trim().toLowerCase())))

const groups = computed(() => {
    if (tab.value !== "all") {
        return [{ heading: "", prints: shown.value }]
    }
    return [
        { heading: t("In the queue"), prints: shown.value.filter(isQueued) },
        { heading: currentDay.value.heading(), prints: shown.value.filter((print) => !isQueued(print)) },
    ].filter((group) => group.prints.length > 0)
})

const selected = computed(() => allPrints.value.find((print) => print.id === selectedId.value) ?? null)
const emptyText = computed(() => (needle.value.trim() ? t("No print matches that.") : currentTab.value.empty()))
</script>

<template>
    <div class="prints">
        <div class="list">
            <div class="top">
                <h1>{{ t("Prints") }}</h1>
                <label class="field search"><AppIcon name="search" /><input v-model="needle" type="search" :aria-label="t('Find a print')" :placeholder="t('Note, printer or person')"></label>
                <select v-model="day" class="field" :aria-label="t('Day')"><option v-for="choice in days" :key="choice.value" :value="choice.value">{{ choice.name() }}</option></select>
            </div>
            <div class="tabs">
                <button v-for="choice in tabs" :key="choice.value" type="button" :class="{ current: tab === choice.value }" :aria-pressed="tab === choice.value" @click="tab = choice.value">
                    {{ choice.name() }}<span class="count" :class="{ failed: choice.value === 'failed' && printsOfDay.some(isOpenFailure) }">{{ printsOfDay.filter(choice.holds).length }}</span>
                </button>
            </div>
            <div class="rows">
                <section v-for="group in groups" :key="group.heading">
                    <h2 v-if="group.heading">{{ group.heading }}</h2>
                    <PrintRow v-for="print in group.prints" :key="print.id" :print="print" :is-selected="print.id === selectedId" :is-next="print.id === nextId" @click="selectedId = print.id" />
                </section>
                <div v-if="shown.length === 0" class="empty muted"><AppIcon name="prints" />{{ emptyText }}</div>
            </div>
        </div>
        <aside :aria-label="t('Selected print')">
            <PrintDetail v-if="selected" :print="selected" :is-next="selected.id === nextId" />
            <div v-else class="muted">{{ t("Choose a print to see what happened to it.") }}</div>
        </aside>
    </div>
</template>

<style scoped>
.prints {
    flex: 1;
    min-height: 0;
    display: flex;
}

.list {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 22px 16px 0;
}

.top {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 8px;
}

h1 {
    flex: 1;
}

.search {
    flex: 0 1 270px;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 0 12px;
    color: var(--muted);
}

.search:focus-within {
    border-color: var(--accent);
}

.search .icon {
    font-size: 19px;
}

.search input {
    flex: 1;
    min-width: 0;
    height: 34px;
    padding: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--text);
}

.tabs {
    display: flex;
    gap: 2px;
    margin: 0 8px;
    border-bottom: 1px solid var(--line);
}

.tabs button {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 42px;
    padding: 8px 12px;
    border: 0;
    border-bottom: 3px solid transparent;
    background: transparent;
    color: var(--muted);
    font-weight: 700;
    white-space: nowrap;
}

.tabs button:hover {
    color: var(--text);
}

.tabs button.current {
    border-color: var(--accent);
    color: var(--text);
}

.count {
    font-weight: 400;
}

.count.failed {
    min-width: 22px;
    padding: 0 6px;
    border-radius: 99px;
    background: var(--bad-bg);
    color: var(--bad);
    font-weight: 700;
    line-height: 22px;
    text-align: center;
}

.rows {
    flex: 1;
    min-height: 0;
    padding-bottom: 16px;
    overflow: auto;
}

section {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

h2 {
    padding: 8px 12px 4px;
    font-size: 15px;
    line-height: 20px;
}

.empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
    padding: 60px 14px;
}

.empty .icon {
    font-size: 44px;
}

aside {
    flex: none;
    width: 322px;
    padding: 24px 22px;
    border-left: 1px solid var(--line);
    overflow: auto;
}

@media (max-width: 1040px) {
    aside {
        width: 296px;
        padding: 24px 18px;
    }
}
</style>
