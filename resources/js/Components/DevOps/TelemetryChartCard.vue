<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Bar, Line } from "vue-chartjs"
import { BarElement, CategoryScale, Chart as ChartJS, Legend, LinearScale, LineElement, PointElement, Tooltip } from "chart.js"
import { formatMicroseconds } from "@/Components/DevOps/TraceWaterfall.vue"

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, BarElement, Tooltip, Legend)

const props = defineProps<{
    title: string
    headline: string
    legend: { label: string, value: string, colour: string }[]
    kind: "bar" | "line"
    labels: string[]
    datasets: { label: string, data: number[], colour: string }[]
}>()

const barData = computed(() => ({
    labels: props.labels,
    datasets: props.datasets.map(dataset => ({ label: dataset.label, data: dataset.data, backgroundColor: dataset.colour, stack: "total", borderRadius: 1 })),
}))
const lineData = computed(() => ({
    labels: props.labels,
    datasets: props.datasets.map(dataset => ({ label: dataset.label, data: dataset.data, borderColor: dataset.colour, backgroundColor: dataset.colour, borderWidth: 1.5, pointRadius: props.labels.length > 40 ? 0 : 2, tension: 0 })),
}))

const barOptions = {
    responsive: true, maintainAspectRatio: false, animation: false as const, interaction: { mode: "index" as const, intersect: false },
    plugins: { legend: { display: false } },
    scales: { x: { stacked: true, ticks: { maxTicksLimit: 8 }, grid: { display: false } }, y: { stacked: true, beginAtZero: true } },
}
const lineOptions = {
    responsive: true, maintainAspectRatio: false, animation: false as const, interaction: { mode: "index" as const, intersect: false },
    plugins: { legend: { display: false }, tooltip: { callbacks: { label: (item: { dataset: { label?: string }, parsed: { y: number } }) => `${item.dataset.label}: ${formatMicroseconds(item.parsed.y * 1000)}` } } },
    scales: { x: { ticks: { maxTicksLimit: 8 }, grid: { display: false } }, y: { beginAtZero: true, ticks: { callback: (value: string | number) => `${value} ms` } } },
}
</script>

<template>
    <div class="rounded-lg border bg-white p-4">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ title }}</div>
                <div class="truncate font-mono text-xl text-gray-900">{{ headline }}</div>
            </div>
            <div class="flex gap-4 text-right text-xs">
                <div v-for="item in legend" :key="item.label">
                    <div class="flex items-center justify-end gap-1 whitespace-nowrap text-gray-500"><span class="inline-block h-2 w-2 rounded-sm" :style="{ backgroundColor: item.colour }" />{{ item.label }}</div>
                    <div class="font-mono text-sm tabular-nums text-gray-700">{{ item.value }}</div>
                </div>
            </div>
        </div>
        <div class="mt-3 h-44">
            <Bar v-if="kind === 'bar'" :data="barData" :options="barOptions" />
            <Line v-else :data="lineData" :options="lineOptions" />
        </div>
    </div>
</template>
