<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-28 09:03
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import type { ChartData, ChartOptions, ChartType, Plugin } from "chart.js"
import { ref } from "vue"
import { useChartCanvas } from "@/Composables/useChartCanvas"

const props = withDefaults(
	defineProps<{
		type?: ChartType
		data?: ChartData<any, any, any>
		options?: ChartOptions<any>
		plugins?: Plugin<any>[]
		width?: number
		height?: number
	}>(),
	{
		width: 300,
		height: 150,
	}
)

const canvas = ref<HTMLCanvasElement | null>(null)

useChartCanvas(canvas, props)
</script>

<template>
	<div class="aiku-chart" style="position: relative">
		<canvas ref="canvas" :width="width" :height="height"></canvas>
	</div>
</template>
