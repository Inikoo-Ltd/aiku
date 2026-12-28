<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

type Route = { asked: number; people: number; answered: number; waiting: number; failed: number; limited: number; shared: number; median_seconds: number | null; cost: number }
type Row = { name: string; own_assistant: number; api: number; cost?: number }

export type AssistantReport = {
	own_assistant: Route
	api: Route
	saved: number
	saved_from_merlin: boolean
	series: Record<"own_assistant" | "api", Record<string, number>>
	people: Row[]
	teams: Row[]
	tools: Row[]
}

const props = defineProps<{
	report: AssistantReport
	buckets: string[]
	labels: string[]
	options: object
	line: (label: string, data: number[], colour: string) => object
	duration: (seconds: number | null) => string
}>()

const OWN = "#7c5cff"
const API = "#e8a33d"

const locale = useLocaleStore()
const dollars = (value: number) => `$${value.toFixed(2)}`

const cards = computed(() => {
	const { own_assistant: own, api } = props.report
	return [
		{ key: "asked", label: ctrans("Questions to Aiku"), value: locale.number(own.asked + api.asked), note: ctrans(":own to own assistants, :api to our API", { own: own.asked, api: api.asked }) },
		{ key: "answered", label: ctrans("Answered"), value: locale.number(own.answered + api.answered), note: ctrans(":own by own assistants, :api by our API", { own: own.answered, api: api.answered }) },
		{ key: "waiting", label: ctrans("Waiting"), value: locale.number(own.waiting + api.waiting), note: ctrans("now, of those asked in this period") },
		{ key: "failed", label: ctrans("Not answered"), value: locale.number(own.failed + api.failed + api.limited), note: ctrans(":failed failed, :limited over the daily limit", { failed: own.failed + api.failed, limited: api.limited }) },
		{ key: "cost", label: ctrans("Our API cost"), value: dollars(api.cost), note: ctrans("Own assistants cost us nothing") },
		{ key: "saved", label: ctrans("API cost saved (estimate)"), value: dollars(props.report.saved), note: props.report.saved_from_merlin ? ctrans("at what a Merlin question costs, as our API answered none") : ctrans("at what our API costs per answer") },
	]
})

const chart = computed(() => ({
	labels: props.labels,
	datasets: [
		props.line(ctrans("Own assistants"), props.buckets.map((bucket) => props.report.series.own_assistant[bucket] ?? 0), OWN),
		props.line(ctrans("Our API"), props.buckets.map((bucket) => props.report.series.api[bucket] ?? 0), API),
	],
}))

const times = computed(() => [
	{ label: ctrans("Typical time to answer, own assistants"), value: props.duration(props.report.own_assistant.median_seconds) },
	{ label: ctrans("Typical time to answer, our API"), value: props.duration(props.report.api.median_seconds) },
	{ label: ctrans("People asking, own assistants"), value: locale.number(props.report.own_assistant.people) },
	{ label: ctrans("People asking, our API"), value: locale.number(props.report.api.people) },
	{ label: ctrans("Private answers then shared"), value: locale.number(props.report.own_assistant.shared + props.report.api.shared) },
])

const lists = computed(() => [
	{ key: "people", title: ctrans("People"), rows: props.report.people, hasCost: true, note: null },
	{ key: "teams", title: ctrans("V·Teams"), rows: props.report.teams, hasCost: true, note: ctrans("Somebody in two teams counts in both") },
	{ key: "tools", title: ctrans("Tools used"), rows: props.report.tools, hasCost: false, note: ctrans("For own assistants an estimate: what each one used between opening and answering a question") },
])
</script>

<template>
	<section>
		<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Aiku in Verba") }}</h3>
		<p class="text-xs text-gray-500">{{ ctrans("People with their own AI assistant connected use that one; our API answers only the others") }}</p>

		<div v-if="report.own_assistant.asked + report.api.asked === 0" class="mt-2 rounded-lg border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
			{{ ctrans("Nobody asked Aiku anything in this period.") }}
		</div>

		<template v-else>
			<div class="mt-2 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
				<div v-for="card in cards" :key="card.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3">
					<div class="truncate text-xs text-gray-500" v-tooltip="card.label">{{ card.label }}</div>
					<div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ card.value }}</div>
					<div class="mt-0.5 truncate text-xs text-gray-400" v-tooltip="card.note">{{ card.note }}</div>
				</div>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-3">
				<div class="rounded-lg border border-gray-200 bg-white p-4 lg:col-span-2">
					<h4 class="text-sm font-semibold text-gray-800">{{ ctrans("Questions asked") }}</h4>
					<div class="mt-3 h-64">
						<Chart type="line" :data="chart" :options="options" class="h-full" />
					</div>
				</div>
				<div class="rounded-lg border border-gray-200 bg-white p-4">
					<dl class="divide-y divide-gray-100 text-sm">
						<div v-for="fact in times" :key="fact.label" class="flex items-center justify-between gap-3 py-1.5">
							<dt class="text-gray-500">{{ fact.label }}</dt>
							<dd class="whitespace-nowrap font-medium tabular-nums text-gray-900">{{ fact.value }}</dd>
						</div>
					</dl>
				</div>
			</div>

			<div class="mt-4 grid gap-4 lg:grid-cols-3">
				<div v-for="list in lists" :key="list.key" class="rounded-lg border border-gray-200 bg-white p-4">
					<h4 class="text-sm font-semibold text-gray-800">{{ list.title }}</h4>
					<p v-if="list.note" class="text-xs text-gray-500">{{ list.note }}</p>
					<table v-if="list.rows.length" class="mt-2 w-full text-sm">
						<thead>
							<tr class="text-xs text-gray-500">
								<th class="text-left font-normal"></th>
								<th class="whitespace-nowrap pl-3 text-right font-normal">{{ ctrans("Own") }}</th>
								<th class="whitespace-nowrap pl-3 text-right font-normal">{{ ctrans("API") }}</th>
								<th v-if="list.hasCost" class="whitespace-nowrap pl-3 text-right font-normal">{{ ctrans("Cost") }}</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-for="row in list.rows" :key="row.name">
								<td class="max-w-0 w-full truncate py-1 text-gray-700" v-tooltip="row.name">{{ row.name }}</td>
								<td class="pl-3 text-right tabular-nums text-gray-900">{{ locale.number(row.own_assistant) }}</td>
								<td class="pl-3 text-right tabular-nums text-gray-900">{{ locale.number(row.api) }}</td>
								<td v-if="list.hasCost" class="pl-3 text-right tabular-nums text-gray-900">{{ dollars(row.cost ?? 0) }}</td>
							</tr>
						</tbody>
					</table>
					<p v-else class="mt-2 text-sm text-gray-400">{{ ctrans("None in this period") }}</p>
				</div>
			</div>
		</template>
	</section>
</template>
