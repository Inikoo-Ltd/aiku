<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChartBar, faBook } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faChartBar, faBook)

type Range = "7d" | "30d" | "all"

type ChatStats = {
    range: Range
    from: string | null
    to: string
    messages: number
    words: number
    people: number
    active_days: number
    busiest_day: { day: string; messages: number } | null
    streak: number
    best_streak: number
    longest_burst: { messages: number; minutes: number; started_at: string } | null
    days: { day: string; messages: number; words: number }[]
    hours: [number, number, number][]
    top_people: { name: string; avatar: Record<string, string> | null; messages: number; words: number }[]
}

const props = defineProps<{
    url: string
    forName?: string | null
    buttonClass?: string
    hideButton?: boolean
}>()

const HEAT = ["#f1ede9", "#f6d2b8", "#eeaa7c", "#e08048", "#c2571f"].map((colour, heat) => `var(--vx-heat-${heat}, ${colour})`)
const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7]
const CALENDAR_WEEKS = 26
const BOOKS = [
    { title: "War and Peace", words: 587000 },
    { title: "Moby-Dick", words: 206000 },
    { title: "The Great Gatsby", words: 47000 },
    { title: "The Little Prince", words: 17000 },
]

const isOpen = ref(false)
const range = ref<Range>("30d")
const stats = ref<ChatStats | null>(null)
const isLoading = ref(false)
const error = ref<string | null>(null)
const title = computed(() => (props.forName ? ctrans("Stats of :name", { name: props.forName }) : ctrans("Chat stats")))

const load = async () => {
    isLoading.value = true
    error.value = null
    try {
        const { data } = await axios.get(props.url, { params: { range: range.value } })
        stats.value = data
    } catch {
        error.value = ctrans("The stats could not be loaded. Try again in a moment.")
    } finally {
        isLoading.value = false
    }
}

const open = () => {
    isOpen.value = true
    load()
}
defineExpose({ open })

watch(range, load)
watch(() => props.url, () => (stats.value = null))

