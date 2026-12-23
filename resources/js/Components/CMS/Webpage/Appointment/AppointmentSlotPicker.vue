<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faGlobe } from "@fal"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

library.add(faGlobe)

const props = defineProps<{
    slots: Record<string, string[]>
    timezone?: string
    confirmLabel?: string
    error?: string
    isLoading?: boolean
    hideTitle?: boolean
}>()

const emits = defineEmits<{
    (e: "confirm"): void
}>()

const selectedDate = defineModel<Date | null>("date", { default: null })
const selectedTime = defineModel<string | null>("time", { default: null })

const toIsoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`
const fromIsoDate = (iso: string): Date => {
    const [year, month, day] = iso.split("-").map(Number)
    return new Date(year, month - 1, day)
}

const availableDates = computed(() => Object.keys(props.slots ?? {}).sort())
const availableDateSet = computed(() => new Set(availableDates.value))
const today = new Date()
today.setHours(0, 0, 0, 0)
const maxDate = computed(() => (availableDates.value.length ? fromIsoDate(availableDates.value[availableDates.value.length - 1]) : today))
const disabledDates = computed(() => {
    const disabled: Date[] = []
    for (const day = new Date(today); day <= maxDate.value; day.setDate(day.getDate() + 1)) {
        if (!availableDateSet.value.has(toIsoDate(day))) {
            disabled.push(new Date(day))
        }
    }
    return disabled
})

const timesForDate = computed(() => (selectedDate.value ? props.slots?.[toIsoDate(selectedDate.value)] ?? [] : []))

watch(selectedDate, () => {
    selectedTime.value = null
})

const dayHeading = (date: Date) => date.toLocaleDateString(undefined, { weekday: "long", month: "long", day: "numeric" })

const clock = ref(new Date())
const clockTimer = setInterval(() => (clock.value = new Date()), 30000)
onBeforeUnmount(() => clearInterval(clockTimer))
const timezoneNow = computed(() => {
    try {
        return clock.value.toLocaleTimeString(undefined, { hour: "2-digit", minute: "2-digit", timeZone: props.timezone })
    } catch {
        return ""
    }
})

const locale = useLocaleStore()
</script>

<template>
    <section class="appointment-pick">
        <div class="min-w-0 flex-1">
            <h3 v-if="!hideTitle" class="mb-6 text-xl font-bold text-slate-800">{{ ctrans("Select a Date & Time") }}</h3>

            <div v-if="!availableDates.length" class="py-10 text-center text-sm text-slate-500">
                {{ ctrans("No free times right now. Please check again later.") }}
            </div>

            <template v-else>
                <DatePicker
                    v-model="selectedDate"
                    inline
                    :showOtherMonths="false"
                    :minDate="today"
                    :maxDate="maxDate"
                    :disabledDates="disabledDates"
                    :locale="locale.language.code"
                    :weekStart="1"
                    fluid
                    panelClass="appointment-calendar" />

                <div v-if="timezone" class="mt-6">
                    <div class="text-sm font-bold text-slate-800">{{ ctrans("Time zone") }}</div>
                    <div class="mt-1 flex items-center gap-1.5 text-sm text-slate-700">
                        <FontAwesomeIcon icon="fal fa-globe" fixed-width aria-hidden="true" />
                        {{ timezone }}<template v-if="timezoneNow"> ({{ timezoneNow }})</template>
                    </div>
                </div>
            </template>
        </div>

        <div v-if="selectedDate" class="appointment-times">
            <div class="mb-4 shrink-0 text-base text-slate-800">{{ dayHeading(selectedDate) }}</div>
            <div class="appointment-times-frame">
                <div class="appointment-times-list">
                    <div v-for="time in timesForDate" :key="time" class="appointment-time-row">
                        <button
                            type="button"
                            class="appointment-time"
                            :class="time === selectedTime ? 'appointment-time-selected' : ''"
                            :aria-pressed="time === selectedTime"
                            @click="selectedTime = time">
                            {{ time }}
                        </button>
                        <button
                            v-if="confirmLabel && time === selectedTime" type="button"
                            class="appointment-time appointment-time-next"
                            :disabled="isLoading"
                            @click="emits('confirm')">
                            <LoadingIcon v-if="isLoading" />
                            <template v-else>{{ confirmLabel }}</template>
                        </button>
                    </div>
                </div>
            </div>
            <p v-if="error" class="mt-3 text-sm text-red-600">{{ error }}</p>
        </div>
    </section>
</template>

<style scoped>
:deep(.appointment-calendar.dp--menu) {
    width: 100%;
    min-width: 0;
    --dp-menu-min-width: 0;
    border: 0;
    box-shadow: none;
    background: transparent;
    --dp-cell-size: 2.75rem;
    --dp-cell-padding: 0;
    --dp-menu-padding: 0;
    --dp-text-color: #334155;
}

:deep(.appointment-calendar .dp--menu-inner),
:deep(.appointment-calendar .dp--instance-calendar),
:deep(.appointment-calendar .dp--calendar),
:deep(.appointment-calendar .dp--calendar > div) {
    width: 100%;
    padding: 0;
}

:deep(.appointment-calendar .dp--header-wrap > .dp--month-year-wrap) {
    justify-content: center;
    gap: 1.5rem;
    margin-bottom: 0.5rem;
}

:deep(.appointment-calendar .dp--month-year-wrap .dp--month-year-wrap) {
    width: auto;
    flex: none;
    gap: 0.35rem;
}

:deep(.appointment-calendar .dp--month-year-select) {
    width: auto;
    padding: 0;
    font-size: 0.875rem;
    font-weight: 600;
    color: #1e293b;
}

:deep(.appointment-calendar .dp--month-year-select:hover) {
    background: transparent;
}

:deep(.appointment-calendar .dp--inner-nav) {
    color: #64748b;
}

:deep(.appointment-calendar .dp--arrow-btn-nav:last-child .dp--inner-nav) {
    color: var(--theme-color-0);
}

:deep(.appointment-calendar .dp--inner-nav-disabled) {
    color: #cbd5e1;
    background: transparent;
}

:deep(.appointment-calendar .dp--calendar-header) {
    font-weight: 400;
}

:deep(.appointment-calendar .dp--calendar-header-item) {
    width: auto;
    flex: 1;
    padding: 0 0 0.5rem;
    font-size: 0.75rem;
    color: #334155;
}

:deep(.appointment-calendar .dp--calendar-header-separator) {
    display: none;
}

:deep(.appointment-calendar .dp--calendar-item) {
    display: flex;
    flex: 1;
    justify-content: center;
    padding: 0.125rem;
}

:deep(.appointment-calendar .dp--cell-inner) {
    position: relative;
    width: 2.5rem;
    height: 2.5rem;
    padding: 0;
    border: 0;
    border-radius: 9999px;
    font-size: 0.95rem;
    line-height: 1;
    background: color-mix(in srgb, var(--theme-color-0) 9%, white);
    color: var(--theme-color-0);
    font-weight: 600;
}

:deep(.appointment-calendar .dp--cell-inner:hover),
:deep(.appointment-calendar .dp--date-hoverable:hover) {
    background: color-mix(in srgb, var(--theme-color-0) 20%, white);
    color: var(--theme-color-0);
}

:deep(.appointment-calendar .dp--cell-inner:empty),
:deep(.appointment-calendar .dp--cell-offset),
:deep(.appointment-calendar .dp--cell-offset:hover),
:deep(.appointment-calendar .dp--cell-disabled),
:deep(.appointment-calendar .dp--cell-disabled:hover) {
    background: transparent;
    color: #94a3b8;
    font-weight: 400;
}

:deep(.appointment-calendar .dp--active),
:deep(.appointment-calendar .dp--active:hover) {
    background: var(--theme-color-0);
    color: var(--theme-color-1);
    font-weight: 700;
}

:deep(.appointment-calendar .dp--today) {
    border: 0;
}

:deep(.appointment-calendar .dp--today)::after {
    position: absolute;
    bottom: 0.3rem;
    width: 0.25rem;
    height: 0.25rem;
    border-radius: 9999px;
    background: currentColor;
    content: "";
}

@media (max-width: 639px) {
    :deep(.appointment-calendar .dp--cell-inner) {
        width: 2rem;
        height: 2rem;
        font-size: 0.875rem;
    }
}

.appointment-pick {
    display: flex;
    min-width: 0;
    flex: 1 1 0%;
    flex-direction: column;
    gap: 1.5rem;
}

.appointment-times {
    display: flex;
    flex-direction: column;
}

.appointment-times-frame {
    position: relative;
    min-height: 0;
    flex: 1 1 0%;
}

.appointment-times-list {
    display: flex;
    max-height: 24rem;
    flex-direction: column;
    gap: 0.625rem;
    overflow-y: auto;
    padding-right: 0.25rem;
    scrollbar-width: thin;
}

.appointment-time-row {
    display: flex;
    flex-shrink: 0;
    gap: 0.5rem;
}

.appointment-time {
    height: 52px;
    min-width: 0;
    flex: 1 1 0%;
    border: 1px solid color-mix(in srgb, var(--theme-color-0) 50%, white);
    border-radius: 0.25rem;
    background: #ffffff;
    color: var(--theme-color-0);
    font-size: 1rem;
    font-weight: 700;
    transition: background-color 0.15s, border-color 0.15s, box-shadow 0.15s, opacity 0.15s;
}

.appointment-time:hover {
    border-color: var(--theme-color-0);
    box-shadow: inset 0 0 0 1px var(--theme-color-0);
}

.appointment-time-selected,
.appointment-time-selected:hover {
    border-color: #475569;
    background: #475569;
    box-shadow: none;
    color: #ffffff;
}

.appointment-time-next,
.appointment-time-next:hover {
    border-color: var(--theme-color-0);
    background: var(--theme-color-0);
    box-shadow: none;
    color: var(--theme-color-1);
}

.appointment-time-next:hover {
    opacity: 0.9;
}

@media (min-width: 1024px) {
    .appointment-pick {
        flex-direction: row;
    }

    .appointment-times {
        width: 220px;
        flex-shrink: 0;
        padding-top: 3.5rem;
    }

    .appointment-times-list {
        position: absolute;
        inset: 0;
        max-height: none;
    }
}
</style>
