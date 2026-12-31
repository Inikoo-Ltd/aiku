<!--
  -  Author Louis Perez
  -  Created on 31-12-2026-13h-40m
  -  GitHub: https://github.com/louis-perez
  -  Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Select from "@/Components/Pure/Select.vue"
import PrintStationState from "@/Components/PrintStations/PrintStationState.vue"
import { ctrans } from "@/Composables/useTrans"
import type { PrintStationPrints } from "@/types/PrintStation"

const props = defineProps<{ data: PrintStationPrints }>()

const ALL = 0
const isLoading = ref(false)

const stations = computed(() => [{ label: ctrans("All computers"), value: ALL }, ...props.data.stations.map((station) => ({ label: station.name, value: station.id }))])
const printers = computed(() => [
	{ label: ctrans("All printers"), value: ALL },
	...props.data.printers
		.filter((printer) => !props.data.filters.station || printer.station_id === props.data.filters.station)
		.map((printer) => ({ label: printer.name, value: printer.id })),
])
const periods = [
	{ label: ctrans("Today"), value: "today" },
	{ label: ctrans("Yesterday"), value: "yesterday" },
	{ label: ctrans("Last 7 days"), value: "week" },
]
const columns = [ctrans("Time"), ctrans("Printer"), ctrans("Computer"), ctrans("What"), ctrans("Result"), ctrans("Asked by")]

const visit = (url: string) => router.get(url, {}, {
	only: ["prints"],
	preserveState: true,
	preserveScroll: true,
	replace: true,
	onStart: () => (isLoading.value = true),
	onFinish: () => (isLoading.value = false),
})

const filter = (changes: Partial<PrintStationPrints["filters"]>) => {
	const filters = { ...props.data.filters, ...changes }
	const query = new URLSearchParams({ tab: "prints", period: filters.period })
	if (filters.station) {
		query.set("station", String(filters.station))
	}
	if (filters.printer) {
		query.set("printer", String(filters.printer))
	}
	if (filters.problems) {
		query.set("problems", "1")
	}
	visit(`${window.location.pathname}?${query.toString()}`)
}
</script>

<template>
	<div class="flex flex-col gap-3.5 p-4">
		<div class="flex flex-wrap items-center gap-2.5">
			<Select size="small" :modelValue="data.filters.station ?? ALL" :options="stations" optionLabel="label" optionValue="value" :ariaLabel="ctrans('Computer')" @update:modelValue="(station) => filter({ station: station || null, printer: null })" />
			<Select size="small" :modelValue="data.filters.printer ?? ALL" :options="printers" optionLabel="label" optionValue="value" :ariaLabel="ctrans('Printer')" @update:modelValue="(printer) => filter({ printer: printer || null })" />
			<Select size="small" :modelValue="data.filters.period" :options="periods" optionLabel="label" optionValue="value" :ariaLabel="ctrans('Time')" @update:modelValue="(period) => filter({ period: period as PrintStationPrints['filters']['period'] })" />
			<label class="flex min-h-9 cursor-pointer items-center gap-2 px-1.5 text-sm text-gray-700">
				<Checkbox :modelValue="data.filters.problems" binary @update:modelValue="(isOnlyProblems) => filter({ problems: isOnlyProblems === true })" />
				{{ ctrans("Problems only") }}
			</label>
		</div>

		<div class="overflow-x-auto rounded-lg border border-gray-200" :class="{ 'opacity-60': isLoading }" :aria-busy="isLoading">
			<table class="w-full min-w-[51rem] text-left text-sm text-gray-600">
				<thead class="border-b border-gray-200 bg-gray-50">
					<tr>
						<th v-for="column in columns" :key="column" scope="col" class="whitespace-nowrap px-3.5 py-2 font-normal">{{ column }}</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<tr v-if="!data.rows.length">
						<td :colspan="columns.length" class="px-3.5 py-6 text-center">{{ data.filters.problems ? ctrans("No problems in this time") : ctrans("Nothing was printed in this time") }}</td>
					</tr>
					<tr v-for="row in data.rows" :key="row.id" class="hover:bg-gray-50">
						<td class="whitespace-nowrap px-3.5 py-2 tabular-nums">{{ row.time }}</td>
						<th scope="row" class="px-3.5 py-2 font-medium text-gray-800">{{ row.printer }}</th>
						<td class="px-3.5 py-2">{{ row.computer }}</td>
						<td class="px-3.5 py-2">{{ row.what }}</td>
						<td class="px-3.5 py-2"><PrintStationState :tone="row.outcome.tone" :text="row.outcome.text" /></td>
						<td class="px-3.5 py-2">{{ row.asked_by }}</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div v-if="data.previous || data.next" class="flex justify-end gap-2">
			<Button type="tertiary" size="s" :label="ctrans('Newer')" :disabled="!data.previous || isLoading" @click="data.previous && visit(data.previous)" />
			<Button type="tertiary" size="s" :label="ctrans('Older')" :disabled="!data.next || isLoading" @click="data.next && visit(data.next)" />
		</div>

		<p class="text-sm text-gray-600">{{ ctrans("Only prints that were meant for a print station are listed. Labels are deleted once sent, so print again from the order.") }}</p>
	</div>
</template>
