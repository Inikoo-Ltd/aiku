<script setup lang="ts">
import Chart from "@/Components/Utils/Chart.vue"

const props = defineProps<{
	label: string
	value: number | string
	percentageChange: number // Positive or negative
	chartData: any // PrimeVue Chart Data
}>()

const chartOptions = {
	maintainAspectRatio: false,
	responsive: true,
	plugins: {
		legend: { display: false },
	},
	scales: {
		x: { display: false },
		y: { display: false },
	},
	elements: {
		point: { radius: 0 },
		line: { borderWidth: 2, tension: 0.4 },
	},
}
</script>

<template>
	<div class="bg-white border border-gray-300 rounded-lg shadow-sm p-4 w-full">
		<!-- Label and Value -->
		<div class="flex justify-between items-center">
			<div>
				<p class="text-sm font-medium text-gray-500">{{ label }}</p>
				<p class="text-2xl font-bold text-gray-900">{{ value }}</p>
			</div>
		</div>

		<!-- Chart -->
		<div class="mt-4">
			<Chart type="line" :data="chartData" :options="chartOptions" class="h-16" />
		</div>
	</div>
</template>
