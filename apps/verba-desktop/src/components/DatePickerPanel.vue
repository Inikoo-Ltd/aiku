<script setup lang="ts">
import { computed, ref } from "vue"
import { localeTag, t } from "../i18n"
import { faChevronLeft, faChevronRight } from "../icons"
import Icon from "./Icon.vue"

const props = defineProps<{ modelValue: string | null, max?: string | null, min?: string | null }>()
const emit = defineEmits<{ "update:modelValue": [value: string | null], picked: [value: string | null] }>()

const isoOf = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`
const today = isoOf(new Date())
const start = props.modelValue ? new Date(`${props.modelValue}T12:00:00`) : new Date()
const month = ref(new Date(start.getFullYear(), start.getMonth(), 1))

const title = computed(() => month.value.toLocaleDateString(localeTag(), { month: "long", year: "numeric" }))

const weekdays = computed(() => {
    const format = new Intl.DateTimeFormat(localeTag(), { weekday: "short" })
    return Array.from({ length: 7 }, (_, index) => format.format(new Date(2024, 0, index + 1)))
})

const days = computed(() => {
    const first = month.value
    const offset = (first.getDay() + 6) % 7
    return Array.from({ length: 42 }, (_, index) => {
        const date = new Date(first.getFullYear(), first.getMonth(), index - offset + 1)
        const iso = isoOf(date)
        return {
            iso,
            day: date.getDate(),
            isOtherMonth: date.getMonth() !== first.getMonth(),
            isToday: iso === today,
            isChosen: iso === props.modelValue,
            isOff: (!!props.max && iso > props.max) || (!!props.min && iso < props.min),
        }
    })
})

const step = (months: number) => (month.value = new Date(month.value.getFullYear(), month.value.getMonth() + months, 1))

function pick(value: string | null) {
    emit("update:modelValue", value)
    emit("picked", value)
}
</script>

<template>
    <div class="calendar" role="dialog" :aria-label="t('Choose a date')">
        <header class="calendar-head">
            <button type="button" class="nav" :aria-label="t('Previous month')" @click="step(-1)"><Icon :icon="faChevronLeft" /></button>
            <strong>{{ title }}</strong>
            <button type="button" class="nav" :aria-label="t('Next month')" @click="step(1)"><Icon :icon="faChevronRight" /></button>
        </header>
        <div class="grid">
            <span v-for="weekday in weekdays" :key="weekday" class="weekday">{{ weekday }}</span>
            <button
                v-for="day in days"
                :key="day.iso"
                type="button"
                class="day"
                :class="{ other: day.isOtherMonth, today: day.isToday, chosen: day.isChosen }"
                :disabled="day.isOff"
                :aria-label="day.iso"
                :aria-pressed="day.isChosen"
                @click="pick(day.iso)"
            >{{ day.day }}</button>
        </div>
        <footer class="calendar-foot">
            <button type="button" class="link" @click="pick(null)">{{ t("Clear") }}</button>
            <button type="button" class="link" @click="pick(today)">{{ t("Today") }}</button>
        </footer>
    </div>
</template>

<style scoped>
.calendar {
    width: 272px;
    padding: 12px;
    background: var(--surface);
    color: var(--chat-text);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    box-shadow: var(--shadow-pop);
}

.calendar-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 14px;
}

.nav {
    width: 28px;
    height: 28px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: var(--chat-muted);
    font-size: 12px;
}

.nav:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 2px;
}

.weekday {
    text-align: center;
    font-size: 11px;
    font-weight: 700;
    color: var(--chat-faint);
    padding: 4px 0;
}

.day {
    height: 32px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
}

.day:hover:not(:disabled) {
    background: var(--surface-hover);
}

.day.other {
    color: var(--chat-faint);
}

.day.today {
    box-shadow: inset 0 0 0 1px var(--chat-line-strong);
    font-weight: 700;
}

.day.chosen {
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-weight: 700;
    box-shadow: none;
}

.day:disabled {
    opacity: 0.3;
    cursor: default;
}

.calendar-foot {
    display: flex;
    justify-content: space-between;
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px solid var(--chat-line);
}

.link {
    border: 0;
    background: transparent;
    padding: 4px 6px;
    border-radius: 6px;
    color: var(--desk-accent);
    font-size: 13px;
    font-weight: 700;
}

.link:hover {
    background: var(--surface-hover);
}
</style>
