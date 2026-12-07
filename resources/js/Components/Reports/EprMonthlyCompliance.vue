<script setup lang="ts">
import { computed } from "vue"
import { router } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

type Tier = { tier: string; eu: number; non_eu: number; unknown: number }

const props = defineProps<{
	data?: {
		from: string
		to: string
		flow: string
		country_by: string
		months: { month: string; tiers: Tier[] }[]
	}
}>()

const locale = useLocaleStore()
const kg = (value: number) => locale.number(Math.round(value * 10) / 10)

const tierLabel: Record<string, string> = {
	packaging: ctrans("Packaging"),
	non_packaging: ctrans("Non-packaging materials"),
	batteries: ctrans("Batteries and accumulators"),
	electronics: ctrans("Electronics"),
}
const fullWeightTiers = ["batteries", "electronics"]

const monthLabel = (month: string) => {
	const [year, monthNumber] = month.split("-").map(Number)
	return new Date(year, monthNumber - 1, 1).toLocaleDateString(undefined, { month: "long", year: "numeric" })
}

const reload = (data: Record<string, string>) => router.reload({ data, only: ["compliance"] })

const flow = computed({
	get: () => props.data?.flow ?? "sold",
	set: (value: string) => reload({ flow: value, country_by: countryBy.value }),
})
const countryBy = computed({
	get: () => props.data?.country_by ?? "origin",
	set: (value: string) => reload({ flow: flow.value, country_by: value }),
})

const flowOptions = [
	{ label: ctrans("Sold in the country"), value: "sold" },
	{ label: ctrans("Exported"), value: "exported" },
	{ label: ctrans("Received from suppliers"), value: "received" },
]
const countryOptions = [
	{ label: ctrans("By country of origin"), value: "origin" },
	{ label: ctrans("By supplier country"), value: "supplier" },
]
</script>

<template>
	<div class="px-4 py-5 space-y-5 text-sm text-gray-700">
		<div class="flex flex-wrap items-center gap-3">
			<SegmentedToggle v-model="flow" :options="flowOptions" :ariaLabel="ctrans('Goods')" />
			<SegmentedToggle v-model="countryBy" :options="countryOptions" :ariaLabel="ctrans('EU or non-EU')" />
		</div>

		<div v-if="!data" class="skeleton h-40 rounded-lg" />

		<div v-else-if="!data.months.length" class="rounded-lg border border-dashed border-gray-300 px-6 py-10 text-center">
			<FontAwesomeIcon :icon="['fal', 'calendar-alt']" class="text-2xl text-gray-400" fixed-width aria-hidden="true" />
			<p class="mt-2 font-medium text-gray-900">{{ ctrans("No goods in this period") }}</p>
		</div>

		<div v-else class="rounded-lg ring-1 ring-gray-200 bg-white overflow-x-auto">
			<table class="min-w-full text-xs">
				<thead class="text-gray-600 whitespace-nowrap">
					<tr class="text-left">
						<th class="px-4 py-2 font-medium">{{ ctrans("Month") }}</th>
						<th class="px-2 py-2 font-medium"></th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("EU kg") }}</th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("Non-EU kg") }}</th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("Country unknown kg") }}</th>
						<th class="px-4 py-2 font-medium text-right">{{ ctrans("Total kg") }}</th>
					</tr>
				</thead>
				<tbody class="tabular-nums">
					<template v-for="month in data.months" :key="month.month">
						<tr v-for="(tier, index) in month.tiers" :key="`${month.month}${tier.tier}`" :class="index === 0 ? 'border-t border-gray-200' : ''">
							<td class="px-4 py-2 font-medium text-gray-900 whitespace-nowrap">{{ index === 0 ? monthLabel(month.month) : "" }}</td>
							<td class="px-2 py-2">
								{{ tierLabel[tier.tier] }}
								<span v-if="fullWeightTiers.includes(tier.tier)" class="text-gray-400">*</span>
							</td>
							<td class="px-2 py-2 text-right">{{ kg(tier.eu) }}</td>
							<td class="px-2 py-2 text-right">{{ kg(tier.non_eu) }}</td>
							<td class="px-2 py-2 text-right text-gray-500">{{ kg(tier.unknown) }}</td>
							<td class="px-4 py-2 text-right font-medium text-gray-900">{{ kg(tier.eu + tier.non_eu + tier.unknown) }}</td>
						</tr>
					</template>
				</tbody>
			</table>
		</div>

		<ul class="space-y-1.5 text-xs text-gray-500">
			<li>* {{ ctrans("Batteries and electronics show the full weight of the products that contain them, not the weight of the battery or the electronic part. Estimate that share yourself.") }}</li>
			<li v-if="countryBy === 'supplier'">{{ ctrans("Supplier country: for goods received, the country they came from; for goods sold or exported, the country the product was last received from.") }}</li>
			<li>{{ ctrans("Non-packaging materials, batteries and electronics count only products whose Compliance tab has them filled in.") }}</li>
		</ul>
	</div>
</template>
