<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import TelemetryChartCard from "@/Components/DevOps/TelemetryChartCard.vue"
import { formatMicroseconds } from "@/Components/DevOps/TraceWaterfall.vue"
import { bucketLabel, compact, Count, countChart, Point, sum } from "@/Components/DevOps/telemetry"

const props = defineProps<{
    points: Point[]
    counts: Count[]
    range: string
    countTitle: string
    durationTitle?: string
    total?: number
}>()

const counted = computed(() => countChart(props.points, props.counts, props.range))
const totalCount = computed(() => props.total ?? (props.points.some(point => point.calls !== undefined) ? sum(props.points, "calls") : props.counts.reduce((total, count) => total + sum(props.points, count.key), 0)))

const duration = computed(() => {
    const calls = sum(props.points, props.points.some(point => point.timed !== undefined) ? "timed" : "calls")
    const average = calls ? sum(props.points, "total_duration") / calls : 0
    const hasP95 = props.points.some(point => point.p95 !== null && point.p95 !== undefined)
    const worstP95 = Math.max(0, ...props.points.map(point => Number(point.p95 ?? 0)))
    return {
        headline: `${formatMicroseconds(average)} ${ctrans("avg")}`,
        labels: props.points.map(point => bucketLabel(point.bucket_start, props.range)),
        datasets: [
            { label: ctrans("Average"), data: props.points.map(point => Number(point.avg ?? 0) / 1000), colour: "#475569" },
            ...(hasP95 ? [{ label: "P95", data: props.points.map(point => Number(point.p95 ?? 0) / 1000), colour: "#f59e0b" }] : []),
        ],
        legend: [
            { label: ctrans("Average"), value: formatMicroseconds(average), colour: "#475569" },
            ...(hasP95 ? [{ label: ctrans("Worst P95"), value: formatMicroseconds(worstP95), colour: "#f59e0b" }] : []),
        ],
    }
})
</script>

<template>
    <div class="grid grid-cols-1 gap-4" :class="durationTitle ? 'xl:grid-cols-2' : ''">
        <TelemetryChartCard :title="countTitle" :headline="compact(totalCount)" :legend="counted.legend" kind="bar" :labels="counted.labels" :datasets="counted.datasets" />
        <TelemetryChartCard v-if="durationTitle" :title="durationTitle" :headline="duration.headline" :legend="duration.legend" kind="line" :labels="duration.labels" :datasets="duration.datasets" />
    </div>
</template>
