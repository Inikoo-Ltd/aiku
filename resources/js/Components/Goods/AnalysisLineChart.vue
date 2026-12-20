<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Fri, 25 Sep 2026 Malaga, Spain
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Chart as ChartJS, CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip, Legend } from "chart.js"
import { Line } from "vue-chartjs"

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip, Legend)

const props = defineProps<{
    labels: string[]
    datasets: { label: string; data: (number | null)[]; color: string }[]
    height?: number
    currency?: string
}>()

const formatValue = (value: number, compact: boolean): string =>
    new Intl.NumberFormat("en-GB", {
        ...(props.currency ? { style: "currency" as const, currency: props.currency } : {}),
        notation: compact ? "compact" : "standard",
        maximumFractionDigits: compact ? 1 : 0,
    }).format(value)

const chartData = computed(() => ({
    labels: props.labels,
    datasets: props.datasets.map((dataset) => ({
        label: dataset.label,
        data: dataset.data,
        borderColor: dataset.color,
        backgroundColor: dataset.color,
        fill: false,
        tension: 0,
        pointRadius: 2,
        pointHoverRadius: 3,
        borderWidth: 2,
    })),
}))

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index" as const, intersect: false },
    plugins: {
        legend: { display: true, labels: { boxWidth: 10, font: { size: 10 } } },
        tooltip: {
            callbacks: {
                label: (context: { dataset: { label?: string }; parsed: { y: number | null } }) =>
                    `${context.dataset.label}: ${context.parsed.y === null ? "-" : formatValue(context.parsed.y, false)}`,
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { font: { size: 10 }, maxRotation: 0, autoSkipPadding: 12 } },
        y: { ticks: { font: { size: 10 }, callback: (value: number | string) => formatValue(Number(value), true) } },
    },
}))
</script>

<template>
    <div :style="{ height: (height ?? 220) + 'px' }">
        <Line :data="chartData" :options="chartOptions" />
    </div>
</template>
