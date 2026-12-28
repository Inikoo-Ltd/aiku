<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Line } from "vue-chartjs"
import { CategoryScale, Chart as ChartJS, LinearScale, LineElement, PointElement, Tooltip } from "chart.js"
import { ctrans } from "@/Composables/useTrans"
import { Daily, hours } from "@/Components/DevOps/usage"
import { dateLocale } from "@/Composables/dateLocale"

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Tooltip)

const props = defineProps<{ daily: Daily[], clicksOnly?: boolean, withoutUsers?: boolean }>()

const series = computed(() => (props.clicksOnly
    ? [{ label: ctrans("Clicks"), colour: "#0f766e", dot: "bg-teal-700", axis: "y", data: props.daily.map(day => day.clicks) }, { label: ctrans("Users"), colour: "#d97706", dot: "bg-amber-600", axis: "users", data: props.daily.map(day => day.users) }]
    : [{ label: ctrans("Active hours"), colour: "#0f766e", dot: "bg-teal-700", axis: "y", data: props.daily.map(day => Number(hours(day.seconds))) }, { label: ctrans("Active users"), colour: "#d97706", dot: "bg-amber-600", axis: "users", data: props.daily.map(day => day.users) }]).filter(item => !props.withoutUsers || item.axis !== "users"))

const isHourly = computed(() => props.daily.some(day => day.date.includes("T")))
const chart = computed(() => ({
    labels: props.daily.map(day => isHourly.value
        ? new Date(day.date).toLocaleTimeString(undefined, { hour: "2-digit", minute: "2-digit" })
        : new Date(`${day.date}T00:00:00`).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" })),
    datasets: series.value.map(item => ({ label: item.label, data: item.data, borderColor: item.colour, backgroundColor: item.colour, borderWidth: 1.5, pointRadius: props.daily.length > 40 ? 0 : 2.5, tension: 0, fill: false, yAxisID: item.axis })),
}))
const options = computed(() => ({
    responsive: true, maintainAspectRatio: false, animation: false as const,
    interaction: { mode: "index" as const, intersect: false },
    plugins: { legend: { display: false } },
    scales: {
        x: { ticks: { maxTicksLimit: 10 }, grid: { display: false } },
        y: { beginAtZero: true, ticks: props.clicksOnly ? { precision: 0 } : { callback: (value: string | number) => `${value} h` } },
        ...(props.withoutUsers ? {} : { users: { position: "right" as const, beginAtZero: true, grid: { display: false }, ticks: { precision: 0 } } }),
    },
}))
</script>

<template>
    <div class="rounded-lg border bg-white p-4">
        <div class="flex items-center gap-3 text-xs">
            <span class="font-semibold text-gray-600">{{ isHourly ? ctrans("Hourly") : ctrans("Daily") }}</span>
            <span v-for="item in series" :key="item.label" class="flex items-center gap-1 text-gray-500"><span class="inline-block h-2 w-2 rounded-full" :class="item.dot" />{{ item.label }}</span>
        </div>
        <div class="mt-2 h-64"><Line :data="chart" :options="options" /></div>
    </div>
</template>