const level = (count: number, max: number) => (count <= 0 || max <= 0 ? 0 : Math.max(1, Math.ceil((4 * count) / max)))
const isoDay = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`
const parseDay = (day: string) => {
    const [year, month, date] = day.split("-").map(Number)
    return new Date(year, month - 1, date)
}
const dayLabel = (day: string, options: Intl.DateTimeFormatOptions = { weekday: "short", day: "numeric", month: "short" }) => parseDay(day).toLocaleDateString(dateLocale(), options)
const weekdayName = (isoWeekday: number) => new Date(2024, 0, isoWeekday).toLocaleDateString(dateLocale(), { weekday: "short" })

const calendar = computed(() => {
    if (!stats.value) return []
    const counts = new Map(stats.value.days.map((day) => [day.day, day.messages]))
    const max = Math.max(0, ...counts.values())
    const end = parseDay(stats.value.to)
    let start = parseDay(stats.value.from ?? stats.value.to)
    const shownFrom = new Date(end.getFullYear(), end.getMonth(), end.getDate() - CALENDAR_WEEKS * 7 + 1)
    if (start < shownFrom) start = shownFrom
    const cursor = new Date(start)
    cursor.setDate(cursor.getDate() - ((cursor.getDay() + 6) % 7))
    const weeks: { day: string; count: number; level: number; inRange: boolean }[][] = []
    while (cursor <= end) {
        const week = []
        for (let i = 0; i < 7; i++) {
            const day = isoDay(cursor)
            const count = counts.get(day) ?? 0
            week.push({ day, count, level: level(count, max), inRange: cursor >= start && cursor <= end })
            cursor.setDate(cursor.getDate() + 1)
        }
        weeks.push(week)
    }
    return weeks
})

const hourGrid = computed(() => {
    const cells = new Map((stats.value?.hours ?? []).map(([weekday, hour, count]) => [`${weekday}-${hour}`, count]))
    const max = Math.max(0, ...cells.values())
    return WEEKDAYS.map((weekday) => ({
        weekday,
        hours: Array.from({ length: 24 }, (_, hour) => {
            const count = cells.get(`${weekday}-${hour}`) ?? 0
            return { hour, count, level: level(count, max) }
        }),
    }))
})

const number = (value: number) => value.toLocaleString()
const compactNumber = (value: number) => new Intl.NumberFormat(undefined, { notation: "compact", maximumFractionDigits: 1 }).format(value)

const bookLine = computed(() => {
    const words = stats.value?.words ?? 0
    if (!words) return null
    const book = BOOKS.find((candidate) => words >= candidate.words)
    if (!book) {
        const littlePrince = BOOKS[BOOKS.length - 1]
        return ctrans(":percent% of The Little Prince. Keep typing!", { percent: String(Math.max(1, Math.round((words / littlePrince.words) * 100))) })
    }
    const times = Math.floor(words / book.words)
    return times === 1
        ? ctrans("More words than :book", { book: book.title })
        : ctrans("More words than :times × :book", { times: String(times), book: book.title })
})

const tiles = computed(() => {
    const data = stats.value
    if (!data) return []
    return [
        { label: ctrans("messages"), value: compactNumber(data.messages), hint: number(data.messages) },
        { label: ctrans("words"), value: compactNumber(data.words), hint: number(data.words) },
        { label: ctrans("active people"), value: number(data.people) },
        { label: ctrans("busiest day"), value: data.busiest_day ? dayLabel(data.busiest_day.day, data.busiest_day.day.slice(0, 4) === data.to.slice(0, 4) ? { day: "numeric", month: "short" } : { month: "short", year: "numeric" }) : "–", hint: data.busiest_day ? ctrans(":count messages", { count: number(data.busiest_day.messages) }) : undefined },
        { label: ctrans("streak"), value: ctrans(":count d", { count: String(data.streak) }) },
        { label: ctrans("best streak"), value: ctrans(":count d", { count: String(data.best_streak) }) },
    ]
})

const burstLine = computed(() => {
    const burst = stats.value?.longest_burst
    if (!burst) return null
    return ctrans("Longest burst: :messages messages in :minutes min, :date", {
        messages: number(burst.messages),
        minutes: String(Math.max(1, burst.minutes)),
        date: new Date(burst.started_at).toLocaleDateString(dateLocale(), { day: "numeric", month: "short", year: "numeric" }),
    })
})
</script>

<template>
    <span class="contents">
        <button
            v-if="!hideButton"
            type="button"
            v-tooltip="ctrans('Chat stats')"
            :aria-label="ctrans('Chat stats')"
            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md transition duration-200"
            :class="buttonClass ?? 'text-gray-600 hover:bg-gray-100'"
            @click="open">
            <FontAwesomeIcon icon="fal fa-chart-bar" fixed-width aria-hidden="true" />
        </button>
        <Dialog v-model:visible="isOpen" modal :header="title" :style="{ width: '34rem' }" :breakpoints="{ '640px': '96vw' }" :draggable="false" dismissableMask>
            <div class="space-y-4 text-sm text-gray-700">
                <SegmentedToggle
                    v-model="range"
                    class="w-full"
                    :aria-label="ctrans('Period')"
                    :options="[{ label: ctrans('7 days'), value: '7d' }, { label: ctrans('30 days'), value: '30d' }, { label: ctrans('All time'), value: 'all' }]" />

                <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
                <div v-if="isLoading && !stats" class="flex justify-center py-10"><LoadingIcon /></div>

                <template v-if="stats">
                    <div class="relative" :class="{ 'opacity-50': isLoading }">
                        <div v-if="!stats.messages" class="py-8 text-center text-gray-500">{{ ctrans("Nobody wrote here in this period yet.") }}</div>
                        <div v-else class="space-y-4">
                            <div class="overflow-x-auto rounded-lg bg-[var(--vx-heat-panel,#faf8f6)] p-3">
                                <div class="flex w-max min-w-full justify-center" :class="calendar.length > 8 ? 'gap-[3px]' : 'gap-1.5'" role="img" :aria-label="ctrans('Messages per day')">
                                    <div v-for="(week, weekIndex) in calendar" :key="weekIndex" class="flex flex-col" :class="calendar.length > 8 ? 'gap-[3px]' : 'gap-1.5'">
                                        <span
                                            v-for="cell in week"
                                            :key="cell.day"
                                            v-tooltip="cell.inRange ? ctrans(':date: :count messages', { date: dayLabel(cell.day), count: number(cell.count) }) : undefined"
                                            class="block rounded-[3px]"
                                            :class="[calendar.length > 8 ? 'h-3.5 w-3.5' : 'h-5 w-5 rounded-md', { invisible: !cell.inRange, 'ring-1 ring-[var(--vx-heat-4,#c2571f)]': cell.day === stats.to }]"
                                            :style="{ backgroundColor: HEAT[cell.level] }" />
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-px overflow-hidden rounded-lg bg-gray-200">
                                <div v-for="tile in tiles" :key="tile.label" v-tooltip="tile.hint" class="bg-white px-3 py-2.5">
                                    <div class="text-xl font-semibold tabular-nums text-gray-900">{{ tile.value }}</div>
                                    <div class="text-xs text-gray-500">{{ tile.label }}</div>
                                </div>
                            </div>

                            <div v-if="bookLine || burstLine" class="space-y-1 text-xs text-gray-600">
                                <div v-if="bookLine" class="flex items-center gap-2 font-medium text-gray-800">
                                    <FontAwesomeIcon icon="fal fa-book" fixed-width aria-hidden="true" class="text-[var(--vx-heat-4,#c2571f)]" />
                                    {{ bookLine }}
                                </div>
                                <div v-if="burstLine">{{ burstLine }} · {{ ctrans("active on :count days", { count: number(stats.active_days) }) }}</div>
                            </div>

                            <div>
                                <div class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("When people chat") }}</div>
                                <div class="overflow-x-auto">
                                    <div v-for="row in hourGrid" :key="row.weekday" class="flex items-center gap-[2px] pb-[2px]">
                                        <span class="w-8 shrink-0 text-[10px] text-gray-500">{{ weekdayName(row.weekday) }}</span>
                                        <span
                                            v-for="cell in row.hours"
                                            :key="cell.hour"
                                            v-tooltip="ctrans(':day :hour:00: :count messages', { day: weekdayName(row.weekday), hour: String(cell.hour).padStart(2, '0'), count: number(cell.count) })"
                                            class="block h-3 w-3 shrink-0 rounded-[2px]"
                                            :style="{ backgroundColor: HEAT[cell.level] }" />
                                    </div>
                                    <div class="flex gap-[2px] pl-8 text-[10px] text-gray-400">
                                        <span v-for="hour in 24" :key="hour" class="w-3 shrink-0 text-center">{{ (hour - 1) % 6 === 0 ? hour - 1 : "" }}</span>
                                    </div>
                                </div>
                            </div>

                            <div v-if="stats.top_people.length">
                                <div class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Most active") }}</div>
                                <ol class="space-y-1.5">
                                    <li v-for="(person, index) in stats.top_people" :key="index" class="flex items-center gap-2">
                                        <span class="w-4 text-right text-xs tabular-nums text-gray-400">{{ index + 1 }}</span>
                                        <TicketUserAvatar :name="person.name" :avatar="person.avatar" size="sm" />
                                        <span class="min-w-0 flex-1 truncate">{{ person.name }}</span>
                                        <span class="h-1.5 w-24 overflow-hidden rounded-full bg-gray-100">
                                            <span class="block h-full rounded-full bg-[var(--vx-heat-3,#e08048)]" :style="{ width: `${Math.round((person.messages / stats.top_people[0].messages) * 100)}%` }" />
                                        </span>
                                        <span class="w-12 whitespace-nowrap text-right text-xs tabular-nums text-gray-600" v-tooltip="ctrans(':count words', { count: number(person.words) })">{{ compactNumber(person.messages) }}</span>
                                    </li>
                                </ol>
                            </div>
                        </div>
                        <div v-if="isLoading" class="absolute inset-0 flex items-center justify-center"><LoadingIcon /></div>
                    </div>
                </template>
                <p class="text-[11px] text-gray-400">{{ ctrans("Counts only, for the people in this chat. Nobody sees what was written here.") }}</p>
            </div>
        </Dialog>
    </span>
</template>
