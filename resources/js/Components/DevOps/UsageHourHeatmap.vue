<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { heatColour, HeatMetric, HourCells, hours, number } from "@/Components/DevOps/usage"
import { dateLocale } from "@/Composables/dateLocale"

const props = defineProps<{ data: HourCells, metric: HeatMetric, days: number }>()

const weekdayNames = computed(() => [1, 2, 3, 4, 5, 6, 7].map(day => new Date(Date.UTC(2024, 0, day)).toLocaleDateString(dateLocale(), { weekday: "short", timeZone: "UTC" })))
const cells = computed(() => {
    const max = Math.max(0, ...props.data.cells.map(cell => cell[props.metric]))
    const byKey = new Map(props.data.cells.map(cell => [`${cell.day}-${cell.hour}`, cell]))
    const time = (value: number) => `${String(value).padStart(2, "0")}:00`
    return [1, 2, 3, 4, 5, 6, 7].flatMap(day => Array.from({ length: 24 }, (_, hour) => {
        const cell = byKey.get(`${day}-${hour}`) ?? { seconds: 0, users: 0, clicks: 0 }
        return {
            key: `${day}-${hour}`,
            style: { gridRow: day + 1, gridColumn: hour + 2, backgroundColor: heatColour(cell[props.metric], max) },
            title: ctrans(":day :from–:to: :hours h, :users users, :clicks clicks on average", { day: weekdayNames.value[day - 1], from: time(hour), to: time(hour + 1), hours: hours(cell.seconds), users: cell.users, clicks: number(cell.clicks) }),
        }
    }))
})
</script>

<template>
    <div class="min-w-0 max-w-full">
        <div class="mb-2 text-xs text-gray-500">{{ ctrans("Average per weekday and hour, last :days days (:timezone time)", { days, timezone: data.timezone }) }}</div>
        <div v-if="!data.since" class="text-xs text-gray-500">{{ ctrans("Hours of the day are recorded from the deploy that adds them; this chart shows complete days, starting the day after") }}</div>
        <div v-else class="overflow-x-auto pb-1">
            <div class="inline-grid gap-[2px] text-[10px] leading-none text-gray-500" :style="{ gridTemplateColumns: 'auto repeat(24, 16px)', gridTemplateRows: 'auto repeat(7, 14px)' }">
                <span v-for="hour in [0, 3, 6, 9, 12, 15, 18, 21]" :key="hour" class="whitespace-nowrap pb-1" :style="{ gridRow: 1, gridColumn: `${hour + 2} / span 3` }">{{ String(hour).padStart(2, "0") }}</span>
                <span v-for="(name, index) in weekdayNames" :key="name" class="whitespace-nowrap pr-1.5 leading-[14px]" :style="{ gridRow: index + 2, gridColumn: 1 }">{{ name }}</span>
                <span v-for="cell in cells" :key="cell.key" class="rounded-sm" :style="cell.style" :title="cell.title" />
            </div>
        </div>
    </div>
</template>
